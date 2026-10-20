<?php
/**
 * Restaurant branding shared by cached pages and live menu responses.
 *
 * @package Yatoon_Menu
 */

defined( 'ABSPATH' ) || exit;

/**
 * Resolve the saved image, falling back to the original when no medium size exists.
 *
 * @return string Public logo URL, or an empty string for the default icon.
 */
function yatoon_menu_restaurant_logo_url() {
	$attachment_id = absint( yatoon_setting( 'restaurant_logo_id', 0 ) );
	if ( ! $attachment_id || ! wp_attachment_is_image( $attachment_id ) ) {
		return '';
	}
	$url = wp_get_attachment_image_url( $attachment_id, 'medium' );
	return $url ? esc_url_raw( $url ) : '';
}

/**
 * Invalidate page caches when a logo is added, replaced, or removed.
 *
 * These internal option hooks run after the existing settings permission and
 * nonce checks. Purge once per site per request; ordinary menu visits do not purge.
 * A site-wide purge covers menus embedded in builders and multiple landing pages.
 *
 * @param string $option Changed option name.
 * @return void
 */
function yatoon_menu_logo_cache_changed( $option ) {
	if ( ! in_array( $option, array( 'yatoon_menu_restaurant_logo_id', 'yatoon_menu_restaurant_country', 'yatoon_menu_location_countries', 'yatoon_menu_phone_country', 'yatoon_menu_location_phone_countries', 'yatoon_menu_ui_revision', 'yatoon_menu_ordering_enabled' ), true ) ) {
		return;
	}
	static $purged_sites = array();
	$site_id             = get_current_blog_id();
	if ( isset( $purged_sites[ $site_id ] ) ) {
		return;
	}
	$purged_sites[ $site_id ] = true;

	do_action( 'litespeed_purge_all' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Documented LiteSpeed Cache purge hook.
	if ( function_exists( 'rocket_clean_domain' ) ) {
		rocket_clean_domain();
	}
}

add_action( 'added_option', 'yatoon_menu_logo_cache_changed' );
add_action( 'updated_option', 'yatoon_menu_logo_cache_changed' );
add_action( 'deleted_option', 'yatoon_menu_logo_cache_changed' );

/** Purge old mobile/desktop page variants once after this UI update is installed. */
function yatoon_menu_ui_cache_upgrade() {
    if ( current_user_can( 'manage_options' ) && 'clean-header-1' !== get_option( 'yatoon_menu_ui_revision', '' ) ) {
        update_option( 'yatoon_menu_ui_revision', 'clean-header-1', false );
    }
}
add_action( 'admin_init', function () {
    if ( current_user_can( 'manage_options' ) && 'clean-header-1' !== get_option( 'yatoon_menu_ui_revision', '' ) ) {
        add_action( 'shutdown', 'yatoon_menu_ui_cache_upgrade' );
    }
} );
