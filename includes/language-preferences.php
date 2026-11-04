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
    foreach ($selected as $code) { if (!isset($catalog[$code])) continue; echo '<li data-code="'.esc_attr($code).'"><input type="hidden" name="'.esc_attr($name).'[]" value="'.esc_attr($code).'"><span>'.esc_html($catalog[$code]).'</span><button type="button" class="button" data-move="up" aria-label="'.esc_attr__('Move up','yatoon-menu-online-ordering').'">↑</button> <button type="button" class="button" data-move="down" aria-label="'.esc_attr__('Move down','yatoon-menu-online-ordering').'">↓</button> <button type="button" class="button" data-remove>'.esc_html__('Remove','yatoon-menu-online-ordering').'</button></li>'; }
    echo '</ol><label>'.esc_html__('Add language','yatoon-menu-online-ordering').' <select class="yt-language-add"><option value="">'.esc_html__('Select a language','yatoon-menu-online-ordering').'</option>';
    foreach ($catalog as $code=>$label) echo '<option value="'.esc_attr($code).'">'.esc_html($label).'</option>';
    echo '</select></label> <button type="button" class="button yt-language-add-button">'.esc_html__('Add','yatoon-menu-online-ordering').'</button></div>';
}
function yatoon_language_editor_assets() { ?>
<style>.yt-language-editor{max-width:600px}.yt-language-list{list-style:none;padding:0}.yt-language-list li{display:flex;align-items:center;gap:6px;padding:8px;border-bottom:1px solid #ddd}.yt-language-list li span{flex:1}</style>
<script>document.addEventListener('click',function(e){var ed=e.target.closest('.yt-language-editor');if(!ed)return;var li=e.target.closest('li'),list=ed.querySelector('ol');if(e.target.matches('[data-remove]')){if(list.children.length>1)li.remove();}else if(e.target.matches('[data-move]')){if(e.target.dataset.move==='up'&&li.previousElementSibling)list.insertBefore(li,li.previousElementSibling);if(e.target.dataset.move==='down'&&li.nextElementSibling)list.insertBefore(li.nextElementSibling,li);e.target.focus();}else if(e.target.matches('.yt-language-add-button')){var sel=ed.querySelector('select'),opt=sel.selectedOptions[0];if(!sel.value||Array.from(list.children).some(function(x){return x.dataset.code===sel.value}))return;var row=document.createElement('li');row.dataset.code=sel.value;var inp=document.createElement('input');inp.type='hidden';inp.name=ed.dataset.name+'[]';inp.value=sel.value;row.append(inp);var label=document.createElement('span');label.textContent=opt.textContent;row.append(label);[['↑','move','up'],['↓','move','down'],['Remove','remove','']].forEach(function(v){var b=document.createElement('button');b.type='button';b.className='button';b.textContent=v[0];b.dataset[v[1]]=v[2];b.setAttribute('aria-label',v[0]);row.append(b)});list.append(row);sel.value='';}});</script>
<?php }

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
    if (function_exists('wp_doing_ajax') && wp_doing_ajax()) {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only UI context flag; every kitchen AJAX handler verifies its own nonce and capability.
        $kitchen_ui = isset($_REQUEST['yatoon_kitchen_ui']) ? sanitize_key(wp_unslash($_REQUEST['yatoon_kitchen_ui'])) : '';
        return '1' === $kitchen_ui && is_user_logged_in() && yatoon_menu_can_manage_kitchen();
    }
    if (is_admin()) return false;
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only route flag; the kitchen screen checks capability before rendering.
    if (isset($_GET['yatoon_kds'])) return true;
    if (!did_action('wp') || !is_singular()) return false;
    $post=get_post();
    return $post && has_shortcode($post->post_content,'yatoon_kitchen') && !has_shortcode($post->post_content,'yatoon_menu');
}
function yatoon_kitchen_language() {
    $codes=yatoon_ordered_languages('yatoon_kitchen_languages',array('en_US'));
    if (!(bool)get_option('yatoon_kitchen_language_switch',1)) return $codes[0];
    $choice=isset($_COOKIE['yatoon_kitchen_language']) && is_string($_COOKIE['yatoon_kitchen_language']) ? sanitize_text_field(wp_unslash($_COOKIE['yatoon_kitchen_language'])) : '';
    return in_array($choice,$codes,true) ? $choice : $codes[0];
}
function yatoon_save_kitchen_language() {
    if (!isset($_GET['yatoon_kitchen_language_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['yatoon_kitchen_language_nonce'])), 'yatoon_kitchen_language')) return;
    if (!isset($_GET['yatoon_kitchen_language']) || !(bool)get_option('yatoon_kitchen_language_switch',1) || !is_user_logged_in() || !yatoon_is_kitchen_screen_request() || !yatoon_menu_can_manage_kitchen()) return;
    $code=sanitize_text_field(wp_unslash($_GET['yatoon_kitchen_language']));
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
    $short=array('en_US'=>'EN','en_GB'=>'EN','zh_CN'=>'简','zh_TW'=>'繁','es_ES'=>'ES','es_MX'=>'ES','fr_FR'=>'FR','de_DE'=>'DE');
    $flag_html=yatoon_language_flag_allowed_html();
    echo '<form class="yk-language" method="get">';
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only re-emits the current query arguments as escaped hidden fields so the screen URL survives the language switch.
    foreach($_GET as $key=>$value){if(in_array($key,array('yatoon_kitchen_language','yatoon_kitchen_language_nonce'),true)||!is_scalar($value))continue;echo '<input type="hidden" name="'.esc_attr(sanitize_key($key)).'" value="'.esc_attr(sanitize_text_field(wp_unslash($value))).'">';}
    wp_nonce_field('yatoon_kitchen_language','yatoon_kitchen_language_nonce',false);
    echo '<details><summary aria-label="'.esc_attr__('Language','yatoon-menu-online-ordering').'">'.wp_kses(yatoon_customer_language_flag($current),$flag_html).'<span>'.esc_html($short[$current]??$current).'</span><span aria-hidden="true">⌄</span></summary><div class="yk-language-panel">';
    foreach($codes as $code)echo '<button type="submit" name="yatoon_kitchen_language" value="'.esc_attr($code).'" '.($current===$code?'aria-current="true"':'').'>'.wp_kses(yatoon_customer_language_flag($code),$flag_html).'<span>'.esc_html($catalog[$code]).'</span>'.($current===$code?'<span aria-hidden="true">✓</span>':'').'</button>';
    echo '</div></details></form>';
}

/** Markup allowed in a bundled language flag (see yatoon_customer_language_flag()). */
function yatoon_language_flag_allowed_html() {
    return array(
        'span' => array('class'=>true,'aria-hidden'=>true),
        'img'  => array('src'=>true,'alt'=>true,'width'=>true,'height'=>true,'decoding'=>true,'loading'=>true),
    );
}
