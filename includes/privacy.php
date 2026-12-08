<?php
/**
 * Personal data export and erasure for orders, reservations and customer accounts,
 * plus suggested privacy policy text (Tools > Export/Erase Personal Data).
 *
 * Erasure anonymizes finished records instead of deleting them, so sales totals and
 * tax records stay intact. Orders and reservations still in progress are kept and
 * reported as retained until they are finished.
 */
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live plugin tables; privacy tools must not read cached rows.
defined( 'ABSPATH' ) || exit;

const YATOON_PRIVACY_PAGE_SIZE = 50;

function yatoon_privacy_user_id( $email ) {
	$user = get_user_by( 'email', $email );
	return $user ? (int) $user->ID : 0;
}

function yatoon_privacy_table_exists( $suffix ) {
	global $wpdb;
	$table = $wpdb->prefix . $suffix;
	return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) === $table;
}

/** Orders that belong to an email address, either by contact email or by the matching account. */
function yatoon_privacy_orders( $email, $page ) {
	global $wpdb;
	if ( ! is_email( $email ) || ! yatoon_privacy_table_exists( 'yatoon_menu_orders' ) ) {
		return array();
	}
	$user_id = yatoon_privacy_user_id( $email );
	$offset  = max( 0, ( (int) $page - 1 ) * YATOON_PRIVACY_PAGE_SIZE );
	return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}yatoon_menu_orders WHERE customer_email=%s OR (customer_id>0 AND customer_id=%d) ORDER BY id LIMIT %d OFFSET %d", $email, $user_id, YATOON_PRIVACY_PAGE_SIZE, $offset ) );
}

function yatoon_privacy_reservations( $email, $page ) {
	global $wpdb;
	if ( ! is_email( $email ) || ! yatoon_privacy_table_exists( 'yatoon_reservations' ) ) {
		return array();
	}
	$offset = max( 0, ( (int) $page - 1 ) * YATOON_PRIVACY_PAGE_SIZE );
	return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}yatoon_reservations WHERE customer_email=%s ORDER BY id LIMIT %d OFFSET %d", $email, YATOON_PRIVACY_PAGE_SIZE, $offset ) );
}

function yatoon_privacy_order_items_text( $items_json ) {
	$lines = array();
	foreach ( (array) json_decode( (string) $items_json, true ) as $item ) {
		if ( ! is_array( $item ) ) {
			continue;
		}
		$lines[] = (int) ( $item['qty'] ?? 1 ) . ' × ' . (string) ( $item['name'] ?? '' );
	}
	return implode( ', ', $lines );
}

function yatoon_privacy_export_orders( $email, $page = 1 ) {
	$data = array();
	$rows = yatoon_privacy_orders( $email, $page );
	foreach ( $rows as $row ) {
		$meta   = json_decode( (string) $row->order_meta, true );
		$meta   = is_array( $meta ) ? $meta : array();
		$fields = array(
			__( 'Order number', 'yatoon-menu-online-ordering' )   => $row->order_number,
			__( 'Date', 'yatoon-menu-online-ordering' )           => get_date_from_gmt( $row->created_at ),
			__( 'Name', 'yatoon-menu-online-ordering' )           => $row->customer_name,
			__( 'Email', 'yatoon-menu-online-ordering' )          => $row->customer_email,
			__( 'Phone', 'yatoon-menu-online-ordering' )          => $row->customer_phone,
			__( 'Fulfillment', 'yatoon-menu-online-ordering' )    => $row->fulfillment_type,
			__( 'Delivery address', 'yatoon-menu-online-ordering' ) => trim( (string) ( $meta['delivery_address'] ?? '' ) . ' ' . (string) ( $meta['delivery_postal_code'] ?? '' ) ),
			__( 'Items', 'yatoon-menu-online-ordering' )          => yatoon_privacy_order_items_text( $row->items_json ),
			__( 'Order notes', 'yatoon-menu-online-ordering' )    => (string) $row->notes,
			__( 'Total', 'yatoon-menu-online-ordering' )          => $row->total . ' ' . (string) ( $meta['currency'] ?? '' ),
			__( 'Status', 'yatoon-menu-online-ordering' )         => $row->status,
		);
		$pairs = array();
		foreach ( $fields as $name => $value ) {
			if ( '' !== trim( (string) $value ) ) {
				$pairs[] = array( 'name' => $name, 'value' => (string) $value );
			}
		}
		$data[] = array(
			'group_id'    => 'yatoon-orders',
			'group_label' => __( 'Restaurant orders', 'yatoon-menu-online-ordering' ),
			'item_id'     => 'yatoon-order-' . (int) $row->id,
			'data'        => $pairs,
		);
	}
	return array( 'data' => $data, 'done' => count( $rows ) < YATOON_PRIVACY_PAGE_SIZE );
}

function yatoon_privacy_export_reservations( $email, $page = 1 ) {
	$data = array();
	$rows = yatoon_privacy_reservations( $email, $page );
	foreach ( $rows as $row ) {
		$fields = array(
			__( 'Reservation number', 'yatoon-menu-online-ordering' ) => $row->reservation_number,
			__( 'Name', 'yatoon-menu-online-ordering' )               => $row->customer_name,
			__( 'Email', 'yatoon-menu-online-ordering' )              => $row->customer_email,
			__( 'Phone', 'yatoon-menu-online-ordering' )              => $row->customer_phone,
			__( 'Date', 'yatoon-menu-online-ordering' )               => $row->reservation_date . ' ' . $row->reservation_time,
			__( 'Guests', 'yatoon-menu-online-ordering' )             => $row->party_size,
			__( 'Notes', 'yatoon-menu-online-ordering' )              => (string) $row->notes,
			__( 'Status', 'yatoon-menu-online-ordering' )             => $row->status,
		);
		$pairs  = array();
		foreach ( $fields as $name => $value ) {
			if ( '' !== trim( (string) $value ) ) {
				$pairs[] = array( 'name' => $name, 'value' => (string) $value );
			}
		}
		$data[] = array(
			'group_id'    => 'yatoon-reservations',
			'group_label' => __( 'Restaurant reservations', 'yatoon-menu-online-ordering' ),
			'item_id'     => 'yatoon-reservation-' . (int) $row->id,
			'data'        => $pairs,
		);
	}
	return array( 'data' => $data, 'done' => count( $rows ) < YATOON_PRIVACY_PAGE_SIZE );
}

/** Account details kept in user meta: phone, saved addresses, favorites and loyalty balance. */
function yatoon_privacy_export_account( $email, $page = 1 ) {
	$user_id = yatoon_privacy_user_id( $email );
	if ( ! $user_id ) {
		return array( 'data' => array(), 'done' => true );
	}
	$pairs = array();
	$phone = (string) get_user_meta( $user_id, 'yatoon_phone', true );
	if ( '' !== $phone ) {
		$pairs[] = array( 'name' => __( 'Phone', 'yatoon-menu-online-ordering' ), 'value' => $phone );
	}
	foreach ( (array) get_user_meta( $user_id, 'yatoon_addresses', true ) as $address ) {
		if ( is_array( $address ) ) {
			$label = (string) ( $address['label'] ?? '' );
			$line  = (string) ( $address['address'] ?? '' );
			$pairs[] = array( 'name' => __( 'Saved address', 'yatoon-menu-online-ordering' ), 'value' => ( '' !== $label && $label !== $line ) ? $label . ': ' . $line : $line );
		}
	}
	$favorites = array_filter( array_map( 'absint', (array) get_user_meta( $user_id, 'yatoon_favorites', true ) ) );
	if ( $favorites ) {
		global $wpdb;
		$names = yatoon_privacy_table_exists( 'yatoon_menu_items' ) ? (array) $wpdb->get_col( 'SELECT name FROM ' . $wpdb->prefix . 'yatoon_menu_items WHERE id IN (' . implode( ',', array_map( 'intval', $favorites ) ) . ')' ) : array(); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- IDs are cast to integers above.
		$pairs[] = array( 'name' => __( 'Favorite dishes', 'yatoon-menu-online-ordering' ), 'value' => implode( ', ', $names ? $names : $favorites ) );
	}
	$points = get_user_meta( $user_id, 'yatoon_loyalty_points', true );
	if ( '' !== $points && null !== $points ) {
		$pairs[] = array( 'name' => __( 'Loyalty points', 'yatoon-menu-online-ordering' ), 'value' => (string) (int) $points );
	}
	$data = $pairs ? array(
		array(
			'group_id'    => 'yatoon-account',
			'group_label' => __( 'Restaurant ordering account', 'yatoon-menu-online-ordering' ),
			'item_id'     => 'yatoon-account-' . $user_id,
			'data'        => $pairs,
		),
	) : array();
	return array( 'data' => $data, 'done' => true );
}

/** Process erasable records first. Each success stops matching the original customer. */
function yatoon_privacy_erase_batch( $email, $kind ) {
	global $wpdb;
	$result = array( 'items_removed' => false, 'items_retained' => false, 'messages' => array(), 'done' => true );
	$is_order = 'orders' === $kind;
	if ( ! is_email( $email ) || ! yatoon_privacy_table_exists( 'orders' === $kind ? 'yatoon_menu_orders' : 'yatoon_' . $kind ) ) {
		return $result;
	}
	$lock = yatoon_acquire_lock( $is_order ? 'checkout_inventory' : 'reservation_capacity' );
	if ( is_wp_error( $lock ) ) {
		$result['items_retained'] = true;
		$result['messages'][] = __( 'Restaurant records are busy. Run the erasure again in a moment.', 'yatoon-menu-online-ordering' );
		return $result;
	}
	try {
		if ( $is_order ) {
			// Include payments still being reconciled, even if the order status has already changed.
			$rows = $wpdb->get_results( $wpdb->prepare(
				"SELECT o.*, CASE WHEN o.status IN ('awaiting_payment','new','preparing','ready','payment_attention') OR o.payment_status IN ('disputed','chargeback') OR a.state IN ('pending','attention') THEN 1 ELSE 0 END AS privacy_keep
				FROM {$wpdb->prefix}yatoon_menu_orders o LEFT JOIN {$wpdb->prefix}yatoon_payment_attempts a ON a.order_id=o.id
				WHERE o.customer_email=%s OR (o.customer_id>0 AND o.customer_id=%d)
				ORDER BY privacy_keep, o.id LIMIT %d",
				$email, yatoon_privacy_user_id( $email ), YATOON_PRIVACY_PAGE_SIZE
			) );
		} else {
			$rows = $wpdb->get_results( $wpdb->prepare(
				"SELECT r.*, CASE WHEN r.status IN ('pending','confirmed','seated') AND r.reservation_date >= %s THEN 1 ELSE 0 END AS privacy_keep
				FROM {$wpdb->prefix}yatoon_reservations r WHERE r.customer_email=%s ORDER BY privacy_keep, r.id LIMIT %d",
				wp_date( 'Y-m-d' ), $email, YATOON_PRIVACY_PAGE_SIZE
			) );
		}
		$failed = '' !== $wpdb->last_error;
		$kept = false;
		foreach ( (array) $rows as $row ) {
			if ( (int) $row->privacy_keep ) {
				$kept = true;
				break;
			}
			$ok = $is_order ? yatoon_privacy_scrub_order( $row ) : yatoon_privacy_scrub_reservation( (int) $row->id );
			if ( false === $ok ) {
				$failed = true;
			} else {
				$result['items_removed'] = true;
			}
		}
		if ( $kept ) {
			$result['messages'][] = $is_order
				? __( 'Orders in progress or under payment review were retained. Run the erasure again after they are resolved.', 'yatoon-menu-online-ordering' )
				: __( 'Upcoming reservations were retained. Run the erasure again after the visit.', 'yatoon-menu-online-ordering' );
		}
		if ( $failed ) {
			$result['messages'][] = __( 'Some restaurant records could not be erased. Run the erasure again after resolving the database problem.', 'yatoon-menu-online-ordering' );
		}
		$result['items_retained'] = $kept || $failed;
		$result['done'] = $kept || count( (array) $rows ) < YATOON_PRIVACY_PAGE_SIZE || ! $result['items_removed'];
		return $result;
	} finally {
		yatoon_release_lock( $lock );
	}
}

function yatoon_privacy_scrub_meta( $meta ) {
	$meta = is_array( $meta ) ? $meta : array();
	foreach ( array( 'delivery_address', 'delivery_postal_code', 'analytics_session', 'payment_problem', 'payment_alert' ) as $key ) {
		unset( $meta[ $key ] );
	}
	// Courier tracking links and provider errors can identify the delivery or contain an address.
	if ( isset( $meta['dispatch'] ) && is_array( $meta['dispatch'] ) ) {
		foreach ( array( 'tracking_url', 'error' ) as $key ) {
			unset( $meta['dispatch'][ $key ] );
		}
	}
	return $meta;
}

function yatoon_privacy_scrub_items( $items ) {
	foreach ( $items as $index => $item ) {
		if ( is_array( $item ) && isset( $item['special_instructions'] ) ) {
			$items[ $index ]['special_instructions'] = '';
		}
	}
	return $items;
}

/** Remove stored Webhook snapshots for this record, including jobs left after a switch to Free. */
function yatoon_privacy_delete_webhook_snapshots( $kind, $id ) {
	global $wpdb;
	if ( ! yatoon_privacy_table_exists( 'yatoon_tasks' ) ) {
		return '' === $wpdb->last_error;
	}

	// Narrow the scan using the compact JSON written by the task queue, then verify the structured record.
	$type   = '%' . $wpdb->esc_like( '"type":"' . $kind . '.' ) . '%';
	$record = $wpdb->esc_like( '"id":' . (int) $id );
	$jobs   = $wpdb->get_results( $wpdb->prepare(
		"SELECT id, payload FROM {$wpdb->prefix}yatoon_tasks WHERE job_type='webhook_out' AND payload LIKE %s AND (payload LIKE %s OR payload LIKE %s)",
		$type, '%' . $record . ',%', '%' . $record . '}%'
	) );
	if ( '' !== $wpdb->last_error ) {
		return false;
	}

	foreach ( (array) $jobs as $job ) {
		$payload = json_decode( $job->payload, true );
		$body    = $payload['body'] ?? array();
		if ( 0 === strpos( (string) ( $body['type'] ?? '' ), $kind . '.' ) &&
			$id === (int) ( $body['data']['object']['id'] ?? 0 ) &&
			false === $wpdb->delete( $wpdb->prefix . 'yatoon_tasks', array( 'id' => (int) $job->id ) ) ) {
			return false;
		}
	}
	return true;
}

/** Erase the record and its queued copies together while senders and producers are excluded. */
function yatoon_privacy_scrub_record( $kind, $id, $scrub ) {
	global $wpdb;
	$delivery_lock = yatoon_webhook_record_lock( $kind, $id, 'delivery' );
	if ( is_wp_error( $delivery_lock ) ) {
		return false;
	}
	$queue_lock = yatoon_webhook_record_lock( $kind, $id, 'queue' );
	if ( is_wp_error( $queue_lock ) ) {
		yatoon_release_lock( $delivery_lock );
		return false;
	}

	$transaction = false;
	$committed   = false;
	try {
		$transaction = false !== $wpdb->query( 'START TRANSACTION' );
		if ( $transaction && $scrub() && yatoon_privacy_delete_webhook_snapshots( $kind, $id ) ) {
			$committed = false !== $wpdb->query( 'COMMIT' );
		}
		return $committed;
	} finally {
		if ( $transaction && ! $committed ) {
			$wpdb->query( 'ROLLBACK' );
		}
		yatoon_release_lock( $queue_lock );
		yatoon_release_lock( $delivery_lock );
	}
}

function yatoon_privacy_scrub_reservation( $id ) {
	global $wpdb;
	return yatoon_privacy_scrub_record(
		'reservation',
		$id,
		static function () use ( $wpdb, $id ) {
			return false !== $wpdb->update(
				$wpdb->prefix . 'yatoon_reservations',
				array( 'customer_name' => __( 'Deleted guest', 'yatoon-menu-online-ordering' ), 'customer_email' => '', 'customer_phone' => '', 'notes' => '' ),
				array( 'id' => $id )
			);
		}
	);
}

function yatoon_privacy_scrub_order( $row ) {
	global $wpdb;
	$id   = (int) $row->id;
	$meta = yatoon_privacy_scrub_meta( json_decode( (string) $row->order_meta, true ) );
	$meta['privacy_erased_at'] = gmdate( 'Y-m-d H:i:s' );

	return yatoon_privacy_scrub_record( 'order', $id, static function () use ( $wpdb, $row, $id, $meta ) {
		$attempt_table = $wpdb->prefix . 'yatoon_payment_attempts';
		$attempt = $wpdb->get_row( $wpdb->prepare( "SELECT payload_json FROM {$wpdb->prefix}yatoon_payment_attempts WHERE order_id=%d", $id ) );
		if ( $wpdb->last_error ) {
			return false;
		}
		if ( $attempt ) {
			$payload = json_decode( $attempt->payload_json, true );
			if ( ! is_array( $payload ) ) {
				$payload = array();
			}
			foreach ( array( 'customer_name', 'customer_email', 'customer_phone', 'notes', 'items_text' ) as $key ) {
				unset( $payload[ $key ] );
			}
			$payload['customer_id'] = 0;
			$payload['items'] = yatoon_privacy_scrub_items( (array) ( $payload['items'] ?? array() ) );
			$payload['meta'] = yatoon_privacy_scrub_meta( $payload['meta'] ?? array() );
			if ( false === $wpdb->update( $attempt_table, array(
				'payload_json' => wp_json_encode( $payload ), 'request_json' => null, 'last_error' => '',
				'customer_id' => 0, 'owner_hash' => '',
			), array( 'order_id' => $id ) ) ) {
				return false;
			}
		}
		return false !== $wpdb->update(
			$wpdb->prefix . 'yatoon_menu_orders',
			array(
				'customer_id'    => 0,
				'customer_name'  => __( 'Deleted customer', 'yatoon-menu-online-ordering' ),
				'customer_phone' => '',
				'customer_email' => '',
				'notes'          => '',
				'items_json'     => wp_json_encode( yatoon_privacy_scrub_items( (array) json_decode( (string) $row->items_json, true ) ) ),
				'tracking_token' => wp_generate_password( 32, false ),
				'order_meta'     => wp_json_encode( $meta ),
			),
			array( 'id' => $id )
		);
	} );
}

function yatoon_privacy_erase_orders( $email, $page = 1 ) {
	return yatoon_privacy_erase_batch( $email, 'orders' );
}

function yatoon_privacy_erase_reservations( $email, $page = 1 ) {
	return yatoon_privacy_erase_batch( $email, 'reservations' );
}

function yatoon_privacy_erase_account( $email, $page = 1 ) {
	$user_id = yatoon_privacy_user_id( $email );
	$removed = false;
	if ( $user_id ) {
		foreach ( array( 'yatoon_phone', 'yatoon_verified_phone', 'yatoon_phone_verified', 'yatoon_addresses', 'yatoon_favorites' ) as $key ) {
			if ( metadata_exists( 'user', $user_id, $key ) && delete_user_meta( $user_id, $key ) ) {
				$removed = true;
			}
		}
	}
	return array( 'items_removed' => $removed, 'items_retained' => false, 'messages' => array(), 'done' => true );
}

add_filter(
	'wp_privacy_personal_data_exporters',
	static function ( $exporters ) {
		$exporters['yatoon-orders']       = array( 'exporter_friendly_name' => __( 'Restaurant orders', 'yatoon-menu-online-ordering' ), 'callback' => 'yatoon_privacy_export_orders' );
		$exporters['yatoon-reservations'] = array( 'exporter_friendly_name' => __( 'Restaurant reservations', 'yatoon-menu-online-ordering' ), 'callback' => 'yatoon_privacy_export_reservations' );
		$exporters['yatoon-account']      = array( 'exporter_friendly_name' => __( 'Restaurant ordering account', 'yatoon-menu-online-ordering' ), 'callback' => 'yatoon_privacy_export_account' );
		return $exporters;
	}
);

add_filter(
	'wp_privacy_personal_data_erasers',
	static function ( $erasers ) {
		$erasers['yatoon-orders']       = array( 'eraser_friendly_name' => __( 'Restaurant orders', 'yatoon-menu-online-ordering' ), 'callback' => 'yatoon_privacy_erase_orders' );
		$erasers['yatoon-reservations'] = array( 'eraser_friendly_name' => __( 'Restaurant reservations', 'yatoon-menu-online-ordering' ), 'callback' => 'yatoon_privacy_erase_reservations' );
		$erasers['yatoon-account']      = array( 'eraser_friendly_name' => __( 'Restaurant ordering account', 'yatoon-menu-online-ordering' ), 'callback' => 'yatoon_privacy_erase_account' );
		return $erasers;
	}
);

add_action(
	'admin_init',
	static function () {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$text  = '<p class="privacy-policy-tutorial">' . esc_html__( 'Suggested text for restaurants that take orders or reservations on this site. Edit it to match the services you have turned on.', 'yatoon-menu-online-ordering' ) . '</p>';
		$text .= '<p><strong class="privacy-policy-tutorial">' . esc_html__( 'Suggested text:', 'yatoon-menu-online-ordering' ) . ' </strong>';
		$text .= esc_html__( 'When you order or book a table, we store your name, phone number, email address, the dishes you ordered, your notes and, for delivery, your address. We use these details to prepare your order, contact you about it and keep sales records. If you create an account, we also keep your saved addresses and favorite dishes.', 'yatoon-menu-online-ordering' ) . '</p>';
		$text .= '<p>' . esc_html__( 'Card payments are handled by our payment provider; we do not store card numbers. If we send text messages, your phone number and the message are sent to our SMS provider. If we offer delivery pricing by distance, your delivery address is sent to a map service to measure the distance.', 'yatoon-menu-online-ordering' ) . '</p>';
		$text .= '<p>' . esc_html__( 'You can ask us for a copy of your data or ask us to erase it. We remove your contact details from finished orders and reservations, and keep the amounts we need for our accounting records.', 'yatoon-menu-online-ordering' ) . '</p>';
		wp_add_privacy_policy_content( __( 'Yatoon Restaurant Menu & Online Ordering', 'yatoon-menu-online-ordering' ), wp_kses_post( $text ) );
	}
);
