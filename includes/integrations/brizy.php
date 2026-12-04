<?php
/**
 * Brizy builder: restaurant elements through Brizy's third-party extension API (brizy_extensions, Brizy 2.6+).
 *
 * - Published pages contain the matching shortcode, e.g. [yatoon_menu layout="auto2"], which WordPress
 *   renders live on each page view, so prices, stock and opening hours are never frozen into the page.
 * - In the editor each element shows the real component (rendered on the server through a Brizy
 *   placeholder) and has native Brizy toolbar settings for its widget options.
 *
 * No Brizy code is bundled: the element script uses only what the Brizy editor itself provides.
 *
 * @package Yatoon_Menu
 */

defined( 'ABSPATH' ) || exit;

add_filter(
	'brizy_extensions',
	static function ( $extensions ) {
		if ( ! class_exists( 'Brizy_Editor_ThirdParty_Extension' ) ) {
			return $extensions;
		}
		try {
			$extensions   = is_array( $extensions ) ? $extensions : array();
			$extensions[] = new Brizy_Editor_ThirdParty_Extension( YATOON_MENU_URL . 'assets/brizy/', YATOON_MENU_PATH . 'assets/brizy/config.json' );
		} catch ( Exception $e ) {
			unset( $e ); // Brizy changed its extension format: keep the builder working without our elements.
		}
		return $extensions;
	}
);

/** Brizy element IDs, kept stable because saved pages refer to them. */
function yatoon_brizy_element_ids() {
	return array(
		'menu'         => 'Yatoon.Menu',
		'order-status' => 'Yatoon.OrderStatus',
		'reservations' => 'Yatoon.Reservations',
		'kitchen'      => 'Yatoon.Kitchen',
		'gift-cards'   => 'Yatoon.GiftCards',
	);
}

/** Whether this Brizy version can render our live preview placeholder. */
function yatoon_brizy_preview_supported() {
	return class_exists( 'Brizy_Content_Providers_AbstractProvider' ) && class_exists( 'Brizy_Content_Placeholders_Simple' );
}

/**
 * Translated element names, widget options and labels for the Brizy editor and compiler,
 * limited to the components this edition offers.
 *
 * @param array $config Brizy editor config.
 * @return array
 */
function yatoon_brizy_editor_config( $config ) {
	if ( ! is_array( $config ) ) {
		return $config;
	}
	$ids        = yatoon_brizy_element_ids();
	$components = array();
	foreach ( yatoon_components() as $key => $component ) {
		if ( isset( $ids[ $key ] ) ) {
			$components[] = array(
				'key'         => $key,
				'id'          => $ids[ $key ],
				'shortcode'   => $component['shortcode'],
				'title'       => $component['title'],
				'description' => $component['description'],
				'fields'      => yatoon_component_fields_for_editor( $key ),
				// Kitchen orders are staff data: the editor keeps the summary card.
				'preview'     => 'kitchen' !== $key,
			);
		}
	}
	$config['yatoon'] = array(
		'components' => $components,
		'preview'    => yatoon_brizy_preview_supported(),
		'note'       => __( 'Shown here as a placeholder. Open the published page to see it live.', 'yatoon-menu-online-ordering' ),
		'labels'     => array(
			'settings'     => __( 'Restaurant', 'yatoon-menu-online-ordering' ),
			'content'      => __( 'Content', 'yatoon-menu-online-ordering' ),
			'layout'       => __( 'Layout', 'yatoon-menu-online-ordering' ),
			'colors'       => __( 'Colors', 'yatoon-menu-online-ordering' ),
			'customColors' => __( 'Custom colors', 'yatoon-menu-online-ordering' ),
			'loading'      => __( 'Loading your restaurant…', 'yatoon-menu-online-ordering' ),
		),
	);
	return $config;
}
add_filter( 'brizy_editor_config', 'yatoon_brizy_editor_config' );

/**
 * Editor preview of a component: the real markup with its stylesheets, without scripts or
 * click handlers (the editor also blocks clicks). Only for people who can edit content.
 *
 * @param string $key  Component slug.
 * @param array  $atts Widget options.
 * @return string
 */
function yatoon_brizy_preview_html( $key, $atts = array() ) {
	if ( ! current_user_can( 'edit_posts' ) || ! yatoon_component( $key ) ) {
		return '';
	}
	if ( 'kitchen' === $key ) {
		return yatoon_builder_placeholder( $key );
	}
	$html = yatoon_component_output( $key, is_array( $atts ) ? $atts : array() );
	$html = (string) preg_replace( '#<script\b[^>]*>.*?</script\s*>#is', '', $html );
	$html = (string) preg_replace( '#\s+on[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)#i', '', $html );
	return '<div class="yatoon-brizy-preview" inert style="pointer-events:none">' . yatoon_brizy_preview_styles() . $html . '</div>';
}

/**
 * <link> and inline <style> tags for the Yatoon stylesheets queued while rendering, in dependency order.
 *
 * @return string
 */
function yatoon_brizy_preview_styles() {
	$styles = function_exists( 'wp_styles' ) ? wp_styles() : null;
	if ( ! $styles ) {
		return '';
	}
	$handles = array_values(
		array_filter(
			(array) $styles->queue,
			static function ( $handle ) {
				return 0 === strpos( (string) $handle, 'yatoon' );
			}
		)
	);
	$ordered = array();
	$visit   = static function ( $handle ) use ( &$visit, &$ordered, $styles ) {
		if ( isset( $ordered[ $handle ] ) || empty( $styles->registered[ $handle ] ) ) {
			return;
		}
		$ordered[ $handle ] = false; // Mark first: guards against dependency loops.
		foreach ( (array) $styles->registered[ $handle ]->deps as $dep ) {
			$visit( $dep );
		}
		unset( $ordered[ $handle ] );
		$ordered[ $handle ] = true;
	};
	foreach ( $handles as $handle ) {
		$visit( $handle );
	}
	// Render registered styles through WordPress without consuming the page's stylesheet queue.
	$preview_styles            = clone $styles;
	$preview_styles->do_concat = false;
	ob_start();
	try {
		foreach ( array_keys( $ordered ) as $handle ) {
			if ( 0 === strpos( (string) $handle, 'yatoon' ) ) {
				$preview_styles->do_item( $handle );
			}
		}
		return (string) ob_get_contents();
	} finally {
		ob_end_clean();
	}
}

/**
 * Widget options sent by the editor element: base64url-encoded JSON (placeholder attributes allow no quotes).
 *
 * @param string $value Encoded options.
 * @return array
 */
function yatoon_brizy_decode_atts( $value ) {
	if ( ! is_string( $value ) || '' === $value || ! preg_match( '/^[A-Za-z0-9_-]+$/D', $value ) ) {
		return array();
	}
	$value = strtr( $value, '-_', '+/' );
	$value .= str_repeat( '=', ( 4 - strlen( $value ) % 4 ) % 4 );
	$json   = base64_decode( $value, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Options passed by our own editor element.
	$data = is_string( $json ) ? json_decode( $json, true ) : null;
	return is_array( $data ) ? $data : array();
}

/**
 * Register the {{yatoon_component key='menu' atts='…'}} placeholder that the editor preview uses.
 *
 * @param array $providers Brizy placeholder providers.
 * @return array
 */
function yatoon_brizy_providers( $providers ) {
	if ( ! yatoon_brizy_preview_supported() ) {
		return $providers;
	}
	if ( ! class_exists( 'Yatoon_Brizy_Placeholder_Provider' ) ) {
		require_once __DIR__ . '/brizy-provider.php';
	}
	$providers   = is_array( $providers ) ? $providers : array();
	$providers[] = new Yatoon_Brizy_Placeholder_Provider();
	return $providers;
}
add_filter( 'brizy_providers', 'yatoon_brizy_providers' );
