<?php
defined('ABSPATH') || exit;
add_action('yatoon_menu_assets_enqueued',function(){
    wp_enqueue_style('yatoon-upgrade',YATOON_MENU_URL.'assets/css/experience-upgrade.css',array('yatoon-menu','yatoon-experience'),YATOON_MENU_VERSION . '.' . filemtime( YATOON_MENU_PATH . 'assets/css/experience-upgrade.css' ));
    wp_enqueue_script('yatoon-upgrade',YATOON_MENU_URL.'assets/js/experience-upgrade.js',array('jquery','yatoon-menu','wp-i18n'),YATOON_MENU_VERSION.'.'.filemtime(YATOON_MENU_PATH.'assets/js/experience-upgrade.js'),true);
    wp_set_script_translations('yatoon-upgrade','yatoon-menu-online-ordering',YATOON_MENU_PATH.'languages');
    wp_localize_script('yatoon-upgrade','yatoonUpgrade',array('language'=>yatoon_customer_effective_language()?:'en_US','loyalty'=>function_exists('yatoon_loyalty_active')&&yatoon_loyalty_active(),'metrics'=>yatoon_menu_is_pro()&&(bool)get_option('yatoon_menu_analytics_enabled',false)));
});
add_action('admin_enqueue_scripts',function($hook){
    if(strpos($hook,'yatoon-menu-add')!==false||strpos($hook,'yatoon-menu-translation')!==false){$script=YATOON_MENU_PATH.'assets/js/upgrade-admin.js';wp_enqueue_script('yatoon-upgrade-admin',YATOON_MENU_URL.'assets/js/upgrade-admin.js',array('jquery','yatoon-admin','wp-i18n'),YATOON_MENU_VERSION.'.'.(is_readable($script)?filemtime($script):'1'),true);wp_set_script_translations('yatoon-upgrade-admin','yatoon-menu-online-ordering',YATOON_MENU_PATH.'languages');}
});
add_action('yatoon_after_modifier_field',function(){
    echo '<details class="yatoon-combo-builder"><summary>'.esc_html__('Create a meal combo','yatoon-menu-online-ordering').'</summary><p>'.esc_html__('Enter one choice per line. This creates three required option groups on this dish. Prices and stock belong to this combo item; component stock is not shared with separate dishes.','yatoon-menu-online-ordering').'</p>';
    foreach(array('main'=>__('Main dish','yatoon-menu-online-ordering'),'side'=>__('Side','yatoon-menu-online-ordering'),'drink'=>__('Drink','yatoon-menu-online-ordering'))as $key=>$label){echo '<label style="display:inline-block;margin:8px">'.esc_html($label).'<br><textarea rows="3" data-combo="'.esc_attr($key).'" data-label="'.esc_attr($label).'"></textarea></label>';}
    echo '<p><button type="button" id="yatoon-build-combo" class="button">'.esc_html__('Add combo option groups','yatoon-menu-online-ordering').'</button></p></details>';
});

/** Return Jed JSON for every registered Yatoon handle, independent of hashed file names. */
add_filter('pre_load_script_translations',function($value,$file,$handle,$domain){
    if($domain!=='yatoon-menu-online-ordering'||strpos($handle,'yatoon')!==0){return $value;}
    // Inspect handles actually printed by WP, rather than marking speculative reads as printed.
    $scripts = wp_scripts();
    foreach ($scripts->done as $printed) {
        if ($printed !== $handle && strpos($printed, 'yatoon') === 0
            && isset($scripts->registered[$printed]->textdomain)
            && $scripts->registered[$printed]->textdomain === $domain) {
            return ''; // wp-i18n already owns this complete domain catalogue.
        }
    }
    $locale=is_admin()&&!wp_doing_ajax()?get_user_locale():(yatoon_customer_effective_language()?:get_locale());
    $map=yatoon_translation_bundled_catalogue($locale);
    foreach(yatoon_translation_catalogue($locale) as $source=>$target){$map[$source]=array($target);}
    if(!$map){return $value;}
    if(empty($map[''])){$map['']=array('domain'=>$domain,'lang'=>$locale,'plural-forms'=>'nplurals=2; plural=(n != 1);');}
    $map=yatoon_translation_jed($locale,$map);
    return wp_json_encode(array('locale_data'=>array('messages'=>$map)));
},10,4);
