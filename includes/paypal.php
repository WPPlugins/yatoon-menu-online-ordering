<?php
defined('ABSPATH') || exit;

/* ═══════════════════════════════════════════════════════════════════
   PAYPAL CHECKOUT INTEGRATION
   Uses PayPal Orders API v2 + JS SDK (no redirect).
   Flow: create order → approve in popup → capture → finalize.
   ═══════════════════════════════════════════════════════════════════ */

add_action('wp_ajax_yatoon_paypal_create_order',        'yatoon_ajax_paypal_create_order');
add_action('wp_ajax_nopriv_yatoon_paypal_create_order', 'yatoon_ajax_paypal_create_order');
add_action('wp_ajax_yatoon_paypal_capture_order',        'yatoon_ajax_paypal_capture_order');
add_action('wp_ajax_nopriv_yatoon_paypal_capture_order', 'yatoon_ajax_paypal_capture_order');
add_action('rest_api_init', 'yatoon_register_paypal_webhook_route');

// ── Config helpers ─────────────────────────────────────────────────

function yatoon_paypal_enabled() {
    return yatoon_menu_pro_feature_enabled('paypal_enabled', 0);
}

function yatoon_paypal_sandbox() {
    return (bool) yatoon_setting('paypal_test_mode', 1);
}

function yatoon_paypal_base_url() {
    return yatoon_paypal_sandbox()
        ? 'https://api-m.sandbox.paypal.com'
        : 'https://api-m.paypal.com';
}

function yatoon_paypal_client_id() {
    return yatoon_paypal_sandbox()
        ? yatoon_setting('paypal_sandbox_client_id', '')
        : yatoon_setting('paypal_client_id', '');
}

function yatoon_paypal_secret() {
    return yatoon_paypal_sandbox()
        ? yatoon_setting('paypal_sandbox_secret', '')
        : yatoon_setting('paypal_client_secret', '');
}

function yatoon_paypal_webhook_id() {
    return yatoon_paypal_sandbox()
        ? yatoon_setting('paypal_sandbox_webhook_id', '')
        : yatoon_setting('paypal_webhook_id', '');
}

// ── OAuth access token (cached 50 min) ────────────────────────────

function yatoon_paypal_get_access_token() {
    $cache_key = 'yatoon_paypal_token_' . (yatoon_paypal_sandbox() ? 'sb' : 'live');
    $cached    = get_transient($cache_key);
    if ($cached) {
        return $cached;
    }

    $client_id = yatoon_paypal_client_id();
    $secret    = yatoon_paypal_secret();
    if (!$client_id || !$secret) {
        return new WP_Error('paypal_not_configured', 'PayPal credentials are not configured.');
    }

    $response = wp_remote_post(
        yatoon_paypal_base_url() . '/v1/oauth2/token',
        [
            'headers' => [
                'Authorization' => 'Basic ' . base64_encode($client_id . ':' . $secret),
                'Content-Type'  => 'application/x-www-form-urlencoded',
            ],
            'body'    => 'grant_type=client_credentials',
            'timeout' => 20,
        ]
    );

    if (is_wp_error($response)) {
        return $response;
    }

    $body = json_decode(wp_remote_retrieve_body($response), true);
    if (empty($body['access_token'])) {
        return new WP_Error('paypal_auth_failed', $body['error_description'] ?? 'PayPal authentication failed.');
    }

    $token = $body['access_token'];
    set_transient($cache_key, $token, 50 * MINUTE_IN_SECONDS);

    return $token;
}

// ── Step 1: Create PayPal order ───────────────────────────────────

function yatoon_ajax_paypal_create_order() {
    check_ajax_referer('yatoon_order_nonce', 'nonce');
    yatoon_menu_require_premium_feature('PayPal payments');
    if (!yatoon_security_rate_limit('paypal_create', 20, 10 * MINUTE_IN_SECONDS)) {
        wp_send_json_error('Too many PayPal attempts. Please wait a few minutes and try again.');
    }

    if (!yatoon_paypal_enabled()) {
        wp_send_json_error('PayPal is not enabled.');
    }

    $payload = yatoon_collect_checkout_request_payload(false);
    if (is_wp_error($payload)) {
        wp_send_json_error($payload->get_error_message());
    }

    if ((float) $payload['total'] < 0.01) {
        wp_send_json_error('Order total is too low for PayPal.');
    }

    $token = yatoon_paypal_get_access_token();
    if (is_wp_error($token)) {
        wp_send_json_error($token->get_error_message());
    }

    $response = wp_remote_post(
        yatoon_paypal_base_url() . '/v2/checkout/orders',
        [
            'headers' => [
                'Authorization'     => 'Bearer ' . $token,
                'Content-Type'      => 'application/json',
                'PayPal-Request-Id' => 'yatoon-' . uniqid('', true),
                'Prefer'            => 'return=representation',
            ],
            'body'    => wp_json_encode([
                'intent'         => 'CAPTURE',
                'purchase_units' => [
                    [
                        'reference_id' => 'yatoon_order',
                        'description'  => substr($payload['items_text'] ?? 'Restaurant order', 0, 127),
                        'amount'       => [
                            'currency_code' => 'USD',
                            'value'         => number_format((float) $payload['total'], 2, '.', ''),
                            'breakdown'     => [
                                'item_total'        => ['currency_code' => 'USD', 'value' => number_format((float) $payload['totals']['subtotal'], 2, '.', '')],
                                'discount'          => ['currency_code' => 'USD', 'value' => number_format((float) $payload['totals']['discount'], 2, '.', '')],
                                'tax_total'         => ['currency_code' => 'USD', 'value' => number_format((float) $payload['totals']['tax'], 2, '.', '')],
                                'handling'          => ['currency_code' => 'USD', 'value' => number_format((float) ($payload['totals']['service'] ?? 0) + (float) ($payload['totals']['tip'] ?? 0), 2, '.', '')],
                            ],
                        ],
                        'items' => array_map(static function ($item) {
                            return [
                                'name'        => substr(sanitize_text_field($item['name'] ?? 'Item'), 0, 127),
                                'unit_amount' => ['currency_code' => 'USD', 'value' => number_format((float) ($item['unit_price'] ?? 0), 2, '.', '')],
                                'quantity'    => (string) max(1, (int) ($item['qty'] ?? 1)),
                            ];
                        }, $payload['items']),
                    ],
                ],
                'payment_source' => [
                    'paypal' => [
                        'experience_context' => [
                            'payment_method_preference' => 'IMMEDIATE_PAYMENT_REQUIRED',
                            'brand_name'                => yatoon_setting('restaurant_name', 'Restaurant'),
                            'locale'                    => 'en-US',
                            'user_action'               => 'PAY_NOW',
                        ],
                    ],
                ],
            ]),
            'timeout' => 20,
        ]
    );

    if (is_wp_error($response)) {
        wp_send_json_error('PayPal connection error: ' . $response->get_error_message());
    }

    $body = json_decode(wp_remote_retrieve_body($response), true);
    if (empty($body['id'])) {
        $msg = $body['details'][0]['description'] ?? ($body['message'] ?? 'PayPal order creation failed.');
        wp_send_json_error($msg);
    }

    // Store pending payload keyed by PayPal order ID
    set_transient('yatoon_paypal_' . md5($body['id']), [
        'customer_name'    => $payload['customer_name'],
        'customer_phone'   => $payload['customer_phone'],
        'customer_email'   => $payload['customer_email'],
        'notes'            => $payload['notes'],
        'pickup_time'      => $payload['pickup_time'],
        'fulfillment_type' => $payload['fulfillment_type'],
        'coupon_code'      => $payload['coupon_code'],
        'meta'             => $payload['meta'],
        'items'            => $payload['items'],
        'items_text'       => $payload['items_text'],
        'totals'           => $payload['totals'],
        'total'            => $payload['total'],
        'method'           => 'paypal',
        'created_at'       => time(),
    ], DAY_IN_SECONDS);

    wp_send_json_success([
        'paypal_order_id' => $body['id'],
        'amount'          => number_format((float) $payload['total'], 2),
    ]);
}

// ── Step 2: Capture (after buyer approves) ────────────────────────

function yatoon_ajax_paypal_capture_order() {
    check_ajax_referer('yatoon_order_nonce', 'nonce');
    yatoon_menu_require_premium_feature('PayPal payments');
    if (!yatoon_security_rate_limit('paypal_capture', 30, 10 * MINUTE_IN_SECONDS)) {
        wp_send_json_error('Too many PayPal confirmation attempts. Please wait a few minutes and try again.');
    }

    $paypal_order_id = sanitize_text_field(wp_unslash($_POST['paypal_order_id'] ?? ''));
    if (!preg_match('/^[A-Z0-9]{10,25}$/', $paypal_order_id)) {
        wp_send_json_error('Invalid PayPal order ID.');
    }

    $token = yatoon_paypal_get_access_token();
    if (is_wp_error($token)) {
        wp_send_json_error($token->get_error_message());
    }

    $response = wp_remote_post(
        yatoon_paypal_base_url() . '/v2/checkout/orders/' . rawurlencode($paypal_order_id) . '/capture',
        [
            'headers' => [
                'Authorization' => 'Bearer ' . $token,
                'Content-Type'  => 'application/json',
                'Prefer'        => 'return=representation',
            ],
            'body'    => '{}',
            'timeout' => 25,
        ]
    );

    if (is_wp_error($response)) {
        wp_send_json_error('PayPal capture failed: ' . $response->get_error_message());
    }

    $body = json_decode(wp_remote_retrieve_body($response), true);
    if (($body['status'] ?? '') !== 'COMPLETED') {
        $msg = $body['details'][0]['description'] ?? ($body['message'] ?? 'Payment not completed.');
        wp_send_json_error($msg);
    }

    $result = yatoon_finalize_paypal_order($paypal_order_id, $body);
    if (is_wp_error($result)) {
        wp_send_json_error($result->get_error_message());
    }

    wp_send_json_success($result);
}

// ── Finalize: insert order into DB ───────────────────────────────

function yatoon_finalize_paypal_order($paypal_order_id, $capture_body) {
    global $wpdb;

    // Idempotency: return existing order if already created
    $existing_meta = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->prepare(
            'SELECT * FROM `' . esc_sql($wpdb->prefix . 'yatoon_orders') . '` WHERE order_meta LIKE %s LIMIT 1',
            '%' . $wpdb->esc_like($paypal_order_id) . '%'
        )
    );
    if ($existing_meta) {
        $o = yatoon_prepare_order($existing_meta);
        return [
            'order_number' => $o->order_number,
            'total'        => number_format((float) $o->total, 2),
            'pickup_time'  => $o->pickup_slot ?? '',
            'email'        => (bool) ($o->customer_email && yatoon_setting('email_enabled', 1)),
            'existing'     => true,
        ];
    }

    $payload = get_transient('yatoon_paypal_' . md5($paypal_order_id));
    if (!is_array($payload)) {
        return new WP_Error('missing_payload', 'Payment was captured but the pending order data was not found. Please contact us with your PayPal transaction ID: ' . esc_html($paypal_order_id));
    }

    $items   = $payload['items'] ?? [];
    $totals  = $payload['totals'];
    $method  = 'paypal';

    // Verify captured amount
    $capture_unit   = $capture_body['purchase_units'][0]['payments']['captures'][0] ?? [];
    $captured_cents = (int) round((float) ($capture_unit['amount']['value'] ?? 0) * 100);
    $expected_cents = (int) round((float) $totals['total'] * 100);

    if ($captured_cents !== $expected_cents) {
        delete_transient('yatoon_paypal_' . md5($paypal_order_id));
        return new WP_Error('amount_mismatch', 'Captured amount does not match order total.');
    }

    $stock_result = yatoon_reserve_stock_for_order($items);
    if (is_wp_error($stock_result)) {
        return $stock_result;
    }

    $order_number    = yatoon_generate_unique_order_number();
    $tracking_token  = yatoon_generate_tracking_token();
    $fulfillment     = yatoon_fulfillment_label($payload['fulfillment_type'] ?? 'pickup');
    $restaurant_name = yatoon_setting('restaurant_name', 'Yatoon');
    $pickup_time     = sanitize_text_field($payload['pickup_time'] ?? 'ASAP');
    $items_text      = yatoon_render_items_text($items);
    $notes           = sprintf('[%s: %s] [Paid via PayPal: %s] %s', $fulfillment, $pickup_time, $paypal_order_id, $payload['notes'] ?? '');
    $order_meta      = is_array($payload['meta'] ?? null) ? $payload['meta'] : [];
    $order_meta['paypal_order_id'] = $paypal_order_id;
    $order_meta['capture_id']      = $capture_unit['id'] ?? '';

    $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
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
            'fulfillment_type'  => sanitize_key($payload['fulfillment_type'] ?? 'pickup'),
            'pickup_slot'       => $pickup_time,
            'status'            => 'new',
            'customer_id'       => get_current_user_id() ?: null,
            'payment_method'    => $method,
            'payment_status'    => 'paid',
            'payment_intent_id' => '',
            'coupon_code'       => sanitize_text_field($payload['coupon_code'] ?? ''),
            'tracking_token'    => $tracking_token,
            'location_name'     => yatoon_setting('location_name', $restaurant_name),
            'order_meta'        => wp_json_encode($order_meta),
        ]
    );

    if (!$wpdb->insert_id) {
        yatoon_restore_stock_for_order($items);
        return new WP_Error('insert_failed', 'Payment captured but order could not be saved. Contact us with PayPal ID: ' . $paypal_order_id);
    }
    if (function_exists('yatoon_clear_order_slot_capacity_cache')) {
        yatoon_clear_order_slot_capacity_cache($pickup_time);
    }
    if (function_exists('yatoon_after_order_created')) {
        yatoon_after_order_created((int) $wpdb->insert_id, (float) $totals['total'], get_current_user_id() ?: 0);
    }

    $email = sanitize_email($payload['customer_email'] ?? '');
    if (yatoon_setting('email_enabled', 1) && $email) {
        yatoon_send_confirmation_email($email, $payload['customer_name'], $order_number, $items_text, $totals, $restaurant_name, $fulfillment, $pickup_time);
    }

    $rest_email = yatoon_setting('restaurant_email', '');
    if ($rest_email) {
        wp_mail(
            $rest_email,
            sprintf('Paid Order #%s - %s (PayPal)', $order_number, $payload['customer_name']),
            sprintf(
                "PAID order via PayPal!\n\nOrder: #%s\nCustomer: %s\nPhone: %s\nFulfillment: %s\nTime: %s\n\nItems:\n%s\n\nSubtotal: $%0.2f\nDiscount: $%0.2f\nTax: $%0.2f\nTip: $%0.2f\nFees: $%0.2f\nTotal: $%0.2f\n\nPayPal Order: %s\nManage: %s",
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
                $paypal_order_id,
                admin_url('admin.php?page=yatoon-menu-orders')
            )
        );
    }

    delete_transient('yatoon_paypal_' . md5($paypal_order_id));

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

// ── Webhook (IPN alternative — optional) ─────────────────────────

function yatoon_register_paypal_webhook_route() {
    register_rest_route(
        'yatoon/v1',
        '/paypal/webhook',
        [
            'methods'             => 'POST',
            'callback'            => 'yatoon_handle_paypal_webhook',
            'permission_callback' => '__return_true',
        ]
    );
}

/**
 * Verify a PayPal webhook using PayPal's verify-webhook-signature API.
 * Required so a third party can't POST a forged CHECKOUT.ORDER.APPROVED
 * event straight to this public REST route to trigger unauthorized capture
 * attempts. Merchants must paste the Webhook ID from their PayPal app
 * dashboard into the Yatoon PayPal settings for this check to run; if it's
 * not configured we refuse to act on the webhook rather than trusting it.
 */
function yatoon_verify_paypal_webhook_signature(WP_REST_Request $request) {
    $webhook_id = yatoon_paypal_webhook_id();
    if (!$webhook_id) {
        return false;
    }

    $token = yatoon_paypal_get_access_token();
    if (is_wp_error($token)) {
        return false;
    }

    $headers = $request->get_headers();
    $get_header = static function ($name) use ($headers) {
        $name = strtolower($name);
        return isset($headers[$name][0]) ? $headers[$name][0] : '';
    };

    $verification_payload = [
        'transmission_id'   => $get_header('paypal-transmission-id'),
        'transmission_time' => $get_header('paypal-transmission-time'),
        'cert_url'          => $get_header('paypal-cert-url'),
        'auth_algo'         => $get_header('paypal-auth-algo'),
        'transmission_sig'  => $get_header('paypal-transmission-sig'),
        'webhook_id'        => $webhook_id,
        'webhook_event'     => json_decode($request->get_body(), true),
    ];

    if (!$verification_payload['transmission_id'] || !$verification_payload['transmission_sig']) {
        return false;
    }

    $response = wp_remote_post(
        yatoon_paypal_base_url() . '/v1/notifications/verify-webhook-signature',
        [
            'headers' => ['Authorization' => 'Bearer ' . $token, 'Content-Type' => 'application/json'],
            'body'    => wp_json_encode($verification_payload),
            'timeout' => 20,
        ]
    );

    if (is_wp_error($response)) {
        return false;
    }

    $result = json_decode(wp_remote_retrieve_body($response), true);
    return isset($result['verification_status']) && $result['verification_status'] === 'SUCCESS';
}

function yatoon_handle_paypal_webhook(WP_REST_Request $request) {
    if (!yatoon_menu_is_pro() || !yatoon_paypal_enabled()) {
        return new WP_REST_Response(['received' => false], 403);
    }

    if (!yatoon_verify_paypal_webhook_signature($request)) {
        return new WP_REST_Response(['received' => false, 'message' => 'Unverified webhook.'], 400);
    }

    $body  = json_decode($request->get_body(), true);
    $event = $body['event_type'] ?? '';

    if ($event === 'CHECKOUT.ORDER.APPROVED') {
        // Front-end capture is the primary path; webhook is a safety net for dropped connections.
        $paypal_order_id = $body['resource']['id'] ?? '';
        if ($paypal_order_id && preg_match('/^[A-Z0-9]{10,25}$/', $paypal_order_id)) {
            $token    = yatoon_paypal_get_access_token();
            if (!is_wp_error($token)) {
                $cap = wp_remote_post(
                    yatoon_paypal_base_url() . '/v2/checkout/orders/' . rawurlencode($paypal_order_id) . '/capture',
                    [
                        'headers' => ['Authorization' => 'Bearer ' . $token, 'Content-Type' => 'application/json', 'Prefer' => 'return=representation'],
                        'body'    => '{}',
                        'timeout' => 25,
                    ]
                );
                if (!is_wp_error($cap)) {
                    $cap_body = json_decode(wp_remote_retrieve_body($cap), true);
                    if (($cap_body['status'] ?? '') === 'COMPLETED') {
                        yatoon_finalize_paypal_order($paypal_order_id, $cap_body);
                    }
                }
            }
        }
    }

    return new WP_REST_Response(['received' => true], 200);
}

// ── Frontend: inject PayPal SDK when enabled ──────────────────────

add_action('wp_head', 'yatoon_paypal_inject_sdk');
function yatoon_paypal_inject_sdk() {
    if (!yatoon_paypal_enabled()) {
        return;
    }

    $client_id = yatoon_paypal_client_id();
    if (!$client_id) {
        return;
    }

    $sdk_url = add_query_arg([
        'client-id'  => $client_id,
        'currency'   => 'USD',
        'components' => 'buttons,funding-eligibility',
    ], 'https://www.paypal.com/sdk/js');

    echo '<script src="' . esc_url($sdk_url) . '" data-sdk-integration-source="yatoon"></script>' . "\n";
    echo '<script>window.yatoonPaypalEnabled=true;</script>' . "\n";
}
