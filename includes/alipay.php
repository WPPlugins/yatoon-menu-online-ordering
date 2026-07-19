<?php
defined('ABSPATH') || exit;

/* ═══════════════════════════════════════════════════════════════════
   ALIPAY & WECHAT PAY INTEGRATION
   Uses Stripe's Alipay / WeChat Pay sources (global Stripe account)
   OR direct integration credentials depending on admin settings.
   ═══════════════════════════════════════════════════════════════════ */

// ── Create Alipay Payment Intent via Stripe ───────────────────────
add_action('wp_ajax_nopriv_yatoon_alipay_intent', 'yatoon_ajax_alipay_intent');
add_action('wp_ajax_yatoon_alipay_intent',        'yatoon_ajax_alipay_intent');
function yatoon_ajax_alipay_intent() {
    check_ajax_referer('yatoon_order_nonce', 'nonce');
    yatoon_menu_require_premium_feature('Alipay');
    if (!yatoon_security_rate_limit('alipay_intent', 20, 10 * MINUTE_IN_SECONDS)) {
        wp_send_json_error('Too many Alipay attempts. Please wait a few minutes and try again.');
    }

    if (!yatoon_menu_pro_feature_enabled('alipay_enabled', 0)) {
        wp_send_json_error('Alipay is not enabled.');
    }

    $payload = yatoon_collect_checkout_request_payload();
    if (is_wp_error($payload)) {
        wp_send_json_error($payload->get_error_message());
    }

    // Stripe requires a minimum charge of $0.50 USD.
    if ((int) $payload['amount_cents'] < 50) {
        wp_send_json_error('Order total is below the minimum amount allowed for card payment.');
    }

    $secret_key = yatoon_get_stripe_secret_key();
    if (!$secret_key) {
        wp_send_json_error('Payment not configured.');
    }

    // Alipay via Stripe requires redirect_url. We verify the nonce on return.
    $return_url = add_query_arg([
        'yatoon_alipay' => 1,
        'nonce'         => wp_create_nonce('yatoon_payment_return'),
    ], get_permalink());

    $response = wp_remote_post('https://api.stripe.com/v1/payment_intents', [
        'headers' => [
            'Authorization' => 'Bearer ' . $secret_key,
            'Content-Type'  => 'application/x-www-form-urlencoded',
        ],
        'body'    => http_build_query([
            'amount'                 => $payload['amount_cents'],
            'currency'               => 'usd',
            'payment_method_types[]' => 'alipay',
            'metadata[source]'       => 'yatoon_menu',
        ]),
        'timeout' => 20,
    ]);

    if (is_wp_error($response)) {
        wp_send_json_error('Payment service unavailable.');
    }

    $body = json_decode(wp_remote_retrieve_body($response), true);
    if (isset($body['error'])) {
        wp_send_json_error($body['error']['message'] ?? 'Alipay error.');
    }

    yatoon_store_pending_payment_payload($body['id'], $payload, 'alipay');

    wp_send_json_success([
        'client_secret'  => $body['client_secret'],
        'payment_intent' => $body['id'],
        'return_url'     => $return_url,
    ]);
}

// ── Create WeChat Pay Payment Intent via Stripe ───────────────────
add_action('wp_ajax_nopriv_yatoon_wechat_intent', 'yatoon_ajax_wechat_intent');
add_action('wp_ajax_yatoon_wechat_intent',        'yatoon_ajax_wechat_intent');
function yatoon_ajax_wechat_intent() {
    check_ajax_referer('yatoon_order_nonce', 'nonce');
    yatoon_menu_require_premium_feature('WeChat Pay');
    if (!yatoon_security_rate_limit('wechat_intent', 20, 10 * MINUTE_IN_SECONDS)) {
        wp_send_json_error('Too many WeChat Pay attempts. Please wait a few minutes and try again.');
    }

    if (!yatoon_menu_pro_feature_enabled('wechat_enabled', 0)) {
        wp_send_json_error('WeChat Pay is not enabled.');
    }

    $payload = yatoon_collect_checkout_request_payload();
    if (is_wp_error($payload)) {
        wp_send_json_error($payload->get_error_message());
    }

    // Stripe requires a minimum charge of $0.50 USD.
    if ((int) $payload['amount_cents'] < 50) {
        wp_send_json_error('Order total is below the minimum amount allowed for card payment.');
    }

    $secret_key = yatoon_get_stripe_secret_key();
    if (!$secret_key) {
        wp_send_json_error('Payment not configured.');
    }

    $response = wp_remote_post('https://api.stripe.com/v1/payment_intents', [
        'headers' => [
            'Authorization' => 'Bearer ' . $secret_key,
            'Content-Type'  => 'application/x-www-form-urlencoded',
        ],
        'body'    => http_build_query([
            'amount'                                     => $payload['amount_cents'],
            'currency'                                   => 'usd',
            'payment_method_types[]'                     => 'wechat_pay',
            'payment_method_options[wechat_pay][client]' => 'web',
            'metadata[source]'                           => 'yatoon_menu',
        ]),
        'timeout' => 20,
    ]);

    if (is_wp_error($response)) {
        wp_send_json_error('Payment service unavailable.');
    }

    $body = json_decode(wp_remote_retrieve_body($response), true);
    if (isset($body['error'])) {
        wp_send_json_error($body['error']['message'] ?? 'WeChat Pay error.');
    }

    // WeChat Pay returns a QR code URL for web
    $qr_url = $body['next_action']['wechat_pay_display_qr_code']['image_url_png'] ?? '';

    yatoon_store_pending_payment_payload($body['id'], $payload, 'wechat');

    wp_send_json_success([
        'client_secret'  => $body['client_secret'],
        'payment_intent' => $body['id'],
        'qr_code'        => $qr_url,
    ]);
}

// ── Poll WeChat Payment Status ────────────────────────────────────
add_action('wp_ajax_nopriv_yatoon_poll_wechat', 'yatoon_ajax_poll_wechat');
add_action('wp_ajax_yatoon_poll_wechat',        'yatoon_ajax_poll_wechat');
function yatoon_ajax_poll_wechat() {
    check_ajax_referer('yatoon_order_nonce', 'nonce');
    yatoon_menu_require_premium_feature('WeChat Pay');
    if (!yatoon_security_rate_limit('wechat_poll', 120, 10 * MINUTE_IN_SECONDS)) {
        wp_send_json_error('Too many payment status checks. Please wait a few minutes and try again.');
    }

    $intent_id = sanitize_text_field(wp_unslash($_POST['payment_intent'] ?? ''));
    if (!yatoon_is_stripe_payment_intent_id($intent_id)) {
        wp_send_json_error('Missing or invalid payment intent.');
    }

    $secret_key = yatoon_get_stripe_secret_key();
    if (!$secret_key) {
        wp_send_json_error('Payment not configured.');
    }

    $response = wp_remote_get('https://api.stripe.com/v1/payment_intents/' . rawurlencode($intent_id), [
        'headers' => ['Authorization' => 'Bearer ' . $secret_key],
        'timeout' => 10,
    ]);
    if (is_wp_error($response)) {
        wp_send_json_error('Poll error.');
    }

    $body = json_decode(wp_remote_retrieve_body($response), true);
    wp_send_json_success(['status' => is_array($body) && isset($body['status']) ? $body['status'] : 'unknown']);
}

// ── Handle Alipay Return URL ──────────────────────────────────────
// When Alipay redirects back, the URL has ?yatoon_alipay=1&pi=xxx&nonce=yyy.
// We verify the nonce + payment status with Stripe, then confirm the order via
// JS (cart state is in sessionStorage). The nonce is generated when we build
// the return_url in yatoon_ajax_alipay_intent().
add_action('init', 'yatoon_handle_alipay_return');
function yatoon_handle_alipay_return() {
    if (!isset($_GET['yatoon_alipay']) || !isset($_GET['pi'])) {
        return;
    }

    // CSRF protection: require the nonce we issued when starting the Alipay flow.
    $nonce = isset($_GET['nonce']) ? sanitize_text_field(wp_unslash($_GET['nonce'])) : '';
    if (!$nonce || !wp_verify_nonce($nonce, 'yatoon_payment_return')) {
        return;
    }

    $payment_intent_id = sanitize_text_field(wp_unslash($_GET['pi']));
    if (!yatoon_is_stripe_payment_intent_id($payment_intent_id)) {
        return;
    }

    // Verify the payment status with Stripe
    $secret_key = yatoon_get_stripe_secret_key();
    if (!$secret_key) {
        return;
    }

    $response = wp_remote_get('https://api.stripe.com/v1/payment_intents/' . rawurlencode($payment_intent_id), [
        'headers' => ['Authorization' => 'Bearer ' . $secret_key],
        'timeout' => 15,
    ]);
    if (is_wp_error($response)) {
        return;
    }

    $intent = json_decode(wp_remote_retrieve_body($response), true);
    if (!is_array($intent)) {
        return;
    }

    // Pass the result to the frontend via a localized JS variable.
    // The frontend JS picks this up on page load and completes the order.
    add_action('wp_footer', function () use ($intent, $payment_intent_id) {
        $status = isset($intent['status']) ? (string) $intent['status'] : 'unknown';
        echo "<script>window.yatoonAlipayReturn = " . wp_json_encode([
            'payment_intent' => $payment_intent_id,
            'status'         => $status,
            'succeeded'      => ($status === 'succeeded'),
        ]) . ";</script>\n";
    });
}
