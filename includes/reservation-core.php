<?php
/** Reservation resources, occupancy and time-limited requests shared by both editions.
 * @package Yatoon_Menu
 */
// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Availability needs live reads and transactional custom-table writes.
defined( 'ABSPATH' ) || exit;

function yatoon_reservation_table_key( $label ) {
    return function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $label ) : strtolower( (string) $label );
}

/** Defaults are deliberately independent of pickup preparation and QR ordering. */
function yatoon_reservation_rules() {
    return array(
        'duration' => max( 15, min( 480, (int) yatoon_setting( 'reservation_duration_minutes', 90 ) ) ),
        'buffer' => max( 0, min( 120, (int) yatoon_setting( 'reservation_buffer_minutes', 15 ) ) ),
        'hold' => max( 0, min( 1440, (int) yatoon_setting( 'reservation_hold_minutes', 120 ) ) ),
        'reminder' => max( 0, min( 10080, (int) yatoon_setting( 'reservation_reminder_minutes', 1440 ) ) ),
        'cutoff' => max( 0, min( 1440, (int) yatoon_setting( 'reservation_guest_cutoff_minutes', 60 ) ) ),
    );
}

/** The separate schema marker lets an interrupted upgrade retry without a version bump. */
function yatoon_reservation_install_schema() {
    if ( '346-2' === get_option( 'yatoon_reservation_schema', '' ) ) { return true; }
    global $wpdb;
    $table = esc_sql( $wpdb->prefix . 'yatoon_reservations' );
    $columns = array(
        'duration_minutes' => 'SMALLINT UNSIGNED NOT NULL DEFAULT 90',
        'buffer_minutes' => 'SMALLINT UNSIGNED NOT NULL DEFAULT 15',
        'hold_expires_at' => 'DATETIME NULL',
        'booking_version' => 'BIGINT UNSIGNED NOT NULL DEFAULT 1',
        'notification_version' => 'BIGINT UNSIGNED NULL',
        'notification_updated_at' => 'DATETIME NULL',
    );
    foreach ( $columns as $name => $definition ) {
        yatoon_maybe_add_column( $table, $name, 'ALTER TABLE `' . esc_sql( $table ) . '` ADD COLUMN `' . $name . '` ' . $definition );
    }
    $known = $wpdb->get_col( 'SHOW COLUMNS FROM `' . esc_sql( $table ) . '`', 0 ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Fixed identifiers.
    if ( array_diff( array_keys( $columns ), (array) $known ) ) { return false; }
    // Existing pending requests receive a full grace period starting at upgrade time.
    $hold = yatoon_reservation_rules()['hold'];
    if ( $hold && false === $wpdb->query( $wpdb->prepare( "UPDATE `{$table}` SET hold_expires_at=%s WHERE status='pending' AND hold_expires_at IS NULL", gmdate( 'Y-m-d H:i:s', time() + $hold * MINUTE_IN_SECONDS ) ) ) ) { return false; } // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    // Preserve existing queue identities when upgrading an earlier 3.4.6 build.
    if ( false === $wpdb->query( "UPDATE `{$table}` SET notification_version=booking_version, notification_updated_at=COALESCE(updated_at,created_at) WHERE notification_version IS NULL" ) ) { return false; } // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixed schema identifiers.
    update_option( 'yatoon_reservation_schema', '346-2', false );
    return true;
}
add_action( 'init', 'yatoon_reservation_install_schema', 6 );

/** Table-only edits need their own concurrency revision, without invalidating guest notices. */
function yatoon_reservation_notice_version( $booking ) {
    return max( 1, (int) ( $booking->notification_version ?? $booking->booking_version ?? 1 ) );
}

/** Parse explicit bookable tables. Each row is location|table|seats; labels are not QR permissions. */
function yatoon_reservation_table_inventory( $location_key, $raw = null ) {
    $location_key = (string) ( $location_key ?: array_key_first( yatoon_parse_locations() ) );
    $raw = null === $raw ? (string) yatoon_setting( 'reservation_tables', '' ) : (string) $raw;
    $tables = array();
    foreach ( preg_split( '/\r\n|\r|\n/', trim( $raw ) ) as $line ) {
        if ( '' === trim( $line ) ) { continue; }
        $parts = array_map( 'trim', explode( '|', $line ) );
        if ( 3 !== count( $parts ) || $parts[0] !== $location_key ) { continue; }
        if ( ! preg_match( '/^\d{1,3}$/D', $parts[2] ) || (int) $parts[2] < 1 || (int) $parts[2] > 100 ) { continue; }
        $tables[ yatoon_reservation_table_key( $parts[1] ) ] = array( 'label' => $parts[1], 'seats' => (int) $parts[2] );
    }
    return $tables;
}

function yatoon_reservation_table_choices( $location_key ) {
    $tables = yatoon_reservation_table_inventory( $location_key );
    return $tables ? array_column( $tables, 'label' ) : yatoon_get_table_labels();
}

/** A booking holds a half-open interval: seating time through dining plus cleanup. */
function yatoon_reservation_interval( $booking ) {
    $start = yatoon_reservation_slot_time( $booking );
    if ( ! $start ) { return null; }
    $rules = yatoon_reservation_rules();
    $duration = max( 15, min( 480, (int) ( $booking->duration_minutes ?? $rules['duration'] ) ) );
    $buffer = max( 0, min( 120, (int) ( $booking->buffer_minutes ?? $rules['buffer'] ) ) );
    $from = $start->getTimestamp();
    if ( 'seated' === ( $booking->status ?? '' ) && ! empty( $booking->seated_at ) ) { $from = min( $from, strtotime( $booking->seated_at . ' UTC' ) ); }
    $until = $start->getTimestamp() + ( $duration + $buffer ) * MINUTE_IN_SECONDS;
    if ( 'seated' === ( $booking->status ?? '' ) ) { $until = max( $until, time() + max( 1, $buffer ) * MINUTE_IN_SECONDS ); }
    return array( $from, $until );
}

function yatoon_reservation_hold_expired( $booking, $now = null ) {
    $until = (string) ( $booking->hold_expires_at ?? '' );
    return 'pending' === $booking->status && '' !== $until && strtotime( $until . ' UTC' ) <= ( null === $now ? time() : $now );
}

/** Fail closed on database errors. Callers which save must hold reservation_capacity. */
function yatoon_reservation_occupants( $candidate, $exclude_id = 0 ) {
    global $wpdb;
    $interval = yatoon_reservation_interval( $candidate );
    if ( ! $interval ) { return new WP_Error( 'slot', __( 'Choose a valid reservation time.', 'yatoon-menu-online-ordering' ) ); }
    $from = wp_date( 'Y-m-d', $interval[0] - DAY_IN_SECONDS, wp_timezone() );
    $to = wp_date( 'Y-m-d', $interval[1], wp_timezone() );
    $default = (string) array_key_first( yatoon_parse_locations() );
    $location = (string) ( $candidate->location_key ?: $default );
    $wpdb->last_error = '';
    $rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}yatoon_reservations WHERE id<>%d AND (location_key=%s OR (%s=%s AND location_key='')) AND (status='seated' OR (reservation_date BETWEEN %s AND %s AND status IN ('pending','confirmed'))) ORDER BY reservation_date,reservation_time,id", $exclude_id, $location, $location, $default, $from, $to ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    if ( $wpdb->last_error ) { return new WP_Error( 'availability', __( 'Could not check table availability. Please try again.', 'yatoon-menu-online-ordering' ) ); }
    $out = array();
    foreach ( (array) $rows as $row ) {
        if ( yatoon_reservation_hold_expired( $row ) ) { continue; }
        $range = yatoon_reservation_interval( $row );
        if ( ! $range ) { return new WP_Error( 'availability', __( 'A reservation needs staff review before this time can be booked.', 'yatoon-menu-online-ordering' ) ); }
        // A seated guest remains at the table until staff explicitly complete the visit.
        if ( 'seated' === $row->status ) { $range[1] = max( $range[1], $interval[1] ); }
        if ( $range[0] < $interval[1] && $interval[0] < $range[1] ) { $row->yatoon_occupancy = $range; $out[] = $row; }
    }
    return $out;
}

/** Peak concurrent covers, not a sum of guests arriving in different non-overlapping periods. */
function yatoon_reservation_peak_guests( $candidate, $rows ) {
    $range = yatoon_reservation_interval( $candidate );
    $events = array( array( $range[0], (int) $candidate->party_size ), array( $range[1], -(int) $candidate->party_size ) );
    foreach ( $rows as $row ) {
        $r = $row->yatoon_occupancy;
        $events[] = array( max( $range[0], $r[0] ), (int) $row->party_size );
        $events[] = array( min( $range[1], $r[1] ), -(int) $row->party_size );
    }
    usort( $events, static function ( $a, $b ) { return $a[0] === $b[0] ? $a[1] <=> $b[1] : $a[0] <=> $b[0]; } );
    $load = 0; $peak = 0;
    foreach ( $events as $event ) { $load += $event[1]; $peak = max( $peak, $load ); }
    return $peak;
}

/** Find one table large enough for the whole stay. Existing assignments are never silently moved. */
function yatoon_reservation_allocate( $candidate, $exclude_id = 0, $wanted = null ) {
    $rows = yatoon_reservation_occupants( $candidate, $exclude_id );
    if ( is_wp_error( $rows ) ) { return $rows; }
    $limit = max( 0, (int) yatoon_setting( 'reservation_capacity_per_slot', 0 ) );
    if ( $limit && yatoon_reservation_peak_guests( $candidate, $rows ) > $limit ) {
        return new WP_Error( 'slot_full', __( 'Not enough seats are available for the full dining period. Choose another time.', 'yatoon-menu-online-ordering' ) );
    }
    $inventory = yatoon_reservation_table_inventory( (string) $candidate->location_key );
    $wanted = null === $wanted ? (string) ( $candidate->table_label ?? '' ) : trim( (string) $wanted );
    $key = yatoon_reservation_table_key( $wanted );
    if ( $inventory && '' !== $wanted && ! isset( $inventory[ $key ] ) ) {
        return new WP_Error( 'table', __( 'Choose a bookable table for this location.', 'yatoon-menu-online-ordering' ) );
    }
    if ( ! $inventory ) {
        $resolved = yatoon_resolve_table_label( $wanted );
        if ( is_wp_error( $resolved ) ) { return $resolved; }
        foreach ( $rows as $row ) {
            if ( '' !== $resolved && 0 === strcasecmp( $resolved, (string) $row->table_label ) ) {
                return new WP_Error( 'table_busy', __( 'That table is already reserved or occupied during this visit.', 'yatoon-menu-online-ordering' ) );
            }
        }
        return $resolved;
    }
    // Old unassigned bookings still consume real tables, using a conservative deterministic placement.
    $busy = array();
    foreach ( $rows as $row ) {
        if ( '' !== (string) $row->table_label ) {
            $table_key = yatoon_reservation_table_key( $row->table_label );
            if ( ! isset( $inventory[ $table_key ] ) ) { return new WP_Error( 'table_review', __( 'An existing reservation uses a table outside this location’s bookable list. Please contact the restaurant.', 'yatoon-menu-online-ordering' ) ); }
            $busy[ $table_key ] = true;
        }
    }
    uasort( $inventory, static function ( $a, $b ) { return $a['seats'] <=> $b['seats']; } );
    $unassigned = array_values( array_filter( $rows, static function ( $row ) { return '' === (string) $row->table_label; } ) );
    usort( $unassigned, static function ( $a, $b ) { return (int) $b->party_size <=> (int) $a->party_size; } );
    foreach ( $inventory as $k => $table ) {
        if ( '' !== $wanted && $k !== $key ) { continue; }
        if ( isset( $busy[ $k ] ) || $table['seats'] < (int) $candidate->party_size ) { continue; }
        $trial = $busy; $trial[ $k ] = true; $fits = true;
        foreach ( $unassigned as $old ) {
            $assigned = false;
            foreach ( $inventory as $other_key => $other ) {
                if ( ! isset( $trial[ $other_key ] ) && $other['seats'] >= (int) $old->party_size ) { $trial[ $other_key ] = true; $assigned = true; break; }
            }
            if ( ! $assigned ) { $fits = false; break; }
        }
        if ( $fits ) { return $table['label']; }
    }
    return new WP_Error( 'table_full', __( 'No table large enough for your party is free for the full visit. Please choose another time or contact us.', 'yatoon-menu-online-ordering' ) );
}

/** Snapshot timing for new requests, so changing settings does not shorten existing holds. */
function yatoon_reservation_request_fields() {
    $rules = yatoon_reservation_rules();
    return array( 'duration_minutes' => $rules['duration'], 'buffer_minutes' => $rules['buffer'], 'hold_expires_at' => $rules['hold'] ? gmdate( 'Y-m-d H:i:s', time() + $rules['hold'] * MINUTE_IN_SECONDS ) : null, 'booking_version' => 1, 'notification_version' => 1, 'notification_updated_at' => null );
}

/** Expiry is also checked synchronously during allocation; cron only finalizes status and notifications. */
function yatoon_reservation_expire_locked() {
    global $wpdb;
    $rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}yatoon_reservations WHERE status='pending' AND hold_expires_at IS NOT NULL AND hold_expires_at<=%s ORDER BY hold_expires_at LIMIT 100", gmdate( 'Y-m-d H:i:s' ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    if ( $wpdb->last_error ) { return false; }
    foreach ( (array) $rows as $row ) {
        if ( false === $wpdb->query( 'START TRANSACTION' ) ) { return false; }
        $ok = false;
        try {
            $saved = $wpdb->update( $wpdb->prefix . 'yatoon_reservations', array( 'status' => 'expired', 'table_label' => '', 'hold_expires_at' => null, 'updated_at' => gmdate( 'Y-m-d H:i:s' ), 'booking_version' => (int) $row->booking_version + 1, 'notification_version' => yatoon_reservation_notice_version( $row ) + 1, 'notification_updated_at' => gmdate( 'Y-m-d H:i:s' ) ), array( 'id' => $row->id, 'status' => 'pending', 'booking_version' => $row->booking_version ) );
            $ok = 1 === $saved && yatoon_queue_reservation_notifications( $row->id, 'expire' ) && false !== $wpdb->query( 'COMMIT' );
        } finally { if ( ! $ok ) { $wpdb->query( 'ROLLBACK' ); } }
        if ( ! $ok ) { return false; }
    }
    return true;
}

function yatoon_reservation_maintenance() {
    if ( ! yatoon_reservation_install_schema() ) { return; }
    $lock = yatoon_acquire_lock( 'reservation_capacity' );
    if ( is_wp_error( $lock ) ) { return; }
    global $wpdb;
    try {
        if ( ! yatoon_reservation_expire_locked() ) { return; }
        $minutes = yatoon_reservation_rules()['reminder'];
        if ( ! $minutes ) { return; }
        $today = wp_date( 'Y-m-d' ); $last = wp_date( 'Y-m-d', time() + $minutes * MINUTE_IN_SECONDS, wp_timezone() );
        $rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}yatoon_reservations WHERE status='confirmed' AND customer_email<>'' AND reservation_date BETWEEN %s AND %s ORDER BY reservation_date,reservation_time", $today, $last ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        foreach ( (array) $rows as $row ) {
            $slot = yatoon_reservation_slot_time( $row );
            $created = strtotime( ( $row->notification_updated_at ?? ( $row->updated_at ?: $row->created_at ) ) . ' UTC' );
            // A late confirmation gets one midpoint reminder rather than an immediate duplicate email.
            $due = $slot ? max( $slot->getTimestamp() - $minutes * MINUTE_IN_SECONDS, $created + max( 60, (int) ( ( $slot->getTimestamp() - $created ) / 2 ) ) ) : PHP_INT_MAX;
            if ( $slot && $slot->getTimestamp() > time() && time() >= $due ) {
                yatoon_queue_reservation_notifications( $row->id, 'remind' );
            }
        }
    } finally { yatoon_release_lock( $lock ); }
}
add_action( 'yatoon_reservation_tick', 'yatoon_reservation_maintenance' );
add_filter( 'cron_schedules', static function ( $schedules ) { $schedules['yatoon_reservations_5m'] = array( 'interval' => 300, 'display' => 'Yatoon reservation maintenance' ); return $schedules; } );
add_action( 'init', static function () { if ( ! wp_next_scheduled( 'yatoon_reservation_tick' ) ) { wp_schedule_event( time() + 60, 'yatoon_reservations_5m', 'yatoon_reservation_tick' ); } }, 20 );
