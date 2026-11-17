<?php
/** Shared merchant identity and order details for customer emails, receipts and printer integrations. */
defined('ABSPATH') || exit;

function yatoon_receipt_business($location_key = '') {
    $locations = yatoon_parse_locations();
    $location = $locations[$location_key] ?? array();
    return array(
        'name' => (string) yatoon_setting('restaurant_name', get_bloginfo('name')),
        'location' => count($locations) > 1 ? (string) ($location['name'] ?? '') : '',
        'address' => (string) (trim((string) ($location['address'] ?? '')) !== '' ? $location['address'] : yatoon_setting('restaurant_address', '')),
        'phone' => (string) (!empty($location['phone']) ? $location['phone'] : yatoon_setting('restaurant_phone', '')),
        'website' => esc_url_raw(!empty($location['website']) ? $location['website'] : (yatoon_setting('restaurant_website', '') ?: home_url('/')), array('https', 'http')),
        'logo' => function_exists('yatoon_menu_restaurant_logo_url') ? yatoon_menu_restaurant_logo_url() : '',
        'yelp' => esc_url_raw(yatoon_setting('restaurant_yelp_url', ''), array('https', 'http')),
    );
}

function yatoon_order_business($order) {
    $meta = is_array($order->order_meta ?? null) ? $order->order_meta : (array) json_decode((string) ($order->order_meta ?? ''), true);
    return !empty($meta['receipt_business']) && is_array($meta['receipt_business']) ? $meta['receipt_business'] : yatoon_receipt_business($meta['location_key'] ?? '');
}

function yatoon_receipt_datetime($value, $utc = false, $locale = '') {
    if (!$value) { return ''; }
    return yatoon_format_datetime($value, array('utc' => $utc, 'locale' => $locale ?: get_locale()));
}

function yatoon_receipt_payment_label($order) {
    $labels = array('paid' => __('Paid', 'yatoon-menu-online-ordering'), 'partially_refunded' => __('Partially refunded', 'yatoon-menu-online-ordering'), 'refunded' => __('Refunded', 'yatoon-menu-online-ordering'), 'failed' => __('Payment failed', 'yatoon-menu-online-ordering'), 'disputed' => __('Disputed', 'yatoon-menu-online-ordering'), 'chargeback' => __('Chargeback', 'yatoon-menu-online-ordering'));
    if (isset($labels[$order->payment_status])) { return $labels[$order->payment_status]; }
    return in_array($order->payment_method, array('cash', 'manual'), true) ? __('Pay at restaurant', 'yatoon-menu-online-ordering') : __('Payment pending', 'yatoon-menu-online-ordering');
}

function yatoon_receipt_totals($order, $money = null) {
    $currency = yatoon_order_currency($order);
    $fmt = is_callable($money) ? $money : 'yatoon_receipt_money_label';
    $lines = array(__('Subtotal', 'yatoon-menu-online-ordering') => call_user_func($fmt, $order->subtotal, $currency));
    if ((float) $order->discount_total) { $lines[__('Discount', 'yatoon-menu-online-ordering')] = '-' . call_user_func($fmt, $order->discount_total, $currency); }
    $fees = yatoon_order_fee_breakdown($order);
    if ($fees['delivery'] > 0) { $lines[__('Delivery fee', 'yatoon-menu-online-ordering')] = call_user_func($fmt, $fees['delivery'], $currency); }
    if ($fees['service'] > 0) { $lines[__('Service fee', 'yatoon-menu-online-ordering')] = call_user_func($fmt, $fees['service'], $currency); }
    if (yatoon_order_tax_inclusive($order)) {
        if ((float) $order->tax_total > 0) { $lines[yatoon_tax_line_label(true)] = call_user_func($fmt, $order->tax_total, $currency); }
    } else {
        $lines[__('Tax', 'yatoon-menu-online-ordering')] = call_user_func($fmt, $order->tax_total, $currency);
    }
    if ((float) $order->tip_total) { $lines[__('Tip', 'yatoon-menu-online-ordering')] = call_user_func($fmt, $order->tip_total, $currency); }
    $gift = (float) (yatoon_order_meta_of($order)['gift_card']['amount'] ?? 0);
    if ($gift > 0) { $lines[__('Gift card', 'yatoon-menu-online-ordering')] = '-' . call_user_func($fmt, $gift, $currency); }
    $lines[__('Total', 'yatoon-menu-online-ordering')] = call_user_func($fmt, $order->total, $currency);
    if (yatoon_order_tax_inclusive($order) && isset($lines[yatoon_tax_line_label(true)])) {
        // "Includes tax" reads as part of the total, so list it last.
        $included = $lines[yatoon_tax_line_label(true)];
        unset($lines[yatoon_tax_line_label(true)]);
        $lines[yatoon_tax_line_label(true)] = $included;
    }
    return $lines;
}

function yatoon_receipt_modifier_text($group, $customer = true) {
    $names = array();
    foreach ((array)($group['options'] ?? array()) as $option) { $names[] = $customer ? ($option['display_name'] ?? $option['name'] ?? '') : ($option['name'] ?? ''); }
    return ($customer ? ($group['display_group'] ?? $group['group'] ?? '') : ($group['group'] ?? '')) . ': ' . implode(', ', $names);
}

function yatoon_order_receipt_text($order, $customer = true) {
    $business = yatoon_order_business($order);
    $lines = array();
    foreach (array('name', 'location', 'address', 'phone', 'website') as $field) { if (!empty($business[$field])) { $lines[] = $business[$field]; } }
    $lines[] = ''; $lines[] = __('Order #', 'yatoon-menu-online-ordering') . $order->order_number;
    $lines[] = yatoon_receipt_datetime($order->created_at, true, yatoon_order_display_locale($order));
    $lines[] = yatoon_fulfillment_label($order->fulfillment_type) . ': ' . yatoon_receipt_datetime($order->pickup_slot, false, yatoon_order_display_locale($order));
    $lines[] = __('Payment', 'yatoon-menu-online-ordering') . ': ' . yatoon_receipt_payment_label($order);
    $lines[] = '';
    foreach ((array) $order->items as $item) {
        $lines[] = (int) $item['qty'] . ' × ' . ($customer ? ($item['display_name'] ?? $item['name'] ?? '') : ($item['name'] ?? '')) . ' — ' . yatoon_receipt_money_label($item['line_total'] ?? 0, yatoon_order_currency($order));
        foreach ((array) ($item['modifiers'] ?? array()) as $group) { $lines[] = '  ' . yatoon_receipt_modifier_text($group, $customer); }
        if (!empty($item['special_instructions'])) { $lines[] = '  ' . $item['special_instructions']; }
    }
    $lines[] = '';
    foreach (yatoon_receipt_totals($order) as $label => $amount) { $lines[] = $label . ': ' . $amount; }
    if (!empty($order->order_meta['delivery_address'])) { $lines[] = __('Delivery address', 'yatoon-menu-online-ordering') . ': ' . $order->order_meta['delivery_address']; }
    if (!empty($order->order_meta['table_label'])) { $lines[] = __('Table', 'yatoon-menu-online-ordering') . ': ' . $order->order_meta['table_label']; }
    if (!empty($order->notes)) { $lines[] = __('Notes', 'yatoon-menu-online-ordering') . ': ' . $order->notes; }
    return implode("\n", $lines);
}

/** Returns escaped HTML, with separate customer and large-type kitchen views. */
function yatoon_render_order_receipt($order, $kitchen = false, $sequence = 1) {
    $business = yatoon_order_business($order);
    ob_start(); ?>
<!doctype html><html><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title><?php echo esc_html($business['name'] . ' #' . $order->order_number); ?></title>
<style>body{font:14px Arial,sans-serif;margin:0;padding:18px;color:#111}.ticket{width:100%;max-width:360px;margin:0 auto;overflow-wrap:anywhere}.merchant{text-align:center;margin-bottom:16px}.merchant h2{font-size:22px;margin:8px 0}.merchant img{max-width:120px;max-height:64px;object-fit:contain}.merchant div{margin:4px 0;white-space:pre-line}h1{font-size:28px;margin:12px 0 8px}.meta{border-block:1px dashed #999;padding:10px 0;margin:10px 0}.row{display:flex;justify-content:space-between;align-items:flex-start;gap:12px;margin:7px 0}.row>strong{min-width:0}.amount{white-space:nowrap;flex-shrink:0}.item{border-bottom:1px solid #ddd;padding:8px 0;break-inside:avoid}.mods{font-size:12px;margin-top:5px;white-space:pre-line}.total{border-top:1px dashed #999;font-size:20px;font-weight:700;padding-top:10px}.footer{text-align:center;margin-top:18px}.kitchen .item{font-size:20px}.kitchen .mods{font-size:17px}.print-tools{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:16px}@media print{.print-tools{display:none}body{padding:0}.ticket{max-width:360px}}@page{margin:10mm}</style></head>
<body onload="window.print()"><main class="ticket <?php echo $kitchen ? 'kitchen' : 'receipt'; ?>"><div class="print-tools"><button type="button" onclick="window.print()"><?php esc_html_e('Print', 'yatoon-menu-online-ordering'); ?></button><button type="button" onclick="var u=new URL(location.href);u.searchParams.set('ticket',u.searchParams.get('ticket')==='kitchen'?'receipt':'kitchen');location.href=u.href"><?php echo esc_html($kitchen ? __('Customer receipt', 'yatoon-menu-online-ordering') : __('Kitchen ticket', 'yatoon-menu-online-ordering')); ?></button></div>
<?php if ($sequence > 1) : ?><strong><?php esc_html_e('COPY / REPRINT', 'yatoon-menu-online-ordering'); ?></strong><?php endif; ?>
<header class="merchant"><?php if (!$kitchen && !empty($business['logo'])) : ?><img src="<?php echo esc_url($business['logo']); ?>" alt=""><?php endif; ?><h2><?php echo esc_html($business['name']); ?></h2><?php if ($kitchen) : ?><div><?php echo esc_html($business['location'] ?? ''); ?></div><?php else : foreach (array('location', 'address', 'phone', 'website') as $field) : if (!empty($business[$field])) : ?><div><?php echo esc_html($business[$field]); ?></div><?php endif; endforeach; endif; ?></header>
<h1>#<?php echo esc_html($order->order_number); ?></h1><div><?php echo esc_html(yatoon_receipt_datetime($order->created_at, true)); ?></div>
<section class="meta"><div><strong><?php echo esc_html($order->customer_name); ?></strong></div><div><?php echo esc_html(yatoon_fulfillment_label($order->fulfillment_type) . ' | ' . yatoon_receipt_datetime($order->pickup_slot)); ?></div><?php if (!$kitchen) : ?><div><?php echo esc_html(yatoon_receipt_payment_label($order)); ?></div><?php endif; ?><?php foreach (array('table_label', 'delivery_address') as $field) : if (!empty($order->order_meta[$field])) : ?><div><?php echo esc_html($order->order_meta[$field]); ?></div><?php endif; endforeach; ?><?php if ($order->notes) : ?><div><strong><?php echo esc_html($order->notes); ?></strong></div><?php endif; ?></section>
<?php foreach ((array) $order->items as $item) : ?><section class="item"><div class="row"><strong><?php echo esc_html((int) $item['qty'] . ' × ' . ($kitchen ? $item['name'] : ($item['display_name'] ?? $item['name']))); ?></strong><?php if (!$kitchen) : ?><span class="amount"><?php echo esc_html(yatoon_receipt_money_label($item['line_total'] ?? 0, yatoon_order_currency($order))); ?></span><?php endif; ?></div><?php foreach ((array) ($item['modifiers'] ?? array()) as $group) : ?><div class="mods"><?php echo esc_html(yatoon_receipt_modifier_text($group, !$kitchen)); ?></div><?php endforeach; ?><?php if (!empty($item['special_instructions'])) : ?><div class="mods"><strong><?php echo esc_html($item['special_instructions']); ?></strong></div><?php endif; ?></section><?php endforeach; ?>
<?php if (!$kitchen) : foreach (yatoon_receipt_totals($order) as $label => $amount) : ?><div class="row <?php echo $label === __('Total', 'yatoon-menu-online-ordering') ? 'total' : ''; ?>"><span><?php echo esc_html($label); ?></span><span class="amount"><?php echo esc_html($amount); ?></span></div><?php endforeach; ?><footer class="footer"><?php esc_html_e('Thank you for your order!', 'yatoon-menu-online-ordering'); ?><?php if (!empty($business['yelp'])) : ?><div><?php echo esc_html(__('Find us on Yelp', 'yatoon-menu-online-ordering') . ': ' . $business['yelp']); ?></div><?php endif; ?></footer><?php endif; ?>
</main></body></html>
<?php return ob_get_clean();
}

function yatoon_receipt_money_label($amount, $currency = '') {
    return number_format_i18n((float)$amount, yatoon_currency_decimals($currency)) . ' ' . $currency;
}
