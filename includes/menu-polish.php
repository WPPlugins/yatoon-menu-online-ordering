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
 * Translate a known dietary or merchandising label.
 *
 * @param string $tag Stored tag.
 * @return string Display label.
 */
function yatoon_menu_diet_label( $tag ) {
	$labels = array(
		'popular'      => __( 'Popular', 'yatoon-menu-online-ordering' ),
		'new'          => __( 'New', 'yatoon-menu-online-ordering' ),
		'spicy'        => __( 'Spicy', 'yatoon-menu-online-ordering' ),
		'vegan'        => __( 'Vegan', 'yatoon-menu-online-ordering' ),
		'gluten_free'  => __( 'Gluten-free', 'yatoon-menu-online-ordering' ),
		'vegetarian'   => __( 'Vegetarian', 'yatoon-menu-online-ordering' ),
		'gluten-free'  => __( 'Gluten-free', 'yatoon-menu-online-ordering' ),
		'chef_special' => __( 'Chef special', 'yatoon-menu-online-ordering' ),
		'limited'      => __( 'Limited', 'yatoon-menu-online-ordering' ),
	);
	return $labels[ strtolower( $tag ) ] ?? ucfirst( $tag );
}

/**
 * List supported allergen labels.
 *
 * @return array Labels keyed by stable identifiers.
 */
function yatoon_menu_allergen_labels() {
	return array(
		'gluten'      => __( 'Cereals containing gluten', 'yatoon-menu-online-ordering' ),
		'crustaceans' => __( 'Crustaceans', 'yatoon-menu-online-ordering' ),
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
	foreach ( yatoon_menu_allergen_labels() as $key => $label ) {
		?>
		<label style="display:inline-flex;gap:5px;margin:0 14px 10px 0"><input type="checkbox" name="yatoon_allergens[]" value="<?php echo esc_attr( $key ); ?>" <?php checked( isset( $selected[ $key ] ) ); ?>><?php echo esc_html( $label ); ?></label>
		<?php
	}
	?>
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
	wp_enqueue_script( 'yatoon-menu-only-layout', YATOON_MENU_URL . 'assets/js/menu-only-layout.js', array( 'yatoon-menu' ), filemtime( YATOON_MENU_PATH . 'assets/js/menu-only-layout.js' ), true );
	wp_set_script_translations( 'yatoon-menu', 'yatoon-menu-online-ordering', YATOON_MENU_PATH . 'languages' );
	$allergens = array();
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
		$allergens[ $item->id ] = array_values( yatoon_menu_dish_allergens( $item->id ) ); }
	$config = array(
		'allergens'        => $allergens,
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
