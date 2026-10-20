<?php
/** Customer-controlled language selection for the ordering experience.
 * @package Yatoon_Menu
 */
defined( 'ABSPATH' ) || exit;

/** Languages supported by the customer's ordering page. */
function yatoon_customer_language_catalog() {
	return array(
		'en_US' => 'English (US)',
		'en_GB' => 'English (UK)',
		'zh_CN' => '简体中文',
		'zh_TW' => '繁體中文',
		'es_MX' => 'Español (México)',
		'es_ES' => 'Español (España)',
		'fr_FR' => 'Français',
		'de_DE' => 'Deutsch',
		'vi_VN' => 'Tiếng Việt',
		'ko_KR' => '한국어',
		'ja_JP' => '日本語',
		'pt_BR' => 'Português (Brasil)',
		'tl' => 'Filipino',
		'ar' => 'العربية',
	);
}

/** Only enabled, complete customer interface languages appear in the selector. */
function yatoon_customer_languages() {
 $all=yatoon_customer_language_catalog();$out=array('en_US'=>$all['en_US'],'en_GB'=>$all['en_GB']);
 $enabled=function_exists('yatoon_translation_locales')?yatoon_translation_locales():array_intersect_key($all,array_flip(array('zh_CN','zh_TW','es_MX','es_ES','fr_FR','de_DE')));
 foreach($enabled as $locale=>$label){if(!function_exists('yatoon_translation_ui_ready')||yatoon_translation_ui_ready($locale)){$out[$locale]=$label;}}return $out;
}

/** Read a whitelisted customer preference without changing the WordPress site locale. */
function yatoon_customer_language() {
	if ( ! (bool) yatoon_setting( 'customer_language_switcher', 1 ) ) {
		return '';
	}
	$languages = yatoon_customer_languages();
	if ( function_exists( 'yatoon_customer_ajax_request' ) && yatoon_customer_ajax_request() && isset( $_POST['yatoon_language'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Public language preference only.
		$requested = sanitize_text_field( wp_unslash( $_POST['yatoon_language'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( isset( $languages[ $requested ] ) ) {
			return $requested;
		}
	}
	if ( isset( $_GET['yatoon_language'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public language preference only.
		$requested = sanitize_text_field( wp_unslash( $_GET['yatoon_language'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $languages[ $requested ] ) ) {
			return $requested;
		}
	}
	if ( isset( $_COOKIE['yatoon_customer_language'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated against the locale allowlist below.
		$saved = sanitize_text_field( wp_unslash( $_COOKIE['yatoon_customer_language'] ) );
		if ( isset( $languages[ $saved ] ) ) {
			return $saved;
		}
	}
	return '';
}

/** Resolve an explicit preference, then use the WordPress locale when it is bundled. */
function yatoon_customer_effective_language() {
	$selected = yatoon_customer_language();
	if ( '' !== $selected ) {
		return $selected;
	}
	$site_locale = get_locale();
	return isset( yatoon_customer_languages()[ $site_locale ] ) ? $site_locale : '';
}

/** Persist a customer's choice and load only this plugin's translations. */
function yatoon_customer_language_init() {
	if ( (is_admin() && !(function_exists('yatoon_customer_ajax_request')&&yatoon_customer_ajax_request())) || ! (bool) yatoon_setting( 'customer_language_switcher', 1 ) ) {
		return;
	}
	$languages = yatoon_customer_languages();
	if ( isset( $_GET['yatoon_language'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public language preference only.
		$requested = sanitize_text_field( wp_unslash( $_GET['yatoon_language'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $languages[ $requested ] ) && ! headers_sent() ) {
			setcookie(
				'yatoon_customer_language',
				$requested,
				array(
					'expires'  => time() + YEAR_IN_SECONDS,
					'path'     => defined( 'COOKIEPATH' ) && COOKIEPATH ? COOKIEPATH : '/',
					'domain'   => defined( 'COOKIE_DOMAIN' ) ? COOKIE_DOMAIN : '',
					'secure'   => is_ssl(),
					'httponly' => true,
					'samesite' => 'Lax',
				)
			);
			$_COOKIE['yatoon_customer_language'] = $requested;
		}
	}
	$locale = yatoon_customer_effective_language();
	if ( '' === $locale ) {
		return;
	}
	if ( function_exists( 'unload_textdomain' ) ) {
		unload_textdomain( 'yatoon-menu-online-ordering' );
	}
	$catalogue = YATOON_MENU_PATH . 'languages/yatoon-menu-online-ordering-' . $locale . '.mo';
	if ( is_readable( $catalogue ) ) {
		load_textdomain( 'yatoon-menu-online-ordering', $catalogue );
	}
}
add_action( 'init', 'yatoon_customer_language_init', 0 );

/** Render a small native-language selector while preserving QR and location query arguments. */
function yatoon_customer_language_selector() {
	if ( ! (bool) yatoon_setting( 'customer_language_switcher', 1 ) ) {
		return;
	}
	$languages = yatoon_customer_languages();
	$selected  = yatoon_customer_language();
	if ( '' === $selected ) {
		$site_locale = get_locale();
		$selected = isset( $languages[ $site_locale ] ) ? $site_locale : 'en_US';
	}
	$action = get_permalink();
	if ( ! $action ) {
		$action = home_url( add_query_arg( array() ) );
	}
	echo '<form class="yatoon-language-switcher" method="get" action="' . esc_url( $action ) . '">';
	foreach ( $_GET as $key => $value ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Preserve public QR/location parameters.
		if ( 'yatoon_language' === $key || ! is_scalar( $value ) ) {
			continue;
		}
		echo '<input type="hidden" name="' . esc_attr( sanitize_key( $key ) ) . '" value="' . esc_attr( sanitize_text_field( wp_unslash( $value ) ) ) . '">';
	}
	echo '<label class="screen-reader-text" for="yatoon-customer-language">' . esc_html__( 'Menu language', 'yatoon-menu-online-ordering' ) . '</label><select id="yatoon-customer-language" name="yatoon_language" aria-label="' . esc_attr__( 'Menu language', 'yatoon-menu-online-ordering' ) . '" onchange="this.form.submit()">';
	foreach ( $languages as $locale => $label ) {
		echo '<option value="' . esc_attr( $locale ) . '"' . selected( $selected, $locale, false ) . '>' . esc_html( $label ) . '</option>';
	}
	echo '</select><noscript><button type="submit">' . esc_html__( 'Change language', 'yatoon-menu-online-ordering' ) . '</button></noscript></form>';
}

/** Apply the selected message catalogue to the ordering JavaScript without changing site-wide locale. */
function yatoon_customer_language_script_data() {
	if ( ! (bool) yatoon_setting( 'customer_language_switcher', 1 ) || ! wp_script_is( 'yatoon-menu', 'enqueued' ) ) {
		return;
	}
	$locale = yatoon_customer_effective_language();
	if ( '' === $locale ) { return; }
	$file = YATOON_MENU_PATH . 'languages/js/yatoon-menu-online-ordering-' . sanitize_file_name( $locale ) . '.json';
	$catalogue = is_readable($file)?json_decode((string)file_get_contents($file),true):array(); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Read the bundled static translation catalogue.
	if(function_exists('yatoon_translation_catalogue')){foreach(yatoon_translation_catalogue($locale)as $source=>$target){$catalogue[$source]=array($target);}if(empty($catalogue[''])){$catalogue['']=array('domain'=>'yatoon-menu-online-ordering','lang'=>$locale,'plural-forms'=>'nplurals=2; plural=(n != 1);');}}
	$catalogue=yatoon_translation_jed($locale,$catalogue);
	if ( is_array( $catalogue ) ) {
		wp_add_inline_script( 'yatoon-menu', 'wp.i18n.setLocaleData(' . wp_json_encode( $catalogue ) . ', "yatoon-menu-online-ordering");', 'before' );
	}
}
add_action( 'wp_enqueue_scripts', 'yatoon_customer_language_script_data', 100 );

/** Dynamic ordering pages must not be shared between language preferences. Purge existing caches after update. */
/** Ask page caches (DONOTCACHEPAGE convention, LiteSpeed API) to skip the current request. */
function yatoon_customer_language_no_cache( $reason ) {
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Standard constant honoured by page-cache plugins.
	}
	nocache_headers();
	do_action( 'litespeed_control_set_nocache', $reason ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache public API hook.
}
add_action(
	'init',
	function () {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only checks whether the public language parameter is present.
		if ( ! is_admin() && ( isset( $_GET['yatoon_language'] ) || isset( $_COOKIE['yatoon_customer_language'] ) ) ) {
			yatoon_customer_language_no_cache( 'Yatoon customer language' );
		}
	},
	1
);
add_action(
	'template_redirect',
	function () {
		if ( function_exists( 'yatoon_menu_page_needs_assets' ) && yatoon_menu_page_needs_assets() ) {
			yatoon_customer_language_no_cache( 'Yatoon ordering page' );
		}
	},
	0
);
add_filter('rocket_cache_reject_cookies',function($cookies){$cookies[]='yatoon_customer_language';return array_unique($cookies);});
