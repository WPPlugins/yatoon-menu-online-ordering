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
        'yatoon_view_reports',
    ];
}
function yatoon_menu_register_roles() {
    if (get_option('yatoon_menu_roles_version', '') === YATOON_MENU_VERSION) { return; }
    $administrator = get_role('administrator');
    if ($administrator) {
        foreach (yatoon_menu_capabilities() as $capability) {
            $administrator->add_cap($capability);
        }
    }

    add_role('yatoon_manager', 'Restaurant Manager', [
        'read'                       => true,
        'yatoon_manage_orders'       => true,
        'yatoon_manage_kitchen'      => true,
        'yatoon_manage_menu'         => true,
        'yatoon_manage_reservations' => true,
        'yatoon_view_reports'        => true,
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
    update_option('yatoon_menu_roles_version', YATOON_MENU_VERSION, false);
}
add_action('init', 'yatoon_menu_register_roles');

function yatoon_menu_can_manage_kitchen() {
    return current_user_can('manage_options') || current_user_can('yatoon_manage_kitchen');
}

function yatoon_menu_can_manage_orders() {
    return current_user_can('manage_options') || current_user_can('yatoon_manage_orders');
}
