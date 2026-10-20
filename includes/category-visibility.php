<?php
/** Category visibility is independent of each dish's own active flag. */
defined('ABSPATH') || exit;

function yatoon_menu_category_is_hidden($category) {
    $name=(string)$category!==''?(string)$category:'Uncategorized';
    return in_array($name,(array)get_option('yatoon_menu_hidden_categories',array()),true);
}
function yatoon_menu_store_hidden_categories($names) {
    $names=array_values(array_unique($names));
    return update_option('yatoon_menu_hidden_categories',$names,false) || get_option('yatoon_menu_hidden_categories',array())===$names;
}
function yatoon_menu_category_visibility_change($action,$source) {
    if (!current_user_can('manage_options') && !current_user_can('yatoon_manage_menu')) { return new WP_Error('forbidden',__('You cannot manage menu categories.','yatoon-menu-online-ordering')); }
    if (!in_array($action,array('hide','show'),true)) { return new WP_Error('category_action',__('Invalid category action.','yatoon-menu-online-ordering')); }
    $source=yatoon_menu_category_name($source);
    if (is_wp_error($source)) { return $source; }
    // Match the lock order used by dish management and checkout.
    $inventory=yatoon_acquire_lock('checkout_inventory');
    if (is_wp_error($inventory)) { return $inventory; }
    $lock=yatoon_acquire_lock('menu_categories');
    if (is_wp_error($lock)) { yatoon_release_lock($inventory); return $lock; }
    try {
        $categories=yatoon_menu_categories();
        if (!isset($categories[$source])) { return new WP_Error('category_missing',__('This category has changed. Reload the page and try again.','yatoon-menu-online-ordering')); }
        $hidden=array_values(array_diff((array)get_option('yatoon_menu_hidden_categories',array()),array($source)));
        if ($action==='hide') { $hidden[]=$source; }
        if (!yatoon_menu_store_hidden_categories($hidden)) { return new WP_Error('category_save',__('Could not save category visibility. Please try again.','yatoon-menu-online-ordering')); }
        return true;
    } finally { yatoon_release_lock($lock); yatoon_release_lock($inventory); }
}
function yatoon_menu_category_visibility_control($name) {
    $hidden=yatoon_menu_category_is_hidden($name);
    echo '<form method="post" class="yatoon-category-visibility">';
    wp_nonce_field('yatoon_menu_categories');
    echo '<input type="hidden" name="category_name" value="'.esc_attr($name).'"><p><strong>'.esc_html($hidden?__('Hidden from customers','yatoon-menu-online-ordering'):__('Shown on menu','yatoon-menu-online-ordering')).'</strong></p><p><button class="button" type="submit" name="yatoon_category_action" value="'.($hidden?'show':'hide').'">'.esc_html($hidden?__('Restore category','yatoon-menu-online-ordering'):__('Hide category','yatoon-menu-online-ordering')).'</button></p><p class="description">'.esc_html__('Applies to every dish in this category. Restoring the category keeps individually hidden dishes hidden.','yatoon-menu-online-ordering').'</p></form>';
}
