<?php
/**
 * Public REST API (namespace yatoon/v1).
 *
 * Public:   GET  /store, GET /menu, GET /menu/items/{id}
 * Orders:   POST /orders/quote (public), POST /orders (order managers; customer apps when turned on)
 * Staff:    GET  /orders, GET /orders/{id}, POST /orders/{id}/status|cancel|collect-payment
 *           GET  /reservations, GET /reservations/{id}, POST /reservations/{id}/status
 *           POST /menu/items/{id}  (price, stock, visibility, sold out today)
 *
 * Staff routes use normal WordPress authentication: Application Passwords for apps and
 * integrations, or the logged-in cookie plus a wp_rest nonce. Every write goes through the
 * same functions as the dashboard, so roles, locks, inventory and notifications behave the same.
 *
 * @package Yatoon_Menu
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live order and reservation data from the plugin's own tables.

defined( 'ABSPATH' ) || exit;

const YATOON_REST_NAMESPACE = 'yatoon/v1';

/* ── Helpers ─────────────────────────────────────────────────────────────── */

/** Whether anonymous visitors may read /store and /menu (Yatoon Menu → API & webhooks). */
function yatoon_rest_public_enabled() {
	return (bool) apply_filters( 'yatoon_rest_public_enabled', (int) get_option( 'yatoon_menu_public_api', 1 ) === 1 );
}

/** Shared caches may keep public menu data only while the public API is on and the caller is anonymous. */
function yatoon_rest_cache_header() {
	return ( yatoon_rest_public_enabled() && ! is_user_logged_in() ) ? 'public, max-age=60' : 'private, no-store';
}

function yatoon_rest_forbidden( $message = '' ) {
	return new WP_Error( 'rest_forbidden', $message ? $message : __( 'You are not allowed to do that.', 'yatoon-menu-online-ordering' ), array( 'status' => rest_authorization_required_code() ) );
}

function yatoon_rest_permission_public() {
	if ( yatoon_rest_public_enabled() || ( function_exists( 'yatoon_workflow_allowed' ) && yatoon_workflow_allowed() ) ) {
		return true;
	}
	return yatoon_rest_forbidden( __( 'The public menu API is turned off for this restaurant.', 'yatoon-menu-online-ordering' ) );
}

function yatoon_rest_permission_orders() {
	return yatoon_workflow_allowed() ? true : yatoon_rest_forbidden();
}

function yatoon_rest_permission_order_manager() {
	return yatoon_menu_can_manage_orders() ? true : yatoon_rest_forbidden();
}

function yatoon_rest_permission_reservations() {
	return yatoon_reservation_can_manage() ? true : yatoon_rest_forbidden();
}

function yatoon_rest_permission_menu_manager() {
	return yatoon_menu_manager_allowed() ? true : yatoon_rest_forbidden();
}

/**
 * Turn a plugin WP_Error into a REST error with a sensible HTTP status.
 *
 * @param WP_Error $error Error from a plugin function.
 * @return WP_Error
 */
function yatoon_rest_error( WP_Error $error ) {
	$code   = $error->get_error_code();
	$status = 400;
	if ( in_array( $code, array( 'forbidden', 'rest_forbidden' ), true ) ) {
		$status = rest_authorization_required_code();
	} elseif ( in_array( $code, array( 'conflict', 'changed', 'checkout_busy' ), true ) ) {
		$status = 409;
	} elseif ( in_array( $code, array( 'order', 'dish', 'not_found' ), true ) ) {
		$status = 404;
	}
	return new WP_Error( 'yatoon_' . $code, $error->get_error_message(), array( 'status' => $status ) );
}

function yatoon_rest_money( $amount, $currency = '' ) {
	return number_format( (float) $amount, yatoon_currency_decimals( $currency ), '.', '' );
}

/** MySQL UTC datetime → RFC 3339 (or null). */
function yatoon_rest_date( $value ) {
	$time = $value ? strtotime( $value . ' UTC' ) : false;
	return $time ? gmdate( 'Y-m-d\TH:i:s\Z', $time ) : null;
}

/** RFC 3339 / date string → MySQL UTC datetime (or ''). */
function yatoon_rest_mysql_date( $value ) {
	$time = $value ? strtotime( (string) $value ) : false;
	return $time ? gmdate( 'Y-m-d H:i:s', $time ) : '';
}

/**
 * Add X-WP-Total / X-WP-TotalPages and return the response.
 */
function yatoon_rest_paged( $data, $total, $per_page ) {
	$response = rest_ensure_response( $data );
	$response->header( 'X-WP-Total', (string) (int) $total );
	$response->header( 'X-WP-TotalPages', (string) (int) max( 1, ceil( $total / max( 1, $per_page ) ) ) );
	return $response;
}

function yatoon_rest_paging_args() {
	return array(
		'page'     => array(
			'type'              => 'integer',
			'default'           => 1,
			'minimum'           => 1,
			'validate_callback' => 'rest_validate_request_arg',
			'sanitize_callback' => 'rest_sanitize_request_arg',
		),
		'per_page' => array(
			'type'              => 'integer',
			'default'           => 20,
			'minimum'           => 1,
			'maximum'           => 100,
			'validate_callback' => 'rest_validate_request_arg',
			'sanitize_callback' => 'rest_sanitize_request_arg',
		),
	);
}

function yatoon_rest_arg( $type, $description, $extra = array() ) {
	return array_merge(
		array(
			'type'              => $type,
			'description'       => $description,
			'validate_callback' => 'rest_validate_request_arg',
			'sanitize_callback' => 'rest_sanitize_request_arg',
		),
		$extra
	);
}

/* ── Formatters (also used for webhook payloads) ─────────────────────────── */

/**
 * Public representation of a dish.
 *
 * @param object $item    Prepared menu item.
 * @param string $locale  Optional locale for translated text (e.g. zh_CN).
 * @param bool   $manager Include stock and visibility details.
 * @return array
 */
function yatoon_rest_format_item( $item, $locale = '', $manager = false ) {
	$text = function ( $field ) use ( $item, $locale ) {
		if ( $locale && function_exists( 'yatoon_menu_translation_value' ) ) {
			return yatoon_menu_translation_value( $item, $locale, $field );
		}
		return (string) ( $item->$field ?? '' );
	};
	$soldout_until = (int) ( ( (array) get_option( 'yatoon_menu_temporary_soldout', array() ) )[ $item->id ] ?? 0 );
	$options       = array();
	foreach ( (array) $item->modifiers as $group ) {
		if ( ! is_array( $group ) ) {
			continue;
		}
		$choices = array();
		foreach ( (array) ( $group['options'] ?? array() ) as $option ) {
			$choices[] = array(
				'id'    => (string) ( $option['id'] ?? '' ),
				'name'  => (string) ( $option['name'] ?? '' ),
				'price' => yatoon_rest_money( $option['price'] ?? 0 ),
			);
		}
		$options[] = array(
			'id'       => (string) ( $group['id'] ?? '' ),
			'name'     => (string) ( $group['name'] ?? '' ),
			'required' => ! empty( $group['required'] ),
			'max'      => isset( $group['max'] ) ? (int) $group['max'] : null,
			'options'  => $choices,
		);
	}
	$allergens = array();
	if ( function_exists( 'yatoon_menu_dish_allergens' ) ) {
		foreach ( (array) yatoon_menu_dish_allergens( $item->id ) as $key => $label ) {
			$allergens[] = array(
				'key'   => (string) $key,
				'label' => (string) $label,
			);
		}
	}
	$data = array(
		'id'            => (int) $item->id,
		'name'          => $text( 'name' ),
		'description'   => wp_strip_all_tags( $text( 'description' ) ),
		'category'      => $text( 'category' ),
		'price'         => yatoon_rest_money( $item->price ),
		'image'         => $item->image_url ? esc_url_raw( $item->image_url ) : null,
		'featured'      => ! empty( $item->featured ),
		'tags'          => array_values( (array) $item->tags ),
		'allergens'     => $allergens,
		'options'       => $options,
		'max_per_order' => (int) $item->max_per_order,
		'in_stock'      => 0 !== (int) $item->stock_qty && $soldout_until <= time(),
		'available_now' => function_exists( 'yatoon_item_is_available_now' ) ? (bool) yatoon_item_is_available_now( $item ) : true,
		'locations'     => array_values( (array) $item->location_keys ),
	);
	if ( $manager ) {
		$data['visible']             = ! empty( $item->active );
		$data['stock']               = (int) $item->stock_qty < 0 ? null : (int) $item->stock_qty;
		$data['sold_out_until']      = $soldout_until > time() ? gmdate( 'Y-m-d\TH:i:s\Z', $soldout_until ) : null;
		$data['source_name']         = (string) $item->name;
		$data['available_languages'] = array_keys( (array) $item->translations );
	}
	return $data;
}

/**
 * Order line items in a stable shape.
 *
 * @param array  $items    Stored items.
 * @param string $currency Order currency.
 * @return array
 */
function yatoon_rest_format_order_items( $items, $currency ) {
	$lines = array();
	foreach ( (array) $items as $item ) {
		if ( ! is_array( $item ) ) {
			continue;
		}
		$options = array();
		foreach ( (array) ( $item['modifiers'] ?? array() ) as $group ) {
			foreach ( (array) ( $group['options'] ?? array() ) as $option ) {
				$options[] = array(
					'group' => (string) ( $group['group'] ?? $group['name'] ?? '' ),
					'name'  => (string) ( $option['name'] ?? '' ),
					'price' => yatoon_rest_money( $option['price'] ?? 0, $currency ),
				);
			}
		}
		$lines[] = array(
			'item_id'      => isset( $item['id'] ) ? (int) $item['id'] : null,
			'name'         => (string) ( $item['name'] ?? '' ),
			'quantity'     => (int) ( $item['qty'] ?? 1 ),
			'unit_price'   => yatoon_rest_money( $item['unit_price'] ?? 0, $currency ),
			'line_total'   => yatoon_rest_money( $item['line_total'] ?? 0, $currency ),
			'options'      => $options,
			'instructions' => (string) ( $item['special_instructions'] ?? '' ),
		);
	}
	return $lines;
}

/**
 * Order representation. Contact details are included only for order managers (and webhooks).
 *
 * @param object $order        Prepared order.
 * @param bool   $with_contact Include phone, email and delivery address.
 * @return array
 */
function yatoon_rest_format_order( $order, $with_contact = true ) {
	$meta     = (array) $order->order_meta;
	$currency = yatoon_order_currency( $order );
	$customer = array( 'name' => (string) $order->customer_name );
	if ( $with_contact ) {
		$customer['phone'] = (string) $order->customer_phone;
		$customer['email'] = (string) $order->customer_email;
	}
	$address = $meta['delivery_address'] ?? '';
	return array(
		'id'          => (int) $order->id,
		'number'      => (string) $order->order_number,
		'status'      => (string) $order->status,
		'payment'     => array(
			'status' => (string) $order->payment_status,
			'method' => (string) $order->payment_method,
		),
		'fulfillment' => array(
			'type'               => (string) $order->fulfillment_type,
			'time'               => (string) $order->pickup_slot,
			'location'           => (string) $order->location_name,
			'location_key'       => (string) ( $meta['location_key'] ?? '' ),
			'table'              => (string) ( $meta['table_label'] ?? '' ),
			'delivery_address'   => $with_contact ? ( is_array( $address ) ? $address : (string) $address ) : null,
			'delivery_postcode'  => $with_contact ? (string) ( $meta['delivery_postal_code'] ?? '' ) : null,
			'estimated_ready_at' => isset( $meta['estimated_ready_at'] ) ? (string) $meta['estimated_ready_at'] : null,
		),
		'customer'    => $customer,
		'items'       => yatoon_rest_format_order_items( $order->items, $currency ),
		'totals'      => array(
			'currency' => $currency,
			'subtotal' => yatoon_rest_money( $order->subtotal, $currency ),
			'discount' => yatoon_rest_money( $order->discount_total, $currency ),
			'tax'      => yatoon_rest_money( $order->tax_total, $currency ),
			'tip'      => yatoon_rest_money( $order->tip_total, $currency ),
			'fees'     => yatoon_rest_money( $order->service_total, $currency ),
			'total'    => yatoon_rest_money( $order->total, $currency ),
		),
		'coupon'      => (string) $order->coupon_code,
		'notes'       => (string) $order->notes,
		'language'    => (string) ( $meta['customer_language'] ?? '' ),
		'test'        => ! empty( $meta['is_test'] ) || in_array( $meta['payment_environment'] ?? '', array( 'test', 'sandbox' ), true ),
		'created_at'  => yatoon_rest_date( $order->created_at ),
		'updated_at'  => yatoon_rest_order_updated_at( $order ),
		'source'      => yatoon_rest_order_source( $order ),
		'external_ref' => (string) ( ( $order->external_ref ?? '' ) ?: ( $meta['external_ref'] ?? '' ) ),
	);
}

/** Where an order came from: website, app, api, or the source an integration set (for example ubereats). */
function yatoon_rest_order_source( $order ) {
	$source = isset( $order->source ) ? (string) $order->source : '';
	if ( '' === $source ) {
		$source = (string) ( ( (array) $order->order_meta )['order_source'] ?? '' );
	}
	return '' !== $source ? $source : 'website';
}

/** Last change to an order (UTC, RFC 3339). Read as a Unix time so the database time zone does not matter. */
function yatoon_rest_order_updated_at( $order ) {
	if ( ! empty( $order->updated_ts ) ) {
		return gmdate( 'Y-m-d\TH:i:s\Z', (int) $order->updated_ts );
	}
	if ( property_exists( $order, 'updated_at' ) && ! empty( $order->id ) ) {
		global $wpdb;
		$ts = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT UNIX_TIMESTAMP(updated_at) FROM `' . esc_sql( $wpdb->prefix . 'yatoon_menu_orders' ) . '` WHERE id=%d', (int) $order->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Table name from $wpdb->prefix.
		if ( $ts > 0 ) {
			return gmdate( 'Y-m-d\TH:i:s\Z', $ts );
		}
	}
	return yatoon_rest_date( $order->created_at );
}

/**
 * Reservation representation.
 *
 * @param object $row Reservation row.
 * @return array
 */
function yatoon_rest_format_reservation( $row ) {
	return array(
		'id'         => (int) $row->id,
		'number'     => (string) $row->reservation_number,
		'status'     => (string) $row->status,
		'party_size' => (int) $row->party_size,
		'date'       => (string) $row->reservation_date,
		'time'       => (string) $row->reservation_time,
		'location'   => array(
			'key'  => (string) $row->location_key,
			'name' => (string) $row->location_name,
		),
		'table'      => (string) $row->table_label,
		'customer'   => array(
			'name'  => (string) $row->customer_name,
			'phone' => (string) $row->customer_phone,
			'email' => (string) $row->customer_email,
		),
		'notes'      => (string) $row->notes,
		'version'    => (int) $row->booking_version,
		'created_at' => yatoon_rest_date( $row->created_at ),
		'updated_at' => yatoon_rest_date( $row->updated_at ),
	);
}

/* ── Route callbacks ─────────────────────────────────────────────────────── */

function yatoon_rest_get_store() {
	$code      = yatoon_currency_code();
	$accepting = function_exists( 'yatoon_ordering_accepting_orders' ) && yatoon_ordering_accepting_orders();
	$types     = array();
	foreach ( yatoon_enabled_fulfillment_types() as $type ) {
		$types[] = array(
			'type'  => $type,
			'label' => yatoon_fulfillment_label( $type ),
		);
	}
	$pages = array();
	foreach ( array(
		'menu'         => 'yatoon_menu_ordering_page_id',
		'order_status' => 'yatoon_menu_order_status_page_id',
		'reservations' => 'yatoon_menu_reservations_page_id',
	) as $key => $option ) {
		$page_id       = (int) get_option( $option, 0 );
		$pages[ $key ] = $page_id && 'publish' === get_post_status( $page_id ) ? get_permalink( $page_id ) : null;
	}
	$response = rest_ensure_response(
		array(
			'name'        => (string) yatoon_setting( 'restaurant_name', get_bloginfo( 'name' ) ),
			'address'     => (string) yatoon_setting( 'restaurant_address', '' ),
			'phone'       => (string) yatoon_setting( 'restaurant_phone', '' ),
			'website'     => (string) yatoon_setting( 'restaurant_website', home_url( '/' ) ),
			'logo'        => function_exists( 'yatoon_menu_restaurant_logo_url' ) ? ( yatoon_menu_restaurant_logo_url() ? yatoon_menu_restaurant_logo_url() : null ) : null,
			'timezone'    => wp_timezone_string(),
			'currency'    => array(
				'code'     => $code,
				'symbol'   => yatoon_resolve_currency_symbol( (string) yatoon_setting( 'currency_symbol', '' ), $code ),
				'decimals' => yatoon_currency_decimals( $code ),
			),
			'ordering'    => array(
				'enabled'           => (bool) yatoon_setting( 'ordering_enabled', 0 ),
				'accepting_orders'  => $accepting,
				'message'           => $accepting ? '' : ( function_exists( 'yatoon_ordering_closed_message' ) ? (string) yatoon_ordering_closed_message() : '' ),
				'hours'             => function_exists( 'yatoon_service_hours_label' ) ? (string) yatoon_service_hours_label() : '',
				'fulfillment_types' => $types,
			),
			'locations'   => array_values( yatoon_parse_locations() ),
			'pages'       => $pages,
			'api_version' => 1,
		)
	);
	$response->header( 'Cache-Control', yatoon_rest_cache_header() );
	return $response;
}

function yatoon_rest_menu_request_locale( WP_REST_Request $request ) {
	$lang = (string) $request->get_param( 'lang' );
	return preg_match( '/^[a-z]{2,3}(_[A-Z]{2})?$/D', $lang ) ? $lang : '';
}

function yatoon_rest_get_menu( WP_REST_Request $request ) {
	$manager = $request->get_param( 'include_hidden' ) && yatoon_menu_manager_allowed();
	$locale  = yatoon_rest_menu_request_locale( $request );
	$where   = sanitize_key( (string) $request->get_param( 'location' ) );
	// All dishes, filtered here: the storefront helper would apply the visitor's own location instead of ?location=.
	$items   = yatoon_get_menu_items( true );
	$grouped = array();
	foreach ( $items as $item ) {
		if ( ! $manager && ( empty( $item->active ) || ( function_exists( 'yatoon_menu_category_is_hidden' ) && yatoon_menu_category_is_hidden( $item->category ) ) ) ) {
			continue;
		}
		if ( $where && ! empty( $item->location_keys ) && ! in_array( $where, (array) $item->location_keys, true ) ) {
			continue;
		}
		$data = yatoon_rest_format_item( $item, $locale, $manager );
		$name = '' !== (string) $item->category ? (string) $item->category : 'Uncategorized';
		if ( ! isset( $grouped[ $name ] ) ) {
			$grouped[ $name ] = array(
				'name'  => $data['category'] ? $data['category'] : $name,
				'items' => array(),
			);
		}
		$grouped[ $name ]['items'][] = $data;
	}
	// Dashboard category order first, then alphabetical.
	$ranks = array_flip( (array) get_option( 'yatoon_menu_category_order', array() ) );
	uksort(
		$grouped,
		static function ( $a, $b ) use ( $ranks ) {
			$rank = ( $ranks[ $a ] ?? PHP_INT_MAX ) <=> ( $ranks[ $b ] ?? PHP_INT_MAX );
			return $rank ? $rank : strnatcasecmp( (string) $a, (string) $b );
		}
	);
	$response = rest_ensure_response(
		array(
			'currency'   => yatoon_currency_code(),
			'language'   => $locale ? $locale : null,
			'categories' => array_values( $grouped ),
		)
	);
	$response->header( 'Cache-Control', $manager ? 'private, no-store' : yatoon_rest_cache_header() );
	return $response;
}

function yatoon_rest_get_menu_item( WP_REST_Request $request ) {
	$manager = yatoon_menu_manager_allowed();
	$item    = yatoon_get_menu_item( (int) $request['id'] );
	$public  = $item && ! empty( $item->active ) && ! ( function_exists( 'yatoon_menu_category_is_hidden' ) && yatoon_menu_category_is_hidden( $item->category ) );
	if ( ! $item || ( ! $public && ! $manager ) ) {
		return new WP_Error( 'yatoon_not_found', __( 'Dish not found.', 'yatoon-menu-online-ordering' ), array( 'status' => 404 ) );
	}
	return rest_ensure_response( yatoon_rest_format_item( $item, yatoon_rest_menu_request_locale( $request ), $manager ) );
}

/** Update price, stock, visibility or today's sold-out mark. All values are validated before anything is saved. */
function yatoon_rest_update_menu_item( WP_REST_Request $request ) {
	$id = (int) $request['id'];
	if ( ! yatoon_get_menu_item( $id ) ) {
		return new WP_Error( 'yatoon_not_found', __( 'Dish not found.', 'yatoon-menu-online-ordering' ), array( 'status' => 404 ) );
	}
	$params  = $request->get_params();
	$changes = array();
	if ( array_key_exists( 'price', $params ) ) {
		$changes[] = array( 'price', (string) $params['price'] );
	}
	if ( array_key_exists( 'stock', $params ) ) {
		$stock = $params['stock'];
		if ( null === $stock || (int) $stock < 0 ) {
			$changes[] = array( 'unlimited', '' );
		} elseif ( 0 === (int) $stock ) {
			$changes[] = array( 'soldout', '' );
		} else {
			$changes[] = array( 'stock', (string) (int) $stock );
		}
	}
	if ( array_key_exists( 'visible', $params ) ) {
		$changes[] = array( $params['visible'] ? 'show' : 'hide', '' );
	}
	if ( ! $changes && ! array_key_exists( 'sold_out_today', $params ) ) {
		return new WP_Error( 'yatoon_no_changes', __( 'Send at least one of price, stock, visible or sold_out_today.', 'yatoon-menu-online-ordering' ), array( 'status' => 400 ) );
	}
	foreach ( $changes as $change ) {
		$result = yatoon_menu_manager_change( $change[0], array( $id ), $change[1] );
		if ( is_wp_error( $result ) ) {
			return yatoon_rest_error( $result );
		}
	}
	if ( array_key_exists( 'sold_out_today', $params ) ) {
		$result = yatoon_workflow_temporary_soldout( $id, $params['sold_out_today'] ? 'today' : 'restore' );
		if ( is_wp_error( $result ) ) {
			return yatoon_rest_error( $result );
		}
	}
	return rest_ensure_response( yatoon_rest_format_item( yatoon_get_menu_item( $id ), '', true ) );
}

function yatoon_rest_get_orders( WP_REST_Request $request ) {
	global $wpdb;
	$where    = array( '1=1' );
	$args     = array();
	$statuses = array_filter( array_map( 'sanitize_key', array_map( 'trim', explode( ',', (string) $request->get_param( 'status' ) ) ) ) );
	if ( $statuses ) {
		$where[] = 'status IN (' . implode( ',', array_fill( 0, count( $statuses ), '%s' ) ) . ')';
		$args    = array_merge( $args, $statuses );
	}
	foreach ( array(
		'after'  => 'created_at >= %s',
		'before' => 'created_at < %s',
	) as $param => $clause ) {
		$value = yatoon_rest_mysql_date( $request->get_param( $param ) );
		if ( $value ) {
			$where[] = $clause;
			$args[]  = $value;
		}
	}
	$search = strtoupper( sanitize_text_field( (string) $request->get_param( 'search' ) ) );
	if ( '' !== $search ) {
		$where[] = 'order_number LIKE %s';
		$args[]  = $wpdb->esc_like( $search ) . '%';
	}
	if ( $request->get_param( 'since_id' ) ) {
		$where[] = 'id > %d';
		$args[]  = (int) $request->get_param( 'since_id' );
	}
	$sync          = yatoon_orders_sync_columns();
	$updated_after = (string) $request->get_param( 'updated_after' );
	$source        = sanitize_key( (string) $request->get_param( 'source' ) );
	$external_ref  = (string) $request->get_param( 'external_ref' );
	if ( ! $sync && ( '' !== $updated_after || '' !== $source || '' !== $external_ref ) ) {
		return new WP_Error( 'yatoon_schema_pending', __( 'The order database is still being updated. Please try again in a minute.', 'yatoon-menu-online-ordering' ), array( 'status' => 503 ) );
	}
	if ( '' !== $updated_after ) {
		$time = strtotime( $updated_after );
		if ( ! $time ) {
			return new WP_Error( 'rest_invalid_param', __( 'updated_after must be a date and time (RFC 3339).', 'yatoon-menu-online-ordering' ), array( 'status' => 400 ) );
		}
		$where[] = 'updated_at >= FROM_UNIXTIME(%d)';
		$args[]  = $time;
	}
	if ( '' !== $source ) {
		if ( 'website' === $source ) {
			$where[] = "source = ''";
		} else {
			$where[] = 'source = %s';
			$args[]  = $source;
		}
	}
	if ( '' !== $external_ref ) {
		$where[] = 'external_ref = %s';
		$args[]  = $external_ref;
	}
	$per_page = (int) $request->get_param( 'per_page' );
	$page     = (int) $request->get_param( 'page' );
	$order    = $request->get_param( 'since_id' ) ? 'id ASC' : 'created_at DESC, id DESC';
	if ( '' !== $updated_after ) {
		$order = 'updated_at ASC, id ASC';
	}
	$columns  = $sync ? '*, UNIX_TIMESTAMP(updated_at) AS updated_ts' : '*';
	$sql_where = implode( ' AND ', $where );
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders, PluginCheck.Security.DirectDB.UnescapedDBParameter -- SELECT columns, filters and sort expressions are fixed SQL fragments; request values use placeholders.
	$total = (int) ( $args ? $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}yatoon_menu_orders WHERE {$sql_where}", $args ) ) : $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}yatoon_menu_orders" ) );
	$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT {$columns} FROM {$wpdb->prefix}yatoon_menu_orders WHERE {$sql_where} ORDER BY {$order} LIMIT %d OFFSET %d", array_merge( $args, array( $per_page, ( $page - 1 ) * $per_page ) ) ) );
	// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders, PluginCheck.Security.DirectDB.UnescapedDBParameter
	$contact = yatoon_menu_can_manage_orders();
	$data    = array();
	foreach ( (array) $rows as $row ) {
		$data[] = yatoon_rest_format_order( yatoon_prepare_order( $row ), $contact );
	}
	return yatoon_rest_paged( $data, $total, $per_page );
}

function yatoon_rest_get_order( WP_REST_Request $request ) {
	$order = yatoon_get_order( (int) $request['id'] );
	if ( ! $order ) {
		return new WP_Error( 'yatoon_not_found', __( 'Order not found.', 'yatoon-menu-online-ordering' ), array( 'status' => 404 ) );
	}
	return rest_ensure_response( yatoon_rest_format_order( $order, yatoon_menu_can_manage_orders() ) );
}

/** The order after a change, as the API shows it to the current user. */
function yatoon_rest_order_response( $id ) {
	$order = yatoon_get_order( (int) $id );
	if ( ! $order ) {
		return new WP_Error( 'yatoon_not_found', __( 'Order not found.', 'yatoon-menu-online-ordering' ), array( 'status' => 404 ) );
	}
	return rest_ensure_response( yatoon_rest_format_order( $order, yatoon_menu_can_manage_orders() ) );
}

function yatoon_rest_update_order_status( WP_REST_Request $request ) {
	$id = (int) $request['id'];
	if ( ! yatoon_get_order( $id ) ) {
		return yatoon_rest_order_response( $id );
	}
	$result = yatoon_workflow_transition( $id, sanitize_key( (string) $request['status'] ), sanitize_key( (string) $request->get_param( 'expected' ) ), (bool) $request->get_param( 'undo' ) );
	return is_wp_error( $result ) ? yatoon_rest_error( $result ) : yatoon_rest_order_response( $id );
}

function yatoon_rest_cancel_order( WP_REST_Request $request ) {
	$id    = (int) $request['id'];
	$order = yatoon_get_order( $id );
	if ( ! $order ) {
		return yatoon_rest_order_response( $id );
	}
	// "expected" guards against cancelling an order another device just moved; it defaults to the current status.
	$expected = sanitize_key( (string) $request->get_param( 'expected' ) );
	$result   = yatoon_cancel_unpaid_order( $id, $expected ? $expected : (string) $order->status, (bool) $request->get_param( 'restock' ), (string) $request->get_param( 'reason' ) );
	return is_wp_error( $result ) ? yatoon_rest_error( $result ) : yatoon_rest_order_response( $id );
}

function yatoon_rest_collect_payment( WP_REST_Request $request ) {
	$id = (int) $request['id'];
	if ( ! yatoon_get_order( $id ) ) {
		return yatoon_rest_order_response( $id );
	}
	$result = yatoon_collect_cash_payment( $id );
	return is_wp_error( $result ) ? yatoon_rest_error( $result ) : yatoon_rest_order_response( $id );
}

function yatoon_rest_get_reservations( WP_REST_Request $request ) {
	global $wpdb;
	$where    = array( '1=1' );
	$args     = array();
	$statuses = array_filter( array_map( 'sanitize_key', array_map( 'trim', explode( ',', (string) $request->get_param( 'status' ) ) ) ) );
	if ( $statuses ) {
		$where[] = 'status IN (' . implode( ',', array_fill( 0, count( $statuses ), '%s' ) ) . ')';
		$args    = array_merge( $args, $statuses );
	}
	foreach ( array(
		'from' => 'reservation_date >= %s',
		'to'   => 'reservation_date <= %s',
	) as $param => $clause ) {
		$value = (string) $request->get_param( $param );
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/D', $value ) ) {
			$where[] = $clause;
			$args[]  = $value;
		}
	}
	$per_page  = (int) $request->get_param( 'per_page' );
	$page      = (int) $request->get_param( 'page' );
	$sql_where = implode( ' AND ', $where );
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders, PluginCheck.Security.DirectDB.UnescapedDBParameter -- WHERE uses fixed SQL fragments with placeholders for all request values.
	$total = (int) ( $args ? $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}yatoon_reservations WHERE {$sql_where}", $args ) ) : $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}yatoon_reservations" ) );
	$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}yatoon_reservations WHERE {$sql_where} ORDER BY reservation_date ASC, reservation_time ASC, id ASC LIMIT %d OFFSET %d", array_merge( $args, array( $per_page, ( $page - 1 ) * $per_page ) ) ) );
	// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders, PluginCheck.Security.DirectDB.UnescapedDBParameter
	return yatoon_rest_paged( array_map( 'yatoon_rest_format_reservation', (array) $rows ), $total, $per_page );
}

function yatoon_rest_get_reservation( WP_REST_Request $request ) {
	$row = yatoon_get_reservation( (int) $request['id'] );
	if ( ! $row ) {
		return new WP_Error( 'yatoon_not_found', __( 'Reservation not found.', 'yatoon-menu-online-ordering' ), array( 'status' => 404 ) );
	}
	return rest_ensure_response( yatoon_rest_format_reservation( $row ) );
}

function yatoon_rest_update_reservation_status( WP_REST_Request $request ) {
	$id  = (int) $request['id'];
	$row = yatoon_get_reservation( $id );
	if ( ! $row ) {
		return yatoon_rest_get_reservation( $request );
	}
	$args = array(
		'expected'         => sanitize_key( (string) $request->get_param( 'expected' ) ),
		'expected_version' => null !== $request->get_param( 'version' ) ? absint( $request->get_param( 'version' ) ) : null,
		'table_label'      => null !== $request->get_param( 'table' ) ? sanitize_text_field( (string) $request->get_param( 'table' ) ) : null,
	);
	$result = yatoon_reservation_transition( $id, sanitize_key( (string) $request['status'] ), $args );
	if ( is_wp_error( $result ) ) {
		return yatoon_rest_error( $result );
	}
	return rest_ensure_response( yatoon_rest_format_reservation( yatoon_get_reservation( $id ) ) );
}

/* ── Placing orders (POST /orders, POST /orders/quote) ───────────────────── */

/**
 * Whether customer apps may place pay-in-person orders without staff sign-in
 * (Yatoon Menu → API & webhooks; off by default, needs the public API).
 */
function yatoon_rest_customer_orders_enabled() {
	return (bool) apply_filters( 'yatoon_rest_customer_orders_enabled', yatoon_rest_public_enabled() && (int) get_option( 'yatoon_menu_api_customer_orders', 0 ) === 1 );
}

/** Order managers always; customers only when customer ordering is turned on. */
function yatoon_rest_permission_create_order() {
	if ( yatoon_menu_can_manage_orders() || yatoon_rest_customer_orders_enabled() ) {
		return true;
	}
	return yatoon_rest_forbidden( __( 'Placing orders through the API needs an order manager account, or customer app ordering turned on under Yatoon Menu → API & webhooks.', 'yatoon-menu-online-ordering' ) );
}

/**
 * Restaurant-local "Y-m-d H:i" from an API time: ASAP, a local time, or RFC 3339 with an offset.
 *
 * @param mixed $value Requested time.
 * @return string
 */
function yatoon_rest_order_time( $value ) {
	$value = is_scalar( $value ) ? trim( (string) $value ) : '';
	if ( '' === $value || 'ASAP' === strtoupper( $value ) ) {
		return 'ASAP';
	}
	if ( preg_match( '/^(\d{4}-\d{2}-\d{2})[T ](\d{2}:\d{2})(?::00(?:\.0+)?)?$/D', $value, $m ) ) {
		return $m[1] . ' ' . $m[2];
	}
	if ( preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(?::\d{2}(?:\.\d+)?)?(?:Z|[+-]\d{2}:\d{2})$/D', $value ) ) {
		try {
			$time = new DateTimeImmutable( $value );
			return $time->setTimezone( wp_timezone() )->format( 'Y-m-d H:i' );
		} catch ( Exception $e ) {
			unset( $e );
		}
	}
	return $value; // Rejected with a clear message by the checkout's time validation.
}

/**
 * Cart lines in the storefront's format from API lines. Options may be given by name
 * ({"group":"Size","option":"Large"}) or by the IDs shown in GET /menu ({"group_id":…,"option_id":…}).
 *
 * @param mixed $lines API order lines.
 * @return array|WP_Error
 */
function yatoon_rest_cart_from_lines( $lines ) {
	if ( ! is_array( $lines ) || ! $lines ) {
		return new WP_Error( 'empty_cart', __( 'Send at least one item.', 'yatoon-menu-online-ordering' ), array( 'status' => 400 ) );
	}
	if ( count( $lines ) > 100 ) {
		return new WP_Error( 'cart_too_large', __( 'Please reduce the number of cart items before ordering.', 'yatoon-menu-online-ordering' ), array( 'status' => 400 ) );
	}
	$cart = array();
	foreach ( array_values( $lines ) as $index => $line ) {
		if ( ! is_array( $line ) ) {
			/* translators: %d: line number */
			return new WP_Error( 'invalid_item', sprintf( __( 'Line %d is not a valid item.', 'yatoon-menu-online-ordering' ), $index + 1 ), array( 'status' => 400 ) );
		}
		$id     = isset( $line['item_id'] ) ? absint( $line['item_id'] ) : 0;
		$menu   = $id ? yatoon_get_menu_item( $id ) : null;
		$groups = array();
		foreach ( (array) ( $line['options'] ?? array() ) as $choice ) {
			$choice = is_array( $choice ) ? $choice : array();
			$group  = is_scalar( $choice['group'] ?? null ) ? sanitize_text_field( (string) $choice['group'] ) : '';
			$option = is_scalar( $choice['option'] ?? null ) ? sanitize_text_field( (string) $choice['option'] ) : '';
			if ( ( '' === $group || '' === $option ) && $menu && isset( $choice['group_id'], $choice['option_id'] ) ) {
				foreach ( (array) $menu->modifiers as $candidate ) {
					if ( ! is_array( $candidate ) || '' === (string) ( $candidate['id'] ?? '' ) || (string) $candidate['id'] !== (string) $choice['group_id'] ) {
						continue;
					}
					$group = (string) ( $candidate['name'] ?? '' );
					foreach ( (array) ( $candidate['options'] ?? array() ) as $item_option ) {
						if ( is_array( $item_option ) && '' !== (string) ( $item_option['id'] ?? '' ) && (string) $item_option['id'] === (string) $choice['option_id'] ) {
							$option = (string) ( $item_option['name'] ?? '' );
						}
					}
				}
			}
			if ( '' === $group || '' === $option ) {
				/* translators: %d: line number */
				return new WP_Error( 'invalid_modifier', sprintf( __( 'Line %d: choose each option by group and option name, or by group_id and option_id from GET /menu.', 'yatoon-menu-online-ordering' ), $index + 1 ), array( 'status' => 400 ) );
			}
			$groups[ $group ][] = $option;
		}
		$modifiers = array();
		foreach ( $groups as $group => $options ) {
			$modifiers[] = array(
				'group'   => $group,
				'options' => $options,
			);
		}
		$cart[] = array(
			'id'                   => $id,
			'qty'                  => $line['quantity'] ?? 1,
			'modifiers'            => $modifiers,
			'special_instructions' => is_scalar( $line['instructions'] ?? null ) ? (string) $line['instructions'] : '',
		);
	}
	return $cart;
}

/**
 * Checkout fields (as the storefront posts them) from an API order request.
 *
 * @param WP_REST_Request $request Request.
 * @return array|WP_Error
 */
function yatoon_rest_checkout_fields( WP_REST_Request $request ) {
	$cart = yatoon_rest_cart_from_lines( $request->get_param( 'items' ) );
	if ( is_wp_error( $cart ) ) {
		return $cart;
	}
	$object    = static function ( $value ) {
		return is_array( $value ) ? $value : array();
	};
	$text      = static function ( $value ) {
		return is_scalar( $value ) ? (string) $value : '';
	};
	$customer  = $object( $request->get_param( 'customer' ) );
	$service   = $object( $request->get_param( 'fulfillment' ) );
	$payment   = $object( $request->get_param( 'payment' ) );
	$marketing = $object( $request->get_param( 'marketing' ) );
	$fields    = array(
		'customer_name'         => $text( $customer['name'] ?? '' ),
		'customer_phone'        => $text( $customer['phone'] ?? '' ),
		'customer_email'        => $text( $customer['email'] ?? '' ),
		'phone_country'         => $text( $customer['phone_country'] ?? '' ),
		'notes'                 => $text( $request->get_param( 'notes' ) ),
		'fulfillment_type'      => $text( $service['type'] ?? 'pickup' ),
		'pickup_time'           => yatoon_rest_order_time( $service['time'] ?? 'ASAP' ),
		'delivery_address'      => $text( $service['delivery_address'] ?? '' ),
		'delivery_postal_code'  => $text( $service['delivery_postcode'] ?? '' ),
		'table_label'           => $text( $service['table'] ?? '' ),
		'payment_method'        => $text( $payment['method'] ?? 'cash' ),
		'tip_amount'            => $text( $request->get_param( 'tip' ) ),
		'coupon_code'           => $text( $request->get_param( 'coupon' ) ),
		'items'                 => wp_json_encode( $cart ),
		'marketing_email_optin' => ! empty( $marketing['email'] ) ? '1' : '',
		'marketing_sms_optin'   => ! empty( $marketing['sms'] ) ? '1' : '',
		'yatoon_language'       => $text( $request->get_param( 'language' ) ),
		'bot_token'             => $text( $request->get_param( 'bot_token' ) ),
		'otp_token'             => $text( $request->get_param( 'otp_token' ) ),
	);
	if ( '' !== $text( $service['location_key'] ?? '' ) ) {
		$fields['location_key'] = $text( $service['location_key'] );
	}
	if ( '' === $fields['phone_country'] ) {
		unset( $fields['phone_country'] );
	}
	return $fields;
}

/**
 * Run checkout code with $_POST holding these fields (slashed, as WordPress delivers form posts), then restore it.
 *
 * @param array    $fields   Checkout fields.
 * @param callable $callback Work to run.
 * @return mixed
 */
function yatoon_rest_with_checkout_fields( $fields, $callback ) {
	$saved = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Saved only to restore it; REST authentication applies.
	$_POST = wp_slash( $fields );
	try {
		return call_user_func( $callback );
	} finally {
		$_POST = $saved;
	}
}

/**
 * Map a checkout error to a REST error with a useful status.
 *
 * @param WP_Error $error Checkout error.
 * @return WP_Error
 */
function yatoon_rest_checkout_error( WP_Error $error ) {
	$code   = (string) $error->get_error_code();
	$status = 400;
	if ( in_array( $code, array( 'ordering_paused', 'outside_hours', 'outside_ordering_hours', 'slot_full', 'too_soon', 'too_far', 'stock_low', 'missing_item', 'item_closed', 'checkout_busy', 'delivery_zone_unavailable' ), true ) ) {
		$status = 409;
	} elseif ( in_array( $code, array( 'login_required', 'yatoon_bot', 'pro_fulfillment' ), true ) ) {
		$status = 403;
	} elseif ( in_array( $code, array( 'yatoon_bot_unavailable', 'order_save', 'order_commit', 'notification_save' ), true ) ) {
		$status = 503;
	}
	$data = $error->get_error_data();
	if ( is_array( $data ) && isset( $data['status'] ) ) {
		$status = (int) $data['status'];
	}
	return new WP_Error( 'yatoon_' . preg_replace( '/^yatoon_/', '', $code ), $error->get_error_message(), array( 'status' => $status ) );
}

/** Price an order without saving it: lines, totals, delivery and the pickup time it would get. */
function yatoon_rest_quote_order( WP_REST_Request $request ) {
	if ( ! yatoon_security_rate_limit( 'api_quote', 90, MINUTE_IN_SECONDS ) ) {
		return new WP_Error( 'yatoon_rate_limited', __( 'Too many requests. Please wait a moment.', 'yatoon-menu-online-ordering' ), array( 'status' => 429 ) );
	}
	$fields = yatoon_rest_checkout_fields( $request );
	if ( is_wp_error( $fields ) ) {
		return $fields;
	}
	$payload = yatoon_rest_with_checkout_fields(
		$fields,
		static function () {
			return yatoon_collect_order_payload( false );
		}
	);
	if ( is_wp_error( $payload ) ) {
		return yatoon_rest_checkout_error( $payload );
	}
	$currency = yatoon_currency_code();
	$totals   = $payload['totals'];
	$response = rest_ensure_response(
		array(
			'items'       => yatoon_rest_format_order_items( $payload['items'], $currency ),
			'totals'      => array(
				'currency' => $currency,
				'subtotal' => yatoon_rest_money( $totals['subtotal'] ?? 0, $currency ),
				'discount' => yatoon_rest_money( $totals['discount'] ?? 0, $currency ),
				'tax'      => yatoon_rest_money( $totals['tax'] ?? 0, $currency ),
				'tip'      => yatoon_rest_money( $totals['tip'] ?? 0, $currency ),
				'fees'     => yatoon_rest_money( $totals['service'] ?? 0, $currency ),
				'total'    => yatoon_rest_money( $totals['total'] ?? 0, $currency ),
			),
			'coupon'      => (string) $payload['coupon_code'],
			'fulfillment' => array(
				'type'          => (string) $payload['fulfillment_type'],
				'time'          => (string) $payload['pickup_slot'],
				'location_key'  => (string) ( $payload['meta']['location_key'] ?? '' ),
				'delivery_zone' => (string) ( $payload['meta']['delivery_zone'] ?? '' ),
				'delivery_eta'  => (string) ( $payload['meta']['delivery_eta'] ?? '' ),
			),
		)
	);
	$response->header( 'Cache-Control', 'private, no-store' );
	return $response;
}

/**
 * Place a pay-in-person order (cash or manual). The same checks as the website checkout apply:
 * hours, stock, options, delivery area, coupons, kitchen capacity. Customer apps also pass the
 * website's bot check and SMS verification when those are turned on.
 */
function yatoon_rest_create_order( WP_REST_Request $request ) {
	$staff = yatoon_menu_can_manage_orders();
	if ( ! yatoon_security_rate_limit( $staff ? 'api_place_order_staff' : 'api_place_order', $staff ? 120 : 12, 5 * MINUTE_IN_SECONDS ) ) {
		return new WP_Error( 'yatoon_rate_limited', __( 'Too many order attempts. Please wait.', 'yatoon-menu-online-ordering' ), array( 'status' => 429 ) );
	}
	$payment = $request->get_param( 'payment' );
	$payment = is_array( $payment ) ? $payment : array();
	$method  = sanitize_key( (string) ( $payment['method'] ?? 'cash' ) );
	if ( ! in_array( $method, array( 'cash', 'manual' ), true ) ) {
		return new WP_Error( 'yatoon_online_payment', __( 'The API places pay-in-person orders (cash or manual). Send customers to the website checkout to pay online.', 'yatoon-menu-online-ordering' ), array( 'status' => 400 ) );
	}
	$record_payment = true === ( $payment['paid'] ?? false );
	if ( $record_payment && ! $staff ) {
		return yatoon_rest_forbidden( __( 'Only order managers can mark an order as paid.', 'yatoon-menu-online-ordering' ) );
	}
	$source       = strtolower( trim( (string) $request->get_param( 'source' ) ) );
	$external_ref = trim( (string) $request->get_param( 'external_ref' ) );
	if ( ( '' !== $source || '' !== $external_ref ) && ! $staff ) {
		return yatoon_rest_forbidden( __( 'Only order managers can set source or external_ref.', 'yatoon-menu-online-ordering' ) );
	}
	if ( '' !== $source && ( ! preg_match( '/^[a-z0-9_-]{2,40}$/D', $source ) || in_array( $source, array( 'website', 'app' ), true ) ) ) {
		return new WP_Error( 'rest_invalid_param', __( 'source must be 2 to 40 lowercase letters, digits, dashes or underscores, for example ubereats or pos. website and app are reserved.', 'yatoon-menu-online-ordering' ), array( 'status' => 400 ) );
	}
	if ( '' !== $external_ref && ! preg_match( '/^[\x21-\x7E]{1,100}$/D', $external_ref ) ) {
		return new WP_Error( 'rest_invalid_param', __( 'external_ref must be 1 to 100 characters without spaces.', 'yatoon-menu-online-ordering' ), array( 'status' => 400 ) );
	}
	if ( '' !== $external_ref && ! yatoon_orders_sync_columns() ) {
		return new WP_Error( 'yatoon_schema_pending', __( 'The order database is still being updated. Please try again in a minute.', 'yatoon-menu-online-ordering' ), array( 'status' => 503 ) );
	}
	if ( '' === $source ) {
		$source = $staff ? 'api' : 'app';
	}
	$key = (string) $request->get_header( 'idempotency_key' );
	if ( '' !== $key && ! preg_match( '/^[A-Za-z0-9_-]{16,100}$/D', $key ) ) {
		return new WP_Error( 'yatoon_idempotency_key', __( 'Idempotency-Key must be 16 to 100 letters, digits, dashes or underscores.', 'yatoon-menu-online-ordering' ), array( 'status' => 400 ) );
	}
	$fields = yatoon_rest_checkout_fields( $request );
	if ( is_wp_error( $fields ) ) {
		return $fields;
	}
	// Keys are scoped to the signed-in user. Guests share user 0, so their key is also tied to the
	// contact details: another guest reusing a key gets a new order, never someone else's.
	$scope = (string) get_current_user_id();
	if ( ! get_current_user_id() ) {
		$scope .= '|' . strtolower( trim( $fields['customer_email'] ) ) . '|' . preg_replace( '/\D+/', '', $fields['customer_phone'] );
	}
	$tracking = '' !== $key ? substr( hash_hmac( 'sha256', 'api|' . $scope . '|' . $key, wp_salt( 'auth' ) ), 0, 32 ) : '';
	// One order per source and external reference, whoever sends it: a platform that delivers the same
	// order twice, or two connectors racing, get the first order back.
	if ( '' !== $external_ref ) {
		$tracking = substr( hash_hmac( 'sha256', 'ext|' . $source . '|' . $external_ref, wp_salt( 'auth' ) ), 0, 32 );
	}
	$fields['payment_method'] = $method;
	$meta                     = array(
		'order_source' => $source,
		'external_ref' => $external_ref,
		'api_mode'     => $staff ? 'staff' : 'customer',
		'entered_by'   => $staff ? get_current_user_id() : 0,
	);
	if ( $staff ) {
		$meta['api_record_payment'] = $record_payment;
	}
	$placed                   = yatoon_rest_with_checkout_fields(
		$fields,
		static function () use ( $staff, $method, $tracking, $meta ) {
			if ( ! $staff ) {
				$challenge = apply_filters( 'yatoon_checkout_challenge', true, 'place_order' );
				if ( is_wp_error( $challenge ) ) {
					return $challenge;
				}
			}
			$skip_otp = static function () use ( $staff ) {
				return $staff;
			};
			add_filter( 'yatoon_checkout_skip_otp', $skip_otp );
			try {
				// Orders entered by staff belong to the guest, not to the staff account.
				return yatoon_place_pay_in_person_order( $method, $tracking, $staff ? 0 : get_current_user_id(), $meta );
			} finally {
				remove_filter( 'yatoon_checkout_skip_otp', $skip_otp );
			}
		}
	);
	if ( is_wp_error( $placed ) ) {
		return yatoon_rest_checkout_error( $placed );
	}
	$order    = yatoon_get_order( (int) $placed['id'] );
	$warnings = array();
	// Retry collection on the original order when its creation succeeded but the separate payment write failed.
	// Earlier 4.2.0 builds did not store the intent, so their matching pay-in-person orders can also be reconciled.
	if ( $record_payment && $order && $method === $order->payment_method &&
		false !== ( $order->order_meta['api_record_payment'] ?? true ) && 'paid' !== $order->payment_status ) {
		$paid  = yatoon_collect_cash_payment( (int) $placed['id'] );
		$order = yatoon_get_order( (int) $placed['id'] );
		if ( is_wp_error( $paid ) ) {
			/* translators: %s: reason */
			$warnings[] = sprintf( __( 'The order was placed but not marked paid: %s', 'yatoon-menu-online-ordering' ), $paid->get_error_message() );
		}
	}
	if ( ! $order ) {
		return new WP_Error( 'yatoon_order_commit', __( 'Could not confirm the saved order. Please contact the restaurant before submitting again.', 'yatoon-menu-online-ordering' ), array( 'status' => 503 ) );
	}
	$response = rest_ensure_response(
		array(
			'order'    => yatoon_rest_format_order( $order, true ),
			'tracking' => array(
				'key' => (string) $order->tracking_token,
				'url' => function_exists( 'yatoon_order_tracking_url' ) ? (string) yatoon_order_tracking_url( $order->order_number, $order->tracking_token ) : '',
			),
			'existing' => (bool) $placed['existing'],
			'warnings' => $warnings,
		)
	);
	$response->set_status( $placed['existing'] ? 200 : 201 );
	$response->header( 'Cache-Control', 'private, no-store' );
	return $response;
}

/** Shared argument schema for POST /orders and POST /orders/quote. */
function yatoon_rest_order_args() {
	return array(
		'items'       => yatoon_rest_arg( 'array', __( 'Lines: item_id, quantity, options (group and option, or group_id and option_id), instructions.', 'yatoon-menu-online-ordering' ), array( 'required' => true ) ),
		'customer'    => yatoon_rest_arg( 'object', __( 'name, phone, email, phone_country.', 'yatoon-menu-online-ordering' ) ),
		'fulfillment' => yatoon_rest_arg( 'object', __( 'type (pickup, delivery, dinein), time (ASAP or a time), location_key, table, delivery_address, delivery_postcode.', 'yatoon-menu-online-ordering' ) ),
		'payment'     => yatoon_rest_arg(
			'object',
			__( 'method: cash or manual; paid: true to record payment (order managers).', 'yatoon-menu-online-ordering' ),
			array( 'properties' => array( 'paid' => array( 'type' => 'boolean' ) ) )
		),
		'notes'       => yatoon_rest_arg( 'string', __( 'Order note for the restaurant.', 'yatoon-menu-online-ordering' ) ),
		'coupon'      => yatoon_rest_arg( 'string', __( 'Promo code.', 'yatoon-menu-online-ordering' ) ),
		'tip'         => yatoon_rest_arg( array( 'number', 'string' ), __( 'Tip amount.', 'yatoon-menu-online-ordering' ) ),
		'language'    => yatoon_rest_arg( 'string', __( 'Customer language for messages, for example es_MX.', 'yatoon-menu-online-ordering' ) ),
		'marketing'   => yatoon_rest_arg( 'object', __( 'email and sms: true when the customer opted in.', 'yatoon-menu-online-ordering' ) ),
		'bot_token'   => yatoon_rest_arg( 'string', __( 'Turnstile or hCaptcha token, when the website uses one (customer apps).', 'yatoon-menu-online-ordering' ) ),
		'otp_token'   => yatoon_rest_arg( 'string', __( 'Phone verification token, when SMS verification is on (customer apps).', 'yatoon-menu-online-ordering' ) ),
		'source'      => yatoon_rest_arg( 'string', __( 'Where the order came from, for example pos or ubereats (order managers).', 'yatoon-menu-online-ordering' ) ),
		'external_ref' => yatoon_rest_arg( 'string', __( 'The order ID in that system. The same source and external_ref always return the first order (order managers).', 'yatoon-menu-online-ordering' ) ),
	);
}

/* ── Routes ──────────────────────────────────────────────────────────────── */

function yatoon_rest_register_routes() {
	$ns      = YATOON_REST_NAMESPACE;
	$id_arg  = array(
		'id' => array(
			'type'              => 'integer',
			'minimum'           => 1,
			'validate_callback' => 'rest_validate_request_arg',
		),
	);
	$lang    = yatoon_rest_arg( 'string', __( 'Language for dish text, for example zh_CN or es_MX.', 'yatoon-menu-online-ordering' ) );
	$order_statuses = array( 'new', 'preparing', 'ready', 'done' );

	register_rest_route(
		$ns,
		'/store',
		array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => 'yatoon_rest_get_store',
			'permission_callback' => 'yatoon_rest_permission_public',
		)
	);
	register_rest_route(
		$ns,
		'/menu',
		array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => 'yatoon_rest_get_menu',
			'permission_callback' => 'yatoon_rest_permission_public',
			'args'                => array(
				'lang'           => $lang,
				'location'       => yatoon_rest_arg( 'string', __( 'Only dishes offered at this location key.', 'yatoon-menu-online-ordering' ) ),
				'include_hidden' => yatoon_rest_arg( 'boolean', __( 'Menu managers only: include hidden dishes.', 'yatoon-menu-online-ordering' ), array( 'default' => false ) ),
			),
		)
	);
	register_rest_route(
		$ns,
		'/menu/items/(?P<id>\d+)',
		array(
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => 'yatoon_rest_get_menu_item',
				'permission_callback' => 'yatoon_rest_permission_public',
				'args'                => $id_arg + array( 'lang' => $lang ),
			),
			array(
				'methods'             => WP_REST_Server::EDITABLE,
				'callback'            => 'yatoon_rest_update_menu_item',
				'permission_callback' => 'yatoon_rest_permission_menu_manager',
				'args'                => $id_arg + array(
					'price'          => yatoon_rest_arg( 'number', __( 'New price.', 'yatoon-menu-online-ordering' ), array( 'minimum' => 0, 'maximum' => 999999 ) ),
					'stock'          => yatoon_rest_arg( array( 'integer', 'null' ), __( 'Stock quantity: 0 is sold out, null is unlimited.', 'yatoon-menu-online-ordering' ), array( 'minimum' => -1, 'maximum' => 9999999 ) ),
					'visible'        => yatoon_rest_arg( 'boolean', __( 'Show or hide the dish on the menu.', 'yatoon-menu-online-ordering' ) ),
					'sold_out_today' => yatoon_rest_arg( 'boolean', __( 'Mark sold out until midnight (true) or available again (false).', 'yatoon-menu-online-ordering' ) ),
				),
			),
		)
	);
	register_rest_route(
		$ns,
		'/orders/quote',
		array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => 'yatoon_rest_quote_order',
			'permission_callback' => 'yatoon_rest_permission_public',
			'args'                => yatoon_rest_order_args(),
		)
	);
	register_rest_route(
		$ns,
		'/orders',
		array(
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => 'yatoon_rest_create_order',
				'permission_callback' => 'yatoon_rest_permission_create_order',
				'args'                => yatoon_rest_order_args(),
			),
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => 'yatoon_rest_get_orders',
				'permission_callback' => 'yatoon_rest_permission_orders',
				'args'                => yatoon_rest_paging_args() + array(
					'status'   => yatoon_rest_arg( 'string', __( 'Comma-separated statuses, for example new,preparing.', 'yatoon-menu-online-ordering' ) ),
					'after'    => yatoon_rest_arg( 'string', __( 'Orders created at or after this time (RFC 3339).', 'yatoon-menu-online-ordering' ), array( 'format' => 'date-time' ) ),
					'before'   => yatoon_rest_arg( 'string', __( 'Orders created before this time (RFC 3339).', 'yatoon-menu-online-ordering' ), array( 'format' => 'date-time' ) ),
					'search'   => yatoon_rest_arg( 'string', __( 'Order number or its beginning.', 'yatoon-menu-online-ordering' ) ),
					'since_id' => yatoon_rest_arg( 'integer', __( 'Only orders with a larger ID, oldest first (for polling).', 'yatoon-menu-online-ordering' ), array( 'minimum' => 0 ) ),
					'updated_after' => yatoon_rest_arg( 'string', __( 'Orders changed at or after this time (RFC 3339), oldest change first (for syncing status changes).', 'yatoon-menu-online-ordering' ), array( 'format' => 'date-time' ) ),
					'source'   => yatoon_rest_arg( 'string', __( 'Only orders from this source: website, app, api or an integration name.', 'yatoon-menu-online-ordering' ) ),
					'external_ref' => yatoon_rest_arg( 'string', __( 'Only the order with this external reference.', 'yatoon-menu-online-ordering' ) ),
				),
			),
		)
	);
	register_rest_route(
		$ns,
		'/orders/(?P<id>\d+)',
		array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => 'yatoon_rest_get_order',
			'permission_callback' => 'yatoon_rest_permission_orders',
			'args'                => $id_arg,
		)
	);
	register_rest_route(
		$ns,
		'/orders/(?P<id>\d+)/status',
		array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => 'yatoon_rest_update_order_status',
			'permission_callback' => 'yatoon_rest_permission_orders',
			'args'                => $id_arg + array(
				'status'   => yatoon_rest_arg( 'string', __( 'New kitchen status.', 'yatoon-menu-online-ordering' ), array( 'required' => true, 'enum' => $order_statuses ) ),
				'expected' => yatoon_rest_arg( 'string', __( 'The status you last saw; the change is refused if another device moved the order.', 'yatoon-menu-online-ordering' ) ),
				'undo'     => yatoon_rest_arg( 'boolean', __( 'Allow moving the order back a step (order managers).', 'yatoon-menu-online-ordering' ), array( 'default' => false ) ),
			),
		)
	);
	register_rest_route(
		$ns,
		'/orders/(?P<id>\d+)/cancel',
		array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => 'yatoon_rest_cancel_order',
			'permission_callback' => 'yatoon_rest_permission_order_manager',
			'args'                => $id_arg + array(
				'reason'   => yatoon_rest_arg( 'string', __( 'Cancellation reason shown to staff.', 'yatoon-menu-online-ordering' ), array( 'default' => '' ) ),
				'restock'  => yatoon_rest_arg( 'boolean', __( 'Return the dishes to stock.', 'yatoon-menu-online-ordering' ), array( 'default' => false ) ),
				'expected' => yatoon_rest_arg( 'string', __( 'The status you last saw.', 'yatoon-menu-online-ordering' ) ),
			),
		)
	);
	register_rest_route(
		$ns,
		'/orders/(?P<id>\d+)/collect-payment',
		array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => 'yatoon_rest_collect_payment',
			'permission_callback' => 'yatoon_rest_permission_order_manager',
			'args'                => $id_arg,
		)
	);
	register_rest_route(
		$ns,
		'/reservations',
		array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => 'yatoon_rest_get_reservations',
			'permission_callback' => 'yatoon_rest_permission_reservations',
			'args'                => yatoon_rest_paging_args() + array(
				'status' => yatoon_rest_arg( 'string', __( 'Comma-separated statuses, for example pending,confirmed.', 'yatoon-menu-online-ordering' ) ),
				'from'   => yatoon_rest_arg( 'string', __( 'First date (YYYY-MM-DD).', 'yatoon-menu-online-ordering' ) ),
				'to'     => yatoon_rest_arg( 'string', __( 'Last date (YYYY-MM-DD).', 'yatoon-menu-online-ordering' ) ),
			),
		)
	);
	register_rest_route(
		$ns,
		'/reservations/(?P<id>\d+)',
		array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => 'yatoon_rest_get_reservation',
			'permission_callback' => 'yatoon_rest_permission_reservations',
			'args'                => $id_arg,
		)
	);
	register_rest_route(
		$ns,
		'/reservations/(?P<id>\d+)/status',
		array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => 'yatoon_rest_update_reservation_status',
			'permission_callback' => 'yatoon_rest_permission_reservations',
			'args'                => $id_arg + array(
				'status'   => yatoon_rest_arg( 'string', __( 'New reservation status.', 'yatoon-menu-online-ordering' ), array( 'required' => true, 'enum' => array_keys( yatoon_reservation_status_labels() ) ) ),
				'table'    => yatoon_rest_arg( 'string', __( 'Table label.', 'yatoon-menu-online-ordering' ) ),
				'expected' => yatoon_rest_arg( 'string', __( 'The status you last saw.', 'yatoon-menu-online-ordering' ) ),
				'version'  => yatoon_rest_arg( 'integer', __( 'The version you last saw.', 'yatoon-menu-online-ordering' ) ),
			),
		)
	);
}
add_action( 'rest_api_init', 'yatoon_rest_register_routes' );
