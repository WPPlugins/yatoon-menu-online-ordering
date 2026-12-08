<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- The plugin stores orders, reservations and jobs in its own tables; they must be read and written live, so object caching would serve stale data.
defined('ABSPATH') || exit;

/** Only server-verified provider values; the saved attempt is the order source. */
function yatoon_finalize_verified_paid_order($transaction_id, $payload, $captured_minor, $method, $provider_label, $currency = '', $attempt_key = '') {
    $storage_error = yatoon_menu_namespace_error();
    if ( $storage_error ) { return $storage_error; }
    global $wpdb;
    $provider = strtolower($provider_label);
    $a = $attempt_key ? yatoon_payment_attempt($attempt_key) : yatoon_payment_by_provider_id($provider, $transaction_id);
    if (!$a || $a->provider !== $provider || ($a->provider_id && $a->provider_id !== $transaction_id)) { return new WP_Error('unknown_payment', __( 'No matching restaurant checkout was found.', 'yatoon-menu-online-ordering' )); }
    $lock = yatoon_acquire_lock('checkout_inventory');
    if (is_wp_error($lock)) { return $lock; }
    try {
        $a = yatoon_payment_attempt($a->attempt_key);
        $order = yatoon_get_order((int) $a->order_id);
        if (!$order) { return new WP_Error('missing_order', __( 'Payment needs restaurant review: the saved order is missing.', 'yatoon-menu-online-ordering' )); }
        if (in_array($a->state, ['paid','attention'], true)) { return yatoon_order_result($order, true); }
        $payload = json_decode($a->payload_json, true); $problem = !empty($payload['legacy_review']) ? 'Recovered payment started in an earlier version. Confirm currency, items and customer details before fulfillment.' : '';
        if (!empty($order->order_meta['privacy_erased_at'])) { $problem = 'Payment arrived after customer data was erased. Review the payment before fulfillment.'; }
        if (!empty($payload['deferred_adjustments'])) { $problem = 'A refund or dispute arrived before payment confirmation. Keep this order out of the kitchen until the payment update is reconciled.'; }
        if (strtoupper($currency) !== $a->currency || (int) $captured_minor !== (int) $a->amount_minor) { $problem = 'Verified payment amount/currency differs from the saved order. Review the payment before fulfillment.'; }
        $kitchen_plan = null;
        if (!$problem && yatoon_kitchen_enabled() && (!(int)$a->stock_reserved || strtotime($a->expires_at . ' UTC') <= time())) {
            $kitchen_plan = yatoon_kitchen_plan($payload['pickup_time'], $payload['items'], (int)$a->order_id);
            if (is_wp_error($kitchen_plan)) { $problem = 'Payment arrived after the kitchen hold expired. Arrange a new pickup time or refund; do not charge again.'; }
        }
        $wpdb->query('START TRANSACTION');
        if (!$problem && !(int) $a->stock_reserved) {
            if (!$problem && !yatoon_kitchen_enabled() && !yatoon_order_slot_has_capacity($payload['pickup_time'], (int) $a->order_id)) { $problem = 'Payment arrived after the hold expired and the requested time is full.'; }
            else { $stock = yatoon_reserve_stock_for_order($payload['items']); if (is_wp_error($stock)) { $problem = 'Payment received; inventory needs review: ' . $stock->get_error_message(); } }
        }
        if ($problem && (int) $a->stock_reserved) { yatoon_restore_stock_for_order($payload['items']); }
        $meta = $order->order_meta;
        if (is_array($kitchen_plan)) { $meta['kitchen_plan'] = $kitchen_plan; }
        $meta['payment_provider'] = $provider; $meta['provider_transaction_id'] = $transaction_id;
        $meta['captured_minor'] = (int) $captured_minor; $meta['captured_currency'] = strtoupper($currency);
        if (!empty($payload['deferred_adjustments'])) { $meta['pending_payment_updates'] = array_keys($payload['deferred_adjustments']); }
        if ($problem) { $meta['payment_problem'] = $problem; }
        $attached = yatoon_payment_attach($a, $transaction_id);
        if (is_wp_error($attached)) { $wpdb->query('ROLLBACK'); return $attached; }
        $ok = $wpdb->update($wpdb->prefix . 'yatoon_menu_orders', ['status'=>$problem ? 'payment_attention' : 'new','payment_status'=>'paid','payment_method'=>sanitize_key($method),'payment_intent_id'=>$transaction_id,'customer_id'=>(int) $a->customer_id,'order_meta'=>wp_json_encode($meta)], ['id'=>(int) $a->order_id]);
        $saved = $wpdb->update($wpdb->prefix . 'yatoon_payment_attempts', ['state'=>$problem ? 'attention' : 'paid','stock_reserved'=>$problem ? 0 : 1,'last_error'=>$problem,'request_json'=>null], ['attempt_key'=>$a->attempt_key]);
        if ($ok === false || $saved === false) { $wpdb->query('ROLLBACK'); return new WP_Error('paid_save_failed', __( 'Payment received. Order recovery will retry; please do not pay again.', 'yatoon-menu-online-ordering' )); }
        if (!yatoon_queue_order_notifications((int)$a->order_id)) { $wpdb->query('ROLLBACK'); return new WP_Error('notification_save',__( 'Payment received. Order recovery is retrying; please do not pay again.', 'yatoon-menu-online-ordering' )); }
        if ($wpdb->query('COMMIT') === false) { $wpdb->query('ROLLBACK'); return new WP_Error('paid_commit_failed', __( 'Payment received. Order recovery will retry; please do not pay again.', 'yatoon-menu-online-ordering' )); }
        if (!$problem) { yatoon_after_order_created((int) $a->order_id, (float) $order->total, (int) $a->customer_id); }
        return yatoon_order_result(yatoon_get_order((int) $a->order_id));
    } finally { yatoon_release_lock($lock); }
}
