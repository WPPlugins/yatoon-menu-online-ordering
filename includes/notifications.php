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

    $address   = yatoon_setting( 'restaurant_address', '' );
    $phone     = yatoon_setting( 'restaurant_phone', '' );
    $footer    = yatoon_setting( 'email_footer', '' );

    $default_subject = 'Your Order #{order_number} is Confirmed!';
    $default_body    = "Hi {customer_name},\n\nThank you for your order!\n\n"
        . "Order #: {order_number}\n"
        . "Items:\n{items}\n\n"
        . "Subtotal: {subtotal}\n"
        . "Discount: {discount}\n"
        . "Tax:      {tax}\n"
        . "Tip:      {tip}\n"
        . "Total:    {total}\n\n"
        . "Service:  {fulfillment_label}\n"
        . "When:     {pickup_time}\n"
        . "{delivery_line}"
        . "\n{restaurant_name}\n{restaurant_address}\n{restaurant_phone}\n\n"
        . "{status_line}"
        . "We'll notify you by email when your order status changes.\n\nThank you!";

    $delivery_line = $delivery_address
        ? "Delivery to: {$delivery_address}\n"
        : '';
    $tracking_url = yatoon_order_tracking_url( $order_number );
    $status_line = $tracking_url
        ? "Track your order: {$tracking_url}\n\n"
        : '';

    $vars = [
        '{customer_name}'      => $name,
        '{order_number}'       => $order_number,
        '{items}'              => $items_text,
        '{subtotal}'           => '$' . number_format( (float)( $totals['subtotal'] ?? 0 ), 2 ),
        '{discount}'           => '$' . number_format( (float)( $totals['discount'] ?? 0 ), 2 ),
        '{tax}'                => '$' . number_format( (float)( $totals['tax'] ?? 0 ), 2 ),
        '{tip}'                => '$' . number_format( (float)( $totals['tip'] ?? 0 ), 2 ),
        '{total}'              => '$' . number_format( (float)( $totals['total'] ?? 0 ), 2 ),
        '{pickup_time}'        => $pickup_time,
        '{fulfillment_label}'  => $fulfillment_label,
        '{delivery_line}'      => $delivery_line,
        '{status_line}'        => $status_line,
        '{restaurant_name}'    => $restaurant_name,
        '{restaurant_address}' => $address ?: '(address not set)',
        '{restaurant_phone}'   => $phone   ?: '(phone not set)',
    ];

    $subject_tpl = yatoon_setting( 'email_subject', $default_subject );
    $body_tpl    = yatoon_setting( 'email_body',    $default_body );

    $subject = yatoon_fill_template( $subject_tpl, $vars );
    $body    = yatoon_fill_template( $body_tpl,    $vars );
    if ( $footer ) $body .= "\n\n---\n{$footer}";

    return wp_mail( $to, $subject, $body );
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
    $name = $order->customer_name  ?? 'Customer';
    $num  = $order->order_number   ?? '';
    $rest = yatoon_setting( 'restaurant_name', 'Restaurant' );

    if ( ! $num ) return false;

    $tracking_url = yatoon_order_tracking_url( $num, $order->tracking_token ?? '' );
    $track_line = $tracking_url
        ? "\nTrack your order: {$tracking_url}"
        : '';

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
    $body   = $messages[ $status ]['body'];
    if ( $footer ) $body .= "\n\n---\n{$footer}";

    $sent = $to ? wp_mail( $to, $messages[ $status ]['subject'], $body ) : false;

    // Pro: also SMS
    if ( yatoon_setting( 'sms_enabled', 0 ) && ! empty( $order->customer_phone ) ) {
        $sms_map = [
            'preparing' => "Hi {$name}! Your order #{$num} at {$rest} is being prepared.",
            'ready'     => "Hi {$name}! Your order #{$num} at {$rest} is ready.",
            'done'      => "Thanks {$name}! Your order #{$num} at {$rest} is complete. Enjoy!",
        ];
        yatoon_send_sms( $order->customer_phone, $sms_map[ $status ] ?? '' );
    }

    return $sent;
}

// ── Restaurant new-order notification ─────────────────────────────────────────

function yatoon_send_restaurant_notification( $order, $items_text ) {
    $email = yatoon_setting( 'restaurant_email', '' );
    if ( ! $email ) return false;

    $restaurant = yatoon_setting( 'restaurant_name', 'Restaurant' );
    $subject    = sprintf( 'New %s Order #%s', ucfirst( $order['fulfillment_type'] ), $order['order_number'] );

    $lines = [
        "New order for {$restaurant}",
        '',
        'Order #:      ' . $order['order_number'],
        'Customer:     ' . $order['customer_name'],
        'Phone:        ' . ( $order['customer_phone'] ?: '(not provided)' ),
        'Email:        ' . ( $order['customer_email'] ?: '(not provided)' ),
        'Fulfillment:  ' . ucfirst( $order['fulfillment_type'] ),
        'When:         ' . ( $order['pickup_slot'] ?: 'ASAP' ),
        'Payment:      ' . ucfirst( $order['payment_method'] ) . ' / ' . ucfirst( $order['payment_status'] ),
    ];

    if ( ! empty( $order['delivery_address'] ) ) {
        $lines[] = 'Deliver to:   ' . $order['delivery_address'];
    }

    $lines = array_merge( $lines, [
        '',
        'Items:',
        $items_text,
        '',
        sprintf( 'Subtotal: $%0.2f', (float) $order['subtotal'] ),
        sprintf( 'Discount: -$%0.2f', (float) $order['discount_total'] ),
        sprintf( 'Tax:      $%0.2f', (float) $order['tax_total'] ),
        sprintf( 'Tip:      $%0.2f', (float) $order['tip_total'] ),
        sprintf( 'Fees:     $%0.2f', (float) $order['service_total'] ),
        sprintf( 'Total:    $%0.2f', (float) $order['total'] ),
        '',
        'Notes: ' . ( $order['notes'] ?: '(none)' ),
        '',
        'Manage: ' . admin_url( 'admin.php?page=yatoon-menu-orders' ),
    ] );

    return wp_mail( $email, $subject, implode( "\n", $lines ) );
}

function yatoon_reservation_vars( $reservation ) {
    return [
        '{reservation_number}' => $reservation->reservation_number ?? '',
        '{customer_name}'      => $reservation->customer_name ?? '',
        '{customer_phone}'     => $reservation->customer_phone ?? '',
        '{customer_email}'     => $reservation->customer_email ?? '',
        '{party_size}'         => (string) ( $reservation->party_size ?? '' ),
        '{reservation_date}'   => $reservation->reservation_date ?? '',
        '{reservation_time}'   => $reservation->reservation_time ?? '',
        '{location_name}'      => $reservation->location_name ?? '',
        '{restaurant_name}'    => yatoon_setting( 'restaurant_name', 'Restaurant' ),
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

    $config = $defaults[ $type ] ?? $defaults['request'];
    $subject = yatoon_setting( 'reservation_' . $type . '_subject', $config['subject'] );
    $body    = yatoon_setting( 'reservation_' . $type . '_body', $config['body'] );
    $vars    = yatoon_reservation_vars( $reservation );
    $footer  = yatoon_setting( 'email_footer', '' );

    $message = yatoon_fill_template( $body, $vars );
    if ( $footer ) {
        $message .= "\n\n---\n{$footer}";
    }

    return wp_mail( $to, yatoon_fill_template( $subject, $vars ), $message );
}

function yatoon_send_cloud_print_order( $order, $items_text ) {
    $webhook = yatoon_setting( 'cloud_print_webhook', '' );
    if ( ! $webhook ) {
        return false;
    }

    $payload = [
        'token'        => yatoon_setting( 'cloud_print_token', '' ),
        'order_number' => $order['order_number'] ?? '',
        'created_at'   => current_time( 'mysql' ),
        'customer'     => [
            'name'  => $order['customer_name'] ?? '',
            'phone' => $order['customer_phone'] ?? '',
            'email' => $order['customer_email'] ?? '',
        ],
        'fulfillment'  => $order['fulfillment_type'] ?? '',
        'pickup_slot'  => $order['pickup_slot'] ?? '',
        'items_text'   => $items_text,
        'total'        => (float) ( $order['total'] ?? 0 ),
        'notes'        => $order['notes'] ?? '',
        'location'     => $order['location_name'] ?? '',
    ];

    $response = wp_remote_post( $webhook, [
        'timeout' => 8,
        'headers' => [ 'Content-Type' => 'application/json' ],
        'body'    => wp_json_encode( $payload ),
    ] );

    return ! is_wp_error( $response );
}

// ── SMS stub (Pro overrides this) ─────────────────────────────────────────────

function yatoon_send_sms( $to, $message ) {
    $callable = apply_filters( 'yatoon_send_sms_callable', null );
    if ( is_callable( $callable ) ) {
        return (bool) call_user_func( $callable, $to, $message );
    }

    return false;
}

// ── Pro: Real Twilio SMS (overrides the free stub above) ──────────────────────
// Re-define only if Pro license is active to avoid fatal on downgrade.
if ( ! function_exists( 'yatoon_send_sms_twilio' ) ) {
    function yatoon_send_sms_twilio( $to, $message ) {
        $sid   = yatoon_setting( 'twilio_sid' );
        $token = yatoon_setting( 'twilio_token' );
        $from  = yatoon_setting( 'twilio_from' );
        if ( ! $sid || ! $token || ! $from ) return false;

        $to = preg_replace( '/[^\d+]/', '', $to );
        if ( strpos( $to, '+' ) !== 0 ) $to = '+1' . $to;

        $response = wp_remote_post(
            "https://api.twilio.com/2010-04-01/Accounts/{$sid}/Messages.json",
            [
                'timeout' => 15,
                'headers' => [ 'Authorization' => 'Basic ' . base64_encode( "{$sid}:{$token}" ), 'Content-Type' => 'application/x-www-form-urlencoded' ],
                'body'    => http_build_query( [ 'From' => $from, 'To' => $to, 'Body' => $message ] ),
            ]
        );
        if ( is_wp_error( $response ) ) { return false; }
        if ( (int) wp_remote_retrieve_response_code( $response ) !== 201 ) { return false; }
        return true;
    }
}

add_filter( 'yatoon_send_sms_callable', function() {
    return function( $to, $message ) {
        if ( ! function_exists( 'yatoon_menu_is_pro' ) || ! yatoon_menu_is_pro() ) return false;
        return yatoon_send_sms_twilio( $to, $message );
    };
} );
