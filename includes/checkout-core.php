<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- The plugin stores orders, reservations and jobs in its own tables; they must be read and written live, so object caching would serve stale data.
defined('ABSPATH') || exit;


/** Store-wide currency choices; the ISO code is the authoritative money setting. */
function yatoon_currency_catalog() {
    static $catalogues = array();
    $locale = $GLOBALS['yatoon_email_language'] ?? ((is_admin() && !wp_doing_ajax()) ? get_user_locale() : yatoon_customer_effective_language());
    $locale = $locale ?: get_locale();
    if (isset($catalogues[$locale])) { return $catalogues[$locale]; }
    $named = [
        'USD'=>['US Dollar','$'], 'EUR'=>[__( 'Euro', 'yatoon-menu-online-ordering' ),'€'], 'GBP'=>[__( 'British Pound', 'yatoon-menu-online-ordering' ),'£'],
        'CAD'=>[__( 'Canadian Dollar', 'yatoon-menu-online-ordering' ),'$'], 'AUD'=>[__( 'Australian Dollar', 'yatoon-menu-online-ordering' ),'$'], 'NZD'=>[__( 'New Zealand Dollar', 'yatoon-menu-online-ordering' ),'$'],
        'JPY'=>[__( 'Japanese Yen', 'yatoon-menu-online-ordering' ),'¥'], 'CNY'=>[__( 'Chinese Yuan', 'yatoon-menu-online-ordering' ),'¥'], 'HKD'=>[__( 'Hong Kong Dollar', 'yatoon-menu-online-ordering' ),'$'],
        'SGD'=>[__( 'Singapore Dollar', 'yatoon-menu-online-ordering' ),'$'], 'CHF'=>[__( 'Swiss Franc', 'yatoon-menu-online-ordering' ),'CHF'], 'INR'=>[__( 'Indian Rupee', 'yatoon-menu-online-ordering' ),'₹'],
        'KRW'=>[__( 'South Korean Won', 'yatoon-menu-online-ordering' ),'₩'], 'TWD'=>[__( 'New Taiwan Dollar', 'yatoon-menu-online-ordering' ),'NT$'], 'AED'=>['UAE Dirham','AED'],
        'SAR'=>[__( 'Saudi Riyal', 'yatoon-menu-online-ordering' ),'SAR'], 'THB'=>[__( 'Thai Baht', 'yatoon-menu-online-ordering' ),'฿'], 'MYR'=>[__( 'Malaysian Ringgit', 'yatoon-menu-online-ordering' ),'RM'],
        'PHP'=>[__( 'Philippine Peso', 'yatoon-menu-online-ordering' ),'₱'], 'VND'=>[__( 'Vietnamese Dong', 'yatoon-menu-online-ordering' ),'₫'], 'IDR'=>[__( 'Indonesian Rupiah', 'yatoon-menu-online-ordering' ),__( 'Rp', 'yatoon-menu-online-ordering' )],
        'BRL'=>[__( 'Brazilian Real', 'yatoon-menu-online-ordering' ),'R$'], 'MXN'=>[__( 'Mexican Peso', 'yatoon-menu-online-ordering' ),'$'], 'ZAR'=>[__( 'South African Rand', 'yatoon-menu-online-ordering' ),'R'],
        'SEK'=>[__( 'Swedish Krona', 'yatoon-menu-online-ordering' ),'kr'], 'NOK'=>[__( 'Norwegian Krone', 'yatoon-menu-online-ordering' ),'kr'], 'DKK'=>[__( 'Danish Krone', 'yatoon-menu-online-ordering' ),'kr'],
        'PLN'=>[__( 'Polish Zloty', 'yatoon-menu-online-ordering' ),'zł'], 'CZK'=>[__( 'Czech Koruna', 'yatoon-menu-online-ordering' ),'Kč'], 'HUF'=>[__( 'Hungarian Forint', 'yatoon-menu-online-ordering' ),__( 'Ft', 'yatoon-menu-online-ordering' )],
        'TRY'=>[__( 'Turkish Lira', 'yatoon-menu-online-ordering' ),'₺'], 'ILS'=>[__( 'Israeli Shekel', 'yatoon-menu-online-ordering' ),'₪'],
    ];
    $codes = explode(' ', 'USD EUR GBP CAD AUD NZD CHF CNY HKD SGD JPY KRW TWD INR IDR MYR PHP THB VND AED SAR QAR ILS NOK SEK DKK PLN CZK HUF RON BGN TRY ZAR BRL MXN ARS CLP COP PEN CRC UYU BDT PKR LKR NPR EGP MAD KES TZS UGX BIF DJF GNF KMF MGA PYG RWF VUV XAF XOF XPF');
    $out = [];
    foreach ($codes as $code) {
        $out[$code] = ['name'=>$named[$code][0] ?? $code, 'symbol'=>$named[$code][1] ?? $code, 'decimals'=>yatoon_currency_decimals($code)];
    }
    $catalogues[$locale] = $out;
    return $out;
}

function yatoon_currency_selection($code) {
    $code = strtoupper(sanitize_text_field((string) $code));
    $catalog = yatoon_currency_catalog();
    return isset($catalog[$code]) ? array_merge(['code'=>$code], $catalog[$code]) : new WP_Error('invalid_currency', __( 'Please choose a supported currency from the list.', 'yatoon-menu-online-ordering' ));
}

function yatoon_checkout_session() {
    $cookie = 'yatoon_checkout_session';
    $value = isset($_COOKIE[$cookie]) ? sanitize_text_field(wp_unslash($_COOKIE[$cookie])) : '';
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
    $store    = strtoupper((string) yatoon_currency_code());
    $currency = strtoupper((string) ($currency ?: $store));
    $number   = number_format((float) $amount, yatoon_currency_decimals($currency));
    if ($currency !== $store) {
        // Foreign-currency amounts keep the ISO code so they cannot be mistaken for the store currency.
        return $number . ' ' . $currency;
    }
    // Store-currency amounts use the same symbol as the public menu, so admin, kitchen and receipts read alike.
    $symbol = yatoon_resolve_currency_symbol((string) yatoon_setting('currency_symbol', ''), $currency);
    return 'right' === yatoon_setting('currency_position', 'left') ? $number . ' ' . $symbol : $symbol . $number;
}

/** Database-backed lease. The unique options key works with persistent object caches too. */
function yatoon_acquire_lock($scope, $seconds = 60, $wait = null) {
    global $wpdb;
    $name  = 'yatoon_lock_' . hash('sha256', (string) $scope);
    $value = wp_json_encode(['owner' => wp_generate_password(32, false, false), 'until' => time() + max(1, (int) $seconds)]);
    // Busy kitchens can have several checkouts at once: wait a few seconds (with jitter) before giving up.
    $wait     = null === $wait ? (float) apply_filters('yatoon_lock_wait_seconds', 4.0, (string) $scope) : (float) $wait;
    $deadline = microtime(true) + max(0.1, $wait);
    do {
        $inserted = $wpdb->query($wpdb->prepare("INSERT IGNORE INTO {$wpdb->options} (option_name,option_value,autoload) VALUES (%s,%s,'no')", $name, $value));
        if ($inserted === 1) {
            $lock = ['name' => $name, 'value' => $value];
            yatoon_lock_registry('add', $lock);
            return $lock;
        }
        $old   = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name=%s", $name));
        $lease = json_decode((string) $old, true);
        if (is_array($lease) && (int) ($lease['until'] ?? 0) < time()) {
            $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name=%s AND option_value=%s", $name, $old));
            continue;
        }
        usleep(wp_rand(30000, 90000));
    } while (microtime(true) < $deadline);
    return new WP_Error('checkout_busy', __( 'Checkout is busy. Please try again in a moment.', 'yatoon-menu-online-ordering' ));
}

function yatoon_release_lock($lock) {
    if (!is_array($lock)) { return; }
    global $wpdb;
    $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name=%s AND option_value=%s", $lock['name'], $lock['value']));
    wp_cache_delete($lock['name'], 'options');
    yatoon_lock_registry('remove', $lock);
}

/**
 * Locks held by this request. If PHP stops with a fatal error or a timeout, `finally` blocks do not run;
 * a shutdown handler releases what is still held so other checkouts are not blocked until the lease expires.
 */
function yatoon_lock_registry($operation, $lock = null) {
    static $held = [];
    static $registered = false;
    if ($operation === 'add' && is_array($lock)) {
        $held[$lock['name']] = $lock;
        if (!$registered) {
            $registered = true;
            register_shutdown_function('yatoon_lock_registry', 'shutdown');
        }
    } elseif ($operation === 'remove' && is_array($lock)) {
        if (isset($held[$lock['name']]) && $held[$lock['name']]['value'] === $lock['value']) { unset($held[$lock['name']]); }
    } elseif ($operation === 'shutdown' && $held) {
        global $wpdb;
        foreach ($held as $orphan) {
            if (isset($wpdb) && is_object($wpdb)) {
                $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name=%s AND option_value=%s", $orphan['name'], $orphan['value']));
            }
        }
        $held = [];
    }
    return $held;
}

function yatoon_closed_message_on_date($date) {
    $closures = yatoon_parse_closed_dates();
    return array_key_exists($date, $closures) ? ($closures[$date] ?: yatoon_setting('closed_message', __( 'Online ordering is closed on this date.', 'yatoon-menu-online-ordering' ))) : '';
}

function yatoon_time_in_ordering_window($time) {
    $start = yatoon_setting('ordering_start_time', '');
    $end = yatoon_setting('ordering_end_time', '');
    return !$start || !$end || $start === $end || ($start <= $end ? ($time >= $start && $time <= $end) : ($time >= $start || $time <= $end));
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
        'pickup_display' => yatoon_format_datetime($order->pickup_slot ?: 'ASAP', array('locale' => yatoon_order_display_locale($order))),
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
    // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is built from $wpdb->prefix; all values are bound with placeholders.
    $jobs = $wpdb->get_results($wpdb->prepare("SELECT * FROM $table WHERE (state='pending' AND next_attempt<=%s) OR (state='processing' AND next_attempt<%s) ORDER BY next_attempt LIMIT 20", $now, $stale));
    foreach ($jobs as $job) {
        $lock = yatoon_acquire_lock('notification|' . $job->job_key, 600);
        if (is_wp_error($lock)) { continue; }
        try {
            // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is built from $wpdb->prefix; all values are bound with placeholders.
            $claimed = $wpdb->query($wpdb->prepare("UPDATE $table SET state='processing',next_attempt=%s WHERE job_key=%s AND (state='pending' OR (state='processing' AND next_attempt<%s))", $now, $job->job_key, $stale));
            if ($claimed !== 1) { continue; }
            if (0 === strpos($job->channel, 'reservation_')) {
                $reservation = yatoon_get_reservation((int) $job->order_id);
                $applicable = yatoon_reservation_notification_applicable($reservation, $job->channel);
                $ok = !$applicable || yatoon_deliver_reservation_notification($reservation, $job->channel);
            } else {
                $order = yatoon_get_order((int) $job->order_id);
                $order && ($order->yatoon_notification_job=$job);
                $applicable=yatoon_notification_applicable($order,$job->channel);
                $ok = !$applicable || yatoon_deliver_order_notification($order, $job->channel);
            }
            $attempts = (int) $job->attempts + 1;
            $wpdb->update($table, [
                'state' => !$applicable?'skipped':($ok ? 'sent' : ($attempts >= 5 ? 'failed' : 'pending')),
                'attempts' => $attempts,
                'next_attempt' => gmdate('Y-m-d H:i:s', time() + min(3600, 60 * pow(2, $attempts))),
                'last_error' => $ok ? '' : __( 'Delivery did not complete; check the configured service.', 'yatoon-menu-online-ordering' ),
            ], ['job_key' => $job->job_key]);
        } finally { yatoon_release_lock($lock); }
    }
    // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is built from $wpdb->prefix; all values are bound with placeholders.
    $next = $wpdb->get_var("SELECT MIN(next_attempt) FROM $table WHERE state IN ('pending','processing')");
    if ($next && !wp_next_scheduled('yatoon_run_notification_jobs')) {
        wp_schedule_single_event(max(time() + 30, strtotime($next . ' UTC')), 'yatoon_run_notification_jobs');
    }
}

function yatoon_deliver_order_notification_base($order, $channel) {
    if (in_array($channel,array('cancelled_email','cancelled_restaurant'),true)) {
        $to = $channel === 'cancelled_email' ? $order->customer_email : yatoon_setting('restaurant_email','');
        if (!$to || ($channel === 'cancelled_email' && !yatoon_setting('email_enabled',1))) { return true; }
        if ($channel === 'cancelled_email') {
            $business = yatoon_order_business($order);
            /* translators: %s: customer name. */
            $greeting = sprintf(__('Hi %s,', 'yatoon-menu-online-ordering'), $order->customer_name);
            /* translators: 1: order number, 2: restaurant name. */
            $text = sprintf(__('Your order #%1$s at %2$s has been cancelled. If you have any questions, please contact the restaurant.', 'yatoon-menu-online-ordering'), $order->order_number, $business['name']);
            /* translators: %s: order number. */
            return yatoon_send_branded_email($to, $business['name'] . ' — ' . sprintf(__('Order #%s cancelled', 'yatoon-menu-online-ordering'), $order->order_number), array(
                'order' => $order, 'business' => $business, 'heading' => __('Order cancelled', 'yatoon-menu-online-ordering'),
                'text' => $greeting . "\n\n" . $text, 'tracking_url' => yatoon_order_tracking_url($order->order_number, $order->tracking_token),
            ));
        }
        /* translators: 1: order number, 2: order tracking link. */
        $message = sprintf(__('Order #%1$s has been cancelled. %2$s', 'yatoon-menu-online-ordering'), $order->order_number, yatoon_order_tracking_url($order->order_number,$order->tracking_token));
        /* translators: %s: order number. */
        return wp_mail($to,sprintf(__('Order #%s cancelled', 'yatoon-menu-online-ordering'),$order->order_number),$message);
    }

    if(strpos($channel,'status_')===0||$channel==='eta_update'){return yatoon_deliver_workflow_email($order,$channel);}
    if ($order->status === 'cancelled') { return true; }
    $items = yatoon_render_items_text($order->items,yatoon_order_currency($order));
    if ($channel === 'customer_email') {
        if (!yatoon_setting('email_enabled', 1) || !$order->customer_email) { return true; }
        if ($order->status === 'payment_attention') {
            return yatoon_send_branded_email($order->customer_email, __( 'Payment received — please contact the restaurant', 'yatoon-menu-online-ordering' ), array(
                'order' => $order, 'heading' => __( 'Payment received', 'yatoon-menu-online-ordering' ),
                /* translators: %s: order number. */
                'text' => sprintf( __( 'Your payment for order #%s was received, but this order needs restaurant review. Please do not pay again.', 'yatoon-menu-online-ordering' ), $order->order_number ),
                'tracking_url' => yatoon_order_tracking_url($order->order_number, $order->tracking_token),
            ));
        }
        return yatoon_send_confirmation_email($order->customer_email, $order->customer_name, $order->order_number, $items,
            ['subtotal'=>$order->subtotal,'discount'=>$order->discount_total,'tax'=>$order->tax_total,'tip'=>$order->tip_total,'service'=>$order->service_total,'total'=>$order->total,'currency'=>yatoon_order_currency($order)],
            yatoon_setting('restaurant_name', __( 'Restaurant', 'yatoon-menu-online-ordering' )), yatoon_fulfillment_label($order->fulfillment_type), yatoon_format_datetime($order->pickup_slot, array('locale' => yatoon_order_display_locale($order))), $order->order_meta['delivery_address'] ?? '');
    }
    if ($channel === 'restaurant_email') {
        if (!yatoon_setting('restaurant_email', '')) { return true; }
        return yatoon_send_restaurant_notification($order, $items);
    }
    return function_exists('yatoon_deliver_premium_notification') ? yatoon_deliver_premium_notification($order, $channel, $items) : true;
}

function yatoon_currency_supported($code) {
    return in_array($code,explode(' ','USD EUR GBP CAD AUD NZD CHF CNY HKD SGD JPY KRW TWD INR IDR MYR PHP THB VND AED SAR QAR ILS NOK SEK DKK PLN CZK HUF RON BGN TRY ZAR BRL MXN ARS CLP COP PEN CRC UYU BDT PKR LKR NPR EGP MAD KES TZS UGX BIF DJF GNF KMF MGA PYG RWF VUV XAF XOF XPF'),true);
}

add_action('admin_notices','yatoon_order_delivery_notice');
function yatoon_order_delivery_notice() {
    if (!yatoon_menu_can_manage_orders() || strpos(sanitize_key(wp_unslash($_GET['page'] ?? '')),'yatoon-menu') !== 0) { return; } // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin page detection.
    global $wpdb;
    $attention = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}yatoon_menu_orders WHERE status='payment_attention'");
    $failed = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}yatoon_notification_jobs WHERE state='failed'");
    if ($attention || $failed) { echo '<div class="notice notice-error"><p>'.esc_html(sprintf('%d paid orders need review; %d notifications failed after retries. Check Orders and your email/print/SMS settings.',$attention,$failed)).'</p></div>'; }
}

/** Currency is frozen on each new order, independent of later restaurant settings. */
function yatoon_order_currency($order) {
    $meta = is_object($order) ? $order->order_meta : ($order['order_meta'] ?? []);
    if (is_string($meta)) { $meta = json_decode($meta,true); }
    return strtoupper($meta['currency'] ?? yatoon_currency_code());
}
