<?php
/** Staff reconciliation for current and historical kitchen tickets. */
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live kitchen review reads custom order rows and uses locked writes; stale cached data could misclassify current work.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live kitchen review reads custom order rows and uses locked writes; stale cached data could misclassify current work.
defined('ABSPATH') || exit;

/** Scan bounded batches until 51 matching tickets are found; filter BEFORE deciding there is another page. */
function yatoon_kitchen_review_rows($historical = false) {
    global $wpdb;
    $now = yatoon_service_now();
    $minutes = max(15, min(1440, (int) apply_filters('yatoon_kitchen_overdue_minutes', 120)));
    $cutoff = $now->modify('-' . $minutes . ' minutes')->format('Y-m-d H:i');
    $legacy = gmdate('Y-m-d H:i:s', $now->getTimestamp() - ($minutes + max(5, min(480, (int) yatoon_setting('prep_time_minutes', 20)))) * MINUTE_IN_SECONDS);
    $found = array(); $cursor = 0;
    do {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixed custom table; bound dates/cursor and live staff review data.
        $rows = $wpdb->get_results($wpdb->prepare("SELECT id,order_number,status,pickup_slot,created_at,order_meta FROM {$wpdb->prefix}yatoon_menu_orders WHERE id>%d AND status IN ('new','preparing') AND ((pickup_slot<=%s AND pickup_slot NOT LIKE %s) OR (pickup_slot LIKE %s AND created_at<=%s)) ORDER BY id ASC LIMIT 100", $cursor, $cutoff, $wpdb->esc_like('ASAP') . '%', $wpdb->esc_like('ASAP') . '%', $legacy));
        if ($rows === null || $rows === false) { return new WP_Error('kitchen_read', __('Kitchen availability could not be checked. Please try again.', 'yatoon-menu-online-ordering')); }
        foreach ($rows as $row) {
            if ((int) $row->id <= $cursor) { return new WP_Error('kitchen_read', __('Kitchen availability could not be checked. Please try again.', 'yatoon-menu-online-ordering')); }
            $cursor = (int) $row->id;
            if (yatoon_kitchen_needs_review($row, $now) && yatoon_kitchen_is_historical($row, $now) === (bool) $historical) { $found[] = $row; }
            if (count($found) === 51) { return $found; }
        }
    } while (count($rows) === 100);
    return $found;
}

/** Existing transition path provides permissions, locking, state conflicts and ready notifications. */
function yatoon_kitchen_reconcile($selected, $confirmed) {
    if (!yatoon_workflow_allowed()) { return new WP_Error('forbidden', __('You cannot make this order update.', 'yatoon-menu-online-ordering')); }
    if (!$confirmed || !is_array($selected) || !$selected || count($selected) > 50) {
        return new WP_Error('selection', __('Select up to 50 orders and confirm that the food is prepared.', 'yatoon-menu-online-ordering'));
    }
    $result = array('updated' => 0, 'skipped' => 0);
    foreach ($selected as $id => $expected) {
        $id = absint($id);
        if (!$id || !is_string($expected) || !in_array($expected, array('new', 'preparing'), true)) { $result['skipped']++; continue; }
        $order = yatoon_get_order($id);
        if (!$order || $order->status !== $expected || !yatoon_kitchen_needs_review($order)) { $result['skipped']++; continue; }
        $saved = yatoon_workflow_transition($id, 'ready', $expected);
        if (is_wp_error($saved)) { $result['skipped']++; } else { $result['updated']++; }
    }
    return $result;
}

/** Reconfirm a historical ticket under the same inventory lock used by checkout. Never charge or refund. */
function yatoon_kitchen_continue($id, $token) {
    if (!yatoon_workflow_allowed()) { return new WP_Error('forbidden', __('You cannot make this order update.', 'yatoon-menu-online-ordering')); }
    $lock = yatoon_acquire_lock('checkout_inventory');
    if (is_wp_error($lock)) { return $lock; }
    global $wpdb;
    $started = false; $committed = false;
    try {
        $order = yatoon_get_order(absint($id));
        if (!$order || !in_array($order->status, array('new', 'preparing'), true)) { return new WP_Error('conflict', __('This ticket changed. Refresh before continuing preparation.', 'yatoon-menu-online-ordering')); }
        if (!is_string($token) || !hash_equals(yatoon_kitchen_review_token($order), $token) || !yatoon_kitchen_is_historical($order)) { return new WP_Error('conflict', __('This ticket changed. Refresh before continuing preparation.', 'yatoon-menu-online-ordering')); }
        if ($wpdb->query('START TRANSACTION') === false) { return new WP_Error('save', __('Could not start saving the order.', 'yatoon-menu-online-ordering')); }
        $started = true;
        $meta = yatoon_workflow_meta($order, 'kitchen_continue');
        $meta['kitchen_active_at'] = yatoon_service_now()->getTimestamp();
        if (empty($meta['accepted_at'])) { $meta['accepted_at'] = $meta['kitchen_active_at']; }
        $saved = $wpdb->update($wpdb->prefix . 'yatoon_menu_orders', array('status' => 'preparing', 'order_meta' => wp_json_encode($meta)), array('id' => (int) $order->id));
        if ($saved === false || ($order->status === 'new' && !yatoon_queue_workflow_email($order, 'status_preparing', 'preparing')) || $wpdb->query('COMMIT') === false) { return new WP_Error('save', __('Could not save the order. Please try again.', 'yatoon-menu-online-ordering')); }
        $committed = true;
        if ($order->status === 'new') { do_action('yatoon_order_status_changed', (int) $order->id, 'preparing'); }
        return true;
    } finally { if ($started && !$committed) { $wpdb->query('ROLLBACK'); } yatoon_release_lock($lock); }
}

function yatoon_kitchen_http_error($error) {
    return $error->get_error_code() === 'forbidden' ? 403 : ($error->get_error_code() === 'conflict' ? 409 : 400);
}

add_action('admin_post_yatoon_kitchen_reconcile', function() {
    check_admin_referer('yatoon_kitchen_reconcile');
    $selected = isset($_POST['orders']) && is_array($_POST['orders']) ? array_map('sanitize_text_field', wp_unslash($_POST['orders'])) : array();
    $result = yatoon_kitchen_reconcile($selected, !empty($_POST['food_prepared']));
    if (is_wp_error($result)) { wp_die(esc_html($result->get_error_message()), '', array('response' => (int) yatoon_kitchen_http_error($result))); }
    wp_safe_redirect(add_query_arg(array('kitchen_review_updated' => $result['updated'], 'kitchen_review_skipped' => $result['skipped']), wp_get_referer() ?: admin_url('admin.php?page=yatoon-menu-kitchen')));
    exit;
});

add_action('admin_post_yatoon_kitchen_continue', function() {
    $id = absint($_POST['order_id'] ?? 0);
    check_admin_referer('yatoon_kitchen_continue_' . $id);
    $token = isset($_POST['review_token']) && is_string($_POST['review_token']) ? sanitize_text_field(wp_unslash($_POST['review_token'])) : '';
    $result = yatoon_kitchen_continue($id, $token);
    if (is_wp_error($result)) { wp_die(esc_html($result->get_error_message()), '', array('response' => (int) yatoon_kitchen_http_error($result))); }
    wp_safe_redirect(add_query_arg(array('kitchen_review_continued' => 1, 'kitchen_review_view' => 'current'), wp_get_referer() ?: admin_url('admin.php?page=yatoon-menu-kitchen')));
    exit;
});

function yatoon_kitchen_review_panel() {
    if (!yatoon_workflow_allowed() || !yatoon_kitchen_enabled()) { return; }
    static $rendered = false;
    if ($rendered) { return; }
    $rendered = true;
    $view = isset($_GET['kitchen_review_view']) && is_string($_GET['kitchen_review_view']) ? sanitize_key(wp_unslash($_GET['kitchen_review_view'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only staff list filter.
    $historical = $view === 'history';
    $rows = yatoon_kitchen_review_rows($historical);
    if (!$rows && $view === '') { $historical = true; $rows = yatoon_kitchen_review_rows(true); }
    if (is_wp_error($rows)) { echo '<p role="alert">' . esc_html($rows->get_error_message()) . '</p>'; return; }
    if (isset($_GET['kitchen_review_updated'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only result counts.
        $updated = absint($_GET['kitchen_review_updated']); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $skipped = absint($_GET['kitchen_review_skipped'] ?? 0); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        echo '<p role="status">' . esc_html(sprintf(/* translators: 1: updated orders, 2: skipped orders. */ __('Marked ready: %1$d. Not updated: %2$d. Refresh and check any remaining tickets.', 'yatoon-menu-online-ordering'), $updated, $skipped)) . '</p>';
    }
    if (!empty($_GET['kitchen_review_continued'])) { echo '<p role="status">' . esc_html__('Preparation continued. This ticket now reserves current kitchen capacity.', 'yatoon-menu-online-ordering') . '</p>'; } // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only result notice.
    if (!$rows && $view === '') { return; }
    $more = count($rows) > 50; $rows = array_slice($rows, 0, 50);
    ?><details class="yatoon-kitchen-review" open><summary><?php echo esc_html($historical ? __('Historical tickets to check', 'yatoon-menu-online-ordering') : __('Current overdue kitchen tickets', 'yatoon-menu-online-ordering')); ?></summary>
    <nav class="yatoon-kitchen-review-tabs" aria-label="<?php esc_attr_e('Kitchen ticket review', 'yatoon-menu-online-ordering'); ?>">
    <?php foreach (array('current' => __('Current workload', 'yatoon-menu-online-ordering'), 'history' => __('Historical tickets to check', 'yatoon-menu-online-ordering')) as $key => $label) : ?>
    <a <?php echo ($historical === ($key === 'history')) ? 'aria-current="page"' : ''; ?> href="<?php echo esc_url(add_query_arg(array('kitchen_review_view' => $key))); ?>"><?php echo esc_html($label); ?></a>
    <?php endforeach; ?></nav>
    <p><?php esc_html_e('Recent overdue tickets still reserve capacity. Historical tickets do not reserve current capacity and are not automatically completed or cancelled. Continue preparing restores a historical ticket to the queue.', 'yatoon-menu-online-ordering'); ?></p>
    <?php if (!$rows) : ?><p><?php esc_html_e('No tickets in this view.', 'yatoon-menu-online-ordering'); ?></p><?php else : ?>
    <form class="yatoon-kitchen-reconcile" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
    <?php wp_nonce_field('yatoon_kitchen_reconcile'); ?><input type="hidden" name="action" value="yatoon_kitchen_reconcile">
    <div class="yatoon-kitchen-review-list"><?php foreach ($rows as $row) : ?>
    <div><label><input type="checkbox" name="orders[<?php echo (int) $row->id; ?>]" value="<?php echo esc_attr($row->status); ?>"> <strong>#<?php echo esc_html($row->order_number); ?></strong> · <?php echo esc_html($row->status === 'preparing' ? __('Preparing', 'yatoon-menu-online-ordering') : __('New', 'yatoon-menu-online-ordering')); ?> · <?php echo esc_html($row->pickup_slot); ?></label>
    <?php if ($historical) : ?><button type="submit" class="button" form="yatoon-continue-<?php echo (int) $row->id; ?>"><?php esc_html_e('Continue preparing', 'yatoon-menu-online-ordering'); ?></button><?php endif; ?>
    <button type="button" class="button yatoon-workflow-open" data-order-id="<?php echo (int) $row->id; ?>"><?php esc_html_e('Time, notifications & print', 'yatoon-menu-online-ordering'); ?></button></div>
    <?php endforeach; ?></div>
    <p><label><input type="checkbox" name="food_prepared" value="1" required> <?php esc_html_e('I checked that the food for the selected orders is prepared. Mark them ready and send any enabled ready notifications.', 'yatoon-menu-online-ordering'); ?></label></p>
    <button class="button" type="submit"><?php esc_html_e('Mark checked orders ready', 'yatoon-menu-online-ordering'); ?></button>
    <?php if ($more) : ?><p><?php esc_html_e('Showing the oldest 50 tickets. Reload after reviewing them to see more.', 'yatoon-menu-online-ordering'); ?></p><?php endif; ?>
    </form>
    <?php if ($historical) : foreach ($rows as $row) : ?>
    <form class="yatoon-kitchen-continue" id="yatoon-continue-<?php echo (int) $row->id; ?>" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
    <input type="hidden" name="_wpnonce" value="<?php echo esc_attr(wp_create_nonce('yatoon_kitchen_continue_' . (int) $row->id)); ?>">
    <input type="hidden" name="action" value="yatoon_kitchen_continue"><input type="hidden" name="order_id" value="<?php echo (int) $row->id; ?>"><input type="hidden" name="review_token" value="<?php echo esc_attr(yatoon_kitchen_review_token($row)); ?>"></form>
    <?php endforeach; endif; endif; ?></details><?php
}
