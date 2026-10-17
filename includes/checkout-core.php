<?php
defined('ABSPATH') || exit;


/** Store-wide currency choices; the ISO code is the authoritative money setting. */
function yatoon_currency_catalog() {
    $named = [
        'USD'=>['US Dollar','$'], 'EUR'=>['Euro','€'], 'GBP'=>['British Pound','£'],
        'CAD'=>['Canadian Dollar','$'], 'AUD'=>['Australian Dollar','$'], 'NZD'=>['New Zealand Dollar','$'],
        'JPY'=>['Japanese Yen','¥'], 'CNY'=>['Chinese Yuan','¥'], 'HKD'=>['Hong Kong Dollar','$'],
        'SGD'=>['Singapore Dollar','$'], 'CHF'=>['Swiss Franc','CHF'], 'INR'=>['Indian Rupee','₹'],
        'KRW'=>['South Korean Won','₩'], 'TWD'=>['New Taiwan Dollar','NT$'], 'AED'=>['UAE Dirham','AED'],
        'SAR'=>['Saudi Riyal','SAR'], 'THB'=>['Thai Baht','฿'], 'MYR'=>['Malaysian Ringgit','RM'],
        'PHP'=>['Philippine Peso','₱'], 'VND'=>['Vietnamese Dong','₫'], 'IDR'=>['Indonesian Rupiah','Rp'],
        'BRL'=>['Brazilian Real','R$'], 'MXN'=>['Mexican Peso','$'], 'ZAR'=>['South African Rand','R'],
        'SEK'=>['Swedish Krona','kr'], 'NOK'=>['Norwegian Krone','kr'], 'DKK'=>['Danish Krone','kr'],
        'PLN'=>['Polish Zloty','zł'], 'CZK'=>['Czech Koruna','Kč'], 'HUF'=>['Hungarian Forint','Ft'],
        'TRY'=>['Turkish Lira','₺'], 'ILS'=>['Israeli Shekel','₪'],
    ];
    $codes = explode(' ', 'USD EUR GBP CAD AUD NZD CHF CNY HKD SGD JPY KRW TWD INR IDR MYR PHP THB VND AED SAR QAR ILS NOK SEK DKK PLN CZK HUF RON BGN TRY ZAR BRL MXN ARS CLP COP PEN CRC UYU BDT PKR LKR NPR EGP MAD KES TZS UGX BIF DJF GNF KMF MGA PYG RWF VUV XAF XOF XPF');
    $out = [];
    foreach ($codes as $code) {
        $out[$code] = ['name'=>$named[$code][0] ?? $code, 'symbol'=>$named[$code][1] ?? $code, 'decimals'=>yatoon_currency_decimals($code)];
    }
    return $out;
}

function yatoon_currency_selection($code) {
    $code = strtoupper(sanitize_text_field((string) $code));
    $catalog = yatoon_currency_catalog();
    return isset($catalog[$code]) ? array_merge(['code'=>$code], $catalog[$code]) : new WP_Error('invalid_currency', 'Please choose a supported currency from the list.');
}

function yatoon_checkout_session() {
    $cookie = 'yatoon_checkout_session';
    $value = isset($_COOKIE[$cookie]) ? (string) wp_unslash($_COOKIE[$cookie]) : '';
    if (!preg_match('/^[a-f0-9]{64}$/', $value)) {
        $value = bin2hex(random_bytes(32));
        if (!headers_sent()) {
            setcookie($cookie, $value, ['expires'=>time()+DAY_IN_SECONDS,'path'=>'/','secure'=>is_ssl(),'httponly'=>true,'samesite'=>'Lax']);
            $_COOKIE[$cookie] = $value;
        }
    }
    return $value;
}
function yatoon_checkout_owner_hash() {
    return hash_hmac('sha256', get_current_user_id() . '|' . yatoon_checkout_session(), wp_salt('auth'));
}

function yatoon_currency_code() {
    return strtoupper((string) yatoon_setting('currency_code', 'USD'));
}

/** Common currency symbols so changing the ISO code also gives the right sign. */
function yatoon_currency_symbol_map() {
    return array_map(static function($currency) { return $currency['symbol']; }, yatoon_currency_catalog());
}

function yatoon_currency_symbol_for_code($code) {
    $map = yatoon_currency_symbol_map();
    $code = strtoupper((string) $code);
    return $map[$code] ?? $code;
}
/** Keep an explicit symbol; fall back to the ISO code's usual sign when blank. */
function yatoon_resolve_currency_symbol($symbol, $code) {
    $symbol = trim((string) $symbol);
    return $symbol !== '' ? $symbol : yatoon_currency_symbol_for_code($code);
}

function yatoon_currency_decimals($currency = '') {
    $currency = $currency ?: yatoon_currency_code();
    return in_array($currency, ['BIF','CLP','DJF','GNF','JPY','KMF','KRW','MGA','PYG','RWF','VND','VUV','XAF','XOF','XPF'], true) ? 0 : 2;
}

function yatoon_money_minor($amount, $currency = '') {
    return (int) round((float) $amount * pow(10, yatoon_currency_decimals($currency)));
}

function yatoon_money_round($amount) {
    return round((float) $amount, yatoon_currency_decimals());
}

function yatoon_money_label($amount, $currency = '') {
    $currency = $currency ?: yatoon_currency_code();
    return number_format((float) $amount, yatoon_currency_decimals($currency)) . ' ' . $currency;
}

/** Database-backed lease. The unique options key works with persistent object caches too. */
function yatoon_acquire_lock($scope, $seconds = 120) {
    global $wpdb;
    $name = 'yatoon_lock_' . hash('sha256', (string) $scope);
    $value = wp_json_encode(['owner' => wp_generate_password(32, false, false), 'until' => time() + $seconds]);
    for ($i = 0; $i < 20; $i++) {
        $inserted = $wpdb->query($wpdb->prepare("INSERT IGNORE INTO {$wpdb->options} (option_name,option_value,autoload) VALUES (%s,%s,'no')", $name, $value));
        if ($inserted === 1) {
            return ['name' => $name, 'value' => $value];
        }
        $old = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name=%s", $name));
        $lease = json_decode((string) $old, true);
        if (is_array($lease) && (int) ($lease['until'] ?? 0) < time()) {
            $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name=%s AND option_value=%s", $name, $old));
        }
        usleep(50000);
    }
    return new WP_Error('checkout_busy', 'Checkout is busy. Please try again in a moment.');
}

function yatoon_release_lock($lock) {
    if (!is_array($lock)) { return; }
    global $wpdb;
    $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name=%s AND option_value=%s", $lock['name'], $lock['value']));
    wp_cache_delete($lock['name'], 'options');
}

function yatoon_closed_message_on_date($date) {
    $closures = yatoon_parse_closed_dates();
    return array_key_exists($date, $closures) ? ($closures[$date] ?: yatoon_setting('closed_message', 'Online ordering is closed on this date.')) : '';
}

function yatoon_time_in_ordering_window($time) {
    $start = yatoon_setting('ordering_start_time', '');
    $end = yatoon_setting('ordering_end_time', '');
    return !$start || !$end || ($start <= $end ? ($time >= $start && $time <= $end) : ($time >= $start || $time <= $end));
}

function yatoon_slot_canonical($slot) {
    if (stripos((string) $slot, 'ASAP') === 0) { return (string) $slot; }
    try { return (new DateTimeImmutable($slot, wp_timezone()))->format('Y-m-d H:i'); }
    catch (Exception $e) { return ''; }
}

function yatoon_checkout_validate_otp($phone) { return true; }

function yatoon_order_result($order, $existing = false) {
    return [
        'order_number' => $order->order_number,
        'total' => number_format((float) $order->total, yatoon_currency_decimals(yatoon_order_currency($order)), '.', ''),
        'total_label' => yatoon_money_label($order->total,yatoon_order_currency($order)),
        'currency' => yatoon_order_currency($order),
        'pickup_time' => $order->pickup_slot ?: 'ASAP',
        'fulfillment' => yatoon_fulfillment_label($order->fulfillment_type),
        'status_url' => yatoon_order_tracking_url($order->order_number, $order->tracking_token),
        'tracking_key' => $order->tracking_token,
        'attention' => $order->status === 'payment_attention',
        'existing' => $existing,
    ];
}

/** One durable job per order and delivery channel; completed channels are never requeued. */
function yatoon_queue_order_notifications($order_id, $event = 'created') {
    global $wpdb;
    $channels = ['customer_email', 'restaurant_email'];
    if (function_exists('yatoon_premium_notification_channels')) {
        $channels = array_merge($channels, yatoon_premium_notification_channels());
    }
    foreach ($channels as $channel) {
        $saved = $wpdb->query($wpdb->prepare("INSERT IGNORE INTO {$wpdb->prefix}yatoon_notification_jobs (job_key,order_id,channel,state,next_attempt) VALUES (%s,%d,%s,'pending',%s)", hash('sha256', $event . '|' . $order_id . '|' . $channel), $order_id, $channel, gmdate('Y-m-d H:i:s')));
        if ($saved === false) { return false; }
    }
    if (!wp_next_scheduled('yatoon_run_notification_jobs')) {
        wp_schedule_single_event(time() + 5, 'yatoon_run_notification_jobs');
    }
    return true;
}
add_action('yatoon_run_notification_jobs', 'yatoon_run_notification_jobs');

function yatoon_run_notification_jobs() {
    global $wpdb;
    $table = $wpdb->prefix . 'yatoon_notification_jobs';
    $now = gmdate('Y-m-d H:i:s');
    $stale = gmdate('Y-m-d H:i:s', time() - 600);
    $jobs = $wpdb->get_results($wpdb->prepare("SELECT * FROM $table WHERE (state='pending' AND next_attempt<=%s) OR (state='processing' AND next_attempt<%s) ORDER BY next_attempt LIMIT 20", $now, $stale));
    foreach ($jobs as $job) {
        $lock = yatoon_acquire_lock('notification|' . $job->job_key, 600);
        if (is_wp_error($lock)) { continue; }
        try {
            $claimed = $wpdb->query($wpdb->prepare("UPDATE $table SET state='processing',next_attempt=%s WHERE job_key=%s AND (state='pending' OR (state='processing' AND next_attempt<%s))", $now, $job->job_key, $stale));
            if ($claimed !== 1) { continue; }
            $order = yatoon_get_order((int) $job->order_id);
            $ok = !$order || yatoon_deliver_order_notification($order, $job->channel);
            $attempts = (int) $job->attempts + 1;
            $wpdb->update($table, [
                'state' => $ok ? 'sent' : ($attempts >= 5 ? 'failed' : 'pending'),
                'attempts' => $attempts,
                'next_attempt' => gmdate('Y-m-d H:i:s', time() + min(3600, 60 * pow(2, $attempts))),
                'last_error' => $ok ? '' : 'Delivery did not complete; check the configured service.',
            ], ['job_key' => $job->job_key]);
        } finally { yatoon_release_lock($lock); }
    }
    $next = $wpdb->get_var("SELECT MIN(next_attempt) FROM $table WHERE state IN ('pending','processing')");
    if ($next && !wp_next_scheduled('yatoon_run_notification_jobs')) {
        wp_schedule_single_event(max(time() + 30, strtotime($next . ' UTC')), 'yatoon_run_notification_jobs');
    }
}

function yatoon_deliver_order_notification($order, $channel) {
    if ($order->status === 'cancelled') { return true; }
    $items = yatoon_render_items_text($order->items,yatoon_order_currency($order));
    if ($channel === 'customer_email') {
        if (!yatoon_setting('email_enabled', 1) || !$order->customer_email) { return true; }
        if ($order->status === 'payment_attention') {
            return wp_mail($order->customer_email, 'Payment received — please contact the restaurant', 'Your payment for order #' . $order->order_number . ' was received, but this order needs restaurant review. Please do not pay again. ' . yatoon_order_tracking_url($order->order_number, $order->tracking_token));
        }
        return yatoon_send_confirmation_email($order->customer_email, $order->customer_name, $order->order_number, $items,
            ['subtotal'=>$order->subtotal,'discount'=>$order->discount_total,'tax'=>$order->tax_total,'tip'=>$order->tip_total,'service'=>$order->service_total,'total'=>$order->total,'currency'=>yatoon_order_currency($order)],
            yatoon_setting('restaurant_name', 'Restaurant'), yatoon_fulfillment_label($order->fulfillment_type), $order->pickup_slot, $order->order_meta['delivery_address'] ?? '');
    }
    if ($channel === 'restaurant_email') {
        if (!yatoon_setting('restaurant_email', '')) { return true; }
        return yatoon_send_restaurant_notification((array) $order, $items);
    }
    return function_exists('yatoon_deliver_premium_notification') ? yatoon_deliver_premium_notification($order, $channel, $items) : true;
}

function yatoon_currency_supported($code) {
    return in_array($code,explode(' ','USD EUR GBP CAD AUD NZD CHF CNY HKD SGD JPY KRW TWD INR IDR MYR PHP THB VND AED SAR QAR ILS NOK SEK DKK PLN CZK HUF RON BGN TRY ZAR BRL MXN ARS CLP COP PEN CRC UYU BDT PKR LKR NPR EGP MAD KES TZS UGX BIF DJF GNF KMF MGA PYG RWF VUV XAF XOF XPF'),true);
}

add_action('admin_notices','yatoon_order_delivery_notice');
function yatoon_order_delivery_notice() {
    if (!yatoon_menu_can_manage_orders() || strpos(sanitize_key($_GET['page'] ?? ''),'yatoon-menu') !== 0) { return; }
    global $wpdb;
    $attention = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}yatoon_orders WHERE status='payment_attention'");
    $failed = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}yatoon_notification_jobs WHERE state='failed'");
    if ($attention || $failed) { echo '<div class="notice notice-error"><p>'.esc_html(sprintf('%d paid orders need review; %d notifications failed after retries. Check Orders and your email/print/SMS settings.',$attention,$failed)).'</p></div>'; }
}

/** Currency is frozen on each new order, independent of later restaurant settings. */
function yatoon_order_currency($order) {
    $meta = is_object($order) ? $order->order_meta : ($order['order_meta'] ?? []);
    if (is_string($meta)) { $meta = json_decode($meta,true); }
    return strtoupper($meta['currency'] ?? yatoon_currency_code());
}
