<?php
/**
 * Branded HTML layout shared by every email a customer receives: logo, order card, buttons and restaurant details.
 *
 * @package Yatoon_Menu_Online_Ordering
 */
defined( 'ABSPATH' ) || exit;

/**
 * Button colours follow the restaurant's menu accent so the email matches the ordering page.
 *
 * @return string[] Background and text colour.
 */
function yatoon_email_accent() {
	$bg = sanitize_hex_color( (string) yatoon_setting( 'tab_active_bg', '#111111' ) );
	$bg = $bg ? $bg : '#111111';
	$fg = function_exists( 'yatoon_frontend_contrast_color' ) ? sanitize_hex_color( (string) yatoon_frontend_contrast_color( $bg ) ) : '';
	return array( $bg, $fg ? $fg : '#ffffff' );
}

/**
 * One full-width, tap-friendly button (table based so Outlook and Gmail render it the same).
 *
 * @param string   $label   Button text.
 * @param string   $url     Link target.
 * @param bool     $primary Filled accent button when true, outlined when false.
 * @param string[] $accent  Accent background and text colours.
 * @return string
 */
function yatoon_email_button( $label, $url, $primary, $accent ) {
	$bg     = $primary ? $accent[0] : '#ffffff';
	$fg     = $primary ? $accent[1] : '#1f2937';
	$border = $primary ? $accent[0] : '#d1d5db';
	return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr><td align="center" bgcolor="' . esc_attr( $bg ) . '" style="border:1px solid ' . esc_attr( $border ) . ';border-radius:10px">'
		. '<a href="' . esc_url( $url ) . '" style="display:block;padding:14px 16px;font:700 15px/20px Arial,Helvetica,sans-serif;color:' . esc_attr( $fg ) . ';text-decoration:none">' . esc_html( $label ) . '</a></td></tr></table>';
}

/**
 * Call and directions links for a restaurant, as button definitions.
 *
 * @param array $business Receipt business details.
 * @return array[]
 */
function yatoon_email_contact_buttons( $business ) {
	$buttons = array();
	$phone   = preg_replace( '/[^0-9+]/', '', (string) ( $business['phone'] ?? '' ) );
	if ( '' !== $phone ) {
		$buttons[] = array( __( 'Call us', 'yatoon-menu-online-ordering' ), 'tel:' . $phone );
	}
	$address = trim( (string) ( $business['address'] ?? '' ) );
	if ( '' !== $address ) {
		$buttons[] = array( __( 'Get directions', 'yatoon-menu-online-ordering' ), 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode( $address ) );
	}
	return $buttons;
}

/**
 * The order summary card: key facts, items with options, and totals.
 *
 * @param object $order Order row with decoded items.
 * @return string
 */
function yatoon_email_order_html( $order, $customer = true ) {
	$font     = 'font-family:Arial,Helvetica,sans-serif;';
	$currency = yatoon_order_currency( $order );
	$meta     = is_array( $order->order_meta ?? null ) ? $order->order_meta : (array) json_decode( (string) ( $order->order_meta ?? '' ), true );
	$locale   = yatoon_order_display_locale( $order );

	$facts = array();
	if ( ! empty( $order->pickup_slot ) ) {
		$facts[ yatoon_fulfillment_label( $order->fulfillment_type ) ] = yatoon_receipt_datetime( $order->pickup_slot, false, $locale );
	}
	$facts[ __( 'Payment', 'yatoon-menu-online-ordering' ) ] = yatoon_receipt_payment_label( $order );
	if ( ! empty( $meta['delivery_address'] ) ) {
		$facts[ __( 'Delivery address', 'yatoon-menu-online-ordering' ) ] = (string) $meta['delivery_address'];
	}
	if ( ! empty( $meta['table_label'] ) ) {
		$facts[ __( 'Table', 'yatoon-menu-online-ordering' ) ] = (string) $meta['table_label'];
	}

	$html = '<p style="margin:0 0 10px;' . $font . 'font-size:12px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:#6b7280">' . esc_html__( 'Order details', 'yatoon-menu-online-ordering' ) . '</p>';

	$html .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 16px">';
	foreach ( $facts as $label => $value ) {
		$html .= '<tr><td valign="top" style="padding:4px 12px 4px 0;' . $font . 'font-size:14px;line-height:20px;color:#6b7280;white-space:nowrap">' . esc_html( $label ) . '</td>'
			. '<td valign="top" align="right" style="padding:4px 0;' . $font . 'font-size:14px;line-height:20px;color:#111827;font-weight:600">' . esc_html( $value ) . '</td></tr>';
	}
	$html .= '</table>';

	$html .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-top:1px solid #e5e7eb">';
	foreach ( (array) ( $order->items ?? array() ) as $item ) {
		$name = (string) ( $customer ? ( $item['display_name'] ?? $item['name'] ?? '' ) : ( $item['name'] ?? '' ) );
		$sub  = array();
		foreach ( (array) ( $item['modifiers'] ?? array() ) as $group ) {
			$sub[] = yatoon_receipt_modifier_text( $group, $customer );
		}
		if ( ! empty( $item['special_instructions'] ) ) {
			$sub[] = (string) $item['special_instructions'];
		}
		$html .= '<tr><td valign="top" width="34" style="padding:12px 8px 12px 0;border-bottom:1px solid #f1f2f4;' . $font . 'font-size:14px;line-height:20px;font-weight:700;color:#111827">' . (int) ( $item['qty'] ?? 1 ) . '×</td>'
			. '<td valign="top" style="padding:12px 8px 12px 0;border-bottom:1px solid #f1f2f4;' . $font . 'font-size:14px;line-height:20px;color:#111827"><strong>' . esc_html( $name ) . '</strong>';
		foreach ( $sub as $line ) {
			$html .= '<br><span style="font-size:13px;line-height:18px;color:#6b7280">' . esc_html( $line ) . '</span>';
		}
		$html .= '</td><td valign="top" align="right" style="padding:12px 0;border-bottom:1px solid #f1f2f4;' . $font . 'font-size:14px;line-height:20px;color:#111827;white-space:nowrap">' . esc_html( yatoon_money_label( $item['line_total'] ?? 0, $currency ) ) . '</td></tr>';
	}
	$html .= '</table>';

	$total_label = __( 'Total', 'yatoon-menu-online-ordering' );
	$html       .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-top:8px">';
	foreach ( yatoon_receipt_totals( $order, 'yatoon_money_label' ) as $label => $amount ) {
		$is_total = $label === $total_label;
		$weight   = $is_total ? 'font-weight:700;font-size:17px;color:#111827;' : 'font-size:14px;color:#4b5563;';
		$border   = $is_total ? 'border-top:1px solid #e5e7eb;padding-top:12px;' : '';
		$html    .= '<tr><td style="padding:4px 0;' . $border . $font . $weight . 'line-height:22px">' . esc_html( $label ) . '</td>'
			. '<td align="right" style="padding:4px 0;' . $border . $font . $weight . 'line-height:22px;white-space:nowrap">' . esc_html( $amount ) . '</td></tr>';
	}
	$html .= '</table>';

	if ( ! empty( $order->notes ) ) {
		$html .= '<p style="margin:14px 0 0;padding:10px 12px;background:#f9fafb;border-radius:8px;' . $font . 'font-size:13px;line-height:19px;color:#4b5563"><strong>' . esc_html__( 'Notes', 'yatoon-menu-online-ordering' ) . ':</strong> ' . esc_html( (string) $order->notes ) . '</p>';
	}
	return $html;
}

/**
 * Render a complete customer email.
 *
 * Arguments: order (row or null), business (receipt business array), heading, text (plain paragraphs),
 * preheader, tracking_url, buttons (extra [label, url] pairs shown before the contact buttons).
 *
 * @param array $args Email arguments.
 * @return string HTML document.
 */
function yatoon_email_render( $args ) {
	$a        = wp_parse_args(
		$args,
		array(
			'order'        => null,
			'business'     => array(),
			'heading'      => '',
			'text'         => '',
			'preheader'    => '',
			'tracking_url' => '',
			'buttons'      => array(),
			'facts'        => array(),
			'banner'       => '',
			'secondary'    => null,
			'customer'     => true,
		)
	);
	$font     = 'font-family:Arial,Helvetica,sans-serif;';
	$business = $a['business'] ? $a['business'] : ( $a['order'] ? yatoon_order_business( $a['order'] ) : yatoon_receipt_business() );
	$logo     = ! empty( $business['logo'] ) ? $business['logo'] : ( function_exists( 'yatoon_menu_restaurant_logo_url' ) ? yatoon_menu_restaurant_logo_url() : '' );
	$own_logo = '' !== $logo;
	if ( ! $own_logo && function_exists( 'yatoon_share_icon_url' ) ) {
		$logo = yatoon_share_icon_url(); // Site icon, then the bundled Yatoon logo.
	}
	$name     = (string) ( $business['name'] ?? get_bloginfo( 'name' ) );
	$accent   = yatoon_email_accent();

	$name_text = '<span style="' . $font . 'font-size:22px;font-weight:700;color:#111827">' . esc_html( $name ) . '</span>';
	$header    = $logo
		? '<img src="' . esc_url( $logo ) . '" alt="' . esc_attr( $name ) . '" height="56" style="display:block;margin:0 auto;height:56px;width:auto;max-width:220px;border:0">' . ( $own_logo ? '' : '<div style="margin-top:10px">' . $name_text . '</div>' )
		: $name_text;

	$text = str_replace( '[[YATOON_ORDER_TRACKING_CTA]]', '', (string) $a['text'] );
	$body = '';
	foreach ( preg_split( '/\n{2,}/', trim( $text ) ) as $paragraph ) {
		$paragraph = trim( $paragraph );
		if ( '' === $paragraph ) {
			continue;
		}
		$safe  = nl2br( esc_html( $paragraph ), false );
		$safe  = preg_replace( '~(https?://[^\s<]+)~', '<a href="$1" style="color:#2563eb">$1</a>', $safe );
		$body .= '<p style="margin:0 0 14px;' . $font . 'font-size:15px;line-height:23px;color:#374151">' . $safe . '</p>';
	}

	$pill = $a['order'] ? '<p style="margin:0 0 10px"><span style="display:inline-block;padding:4px 12px;border-radius:999px;background:#f3f4f6;' . $font . 'font-size:13px;font-weight:700;color:#374151">' . esc_html__( 'Order #', 'yatoon-menu-online-ordering' ) . esc_html( (string) $a['order']->order_number ) . '</span></p>' : '';
	$h1   = $a['heading'] ? '<h1 style="margin:0 0 14px;' . $font . 'font-size:24px;line-height:30px;font-weight:700;color:#111827">' . esc_html( $a['heading'] ) . '</h1>' : '';

	$card = $a['order'] ? '<div style="margin:22px 0 4px;padding:18px;border:1px solid #e5e7eb;border-radius:12px;background:#ffffff">' . yatoon_email_order_html( $a['order'], $a['customer'] ) . '</div>' : '';

	$facts_card = '';
	if ( $a['facts'] ) {
		$facts_card = '<div style="margin:22px 0 0;padding:18px;border:1px solid #e5e7eb;border-radius:12px;background:#ffffff"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">';
		foreach ( (array) $a['facts'] as $fact ) {
			$value       = esc_html( (string) $fact[1] );
			$value       = ! empty( $fact[2] ) ? '<a href="' . esc_url( $fact[2] ) . '" style="color:#111827;text-decoration:underline">' . $value . '</a>' : $value;
			$facts_card .= '<tr><td valign="top" style="padding:4px 12px 4px 0;' . $font . 'font-size:14px;line-height:20px;color:#6b7280;white-space:nowrap">' . esc_html( (string) $fact[0] ) . '</td>'
				. '<td valign="top" align="right" style="padding:4px 0;' . $font . 'font-size:14px;line-height:20px;color:#111827;font-weight:600">' . $value . '</td></tr>';
		}
		$facts_card .= '</table></div>';
	}
	$banner = '' !== (string) $a['banner'] ? '<div style="margin:18px 0 0;padding:12px 14px;border:1px solid #f5d28a;border-radius:10px;background:#fff7e6;' . $font . 'font-size:14px;line-height:21px;color:#7a4b00">' . esc_html( (string) $a['banner'] ) . '</div>' : '';

	$buttons = array();
	if ( $a['tracking_url'] ) {
		$buttons[] = array( __( 'Track your order', 'yatoon-menu-online-ordering' ), $a['tracking_url'], true );
	}
	foreach ( (array) $a['buttons'] as $extra ) {
		$buttons[] = array( $extra[0], $extra[1], empty( $buttons ) );
	}
	$secondary = array();
	foreach ( null === $a['secondary'] ? yatoon_email_contact_buttons( $business ) : (array) $a['secondary'] as $contact ) {
		$secondary[] = array( $contact[0], $contact[1], false );
	}
	$cta = '';
	foreach ( $buttons as $button ) {
		$cta .= '<div style="margin:0 0 10px">' . yatoon_email_button( $button[0], $button[1], $button[2], $accent ) . '</div>';
	}
	if ( $secondary ) {
		$cta .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>';
		foreach ( $secondary as $i => $button ) {
			$pad  = count( $secondary ) > 1 ? ( 0 === $i ? 'padding-right:5px;' : 'padding-left:5px;' ) : '';
			$cta .= '<td width="' . ( count( $secondary ) > 1 ? '50%' : '100%' ) . '" style="' . $pad . '">' . yatoon_email_button( $button[0], $button[1], false, $accent ) . '</td>';
		}
		$cta .= '</tr></table>';
	}
	$cta = $cta ? '<div style="margin:22px 0 0">' . $cta . '</div>' : '';

	$footer_lines = array();
	if ( ! empty( $business['address'] ) ) {
		$footer_lines[] = esc_html( $business['address'] );
	}
	$contact_line = array();
	if ( ! empty( $business['phone'] ) ) {
		$contact_line[] = '<a href="tel:' . esc_attr( preg_replace( '/[^0-9+]/', '', $business['phone'] ) ) . '" style="color:#6b7280;text-decoration:none">' . esc_html( $business['phone'] ) . '</a>';
	}
	if ( ! empty( $business['website'] ) ) {
		$contact_line[] = '<a href="' . esc_url( $business['website'] ) . '" style="color:#6b7280">' . esc_html( preg_replace( '#^https?://(www\.)?#', '', untrailingslashit( $business['website'] ) ) ) . '</a>';
	}
	if ( $contact_line ) {
		$footer_lines[] = implode( ' &nbsp;·&nbsp; ', $contact_line );
	}
	$custom_footer = trim( (string) yatoon_setting( 'email_footer', '' ) );
	if ( '' !== $custom_footer ) {
		$footer_lines[] = nl2br( esc_html( $custom_footer ), false );
	}
	$footer = '<p style="margin:0 0 6px;' . $font . 'font-size:14px;font-weight:700;color:#374151">' . esc_html( $name ) . '</p>'
		. ( $footer_lines ? '<p style="margin:0;' . $font . 'font-size:13px;line-height:20px;color:#6b7280">' . implode( '<br>', $footer_lines ) . '</p>' : '' );

	$pre = $a['preheader'] ? '<div style="display:none;max-height:0;overflow:hidden;opacity:0;font-size:1px;line-height:1px;color:#f3f4f6">' . esc_html( $a['preheader'] ) . '</div>' : '';

	return '<!doctype html><html lang="' . esc_attr( str_replace( '_', '-', get_locale() ) ) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="color-scheme" content="light"><title>' . esc_html( $name ) . '</title></head>'
		. '<body style="margin:0;padding:0;background:#f3f4f6">' . $pre
		. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#f3f4f6"><tr><td align="center" style="padding:24px 12px">'
		. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:600px">'
		. '<tr><td align="center" style="padding:4px 0 18px">' . $header . '</td></tr>'
		. '<tr><td style="padding:28px 24px;background:#ffffff;border:1px solid #e5e7eb;border-radius:16px">' . $pill . $h1 . $body . $banner . $facts_card . $card . $cta . '</td></tr>'
		. '<tr><td align="center" style="padding:22px 12px 8px">' . $footer . '</td></tr>'
		. '</table></td></tr></table></body></html>';
}

/**
 * Plain-text twin of the HTML email, for mail apps that do not show HTML.
 *
 * @param array $args Same arguments as yatoon_email_render().
 * @return string
 */
function yatoon_email_plain( $args ) {
	$a        = wp_parse_args(
		$args,
		array(
			'order'        => null,
			'business'     => array(),
			'heading'      => '',
			'text'         => '',
			'tracking_url' => '',
			'buttons'      => array(),
			'facts'        => array(),
			'banner'       => '',
			'secondary'    => null,
			'customer'     => true,
		)
	);
	$business = $a['business'] ? $a['business'] : ( $a['order'] ? yatoon_order_business( $a['order'] ) : yatoon_receipt_business() );
	$lines    = array();
	if ( $a['heading'] ) {
		$lines[] = $a['heading'];
		$lines[] = '';
	}
	$lines[] = trim( str_replace( '[[YATOON_ORDER_TRACKING_CTA]]', '', (string) $a['text'] ) );
	if ( '' !== (string) $a['banner'] ) {
		$lines[] = '';
		$lines[] = (string) $a['banner'];
	}
	if ( $a['facts'] ) {
		$lines[] = '';
		foreach ( (array) $a['facts'] as $fact ) {
			$lines[] = $fact[0] . ': ' . $fact[1];
		}
	}
	if ( $a['order'] ) {
		$lines[] = '';
		$lines[] = yatoon_order_receipt_text( $a['order'], $a['customer'] );
	}
	if ( $a['tracking_url'] ) {
		$lines[] = '';
		$lines[] = __( 'Track your order', 'yatoon-menu-online-ordering' ) . ': ' . $a['tracking_url'];
	}
	foreach ( (array) $a['buttons'] as $extra ) {
		$lines[] = $extra[0] . ': ' . $extra[1];
	}
	foreach ( (array) $a['secondary'] as $extra ) {
		$lines[] = $extra[0] . ': ' . $extra[1];
	}
	if ( ! $a['order'] ) { // The receipt text already ends with the restaurant details.
		$lines[] = '';
		$lines[] = implode( "\n", array_filter( array( $business['name'] ?? '', $business['address'] ?? '', $business['phone'] ?? '' ) ) );
	}
	return implode( "\n", $lines );
}

/**
 * Send a branded email with a plain-text alternative and the restaurant as Reply-To.
 *
 * @param string $to      Recipient.
 * @param string $subject Subject line.
 * @param array  $args    Arguments for yatoon_email_render().
 * @return bool
 */
function yatoon_send_branded_email( $to, $subject, $args ) {
	$headers = array( 'Content-Type: text/html; charset=UTF-8' );
	$reply   = sanitize_email( (string) yatoon_setting( 'restaurant_email', '' ) );
	if ( $reply && is_email( $reply ) ) {
		$headers[] = 'Reply-To: ' . $reply;
	}
	$alt     = yatoon_email_plain( $args );
	$set_alt = static function ( $mailer ) use ( $alt ) {
		$mailer->AltBody = $alt; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer property.
	};
	add_action( 'phpmailer_init', $set_alt );
	$sent = wp_mail( $to, $subject, yatoon_email_render( $args ), $headers );
	remove_action( 'phpmailer_init', $set_alt );
	return $sent;
}
