<?php
/**
 * "Add to Home Screen" for the ordering page.
 *
 * Prints a web app manifest link and iOS meta tags on pages that contain [yatoon_menu],
 * so customers can keep the restaurant on their phone like an app. No service worker is
 * registered: browsers offer installation from their menu without one, and ordering
 * always loads fresh prices and opening hours.
 */
defined( 'ABSPATH' ) || exit;

function yatoon_home_screen_enabled() {
	return (bool) yatoon_setting( 'home_screen', 1 );
}

function yatoon_home_screen_page_id() {
	if ( ! is_singular() ) {
		return 0;
	}
	$post = get_post();
	return ( $post && yatoon_content_has_component( (string) $post->post_content, 'yatoon_menu' ) ) ? (int) $post->ID : 0;
}

/** Square icons from the Site Icon first, then the restaurant logo. */
function yatoon_home_screen_icons() {
	$icons = array();
	foreach ( array( 192, 512 ) as $size ) {
		$url = get_site_icon_url( $size );
		if ( $url ) {
			$icons[] = array( 'src' => $url, 'sizes' => $size . 'x' . $size, 'type' => 'image/png', 'purpose' => 'any' );
		}
	}
	if ( ! $icons ) {
		$logo_id = absint( yatoon_setting( 'restaurant_logo_id', 0 ) );
		foreach ( array( 'medium', 'large' ) as $image_size ) {
			$image = $logo_id ? wp_get_attachment_image_src( $logo_id, $image_size ) : false;
			if ( $image ) {
				$icons[] = array( 'src' => $image[0], 'sizes' => (int) $image[1] . 'x' . (int) $image[2], 'type' => (string) get_post_mime_type( $logo_id ), 'purpose' => 'any' );
			}
		}
	}
	return $icons;
}

function yatoon_home_screen_theme_color() {
	return sanitize_hex_color( (string) yatoon_setting( 'btn_bg', '#111111' ) ) ?: '#111111';
}

function yatoon_home_screen_name() {
	$name = trim( wp_strip_all_tags( (string) yatoon_setting( 'restaurant_name', '' ) ) );
	return '' !== $name ? $name : get_bloginfo( 'name' );
}

add_action(
	'wp_head',
	static function () {
		if ( ! yatoon_home_screen_enabled() ) {
			return;
		}
		$page_id = yatoon_home_screen_page_id();
		if ( ! $page_id ) {
			return;
		}
		$manifest = add_query_arg( 'yatoon_manifest', $page_id, home_url( '/' ) );
		echo '<link rel="manifest" href="' . esc_url( $manifest ) . '">' . "\n";
		echo '<meta name="theme-color" content="' . esc_attr( yatoon_home_screen_theme_color() ) . '">' . "\n";
		echo '<meta name="mobile-web-app-capable" content="yes">' . "\n";
		echo '<meta name="apple-mobile-web-app-capable" content="yes">' . "\n";
		echo '<meta name="apple-mobile-web-app-title" content="' . esc_attr( yatoon_home_screen_name() ) . '">' . "\n";
		$touch_icon = get_site_icon_url( 180 );
		if ( $touch_icon && ! has_action( 'wp_head', 'wp_site_icon' ) ) {
			echo '<link rel="apple-touch-icon" href="' . esc_url( $touch_icon ) . '">' . "\n";
		}
	},
	5
);

add_action(
	'init',
	static function () {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public, read-only manifest for a published page.
		if ( ! isset( $_GET['yatoon_manifest'] ) || ! yatoon_home_screen_enabled() ) {
			return;
		}
		$page_id = absint( wp_unslash( $_GET['yatoon_manifest'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$post    = $page_id ? get_post( $page_id ) : null;
		if ( ! $post || 'publish' !== $post->post_status || ! empty( $post->post_password ) || ! yatoon_content_has_component( (string) $post->post_content, 'yatoon_menu' ) ) {
			status_header( 404 );
			exit;
		}
		$start = get_permalink( $post );
		$name  = yatoon_home_screen_name();
		$data  = array(
			'id'               => wp_make_link_relative( $start ),
			'name'             => $name,
			'short_name'       => function_exists( 'mb_substr' ) ? mb_substr( $name, 0, 12 ) : substr( $name, 0, 12 ),
			'description'      => __( 'Order pickup and delivery directly from the restaurant.', 'yatoon-menu-online-ordering' ),
			'start_url'        => $start,
			'scope'            => home_url( '/' ),
			'display'          => 'standalone',
			'background_color' => '#ffffff',
			'theme_color'      => yatoon_home_screen_theme_color(),
			'icons'            => yatoon_home_screen_icons(),
		);
		header( 'Content-Type: application/manifest+json; charset=utf-8' );
		header( 'Cache-Control: public, max-age=3600' );
		echo wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		exit;
	},
	1
);
