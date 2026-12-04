<?php
/**
 * Embeddable restaurant components shared by Gutenberg blocks and page builder widgets.
 *
 * Each component wraps an existing shortcode, so blocks, Elementor, Beaver Builder, Bricks,
 * Brizy, Divi and WPBakery all render the same markup as [yatoon_menu] and friends.
 *
 * @package Yatoon_Menu
 */

defined( 'ABSPATH' ) || exit;

/**
 * Components available in this edition, keyed by slug.
 *
 * @return array<string,array<string,string>>
 */
function yatoon_components() {
	$components = array(
		'menu'         => array(
			'shortcode'   => 'yatoon_menu',
			'callback'    => 'yatoon_menu_shortcode',
			'title'       => __( 'Restaurant Menu & Ordering', 'yatoon-menu-online-ordering' ),
			'description' => __( 'Your photo menu with cart, checkout and order tracking.', 'yatoon-menu-online-ordering' ),
			'dashicon'    => 'food',
			'eicon'       => 'eicon-price-list',
			'bricks_icon' => 'ti-menu-alt',
		),
		'order-status' => array(
			'shortcode'   => 'yatoon_order_status',
			'callback'    => 'yatoon_order_status_shortcode',
			'title'       => __( 'Order Tracking', 'yatoon-menu-online-ordering' ),
			'description' => __( 'Customers look up an order by number and email or phone.', 'yatoon-menu-online-ordering' ),
			'dashicon'    => 'search',
			'eicon'       => 'eicon-search',
			'bricks_icon' => 'ti-search',
		),
		'reservations' => array(
			'shortcode'   => 'yatoon_reservations',
			'callback'    => 'yatoon_reservations_shortcode',
			'title'       => __( 'Table Reservations', 'yatoon-menu-online-ordering' ),
			'description' => __( 'A table booking request form.', 'yatoon-menu-online-ordering' ),
			'dashicon'    => 'calendar-alt',
			'eicon'       => 'eicon-calendar',
			'bricks_icon' => 'ti-calendar',
		),
		'kitchen'      => array(
			'shortcode'   => 'yatoon_kitchen',
			'callback'    => 'yatoon_kitchen_shortcode',
			'title'       => __( 'Kitchen Display', 'yatoon-menu-online-ordering' ),
			'description' => __( 'Live order screen for signed-in kitchen staff.', 'yatoon-menu-online-ordering' ),
			'dashicon'    => 'clipboard',
			'eicon'       => 'eicon-gallery-grid',
			'bricks_icon' => 'ti-layout-grid2',
		),
		'gift-cards'   => array(
			'shortcode'   => 'yatoon_gift_cards',
			'callback'    => 'yatoon_gift_cards_shortcode',
			'title'       => __( 'Gift Cards', 'yatoon-menu-online-ordering' ),
			'description' => __( 'Sell gift cards and let customers check a balance.', 'yatoon-menu-online-ordering' ),
			'dashicon'    => 'tickets-alt',
			'eicon'       => 'eicon-price-table',
			'bricks_icon' => 'ti-gift',
		),
	);
	foreach ( $components as $key => $component ) {
		if ( ! function_exists( $component['callback'] ) ) {
			unset( $components[ $key ] );
		}
	}
	return (array) apply_filters( 'yatoon_components', $components );
}

/**
 * One component definition, or null when it is not available.
 *
 * @param string $key Component slug.
 * @return array<string,string>|null
 */
function yatoon_component( $key ) {
	$components = yatoon_components();
	return $components[ $key ] ?? null;
}

/**
 * Per-widget options. The same names work as shortcode attributes, block attributes and builder
 * settings, e.g. [yatoon_menu categories="Drinks, Desserts" layout="auto2" hide_hero="1"].
 * Restaurant-wide settings stay in the dashboard; these only change one placement.
 *
 * Field types: text, select (with choices), toggle, color (hex), number (with min and max).
 *
 * @param string $key Component slug.
 * @return array<string,array<string,mixed>>
 */
function yatoon_component_attributes( $key ) {
	$width  = array(
		'max_width' => array(
			'type'    => 'number',
			'label'   => __( 'Maximum width (px)', 'yatoon-menu-online-ordering' ),
			'help'    => __( '0 uses the full width of the column.', 'yatoon-menu-online-ordering' ),
			'default' => 0,
			'min'     => 0,
			'max'     => 2400,
			'group'   => 'layout',
		),
	);
	$layout = array( '' => __( 'Same as menu settings', 'yatoon-menu-online-ordering' ) );
	if ( function_exists( 'yatoon_menu_layout_options' ) ) {
		$layout += yatoon_menu_layout_options();
	}
	$schema = array(
		'menu'         => array(
			'categories'    => array(
				'type'    => 'text',
				'label'   => __( 'Only these categories', 'yatoon-menu-online-ordering' ),
				'help'    => __( 'Category names separated by commas, for example Drinks, Desserts. Leave empty for the whole menu.', 'yatoon-menu-online-ordering' ),
				'default' => '',
				'group'   => 'content',
			),
			'hide_hero'     => array(
				'type'    => 'toggle',
				'label'   => __( 'Hide the promotion banner', 'yatoon-menu-online-ordering' ),
				'default' => false,
				'group'   => 'content',
			),
			'hide_featured' => array(
				'type'    => 'toggle',
				'label'   => __( 'Hide featured dishes', 'yatoon-menu-online-ordering' ),
				'default' => false,
				'group'   => 'content',
			),
			'hide_search'   => array(
				'type'    => 'toggle',
				'label'   => __( 'Hide the search box', 'yatoon-menu-online-ordering' ),
				'default' => false,
				'group'   => 'content',
			),
			'layout'        => array(
				'type'    => 'select',
				'label'   => __( 'Columns on wide screens', 'yatoon-menu-online-ordering' ),
				'choices' => $layout,
				'default' => '',
				'group'   => 'layout',
			),
			'accent'        => array(
				'type'    => 'color',
				'label'   => __( 'Accent color', 'yatoon-menu-online-ordering' ),
				'help'    => __( 'Selected category and highlights. Leave empty to use the menu settings.', 'yatoon-menu-online-ordering' ),
				'default' => '',
				'group'   => 'colors',
			),
			'button_color'  => array(
				'type'    => 'color',
				'label'   => __( 'Button color', 'yatoon-menu-online-ordering' ),
				'help'    => __( 'Add to order and checkout buttons. Leave empty to use the menu settings.', 'yatoon-menu-online-ordering' ),
				'default' => '',
				'group'   => 'colors',
			),
		) + $width,
		'order-status' => $width,
		'reservations' => $width,
		'gift-cards'   => $width,
		'kitchen'      => array(),
	);
	return (array) apply_filters( 'yatoon_component_attributes', $schema[ $key ] ?? array(), $key );
}

/**
 * Clean widget options: unknown names are dropped and every value is checked against its field.
 * Accepts shortcode attributes ('1', 'yes', 'true'), block attributes and builder settings.
 *
 * @param string $key  Component slug.
 * @param mixed  $atts Raw options.
 * @return array<string,mixed>
 */
function yatoon_component_normalize_atts( $key, $atts ) {
	$atts = is_array( $atts ) ? $atts : array();
	$out  = array();
	foreach ( yatoon_component_attributes( $key ) as $name => $field ) {
		$raw     = array_key_exists( $name, $atts ) ? $atts[ $name ] : null;
		$default = $field['default'] ?? '';
		switch ( $field['type'] ?? 'text' ) {
			case 'toggle':
				$out[ $name ] = true === $raw || ( is_scalar( $raw ) && in_array( strtolower( trim( (string) $raw ) ), array( '1', 'true', 'yes', 'on' ), true ) );
				break;
			case 'number':
				$min          = (int) ( $field['min'] ?? 0 );
				$max          = (int) ( $field['max'] ?? PHP_INT_MAX );
				$out[ $name ] = is_numeric( $raw ) ? max( $min, min( $max, (int) $raw ) ) : (int) $default;
				break;
			case 'color':
				$color        = is_scalar( $raw ) ? sanitize_hex_color( trim( (string) $raw ) ) : '';
				$out[ $name ] = $color ? strtolower( $color ) : '';
				break;
			case 'select':
				$out[ $name ] = is_scalar( $raw ) && array_key_exists( (string) $raw, (array) ( $field['choices'] ?? array() ) ) ? (string) $raw : (string) $default;
				break;
			default:
				// Brizy writes "&" as &amp; in its published markup.
				$text         = is_scalar( $raw ) ? sanitize_text_field( html_entity_decode( (string) $raw, ENT_QUOTES, 'UTF-8' ) ) : '';
				$out[ $name ] = function_exists( 'mb_substr' ) ? mb_substr( $text, 0, 500 ) : substr( $text, 0, 500 );
		}
	}
	return $out;
}

/**
 * Lower-cased category names from the categories option.
 *
 * @param string $value Comma-separated names.
 * @return string[]
 */
function yatoon_component_category_list( $value ) {
	$names = array();
	foreach ( explode( ',', (string) $value ) as $name ) {
		$name = trim( $name );
		if ( '' !== $name ) {
			$names[] = function_exists( 'mb_strtolower' ) ? mb_strtolower( $name, 'UTF-8' ) : strtolower( $name );
		}
	}
	return array_values( array_unique( $names ) );
}

/**
 * Dishes in the chosen categories, matched without case on the saved name or the name shown
 * in the visitor's language. Empty when nothing matches.
 *
 * @param array  $items      Menu items.
 * @param string $categories Comma-separated category names.
 * @return array
 */
function yatoon_component_filter_categories( $items, $categories ) {
	$wanted = yatoon_component_category_list( $categories );
	if ( ! $wanted ) {
		return array_values( (array) $items );
	}
	$lower = static function ( $text ) {
		$text = trim( (string) $text );
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
	};
	return array_values(
		array_filter(
			(array) $items,
			static function ( $item ) use ( $wanted, $lower ) {
				$saved = isset( $item->source_category ) ? $item->source_category : ( $item->category ?? '' );
				return in_array( $lower( $saved ), $wanted, true ) || in_array( $lower( $item->category ?? '' ), $wanted, true );
			}
		)
	);
}

/**
 * Styles for one placement. Only one menu runs per page, so the menu rules use its fixed IDs
 * with a higher specificity than the restaurant-wide settings.
 *
 * @param string $key  Component slug.
 * @param array  $atts Normalized options.
 * @return string CSS built only from validated colors and numbers.
 */
function yatoon_component_scoped_css( $key, $atts ) {
	if ( 'menu' !== $key ) {
		return '';
	}
	$contrast = static function ( $hex ) {
		return function_exists( 'yatoon_frontend_contrast_color' ) ? (string) yatoon_frontend_contrast_color( $hex ) : '#ffffff';
	};
	$wrap = '#yatoon-app#yatoon-app#yatoon-app #yatoon-wrap#yatoon-wrap';
	$css  = '';
	if ( ! empty( $atts['hide_hero'] ) ) {
		$css .= $wrap . ' .yatoon-hero-banner{display:none!important}';
	}
	if ( ! empty( $atts['hide_featured'] ) ) {
		$css .= $wrap . ' .yatoon-featured-wrap{display:none!important}';
	}
	if ( ! empty( $atts['hide_search'] ) ) {
		$css .= $wrap . ' .yatoon-search-wrap{display:none!important}';
	}
	if ( ! empty( $atts['layout'] ) && function_exists( 'yatoon_menu_desktop_grid' ) ) {
		$css .= $wrap . '{--yatoon-desktop-grid:' . yatoon_menu_desktop_grid( $atts['layout'] ) . '}';
		if ( 'single' === $atts['layout'] ) {
			$css .= '@media(max-width:899px){' . $wrap . ' .yatoon-items-list{display:flex;flex-direction:column}}';
		}
	}
	if ( ! empty( $atts['accent'] ) ) {
		$fg    = $contrast( $atts['accent'] );
		$css  .= '#yatoon-cat-panel#yatoon-cat-panel,#yatoon-auth-overlay#yatoon-auth-overlay,' . $wrap . '{--yatoon-accent:' . $atts['accent'] . ';--yatoon-accent-contrast:' . $fg . '}';
		$tabs  = array( '.yatoon-cat-tab.active', '.yatoon-cat-tab.active:hover', '.yatoon-mobile-cat-pill.active', '.yatoon-mobile-cat-pill.active:hover' );
		$css  .= implode(
			',',
			array_map(
				static function ( $selector ) use ( $wrap ) {
					return $wrap . ' ' . $selector;
				},
				$tabs
			)
		) . '{color:' . $fg . ';background:' . $atts['accent'] . ';border-color:' . $atts['accent'] . '}';
	}
	if ( ! empty( $atts['button_color'] ) ) {
		$app  = '#yatoon-app#yatoon-app#yatoon-app';
		$css .= $app . ' .yatoon-modal-add-btn,' . $app . ' .yatoon-checkout-btn,' . $app . ' .yatoon-fab-checkout{background:' . $atts['button_color'] . ';color:' . $contrast( $atts['button_color'] ) . '}';
	}
	return $css;
}

/**
 * Apply one placement's options around the component markup. Without options the markup is unchanged.
 *
 * @param string $key  Component slug.
 * @param string $html Component markup.
 * @param mixed  $atts Raw options.
 * @return string
 */
function yatoon_component_decorate( $key, $html, $atts ) {
	$html = (string) $html;
	if ( '' === trim( $html ) ) {
		return $html;
	}
	$atts = yatoon_component_normalize_atts( $key, $atts );
	$css  = yatoon_component_scoped_css( $key, $atts );
	if ( '' !== $css ) {
		$html = '<style class="yatoon-component-style">' . $css . '</style>' . $html;
	}
	if ( ! empty( $atts['max_width'] ) ) {
		$html = '<div class="yatoon-component-width" style="max-width:' . (int) $atts['max_width'] . 'px;margin-left:auto;margin-right:auto">' . $html . '</div>';
	}
	return $html;
}

/**
 * Shortcodes placed directly ([yatoon_menu layout="auto2"]) get the same options as widgets.
 *
 * @param string       $output Shortcode output.
 * @param string       $tag    Shortcode tag.
 * @param array|string $attr   Shortcode attributes.
 * @return string
 */
function yatoon_component_shortcode_tag( $output, $tag, $attr ) {
	if ( ! is_string( $output ) || 0 !== strpos( (string) $tag, 'yatoon_' ) ) {
		return $output;
	}
	foreach ( yatoon_components() as $key => $component ) {
		if ( $component['shortcode'] === $tag ) {
			return yatoon_component_decorate( $key, $output, $attr );
		}
	}
	return $output;
}
add_filter( 'do_shortcode_tag', 'yatoon_component_shortcode_tag', 10, 3 );

/**
 * The component's live markup (same as its shortcode), with this placement's options.
 *
 * @param string $key  Component slug.
 * @param array  $atts Widget options (see yatoon_component_attributes()).
 * @return string
 */
function yatoon_component_output( $key, $atts = array() ) {
	$component = yatoon_component( $key );
	if ( ! $component ) {
		return '';
	}
	$atts = yatoon_component_normalize_atts( $key, $atts );
	return yatoon_component_decorate( $key, (string) call_user_func( $component['callback'], $atts ), $atts );
}

/**
 * Field definitions for editors (block editor, Brizy): translated labels, no PHP-only details.
 *
 * @param string $key Component slug.
 * @return array<int,array<string,mixed>>
 */
function yatoon_component_fields_for_editor( $key ) {
	$fields = array();
	foreach ( yatoon_component_attributes( $key ) as $name => $field ) {
		$entry = array(
			'name'    => $name,
			'type'    => (string) ( $field['type'] ?? 'text' ),
			'label'   => (string) ( $field['label'] ?? $name ),
			'help'    => (string) ( $field['help'] ?? '' ),
			'group'   => (string) ( $field['group'] ?? 'content' ),
			'default' => $field['default'] ?? '',
		);
		if ( isset( $field['choices'] ) ) {
			$entry['choices'] = array();
			foreach ( (array) $field['choices'] as $value => $label ) {
				$entry['choices'][] = array(
					'value' => (string) $value,
					'label' => (string) $label,
				);
			}
		}
		foreach ( array( 'min', 'max' ) as $limit ) {
			if ( isset( $field[ $limit ] ) ) {
				$entry[ $limit ] = (int) $field[ $limit ];
			}
		}
		$fields[] = $entry;
	}
	return $fields;
}

/**
 * True while a page builder is editing or previewing the layout.
 * The real ordering app is not started there: it would capture clicks and
 * its fixed element IDs would collide with the builder's own preview copies.
 *
 * @return bool
 */
function yatoon_builder_is_editing() {
	$editing = false;
	if ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance ) ) {
		$elementor = \Elementor\Plugin::$instance;
		if ( ( isset( $elementor->editor ) && method_exists( $elementor->editor, 'is_edit_mode' ) && $elementor->editor->is_edit_mode() )
			|| ( isset( $elementor->preview ) && method_exists( $elementor->preview, 'is_preview_mode' ) && $elementor->preview->is_preview_mode() ) ) {
			$editing = true;
		}
	}
	if ( ! $editing && class_exists( 'FLBuilderModel' ) && method_exists( 'FLBuilderModel', 'is_builder_active' ) && FLBuilderModel::is_builder_active() ) {
		$editing = true;
	}
	if ( ! $editing && function_exists( 'bricks_is_builder' ) && ( bricks_is_builder() || ( function_exists( 'bricks_is_builder_call' ) && bricks_is_builder_call() ) ) ) {
		$editing = true;
	}
	if ( ! $editing && function_exists( 'et_core_is_fb_enabled' ) && et_core_is_fb_enabled() ) {
		$editing = true;
	}
	// phpcs:ignore WordPress.Security.NonceVerification -- Read-only check of the Divi Visual Builder render request.
	if ( ! $editing && wp_doing_ajax() && isset( $_REQUEST['action'] ) && 0 === strpos( sanitize_key( wp_unslash( $_REQUEST['action'] ) ), 'et_fb_' ) ) {
		$editing = true;
	}
	return (bool) apply_filters( 'yatoon_builder_is_editing', $editing );
}

/**
 * Static preview card shown inside page builders.
 *
 * @param string $key Component slug.
 * @return string
 */
function yatoon_builder_placeholder( $key ) {
	$component = yatoon_component( $key );
	if ( ! $component ) {
		return '';
	}
	$html  = '<div class="yatoon-builder-placeholder" style="border:2px dashed #cbd5e1;border-radius:12px;padding:28px 24px;text-align:center;background:#f8fafc;color:#0f172a;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',sans-serif">';
	$html .= '<span class="dashicons dashicons-' . esc_attr( $component['dashicon'] ) . '" style="font-size:32px;width:32px;height:32px;color:#64748b" aria-hidden="true"></span>';
	$html .= '<p style="margin:10px 0 4px;font-size:17px;font-weight:700">' . esc_html( $component['title'] ) . '</p>';
	$html .= '<p style="margin:0;font-size:14px;color:#475569">' . esc_html( $component['description'] ) . '</p>';
	$html .= '<p style="margin:10px 0 0;font-size:12px;color:#64748b">' . esc_html__( 'Shown here as a placeholder. Open the published page to see it live.', 'yatoon-menu-online-ordering' ) . '</p>';
	$html .= '</div>';
	return $html;
}

/**
 * Builder output: a placeholder while editing, otherwise the live component.
 *
 * @param string $key  Component slug.
 * @param array  $atts Widget options.
 * @return string
 */
function yatoon_builder_render( $key, $atts = array() ) {
	return yatoon_builder_is_editing() ? yatoon_builder_placeholder( $key ) : yatoon_component_output( $key, $atts );
}

/**
 * Whether saved content contains a component, placed as a shortcode, a block or a builder module.
 *
 * @param string $content   Post content or builder data.
 * @param string $shortcode Shortcode tag, e.g. yatoon_menu.
 * @return bool
 */
function yatoon_content_has_component( $content, $shortcode ) {
	$content = (string) $content;
	if ( '' === $content ) {
		return false;
	}
	if ( has_shortcode( $content, $shortcode ) ) {
		return true;
	}
	// A plain map, not yatoon_components(): that translates its labels, and this check runs inside the
	// gettext filter (language selection), so calling it from here would recurse without end.
	$map = array(
		'yatoon_menu'         => 'menu',
		'yatoon_order_status' => 'order-status',
		'yatoon_reservations' => 'reservations',
		'yatoon_kitchen'      => 'kitchen',
		'yatoon_gift_cards'   => 'gift-cards',
	);
	if ( ! isset( $map[ $shortcode ] ) ) {
		return false;
	}
	$key = $map[ $shortcode ];
	return (bool) preg_match( '#<!--\s+wp:yatoon/' . preg_quote( $key, '#' ) . '[\s/]#', $content )
		|| false !== strpos( $content, 'yatoon-ordering-' . $key . '"' )
		|| false !== strpos( $content, '[yatoon_ordering_' . str_replace( '-', '_', $key ) );
}

/**
 * Searchable text of a stored post meta value. Brizy keeps its compiled page base64-encoded
 * under brizy-compiled-sections; it is decoded so shortcodes placed with Brizy are found.
 *
 * @param string $meta_key Meta key.
 * @param mixed  $value    Raw (still serialized) meta value.
 * @return string
 */
function yatoon_meta_text( $meta_key, $value ) {
	if ( ! is_string( $value ) ) {
		return '';
	}
	if ( 'brizy-compiled-sections' === $meta_key && '' !== $value ) {
		$decoded = base64_decode( $value, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Brizy's own storage format.
		return is_string( $decoded ) ? stripslashes( $decoded ) : '';
	}
	return $value;
}
