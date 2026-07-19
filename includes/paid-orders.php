<?php
defined('ABSPATH') || exit;

/**
 * Turn a server-verified gateway payment into one restaurant order.
 * Both the transaction ID and captured amount must come from the provider API,
 * never from the browser.
 */
function yatoon_finalize_verified_paid_order($transaction_id, $payload, $captured_minor, $method, $provider_label) {
    $transaction_id = sanitize_text_field((string) $transaction_id);
    $method          = sanitize_key((string) $method);
    $provider_label  = sanitize_text_field((string) $provider_label);

    if ($transaction_id === '' || !is_array($payload)) {
        return new WP_Error('invalid_paid_order', 'Verified payment data is incomplete.');
    }

    $existing = yatoon_get_order_by_payment_intent($transaction_id);
    if ($existing) {
        return [
            'order_number' => $existing->order_number,
            'total'        => number_format((float) $existing->total, 2),
            'pickup_time'  => $existing->pickup_slot ?: 'ASAP',
            'existing'     => true,
        ];
    }

    $items  = $payload['items'] ?? [];
    $totals = isset($payload['totals']) && is_array($payload['totals'])
        ? $payload['totals']
        : yatoon_calculate_totals($items, $payload['coupon_code'] ?? '', 0, $payload['fulfillment_type'] ?? 'pickup');
    if (is_wp_error($totals)) {
        yatoon_delete_pending_payment_payload($transaction_id);
        return $totals;
    }

    $expected_minor = (int) round(((float) $totals['total']) * 100);
    if ($expected_minor !== (int) $captured_minor) {
        yatoon_delete_pending_payment_payload($transaction_id);
        return new WP_Error('amount_mismatch', 'The paid amount does not match the server-calculated order total.');
    }

    global $wpdb;
    $order_number     = yatoon_generate_unique_order_number();
    $tracking_token   = yatoon_generate_tracking_token();
    $current_customer = get_current_user_id();
    $fulfillment_type = sanitize_key($payload['fulfillment_type'] ?? 'pickup');
    $fulfillment      = yatoon_fulfillment_label($fulfillment_type);
    $restaurant_name  = yatoon_setting('restaurant_name', 'Yatoon');
    $location         = yatoon_setting('location_name', $restaurant_name);
    $meta             = is_array($payload['meta'] ?? null) ? $payload['meta'] : [];
    $pickup_time      = sanitize_text_field($payload['pickup_time'] ?? 'ASAP');
    $notes            = sprintf(
        '[%s: %s] [Paid via %s: %s] %s',
        $fulfillment,
        $pickup_time ?: 'ASAP',
        $provider_label,
        $transaction_id,
        $payload['notes'] ?? ''
    );

    $stock_result = yatoon_reserve_stock_for_order($items);
    if (is_wp_error($stock_result)) {
        return $stock_result;
    }

    $wpdb->insert(
        $wpdb->prefix . 'yatoon_orders',
        [
            'order_number'      => $order_number,
            'customer_name'     => sanitize_text_field($payload['customer_name'] ?? ''),
            'customer_phone'    => sanitize_text_field($payload['customer_phone'] ?? ''),
            'customer_email'    => sanitize_email($payload['customer_email'] ?? ''),
            'items_json'        => wp_json_encode($items),
            'subtotal'          => (float) $totals['subtotal'],
            'discount_total'    => (float) $totals['discount'],
            'tax_total'         => (float) $totals['tax'],
            'tip_total'         => (float) $totals['tip'],
            'service_total'     => (float) $totals['service'],
            'total'             => (float) $totals['total'],
            'notes'             => trim($notes),
            'fulfillment_type'  => $fulfillment_type,
            'pickup_slot'       => $pickup_time,
            'status'            => 'new',
            'customer_id'       => $current_customer ?: null,
            'payment_method'    => $method,
            'payment_status'    => 'paid',
            'payment_intent_id' => $transaction_id,
            'coupon_code'       => sanitize_text_field($payload['coupon_code'] ?? ''),
            'tracking_token'    => $tracking_token,
            'location_name'     => $meta['location_name'] ?? $location,
            'order_meta'        => wp_json_encode(array_merge($meta, [
                'payment_provider'       => strtolower($provider_label),
                'provider_transaction_id'=> $transaction_id,
            ])),
        ]
    );

    if (!$wpdb->insert_id) {
        yatoon_restore_stock_for_order($items);
        return new WP_Error('order_insert_failed', 'Payment succeeded, but the order could not be created. Please contact the restaurant.');
    }

    $email      = sanitize_email($payload['customer_email'] ?? '');
    $items_text = yatoon_render_items_text($items);
    if (function_exists('yatoon_clear_order_slot_capacity_cache')) {
        yatoon_clear_order_slot_capacity_cache($pickup_time);
    }
    if (function_exists('yatoon_after_order_created')) {
        yatoon_after_order_created((int) $wpdb->insert_id, (float) $totals['total'], $current_customer ?: 0);
    }
    if (yatoon_setting('email_enabled', 1) && $email) {
        yatoon_send_confirmation_email($email, $payload['customer_name'], $order_number, $items_text, $totals, $restaurant_name, $fulfillment, $pickup_time);
    }

    $rest_email = yatoon_setting('restaurant_email', '');
    if ($rest_email) {
        $money = function_exists('yatoon_frontend_money')
            ? yatoon_frontend_money((float) $totals['total'])
            : number_format((float) $totals['total'], 2) . ' ' . yatoon_setting('currency_code', 'USD');
        wp_mail(
            $rest_email,
            sprintf('Paid Order #%s - %s', $order_number, $payload['customer_name']),
            sprintf(
                "PAID order!\n\nOrder: #%s\nCustomer: %s\nPhone: %s\nFulfillment: %s\nRequested Time: %s\n\nItems:\n%s\n\nTotal: %s\n\n%s transaction: %s\n\nManage: %s",
                $order_number,
                $payload['customer_name'],
                $payload['customer_phone'] ?: '(not provided)',
                $fulfillment,
                $pickup_time,
                $items_text,
                $money,
                $provider_label,
                $transaction_id,
                admin_url('admin.php?page=yatoon-menu-orders')
            )
        );
    }

    yatoon_delete_pending_payment_payload($transaction_id);

    return [
        'order_number' => $order_number,
        'total'        => number_format((float) $totals['total'], 2),
        'pickup_time'  => $pickup_time,
        'fulfillment'  => $fulfillment,
        'email'        => (bool) ($email && yatoon_setting('email_enabled', 1)),
        'status_url'   => function_exists('yatoon_order_tracking_url') ? yatoon_order_tracking_url($order_number, $tracking_token) : '',
        'tracking_key' => $tracking_token,
        'existing'     => false,
    ];
}
