<?php
/**
 * Yatoon Menu – Notifications
 *
 * Email notifications for customers (order confirmed + each status change)
 * and restaurant staff (new order alert).
 * Pro version adds Twilio SMS on top of every email trigger.
 */
defined( 'ABSPATH' ) || exit;

add_filter( 'wp_mail_from',      'yatoon_mail_from' );
add_filter( 'wp_mail_from_name', 'yatoon_mail_from_name' );

function yatoon_mail_from( $email ) {
    $c = yatoon_setting( 'email_from_addr', '' );
    return $c ?: $email;
}
function yatoon_mail_from_name( $name ) {
    $c = yatoon_setting( 'email_from_name', '' );
    return $c ?: $name;
}

// ── Shared placeholder replacer ───────────────────────────────────────────────

function yatoon_fill_template( $tpl, $vars ) {
    return str_replace( array_keys( $vars ), array_values( $vars ), $tpl );
}

/** Render a customer notification as a compact HTML email with a prominent,
 * tap-friendly tracking button and a visible copyable URL fallback. */
function yatoon_customer_email_html( $text, $tracking_url = '' ) {
    $marker = '[[YATOON_ORDER_TRACKING_CTA]]';
    $cta = '';
    if ( $tracking_url ) {
        $safe_url = esc_url( $tracking_url );
        $cta = '<div style="margin:24px 0 8px"><a href="' . $safe_url . '" style="display:inline-block;background:#171717;color:#ffffff;text-decoration:none;font-family:Arial,sans-serif;font-size:16px;font-weight:700;line-height:20px;padding:14px 24px;border-radius:8px">' . esc_html__( 'Track your order', 'yatoon-menu-online-ordering' ) . '</a></div>'
            . '<p style="margin:8px 0 0;color:#666666;font-family:Arial,sans-serif;font-size:13px;line-height:20px"><a href="' . $safe_url . '" style="color:#555555;word-break:break-all">' . esc_html( $tracking_url ) . '</a></p>';
    }
    $escaped = nl2br( esc_html( $text ), false );
    $escaped = str_replace( $marker, $cta, $escaped );
    return '<!doctype html><html><body style="margin:0;padding:24px;background:#f6f7f8;color:#202124;font-family:Arial,sans-serif;font-size:15px;line-height:1.6"><div style="max-width:600px;margin:0 auto;padding:24px;background:#ffffff;border:1px solid #e5e7eb;border-radius:12px">' . $escaped . '</div></body></html>';
}

function yatoon_order_tracking_url( $order_number, $tracking_token = '' ) {
    $status_url = yatoon_setting( 'order_status_page_url', '' );
    if ( ! $status_url && function_exists( 'yatoon_ordering_page_url' ) ) {
        // Falls back to the ordering page itself (which renders the tracking
        // view when ?order= is present) rather than returning an empty link
        // when the Setup Wizard's dedicated status page was never created.
        $status_url = yatoon_ordering_page_url();
    }
    if ( ! $status_url ) {
        return '';
    }

    if ( ! $tracking_token && function_exists( 'yatoon_get_order_by_number' ) ) {
        $order = yatoon_get_order_by_number( $order_number );
        $tracking_token = $order->tracking_token ?? '';
    }

    $args = [ 'order' => $order_number ];
    if ( $tracking_token ) {
        $args['key'] = $tracking_token;
    }

    return add_query_arg( $args, $status_url );
}

// ── Order confirmed (sent immediately after placement) ────────────────────────

function yatoon_send_confirmation_email( $to, $name, $order_number, $items_text, $totals, $restaurant_name, $fulfillment_label, $pickup_time = 'ASAP', $delivery_address = '' ) {
    if ( ! $to ) return false;

    $saved_order = yatoon_get_order_by_number($order_number);
    $business = $saved_order ? yatoon_order_business($saved_order) : yatoon_receipt_business();
    $restaurant_name = $business['name'];
    $address = $business['address'];
    $phone = $business['phone'];
    $footer    = yatoon_setting( 'email_footer', '' );

    $default_subject = __('Your Order #{order_number} is Confirmed!', 'yatoon-menu-online-ordering');
    $default_body = __("Hi {customer_name},\n\nThank you for your order!\n\n{receipt}\n\n{status_line}We will notify you when your order status changes.", 'yatoon-menu-online-ordering');

    $delivery_line = '';
    if ( $delivery_address ) {
        /* translators: %s: delivery address. */
        $delivery_line = sprintf( __( 'Delivery to: %s', 'yatoon-menu-online-ordering' ), $delivery_address ) . "\n";
    }
    $tracking_url = yatoon_order_tracking_url( $order_number );
    $tracking_marker = '[[YATOON_ORDER_TRACKING_CTA]]';
    $status_line = '';
    if ( $tracking_url ) {
        $status_line = "{$tracking_marker}\n\n";
    }

    $vars = [
        '{customer_name}'      => $name,
        '{order_number}'       => $order_number,
        '{items}'              => $items_text,
        '{subtotal}'           => yatoon_money_label($totals['subtotal'] ?? 0,$totals['currency'] ?? ''),
        '{discount}'           => yatoon_money_label($totals['discount'] ?? 0,$totals['currency'] ?? ''),
        '{tax}'                => yatoon_money_label($totals['tax'] ?? 0,$totals['currency'] ?? ''),
        '{tip}'                => yatoon_money_label($totals['tip'] ?? 0,$totals['currency'] ?? ''),
        '{total}'              => yatoon_money_label($totals['total'] ?? 0,$totals['currency'] ?? ''),
        '{pickup_time}'        => $pickup_time,
        '{fulfillment_label}'  => $fulfillment_label,
        '{delivery_line}'      => $delivery_line,
        '{status_line}'        => $status_line,
        '{restaurant_name}'    => $restaurant_name,
        '{restaurant_address}' => $address ?: '(address not set)',
        '{restaurant_phone}'   => $phone   ?: '(phone not set)',
    ];

    $vars['{receipt}'] = $saved_order ? yatoon_order_receipt_text($saved_order) : $restaurant_name . "\n" . $address . "\n" . $phone . "\n" . $business['website'] . "\n" . $items_text;
    $vars['{restaurant_website}'] = $business['website'];
    $vars['{restaurant_address}'] = $address;
    $vars['{restaurant_phone}'] = $phone;
    if ($saved_order) { $vars['{pickup_time}'] = yatoon_receipt_datetime($saved_order->pickup_slot); }
    $subject_tpl = yatoon_setting( 'email_subject', '' ) ?: $default_subject;
    $body_tpl = yatoon_setting( 'email_body', '' ) ?: $default_body;

    $subject = yatoon_fill_template( $subject_tpl, $vars );
    $body    = yatoon_fill_template( $body_tpl,    $vars );
    if (strpos($subject, $restaurant_name) === false) { $subject = $restaurant_name . ' — ' . $subject; }
    if ( strpos( $body_tpl, '{receipt}' ) === false ) { $body .= "\n\n" . $vars['{receipt}']; }
    if ( $tracking_url && strpos( $body_tpl, '{status_line}' ) === false ) { $body .= "\n\n{$tracking_marker}"; }
    if ( $footer ) $body .= "\n\n---\n{$footer}";

    return wp_mail( $to, $subject, yatoon_customer_email_html( $body, $tracking_url ), [ 'Content-Type: text/html; charset=UTF-8' ] );
}

// ── Status-change email to customer ──────────────────────────────────────────

/**
 * Send a customer email whenever an order status changes.
 * Called from yatoon_ajax_update_order_status() in ajax.php.
 *
 * @param  object  $order   Full order row from DB (with ->items decoded).
 * @param  string  $status  New status: preparing | ready | done.
 */
function yatoon_send_status_email( $order, $status ) {
    $to   = $order->customer_email ?? '';
    $name = $order->customer_name  ?? __( 'Customer', 'yatoon-menu-online-ordering' );
    $num  = $order->order_number   ?? '';
    $rest = yatoon_order_business($order)['name'];

    if ( ! $num ) return false;

    $tracking_url = yatoon_order_tracking_url( $num, $order->tracking_token ?? '' );
    $track_line = $tracking_url ? "\n[[YATOON_ORDER_TRACKING_CTA]]" : '';

    $messages = [
        'preparing' => [
            'subject' => "Order #{$num} is being prepared",
            'body'    => "Hi {$name},\n\nGreat news! Your order #{$num} at {$rest} is now being prepared.\n\nWe'll let you know when it's ready.{$track_line}\n\nThank you!",
        ],
        'ready' => [
            'subject' => "Order #{$num} is ready!",
            'body'    => "Hi {$name},\n\nYour order #{$num} at {$rest} is ready for pickup / delivery!\n\nSee you soon.{$track_line}\n\nThank you!",
        ],
        'done' => [
            'subject' => "Thanks for your order #{$num}!",
            'body'    => "Hi {$name},\n\nYour order #{$num} at {$rest} is complete. We hope you enjoyed it!\n\nCome back soon.{$track_line}\n\nThank you!",
        ],
    ];

    if ( ! isset( $messages[ $status ] ) ) return false;

    $footer = yatoon_setting( 'email_footer', '' );
    $body   = $messages[ $status ]['body'] . "\n\n" . yatoon_order_receipt_text($order);
    if ( $footer ) $body .= "\n\n---\n{$footer}";

    $sent = $to ? wp_mail( $to, yatoon_order_business($order)['name'] . ' — ' . $messages[ $status ]['subject'], yatoon_customer_email_html( $body, $tracking_url ), [ 'Content-Type: text/html; charset=UTF-8' ] ) : false;

    // Pro: also SMS


    return $sent;
}

// ── Restaurant new-order notification ─────────────────────────────────────────

function yatoon_send_restaurant_notification( $order, $items_text ) {
    $email = yatoon_setting( 'restaurant_email', '' );
    if ( ! $email ) return false;

    $restaurant = yatoon_setting( 'restaurant_name', __( 'Restaurant', 'yatoon-menu-online-ordering' ) );
    $subject    = ($order['status'] === 'payment_attention' ? '[PAYMENT NEEDS REVIEW] ' : '') . sprintf( /* translators: 1: order type such as Pickup or Delivery, 2: order number. */ __( 'New %1$s Order #%2$s', 'yatoon-menu-online-ordering' ), ucfirst( $order['fulfillment_type'] ), $order['order_number'] );

    $lines = [
        "New order for {$restaurant}",
        '',
        __( 'Order #:      ', 'yatoon-menu-online-ordering' ) . $order['order_number'],
        __( 'Review:       ', 'yatoon-menu-online-ordering' ) . ($order['order_meta']['payment_problem'] ?? __( 'None', 'yatoon-menu-online-ordering' )),
        __( 'Customer:     ', 'yatoon-menu-online-ordering' ) . $order['customer_name'],
        __( 'Phone:        ', 'yatoon-menu-online-ordering' ) . ( $order['customer_phone'] ?: '(not provided)' ),
        __( 'Email:        ', 'yatoon-menu-online-ordering' ) . ( $order['customer_email'] ?: '(not provided)' ),
        __( 'Fulfillment:  ', 'yatoon-menu-online-ordering' ) . ucfirst( $order['fulfillment_type'] ),
        __( 'When:         ', 'yatoon-menu-online-ordering' ) . ( $order['pickup_slot'] ?: 'ASAP' ),
        __( 'Payment:      ', 'yatoon-menu-online-ordering' ) . ucfirst( $order['payment_method'] ) . ' / ' . ucfirst( $order['payment_status'] ),
    ];

    if ( ! empty( $order['delivery_address'] ) ) {
        $lines[] = __( 'Deliver to:   ', 'yatoon-menu-online-ordering' ) . $order['delivery_address'];
    }

    $lines = array_merge( $lines, [
        '',
        __( 'Items:', 'yatoon-menu-online-ordering' ),
        $items_text,
        '',
        __( 'Subtotal: ', 'yatoon-menu-online-ordering' ) . yatoon_money_label($order['subtotal'], $order['order_meta']['currency'] ?? ''),
        __( 'Discount: ', 'yatoon-menu-online-ordering' ) . yatoon_money_label($order['discount_total'], $order['order_meta']['currency'] ?? ''),
        __( 'Tax: ', 'yatoon-menu-online-ordering' ) . yatoon_money_label($order['tax_total'], $order['order_meta']['currency'] ?? ''),
        __( 'Tip: ', 'yatoon-menu-online-ordering' ) . yatoon_money_label($order['tip_total'], $order['order_meta']['currency'] ?? ''),
        __( 'Fees: ', 'yatoon-menu-online-ordering' ) . yatoon_money_label($order['service_total'], $order['order_meta']['currency'] ?? ''),
        __( 'Total: ', 'yatoon-menu-online-ordering' ) . yatoon_money_label($order['total'], $order['order_meta']['currency'] ?? ''),
        '',
        __( 'Notes: ', 'yatoon-menu-online-ordering' ) . ( $order['notes'] ?: '(none)' ),
        '',
        __( 'Manage: ', 'yatoon-menu-online-ordering' ) . admin_url( 'admin.php?page=yatoon-menu-orders' ),
    ] );

    return wp_mail( $email, $subject, implode( "\n", $lines ) );
}

function yatoon_reservation_vars( $reservation ) {
    return [
        '{reservation_manage_url}' => yatoon_reservation_manage_url( $reservation ),
        '{reservation_number}' => $reservation->reservation_number ?? '',
        '{customer_name}'      => $reservation->customer_name ?? '',
        '{customer_phone}'     => $reservation->customer_phone ?? '',
        '{customer_email}'     => $reservation->customer_email ?? '',
        '{party_size}'         => (string) ( $reservation->party_size ?? '' ),
        '{reservation_date}'   => $reservation->reservation_date ?? '',
        '{reservation_time}'   => $reservation->reservation_time ?? '',
        '{location_name}'      => $reservation->location_name ?? '',
        '{restaurant_name}'    => yatoon_setting( 'restaurant_name', __( 'Restaurant', 'yatoon-menu-online-ordering' ) ),
        '{restaurant_phone}'   => yatoon_setting( 'restaurant_phone', '' ),
    ];
}

function yatoon_send_reservation_email( $reservation, $type = 'request' ) {
    $to = $reservation->customer_email ?? '';
    if ( ! $to ) {
        return false;
    }

    $defaults = [
        'request' => [
            'subject' => 'Reservation request received #{reservation_number}',
            'body'    => "Hi {customer_name},\n\nWe received your reservation request for {party_size} guests on {reservation_date} at {reservation_time}.\n\nWe will confirm shortly.\n\n{restaurant_name}",
        ],
        'confirm' => [
            'subject' => 'Reservation confirmed #{reservation_number}',
            'body'    => "Hi {customer_name},\n\nYour reservation is confirmed for {party_size} guests on {reservation_date} at {reservation_time}.\n\n{restaurant_name}",
        ],
        'cancel' => [
            'subject' => 'Reservation update #{reservation_number}',
            'body'    => "Hi {customer_name},\n\nYour reservation request #{reservation_number} has been cancelled. Please contact us if you need help.\n\n{restaurant_name}",
        ],
    ];

    $defaults['change'] = ['subject'=>'Reservation time change requested #{reservation_number}','body'=>"Hi {customer_name},\n\nWe received your new time request for {reservation_date} at {reservation_time}. The restaurant will confirm it.\n\n{restaurant_name}"];
    $defaults['expire'] = ['subject'=>'Reservation request expired #{reservation_number}','body'=>"Hi {customer_name},\n\nYour reservation request expired before confirmation and its seats have been released. Please contact us or make a new request.\n\n{restaurant_name}"];
    $defaults['remind'] = ['subject'=>'Reservation reminder #{reservation_number}','body'=>"Hi {customer_name},\n\nWe look forward to welcoming {party_size} guests on {reservation_date} at {reservation_time}.\n\n{restaurant_name}"];
    $config = $defaults[ $type ] ?? $defaults['request'];
    $subject = yatoon_setting( 'reservation_' . $type . '_subject', $config['subject'] );
    $body    = yatoon_setting( 'reservation_' . $type . '_body', $config['body'] );
    if ('' === trim((string)$subject)) { $subject = $config['subject']; }
    if ('' === trim((string)$body)) { $body = $config['body']; }
    $vars    = yatoon_reservation_vars( $reservation );
    $footer  = yatoon_setting( 'email_footer', '' );

    $message = yatoon_fill_template( $body, $vars );
    if ( $footer ) {
        $message .= "\n\n---\n{$footer}";
    }

    $manage_url = yatoon_reservation_manage_url( $reservation );
    if (false === strpos($message,$manage_url)) { $message .= "\n\n" . __('Manage reservation','yatoon-menu-online-ordering') . ': ' . $manage_url; }
    return wp_mail( $to, yatoon_fill_template( $subject, $vars ), $message );
}



// ── SMS stub (Pro overrides this) ─────────────────────────────────────────────



// ── Pro: Real Twilio SMS (overrides the free stub above) ──────────────────────
// Re-define only if Pro license is active to avoid fatal on downgrade.
if ( ! function_exists( 'yatoon_send_sms_twilio' ) ) {
    
}

