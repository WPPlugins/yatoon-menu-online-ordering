<?php
defined('ABSPATH') || exit;

add_action('wp_ajax_yatoon_square_payment', 'yatoon_ajax_square_payment');
add_action('wp_ajax_nopriv_yatoon_square_payment', 'yatoon_ajax_square_payment');
add_action('rest_api_init', 'yatoon_register_square_webhook_route');
add_action('init', 'yatoon_square_add_apple_pay_rewrite');
add_filter('query_vars', 'yatoon_square_apple_pay_query_var');
add_action('template_redirect', 'yatoon_square_serve_apple_pay_domain_file');

function yatoon_square_add_apple_pay_rewrite() {
    add_rewrite_rule(
        '^\.well-known/apple-developer-merchantid-domain-association$',
        'index.php?yatoon_square_apple_domain=1',
        'top'
    );
}

function yatoon_square_apple_pay_query_var($vars) {
    $vars[] = 'yatoon_square_apple_domain';
    return $vars;
}

function yatoon_square_serve_apple_pay_domain_file() {
    if ((int) get_query_var('yatoon_square_apple_domain') !== 1) {
        return;
    }

    $cache_key = 'yatoon_square_apple_domain_file';
    $contents  = get_transient($cache_key);
    if (!is_string($contents) || $contents === '') {
        $response = wp_remote_get(
            'https://app.squareup.com/digital-wallets/apple-pay/apple-developer-merchantid-domain-association',
            ['timeout' => 15]
        );
        if (!is_wp_error($response) && wp_remote_retrieve_response_code($response) === 200) {
            $contents = wp_remote_retrieve_body($response);
            set_transient($cache_key, $contents, DAY_IN_SECONDS);
        }
    }

    if (!is_string($contents) || $contents === '') {
        status_header(503);
        exit;
    }
    nocache_headers();
    header('Content-Type: text/plain; charset=utf-8');
    echo $contents; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Square-signed domain association file must be emitted byte-for-byte.
    exit;
}

function yatoon_square_enabled() {
    return yatoon_menu_pro_feature_enabled('square_enabled', 0)
        && yatoon_square_application_id()
        && yatoon_square_location_id()
        && yatoon_square_access_token();
}

function yatoon_square_is_sandbox() {
    return (bool) yatoon_setting('square_test_mode', 1);
}

function yatoon_square_application_id() {
    if (!yatoon_menu_pro_feature_enabled('square_enabled', 0)) {
        return '';
    }
    return yatoon_square_is_sandbox()
        ? yatoon_setting('square_sandbox_application_id', '')
        : yatoon_setting('square_application_id', '');
}

function yatoon_square_location_id() {
    if (!yatoon_menu_pro_feature_enabled('square_enabled', 0)) {
        return '';
    }
    return yatoon_square_is_sandbox()
        ? yatoon_setting('square_sandbox_location_id', '')
        : yatoon_setting('square_location_id', '');
}

function yatoon_square_access_token() {
    if (!yatoon_menu_pro_feature_enabled('square_enabled', 0)) {
        return '';
    }
    return yatoon_square_is_sandbox()
        ? yatoon_setting('square_sandbox_access_token', '')
        : yatoon_setting('square_access_token', '');
}

function yatoon_square_api_base() {
    return yatoon_square_is_sandbox()
        ? 'https://connect.squareupsandbox.com'
        : 'https://connect.squareup.com';
}

function yatoon_square_api_request($path, $body = null, $method = 'POST') {
    $token = yatoon_square_access_token();
    if (!$token) {
        return new WP_Error('square_not_configured', 'Square is not configured.');
    }

    $args = [
        'method'  => $method,
        'timeout' => 25,
        'headers' => [
            'Authorization'  => 'Bearer ' . $token,
            'Content-Type'   => 'application/json',
            'Square-Version' => '2026-07-15',
        ],
    ];
    if ($body !== null) {
        $args['body'] = wp_json_encode($body);
    }

    $response = wp_remote_request(yatoon_square_api_base() . $path, $args);
    if (is_wp_error($response)) {
        return $response;
    }

    $decoded = json_decode(wp_remote_retrieve_body($response), true);
    $status  = wp_remote_retrieve_response_code($response);
    if ($status < 200 || $status >= 300 || !is_array($decoded)) {
        $message = $decoded['errors'][0]['detail'] ?? 'Square could not process this payment.';
        return new WP_Error('square_api_error', sanitize_text_field($message));
    }
    return $decoded;
}

function yatoon_ajax_square_payment() {
    check_ajax_referer('yatoon_order_nonce', 'nonce');
    yatoon_menu_require_premium_feature('Square payments');

    if (!yatoon_security_rate_limit('square_payment', 12, 10 * MINUTE_IN_SECONDS)) {
        wp_send_json_error('Too many payment attempts. Please wait a few minutes and try again.');
    }
    if (!yatoon_square_enabled()) {
        wp_send_json_error('Square is not fully configured.');
    }
    if (!is_ssl() && wp_get_environment_type() !== 'local') {
        wp_send_json_error('Square checkout requires HTTPS.');
    }

    $source_id = sanitize_text_field(wp_unslash($_POST['source_id'] ?? ''));
    if ($source_id === '' || strlen($source_id) > 255) {
        wp_send_json_error('Secure payment token is missing.');
    }

    $payload = yatoon_collect_checkout_request_payload();
    if (is_wp_error($payload)) {
        wp_send_json_error($payload->get_error_message());
    }
    if ($payload['amount_cents'] < 1) {
        wp_send_json_error('Order total is below Square\'s minimum charge amount.');
    }

    $request_key = sanitize_text_field(wp_unslash($_POST['idempotency_key'] ?? ''));
    if (!preg_match('/^[A-Za-z0-9_-]{16,45}$/', $request_key)) {
        $request_key = wp_generate_uuid4();
    }

    $verification_token = sanitize_text_field(wp_unslash($_POST['verification_token'] ?? ''));
    $payment_body = [
        'source_id'       => $source_id,
        'idempotency_key' => $request_key,
        'amount_money'    => [
            'amount'   => (int) $payload['amount_cents'],
            'currency' => strtoupper((string) yatoon_setting('currency_code', 'USD')),
        ],
        'autocomplete'    => true,
        'location_id'     => yatoon_square_location_id(),
        'reference_id'    => $request_key,
        'note'            => sprintf('Yatoon online order - %s', sanitize_text_field($payload['customer_name'])),
        'buyer_email_address' => sanitize_email($payload['customer_email']),
    ];
    if ($verification_token !== '') {
        $payment_body['verification_token'] = $verification_token;
    }

    // Reference-key storage gives the webhook a recovery path if the browser
    // disconnects immediately after Square completes the charge.
    yatoon_store_pending_payment_payload($request_key, $payload, 'square');
    $result = yatoon_square_api_request('/v2/payments', $payment_body);
    if (is_wp_error($result)) {
        wp_send_json_error($result->get_error_message());
    }

    $payment = $result['payment'] ?? [];
    $payment_id = sanitize_text_field($payment['id'] ?? '');
    if ($payment_id === '' || ($payment['status'] ?? '') !== 'COMPLETED') {
        wp_send_json_error('Square payment is not complete. Please try again or contact the restaurant.');
    }

    yatoon_store_pending_payment_payload($payment_id, $payload, 'square');
    $finalized = yatoon_finalize_verified_paid_order(
        $payment_id,
        $payload,
        (int) ($payment['amount_money']['amount'] ?? 0),
        'square',
        'Square'
    );
    yatoon_delete_pending_payment_payload($request_key);

    if (is_wp_error($finalized)) {
        wp_send_json_error($finalized->get_error_message());
    }
    wp_send_json_success($finalized);
}

function yatoon_register_square_webhook_route() {
    register_rest_route('yatoon/v1', '/square/webhook', [
        'methods'             => 'POST',
        'callback'            => 'yatoon_handle_square_webhook',
        'permission_callback' => '__return_true',
    ]);
}

function yatoon_square_webhook_url() {
    return rest_url('yatoon/v1/square/webhook');
}

function yatoon_verify_square_webhook_signature($body, $signature) {
    $key = (string) yatoon_setting('square_webhook_signature_key', '');
    if ($key === '' || $signature === '') {
        return false;
    }
    $expected = base64_encode(hash_hmac('sha256', yatoon_square_webhook_url() . $body, $key, true));
    return hash_equals($expected, trim((string) $signature));
}

function yatoon_handle_square_webhook(WP_REST_Request $request) {
    if (!yatoon_menu_is_pro()) {
        return new WP_REST_Response(['received' => false], 403);
    }
    $body      = $request->get_body();
    $signature = $request->get_header('x-square-hmacsha256-signature');
    if (!yatoon_verify_square_webhook_signature($body, $signature)) {
        return new WP_REST_Response(['received' => false, 'message' => 'Invalid signature.'], 403);
    }

    $event   = json_decode($body, true);
    $payment = $event['data']['object']['payment'] ?? [];
    if (($payment['status'] ?? '') === 'COMPLETED' && !empty($payment['id'])) {
        $payload = yatoon_get_pending_payment_payload($payment['id']);
        if (!$payload && !empty($payment['reference_id'])) {
            $payload = yatoon_get_pending_payment_payload($payment['reference_id']);
        }
        if ($payload) {
            $result = yatoon_finalize_verified_paid_order(
                $payment['id'],
                $payload,
                (int) ($payment['amount_money']['amount'] ?? 0),
                'square',
                'Square'
            );
            if (is_wp_error($result)) {
                return new WP_REST_Response(['received' => false, 'message' => $result->get_error_message()], 400);
            }
        }
    }
    return new WP_REST_Response(['received' => true], 200);
}
