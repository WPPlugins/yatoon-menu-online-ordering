<?php
/**
 * Restaurant colour themes shared by Free and Premium.
 *
 * @package Yatoon_Menu
 */

defined( 'ABSPATH' ) || exit;

/** Desktop maximum column counts; older saved layout values remain valid. */
function yatoon_menu_layout_options() {
    return array('single'=>__('1 column','yatoon-menu-online-ordering'),'auto2'=>__('Up to 2 columns','yatoon-menu-online-ordering'),'columns3'=>__('Up to 3 columns','yatoon-menu-online-ordering'),'columns4'=>__('Up to 4 columns','yatoon-menu-online-ordering'),'auto3'=>__('Automatic columns','yatoon-menu-online-ordering'));
}
function yatoon_menu_layout_value($value) {
    return is_string($value) && isset(yatoon_menu_layout_options()[$value]) ? $value : 'single';
}
function yatoon_menu_desktop_grid($layout) {
    $counts=array('single'=>1,'auto2'=>2,'columns3'=>3,'columns4'=>4);
    $layout=yatoon_menu_layout_value($layout);
    if(!isset($counts[$layout])){return 'repeat(auto-fill,minmax(min(100%,340px),1fr))';}
    $count=$counts[$layout];$gap=($count-1)*14;
    return 'repeat(auto-fit,minmax(min(100%,max(240px,calc((100% - '.$gap.'px) / '.$count.'))),1fr))';
}


/**
 * Get available colour palettes.
 *
 * @return array Theme definitions.
 */
function yatoon_menu_visual_themes() {
	return array(
		'custom'    => array(
			'name'        => __( 'Use my current colours', 'yatoon-menu-online-ordering' ),
			'description' => __( 'Keep the colours in Settings.', 'yatoon-menu-online-ordering' ),
			'group'       => 'daily',
			'accent'      => '#111827',
			'canvas'      => '#fafbfc',
			'soft'        => '#f1f4f6',
			'header'      => '#ffffff',
			'gold'        => '#e6e8eb',
		),
        'dark' => array(
            'name' => __( 'Midnight', 'yatoon-menu-online-ordering' ),
            'description' => __( 'Dark navy surfaces, clear text and amber controls.', 'yatoon-menu-online-ordering' ),
            'group' => 'daily', 'accent' => '#f5bd6a', 'canvas' => '#0e1724',
            'soft' => '#1c2b3e', 'header' => '#172231', 'gold' => '#43546a',
        ),
		'classic'   => array(
			'name'        => __( 'Modern Classic', 'yatoon-menu-online-ordering' ),
			'description' => __( 'Clean white cards and charcoal controls.', 'yatoon-menu-online-ordering' ),
			'group'       => 'daily',
			'accent'      => '#111827',
			'canvas'      => '#f7f8fa',
			'soft'        => '#edf0f4',
			'header'      => '#ffffff',
			'gold'        => '#d4dae3',
		),
		'cafe'      => array(
			'name'        => __( 'Warm Cafe', 'yatoon-menu-online-ordering' ),
			'description' => __( 'Cream, espresso and soft caramel.', 'yatoon-menu-online-ordering' ),
			'group'       => 'daily',
			'accent'      => '#6b422e',
			'canvas'      => '#fbf6ef',
			'soft'        => '#f2e7d9',
			'header'      => '#fffaf3',
			'gold'        => '#cfb08b',
		),
		'garden'    => array(
			'name'        => __( 'Fresh Garden', 'yatoon-menu-online-ordering' ),
			'description' => __( 'Sage surfaces and deep green accents.', 'yatoon-menu-online-ordering' ),
			'group'       => 'daily',
			'accent'      => '#166344',
			'canvas'      => '#f2f7f3',
			'soft'        => '#e3eee6',
			'header'      => '#f7fcf8',
			'gold'        => '#a7c5b0',
		),
		'christmas' => array(
			'name'        => __( 'Christmas', 'yatoon-menu-online-ordering' ),
			'description' => __( 'Evergreen, cranberry and a quiet touch of gold.', 'yatoon-menu-online-ordering' ),
			'group'       => 'seasonal',
			'accent'      => '#14513a',
			'canvas'      => '#f8f5ed',
			'soft'        => '#e8efe7',
			'header'      => '#14513a',
			'gold'        => '#d9bc75',
		),
		'newyear'   => array(
			'name'        => __( 'New Year', 'yatoon-menu-online-ordering' ),
			'description' => __( 'Midnight navy and champagne gold.', 'yatoon-menu-online-ordering' ),
			'group'       => 'seasonal',
			'accent'      => '#1b2945',
			'canvas'      => '#f5f6fa',
			'soft'        => '#e9edf5',
			'header'      => '#1b2945',
			'gold'        => '#d9bc75',
		),
		'lunar'     => array(
			'name'        => __( 'Lunar New Year', 'yatoon-menu-online-ordering' ),
			'description' => __( 'Celebration red, warm ivory and gold.', 'yatoon-menu-online-ordering' ),
			'group'       => 'seasonal',
			'accent'      => '#921f32',
			'canvas'      => '#fff7ef',
			'soft'        => '#f9e7e2',
			'header'      => '#921f32',
			'gold'        => '#d9b66b',
		),
	);
}

/**
 * Get the validated selected palette.
 *
 * @return string Theme key.
 */
function yatoon_menu_visual_theme_key() {
	$key = sanitize_key( (string) get_option( 'yatoon_menu_visual_theme', 'custom' ) );
	return isset( yatoon_menu_visual_themes()[ $key ] ) ? $key : 'custom';
}

/**
 * Load the selected palette for Yatoon components.
 *
 * @return void
 */
function yatoon_menu_visual_theme_assets() {
	$key = yatoon_menu_visual_theme_key();
	if ( 'custom' === $key ) {
		return; }
	$theme = yatoon_menu_visual_themes()[ $key ];
	$vars  = '';
	foreach ( array( 'accent', 'canvas', 'soft', 'header', 'gold' ) as $name ) {
		$vars .= '--yt-theme-' . $name . ':' . sanitize_hex_color( $theme[ $name ] ) . ';';
	}
	$vars .= '--yt-theme-on-accent:' . yatoon_frontend_contrast_color( $theme['accent'] ) . ';';
	$vars .= '--yt-theme-on-header:' . yatoon_frontend_contrast_color( $theme['header'] ) . ';';
	$file  = 'assets/css/appearance.css';
	wp_enqueue_style( 'yatoon-appearance', YATOON_MENU_URL . $file, array( 'yatoon-experience' ), YATOON_MENU_VERSION . '.' . filemtime( YATOON_MENU_PATH . $file ) );
	wp_add_inline_style( 'yatoon-appearance', '#yatoon-wrap#yatoon-wrap,#yatoon-modal-overlay,#yatoon-checkout-overlay,#yatoon-drawer,#yatoon-fab,#yatoon-success-overlay,#yatoon-auth-overlay,#yatoon-cat-panel{' . $vars . '}' );
}

/**
 * Load the theme picker styles and helper behavior on settings screens.
 *
 * @return void
 */
function yatoon_menu_enqueue_appearance_admin() {
	$css = 'assets/css/appearance-admin.css';
	wp_enqueue_style( 'yatoon-appearance-admin', YATOON_MENU_URL . $css, array( 'yatoon-admin-ui' ), YATOON_MENU_VERSION . '.' . filemtime( YATOON_MENU_PATH . $css ) );
	$js = 'assets/js/appearance-admin.js';
	wp_enqueue_script( 'yatoon-appearance-admin', YATOON_MENU_URL . $js, array(), YATOON_MENU_VERSION . '.' . filemtime( YATOON_MENU_PATH . $js ), true );
}

/**
 * Render theme presets inside the main settings form.
 *
 * @return void
 */
function yatoon_menu_render_visual_theme_picker() {
	$themes  = yatoon_menu_visual_themes();
	$current = yatoon_menu_visual_theme_key();
	foreach ( array(
		'daily'    => __( 'Everyday', 'yatoon-menu-online-ordering' ),
		'seasonal' => __( 'Celebrations', 'yatoon-menu-online-ordering' ),
	) as $group => $heading ) :
		?>
	<fieldset class="yatoon-theme-fieldset"><legend><?php echo esc_html( $heading ); ?></legend><div class="yatoon-theme-grid">
		<?php foreach ( $themes as $key => $theme ) : if ( $group !== $theme['group'] ) { continue; } ?>
	<label class="yatoon-theme-choice"><input type="radio" name="visual_theme" value="<?php echo esc_attr( $key ); ?>" <?php checked( $current, $key ); ?>>
		<span class="yatoon-theme-preview" style="--preview-accent:<?php echo esc_attr( $theme['accent'] ); ?>;--preview-canvas:<?php echo esc_attr( $theme['canvas'] ); ?>;--preview-soft:<?php echo esc_attr( $theme['soft'] ); ?>;--preview-ink:<?php echo esc_attr( yatoon_frontend_contrast_color( $theme['accent'] ) ); ?>" aria-hidden="true"><span class="yatoon-theme-preview-name"><?php esc_html_e( 'Restaurant', 'yatoon-menu-online-ordering' ); ?></span><span class="yatoon-theme-preview-tabs"><span><?php esc_html_e( 'Popular', 'yatoon-menu-online-ordering' ); ?></span><span><?php esc_html_e( 'Drinks', 'yatoon-menu-online-ordering' ); ?></span></span><span class="yatoon-theme-preview-dish"><span><?php esc_html_e( 'Signature dish', 'yatoon-menu-online-ordering' ); ?><small><?php esc_html_e( 'Freshly prepared', 'yatoon-menu-online-ordering' ); ?></small></span><strong>12.50</strong></span><span class="yatoon-theme-preview-checkout"><?php esc_html_e( 'Checkout', 'yatoon-menu-online-ordering' ); ?></span></span>
		<strong><?php echo esc_html( $theme['name'] ); ?></strong><span class="yatoon-theme-description"><?php echo esc_html( $theme['description'] ); ?></span>
	</label><?php endforeach; ?></div></fieldset><?php endforeach; ?>
	<p class="description"><?php esc_html_e( 'Choose a preset to update category tabs, menu cards, cart and checkout together. Select “Use my current colours” to edit individual colours below. Seasonal themes stay active until you switch them.', 'yatoon-menu-online-ordering' ); ?></p>
		<?php
}

// Keep old bookmarks working after the theme picker moves into Settings.
add_action(
	'admin_init',
	function () {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only legacy-URL redirect; no data is processed.
		if ( isset( $_GET['page'] ) && 'yatoon-menu-appearance' === sanitize_key( wp_unslash( $_GET['page'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			wp_safe_redirect( admin_url( 'admin.php?page=yatoon-menu' ) );
			exit;
		}
	}
);
