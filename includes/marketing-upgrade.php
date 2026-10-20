<?php
/** Free edition: information and upgrade entry only. */
defined('ABSPATH') || exit;
add_action('admin_menu',function(){
    add_submenu_page('yatoon-menu',__('Marketing','yatoon-menu-online-ordering'),__('Marketing','yatoon-menu-online-ordering'),'manage_options','yatoon-menu-marketing','yatoon_menu_marketing_upgrade_page');
},30);
function yatoon_menu_marketing_upgrade_page() {
    if (!current_user_can('manage_options')) { return; }
    echo '<div class="wrap"><h1>'.esc_html__('Restaurant marketing','yatoon-menu-online-ordering').'</h1><p>'.esc_html__('Email and SMS campaigns and automated offers are available in Yatoon Pro. Order updates work independently.','yatoon-menu-online-ordering').'</p><p><a class="button button-primary" href="'.esc_url(yatoon_menu_upgrade_url()).'">'.esc_html__('Explore Yatoon Pro','yatoon-menu-online-ordering').'</a></p></div>';
}
