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
	echo '<label class="yatoon-setup-check"><input type="checkbox" name="setup_remove_samples" value="1" ' . checked( ! get_option( 'yatoon_menu_setup_completed', 0 ), true, false ) . '><span>Remove the sample dishes once my own dishes are added</span></label></div>';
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
		echo '<div class="notice notice-warning"><p><strong>Online ordering is off.</strong> Customers can see your menu but cannot add dishes or check out. <a class="button button-primary" href="' . esc_url( $url ) . '">Turn on pickup ordering</a> <a class="button" href="' . esc_url( $hide ) . '">I only show the menu — hide this</a></p></div>';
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

/** Owners viewing their own ordering page see why there are no "add" buttons. Customers never see this. */
add_filter(
	'do_shortcode_tag',
	function ( $output, $tag ) {
		if ( 'yatoon_menu' !== $tag || ! is_user_logged_in() || ! current_user_can( 'manage_options' ) || (int) yatoon_setting( 'ordering_enabled', 0 ) || get_option( 'yatoon_menu_ordering_off_ack', 0 ) ) {
			return $output;
		}
		$link   = admin_url( 'admin.php?page=yatoon-menu#yatoon-settings-ordering' );
		$banner = '<div class="yatoon-owner-notice" role="note" style="margin:0 0 16px;padding:12px 16px;border:1px solid #f0c36d;border-radius:12px;background:#fff8e5;color:#4a3500;font-size:14px;line-height:1.5">'
			. '<strong>Only you can see this:</strong> online ordering is off, so customers can browse but cannot order. '
			. '<a href="' . esc_url( $link ) . '" style="color:inherit;text-decoration:underline">Turn on pickup ordering</a></div>';
		return $banner . $output;
	},
	10,
	2
);
