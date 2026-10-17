<?php
defined('ABSPATH') || exit;

add_action('wp_ajax_yatoon_place_order', 'yatoon_ajax_place_order');
add_action('wp_ajax_nopriv_yatoon_place_order', 'yatoon_ajax_place_order');
add_action('wp_ajax_yatoon_preview_order', 'yatoon_ajax_preview_order');
add_action('wp_ajax_nopriv_yatoon_preview_order', 'yatoon_ajax_preview_order');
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
add_action('wp_ajax_yatoon_refresh_nonce', 'yatoon_ajax_refresh_nonce');
add_action('wp_ajax_nopriv_yatoon_refresh_nonce', 'yatoon_ajax_refresh_nonce');

function yatoon_bot_config() {
    $provider = sanitize_key((string) get_option('yatoon_menu_bot_provider', ''));
    $site     = trim((string) get_option('yatoon_menu_bot_site_key', ''));
    $secret   = trim((string) get_option('yatoon_menu_bot_secret_key', ''));
    if (!in_array($provider, ['turnstile', 'hcaptcha'], true) || $site === '' || $secret === '') {
        return ['provider' => '', 'site_key' => '', 'secret' => ''];
    }
    return ['provider' => $provider, 'site_key' => $site, 'secret' => $secret];
}

function yatoon_bot_public_config() {
    $c = yatoon_bot_config();
    return ['provider' => $c['provider'], 'siteKey' => $c['site_key']];
}

/**
 * Built-in checkout bot protection: a hidden honeypot field for every order/payment request,
 * plus an optional Cloudflare Turnstile or hCaptcha check for pay-at-pickup (cash) orders.
 */
function yatoon_builtin_checkout_challenge($pass, $context = '') {
    if (is_wp_error($pass)) { return $pass; }
    if (!empty($_POST['yt_website'])) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified by the calling AJAX handler.
        return new WP_Error('yatoon_bot', 'We could not verify this order. Please reload the page and try again.');
    }
    if ($context !== 'place_order') { return $pass; }
    $c = yatoon_bot_config();
    if ($c['provider'] === '') { return $pass; }
    $token = isset($_POST['bot_token']) ? sanitize_text_field(wp_unslash($_POST['bot_token'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
    if ($token === '' && !empty($_POST['bot_unavailable'])) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
        // The customer's browser could not load the check. Allow it, but only a few times per visitor.
        if (!yatoon_security_rate_limit('place_order_no_check', 3, 30 * MINUTE_IN_SECONDS)) {
            return new WP_Error('yatoon_bot', 'Too many orders without the security check. Please wait a few minutes or reload the page and complete the check.');
        }
        return $pass;
    }
    if ($token === '' || strlen($token) > 4096) {
        return new WP_Error('yatoon_bot', 'Please complete the security check before placing your order.');
    }
    $url = $c['provider'] === 'hcaptcha' ? 'https://api.hcaptcha.com/siteverify' : 'https://challenges.cloudflare.com/turnstile/v0/siteverify';
    $res = wp_remote_post($url, [
        'timeout' => 8,
        'body'    => ['secret' => $c['secret'], 'response' => $token, 'remoteip' => yatoon_get_request_ip()],
    ]);
    if (is_wp_error($res) || (int) wp_remote_retrieve_response_code($res) >= 500) {
        // The verification service is unreachable: let a real customer order rather than lose the sale.
        return $pass;
    }
    $body = json_decode((string) wp_remote_retrieve_body($res), true);
    if (!is_array($body) || empty($body['success'])) {
        return new WP_Error('yatoon_bot', 'The security check failed or expired. Please try it again.');
    }
    return $pass;
}
add_filter('yatoon_checkout_challenge', 'yatoon_builtin_checkout_challenge', 10, 2);

function yatoon_ajax_place_order() {
    check_ajax_referer('yatoon_order_nonce','nonce');
    if (!yatoon_security_rate_limit('place_order',12,5*MINUTE_IN_SECONDS)) { wp_send_json_error('Too many order attempts. Please wait.'); }
    // Extension point for CAPTCHA / bot protection: return a WP_Error to block the order.
    $challenge = apply_filters('yatoon_checkout_challenge', true, 'place_order');
    if (is_wp_error($challenge)) { wp_send_json_error($challenge->get_error_message()); }
    $method = sanitize_key(wp_unslash($_POST['payment_method'] ?? 'cash'));
    if (!in_array($method,['cash','manual'],true)) { wp_send_json_error('Online payments must use the secure payment checkout.'); }
    $request_id = sanitize_text_field(wp_unslash($_POST['checkout_request_id'] ?? ''));
    $tracking_key = preg_match('/^[a-zA-Z0-9_-]{16,100}$/', $request_id)
        ? substr(hash_hmac('sha256', 'cash|' . yatoon_checkout_owner_hash() . '|' . $request_id, wp_salt('auth')), 0, 32) : '';
    $lock = yatoon_acquire_lock('checkout_inventory');
    if (is_wp_error($lock)) { wp_send_json_error($lock->get_error_message()); }
    global $wpdb;
    $result = null;
    try {
        $existing = $tracking_key ? $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}yatoon_orders WHERE tracking_token=%s LIMIT 1", $tracking_key)) : null;
        if ($existing) { $result = yatoon_order_result(yatoon_get_order((int)$existing->id), true); }
        else {
        $p = yatoon_collect_order_payload();
        if (is_wp_error($p)) { $result = $p; }
        else {
            $p['meta']['currency'] = yatoon_currency_code();
            $t = $p['totals'];
            $wpdb->query('START TRANSACTION');
            $stock = yatoon_reserve_stock_for_order($p['items']);
            if (is_wp_error($stock)) { $wpdb->query('ROLLBACK'); $result = $stock; }
            else {
                $ok = $wpdb->insert($wpdb->prefix.'yatoon_orders',[
                    'order_number'=>yatoon_generate_unique_order_number(),'tracking_token'=>$tracking_key ?: yatoon_generate_tracking_token(),'customer_id'=>get_current_user_id(),
                    'customer_name'=>$p['customer_name'],'customer_phone'=>$p['customer_phone'],'customer_email'=>$p['customer_email'],'items_json'=>wp_json_encode($p['items']),
                    'subtotal'=>$t['subtotal'],'discount_total'=>$t['discount'],'tax_total'=>$t['tax'],'tip_total'=>$t['tip'],'service_total'=>$t['service'],'total'=>$t['total'],
                    'notes'=>$p['notes'],'fulfillment_type'=>$p['fulfillment_type'],'pickup_slot'=>$p['pickup_slot'],'payment_method'=>$method,'payment_status'=>'pending','coupon_code'=>$p['coupon_code'],
                    'location_name'=>$p['meta']['location_name'],'status'=>'new','order_meta'=>wp_json_encode($p['meta']),'created_at'=>current_time('mysql',true),
                ]);
                $id = (int)$wpdb->insert_id;
                if (!$ok) { $wpdb->query('ROLLBACK'); $result = new WP_Error('order_save','We could not save your order. Please try again.'); }
                else {
                    if (!yatoon_queue_order_notifications($id)) { $wpdb->query('ROLLBACK'); $result = new WP_Error('notification_save','Could not save the order notifications. Please try again.'); }
                    else {
                    if ($wpdb->query('COMMIT') === false) { $wpdb->query('ROLLBACK'); $result = new WP_Error('order_commit','Could not confirm the saved order. Please contact the restaurant before submitting again.'); }
                    else { yatoon_after_order_created($id,$t['total'],get_current_user_id()); $result = yatoon_order_result(yatoon_get_order($id)); }
                    }
                }
            }
        }
        }
    } finally { yatoon_release_lock($lock); }
    if (is_wp_error($result)) { wp_send_json_error($result->get_error_message()); }
    wp_send_json_success($result);
}

function yatoon_after_order_created($id, $total, $customer_id = 0) {
    if (function_exists('yatoon_premium_after_order_created')) { yatoon_premium_after_order_created($id,$total,$customer_id); }
}




function yatoon_ajax_preview_order() {
    yatoon_checkout_session();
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
            return number_format((float) $value, yatoon_currency_decimals(), '.', '');
        }, $payload['totals']),
        'coupon_code' => $payload['coupon_code'],
        'delivery'    => [
            'zone' => $payload['meta']['delivery_zone'] ?? '',
            'eta'  => $payload['meta']['delivery_eta'] ?? '',
        ],
        'summary'     => yatoon_render_items_text($payload['items']),
    ]);
}

function yatoon_collect_order_payload($require_customer = true, $context = []) {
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
    $delivery_postal = sanitize_text_field(wp_unslash($_POST['delivery_postal_code'] ?? ''));
    $delivery_addr   = sanitize_textarea_field(wp_unslash($_POST['delivery_address'] ?? ''));
    $table_label     = sanitize_text_field(wp_unslash($_POST['table_label'] ?? ''));
    $location_key    = sanitize_key(wp_unslash($_POST['location_key'] ?? yatoon_current_location_key()));
    $locations = yatoon_parse_locations();
    if (!isset($locations[$location_key])) { return new WP_Error('invalid_location', 'Please choose a valid restaurant location.'); }
    $location = $locations[$location_key];

    $items_raw = wp_unslash($_POST['items'] ?? '[]'); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON is validated item-by-item below.
    if (!is_string($items_raw)) { return new WP_Error('invalid_cart','Invalid cart data.'); }
    $items = yatoon_decode_request_json($items_raw); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON cart items are decoded then sanitized and validated item-by-item.
    // phpcs:enable WordPress.Security.NonceVerification.Missing
    if (strlen($items_raw) > 65535 || strlen($name) > 255 || strlen($phone) > 50 || strlen($email) > 255 || strlen($notes) > 4000 || strlen($delivery_addr) > 2000 || strlen($table_label) > 120 || strlen($coupon_code) > 100) {
        return new WP_Error('checkout_too_large', 'Please shorten the checkout details.');
    }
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

    if ($fulfillment === 'delivery' && !preg_match('/^[A-Za-z0-9][A-Za-z0-9 -]{1,15}$/',$delivery_postal)) { return new WP_Error('missing_postal','Please enter a valid delivery postal code.'); }
    if ($fulfillment === 'delivery' && $delivery_addr === '') {
        return new WP_Error('missing_delivery', 'Please add a delivery address.');
    }

    if ($fulfillment === 'dinein' && $table_label === '') {
        return new WP_Error('missing_table', 'Please add a table or pickup spot.');
    }

    if (!yatoon_ordering_accepting_orders()) {
        return new WP_Error('ordering_paused', yatoon_ordering_closed_message());
    }

    if (!yatoon_currency_supported(yatoon_currency_code())) { return new WP_Error('unsupported_currency','The restaurant currency is not supported. Please contact the restaurant.'); }
    $normalized = yatoon_normalize_cart_items($items, $location_key, $context['reserved_items'] ?? []);
    if (is_wp_error($normalized)) {
        return $normalized;
    }

    $delivery_zone = null;
    if ($fulfillment === 'delivery') {
        $zones = yatoon_parse_delivery_zones();
        if (!empty($zones)) {
            $delivery_zone = yatoon_match_delivery_zone($delivery_addr, $delivery_postal);
            if (!$delivery_zone) {
                return new WP_Error('delivery_zone_unavailable', 'Delivery is not available for that address. Please choose pickup or contact the restaurant.');
            }

            $subtotal_for_zone = array_sum(array_map(static function ($item) {
                return (float) $item['line_total'];
            }, $normalized));

            if ($subtotal_for_zone < (float) $delivery_zone['minimum']) {
                return new WP_Error('delivery_minimum', sprintf('%s delivery requires a minimum order of %s.', $delivery_zone['name'], yatoon_money_label($delivery_zone['minimum'])));
            }
        }
    }

    $totals = yatoon_calculate_totals($normalized, $coupon_code, $tip, $fulfillment, $delivery_zone, (int) ($context['order_id'] ?? 0));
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

    if ($require_customer) {
        $otp = yatoon_checkout_validate_otp($phone);
        if (is_wp_error($otp)) { return $otp; }
    }
    foreach ($totals as $amount) { if (!is_finite((float)$amount) || $amount < 0 || yatoon_money_minor($amount) > 99999999) { return new WP_Error('invalid_amount','Order amount is outside the supported range.'); } }
    $normalized_slot = yatoon_normalize_pickup_slot($pickup_slot, $normalized);
    if (is_wp_error($normalized_slot)) {
        return $normalized_slot;
    }

    if (!yatoon_order_slot_has_capacity($normalized_slot, (int) ($context['order_id'] ?? 0))) {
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
        'payment_status'  => 'pending',
        'coupon_code'     => strtoupper($coupon_code),
        'items'           => $normalized,
        'totals'          => $totals,
        'meta'            => [
            'delivery_address' => $delivery_addr,
            'delivery_postal_code' => $delivery_postal,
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

    $requested = DateTimeImmutable::createFromFormat('!Y-m-d H:i',$date.' '.$time,wp_timezone());
    if (!$requested || $requested->format('Y-m-d H:i') !== $date.' '.$time || $requested <= new DateTimeImmutable('now',wp_timezone()) || yatoon_closed_message_on_date($date) !== '' || !yatoon_time_in_ordering_window($time)) {
        wp_send_json_error('Please choose an available future reservation time.');
    }
    $slots = array_filter(array_map('trim',explode(',',(string)yatoon_setting('reservation_slots','17:00,17:30,18:00,18:30,19:00,19:30,20:00'))));
    if (!in_array($time,$slots,true)) { wp_send_json_error('Please choose a configured reservation time.'); }
    if ($date < wp_date('Y-m-d')) {
        wp_send_json_error('Please choose a future date.');
    }

    $lock = yatoon_acquire_lock('reservation_capacity');
    if (is_wp_error($lock)) { wp_send_json_error($lock->get_error_message()); }
    try {
    $capacity = (int) yatoon_setting('reservation_capacity_per_slot', 0);
    if ($capacity > 0 && yatoon_reservation_slot_guest_count($date, $time, $location['key'] ?? '') + $party > $capacity) {
        yatoon_release_lock($lock); $lock = null;
        wp_send_json_error('That reservation time is full. Please choose another time.');
    }

    global $wpdb;
    $number = yatoon_generate_reservation_number();
    $saved = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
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
    $reservation_id = (int)$wpdb->insert_id;
    if (!$saved) { yatoon_release_lock($lock); $lock = null; wp_send_json_error('Could not save your reservation. Please try again.'); }
    } finally { yatoon_release_lock($lock); }
    $reservation = yatoon_get_reservation($reservation_id);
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

function yatoon_normalize_cart_items($items, $location_key = '', $reserved_items = []) {
    $normalized = []; $quantities = []; $reserved = [];
    foreach ((array) $reserved_items as $held) { $reserved[(int) $held['id']] = ($reserved[(int) $held['id']] ?? 0) + (int) $held['qty']; }
    $location_key = $location_key ?: yatoon_current_location_key();
    foreach ($items as $item) {
        if (!is_array($item) || !isset($item['id'], $item['qty']) || !is_numeric($item['qty']) || (float) $item['qty'] != (int) $item['qty'] || (int) $item['qty'] < 1 || (int) $item['qty'] > 100) {
            return new WP_Error('invalid_quantity', 'Please choose a valid item quantity.');
        }
        $id = (int) $item['id']; $qty = (int) $item['qty']; $menu = yatoon_get_menu_item($id);
        if (!$menu || !$menu->active) { return new WP_Error('missing_item', 'One of the items in your cart is no longer available.'); }
        if (!empty($menu->location_keys) && !in_array($location_key, $menu->location_keys, true)) { return new WP_Error('wrong_location', $menu->name . ' is not available at this location.'); }
        if (!yatoon_item_is_available_now($menu)) { return new WP_Error('item_closed', $menu->name . ' is not available right now.'); }
        $quantities[$id] = ($quantities[$id] ?? 0) + $qty;
        if ($menu->stock_qty >= 0 && $quantities[$id] > $menu->stock_qty + ($reserved[$id] ?? 0)) { return new WP_Error('stock_low', $menu->name . ' does not have enough stock.'); }
        if ($menu->max_per_order > 0 && $quantities[$id] > $menu->max_per_order) { return new WP_Error('qty_high', sprintf('You can only order %d of %s at once.', $menu->max_per_order, $menu->name)); }
        $modifiers = yatoon_normalize_item_modifiers($menu, $item['modifiers'] ?? []);
        if (is_wp_error($modifiers)) { return $modifiers; }
        $special = sanitize_textarea_field($item['special_instructions'] ?? '');
        if (strlen($special) > 800) { return new WP_Error('notes_too_long', 'Please shorten the item instructions.'); }
        $unit = yatoon_money_round((float) $menu->price + (float) $modifiers['extra_total']);
        if ($unit < 0) { return new WP_Error('invalid_price', 'This item price needs restaurant review.'); }
        $normalized[] = ['id'=>$id,'name'=>$menu->name,'qty'=>$qty,'base_price'=>yatoon_money_round($menu->price),'unit_price'=>$unit,'modifier_total'=>yatoon_money_round($modifiers['extra_total']),'line_total'=>yatoon_money_round($unit*$qty),'modifiers'=>$modifiers['groups'],'special_instructions'=>$special];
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
            return new WP_Error('too_many_modifiers', sprintf('Please choose at most %d options for %s.', $max_choices, $group_name));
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

        if (count($selected_options) !== count($submitted_for_group)) { return new WP_Error('invalid_modifier', sprintf('Please choose valid options for %s.', $group_name)); }
        if ($required && empty($selected_options)) { return new WP_Error('missing_modifier', sprintf('Please choose an option for %s.', $group_name)); }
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

/** Orders that currently hold or have consumed a coupon (abandoned/expired checkouts do not count). */
function yatoon_coupon_use_count($code, $exclude_order_id = 0) {
    global $wpdb;
    $table = $wpdb->prefix . 'yatoon_orders';
    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    return (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE coupon_code=%s AND status NOT IN ('payment_expired','cancelled') AND id<>%d", strtoupper((string) $code), (int) $exclude_order_id));
    // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}

function yatoon_calculate_totals($items, $coupon_code, $tip, $fulfillment, $delivery_zone = null, $exclude_order_id = 0) {
    $subtotal = 0;
    foreach ($items as $item) {
        $subtotal += (float) $item['line_total'];
    }

    $coupon   = $coupon_code ? yatoon_get_coupon($coupon_code) : null;
    $discount = 0;

    if ($coupon) {
        if (!empty($coupon['expires']) && wp_date('Y-m-d') > $coupon['expires']) {
            return new WP_Error('coupon_invalid', sprintf('%s has expired.', $coupon['code']));
        }
        if (!empty($coupon['max_uses']) && yatoon_coupon_use_count($coupon['code'], (int) $exclude_order_id) >= (int) $coupon['max_uses']) {
            return new WP_Error('coupon_invalid', sprintf('%s has reached its usage limit.', $coupon['code']));
        }
        if ($subtotal < (float) $coupon['minimum']) {
            return new WP_Error('coupon_minimum', sprintf('%s requires a minimum order of %s.', $coupon['code'], yatoon_money_label($coupon['minimum'])));
        }

        if ($coupon['type'] === 'percent') {
            $discount = $subtotal * ((float) $coupon['amount'] / 100);
        } else {
            $discount = (float) $coupon['amount'];
        }
    } elseif ($coupon_code !== '') {
        return new WP_Error('coupon_invalid', 'That coupon code is not valid.');
    }

    $subtotal = yatoon_money_round($subtotal);
    $discount = yatoon_money_round(min(max(0, $discount), $subtotal));
    $service  = (float) yatoon_setting('service_fee', 0);
    if ($fulfillment === 'delivery') {
        $service += is_array($delivery_zone) ? (float) $delivery_zone['fee'] : (float) yatoon_setting('delivery_fee', 0);
    }

    $service = yatoon_money_round(max(0, $service));
    $taxable = max(0, $subtotal - $discount + $service);
    $tax     = $taxable * ((float) yatoon_setting('tax_rate', 0) / 100);
    $tax = yatoon_money_round($tax);
    $tip = yatoon_money_round(max(0, (float) $tip));
    $total = yatoon_money_round(max(0, $subtotal - $discount + $service + $tax + $tip));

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
        $requested = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $slot, $timezone);
        if (!$requested || $requested->format('Y-m-d\TH:i') !== $slot) { return new WP_Error('invalid_time', 'Please choose a valid requested time.'); }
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

    if (yatoon_closed_message_on_date($requested->format('Y-m-d')) !== '') { return new WP_Error('date_closed', yatoon_closed_message_on_date($requested->format('Y-m-d'))); }
    return $requested->format('Y-m-d H:i');
}

function yatoon_ordering_accepting_orders() {
    if (!(int) yatoon_setting('ordering_enabled', 0) || (int) yatoon_setting('ordering_paused', 0) === 1) {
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

function yatoon_order_slot_has_capacity($slot, $exclude_order_id = 0) {
    $limit = (int) yatoon_setting('max_orders_per_slot', 0);
    if ($limit <= 0 || stripos($slot, 'ASAP') === 0) { return true; }
    global $wpdb;
    $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $slot, wp_timezone());
    $legacy = $date ? $date->format('M j, g:i A') : $slot;
    $count = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}yatoon_orders WHERE (pickup_slot=%s OR pickup_slot=%s) AND id<>%d AND status IN ('new','preparing','ready','awaiting_payment')", $slot, $legacy, $exclude_order_id));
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

function yatoon_render_items_text($items, $currency = '') {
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

        $label .= ' - ' . yatoon_money_label($item['line_total'],$currency);
        if (!empty($item['special_instructions'])) { $label .= ' — Instructions: ' . $item['special_instructions']; }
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

        if (!$menu) { yatoon_restore_stock_for_order($reserved); return new WP_Error('missing_item','An ordered menu item was removed. Restaurant review is required.'); }
        if ($menu->stock_qty < 0) { continue; }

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

function yatoon_enabled_fulfillment_types() { return ['pickup']; }

// OTP / SMS verification handlers are Pro-only and live in the Pro version.
// In the free build, yatoon_validate_otp_token() is a stub that always passes
// because yatoon_setting('sms_enabled') is forced to 0 in includes/db.php.
function yatoon_validate_otp_token($phone,$token) { return true; }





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
    if (in_array($order->status,['awaiting_payment','payment_expired','payment_attention'],true)) { wp_send_json_error('This order needs payment review before it can enter the kitchen.'); }

    if ($order->status === 'cancelled' && in_array($order->payment_status, ['refunded','chargeback'], true)) { wp_send_json_error('A refunded or reversed order cannot be reopened for fulfillment.'); }
    $rank     = ['new' => 0, 'preparing' => 1, 'ready' => 2, 'done' => 3];
    $current  = (string) $order->status;
    if ($current === $status) {
        wp_send_json_success(['status' => $status]);
    }
    // Only notify the customer when the order moves forward; correcting a mis-tap must not re-send messages.
    $advanced = !isset($rank[$current]) || $rank[$status] > $rank[$current];

    global $wpdb;
    $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->prefix . 'yatoon_orders',
        ['status' => $status],
        ['id' => $id],
        ['%s'],
        ['%d']
    );

    // Send customer email (+ SMS in Pro) for every status change.
    if ($advanced && in_array($status, ['preparing', 'ready', 'done'], true)) {
        yatoon_send_status_email($order, $status);
    }
    if ($advanced && $status === 'ready' && !$order->notified_ready) {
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
    $order = yatoon_get_order(absint(wp_unslash($_POST['order_id'] ?? 0)));
    if ($order && ($order->payment_status === 'paid' || !empty($order->order_meta['payment_attempt']))) { wp_send_json_error('Payment records must be retained for reconciliation. Complete the order instead.'); }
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
            'total'           => number_format((float) $prepared->total, yatoon_currency_decimals(yatoon_order_currency($prepared)), '.', ''),
            'total_label' => yatoon_money_label($prepared->total,yatoon_order_currency($prepared)),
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
    $not_found = 'We could not find an order matching those details. Please check the order number and the email or phone used.';
    if (!$order) {
        wp_send_json_error($not_found);
    }
    if (in_array($order->status,['awaiting_payment','payment_expired','payment_attention'],true)) { wp_send_json_error('This order needs payment review before it can enter the kitchen.'); }

    if (!yatoon_order_status_access_allowed($order, $contact, $key)) {
        wp_send_json_error($not_found);
    }

    wp_send_json_success([
        'order_number'  => $order->order_number,
        'customer_name' => $order->customer_name,
        'status'        => $order->status,
        'total'         => number_format((float) $order->total, yatoon_currency_decimals(yatoon_order_currency($order)), '.', ''),
            'total_label' => yatoon_money_label($order->total,yatoon_order_currency($order)),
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
    // Only honoured when the site owner explicitly names the header their proxy/CDN sets.
    $header = strtolower(trim((string) get_option('yatoon_menu_trusted_proxy_header', '')));
    $map    = ['cf-connecting-ip' => 'HTTP_CF_CONNECTING_IP', 'x-real-ip' => 'HTTP_X_REAL_IP', 'x-forwarded-for' => 'HTTP_X_FORWARDED_FOR'];
    if (isset($map[$header]) && !empty($_SERVER[$map[$header]])) {
        $candidate = sanitize_text_field(wp_unslash($_SERVER[$map[$header]]));
        if ($header === 'x-forwarded-for') {
            // The right-most entry is the one appended by the trusted proxy.
            $parts     = array_map('trim', explode(',', $candidate));
            $candidate = (string) end($parts);
        }
        if (filter_var($candidate, FILTER_VALIDATE_IP)) {
            $ip = $candidate;
        }
    }
    $ip = (string) apply_filters('yatoon_request_ip', $ip);
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '';
}

function yatoon_ajax_refresh_nonce() {
    yatoon_checkout_session();
    if (!yatoon_security_rate_limit('refresh_nonce', 120, 10 * MINUTE_IN_SECONDS)) {
        wp_send_json_error('Too many requests.');
    }
    nocache_headers();
    wp_send_json_success([
        'nonce'            => wp_create_nonce('yatoon_order_nonce'),
        'orderStatusNonce' => wp_create_nonce('yatoon_order_status_nonce'),
    ]);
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
    if (strlen($digits) >= 7 && $order_digits && hash_equals($order_digits, $digits)) {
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

    $user_id = wp_insert_user(['user_login'=>$username,'user_pass'=>$password,'user_email'=>$email,'role'=>'subscriber']);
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

    update_user_meta($user_id, 'yatoon_email_unverified', 1);
    wp_new_user_notification($user_id, null, 'user');
    wp_send_json_success(['verificationRequired'=>true,'message'=>'Check your email and follow the password setup link to verify your account, then sign in.']);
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

    if (!$user || (user_can($user, 'manage_options') && apply_filters('yatoon_block_admin_password_login', true, $user))) {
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
        $linked = (string)get_user_meta($user_id, 'yatoon_' . $provider . '_sub', true);
        if (($linked && !hash_equals($linked,$sub)) || (!$linked && get_current_user_id() !== $user_id)) { return new WP_Error('social_link_required','Sign in with email first to link this social account. Use the password reset link if needed.'); }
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
    if (($header['alg'] ?? '') !== 'RS256' || !in_array($claims['email_verified'] ?? false,[true,'true'],true)) { return new WP_Error('apple_unverified','Apple email could not be verified.'); }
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
            'total'           => number_format((float) $order->total, yatoon_currency_decimals(yatoon_order_currency($order)), '.', ''),
            'total_label' => yatoon_money_label($order->total,yatoon_order_currency($order)),
            'pickup_slot'     => $order->pickup_slot,
            'fulfillment_type'=> $order->fulfillment_type ?? 'pickup',
            'created_at'      => $order->created_at,
            'items'           => $order->items,
            'notes'           => $order->notes ?? '',
        ];
    }

    $total_spend = array_sum(array_map(function($o){ return in_array($o->status,['new','preparing','ready','done'],true) ? (float)$o->total : 0; },$orders));
    $spend_by_currency = [];
    foreach ($orders as $o) { if (in_array($o->status,['new','preparing','ready','done'],true)) { $c=yatoon_order_currency($o); $spend_by_currency[$c]=($spend_by_currency[$c] ?? 0)+(float)$o->total; } }
    $spend_labels=[]; foreach ($spend_by_currency as $c=>$amount) { $spend_labels[]=yatoon_money_label($amount,$c); }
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
        'phoneVerified'  => (bool) get_user_meta($user_id, 'yatoon_phone_verified', true) && yatoon_normalize_phone(get_user_meta($user_id, 'yatoon_phone', true)) === get_user_meta($user_id, 'yatoon_verified_phone', true),
        'favorites'      => $favorites,
        'orders'         => $order_data,
        'addresses'      => $addresses,
        'orderCount'     => $order_count,
        'totalSpend'     => number_format($total_spend, 2),
        'totalSpendLabel'=> implode(' / ',$spend_labels) ?: yatoon_money_label(0),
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
    if ($phone && yatoon_normalize_phone($phone) !== yatoon_normalize_phone(get_user_meta($user_id, 'yatoon_phone', true))) {
        update_user_meta($user_id, 'yatoon_phone', $phone);
        delete_user_meta($user_id, 'yatoon_phone_verified');
        delete_user_meta($user_id, 'yatoon_verified_phone');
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

add_filter('wp_authenticate_user', 'yatoon_require_verified_customer_email', 20, 2);
function yatoon_require_verified_customer_email($user, $password) {
    if (!is_wp_error($user) && get_user_meta($user->ID,'yatoon_email_unverified',true)) {
        return new WP_Error('yatoon_email_unverified','Please verify your email using the password setup or password reset link before signing in.');
    }
    return $user;
}
add_action('after_password_reset', 'yatoon_customer_email_verified', 10, 2);
function yatoon_customer_email_verified($user, $password) { delete_user_meta($user->ID,'yatoon_email_unverified'); }
