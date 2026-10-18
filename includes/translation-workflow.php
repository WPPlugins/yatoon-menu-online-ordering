<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- The plugin keeps its queue, notification and order rows in its own tables; they must be read live, so object caching would serve stale jobs.
/** Versioned translations, persistent jobs, complete UI catalogues and manual-edit protection. */
defined('ABSPATH') || exit;

function yatoon_translation_locales() {
    $all=yatoon_customer_language_catalog();unset($all['en_US'],$all['en_GB']);
    $saved=get_option('yatoon_translation_locales',array('zh_CN','zh_TW','es_MX','es_ES','fr_FR','de_DE'));
    return array_intersect_key($all,array_flip(is_array($saved)?$saved:array()));
}
function yatoon_translation_source($item) {
    return array('name'=>(string)$item->name,'description'=>(string)$item->description,'category'=>(string)$item->category,'modifiers'=>is_array($item->modifiers)?$item->modifiers:array());
}
function yatoon_translation_hash($item) {
    $source=yatoon_translation_source($item);
    foreach ($source['modifiers'] as &$g) { unset($g['display_name']);foreach ((array)($g['options']??array()) as $i=>$o) { unset($o['price'],$o['display_name']);$g['options'][$i]=$o; }unset($g['required'],$g['max']); }unset($g);
    return hash('sha256',wp_json_encode($source));
}
function yatoon_translation_is_manual($entry) { return !empty($entry) && (($entry['_origin']??'manual')==='manual'); }
function yatoon_translation_phrases($texts,$locale) {
    $targets=yatoon_menu_translation_google_targets();
    $key=trim((string)get_option('yatoon_menu_google_translate_api_key',''));
    if (!$key || !isset($targets[$locale])) { return new WP_Error('translation_setup',__('Configure the translation API key and target language first.','yatoon-menu-online-ordering')); }
    $dictionary=(array)get_option('yatoon_translation_glossary_'.$locale,array());
    $out=array();$unique=array();$mapping=array();
    foreach ($texts as $i=>$text) {
        $text=(string)$text;
        if ($text==='') { $out[$i]='';continue; }
        if (isset($dictionary[$text]) && is_string($dictionary[$text])) { $out[$i]=$dictionary[$text];continue; }
        $unique[$text]=$text;$mapping[$i]=$text;
    }
    $translations=array();$chunk=array();$bytes=0;
    $pattern='/%(?:\d+\$)?[-+0-9.]*[sdif]|\{[a-zA-Z0-9_]+\}/';
    $request=static function($list,$format)use($targets,$key,$locale){
        $response=wp_remote_post('https://translation.googleapis.com/language/translate/v2',array('timeout'=>25,'headers'=>array('Content-Type'=>'application/json; charset=utf-8','X-Goog-Api-Key'=>$key),'body'=>wp_json_encode(array('q'=>array_values($list),'target'=>$targets[$locale],'format'=>$format))));
        if (is_wp_error($response)) { return new WP_Error('translation_network',__('The translation service could not be reached. The saved task will retry.','yatoon-menu-online-ordering')); }
        $code=wp_remote_retrieve_response_code($response);$body=json_decode(wp_remote_retrieve_body($response),true);
        if ($code<200 || $code>=300 || count($body['data']['translations']??array())!==count($list)) {
            return new WP_Error($code===429?'quota':'translation_api',sanitize_text_field(str_replace($key,'[redacted]',$body['error']['message']??'Unexpected translation response.')));
        }
        $texts=array();foreach (array_values($body['data']['translations']) as $row) { $texts[]=(string)($row['translatedText']??''); }
        return $texts;
    };
    $send=static function($chunk)use($request,$pattern,&$translations){
        if (!$chunk) { return true; }
        // Phrases with placeholders are sent as HTML with each placeholder marked "do not translate",
        // so Google cannot reword %s, %1$d or {name}. Plain phrases keep the plain-text mode.
        $plain=array();$masked=array();
        foreach (array_values($chunk) as $source) { if (preg_match($pattern,$source)) { $masked[]=$source; } else { $plain[]=$source; } }
        foreach (array(array($plain,'text'),array($masked,'html')) as $pair) {
            list($list,$format)=$pair;
            if (!$list) { continue; }
            $query=$list;
            if ($format==='html') {
                $query=array();
                foreach ($list as $source) { $query[]=preg_replace_callback($pattern,static function($m){ return '<span class="notranslate" translate="no">'.$m[0].'</span>'; },htmlspecialchars($source,ENT_NOQUOTES,'UTF-8')); }
            }
            $result=$request($query,$format);
            if (is_wp_error($result)) { return $result; }
            foreach ($list as $j=>$source) {
                $raw=(string)$result[$j];
                $text=$format==='html'?wp_strip_all_tags(html_entity_decode(wp_strip_all_tags($raw),ENT_QUOTES,'UTF-8')):wp_strip_all_tags(html_entity_decode($raw,ENT_QUOTES,'UTF-8'));
                preg_match_all($pattern,$source,$before);preg_match_all($pattern,$text,$after);
                sort($before[0]);sort($after[0]);
                // A reworded placeholder could break sprintf() on the storefront, so that one phrase stays in English instead of failing the whole task.
                $translations[$source]=($before[0]===$after[0] && trim($text)!=='')?$text:$source;
            }
        }
        return true;
    };
    foreach ($unique as $text) {
        if ($bytes+strlen($text)>14000 || count($chunk)>=70) { $r=$send($chunk);if(is_wp_error($r)){return $r;}$chunk=array();$bytes=0; }
        if (strlen($text)>14000) { return new WP_Error('translation_length',__('A menu description is too long to translate in one task.','yatoon-menu-online-ordering')); }
        $chunk[]=$text;$bytes+=strlen($text);
    }
    $r=$send($chunk);if(is_wp_error($r)){return $r;}
    foreach ($mapping as $i=>$text) { $out[$i]=$translations[$text]; }ksort($out);return $out;
}

function yatoon_translation_queue_item($id,$locale,$force=false) {
    $item=yatoon_get_menu_item($id);if(!$item){return true;}
    $entry=$item->translations[$locale]??array();$hash=yatoon_translation_hash($item);
    if (!$force && (yatoon_translation_is_manual($entry) || (!empty($entry['_source_hash']) && hash_equals($hash,$entry['_source_hash'])))) { return true; }
    return yatoon_task_enqueue('translate_item',array('item_id'=>(int)$id,'locale'=>$locale,'source_hash'=>$hash,'force'=>(bool)$force),$id.'|'.$locale.'|'.$hash.'|'.($force?wp_generate_uuid4():'auto'));
}
add_filter('yatoon_task_handler',function($result,$type,$data){
    if ($type!=='translate_item') { return $result; }
    $id=absint($data['item_id']??0);$locale=$data['locale']??'';$item=yatoon_get_menu_item($id);
    if (!$item || !isset(yatoon_translation_locales()[$locale])) { return true; }
    $old=$item->translations[$locale]??array();
    if (yatoon_translation_is_manual($old)) { return true; }
    if (yatoon_translation_hash($item)!==($data['source_hash']??'')) { yatoon_translation_queue_item($id,$locale);return true; }
    $source=yatoon_translation_source($item);$texts=array($source['name'],$source['description'],$source['category']);
    foreach ($source['modifiers'] as $group) { $texts[]=$group['name']??'';foreach ((array)($group['options']??array()) as $option) { $texts[]=$option['name']??''; } }
    $translated=yatoon_translation_phrases($texts,$locale);if(is_wp_error($translated)){return $translated;}
    $entry=array('name'=>$translated[0],'description'=>$translated[1],'category'=>$translated[2],'modifiers'=>array(),'_origin'=>'machine','_source_hash'=>$data['source_hash'],'_updated_at'=>time());$i=3;
    foreach ($source['modifiers'] as $g) {
        $group=array('id'=>$g['id']??'','name'=>$translated[$i++],'options'=>array());
        foreach ((array)($g['options']??array()) as $o) { $group['options'][]=array('id'=>$o['id']??'','name'=>$translated[$i++]); }
        $entry['modifiers'][]=$group;
    }
    $lock=yatoon_acquire_lock('checkout_inventory');if(is_wp_error($lock)){return $lock;}
    global $wpdb;
    try {
        $fresh=yatoon_get_menu_item($id);
        if (!$fresh || yatoon_translation_hash($fresh)!==$data['source_hash']) { if($fresh){yatoon_translation_queue_item($id,$locale);}return true; }
        if (yatoon_translation_is_manual($fresh->translations[$locale]??array())) { return true; }
        $all=$fresh->translations;$all[$locale]=$entry;
        $saved=$wpdb->update($wpdb->prefix.'yatoon_menu_items',array('translations_json'=>wp_json_encode($all)),array('id'=>$id),array('%s'),array('%d'));
        if ($saved===false) { return new WP_Error('translation_save',__('The translation could not be saved.','yatoon-menu-online-ordering')); }
        $categories=(array)get_option('yatoon_category_translations_'.$locale,array());
        if ($source['category']!=='' && !isset($categories[$source['category']])) { $categories[$source['category']]=$entry['category'];update_option('yatoon_category_translations_'.$locale,$categories,false); }
    } finally { yatoon_release_lock($lock); }
    return true;
},10,3);

function yatoon_translation_ui_source() {
    $file=YATOON_MENU_PATH.'languages/source-ui.json';return is_readable($file)?(array)json_decode(file_get_contents($file),true):array(); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads a local file (bundled language data or an uploaded CSV), not a remote URL.
}
function yatoon_translation_queue_ui($locale) {
    $source=yatoon_translation_ui_source();$existing=(array)get_option('yatoon_ui_'.$locale,array());
    $bundled=YATOON_MENU_PATH.'languages/js/yatoon-menu-online-ordering-'.$locale.'.json';
    $catalog=is_readable($bundled)?(array)json_decode(file_get_contents($bundled),true):array(); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads a local file (bundled language data or an uploaded CSV), not a remote URL.
    $missing=array();foreach($source as $text){if(!isset($existing[$text]) && (empty($catalog[$text][0]) || $catalog[$text][0]===$text)){$missing[]=$text;}}
    foreach(array_chunk($missing,70) as $chunk){yatoon_task_enqueue('translate_ui',array('locale'=>$locale,'texts'=>$chunk),$locale.'|'.hash('sha256',wp_json_encode($chunk)));}
}
add_filter('yatoon_task_handler',function($result,$type,$data){
    if ($type!=='translate_ui') { return $result; }
    $locale=$data['locale']??'';if(!isset(yatoon_translation_locales()[$locale])){return true;}
    $texts=(array)($data['texts']??array());$translated=yatoon_translation_phrases($texts,$locale);if(is_wp_error($translated)){return $translated;}
    $lock=yatoon_acquire_lock('ui_catalogue_'.$locale);if(is_wp_error($lock)){return $lock;}
    try {$map=(array)get_option('yatoon_ui_'.$locale,array());foreach($texts as $i=>$source){$map[$source]=$translated[$i];}update_option('yatoon_ui_'.$locale,$map,false);}finally{yatoon_release_lock($lock);}
    return true;
},10,3);

function yatoon_translation_ui_ready($locale) {
    if (is_readable(YATOON_MENU_PATH.'languages/js/yatoon-menu-online-ordering-'.$locale.'.json')) { return true; }
    $all=yatoon_translation_ui_source();$ready=(array)get_option('yatoon_ui_'.$locale,array());
    return count($all)>0 && !array_diff($all,array_keys($ready));
}
function yatoon_translation_catalogue($locale) {
    static $bundled=array();if(!isset($bundled[$locale])){$bundled[$locale]=array();$file=YATOON_MENU_PATH.'languages/js/yatoon-menu-online-ordering-'.sanitize_file_name($locale).'.json';if(is_readable($file)){foreach((array)json_decode(file_get_contents($file),true)as $source=>$target){if($source!==''&&is_array($target)&&isset($target[0])){$bundled[$locale][$source]=$target[0];}}}} // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads a local file (bundled language data or an uploaded CSV), not a remote URL.
    return array_merge($bundled[$locale],(array)get_option('yatoon_ui_'.$locale,array()));
}
add_filter('gettext',function($translated,$source,$domain){
    if ($domain!=='yatoon-menu-online-ordering') { return $translated; }
    $locale=$GLOBALS['yatoon_email_language']??((is_admin()&&!wp_doing_ajax())?get_user_locale():yatoon_customer_effective_language());
    if(!$locale){return $translated;}
    static $cache=array();if(!isset($cache[$locale])){$cache[$locale]=yatoon_translation_catalogue($locale);}
    return $cache[$locale][$source]??$translated;
},20,3);

add_action('yatoon_menu_item_saved',function($id){
    $item=yatoon_get_menu_item($id);if($item){foreach((array)$item->translations as $locale=>$entry){if(yatoon_translation_is_manual($entry)&&!empty($entry['category'])){$map=(array)get_option('yatoon_category_translations_'.$locale,array());$map[$item->category]=$entry['category'];update_option('yatoon_category_translations_'.$locale,$map,false);}}}
    if (!get_option('yatoon_translation_auto',1) || !get_option('yatoon_menu_google_translate_api_key','')) { return; }
    foreach(yatoon_translation_locales() as $locale=>$label){yatoon_translation_queue_item($id,$locale);}
},35);

function yatoon_translation_coverage() {
    global $wpdb;$rows=$wpdb->get_results("SELECT id,name,description,category,modifiers_json,translations_json FROM {$wpdb->prefix}yatoon_menu_items WHERE active=1");
    $stats=array();foreach(yatoon_translation_locales() as $locale=>$label){$stats[$locale]=array('label'=>$label,'total'=>count($rows),'translated'=>0,'stale'=>0,'manual'=>0,'ui_ready'=>yatoon_translation_ui_ready($locale));}
    foreach((array)$rows as $row){$row->modifiers=yatoon_modifier_ids(json_decode($row->modifiers_json??'[]',true)?:array(),(int)$row->id);$row->translations=json_decode($row->translations_json??'{}',true)?:array();foreach($stats as $locale=>&$s){$entry=$row->translations[$locale]??array();if(!empty($entry['name'])){$s['translated']++;if(yatoon_translation_is_manual($entry)){$s['manual']++;}if(!empty($entry['_source_hash'])&&$entry['_source_hash']!==yatoon_translation_hash($row)){$s['stale']++;}}}unset($s);}
    return $stats;
}

function yatoon_translation_job_counts() {
    global $wpdb;
    $rows=$wpdb->get_results("SELECT state,COUNT(*) AS total FROM {$wpdb->prefix}yatoon_tasks WHERE job_type IN ('translate_item','translate_ui') AND state IN ('pending','processing','failed') GROUP BY state",ARRAY_A);
    $counts=array('pending'=>0,'processing'=>0,'failed'=>0);
    foreach((array)$rows as $row){$state=sanitize_key($row['state']??'');if(isset($counts[$state])){$counts[$state]=(int)$row['total'];}}
    return $counts;
}

function yatoon_translation_bulk_start() {
    check_ajax_referer('yatoon_admin_nonce','nonce');
    if(!current_user_can('manage_options')){wp_send_json_error(array('message'=>__('Unauthorized.','yatoon-menu-online-ordering')),403);}
    if(!get_option('yatoon_menu_google_translate_api_key','')){wp_send_json_error(array('message'=>__('Save a translation API key first.','yatoon-menu-online-ordering')),400);}
    global $wpdb;$ids=$wpdb->get_col("SELECT id FROM {$wpdb->prefix}yatoon_menu_items WHERE active=1 ORDER BY id");
    $count=0;
    foreach(yatoon_translation_locales() as $locale=>$label){foreach((array)$ids as $id){$r=yatoon_translation_queue_item($id,$locale);if(is_wp_error($r)){wp_send_json_error(array('message'=>$r->get_error_message()),500);}$count++;}yatoon_translation_queue_ui($locale);}
    wp_send_json_success(array('queued'=>$count,'message'=>__('Saved to the background queue. You can close this page; WordPress cron will continue.','yatoon-menu-online-ordering')));
}
add_action('wp_ajax_yatoon_translation_start','yatoon_translation_bulk_start');
add_action('wp_ajax_yatoon_translation_coverage',function(){check_ajax_referer('yatoon_admin_nonce','nonce');if(!current_user_can('manage_options')){wp_send_json_error(null,403);}wp_send_json_success(array('languages'=>yatoon_translation_coverage(),'jobs'=>yatoon_translation_job_counts()));});

function yatoon_translation_dashboard() {
    if(!current_user_can('manage_options')){return;}
    if(isset($_POST['yatoon_translation_save'])){
        check_admin_referer('yatoon_translation_save');
        if(!empty($_POST['remove_key'])){delete_option('yatoon_menu_google_translate_api_key');}
        elseif(!empty($_POST['google_translate_api_key'])){update_option('yatoon_menu_google_translate_api_key',sanitize_text_field(wp_unslash($_POST['google_translate_api_key'])),false);}
        $allowed=yatoon_customer_language_catalog();unset($allowed['en_US'],$allowed['en_GB']);
        $selected=array_values(array_intersect(array_keys($allowed),array_map('sanitize_text_field',(array)wp_unslash($_POST['translation_locales']??array()))));
        update_option('yatoon_translation_locales',$selected,false);update_option('yatoon_translation_auto',isset($_POST['translation_auto'])?1:0,false);
        foreach($selected as $locale){$raw=isset($_POST['glossary'][$locale])?sanitize_textarea_field(wp_unslash($_POST['glossary'][$locale])):'';$map=array();foreach(explode("\n",(string)$raw) as $line){$pair=explode('|',$line,2);if(count($pair)===2&&trim($pair[0])!==''&&trim($pair[1])!==''){$map[sanitize_text_field(trim($pair[0]))]=sanitize_text_field(trim($pair[1]));}}update_option('yatoon_translation_glossary_'.$locale,$map,false);}
        echo '<div class="notice notice-success"><p>'.esc_html__('Settings saved.','yatoon-menu-online-ordering').'</p></div>';
    }
    $configured=(bool)get_option('yatoon_menu_google_translate_api_key','');
    echo '<div class="wrap"><h1>'.esc_html__('Menu translation','yatoon-menu-online-ordering').'</h1><p>'.esc_html__('Connect once. Translation jobs are saved, retry automatically, and protect manual edits.','yatoon-menu-online-ordering').'</p><ol>';
    echo '<li><a target="_blank" rel="noopener noreferrer" href="https://console.cloud.google.com/projectselector2/home/dashboard">'.esc_html__('Sign in to Google Cloud and choose a project with billing enabled','yatoon-menu-online-ordering').'</a></li>';
    echo '<li><a target="_blank" rel="noopener noreferrer" href="https://console.cloud.google.com/apis/library/translate.googleapis.com">'.esc_html__('Enable Cloud Translation API','yatoon-menu-online-ordering').'</a></li>';
    echo '<li><a target="_blank" rel="noopener noreferrer" href="https://console.cloud.google.com/apis/credentials">'.esc_html__('Create a key restricted to Cloud Translation API, then paste it below','yatoon-menu-online-ordering').'</a></li></ol><form method="post">';
    wp_nonce_field('yatoon_translation_save');
    echo '<label>'.esc_html__('Google API key','yatoon-menu-online-ordering').' <input type="password" name="google_translate_api_key" id="yatoon-google-translate-key" autocomplete="new-password" placeholder="'.esc_attr($configured?__('Key saved','yatoon-menu-online-ordering'):__('Paste API key','yatoon-menu-online-ordering')).'"></label> <button type="button" class="button" id="yatoon-test-translation-key">'.esc_html__('Test connection','yatoon-menu-online-ordering').'</button><span id="yatoon-test-translation-status" role="status"></span><p><label><input type="checkbox" name="remove_key">'.esc_html__('Remove saved key','yatoon-menu-online-ordering').'</label></p>';
    echo '<h2>'.esc_html__('Customer languages','yatoon-menu-online-ordering').'</h2><p>'.esc_html__('Select only the languages your restaurant needs. New languages become visible to customers when their interface catalogue is ready.','yatoon-menu-online-ordering').'</p>';
    $enabled=yatoon_translation_locales();$labels=yatoon_customer_language_catalog();unset($labels['en_US'],$labels['en_GB']);
    foreach($labels as $locale=>$label){echo '<label style="display:inline-block;margin:8px"><input type="checkbox" name="translation_locales[]" value="'.esc_attr($locale).'" '.checked(isset($enabled[$locale]),true,false).'>'.esc_html($label).'</label>';}
    echo '<p><label><input type="checkbox" name="translation_auto" '.checked(get_option('yatoon_translation_auto',1),1,false).'>'.esc_html__('Automatically translate new or changed menu text; preserve manual translations','yatoon-menu-online-ordering').'</label></p><details><summary>'.esc_html__('Restaurant terminology glossary','yatoon-menu-online-ordering').'</summary><p>'.esc_html__('One source phrase | preferred translation per line. Matching is exact.','yatoon-menu-online-ordering').'</p>';
    foreach($enabled as $locale=>$label){$lines=array();foreach((array)get_option('yatoon_translation_glossary_'.$locale,array())as $a=>$b){$lines[]=$a.' | '.$b;}echo '<p><label>'.esc_html($label).'<br><textarea rows="3" cols="60" name="glossary['.esc_attr($locale).']">'.esc_textarea(implode("\n",$lines)).'</textarea></label></p>';}
    echo '</details><p><button class="button button-primary" name="yatoon_translation_save" value="1">'.esc_html__('Save settings','yatoon-menu-online-ordering').'</button></p></form><hr><p>'.esc_html__('Google may charge by translated character. The connection test uses one short phrase. Existing manual translations are never overwritten.','yatoon-menu-online-ordering').'</p>';
    echo '<button class="button button-primary" type="button" id="yatoon-queue-menu-translations" '.disabled($configured,false,false).'>'.esc_html__('Translate the full menu and interface','yatoon-menu-online-ordering').'</button><p id="yatoon-translation-progress" role="status"></p><div id="yatoon-translation-coverage"></div><p><a href="'.esc_url(admin_url('admin.php?page=yatoon-menu-operations')).'">'.esc_html__('Background tasks and retries','yatoon-menu-online-ordering').'</a></p></div>';
}

function yatoon_modifier_ids($groups,$item_id){
 $groups=is_array($groups)?$groups:array();foreach($groups as $gi=>&$g){if(empty($g['id'])){$g['id']='g-'.substr(hash('sha256',$item_id.'|'.$gi.'|'.($g['name']??'')),0,24);}if(!empty($g['options'])&&is_array($g['options'])){foreach($g['options']as $oi=>&$o){if(empty($o['id'])){$o['id']='o-'.substr(hash('sha256',$g['id'].'|'.$oi.'|'.($o['name']??'')),0,24);}}unset($o);}}unset($g);return $groups;
}
function yatoon_translation_group($groups,$source,$index){
 foreach((array)$groups as $g){if(!empty($source['id'])&&!empty($g['id'])&&$g['id']===$source['id']){return $g;}}
 $fallback=$groups[$index]??array();if(!empty($fallback['id'])&&!empty($source['id'])){return array();}return $fallback;
}
function yatoon_translation_option($options,$source,$index){
 foreach((array)$options as $o){if(!empty($source['id'])&&!empty($o['id'])&&$o['id']===$source['id']){return $o['name']??'';}}
 $fallback=$options[$index]??array();if(!empty($fallback['id'])&&!empty($source['id'])){return '';}return $fallback['name']??'';
}
function yatoon_customer_ajax_request(){
 if(!function_exists('wp_doing_ajax')||!wp_doing_ajax()){return false;}$action=sanitize_key(wp_unslash($_REQUEST['action']??'')); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Routing check only; each AJAX handler verifies its own nonce.
 return strpos($action,'yatoon_')===0&&(has_action('wp_ajax_nopriv_'.$action)||$action==='yatoon_loyalty');
}
function yatoon_run_customer_language($locale,$callback){
 $known=yatoon_customer_language_catalog();if(!isset($known[$locale])){return $callback();}
 $previous=$GLOBALS['yatoon_email_language']??null;$GLOBALS['yatoon_email_language']=$locale;
 $old_locale=$previous?:yatoon_customer_effective_language();$domain='yatoon-menu-online-ordering';$original_domain=$GLOBALS['l10n'][$domain]??null;
 unload_textdomain($domain);$file=YATOON_MENU_PATH.'languages/'.$domain.'-'.$locale.'.mo';if(is_readable($file)){load_textdomain($domain,$file);}
 try{return $callback();}finally{unload_textdomain($domain);if($previous===null){unset($GLOBALS['yatoon_email_language']);}else{$GLOBALS['yatoon_email_language']=$previous;}if(null!==$original_domain){unset($GLOBALS['l10n_unloaded'][$domain]);$GLOBALS['l10n'][$domain]=$original_domain;}else{$file=YATOON_MENU_PATH.'languages/'.$domain.'-'.$old_locale.'.mo';if(is_readable($file)){load_textdomain($domain,$file);}}} // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Puts back the translation object that was loaded before the temporary language switch.
}
function yatoon_deliver_order_notification($order,$channel){
 $customer=$channel==='customer_email'||strpos($channel,'status_')===0||$channel==='eta_update';
 if(!$customer){return yatoon_deliver_order_notification_base($order,$channel);}
 $copy=clone $order;
 foreach($copy->items as &$item){if(!empty($item['display_name'])){$item['name']=$item['display_name'];}foreach((array)($item['modifiers']??array())as $gi=>$group){if(!empty($group['display_group'])){$group['group']=$group['display_group'];}foreach((array)($group['options']??array())as $oi=>$option){if(!empty($option['display_name'])){$option['name']=$option['display_name'];}$group['options'][$oi]=$option;}$item['modifiers'][$gi]=$group;}}unset($item);
 return yatoon_run_customer_language($order->order_meta['customer_language']??'en_US',static function()use($copy,$channel){return yatoon_deliver_order_notification_base($copy,$channel);});
}

function yatoon_translation_content_hash($entry){
 $data=array('name'=>$entry['name']??'','description'=>$entry['description']??'','category'=>$entry['category']??'','modifiers'=>array());
 foreach((array)($entry['modifiers']??array())as $group){$options=array_column((array)($group['options']??array()),'name');sort($options);$data['modifiers'][]=array('name'=>$group['name']??'','options'=>$options);}usort($data['modifiers'],static function($a,$b){return strcmp(wp_json_encode($a),wp_json_encode($b));});return hash('sha256',wp_json_encode($data));
}
function yatoon_translation_align($source,$translated){$out=array();foreach((array)$source as $gi=>$g){$copy=yatoon_translation_group($translated,$g,$gi);$entry=array('id'=>$g['id']??'','name'=>$copy['name']??'','options'=>array());foreach((array)($g['options']??array())as $oi=>$o){$entry['options'][]=array('id'=>$o['id']??'','name'=>yatoon_translation_option($copy['options']??array(),$o,$oi));}$out[]=$entry;}return $out;}

/** Keep bundled plural forms, and build complete Jed entries for generated locales. */
function yatoon_translation_jed($locale,$map){
    $file=YATOON_MENU_PATH.'languages/js/yatoon-menu-online-ordering-'.sanitize_file_name($locale).'.json';$static=is_readable($file)?(array)json_decode(file_get_contents($file),true):array(); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads a local file (bundled language data or an uploaded CSV), not a remote URL.
    $english=(array)json_decode(file_get_contents(YATOON_MENU_PATH.'languages/js/yatoon-menu-online-ordering-en_US.json'),true);$generated=(array)get_option('yatoon_ui_'.$locale,array()); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads a local file (bundled language data or an uploaded CSV), not a remote URL.
    foreach($english as $single=>$forms){
        if($single===''||!is_array($forms)||count($forms)<2){continue;}$plural=$forms[1];
        if(isset($static[$single])&&!isset($generated[$single])&&!isset($generated[$plural])){$map[$single]=$static[$single];continue;}
        $one=$generated[$single]??($static[$single][0]??$single);$other=$generated[$plural]??($static[$single][1]??$plural);
        $map[$single]=$locale==='ar'?array($other,$one,$other,$other,$other,$other):(in_array($locale,array('zh_CN','zh_TW','vi_VN','ja_JP','ko_KR'),true)?array($one):array($one,$other));
    }
    if(!isset($static[''])){
        $formula=$locale==='ar'?'nplurals=6; plural=(n==0?0:n==1?1:n==2?2:n%100>=3&&n%100<=10?3:n%100>=11&&n%100<=99?4:5);':(in_array($locale,array('zh_CN','zh_TW','vi_VN','ja_JP','ko_KR'),true)?'nplurals=1; plural=0;':'nplurals=2; plural=(n != 1);');
        $map['']=array('domain'=>'yatoon-menu-online-ordering','lang'=>$locale,'plural-forms'=>$formula);
    }
    return $map;
}
add_filter('ngettext',function($translated,$single,$plural,$number,$domain){
    if($domain!=='yatoon-menu-online-ordering'){return $translated;}$locale=$GLOBALS['yatoon_email_language']??((is_admin()&&!wp_doing_ajax())?get_user_locale():yatoon_customer_effective_language());
    if(!$locale){return $translated;}$map=(array)get_option('yatoon_ui_'.$locale,array());return $map[$number==1?$single:$plural]??$map[$single]??$translated;
},20,5);

