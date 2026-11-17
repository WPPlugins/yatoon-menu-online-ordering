<?php
/**
 * Date and time display.
 *
 * Pickup times are stored as restaurant-local "Y-m-d H:i" strings. This file turns them into the
 * form people in each region expect, and lets the restaurant choose one fixed style instead.
 * Automatic mode uses numeric dates (or English month names for English) so it never depends on
 * WordPress language packs being installed for the customer's language.
 *
 * @package Yatoon_Menu
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Selectable styles, value => label. */
function yatoon_datetime_styles() {
	return array(
		'auto'      => __( 'Match each customer\'s language', 'yatoon-menu-online-ordering' ),
		'wordpress' => __( 'Use the WordPress date and time format (Settings → General)', 'yatoon-menu-online-ordering' ),
		'us12'      => __( 'Month/day/year, 12-hour (11/15/2026 11:15 am)', 'yatoon-menu-online-ordering' ),
		'dmy24'     => __( 'Day/month/year, 24-hour (15/11/2026 11:15)', 'yatoon-menu-online-ordering' ),
		'ymd24'     => __( 'Year-month-day, 24-hour (2026-11-15 11:15)', 'yatoon-menu-online-ordering' ),
	);
}

function yatoon_datetime_style() {
	$style = (string) yatoon_setting( 'datetime_style', 'auto' );
	return isset( yatoon_datetime_styles()[ $style ] ) ? $style : 'auto';
}

/**
 * Date and time patterns for a style and locale. Returns array( date_format, time_format, joiner ).
 * Only numeric tokens and English month names are used, which PHP formats without translations.
 */
function yatoon_datetime_pattern( $style, $locale ) {
	$locale = (string) $locale;
	$lang   = strtolower( substr( $locale, 0, 2 ) );
	switch ( $style ) {
		case 'us12':
			return array( 'm/d/Y', 'g:i a', ' ' );
		case 'dmy24':
			return array( 'd/m/Y', 'H:i', ' ' );
		case 'ymd24':
			return array( 'Y-m-d', 'H:i', ' ' );
	}
	// Automatic: by language and country.
	if ( 'zh' === $lang || 'ja' === $lang ) {
		return array( 'Y年n月j日', 'H:i', ' ' );
	}
	if ( 'ko' === $lang ) {
		return array( 'Y년 n월 j일', 'H:i', ' ' );
	}
	if ( 'de' === $lang ) {
		return array( 'd.m.Y', 'H:i', ', ' );
	}
	if ( 'es' === $lang ) {
		return 'es_MX' === $locale || 'es_US' === $locale ? array( 'd/m/Y', 'g:i a', ', ' ) : array( 'd/m/Y', 'H:i', ', ' );
	}
	if ( 'fr' === $lang || 'it' === $lang || 'pt' === $lang || 'nl' === $lang ) {
		return array( 'd/m/Y', 'H:i', ', ' );
	}
	if ( 'en' === $lang ) {
		return in_array( $locale, array( '', 'en_US', 'en' ), true ) ? array( 'M j, Y', 'g:i a', ', ' ) : array( 'j M Y', 'H:i', ', ' );
	}
	return array( (string) get_option( 'date_format', 'M j, Y' ), (string) get_option( 'time_format', 'g:i a' ), ' ' );
}

/** The locale to format for when the caller did not choose one. */
function yatoon_datetime_default_locale() {
	if ( is_admin() && ! ( function_exists( 'yatoon_customer_ajax_request' ) && yatoon_customer_ajax_request() ) ) {
		return function_exists( 'get_user_locale' ) ? get_user_locale() : get_locale();
	}
	return function_exists( 'yatoon_customer_effective_language' ) ? (string) yatoon_customer_effective_language() : get_locale();
}

/**
 * Format a restaurant-local date and time for display.
 *
 * @param string|int $value  "Y-m-d H:i" or "Y-m-dTH:i" restaurant-local text, a timestamp, or free text such as "ASAP".
 * @param array      $args   locale (string), utc (bool: $value is UTC), date_only (bool), time_only (bool).
 * @return string Display text. Values that are not dates are returned unchanged.
 */
function yatoon_format_datetime( $value, $args = array() ) {
	if ( '' === $value || null === $value ) {
		return '';
	}
	$args = wp_parse_args(
		$args,
		array(
			'locale'    => '',
			'utc'       => false,
			'date_only' => false,
			'time_only' => false,
		)
	);
	try {
		if ( is_int( $value ) || ( is_string( $value ) && ctype_digit( $value ) && strlen( $value ) >= 9 ) ) {
			$at = ( new DateTimeImmutable( '@' . (int) $value ) )->setTimezone( wp_timezone() );
		} elseif ( is_string( $value ) && preg_match( '/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(:\d{2})?$/', trim( $value ) ) ) {
			$at = new DateTimeImmutable( str_replace( 'T', ' ', trim( $value ) ), $args['utc'] ? new DateTimeZone( 'UTC' ) : wp_timezone() );
			$at = $at->setTimezone( wp_timezone() );
		} else {
			return is_string( $value ) ? $value : '';
		}
	} catch ( Exception $e ) {
		return is_string( $value ) ? sanitize_text_field( $value ) : '';
	}
	$style  = yatoon_datetime_style();
	$locale = $args['locale'] ? (string) $args['locale'] : yatoon_datetime_default_locale();
	if ( 'wordpress' === $style ) {
		$date_format = (string) get_option( 'date_format', 'M j, Y' );
		$time_format = (string) get_option( 'time_format', 'g:i a' );
		$joiner      = ' ';
		$render      = static function ( $format ) use ( $at ) {
			return wp_date( $format, $at->getTimestamp(), wp_timezone() );
		};
	} else {
		list( $date_format, $time_format, $joiner ) = yatoon_datetime_pattern( $style, $locale );
		$render                                      = static function ( $format ) use ( $at ) {
			return $at->format( $format );
		};
	}
	if ( $args['date_only'] ) {
		return $render( $date_format );
	}
	$time = $render( $time_format );
	$zone = yatoon_datetime_zone_label( $at );
	// An explicitly configured WordPress time format may already include the zone.
	if ( 'wordpress' !== $style || ! preg_match( '/(?<!\\\\)[eIOPpTZ]/', $time_format ) ) {
		$time .= ' ' . $zone;
	}
	return $args['time_only'] ? $time : $render( $date_format ) . $joiner . $time;
}

function yatoon_datetime_zone_label( DateTimeImmutable $date ) {
	$zone = $date->getTimezone()->getName();
	return preg_match( '/^[+-]/', $zone ) ? 'UTC' . $date->format( 'P' ) : $date->format( 'T' );
}

function yatoon_restaurant_timezone_notice() {
	/* translators: %s: WordPress timezone identifier for the restaurant. */
	return sprintf( __( 'Restaurant time (%s)', 'yatoon-menu-online-ordering' ), wp_timezone_string() );
}

/** The staff clocks format UTC timestamps in the same timezone as server-side dates. */
function yatoon_register_restaurant_clock() {
	$handle = 'yatoon-restaurant-time';
	wp_register_script( $handle, YATOON_MENU_URL . 'assets/js/restaurant-time.js', array(), YATOON_MENU_VERSION . '.' . filemtime( YATOON_MENU_PATH . 'assets/js/restaurant-time.js' ), true );
	wp_localize_script( $handle, 'yatoonRestaurantClockData', array( 'zone' => wp_timezone_string() ) );
}
add_action( 'init', 'yatoon_register_restaurant_clock' );

/** The language a stored order should be shown in: the customer's own choice, else the site default. */
function yatoon_order_display_locale( $order ) {
	$meta = is_object( $order ) && is_array( $order->order_meta ?? null ) ? $order->order_meta : array();
	return ! empty( $meta['customer_language'] ) ? (string) $meta['customer_language'] : get_locale();
}

/** Display text for an order's ready or pickup time. $audience is 'customer' or 'staff'. */
function yatoon_order_pickup_display( $order, $audience = 'customer' ) {
	$meta  = is_object( $order ) && is_array( $order->order_meta ?? null ) ? $order->order_meta : array();
	$value = ! empty( $meta['estimated_ready_at'] ) ? (string) $meta['estimated_ready_at'] : (string) ( $order->pickup_slot ?? '' );
	$args  = 'staff' === $audience ? array( 'locale' => yatoon_datetime_default_locale() ) : array( 'locale' => yatoon_order_display_locale( $order ) );
	return yatoon_format_datetime( $value, $args );
}

/** Setting row for the Checkout & language screen. */
function yatoon_datetime_style_field() {
	echo '<p><label for="yatoon-datetime-style"><strong>' . esc_html__( 'Date and time format', 'yatoon-menu-online-ordering' ) . '</strong></label><br><select id="yatoon-datetime-style" name="datetime_style">';
	foreach ( yatoon_datetime_styles() as $value => $label ) {
		echo '<option value="' . esc_attr( $value ) . '"' . selected( yatoon_datetime_style(), $value, false ) . '>' . esc_html( $label ) . '</option>';
	}
	echo '</select><br><span class="description">' . esc_html__( 'How pickup and ready times appear to customers and staff. Times always follow the restaurant timezone.', 'yatoon-menu-online-ordering' ) . '</span></p>';
}

function yatoon_datetime_style_save() {
	$style = isset( $_POST['datetime_style'] ) ? sanitize_key( wp_unslash( $_POST['datetime_style'] ) ) : 'auto'; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Caller verifies the nonce.
	update_option( 'yatoon_menu_datetime_style', isset( yatoon_datetime_styles()[ $style ] ) ? $style : 'auto' );
}
