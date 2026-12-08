<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- The plugin stores orders, reservations and jobs in its own tables; they must be read and written live, so object caching would serve stale data.
defined('ABSPATH') || exit;

add_action('wp_ajax_yatoon_place_order', 'yatoon_ajax_place_order');
add_action('wp_ajax_nopriv_yatoon_place_order', 'yatoon_ajax_place_order');
add_action('wp_ajax_yatoon_preview_order', 'yatoon_ajax_preview_order');
add_action('wp_ajax_nopriv_yatoon_preview_order', 'yatoon_ajax_preview_order');
add_action('wp_ajax_yatoon_update_order_status', 'yatoon_ajax_update_order_status');
add_action('wp_ajax_yatoon_delete_order', 'yatoon_ajax_delete_order');
add_action('wp_ajax_yatoon_menu_toggle_featured', 'yatoon_ajax_toggle_featured');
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
add_action('wp_ajax_yatoon_menu_refresh_nonce', 'yatoon_ajax_refresh_nonce');
add_action('wp_ajax_nopriv_yatoon_menu_refresh_nonce', 'yatoon_ajax_refresh_nonce');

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
 * plus an optional Cloudflare Turnstile or hCaptcha check before any order or online payment.
 */
function yatoon_builtin_checkout_challenge($pass, $context = '') {
    if (is_wp_error($pass)) { return $pass; }
    if (!empty($_POST['yt_website'])) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified by the calling AJAX handler.
        return new WP_Error('yatoon_bot', __( 'We could not verify this order. Please reload the page and try again.', 'yatoon-menu-online-ordering' ));
    }
    // Pay at pickup and every online payment (cards, wallets, PayPal) use the same check.
    if ($context !== 'place_order' && strpos((string) $context, 'payment_') !== 0) { return $pass; }
    $c = yatoon_bot_config();
    if ($c['provider'] === '') { return $pass; }
    if (yatoon_bot_use_pass()) { return $pass; }
    $token = isset($_POST['bot_token']) ? sanitize_text_field(wp_unslash($_POST['bot_token'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
    // No token means the customer's browser did not complete the check. That claim cannot be trusted, so never skip it.
    if ($token === '' || strlen($token) > 4096) {
        return new WP_Error('yatoon_bot', __( 'Please complete the security check before placing your order.', 'yatoon-menu-online-ordering' ));
    }
    // Server-side token verification only; no script, style or image is loaded from these hosts by this request.
    $url = $c['provider'] === 'hcaptcha' ? 'https://api.hcaptcha.com/siteverify' : 'https://challenges.cloudflare.com/turnstile/v0/siteverify'; // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent
    $res = wp_remote_post($url, [
        'timeout' => 8,
        'body'    => ['secret' => $c['secret'], 'response' => $token, 'remoteip' => yatoon_get_request_ip()],
    ]);
    $code  = is_wp_error($res) ? 0 : (int) wp_remote_retrieve_response_code($res);
    $body  = $code === 200 ? json_decode((string) wp_remote_retrieve_body($res), true) : null;
    $codes = is_array($body) && isset($body['error-codes']) ? (array) $body['error-codes'] : [];
    // This site could not reach the provider (outage or blocked outbound request). Visitors cannot fake that,
    // so allow limited attempts per checkout session, subject to an IP-wide ceiling.
    if ($code === 0 || $code >= 500 || in_array('internal-error', $codes, true)) {
        if (yatoon_bot_provider_outage_allowed()) { return $pass; }
        return new WP_Error('yatoon_bot_unavailable', __( 'The security check is temporarily unavailable. Please try again in a few minutes or contact the restaurant.', 'yatoon-menu-online-ordering' ));
    }
    if (!is_array($body) || empty($body['success'])) {
        return new WP_Error('yatoon_bot', __( 'The security check failed or expired. Please try it again.', 'yatoon-menu-online-ordering' ));
    }
    yatoon_bot_grant_pass();
    return $pass;
}
add_filter('yatoon_checkout_challenge', 'yatoon_builtin_checkout_challenge', 10, 2);

/** Limit fallback verification attempts by session and IP, with an IP-wide ceiling. */
function yatoon_bot_provider_outage_allowed() {
    $ip = yatoon_get_request_ip();
    $lock = yatoon_acquire_lock('bot_provider_down|' . $ip, 10, 1);
    if (is_wp_error($lock)) { return false; }
    try {
        $visitor = substr(yatoon_checkout_owner_hash(), 0, 40);
        if (!yatoon_security_rate_limit('bot_down_visitor_' . $visitor, 3, 30 * MINUTE_IN_SECONDS)) { return false; }
        return yatoon_security_rate_limit('bot_down_ip', 30, 30 * MINUTE_IN_SECONDS);
    } finally {
        yatoon_release_lock($lock);
    }
}

function yatoon_bot_pass_key() {
    return 'yatoon_botpass_' . substr(yatoon_checkout_owner_hash(), 0, 40);
}

/** A solved check covers this visitor's next few checkout steps (card form reloads, switching payment method). */
function yatoon_bot_grant_pass() {
    set_transient(yatoon_bot_pass_key(), ['left' => 5, 'until' => time() + 20 * MINUTE_IN_SECONDS], 20 * MINUTE_IN_SECONDS);
}

function yatoon_bot_use_pass() {
    $key  = yatoon_bot_pass_key();
    $pass = get_transient($key);
    if (!is_array($pass) || (int) ($pass['left'] ?? 0) < 1 || (int) ($pass['until'] ?? 0) <= time()) { return false; }
    $pass['left'] = (int) $pass['left'] - 1;
    set_transient($key, $pass, max(1, (int) $pass['until'] - time()));
    return true;
}

function yatoon_ajax_place_order() {
    check_ajax_referer('yatoon_order_nonce','nonce');
    if (!yatoon_security_rate_limit('place_order',12,5*MINUTE_IN_SECONDS)) { wp_send_json_error(__( 'Too many order attempts. Please wait.', 'yatoon-menu-online-ordering' )); }
    // Extension point for CAPTCHA / bot protection: return a WP_Error to block the order.
    $challenge = apply_filters('yatoon_checkout_challenge', true, 'place_order');
    if (is_wp_error($challenge)) { wp_send_json_error($challenge->get_error_message()); }
    $method = sanitize_key(wp_unslash($_POST['payment_method'] ?? 'cash'));
    if (!in_array($method,['cash','manual'],true)) { wp_send_json_error(__( 'Online payments must use the secure payment checkout.', 'yatoon-menu-online-ordering' )); }
    $request_id = sanitize_text_field(wp_unslash($_POST['checkout_request_id'] ?? ''));
    $tracking_key = preg_match('/^[a-zA-Z0-9_-]{16,100}$/', $request_id)
        ? substr(hash_hmac('sha256', 'cash|' . yatoon_checkout_owner_hash() . '|' . $request_id, wp_salt('auth')), 0, 32) : '';
    $placed = yatoon_place_pay_in_person_order($method, $tracking_key, get_current_user_id());
    if (is_wp_error($placed)) { wp_send_json_error($placed->get_error_message()); }
    wp_send_json_success(yatoon_order_result(yatoon_get_order($placed['id']), $placed['existing']));
}

/**
 * Create a pay-in-person (cash or manual) order from the checkout fields in $_POST: the same validation,
 * prices, stock reservation, notifications and hooks for the website checkout and the REST API.
 * A repeated tracking key returns the order it already created.
 *
 * @param string $method       cash or manual.
 * @param string $tracking_key Idempotency-derived tracking token, or '' for a new random one.
 * @param int    $customer_id  WordPress user who owns the order (0 for guests and staff-entered orders).
 * @param array  $extra_meta   Extra order meta, e.g. the API source.
 * @return array{id:int,existing:bool}|WP_Error
 */
function yatoon_place_pay_in_person_order($method, $tracking_key, $customer_id, $extra_meta = array()) {
    $storage_error = yatoon_menu_namespace_error();
    if ( $storage_error ) { return $storage_error; }
    $method = in_array($method, array('cash', 'manual'), true) ? $method : 'cash';
    $lock = yatoon_acquire_lock('checkout_inventory');
    if (is_wp_error($lock)) { return $lock; }
    global $wpdb;
    $result = null;
    try {
        $existing = $tracking_key ? $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}yatoon_menu_orders WHERE tracking_token=%s LIMIT 1", $tracking_key)) : null;
        if ($existing) { $result = array('id' => (int) $existing->id, 'existing' => true); }
        else {
        $p = yatoon_collect_order_payload();
        if (is_wp_error($p)) { $result = $p; }
        else {
            $p['meta']['currency'] = yatoon_currency_code();
            if ($extra_meta) { $p['meta'] = array_merge($p['meta'], (array) $extra_meta); }
            $t = $p['totals'];
            $wpdb->query('START TRANSACTION');
            $stock = yatoon_reserve_stock_for_order($p['items']);
            if (is_wp_error($stock)) { $wpdb->query('ROLLBACK'); $result = $stock; }
            else {
                $ok = $wpdb->insert($wpdb->prefix.'yatoon_menu_orders',[
                    'order_number'=>yatoon_generate_unique_order_number(),'tracking_token'=>$tracking_key ?: yatoon_generate_tracking_token(),'customer_id'=>(int)$customer_id,
                    'customer_name'=>$p['customer_name'],'customer_phone'=>$p['customer_phone'],'customer_email'=>$p['customer_email'],'items_json'=>wp_json_encode($p['items']),
                    'subtotal'=>$t['subtotal'],'discount_total'=>$t['discount'],'tax_total'=>$t['tax'],'tip_total'=>$t['tip'],'service_total'=>$t['service'],'total'=>$t['total'],
                    'notes'=>$p['notes'],'fulfillment_type'=>$p['fulfillment_type'],'pickup_slot'=>$p['pickup_slot'],'payment_method'=>$method,'payment_status'=>'pending','coupon_code'=>$p['coupon_code'],
                    'location_name'=>$p['meta']['location_name'],'status'=>'new','order_meta'=>wp_json_encode($p['meta']),'created_at'=>current_time('mysql',true),
                ]);
                $id = (int)$wpdb->insert_id;
                if ($ok && !empty($p['meta']['order_source']) && function_exists('yatoon_orders_sync_columns') && yatoon_orders_sync_columns()) {
                    $ok = false !== $wpdb->update($wpdb->prefix.'yatoon_menu_orders', array('source'=>substr((string)$p['meta']['order_source'],0,40),'external_ref'=>substr((string)($p['meta']['external_ref'] ?? ''),0,100)), array('id'=>$id));
                }
                $reserved = $ok ? apply_filters('yatoon_order_reserve', true, $id, $t) : true;
                if (!$ok) { $wpdb->query('ROLLBACK'); $result = new WP_Error('order_save',__( 'We could not save your order. Please try again.', 'yatoon-menu-online-ordering' )); }
                elseif (is_wp_error($reserved)) { $wpdb->query('ROLLBACK'); $result = $reserved; }
                else {
                    if (!yatoon_queue_order_notifications($id)) { $wpdb->query('ROLLBACK'); $result = new WP_Error('notification_save',__( 'Could not save the order notifications. Please try again.', 'yatoon-menu-online-ordering' )); }
                    else {
                    if ($wpdb->query('COMMIT') === false) { $wpdb->query('ROLLBACK'); $result = new WP_Error('order_commit',__( 'Could not confirm the saved order. Please contact the restaurant before submitting again.', 'yatoon-menu-online-ordering' )); }
                    else { yatoon_after_order_created($id,$t['total'],(int)$customer_id); $result = array('id' => $id, 'existing' => false); }
                    }
                }
            }
        }
        }
    } finally { yatoon_release_lock($lock); }
    return $result;
}

function yatoon_after_order_created($id, $total, $customer_id = 0) {
    do_action('yatoon_order_received',(int)$id);
    if (function_exists('yatoon_premium_after_order_created')) { yatoon_premium_after_order_created($id,$total,$customer_id); }
}




function yatoon_ajax_preview_order() {
    yatoon_checkout_session();
    check_ajax_referer('yatoon_order_nonce', 'nonce');

    if (!yatoon_security_rate_limit('preview_order', 90, MINUTE_IN_SECONDS)) {
        wp_send_json_error(__( 'Too many cart updates. Please wait a moment and try again.', 'yatoon-menu-online-ordering' ));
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
        'gift_card'   => function_exists('yatoon_gift_card_state') ? yatoon_gift_card_state() : null,
    ]);
}

function yatoon_collect_order_payload($require_customer = true, $context = []) {
    $storage_error = yatoon_menu_namespace_error();
    if ( $storage_error ) { return $storage_error; }
    // phpcs:disable WordPress.Security.NonceVerification.Missing -- Callers verify yatoon_order_nonce before collecting order payload.
    $name            = sanitize_text_field(wp_unslash($_POST['customer_name'] ?? ''));
    $phone           = sanitize_text_field(wp_unslash($_POST['customer_phone'] ?? ''));
    $raw_email=sanitize_text_field(wp_unslash($_POST['customer_email']??''));
    $email           = sanitize_email($raw_email);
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
    if (!isset($locations[$location_key])) { return new WP_Error('invalid_location', __( 'Please choose a valid restaurant location.', 'yatoon-menu-online-ordering' )); }
    $location = $locations[$location_key];

    $items_raw = wp_unslash($_POST['items'] ?? '[]'); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON is validated item-by-item below.
    if (!is_string($items_raw)) { return new WP_Error('invalid_cart',__( 'Invalid cart data.', 'yatoon-menu-online-ordering' )); }
    $items = yatoon_decode_request_json($items_raw); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON cart items are decoded then sanitized and validated item-by-item.
    if (strlen($items_raw) > 65535 || strlen($name) > 255 || strlen($phone) > 50 || strlen($email) > 255 || strlen($notes) > 4000 || strlen($delivery_addr) > 2000 || strlen($table_label) > 120 || strlen($coupon_code) > 100) {
        return new WP_Error('checkout_too_large', __( 'Please shorten the checkout details.', 'yatoon-menu-online-ordering' ));
    }
    if (empty($items)) {
        return new WP_Error('empty_cart', __( 'Your cart is empty.', 'yatoon-menu-online-ordering' ));
    }

    if (count($items) > 100) {
        return new WP_Error('cart_too_large', __( 'Please reduce the number of cart items before ordering.', 'yatoon-menu-online-ordering' ));
    }

    if ($require_customer && (int) yatoon_setting('customer_accounts_enabled', 1) === 1 && (int) yatoon_setting('require_login_checkout', 0) === 1 && !is_user_logged_in()) {
        return new WP_Error('login_required', __( 'Please sign in or create an account before placing this order.', 'yatoon-menu-online-ordering' ));
    }

    if ($require_customer && $name === '') {
        return new WP_Error('missing_name', __( 'Please enter your name.', 'yatoon-menu-online-ordering' ));
    }

    $contact_requirements=yatoon_contact_requirements($fulfillment,$payment_method);
    if ($require_customer && $contact_requirements['phone'] && $phone === '') {
        return new WP_Error('missing_phone', __( 'Please enter your phone number.', 'yatoon-menu-online-ordering' ));
    }

    if ($require_customer && (($contact_requirements['email'] && $email === '') || ($raw_email !== '' && !is_email($email)))) {
        return new WP_Error('missing_email', __( 'Please enter a valid email address.', 'yatoon-menu-online-ordering' ));
    }

    if($require_customer && $phone==='' && $email===''){return new WP_Error('missing_contact',__('Provide a phone number or email so the restaurant can contact you.','yatoon-menu-online-ordering'));}
    if($require_customer && $phone!==''){$phone=yatoon_contact_phone($phone,strtoupper(sanitize_key(wp_unslash($_POST['phone_country']??yatoon_default_phone_country($location_key)))));if(is_wp_error($phone)){return $phone;}} // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified by the AJAX handler that calls this collector.
    // phpcs:enable WordPress.Security.NonceVerification.Missing
    // A table from a QR code must be one of the restaurant's own tables; the canonical spelling is what gets stored.
    $configured_tables = yatoon_get_table_labels();
    $scanned_table = false;
    if ($table_label !== '') {
        $resolved_table = yatoon_resolve_table_label($table_label);
        if (is_wp_error($resolved_table)) {
            return new WP_Error('invalid_table', __( 'We do not recognise that table. Please scan the QR code on your table again or ask a team member.', 'yatoon-menu-online-ordering' ));
        }
        $table_label = $resolved_table;
        $scanned_table = !empty($configured_tables);
    }
    if ($table_label !== '' && $fulfillment !== 'delivery' && ($scanned_table || yatoon_setting('allow_dinein', 0))) {
        $fulfillment = 'dinein';
    }

    if ($fulfillment === 'dinein' && !yatoon_security_feature_allowed('advanced_fulfillment')) {
        return new WP_Error('pro_fulfillment', __( 'Dine-in ordering requires an active Yatoon Pro license.', 'yatoon-menu-online-ordering' ));
    }

    // Dine-in needs the dine-in switch, or a table that really came from this restaurant's QR list.
    if ($fulfillment === 'dinein' && !yatoon_setting('allow_dinein', 0) && !$scanned_table) {
        return new WP_Error('dinein_disabled', __( 'Dine-in ordering is not available right now. Please choose pickup or ask a team member.', 'yatoon-menu-online-ordering' ));
    }

    if (!in_array($fulfillment, yatoon_enabled_fulfillment_types(), true)) {
        return new WP_Error('fulfillment_unavailable', __( 'That order method is unavailable. Please choose an available option.', 'yatoon-menu-online-ordering' ));
    }
    if ($fulfillment !== 'dinein') {
        $table_label = '';
    }

    if ($fulfillment === 'delivery' && ((yatoon_setting('postal_required',1) && $delivery_postal==='') || ($delivery_postal!=='' && !preg_match('/^[\p{L}\p{N}][\p{L}\p{N} -]{1,15}$/uD',$delivery_postal)))) { return new WP_Error('missing_postal',__( 'Please enter a valid delivery postal code.', 'yatoon-menu-online-ordering' )); }
    if ($fulfillment === 'delivery' && $delivery_addr === '') {
        return new WP_Error('missing_delivery', __( 'Please add a delivery address.', 'yatoon-menu-online-ordering' ));
    }

    if ($fulfillment === 'dinein' && $table_label === '' && !empty($configured_tables)) {
        return new WP_Error('missing_table', __( 'Please add a table or pickup spot.', 'yatoon-menu-online-ordering' ));
    }

    if (!yatoon_ordering_accepting_orders((int)($context['order_id'] ?? 0))) {
        return new WP_Error('ordering_paused', yatoon_ordering_closed_message());
    }

    if (!yatoon_currency_supported(yatoon_currency_code())) { return new WP_Error('unsupported_currency',__( 'The restaurant currency is not supported. Please contact the restaurant.', 'yatoon-menu-online-ordering' )); }
    $normalized = yatoon_normalize_cart_items($items, $location_key, $context['reserved_items'] ?? []);
    if (is_wp_error($normalized)) {
        return $normalized;
    }

    $delivery_zone = null;
    if ($fulfillment === 'delivery') {
        $zones      = yatoon_parse_delivery_zones();
        $use_radius = function_exists('yatoon_delivery_radius_enabled') && yatoon_delivery_radius_enabled();
        if ($use_radius || !empty($zones)) {
            $delivery_zone = $use_radius ? yatoon_match_delivery_radius($delivery_addr, $delivery_postal) : yatoon_match_delivery_zone($delivery_addr, $delivery_postal);
            if (is_wp_error($delivery_zone)) {
                return $delivery_zone;
            }
            if (!$delivery_zone) {
                return new WP_Error('delivery_zone_unavailable', __( 'Delivery is not available for that address. Please choose pickup or contact the restaurant.', 'yatoon-menu-online-ordering' ));
            }

            $subtotal_for_zone = array_sum(array_map(static function ($item) {
                return (float) $item['line_total'];
            }, $normalized));

            if ($subtotal_for_zone < (float) $delivery_zone['minimum']) {
                /* translators: 1: delivery zone name, 2: minimum order amount. */
                return new WP_Error('delivery_minimum', sprintf(__('%1$s delivery requires a minimum order of %2$s.', 'yatoon-menu-online-ordering'), $delivery_zone['name'], yatoon_money_label($delivery_zone['minimum'])));
            }
        } elseif ((float) yatoon_setting('delivery_minimum', 0) > 0) {
            $subtotal_for_zone = array_sum(array_map(static function ($item) {
                return (float) $item['line_total'];
            }, $normalized));
            if ($subtotal_for_zone < (float) yatoon_setting('delivery_minimum', 0)) {
                /* translators: %s: minimum order amount. */
                return new WP_Error('delivery_minimum', sprintf(__( 'Delivery requires a minimum order of %s.', 'yatoon-menu-online-ordering' ), yatoon_money_label((float) yatoon_setting('delivery_minimum', 0))));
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
    foreach ($totals as $amount) { if (!is_finite((float)$amount) || $amount < 0 || yatoon_money_minor($amount) > 99999999) { return new WP_Error('invalid_amount',__( 'Order amount is outside the supported range.', 'yatoon-menu-online-ordering' )); } }
    $normalized_slot = yatoon_service_normalize_slot($pickup_slot, $normalized, (int) ($context['order_id'] ?? 0), (strtoupper($pickup_slot) === 'ASAP' || str_replace('T',' ',$pickup_slot) === ($context['held_slot'] ?? '')) ? ($context['held_slot'] ?? '') : '');
    if (is_wp_error($normalized_slot)) {
        return $normalized_slot;
    }

    if (!yatoon_kitchen_enabled() && !yatoon_order_slot_has_capacity($normalized_slot, (int) ($context['order_id'] ?? 0))) {
        return new WP_Error('slot_full', __( 'That time is no longer available. Please choose another time.', 'yatoon-menu-online-ordering' ));
    }

    $kitchen_plan = yatoon_kitchen_plan($normalized_slot, $normalized, (int)($context['order_id'] ?? 0), $context['held_slot'] ?? '');
    if (is_wp_error($kitchen_plan)) { return $kitchen_plan; }
    // phpcs:disable WordPress.Security.NonceVerification.Missing -- Every caller verifies the yatoon_order_nonce before collecting the payload.
    $analytics_session = isset( $_POST['analytics_session'] ) ? sanitize_text_field( wp_unslash( $_POST['analytics_session'] ) ) : '';
    $analytics_session = preg_match( '/^[a-f0-9]{32,64}$/D', $analytics_session ) ? $analytics_session : '';
    $analytics_device  = isset( $_POST['analytics_device'] ) && 'mobile' === sanitize_text_field( wp_unslash( $_POST['analytics_device'] ) ) ? 'mobile' : 'desktop';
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
            'kitchen_plan' => $kitchen_plan,
            'receipt_business' => yatoon_receipt_business($location_key),
            'customer_language' => yatoon_customer_effective_language(),
            'loyalty_rate' => max(0,(float)yatoon_setting('loyalty_points_per_dollar',1)),
            'analytics_consent' => !empty($_POST['analytics_consent']) && $_POST['analytics_consent']==='1',
            'analytics_session' => $analytics_session,
            'analytics_device' => $analytics_device,
            'delivery_fee_amount' => (float) ($totals['delivery'] ?? 0),
            'service_fee_amount' => (float) ($totals['fees'] ?? 0),
            'tax_inclusive' => !empty($totals['tax_inclusive']) ? 1 : 0,
            'tax_delivery' => yatoon_setting('tax_delivery', 1) ? 1 : 0,
            'tax_service' => yatoon_setting('tax_service', 1) ? 1 : 0,
            'delivery_address' => $delivery_addr,
            'delivery_postal_code' => $delivery_postal,
            'delivery_zone'    => $delivery_zone['name'] ?? '',
            'delivery_distance' => isset($delivery_zone['distance']) ? (float) $delivery_zone['distance'] : 0,
            'delivery_distance_unit' => $delivery_zone['unit'] ?? '',
            'delivery_eta'     => $delivery_zone['eta'] ?? '',
            'delivery_minimum' => $delivery_zone['minimum'] ?? 0,
            'table_label'      => $table_label,
            'location_key'     => $location['key'] ?? '',
            'location_name'    => $location['name'] ?? '',
        ],
    ];
    // phpcs:enable WordPress.Security.NonceVerification.Missing
}

function yatoon_ajax_submit_reservation() {
    check_ajax_referer('yatoon_order_nonce', 'nonce');

    if (!yatoon_security_rate_limit('submit_reservation', 8, 10 * MINUTE_IN_SECONDS)) {
        wp_send_json_error(__( 'Too many reservation attempts. Please wait a few minutes and try again.', 'yatoon-menu-online-ordering' ));
    }

    $name = sanitize_text_field(wp_unslash($_POST['customer_name'] ?? ''));
    $phone = sanitize_text_field(wp_unslash($_POST['customer_phone'] ?? ''));
    $email = sanitize_email(wp_unslash($_POST['customer_email'] ?? ''));
    $raw_email = trim(sanitize_text_field(wp_unslash($_POST['customer_email'] ?? '')));
    $party = (int) sanitize_text_field(wp_unslash($_POST['party_size'] ?? 2));
    $max_party = max(1, (int) yatoon_setting('reservation_max_party', 12));
    $date = sanitize_text_field(wp_unslash($_POST['reservation_date'] ?? ''));
    $time = sanitize_text_field(wp_unslash($_POST['reservation_time'] ?? ''));
    $notes = sanitize_textarea_field(wp_unslash($_POST['notes'] ?? ''));
    $location = yatoon_get_location(sanitize_key(wp_unslash($_POST['location_key'] ?? '')));

    if ($name === '' || $phone === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $time === '') {
        wp_send_json_error(__( 'Please enter your name, phone, date, and time.', 'yatoon-menu-online-ordering' ));
    }
    if (strlen($name) > 255 || strlen($phone) > 50 || strlen($notes) > 1000) {
        wp_send_json_error(__( 'Please shorten your details and try again.', 'yatoon-menu-online-ordering' ));
    }
    if (!preg_match('/^\+?[0-9\s().-]{7,25}$/D', $phone)) {
        wp_send_json_error(__( 'Enter a valid phone number so we can reach you about your table.', 'yatoon-menu-online-ordering' ));
    }
    if ($raw_email !== '' && !is_email($email)) {
        wp_send_json_error(__( 'Please enter a valid email address or leave it blank.', 'yatoon-menu-online-ordering' ));
    }
    if ($party < 1) {
        wp_send_json_error(__( 'Please enter the number of guests.', 'yatoon-menu-online-ordering' ));
    }
    if ($party > $max_party) {
        /* translators: %d: largest online party size */
        wp_send_json_error(sprintf(__( 'Online reservations are limited to %d guests. For a larger party, please call the restaurant.', 'yatoon-menu-online-ordering' ), $max_party));
    }

    $valid_slot = yatoon_reservation_validate_slot($date, $time);
    if (is_wp_error($valid_slot)) {
        wp_send_json_error($valid_slot->get_error_message());
    }

    if (!yatoon_reservation_install_schema()) { wp_send_json_error(__( 'Reservation services are unavailable. Please try again.', 'yatoon-menu-online-ordering' )); }
    $lock = yatoon_acquire_lock('reservation_capacity');
    if (is_wp_error($lock)) { wp_send_json_error($lock->get_error_message()); }
    global $wpdb;
    $reservation_id = 0;
    $number = '';
    try {
        if (!yatoon_reservation_expire_locked()) { yatoon_release_lock($lock); $lock=null; wp_send_json_error(__( 'Could not refresh reservation availability.', 'yatoon-menu-online-ordering' )); }
        $reservation_fields = yatoon_reservation_request_fields();
        $candidate = (object) array_merge($reservation_fields, ['reservation_date'=>$date,'reservation_time'=>$time,'location_key'=>$location['key']??'','party_size'=>$party,'table_label'=>'']);
        $assignment = yatoon_reservation_allocate($candidate);
        if (is_wp_error($assignment)) { yatoon_release_lock($lock); $lock=null; wp_send_json_error($assignment->get_error_message()); }

        // A double tap or retry must not hold two tables for one guest.
        $res_table = $wpdb->prefix . 'yatoon_reservations';
        // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name is built from $wpdb->prefix; all values are bound with placeholders.
        $duplicate = $wpdb->get_var($wpdb->prepare("SELECT reservation_number FROM `{$res_table}` WHERE customer_phone=%s AND reservation_date=%s AND reservation_time=%s AND location_key=%s AND status IN ('pending','confirmed','seated') LIMIT 1", $phone, $date, $time, $location['key'] ?? '')); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        if ($duplicate) {
            yatoon_release_lock($lock); $lock = null;
            /* translators: %s: existing reservation number */
            wp_send_json_error(sprintf(__( 'You already have a reservation for this time (#%s). Please call us to change it.', 'yatoon-menu-online-ordering' ), $duplicate));
        }

        if (false === $wpdb->query('START TRANSACTION')) { yatoon_release_lock($lock); $lock = null; wp_send_json_error(__( 'Could not save your reservation. Please try again.', 'yatoon-menu-online-ordering' )); }
        $number = yatoon_generate_reservation_number();
        $saved = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->prefix . 'yatoon_reservations',
            array_merge($reservation_fields, [
                'table_label' => $assignment,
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
            ])
        );
        $reservation_id = (int)$wpdb->insert_id;
        if (!$saved) { $wpdb->query('ROLLBACK'); yatoon_release_lock($lock); $lock = null; wp_send_json_error(__( 'Could not save your reservation. Please try again.', 'yatoon-menu-online-ordering' )); }
        if (!yatoon_queue_reservation_notifications($reservation_id, 'request') || false === $wpdb->query('COMMIT')) { $wpdb->query('ROLLBACK'); yatoon_release_lock($lock); $lock = null; wp_send_json_error(__( 'Could not save the reservation and its notification. Please try again.', 'yatoon-menu-online-ordering' )); }
    } finally { yatoon_release_lock($lock); }

    wp_send_json_success(['reservation_number' => $number, 'manage_url' => yatoon_reservation_manage_url(yatoon_get_reservation($reservation_id))]);
}

function yatoon_reservation_slot_guest_count($date, $time, $location_key, $exclude_id = 0) {
    $candidate = (object) array_merge(yatoon_reservation_request_fields(), ['reservation_date'=>$date,'reservation_time'=>$time,'location_key'=>$location_key,'party_size'=>0]);
    $rows = yatoon_reservation_occupants($candidate,$exclude_id);
    return is_wp_error($rows) ? PHP_INT_MAX : yatoon_reservation_peak_guests($candidate,$rows);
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
            return new WP_Error('invalid_quantity', __( 'Please choose a valid item quantity.', 'yatoon-menu-online-ordering' ));
        }
        $id = (int) $item['id']; $qty = (int) $item['qty']; $menu = yatoon_get_menu_item($id);
        if (!$menu || !$menu->active || yatoon_menu_category_is_hidden($menu->category)) { return new WP_Error('missing_item', __( 'One of the items in your cart is no longer available.', 'yatoon-menu-online-ordering' )); }
        if (!empty($menu->location_keys) && !in_array($location_key, $menu->location_keys, true)) { return new WP_Error('wrong_location', $menu->name . ' is not available at this location.'); }
        if (!yatoon_item_is_available_now($menu)) { return new WP_Error('item_closed', $menu->name . ' is not available right now.'); }
        $quantities[$id] = ($quantities[$id] ?? 0) + $qty;
        if ($menu->stock_qty >= 0 && $quantities[$id] > $menu->stock_qty + ($reserved[$id] ?? 0)) { return new WP_Error('stock_low', $menu->name . ' does not have enough stock.'); }
        if ($menu->max_per_order > 0 && $quantities[$id] > $menu->max_per_order) { return new WP_Error('qty_high', sprintf(/* translators: 1: maximum quantity, 2: dish name. */ __( 'You can only order %1$d of %2$s at once.', 'yatoon-menu-online-ordering' ), $menu->max_per_order, $menu->name)); }
        $modifiers = yatoon_normalize_item_modifiers($menu, $item['modifiers'] ?? []);
        if (is_wp_error($modifiers)) { return $modifiers; }
        $special = sanitize_textarea_field($item['special_instructions'] ?? '');
        if (strlen($special) > 800) { return new WP_Error('notes_too_long', __( 'Please shorten the item instructions.', 'yatoon-menu-online-ordering' )); }
        $unit = yatoon_money_round((float) $menu->price + (float) $modifiers['extra_total']);
        if ($unit < 0) { return new WP_Error('invalid_price', __( 'This item price needs restaurant review.', 'yatoon-menu-online-ordering' )); }
        $localized = yatoon_menu_localize_items(array(clone $menu))[0];
        $normalized[] = ['id'=>$id,'name'=>$menu->name,'display_name'=>$localized->name,'kitchen_units'=>yatoon_kitchen_unit_cost($id,$menu->category),'qty'=>$qty,'base_price'=>yatoon_money_round($menu->price),'unit_price'=>$unit,'modifier_total'=>yatoon_money_round($modifiers['extra_total']),'line_total'=>yatoon_money_round($unit*$qty),'modifiers'=>$modifiers['groups'],'special_instructions'=>$special];
    }
    return $normalized;
}

/**
 * Saved translations of a modifier group or option name.
 *
 * @param object   $menu         Menu item with decoded translations.
 * @param int|string $group_index  Modifier group position.
 * @param int|string|null $option_index Option position, or null for the group name.
 * @return string[] Translated names, never the stored name.
 */
function yatoon_modifier_name_aliases($menu, $group_index, $option_index = null) {
    $aliases = [];
    foreach ((array) ($menu->translations ?? []) as $copy) {
        $source = $menu->modifiers[$group_index] ?? array();
        $group = is_array($copy) ? yatoon_translation_group($copy['modifiers'] ?? array(), $source, $group_index) : array();
        if (!$group) {
            continue;
        }
        $name = null === $option_index ? ($group['name'] ?? '') : yatoon_translation_option($group['options'] ?? array(), $source['options'][$option_index] ?? array(), $option_index);
        $name = sanitize_text_field((string) $name);
        if ('' !== $name) {
            $aliases[] = $name;
        }
    }
    return $aliases;
}

function yatoon_normalize_item_modifiers($menu, $submitted) {
    $groups      = [];
    $extra_total = 0;
    $submitted   = is_array($submitted) ? $submitted : [];

    $localized = yatoon_menu_localize_items(array(clone $menu))[0];
    $canonical_groups=array_map(static function($g){return sanitize_text_field($g['name']??'');},$menu->modifiers);
    foreach($submitted as $selected){
        $label=sanitize_text_field($selected['group']??'');$matches=0;
        foreach($menu->modifiers as $gi=>$g){if(in_array($label,$canonical_groups,true)?$label===sanitize_text_field($g['name']??''):in_array($label,yatoon_modifier_name_aliases($menu,$gi),true)){$matches++;}}
        if($matches>1){return new WP_Error('ambiguous_modifier',__('Please choose your options again from the current menu.','yatoon-menu-online-ordering'));}
    }
    foreach ($menu->modifiers as $group_index => $group) {
        $group_name   = sanitize_text_field($group['name'] ?? '');
        $required     = !empty($group['required']);
        $max_choices  = max(1, (int) ($group['max'] ?? 1));
        $submitted_for_group = [];

        foreach ($submitted as $selected) {
            $selected_group = sanitize_text_field($selected['group'] ?? '');
            // The storefront can show saved translations of group/option names; accept those and resolve them to the stored name.
            if ($selected_group !== $group_name && (in_array($selected_group,$canonical_groups,true) || !in_array($selected_group, yatoon_modifier_name_aliases($menu, $group_index), true))) {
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
            return new WP_Error('missing_modifier', sprintf(/* translators: %s: option group name. */ __( 'Please choose an option for %s.', 'yatoon-menu-online-ordering' ), $group_name));
        }

        if (count($submitted_for_group) > $max_choices) {
            return new WP_Error('too_many_modifiers', sprintf(/* translators: 1: maximum number of options, 2: option group name. */ __( 'Please choose at most %1$d options for %2$s.', 'yatoon-menu-online-ordering' ), $max_choices, $group_name));
        }

        $available_options = is_array($group['options'] ?? null) ? $group['options'] : [];
        $selected_options  = [];
        $seen_option_indices = [];

        foreach ($submitted_for_group as $option_name) {
            $originals=array_map(static function($o){return sanitize_text_field($o['name']??'');},$available_options);$matches=0;
            foreach($available_options as $oi=>$o){if(in_array($option_name,$originals,true)?$option_name===sanitize_text_field($o['name']??''):in_array($option_name,yatoon_modifier_name_aliases($menu,$group_index,$oi),true)){$matches++;}}
            if($matches>1){return new WP_Error('ambiguous_modifier',__('Please choose your options again from the current menu.','yatoon-menu-online-ordering'));}

            foreach ($available_options as $option_index => $option) {
                $stored_name = sanitize_text_field($option['name'] ?? '');
                if ($stored_name !== $option_name && (in_array($option_name,array_map(static function($o){return sanitize_text_field($o['name']??'');},$available_options),true) || !in_array($option_name, yatoon_modifier_name_aliases($menu, $group_index, $option_index), true))) {
                    continue;
                }

                if(isset($seen_option_indices[$option_index])){return new WP_Error('duplicate_modifier',__('Choose each option only once.','yatoon-menu-online-ordering'));}
                $seen_option_indices[$option_index]=true;
                $price            = (float) ($option['price'] ?? 0);
                $extra_total     += $price;
                $selected_options[] = [
                    'name'  => $stored_name,
                    'display_name' => $localized->modifiers[$group_index]['options'][$option_index]['display_name'] ?? $stored_name,
                    'price' => $price,
                ];
                break;
            }
        }

        if (count($selected_options) !== count($submitted_for_group)) { return new WP_Error('invalid_modifier', sprintf(/* translators: %s: option group name. */ __( 'Please choose valid options for %s.', 'yatoon-menu-online-ordering' ), $group_name)); }
        if ($required && empty($selected_options)) { return new WP_Error('missing_modifier', sprintf(/* translators: %s: option group name. */ __( 'Please choose an option for %s.', 'yatoon-menu-online-ordering' ), $group_name)); }
        if (!empty($selected_options)) {
            $groups[] = [
                'group'   => $group_name,
                'display_group' => $localized->modifiers[$group_index]['display_name'] ?? $group_name,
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
    $table = $wpdb->prefix . 'yatoon_menu_orders';
    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    return (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE coupon_code=%s AND status NOT IN ('payment_expired','cancelled') AND id<>%d", strtoupper((string) $code), (int) $exclude_order_id));
    // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}

/** Check a limited coupon against the orders currently holding or using it. */
function yatoon_check_coupon_usage($coupon, $exclude_order_id = 0) {
    if (!empty($coupon['max_uses']) && yatoon_coupon_use_count($coupon['code'], $exclude_order_id) >= (int) $coupon['max_uses']) {
        /* translators: %s: coupon code. */
        return new WP_Error('coupon_invalid', sprintf(__('%s has reached its usage limit.', 'yatoon-menu-online-ordering'), $coupon['code']));
    }
    return true;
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
            /* translators: %s: coupon code. */
            return new WP_Error('coupon_invalid', sprintf(__('%s has expired.', 'yatoon-menu-online-ordering'), $coupon['code']));
        }
        $usage = yatoon_check_coupon_usage($coupon, (int) $exclude_order_id);
        if (is_wp_error($usage)) {
            return $usage;
        }
        if ($subtotal < (float) $coupon['minimum']) {
            /* translators: 1: coupon code, 2: minimum order amount. */
            return new WP_Error('coupon_minimum', sprintf(__('%1$s requires a minimum order of %2$s.', 'yatoon-menu-online-ordering'), $coupon['code'], yatoon_money_label($coupon['minimum'])));
        }

        if ($coupon['type'] === 'percent') {
            $discount = $subtotal * ((float) $coupon['amount'] / 100);
        } else {
            $discount = (float) $coupon['amount'];
        }
    } elseif ($coupon_code !== '') {
        return new WP_Error('coupon_invalid', __( 'That coupon code is not valid.', 'yatoon-menu-online-ordering' ));
    }

    $subtotal = yatoon_money_round($subtotal);
    $discount = yatoon_money_round(min(max(0, $discount), $subtotal));
    $service_fee  = yatoon_money_round(max(0, (float) yatoon_setting('service_fee', 0)));
    $delivery_fee = 0;
    if ($fulfillment === 'delivery') {
        $delivery_fee = yatoon_money_round(max(0, is_array($delivery_zone) ? (float) $delivery_zone['fee'] : (float) yatoon_setting('delivery_fee', 0)));
    }
    // service_total keeps both fees for stored orders and payments; 'delivery' and 'fees' are the display split.
    $service   = yatoon_money_round($service_fee + $delivery_fee);
    $tax       = yatoon_calculate_tax($items, $subtotal, $discount, $delivery_fee, $service_fee);
    $inclusive = yatoon_prices_include_tax();
    $tip = yatoon_money_round(max(0, (float) $tip));
    $total = yatoon_money_round(max(0, $subtotal - $discount + $service + ($inclusive ? 0 : $tax) + $tip));

    $totals = [
        'subtotal' => round($subtotal, 2),
        'discount' => round($discount, 2),
        'tax'      => round($tax, 2),
        'tip'      => round($tip, 2),
        'service'  => round($service, 2),
        'delivery' => round($delivery_fee, 2),
        'fees'     => round($service_fee, 2),
        'tax_inclusive' => $inclusive ? 1 : 0,
        'total'    => round($total, 2),
    ];
    // Extensions may lower the amount due (for example a gift card); a WP_Error stops checkout.
    $totals = apply_filters('yatoon_order_totals', $totals, $items, (int) $exclude_order_id);
    if (!is_wp_error($totals)) { $totals['gift_card'] = round((float) ($totals['gift_card'] ?? 0), 2); }
    return $totals;
}

function yatoon_estimated_prep_minutes($items = []) { return yatoon_service_prep_minutes($items); }


function yatoon_normalize_pickup_slot($slot, $items = []) { return yatoon_service_normalize_slot($slot, $items); }


function yatoon_ordering_accepting_orders($existing_order_id = 0) { return (bool) yatoon_setting('ordering_enabled', 0) && !yatoon_service_paused() && !is_wp_error(yatoon_ordering_receiver_error($existing_order_id)); }


function yatoon_ordering_closed_message() {
    $closed_message = yatoon_closed_message_for_today();
    if ($closed_message !== '') {
        return $closed_message;
    }

    return yatoon_setting('ordering_pause_message', __( 'Online ordering is temporarily paused. Please try again later.', 'yatoon-menu-online-ordering' ));
}

function yatoon_order_slot_has_capacity($slot, $exclude_order_id = 0) { return yatoon_service_has_capacity($slot, $exclude_order_id); }


function yatoon_clear_order_slot_capacity_cache($slot) {
    wp_cache_delete('yatoon_slot_count_' . md5((string) $slot), 'yatoon_menu');
}

function yatoon_fulfillment_label($type) {
    $map = [
        'pickup'   => __( 'Pickup', 'yatoon-menu-online-ordering' ),
        'delivery' => __( 'Delivery', 'yatoon-menu-online-ordering' ),
        'dinein'   => __( 'Dine-in', 'yatoon-menu-online-ordering' ),
    ];

    return $map[$type] ?? __( 'Pickup', 'yatoon-menu-online-ordering' );
}

function yatoon_item_is_available_now($item) {
    if (yatoon_menu_category_is_hidden($item->category??'')) { return false; }
    if((int)(get_option('yatoon_menu_temporary_soldout',[])[$item->id]??0)>time()){return false;}
    $availability = is_array($item->availability) ? $item->availability : [];
    $start        = sanitize_text_field($availability['start'] ?? '');
    $end          = sanitize_text_field($availability['end'] ?? '');

    if (!$start || !$end) {
        return true;
    }

    $now = current_time('H:i');
    return $start===$end||($start<$end?($now>=$start&&$now<$end):($now>=$start||$now<$end));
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

        if (!$menu) { yatoon_restore_stock_for_order($reserved); return new WP_Error('missing_item',__( 'An ordered menu item was removed. Restaurant review is required.', 'yatoon-menu-online-ordering' )); }
        if ($menu->stock_qty < 0) { continue; }

        // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared -- Stock update targets a fixed plugin table derived from $wpdb->prefix.
        $updated = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom stock table update.
            $wpdb->prepare(
                'UPDATE `' . $table . '` SET stock_qty = stock_qty - %d WHERE id = %d AND stock_qty >= %d',
                $qty,
                $item_id,
                $qty
            )
        ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Table name is derived from $wpdb->prefix.
        // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared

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

        // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared -- Stock update targets a fixed plugin table derived from $wpdb->prefix.
        $restored = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom stock table update.
            $wpdb->prepare(
                'UPDATE `' . $table . '` SET stock_qty = stock_qty + %d WHERE id = %d AND stock_qty >= 0',
                $qty,
                $item_id
            )
        ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Table name is derived from $wpdb->prefix.
        // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared
        if ($restored === false) { return new WP_Error('stock_restore', __( 'Could not restore stock. The order has been kept.', 'yatoon-menu-online-ordering' )); }
    }
    return true;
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
    return $types;
}

// OTP / SMS verification handlers are Pro-only and live in the Pro version.
// In the free build, yatoon_validate_otp_token() is a stub that always passes
// because yatoon_setting('sms_enabled') is forced to 0 in includes/db.php.
function yatoon_validate_otp_token($phone,$token) { return true; }





function yatoon_ajax_update_order_status() {
    check_ajax_referer('yatoon_admin_nonce','nonce');
    $result=yatoon_workflow_transition(absint($_POST['order_id']??0),sanitize_key(wp_unslash($_POST['status']??'')),sanitize_key(wp_unslash($_POST['from']??'')),!empty($_POST['undo']));
    if(is_wp_error($result)){wp_send_json_error($result->get_error_message());}wp_send_json_success($result);
}

function yatoon_ajax_delete_order() {
    check_ajax_referer('yatoon_admin_nonce', 'nonce');
    $result = yatoon_delete_cancelled_order(absint($_POST['order_id'] ?? 0));
    if (is_wp_error($result)) { wp_send_json_error($result->get_error_message()); }
    wp_send_json_success($result);
}

function yatoon_ajax_toggle_featured() {
    $id = isset($_POST['item_id']) ? (int) $_POST['item_id'] : 0;
    check_ajax_referer('yatoon_menu_toggle_featured_' . $id, 'nonce');

    if (!current_user_can('manage_options') && !current_user_can('yatoon_manage_menu')) {
        wp_send_json_error(__( 'Unauthorized', 'yatoon-menu-online-ordering' ));
    }

    $item = yatoon_get_menu_item($id);
    if (!$item) {
        wp_send_json_error(__( 'Item not found.', 'yatoon-menu-online-ordering' ));
    }

    global $wpdb;
    $next = empty($item->featured) ? 1 : 0;
    $wpdb->update($wpdb->prefix . 'yatoon_menu_items', ['featured' => $next], ['id' => $id]); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    wp_send_json_success(['featured' => (bool) $next]);
}

function yatoon_ajax_kitchen_orders() {
    check_ajax_referer('yatoon_admin_nonce', 'nonce');

    if (!yatoon_menu_can_manage_kitchen()) {
        wp_send_json_error(__( 'Unauthorized', 'yatoon-menu-online-ordering' ));
    }

    global $wpdb;
    $table  = esc_sql($wpdb->prefix . 'yatoon_menu_orders');
    // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared -- Kitchen display query targets a fixed plugin table derived from $wpdb->prefix.
    $workflow=!empty($_GET['workflow']);$after_id=$workflow?absint($_GET['after_id']??0):0;
    // Historical tickets have a separate staff review panel. Scan past them BEFORE live-board pagination.
    $orders = array(); $scan_id = $after_id; $page_size = $workflow ? 200 : 50;
    do {
        $batch = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}yatoon_menu_orders WHERE status IN ('new','preparing','ready') AND id>%d ORDER BY id ASC LIMIT %d", $scan_id, 201));
        if ($batch === null || $batch === false) { wp_send_json_error(__('Kitchen availability could not be checked. Please try again.', 'yatoon-menu-online-ordering')); return; }
        foreach ($batch as $candidate) {
            if ((int) $candidate->id <= $scan_id) { wp_send_json_error(__('Kitchen availability could not be checked. Please try again.', 'yatoon-menu-online-ordering')); return; }
            $scan_id = (int) $candidate->id;
            if (yatoon_kitchen_enabled() && yatoon_kitchen_is_historical($candidate)) { continue; }
            $orders[] = $candidate;
            if (count($orders) > $page_size) { break; }
        }
    } while (count($orders) <= $page_size && count($batch) === 201);
    $next_id=$workflow&&count($orders)>200?(int)$orders[199]->id:0;
    $orders=array_slice($orders,0,$page_size); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Custom order table for kitchen display; table name is derived from $wpdb->prefix.
    // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared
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
            'estimated_ready_at' => $prepared->order_meta['estimated_ready_at']??'',
            'pickup_display'  => yatoon_order_pickup_display($prepared, 'staff'),
            'kitchen_review' => yatoon_kitchen_enabled() && yatoon_kitchen_needs_review($prepared),
            'payment_method'=>$prepared->payment_method,'payment_status'=>$prepared->payment_status,
            'fulfillment_type'=> $prepared->fulfillment_type,
            'fulfillment_label'=> yatoon_fulfillment_label($prepared->fulfillment_type),
            'due_ts'          => yatoon_kitchen_order_due_ts($prepared),
            'is_asap'         => stripos((string) $prepared->pickup_slot, 'ASAP') === 0,
            'delivery_address'=> $prepared->order_meta['delivery_address'] ?? '',
            'delivery_zone'   => $prepared->order_meta['delivery_zone'] ?? '',
            'delivery_eta'    => $prepared->order_meta['delivery_eta'] ?? '',
            'table_label'     => yatoon_format_table_label($prepared->order_meta['table_label'] ?? ''),
            'created_ts'      => (int) strtotime($prepared->created_at . ' UTC'),
            'accepted_at'     => (int) ($prepared->order_meta['accepted_at'] ?? 0),
            'print_url'       => wp_nonce_url(admin_url('admin-post.php?action=yatoon_print_order_ticket&order_id=' . absint($prepared->id)), 'yatoon_print_order_ticket_' . absint($prepared->id)),
            'items'           => $prepared->items,
            'created_at'      => $prepared->created_at,
        ];
    }

    wp_send_json_success($workflow?['orders'=>$data,'next_id'=>$next_id,'server_time'=>time(),'can_undo'=>yatoon_menu_can_manage_orders(),'late_after'=>max(1,(int)yatoon_setting('kitchen_late_minutes',15)),'unaccepted_after'=>max(1,(int)yatoon_setting('kitchen_unaccepted_minutes',3)),'practice'=>get_transient('yatoon_menu_practice')?:null]:$data);
}

function yatoon_ajax_order_status() {
    check_ajax_referer('yatoon_order_status_nonce', 'nonce');

    if (!yatoon_order_status_rate_limit_ok()) {
        wp_send_json_error(__( 'Too many order status attempts. Please wait a minute and try again.', 'yatoon-menu-online-ordering' ));
    }

    $number = strtoupper(sanitize_text_field(wp_unslash($_GET['order_number'] ?? '')));
    $contact = sanitize_text_field(wp_unslash($_GET['order_contact'] ?? ''));
    $key = sanitize_text_field(wp_unslash($_GET['order_key'] ?? ''));
    if ($number === '') {
        wp_send_json_error(__( 'Missing order number.', 'yatoon-menu-online-ordering' ));
    }

    $order = yatoon_get_order_by_number($number);
    $not_found = __( 'We could not find an order matching those details. Please check the order number and the email or phone used.', 'yatoon-menu-online-ordering' );
    if (!$order) {
        wp_send_json_error($not_found);
    }
    if (in_array($order->status,['awaiting_payment','payment_expired','payment_attention'],true)) { wp_send_json_error(__( 'This order needs payment review before it can enter the kitchen.', 'yatoon-menu-online-ordering' )); }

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
        'estimated_ready_at'=>$order->order_meta['estimated_ready_at']??'',
        'pickup_display'=>yatoon_format_datetime($order->pickup_slot, array('locale' => yatoon_order_display_locale($order))),
        'estimated_ready_display'=>yatoon_format_datetime($order->order_meta['estimated_ready_at']??'', array('locale' => yatoon_order_display_locale($order))),
        'accepted'=>!empty($order->order_meta['accepted_at'])||in_array($order->status,['preparing','ready','done'],true),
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
        wp_send_json_error(__( 'Too many requests.', 'yatoon-menu-online-ordering' ));
    }
    nocache_headers();
    wp_send_json_success([
        'nonce'            => wp_create_nonce('yatoon_order_nonce'),
        'orderStatusNonce' => wp_create_nonce('yatoon_order_status_nonce'),
        'adminNonce'=>yatoon_workflow_allowed()?wp_create_nonce('yatoon_admin_nonce'):'',
        'restNonce'=>yatoon_workflow_allowed()?wp_create_nonce('wp_rest'):'',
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

function yatoon_ajax_auth_login() {
    check_ajax_referer('yatoon_order_nonce', 'nonce');
    if (!yatoon_setting('customer_accounts_enabled', 1)) {
        wp_send_json_error(__( 'Customer accounts are disabled.', 'yatoon-menu-online-ordering' ));
    }

    $email    = sanitize_email(wp_unslash($_POST['email'] ?? ''));
    $password = (string) wp_unslash($_POST['password'] ?? ''); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Passwords must not be sanitized before authentication.
    $user     = get_user_by('email', $email);

    if (!yatoon_rate_limit_ok('login_' . yatoon_get_request_ip() . '_' . md5(strtolower($email)), 8, 15 * MINUTE_IN_SECONDS)) {
        wp_send_json_error(__( 'Too many sign-in attempts. Please wait a few minutes and try again.', 'yatoon-menu-online-ordering' ));
    }

    if (!$user) {
        wp_send_json_error(__( 'Incorrect email or password.', 'yatoon-menu-online-ordering' ));
    }
    if (user_can($user, 'manage_options') && apply_filters('yatoon_block_admin_password_login', true, $user)) {
        // Only someone who already knows the password is told why; a wrong password stays generic so admin emails cannot be probed.
        wp_send_json_error(wp_check_password($password, $user->user_pass, $user->ID)
            ? __( 'Administrator accounts cannot sign in here. Please sign in at wp-admin, then return to this page.', 'yatoon-menu-online-ordering' )
            : __( 'Incorrect email or password.', 'yatoon-menu-online-ordering' ));
    }

    if (function_exists('yatoon_account_is_pending_user') && yatoon_account_is_pending_user($user) && wp_check_password($password, $user->user_pass, $user->ID)) {
        yatoon_account_resume_verification($user);
    }

    $signed_in = wp_signon([
        'user_login'    => $user->user_login,
        'user_password' => $password,
        'remember'      => true,
    ], is_ssl());

    if (is_wp_error($signed_in)) {
        wp_send_json_error(__( 'Incorrect email or password.', 'yatoon-menu-online-ordering' ));
    }

    wp_send_json_success(yatoon_auth_payload($signed_in->ID));
}

function yatoon_ajax_auth_google() {
    check_ajax_referer('yatoon_order_nonce', 'nonce');
    if (!yatoon_setting('customer_accounts_enabled', 1)) {
        wp_send_json_error(__( 'Customer accounts are disabled.', 'yatoon-menu-online-ordering' ));
    }

    $client_id = trim((string) yatoon_setting('google_login_client_id', ''));
    if ($client_id === '') {
        wp_send_json_error(__( 'Google sign-in is not configured yet.', 'yatoon-menu-online-ordering' ));
    }

    $credential = sanitize_text_field(wp_unslash($_POST['credential'] ?? ''));
    if ($credential === '') {
        wp_send_json_error(__( 'Google sign-in did not return a credential.', 'yatoon-menu-online-ordering' ));
    }

    if (!yatoon_rate_limit_ok('google_login_' . yatoon_get_request_ip(), 12, 15 * MINUTE_IN_SECONDS)) {
        wp_send_json_error(__( 'Too many Google sign-in attempts. Please wait a few minutes and try again.', 'yatoon-menu-online-ordering' ));
    }

    $response = wp_remote_get(
        add_query_arg(['id_token' => $credential], 'https://oauth2.googleapis.com/tokeninfo'),
        ['timeout' => 8]
    );
    if (is_wp_error($response)) {
        wp_send_json_error(__( 'Could not verify Google sign-in right now.', 'yatoon-menu-online-ordering' ));
    }

    $body = json_decode(wp_remote_retrieve_body($response), true);
    if (!is_array($body) || wp_remote_retrieve_response_code($response) !== 200) {
        wp_send_json_error(__( 'Google sign-in could not be verified.', 'yatoon-menu-online-ordering' ));
    }
    if (($body['aud'] ?? '') !== $client_id) {
        wp_send_json_error(__( 'Google sign-in is configured for a different client ID.', 'yatoon-menu-online-ordering' ));
    }
    if (!in_array($body['iss'] ?? '', ['accounts.google.com', 'https://accounts.google.com'], true) || (int) ($body['exp'] ?? 0) <= time()) {
        wp_send_json_error(__( 'Google sign-in could not be verified.', 'yatoon-menu-online-ordering' ));
    }
    if (($body['email_verified'] ?? '') !== 'true' && ($body['email_verified'] ?? false) !== true) {
        wp_send_json_error(__( 'Google account email is not verified.', 'yatoon-menu-online-ordering' ));
    }

    $email = sanitize_email($body['email'] ?? '');
    if (!$email) {
        wp_send_json_error(__( 'Google did not provide an email address.', 'yatoon-menu-online-ordering' ));
    }

    yatoon_social_finish($email, [
        'name'       => sanitize_text_field($body['name'] ?? $email),
        'first_name' => sanitize_text_field($body['given_name'] ?? ''),
        'last_name'  => sanitize_text_field($body['family_name'] ?? ''),
        'provider'   => 'google',
        'sub'        => sanitize_text_field($body['sub'] ?? ''),
        'email_authoritative' => substr(strtolower($email), -10) === '@gmail.com' || !empty($body['hd']),
    ]);
}

function yatoon_ajax_auth_facebook() {
    check_ajax_referer('yatoon_order_nonce', 'nonce');
    if (!yatoon_setting('customer_accounts_enabled', 1)) {
        wp_send_json_error(__( 'Customer accounts are disabled.', 'yatoon-menu-online-ordering' ));
    }

    $app_id     = trim((string) yatoon_setting('facebook_login_app_id', ''));
    $app_secret = trim((string) yatoon_setting('facebook_login_app_secret', ''));
    if ($app_id === '' || $app_secret === '') {
        wp_send_json_error(__( 'Facebook Login is not configured yet.', 'yatoon-menu-online-ordering' ));
    }

    $access_token = sanitize_text_field(wp_unslash($_POST['access_token'] ?? ''));
    if ($access_token === '') {
        wp_send_json_error(__( 'Facebook did not return an access token.', 'yatoon-menu-online-ordering' ));
    }

    if (!yatoon_rate_limit_ok('facebook_login_' . yatoon_get_request_ip(), 12, 15 * MINUTE_IN_SECONDS)) {
        wp_send_json_error(__( 'Too many Facebook sign-in attempts. Please wait a few minutes and try again.', 'yatoon-menu-online-ordering' ));
    }

    $debug = wp_remote_get(add_query_arg([
        'input_token'  => $access_token,
        'access_token' => $app_id . '|' . $app_secret,
    ], 'https://graph.facebook.com/debug_token'), ['timeout' => 8]);
    if (is_wp_error($debug)) {
        wp_send_json_error(__( 'Could not verify Facebook sign-in right now.', 'yatoon-menu-online-ordering' ));
    }
    $debug_body = json_decode(wp_remote_retrieve_body($debug), true);
    $debug_data = is_array($debug_body) ? ($debug_body['data'] ?? []) : [];
    if (wp_remote_retrieve_response_code($debug) !== 200 || empty($debug_data['is_valid']) || (string) ($debug_data['app_id'] ?? '') !== (string) $app_id) {
        wp_send_json_error(__( 'Facebook sign-in could not be verified.', 'yatoon-menu-online-ordering' ));
    }

    $profile = wp_remote_get(add_query_arg([
        'fields'       => 'id,name,email,first_name,last_name',
        'access_token' => $access_token,
    ], 'https://graph.facebook.com/me'), ['timeout' => 8]);
    if (is_wp_error($profile)) {
        wp_send_json_error(__( 'Could not load your Facebook profile.', 'yatoon-menu-online-ordering' ));
    }
    $profile_body = json_decode(wp_remote_retrieve_body($profile), true);
    if (!is_array($profile_body) || wp_remote_retrieve_response_code($profile) !== 200) {
        wp_send_json_error(__( 'Facebook profile could not be loaded.', 'yatoon-menu-online-ordering' ));
    }
    $email = sanitize_email($profile_body['email'] ?? '');
    if (!$email) {
        wp_send_json_error(__( 'Facebook did not provide an email address. Please use email sign-in.', 'yatoon-menu-online-ordering' ));
    }

    yatoon_social_finish($email, [
        'name'       => sanitize_text_field($profile_body['name'] ?? $email),
        'first_name' => sanitize_text_field($profile_body['first_name'] ?? ''),
        'last_name'  => sanitize_text_field($profile_body['last_name'] ?? ''),
        'provider'   => 'facebook',
        'sub'        => sanitize_text_field($profile_body['id'] ?? ''),
    ]);
}

function yatoon_ajax_auth_apple() {
    check_ajax_referer('yatoon_order_nonce', 'nonce');
    if (!yatoon_setting('customer_accounts_enabled', 1)) {
        wp_send_json_error(__( 'Customer accounts are disabled.', 'yatoon-menu-online-ordering' ));
    }

    $client_id = trim((string) yatoon_setting('apple_login_client_id', ''));
    if ($client_id === '') {
        wp_send_json_error(__( 'Apple Sign In is not configured yet.', 'yatoon-menu-online-ordering' ));
    }

    $id_token = sanitize_text_field(wp_unslash($_POST['id_token'] ?? ''));
    $full_name = sanitize_text_field(wp_unslash($_POST['name'] ?? ''));
    if ($id_token === '') {
        wp_send_json_error(__( 'Apple did not return an identity token.', 'yatoon-menu-online-ordering' ));
    }

    if (!yatoon_rate_limit_ok('apple_login_' . yatoon_get_request_ip(), 12, 15 * MINUTE_IN_SECONDS)) {
        wp_send_json_error(__( 'Too many Apple sign-in attempts. Please wait a few minutes and try again.', 'yatoon-menu-online-ordering' ));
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
                // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Single user lookup on login; no list is scanned.
                'meta_key'   => 'yatoon_apple_sub',
                // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Single user lookup on login; no list is scanned.
                'meta_value' => $sub,
                'number'     => 1,
                'fields'     => 'all',
            ]);
            if (!empty($users)) {
                yatoon_social_finish_existing_user((int) $users[0]->ID);
            }
        }
        wp_send_json_error(__( 'Apple did not provide an email address. Please use email sign-in.', 'yatoon-menu-online-ordering' ));
    }

    yatoon_social_finish($email, [
        'name'       => $full_name ?: $email,
        'provider'   => 'apple',
        'sub'        => $sub,
    ]);
}

function yatoon_auth_login_or_create_social_user($email, $args = []) {
    if (($args['provider'] ?? '') !== 'google') {
        return yatoon_save_social_user($email, $args);
    }

    // Recheck identity and account ownership while serializing Google account bindings.
    $lock = yatoon_acquire_lock('google_account_links');
    if (is_wp_error($lock)) {
        return $lock;
    }
    try {
        $user_id = yatoon_social_precheck($email, $args);
        if (is_wp_error($user_id)) {
            return $user_id;
        }
        if (!$user_id) {
            return yatoon_save_social_user($email, $args);
        }
        if (!get_user_meta($user_id, 'yatoon_google_sub', true) &&
            !update_user_meta($user_id, 'yatoon_google_sub', $args['sub'])) {
            return new WP_Error('social_link_save', __( 'Could not link your Google account. Please try again.', 'yatoon-menu-online-ordering' ));
        }
        return $user_id;
    } finally {
        yatoon_release_lock($lock);
    }
}

function yatoon_save_social_user($email, $args) {
    $email = sanitize_email($email);
    if (!$email) {
        return new WP_Error('missing_email', __( 'The sign-in provider did not provide an email address.', 'yatoon-menu-online-ordering' ));
    }

    $provider = sanitize_key($args['provider'] ?? 'social');
    $sub      = sanitize_text_field($args['sub'] ?? '');
    $user     = get_user_by('email', $email);
    if ($provider !== 'google' && $user && yatoon_account_is_pending_user($user)) {
        // A sign-up that was never confirmed; the provider has verified this email, so the stale record is replaced.
        yatoon_account_discard_pending_user($user);
        $user = false;
    }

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
        if (!yatoon_social_may_link($user,$provider,$sub)) { return new WP_Error('social_link_required',__( 'Sign in with email first to link this social account. Use the password reset link if needed.', 'yatoon-menu-online-ordering' )); }
    }

    if ($provider && $sub && !get_user_meta($user_id, 'yatoon_' . $provider . '_sub', true)) {
        $saved = update_user_meta($user_id, 'yatoon_' . $provider . '_sub', $sub);
        if ($provider === 'google' && !$saved) {
            return new WP_Error('social_link_save', __( 'Could not link your Google account. Please try again.', 'yatoon-menu-online-ordering' ));
        }
    }

    return $user_id;
}

function yatoon_verify_apple_identity_token($jwt, $client_id) {
    $parts = explode('.', (string) $jwt);
    if (count($parts) !== 3) {
        return new WP_Error('apple_bad_token', __( 'Apple identity token is invalid.', 'yatoon-menu-online-ordering' ));
    }

    $header = json_decode(yatoon_base64url_decode($parts[0]), true);
    $claims = json_decode(yatoon_base64url_decode($parts[1]), true);
    if (!is_array($header) || !is_array($claims) || empty($header['kid'])) {
        return new WP_Error('apple_bad_token', __( 'Apple identity token is invalid.', 'yatoon-menu-online-ordering' ));
    }
    if (($header['alg'] ?? '') !== 'RS256' || !in_array($claims['email_verified'] ?? false,[true,'true'],true)) { return new WP_Error('apple_unverified',__( 'Apple email could not be verified.', 'yatoon-menu-online-ordering' )); }
    if (($claims['iss'] ?? '') !== 'https://appleid.apple.com' || ($claims['aud'] ?? '') !== $client_id || (int) ($claims['exp'] ?? 0) < time()) {
        return new WP_Error('apple_bad_token', __( 'Apple identity token could not be verified.', 'yatoon-menu-online-ordering' ));
    }

    $keys_response = wp_remote_get('https://appleid.apple.com/auth/keys', ['timeout' => 8]);
    if (is_wp_error($keys_response)) {
        return new WP_Error('apple_keys_unavailable', __( 'Could not verify Apple Sign In right now.', 'yatoon-menu-online-ordering' ));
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
        return new WP_Error('apple_key_missing', __( 'Apple verification key was not found.', 'yatoon-menu-online-ordering' ));
    }

    $public_key = yatoon_jwk_to_pem($matched['n'], $matched['e']);
    if (!$public_key) {
        return new WP_Error('apple_key_invalid', __( 'Apple verification key is invalid.', 'yatoon-menu-online-ordering' ));
    }
    $signed = $parts[0] . '.' . $parts[1];
    $signature = yatoon_base64url_decode($parts[2]);
    $verified = openssl_verify($signed, $signature, $public_key, OPENSSL_ALGO_SHA256);
    if ($verified !== 1) {
        return new WP_Error('apple_signature_invalid', __( 'Apple identity token signature is invalid.', 'yatoon-menu-online-ordering' ));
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
        wp_send_json_error(__( 'Customer accounts are disabled.', 'yatoon-menu-online-ordering' ));
    }

    if (!is_user_logged_in()) {
        wp_send_json_error(__( 'Please sign in first.', 'yatoon-menu-online-ordering' ));
    }

    wp_send_json_success(yatoon_auth_payload(get_current_user_id()));
}

function yatoon_ajax_toggle_favorite() {
    check_ajax_referer('yatoon_order_nonce', 'nonce');
    if (!yatoon_setting('customer_accounts_enabled', 1)) {
        wp_send_json_error(__( 'Customer accounts are disabled.', 'yatoon-menu-online-ordering' ));
    }

    if (!is_user_logged_in()) {
        wp_send_json_error(__( 'Please sign in to save favorites.', 'yatoon-menu-online-ordering' ));
    }

    $item_id = isset($_POST['item_id']) ? (int) $_POST['item_id'] : 0;
    if (!$item_id || !yatoon_get_menu_item($item_id)) {
        wp_send_json_error(__( 'Item not found.', 'yatoon-menu-online-ordering' ));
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
            'pickup_display'  => yatoon_format_datetime($order->pickup_slot, array('locale' => yatoon_order_display_locale($order))),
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
        wp_send_json_error(__( 'Customer accounts are disabled.', 'yatoon-menu-online-ordering' ));
    }
    $user_id = get_current_user_id();
    if (!$user_id) { wp_send_json_error(__( 'Please sign in.', 'yatoon-menu-online-ordering' )); }

    $label   = sanitize_text_field(wp_unslash($_POST['label'] ?? ''));
    $address = sanitize_textarea_field(wp_unslash($_POST['address'] ?? ''));
    if (!$address) { wp_send_json_error(__( 'Address is required.', 'yatoon-menu-online-ordering' )); }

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
        wp_send_json_error(__( 'Customer accounts are disabled.', 'yatoon-menu-online-ordering' ));
    }
    $user_id = get_current_user_id();
    if (!$user_id) { wp_send_json_error(__( 'Please sign in.', 'yatoon-menu-online-ordering' )); }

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
    if (!$user_id) { wp_send_json_error(__( 'Please sign in.', 'yatoon-menu-online-ordering' )); }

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
        return new WP_Error('yatoon_email_unverified',__( 'Please verify your email using the password setup or password reset link before signing in.', 'yatoon-menu-online-ordering' ));
    }
    return $user;
}
add_action('after_password_reset', 'yatoon_customer_email_verified', 10, 2);
function yatoon_customer_email_verified($user, $password) {
    if ('sms' === get_user_meta($user->ID,'yatoon_pending_verify',true)) { return; } // Phone confirmation still outstanding.
    delete_user_meta($user->ID,'yatoon_email_unverified');
    update_user_meta($user->ID,'yatoon_email_proven',1); // Only the mailbox owner can use a reset link.
    delete_user_meta($user->ID,'yatoon_pending_verify');
    delete_user_meta($user->ID,'yatoon_pending_since');
}
