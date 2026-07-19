<?php
defined('ABSPATH') || exit;

add_action('wp_ajax_yatoon_stripe_intent', 'yatoon_ajax_stripe_intent');
add_action('wp_ajax_nopriv_yatoon_stripe_intent', 'yatoon_ajax_stripe_intent');
add_action('wp_ajax_yatoon_store_pending_payment', 'yatoon_ajax_store_pending_payment');
add_action('wp_ajax_nopriv_yatoon_store_pending_payment', 'yatoon_ajax_store_pending_payment');
add_action('wp_ajax_yatoon_stripe_confirm', 'yatoon_ajax_stripe_confirm');
add_action('wp_ajax_nopriv_yatoon_stripe_confirm', 'yatoon_ajax_stripe_confirm');
add_action('rest_api_init', 'yatoon_register_stripe_webhook_route');

function yatoon_get_stripe_secret_key() {
    if (!yatoon_menu_pro_feature_enabled('stripe_enabled', 0)) {
        return '';
    }

    return yatoon_setting('stripe_test_mode', 1)
        ? yatoon_setting('stripe_test_secret', '')
        : yatoon_setting('stripe_secret_key', '');
}

function yatoon_get_stripe_publishable_key() {
    if (!yatoon_menu_pro_feature_enabled('stripe_enabled', 0)) {
        return '';
    }

    return yatoon_setting('stripe_test_mode', 1)
        ? yatoon_setting('stripe_test_pub', '')
        : yatoon_setting('stripe_pub_key', '');
}

function yatoon_get_pending_payment_transient_key($intent_id) {
    return 'yatoon_pending_payment_' . md5((string) $intent_id);
}

function yatoon_is_stripe_payment_intent_id($intent_id) {
    return is_string($intent_id) && (bool) preg_match('/^pi_[A-Za-z0-9_]+$/', $intent_id);
}

function yatoon_collect_checkout_request_payload($require_name = true) {
    $payload = yatoon_collect_order_payload($require_name);
    if (is_wp_error($payload)) {
        return $payload;
    }

    return [
        'customer_name'    => $payload['customer_name'],
        'customer_phone'   => $payload['customer_phone'],
        'customer_email'   => $payload['customer_email'],
        'notes'            => $payload['notes'],
        'pickup_time'      => $payload['pickup_slot'],
        'fulfillment_type' => $payload['fulfillment_type'],
        'payment_method'   => $payload['payment_method'],
        'coupon_code'      => $payload['coupon_code'],
        'meta'             => $payload['meta'],
        'items'            => $payload['items'],
        'items_text'       => yatoon_render_items_text($payload['items']),
        'totals'           => $payload['totals'],
        'total'            => $payload['totals']['total'],
        'amount_cents'     => (int) round(((float) $payload['totals']['total']) * 100),
    ];
}

function yatoon_store_pending_payment_payload($intent_id, $payload, $method = 'card') {
    $stored_payload = [
        'customer_name'    => $payload['customer_name'],
        'customer_phone'   => $payload['customer_phone'],
        'customer_email'   => $payload['customer_email'],
        'notes'            => $payload['notes'],
        'pickup_time'      => $payload['pickup_time'],
        'fulfillment_type' => $payload['fulfillment_type'] ?? 'pickup',
        'payment_method'   => $payload['payment_method'] ?? 'card',
        'coupon_code'      => $payload['coupon_code'] ?? '',
        'meta'             => $payload['meta'] ?? [],
        'items'            => $payload['items'],
        'items_text'       => $payload['items_text'],
        'totals'           => $payload['totals'] ?? [],
        'total'            => $payload['total'],
        'amount_cents'     => $payload['amount_cents'],
        'method'           => sanitize_key($method),
        'created_at'       => time(),
    ];

    set_transient(yatoon_get_pending_payment_transient_key($intent_id), $stored_payload, DAY_IN_SECONDS);
    update_option(yatoon_get_pending_payment_transient_key($intent_id), $stored_payload, false);
}

function yatoon_get_pending_payment_payload($intent_id) {
    $payload = get_transient(yatoon_get_pending_payment_transient_key($intent_id));
    if (is_array($payload)) {
        return $payload;
    }

    $payload = get_option(yatoon_get_pending_payment_transient_key($intent_id), null);
    return is_array($payload) ? $payload : null;
}

function yatoon_delete_pending_payment_payload($intent_id) {
    delete_transient(yatoon_get_pending_payment_transient_key($intent_id));
    delete_option(yatoon_get_pending_payment_transient_key($intent_id));
}

function yatoon_fetch_stripe_payment_intent($payment_intent_id) {
    if (!yatoon_is_stripe_payment_intent_id($payment_intent_id)) {
        return new WP_Error('stripe_invalid_intent', 'Invalid payment intent.');
    }

    $secret_key = yatoon_get_stripe_secret_key();
    if (!$secret_key) {
        return new WP_Error('stripe_not_configured', 'Stripe is not configured.');
    }

    $response = wp_remote_get(
        'https://api.stripe.com/v1/payment_intents/' . rawurlencode($payment_intent_id),
        [
            'headers' => ['Authorization' => 'Bearer ' . $secret_key],
            'timeout' => 20,
        ]
    );

    if (is_wp_error($response)) {
        return $response;
    }

    $body = json_decode(wp_remote_retrieve_body($response), true);
    if (isset($body['error'])) {
        return new WP_Error('stripe_error', $body['error']['message'] ?? 'Stripe error.');
    }

    return is_array($body) ? $body : new WP_Error('stripe_invalid', 'Invalid Stripe response.');
}

function yatoon_finalize_paid_order($payment_intent_id, $fallback_payload = null) {
    if (!yatoon_is_stripe_payment_intent_id($payment_intent_id)) {
        return new WP_Error('stripe_invalid_intent', 'Invalid payment intent.');
    }

    $existing = yatoon_get_order_by_payment_intent($payment_intent_id);
    if ($existing) {
        return [
            'order_number' => $existing->order_number,
            'total'        => number_format((float) $existing->total, 2),
            'pickup_time'  => '',
            'email'        => (bool) ($existing->customer_email && yatoon_setting('email_enabled', 1)),
            'existing'     => true,
        ];
    }

    $intent = yatoon_fetch_stripe_payment_intent($payment_intent_id);
    if (is_wp_error($intent)) {
        return $intent;
    }

    if (($intent['status'] ?? '') !== 'succeeded') {
        return new WP_Error('payment_incomplete', 'Payment not completed. Status: ' . ($intent['status'] ?? 'unknown'));
    }

    $payload = yatoon_get_pending_payment_payload($payment_intent_id);
    if (!$payload && is_array($fallback_payload)) {
        $payload = $fallback_payload;
    }
    if (!$payload) {
        return new WP_Error('missing_order_payload', 'Payment succeeded, but the pending order data was not found.');
    }

    return yatoon_finalize_verified_paid_order(
        $payment_intent_id,
        $payload,
        (int) ($intent['amount_received'] ?? $intent['amount'] ?? 0),
        sanitize_key($payload['method'] ?? 'card'),
        'Stripe'
    );

    $items = $payload['items'] ?? [];
    $totals = isset($payload['totals']) && is_array($payload['totals'])
        ? $payload['totals']
        : yatoon_calculate_totals($items, $payload['coupon_code'] ?? '', 0, $payload['fulfillment_type'] ?? 'pickup');
    if (is_wp_error($totals)) {
        // The cart we stored is no longer valid — clean up so a stuck retry
        // doesn't keep using the broken payload.
        yatoon_delete_pending_payment_payload($payment_intent_id);
        return $totals;
    }

    $expected_cents = (int) round(((float) $totals['total']) * 100);
    $actual_cents   = (int) ($intent['amount_received'] ?? $intent['amount'] ?? 0);
    if ($expected_cents !== $actual_cents) {
        // The amount Stripe captured does not match what we expected. Clear the
        // pending payload so the webhook stops re-trying with stale data; the
        // mismatch needs manual review (e.g. via the Stripe dashboard).
        yatoon_delete_pending_payment_payload($payment_intent_id);
        return new WP_Error('amount_mismatch', 'The paid amount does not match the order total.');
    }

    global $wpdb;
    $order_number     = yatoon_generate_unique_order_number();
    $tracking_token   = yatoon_generate_tracking_token();
    $current_customer = get_current_user_id();
    $method           = sanitize_key($payload['method'] ?? 'card');
    $fulfillment_type = sanitize_key($payload['fulfillment_type'] ?? 'pickup');
    $fulfillment      = yatoon_fulfillment_label($fulfillment_type);
    $restaurant_name  = yatoon_setting('restaurant_name', 'Yatoon');
    $location         = yatoon_setting('location_name', $restaurant_name);
    $meta             = is_array($payload['meta'] ?? null) ? $payload['meta'] : [];
    $notes            = sprintf(
        '[%s: %s] [Paid via %s: %s] %s',
        $fulfillment,
        $payload['pickup_time'] ?: 'ASAP',
        strtoupper($method),
        $payment_intent_id,
        $payload['notes'] ?? ''
    );

    $stock_result = yatoon_reserve_stock_for_order($items);
    if (is_wp_error($stock_result)) {
        return $stock_result;
    }

    $wpdb->insert(
        $wpdb->prefix . 'yatoon_orders',
        [
            'order_number'      => $order_number,
            'customer_name'     => sanitize_text_field($payload['customer_name'] ?? ''),
            'customer_phone'    => sanitize_text_field($payload['customer_phone'] ?? ''),
            'customer_email'    => sanitize_email($payload['customer_email'] ?? ''),
            'items_json'        => wp_json_encode($items),
            'subtotal'          => (float) $totals['subtotal'],
            'discount_total'    => (float) $totals['discount'],
            'tax_total'         => (float) $totals['tax'],
            'tip_total'         => (float) $totals['tip'],
            'service_total'     => (float) $totals['service'],
            'total'             => (float) $totals['total'],
            'notes'             => trim($notes),
            'fulfillment_type'  => $fulfillment_type,
            'pickup_slot'       => sanitize_text_field($payload['pickup_time'] ?? 'ASAP'),
            'status'            => 'new',
            'customer_id'       => $current_customer ?: null,
            'payment_method'    => $method,
            'payment_status'    => 'paid',
            'payment_intent_id' => $payment_intent_id,
            'coupon_code'       => sanitize_text_field($payload['coupon_code'] ?? ''),
            'tracking_token'    => $tracking_token,
            'location_name'     => $location,
            'order_meta'        => wp_json_encode($meta),
        ]
    );

    if (!$wpdb->insert_id) {
        yatoon_restore_stock_for_order($items);
        return new WP_Error('order_insert_failed', 'Payment succeeded, but the order could not be created.');
    }
    $email           = sanitize_email($payload['customer_email'] ?? '');
    $pickup_time     = sanitize_text_field($payload['pickup_time'] ?? 'ASAP');
    $items_text      = yatoon_render_items_text($items);
    if (function_exists('yatoon_clear_order_slot_capacity_cache')) {
        yatoon_clear_order_slot_capacity_cache($pickup_time);
    }
    if (function_exists('yatoon_after_order_created')) {
        yatoon_after_order_created((int) $wpdb->insert_id, (float) $totals['total'], $current_customer ?: 0);
    }

    if (yatoon_setting('email_enabled', 1) && $email) {
        yatoon_send_confirmation_email($email, $payload['customer_name'], $order_number, $items_text, $totals, $restaurant_name, $fulfillment, $pickup_time);
    }

    $rest_email = yatoon_setting('restaurant_email', '');
    if ($rest_email) {
        wp_mail(
            $rest_email,
            sprintf('Paid Order #%s - %s', $order_number, $payload['customer_name']),
            sprintf(
                "PAID order!\n\nOrder: #%s\nCustomer: %s\nPhone: %s\nFulfillment: %s\nRequested Time: %s\n\nItems:\n%s\n\nSubtotal: $%0.2f\nDiscount: $%0.2f\nTax: $%0.2f\nTip: $%0.2f\nFees: $%0.2f\nTotal: $%0.2f\n\nStripe: %s\nMethod: %s\n\nManage: %s",
                $order_number,
                $payload['customer_name'],
                $payload['customer_phone'] ?: '(not provided)',
                $fulfillment,
                $pickup_time,
                $items_text,
                (float) $totals['subtotal'],
                (float) $totals['discount'],
                (float) $totals['tax'],
                (float) $totals['tip'],
                (float) $totals['service'],
                (float) $totals['total'],
                $payment_intent_id,
                strtoupper($method),
                admin_url('admin.php?page=yatoon-menu-orders')
            )
        );
    }

    yatoon_delete_pending_payment_payload($payment_intent_id);

    return [
        'order_number' => $order_number,
        'total'        => number_format((float) $totals['total'], 2),
        'pickup_time'  => $pickup_time,
        'fulfillment'  => $fulfillment,
        'email'        => (bool) ($email && yatoon_setting('email_enabled', 1)),
        'status_url'   => function_exists('yatoon_order_tracking_url') ? yatoon_order_tracking_url($order_number, $tracking_token) : '',
        'tracking_key' => $tracking_token,
        'existing'     => false,
    ];
}

function yatoon_ajax_stripe_intent() {
    check_ajax_referer('yatoon_order_nonce', 'nonce');
    yatoon_menu_require_premium_feature('Stripe payments');
    if (!yatoon_security_rate_limit('stripe_intent', 20, 10 * MINUTE_IN_SECONDS)) {
        wp_send_json_error('Too many payment attempts. Please wait a few minutes and try again.');
    }

    $payload = yatoon_collect_checkout_request_payload(false);
    if (is_wp_error($payload)) {
        wp_send_json_error($payload->get_error_message());
    }

    $secret_key = yatoon_get_stripe_secret_key();
    if (!$secret_key) {
        wp_send_json_error('Stripe is not configured.');
    }

    if ($payload['amount_cents'] < 50) {
        wp_send_json_error('Order total is below Stripe\'s minimum charge amount.');
    }

    $response = wp_remote_post(
        'https://api.stripe.com/v1/payment_intents',
        [
            'headers' => [
                'Authorization' => 'Bearer ' . $secret_key,
                'Content-Type'  => 'application/x-www-form-urlencoded',
            ],
            'body' => http_build_query(
                [
                    'amount'   => $payload['amount_cents'],
                    'currency' => strtolower((string) yatoon_setting('currency_code', 'USD')),
                    'automatic_payment_methods[enabled]' => 'true',
                    'metadata[yatoon_source]' => 'yatoon_menu',
                ]
            ),
            'timeout' => 20,
        ]
    );

    if (is_wp_error($response)) {
        wp_send_json_error('Payment service error: ' . $response->get_error_message());
    }

    $body = json_decode(wp_remote_retrieve_body($response), true);
    if (isset($body['error'])) {
        wp_send_json_error($body['error']['message'] ?? 'Stripe error.');
    }

    yatoon_store_pending_payment_payload($body['id'], $payload, 'card');

    wp_send_json_success(
        [
            'client_secret'  => $body['client_secret'],
            'payment_intent' => $body['id'],
            'amount'         => number_format((float) $payload['total'], 2),
        ]
    );
}

function yatoon_ajax_store_pending_payment() {
    check_ajax_referer('yatoon_order_nonce', 'nonce');
    yatoon_menu_require_premium_feature('Stripe payments');
    if (!yatoon_security_rate_limit('stripe_pending', 40, 10 * MINUTE_IN_SECONDS)) {
        wp_send_json_error('Too many payment updates. Please wait a few minutes and try again.');
    }

    $payment_intent_id = sanitize_text_field(wp_unslash($_POST['payment_intent_id'] ?? ''));
    if (!yatoon_is_stripe_payment_intent_id($payment_intent_id)) {
        wp_send_json_error('Missing payment intent.');
    }

    $payload = yatoon_collect_checkout_request_payload();
    if (is_wp_error($payload)) {
        wp_send_json_error($payload->get_error_message());
    }

    $method = sanitize_key(wp_unslash($_POST['payment_method'] ?? 'card'));
    yatoon_store_pending_payment_payload($payment_intent_id, $payload, $method);

    wp_send_json_success(['stored' => true]);
}

function yatoon_ajax_stripe_confirm() {
    check_ajax_referer('yatoon_order_nonce', 'nonce');
    yatoon_menu_require_premium_feature('Stripe payments');
    if (!yatoon_security_rate_limit('stripe_confirm', 30, 10 * MINUTE_IN_SECONDS)) {
        wp_send_json_error('Too many payment confirmation attempts. Please wait a few minutes and try again.');
    }

    $payment_intent_id = sanitize_text_field(wp_unslash($_POST['payment_intent_id'] ?? ''));
    if (!yatoon_is_stripe_payment_intent_id($payment_intent_id)) {
        wp_send_json_error('Missing payment intent.');
    }

    $fallback_payload = null;
    if (!yatoon_get_pending_payment_payload($payment_intent_id)) {
        $fallback_payload = yatoon_collect_checkout_request_payload();
        if (is_wp_error($fallback_payload)) {
            wp_send_json_error($fallback_payload->get_error_message());
        }
        $fallback_payload['method'] = sanitize_key(wp_unslash($_POST['payment_method'] ?? 'card'));
    }

    $result = yatoon_finalize_paid_order($payment_intent_id, $fallback_payload);
    if (is_wp_error($result)) {
        wp_send_json_error($result->get_error_message());
    }

    wp_send_json_success($result);
}

function yatoon_register_stripe_webhook_route() {
    register_rest_route(
        'yatoon/v1',
        '/stripe/webhook',
        [
            'methods'             => 'POST',
            'callback'            => 'yatoon_handle_stripe_webhook',
            'permission_callback' => '__return_true',
        ]
    );
}

function yatoon_handle_stripe_webhook(WP_REST_Request $request) {
    if (!yatoon_menu_is_pro()) {
        return new WP_REST_Response(['received' => false], 403);
    }

    $secret = yatoon_setting('stripe_webhook_secret', '');
    if (!$secret) {
        return new WP_REST_Response(['received' => false, 'message' => 'Webhook secret not configured.'], 400);
    }

    $payload   = $request->get_body();
    $signature = $request->get_header('stripe-signature');

    if (!yatoon_verify_stripe_webhook_signature($payload, $signature, $secret)) {
        return new WP_REST_Response(['received' => false, 'message' => 'Invalid signature.'], 400);
    }

    $event = json_decode($payload, true);
    if (!is_array($event) || empty($event['type'])) {
        return new WP_REST_Response(['received' => false, 'message' => 'Invalid payload.'], 400);
    }

    if ($event['type'] === 'payment_intent.succeeded') {
        $intent_id = $event['data']['object']['id'] ?? '';
        if ($intent_id) {
            $result = yatoon_finalize_paid_order($intent_id);
            if (is_wp_error($result) && $result->get_error_code() !== 'missing_order_payload') {
                return new WP_REST_Response(['received' => false, 'message' => $result->get_error_message()], 400);
            }
        }
    }

    return new WP_REST_Response(['received' => true], 200);
}

function yatoon_verify_stripe_webhook_signature($payload, $signature, $secret) {
    if (!$payload || !$signature || !$secret) {
        return false;
    }

    $parts = [];
    foreach (explode(',', $signature) as $pair) {
        $chunks = explode('=', trim($pair), 2);
        if (count($chunks) === 2) {
            $parts[$chunks[0]][] = $chunks[1];
        }
    }

    $timestamp = isset($parts['t'][0]) ? (int) $parts['t'][0] : 0;
    $signatures = $parts['v1'] ?? [];
    if (!$timestamp || empty($signatures)) {
        return false;
    }

    if (abs(time() - $timestamp) > 300) {
        return false;
    }

    $expected = hash_hmac('sha256', $timestamp . '.' . $payload, $secret);
    foreach ($signatures as $candidate) {
        if (hash_equals($expected, $candidate)) {
            return true;
        }
    }

    return false;
}
