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

/**
 * Request-local cache generation for language lookups. Language resolution runs inside the gettext filter, i.e. once for
 * every translatable string, so the results are computed once per request and rebuilt only when a related setting changes.
 *
 * @param bool $bump Invalidate the caches.
 * @return int Current generation.
 */
function yatoon_language_cache_generation( $bump = false ) {
	static $generation = 0;
	if ( $bump ) { ++$generation; }
	return $generation;
}

/** Invalidate cached language lookups when a setting that affects them changes. */
function yatoon_language_cache_option_changed( $option ) {
	if ( is_string( $option ) && ( 'yatoon_translation_locales' === $option || 'yatoon_customer_language_order' === $option || 'yatoon_menu_customer_language_switcher' === $option || 0 === strpos( $option, 'yatoon_ui_' ) ) ) {
		yatoon_language_cache_generation( true );
	}
}
add_action( 'added_option', 'yatoon_language_cache_option_changed' );
add_action( 'updated_option', 'yatoon_language_cache_option_changed' );
add_action( 'deleted_option', 'yatoon_language_cache_option_changed' );

/** Only enabled, complete customer interface languages appear in the selector. */
function yatoon_customer_languages() {
	static $memo = null;
	$generation = yatoon_language_cache_generation();
	if ( is_array( $memo ) && $memo[0] === $generation ) { return $memo[1]; }
	$memo = array( $generation, yatoon_customer_languages_build() );
	return $memo[1];
}

/** Uncached list builder behind yatoon_customer_languages(). */
function yatoon_customer_languages_build() {
 $all=yatoon_customer_language_catalog();$out=array('en_US'=>$all['en_US'],'en_GB'=>$all['en_GB']);
 $enabled=function_exists('yatoon_translation_locales')?yatoon_translation_locales():array_intersect_key($all,array_flip(array('zh_CN','zh_TW','es_MX','es_ES','fr_FR','de_DE')));
 foreach($enabled as $locale=>$label){if(!function_exists('yatoon_translation_ui_ready')||yatoon_translation_ui_ready($locale)){$out[$locale]=$label;}} $ordered=yatoon_ordered_languages('yatoon_customer_language_order',array_keys($out)); $result=array(); foreach($ordered as $code){if(isset($out[$code]))$result[$code]=$out[$code];} return $result ?: array('en_US'=>$all['en_US']);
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
    if (function_exists('yatoon_is_kitchen_screen_request') && yatoon_is_kitchen_screen_request()) return yatoon_kitchen_language();
	static $memo = array();
	// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- Only builds a cache key; every value is cast to a string and validated against the allowlist in yatoon_customer_language().
	$text = static function ( $value ) { return is_scalar( $value ) ? (string) $value : ''; };
	$key  = yatoon_language_cache_generation() . '|' . get_locale() . '|' . $text( $_GET['yatoon_language'] ?? '' ) . '|' . $text( $_POST['yatoon_language'] ?? '' ) . '|' . $text( $_COOKIE['yatoon_customer_language'] ?? '' ) . '|' . ( wp_doing_ajax() ? $text( $_REQUEST['action'] ?? '' ) : '-' );
	// phpcs:enable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput
	if ( isset( $memo[ $key ] ) ) {
		return $memo[ $key ];
	}
	$selected = yatoon_customer_language();
	if ( '' !== $selected ) {
		return $memo[ $key ] = $selected;
	}
	$site_locale = get_locale();
	$languages = yatoon_customer_languages();
	return $memo[ $key ] = (string) key($languages);
}

/** Persist a customer's choice and load only this plugin's translations. */
function yatoon_customer_language_init() {
    if (function_exists('yatoon_is_kitchen_screen_request') && yatoon_is_kitchen_screen_request()) return;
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

/** Local flags are bundled so the selector does not depend on emoji fonts or remote assets. */
function yatoon_customer_language_flag( $locale, $lazy = false ) {
	$countries = array( 'en_US' => 'us', 'en_GB' => 'gb', 'zh_CN' => 'cn', 'zh_TW' => 'tw', 'es_MX' => 'mx', 'es_ES' => 'es', 'fr_FR' => 'fr', 'de_DE' => 'de', 'vi_VN' => 'vn', 'ko_KR' => 'kr', 'ja_JP' => 'jp', 'pt_BR' => 'br', 'tl' => 'ph', 'ar' => 'sa' );
	if ( ! isset( $countries[ $locale ] ) ) { return ''; }
	$url = YATOON_MENU_URL . 'assets/flags/' . $countries[ $locale ] . '.svg';
	return '<span class="yatoon-language-flag" aria-hidden="true"><img src="' . esc_url( $url ) . '" alt="" width="24" height="24" decoding="async" loading="' . ( $lazy ? 'lazy' : 'eager' ) . '"></span>';
}

/** Render a compact picker while preserving QR, table and location query arguments. */
function yatoon_customer_language_selector() {
	if ( ! (bool) yatoon_setting( 'customer_language_switcher', 1 ) ) {
		return;
	}
	$languages = yatoon_customer_languages();
	$selected  = yatoon_customer_language();
	if ( '' === $selected ) {
		$site_locale = get_locale();
		$selected = (string) key($languages);
	}
	$action = get_permalink();
	if ( ! $action ) {
		$action = home_url( add_query_arg( array() ) );
	}
	echo '<form class="yatoon-language-switcher" method="get" action="' . esc_url( $action ) . '" data-yatoon-flags-url="' . esc_url( YATOON_MENU_URL . 'assets/flags/' ) . '">';
	foreach ( $_GET as $key => $value ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Preserve public QR/location parameters.
		if ( 'yatoon_language' === $key || ! is_scalar( $value ) ) {
			continue;
		}
		echo '<input type="hidden" name="' . esc_attr( sanitize_key( $key ) ) . '" value="' . esc_attr( sanitize_text_field( wp_unslash( $value ) ) ) . '">';
	}
	$short_labels = array( 'en_US' => 'EN', 'en_GB' => 'EN', 'zh_CN' => '简', 'zh_TW' => '繁', 'es_MX' => 'ES', 'es_ES' => 'ES', 'fr_FR' => 'FR', 'de_DE' => 'DE', 'vi_VN' => 'VI', 'ko_KR' => 'KO', 'ja_JP' => 'JA', 'pt_BR' => 'PT', 'tl' => 'TL', 'ar' => 'AR' );
	$panel_id = wp_unique_id( 'yatoon-menu-languages-' );
	echo '<details class="yatoon-language-picker" data-current-language="' . esc_attr( $selected ) . '"><summary class="yatoon-language-trigger" aria-controls="' . esc_attr( $panel_id ) . '" aria-label="' . esc_attr( __( 'Menu language', 'yatoon-menu-online-ordering' ) . ': ' . $languages[ $selected ] ) . '" title="' . esc_attr( $languages[ $selected ] ) . '">';
	echo yatoon_customer_language_flag( $selected ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped local asset URL and static markup.
	echo '<span class="yatoon-language-code">' . esc_html( $short_labels[ $selected ] ?? $selected ) . '</span><svg class="yatoon-language-chevron" width="12" height="12" viewBox="0 0 12 12" fill="none" aria-hidden="true" focusable="false"><path d="m3 4.5 3 3 3-3" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg></summary>';
	echo '<div class="yatoon-language-panel" id="' . esc_attr( $panel_id ) . '" role="group" aria-label="' . esc_attr__( 'Menu language', 'yatoon-menu-online-ordering' ) . '">';
	foreach ( $languages as $locale => $label ) {
		echo '<button type="submit" class="yatoon-language-choice" name="yatoon_language" value="' . esc_attr( $locale ) . '" lang="' . esc_attr( str_replace( '_', '-', $locale ) ) . '"' . ( $selected === $locale ? ' aria-current="true"' : '' ) . '>';
		echo yatoon_customer_language_flag( $locale, true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped local asset URL and static markup.
		echo '<span class="yatoon-language-name">' . esc_html( $label ) . '</span><span class="yatoon-language-check" aria-hidden="true">' . ( $selected === $locale ? '&#10003;' : '' ) . '</span></button>';
	}
	echo '</div></details></form>';
}

/** Apply the selected message catalogue to the ordering JavaScript without changing site-wide locale. */
function yatoon_customer_language_script_data() {
    if (wp_script_is('yatoon-menu', 'enqueued')) {
        // The shared translation loader resolves the customer locale for every handle.
        wp_set_script_translations('yatoon-menu', 'yatoon-menu-online-ordering', YATOON_MENU_PATH . 'languages');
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
