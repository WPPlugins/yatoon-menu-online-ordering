<?php
defined('ABSPATH') || exit;

add_action('wp_ajax_yatoon_place_order', 'yatoon_ajax_place_order');
add_action('wp_ajax_nopriv_yatoon_place_order', 'yatoon_ajax_place_order');
add_action('wp_ajax_yatoon_preview_order', 'yatoon_ajax_preview_order');
add_action('wp_ajax_nopriv_yatoon_preview_order', 'yatoon_ajax_preview_order');
add_action('wp_ajax_yatoon_send_otp', 'yatoon_ajax_send_otp');
add_action('wp_ajax_nopriv_yatoon_send_otp', 'yatoon_ajax_send_otp');
add_action('wp_ajax_yatoon_verify_otp', 'yatoon_ajax_verify_otp');
add_action('wp_ajax_nopriv_yatoon_verify_otp', 'yatoon_ajax_verify_otp');
add_action('wp_ajax_yatoon_update_order_status', 'yatoon_ajax_update_order_status');
add_action('wp_ajax_yatoon_delete_order', 'yatoon_ajax_delete_order');
add_action('wp_ajax_yatoon_toggle_featured', 'yatoon_ajax_toggle_featured');
add_action('wp_ajax_yatoon_kitchen_orders', 'yatoon_ajax_kitchen_orders');
add_action('wp_ajax_yatoon_order_status', 'yatoon_ajax_order_status');
add_action('wp_ajax_nopriv_yatoon_order_status', 'yatoon_ajax_order_status');
add_action('wp_ajax_yatoon_auth_session', 'yatoon_ajax_auth_session');
add_action('wp_ajax_nopriv_yatoon_auth_session', 'yatoon_ajax_auth_session');
add_action('wp_ajax_yatoon_auth_register', 'yatoon_ajax_auth_register');
add_action('wp_ajax_nopriv_yatoon_auth_register', 'yatoon_ajax_auth_register');
add_action('wp_ajax_yatoon_auth_login', 'yatoon_ajax_auth_login');
add_action('wp_ajax_nopriv_yatoon_auth_login', 'yatoon_ajax_auth_login');
add_action('wp_ajax_yatoon_auth_google', 'yatoon_ajax_auth_google');
add_action('wp_ajax_nopriv_yatoon_auth_google', 'yatoon_ajax_auth_google');
add_action('wp_ajax_yatoon_auth_facebook', 'yatoon_ajax_auth_facebook');
add_action('wp_ajax_nopriv_yatoon_auth_facebook', 'yatoon_ajax_auth_facebook');
add_action('wp_ajax_yatoon_auth_apple', 'yatoon_ajax_auth_apple');
add_action('wp_ajax_nopriv_yatoon_auth_apple', 'yatoon_ajax_auth_apple');
add_action('wp_ajax_yatoon_auth_logout', 'yatoon_ajax_auth_logout');
add_action('wp_ajax_nopriv_yatoon_auth_logout', 'yatoon_ajax_auth_logout');
add_action('wp_ajax_yatoon_account_data', 'yatoon_ajax_account_data');
add_action('wp_ajax_nopriv_yatoon_account_data', 'yatoon_ajax_account_data');
add_action('wp_ajax_yatoon_toggle_favorite', 'yatoon_ajax_toggle_favorite');
add_action('wp_ajax_nopriv_yatoon_toggle_favorite', 'yatoon_ajax_toggle_favorite');
add_action('wp_ajax_yatoon_submit_reservation', 'yatoon_ajax_submit_reservation');
add_action('wp_ajax_nopriv_yatoon_submit_reservation', 'yatoon_ajax_submit_reservation');
add_action('wp_ajax_yatoon_update_reservation_status', 'yatoon_ajax_update_reservation_status');

function yatoon_ajax_place_order() {
    check_ajax_referer('yatoon_order_nonce', 'nonce');

    if (!yatoon_security_rate_limit('place_order', 12, 5 * MINUTE_IN_SECONDS)) {
        wp_send_json_error('Too many order attempts. Please wait a few minutes and try again.');
    }

    if (!yatoon_setting('ordering_enabled', 0)) {
        wp_send_json_error('Online ordering is currently disabled.');
    }
    if (!yatoon_ordering_accepting_orders()) {
        wp_send_json_error(yatoon_ordering_closed_message());
    }

    $payload = yatoon_collect_order_payload();
    if (is_wp_error($payload)) {
        wp_send_json_error($payload->get_error_message());
    }

    if (yatoon_setting('sms_enabled', 0)) {
        $otp_result = yatoon_validate_otp_token($payload['customer_phone'], sanitize_text_field(wp_unslash($_POST['otp_token'] ?? '')));
        if (is_wp_error($otp_result)) {
            wp_send_json_error($otp_result->get_error_message());
        }
    }

    $order_number = yatoon_generate_unique_order_number();
    $tracking_token = yatoon_generate_tracking_token();
    $restaurant   = yatoon_setting('restaurant_name', 'Restaurant');
    $location     = $payload['meta']['location_name'] ?? yatoon_setting('location_name', $restaurant);
    $fulfillment  = yatoon_fulfillment_label($payload['fulfillment_type']);
    $customer_id  = get_current_user_id();

    global $wpdb;
    $table = $wpdb->prefix . 'yatoon_orders';

    $insert = [
        'order_number'     => $order_number,
        'customer_id'      => $customer_id,
        'customer_name'    => $payload['customer_name'],
        'customer_phone'   => $payload['customer_phone'],
        'customer_email'   => $payload['customer_email'],
        'items_json'       => wp_json_encode($payload['items']),
        'subtotal'         => $payload['totals']['subtotal'],
        'discount_total'   => $payload['totals']['discount'],
        'tax_total'        => $payload['totals']['tax'],
        'tip_total'        => $payload['totals']['tip'],
        'service_total'    => $payload['totals']['service'],
        'total'            => $payload['totals']['total'],
        'notes'            => $payload['notes'],
        'fulfillment_type' => $payload['fulfillment_type'],
        'pickup_slot'      => $payload['pickup_slot'],
        'payment_method'   => $payload['payment_method'],
        'payment_status'   => $payload['payment_status'],
        'coupon_code'      => $payload['coupon_code'],
        'tracking_token'   => $tracking_token,
        'location_name'    => $location,
        'status'           => 'new',
        'order_meta'       => wp_json_encode($payload['meta']),
    ];

    $stock_result = yatoon_reserve_stock_for_order($payload['items']);
    if (is_wp_error($stock_result)) {
        wp_send_json_error($stock_result->get_error_message());
    }

    $result = $wpdb->insert($table, $insert); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    if (!$result) {
        yatoon_restore_stock_for_order($payload['items']);
        wp_send_json_error('We could not save your order. Please try again.');
    }
    yatoon_clear_order_slot_capacity_cache($payload['pickup_slot']);
    yatoon_after_order_created((int) $wpdb->insert_id, (float) $payload['totals']['total'], $customer_id);

    $items_text = yatoon_render_items_text($payload['items']);
    if (yatoon_setting('email_enabled', 1) && $payload['customer_email']) {
        yatoon_send_confirmation_email(
            $payload['customer_email'],
            $payload['customer_name'],
            $order_number,
            $items_text,
            $payload['totals'],
            $restaurant,
            $fulfillment,
            $payload['pickup_slot']
        );
    }

    yatoon_send_restaurant_notification(
        array_merge($insert, ['order_number' => $order_number]),
        $items_text
    );
    yatoon_send_cloud_print_order(array_merge($insert, ['order_number' => $order_number]), $items_text);

    if (yatoon_setting('sms_enabled', 0) && $payload['customer_phone']) {
        yatoon_send_sms(
            $payload['customer_phone'],
            sprintf(
                'Hi %s! Your order #%s has been received. %s at %s. Total $%0.2f.',
                $payload['customer_name'],
                $order_number,
                $fulfillment,
                $payload['pickup_slot'] ?: 'ASAP',
                (float) $payload['totals']['total']
            )
        );
    }

    if ($customer_id) {
        update_user_meta($customer_id, 'yatoon_last_order_email', $payload['customer_email']);
        if ($payload['customer_phone']) {
            update_user_meta($customer_id, 'yatoon_phone', $payload['customer_phone']);
        }
        update_user_meta($customer_id, 'yatoon_phone_verified', yatoon_setting('sms_enabled', 0) ? 1 : (int) get_user_meta($customer_id, 'yatoon_phone_verified', true));
    }

    wp_send_json_success([
        'order_number' => $order_number,
        'total'        => number_format((float) $payload['totals']['total'], 2),
        'subtotal'     => number_format((float) $payload['totals']['subtotal'], 2),
        'discount'     => number_format((float) $payload['totals']['discount'], 2),
        'tax'          => number_format((float) $payload['totals']['tax'], 2),
        'tip'          => number_format((float) $payload['totals']['tip'], 2),
        'pickup_time'  => $payload['pickup_slot'],
        'coupon_code'  => $payload['coupon_code'],
        'sms'          => (bool) ($payload['customer_phone'] && yatoon_setting('sms_enabled', 0)),
        'email'        => (bool) ($payload['customer_email'] && yatoon_setting('email_enabled', 1)),
        'status_url'   => function_exists('yatoon_order_tracking_url') ? yatoon_order_tracking_url($order_number, $tracking_token) : add_query_arg(['order' => rawurlencode($order_number), 'key' => rawurlencode($tracking_token)], yatoon_ordering_page_url()),
        'tracking_key'  => $tracking_token,
    ]);
}

function yatoon_after_order_created($order_id, $order_total, $customer_id = 0) {
    $customer_id = $customer_id ?: get_current_user_id();
    if ($customer_id && (int) yatoon_setting('loyalty_enabled', 1) === 1) {
        $rate   = max(0, (float) yatoon_setting('loyalty_points_per_dollar', 1));
        $points = (int) floor(max(0, (float) $order_total) * $rate);
        if ($points > 0) {
            $current = (int) get_user_meta($customer_id, 'yatoon_loyalty_points', true);
            update_user_meta($customer_id, 'yatoon_loyalty_points', $current + $points);
            update_user_meta($customer_id, 'yatoon_loyalty_last_award', [
                'order_id' => (int) $order_id,
                'points'   => $points,
                'date'     => current_time('mysql', true),
            ]);
        }
    }

    if ((int) yatoon_setting('followup_email_enabled', 0) === 1 && $order_id > 0 && !wp_next_scheduled('yatoon_send_followup_email', [(int) $order_id])) {
        $days = max(1, (int) yatoon_setting('followup_email_delay_days', 7));
        wp_schedule_single_event(time() + ($days * DAY_IN_SECONDS), 'yatoon_send_followup_email', [(int) $order_id]);
    }
}

add_action('yatoon_send_followup_email', 'yatoon_send_followup_email');
function yatoon_send_followup_email($order_id) {
    $order = yatoon_get_order((int) $order_id);
    if (!$order || empty($order->customer_email)) {
        return;
    }

    $subject = yatoon_setting('followup_email_subject', 'Ready for your next order?');
    $coupon  = trim((string) yatoon_setting('followup_coupon_code', ''));
    $body    = yatoon_setting('followup_email_body', "Hi {customer_name},\n\nThanks again for ordering from {restaurant_name}. We would love to cook for you again soon.\n\n{coupon_line}\n\nOrder online: {ordering_url}");
    $coupon_line = $coupon ? 'Use code ' . $coupon . ' on your next order.' : '';
    $body = strtr($body, [
        '{customer_name}'   => $order->customer_name,
        '{restaurant_name}' => yatoon_setting('restaurant_name', 'Restaurant'),
        '{coupon_code}'     => $coupon,
        '{coupon_line}'     => $coupon_line,
        '{ordering_url}'    => yatoon_ordering_page_url(),
    ]);

    wp_mail($order->customer_email, $subject, $body);
}

function yatoon_ajax_preview_order() {
    check_ajax_referer('yatoon_order_nonce', 'nonce');

    if (!yatoon_security_rate_limit('preview_order', 90, MINUTE_IN_SECONDS)) {
        wp_send_json_error('Too many cart updates. Please wait a moment and try again.');
    }

    $payload = yatoon_collect_order_payload(false);
    if (is_wp_error($payload)) {
        wp_send_json_error($payload->get_error_message());
    }

    wp_send_json_success([
        'totals'      => array_map(static function ($value) {
            return number_format((float) $value, 2);
        }, $payload['totals']),
        'coupon_code' => $payload['coupon_code'],
        'delivery'    => [
            'zone' => $payload['meta']['delivery_zone'] ?? '',
            'eta'  => $payload['meta']['delivery_eta'] ?? '',
        ],
        'summary'     => yatoon_render_items_text($payload['items']),
    ]);
}

function yatoon_collect_order_payload($require_customer = true) {
    // phpcs:disable WordPress.Security.NonceVerification.Missing -- Callers verify yatoon_order_nonce before collecting order payload.
    $name            = sanitize_text_field(wp_unslash($_POST['customer_name'] ?? ''));
    $phone           = sanitize_text_field(wp_unslash($_POST['customer_phone'] ?? ''));
    $email           = sanitize_email(wp_unslash($_POST['customer_email'] ?? ''));
    $notes           = sanitize_textarea_field(wp_unslash($_POST['notes'] ?? ''));
    $fulfillment     = sanitize_key(wp_unslash($_POST['fulfillment_type'] ?? 'pickup'));
    $pickup_slot     = sanitize_text_field(wp_unslash($_POST['pickup_time'] ?? 'ASAP'));
    $payment_method  = sanitize_key(wp_unslash($_POST['payment_method'] ?? 'cash'));
    $tip             = (float) sanitize_text_field(wp_unslash($_POST['tip_amount'] ?? 0));
    $coupon_code     = sanitize_text_field(wp_unslash($_POST['coupon_code'] ?? ''));
    $delivery_addr   = sanitize_textarea_field(wp_unslash($_POST['delivery_address'] ?? ''));
    $table_label     = sanitize_text_field(wp_unslash($_POST['table_label'] ?? ''));
    $location_key    = sanitize_key(wp_unslash($_POST['location_key'] ?? yatoon_current_location_key()));
    $location        = yatoon_get_location($location_key);

    $items = yatoon_decode_request_json(wp_unslash($_POST['items'] ?? '[]')); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON cart items are decoded then sanitized and validated item-by-item.
    // phpcs:enable WordPress.Security.NonceVerification.Missing
    if (empty($items)) {
        return new WP_Error('empty_cart', 'Your cart is empty.');
    }

    if (count($items) > 100) {
        return new WP_Error('cart_too_large', 'Please reduce the number of cart items before ordering.');
    }

    if ($require_customer && (int) yatoon_setting('customer_accounts_enabled', 1) === 1 && (int) yatoon_setting('require_login_checkout', 0) === 1 && !is_user_logged_in()) {
        return new WP_Error('login_required', 'Please sign in or create an account before placing this order.');
    }

    if ($require_customer && $name === '') {
        return new WP_Error('missing_name', 'Please enter your name.');
    }

    if ($require_customer && $phone === '') {
        return new WP_Error('missing_phone', 'Please enter your phone number.');
    }

    if ($require_customer && ($email === '' || !is_email($email))) {
        return new WP_Error('missing_email', 'Please enter a valid email address.');
    }

    if ($table_label !== '' && yatoon_is_qr_table_label($table_label) && $fulfillment !== 'delivery') {
        $fulfillment = 'dinein';
    }

    if (in_array($fulfillment, ['delivery', 'dinein'], true) && !yatoon_security_feature_allowed('advanced_fulfillment')) {
        return new WP_Error('pro_fulfillment', ucfirst($fulfillment) . ' ordering requires an active Yatoon Pro license.');
    }

    if (!in_array($fulfillment, yatoon_enabled_fulfillment_types(), true) && $fulfillment !== 'dinein') {
        $fulfillment = 'pickup';
    }

    if ($fulfillment === 'delivery' && $delivery_addr === '') {
        return new WP_Error('missing_delivery', 'Please add a delivery address.');
    }

    if ($fulfillment === 'dinein' && $table_label === '') {
        return new WP_Error('missing_table', 'Please add a table or pickup spot.');
    }

    if (!yatoon_ordering_accepting_orders()) {
        return new WP_Error('ordering_paused', yatoon_ordering_closed_message());
    }

    $normalized = yatoon_normalize_cart_items($items);
    if (is_wp_error($normalized)) {
        return $normalized;
    }

    $delivery_zone = null;
    if ($fulfillment === 'delivery') {
        $zones = yatoon_parse_delivery_zones();
        if (!empty($zones)) {
            $delivery_zone = yatoon_match_delivery_zone($delivery_addr);
            if (!$delivery_zone) {
                return new WP_Error('delivery_zone_unavailable', 'Delivery is not available for that address. Please choose pickup or contact the restaurant.');
            }

            $subtotal_for_zone = array_sum(array_map(static function ($item) {
                return (float) $item['line_total'];
            }, $normalized));

            if ($subtotal_for_zone < (float) $delivery_zone['minimum']) {
                return new WP_Error('delivery_minimum', sprintf('%s delivery requires a minimum order of $%0.2f.', $delivery_zone['name'], (float) $delivery_zone['minimum']));
            }
        }
    }

    $totals = yatoon_calculate_totals($normalized, $coupon_code, $tip, $fulfillment, $delivery_zone);
    if (is_wp_error($totals)) {
        if ($require_customer && $coupon_code !== '' && in_array($totals->get_error_code(), ['coupon_invalid', 'coupon_minimum'], true)) {
            // Checkout should not block a valid food order just because a promo code is unusable.
            $coupon_code = '';
            $totals = yatoon_calculate_totals($normalized, '', $tip, $fulfillment, $delivery_zone);
            if (is_wp_error($totals)) {
                return $totals;
            }
        } else {
            return $totals;
        }
    }

    $normalized_slot = yatoon_normalize_pickup_slot($pickup_slot, $normalized);
    if (is_wp_error($normalized_slot)) {
        return $normalized_slot;
    }

    if (!yatoon_order_slot_has_capacity($normalized_slot)) {
        return new WP_Error('slot_full', 'That time is no longer available. Please choose another time.');
    }

    return [
        'customer_name'   => $name,
        'customer_phone'  => $phone,
        'customer_email'  => $email,
        'notes'           => $notes,
        'fulfillment_type'=> $fulfillment,
        'pickup_slot'     => $normalized_slot,
        'payment_method'  => in_array($payment_method, ['cash', 'card', 'square', 'paypal', 'manual'], true) ? $payment_method : 'cash',
        'payment_status'  => $payment_method === 'cash' ? 'pending' : 'authorized',
        'coupon_code'     => strtoupper($coupon_code),
        'items'           => $normalized,
        'totals'          => $totals,
        'meta'            => [
            'delivery_address' => $delivery_addr,
            'delivery_zone'    => $delivery_zone['name'] ?? '',
            'delivery_eta'     => $delivery_zone['eta'] ?? '',
            'delivery_minimum' => $delivery_zone['minimum'] ?? 0,
            'table_label'      => $table_label,
            'location_key'     => $location['key'] ?? '',
            'location_name'    => $location['name'] ?? '',
        ],
    ];
}

function yatoon_ajax_submit_reservation() {
    check_ajax_referer('yatoon_order_nonce', 'nonce');

    if (!yatoon_security_rate_limit('submit_reservation', 8, 10 * MINUTE_IN_SECONDS)) {
        wp_send_json_error('Too many reservation attempts. Please wait a few minutes and try again.');
    }

    $name = sanitize_text_field(wp_unslash($_POST['customer_name'] ?? ''));
    $phone = sanitize_text_field(wp_unslash($_POST['customer_phone'] ?? ''));
    $email = sanitize_email(wp_unslash($_POST['customer_email'] ?? ''));
    $party = max(1, min((int) yatoon_setting('reservation_max_party', 12), (int) sanitize_text_field(wp_unslash($_POST['party_size'] ?? 2))));
    $date = sanitize_text_field(wp_unslash($_POST['reservation_date'] ?? ''));
    $time = sanitize_text_field(wp_unslash($_POST['reservation_time'] ?? ''));
    $notes = sanitize_textarea_field(wp_unslash($_POST['notes'] ?? ''));
    $location = yatoon_get_location(sanitize_key(wp_unslash($_POST['location_key'] ?? '')));

    if ($name === '' || $phone === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $time === '') {
        wp_send_json_error('Please enter your name, phone, date, and time.');
    }

    if ($date < wp_date('Y-m-d')) {
        wp_send_json_error('Please choose a future date.');
    }

    $capacity = (int) yatoon_setting('reservation_capacity_per_slot', 0);
    if ($capacity > 0 && yatoon_reservation_slot_guest_count($date, $time, $location['key'] ?? '') + $party > $capacity) {
        wp_send_json_error('That reservation time is full. Please choose another time.');
    }

    global $wpdb;
    $number = yatoon_generate_reservation_number();
    $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->prefix . 'yatoon_reservations',
        [
            'reservation_number' => $number,
            'customer_name'      => $name,
            'customer_phone'     => $phone,
            'customer_email'     => $email,
            'party_size'         => $party,
            'reservation_date'   => $date,
            'reservation_time'   => $time,
            'location_key'       => $location['key'] ?? '',
            'location_name'      => $location['name'] ?? '',
            'notes'              => $notes,
            'status'             => 'pending',
            'created_at'         => current_time('mysql', true),
        ]
    );
    $reservation = yatoon_get_reservation((int) $wpdb->insert_id);
    if ($reservation) {
        yatoon_send_reservation_email($reservation, 'request');
    }

    wp_send_json_success(['reservation_number' => $number]);
}

function yatoon_reservation_slot_guest_count($date, $time, $location_key) {
    global $wpdb;
    $table = esc_sql($wpdb->prefix . 'yatoon_reservations');
    // phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Custom reservation capacity check.
    return (int) $wpdb->get_var(
        $wpdb->prepare(
            'SELECT COALESCE(SUM(party_size),0) FROM `' . $table . "` WHERE reservation_date=%s AND reservation_time=%s AND location_key=%s AND status IN ('pending','confirmed','seated')",
            $date,
            $time,
            $location_key
        )
    ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
    // phpcs:enable WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
}

function yatoon_ajax_update_reservation_status() {
    check_ajax_referer('yatoon_admin_nonce', 'nonce');
    if (!current_user_can('manage_options') && !current_user_can('yatoon_manage_reservations')) {
        wp_send_json_error('Unauthorized');
    }
    $id = absint($_POST['reservation_id'] ?? 0);
    $status = sanitize_key(wp_unslash($_POST['status'] ?? ''));
    if (!$id || !in_array($status, ['pending', 'confirmed', 'cancelled', 'seated'], true)) {
        wp_send_json_error('Invalid reservation update.');
    }
    global $wpdb;
    $wpdb->update($wpdb->prefix . 'yatoon_reservations', ['status' => $status], ['id' => $id]); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    $reservation = yatoon_get_reservation($id);
    if ($reservation && $status === 'confirmed') {
        yatoon_send_reservation_email($reservation, 'confirm');
    } elseif ($reservation && $status === 'cancelled') {
        yatoon_send_reservation_email($reservation, 'cancel');
    }
    wp_send_json_success(['status' => $status]);
}

function yatoon_decode_request_json($raw) {
    $raw = (string) $raw;
    if (strlen($raw) > 65535) {
        return [];
    }

    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

function yatoon_normalize_cart_items($items) {
    $normalized = [];

    foreach ($items as $item) {
        $item_id = isset($item['id']) ? (int) $item['id'] : 0;
        $qty     = isset($item['qty']) ? min(100, max(1, (int) $item['qty'])) : 1;
        $menu    = yatoon_get_menu_item($item_id);

        if (!$menu || !$menu->active) {
            return new WP_Error('missing_item', 'One of the items in your cart is no longer available.');
        }

        if (!yatoon_item_is_available_now($menu)) {
            return new WP_Error('item_closed', $menu->name . ' is not available right now.');
        }

        if ($menu->stock_qty >= 0 && $qty > $menu->stock_qty) {
            return new WP_Error('stock_low', sprintf('%s only has %d left.', $menu->name, $menu->stock_qty));
        }

        if ($menu->max_per_order > 0 && $qty > $menu->max_per_order) {
            return new WP_Error('qty_high', sprintf('You can only order %d of %s at once.', $menu->max_per_order, $menu->name));
        }

        $modifier_result = yatoon_normalize_item_modifiers($menu, $item['modifiers'] ?? []);
        if (is_wp_error($modifier_result)) {
            return $modifier_result;
        }

        $unit_price = (float) $menu->price + (float) $modifier_result['extra_total'];
        $line_total = $unit_price * $qty;

        $normalized[] = [
            'id'              => $menu->id,
            'name'            => $menu->name,
            'qty'             => $qty,
            'base_price'      => (float) $menu->price,
            'unit_price'      => round($unit_price, 2),
            'modifier_total'  => round((float) $modifier_result['extra_total'], 2),
            'line_total'      => round($line_total, 2),
            'modifiers'       => $modifier_result['groups'],
        ];
    }

    return $normalized;
}

function yatoon_normalize_item_modifiers($menu, $submitted) {
    $groups      = [];
    $extra_total = 0;
    $submitted   = is_array($submitted) ? $submitted : [];

    foreach ($menu->modifiers as $group) {
        $group_name   = sanitize_text_field($group['name'] ?? '');
        $required     = !empty($group['required']);
        $max_choices  = max(1, (int) ($group['max'] ?? 1));
        $submitted_for_group = [];

        foreach ($submitted as $selected) {
            $selected_group = sanitize_text_field($selected['group'] ?? '');
            if ($selected_group !== $group_name) {
                continue;
            }

            $raw_options = $selected['options'] ?? [];
            if (!is_array($raw_options)) {
                $raw_options = [$selected['option'] ?? ''];
            }

            foreach ($raw_options as $raw_option) {
                $submitted_for_group[] = sanitize_text_field(is_array($raw_option) ? ($raw_option['name'] ?? '') : $raw_option);
            }
        }

        $submitted_for_group = array_values(array_unique(array_filter($submitted_for_group)));
        if ($required && empty($submitted_for_group)) {
            return new WP_Error('missing_modifier', sprintf('Please choose an option for %s.', $group_name));
        }

        if (count($submitted_for_group) > $max_choices) {
            $submitted_for_group = array_slice($submitted_for_group, 0, $max_choices);
        }

        $available_options = is_array($group['options'] ?? null) ? $group['options'] : [];
        $selected_options  = [];

        foreach ($submitted_for_group as $option_name) {
            foreach ($available_options as $option) {
                if (sanitize_text_field($option['name'] ?? '') !== $option_name) {
                    continue;
                }

                $price            = (float) ($option['price'] ?? 0);
                $extra_total     += $price;
                $selected_options[] = [
                    'name'  => $option_name,
                    'price' => $price,
                ];
                break;
            }
        }

        if (!empty($selected_options)) {
            $groups[] = [
                'group'   => $group_name,
                'options' => $selected_options,
            ];
        }
    }

    return [
        'groups'      => $groups,
        'extra_total' => round($extra_total, 2),
    ];
}

function yatoon_calculate_totals($items, $coupon_code, $tip, $fulfillment, $delivery_zone = null) {
    $subtotal = 0;
    foreach ($items as $item) {
        $subtotal += (float) $item['line_total'];
    }

    $coupon   = $coupon_code ? yatoon_get_coupon($coupon_code) : null;
    $discount = 0;

    if ($coupon) {
        if ($subtotal < (float) $coupon['minimum']) {
            return new WP_Error('coupon_minimum', sprintf('%s requires a minimum order of $%0.2f.', $coupon['code'], (float) $coupon['minimum']));
        }

        if ($coupon['type'] === 'percent') {
            $discount = $subtotal * ((float) $coupon['amount'] / 100);
        } else {
            $discount = (float) $coupon['amount'];
        }
    } elseif ($coupon_code !== '') {
        return new WP_Error('coupon_invalid', 'That coupon code is not valid.');
    }

    $discount = min($discount, $subtotal);
    $service  = (float) yatoon_setting('service_fee', 0);
    if ($fulfillment === 'delivery') {
        $service += is_array($delivery_zone) ? (float) $delivery_zone['fee'] : (float) yatoon_setting('delivery_fee', 0);
    }

    $taxable = max(0, $subtotal - $discount + $service);
    $tax     = $taxable * ((float) yatoon_setting('tax_rate', 0) / 100);
    $tip     = max(0, (float) $tip);
    $total   = max(0, $subtotal - $discount + $service + $tax + $tip);

    return [
        'subtotal' => round($subtotal, 2),
        'discount' => round($discount, 2),
        'tax'      => round($tax, 2),
        'tip'      => round($tip, 2),
        'service'  => round($service, 2),
        'total'    => round($total, 2),
    ];
}

function yatoon_estimated_prep_minutes($items = []) {
    $base_minutes      = max(5, (int) yatoon_setting('prep_time_minutes', 20));
    $different_minutes = max(0, (int) yatoon_setting('prep_extra_unique_minutes', 20));
    $same_minutes      = max(0, (int) yatoon_setting('prep_extra_same_minutes', 10));

    $total_qty = 0;
    $unique    = 0;
    foreach ((array) $items as $item) {
        $qty = max(0, (int) ($item['qty'] ?? 0));
        if ($qty <= 0) {
            continue;
        }
        $unique++;
        $total_qty += $qty;
    }

    if ($total_qty <= 1) {
        return $base_minutes;
    }

    return $base_minutes
        + max(0, $unique - 1) * $different_minutes
        + max(0, $total_qty - $unique) * $same_minutes;
}

function yatoon_normalize_pickup_slot($slot, $items = []) {
    $slot = trim((string) $slot);
    if ($slot === '' || strtoupper($slot) === 'ASAP') {
        $minutes = yatoon_estimated_prep_minutes($items);
        return 'ASAP (~' . $minutes . ' min)';
    }

    if (!yatoon_setting('allow_scheduled_orders', 1)) {
        return new WP_Error('scheduled_disabled', 'Scheduled orders are not available right now.');
    }

    try {
        $timezone = wp_timezone();
        $requested = new DateTimeImmutable($slot, $timezone);
    } catch (Exception $e) {
        return new WP_Error('invalid_time', 'Please choose a valid requested time.');
    }

    $now = new DateTimeImmutable('now', wp_timezone());
    $prep_minutes = yatoon_estimated_prep_minutes($items);
    if ($requested < $now->modify('+' . $prep_minutes . ' minutes')) {
        return new WP_Error('too_soon', sprintf('This order needs about %d minutes. Please choose a later time.', $prep_minutes));
    }

    $max_days = max(0, (int) yatoon_setting('schedule_max_days', 7));
    if ($max_days > 0 && $requested > $now->modify('+' . $max_days . ' days')) {
        return new WP_Error('too_far', sprintf('Please choose a time within %d days.', $max_days));
    }

    $start = yatoon_setting('ordering_start_time', '');
    $end   = yatoon_setting('ordering_end_time', '');
    if ($start && $end) {
        $time = $requested->format('H:i');
        if ($start <= $end) {
            $in_window = ($time >= $start && $time <= $end);
        } else {
            $in_window = ($time >= $start || $time <= $end);
        }
        if (!$in_window) {
            return new WP_Error('outside_hours', 'That time is outside ordering hours.');
        }
    }

    $interval = max(5, (int) yatoon_setting('schedule_interval_minutes', 15));
    $minute = (int) $requested->format('i');
    if ($minute % $interval !== 0) {
        return new WP_Error('invalid_interval', sprintf('Please choose a time in %d-minute increments.', $interval));
    }

    return $requested->format('M j, g:i A');
}

function yatoon_ordering_accepting_orders() {
    if ((int) yatoon_setting('ordering_paused', 0) === 1) {
        return false;
    }

    return yatoon_closed_message_for_today() === '';
}

function yatoon_ordering_closed_message() {
    $closed_message = yatoon_closed_message_for_today();
    if ($closed_message !== '') {
        return $closed_message;
    }

    return yatoon_setting('ordering_pause_message', 'Online ordering is temporarily paused. Please try again later.');
}

function yatoon_order_slot_has_capacity($slot) {
    $limit = (int) yatoon_setting('max_orders_per_slot', 0);
    if ($limit <= 0 || stripos($slot, 'ASAP') === 0) {
        return true;
    }

    global $wpdb;
    $table     = esc_sql($wpdb->prefix . 'yatoon_orders');
    $cache_key = 'yatoon_slot_count_' . md5((string) $slot);
    $count     = wp_cache_get($cache_key, 'yatoon_menu');
    if (false === $count) {
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Count is cached below; table name is derived from $wpdb->prefix.
        $count = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom order table count; result is cached below.
        $wpdb->prepare(
            'SELECT COUNT(*) FROM `' . $table . "` WHERE pickup_slot=%s AND status IN ('new','preparing','ready')",
            $slot
        )
        ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Table name is derived from $wpdb->prefix.
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
        wp_cache_set($cache_key, $count, 'yatoon_menu', MINUTE_IN_SECONDS);
    }

    return $count < $limit;
}

function yatoon_clear_order_slot_capacity_cache($slot) {
    wp_cache_delete('yatoon_slot_count_' . md5((string) $slot), 'yatoon_menu');
}

function yatoon_fulfillment_label($type) {
    $map = [
        'pickup'   => 'Pickup',
        'delivery' => 'Delivery',
        'dinein'   => 'Dine-in',
    ];

    return $map[$type] ?? 'Pickup';
}

function yatoon_item_is_available_now($item) {
    $availability = is_array($item->availability) ? $item->availability : [];
    $start        = sanitize_text_field($availability['start'] ?? '');
    $end          = sanitize_text_field($availability['end'] ?? '');

    if (!$start || !$end) {
        return true;
    }

    $now = current_time('H:i');
    return $now >= $start && $now <= $end;
}

function yatoon_render_items_text($items) {
    $lines = [];
    foreach ($items as $item) {
        $label = $item['name'] . ' x' . $item['qty'];

        if (!empty($item['modifiers'])) {
            $parts = [];
            foreach ($item['modifiers'] as $group) {
                $choices = array_map(static function ($option) {
                    return $option['name'];
                }, $group['options']);
                $parts[] = $group['group'] . ': ' . implode(', ', $choices);
            }
            $label .= ' (' . implode('; ', $parts) . ')';
        }

        $label .= ' - $' . number_format((float) $item['line_total'], 2);
        $lines[] = $label;
    }

    return implode("\n", $lines);
}

function yatoon_reserve_stock_for_order($items) {
    global $wpdb;

    $table    = esc_sql($wpdb->prefix . 'yatoon_menu_items');
    $reserved = [];

    foreach ($items as $item) {
        $item_id = (int) $item['id'];
        $qty     = max(1, (int) $item['qty']);
        $menu    = yatoon_get_menu_item($item_id);

        if (!$menu || $menu->stock_qty < 0) {
            continue;
        }

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Stock update targets a fixed plugin table derived from $wpdb->prefix.
        $updated = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom stock table update.
            $wpdb->prepare(
                'UPDATE `' . $table . '` SET stock_qty = stock_qty - %d WHERE id = %d AND stock_qty >= %d',
                $qty,
                $item_id,
                $qty
            )
        ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Table name is derived from $wpdb->prefix.
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared

        if ($updated !== 1) {
            yatoon_restore_stock_for_order($reserved);
            $fresh = yatoon_get_menu_item($item_id);
            $left  = $fresh && $fresh->stock_qty >= 0 ? (int) $fresh->stock_qty : 0;
            return new WP_Error('stock_low', sprintf('%s only has %d left.', $menu->name, $left));
        }

        $reserved[] = [
            'id'  => $item_id,
            'qty' => $qty,
        ];
    }

    return true;
}

function yatoon_restore_stock_for_order($items) {
    global $wpdb;

    $table = esc_sql($wpdb->prefix . 'yatoon_menu_items');

    foreach ($items as $item) {
        $item_id = (int) ($item['id'] ?? 0);
        $qty     = max(1, (int) ($item['qty'] ?? 1));

        if (!$item_id) {
            continue;
        }

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Stock update targets a fixed plugin table derived from $wpdb->prefix.
        $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom stock table update.
            $wpdb->prepare(
                'UPDATE `' . $table . '` SET stock_qty = stock_qty + %d WHERE id = %d AND stock_qty >= 0',
                $qty,
                $item_id
            )
        ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Table name is derived from $wpdb->prefix.
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
    }
}

function yatoon_reduce_stock_for_order($items) {
    return yatoon_reserve_stock_for_order($items);
}

// yatoon_generate_unique_order_number() is defined in includes/db.php

function yatoon_enabled_fulfillment_types() {
    $types = [];

    if (yatoon_setting('allow_pickup', 1)) {
        $types[] = 'pickup';
    }
    if (yatoon_setting('allow_delivery', 0)) {
        $types[] = 'delivery';
    }
    if (yatoon_setting('allow_dinein', 0)) {
        $types[] = 'dinein';
    }

    return $types ?: ['pickup'];
}

// OTP / SMS verification handlers are Pro-only and live in the Pro version.
// In the free build, yatoon_validate_otp_token() is a stub that always passes
// because yatoon_setting('sms_enabled') is forced to 0 in includes/db.php.
function yatoon_validate_otp_token($phone, $token) {
    if (!function_exists('yatoon_menu_is_pro') || !yatoon_menu_is_pro() || !yatoon_setting('sms_enabled', 0)) {
        return true;
    }

    $phone = yatoon_normalize_phone($phone);
    $token = sanitize_text_field($token);
    if (!$phone || !$token) {
        return new WP_Error('otp_required', 'Please verify your phone number before placing the order.');
    }

    $stored = get_transient(yatoon_otp_verified_key($phone, $token));
    if (!$stored) {
        return new WP_Error('otp_invalid', 'Phone verification expired. Please request a new code.');
    }

    return true;
}

function yatoon_ajax_send_otp() {
    check_ajax_referer('yatoon_order_nonce', 'nonce');

    if (!function_exists('yatoon_menu_is_pro') || !yatoon_menu_is_pro() || !yatoon_setting('sms_enabled', 0)) {
        wp_send_json_error('SMS verification is not enabled.');
    }

    $phone_input = sanitize_text_field(wp_unslash($_POST['phone'] ?? ''));
    $phone = yatoon_normalize_phone($phone_input);
    if (!$phone) {
        wp_send_json_error('Please enter a valid phone number.');
    }

    if (!yatoon_rate_limit_ok('otp_send_' . yatoon_get_request_ip() . '_' . md5($phone), 5, 10 * MINUTE_IN_SECONDS)) {
        wp_send_json_error('Too many verification requests. Please wait a few minutes.');
    }

    $code = (string) wp_rand(100000, 999999);
    set_transient(yatoon_otp_pending_key($phone), [
        'hash'     => wp_hash_password($code),
        'attempts' => 0,
    ], 10 * MINUTE_IN_SECONDS);

    if (!yatoon_send_sms($phone, 'Your Yatoon verification code is ' . $code . '. It expires in 10 minutes.')) {
        delete_transient(yatoon_otp_pending_key($phone));
        wp_send_json_error('Could not send the verification code. Please check SMS settings.');
    }

    wp_send_json_success(['sent' => true]);
}

function yatoon_ajax_verify_otp() {
    check_ajax_referer('yatoon_order_nonce', 'nonce');

    $phone_input = sanitize_text_field(wp_unslash($_POST['phone'] ?? ''));
    $otp_input   = sanitize_text_field(wp_unslash($_POST['otp'] ?? ''));
    $phone = yatoon_normalize_phone($phone_input);
    $code  = preg_replace('/\D+/', '', $otp_input);
    if (!$phone || strlen($code) !== 6) {
        wp_send_json_error('Please enter the 6-digit verification code.');
    }

    if (!yatoon_rate_limit_ok('otp_verify_' . yatoon_get_request_ip() . '_' . md5($phone), 8, 10 * MINUTE_IN_SECONDS)) {
        wp_send_json_error('Too many verification attempts. Please request a new code.');
    }

    $pending = get_transient(yatoon_otp_pending_key($phone));
    if (!is_array($pending) || empty($pending['hash'])) {
        wp_send_json_error('Verification code expired. Please request a new code.');
    }

    $attempts = (int) ($pending['attempts'] ?? 0);
    if ($attempts >= 5) {
        delete_transient(yatoon_otp_pending_key($phone));
        wp_send_json_error('Too many incorrect codes. Please request a new code.');
    }

    if (!wp_check_password($code, $pending['hash'])) {
        $pending['attempts'] = $attempts + 1;
        set_transient(yatoon_otp_pending_key($phone), $pending, 10 * MINUTE_IN_SECONDS);
        wp_send_json_error('Incorrect verification code.');
    }

    delete_transient(yatoon_otp_pending_key($phone));
    $token = wp_generate_password(32, false, false);
    set_transient(yatoon_otp_verified_key($phone, $token), 1, HOUR_IN_SECONDS);
    wp_send_json_success(['token' => $token]);
}

function yatoon_ajax_update_order_status() {
    check_ajax_referer('yatoon_admin_nonce', 'nonce');

    if (!yatoon_menu_can_manage_kitchen() && !yatoon_menu_can_manage_orders()) {
        wp_send_json_error('Unauthorized');
    }

    $id     = isset($_POST['order_id']) ? (int) $_POST['order_id'] : 0;
    $status = sanitize_key(wp_unslash($_POST['status'] ?? ''));
    $allowed = ['new', 'preparing', 'ready', 'done'];

    if (!$id || !in_array($status, $allowed, true)) {
        wp_send_json_error('Invalid order update.');
    }

    $order = yatoon_get_order($id);
    if (!$order) {
        wp_send_json_error('Order not found.');
    }

    global $wpdb;
    $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->prefix . 'yatoon_orders',
        ['status' => $status],
        ['id' => $id],
        ['%s'],
        ['%d']
    );

    // Send customer email (+ SMS in Pro) for every status change.
    if (in_array($status, ['preparing', 'ready', 'done'], true)) {
        yatoon_send_status_email($order, $status);
    }
    if ($status === 'ready' && !$order->notified_ready) {
        $wpdb->update($wpdb->prefix . 'yatoon_orders', ['notified_ready' => 1], ['id' => $id]); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    }

    wp_send_json_success(['status' => $status]);
}

function yatoon_ajax_delete_order() {
    check_ajax_referer('yatoon_admin_nonce', 'nonce');

    if (!current_user_can('manage_options')) {
        wp_send_json_error('Unauthorized');
    }

    global $wpdb;
    $wpdb->delete($wpdb->prefix . 'yatoon_orders', ['id' => isset($_POST['order_id']) ? (int) $_POST['order_id'] : 0]); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    wp_send_json_success();
}

function yatoon_ajax_toggle_featured() {
    $id = isset($_POST['item_id']) ? (int) $_POST['item_id'] : 0;
    check_ajax_referer('yatoon_toggle_featured_' . $id, 'nonce');

    if (!current_user_can('manage_options') && !current_user_can('yatoon_manage_menu')) {
        wp_send_json_error('Unauthorized');
    }

    $item = yatoon_get_menu_item($id);
    if (!$item) {
        wp_send_json_error('Item not found.');
    }

    global $wpdb;
    $next = empty($item->featured) ? 1 : 0;
    $wpdb->update($wpdb->prefix . 'yatoon_menu_items', ['featured' => $next], ['id' => $id]); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    wp_send_json_success(['featured' => (bool) $next]);
}

function yatoon_ajax_kitchen_orders() {
    check_ajax_referer('yatoon_admin_nonce', 'nonce');

    if (!yatoon_menu_can_manage_kitchen()) {
        wp_send_json_error('Unauthorized');
    }

    global $wpdb;
    $table  = esc_sql($wpdb->prefix . 'yatoon_orders');
    // phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Kitchen display query targets a fixed plugin table derived from $wpdb->prefix.
    $orders = $wpdb->get_results('SELECT * FROM `' . $table . "` WHERE status IN ('new','preparing','ready') ORDER BY created_at ASC LIMIT 50"); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Custom order table for kitchen display; table name is derived from $wpdb->prefix.
    // phpcs:enable WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
    $data   = [];

    foreach ($orders as $order) {
        $prepared = yatoon_prepare_order($order);
        $data[] = [
            'id'              => $prepared->id,
            'order_number'    => $prepared->order_number,
            'customer_name'   => $prepared->customer_name,
            'status'          => $prepared->status,
            'total'           => number_format((float) $prepared->total, 2),
            'notes'           => $prepared->notes,
            'pickup_slot'     => $prepared->pickup_slot,
            'fulfillment_type'=> $prepared->fulfillment_type,
            'delivery_address'=> $prepared->order_meta['delivery_address'] ?? '',
            'delivery_zone'   => $prepared->order_meta['delivery_zone'] ?? '',
            'delivery_eta'    => $prepared->order_meta['delivery_eta'] ?? '',
            'table_label'     => $prepared->order_meta['table_label'] ?? '',
            'print_url'       => wp_nonce_url(admin_url('admin-post.php?action=yatoon_print_order_ticket&order_id=' . absint($prepared->id)), 'yatoon_print_order_ticket_' . absint($prepared->id)),
            'items'           => $prepared->items,
            'created_at'      => $prepared->created_at,
        ];
    }

    wp_send_json_success($data);
}

function yatoon_ajax_order_status() {
    check_ajax_referer('yatoon_order_status_nonce', 'nonce');

    if (!yatoon_order_status_rate_limit_ok()) {
        wp_send_json_error('Too many order status attempts. Please wait a minute and try again.');
    }

    $number = strtoupper(sanitize_text_field(wp_unslash($_GET['order_number'] ?? '')));
    $contact = sanitize_text_field(wp_unslash($_GET['order_contact'] ?? ''));
    $key = sanitize_text_field(wp_unslash($_GET['order_key'] ?? ''));
    if ($number === '') {
        wp_send_json_error('Missing order number.');
    }

    $order = yatoon_get_order_by_number($number);
    if (!$order) {
        wp_send_json_error('Order not found.');
    }

    if (!yatoon_order_status_access_allowed($order, $contact, $key)) {
        wp_send_json_error('Please enter the email or phone number used for this order.');
    }

    wp_send_json_success([
        'order_number'  => $order->order_number,
        'customer_name' => $order->customer_name,
        'status'        => $order->status,
        'total'         => number_format((float) $order->total, 2),
        'items'         => $order->items,
        'pickup_slot'   => $order->pickup_slot,
        'fulfillment'   => yatoon_fulfillment_label($order->fulfillment_type),
    ]);
}

function yatoon_order_status_rate_limit_ok() {
    $ip = yatoon_get_request_ip();
    if ($ip === '') {
        return true;
    }

    $key      = 'yatoon_status_attempts_' . md5($ip);
    $attempts = (int) get_transient($key);
    if ($attempts >= 20) {
        return false;
    }

    set_transient($key, $attempts + 1, MINUTE_IN_SECONDS);
    return true;
}

function yatoon_get_request_ip() {
    $ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '';
}

function yatoon_rate_limit_ok($name, $limit, $ttl) {
    $key = 'yatoon_rate_' . md5((string) $name);
    $attempts = (int) get_transient($key);
    if ($attempts >= $limit) {
        return false;
    }

    set_transient($key, $attempts + 1, $ttl);
    return true;
}

function yatoon_order_status_access_allowed($order, $contact, $key = '') {
    $stored_key = (string) ($order->tracking_token ?? '');
    if ($stored_key && $key && hash_equals($stored_key, $key)) {
        return true;
    }

    if ((int) yatoon_setting('order_status_contact_required', 1) !== 1) {
        return true;
    }

    $contact = trim((string) $contact);
    if ($contact === '') {
        return false;
    }

    $email = sanitize_email($contact);
    if ($email && !empty($order->customer_email) && strtolower($email) === strtolower($order->customer_email)) {
        return true;
    }

    $digits = preg_replace('/\D+/', '', $contact);
    $order_digits = preg_replace('/\D+/', '', (string) ($order->customer_phone ?? ''));
    if ($digits && $order_digits && substr($order_digits, -4) === substr($digits, -4)) {
        return true;
    }

    return false;
}

function yatoon_ajax_auth_session() {
    check_ajax_referer('yatoon_order_nonce', 'nonce');
    if (!yatoon_setting('customer_accounts_enabled', 1)) {
        wp_send_json_success(['loggedIn' => false, 'isManager' => false, 'favorites' => [], 'orders' => []]);
    }
    wp_send_json_success(yatoon_auth_payload());
}

function yatoon_ajax_auth_register() {
    check_ajax_referer('yatoon_order_nonce', 'nonce');
    if (!yatoon_setting('customer_accounts_enabled', 1)) {
        wp_send_json_error('Customer accounts are disabled.');
    }

    $name     = sanitize_text_field(wp_unslash($_POST['name'] ?? ''));
    $email    = sanitize_email(wp_unslash($_POST['email'] ?? ''));
    $password = (string) wp_unslash($_POST['password'] ?? ''); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Passwords must not be sanitized before hashing/authentication.
    $phone    = sanitize_text_field(wp_unslash($_POST['phone'] ?? ''));

    if ($name === '' || !$email || strlen($password) < 6) {
        wp_send_json_error('Please provide name, email, and a password with at least 6 characters.');
    }

    if (!yatoon_rate_limit_ok('register_' . yatoon_get_request_ip(), 5, HOUR_IN_SECONDS)) {
        wp_send_json_error('Too many registration attempts. Please try again later.');
    }

    if (email_exists($email)) {
        wp_send_json_error('We could not create that account. Please sign in or use another email.');
    }

    $username = sanitize_user(current(explode('@', $email)), true);
    $base     = $username ?: 'yatoonuser';
    $username = $base;
    $suffix   = 1;
    while (username_exists($username)) {
        $username = $base . $suffix;
        $suffix++;
    }

    $user_id = wp_create_user($username, $password, $email);
    if (is_wp_error($user_id)) {
        wp_send_json_error($user_id->get_error_message());
    }

    wp_update_user([
        'ID'           => $user_id,
        'display_name' => $name,
        'first_name'   => $name,
    ]);

    if ($phone) {
        update_user_meta($user_id, 'yatoon_phone', $phone);
    }

    wp_set_current_user($user_id);
    wp_set_auth_cookie($user_id, true);

    wp_send_json_success(yatoon_auth_payload($user_id));
}

function yatoon_ajax_auth_login() {
    check_ajax_referer('yatoon_order_nonce', 'nonce');
    if (!yatoon_setting('customer_accounts_enabled', 1)) {
        wp_send_json_error('Customer accounts are disabled.');
    }

    $email    = sanitize_email(wp_unslash($_POST['email'] ?? ''));
    $password = (string) wp_unslash($_POST['password'] ?? ''); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Passwords must not be sanitized before authentication.
    $user     = get_user_by('email', $email);

    if (!yatoon_rate_limit_ok('login_' . yatoon_get_request_ip() . '_' . md5(strtolower($email)), 8, 15 * MINUTE_IN_SECONDS)) {
        wp_send_json_error('Too many sign-in attempts. Please wait a few minutes and try again.');
    }

    if (!$user) {
        wp_send_json_error('Incorrect email or password.');
    }

    $signed_in = wp_signon([
        'user_login'    => $user->user_login,
        'user_password' => $password,
        'remember'      => true,
    ], is_ssl());

    if (is_wp_error($signed_in)) {
        wp_send_json_error('Incorrect email or password.');
    }

    wp_send_json_success(yatoon_auth_payload($signed_in->ID));
}

function yatoon_ajax_auth_google() {
    check_ajax_referer('yatoon_order_nonce', 'nonce');
    if (!yatoon_setting('customer_accounts_enabled', 1)) {
        wp_send_json_error('Customer accounts are disabled.');
    }

    $client_id = trim((string) yatoon_setting('google_login_client_id', ''));
    if ($client_id === '') {
        wp_send_json_error('Google sign-in is not configured yet.');
    }

    $credential = sanitize_text_field(wp_unslash($_POST['credential'] ?? ''));
    if ($credential === '') {
        wp_send_json_error('Google sign-in did not return a credential.');
    }

    if (!yatoon_rate_limit_ok('google_login_' . yatoon_get_request_ip(), 12, 15 * MINUTE_IN_SECONDS)) {
        wp_send_json_error('Too many Google sign-in attempts. Please wait a few minutes and try again.');
    }

    $response = wp_remote_get(
        add_query_arg(['id_token' => $credential], 'https://oauth2.googleapis.com/tokeninfo'),
        ['timeout' => 8]
    );
    if (is_wp_error($response)) {
        wp_send_json_error('Could not verify Google sign-in right now.');
    }

    $body = json_decode(wp_remote_retrieve_body($response), true);
    if (!is_array($body) || wp_remote_retrieve_response_code($response) !== 200) {
        wp_send_json_error('Google sign-in could not be verified.');
    }
    if (($body['aud'] ?? '') !== $client_id) {
        wp_send_json_error('Google sign-in is configured for a different client ID.');
    }
    if (($body['email_verified'] ?? '') !== 'true' && ($body['email_verified'] ?? false) !== true) {
        wp_send_json_error('Google account email is not verified.');
    }

    $email = sanitize_email($body['email'] ?? '');
    if (!$email) {
        wp_send_json_error('Google did not provide an email address.');
    }

    $result = yatoon_auth_login_or_create_social_user($email, [
        'name'       => sanitize_text_field($body['name'] ?? $email),
        'first_name' => sanitize_text_field($body['given_name'] ?? ''),
        'last_name'  => sanitize_text_field($body['family_name'] ?? ''),
        'provider'   => 'google',
        'sub'        => sanitize_text_field($body['sub'] ?? ''),
    ]);
    if (is_wp_error($result)) {
        wp_send_json_error($result->get_error_message());
    }
    $user_id = (int) $result;

    wp_set_current_user($user_id);
    wp_set_auth_cookie($user_id, true);
    wp_send_json_success(yatoon_auth_payload($user_id));
}

function yatoon_ajax_auth_facebook() {
    check_ajax_referer('yatoon_order_nonce', 'nonce');
    if (!yatoon_setting('customer_accounts_enabled', 1)) {
        wp_send_json_error('Customer accounts are disabled.');
    }

    $app_id     = trim((string) yatoon_setting('facebook_login_app_id', ''));
    $app_secret = trim((string) yatoon_setting('facebook_login_app_secret', ''));
    if ($app_id === '' || $app_secret === '') {
        wp_send_json_error('Facebook Login is not configured yet.');
    }

    $access_token = sanitize_text_field(wp_unslash($_POST['access_token'] ?? ''));
    if ($access_token === '') {
        wp_send_json_error('Facebook did not return an access token.');
    }

    if (!yatoon_rate_limit_ok('facebook_login_' . yatoon_get_request_ip(), 12, 15 * MINUTE_IN_SECONDS)) {
        wp_send_json_error('Too many Facebook sign-in attempts. Please wait a few minutes and try again.');
    }

    $debug = wp_remote_get(add_query_arg([
        'input_token'  => $access_token,
        'access_token' => $app_id . '|' . $app_secret,
    ], 'https://graph.facebook.com/debug_token'), ['timeout' => 8]);
    if (is_wp_error($debug)) {
        wp_send_json_error('Could not verify Facebook sign-in right now.');
    }
    $debug_body = json_decode(wp_remote_retrieve_body($debug), true);
    $debug_data = is_array($debug_body) ? ($debug_body['data'] ?? []) : [];
    if (wp_remote_retrieve_response_code($debug) !== 200 || empty($debug_data['is_valid']) || (string) ($debug_data['app_id'] ?? '') !== (string) $app_id) {
        wp_send_json_error('Facebook sign-in could not be verified.');
    }

    $profile = wp_remote_get(add_query_arg([
        'fields'       => 'id,name,email,first_name,last_name',
        'access_token' => $access_token,
    ], 'https://graph.facebook.com/me'), ['timeout' => 8]);
    if (is_wp_error($profile)) {
        wp_send_json_error('Could not load your Facebook profile.');
    }
    $profile_body = json_decode(wp_remote_retrieve_body($profile), true);
    if (!is_array($profile_body) || wp_remote_retrieve_response_code($profile) !== 200) {
        wp_send_json_error('Facebook profile could not be loaded.');
    }
    $email = sanitize_email($profile_body['email'] ?? '');
    if (!$email) {
        wp_send_json_error('Facebook did not provide an email address. Please use email sign-in.');
    }

    $result = yatoon_auth_login_or_create_social_user($email, [
        'name'       => sanitize_text_field($profile_body['name'] ?? $email),
        'first_name' => sanitize_text_field($profile_body['first_name'] ?? ''),
        'last_name'  => sanitize_text_field($profile_body['last_name'] ?? ''),
        'provider'   => 'facebook',
        'sub'        => sanitize_text_field($profile_body['id'] ?? ''),
    ]);
    if (is_wp_error($result)) {
        wp_send_json_error($result->get_error_message());
    }
    $user_id = (int) $result;

    wp_set_current_user($user_id);
    wp_set_auth_cookie($user_id, true);
    wp_send_json_success(yatoon_auth_payload($user_id));
}

function yatoon_ajax_auth_apple() {
    check_ajax_referer('yatoon_order_nonce', 'nonce');
    if (!yatoon_setting('customer_accounts_enabled', 1)) {
        wp_send_json_error('Customer accounts are disabled.');
    }

    $client_id = trim((string) yatoon_setting('apple_login_client_id', ''));
    if ($client_id === '') {
        wp_send_json_error('Apple Sign In is not configured yet.');
    }

    $id_token = sanitize_text_field(wp_unslash($_POST['id_token'] ?? ''));
    $full_name = sanitize_text_field(wp_unslash($_POST['name'] ?? ''));
    if ($id_token === '') {
        wp_send_json_error('Apple did not return an identity token.');
    }

    if (!yatoon_rate_limit_ok('apple_login_' . yatoon_get_request_ip(), 12, 15 * MINUTE_IN_SECONDS)) {
        wp_send_json_error('Too many Apple sign-in attempts. Please wait a few minutes and try again.');
    }

    $claims = yatoon_verify_apple_identity_token($id_token, $client_id);
    if (is_wp_error($claims)) {
        wp_send_json_error($claims->get_error_message());
    }

    $email = sanitize_email($claims['email'] ?? '');
    $sub = sanitize_text_field($claims['sub'] ?? '');
    if (!$email) {
        if ($sub) {
            $users = get_users([
                'meta_key'   => 'yatoon_apple_sub',
                'meta_value' => $sub,
                'number'     => 1,
                'fields'     => 'all',
            ]);
            if (!empty($users)) {
                $user_id = (int) $users[0]->ID;
                wp_set_current_user($user_id);
                wp_set_auth_cookie($user_id, true);
                wp_send_json_success(yatoon_auth_payload($user_id));
            }
        }
        wp_send_json_error('Apple did not provide an email address. Please use email sign-in.');
    }

    $result = yatoon_auth_login_or_create_social_user($email, [
        'name'       => $full_name ?: $email,
        'provider'   => 'apple',
        'sub'        => $sub,
    ]);
    if (is_wp_error($result)) {
        wp_send_json_error($result->get_error_message());
    }
    $user_id = (int) $result;

    wp_set_current_user($user_id);
    wp_set_auth_cookie($user_id, true);
    wp_send_json_success(yatoon_auth_payload($user_id));
}

function yatoon_auth_login_or_create_social_user($email, $args = []) {
    $email = sanitize_email($email);
    if (!$email) {
        return new WP_Error('missing_email', 'The sign-in provider did not provide an email address.');
    }

    $provider = sanitize_key($args['provider'] ?? 'social');
    $sub      = sanitize_text_field($args['sub'] ?? '');
    $user     = get_user_by('email', $email);

    if (!$user) {
        $base = sanitize_user(current(explode('@', $email)), true) ?: 'yatoonuser';
        $username = $base;
        $suffix = 1;
        while (username_exists($username)) {
            $username = $base . $suffix;
            $suffix++;
        }
        $user_id = wp_create_user($username, wp_generate_password(24, true), $email);
        if (is_wp_error($user_id)) {
            return $user_id;
        }
        wp_update_user([
            'ID'           => $user_id,
            'display_name' => sanitize_text_field($args['name'] ?? $email),
            'first_name'   => sanitize_text_field($args['first_name'] ?? ''),
            'last_name'    => sanitize_text_field($args['last_name'] ?? ''),
        ]);
    } else {
        $user_id = (int) $user->ID;
    }

    if ($provider && $sub && !get_user_meta($user_id, 'yatoon_' . $provider . '_sub', true)) {
        update_user_meta($user_id, 'yatoon_' . $provider . '_sub', $sub);
    }

    return $user_id;
}

function yatoon_verify_apple_identity_token($jwt, $client_id) {
    $parts = explode('.', (string) $jwt);
    if (count($parts) !== 3) {
        return new WP_Error('apple_bad_token', 'Apple identity token is invalid.');
    }

    $header = json_decode(yatoon_base64url_decode($parts[0]), true);
    $claims = json_decode(yatoon_base64url_decode($parts[1]), true);
    if (!is_array($header) || !is_array($claims) || empty($header['kid'])) {
        return new WP_Error('apple_bad_token', 'Apple identity token is invalid.');
    }
    if (($claims['iss'] ?? '') !== 'https://appleid.apple.com' || ($claims['aud'] ?? '') !== $client_id || (int) ($claims['exp'] ?? 0) < time()) {
        return new WP_Error('apple_bad_token', 'Apple identity token could not be verified.');
    }

    $keys_response = wp_remote_get('https://appleid.apple.com/auth/keys', ['timeout' => 8]);
    if (is_wp_error($keys_response)) {
        return new WP_Error('apple_keys_unavailable', 'Could not verify Apple Sign In right now.');
    }
    $keys_body = json_decode(wp_remote_retrieve_body($keys_response), true);
    $keys = is_array($keys_body) ? ($keys_body['keys'] ?? []) : [];
    $matched = null;
    foreach ($keys as $key) {
        if (($key['kid'] ?? '') === $header['kid']) {
            $matched = $key;
            break;
        }
    }
    if (!$matched || empty($matched['n']) || empty($matched['e'])) {
        return new WP_Error('apple_key_missing', 'Apple verification key was not found.');
    }

    $public_key = yatoon_jwk_to_pem($matched['n'], $matched['e']);
    if (!$public_key) {
        return new WP_Error('apple_key_invalid', 'Apple verification key is invalid.');
    }
    $signed = $parts[0] . '.' . $parts[1];
    $signature = yatoon_base64url_decode($parts[2]);
    $verified = openssl_verify($signed, $signature, $public_key, OPENSSL_ALGO_SHA256);
    if ($verified !== 1) {
        return new WP_Error('apple_signature_invalid', 'Apple identity token signature is invalid.');
    }

    return $claims;
}

function yatoon_base64url_decode($value) {
    $value = strtr((string) $value, '-_', '+/');
    $padding = strlen($value) % 4;
    if ($padding) {
        $value .= str_repeat('=', 4 - $padding);
    }
    return base64_decode($value);
}

function yatoon_asn1_length($length) {
    if ($length < 128) {
        return chr($length);
    }
    $bytes = '';
    while ($length > 0) {
        $bytes = chr($length & 0xff) . $bytes;
        $length >>= 8;
    }
    return chr(0x80 | strlen($bytes)) . $bytes;
}

function yatoon_asn1_integer($value) {
    if (ord($value[0]) > 0x7f) {
        $value = "\x00" . $value;
    }
    return "\x02" . yatoon_asn1_length(strlen($value)) . $value;
}

function yatoon_jwk_to_pem($n, $e) {
    $modulus = yatoon_base64url_decode($n);
    $exponent = yatoon_base64url_decode($e);
    if (!$modulus || !$exponent) {
        return '';
    }

    $sequence = yatoon_asn1_integer($modulus) . yatoon_asn1_integer($exponent);
    $rsa_public_key = "\x30" . yatoon_asn1_length(strlen($sequence)) . $sequence;
    $bit_string = "\x03" . yatoon_asn1_length(strlen($rsa_public_key) + 1) . "\x00" . $rsa_public_key;
    $algorithm = hex2bin('300d06092a864886f70d0101010500');
    $subject_public_key = "\x30" . yatoon_asn1_length(strlen($algorithm . $bit_string)) . $algorithm . $bit_string;

    return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($subject_public_key), 64, "\n") . "-----END PUBLIC KEY-----\n";
}

function yatoon_ajax_auth_logout() {
    check_ajax_referer('yatoon_order_nonce', 'nonce');
    wp_logout();
    wp_send_json_success(['loggedIn' => false]);
}

function yatoon_ajax_account_data() {
    check_ajax_referer('yatoon_order_nonce', 'nonce');
    if (!yatoon_setting('customer_accounts_enabled', 1)) {
        wp_send_json_error('Customer accounts are disabled.');
    }

    if (!is_user_logged_in()) {
        wp_send_json_error('Please sign in first.');
    }

    wp_send_json_success(yatoon_auth_payload(get_current_user_id()));
}

function yatoon_ajax_toggle_favorite() {
    check_ajax_referer('yatoon_order_nonce', 'nonce');
    if (!yatoon_setting('customer_accounts_enabled', 1)) {
        wp_send_json_error('Customer accounts are disabled.');
    }

    if (!is_user_logged_in()) {
        wp_send_json_error('Please sign in to save favorites.');
    }

    $item_id = isset($_POST['item_id']) ? (int) $_POST['item_id'] : 0;
    if (!$item_id || !yatoon_get_menu_item($item_id)) {
        wp_send_json_error('Item not found.');
    }

    $favorites = yatoon_user_favorites();
    if (in_array($item_id, $favorites, true)) {
        $favorites = array_values(array_diff($favorites, [$item_id]));
        $favorited = false;
    } else {
        $favorites[] = $item_id;
        $favorited = true;
    }

    yatoon_save_user_favorites($favorites);
    wp_send_json_success([
        'favorited' => $favorited,
        'favorites' => $favorites,
    ]);
}

function yatoon_auth_payload($user_id = 0) {
    $user_id = $user_id ?: get_current_user_id();
    if (!$user_id) {
        return [
            'loggedIn'  => false,
            'isManager' => false,
            'favorites' => [],
            'orders'    => [],
        ];
    }

    $user       = get_userdata($user_id);
    $favorites  = yatoon_user_favorites($user_id);
    $orders     = yatoon_get_orders_for_customer($user_id, $user ? $user->user_email : '');
    $order_data = [];

    foreach ($orders as $order) {
        $order_data[] = [
            'order_number'    => $order->order_number,
            'status'          => $order->status,
            'total'           => number_format((float) $order->total, 2),
            'pickup_slot'     => $order->pickup_slot,
            'fulfillment_type'=> $order->fulfillment_type ?? 'pickup',
            'created_at'      => $order->created_at,
            'items'           => $order->items,
            'notes'           => $order->notes ?? '',
        ];
    }

    $total_spend   = array_sum(array_map(function($o){ return (float)$o->total; }, $orders));
    $order_count   = count($orders);
    $addresses     = yatoon_get_user_addresses($user_id);
    $loyalty_points = (int) get_user_meta($user_id, 'yatoon_loyalty_points', true);
    $reward_threshold = max(1, (int) yatoon_setting('loyalty_reward_threshold', 100));

    return [
        'loggedIn'       => true,
        'id'             => $user_id,
        'isManager'      => current_user_can('manage_options'),
        'name'           => $user ? ($user->display_name ?: $user->user_login) : '',
        'email'          => $user ? $user->user_email : '',
        'phone'          => (string) get_user_meta($user_id, 'yatoon_phone', true),
        'phoneVerified'  => (bool) get_user_meta($user_id, 'yatoon_phone_verified', true),
        'favorites'      => $favorites,
        'orders'         => $order_data,
        'addresses'      => $addresses,
        'orderCount'     => $order_count,
        'totalSpend'     => number_format($total_spend, 2),
        'loyaltyPoints'  => $loyalty_points,
        'loyaltyNext'    => max(0, $reward_threshold - ($loyalty_points % $reward_threshold)),
    ];
}

// ── Address management ────────────────────────────────────────────────────────
add_action('wp_ajax_yatoon_save_address',    'yatoon_ajax_save_address');
add_action('wp_ajax_yatoon_delete_address',  'yatoon_ajax_delete_address');

function yatoon_ajax_save_address() {
    check_ajax_referer('yatoon_order_nonce', 'nonce');
    if (!yatoon_setting('customer_accounts_enabled', 1)) {
        wp_send_json_error('Customer accounts are disabled.');
    }
    $user_id = get_current_user_id();
    if (!$user_id) { wp_send_json_error('Please sign in.'); }

    $label   = sanitize_text_field(wp_unslash($_POST['label'] ?? ''));
    $address = sanitize_textarea_field(wp_unslash($_POST['address'] ?? ''));
    if (!$address) { wp_send_json_error('Address is required.'); }

    $addresses = yatoon_get_user_addresses($user_id);
    // max 5 saved addresses
    if (count($addresses) >= 5) { array_shift($addresses); }
    $addresses[] = ['label' => $label ?: $address, 'address' => $address];
    update_user_meta($user_id, 'yatoon_addresses', $addresses);
    wp_send_json_success(['addresses' => $addresses]);
}

function yatoon_ajax_delete_address() {
    check_ajax_referer('yatoon_order_nonce', 'nonce');
    if (!yatoon_setting('customer_accounts_enabled', 1)) {
        wp_send_json_error('Customer accounts are disabled.');
    }
    $user_id = get_current_user_id();
    if (!$user_id) { wp_send_json_error('Please sign in.'); }

    $idx = (int) sanitize_text_field(wp_unslash($_POST['index'] ?? -1));
    $addresses = yatoon_get_user_addresses($user_id);
    if (isset($addresses[$idx])) {
        array_splice($addresses, $idx, 1);
        update_user_meta($user_id, 'yatoon_addresses', $addresses);
    }
    wp_send_json_success(['addresses' => array_values($addresses)]);
}

function yatoon_get_user_addresses($user_id) {
    $a = get_user_meta($user_id, 'yatoon_addresses', true);
    return is_array($a) ? $a : [];
}

// ── Profile update ────────────────────────────────────────────────────────────
add_action('wp_ajax_yatoon_update_profile', 'yatoon_ajax_update_profile');

function yatoon_ajax_update_profile() {
    check_ajax_referer('yatoon_order_nonce', 'nonce');
    $user_id = get_current_user_id();
    if (!$user_id) { wp_send_json_error('Please sign in.'); }

    $name  = sanitize_text_field(wp_unslash($_POST['name']  ?? ''));
    $phone = sanitize_text_field(wp_unslash($_POST['phone'] ?? ''));

    if ($name) {
        wp_update_user(['ID' => $user_id, 'display_name' => $name]);
    }
    if ($phone) {
        update_user_meta($user_id, 'yatoon_phone', $phone);
    }

    wp_send_json_success(yatoon_auth_payload($user_id));
}

function yatoon_normalize_phone($phone) {
    $phone = preg_replace('/[^\d+]/', '', (string) $phone);
    if ($phone === '') {
        return '';
    }

    if (strpos($phone, '+') !== 0) {
        $digits = preg_replace('/\D+/', '', $phone);
        if (strlen($digits) === 10) {
            $phone = '+1' . $digits;
        } elseif (strlen($digits) > 10) {
            $phone = '+' . $digits;
        } else {
            return '';
        }
    }

    return preg_match('/^\+\d{10,15}$/', $phone) ? $phone : '';
}

function yatoon_otp_pending_key($phone) {
    return 'yatoon_otp_' . md5((string) $phone);
}

function yatoon_otp_verified_key($phone, $token) {
    return 'yatoon_otp_ok_' . md5((string) $phone . '|' . (string) $token);
}

function yatoon_generate_tracking_token() {
    return wp_generate_password(32, false, false);
}
