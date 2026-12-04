<?php
/**
 * Gutenberg blocks: Restaurant Menu & Ordering, Order Tracking, Table Reservations,
 * Kitchen Display and (Pro) Gift Cards. Server-rendered from the existing shortcodes.
 *
 * @package Yatoon_Menu
 */

defined( 'ABSPATH' ) || exit;

/** Register the editor script, the "Yatoon Restaurant" category and every available block. */
function yatoon_menu_register_blocks() {
	if ( ! function_exists( 'register_block_type' ) ) {
		return;
	}
	wp_register_script(
		'yatoon-menu-blocks-editor',
		YATOON_MENU_URL . 'assets/js/blocks-editor.js',
		array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n' ),
		YATOON_MENU_VERSION . '.' . filemtime( YATOON_MENU_PATH . 'assets/js/blocks-editor.js' ),
		true
	);
	wp_set_script_translations( 'yatoon-menu-blocks-editor', 'yatoon-menu-online-ordering', YATOON_MENU_PATH . 'languages' );
	foreach ( yatoon_components() as $key => $component ) {
		$dir = YATOON_MENU_PATH . 'blocks/' . $key;
		if ( ! file_exists( $dir . '/block.json' ) ) {
			continue;
		}
		register_block_type(
			$dir,
			array(
				'render_callback' => static function ( $attributes ) use ( $key ) {
					return yatoon_menu_render_block( $key, $attributes );
				},
			)
		);
	}
}
add_action( 'init', 'yatoon_menu_register_blocks' );

/**
 * Front-end markup for a block: the component inside the standard block wrapper
 * (alignment, anchor and extra CSS classes from the block settings), with the block's widget options.
 *
 * @param string $key        Component slug.
 * @param array  $attributes Block attributes.
 * @return string
 */
function yatoon_menu_render_block( $key, $attributes = array() ) {
	$html = yatoon_component_output( $key, is_array( $attributes ) ? $attributes : array() );
	if ( '' === trim( $html ) ) {
		return '';
	}
	$wrapper = function_exists( 'get_block_wrapper_attributes' ) ? get_block_wrapper_attributes( array( 'class' => 'yatoon-block yatoon-block-' . $key ) ) : 'class="yatoon-block yatoon-block-' . esc_attr( $key ) . '"';
	return '<div ' . $wrapper . '>' . $html . '</div>';
}

/**
 * "Yatoon Restaurant" block inserter category.
 *
 * @param array $categories Registered categories.
 * @return array
 */
function yatoon_menu_block_category( $categories ) {
	foreach ( (array) $categories as $category ) {
		if ( isset( $category['slug'] ) && 'yatoon' === $category['slug'] ) {
			return $categories;
		}
	}
	$categories[] = array(
		'slug'  => 'yatoon',
		'title' => __( 'Yatoon Restaurant', 'yatoon-menu-online-ordering' ),
		'icon'  => null,
	);
	return $categories;
}
add_filter( 'block_categories_all', 'yatoon_menu_block_category' );

/** Editor data: component texts, admin links and a short menu summary for the placeholders. */
function yatoon_menu_block_editor_data() {
	global $wpdb;
	$counts = $wpdb->get_row( "SELECT COUNT(*) AS total, COALESCE(SUM(active=1),0) AS visible FROM {$wpdb->prefix}yatoon_menu_items" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$blocks = array();
	foreach ( yatoon_components() as $key => $component ) {
		$blocks[] = array(
			'name'        => 'yatoon/' . $key,
			'key'         => $key,
			'title'       => $component['title'],
			'description' => $component['description'],
			'icon'        => $component['dashicon'],
			'fields'      => yatoon_component_fields_for_editor( $key ),
		);
	}
	$can_manage = current_user_can( 'manage_options' );
	$data       = array(
		'blocks'  => $blocks,
		'summary' => array(
			'dishes'   => $counts ? (int) $counts->visible : 0,
			'hidden'   => $counts ? max( 0, (int) $counts->total - (int) $counts->visible ) : 0,
			'ordering' => (bool) yatoon_setting( 'ordering_enabled', 0 ),
		),
		'links'   => $can_manage ? array(
			'settings'     => admin_url( 'admin.php?page=yatoon-menu' ),
			'dishes'       => admin_url( 'admin.php?page=yatoon-menu-items' ),
			'reservations' => admin_url( 'admin.php?page=yatoon-menu-reservations' ),
			'kitchen'      => admin_url( 'admin.php?page=yatoon-menu-kitchen' ),
		) : array(),
	);
	wp_add_inline_script( 'yatoon-menu-blocks-editor', 'window.yatoonBlocks = ' . wp_json_encode( $data ) . ';', 'before' );
}
add_action( 'enqueue_block_editor_assets', 'yatoon_menu_block_editor_data' );
