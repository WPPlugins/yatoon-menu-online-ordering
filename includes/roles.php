<?php
defined('ABSPATH') || exit;

/**
 * Restaurant roles deliberately avoid manage_options, so staff never need
 * administrator access just to run a shift.
 */
function yatoon_menu_capabilities() {
    return [
        'yatoon_manage_orders',
        'yatoon_manage_kitchen',
        'yatoon_manage_menu',
        'yatoon_manage_reservations',
        'yatoon_menu_view_reports',
    ];
}
function yatoon_menu_register_roles() {
    if ( '3' === get_option( 'yatoon_menu_role_namespace' ) && get_option( 'yatoon_menu_roles_version' ) === YATOON_MENU_VERSION ) { return; }
    $administrator = get_role('administrator');
    if ($administrator) {
        foreach (yatoon_menu_capabilities() as $capability) {
            $administrator->add_cap($capability);
        }
    }

    add_role('yatoon_menu_manager', 'Restaurant Manager', [
        'read'                       => true,
        'yatoon_manage_orders'       => true,
        'yatoon_manage_kitchen'      => true,
        'yatoon_manage_menu'         => true,
        'yatoon_manage_reservations' => true,
        'yatoon_menu_view_reports'        => true,
    ]);
    add_role('yatoon_counter_staff', 'Counter Staff', [
        'read'                       => true,
        'yatoon_manage_orders'       => true,
        'yatoon_manage_kitchen'      => true,
        'yatoon_manage_reservations' => true,
    ]);
    add_role('yatoon_kitchen_staff', 'Kitchen Staff', [
        'read'                  => true,
        'yatoon_manage_kitchen' => true,
    ]);
    $legacy = get_role( 'yatoon_manager' );
    if ( $legacy ) {
        $label = wp_roles()->role_names['yatoon_manager'] ?? '';
        if ( 'Restaurant Manager' === $label ) {
            foreach ( get_users( array( 'blog_id' => get_current_blog_id(), 'role' => 'yatoon_manager' ) ) as $user ) {
                $user->add_role( 'yatoon_menu_manager' );
                $user->remove_role( 'yatoon_manager' );
            }
        }
        foreach ( yatoon_menu_capabilities() as $capability ) {
            $legacy->remove_cap( $capability );
        }
    }
    // Repair existing Menu roles without granting anything to Booking's role.
    $menu_roles = array(
        'yatoon_menu_manager'   => yatoon_menu_capabilities(),
        'yatoon_counter_staff'  => array( 'yatoon_manage_orders', 'yatoon_manage_kitchen', 'yatoon_manage_reservations' ),
        'yatoon_kitchen_staff'  => array( 'yatoon_manage_kitchen' ),
    );
    foreach ( $menu_roles as $slug => $capabilities ) {
        $role = get_role( $slug );
        foreach ( $capabilities as $capability ) {
            if ( ! $role->has_cap( $capability ) ) {
                $role->add_cap( $capability );
            }
        }
    }
    update_option( 'yatoon_menu_role_namespace', '3', false );
    update_option( 'yatoon_menu_roles_version', YATOON_MENU_VERSION, false );
}
add_action('init', 'yatoon_menu_register_roles');

/** A shared legacy role cannot say which Booking managers also work for the restaurant. */
function yatoon_menu_manager_profile_field( $user ) {
    if ( ! in_array( 'yatoon_booking_manager', $user->roles, true ) || ! current_user_can( 'manage_options' ) || ! current_user_can( 'promote_user', $user->ID ) ) {
        return;
    }
    ?>
    <h2><?php esc_html_e( 'Yatoon Menu access', 'yatoon-menu-online-ordering' ); ?></h2>
    <p>
        <?php wp_nonce_field( 'yatoon_menu_manager_profile_' . get_current_blog_id() . '_' . $user->ID, 'yatoon_menu_manager_nonce', false ); ?>
        <label>
            <input type="checkbox" name="yatoon_menu_manager_access" value="1" <?php checked( in_array( 'yatoon_menu_manager', $user->roles, true ) ); ?>>
            <?php esc_html_e( 'Also allow this Booking manager to manage the restaurant menu and orders.', 'yatoon-menu-online-ordering' ); ?>
        </label>
    </p>
    <?php
}
add_action( 'edit_user_profile', 'yatoon_menu_manager_profile_field' );
add_action( 'show_user_profile', 'yatoon_menu_manager_profile_field' );

function yatoon_menu_save_manager_profile_field( $user_id ) {
    if ( ! isset( $_POST['yatoon_menu_manager_nonce'] ) || ! is_string( $_POST['yatoon_menu_manager_nonce'] ) || ! current_user_can( 'manage_options' ) || ! current_user_can( 'promote_user', $user_id ) ) {
        return;
    }
    $nonce = sanitize_text_field( wp_unslash( $_POST['yatoon_menu_manager_nonce'] ) );
    if ( ! wp_verify_nonce( $nonce, 'yatoon_menu_manager_profile_' . get_current_blog_id() . '_' . $user_id ) ) {
        return;
    }
    $user = new WP_User( $user_id );
    if ( ! in_array( 'yatoon_booking_manager', $user->roles, true ) ) {
        return;
    }
    if ( isset( $_POST['yatoon_menu_manager_access'] ) && '1' === $_POST['yatoon_menu_manager_access'] ) {
        $user->add_role( 'yatoon_menu_manager' );
    } else {
        $user->remove_role( 'yatoon_menu_manager' );
    }
}
add_action( 'profile_update', 'yatoon_menu_save_manager_profile_field' );

function yatoon_menu_can_manage_kitchen() {
    return current_user_can('manage_options') || current_user_can('yatoon_manage_kitchen');
}

function yatoon_menu_can_manage_orders() {
    return current_user_can('manage_options') || current_user_can('yatoon_manage_orders');
}
