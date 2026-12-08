<?php
/** Workload reservations shared by ASAP, scheduled orders and payment holds. */
defined('ABSPATH') || exit;

function yatoon_kitchen_enabled() {
    return get_option('yatoon_menu_prep_model', 'parallel') === 'capacity';
}

function yatoon_kitchen_interval() {
    return max(5, min(120, (int) yatoon_setting('schedule_interval_minutes', 15)));
}

/** One normal serving costs one unit. Category defaults and individual overrides are merchant-defined. */
function yatoon_kitchen_unit_cost($id, $category) {
    $override = get_option('yatoon_menu_kitchen_item_units_' . absint($id), '');
    $categories = (array) get_option('yatoon_menu_kitchen_category_units', array());
    return max(0, min(20, (int) ($override !== '' ? $override : ($categories[$category] ?? 1))));
}

function yatoon_kitchen_workload($items) {
    $units = 0;
    foreach ((array) $items as $item) {
        $cost = isset($item['kitchen_units']) ? max(0, min(20, (int) $item['kitchen_units'])) : 1;
        $units += max(0, min(100, (int) ($item['qty'] ?? 0))) * $cost;
    }
    // An empty-cart estimate represents one ordinary serving, never an unlimited zero-load order.
    return $items ? $units : 1;
}

function yatoon_kitchen_order_meta($row) {
    return is_array($row->order_meta ?? null) ? $row->order_meta : (array) json_decode((string) ($row->order_meta ?? ''), true);
}

/** Resolve legacy ASAP tickets without moving their due time when busy mode changes. */
function yatoon_kitchen_order_pickup($row) {
    if (empty($row->pickup_slot)) { return null; }
    try {
        return stripos((string) $row->pickup_slot, 'ASAP') === 0
            ? (new DateTimeImmutable($row->created_at, new DateTimeZone('UTC')))->setTimezone(wp_timezone())->modify('+' . max(5, min(480, (int) yatoon_setting('prep_time_minutes', 20))) . ' minutes')
            : new DateTimeImmutable($row->pickup_slot, wp_timezone());
    } catch (Exception $e) { return null; }
}

/** Unix time the kitchen should have this order ready: a staff-set ETA wins, then the customer's slot, then ASAP + prep time. */
function yatoon_kitchen_order_due_ts($row) {
    $meta = yatoon_kitchen_order_meta($row);
    if (!empty($meta['estimated_ready_at']) && is_string($meta['estimated_ready_at'])) {
        $eta = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $meta['estimated_ready_at'], wp_timezone());
        if ($eta && $eta->format('Y-m-d H:i') === $meta['estimated_ready_at']) { return $eta->getTimestamp(); }
    }
    $pickup = yatoon_kitchen_order_pickup($row);
    return $pickup ? $pickup->getTimestamp() : 0;
}

/** Two hours is a staff-review threshold, never an automatic capacity expiry. */
function yatoon_kitchen_needs_review($row, $now = null) {
    if (!in_array($row->status, array('new', 'preparing'), true)) { return false; }
    $pickup = yatoon_kitchen_order_pickup($row);
    $minutes = max(15, min(1440, (int) apply_filters('yatoon_kitchen_overdue_minutes', 120)));
    return $pickup && ($now ?? yatoon_service_now())->getTimestamp() - $pickup->getTimestamp() >= $minutes * MINUTE_IN_SECONDS;
}

/** Separate abandoned history from current work without changing order or payment status. */
function yatoon_kitchen_is_historical($row, $now = null) {
    if (!in_array($row->status, array('new', 'preparing'), true)) { return false; }
    $now = $now ?? yatoon_service_now();
    $pickup = yatoon_kitchen_order_pickup($row);
    if (!$pickup) { return false; }
    $latest = $pickup->getTimestamp();
    $meta = yatoon_kitchen_order_meta($row);
    if (!empty($meta['estimated_ready_at']) && is_string($meta['estimated_ready_at'])) {
        $eta = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $meta['estimated_ready_at'], wp_timezone());
        if ($eta && $eta->format('Y-m-d H:i') === $meta['estimated_ready_at']) { $latest = max($latest, $eta->getTimestamp()); }
    }
    $activity = array($meta['accepted_at'] ?? 0, $meta['kitchen_active_at'] ?? 0);
    foreach ((array) ($meta['workflow_history'] ?? array()) as $event) {
        if (is_array($event) && in_array($event['event'] ?? '', array('new', 'preparing', 'eta', 'kitchen_continue'), true)) { $activity[] = $event['at'] ?? 0; }
    }
    // Print views and notifications do not prove that anyone is still cooking. Ignore invalid future activity.
    foreach ($activity as $at) {
        if (is_scalar($at) && (int) $at > 0 && (int) $at <= $now->getTimestamp() + 300) { $latest = max($latest, (int) $at); }
    }
    $hours = max(1, min(168, (int) apply_filters('yatoon_kitchen_history_hours', 24)));
    return $now->getTimestamp() - $latest > $hours * HOUR_IN_SECONDS;
}

/** A stale staff screen must never overwrite a newer kitchen action. */
function yatoon_kitchen_review_token($row) {
    return hash('sha256', $row->id . '|' . $row->status . '|' . $row->pickup_slot . '|' . wp_json_encode(yatoon_kitchen_order_meta($row)));
}

/** Temporary busy time expires at read time, even if WordPress cron is delayed. */
function yatoon_kitchen_busy_minutes() {
    $base = max(0, min(240, (int) yatoon_setting('busy_delay_minutes', 0)));
    $window = (array) get_option('yatoon_menu_busy_window', array());
    $extra = (int) ($window['until'] ?? 0) > time() ? max(0, (int) ($window['minutes'] ?? 0)) : 0;
    return min(240, $base + $extra);
}

function yatoon_kitchen_set_busy($operation, $duration = 60) {
    if (!yatoon_workflow_allowed() || !in_array($operation, array('busy', 'normal'), true)) {
        return new WP_Error('forbidden', __('You cannot change ordering status.', 'yatoon-menu-online-ordering'));
    }
    $lock = yatoon_acquire_lock('checkout_inventory');
    if (is_wp_error($lock)) { return $lock; }
    try {
        if ($operation === 'normal') {
            update_option('yatoon_menu_busy_delay_minutes', 0);
            delete_option('yatoon_menu_busy_window');
        } else {
            $base = max(0, min(240, (int) yatoon_setting('busy_delay_minutes', 0)));
            update_option('yatoon_menu_busy_window', array('minutes' => min(240 - $base, max(0, yatoon_kitchen_busy_minutes() - $base) + 15), 'until' => time() + max(5, min(240, (int) $duration)) * MINUTE_IN_SECONDS), false);
        }
        return true;
    } finally { yatoon_release_lock($lock); }
}

/** Build a single request-local calendar; no persistent availability cache can oversell a slot. */
function yatoon_kitchen_calendar($items, $exclude_order_id = 0) {
    global $wpdb;
    $now = yatoon_service_now();
    $minimum = yatoon_service_grid($now->modify('+' . yatoon_service_prep_minutes($items) . ' minutes'));
    $deadline = yatoon_service_pickup_deadline($now);
    $interval = yatoon_kitchen_interval();
    $capacity = max(1, min(10000, (int) yatoon_setting('kitchen_units_per_slot', 2)));
    $slots = array();
    for ($day = $now->setTime(0, 0)->modify('-1 day'); $day < $deadline; $day = $day->modify('+1 day')) {
        foreach (yatoon_service_day_windows($day->format('Y-m-d')) as $window) {
            $start = max($minimum->getTimestamp(), $window[0]->getTimestamp());
            $end = min($deadline->getTimestamp(), $window[1]->getTimestamp());
            for ($stamp = $start; $stamp < $end; $stamp += 60) {
                $at = $now->setTimestamp($stamp);
                if (((int) $at->format('H') * 60 + (int) $at->format('i')) % $interval || yatoon_closed_message_on_date($at->format('Y-m-d')) !== '') { continue; }
                $key = $at->format('Y-m-d H:i');
                // The database uses wall-clock keys. Never quote the second occurrence of a repeated DST minute that the key cannot distinguish.
                if ((new DateTimeImmutable($key, wp_timezone()))->getTimestamp() !== $stamp) { continue; }
                $slots[$key] = array('at' => $at, 'free' => $capacity);
            }
        }
    }
    ksort($slots);
    $from = $now->modify('-2 days')->format('Y-m-d');
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table derives only from $wpdb->prefix; values are bound and reservations must be read live under checkout_inventory when creating an order.
    $rows = $wpdb->get_results($wpdb->prepare("SELECT id,status,pickup_slot,created_at,items_json,order_meta FROM {$wpdb->prefix}yatoon_menu_orders WHERE id<>%d AND (status IN ('new','preparing') OR (status IN ('ready','awaiting_payment') AND (pickup_slot>=%s OR pickup_slot LIKE %s) AND created_at>=%s))", $exclude_order_id, $from, $wpdb->esc_like('ASAP') . '%', gmdate('Y-m-d H:i:s', time() - 35 * DAY_IN_SECONDS)));
    if ($rows === null || $rows === false) { return new WP_Error('kitchen_read', __('Kitchen availability could not be checked. Please try again.', 'yatoon-menu-online-ordering')); }
    $counts = array(); $overdue = 0;
    foreach ((array) $rows as $row) {
        $meta = yatoon_kitchen_order_meta($row);
        if (yatoon_kitchen_is_historical($row, $now)) { continue; }
        if ($row->status === 'awaiting_payment') {
            $created = strtotime($row->created_at . ' UTC');
            $until = (int) ($meta['kitchen_hold_until'] ?? ($created + 16 * MINUTE_IN_SECONDS));
            if ($until <= time()) { continue; }
        }
        $pickup = yatoon_kitchen_order_pickup($row);
        if (!$pickup) { continue; }
        $key = yatoon_service_grid($pickup)->format('Y-m-d H:i');
        $counts[$key] = ($counts[$key] ?? 0) + 1;
        if ($row->status === 'ready') { continue; }
        $saved = $meta['kitchen_plan'] ?? array();
        $units = isset($saved['units']) ? max(0, (int) $saved['units']) : yatoon_kitchen_workload((array) json_decode((string) $row->items_json, true));
        if ($pickup <= $now && in_array($row->status, array('new', 'preparing'), true)) {
            // Staff must confirm that cooking is finished. Age alone cannot prove the kitchen is free.
            $overdue += $units;
            continue;
        }
        $allocations = $saved['allocations'] ?? array($key => $units);
        foreach ((array) $allocations as $allocated => $amount) {
            try { $allocated = yatoon_service_grid(new DateTimeImmutable($allocated, wp_timezone()))->format('Y-m-d H:i'); }
            catch (Exception $e) { continue; }
            if (isset($slots[$allocated])) { $slots[$allocated]['free'] -= max(0, (int) $amount); }
        }
    }
    // Merchant-entered phone, dine-in and marketplace workload reserves the same
    // pickup-window capacity as online orders. Keep it live-read under the checkout lock.
    $external = (array) get_option('yatoon_menu_external_kitchen_loads', array());
    usort($external, static function ($a, $b) { return strcmp((string) ($a['slot'] ?? ''), (string) ($b['slot'] ?? '')); });
    foreach ($external as $load) {
        $key = sanitize_text_field((string) ($load['slot'] ?? ''));
        if (isset($slots[$key])) { $slots[$key]['free'] -= max(0, min(10000, (int) ($load['units'] ?? 0))); }
    }
    // Unfinished orders that are already late must still delay new orders; ready/done/cancelled orders do not.
    foreach ($slots as &$slot) {
        if ($slot['free'] < 0) { $overdue += -$slot['free']; }
        $slot['free'] = max(0, $slot['free']);
        if ($overdue > 0) { $used = min($overdue, $slot['free']); $slot['free'] -= $used; $overdue -= $used; }
    }
    unset($slot);
    $keys = array_keys($slots);
    return array('slots' => $slots, 'keys' => $keys, 'indexes' => array_flip($keys), 'counts' => $counts, 'interval' => $interval, 'capacity' => $capacity);
}

/** Validate a manually entered external workload pickup window. */
function yatoon_kitchen_external_slot_valid($slot) {
    if (!is_string($slot) || !preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $slot)) { return false; }
    $at = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $slot, wp_timezone());
    if (!$at || $at->format('Y-m-d H:i') !== $slot || $at < yatoon_service_now() || $at > yatoon_service_now()->modify('+31 days')) { return false; }
    $interval = yatoon_kitchen_interval();
    if (((int) $at->format('H') * 60 + (int) $at->format('i')) % $interval !== 0 || yatoon_closed_message_on_date($at->format('Y-m-d')) !== '') { return false; }
    foreach (yatoon_service_day_windows($at->format('Y-m-d')) as $window) {
        if ($at->getTimestamp() >= $window[0]->getTimestamp() && $at->getTimestamp() < $window[1]->getTimestamp()) { return true; }
    }
    return false;
}

/** Allocate backwards from pickup, within one continuous opening period and at most 24 hours. */
function yatoon_kitchen_plan_at($key, $items, $calendar) {
    $index = isset($calendar['indexes']) ? ($calendar['indexes'][$key] ?? false) : array_search($key, $calendar['keys'], true);
    if ($index === false) { return new WP_Error('kitchen_time', __('Choose an available pickup time.', 'yatoon-menu-online-ordering')); }
    $limit = max(0, (int) yatoon_setting('max_orders_per_slot', 0));
    if ($limit && ($calendar['counts'][$key] ?? 0) >= $limit) { return new WP_Error('slot_full', __('That pickup window is full. Choose a later time.', 'yatoon-menu-online-ordering')); }
    $units = yatoon_kitchen_workload($items); $remaining = $units; $allocations = array();
    $previous = $calendar['slots'][$key]['at']->getTimestamp() + $calendar['interval'] * 60;
    for ($i = $index; $i >= 0 && $remaining > 0 && $index - $i < (int) ceil(1440 / $calendar['interval']); $i--) {
        $part = $calendar['keys'][$i]; $slot = $calendar['slots'][$part];
        if ($previous - $slot['at']->getTimestamp() !== $calendar['interval'] * 60) { break; }
        $previous = $slot['at']->getTimestamp();
        $used = min($remaining, max(0, $slot['free']));
        if ($used) { $allocations[$part] = $used; $remaining -= $used; }
    }
    if ($remaining) { return new WP_Error('kitchen_full', __('The kitchen needs more time for this order. Choose a later pickup time.', 'yatoon-menu-online-ordering')); }
    ksort($allocations);
    return array('version' => 1, 'units' => $units, 'interval' => $calendar['interval'], 'pickup' => $key, 'allocations' => $allocations);
}

/** Existing owned holds keep their original reservation and quote across retries. */
function yatoon_kitchen_owned_plan($id, $slot, $items) {
    if (!$id) { return null; }
    $order = yatoon_get_order($id);
    if (!$order || $order->pickup_slot !== $slot || $order->status !== 'awaiting_payment') { return null; }
    $meta = yatoon_kitchen_order_meta($order);
    $plan = $meta['kitchen_plan'] ?? null;
    return is_array($plan) && (int) $plan['units'] === yatoon_kitchen_workload($items) ? $plan : null;
}

function yatoon_kitchen_plan($slot, $items, $exclude = 0, $held = '') {
    if (!yatoon_kitchen_enabled()) { return array(); }
    if ($held === $slot && $exclude) { $owned = yatoon_kitchen_owned_plan($exclude, $slot, $items); if ($owned !== null) { return $owned; } }
    $calendar = yatoon_kitchen_calendar($items, $exclude);
    return is_wp_error($calendar) ? $calendar : yatoon_kitchen_plan_at($slot, $items, $calendar);
}

function yatoon_kitchen_available_slots($items, $exclude = 0, $held = '') {
    $calendar = yatoon_kitchen_calendar($items, $exclude);
    if (is_wp_error($calendar)) { return $calendar; }
    $valid = array();
    foreach ($calendar['keys'] as $key) {
        if (!is_wp_error(yatoon_kitchen_plan_at($key, $items, $calendar))) { $valid[] = $key; }
    }
    if ($held && $exclude && yatoon_kitchen_owned_plan($exclude, $held, $items) !== null) { $valid[] = $held; $valid = array_values(array_unique($valid)); sort($valid); }
    return $valid;
}

function yatoon_kitchen_normalize_slot($slot, $items, $exclude, $held) {
    $now = yatoon_service_now();
    $asap = $slot === '' || strtoupper(trim($slot)) === 'ASAP';
    if ($exclude && $held && ($asap || str_replace('T', ' ', $slot) === $held) && yatoon_kitchen_owned_plan($exclude, $held, $items) !== null) { return $held; }
    if ($asap) {
        if (!yatoon_service_accepting_at($now)) { return new WP_Error('outside_hours', __('Choose an available pickup time during restaurant hours.', 'yatoon-menu-online-ordering')); }
        $calendar = yatoon_kitchen_calendar($items, $exclude);
        if (is_wp_error($calendar)) { return $calendar; }
        foreach ($calendar['keys'] as $key) {
            if (substr($key, 0, 10) !== $now->format('Y-m-d')) { break; }
            if (!is_wp_error(yatoon_kitchen_plan_at($key, $items, $calendar))) { return $key; }
        }
        return new WP_Error('kitchen_full', (int)yatoon_setting('allow_scheduled_orders', 0) ? __('No pickup capacity remains today. Choose another available date.', 'yatoon-menu-online-ordering') : __('No pickup times remain today.', 'yatoon-menu-online-ordering'));
    }
    if (!$exclude && !yatoon_service_accepting_at($now) && !(int) yatoon_setting('schedule_when_closed', 1)) { return new WP_Error('outside_hours', __('Advance ordering is currently unavailable.', 'yatoon-menu-online-ordering')); }
    $key = str_replace('T', ' ', trim($slot));
    $at = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $key, wp_timezone());
    if (!$at || $at->format('Y-m-d H:i') !== $key || $at >= yatoon_service_pickup_deadline($now)) { return new WP_Error('invalid_time', __('Choose an available restaurant pickup time.', 'yatoon-menu-online-ordering')); }
    $plan = yatoon_kitchen_plan($key, $items, $exclude, $held);
    return is_wp_error($plan) ? $plan : $key;
}

/** Workload settings live beside pickup hours, not in customer-facing menu controls. */
function yatoon_kitchen_settings_fields() {
    $model = get_option('yatoon_menu_prep_model', 'parallel'); ?>
    <label><?php esc_html_e('Preparation strategy', 'yatoon-menu-online-ordering'); ?><select name="prep_model"><option value="capacity" <?php selected($model, 'capacity'); ?>><?php esc_html_e('Kitchen capacity — automatic queue', 'yatoon-menu-online-ordering'); ?></option><option value="parallel" <?php selected($model, 'parallel'); ?>><?php esc_html_e('Fixed preparation time / parallel cooking', 'yatoon-menu-online-ordering'); ?></option><option value="per_item" <?php selected($model, 'per_item'); ?>><?php esc_html_e('Add time per dish / serving', 'yatoon-menu-online-ordering'); ?></option></select></label>
    <div class="yatoon-form-grid"><label><?php esc_html_e('Kitchen workload units per pickup window', 'yatoon-menu-online-ordering'); ?><input type="number" name="kitchen_units_per_slot" min="1" max="10000" required value="<?php echo (int) yatoon_setting('kitchen_units_per_slot', 2); ?>"></label></div>
    <p><?php esc_html_e('Set actual output capacity, not the number of cooks. With a 15-minute window and capacity 2, three normal servings need two windows. Existing orders and unexpired payment holds use the same capacity. Large orders reserve multiple windows; closed periods cannot be bridged. Add phone, dine-in or marketplace orders in the external workload panel below to include them in online pickup estimates.', 'yatoon-menu-online-ordering'); ?></p>
    <p><?php esc_html_e('Unfinished tickets reserve capacity while their pickup or estimated ready time, or a staff preparation action, is within the last 24 hours. Older inactive tickets move to historical review without being completed or cancelled. Continue preparing restores their workload.', 'yatoon-menu-online-ordering'); ?></p>
    <details><summary><?php esc_html_e('Workload by category', 'yatoon-menu-online-ordering'); ?></summary><p><?php esc_html_e('1 = normal serving, 2 = double workload, 0 = no hot-kitchen workload (for example bottled drinks). Individual dishes can override this in their editor.', 'yatoon-menu-online-ordering'); ?></p><div class="yatoon-form-grid">
    <?php $weights = (array) get_option('yatoon_menu_kitchen_category_units', array()); foreach (yatoon_menu_categories() as $category) : $name = $category['name']; ?>
    <label><?php echo esc_html($name); ?><input type="number" name="kitchen_category_units[<?php echo esc_attr(hash('sha256', $name)); ?>]" min="0" max="20" required value="<?php echo (int) ($weights[$name] ?? 1); ?>"></label>
    <?php endforeach; ?></div></details>
<?php }

function yatoon_kitchen_save_weights($request) {
    $weights = (array) get_option('yatoon_menu_kitchen_category_units', array());
    foreach (yatoon_menu_categories() as $category) {
        $name = $category['name']; $key = hash('sha256', $name);
        if (isset($request[$key]) && is_scalar($request[$key])) { $weights[$name] = max(0, min(20, (int) $request[$key])); }
    }
    update_option('yatoon_menu_kitchen_category_units', $weights, false);
}
