<?php
/** Shared state transitions and explicit, version-checked reassignment.
 * @package Yatoon_Menu
 */
// phpcs:disable WordPress.DB.DirectDatabaseQuery -- State changes and notifications commit atomically in custom tables.
defined( 'ABSPATH' ) || exit;

function yatoon_reservation_change_state( $id, $status, $args = array() ) {
    $id = absint( $id ); $status = sanitize_key( $status );
    $labels = yatoon_reservation_status_labels();
    if ( ! $id || ! isset( $labels[ $status ] ) || ! yatoon_reservation_install_schema() ) { return new WP_Error( 'invalid', __( 'Reservation services are unavailable. Please try again.', 'yatoon-menu-online-ordering' ) ); }
    $lock = yatoon_acquire_lock( 'reservation_capacity' );
    if ( is_wp_error( $lock ) ) { return $lock; }
    global $wpdb; $transaction = false; $committed = false;
    try {
        if ( ! yatoon_reservation_expire_locked() ) { return new WP_Error( 'save', __( 'Could not refresh reservation availability.', 'yatoon-menu-online-ordering' ) ); }
        $row = yatoon_get_reservation( $id );
        if ( ! $row ) { return new WP_Error( 'missing', __( 'Reservation not found.', 'yatoon-menu-online-ordering' ) ); }
        if ( yatoon_reservation_hold_expired( $row ) ) { return new WP_Error( 'expired', __( 'This request expired. Refresh the list and reopen it if seats are still available.', 'yatoon-menu-online-ordering' ) ); }
        $from = (string) $row->status;
        $expected = sanitize_key( $args['expected'] ?? '' );
        $version = (int) ( $row->booking_version ?? 1 );
        if ( ( '' !== $expected && $from !== $expected ) || ( isset( $args['expected_version'] ) && $version !== (int) $args['expected_version'] ) ) {
            return new WP_Error( 'conflict', __( 'The reservation changed. Refresh the list before trying again.', 'yatoon-menu-online-ordering' ), array( 'status' => $from ) );
        }
        $wanted = isset( $args['table_label'] ) ? trim( (string) $args['table_label'] ) : null;
        $moving = $from === $status && null !== $wanted && 0 !== strcasecmp( $wanted, (string) $row->table_label );
        if ( $from === $status && ! $moving ) { return array( 'status' => $from, 'label' => $labels[ $from ], 'table_label' => $row->table_label, 'booking_version' => $version, 'unchanged' => true ); }
        if ( $moving && ! in_array( $status, array( 'confirmed', 'seated' ), true ) ) { return new WP_Error( 'transition', __( 'Only confirmed or seated reservations can change tables.', 'yatoon-menu-online-ordering' ) ); }
        $moves = yatoon_reservation_allowed_moves();
        if ( ! $moving && ! in_array( $status, $moves[ $from ] ?? array(), true ) ) { return new WP_Error( 'transition', __( 'That reservation status change is not allowed.', 'yatoon-menu-online-ordering' ) ); }
        $active = array( 'pending', 'confirmed', 'seated' );
        if ( ( ! in_array( $from, $active, true ) && in_array( $status, $active, true ) ) || ( 'pending' === $from && 'confirmed' === $status ) ) {
            $valid = yatoon_reservation_validate_slot( $row->reservation_date, $row->reservation_time );
            if ( is_wp_error( $valid ) ) { return $valid; }
        }
        $data = array( 'status' => $status, 'updated_at' => gmdate( 'Y-m-d H:i:s' ), 'booking_version' => $version + 1 );
        $data['notification_version'] = yatoon_reservation_notice_version( $row ) + ( $moving ? 0 : 1 );
        $data['notification_updated_at'] = $moving ? ( $row->notification_updated_at ?? ( $row->updated_at ?: $row->created_at ) ) : $data['updated_at'];
        if ( in_array( $status, $active, true ) ) {
            $candidate = clone $row; $candidate->status = $status;
            if ( 'seated' === $status && 'seated' !== $from ) { $candidate->seated_at = gmdate( 'Y-m-d H:i:s' ); }
            $assignment = yatoon_reservation_allocate( $candidate, $id, $wanted );
            if ( is_wp_error( $assignment ) ) { return $assignment; }
            $data['table_label'] = $assignment;
            $data['seated_at'] = 'seated' === $status ? ( $candidate->seated_at ?: gmdate( 'Y-m-d H:i:s' ) ) : null;
            $fields = yatoon_reservation_request_fields();
            $data['hold_expires_at'] = 'pending' === $status ? $fields['hold_expires_at'] : null;
        } else {
            $data['hold_expires_at'] = null;
            if ( 'completed' !== $status ) { $data['table_label'] = ''; $data['seated_at'] = null; }
        }
        if ( false === $wpdb->query( 'START TRANSACTION' ) ) { return new WP_Error( 'save', __( 'Could not save your reservation. Please try again.', 'yatoon-menu-online-ordering' ) ); }
        $transaction = true;
        $saved = $wpdb->update( $wpdb->prefix . 'yatoon_reservations', $data, array( 'id' => $id, 'status' => $from, 'booking_version' => $version ) );
        $event = $moving ? '' : ( array( 'confirmed' => 'confirm', 'pending' => 'request', 'cancelled' => 'cancel' )[ $status ] ?? '' );
        if ( 1 !== $saved || ( $event && ! yatoon_queue_reservation_notifications( $id, $event ) ) || false === $wpdb->query( 'COMMIT' ) ) { return new WP_Error( 'save', __( 'Could not save the reservation and its notification. Please try again.', 'yatoon-menu-online-ordering' ) ); }
        $committed = true;
        return array( 'status' => $status, 'label' => $labels[ $status ], 'table_label' => $data['table_label'] ?? $row->table_label, 'booking_version' => $version + 1, 'notification_queued' => (bool) $event, 'unchanged' => false );
    } finally {
        if ( $transaction && ! $committed ) { $wpdb->query( 'ROLLBACK' ); }
        yatoon_release_lock( $lock );
    }
}

add_action( 'wp_ajax_yatoon_reassign_reservation_table', static function () {
    check_ajax_referer( 'yatoon_admin_nonce', 'nonce' );
    if ( ! yatoon_reservation_can_manage() ) { wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'yatoon-menu-online-ordering' ) ) ); }
    $version = isset( $_POST['booking_version'] ) && is_scalar( $_POST['booking_version'] ) ? absint( $_POST['booking_version'] ) : 0;
    $status = isset( $_POST['from'] ) && is_scalar( $_POST['from'] ) ? sanitize_key( wp_unslash( $_POST['from'] ) ) : '';
    if ( ! $version || ! in_array( $status, array( 'confirmed', 'seated' ), true ) ) { wp_send_json_error( array( 'message' => __( 'Refresh the list before changing tables.', 'yatoon-menu-online-ordering' ) ) ); }
    $id = isset( $_POST['reservation_id'] ) && is_scalar( $_POST['reservation_id'] ) ? absint( $_POST['reservation_id'] ) : 0;
    $label = isset( $_POST['table_label'] ) && is_scalar( $_POST['table_label'] ) ? sanitize_text_field( wp_unslash( $_POST['table_label'] ) ) : '';
    $result = yatoon_reservation_transition( $id, $status, array( 'expected' => $status, 'expected_version' => $version, 'table_label' => $label ) );
    if ( is_wp_error( $result ) ) { wp_send_json_error( array( 'message' => $result->get_error_message(), 'code' => $result->get_error_code() ) ); }
    wp_send_json_success( $result );
} );
