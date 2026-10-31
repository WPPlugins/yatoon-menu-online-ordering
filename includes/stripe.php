<?php
defined('ABSPATH') || exit;
add_action('wp_ajax_yatoon_stripe_intent', 'yatoon_ajax_stripe_intent');
add_action('wp_ajax_nopriv_yatoon_stripe_intent', 'yatoon_ajax_stripe_intent');
add_action('wp_ajax_yatoon_store_pending_payment', 'yatoon_ajax_store_pending_payment');
add_action('wp_ajax_nopriv_yatoon_store_pending_payment', 'yatoon_ajax_store_pending_payment');
add_action('wp_ajax_yatoon_stripe_confirm', 'yatoon_ajax_stripe_confirm');
add_action('wp_ajax_nopriv_yatoon_stripe_confirm', 'yatoon_ajax_stripe_confirm');
add_action('rest_api_init', 'yatoon_register_stripe_webhook_route');

/** Stripe card payments are part of the free plugin; wallets, Alipay and WeChat Pay stay in Pro. */
function yatoon_get_stripe_secret_key() {
    return (int) yatoon_setting('stripe_enabled', 0) ? get_option('yatoon_menu_' . (yatoon_setting('stripe_test_mode', 1) ? 'stripe_test_secret' : 'stripe_secret_key'), '') : '';
}
function yatoon_get_stripe_publishable_key() {
    return (int) yatoon_setting('stripe_enabled', 0) ? yatoon_setting(yatoon_setting('stripe_test_mode', 1) ? 'stripe_test_pub' : 'stripe_pub_key', '') : '';
}
function yatoon_is_stripe_payment_intent_id($id) { return is_string($id) && (bool) preg_match('/^pi_[A-Za-z0-9_]{1,180}$/', $id); }
function yatoon_collect_checkout_request_payload($require_name = true, $context = []) {
    $p = yatoon_collect_order_payload($require_name, $context);
    if (is_wp_error($p)) { return $p; }
    $p['pickup_time'] = $p['pickup_slot'];
    $p['currency'] = yatoon_currency_code();
    $p['customer_id'] = get_current_user_id();
    $p['items_text'] = yatoon_render_items_text($p['items']);
    $p['total'] = $p['totals']['total'];
    $p['amount_cents'] = yatoon_money_minor($p['total'], $p['currency']);
    return $p;
}
function yatoon_stripe_request($path, $body = null, $a = null, $idempotency = '') {
    $secret = $a ? get_option('yatoon_menu_' . ($a->environment === 'test' ? 'stripe_test_secret' : 'stripe_secret_key'), '') : yatoon_get_stripe_secret_key();
    if (!$secret) { return new WP_Error('stripe_not_configured', __( 'Stripe credentials are not configured.', 'yatoon-menu-online-ordering' )); }
    $args = ['method'=>$body === null ? 'GET' : 'POST','timeout'=>25,'headers'=>['Authorization'=>'Bearer '.$secret,'Content-Type'=>'application/x-www-form-urlencoded']];
    if ($idempotency) { $args['headers']['Idempotency-Key'] = $idempotency; }
    if ($body !== null) { $args['body'] = http_build_query($body); }
    $response = wp_remote_request('https://api.stripe.com/v1/' . $path, $args);
    if (is_wp_error($response)) { return $response; }
    $data = json_decode(wp_remote_retrieve_body($response), true); $code = wp_remote_retrieve_response_code($response);
    if ($code < 200 || $code >= 300 || !is_array($data) || isset($data['error'])) { return new WP_Error('stripe_error', sanitize_text_field($data['error']['message'] ?? __( 'Stripe could not complete the request.', 'yatoon-menu-online-ordering' ))); }
    return $data;
}
function yatoon_fetch_stripe_payment_intent($id, $a = null) {
    return yatoon_is_stripe_payment_intent_id($id) ? yatoon_stripe_request('payment_intents/' . rawurlencode($id), null, $a) : new WP_Error('invalid_intent',__( 'Invalid payment intent.', 'yatoon-menu-online-ordering' ));
}
function yatoon_ajax_stripe_intent() {
    check_ajax_referer('yatoon_order_nonce','nonce');
    if (!yatoon_security_rate_limit('stripe_intent',20,10*MINUTE_IN_SECONDS)) { wp_send_json_error(__( 'Too many payment attempts. Please wait.', 'yatoon-menu-online-ordering' )); }
    $request_id = sanitize_text_field(wp_unslash($_POST['checkout_request_id'] ?? ''));
    $p = yatoon_collect_checkout_request_payload(true, yatoon_payment_request_context('stripe', $request_id)); if (is_wp_error($p)) { wp_send_json_error($p->get_error_message()); }
    if ($p['amount_cents'] < 1 || !yatoon_get_stripe_secret_key()) { wp_send_json_error(__( 'Stripe is not configured, or the order total is zero.', 'yatoon-menu-online-ordering' )); }
    $a = yatoon_payment_begin('stripe',$p,yatoon_setting('stripe_test_mode',1) ? 'test' : 'live',sanitize_text_field(wp_unslash($_POST['checkout_request_id'] ?? '')));
    if (is_wp_error($a)) { wp_send_json_error($a->get_error_message()); }
    if ($a->state !== 'pending') { wp_send_json_error(__( 'Checkout is no longer pending. Please reload or check your order status.', 'yatoon-menu-online-ordering' )); }
    if ($a->provider_id) { $intent = yatoon_fetch_stripe_payment_intent($a->provider_id,$a); }
    else {
        $methods = ['card'];
        if (yatoon_setting('alipay_enabled',0)) { $methods[] = 'alipay'; }
        if (yatoon_setting('wechat_enabled',0)) { $methods[] = 'wechat_pay'; }
        $body = ['amount'=>(int)$a->amount_minor,'currency'=>strtolower($a->currency),'payment_method_types'=>$methods,'metadata'=>['yatoon_source'=>'yatoon_menu','yatoon_attempt'=>$a->attempt_key]];
        if (!empty($p['customer_email'])) { $body['receipt_email'] = $p['customer_email']; }
        if (in_array('wechat_pay',$methods,true)) { $body['payment_method_options'] = ['wechat_pay'=>['client'=>'web']]; }
        $intent = yatoon_stripe_request('payment_intents',$body,$a,'yatoon-'.$a->attempt_key);
        if (!is_wp_error($intent) && !empty($intent['id'])) { $bound = yatoon_payment_attach($a,$intent['id']); if (is_wp_error($bound)) { wp_send_json_error($bound->get_error_message()); } }
    }
    if (is_wp_error($intent) || empty($intent['id']) || empty($intent['client_secret'])) { wp_send_json_error(is_wp_error($intent) ? $intent->get_error_message() : __( 'Invalid payment service response.', 'yatoon-menu-online-ordering' )); }
    wp_send_json_success(['client_secret'=>$intent['client_secret'],'payment_intent'=>$intent['id'],'amount'=>$p['total']]);
}
function yatoon_ajax_store_pending_payment() {
    check_ajax_referer('yatoon_order_nonce','nonce');
    if (!yatoon_security_rate_limit('stripe_pending',40,10*MINUTE_IN_SECONDS)) { wp_send_json_error(__( 'Too many payment updates.', 'yatoon-menu-online-ordering' )); }
    $id = sanitize_text_field(wp_unslash($_POST['payment_intent_id'] ?? ''));
    $a = yatoon_payment_by_provider_id('stripe',$id);
    if (!$a) { wp_send_json_error(__( 'Unknown checkout. Please reload the payment form.', 'yatoon-menu-online-ordering' )); }
    $p = yatoon_payment_prepare_existing($a);
    if (is_wp_error($p)) { wp_send_json_error($p->get_error_message()); }
    wp_send_json_success(['stored'=>true]);
}
function yatoon_finalize_paid_order($id) {
    $a = yatoon_payment_by_provider_id('stripe',$id);
    if (!$a) { return new WP_Error('unknown_payment',__( 'No matching restaurant checkout was found.', 'yatoon-menu-online-ordering' )); }
    $intent = yatoon_fetch_stripe_payment_intent($id,$a);
    if (is_wp_error($intent)) { return $intent; }
    if (($intent['status'] ?? '') !== 'succeeded') { return new WP_Error('payment_incomplete',__( 'Payment is not complete yet.', 'yatoon-menu-online-ordering' )); }
    $saved_payload = json_decode($a->payload_json,true);
    if (empty($saved_payload['legacy_review']) && (($intent['metadata']['yatoon_attempt'] ?? '') !== $a->attempt_key || ($intent['metadata']['yatoon_source'] ?? '') !== 'yatoon_menu' || (bool)($intent['livemode'] ?? false) !== ($a->environment === 'live'))) { return new WP_Error('payment_binding',__( 'Payment source or environment does not match the saved checkout.', 'yatoon-menu-online-ordering' )); }
    return yatoon_finalize_verified_paid_order($id,[],(int)($intent['amount_received'] ?? 0),sanitize_key($intent['payment_method_types'][0] ?? 'card'),'Stripe',strtoupper($intent['currency'] ?? ''),$a->attempt_key);
}
function yatoon_ajax_stripe_confirm() {
    check_ajax_referer('yatoon_order_nonce','nonce');
    if (!yatoon_security_rate_limit('stripe_confirm',30,10*MINUTE_IN_SECONDS)) { wp_send_json_error(__( 'Too many payment checks.', 'yatoon-menu-online-ordering' )); }
    $id = sanitize_text_field(wp_unslash($_POST['payment_intent_id'] ?? ''));
    $a = yatoon_payment_by_provider_id('stripe',$id); $owner = yatoon_payment_assert_owner($a);
    if (is_wp_error($owner)) { wp_send_json_error($owner->get_error_message()); }
    $r = yatoon_finalize_paid_order($id); if (is_wp_error($r)) { wp_send_json_error($r->get_error_message()); }
    wp_send_json_success($r);
}
function yatoon_register_stripe_webhook_route() {
    register_rest_route('yatoon/v1','/stripe/webhook',['methods'=>'POST','callback'=>'yatoon_handle_stripe_webhook','permission_callback'=>'__return_true']);
}
function yatoon_handle_stripe_webhook(WP_REST_Request $request) {
    // Existing payments remain recoverable if ordering, a gateway or a license is disabled.
    // Live and test endpoints have different signing secrets; accept either configured secret.
    $verified = false;
    foreach (['yatoon_menu_stripe_webhook_secret', 'yatoon_menu_stripe_test_webhook_secret'] as $secret_option) {
        $secret = (string) get_option($secret_option, '');
        if ($secret !== '' && yatoon_verify_stripe_webhook_signature($request->get_body(),$request->get_header('stripe-signature'),$secret)) { $verified = true; break; }
    }
    if (!$verified) { return new WP_REST_Response(['received'=>false],400); }
    $event = json_decode($request->get_body(),true);
    if (in_array($event['type'] ?? '', ['charge.refunded', 'charge.dispute.created', 'charge.dispute.closed'], true)) {
        if (!function_exists('yatoon_stripe_handle_adjustment_event')) { return new WP_REST_Response(['received'=>true],200); }
        $adjusted = yatoon_stripe_handle_adjustment_event($event);
        return is_wp_error($adjusted) ? new WP_REST_Response(['received'=>false,'message'=>$adjusted->get_error_message()],503) : new WP_REST_Response(['received'=>true],200);
    }
    if (($event['type'] ?? '') === 'payment_intent.succeeded') {
        $id = $event['data']['object']['id'] ?? '';
        if (!yatoon_payment_by_provider_id('stripe',$id)) {
            $object = $event['data']['object'];
            if (($object['metadata']['yatoon_source'] ?? $object['metadata']['source'] ?? '') === 'yatoon_menu') {
                $a = yatoon_import_legacy_payment('stripe',$id,$object['currency'] ?? '',!empty($object['livemode'])?'live':'test');
                if (is_wp_error($a)) { return new WP_REST_Response(['received'=>false],503); }
            }
        }
        if (yatoon_payment_by_provider_id('stripe',$id)) {
            $r = yatoon_finalize_paid_order($id);
            if (is_wp_error($r)) { return new WP_REST_Response(['received'=>false,'message'=>$r->get_error_message()],503); }
        }
    }
    return new WP_REST_Response(['received'=>true],200);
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
