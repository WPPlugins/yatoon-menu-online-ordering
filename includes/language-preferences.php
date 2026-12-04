<?php
/** Ordered language settings and independent kitchen device preference. */
defined('ABSPATH') || exit;

function yatoon_ordered_languages($option, $default) {
    $catalog = yatoon_customer_language_catalog();
    $saved = get_option($option, $default);
    $codes = is_array($saved) ? array_values(array_unique(array_intersect($saved, array_keys($catalog)))) : $default;
    return $codes ?: array('en_US');
}
function yatoon_language_editor($name, $selected, $catalog) {
    echo '<div class="yt-language-editor" data-name="'.esc_attr($name).'">';
    echo '<p class="description">'.esc_html__('The first language is the default. Add languages, then use the arrows to change their order.', 'yatoon-menu-online-ordering').'</p>';
    echo '<ol class="yt-language-list">';
    $index = 0;
    foreach ($selected as $code) {
        if (!isset($catalog[$code])) { continue; }
        $label = $catalog[$code];
        echo '<li data-code="'.esc_attr($code).'"><input type="hidden" name="'.esc_attr($name).'[]" value="'.esc_attr($code).'"><span class="yt-language-name">'.esc_html($label).'</span>';
        if (0 === $index) { echo '<span class="yt-language-default">'.esc_html__('Default', 'yatoon-menu-online-ordering').'</span>'; }
        /* translators: %s: language name. */
        echo '<button type="button" class="button" data-move="up" aria-label="'.esc_attr(sprintf(__('Move up: %s','yatoon-menu-online-ordering'), $label)).'">↑</button> ';
        /* translators: %s: language name. */
        echo '<button type="button" class="button" data-move="down" aria-label="'.esc_attr(sprintf(__('Move down: %s','yatoon-menu-online-ordering'), $label)).'">↓</button> ';
        /* translators: %s: language name. */
        echo '<button type="button" class="button" data-remove aria-label="'.esc_attr(sprintf(__('Remove: %s','yatoon-menu-online-ordering'), $label)).'">'.esc_html__('Remove','yatoon-menu-online-ordering').'</button></li>';
        ++$index;
    }
    echo '</ol><label>'.esc_html__('Add language','yatoon-menu-online-ordering').' <select class="yt-language-add"><option value="">'.esc_html__('Select a language','yatoon-menu-online-ordering').'</option>';
    foreach ($catalog as $code=>$label) { echo '<option value="'.esc_attr($code).'">'.esc_html($label).'</option>'; }
    echo '</select></label> <button type="button" class="button yt-language-add-button">'.esc_html__('Add','yatoon-menu-online-ordering').'</button></div>';
}
function yatoon_language_editor_assets() {
    wp_enqueue_style('yatoon-language-editor', YATOON_MENU_URL.'assets/css/language-editor.css', array(), filemtime(YATOON_MENU_PATH.'assets/css/language-editor.css'));
    wp_enqueue_script('yatoon-language-editor', YATOON_MENU_URL.'assets/js/language-editor.js', array(), filemtime(YATOON_MENU_PATH.'assets/js/language-editor.js'), true);
    wp_localize_script('yatoon-language-editor', 'yatoonLanguageEditor', array(
        'defaultLabel' => __('Default', 'yatoon-menu-online-ordering'),
        'moveUp'       => __('Move up', 'yatoon-menu-online-ordering'),
        'moveDown'     => __('Move down', 'yatoon-menu-online-ordering'),
        'remove'       => __('Remove', 'yatoon-menu-online-ordering'),
    ));
}

/** Render customer languages inside the existing checkout settings form. */
function yatoon_render_language_preferences() {
    $catalog=yatoon_customer_language_catalog();
    $defaults=array_merge(array('en_US','en_GB'),array_keys(yatoon_translation_locales()));
    echo '<h3>'.esc_html__('Customer languages','yatoon-menu-online-ordering').'</h3><p class="description">'.esc_html__('The first language is the default. Languages without a ready interface translation appear after their catalogue is complete.','yatoon-menu-online-ordering').'</p>';
    yatoon_language_editor('yatoon_customer_language_order',yatoon_ordered_languages('yatoon_customer_language_order',$defaults),$catalog);
    yatoon_language_editor_assets();
}

function yatoon_render_kitchen_language_settings() {
    $catalog=yatoon_customer_language_catalog();
    echo '<h3>'.esc_html__('Kitchen display languages','yatoon-menu-online-ordering').'</h3><p><label><input type="checkbox" name="yatoon_kitchen_language_switch" value="1" '.checked(get_option('yatoon_kitchen_language_switch',1),1,false).'> '.esc_html__('Allow language selection on kitchen devices','yatoon-menu-online-ordering').'</label></p>';
    $kitchen=array();foreach($catalog as $code=>$label){if(in_array($code,array('en_US','en_GB'),true)||is_readable(YATOON_MENU_PATH.'languages/js/yatoon-menu-online-ordering-'.$code.'.json'))$kitchen[$code]=$label;}
    yatoon_language_editor('yatoon_kitchen_languages',yatoon_ordered_languages('yatoon_kitchen_languages',array('en_US')),$kitchen);
    echo '<p class="description">'.esc_html__('Kitchen devices remember their own language separately from customers.','yatoon-menu-online-ordering').'</p>';
    yatoon_language_editor_assets();
}

/** Save only from the capability- and nonce-checked checkout settings handler. */
function yatoon_save_language_preferences($input, $target) {
    $catalog=yatoon_customer_language_catalog();
    if (!in_array($target,array('customer','kitchen'),true)) return;
    foreach(array($target==='customer'?'yatoon_customer_language_order':'yatoon_kitchen_languages') as $setting){
        $raw=isset($input[$setting]) && is_array($input[$setting]) ? wp_unslash($input[$setting]) : array();
        $raw=array_filter($raw,'is_string');$list=array_values(array_unique(array_intersect(array_map('sanitize_text_field',$raw),array_keys($catalog))));
        if($setting==='yatoon_kitchen_languages')$list=array_values(array_filter($list,static function($code){return in_array($code,array('en_US','en_GB'),true)||is_readable(YATOON_MENU_PATH.'languages/js/yatoon-menu-online-ordering-'.$code.'.json');}));
        update_option($setting,$list ?: array('en_US'),false);
        if($setting==='yatoon_customer_language_order')update_option('yatoon_translation_locales',array_values(array_diff($list,array('en_US','en_GB'))),false);
    }
    if($target==='kitchen')update_option('yatoon_kitchen_language_switch',isset($input['yatoon_kitchen_language_switch'])?1:0,false);
}

function yatoon_is_kitchen_screen_request() {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Selects translations only. The action checks its own nonce and capability.
    if (function_exists('wp_doing_ajax') && wp_doing_ajax()) return isset($_REQUEST['yatoon_kitchen_ui']) && $_REQUEST['yatoon_kitchen_ui']==='1' && is_user_logged_in() && yatoon_menu_can_manage_kitchen();
    if (is_admin()) return false;
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen selector.
    if (isset($_GET['yatoon_kds'])) return true;
    if (!did_action('wp') || !is_singular()) return false;
    // Called from the gettext filter: never re-enter while a check is running.
    static $running=false;
    if ($running) return false;
    $running=true;
    $post=get_post();
    $is_kitchen=$post && yatoon_content_has_component($post->post_content,'yatoon_kitchen') && !yatoon_content_has_component($post->post_content,'yatoon_menu');
    $running=false;
    return (bool) $is_kitchen;
}
function yatoon_kitchen_language() {
    $codes=yatoon_ordered_languages('yatoon_kitchen_languages',array('en_US'));
    if (!(bool)get_option('yatoon_kitchen_language_switch',1)) return $codes[0];
    $choice=isset($_COOKIE['yatoon_kitchen_language']) && is_string($_COOKIE['yatoon_kitchen_language']) ? sanitize_text_field(wp_unslash($_COOKIE['yatoon_kitchen_language'])) : '';
    return in_array($choice,$codes,true) ? $choice : $codes[0];
}
function yatoon_save_kitchen_language() {
    if (!(bool)get_option('yatoon_kitchen_language_switch',1) || !yatoon_is_kitchen_screen_request() || !is_user_logged_in() || !yatoon_menu_can_manage_kitchen()) return;
    $nonce = isset( $_GET['yatoon_kitchen_language_nonce'] ) && is_string( $_GET['yatoon_kitchen_language_nonce'] ) ? sanitize_text_field( wp_unslash( $_GET['yatoon_kitchen_language_nonce'] ) ) : '';
    if ( ! wp_verify_nonce( $nonce, 'yatoon_kitchen_language' ) || ! isset( $_GET['yatoon_kitchen_language'] ) || ! is_string( $_GET['yatoon_kitchen_language'] ) ) return;
    $code = sanitize_text_field( wp_unslash( $_GET['yatoon_kitchen_language'] ) );
    if (!in_array($code,yatoon_ordered_languages('yatoon_kitchen_languages',array('en_US')),true)) return;
    setcookie('yatoon_kitchen_language',$code,array('expires'=>time()+YEAR_IN_SECONDS,'path'=>'/','secure'=>is_ssl(),'httponly'=>true,'samesite'=>'Lax'));
    $_COOKIE['yatoon_kitchen_language']=$code;
}
add_action('init','yatoon_save_kitchen_language',1);
add_action('wp','yatoon_save_kitchen_language',1);
function yatoon_kitchen_language_picker() {
    if (!(bool)get_option('yatoon_kitchen_language_switch',1)) return;
    $catalog=yatoon_customer_language_catalog();$codes=yatoon_ordered_languages('yatoon_kitchen_languages',array('en_US'));$current=yatoon_kitchen_language();
    if(count($codes)<2)return;
    $short=array('en_US'=>'EN','en_GB'=>'EN','zh_CN'=>'简','zh_TW'=>'繁','es_ES'=>'ES','es_MX'=>'ES','fr_FR'=>'FR','de_DE'=>'DE','vi_VN'=>'VI','ko_KR'=>'한','ja_JP'=>'日','pt_BR'=>'PT','tl'=>'FIL','ar'=>'ع');
    echo '<form class="yk-language" method="get">';
    wp_nonce_field( 'yatoon_kitchen_language', 'yatoon_kitchen_language_nonce', false );
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Render sanitized routing parameters for this same page.
    foreach($_GET as $key=>$value){if(in_array($key,array('yatoon_kitchen_language','yatoon_kitchen_language_nonce'),true)||!is_scalar($value))continue;echo '<input type="hidden" name="'.esc_attr(sanitize_key($key)).'" value="'.esc_attr(sanitize_text_field(wp_unslash($value))).'">';}
    echo '<details><summary aria-label="'.esc_attr__('Language','yatoon-menu-online-ordering').'">'.wp_kses_post(yatoon_customer_language_flag($current)).'<span>'.esc_html($short[$current]??strtoupper(substr($current,0,2))).'</span><span aria-hidden="true">⌄</span></summary><div class="yk-language-panel">';
    foreach($codes as $code)echo '<button type="submit" name="yatoon_kitchen_language" value="'.esc_attr($code).'" '.($current===$code?'aria-current="true"':'').'>'.wp_kses_post(yatoon_customer_language_flag($code)).'<span>'.esc_html($catalog[$code]).'</span>'.($current===$code?'<span aria-hidden="true">✓</span>':'').'</button>';
    echo '</div></details></form>';
}
