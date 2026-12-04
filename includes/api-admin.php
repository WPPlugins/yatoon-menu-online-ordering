<?php
/**
 * Yatoon Menu → API & webhooks: REST API settings and reference for site owners.
 *
 * @package Yatoon_Menu
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'admin_menu',
	static function () {
		add_submenu_page( 'yatoon-menu', __( 'API & webhooks', 'yatoon-menu-online-ordering' ), __( 'API & webhooks', 'yatoon-menu-online-ordering' ), 'manage_options', 'yatoon-menu-api', 'yatoon_api_admin_page' );
	},
	30
);

add_action(
	'admin_post_yatoon_api_settings',
	static function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'yatoon-menu-online-ordering' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'yatoon_api_settings' );
		update_option( 'yatoon_menu_public_api', isset( $_POST['public_api'] ) ? 1 : 0, false );
		update_option( 'yatoon_menu_api_customer_orders', isset( $_POST['customer_orders'] ) ? 1 : 0, false );
		wp_safe_redirect( add_query_arg( 'saved', '1', admin_url( 'admin.php?page=yatoon-menu-api' ) ) );
		exit;
	}
);

/** The admin page. */
function yatoon_api_admin_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$base   = rest_url( YATOON_REST_NAMESPACE . '/' );
	$routes = array(
		array( 'GET', 'store', __( 'Public', 'yatoon-menu-online-ordering' ), __( 'Name, address, currency, open now, pickup / delivery / dine-in, locations.', 'yatoon-menu-online-ordering' ) ),
		array( 'GET', 'menu?lang=zh_CN&location=main', __( 'Public', 'yatoon-menu-online-ordering' ), __( 'Categories and dishes with prices, options, allergens and availability.', 'yatoon-menu-online-ordering' ) ),
		array( 'GET', 'menu/items/{id}', __( 'Public', 'yatoon-menu-online-ordering' ), __( 'One dish.', 'yatoon-menu-online-ordering' ) ),
		array( 'POST', 'menu/items/{id}', __( 'Menu managers', 'yatoon-menu-online-ordering' ), __( 'Change price, stock, visible, or sold_out_today.', 'yatoon-menu-online-ordering' ) ),
		array( 'POST', 'orders/quote', __( 'Public', 'yatoon-menu-online-ordering' ), __( 'Price a cart without ordering: lines, tax, fees, total and the pickup time it would get.', 'yatoon-menu-online-ordering' ) ),
		array( 'POST', 'orders', __( 'Order managers; customer apps if allowed below', 'yatoon-menu-online-ordering' ), __( 'Place a pay-in-person order with the same checks as the website. Send an Idempotency-Key header to make retries safe.', 'yatoon-menu-online-ordering' ) ),
		array( 'GET', 'orders?status=new,preparing&after=2026-12-01T00:00:00Z', __( 'Kitchen and order staff', 'yatoon-menu-online-ordering' ), __( 'Orders, newest first. since_id=123 returns newer orders oldest first.', 'yatoon-menu-online-ordering' ) ),
		array( 'GET', 'orders/{id}', __( 'Kitchen and order staff', 'yatoon-menu-online-ordering' ), __( 'One order. Phone, email and address are included for order managers only.', 'yatoon-menu-online-ordering' ) ),
		array( 'POST', 'orders/{id}/status', __( 'Kitchen and order staff', 'yatoon-menu-online-ordering' ), __( 'status = preparing, ready or done (expected = the status you last saw).', 'yatoon-menu-online-ordering' ) ),
		array( 'POST', 'orders/{id}/cancel', __( 'Order managers', 'yatoon-menu-online-ordering' ), __( 'Cancel an unpaid order (reason, restock).', 'yatoon-menu-online-ordering' ) ),
		array( 'POST', 'orders/{id}/collect-payment', __( 'Order managers', 'yatoon-menu-online-ordering' ), __( 'Record a pay-in-person payment.', 'yatoon-menu-online-ordering' ) ),
		array( 'GET', 'reservations?from=2026-12-01&to=2026-12-07', __( 'Reservation staff', 'yatoon-menu-online-ordering' ), __( 'Reservations by date and status.', 'yatoon-menu-online-ordering' ) ),
		array( 'POST', 'reservations/{id}/status', __( 'Reservation staff', 'yatoon-menu-online-ordering' ), __( 'Confirm, seat, complete or cancel; optional table.', 'yatoon-menu-online-ordering' ) ),
	);
	echo '<div class="wrap yatoon-wrap"><h1>' . esc_html__( 'API & webhooks', 'yatoon-menu-online-ordering' ) . '</h1>';
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only flag after a redirect.
	if ( isset( $_GET['saved'] ) ) {
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Settings saved.', 'yatoon-menu-online-ordering' ) . '</p></div>';
	}
	echo '<div class="yatoon-card"><h2>' . esc_html__( 'REST API', 'yatoon-menu-online-ordering' ) . '</h2>';
	echo '<p>' . esc_html__( 'Connect apps, kiosks, digital menu boards, POS systems and your own website to this restaurant. Base address:', 'yatoon-menu-online-ordering' ) . '</p><p><code>' . esc_html( $base ) . '</code></p>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	wp_nonce_field( 'yatoon_api_settings' );
	echo '<input type="hidden" name="action" value="yatoon_api_settings"><label><input type="checkbox" name="public_api" value="1"' . checked( yatoon_rest_public_enabled(), true, false ) . '> ' . esc_html__( 'Allow anyone to read the store details and menu (the same information your menu page shows)', 'yatoon-menu-online-ordering' ) . '</label><br>';
	echo '<label><input type="checkbox" name="customer_orders" value="1"' . checked( (int) get_option( 'yatoon_menu_api_customer_orders', 0 ) === 1, true, false ) . '> ' . esc_html__( 'Let customer apps place pay-in-person orders without staff sign-in', 'yatoon-menu-online-ordering' ) . '</label>';
	echo '<p class="description">' . esc_html__( 'For your own ordering app or kiosk. The website rules still apply: opening hours, stock, rate limits, and the security check and SMS verification if you use them. Online card payments always go through the website checkout. Needs the public API.', 'yatoon-menu-online-ordering' ) . '</p> ';
	echo '<button class="button">' . esc_html__( 'Save', 'yatoon-menu-online-ordering' ) . '</button></form>';
	echo '<h3>' . esc_html__( 'Signing in for orders and reservations', 'yatoon-menu-online-ordering' ) . '</h3><ol>';
	echo '<li>' . esc_html__( 'Create a WordPress user for the app with the lowest role it needs (for example a kitchen or order staff role), not an administrator.', 'yatoon-menu-online-ordering' ) . '</li>';
	echo '<li>' . wp_kses_post( sprintf( /* translators: %s: link to the user profile screen */ __( 'Under %s, add an Application Password for that user.', 'yatoon-menu-online-ordering' ), '<a href="' . esc_url( admin_url( 'profile.php#application-passwords-section' ) ) . '">' . esc_html__( 'Users → Profile → Application Passwords', 'yatoon-menu-online-ordering' ) . '</a>' ) ) . '</li>';
	echo '<li>' . esc_html__( 'Send it with HTTP Basic authentication over HTTPS:', 'yatoon-menu-online-ordering' ) . '<br><code>curl -u "kitchen-app:xxxx xxxx xxxx xxxx xxxx xxxx" "' . esc_html( $base ) . 'orders?status=new"</code></li></ol>';
	echo '<table class="widefat striped" style="max-width:1100px"><thead><tr><th>' . esc_html__( 'Method', 'yatoon-menu-online-ordering' ) . '</th><th>' . esc_html__( 'Path', 'yatoon-menu-online-ordering' ) . '</th><th>' . esc_html__( 'Who can use it', 'yatoon-menu-online-ordering' ) . '</th><th>' . esc_html__( 'What it does', 'yatoon-menu-online-ordering' ) . '</th></tr></thead><tbody>';
	foreach ( $routes as $route ) {
		echo '<tr><td><code>' . esc_html( $route[0] ) . '</code></td><td><code>' . esc_html( $route[1] ) . '</code></td><td>' . esc_html( $route[2] ) . '</td><td>' . esc_html( $route[3] ) . '</td></tr>';
	}
	echo '</tbody></table>';
	echo '<p><a href="' . esc_url( YATOON_MENU_URL . 'docs/rest-api.md' ) . '" target="_blank" rel="noopener">' . esc_html__( 'Full API reference (fields, errors and examples)', 'yatoon-menu-online-ordering' ) . '</a></p></div>';
	if ( has_action( 'yatoon_api_admin_sections' ) ) {
		do_action( 'yatoon_api_admin_sections' );
	} else {
		echo '<div class="yatoon-card"><h2>' . esc_html__( 'Webhooks', 'yatoon-menu-online-ordering' ) . '</h2><p>' . esc_html__( 'Yatoon Pro can also push new orders, status changes, reservations and menu updates to other apps as signed webhooks.', 'yatoon-menu-online-ordering' ) . '</p></div>';
	}
	echo '</div>';
}
