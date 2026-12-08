<?php
/**
 * First-run helpers: sample dishes, and making "ordering is off" visible to the owner.
 */
defined( 'ABSPATH' ) || exit;

/** IDs of the three dishes created on first activation, matched by their unchanged name and description. */
function yatoon_onboarding_sample_ids() {
	global $wpdb;
	$samples = array(
		'Red Curry'             => 'Thai curry dish with sliced carrots, broccoli, peppers, mushrooms, snow peas, zucchini, and bamboo shoots.',
		'Teriyaki Chicken'      => 'Teriyaki chicken with vegetables and your choice of side.',
		"General Tso's Chicken" => 'Lightly fried chicken tossed in house sweet general sauce.',
	);
	$ids = array();
	foreach ( $samples as $name => $description ) {
		$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}yatoon_menu_items WHERE name=%s AND description=%s LIMIT 1", $name, $description ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Live read of the plugin's own menu table.
		if ( $id ) {
			$ids[] = $id;
		}
	}
	return $ids;
}

function yatoon_onboarding_render_sample_choice() {
	$ids = yatoon_onboarding_sample_ids();
	if ( ! $ids ) {
		return;
	}
	echo '<div class="notice notice-info inline"><p>' . esc_html( sprintf( 'Your menu includes %d sample dishes (Red Curry, Teriyaki Chicken, General Tso\'s Chicken) so you can preview the ordering page.', count( $ids ) ) ) . '</p>';
	echo '<label class="yatoon-setup-check"><input type="checkbox" name="setup_remove_samples" value="1" ' . checked( ! get_option( 'yatoon_menu_setup_completed', 0 ), true, false ) . '><span>' . esc_html__( 'Remove the sample dishes once my own dishes are added', 'yatoon-menu-online-ordering' ) . '</span></label></div>';
}

/** Removes the sample dishes only when at least one other dish stays on the menu. */
function yatoon_onboarding_remove_samples() {
	$ids = yatoon_onboarding_sample_ids();
	if ( ! $ids || ! function_exists( 'yatoon_menu_manager_change' ) ) {
		return '';
	}
	if ( count( yatoon_get_menu_items( true ) ) <= count( $ids ) ) {
		return 'Sample dishes were kept until you add your own.';
	}
	$removed = 0;
	foreach ( $ids as $id ) {
		$result = yatoon_menu_manager_change( 'delete', array( $id ) );
		if ( ! is_wp_error( $result ) ) {
			++$removed;
		}
	}
	return $removed ? sprintf( '%d sample dishes removed.', $removed ) : '';
}

/** True when an ordering page exists but customers cannot place orders. */
function yatoon_onboarding_ordering_off() {
	if ( (int) yatoon_setting( 'ordering_enabled', 0 ) || get_option( 'yatoon_menu_ordering_off_ack', 0 ) ) {
		return false;
	}
	$page = (int) get_option( 'yatoon_menu_ordering_page_id', 0 );
	return function_exists( 'yatoon_setup_page_ready' ) && yatoon_setup_page_ready( $page, 'yatoon_menu' );
}

add_action(
	'admin_notices',
	function () {
		if ( ! current_user_can( 'manage_options' ) || ! yatoon_onboarding_ordering_off() ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ( false === strpos( (string) $screen->id, 'yatoon' ) && 'dashboard' !== $screen->id && 'plugins' !== $screen->id ) ) {
			return;
		}
		$url  = wp_nonce_url( admin_url( 'admin-post.php?action=yatoon_enable_ordering' ), 'yatoon_enable_ordering' );
		$hide = wp_nonce_url( admin_url( 'admin-post.php?action=yatoon_menu_only' ), 'yatoon_menu_only' );
		echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'Online ordering is off.', 'yatoon-menu-online-ordering' ) . '</strong> ' . esc_html__( 'Customers can see your menu but cannot add dishes or check out.', 'yatoon-menu-online-ordering' ) . ' <a class="button button-primary" href="' . esc_url( $url ) . '">' . esc_html__( 'Turn on pickup ordering', 'yatoon-menu-online-ordering' ) . '</a> <a class="button" href="' . esc_url( $hide ) . '">' . esc_html__( 'I only show the menu — hide this', 'yatoon-menu-online-ordering' ) . '</a></p></div>';
	}
);

add_action(
	'admin_post_yatoon_enable_ordering',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You cannot change ordering settings.', 'yatoon-menu-online-ordering' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'yatoon_enable_ordering' );
		update_option( 'yatoon_menu_ordering_enabled', 1 );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=yatoon-menu-overview' ) );
		exit;
	}
);

add_action(
	'admin_post_yatoon_menu_only',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You cannot change ordering settings.', 'yatoon-menu-online-ordering' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'yatoon_menu_only' );
		update_option( 'yatoon_menu_ordering_off_ack', 1, false );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=yatoon-menu-overview' ) );
		exit;
	}
);

/** Turning ordering on clears the "menu only" choice, so the reminder works again if it is switched off by mistake later. */
add_action(
	'update_option_yatoon_menu_ordering_enabled',
	function ( $old, $value ) {
		if ( (int) $value ) {
			delete_option( 'yatoon_menu_ordering_off_ack' );
		}
	},
	10,
	2
);

/** Owners can see why ordering is off without shifting the customer menu or language selector. */
add_filter(
	'do_shortcode_tag',
	function ( $output, $tag ) {
		if ( 'yatoon_menu' !== $tag || ! is_user_logged_in() || ! current_user_can( 'manage_options' ) || (int) yatoon_setting( 'ordering_enabled', 0 ) || get_option( 'yatoon_menu_ordering_off_ack', 0 ) ) {
			return $output;
		}
		$link = admin_url( 'admin.php?page=yatoon-menu#yatoon-settings-ordering' );
		$style = 'position:fixed;top:calc(var(--wp-admin--admin-bar--height,32px) + 8px);left:16px;z-index:999999;box-sizing:border-box;width:max-content;max-width:min(440px,calc(100vw - 32px));margin:0;padding:12px 16px;border:1px solid #f0c36d;border-radius:12px;background:#fff8e5;color:#4a3500;font:500 14px/1.5 system-ui,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;box-shadow:0 4px 18px rgba(40,30,10,.16)';
		$banner = '<div class="yatoon-owner-notice" role="note" style="' . esc_attr( $style ) . '">'
			. '<strong>' . esc_html__( 'Only you can see this:', 'yatoon-menu-online-ordering' ) . '</strong> online ordering is off, so customers can browse but cannot order. '
			. '<a href="' . esc_url( $link ) . '" style="color:#754000;font-weight:700;text-decoration:underline">' . esc_html__( 'Turn on pickup ordering', 'yatoon-menu-online-ordering' ) . '</a> '
			. '</div>';
		return $banner . $output;
	},
	10,
	2
);
/* ---------------------------------------------------------------- Simple admin view */

/** Pages kept out of the navigation in the simple view. They still open from a direct link. */
function yatoon_admin_simple_hidden_pages() {
	return apply_filters( 'yatoon_admin_simple_hidden_pages', array( 'yatoon-menu-operations', 'yatoon-cooking-prefs', 'yatoon-menu-translation', 'yatoon-menu-marketing', 'yatoon-menu-insights' ) );
}

/** New installs start in the simple view until setup is finished; existing sites keep every page. */
function yatoon_admin_simple_view() {
	$choice = get_option( 'yatoon_menu_admin_view', '' );
	if ( 'full' === $choice ) {
		return false;
	}
	if ( 'simple' === $choice ) {
		return true;
	}
	return (bool) get_option( 'yatoon_menu_fresh_install', '' ) && ! get_option( 'yatoon_menu_setup_completed', 0 );
}

add_action(
	'admin_menu',
	function () {
		if ( ! yatoon_admin_simple_view() ) {
			return;
		}
		// Keep these pages registered (removing them would turn a direct link into "not allowed"); only hide the menu links.
		$css = '';
		foreach ( yatoon_admin_simple_hidden_pages() as $slug ) {
			$css .= '#adminmenu .wp-submenu li:has(> a[href$="page=' . esc_attr( $slug ) . '"]){display:none}';
		}
		add_action(
			'admin_head',
			function () use ( $css ) {
				echo '<style id="yatoon-simple-view-css">' . $css . '</style>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from fixed page slugs.
			}
		);
	},
	102
);

function yatoon_admin_view_toggle_link() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return '';
	}
	$simple = yatoon_admin_simple_view();
	$url    = wp_nonce_url( add_query_arg( array( 'action' => 'yatoon_admin_view', 'view' => $simple ? 'full' : 'simple' ), admin_url( 'admin-post.php' ) ), 'yatoon_admin_view' );
	$label  = $simple ? __( 'Show all features', 'yatoon-menu-online-ordering' ) : __( 'Simple view', 'yatoon-menu-online-ordering' );
	return '<a class="yatoon-adminnav-view" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
}

add_action(
	'admin_post_yatoon_admin_view',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You cannot change this view.', 'yatoon-menu-online-ordering' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'yatoon_admin_view' );
		$view = isset( $_GET['view'] ) && 'simple' === sanitize_key( wp_unslash( $_GET['view'] ) ) ? 'simple' : 'full';
		update_option( 'yatoon_menu_admin_view', $view, false );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=yatoon-menu-overview' ) );
		exit;
	}
);

/* ---------------------------------------------------------------- Review request */

function yatoon_review_prompt_due() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return false;
	}
	$state = get_option( 'yatoon_menu_review_prompt', array() );
	$state = is_array( $state ) ? $state : array();
	if ( ! empty( $state['done'] ) || ( ! empty( $state['snooze'] ) && (int) $state['snooze'] > time() ) ) {
		return false;
	}
	$count = get_transient( 'yatoon_menu_completed_orders' );
	if ( false === $count ) {
		global $wpdb;
		$count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}yatoon_menu_orders WHERE status='done'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Cached in a transient for 12 hours.
		set_transient( 'yatoon_menu_completed_orders', $count, 12 * HOUR_IN_SECONDS );
	}
	return (int) $count >= 10;
}

add_action(
	'admin_notices',
	function () {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || false === strpos( (string) $screen->id, 'yatoon' ) || ! yatoon_review_prompt_due() ) {
			return;
		}
		$review = wp_nonce_url( add_query_arg( array( 'action' => 'yatoon_menu_review_prompt', 'choice' => 'review' ), admin_url( 'admin-post.php' ) ), 'yatoon_menu_review_prompt' );
		$later = wp_nonce_url( add_query_arg( array( 'action' => 'yatoon_menu_review_prompt', 'choice' => 'later' ), admin_url( 'admin-post.php' ) ), 'yatoon_menu_review_prompt' );
		$never = wp_nonce_url( add_query_arg( array( 'action' => 'yatoon_menu_review_prompt', 'choice' => 'done' ), admin_url( 'admin-post.php' ) ), 'yatoon_menu_review_prompt' );
		echo '<div class="notice notice-info"><p><strong>' . esc_html__( 'Your restaurant has completed 10 online orders.', 'yatoon-menu-online-ordering' ) . '</strong> ' . esc_html__( 'If Yatoon Menu is helping, a short review on WordPress.org helps other restaurants find it.', 'yatoon-menu-online-ordering' ) . '</p><p>'
			. '<a class="button button-primary" target="_blank" rel="noopener noreferrer" href="' . esc_url( $review ) . '">' . esc_html__( 'Leave a review', 'yatoon-menu-online-ordering' ) . '</a> '
			. '<a class="button" href="' . esc_url( $later ) . '">' . esc_html__( 'Maybe later', 'yatoon-menu-online-ordering' ) . '</a> '
			. '<a href="' . esc_url( $never ) . '">' . esc_html__( 'Don\'t ask again', 'yatoon-menu-online-ordering' ) . '</a></p></div>';
	}
);

add_action(
	'admin_post_yatoon_menu_review_prompt',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You cannot change this setting.', 'yatoon-menu-online-ordering' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'yatoon_menu_review_prompt' );
		$choice = isset( $_GET['choice'] ) ? sanitize_key( wp_unslash( $_GET['choice'] ) ) : '';
		update_option( 'yatoon_menu_review_prompt', 'later' === $choice ? array( 'snooze' => time() + 30 * DAY_IN_SECONDS ) : array( 'done' => 1 ), false );
		if ( 'review' === $choice ) {
			add_filter( 'allowed_redirect_hosts', static function ( $hosts ) { $hosts[] = 'wordpress.org'; return $hosts; } );
			wp_safe_redirect( 'https://wordpress.org/support/plugin/yatoon-menu-online-ordering/reviews/#new-post' );
			exit;
		}
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=yatoon-menu-overview' ) );
		exit;
	}
);
