<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- The plugin stores orders, reservations and jobs in its own tables; they must be read and written live, so object caching would serve stale data.
defined('ABSPATH') || exit;

function yatoon_payment_install_schema() {
    global $wpdb;
    $charset = $wpdb->get_charset_collate();
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta("CREATE TABLE {$wpdb->prefix}yatoon_payment_attempts (
        attempt_key VARCHAR(64) NOT NULL,
        request_key VARCHAR(64) NOT NULL,
        provider VARCHAR(20) NOT NULL,
        environment VARCHAR(12) NOT NULL,
        provider_id VARCHAR(191) NULL,
        provider_key VARCHAR(64) NULL,
        owner_hash VARCHAR(64) NOT NULL,
        customer_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
        order_id BIGINT UNSIGNED NOT NULL,
        amount_minor BIGINT NOT NULL,
        currency VARCHAR(3) NOT NULL,
        state VARCHAR(24) NOT NULL DEFAULT 'pending',
        stock_reserved TINYINT(1) NOT NULL DEFAULT 0,
        payload_json LONGTEXT NOT NULL,
        request_json LONGTEXT NULL,
        last_error TEXT NULL,
        expires_at DATETIME NOT NULL,
        created_at DATETIME NOT NULL,
        PRIMARY KEY  (attempt_key),
        UNIQUE KEY request_key (request_key),
        UNIQUE KEY provider_key (provider_key),
        UNIQUE KEY order_id (order_id),
        KEY expires_at (expires_at)
    ) ENGINE=InnoDB {$charset};");
    $table = $wpdb->prefix . 'yatoon_payment_attempts';
    return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) === $table;
}

/** Credit only this visitor's existing inventory hold when rebuilding checkout. */
function yatoon_payment_request_context($provider, $request_id) {
    if (!preg_match('/^[a-zA-Z0-9_-]{16,100}$/', $request_id)) { return []; }
    global $wpdb;
    $key = hash('sha256', $provider . '|' . yatoon_checkout_owner_hash() . '|' . $request_id);
    $a = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}yatoon_payment_attempts WHERE request_key=%s", $key));
    if (!$a || $a->state !== 'pending' || strtotime($a->expires_at . ' UTC') <= time() || !(int) $a->stock_reserved) { return []; }
    $payload = json_decode($a->payload_json, true);
    return ['reserved_items'=>$payload['items'] ?? [], 'order_id'=>(int) $a->order_id, 'held_slot'=>$payload['pickup_time'] ?? ''];
}

function yatoon_payment_attempt($key) {
    global $wpdb;
    return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}yatoon_payment_attempts WHERE attempt_key=%s", $key));
}
function yatoon_payment_by_provider_id($provider, $id, $environment = '') {
    global $wpdb;
    if ($environment !== '') {
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}yatoon_payment_attempts WHERE provider=%s AND provider_id=%s AND environment=%s LIMIT 1",$provider,$id,$environment));
    }
    return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}yatoon_payment_attempts WHERE provider=%s AND provider_id=%s LIMIT 1",$provider,$id));
}
function yatoon_payment_assert_owner($a) {
    return $a && hash_equals($a->owner_hash, yatoon_checkout_owner_hash()) ? true : new WP_Error('payment_owner', __( 'This payment belongs to another checkout. Please start a new order.', 'yatoon-menu-online-ordering' ));
}
function yatoon_payment_fingerprint($p) {
    // Reuse a pending attempt only while the charge and fulfillment details match.
    // Checkout metadata also contains intentionally volatile values (for example
    // marketing_choice_at, analytics_session and a recalculated kitchen plan); those
    // must not invalidate the same order between intent creation and payment.
    $meta = is_array($p['meta'] ?? null) ? $p['meta'] : [];
    $fulfillment = [];
    foreach (['delivery_address', 'delivery_postal_code', 'delivery_zone', 'table_label', 'location_key'] as $key) {
        $fulfillment[$key] = (string) ($meta[$key] ?? '');
    }
    return hash('sha256', wp_json_encode([
        $p['items'] ?? [],
        $p['totals'] ?? [],
        $p['fulfillment_type'] ?? '',
        $p['pickup_time'] ?? '',
        $p['coupon_code'] ?? '',
        $fulfillment,
        $p['currency'] ?? '',
        $p['amount_cents'] ?? 0,
    ]));
}
function yatoon_pending_order_data($p, $provider, $key) {
    $t = $p['totals']; $meta = $p['meta'];
    $meta['currency'] = $p['currency']; $meta['payment_attempt'] = $key; $meta['kitchen_hold_until'] = time() + 15 * MINUTE_IN_SECONDS;
    $meta['payment_environment']=$p['meta']['payment_environment']??'';
    return [
        'order_number'=>yatoon_generate_unique_order_number(),'tracking_token'=>yatoon_generate_tracking_token(),
        'customer_id'=>(int) $p['customer_id'],'customer_name'=>$p['customer_name'],'customer_phone'=>$p['customer_phone'],'customer_email'=>$p['customer_email'],
        'items_json'=>wp_json_encode($p['items']),'subtotal'=>$t['subtotal'],'discount_total'=>$t['discount'],'tax_total'=>$t['tax'],'tip_total'=>$t['tip'],'service_total'=>$t['service'],'total'=>$t['total'],
        'notes'=>$p['notes'],'fulfillment_type'=>$p['fulfillment_type'],'pickup_slot'=>$p['pickup_time'],'payment_method'=>$provider,'payment_status'=>'pending','payment_intent_id'=>'',
        'coupon_code'=>$p['coupon_code'],'location_name'=>$meta['location_name'] ?? '','status'=>'awaiting_payment','order_meta'=>wp_json_encode($meta),'created_at'=>current_time('mysql', true),
    ];
}

/** Persist an order and inventory hold BEFORE requesting a charge/client secret. */
function yatoon_payment_begin($provider, $payload, $environment, $request_id = '') {
    $storage_error = yatoon_menu_namespace_error();
    if ( $storage_error ) { return $storage_error; }
    global $wpdb;
    if (!preg_match('/^[a-zA-Z0-9_-]{16,100}$/', $request_id)) { $request_id = wp_generate_password(40, false, false); }
    $payload['meta']['payment_environment']=$environment;
    $owner = yatoon_checkout_owner_hash(); $request_key = hash('sha256', $provider . '|' . $owner . '|' . $request_id);
    $lock = yatoon_acquire_lock('checkout_inventory');
    if (is_wp_error($lock)) { return $lock; }
    try {
        $existing = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}yatoon_payment_attempts WHERE request_key=%s", $request_key));
        if ($existing) {
            if ($existing->environment !== $environment || yatoon_payment_fingerprint(json_decode($existing->payload_json, true)) !== yatoon_payment_fingerprint($payload)) { return new WP_Error('checkout_changed', __( 'Your order changed. Please reload the payment form.', 'yatoon-menu-online-ordering' )); }
            return $existing;
        }
        $challenge = apply_filters('yatoon_checkout_challenge', true, 'payment_' . $provider);
        if (is_wp_error($challenge)) { return $challenge; }
        // Unpaid holds reserve stock for 15 minutes, so cap how many one visitor can open.
        if (!yatoon_security_rate_limit('payment_hold', (int) apply_filters('yatoon_payment_hold_limit', 12), 15 * MINUTE_IN_SECONDS)) {
            return new WP_Error('too_many_holds', __( 'Too many checkout attempts. Please wait a few minutes and try again.', 'yatoon-menu-online-ordering' ));
        }
        // Recheck limited coupon use under the lock held until the pending order is saved.
        if ($payload['coupon_code'] !== '') {
            $coupon = yatoon_get_coupon($payload['coupon_code']);
            if (!$coupon) {
                return new WP_Error('coupon_invalid', __( 'That coupon code is not valid.', 'yatoon-menu-online-ordering' ));
            }
            $usage = yatoon_check_coupon_usage($coupon);
            if (is_wp_error($usage)) {
                return $usage;
            }
        }
        $plan = yatoon_kitchen_plan($payload['pickup_time'], $payload['items']);
        if (is_wp_error($plan)) { return $plan; }
        $payload['meta']['kitchen_plan'] = $plan;
        if (!yatoon_ordering_accepting_orders() || (!yatoon_kitchen_enabled() && !yatoon_order_slot_has_capacity($payload['pickup_time']))) { return new WP_Error('checkout_unavailable', __( 'This order time is no longer available.', 'yatoon-menu-online-ordering' )); }
        $key = bin2hex(random_bytes(24)); $payload['attempt_key'] = $key;
        $payload['meta']['payment_environment']=$environment;
        $wpdb->query('START TRANSACTION');
        $stock = yatoon_reserve_stock_for_order($payload['items']);
        if (is_wp_error($stock)) { $wpdb->query('ROLLBACK'); return $stock; }
        if (!$wpdb->insert($wpdb->prefix . 'yatoon_menu_orders', yatoon_pending_order_data($payload, $provider, $key))) { $wpdb->query('ROLLBACK'); return new WP_Error('order_save_failed', __( 'Could not save your order. No payment was requested.', 'yatoon-menu-online-ordering' )); }
        $order_id = (int) $wpdb->insert_id;
        $reserved = apply_filters('yatoon_order_reserve', true, $order_id, $payload['totals']);
        if (is_wp_error($reserved)) { $wpdb->query('ROLLBACK'); return $reserved; }
        $ok = $wpdb->insert($wpdb->prefix . 'yatoon_payment_attempts', [
            'attempt_key'=>$key,'request_key'=>$request_key,'provider'=>$provider,'environment'=>$environment,'owner_hash'=>$owner,'customer_id'=>(int) $payload['customer_id'],'order_id'=>$order_id,
            'amount_minor'=>$payload['amount_cents'],'currency'=>$payload['currency'],'state'=>'pending','stock_reserved'=>1,'payload_json'=>wp_json_encode($payload),
            'created_at'=>gmdate('Y-m-d H:i:s'),'expires_at'=>gmdate('Y-m-d H:i:s', time()+15*MINUTE_IN_SECONDS),
        ]);
        if (!$ok) { $wpdb->query('ROLLBACK'); return new WP_Error('payment_save_failed', __( 'Could not prepare checkout. No payment was requested.', 'yatoon-menu-online-ordering' )); }
        if ($wpdb->query('COMMIT') === false) { $wpdb->query('ROLLBACK'); return new WP_Error('checkout_commit', __( 'Could not prepare checkout. Please try again.', 'yatoon-menu-online-ordering' )); }
        wp_schedule_single_event(time()+16*MINUTE_IN_SECONDS, 'yatoon_expire_payment', [$key]);
        return yatoon_payment_attempt($key);
    } finally { yatoon_release_lock($lock); }
}
function yatoon_payment_attach($a, $id, $request = null) {
    global $wpdb;
    if ($a->provider_id && $a->provider_id !== $id) { return new WP_Error('payment_binding', __( 'Payment reference mismatch.', 'yatoon-menu-online-ordering' )); }
    $data = ['provider_id'=>$id,'provider_key'=>hash('sha256', $a->provider . '|' . $a->environment . '|' . $id)];
    if ($request !== null) { $data['request_json'] = wp_json_encode($request); }
    if ($wpdb->update($wpdb->prefix . 'yatoon_payment_attempts', $data, ['attempt_key'=>$a->attempt_key]) === false) { return new WP_Error('payment_binding', __( 'Could not bind the payment. Please contact the restaurant before paying again.', 'yatoon-menu-online-ordering' )); }
    return yatoon_payment_attempt($a->attempt_key);
}
function yatoon_payment_prepare_existing($a) {
    $owner = yatoon_payment_assert_owner($a);
    if (is_wp_error($owner)) { return $owner; }
    if ($a->state !== 'pending' || strtotime($a->expires_at . ' UTC') <= time()) { return new WP_Error('payment_expired', __( 'Checkout expired. Please reload the payment form.', 'yatoon-menu-online-ordering' )); }
    $stored = json_decode($a->payload_json, true);
    $fresh = yatoon_collect_checkout_request_payload(true, ['reserved_items'=>$stored['items'],'order_id'=>(int) $a->order_id,'held_slot'=>$stored['pickup_time']]);
    if (is_wp_error($fresh)) { return $fresh; }
    $fresh['meta']['payment_environment']=$a->environment;
    global $wpdb;
    $lock = yatoon_acquire_lock('checkout_inventory'); if (is_wp_error($lock)) { return $lock; }
    try {
        $current = yatoon_payment_attempt($a->attempt_key);
        if (!$current || $current->state !== 'pending') { return new WP_Error('payment_processing', __( 'Payment is already being processed.', 'yatoon-menu-online-ordering' )); }
        if (strtotime($current->expires_at . ' UTC') <= time()) { return new WP_Error('payment_expired', __( 'Checkout expired. Please reload the payment form.', 'yatoon-menu-online-ordering' )); }
        // Preserve provider adjustments recorded while checkout was being rebuilt.
        $stored = json_decode($current->payload_json, true);
        if ($fresh['currency'] !== $current->currency || yatoon_payment_fingerprint($fresh) !== yatoon_payment_fingerprint($stored)) { return new WP_Error('checkout_changed', __( 'Your order changed. Please reload the payment form before paying.', 'yatoon-menu-online-ordering' )); }
        $order = yatoon_get_order((int) $current->order_id);
        if (!$order || $order->status !== 'awaiting_payment') { return new WP_Error('checkout_save', __( 'Could not save checkout details. Please try again.', 'yatoon-menu-online-ordering' )); }
        foreach (['customer_name','customer_phone','customer_email','notes'] as $field) { $stored[$field] = $fresh[$field]; }
        $order_meta = $order->order_meta;
        foreach (['followup_consent','analytics_consent','marketing_policy','marketing_choice_at','marketing_email_optin','marketing_sms_optin','analytics_session','analytics_device','customer_language'] as $field) {
            if (array_key_exists($field, $fresh['meta'] ?? [])) {
                $stored['meta'][$field] = $fresh['meta'][$field];
                $order_meta[$field] = $fresh['meta'][$field];
            }
        }
        $order_data = array_intersect_key($stored, array_flip(['customer_name','customer_phone','customer_email','notes']));
        $order_data['order_meta'] = wp_json_encode($order_meta);
        if ($wpdb->query('START TRANSACTION') === false) { return new WP_Error('checkout_save', __( 'Could not save checkout details. Please try again.', 'yatoon-menu-online-ordering' )); }
        $ok = $wpdb->update($wpdb->prefix . 'yatoon_payment_attempts', ['payload_json'=>wp_json_encode($stored)], ['attempt_key'=>$a->attempt_key]);
        $saved = $wpdb->update($wpdb->prefix . 'yatoon_menu_orders', $order_data, ['id'=>(int) $current->order_id]);
        if ($ok === false || $saved === false || $wpdb->query('COMMIT') === false) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('checkout_save', __( 'Could not save checkout details. Please try again.', 'yatoon-menu-online-ordering' ));
        }
    } finally { yatoon_release_lock($lock); }
    return $stored;
}
add_action('yatoon_expire_payment', 'yatoon_expire_payment');
function yatoon_expire_payment($key) {
    if ( yatoon_menu_namespace_error() ) { wp_schedule_single_event( time() + 300, 'yatoon_expire_payment', array( $key ) ); return; }
    global $wpdb;
    $attempt = yatoon_payment_attempt($key);
    if ($attempt && $attempt->state === 'pending') { yatoon_reconcile_payment($attempt); }
    $lock = yatoon_acquire_lock('checkout_inventory');
    if (is_wp_error($lock)) { wp_schedule_single_event(time()+60, 'yatoon_expire_payment', [$key]); return; }
    try {
        $a = yatoon_payment_attempt($key);
        if (!$a || $a->state !== 'pending' || strtotime($a->expires_at . ' UTC') > time()) { return; }
        if (false === $wpdb->query('START TRANSACTION')) {
            wp_schedule_single_event(time() + 60, 'yatoon_expire_payment', [$key]);
            return;
        }
        $p = json_decode($a->payload_json, true);
        $restored = (int) $a->stock_reserved ? yatoon_restore_stock_for_order($p['items']) : true;
        if (is_wp_error($restored)
            || false === $wpdb->update($wpdb->prefix . 'yatoon_payment_attempts', ['state'=>'expired','stock_reserved'=>0], ['attempt_key'=>$key])
            || false === $wpdb->update($wpdb->prefix . 'yatoon_menu_orders', ['status'=>'payment_expired'], ['id'=>(int) $a->order_id])
            || false === $wpdb->query('COMMIT')) {
            $wpdb->query('ROLLBACK');
            wp_schedule_single_event(time() + 60, 'yatoon_expire_payment', [$key]);
            return;
        }
        do_action('yatoon_order_released', (int) $a->order_id);
    } finally { yatoon_release_lock($lock); }
}
function yatoon_reconcile_payment($a) {
    if ($a->provider === 'stripe' && $a->provider_id) {
        $r = yatoon_fetch_stripe_payment_intent($a->provider_id,$a);
        if (!is_wp_error($r) && ($r['status'] ?? '') === 'succeeded') { return yatoon_finalize_paid_order($a->provider_id); }
        if (!is_wp_error($r) && in_array($r['status'] ?? '',['requires_payment_method','requires_confirmation','requires_action'],true)) {
            yatoon_stripe_request('payment_intents/'.rawurlencode($a->provider_id).'/cancel',[],$a,'cancel-'.$a->attempt_key);
        }
    }
    if ($a->provider === 'paypal' && $a->provider_id && function_exists('yatoon_paypal_request')) {
        $r = yatoon_paypal_request('/v2/checkout/orders/'.rawurlencode($a->provider_id),'GET',null,$a);
        if (!is_wp_error($r) && ($r['status'] ?? '') === 'COMPLETED') { return yatoon_finalize_paypal_order($a->provider_id,$r); }
    }
    if ($a->provider === 'square' && $a->request_json && function_exists('yatoon_square_api_request')) {
        $r = yatoon_square_api_request('/v2/payments',json_decode($a->request_json,true),'POST',$a);
        if (!is_wp_error($r) && isset($r['payment'])) { return yatoon_square_finalize_payment($r['payment'],$a); }
    }
    return null;
}


/** Only called after a signed webhook identifies a legacy payment. */
function yatoon_import_legacy_payment($provider, $id, $currency, $environment, $reference = '') {
    global $wpdb;
    if (yatoon_get_order_by_payment_intent($id)) { return null; }
    if ($provider === 'paypal') { $p = get_transient('yatoon_paypal_' . md5($id)); }
    else {
        $name = 'yatoon_pending_payment_' . md5($id);
        $p = get_option($name, null) ?: get_transient($name);
        if (!$p && $reference) { $name = 'yatoon_pending_payment_' . md5($reference); $p = get_option($name,null) ?: get_transient($name); }
    }
    if (!is_array($p) || empty($p['items']) || empty($p['totals'])) { return null; }
    // The old format had no immutable owner/currency binding: never auto-fulfill it.
    $p['currency'] = strtoupper($currency); $p['customer_id'] = 0; $p['legacy_review'] = true;
    $p['amount_cents'] = yatoon_money_minor($p['totals']['total'], $currency);
    $p['meta'] = is_array($p['meta'] ?? null) ? $p['meta'] : [];
    foreach (['customer_name','customer_phone','customer_email','notes','coupon_code','pickup_time','fulfillment_type'] as $key) { $p[$key] = $p[$key] ?? ''; }
    $lock = yatoon_acquire_lock('checkout_inventory'); if (is_wp_error($lock)) { return $lock; }
    try {
        $existing = yatoon_payment_by_provider_id($provider,$id,$environment); if ($existing) { return $existing; }
        $key = bin2hex(random_bytes(24)); $p['attempt_key'] = $key;
        $wpdb->query('START TRANSACTION');
        if (!$wpdb->insert($wpdb->prefix.'yatoon_menu_orders',yatoon_pending_order_data($p,$provider,$key))) { $wpdb->query('ROLLBACK'); return new WP_Error('legacy_save',__( 'Could not save the legacy payment recovery record.', 'yatoon-menu-online-ordering' )); }
        $order_id = (int)$wpdb->insert_id;
        $ok = $wpdb->insert($wpdb->prefix.'yatoon_payment_attempts',[
            'attempt_key'=>$key,'request_key'=>hash('sha256','legacy|'.$provider.'|'.$environment.'|'.$id),'provider'=>$provider,'environment'=>$environment,'provider_id'=>$id,
            'provider_key'=>hash('sha256',$provider.'|'.$environment.'|'.$id),'owner_hash'=>'','customer_id'=>0,'order_id'=>$order_id,
            'amount_minor'=>$p['amount_cents'],'currency'=>$p['currency'],'state'=>'pending','stock_reserved'=>0,'payload_json'=>wp_json_encode($p),
            'created_at'=>gmdate('Y-m-d H:i:s'),'expires_at'=>gmdate('Y-m-d H:i:s'),
        ]);
        if (!$ok) { $wpdb->query('ROLLBACK'); return new WP_Error('legacy_save',__( 'Could not save legacy payment recovery.', 'yatoon-menu-online-ordering' )); }
        $wpdb->query('COMMIT'); return yatoon_payment_attempt($key);
    } finally { yatoon_release_lock($lock); }
}

add_action('wp_ajax_yatoon_accept_reviewed_payment','yatoon_accept_reviewed_payment');
function yatoon_accept_reviewed_payment() {
    check_ajax_referer('yatoon_admin_nonce','nonce');
    if (!yatoon_menu_can_manage_orders()) { wp_send_json_error('Unauthorized.'); }
    $id = absint($_POST['order_id'] ?? 0); $result = null;
    $lock = yatoon_acquire_lock('checkout_inventory'); if (is_wp_error($lock)) { wp_send_json_error($lock->get_error_message()); }
    global $wpdb;
    try {
        $order = yatoon_get_order($id);
        $a = $order ? yatoon_payment_attempt($order->order_meta['payment_attempt'] ?? '') : null;
        $review_plan = $order ? yatoon_kitchen_plan($order->pickup_slot, $order->items, $id) : array();
        if (!$order || !$a || $order->status !== 'payment_attention' || $a->state !== 'attention' || $order->payment_status !== 'paid') { $result = new WP_Error('review_state',__( 'This order is not awaiting payment review.', 'yatoon-menu-online-ordering' )); }
        elseif (!empty($order->order_meta['pending_payment_updates'])) { $result = new WP_Error('payment_update_pending',__( 'A payment update is still being reconciled. Review the refund or dispute before accepting this order.', 'yatoon-menu-online-ordering' )); }
        elseif (is_wp_error($review_plan) || (!yatoon_kitchen_enabled() && !yatoon_order_slot_has_capacity($order->pickup_slot,$id))) { $result = new WP_Error('slot_full',__( 'Requested time is full. Arrange a new time or refund in the payment dashboard.', 'yatoon-menu-online-ordering' )); }
        else {
            $wpdb->query('START TRANSACTION'); $stock = yatoon_reserve_stock_for_order($order->items);
            if (is_wp_error($stock)) { $wpdb->query('ROLLBACK'); $result = $stock; }
            else {
                $meta = $order->order_meta;
                $meta['kitchen_plan'] = $review_plan;
                $meta['payment_review'] = ['by'=>get_current_user_id(),'at'=>gmdate('c'),'original_problem'=>$meta['payment_problem'] ?? ''];
                unset($meta['payment_problem']);
                $ok = $wpdb->update($wpdb->prefix.'yatoon_menu_orders',['status'=>'new','order_meta'=>wp_json_encode($meta)],['id'=>$id]);
                $saved = $wpdb->update($wpdb->prefix.'yatoon_payment_attempts',['state'=>'paid','stock_reserved'=>1,'last_error'=>''],['attempt_key'=>$a->attempt_key]);
                if ($ok === false || $saved === false || !yatoon_queue_order_notifications($id,'review_accepted')) { $wpdb->query('ROLLBACK'); $result = new WP_Error('review_save',__( 'Could not save the reviewed order.', 'yatoon-menu-online-ordering' )); }
                else { $wpdb->query('COMMIT'); yatoon_after_order_created($id,$order->total,(int)$a->customer_id); $result = yatoon_order_result(yatoon_get_order($id)); }
            }
        }
    } finally { yatoon_release_lock($lock); }
    if (is_wp_error($result)) { wp_send_json_error($result->get_error_message()); }
    wp_send_json_success($result);
}
