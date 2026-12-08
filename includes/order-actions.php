<?php
/** Shared, permission-checked order actions for both editions. */
defined('ABSPATH') || exit;
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned order tables; order state must be read and written live inside transactions.

/** Cash collection is an operational action, independent of loyalty or licensing. */
function yatoon_collect_cash_payment($id) {
    if (!yatoon_menu_can_manage_orders()) {
        return new WP_Error('forbidden', __('You cannot record payments.', 'yatoon-menu-online-ordering'));
    }
    $lock = yatoon_acquire_lock('checkout_inventory');
    if (is_wp_error($lock)) { return $lock; }
    global $wpdb;
    $committed = false;
    $started = false;
    $changed = false;
    try {
        $order = yatoon_get_order($id);
        if (!$order || !in_array($order->payment_method, array('cash', 'manual'), true)
            || !empty($order->order_meta['payment_attempt']) || !empty($order->payment_intent_id)
            || !in_array($order->status, array('new', 'preparing', 'ready', 'done'), true)) {
            return new WP_Error('payment_state', __('Only received cash or manual orders can be marked paid.', 'yatoon-menu-online-ordering'));
        }
        if ($order->payment_status === 'paid') { return array('unchanged'=>true); }
        if ($order->payment_status !== 'pending') {
            return new WP_Error('payment_state', __('The payment changed. Refresh this order before continuing.', 'yatoon-menu-online-ordering'));
        }
        if ($wpdb->query('START TRANSACTION') === false) { return new WP_Error('save', __('Could not start saving payment.', 'yatoon-menu-online-ordering')); }
        $started = true;
        $meta = yatoon_workflow_meta($order, 'cash_collected');
        $meta['cash_collected_at'] = time();
        $meta['cash_collected_by'] = get_current_user_id();
        $saved = $wpdb->update($wpdb->prefix.'yatoon_menu_orders', array('payment_status'=>'paid','order_meta'=>wp_json_encode($meta)), array('id'=>$id,'payment_status'=>'pending'));
        if ($saved !== 1 || $wpdb->query('COMMIT') === false) {
            return new WP_Error('save', __('Could not record payment. Check the order before trying again.', 'yatoon-menu-online-ordering'));
        }
        $committed = true;
        $changed = true;
    } finally {
        if ($started && !$committed) { $wpdb->query('ROLLBACK'); }
        yatoon_release_lock($lock);
    }
    // Run integrations after releasing the inventory lock; never re-enter that lock from a hook.
    if ($changed) { do_action('yatoon_payment_collected', $id); }
    return array('payment_status'=>'paid');
}

/** Cancel unpaid in-person orders without erasing their audit trail. */
function yatoon_cancel_unpaid_order($id, $expected, $restock, $reason) {
    if (!yatoon_menu_can_manage_orders()) {
        return new WP_Error('forbidden', __('You cannot cancel orders.', 'yatoon-menu-online-ordering'));
    }
    $reason = sanitize_textarea_field($reason);
    if (strlen($reason) > 1000) { return new WP_Error('reason', __('Please shorten the cancellation reason.', 'yatoon-menu-online-ordering')); }
    $lock = yatoon_acquire_lock('checkout_inventory');
    if (is_wp_error($lock)) { return $lock; }
    global $wpdb;
    $committed = false;
    $started = false;
    try {
        $order = yatoon_get_order($id);
        $gift_paid = $order && $order->payment_method === 'gift_card' && $order->payment_status === 'paid';
        if (!$order || (!in_array($order->payment_method, array('cash','manual'), true) && !$gift_paid)
            || ($order->payment_status !== 'pending' && !$gift_paid) || !empty($order->order_meta['payment_attempt'])
            || !empty($order->payment_intent_id)) {
            return new WP_Error('payment_state', __('Paid and online-payment orders must be reviewed with their payment provider before cancellation.', 'yatoon-menu-online-ordering'));
        }
        if ($order->status === 'cancelled') { return array('status'=>'cancelled','unchanged'=>true); }
        if (!in_array($order->status, array('new','preparing','ready'), true) || $expected !== $order->status) {
            return new WP_Error('conflict', __('Another device changed this order. Refresh before cancelling it.', 'yatoon-menu-online-ordering'));
        }
        if ($wpdb->query('START TRANSACTION') === false) { return new WP_Error('save', __('Could not start cancelling the order.', 'yatoon-menu-online-ordering')); }
        $started = true;
        if ($restock) {
            $restored = yatoon_restore_stock_for_order($order->items);
            if (is_wp_error($restored)) { return $restored; }
        }
        $meta = yatoon_workflow_meta($order, 'cancelled');
        $meta['cancelled_at'] = time();
        $meta['cancelled_by'] = get_current_user_id();
        $meta['cancellation_reason'] = $reason;
        $meta['cancellation_restocked'] = (bool)$restock;
        if ($wpdb->update($wpdb->prefix.'yatoon_menu_orders', array('status'=>'cancelled','order_meta'=>wp_json_encode($meta)), array('id'=>$id,'status'=>$expected)) !== 1) {
            return new WP_Error('save', __('Could not cancel the order.', 'yatoon-menu-online-ordering'));
        }
        // Reservation jobs may share the same numeric order_id; never touch them.
        $skipped = $wpdb->query($wpdb->prepare("UPDATE {$wpdb->prefix}yatoon_notification_jobs SET state='skipped',last_error=%s WHERE order_id=%d AND state IN ('pending','failed') AND LEFT(channel,12)<>'reservation_'", 'Order cancelled before delivery.', $id));
        if ($skipped === false) { return new WP_Error('save', __('Could not update the order notifications.', 'yatoon-menu-online-ordering')); }
        foreach (array('cancelled_email','cancelled_restaurant') as $channel) {
            $queued = $wpdb->query($wpdb->prepare("INSERT IGNORE INTO {$wpdb->prefix}yatoon_notification_jobs (job_key,order_id,channel,state,next_attempt) VALUES (%s,%d,%s,'pending',%s)", hash('sha256','cancelled|'.$id.'|'.$channel), $id, $channel, gmdate('Y-m-d H:i:s')));
            if ($queued === false) { return new WP_Error('save', __('Could not save the cancellation notification.', 'yatoon-menu-online-ordering')); }
        }
        if ($wpdb->query('COMMIT') === false) { return new WP_Error('save', __('Could not confirm the cancellation. Refresh before trying again.', 'yatoon-menu-online-ordering')); }
        $committed = true;
    } finally {
        if ($started && !$committed) { $wpdb->query('ROLLBACK'); }
        yatoon_release_lock($lock);
    }
    if (!wp_next_scheduled('yatoon_run_notification_jobs')) { wp_schedule_single_event(time()+5,'yatoon_run_notification_jobs'); }
    do_action('yatoon_order_status_changed', $id, 'cancelled');
    return array('status'=>'cancelled','restocked'=>(bool)$restock);
}

/** A legacy delete endpoint can only remove a cancelled, unpaid, fully settled record. */
function yatoon_delete_cancelled_order($id) {
    if (!current_user_can('manage_options')) { return new WP_Error('forbidden', __('Unauthorized', 'yatoon-menu-online-ordering')); }
    $lock = yatoon_acquire_lock('checkout_inventory');
    if (is_wp_error($lock)) { return $lock; }
    global $wpdb;
    $committed = false;
    $started = false;
    try {
        $order = yatoon_get_order($id);
        if (!$order || $order->status !== 'cancelled' || $order->payment_status !== 'pending'
            || !in_array($order->payment_method, array('cash','manual'), true)
            || !empty($order->payment_intent_id) || !empty($order->order_meta['payment_attempt'])) {
            return new WP_Error('retained', __('Orders are retained for reconciliation. Cancel an unpaid active order instead of deleting it.', 'yatoon-menu-online-ordering'));
        }
        $busy = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}yatoon_notification_jobs WHERE order_id=%d AND state IN ('pending','processing','failed') AND LEFT(channel,12)<>'reservation_'", $id));
        if ($busy === null || (int)$busy > 0) { return new WP_Error('notifications', __('Finish the cancellation notifications before removing this record.', 'yatoon-menu-online-ordering')); }
        if ($wpdb->query('START TRANSACTION') === false) { return new WP_Error('save', __('Could not start deleting the record.', 'yatoon-menu-online-ordering')); }
        $started = true;
        if ($wpdb->delete($wpdb->prefix.'yatoon_menu_orders', array('id'=>$id,'status'=>'cancelled')) !== 1
            || $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}yatoon_notification_jobs WHERE order_id=%d AND LEFT(channel,12)<>'reservation_'",$id)) === false
            || $wpdb->query('COMMIT') === false) {
            return new WP_Error('save', __('The record could not be deleted. It has been kept.', 'yatoon-menu-online-ordering'));
        }
        $committed = true;
        return array('deleted'=>true);
    } finally {
        if ($started && !$committed) { $wpdb->query('ROLLBACK'); }
        yatoon_release_lock($lock);
    }
}

function yatoon_ajax_collect_cash() {
    check_ajax_referer('yatoon_admin_nonce','nonce');
    $result = yatoon_collect_cash_payment(absint($_POST['order_id'] ?? 0));
    if (is_wp_error($result)) { wp_send_json_error($result->get_error_message()); }
    wp_send_json_success($result);
}
add_action('wp_ajax_yatoon_collect_cash','yatoon_ajax_collect_cash');

function yatoon_ajax_cancel_order() {
    check_ajax_referer('yatoon_admin_nonce','nonce');
    $result = yatoon_cancel_unpaid_order(absint($_POST['order_id'] ?? 0), sanitize_key(wp_unslash($_POST['from'] ?? '')), isset($_POST['restock']) && $_POST['restock'] === '1', sanitize_textarea_field(wp_unslash($_POST['reason'] ?? '')));
    if (is_wp_error($result)) { wp_send_json_error($result->get_error_message()); }
    wp_send_json_success($result);
}
add_action('wp_ajax_yatoon_cancel_order','yatoon_ajax_cancel_order');

/** Preserve the former rewards-page form without granting access to marketing settings. */
function yatoon_staff_cash_form() {
    check_admin_referer('yatoon_mark_cash_paid');
    $id = absint($_POST['order_id'] ?? 0);
    $result = yatoon_collect_cash_payment($id);
    if (is_wp_error($result)) { wp_die(esc_html($result->get_error_message())); }
    wp_safe_redirect(add_query_arg(array('page'=>'yatoon-menu-orders','order_id'=>$id),admin_url('admin.php')));
    exit;
}
add_action('admin_post_yatoon_mark_cash_paid','yatoon_staff_cash_form');
