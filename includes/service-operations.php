<?php
/**
 * Service operations: reservation state machine, table service board and conflict-safe helpers.
 *
 * @package Yatoon_Menu
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Custom plugin tables need fresh reads and lock-protected writes.
defined( 'ABSPATH' ) || exit;

/* -------------------------------------------------------------------------
 * Reservations
 * ---------------------------------------------------------------------- */

/** Every reservation status with its staff-facing label. */
function yatoon_reservation_status_labels() {
	return array(
		'pending'   => __( 'Pending', 'yatoon-menu-online-ordering' ),
		'confirmed' => __( 'Confirmed', 'yatoon-menu-online-ordering' ),
		'seated'    => __( 'Seated', 'yatoon-menu-online-ordering' ),
		'completed' => __( 'Completed', 'yatoon-menu-online-ordering' ),
		'cancelled' => __( 'Cancelled', 'yatoon-menu-online-ordering' ),
		'no_show'   => __( 'No-show', 'yatoon-menu-online-ordering' ),
	);
}

/** Statuses that hold seats in a time slot. Cancelled and no-show bookings release them. */
function yatoon_reservation_counted_statuses() {
	return array( 'pending', 'confirmed', 'seated', 'completed' );
}

/** The only moves staff may make from each status. */
function yatoon_reservation_allowed_moves() {
	return array(
		'pending'   => array( 'confirmed', 'cancelled', 'seated' ),
		'confirmed' => array( 'seated', 'cancelled', 'no_show' ),
		'seated'    => array( 'completed', 'confirmed' ),
		'completed' => array(),
		'cancelled' => array( 'pending' ),
		'no_show'   => array( 'pending' ),
	);
}

function yatoon_reservation_can_manage() {
	return current_user_can( 'manage_options' ) || current_user_can( 'yatoon_manage_reservations' );
}

/** The booked moment in the restaurant timezone, or null for malformed rows. */
function yatoon_reservation_slot_time( $reservation ) {
	$date = (string) ( $reservation->reservation_date ?? '' );
	$time = (string) ( $reservation->reservation_time ?? '' );
	$slot = DateTimeImmutable::createFromFormat( '!Y-m-d H:i', $date . ' ' . $time, wp_timezone() );
	return $slot ?: null;
}

/**
 * Resolve a table name against the configured list (case-insensitive).
 *
 * Returns the canonical label, an empty string for no table, or a WP_Error for an unknown table.
 * When no table list is configured any label is accepted as free text.
 *
 * @param string $label Raw label.
 * @return string|WP_Error
 */
function yatoon_resolve_table_label( $label ) {
	$label = trim( sanitize_text_field( (string) $label ) );
	if ( '' === $label ) {
		return '';
	}
	if ( strlen( $label ) > 120 ) {
		return new WP_Error( 'invalid_table', __( 'That table name is too long.', 'yatoon-menu-online-ordering' ) );
	}
	$tables = yatoon_get_table_labels();
	if ( ! $tables ) {
		return $label;
	}
	foreach ( $tables as $table ) {
		if ( 0 === strcasecmp( $table, $label ) ) {
			return $table;
		}
	}
	// Forgive "5" or "table-5" for "Table 5" when typed by hand.
	$plain = static function ( $text ) {
		return preg_replace( '/[^\p{L}\p{N}]+/u', '', mb_strtolower( (string) $text ) );
	};
	$wanted = $plain( $label );
	foreach ( $tables as $table ) {
		$candidate = $plain( $table );
		if ( '' !== $wanted && ( $candidate === $wanted || $candidate === 'table' . $wanted ) ) {
			return $table;
		}
	}
	return new WP_Error( 'invalid_table', __( 'That table is not in your table list.', 'yatoon-menu-online-ordering' ) );
}

/**
 * Validate a reservation date/time against hours, closures, configured slots and the booking horizon.
 *
 * @param string $date YYYY-MM-DD.
 * @param string $time HH:MM.
 * @return true|WP_Error
 */
function yatoon_reservation_validate_slot( $date, $time ) {
	$requested = DateTimeImmutable::createFromFormat( '!Y-m-d H:i', $date . ' ' . $time, wp_timezone() );
	if ( ! $requested || $requested->format( 'Y-m-d H:i' ) !== $date . ' ' . $time || $requested <= yatoon_service_now() || '' !== yatoon_closed_message_on_date( $date ) || ! yatoon_service_open_at( $requested ) ) {
		return new WP_Error( 'slot', __( 'Please choose an available future reservation time.', 'yatoon-menu-online-ordering' ) );
	}
	$slots = array_filter( array_map( 'trim', explode( ',', (string) yatoon_setting( 'reservation_slots', '17:00,17:30,18:00,18:30,19:00,19:30,20:00' ) ) ) );
	if ( ! in_array( $time, $slots, true ) ) {
		return new WP_Error( 'slot', __( 'Please choose a configured reservation time.', 'yatoon-menu-online-ordering' ) );
	}
	$days = max( 1, (int) apply_filters( 'yatoon_reservation_max_days', 90 ) );
	if ( $requested > yatoon_service_now()->modify( '+' . $days . ' days' ) ) {
		return new WP_Error( 'slot', __( 'That date is too far ahead. Please choose a nearer date or contact the restaurant.', 'yatoon-menu-online-ordering' ) );
	}
	return true;
}

/**
 * Move a reservation to a new status. Must only be called with the reservation lock NOT held.
 *
 * Handles capacity re-checks when a released booking is reopened, stale-screen conflicts,
 * table assignment and sends each customer email exactly once per real transition.
 *
 * @param int    $id     Reservation ID.
 * @param string $status Target status.
 * @param array  $args   expected (status the screen last saw), table_label.
 * @return array|WP_Error
 */
function yatoon_reservation_apply_transition( $id, $status, $args = array() ) {
	$id       = absint( $id );
	$status   = sanitize_key( $status );
	$labels   = yatoon_reservation_status_labels();
	$expected = sanitize_key( $args['expected'] ?? '' );
	$table_in = array_key_exists( 'table_label', $args ) ? (string) $args['table_label'] : null;
	if ( ! $id || ! isset( $labels[ $status ] ) ) {
		return new WP_Error( 'invalid', __( 'Invalid reservation update.', 'yatoon-menu-online-ordering' ) );
	}
	$lock = yatoon_acquire_lock( 'reservation_capacity' );
	if ( is_wp_error( $lock ) ) {
		return $lock;
	}
	global $wpdb;
	$table   = $wpdb->prefix . 'yatoon_reservations';
	$outcome = null;
	$committed = false;
	$transaction = false;
	try {
		$res = yatoon_get_reservation( $id );
		if ( ! $res ) {
			return new WP_Error( 'missing', __( 'Reservation not found.', 'yatoon-menu-online-ordering' ) );
		}
		$from = (string) $res->status;
		if ( '' !== $expected && $expected !== $from ) {
			/* translators: %s: current reservation status */
			return new WP_Error( 'conflict', sprintf( __( 'Someone else just changed this reservation to “%s”. The list was refreshed; check it and try again.', 'yatoon-menu-online-ordering' ), $labels[ $from ] ?? $from ), array( 'status' => $from ) );
		}
		if ( $from === $status ) {
			// Repeat click, double tap or second terminal: nothing changes and nobody is emailed again.
			return array(
				'status'      => $status,
				'label'       => $labels[ $status ],
				'table_label' => (string) ( $res->table_label ?? '' ),
				'unchanged'   => true,
			);
		}
		$moves = yatoon_reservation_allowed_moves();
		if ( ! in_array( $status, $moves[ $from ] ?? array(), true ) ) {
			/* translators: 1: current status, 2: requested status */
			return new WP_Error( 'transition', sprintf( __( 'A %1$s reservation cannot be changed to %2$s.', 'yatoon-menu-online-ordering' ), strtolower( $labels[ $from ] ?? $from ), strtolower( $labels[ $status ] ) ), array( 'status' => $from ) );
		}

		// Reopening a released booking takes seats again, so the slot must still exist and have room.
		$counted  = yatoon_reservation_counted_statuses();
		$entering = ! in_array( $from, $counted, true ) && in_array( $status, $counted, true );
		if ( $entering ) {
			$valid = yatoon_reservation_validate_slot( (string) $res->reservation_date, (string) $res->reservation_time );
			if ( is_wp_error( $valid ) ) { return $valid; }
			$slot = yatoon_reservation_slot_time( $res );
			if ( ! $slot || $slot < yatoon_service_now()->modify( '-30 minutes' ) ) {
				return new WP_Error( 'slot_past', __( 'This reservation time has already passed. Ask the guest to book a new time.', 'yatoon-menu-online-ordering' ) );
			}
			if ( '' !== yatoon_closed_message_on_date( (string) $res->reservation_date ) ) {
				return new WP_Error( 'slot_closed', __( 'The restaurant is closed on this date, so the booking cannot be reopened.', 'yatoon-menu-online-ordering' ) );
			}
			$capacity = (int) yatoon_setting( 'reservation_capacity_per_slot', 0 );
			if ( $capacity > 0 && yatoon_reservation_slot_guest_count( $res->reservation_date, $res->reservation_time, $res->location_key, $id ) + (int) $res->party_size > $capacity ) {
				/* translators: %d: guests per time slot limit */
				return new WP_Error( 'slot_full', sprintf( __( 'That time is now full (limit %d guests). Cancel or move another booking first.', 'yatoon-menu-online-ordering' ), $capacity ) );
			}
		}

		$data = array(
			'status'     => $status,
			'updated_at' => gmdate( 'Y-m-d H:i:s' ),
		);
		if ( in_array( $status, array( 'confirmed', 'seated' ), true ) ) {
			$label = null === $table_in ? (string) ( $res->table_label ?? '' ) : $table_in;
			$label = yatoon_resolve_table_label( $label );
			if ( is_wp_error( $label ) ) {
				return $label;
			}
			if ( 'seated' === $status && '' !== $label ) {
				// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name is built from $wpdb->prefix; all values are bound with placeholders.
				$default_location = (string) array_key_first( yatoon_parse_locations() );
				$location_key = $res->location_key ?: $default_location;
				$clash = $wpdb->get_var( $wpdb->prepare( "SELECT reservation_number FROM `{$table}` WHERE status='seated' AND id<>%d AND (location_key=%s OR (%s=%s AND location_key='')) AND LOWER(table_label)=LOWER(%s) LIMIT 1", $id, $location_key, $location_key, $default_location, $label ) ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				if ( $clash ) {
					/* translators: 1: table name, 2: reservation number */
					return new WP_Error( 'table_busy', sprintf( __( '%1$s is already taken by seated reservation #%2$s. Choose another table or complete that booking first.', 'yatoon-menu-online-ordering' ), $label, $clash ) );
				}
			}
			$data['table_label'] = $label;
			if ( 'seated' === $status ) {
				$data['seated_at'] = gmdate( 'Y-m-d H:i:s' );
			} elseif ( 'seated' === $from ) {
				$data['seated_at'] = null;
			}
		} elseif ( 'completed' !== $status ) {
			$data['table_label'] = '';
			$data['seated_at']   = null;
		}

		if ( false === $wpdb->query( 'START TRANSACTION' ) ) { return new WP_Error( 'save', __( 'Could not save your reservation. Please try again.', 'yatoon-menu-online-ordering' ) ); }
		$transaction = true;
		$saved = $wpdb->update( $table, $data, array( 'id' => $id, 'status' => $from ) );
		if ( 1 !== $saved ) {
			$now = yatoon_get_reservation( $id );
			return new WP_Error( 'conflict', __( 'The reservation changed while you were saving. The list was refreshed; check it and try again.', 'yatoon-menu-online-ordering' ), array( 'status' => $now ? (string) $now->status : $from ) );
		}
		$notice = 'confirmed' === $status ? 'confirm' : ( 'cancelled' === $status ? 'cancel' : '' );
		if ( ( $notice && ! yatoon_queue_reservation_notifications( $id, $notice ) ) || false === $wpdb->query( 'COMMIT' ) ) { return new WP_Error( 'save', __( 'Could not save the reservation and its notification. Please try again.', 'yatoon-menu-online-ordering' ) ); }
		$committed = true;
		$outcome = array(
			'notification_queued' => (bool) $notice,
			'status'      => $status,
			'label'       => $labels[ $status ],
			'table_label' => (string) ( $data['table_label'] ?? ( $res->table_label ?? '' ) ),
			'unchanged'   => false,
		);
	} finally {
		if ( $transaction && ! $committed ) { $wpdb->query( 'ROLLBACK' ); }
		yatoon_release_lock( $lock );
	}
	return $outcome;
}

/** Staff-facing wrapper that enforces the reservation capability. */
function yatoon_reservation_transition( $id, $status, $args = array() ) {
	if ( ! yatoon_reservation_can_manage() ) {
		return new WP_Error( 'forbidden', __( 'You cannot update reservations.', 'yatoon-menu-online-ordering' ) );
	}
	return yatoon_reservation_apply_transition( $id, $status, $args );
}

/** Guests already booked per slot for a date and location, keyed by HH:MM. */
function yatoon_reservation_slot_loads( $date, $location_key ) {
	global $wpdb;
	$table  = $wpdb->prefix . 'yatoon_reservations';
	$counts = array_map( 'sanitize_key', yatoon_reservation_counted_statuses() );
	$in     = "'" . implode( "','", $counts ) . "'";
	// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name is built from $wpdb->prefix; all values are bound with placeholders.
	$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT reservation_time, COALESCE(SUM(party_size),0) AS guests FROM `{$table}` WHERE reservation_date=%s AND location_key=%s AND status IN ({$in}) GROUP BY reservation_time", $date, $location_key ) ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$loads  = array();
	foreach ( (array) $rows as $row ) {
		$loads[ (string) $row->reservation_time ] = (int) $row->guests;
	}
	return $loads;
}

/** Public: which configured times can still take this party. Exposes availability only, never counts. */
function yatoon_ajax_reservation_slots() {
	check_ajax_referer( 'yatoon_order_nonce', 'nonce' );
	if ( ! yatoon_security_rate_limit( 'reservation_slots', 40, MINUTE_IN_SECONDS ) ) {
		wp_send_json_error( __( 'Please wait a moment before checking times again.', 'yatoon-menu-online-ordering' ) );
	}
	$date = sanitize_text_field( wp_unslash( $_POST['reservation_date'] ?? '' ) );
	$party = max( 1, (int) sanitize_text_field( wp_unslash( $_POST['party_size'] ?? 1 ) ) );
	$location = yatoon_get_location( sanitize_key( wp_unslash( $_POST['location_key'] ?? '' ) ) );
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
		wp_send_json_error( __( 'Choose a date first.', 'yatoon-menu-online-ordering' ) );
	}
	$capacity = (int) yatoon_setting( 'reservation_capacity_per_slot', 0 );
	$loads    = $capacity > 0 ? yatoon_reservation_slot_loads( $date, (string) ( $location['key'] ?? '' ) ) : array();
	$slots    = array_filter( array_map( 'trim', explode( ',', (string) yatoon_setting( 'reservation_slots', '17:00,17:30,18:00,18:30,19:00,19:30,20:00' ) ) ) );
	$out      = array();
	foreach ( $slots as $slot ) {
		$ok = true === yatoon_reservation_validate_slot( $date, $slot );
		if ( $ok && $capacity > 0 && ( $loads[ $slot ] ?? 0 ) + $party > $capacity ) {
			$ok = false;
		}
		$out[] = array( 'time' => $slot, 'available' => $ok );
	}
	wp_send_json_success( array( 'slots' => $out ) );
}
add_action( 'wp_ajax_yatoon_reservation_slots', 'yatoon_ajax_reservation_slots' );
add_action( 'wp_ajax_nopriv_yatoon_reservation_slots', 'yatoon_ajax_reservation_slots' );

/** Tell the restaurant a request arrived; customers are emailed, but staff were not. */
function yatoon_reservation_notify_staff( $reservation ) {
	$to = (string) yatoon_setting( 'restaurant_email', '' );
	if ( ! $to || ! is_email( $to ) || ! apply_filters( 'yatoon_reservation_staff_alert', true, $reservation ) ) {
		return false;
	}
	$when    = wp_date( get_option( 'date_format', 'M j' ), strtotime( $reservation->reservation_date . ' 12:00:00' ), wp_timezone() ) . ' ' . $reservation->reservation_time;
	/* translators: 1: reservation number, 2: guests, 3: date and time */
	$subject = sprintf( __( 'New reservation request #%1$s: %2$d guests, %3$s', 'yatoon-menu-online-ordering' ), $reservation->reservation_number, (int) $reservation->party_size, $when );
	$lines   = array(
		$subject,
		'',
		__( 'Name: ', 'yatoon-menu-online-ordering' ) . $reservation->customer_name,
		__( 'Phone: ', 'yatoon-menu-online-ordering' ) . $reservation->customer_phone,
	);
	if ( $reservation->customer_email ) {
		$lines[] = __( 'Email: ', 'yatoon-menu-online-ordering' ) . $reservation->customer_email;
	}
	if ( $reservation->location_name ) {
		$lines[] = __( 'Location: ', 'yatoon-menu-online-ordering' ) . $reservation->location_name;
	}
	if ( $reservation->notes ) {
		$lines[] = __( 'Notes: ', 'yatoon-menu-online-ordering' ) . $reservation->notes;
	}
	$lines[] = '';
	$lines[] = __( 'Confirm or decline: ', 'yatoon-menu-online-ordering' ) . admin_url( 'admin.php?page=yatoon-menu-reservations' );
	return wp_mail( $to, $subject, implode( "\n", $lines ) );
}

/** Reservations for an admin view. */
function yatoon_get_reservations_for_view( $view = 'upcoming', $limit = 300 ) {
	global $wpdb;
	$table = $wpdb->prefix . 'yatoon_reservations';
	$today = wp_date( 'Y-m-d' );
	$limit = max( 1, min( 500, (int) $limit ) );
	switch ( $view ) {
		case 'today':
			$sql = $wpdb->prepare( "SELECT * FROM `{$table}` WHERE reservation_date=%s ORDER BY reservation_time ASC, id ASC LIMIT %d", $today, $limit ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			break;
		case 'closed':
			$sql = $wpdb->prepare( "SELECT * FROM `{$table}` WHERE reservation_date<%s OR status IN ('completed','cancelled','no_show') ORDER BY reservation_date DESC, reservation_time DESC LIMIT %d", $today, $limit ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			break;
		case 'all':
			$sql = $wpdb->prepare( "SELECT * FROM `{$table}` ORDER BY reservation_date DESC, reservation_time DESC LIMIT %d", $limit ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			break;
		default:
			$sql = $wpdb->prepare( "SELECT * FROM `{$table}` WHERE reservation_date>=%s AND status IN ('pending','confirmed','seated') ORDER BY reservation_date ASC, reservation_time ASC, id ASC LIMIT %d", $today, $limit ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}
	// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name is built from $wpdb->prefix; all values are bound with placeholders.
	return (array) $wpdb->get_results( $sql ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.NotPrepared
}

function yatoon_reservations_pending_count() {
	global $wpdb;
	$table = $wpdb->prefix . 'yatoon_reservations';
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$table}` WHERE status='pending' AND reservation_date>=%s", wp_date( 'Y-m-d' ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}

add_action( 'wp_ajax_yatoon_update_reservation_status', 'yatoon_ajax_update_reservation_status' );
function yatoon_ajax_update_reservation_status() {
	check_ajax_referer( 'yatoon_admin_nonce', 'nonce' );
	$result = yatoon_reservation_transition(
		absint( $_POST['reservation_id'] ?? 0 ),
		sanitize_key( wp_unslash( $_POST['status'] ?? '' ) ),
		array(
			'expected'    => sanitize_key( wp_unslash( $_POST['from'] ?? '' ) ),
			'table_label' => isset( $_POST['table_label'] ) ? sanitize_text_field( wp_unslash( $_POST['table_label'] ) ) : null,
		)
	);
	if ( is_wp_error( $result ) ) {
		$data = $result->get_error_data();
		wp_send_json_error( array( 'message' => $result->get_error_message(), 'code' => $result->get_error_code(), 'status' => is_array( $data ) ? ( $data['status'] ?? '' ) : '' ) );
	}
	wp_send_json_success( $result );
}

/** Reservations admin screen: views, per-slot load, table assignment and error feedback. */
function yatoon_admin_reservations_page() {
	if ( ! yatoon_reservation_can_manage() ) {
		return;
	}
	$view = sanitize_key( wp_unslash( $_GET['view'] ?? 'upcoming' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( ! in_array( $view, array( 'today', 'upcoming', 'closed', 'all' ), true ) ) {
		$view = 'upcoming';
	}
	$labels       = yatoon_reservation_status_labels();
	$reservations = yatoon_get_reservations_for_view( $view );
	$tables       = yatoon_get_table_labels();
	$capacity     = (int) yatoon_setting( 'reservation_capacity_per_slot', 0 );
	$pending      = yatoon_reservations_pending_count();
	$views        = array(
		'today'    => __( 'Today', 'yatoon-menu-online-ordering' ),
		'upcoming' => __( 'Upcoming', 'yatoon-menu-online-ordering' ),
		'closed'   => __( 'Past & closed', 'yatoon-menu-online-ordering' ),
		'all'      => __( 'All', 'yatoon-menu-online-ordering' ),
	);
	$actions      = array(
		'pending'   => array( 'confirmed' => __( 'Confirm', 'yatoon-menu-online-ordering' ), 'seated' => __( 'Seat now', 'yatoon-menu-online-ordering' ), 'cancelled' => __( 'Decline', 'yatoon-menu-online-ordering' ) ),
		'confirmed' => array( 'seated' => __( 'Seat guests', 'yatoon-menu-online-ordering' ), 'no_show' => __( 'No-show', 'yatoon-menu-online-ordering' ), 'cancelled' => __( 'Cancel', 'yatoon-menu-online-ordering' ) ),
		'seated'    => array( 'completed' => __( 'Complete', 'yatoon-menu-online-ordering' ), 'confirmed' => __( 'Undo seating', 'yatoon-menu-online-ordering' ) ),
		'completed' => array(),
		'cancelled' => array( 'pending' => __( 'Reopen', 'yatoon-menu-online-ordering' ) ),
		'no_show'   => array( 'pending' => __( 'Reopen', 'yatoon-menu-online-ordering' ) ),
	);
	$loads_cache  = array();
	?>
	<div class="wrap yatoon-wrap yatoon-reservations-admin">
	  <h1><?php esc_html_e( 'Reservations', 'yatoon-menu-online-ordering' ); ?></h1>
	  <?php yatoon_reservation_notification_panel(); ?>
	  <nav class="yatoon-manager-tabs" aria-label="<?php esc_attr_e( 'Reservation views', 'yatoon-menu-online-ordering' ); ?>">
		<?php foreach ( $views as $slug => $text ) : ?>
		  <a class="<?php echo $slug === $view ? 'is-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( array( 'page' => 'yatoon-menu-reservations', 'view' => $slug ), admin_url( 'admin.php' ) ) ); ?>"><?php echo esc_html( $text ); ?><?php echo ( 'upcoming' === $slug && $pending ) ? ' <span class="awaiting-mod">' . (int) $pending . '</span>' : ''; ?></a>
		<?php endforeach; ?>
	  </nav>
	  <div class="yatoon-card">
		<p class="description"><?php echo wp_kses( __( 'Add <code>[yatoon_reservations]</code> to any page to collect table requests.', 'yatoon-menu-online-ordering' ), array( 'code' => array() ) ); ?></p>
		<p id="yatoon-res-message" class="yatoon-res-message" role="status" aria-live="polite" hidden></p>
		<?php if ( ! $reservations ) : ?><p><?php esc_html_e( 'No reservations in this view.', 'yatoon-menu-online-ordering' ); ?></p><?php endif; ?>
		<?php
		$current_day = '';
		foreach ( $reservations as $reservation ) :
			$day = (string) $reservation->reservation_date;
			if ( $day !== $current_day ) {
				$current_day = $day;
				echo '<h3 class="yatoon-res-day">' . esc_html( wp_date( 'l, M j', strtotime( $day . ' 12:00:00' ), wp_timezone() ) ) . '</h3>';
			}
			$key = $day . '|' . $reservation->location_key;
			if ( $capacity > 0 && ! isset( $loads_cache[ $key ] ) ) {
				$loads_cache[ $key ] = yatoon_reservation_slot_loads( $day, (string) $reservation->location_key );
			}
			$load = $capacity > 0 ? ( $loads_cache[ $key ][ $reservation->reservation_time ] ?? 0 ) : 0;
			$status = (string) $reservation->status;
			?>
		  <div class="yatoon-res-row yatoon-res-<?php echo esc_attr( sanitize_html_class( $status ) ); ?>" data-id="<?php echo (int) $reservation->id; ?>" data-status="<?php echo esc_attr( $status ); ?>">
			<div>
			  <strong>#<?php echo esc_html( $reservation->reservation_number ); ?></strong>
			  <span class="yatoon-status-<?php echo esc_attr( $status ); ?>"><?php echo esc_html( $labels[ $status ] ?? ucfirst( $status ) ); ?></span>
			  <div>
				<strong><?php echo esc_html( $reservation->reservation_time ); ?></strong> ·
				<?php echo esc_html( sprintf( /* translators: %d: guests */ _n( '%d guest', '%d guests', (int) $reservation->party_size, 'yatoon-menu-online-ordering' ), (int) $reservation->party_size ) ); ?>
				<?php if ( $reservation->location_name ) : ?> | <?php echo esc_html( $reservation->location_name ); ?><?php endif; ?>
				<?php if ( $capacity > 0 ) : ?> | <small><?php echo esc_html( sprintf( /* translators: 1: booked guests, 2: limit */ __( 'Slot load %1$d/%2$d', 'yatoon-menu-online-ordering' ), $load, $capacity ) ); ?></small><?php endif; ?>
				<?php if ( ! empty( $reservation->table_label ) ) : ?> | <strong><?php echo esc_html( yatoon_format_table_label( $reservation->table_label ) ); ?></strong><?php endif; ?>
			  </div>
			  <div><?php echo esc_html( $reservation->customer_name ); ?>
				<?php if ( $reservation->customer_phone ) : ?><a href="tel:<?php echo esc_attr( preg_replace( '/[^0-9+]/', '', (string) $reservation->customer_phone ) ); ?>"><?php echo esc_html( $reservation->customer_phone ); ?></a><?php endif; ?>
				<?php if ( $reservation->customer_email ) : ?><a href="mailto:<?php echo esc_attr( $reservation->customer_email ); ?>"><?php echo esc_html( $reservation->customer_email ); ?></a><?php endif; ?>
			  </div>
			  <?php if ( $reservation->notes ) : ?><em><?php echo esc_html( $reservation->notes ); ?></em><?php endif; ?>
			</div>
			<div class="yatoon-order-actions">
			  <?php if ( in_array( $status, array( 'pending', 'confirmed' ), true ) ) : ?>
				<?php if ( $tables ) : ?>
				  <label class="screen-reader-text" for="yatoon-res-table-<?php echo (int) $reservation->id; ?>"><?php esc_html_e( 'Table', 'yatoon-menu-online-ordering' ); ?></label>
				  <select class="yatoon-res-table" id="yatoon-res-table-<?php echo (int) $reservation->id; ?>"><option value=""><?php esc_html_e( 'Table…', 'yatoon-menu-online-ordering' ); ?></option><?php foreach ( $tables as $label ) : ?><option value="<?php echo esc_attr( $label ); ?>" <?php selected( strtolower( (string) $reservation->table_label ), strtolower( $label ) ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select>
				<?php else : ?>
				  <input type="text" class="yatoon-res-table" maxlength="120" placeholder="<?php echo esc_attr__( 'Table (optional)', 'yatoon-menu-online-ordering' ); ?>" value="<?php echo esc_attr( (string) $reservation->table_label ); ?>" aria-label="<?php echo esc_attr__( 'Table', 'yatoon-menu-online-ordering' ); ?>">
				<?php endif; ?>
			  <?php endif; ?>
			  <?php foreach ( ( $actions[ $status ] ?? array() ) as $next => $text ) : ?>
				<button type="button" class="button <?php echo 'confirmed' === $next && 'pending' === $status ? 'button-primary ' : ( 'cancelled' === $next ? 'yatoon-del-btn ' : '' ); ?>yatoon-res-status-btn" data-status="<?php echo esc_attr( $next ); ?>"><?php echo esc_html( $text ); ?></button>
			  <?php endforeach; ?>
			</div>
		  </div>
		<?php endforeach; ?>
	  </div>
	</div>
	<script>
	jQuery(function($){
	  var msg = $('#yatoon-res-message');
	  function say(text, bad){ msg.text(text).toggleClass('notice notice-error', !!bad).prop('hidden', !text); }
	  $('.yatoon-res-status-btn').on('click', function(){
		var btn = $(this), row = btn.closest('.yatoon-res-row'), next = btn.data('status');
		if (next === 'cancelled' && !window.confirm(<?php echo wp_json_encode( __( 'Cancel this reservation? The guest will be emailed.', 'yatoon-menu-online-ordering' ) ); ?>)) { return; }
		if (next === 'no_show' && !window.confirm(<?php echo wp_json_encode( __( 'Mark this booking as a no-show? Its seats are released.', 'yatoon-menu-online-ordering' ) ); ?>)) { return; }
		var data = {action:'yatoon_update_reservation_status', nonce:yatoonAdmin.nonce, reservation_id:row.data('id'), status:next, from:row.data('status')};
		var table = row.find('.yatoon-res-table');
		if (table.length && (next === 'seated' || next === 'confirmed')) { data.table_label = table.val(); }
		row.find('button').prop('disabled', true);
		say('', false);
		$.post(yatoonAdmin.ajaxurl, data).done(function(res){
		  if (res && res.success) { window.location.reload(); return; }
		  var info = (res && res.data) || {};
		  say(info.message || <?php echo wp_json_encode( __( 'The reservation could not be updated.', 'yatoon-menu-online-ordering' ) ); ?>, true);
		  if (info.code === 'conflict') { window.setTimeout(function(){ window.location.reload(); }, 2500); return; }
		  row.find('button').prop('disabled', false);
		}).fail(function(){
		  say(<?php echo wp_json_encode( __( 'Could not reach the server. Check your connection and try again.', 'yatoon-menu-online-ordering' ) ); ?>, true);
		  row.find('button').prop('disabled', false);
		});
	  });
	});
	</script>
	<?php
}

/* -------------------------------------------------------------------------
 * Orders list views
 * ---------------------------------------------------------------------- */

/** Orders for the admin list: active work first so a busy night never buries open tickets. */
function yatoon_get_orders_for_view( $view = 'active', $limit = 100 ) {
	global $wpdb;
	$table = $wpdb->prefix . 'yatoon_orders';
	$limit = max( 1, min( 300, (int) $limit ) );
	if ( 'active' === $view ) {
		$sql = $wpdb->prepare( "SELECT * FROM `{$table}` WHERE status IN ('new','preparing','ready','payment_attention') ORDER BY created_at ASC, id ASC LIMIT %d", $limit ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	} elseif ( 'done' === $view ) {
		$sql = $wpdb->prepare( "SELECT * FROM `{$table}` WHERE status IN ('done','cancelled') ORDER BY created_at DESC, id DESC LIMIT %d", $limit ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	} else {
		return yatoon_get_orders( $limit );
	}
	// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name is built from $wpdb->prefix; all values are bound with placeholders.
	return array_map( 'yatoon_prepare_order', (array) $wpdb->get_results( $sql ) ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.NotPrepared
}
