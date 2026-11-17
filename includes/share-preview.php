<?php
/**
 * Link previews for shared dishes and shared orders.
 *
 * A link such as ?yatoon_dish=12 shows the dish name, description and photo
 * in share sheets and chat apps (the restaurant logo when the dish has no photo).
 */
defined( 'ABSPATH' ) || exit;

/** The shared dish for this request, or null. Hidden and inactive dishes are never revealed. */
function yatoon_share_requested_dish() {
	static $done = false, $dish = null;
	if ( $done ) {
		return $dish;
	}
	$done = true;
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public, read-only link preview.
	$id = isset( $_GET['yatoon_dish'] ) ? absint( wp_unslash( $_GET['yatoon_dish'] ) ) : 0;
	if ( ! $id || ! function_exists( 'yatoon_get_menu_item' ) ) {
		return null;
	}
	$item = yatoon_get_menu_item( $id );
	if ( $item && (int) $item->active === 1 && ! yatoon_menu_category_is_hidden( $item->category ) ) {
		$dish = $item;
	}
	return $dish;
}

/** The bundled Yatoon logo, used only when the restaurant has no logo and no site icon. */
function yatoon_default_icon_url() {
	if ( ! defined( 'YATOON_MENU_PATH' ) || ! defined( 'YATOON_MENU_URL' ) ) {
		return '';
	}
	return file_exists( YATOON_MENU_PATH . 'assets/images/yatoon-logo.png' ) ? YATOON_MENU_URL . 'assets/images/yatoon-logo.png' : '';
}

/** Restaurant logo first, then the site icon, then the Yatoon logo. */
function yatoon_share_icon_url() {
	$icon = function_exists( 'yatoon_menu_restaurant_logo_url' ) ? yatoon_menu_restaurant_logo_url() : '';
	if ( '' === $icon ) {
		$icon = (string) get_site_icon_url( 512 );
	}
	if ( '' === $icon ) {
		$icon = yatoon_default_icon_url();
	}
	return esc_url_raw( $icon );
}

/** Best available picture: the dish photo, then the icon chain above. */
function yatoon_share_preview_image( $item = null ) {
	$image = $item && ! empty( $item->image_url ) ? (string) $item->image_url : '';
	if ( '' !== $image && 0 === strpos( $image, '/' ) && 0 !== strpos( $image, '//' ) ) {
		$image = home_url( $image );
	}
	return '' !== $image ? esc_url_raw( $image ) : yatoon_share_icon_url();
}

/** Pages with the menu get a browser and home-screen icon even when the site has no Site Icon. */
add_action(
	'wp_head',
	static function () {
		if ( ( function_exists( 'has_site_icon' ) && has_site_icon() ) || ! function_exists( 'yatoon_home_screen_page_id' ) || ! yatoon_home_screen_page_id() ) {
			return;
		}
		$icon = yatoon_share_icon_url();
		if ( '' !== $icon ) {
			echo '<link rel="icon" href="' . esc_url( $icon ) . '">' . "\n";
			echo '<link rel="apple-touch-icon" href="' . esc_url( $icon ) . '">' . "\n";
		}
	},
	6
);

function yatoon_share_preview_tags() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public, read-only link preview.
	$cart = isset( $_GET['yatoon_cart'] ) && '' !== sanitize_text_field( wp_unslash( $_GET['yatoon_cart'] ) );
	$dish = yatoon_share_requested_dish();
	if ( ! $dish && ! $cart ) {
		return null;
	}
	$shop = (string) yatoon_setting( 'restaurant_name', get_bloginfo( 'name' ) );
	if ( $dish ) {
		$title = $dish->name . ' — ' . $shop;
		$desc  = wp_trim_words( wp_strip_all_tags( (string) $dish->description ), 30, '…' );
		$url   = add_query_arg( 'yatoon_dish', (int) $dish->id, get_permalink() ?: home_url( '/' ) );
	} else {
		/* translators: %s: restaurant name. */
		$title = sprintf( __( 'My order from %s', 'yatoon-menu-online-ordering' ), $shop );
		$desc  = '';
		$url   = get_permalink() ?: home_url( '/' );
	}
	$image = yatoon_share_preview_image( $dish );
	$tags  = array( 'og:type' => 'website', 'og:site_name' => get_bloginfo( 'name' ), 'og:title' => $title, 'og:url' => $url );
	if ( '' !== $desc ) {
		$tags['og:description'] = $desc;
	}
	if ( '' !== $image ) {
		$tags['og:image'] = $image;
	}
	$out = '';
	foreach ( $tags as $property => $content ) {
		$out .= '<meta property="' . esc_attr( $property ) . '" content="' . esc_attr( $content ) . '">' . "\n";
	}
	$out .= '<meta name="twitter:card" content="' . ( '' !== $image ? 'summary_large_image' : 'summary' ) . '">' . "\n";
	$out .= '<meta name="twitter:title" content="' . esc_attr( $title ) . '">' . "\n";
	if ( '' !== $desc ) {
		$out .= '<meta name="description" content="' . esc_attr( $desc ) . '">' . "\n";
		$out .= '<meta name="twitter:description" content="' . esc_attr( $desc ) . '">' . "\n";
	}
	if ( '' !== $image ) {
		$out .= '<meta name="twitter:image" content="' . esc_attr( $image ) . '">' . "\n";
	}
	return array( 'title' => $title, 'tags' => $out );
}

/** Replaces the page head's own preview tags (theme or SEO plugin) with the dish's. */
function yatoon_share_preview_filter_html( $html ) {
	$preview = yatoon_share_preview_tags();
	$end     = is_string( $html ) ? stripos( $html, '</head>' ) : false;
	if ( ! $preview || false === $end ) {
		return $html;
	}
	$head = substr( $html, 0, $end );
	$cleaned = preg_replace( '#<meta\b[^>]*\b(?:property|name)\s*=\s*["\'](?:og:[a-z_:]+|twitter:[a-z_:]+|description)["\'][^>]*>\s*#i', '', $head );
	if ( null === $cleaned ) {
		return $html;
	}
	$titled = preg_replace( '#<title\b[^>]*>.*?</title>#is', '<title>' . esc_html( $preview['title'] ) . '</title>', $cleaned, 1 );
	$cleaned = null === $titled ? $cleaned : $titled;
	return $cleaned . $preview['tags'] . substr( $html, $end );
}

add_action(
	'template_redirect',
	static function () {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public, read-only link preview.
		if ( is_admin() || ! isset( $_GET['yatoon_dish'] ) && ! isset( $_GET['yatoon_cart'] ) ) {
			return;
		}
		if ( yatoon_share_preview_tags() ) {
			ob_start( 'yatoon_share_preview_filter_html' );
		}
	},
	0
);
