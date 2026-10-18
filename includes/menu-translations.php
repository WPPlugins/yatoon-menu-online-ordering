<?php
/** Merchant-reviewed menu translations using Google Cloud Translation Basic v2. */
defined( 'ABSPATH' ) || exit;

function yatoon_menu_translation_google_targets() {
	return array(
		'en_US'=>'en','en_GB'=>'en','zh_CN'=>'zh-CN','zh_TW'=>'zh-TW','es_MX'=>'es','es_ES'=>'es',
		'fr_FR'=>'fr','de_DE'=>'de','vi_VN'=>'vi','ko_KR'=>'ko','ja_JP'=>'ja','pt_BR'=>'pt','tl'=>'tl','ar'=>'ar',
	);
}

function yatoon_menu_sanitize_translations( $posted ) {
	$out = array();
	if ( ! is_array( $posted ) ) { return $out; }
	$allowed = yatoon_menu_translation_google_targets();
	unset( $allowed['en_US'], $allowed['en_GB'] );
	foreach ( $allowed as $locale => $unused ) {
		$raw = isset( $posted[$locale] ) && is_array( $posted[$locale] ) ? $posted[$locale] : array();
		$entry = array(
			'name' => sanitize_text_field( wp_unslash( $raw['name'] ?? '' ) ),
			'description' => sanitize_textarea_field( wp_unslash( $raw['description'] ?? '' ) ),
			'category' => sanitize_text_field( wp_unslash( $raw['category'] ?? '' ) ),
			'modifiers' => array(),
		);
		$raw_modifiers = wp_unslash( $raw['modifiers'] ?? '[]' );
		$mods = is_string($raw_modifiers) ? json_decode($raw_modifiers, true) : null;
		if ( is_array( $mods ) ) {
			foreach ( $mods as $group ) {
				if ( ! is_array( $group ) ) { continue; }
				$clean = array( 'id'=>sanitize_text_field($group['id']??''), 'name' => sanitize_text_field( $group['name'] ?? '' ), 'options' => array() );
				foreach ( (array) ( $group['options'] ?? array() ) as $option ) {
					$clean['options'][] = array( 'id'=>sanitize_text_field(is_array($option)?($option['id']??''):''), 'name' => sanitize_text_field( is_array( $option ) ? ( $option['name'] ?? '' ) : $option ) );
				}
				$entry['modifiers'][] = $clean;
			}
		}
		$previous_id=absint($_GET['item_id']??0);$previous_item=$previous_id?yatoon_get_menu_item($previous_id):null;$previous=$previous_item?($previous_item->translations[$locale]??array()):array(); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only item id; the save handler that calls this verifies its nonce.
		$before=array_intersect_key($previous,$entry);
        if(empty($previous)&&empty($entry['name'])&&empty($entry['description'])&&empty($entry['category'])&&empty($entry['modifiers'])){continue;}$entry['_origin']=(yatoon_translation_content_hash($previous)===yatoon_translation_content_hash($entry))?($previous['_origin']??'manual'):'manual';$entry['_source_hash']=$previous['_source_hash']??($previous_item?yatoon_translation_hash($previous_item):'');
		if ( $entry['name'] || $entry['description'] || $entry['category'] || $entry['modifiers'] ) { $out[$locale] = $entry; }
	}
	return $out;
}

function yatoon_menu_render_item_translation_fields( $item ) {
	$translations = is_object( $item ) && isset( $item->translations ) && is_array( $item->translations ) ? $item->translations : array();
	$locales = function_exists('yatoon_translation_locales') ? yatoon_translation_locales() : yatoon_customer_languages();
	unset( $locales['en_US'], $locales['en_GB'] );
	echo '<p class="description">'.esc_html__('Generate translations here or use the background full-menu translation. You can edit any translated dish, description or option before saving.','yatoon-menu-online-ordering').'</p>';
	foreach ( $locales as $locale => $label ) {
		$value = $translations[$locale] ?? array();
        if(is_object($item)){$value['modifiers']=yatoon_translation_align($item->modifiers,$value['modifiers']??array());}
		echo '<details class="yatoon-translation-locale"><summary>' . esc_html( $label ) . '</summary><div class="yatoon-translation-fields">';
		foreach ( array( 'name'=>__('Name','yatoon-menu-online-ordering'), 'category'=>__('Category','yatoon-menu-online-ordering') ) as $key=>$title ) {
			echo '<label>' . esc_html($title) . '<input type="text" name="item_translations[' . esc_attr($locale) . '][' . esc_attr($key) . ']" value="' . esc_attr($value[$key] ?? '') . '"></label>';
		}
		echo '<label>'.esc_html__('Description','yatoon-menu-online-ordering').'<textarea rows="2" name="item_translations[' . esc_attr($locale) . '][description]">' . esc_textarea($value['description'] ?? '') . '</textarea></label>';
		if(is_object($item)){foreach((array)$item->modifiers as $gi=>$group){$translated_group=yatoon_translation_group($value['modifiers']??array(),$group,$gi);echo '<label>'.esc_html($group['name']).'<input class="yatoon-translation-option" data-group="'.(int)$gi.'" value="'.esc_attr($translated_group['name']??'').'"></label>';foreach((array)($group['options']??array())as $oi=>$option){echo '<label>'.esc_html($option['name']).'<input class="yatoon-translation-option" data-group="'.(int)$gi.'" data-option="'.(int)$oi.'" value="'.esc_attr(yatoon_translation_option($translated_group['options']??array(),$option,$oi)).'"></label>';}}}
		echo '<input type="hidden" class="yatoon-translated-modifiers" name="item_translations[' . esc_attr($locale) . '][modifiers]" value="' . esc_attr(wp_json_encode($value['modifiers'] ?? array())) . '">';
		echo '<button type="button" class="button yatoon-translate-item" data-locale="' . esc_attr($locale) . '">Translate menu text</button><span class="yatoon-translation-status" aria-live="polite"></span></div></details>';
	}
}


function yatoon_menu_localize_items( $items ) {
	$locale = yatoon_customer_effective_language();
	if ( ! $locale || ! is_array( $items ) ) { return $items; }
	foreach ( $items as $item ) {
		if ( ! is_object($item) ) { continue; }
		$item->source_category = (string) $item->category;
		$item->source_search = $item->name . ' ' . $item->description . ' ' . $item->category;
		$copy = $item->translations[$locale] ?? array();
		if ( ! is_array($copy) ) { continue; }
		foreach ( array('name','description','category') as $field ) {
			if ( ! empty($copy[$field]) ) { $item->$field = $copy[$field]; }
		}
		$category_map=(array)get_option('yatoon_category_translations_'.$locale,array());
		if(isset($category_map[$item->source_category])){$item->category=$category_map[$item->source_category];}
		if ( ! empty($copy['modifiers']) && is_array($copy['modifiers']) ) {
			foreach ( $item->modifiers as $gi => &$group ) {
				$translated_group = yatoon_translation_group($copy['modifiers'],$group,$gi);
				if ( ! empty($translated_group['name']) ) { $group['display_name'] = $translated_group['name']; }
				if ( isset($group['options']) && is_array($group['options']) ) {
					foreach ( $group['options'] as $oi => &$option ) {
						$translated_option = yatoon_translation_option($translated_group['options']??array(),$option,$oi);
						if ( $translated_option && is_array($option) ) { $option['display_name'] = $translated_option; }
					}
					unset($option);
				}
			}
			unset($group);
		}
	}
	return $items;
}

function yatoon_menu_translate_item_ajax() {
	check_ajax_referer( 'yatoon_admin_nonce', 'nonce' );
	if ( ! current_user_can('manage_options') && ! current_user_can('yatoon_manage_menu') ) { wp_send_json_error(array('message'=>__( 'You are not allowed to translate menu items.', 'yatoon-menu-online-ordering' )), 403); }
	$locale = sanitize_text_field( wp_unslash($_POST['locale'] ?? '') );
	$targets = yatoon_menu_translation_google_targets();
	if ( ! isset($targets[$locale]) || in_array($locale, array('en_US','en_GB'), true) ) { wp_send_json_error(array('message'=>__( 'Unsupported target language.', 'yatoon-menu-online-ordering' )), 400); }
	$key = trim((string) get_option('yatoon_menu_google_translate_api_key', ''));
	if ( '' === $key ) { wp_send_json_error(array('message'=>__( 'Add a Google Cloud Translation API key in Yatoon Menu → Translation first.', 'yatoon-menu-online-ordering' )), 400); }
	$name = sanitize_text_field(wp_unslash($_POST['name'] ?? ''));
	$description = sanitize_textarea_field(wp_unslash($_POST['description'] ?? ''));
	$category = sanitize_text_field(wp_unslash($_POST['category'] ?? ''));
	$raw_modifiers = wp_unslash($_POST['modifiers'] ?? '[]'); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON string; it is decoded below and every name is sanitized individually.
	$mods = is_string($raw_modifiers) ? json_decode($raw_modifiers, true) : null;
	if ( ! is_array($mods) ) { $mods = array(); }
	$texts = array($name, $description, $category);
	foreach ($mods as $gi=>$group) {
		$texts[] = (string)($group['name'] ?? '');
		foreach ((array)($group['options'] ?? array()) as $oi=>$option) { $texts[] = (string)($option['name'] ?? ''); }
	}
	$translated = array_fill(0, count($texts), '');
	$indexes = array(); foreach ($texts as $i=>$text) { if (trim($text) !== '') { $indexes[] = $i; } }
	if ($indexes) {
		$q = array(); foreach ($indexes as $i) { $q[] = $texts[$i]; }
		$result=yatoon_translation_phrases($q,$locale);
		if(is_wp_error($result)){wp_send_json_error(array('message'=>$result->get_error_message()),502);}
		foreach($indexes as $j=>$i){$translated[$i]=$result[$j];}
	}
	$cursor = 3; $translated_mods = array();
	foreach ($mods as $group) {
		$translated_group = array('id'=>$group['id']??'', 'name'=>$translated[$cursor++], 'options'=>array());
		foreach ((array)($group['options'] ?? array()) as $option) { $translated_group['options'][] = array('id'=>$option['id']??'', 'name'=>$translated[$cursor++]); }
		$translated_mods[] = $translated_group;
	}
	wp_send_json_success(array('name'=>$translated[0],'description'=>$translated[1],'category'=>$translated[2],'modifiers'=>$translated_mods));
}
add_action('wp_ajax_yatoon_translate_menu_item', 'yatoon_menu_translate_item_ajax');


function yatoon_menu_translate_batch_ajax() { yatoon_translation_bulk_start(); }
add_action('wp_ajax_yatoon_translate_menu_batch', 'yatoon_menu_translate_batch_ajax');


function yatoon_menu_test_google_translate_ajax() {
	check_ajax_referer('yatoon_admin_nonce', 'nonce');
	if (!current_user_can('manage_options')) { wp_send_json_error(array('message'=>__( 'Administrator access is required.', 'yatoon-menu-online-ordering' )), 403); }
	$raw_key=isset($_POST['api_key']) ? sanitize_text_field(wp_unslash($_POST['api_key'])) : '';
	$key=is_string($raw_key) ? trim(sanitize_text_field($raw_key)) : '';
	if ($key==='') { $key=trim((string)get_option('yatoon_menu_google_translate_api_key','')); }
	if ($key==='') { wp_send_json_error(array('message'=>__( 'Paste an API key first, or save one below.', 'yatoon-menu-online-ordering' )), 400); }
	$response=wp_remote_post('https://translation.googleapis.com/language/translate/v2', array(
		'timeout'=>20,
		'headers'=>array('Accept'=>'application/json','Content-Type'=>'application/json; charset=utf-8','X-Goog-Api-Key'=>$key),
		'body'=>wp_json_encode(array('q'=>array('Yatoon translation test'),'target'=>'zh-CN','format'=>'text')),
	));
	if (is_wp_error($response)) { wp_send_json_error(array('message'=>__( 'WordPress could not reach Google. Check the site server connection.', 'yatoon-menu-online-ordering' )), 502); }
	$code=wp_remote_retrieve_response_code($response); $body=json_decode(wp_remote_retrieve_body($response),true);
	if ($code<200 || $code>=300 || empty($body['data']['translations'][0]['translatedText'])) {
		$message=sanitize_text_field(str_replace($key,'[redacted]',$body['error']['message'] ?? 'Google did not accept the key. Check the API, project, restrictions, and billing.'));
		wp_send_json_error(array('message'=>$message),502);
	}
	$sample=wp_strip_all_tags(html_entity_decode((string)$body['data']['translations'][0]['translatedText'],ENT_QUOTES,'UTF-8'));
	wp_send_json_success(array('message'=>sprintf(/* translators: %s: sample translated text. */ __( 'Connection successful. Test translation: %s', 'yatoon-menu-online-ordering' ), $sample)));
}
add_action('wp_ajax_yatoon_test_google_translate', 'yatoon_menu_test_google_translate_ajax');

function yatoon_menu_translation_settings_page() { yatoon_translation_dashboard(); }
