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

/**
 * Render a customer notification inside the shared branded layout (logo, order card, buttons, restaurant details).
 *
 * @param string $text         Plain-text paragraphs.
 * @param string $tracking_url Order tracking link, shown as a button.
 * @param array  $args         Extra arguments for yatoon_email_render().
 * @return string HTML document.
 */
function yatoon_customer_email_html( $text, $tracking_url = '', $args = array() ) {
    return yatoon_email_render( array_merge( (array) $args, array( 'text' => $text, 'tracking_url' => $tracking_url ) ) );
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
        '{delivery_fee}'       => yatoon_money_label($saved_order ? yatoon_order_fee_breakdown($saved_order)['delivery'] : 0,$totals['currency'] ?? ''),
        '{service_fee}'        => yatoon_money_label($saved_order ? yatoon_order_fee_breakdown($saved_order)['service'] : ($totals['service'] ?? 0),$totals['currency'] ?? ''),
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
    if ($saved_order) { $vars['{pickup_time}'] = yatoon_receipt_datetime($saved_order->pickup_slot, false, yatoon_order_display_locale($saved_order)); }
    $subject_tpl = yatoon_setting( 'email_subject', '' ) ?: $default_subject;
    // The order card replaces the plain receipt unless the restaurant wrote its own message.
    $structured = $saved_order && '' === trim( (string) yatoon_setting( 'email_body', '' ) );
    $body_tpl = yatoon_setting( 'email_body', '' ) ?: $default_body;
    if ( $structured ) { $body_tpl = str_replace( "{receipt}\n\n", '', $body_tpl ); }

    $subject = yatoon_fill_template( $subject_tpl, $vars );
    $body    = yatoon_fill_template( $body_tpl,    $vars );
    if (strpos($subject, $restaurant_name) === false) { $subject = $restaurant_name . ' — ' . $subject; }
    if ( $structured ) { $body = str_replace( $vars['{receipt}'], '', $body ); }
    elseif ( strpos( $body_tpl, '{receipt}' ) === false ) { $body .= "\n\n" . $vars['{receipt}']; }

    return yatoon_send_branded_email( $to, $subject, [
        'order'        => $structured ? $saved_order : null,
        'business'     => $business,
        'heading'      => __( 'Order confirmed', 'yatoon-menu-online-ordering' ),
        'text'         => $body,
        'tracking_url' => $tracking_url,
        'preheader'    => $restaurant_name . ' · #' . $order_number,
    ] );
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
    /* translators: %s: customer name. */
    $greeting = sprintf( __( 'Hi %s,', 'yatoon-menu-online-ordering' ), $name );

    $messages = [
        'preparing' => [
            /* translators: %s: order number. */
            'subject' => sprintf( __( 'Order #%s is being prepared', 'yatoon-menu-online-ordering' ), $num ),
            'heading' => __( 'Your order is being prepared', 'yatoon-menu-online-ordering' ),
            /* translators: 1: order number, 2: restaurant name. */
            'body'    => sprintf( __( 'Great news! Your order #%1$s at %2$s is now being prepared. We will let you know when it is ready.', 'yatoon-menu-online-ordering' ), $num, $rest ),
        ],
        'ready' => [
            /* translators: %s: order number. */
            'subject' => sprintf( __( 'Order #%s is ready!', 'yatoon-menu-online-ordering' ), $num ),
            'heading' => __( 'Your order is ready', 'yatoon-menu-online-ordering' ),
            /* translators: 1: order number, 2: restaurant name. */
            'body'    => sprintf( __( 'Your order #%1$s at %2$s is ready. See you soon!', 'yatoon-menu-online-ordering' ), $num, $rest ),
        ],
        'done' => [
            /* translators: %s: order number. */
            'subject' => sprintf( __( 'Thanks for your order #%s!', 'yatoon-menu-online-ordering' ), $num ),
            'heading' => __( 'Order complete', 'yatoon-menu-online-ordering' ),
            /* translators: 1: order number, 2: restaurant name. */
            'body'    => sprintf( __( 'Your order #%1$s at %2$s is complete. We hope you enjoyed it! Come back soon.', 'yatoon-menu-online-ordering' ), $num, $rest ),
        ],
    ];

    if ( ! isset( $messages[ $status ] ) ) return false;

    $sent = $to ? yatoon_send_branded_email( $to, $rest . ' — ' . $messages[ $status ]['subject'], [
        'order'        => $order,
        'business'     => yatoon_order_business( $order ),
        'heading'      => $messages[ $status ]['heading'],
        'text'         => $greeting . "\n\n" . $messages[ $status ]['body'],
        'tracking_url' => $tracking_url,
        'preheader'    => $rest . ' · #' . $num,
    ] ) : false;

    // Pro: also SMS


    return $sent;
}

// ── Restaurant new-order notification ─────────────────────────────────────────

function yatoon_send_restaurant_notification( $order, $items_text ) {
    $email = yatoon_setting( 'restaurant_email', '' );
    if ( ! $email ) return false;

    $order      = is_array( $order ) ? (object) $order : $order;
    $meta       = is_array( $order->order_meta ?? null ) ? $order->order_meta : array();
    $restaurant = yatoon_setting( 'restaurant_name', __( 'Restaurant', 'yatoon-menu-online-ordering' ) );
    $review     = $order->status === 'payment_attention';
    $type       = ucfirst( (string) $order->fulfillment_type );
    $subject    = ( $review ? '[PAYMENT NEEDS REVIEW] ' : '' ) . sprintf( /* translators: 1: order type such as Pickup or Delivery, 2: order number. */ __( 'New %1$s Order #%2$s', 'yatoon-menu-online-ordering' ), $type, $order->order_number );

    $address = trim( (string) ( $order->delivery_address ?? ( $meta['delivery_address'] ?? '' ) ) );
    $phone   = trim( (string) $order->customer_phone );
    $dial    = preg_replace( '/[^0-9+]/', '', $phone );
    $facts   = array( array( __( 'Customer', 'yatoon-menu-online-ordering' ), (string) $order->customer_name ) );
    $facts[] = array( __( 'Phone', 'yatoon-menu-online-ordering' ), '' !== $phone ? $phone : __( '(not provided)', 'yatoon-menu-online-ordering' ), '' !== $dial ? 'tel:' . $dial : '' );
    $facts[] = array( __( 'Email', 'yatoon-menu-online-ordering' ), $order->customer_email ? (string) $order->customer_email : __( '(not provided)', 'yatoon-menu-online-ordering' ), $order->customer_email ? 'mailto:' . $order->customer_email : '' );
    if ( '' !== $address ) {
        $facts[] = array( __( 'Deliver to', 'yatoon-menu-online-ordering' ), $address );
    }

    $secondary = array();
    if ( '' !== $dial ) {
        $secondary[] = array( __( 'Call customer', 'yatoon-menu-online-ordering' ), 'tel:' . $dial );
    }
    if ( '' !== $address ) {
        $secondary[] = array( __( 'Get directions', 'yatoon-menu-online-ordering' ), 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode( $address ) );
    }

    $banner = '';
    if ( $review ) {
        $banner = (string) ( $meta['payment_problem'] ?? $meta['payment_alert'] ?? __( 'Payment needs review before this order is prepared.', 'yatoon-menu-online-ordering' ) );
    }

    $args = array(
        'order'     => $order,
        'heading'   => sprintf( /* translators: %s: order type such as Pickup or Delivery. */ __( 'New %s order', 'yatoon-menu-online-ordering' ), strtolower( $type ) ),
        'text'      => sprintf( /* translators: %s: restaurant name. */ __( 'A new order just came in for %s.', 'yatoon-menu-online-ordering' ), $restaurant ),
        'preheader' => sprintf( '#%s · %s', $order->order_number, yatoon_money_label( $order->total, $meta['currency'] ?? '' ) ),
        'facts'     => $facts,
        'banner'    => $banner,
        'buttons'   => array( array( __( 'Open order', 'yatoon-menu-online-ordering' ), admin_url( 'admin.php?page=yatoon-menu-orders&order_id=' . absint( $order->id ?? 0 ) ) ) ),
        'secondary' => $secondary,
        'customer'  => false,
    );

    return yatoon_send_branded_email( $email, $subject, $args );
}

function yatoon_reservation_vars( $reservation ) {
    $reservation_slot = yatoon_reservation_slot_time( $reservation );
    return [
        '{reservation_manage_url}' => yatoon_reservation_manage_url( $reservation ),
        '{reservation_number}' => $reservation->reservation_number ?? '',
        '{customer_name}'      => $reservation->customer_name ?? '',
        '{customer_phone}'     => $reservation->customer_phone ?? '',
        '{customer_email}'     => $reservation->customer_email ?? '',
        '{party_size}'         => (string) ( $reservation->party_size ?? '' ),
        '{reservation_date}'   => $reservation->reservation_date ?? '',
        '{reservation_time}'   => $reservation_slot ? yatoon_format_datetime( $reservation_slot->getTimestamp(), array( 'time_only' => true ) ) : ( $reservation->reservation_time ?? '' ),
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

    $manage_url = yatoon_reservation_manage_url( $reservation );
    $heading    = yatoon_fill_template( $subject, $vars );
    return yatoon_send_branded_email( $to, $heading, [
        'heading' => $heading,
        'text'    => $message,
        'buttons' => [ [ __( 'Manage reservation', 'yatoon-menu-online-ordering' ), $manage_url ] ],
    ] );
}



// ── SMS stub ─────────────────────────────────────────────────────────────────
// SMS delivery is a Pro feature. This stub keeps the shared call sites safe in
// the free edition, where no SMS channel is ever reachable.
if ( ! function_exists( 'yatoon_send_sms' ) ) {
    function yatoon_send_sms( $to, $message ) {
        return new WP_Error( 'sms_unavailable', __( 'Text messaging is not available in this edition.', 'yatoon-menu-online-ordering' ) );
    }
}


