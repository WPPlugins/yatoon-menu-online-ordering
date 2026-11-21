<?php
/**
 * Menu information, structured data and optional ecommerce integrations.
 *
 * @package Yatoon_Menu
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'init',
	function () {
		load_plugin_textdomain( // phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound -- Loads translation files bundled in /languages.
			 'yatoon-menu-online-ordering', false, dirname( plugin_basename( YATOON_MENU_PATH . 'yatoon-menu.php' ) ) . '/languages' );
	},
	0
);

/**
 * Attach language catalogues to staff scripts as well as the public menu.
 *
 * @return void
 */
function yatoon_menu_polish_script_languages() {
	foreach ( array( 'yatoon-menu', 'yatoon-workflow', 'yatoon-notify', 'yatoon-staff-alerts', 'yatoon-kitchen-workflow' ) as $handle ) {
		if ( wp_script_is( $handle, 'registered' ) ) {
			wp_set_script_translations( $handle, 'yatoon-menu-online-ordering', YATOON_MENU_PATH . 'languages' );
		}
	}
}
add_action( 'wp_print_footer_scripts', 'yatoon_menu_polish_script_languages', 1 );
add_action( 'admin_print_footer_scripts', 'yatoon_menu_polish_script_languages', 1 );

/**
 * Refresh cached pages after visible menu information or integration preferences change.
 *
 * @param string $option Changed option name.
 * @return void
 */
function yatoon_menu_polish_cache_changed( $option ) {
	if ( in_array( $option, array( 'yatoon_menu_visual_theme', 'yatoon_menu_analytics_enabled', 'yatoon_menu_schema_enabled' ), true ) || preg_match( '/^yatoon_menu_(allergens|pairings)_[0-9]+$/', $option ) ) {
		// Reuse the existing once-per-site page-cache invalidation; no logo data is changed.
		yatoon_menu_logo_cache_changed( 'yatoon_menu_restaurant_logo_id' );
	}
}
add_action( 'added_option', 'yatoon_menu_polish_cache_changed' );
add_action( 'updated_option', 'yatoon_menu_polish_cache_changed' );
add_action( 'deleted_option', 'yatoon_menu_polish_cache_changed' );

/**
 * Normalise a stored tag key (hyphen form, lower case).
 *
 * @param string $tag Stored tag.
 * @return string Normalised key.
 */
function yatoon_menu_tag_key( $tag ) {
	return str_replace( array( '_', ' ' ), '-', strtolower( trim( (string) $tag ) ) );
}

/**
 * Dish tags the restaurant can switch on per dish.
 *
 * Spice level is stored in the same tags column as spicy-1 (mild), spicy-2
 * (medium) and spicy-3 (hot); plain "spicy" is the original, level-less tag.
 *
 * @return array Definitions keyed by tag: label, icon, kind (badge|diet|spice|notice).
 */
function yatoon_menu_tag_definitions() {
	$defs = array(
		'popular'      => array( 'label' => __( 'Popular', 'yatoon-menu-online-ordering' ), 'icon' => '', 'kind' => 'badge' ),
		'new'          => array( 'label' => __( 'New', 'yatoon-menu-online-ordering' ), 'icon' => '', 'kind' => 'badge' ),
		'chef-special' => array( 'label' => __( 'Chef special', 'yatoon-menu-online-ordering' ), 'icon' => '', 'kind' => 'badge' ),
		'limited'      => array( 'label' => __( 'Limited', 'yatoon-menu-online-ordering' ), 'icon' => '', 'kind' => 'badge' ),
		'spicy'        => array( 'label' => __( 'Spicy', 'yatoon-menu-online-ordering' ), 'icon' => "\xF0\x9F\x8C\xB6\xEF\xB8\x8F", 'kind' => 'spice' ),
		'spicy-1'      => array( 'label' => __( 'Mild', 'yatoon-menu-online-ordering' ), 'icon' => "\xF0\x9F\x8C\xB6\xEF\xB8\x8F", 'kind' => 'spice' ),
		'spicy-2'      => array( 'label' => __( 'Medium', 'yatoon-menu-online-ordering' ), 'icon' => str_repeat( "\xF0\x9F\x8C\xB6\xEF\xB8\x8F", 2 ), 'kind' => 'spice' ),
		'spicy-3'      => array( 'label' => __( 'Hot', 'yatoon-menu-online-ordering' ), 'icon' => str_repeat( "\xF0\x9F\x8C\xB6\xEF\xB8\x8F", 3 ), 'kind' => 'spice' ),
		'vegetarian'   => array( 'label' => __( 'Vegetarian', 'yatoon-menu-online-ordering' ), 'icon' => "\xF0\x9F\xA5\xAC", 'kind' => 'diet' ),
		'vegan'        => array( 'label' => __( 'Vegan', 'yatoon-menu-online-ordering' ), 'icon' => "\xF0\x9F\x8C\xB1", 'kind' => 'diet' ),
		'gluten-free'  => array( 'label' => __( 'Gluten-free', 'yatoon-menu-online-ordering' ), 'icon' => "\xF0\x9F\x8C\xBE", 'kind' => 'diet' ),
		'dairy-free'   => array( 'label' => __( 'Dairy-free', 'yatoon-menu-online-ordering' ), 'icon' => "\xF0\x9F\xA5\x9B", 'kind' => 'diet' ),
		'raw'          => array( 'label' => __( 'Raw or undercooked', 'yatoon-menu-online-ordering' ), 'icon' => "\xE2\x9A\xA0\xEF\xB8\x8F", 'kind' => 'notice' ),
	);
	return apply_filters( 'yatoon_menu_tag_definitions', $defs );
}

/**
 * Translate a known dietary or merchandising label.
 *
 * @param string $tag Stored tag.
 * @return string Display label.
 */
function yatoon_menu_diet_label( $tag ) {
	$defs = yatoon_menu_tag_definitions();
	$key  = yatoon_menu_tag_key( $tag );
	return isset( $defs[ $key ] ) ? $defs[ $key ]['label'] : ucfirst( str_replace( '-', ' ', $key ) );
}

/**
 * Tags a dish can be filtered by on the storefront.
 *
 * @param object $item Dish row.
 * @return array Filter keys (vegetarian, vegan, gluten-free, dairy-free, spicy).
 */
function yatoon_menu_filter_tags( $item ) {
	$keys = array_map( 'yatoon_menu_tag_key', (array) $item->tags );
	$out  = array_values( array_intersect( array( 'vegetarian', 'vegan', 'gluten-free', 'dairy-free' ), $keys ) );
	foreach ( $keys as $key ) {
		if ( 0 === strpos( $key, 'spicy' ) ) {
			$out[] = 'spicy';
			break;
		}
	}
	return $out;
}

/**
 * Render a dish's tags as icon + label pills.
 *
 * Every pill carries a text label, so an icon is never the only signal.
 *
 * @param object $item Dish row.
 * @return string Escaped HTML (empty when the dish has no tags).
 */
function yatoon_menu_tag_chips_html( $item ) {
	$defs = yatoon_menu_tag_definitions();
	$html = '';
	foreach ( (array) $item->tags as $tag ) {
		$key = yatoon_menu_tag_key( $tag );
		if ( isset( $defs[ $key ] ) ) {
			$def   = $defs[ $key ];
			$kind  = $def['kind'];
			$label = $def['label'];
			$icon  = $def['icon'];
		} else {
			$kind  = 'badge';
			$label = yatoon_menu_diet_label( $tag );
			$icon  = '';
		}
		$classes = 'yatoon-item-tag yatoon-tag-' . str_replace( '-', '_', $key ) . ' yatoon-tag-kind-' . $kind;
		if ( 'spice' === $kind ) {
			$classes .= ' yatoon-tag-spicy';
		}
		$html .= '<span class="' . esc_attr( $classes ) . '">';
		if ( '' !== $icon ) {
			$html .= '<span class="yatoon-tag-icon" aria-hidden="true">' . esc_html( $icon ) . '</span>';
		}
		if ( 'spice' === $kind && 'spicy' !== $key ) {
			/* translators: %s: spice level such as Mild, Medium or Hot. */
			$html .= '<span class="yatoon-sr-only">' . esc_html( sprintf( __( 'Spice level: %s', 'yatoon-menu-online-ordering' ), $label ) ) . '</span><span aria-hidden="true">' . esc_html( $label ) . '</span>';
		} else {
			$html .= '<span class="yatoon-tag-text">' . esc_html( $label ) . '</span>';
		}
		$html .= '</span>';
	}
	return $html;
}

/**
 * List supported allergen labels.
 *
 * @return array Labels keyed by stable identifiers.
 */
function yatoon_menu_allergen_labels() {
	return array(
		'gluten'      => __( 'Cereals containing gluten', 'yatoon-menu-online-ordering' ),
		'wheat'       => __( 'Wheat', 'yatoon-menu-online-ordering' ),
		'crustaceans' => __( 'Crustacean shellfish', 'yatoon-menu-online-ordering' ),
		'eggs'        => __( 'Eggs', 'yatoon-menu-online-ordering' ),
		'fish'        => __( 'Fish', 'yatoon-menu-online-ordering' ),
		'peanuts'     => __( 'Peanuts', 'yatoon-menu-online-ordering' ),
		'soy'         => __( 'Soy', 'yatoon-menu-online-ordering' ),
		'milk'        => __( 'Milk', 'yatoon-menu-online-ordering' ),
		'nuts'        => __( 'Tree nuts', 'yatoon-menu-online-ordering' ),
		'celery'      => __( 'Celery', 'yatoon-menu-online-ordering' ),
		'mustard'     => __( 'Mustard', 'yatoon-menu-online-ordering' ),
		'sesame'      => __( 'Sesame', 'yatoon-menu-online-ordering' ),
		'sulphites'   => __( 'Sulphites', 'yatoon-menu-online-ordering' ),
		'lupin'       => __( 'Lupin', 'yatoon-menu-online-ordering' ),
		'molluscs'    => __( 'Molluscs', 'yatoon-menu-online-ordering' ),
	);
}

/**
 * Allergens that U.S. law treats as major (FDA nine).
 *
 * @return array Allergen keys.
 */
function yatoon_menu_major_allergen_keys() {
	return array( 'milk', 'eggs', 'fish', 'crustaceans', 'nuts', 'peanuts', 'wheat', 'soy', 'sesame' );
}

/**
 * Icon shown before an allergen name. The text label is always shown too.
 *
 * @param string $key Allergen key.
 * @return string Emoji icon.
 */
function yatoon_menu_allergen_icon( $key ) {
	$icons = array(
		'milk'        => "\xF0\x9F\xA5\x9B",
		'eggs'        => "\xF0\x9F\xA5\x9A",
		'fish'        => "\xF0\x9F\x90\x9F",
		'crustaceans' => "\xF0\x9F\xA6\x90",
		'molluscs'    => "\xF0\x9F\x90\x9A",
		'nuts'        => "\xF0\x9F\x8C\xB0",
		'peanuts'     => "\xF0\x9F\xA5\x9C",
		'wheat'       => "\xF0\x9F\x8C\xBE",
		'gluten'      => "\xF0\x9F\x8C\xBE",
		'soy'         => "\xF0\x9F\xAB\x98",
		'celery'      => "\xF0\x9F\xA5\xAC",
	);
	$icon = $icons[ $key ] ?? "\xE2\x9A\xA0\xEF\xB8\x8F";
	return apply_filters( 'yatoon_menu_allergen_icon', $icon, $key );
}

/**
 * Allergens of a dish as "icon label" strings keyed by allergen key.
 *
 * @param int $id Dish identifier.
 * @return array Display strings.
 */
function yatoon_menu_dish_allergen_display( $id ) {
	$out = array();
	foreach ( yatoon_menu_dish_allergens( $id ) as $key => $label ) {
		$out[ $key ] = yatoon_menu_allergen_icon( $key ) . ' ' . $label;
	}
	return $out;
}

/**
 * Read confirmed allergens for a dish.
 *
 * @param int $id Dish identifier.
 * @return array Whitelisted labels.
 */
function yatoon_menu_dish_allergens( $id ) {
	$keys = (array) get_option( 'yatoon_menu_allergens_' . absint( $id ), array() );
	return array_intersect_key( yatoon_menu_allergen_labels(), array_flip( array_filter( $keys, 'is_string' ) ) );
}

/**
 * Explain incomplete allergen information and shared preparation areas.
 *
 * @return string Public notice.
 */
function yatoon_menu_allergy_notice() {
	return __( 'Please tell the restaurant about allergies before ordering. Shared preparation areas may cause cross-contact; a dish without listed allergens is not a guarantee.', 'yatoon-menu-online-ordering' );
}

/**
 * Render allergen and optional Premium pairing fields.
 *
 * @param int $id Dish identifier.
 * @return void
 */
function yatoon_menu_dish_fields( $id ) {
	$selected = yatoon_menu_dish_allergens( $id );
	?><tr><th><?php esc_html_e( 'Allergen information', 'yatoon-menu-online-ordering' ); ?></th><td><input type="hidden" name="yatoon_allergens_present" value="1"><fieldset class="yatoon-allergen-fields"><legend class="screen-reader-text"><?php esc_html_e( 'Contains these allergens', 'yatoon-menu-online-ordering' ); ?></legend>
	<?php
	$labels = yatoon_menu_allergen_labels();
	$major  = array_intersect_key( $labels, array_flip( yatoon_menu_major_allergen_keys() ) );
	$more   = array_diff_key( $labels, $major );
	$chip   = static function ( $key, $label ) use ( $selected ) {
		?>
		<label class="yatoon-check-chip"><input type="checkbox" name="yatoon_allergens[]" value="<?php echo esc_attr( $key ); ?>" <?php checked( isset( $selected[ $key ] ) ); ?>><span class="yatoon-check-icon" aria-hidden="true"><?php echo esc_html( yatoon_menu_allergen_icon( $key ) ); ?></span><span class="yatoon-check-text"><?php echo esc_html( $label ); ?></span></label>
		<?php
	};
	?>
	<p class="description yatoon-check-heading"><strong><?php esc_html_e( 'Major U.S. allergens', 'yatoon-menu-online-ordering' ); ?></strong></p>
	<div class="yatoon-check-grid">
	<?php
	foreach ( $major as $key => $label ) {
		$chip( $key, $label );
	}
	?>
	</div>
	<details class="yatoon-allergen-more"<?php echo array_intersect_key( $selected, $more ) ? ' open' : ''; ?>><summary><?php esc_html_e( 'More allergens (EU and other)', 'yatoon-menu-online-ordering' ); ?></summary><div class="yatoon-check-grid">
	<?php
	foreach ( $more as $key => $label ) {
		$chip( $key, $label );
	}
	?>
	</div></details>
	</fieldset><p class="description"><?php esc_html_e( 'Select ingredients confirmed by your kitchen. An empty list means information has not been supplied; it does not mean allergen-free.', 'yatoon-menu-online-ordering' ); ?></p></td></tr>
	<?php
	do_action( 'yatoon_menu_dish_extra_fields', $id );
}

add_action( 'yatoon_menu_item_saved', 'yatoon_menu_save_allergens' );
/**
 * Save the submitted allergen list after a successful dish save.
 *
 * @param int $id Saved dish identifier.
 * @return void
 */
function yatoon_menu_save_allergens( $id ) {
	// phpcs:ignore WordPress.WP.Capabilities.Unknown -- Registered in includes/roles.php.
	if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'yatoon_manage_menu' ) ) {
		return; }
	if ( ! isset( $_POST['yatoon_allergens_present'] ) ) {
		return; }
	check_admin_referer( 'yatoon_item_save' );
	$keys = isset( $_POST['yatoon_allergens'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['yatoon_allergens'] ) ) : array();
	update_option( 'yatoon_menu_allergens_' . absint( $id ), array_values( array_intersect( $keys, array_keys( yatoon_menu_allergen_labels() ) ) ), false );
}

/**
 * Describe the actual menu without inventing reviews or dietary claims.
 *
 * @param array $items Public menu items.
 * @return string Hex-escaped JSON-LD markup.
 */
function yatoon_menu_schema( $items ) {
	if ( ! get_option( 'yatoon_menu_schema_enabled', 1 ) || ! apply_filters( 'yatoon_menu_enable_schema', true ) ) {
		return ''; }
	$url = get_permalink();
	if ( ! $url ) {
		$url = home_url( '/' ); }
	$sections = array();
	foreach ( $items as $item ) {
		$entry = array(
			'@type'       => 'MenuItem',
			'@id'         => $url . '#dish-' . $item->id,
			'name'        => $item->name,
			'description' => wp_strip_all_tags( $item->description ),
			'offers'      => array(
				'@type'         => 'Offer',
				'price'         => number_format( (float) $item->price, yatoon_currency_decimals(), '.', '' ),
				'priceCurrency' => yatoon_currency_code(),
			),
		);
		$diet_map = array(
			'vegan'       => 'VeganDiet',
			'vegetarian'  => 'VegetarianDiet',
			'gluten-free' => 'GlutenFreeDiet',
		);
		$diets    = array();
		foreach ( (array) $item->tags as $tag ) {
			$key = yatoon_menu_tag_key( $tag );
			if ( isset( $diet_map[ $key ] ) ) {
				$diets[] = 'https://schema.org/' . $diet_map[ $key ];
			}
		}
		if ( $diets ) {
			$entry['suitableForDiet'] = $diets;
		}
		if ( $item->image_url ) {
			$entry['image'] = esc_url_raw( $item->image_url ); }
		$entry['offers']['availability'] = ( 0 === (int) $item->stock_qty || (int) ( get_option( 'yatoon_menu_temporary_soldout', array() )[ $item->id ] ?? 0 ) > time() ) ? 'https://schema.org/OutOfStock' : 'https://schema.org/InStock';
		$sections[ $item->category ][]   = $entry;
	}
	$menu = array(
		'@type'          => 'Menu',
		'@id'            => $url . '#restaurant-menu',
		'name'           => __( 'Restaurant menu', 'yatoon-menu-online-ordering' ),
		'hasMenuSection' => array(),
	);
	foreach ( $sections as $name => $entries ) {
		$menu['hasMenuSection'][] = array(
			'@type'       => 'MenuSection',
			'name'        => $name,
			'hasMenuItem' => $entries,
		); }
	$restaurant = array(
		'@type'   => 'Restaurant',
		'@id'     => $url . '#restaurant',
		'name'    => yatoon_setting( 'restaurant_name', get_bloginfo( 'name' ) ),
		'url'     => home_url( '/' ),
		'hasMenu' => array( '@id' => $menu['@id'] ),
	);
	if ( yatoon_menu_restaurant_logo_url() ) {
		$restaurant['image'] = yatoon_menu_restaurant_logo_url(); }
	if ( yatoon_setting( 'restaurant_phone' ) ) {
		$restaurant['telephone'] = yatoon_setting( 'restaurant_phone' ); }
	if ( yatoon_setting( 'restaurant_address' ) ) {
		$restaurant['address'] = yatoon_setting( 'restaurant_address' ); }
	$data = apply_filters(
		'yatoon_menu_structured_data',
		array(
			'@context' => 'https://schema.org',
			'@graph'   => array( $restaurant, $menu ),
		)
	);
	return '<script type="application/ld+json" class="yatoon-menu-schema">' . wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . '</script>';
}

/**
 * Dietary filter layout, printed with the page so cached or optimised stylesheet files cannot change it.
 *
 * @return string CSS.
 */
function yatoon_menu_dietary_css() {
	$wrap  = '#yatoon-app#yatoon-app #yatoon-wrap#yatoon-wrap';
	$arrow = "url(\"data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='14' height='14' viewBox='0 0 24 24' fill='none' stroke='%23556' stroke-width='2.5' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M6 9l6 6 6-6'/%3E%3C/svg%3E\")";
	return $wrap . ' .yatoon-dietary{display:flex!important;flex-direction:row!important;flex-wrap:nowrap;justify-content:flex-start!important;align-items:center!important;gap:12px;margin:12px 0 16px!important;padding:0 14px!important}'
		. $wrap . ' .yatoon-dietary label{display:inline-block!important;flex:0 0 auto;width:auto!important;margin:0!important;padding:0!important;color:var(--yt-theme-text,#172033);font-size:14px!important;font-weight:700!important;line-height:1.2!important;letter-spacing:0!important;text-transform:none!important;white-space:nowrap}'
		. $wrap . ' select#yatoon-dietary-preference{-webkit-appearance:none!important;-moz-appearance:none!important;appearance:none!important;display:block!important;box-sizing:border-box!important;flex:0 0 auto!important;width:172px!important;min-width:0!important;max-width:100%!important;height:40px!important;min-height:40px!important;margin:0!important;padding:0 38px 0 14px!important;border:1px solid var(--yt-theme-line,#d5dce5)!important;border-radius:10px!important;background:var(--yt-theme-surface,#fff) ' . $arrow . ' no-repeat right 14px center!important;background-size:14px 14px!important;box-shadow:none!important;color:var(--yt-theme-text,#172033)!important;font-family:inherit;font-size:14px!important;font-weight:600!important;line-height:38px!important;text-transform:none!important;text-overflow:ellipsis;cursor:pointer}'
		. $wrap . ' select#yatoon-dietary-preference:focus-visible{outline:2px solid var(--yt-theme-accent,#182133);outline-offset:2px}';
}

add_action( 'yatoon_menu_assets_enqueued', 'yatoon_menu_polish_assets' );
/**
 * Load shared styles and public menu information.
 *
 * @return void
 */
function yatoon_menu_polish_assets() {
	wp_enqueue_style( 'yatoon-polish', YATOON_MENU_URL . 'assets/css/polish.css', array( 'yatoon-menu' ), filemtime( YATOON_MENU_PATH . 'assets/css/polish.css' ) );
	wp_enqueue_style( 'yatoon-refresh', YATOON_MENU_URL . 'assets/css/refresh.css', array( 'yatoon-menu', 'yatoon-polish' ), filemtime( YATOON_MENU_PATH . 'assets/css/refresh.css' ) );
	wp_enqueue_style( 'yatoon-storefront', YATOON_MENU_URL . 'assets/css/storefront.css', array( 'yatoon-refresh', 'yatoon-restaurant-header' ), YATOON_MENU_VERSION . '.' . filemtime( YATOON_MENU_PATH . 'assets/css/storefront.css' ) );
	wp_add_inline_style( 'yatoon-storefront', yatoon_menu_dietary_css() );
	wp_enqueue_script( 'yatoon-menu-only-layout', YATOON_MENU_URL . 'assets/js/menu-only-layout.js', array( 'yatoon-menu' ), filemtime( YATOON_MENU_PATH . 'assets/js/menu-only-layout.js' ), true );
	wp_set_script_translations( 'yatoon-menu', 'yatoon-menu-online-ordering', YATOON_MENU_PATH . 'languages' );
	$allergens = array();
	$tag_chips = array();
	$items     = yatoon_get_display_menu_items();
	if ( function_exists( 'wp_prime_option_caches' ) ) {
		wp_prime_option_caches(
			array_map(
				function ( $item ) {
					return 'yatoon_menu_allergens_' . $item->id;
				},
				$items
			)
		);
	}
	foreach ( $items as $item ) {
		$allergens[ $item->id ] = array_values( yatoon_menu_dish_allergen_display( $item->id ) );
		$chips                  = yatoon_menu_tag_chips_html( $item );
		if ( '' !== $chips ) {
			$tag_chips[ $item->id ] = $chips;
		}
	}
	$config = array(
		'allergens'        => $allergens,
		'tagChips'         => $tag_chips,
		'allergyNotice'    => yatoon_menu_allergy_notice(),
		'recommendations'  => array(),
		'analyticsEnabled' => (bool) get_option( 'yatoon_menu_analytics_enabled', false ),
	);
	wp_localize_script( 'yatoon-menu', 'yatoonCommerce', apply_filters( 'yatoon_menu_commerce_config', $config ) );
}

add_action(
	'admin_menu',
	function () {
		add_submenu_page( 'yatoon-menu', __( 'Analytics & integrations', 'yatoon-menu-online-ordering' ), __( 'Analytics & integrations', 'yatoon-menu-online-ordering' ), 'manage_options', 'yatoon-menu-insights', 'yatoon_menu_insights_page' );
	},
	42
);
/**
 * Render and validate administrator analytics preferences.
 *
 * @return void
 */
function yatoon_menu_insights_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return; }
	if ( isset( $_POST['yatoon_save_insights'] ) ) {
		check_admin_referer( 'yatoon_menu_insights' );
		update_option( 'yatoon_menu_analytics_enabled', isset( $_POST['analytics_enabled'] ) ? 1 : 0 );
		update_option( 'yatoon_menu_schema_enabled', isset( $_POST['schema_enabled'] ) ? 1 : 0 );
		echo '<div class="notice notice-success"><p>' . esc_html__( 'Integration settings saved.', 'yatoon-menu-online-ordering' ) . '</p></div>';
	}
	?>
	<div class="wrap yatoon-wrap yatoon-insights"><h1><?php esc_html_e( 'Analytics & integrations', 'yatoon-menu-online-ordering' ); ?></h1><div class="yatoon-card">
	    <form method="post">
	    <?php wp_nonce_field( 'yatoon_menu_insights' ); ?>
	    <p><label><input type="checkbox" name="schema_enabled" value="1" <?php checked( (bool) get_option( 'yatoon_menu_schema_enabled', 1 ) ); ?>><?php esc_html_e( 'Publish menu structured data for search engines', 'yatoon-menu-online-ordering' ); ?></label></p>
	    <p><?php esc_html_e( 'Helps search engines understand dishes and prices. Disable this if another plugin already supplies menu schema; special search displays are not guaranteed.', 'yatoon-menu-online-ordering' ); ?></p><hr><p><label><input type="checkbox" name="analytics_enabled" value="1" <?php checked( (bool) get_option( 'yatoon_menu_analytics_enabled', false ) ); ?>><?php esc_html_e( 'Enable ecommerce events for my connected analytics tools', 'yatoon-menu-online-ordering' ); ?></label></p>
	    <p><?php esc_html_e( 'Connect your existing consent manager and Google Tag Manager or Meta Pixel. No tracking scripts are installed by this plugin, and nothing is forwarded before visitor consent.', 'yatoon-menu-online-ordering' ); ?></p>
	    <p><?php esc_html_e( 'Events include viewing dishes, adding items, starting checkout and confirmed orders. Customer names, contact details, addresses and order notes are excluded.', 'yatoon-menu-online-ordering' ); ?></p>
	    <details><summary>
	    <?php esc_html_e( 'Developer connection guide', 'yatoon-menu-online-ordering' ); ?></summary>
	    <p><?php esc_html_e( 'After consent, call window.YatoonAnalytics.setConsent({analytics:true, marketing:true}). Revoke either category by setting it to false. Preferences are not persisted by this plugin; restore them from your consent manager on each page.', 'yatoon-menu-online-ordering' ); ?></p>
	    <p><?php esc_html_e( 'GA4 events use the dataLayer ecommerce object. Meta events use your existing fbq function. The yatoon:ecommerce DOM event is emitted only after analytics or marketing consent.', 'yatoon-menu-online-ordering' ); ?></p>
	    </details>
	    <p><button class="button button-primary" name="yatoon_save_insights" value="1"><?php esc_html_e( 'Save integration settings', 'yatoon-menu-online-ordering' ); ?></button></p>
	    </form>
	    </div>
	    </div>
	<?php
}
