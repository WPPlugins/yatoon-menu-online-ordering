<?php
defined('ABSPATH') || exit;

add_shortcode('yatoon_menu', 'yatoon_menu_shortcode');
add_shortcode('yatoon_kitchen', 'yatoon_kitchen_shortcode');
add_shortcode('yatoon_order_status', 'yatoon_order_status_shortcode');
add_shortcode('yatoon_reservations', 'yatoon_reservations_shortcode');
add_action('wp_enqueue_scripts', 'yatoon_menu_maybe_frontend_assets');

/**
 * Whether the current request renders one of the plugin shortcodes. Shortcodes also load
 * their own assets when rendered (page builders, widgets, templates), so this only decides
 * whether the CSS/JS can be printed early in the head instead of late in the footer.
 */
/** Whether a synced pattern (reusable block) used in the content holds a Yatoon component. */
function yatoon_content_has_synced_component($content, $depth = 0) {
    if ($depth > 2 || false === strpos((string) $content, 'wp:block')) {
        return false;
    }
    if (!preg_match_all('#<!--\s+wp:block\s+\{[^}]*"ref":(\d+)#', (string) $content, $matches)) {
        return false;
    }
    foreach (array_unique($matches[1]) as $ref) {
        $block = get_post((int) $ref);
        if (!$block || 'wp_block' !== $block->post_type) {
            continue;
        }
        $text = (string) $block->post_content;
        if (preg_match('#<!--\s+wp:yatoon/(menu|order-status|reservations|kitchen)[\s/]|\[yatoon_(menu|order_status|kitchen|reservations|ordering_)#', $text) || yatoon_content_has_synced_component($text, $depth + 1)) {
            return true;
        }
    }
    return false;
}

function yatoon_menu_page_needs_assets() {
    static $cache = array();
    $object_id = (int) get_queried_object_id();
    if (isset($cache[$object_id])) {
        return $cache[$object_id];
    }
    $needs = false;
    if (is_singular()) {
        $post = get_queried_object();
        if ($post instanceof WP_Post) {
            $content = (string) $post->post_content;
            foreach (['yatoon_menu', 'yatoon_order_status', 'yatoon_kitchen', 'yatoon_reservations'] as $tag) {
                if (has_shortcode($content, $tag)) {
                    $needs = true;
                    break;
                }
            }
            // Blocks (yatoon/menu ...) and builder modules saved in the content (Divi: [yatoon_ordering_menu]).
            if (!$needs && preg_match('#<!--\s+wp:yatoon/(menu|order-status|reservations|kitchen)[\s/]|\[yatoon_ordering_(menu|order_status|reservations|kitchen)#', $content)) {
                $needs = true;
            }
            if (!$needs && yatoon_content_has_synced_component($content)) {
                $needs = true;
            }
            if (!$needs) {
                // Page builders keep their layout in post meta: shortcodes in text modules, or
                // Yatoon builder widgets named yatoon-ordering-* (Elementor, Beaver Builder, Bricks);
                // Brizy pages are stored base64-encoded and publish the shortcode itself.
                // Without a key, get_post_meta() returns the stored (still serialized) strings.
                foreach (get_post_meta($post->ID) as $meta_key => $values) {
                    foreach ((array) $values as $value) {
                        $value = yatoon_meta_text((string) $meta_key, $value);
                        if ('' !== $value && (strpos($value, '[yatoon_') !== false || preg_match('#yatoon-ordering-(menu|order-status|reservations|kitchen)"#', $value))) {
                            $needs = true;
                            break 2;
                        }
                    }
                }
            }
        }
    }
    $cache[$object_id] = (bool) apply_filters('yatoon_menu_load_assets', $needs);
    return $cache[$object_id];
}

function yatoon_menu_maybe_frontend_assets() {
    if (yatoon_menu_page_needs_assets()) {
        yatoon_menu_frontend_assets();
    }
}

function yatoon_menu_template_key() {
    $template = sanitize_key((string) yatoon_setting('industry_template', 'custom'));
    return in_array($template, ['custom', 'apple', 'sushi', 'chinese', 'cafe'], true) ? $template : 'custom';
}

function yatoon_menu_template_css($template) {
    return '';
}

function yatoon_frontend_money($amount) {
    $symbol = (string)yatoon_setting('currency_symbol','$');
    $value = number_format_i18n((float)$amount,yatoon_currency_decimals());
    return yatoon_setting('currency_position','left') === 'right' ? $value.$symbol : $symbol.$value;
}

/** Built-in English labels, listed as literals so each one can be translated. */
function yatoon_frontend_text_defaults() {
    return array(
        'View Order'                         => __( 'View Order', 'yatoon-menu-online-ordering' ),
        'Proceed to Checkout'                => __( 'Proceed to Checkout', 'yatoon-menu-online-ordering' ),
        'Place Order'                        => __( 'Place Order', 'yatoon-menu-online-ordering' ),
        'Featured Items'                     => __( 'Featured Items', 'yatoon-menu-online-ordering' ),
        'Search menu...'                     => __( 'Search menu...', 'yatoon-menu-online-ordering' ),
        'Order for Pickup'                   => __( 'Order for Pickup', 'yatoon-menu-online-ordering' ),
        'Order now'                          => __( 'Order now', 'yatoon-menu-online-ordering' ),
        'Checkout'                           => __( 'Checkout', 'yatoon-menu-online-ordering' ),
        'Add {qty} to order - ${total}'      => __( 'Add {qty} to order - ${total}', 'yatoon-menu-online-ordering' ),
    );
}

function yatoon_frontend_text_setting($key, $default) {
    $value = trim((string) yatoon_setting($key, $default));
    if ($value === '' || $value === $default) {
        $labels = yatoon_frontend_text_defaults();
        return $labels[ $default ] ?? $default;
    }
    return $value;
}

/**
 * Pick a readable foreground for a merchant-selected background colour.
 * This keeps branded tabs, status chips, and hero content legible even when
 * a restaurant chooses a very light theme colour.
 */
function yatoon_frontend_contrast_color($hex) {
    $hex = ltrim((string) sanitize_hex_color($hex), '#');
    if (strlen($hex) === 3) {
        $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
    }
    if (strlen($hex) !== 6) {
        return '#ffffff';
    }

    $red   = hexdec(substr($hex, 0, 2));
    $green = hexdec(substr($hex, 2, 2));
    $blue  = hexdec(substr($hex, 4, 2));
    $linearize = static function ($channel) {
        $value = $channel / 255;
        return $value <= 0.03928 ? $value / 12.92 : pow(($value + 0.055) / 1.055, 2.4);
    };
    $luminance      = (0.2126 * $linearize($red)) + (0.7152 * $linearize($green)) + (0.0722 * $linearize($blue));
    $white_contrast = 1.05 / ($luminance + 0.05);
    $dark_contrast  = ($luminance + 0.05) / 0.05;

    return $white_contrast >= $dark_contrast ? '#ffffff' : '#111827';
}

function yatoon_menu_frontend_assets() {
    static $options_primed = false;
    if (!$options_primed && function_exists('wp_prime_option_caches')) {
        $options_primed = true;
        wp_prime_option_caches(array(
            'yatoon_menu_ai_display_mode', 'yatoon_menu_ai_frontend_bg_color', 'yatoon_menu_ai_frontend_font_size', 'yatoon_menu_ai_frontend_text_color',
            'yatoon_menu_ai_frontend_title', 'yatoon_menu_ai_helper_enabled', 'yatoon_menu_ai_privacy_note', 'yatoon_menu_allow_scheduled_orders',
            'yatoon_menu_apple_login_client_id', 'yatoon_menu_bilingual_display', 'yatoon_menu_bilingual_primary', 'yatoon_menu_bilingual_secondary',
            'yatoon_menu_btn_bg', 'yatoon_menu_btn_color', 'yatoon_menu_btn_radius',
            'yatoon_menu_busy_delay_minutes', 'yatoon_menu_busy_window', 'yatoon_menu_category_order', 'yatoon_menu_closed_dates',
            'yatoon_menu_compact_menu', 'yatoon_menu_currency_code', 'yatoon_menu_currency_position', 'yatoon_menu_currency_symbol',
            'yatoon_menu_customer_accounts_enabled', 'yatoon_menu_customer_language_switcher', 'yatoon_menu_delivery_fee', 'yatoon_menu_email_policy',
            'yatoon_menu_facebook_login_app_id', 'yatoon_menu_google_login_client_id', 'yatoon_menu_heading_color', 'yatoon_menu_heading_line',
            'yatoon_menu_hero_bg', 'yatoon_menu_hero_enabled', 'yatoon_menu_hero_subtitle', 'yatoon_menu_hero_tag',
            'yatoon_menu_hero_title', 'yatoon_menu_hidden_categories', 'yatoon_menu_industry_template', 'yatoon_menu_menu_layout',
            'yatoon_menu_nav_bg', 'yatoon_menu_ordering_enabled', 'yatoon_menu_ordering_end_time', 'yatoon_menu_ordering_pause_message',
            'yatoon_menu_ordering_start_time', 'yatoon_menu_phone_policy', 'yatoon_menu_postal_required', 'yatoon_menu_prep_extra_same_minutes',
            'yatoon_menu_prep_extra_unique_minutes', 'yatoon_menu_prep_model', 'yatoon_menu_prep_time_minutes', 'yatoon_menu_price_color',
            'yatoon_menu_require_login_checkout', 'yatoon_menu_reservation_max_party', 'yatoon_menu_reservation_slots', 'yatoon_menu_restaurant_logo_id',
            'yatoon_menu_restaurant_name', 'yatoon_menu_schedule_interval_minutes', 'yatoon_menu_schedule_max_days', 'yatoon_menu_service_fee',
            'yatoon_menu_show_account_floating_button', 'yatoon_menu_show_dietary_filter', 'yatoon_menu_show_hours', 'yatoon_menu_sms_enabled', 'yatoon_menu_special_instructions_enabled',
            'yatoon_menu_tab_active_bg', 'yatoon_menu_tab_color', 'yatoon_menu_tab_fontsize', 'yatoon_menu_tax_rate',
            'yatoon_menu_temporary_soldout', 'yatoon_menu_tip_option_1', 'yatoon_menu_tip_option_2', 'yatoon_menu_tip_option_3',
            'yatoon_menu_visual_theme', 'yatoon_menu_weekly_hours', 'yatoon_menu_weekly_hours_enabled',
        ));
    }
    wp_enqueue_style('yatoon-experience', YATOON_MENU_URL . 'assets/css/experience.css', ['yatoon-menu'], filemtime(YATOON_MENU_PATH . 'assets/css/experience.css'));
    wp_enqueue_style('yatoon-restaurant-header', YATOON_MENU_URL . 'assets/css/restaurant-header.css', ['yatoon-experience'], filemtime(YATOON_MENU_PATH . 'assets/css/restaurant-header.css'));
    if ((int) yatoon_setting('customer_accounts_enabled', 1) === 1 || (int) yatoon_setting('require_login_checkout', 0) === 1) {
        wp_enqueue_style('yatoon-auth-theme', YATOON_MENU_URL . 'assets/css/auth-theme.css', ['yatoon-menu', 'yatoon-experience'], filemtime(YATOON_MENU_PATH . 'assets/css/auth-theme.css'));
    }
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    // The component may sit in a widget, template part or theme-builder template that the early page check cannot see:
    // still ask page caches not to store carts and order forms.
    if (!defined('DONOTCACHEPAGE')) {
        define('DONOTCACHEPAGE', true); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Standard constant honoured by page-cache plugins.
    }
    if (!headers_sent()) {
        nocache_headers();
    }
    do_action('litespeed_control_set_nocache', 'Yatoon ordering page'); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache public API hook.
    $menu_css_file = YATOON_MENU_PATH . (defined('SCRIPT_DEBUG') && SCRIPT_DEBUG ? 'assets/css/menu.css' : 'assets/css/menu.min.css');
    $menu_js_rel   = ( ! ( defined('SCRIPT_DEBUG') && SCRIPT_DEBUG ) && file_exists(YATOON_MENU_PATH . 'assets/js/menu.min.js') ) ? 'assets/js/menu.min.js' : 'assets/js/menu.js';
    $menu_js_file  = YATOON_MENU_PATH . $menu_js_rel;
    $menu_css_ver  = file_exists($menu_css_file) ? YATOON_MENU_VERSION . '.' . filemtime($menu_css_file) : YATOON_MENU_VERSION;
    $menu_js_ver   = file_exists($menu_js_file) ? YATOON_MENU_VERSION . '.' . filemtime($menu_js_file) : YATOON_MENU_VERSION;
    wp_enqueue_style('yatoon-menu', YATOON_MENU_URL . (defined('SCRIPT_DEBUG') && SCRIPT_DEBUG ? 'assets/css/menu.css' : 'assets/css/menu.min.css'), [], $menu_css_ver);

    $stripe_publishable_key = yatoon_primary_card_provider() === 'stripe' && function_exists('yatoon_get_stripe_publishable_key') ? yatoon_get_stripe_publishable_key() : '';
    $script_dependencies = ['jquery','wp-i18n'];
    $google_login_client_id = trim((string) yatoon_setting('google_login_client_id', ''));
    $facebook_login_app_id  = trim((string) yatoon_setting('facebook_login_app_id', ''));
    $apple_login_client_id  = trim((string) yatoon_setting('apple_login_client_id', ''));
    $accounts_enabled       = (int) yatoon_setting('customer_accounts_enabled', 1) === 1 || (int) yatoon_setting('require_login_checkout', 0) === 1;
    // Social SDKs load asynchronously when the customer opens the account panel.

    wp_enqueue_script('yatoon-menu', YATOON_MENU_URL . $menu_js_rel, $script_dependencies, $menu_js_ver, true);
    wp_enqueue_script('yatoon-sticky-offset', YATOON_MENU_URL . 'assets/js/sticky-offset.js', [], filemtime(YATOON_MENU_PATH . 'assets/js/sticky-offset.js'), true);
    if (function_exists('yatoon_passkey_enqueue')) { yatoon_passkey_enqueue(); }

    if ( ! yatoon_customer_effective_language() ) {
        wp_set_script_translations('yatoon-menu','yatoon-menu-online-ordering',YATOON_MENU_PATH.'languages');
    }
    $fulfillment = [];
    foreach (yatoon_enabled_fulfillment_types() as $type) {
        $fulfillment[$type] = yatoon_fulfillment_label($type);
    }

    $table_label = isset($_GET['yatoon_table']) ? sanitize_text_field(wp_unslash($_GET['yatoon_table'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public QR table label only pre-fills the checkout form.
    $table_label = isset($fulfillment['dinein']) ? yatoon_resolve_table_label($table_label) : '';
    if (is_wp_error($table_label)) { $table_label = ''; }

    $closed_message = yatoon_closed_message_for_today();

    wp_localize_script('yatoon-menu', 'yatoonMenu', [
        'restaurant_name'   => (string) yatoon_setting('restaurant_name', get_bloginfo('name')),
        'share_url'         => esc_url_raw( get_permalink( get_queried_object_id() ) ?: home_url( '/' ) ),
        'locale'=>str_replace('_','-',yatoon_customer_effective_language()?:get_locale()),
        'header_flags_url' => YATOON_MENU_URL . 'assets/flags/',
        'customer_language'=>yatoon_customer_effective_language(),
        'compact_menu'=>(bool)yatoon_setting('compact_menu',1),
        'contact'=>['phone_policy'=>yatoon_setting('phone_policy','required'),'email_policy'=>yatoon_setting('email_policy','optional'),'phone_country'=>yatoon_default_phone_country(),'phone_countries'=>yatoon_phone_countries(),'postal_required'=>(bool)yatoon_setting('postal_required',1)],
        'ajaxurl'           => admin_url('admin-ajax.php'),
        'nonce'             => wp_create_nonce('yatoon_order_nonce'),
        'nonceTs'           => time(),
        'bot'               => function_exists('yatoon_bot_public_config') ? yatoon_bot_public_config() : ['provider' => '', 'siteKey' => ''],
        'orderStatusNonce'  => wp_create_nonce('yatoon_order_status_nonce'),
        'ordering_enabled'  => (int) ( $fulfillment && yatoon_setting('ordering_enabled', 0) ),
        'ordering_paused'   => (int) yatoon_service_paused(),
        'pause_message'     => $closed_message !== '' ? $closed_message : yatoon_setting('ordering_pause_message', __( 'Online ordering is temporarily paused. Please try again later.', 'yatoon-menu-online-ordering' )),
        'otp_enabled'       => (int) yatoon_setting('sms_enabled', 0),
        'tax_rate'          => (float) yatoon_setting('tax_rate', 0),
        'service_fee'       => (float) yatoon_setting('service_fee', 0),
        'delivery_fee'      => (float) yatoon_setting('delivery_fee', 0),
        'payment_sdks'      => ['stripe' => $stripe_publishable_key ? 'https://js.stripe.com/v3/' : ''],
        'stripe_pub_key'    => $stripe_publishable_key,
        'stripe_wallets'    => 0,
        'currency'          => [
            'symbol'   => yatoon_setting('currency_symbol', '$'),
            'position' => yatoon_setting('currency_position', 'left'),
            'decimals' => yatoon_currency_decimals(),
            'code'     => strtoupper((string) yatoon_setting('currency_code', 'USD')),
        ],
        'prep_time_minutes' => (int) yatoon_setting('prep_time_minutes', 20),
        'busy_delay_minutes' => yatoon_kitchen_busy_minutes(),
        'prep_extra_unique_minutes' => get_option('yatoon_menu_prep_model','parallel') === 'per_item' ? (int) yatoon_setting('prep_extra_unique_minutes', 0) : 0,
        'prep_extra_same_minutes' => get_option('yatoon_menu_prep_model','parallel') === 'per_item' ? (int) yatoon_setting('prep_extra_same_minutes', 0) : 0,
        'allow_scheduled'   => (int) yatoon_setting('allow_scheduled_orders', 0),
        'schedule_interval' => (int) yatoon_setting('schedule_interval_minutes', 15),
        'schedule_max_days' => (int) yatoon_setting('schedule_max_days', 7),
        'ordering_start_time' => yatoon_setting('ordering_start_time', ''),
        'ordering_end_time' => yatoon_setting('ordering_end_time', ''),
        'special_instructions' => (int) yatoon_setting('special_instructions_enabled', 1),
        'fulfillment'       => $fulfillment,
        'table_label'       => $table_label,
        'table_required'    => !empty(yatoon_get_table_labels()),
        'location_key'      => yatoon_current_location_key(),
        'account_enabled'   => $accounts_enabled ? 1 : 0,
        'require_login_checkout' => (int) yatoon_setting('require_login_checkout', 0),
        'google_client_id'  => $google_login_client_id,
        'facebook_app_id'   => $facebook_login_app_id,
        'apple_client_id'   => $apple_login_client_id,
        'apple_redirect_uri'=> home_url('/'),
        'ai'                => [
            'helperEnabled' => get_option('yatoon_menu_ai_helper_enabled', '1') === '1',
            'available'     => null,
            'pending'       => true,
            'status'        => '',
        ],
        'tip_options'       => [
            (float) yatoon_setting('tip_option_1', 15),
            (float) yatoon_setting('tip_option_2', 18),
            (float) yatoon_setting('tip_option_3', 20),
        ],
        'texts'             => [
            'add'         => yatoon_frontend_text_setting('text_add_btn', 'Add {qty} to order - ${total}'),
            'view'        => yatoon_frontend_text_setting('text_view_order', 'View Order'),
            'checkout'    => yatoon_frontend_text_setting('text_checkout_btn', 'Proceed to Checkout'),
            'place'       => yatoon_frontend_text_setting('text_place_order', 'Place Order'),
            'featured'    => yatoon_frontend_text_setting('text_featured_title', 'Featured Items'),
            'search'      => yatoon_frontend_text_setting('text_search_placeholder', 'Search menu...'),
        ],
        'auth'              => yatoon_auth_payload(),
        'account'           => yatoon_account_config(),
    ]);

    $template       = yatoon_menu_template_key();
    $active_tab_bg  = sanitize_hex_color(yatoon_setting('tab_active_bg', '#111111')) ?: '#111111';
    $active_tab_fg  = yatoon_frontend_contrast_color($active_tab_bg);
    $css = "
    #yatoon-cat-panel, #yatoon-auth-overlay { --yatoon-accent: " . $active_tab_bg . "; --yatoon-accent-contrast: " . $active_tab_fg . "; }
    #yatoon-wrap {
        --yatoon-accent: " . $active_tab_bg . ";
        --yatoon-accent-contrast: " . $active_tab_fg . ";
    }
    #yatoon-app#yatoon-app #yatoon-wrap .yatoon-cat-nav { background: " . sanitize_hex_color(yatoon_setting('nav_bg', '#ffffff')) . "; }
    #yatoon-app#yatoon-app #yatoon-wrap .yatoon-cat-tab { font-size: " . (int) yatoon_setting('tab_fontsize', 14) . "px; color: " . sanitize_hex_color(yatoon_setting('tab_color', '#666666')) . "; }
    #yatoon-app#yatoon-app #yatoon-wrap .yatoon-cat-tab.active { color: " . $active_tab_fg . "; background: " . $active_tab_bg . "; border-color: " . $active_tab_bg . "; border-bottom-color: " . $active_tab_bg . "; }
    #yatoon-app#yatoon-app #yatoon-wrap .yatoon-section-title { color: " . sanitize_hex_color(yatoon_setting('heading_color', '#111111')) . "; border-bottom-color: " . sanitize_hex_color(yatoon_setting('heading_line', '#ebebeb')) . "; }
    #yatoon-app#yatoon-app #yatoon-wrap .yatoon-item-price { color: " . sanitize_hex_color(yatoon_setting('price_color', '#111111')) . "; }
    #yatoon-app#yatoon-app .yatoon-modal-add-btn, #yatoon-app#yatoon-app .yatoon-checkout-btn, #yatoon-app#yatoon-app .yatoon-fab-checkout { background: " . sanitize_hex_color(yatoon_setting('btn_bg', '#111111')) . "; color: " . sanitize_hex_color(yatoon_setting('btn_color', '#ffffff')) . "; border-radius: " . (int) yatoon_setting('btn_radius', 999) . "px; }
    ";

    // The refresh layer consumes this inherited grid value instead of replacing the saved setting.
    $css .= '#yatoon-app#yatoon-app #yatoon-wrap#yatoon-wrap { --yatoon-desktop-grid: ' . yatoon_menu_desktop_grid(yatoon_setting('menu_layout','single')) . '; }';
    // Menu layout override
    $menu_layout = yatoon_setting('menu_layout', 'single');
    if ($menu_layout === 'single') {
        $css .= "
    #yatoon-app#yatoon-app #yatoon-wrap .yatoon-items-list { display: flex; flex-direction: column; grid-template-columns: unset; }
        ";
    } elseif ($menu_layout === 'auto2') {
        $css .= "
    #yatoon-app#yatoon-app #yatoon-wrap .yatoon-items-list { display: grid; grid-template-columns: repeat(2, 1fr); gap: 12px; }
    @media (max-width: 640px) { #yatoon-app#yatoon-app #yatoon-wrap .yatoon-items-list { grid-template-columns: 1fr; } }
        ";
    }
    // auto3 = default plugin behaviour, no override needed
    $css .= yatoon_menu_template_css($template);
    $css .= "
    #yatoon-app#yatoon-app #yatoon-wrap#yatoon-wrap .yatoon-cat-tab.active,
    #yatoon-app#yatoon-app #yatoon-wrap#yatoon-wrap .yatoon-cat-tab.active:hover,
    #yatoon-app#yatoon-app #yatoon-wrap#yatoon-wrap .yatoon-mobile-cat-pill.active,
    #yatoon-app#yatoon-app #yatoon-wrap#yatoon-wrap .yatoon-mobile-cat-pill.active:hover {
        color: " . $active_tab_fg . ";
        background: " . $active_tab_bg . ";
        border-color: " . $active_tab_bg . ";
    }
    ";
    wp_add_inline_style('yatoon-menu', $css);
    yatoon_menu_visual_theme_assets();
    do_action('yatoon_menu_assets_enqueued');
}

function yatoon_menu_shortcode($atts = array()) {
    yatoon_menu_frontend_assets();
    if (isset($_GET['order']) && sanitize_text_field(wp_unslash($_GET['order'])) !== '') { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public order tracker reads signed tracking parameters.
        return yatoon_order_status_shortcode();
    }

    $items        = yatoon_menu_localize_items(yatoon_get_display_menu_items());
    // Widget option: show only some categories (matched on the saved or the translated name).
    $category_notice = '';
    $widget = function_exists('yatoon_component_normalize_atts') ? yatoon_component_normalize_atts('menu', $atts) : array('categories' => '');
    if ('' !== $widget['categories']) {
        $chosen = yatoon_component_filter_categories($items, $widget['categories']);
        if ($chosen) {
            $items = $chosen;
        } elseif (current_user_can('edit_posts')) {
            // A misspelt name should not empty the live menu; tell the editor instead.
            $category_notice = '<p class="yatoon-component-notice" style="margin:0 0 12px;padding:10px 12px;border:1px solid #f59e0b;border-radius:8px;background:#fffbeb;color:#78350f;font-size:14px">' . esc_html(sprintf(/* translators: %s: category names typed in the widget */ __('No category matches "%s", so the whole menu is shown. Only you see this note.', 'yatoon-menu-online-ordering'), $widget['categories'])) . '</p>';
        }
    }
    $featured     = array_slice(array_values(array_filter($items, static function ($item) {
        return !empty($item->featured);
    })), 0, 10);
    $ordering     = (bool) ( yatoon_enabled_fulfillment_types() && yatoon_setting('ordering_enabled', 0) );
    $closed_msg   = yatoon_closed_message_for_today();
    $paused       = yatoon_service_paused() || !yatoon_service_accepting_at(yatoon_service_now());
    $compact_menu = (bool) yatoon_setting('compact_menu', 1);
    // Keep the configured ordering schedule visible in the clean header on every layout.
    $order_hours_label = $ordering ? yatoon_service_hours_label() : '';
    $accounts     = (bool) yatoon_setting('customer_accounts_enabled', 1) || (int) yatoon_setting('require_login_checkout', 0) === 1;
    $restaurant   = yatoon_setting('restaurant_name', __( 'Your Restaurant', 'yatoon-menu-online-ordering' ));
    // Use the same saved image in initial HTML and live availability responses.
    $restaurant_logo_url = yatoon_menu_restaurant_logo_url();
    $banner_text  = yatoon_frontend_text_setting('text_banner', 'Order for Pickup');
    $search_ph    = yatoon_frontend_text_setting('text_search_placeholder', 'Search menu...');
    $sms_enabled  = (bool) yatoon_setting('sms_enabled', 0);
    $hero_enabled = (bool) yatoon_setting('hero_enabled', 0);
    $hero_tag     = yatoon_setting('hero_tag', '');
    $hero_title   = yatoon_setting('hero_title', '');
    if ($hero_title === 'Order direct from us') { $hero_title = __('Order direct from us', 'yatoon-menu-online-ordering'); }
    $hero_sub     = yatoon_setting('hero_subtitle', '');
    $hero_btn     = yatoon_frontend_text_setting('hero_btn_label', 'Order now');
    $hero_bg      = sanitize_hex_color(yatoon_setting('hero_bg', '#111111')) ?: '#111111';
    $locations    = yatoon_parse_locations();
    $active_loc   = yatoon_get_location();

    $grouped = [];
    $category_sources = [];
    $category_secondary = [];
    foreach ($items as $item) {
        $label = $item->category ?: __( 'Menu', 'yatoon-menu-online-ordering' );
        $grouped[$label][] = $item;
        $category_sources[$label] = $item->source_category ?? $label;
        if (!empty($item->bilingual_category)) { $category_secondary[$label] = $item->bilingual_category; }
    }

    $category_ranks = array_flip((array)get_option('yatoon_menu_category_order', []));
    uksort($grouped, static function($a,$b) use($category_ranks,$category_sources) { $rank_a=$category_ranks[$category_sources[$a] ?? $a] ?? PHP_INT_MAX; $rank_b=$category_ranks[$category_sources[$b] ?? $b] ?? PHP_INT_MAX; return $rank_a <=> $rank_b; });
    ob_start();
    echo $category_notice; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped text above.
    ?>
    <div id="yatoon-app" class="yatoon-app">
    <?php $template = yatoon_menu_template_key(); ?>
    <div class="yatoon-wrap <?php echo $ordering ? 'yatoon-ordering-enabled' : 'yatoon-menu-only'; ?> yatoon-template-<?php echo esc_attr($template); ?> yatoon-template-<?php echo esc_attr($template); ?>-ui" id="yatoon-wrap" data-yatoon-theme="<?php echo esc_attr(yatoon_menu_visual_theme_key()); ?>">
      <div class="yatoon-app-topbar" data-yatoon-header="clean">
        <div class="yatoon-header-main yatoon-app-brand">
          <span class="yatoon-app-mark<?php echo $restaurant_logo_url ? ' has-custom-logo' : ''; ?>"<?php echo $restaurant_logo_url ? '' : ' aria-hidden="true"'; ?>>
            <?php if ($restaurant_logo_url) : ?><img src="<?php echo esc_url($restaurant_logo_url); ?>" alt="<?php echo esc_attr($restaurant . ' logo'); ?>" loading="eager" decoding="async"><?php else : ?>
            <svg viewBox="0 0 24 24" focusable="false"><path d="M4 16h16"></path><path d="M6 16a6 6 0 0 1 12 0"></path><path d="M12 8V6"></path><path d="M4 19h16"></path></svg>
            <?php endif; ?>
          </span>
          <div class="yatoon-app-title"><strong><?php echo esc_html($restaurant); ?></strong></div>
          <div class="yatoon-app-actions">
            <?php yatoon_customer_language_selector(); ?>
            <?php if ($accounts && !(bool)yatoon_setting('show_account_floating_button',0)) : ?><button type="button" class="yatoon-header-account" id="yatoon-account-btn" aria-label="<?php echo esc_attr__( 'Your account', 'yatoon-menu-online-ordering' ); ?>" title="<?php echo esc_attr__( 'Your account', 'yatoon-menu-online-ordering' ); ?>"><svg viewBox="0 0 24 24" fill="none" aria-hidden="true" focusable="false"><circle cx="12" cy="7.5" r="3.25" stroke="currentColor" stroke-width="1.8"/><path d="M4.5 20a7.5 7.5 0 0 1 15 0h-15Z" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg></button><?php endif; ?>
          </div>
        </div>
        <?php if ($ordering) : ?>
        <div class="yatoon-header-service">
          <?php if ($ordering) : ?>
          <div class="yatoon-app-chip <?php echo $paused ? 'is-paused' : 'is-open'; ?>">
            <span class="yatoon-status-dot" aria-hidden="true"></span>
            <span class="yatoon-app-chip-label"><?php echo $paused ? esc_html(yatoon_service_paused() ? __( 'Paused', 'yatoon-menu-online-ordering' ) : __( 'Closed', 'yatoon-menu-online-ordering' )) : esc_html__( 'Open', 'yatoon-menu-online-ordering' ); ?></span>
            <strong id="yatoon-asap-estimate" hidden></strong>
          </div>
          <?php endif; ?>
          <div class="yatoon-service-info">
            <?php if ($ordering) : ?><span class="yatoon-ordering-status yatoon-header-pickup" role="status" aria-live="polite" aria-atomic="true" hidden><span></span></span><?php endif; ?>
            <?php if ($order_hours_label !== '') : ?><details class="yatoon-hours-details" open><summary><span class="yatoon-hours-label"><?php echo esc_html($order_hours_label); ?></span></summary><span class="yatoon-mobile-hours yatoon-order-hours-text"><?php echo esc_html($order_hours_label); ?></span></details><?php endif; ?>
          </div>
        </div>
        <?php endif; ?>
      </div>
      <?php if ($hero_enabled && $hero_title) : ?>
      <div class="yatoon-hero-banner" style="--yatoon-hero-bg:<?php echo esc_attr($hero_bg); ?>;--yatoon-hero-fg:<?php echo esc_attr(yatoon_frontend_contrast_color($hero_bg)); ?>">
        <?php if ($hero_tag) : ?><div class="yatoon-hero-tag"><?php echo esc_html($hero_tag); ?></div><?php endif; ?>
        <div class="yatoon-hero-title"><?php echo esc_html($hero_title); ?></div>
        <?php if ($hero_sub) : ?><div class="yatoon-hero-sub"><?php echo esc_html($hero_sub); ?></div><?php endif; ?>
        <?php if ($hero_btn && $ordering) : ?>
        <button class="yatoon-hero-btn" type="button" onclick="document.querySelector('#yatoon-wrap .yatoon-cat-nav')?.scrollIntoView({behavior:'smooth'})">
          <?php echo esc_html($hero_btn); ?> &rsaquo;
        </button>
        <?php endif; ?>
      </div>
      <?php endif; ?>

      <?php if ($ordering && $banner_text) : ?>
      <div class="yatoon-menu-header">
        <?php if ($ordering && $banner_text) : ?>
        <div class="yatoon-pickup-banner">
          <span class="yatoon-banner-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" focusable="false"><path d="M6.5 8.5h11l-1 11h-9l-1-11Z"></path><path d="M9 8.5v-2a3 3 0 0 1 6 0v2"></path></svg>
          </span>
          <span class="yatoon-banner-text"><?php echo esc_html($banner_text); ?></span>
        </div>
        <?php endif; ?>
        <?php if ($ordering) : ?>
        <?php if (!$paused) : ?>
        <div class="yatoon-trust-row" aria-label="<?php echo esc_attr__( 'Ordering benefits', 'yatoon-menu-online-ordering' ); ?>">
          <span><?php esc_html_e( 'Direct restaurant ordering', 'yatoon-menu-online-ordering' ); ?></span>
          <span><?php echo (function_exists('yatoon_get_stripe_publishable_key') && yatoon_get_stripe_publishable_key()) || (function_exists('yatoon_square_enabled') && yatoon_square_enabled()) || (function_exists('yatoon_paypal_enabled') && yatoon_paypal_enabled()) ? esc_html__( 'Secure online payments', 'yatoon-menu-online-ordering' ) : esc_html__( 'Pay at the restaurant', 'yatoon-menu-online-ordering' ); ?></span>
          <span><?php esc_html_e( 'Order updates available', 'yatoon-menu-online-ordering' ); ?></span>
        </div>
        <?php endif; ?>
        <?php endif; ?>
      </div>
      <?php endif; ?>

      <div class="yatoon-search-wrap">
        <?php if (count($locations) > 1) : ?>
        <div class="yatoon-location-switcher">
          <?php foreach ($locations as $loc) : ?>
            <a class="<?php echo $loc['key'] === $active_loc['key'] ? 'active' : ''; ?>" href="<?php echo esc_url(add_query_arg('yatoon_location', $loc['key'])); ?>"><?php echo esc_html($loc['name']); ?></a>
          <?php endforeach; ?>
        </div>
        <?php elseif (($ordering && !empty($active_loc['hours'])) || !empty($active_loc['address'])) : ?>
        <div class="yatoon-location-note"><?php echo esc_html(trim((($active_loc['name'] ?? '') === 'Main Location' ? ($active_loc['address'] ?? '') : ($active_loc['name'] ?? '')) . ' ' . ($ordering && !empty($active_loc['hours']) ? (($active_loc['address'] ?? '') !== '' ? '- ' : '') . $active_loc['hours'] : ''))); ?></div>
        <?php endif; ?>
        <form class="yatoon-search-box" role="search" autocomplete="off" data-form-type="other">
          <span class="yatoon-search-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" focusable="false"><circle cx="11" cy="11" r="6"></circle><path d="m16 16 4 4"></path></svg>
          </span>
          <input type="search" id="yatoon-search" aria-label="<?php echo esc_attr__( 'Search menu', 'yatoon-menu-online-ordering' ); ?>" name="yatoon_menu_filter_<?php echo esc_attr(wp_rand(1000, 9999)); ?>" class="yatoon-search-input" placeholder="<?php echo esc_attr($search_ph); ?>" autocomplete="off" autocorrect="off" autocapitalize="none" spellcheck="false" inputmode="search" data-lpignore="true" data-form-type="other" data-1p-ignore="true" readonly>
          <button class="yatoon-search-clear" id="yatoon-search-clear" style="display:none" type="button" aria-label="<?php echo esc_attr__( 'Clear search', 'yatoon-menu-online-ordering' ); ?>">&times;</button>
        </form>
      </div>

      <?php if (get_option('yatoon_menu_ai_helper_enabled', '1') === '1' && function_exists('wp_ai_client_prompt')) : ?>
        <?php
        $yatoon_menu_ai_available = true; // Resolved asynchronously after the menu is interactive.
        $yatoon_menu_ai_status    = '';
        $yatoon_menu_ai_display_mode = get_option('yatoon_menu_ai_display_mode', 'collapsed');
        $yatoon_menu_ai_frontend_title = trim((string) get_option('yatoon_menu_ai_frontend_title', __('AI Food Assistant', 'yatoon-menu-online-ordering')));
        if ($yatoon_menu_ai_frontend_title === '') { $yatoon_menu_ai_frontend_title = __('AI Food Assistant', 'yatoon-menu-online-ordering'); }
        $yatoon_menu_ai_font_size = min(24, max(11, absint(get_option('yatoon_menu_ai_frontend_font_size', 14))));
        $yatoon_menu_ai_text_color = sanitize_hex_color(get_option('yatoon_menu_ai_frontend_text_color', '#111827')) ?: '#111827';
        $yatoon_menu_ai_bg_color = sanitize_hex_color(get_option('yatoon_menu_ai_frontend_bg_color', '#f8fafc')) ?: '#f8fafc';
        $yatoon_menu_ai_privacy_note = trim((string) get_option('yatoon_menu_ai_privacy_note', __('Privacy note: Please avoid sensitive, medical, or payment details.', 'yatoon-menu-online-ordering')));
        $yatoon_menu_ai_style_attr = sprintf('--yatoon-menu-ai-title-size:%dpx;--yatoon-menu-ai-title-color:%s;--yatoon-menu-ai-toggle-bg:%s;', $yatoon_menu_ai_font_size, $yatoon_menu_ai_text_color, $yatoon_menu_ai_bg_color);
        ?>
        <div class="yatoon-ai-food-helper yatoon-ai-food-collapsible <?php echo $yatoon_menu_ai_display_mode === 'collapsed' ? 'is-collapsed' : 'is-expanded'; ?>" id="yatoon-ai-food-helper" style="<?php echo esc_attr($yatoon_menu_ai_style_attr); ?>">
          <div class="yatoon-ai-food-header">
            <strong><?php echo esc_html($yatoon_menu_ai_frontend_title); ?></strong>
            <button type="button" class="yatoon-ai-food-collapse" aria-label="<?php esc_attr_e('Collapse AI Assistant', 'yatoon-menu-online-ordering'); ?>">&times;</button>
            <span><?php esc_html_e('Tell us what you feel like eating, your budget, spice level, group size, or dietary notes. AI will suggest dishes from this menu.', 'yatoon-menu-online-ordering'); ?></span>
          </div>
          <?php if ($yatoon_menu_ai_display_mode === 'collapsed') : ?>
          <button type="button" class="yatoon-ai-food-toggle" aria-expanded="false"><?php echo esc_html($yatoon_menu_ai_frontend_title); ?></button>
          <?php endif; ?>
          <div class="yatoon-ai-food-body">
          <?php if (!$yatoon_menu_ai_available) : ?>
            <p class="yatoon-ai-food-notice"><?php echo esc_html($yatoon_menu_ai_status); ?></p>
          <?php endif; ?>
          <textarea id="yatoon-ai-food-need" name="yatoon_ai_food_need_prompt" rows="2" autocomplete="off" autocorrect="off" autocapitalize="sentences" spellcheck="true" data-lpignore="true" data-form-type="other" data-1p-ignore="true" readonly placeholder="<?php echo esc_attr(sprintf(/* translators: %s: formatted example price. */ __('Example: something spicy under %s, good for sharing, no seafood', 'yatoon-menu-online-ordering'), yatoon_frontend_money(15))); ?>" <?php disabled(!$yatoon_menu_ai_available); ?>></textarea>
          <?php if ($yatoon_menu_ai_privacy_note !== '') : ?>
            <p class="yatoon-ai-food-privacy-note"><?php echo esc_html($yatoon_menu_ai_privacy_note); ?></p>
          <?php endif; ?>
          <div class="yatoon-ai-food-actions">
            <button type="button" class="yatoon-ai-food-submit" id="yatoon-ai-food-submit" <?php disabled(!$yatoon_menu_ai_available); ?>><?php esc_html_e('Ask AI for Dish Recommendations', 'yatoon-menu-online-ordering'); ?></button>
            <span id="yatoon-ai-food-status" aria-live="polite"></span>
          </div>
          <div class="yatoon-ai-food-result" id="yatoon-ai-food-result" style="display:none;"></div>
          </div>
        </div>
      <?php endif; ?>

      <?php if (count($grouped) > 1) : ?>
      <nav class="yatoon-cat-nav" id="yatoon-cat-nav" aria-label="<?php esc_attr_e( 'Menu categories', 'yatoon-menu-online-ordering' ); ?>">
        <button class="yatoon-cat-hamburger" id="yatoon-cat-hamburger" type="button" aria-label="<?php echo esc_attr__( 'Browse menu categories', 'yatoon-menu-online-ordering' ); ?>" aria-expanded="false" aria-controls="yatoon-cat-panel">
          <span class="yatoon-cat-menu-icon" aria-hidden="true"><span></span><span></span><span></span></span>
          <span class="yatoon-cat-hamburger-label" id="yatoon-cat-current"><?php esc_html_e( 'Full Menu', 'yatoon-menu-online-ordering' ); ?></span>
          <span class="yatoon-cat-hamburger-arrow" aria-hidden="true">v</span>
        </button>
        <div class="yatoon-mobile-cat-strip" id="yatoon-mobile-cat-strip">
          <?php foreach ($grouped as $cat => $cat_items) : ?>
          <a class="yatoon-mobile-cat-pill<?php echo $cat === array_key_first($grouped) ? ' active' : ''; ?>" aria-current="<?php echo $cat === array_key_first($grouped) ? 'true' : 'false'; ?>" href="#<?php echo esc_attr('yatoon-sec-' . sanitize_title($cat)); ?>" data-target="<?php echo esc_attr('yatoon-sec-' . sanitize_title($cat)); ?>"><?php echo yatoon_menu_bilingual_text($cat, $category_secondary[$cat] ?? '', 'category'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper escapes both language labels. ?></a>
          <?php endforeach; ?>
        </div>
        <div class="yatoon-cat-nav-row" id="yatoon-cat-nav-row">
          <div class="yatoon-cat-nav-inner" id="yatoon-cat-nav-inner">
            <?php foreach ($grouped as $cat => $cat_items) : ?>
            <a class="yatoon-cat-tab<?php echo $cat === array_key_first($grouped) ? ' active' : ''; ?>" aria-current="<?php echo $cat === array_key_first($grouped) ? 'true' : 'false'; ?>" href="#<?php echo esc_attr('yatoon-sec-' . sanitize_title($cat)); ?>" data-target="<?php echo esc_attr('yatoon-sec-' . sanitize_title($cat)); ?>"><?php echo yatoon_menu_bilingual_text($cat, $category_secondary[$cat] ?? '', 'category'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper escapes both language labels. ?></a>
            <?php endforeach; ?>
          </div>
        </div>
        <?php if (!$ordering) : ?><button type="button" id="yatoon-cat-more" class="yatoon-cat-more" aria-controls="yatoon-cat-nav-inner" aria-expanded="false" data-more="<?php esc_attr_e('More categories', 'yatoon-menu-online-ordering'); ?>" data-less="<?php esc_attr_e('Show fewer', 'yatoon-menu-online-ordering'); ?>" hidden><?php esc_html_e('More categories', 'yatoon-menu-online-ordering'); ?></button><?php endif; ?>
      </nav>
      <?php endif; ?>

      <?php
      $dietary_preferences = array( 'vegetarian' => false, 'vegan' => false, 'gluten-free' => false, 'dairy-free' => false, 'spicy' => false );
      foreach ($items as $item) {
          foreach (yatoon_storefront_dietary_tags($item) as $tag) {
              $dietary_preferences[$tag] = true;
          }
      }
      $dietary_preferences = array_filter($dietary_preferences);
      ?>
      <?php if ($dietary_preferences && (int) yatoon_setting('show_dietary_filter', 1)) : ?>
      <div class="yatoon-dietary">
        <label for="yatoon-dietary-preference"><?php esc_html_e( 'Dietary preference', 'yatoon-menu-online-ordering' ); ?></label>
        <select id="yatoon-dietary-preference">
          <option value=""><?php esc_html_e( 'All dishes', 'yatoon-menu-online-ordering' ); ?></option>
          <?php foreach (array_keys($dietary_preferences) as $tag) : ?>
            <option value="<?php echo esc_attr($tag); ?>"><?php echo esc_html(yatoon_menu_diet_label($tag)); ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <?php endif; ?>

      <div class="yatoon-catalog-layout">
      <div class="yatoon-catalog-content">
      <?php if (!empty($featured)) : ?>
      <div class="yatoon-featured-wrap" id="yatoon-featured-wrap">
        <div class="yatoon-featured-header">
          <h3 class="yatoon-featured-title"><?php echo esc_html(yatoon_frontend_text_setting('text_featured_title', 'Featured Items')); ?></h3>
          <div class="yatoon-featured-arrows">
            <button class="yatoon-feat-arrow" id="yatoon-feat-prev" type="button" aria-label="<?php echo esc_attr__( 'Previous featured item', 'yatoon-menu-online-ordering' ); ?>">&lsaquo;</button>
            <button class="yatoon-feat-arrow" id="yatoon-feat-next" type="button" aria-label="<?php echo esc_attr__( 'Next featured item', 'yatoon-menu-online-ordering' ); ?>">&rsaquo;</button>
          </div>
        </div>
        <div class="yatoon-featured-track" id="yatoon-featured-track">
          <?php foreach ($featured as $featured_index => $item) : ?>
            <?php echo yatoon_render_menu_card($item, $ordering, true, $featured_index === 0); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Renderer escapes each dynamic field before returning markup. ?>
          <?php endforeach; ?>
        </div>
      </div>
      <?php endif; ?>

      <div class="yatoon-search-results" id="yatoon-search-results" style="display:none">
        <div class="yatoon-section-label"><?php esc_html_e( 'Search results', 'yatoon-menu-online-ordering' ); ?></div>
        <div class="yatoon-items-list" id="yatoon-search-list"></div>
      </div>

      <p id="yatoon-dietary-empty" class="yatoon-menu-empty" role="status" hidden><?php esc_html_e( 'No dishes match this preference.', 'yatoon-menu-online-ordering' ); ?></p>
      <div class="yatoon-menu-body" id="yatoon-menu-body">
        <?php foreach ($grouped as $cat => $cat_items) : ?>
        <section class="yatoon-section" id="<?php echo esc_attr('yatoon-sec-' . sanitize_title($cat)); ?>">
          <h2 class="yatoon-section-title"><?php echo yatoon_menu_bilingual_text($cat, $category_secondary[$cat] ?? '', 'category'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper escapes both language labels. ?></h2>
          <div class="yatoon-items-list">
            <?php foreach ($cat_items as $item) : ?>
              <?php echo yatoon_render_menu_card($item, $ordering); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Renderer escapes each dynamic field before returning markup. ?>
            <?php endforeach; ?>
          </div>
        </section>
        <?php endforeach; ?>
      </div>
      </div>
      </div>
    </div>

    <?php echo yatoon_render_cart_markup($ordering, '', $restaurant); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Renderer only returns controlled markup with escaped dynamic values. ?>

    <?php if (count($grouped) > 1) : ?>
    <div id="yatoon-cat-panel" class="yatoon-cat-panel" style="display:none;" aria-hidden="true">
      <div class="yatoon-cat-panel-sheet" role="dialog" aria-modal="true" aria-label="<?php echo esc_attr__('Menu categories', 'yatoon-menu-online-ordering'); ?>">
        <div class="yatoon-cat-panel-head">
          <div>
            <div class="yatoon-cat-panel-title"><?php echo esc_html($restaurant); ?></div>
          </div>
          <button id="yatoon-cat-panel-close" class="yatoon-cat-panel-close" type="button" aria-label="<?php echo esc_attr__( 'Close categories', 'yatoon-menu-online-ordering' ); ?>">&times;</button>
        </div>
        <?php foreach ($grouped as $cat => $cat_items) : ?>
        <button class="yatoon-cat-panel-item" data-target="<?php echo esc_attr('yatoon-sec-' . sanitize_title($cat)); ?>" data-label="<?php echo esc_attr($cat); ?>" type="button">
          <span><?php echo yatoon_menu_bilingual_text($cat, $category_secondary[$cat] ?? '', 'category'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper escapes both language labels. ?></span>
          <span class="yatoon-cat-panel-chevron">&rsaquo;</span>
        </button>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endif; ?>

    <?php if ($accounts) : ?>
      <?php echo yatoon_render_auth_markup((bool) yatoon_setting('show_account_floating_button', 0)); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Renderer returns controlled markup with nonce-generated values. ?>
    <?php endif; ?>
    <?php

    echo '</div>';
    echo yatoon_menu_schema($items); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON is hex-escaped by the schema renderer.
    return ob_get_clean();
}

/** Neutral placeholder for dishes without a photo: a plate with a fork and knife. */
function yatoon_dish_placeholder_svg() {
    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round" focusable="false"><circle cx="12" cy="12.5" r="6"/><circle cx="12" cy="12.5" r="2.6"/><path d="M3 4v5.2a1.8 1.8 0 0 0 1.8 1.8M4.8 4v16M6.6 4v5.2A1.8 1.8 0 0 1 4.8 11M21 4c-1.6 1.1-2.4 3-2.4 5.2V13H21V20"/></svg>';
}

function yatoon_storefront_dietary_tags($item) {
    return yatoon_menu_filter_tags($item);
}

function yatoon_render_menu_card($item, $ordering, $featured = false, $priority = false) {
    $modifier_json = wp_json_encode($item->modifiers);
    $search        = strtolower($item->name . ' ' . $item->description . ' ' . $item->category . ' ' . ($item->source_search ?? ''));
    $name_markup   = yatoon_menu_bilingual_text($item->name, $item->bilingual_name ?? '', 'name');
    $description_markup = $item->description ? yatoon_menu_bilingual_text(wp_trim_words($item->description, 18, '...'), !empty($item->bilingual_description) ? wp_trim_words($item->bilingual_description, 18, '...') : '', 'description') : '';
    $sold_out      = $item->stock_qty === 0 || (int)(get_option('yatoon_menu_temporary_soldout',[])[$item->id]??0)>time();
    $wrapper_class = ($featured ? 'yatoon-feat-card' : 'yatoon-item') . (empty($item->image_url) ? ' no-image' : '');

    ob_start();
    ?>
    <div
      class="<?php echo esc_attr($wrapper_class); ?>"
      data-id="<?php echo esc_attr($item->id); ?>"
      data-name="<?php echo esc_attr($item->name); ?>"
      data-dietary="<?php echo esc_attr(implode(' ', yatoon_storefront_dietary_tags($item))); ?>"
      data-bilingual-name="<?php echo esc_attr($item->bilingual_name ?? ''); ?>"
      data-price="<?php echo esc_attr(number_format((float) $item->price, 2, '.', '')); ?>"
      data-desc="<?php echo esc_attr($item->description); ?>"
      data-bilingual-desc="<?php echo esc_attr($item->bilingual_description ?? ''); ?>"
      data-img="<?php echo esc_attr($item->image_url); ?>"
      data-modifiers="<?php echo esc_attr($modifier_json); ?>"
      data-max="<?php echo esc_attr($item->max_per_order); ?>"
      data-stock="<?php echo esc_attr($sold_out?0:$item->stock_qty); ?>"
      <?php if (!$featured) : ?>data-search="<?php echo esc_attr($search); ?>"<?php endif; ?>
    >
      <?php if ($featured) : ?>
        <div class="yatoon-feat-img-wrap">
          <?php if ($item->image_url) : ?>
          <?php echo yatoon_responsive_dish_image($item,true,$priority); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Every attribute is escaped inside yatoon_responsive_dish_image(). ?>
          <?php else : ?>
          <div class="yatoon-feat-img yatoon-feat-no-img" aria-hidden="true"><?php echo yatoon_dish_placeholder_svg(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static inline SVG. ?></div>
          <?php endif; ?>
          <?php if ($ordering && !$sold_out) : ?><button class="yatoon-feat-add" type="button" aria-label="<?php echo esc_attr(sprintf(/* translators: %s: dish name. */ __('Add %s', 'yatoon-menu-online-ordering'), $item->name)); ?>">+</button><?php endif; ?>
        </div>
        <div class="yatoon-feat-name"><?php if ($ordering && !$sold_out) : ?><button class="yatoon-dish-details" type="button" aria-haspopup="dialog"><?php echo $name_markup; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper escapes each language label. ?></button><?php else : ?><span><?php echo $name_markup; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper escapes each language label. ?></span><?php endif; ?></div>
        <div class="yatoon-feat-price"><?php echo esc_html(yatoon_frontend_money((float) $item->price)); ?></div>
      <?php else : ?>
        <div class="yatoon-item-info">
          <div class="yatoon-item-name-row">
            <div class="yatoon-item-name"><?php if ($ordering && !$sold_out) : ?><button class="yatoon-dish-details" type="button" aria-haspopup="dialog"><?php echo $name_markup; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper escapes each language label. ?></button><?php else : ?><span><?php echo $name_markup; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper escapes each language label. ?></span><?php endif; ?></div>
            <?php if (!empty($item->tags)) : ?>
            <div class="yatoon-item-tags">
              <?php echo yatoon_menu_tag_chips_html($item); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper escapes every label and class. ?>
            </div>
            <?php endif; ?>
          </div>
          <?php if ($item->description || !empty($item->bilingual_description)) : ?><div class="yatoon-item-desc"><?php echo $description_markup; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper escapes each language label. ?></div><?php endif; ?>
          <?php $allergens = yatoon_menu_dish_allergen_display($item->id); if ($allergens) : ?><p class="yatoon-dish-allergens"><?php echo esc_html(sprintf(/* translators: %s: comma-separated list of allergens. */ __('Contains: %s', 'yatoon-menu-online-ordering'), implode(' · ', $allergens))); ?></p><?php endif; ?>
          <div class="yatoon-item-price"><?php echo esc_html(yatoon_frontend_money((float) $item->price)); ?></div>
          <?php if ($sold_out) : ?><div class="yatoon-item-desc yatoon-item-soldout-label"><?php esc_html_e( 'Sold out', 'yatoon-menu-online-ordering' ); ?></div><?php endif; ?>
        </div>
        <div class="yatoon-item-img-wrap">
          <?php if ($item->image_url) : ?>
          <?php echo yatoon_responsive_dish_image($item); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Every attribute is escaped inside yatoon_responsive_dish_image(). ?>
          <?php else : ?>
          <span class="yatoon-item-img yatoon-item-placeholder" aria-hidden="true"><?php echo yatoon_dish_placeholder_svg(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static inline SVG. ?></span>
          <?php endif; ?>
          <?php if ($ordering && !$sold_out) : ?><button class="yatoon-item-add-circle" aria-label="<?php echo esc_attr(sprintf(/* translators: %s: dish name. */ __('Add %s', 'yatoon-menu-online-ordering'), $item->name)); ?>" type="button">+</button><?php endif; ?>
          <button class="yatoon-fav-btn" data-item-id="<?php echo esc_attr($item->id); ?>" aria-label="<?php echo esc_attr__( 'Favorite', 'yatoon-menu-online-ordering' ); ?>" title="<?php echo esc_attr__( 'Save to favorites', 'yatoon-menu-online-ordering' ); ?>" type="button" style="<?php echo is_user_logged_in() && !current_user_can('manage_options') ? '' : 'display:none'; ?>">&#9825;</button>
        </div>
      <?php endif; ?>
    </div>
    <?php
    return ob_get_clean();
}

function yatoon_render_cart_markup($ordering, $pickup_text, $restaurant) {
    if (!$ordering) {
        return '';
    }

    $sms_enabled  = (bool) yatoon_setting('sms_enabled', 0);
    $stripe_on = yatoon_primary_card_provider() === 'stripe';
    $square_on = false;
    $paypal_on = false;
    $accounts     = (bool) yatoon_setting('customer_accounts_enabled', 1) || (int) yatoon_setting('require_login_checkout', 0) === 1;
    $tip_percents = [
        (float) yatoon_setting('tip_option_1', 15),
        (float) yatoon_setting('tip_option_2', 18),
        (float) yatoon_setting('tip_option_3', 20),
    ];

    ob_start();
    ?>
    <div id="yatoon-modal-overlay" class="yatoon-modal-overlay" aria-hidden="true">
      <div id="yatoon-modal-sheet" class="yatoon-modal-sheet" role="dialog" aria-modal="true" aria-labelledby="yatoon-modal-name">
        <button id="yatoon-modal-close" class="yatoon-modal-close" type="button" aria-label="<?php echo esc_attr__( 'Close item', 'yatoon-menu-online-ordering' ); ?>">&times;</button>
        <button id="yatoon-modal-share" class="yatoon-modal-close yatoon-modal-share" type="button" aria-label="<?php echo esc_attr__( 'Share this dish', 'yatoon-menu-online-ordering' ); ?>" title="<?php echo esc_attr__( 'Share this dish', 'yatoon-menu-online-ordering' ); ?>"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 12v7a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-7"/><path d="M16 6l-4-4-4 4"/><path d="M12 2v13"/></svg></button>
        <div id="yatoon-modal-img-wrap" class="yatoon-modal-img-wrap no-img"></div>
        <div class="yatoon-modal-content">
          <h3 id="yatoon-modal-name" class="yatoon-modal-name"></h3>
          <div id="yatoon-modal-price" class="yatoon-modal-price"></div>
          <div id="yatoon-modal-desc" class="yatoon-modal-desc"></div><div id="yatoon-modal-allergens" class="yatoon-allergy-info"></div>
          <div id="yatoon-modal-modifiers"></div>
          <div id="yatoon-modal-special-wrap" style="display:none">
            <label class="yatoon-special-label"><?php esc_html_e( 'Special instructions', 'yatoon-menu-online-ordering' ); ?> <span class="yatoon-note">(<?php esc_html_e('optional','yatoon-menu-online-ordering'); ?>)</span></label>
            <textarea id="yatoon-modal-special" class="yatoon-special-instructions" placeholder="<?php echo esc_attr__('e.g. No cilantro, extra sauce on the side...','yatoon-menu-online-ordering'); ?>" maxlength="200"></textarea>
          </div>
          <div class="yatoon-modal-qty">
            <button id="yatoon-modal-minus" class="yatoon-qty-btn" type="button" aria-label="<?php echo esc_attr__( 'Decrease quantity', 'yatoon-menu-online-ordering' ); ?>">-</button>
            <span id="yatoon-modal-qty">1</span>
            <button id="yatoon-modal-plus" class="yatoon-qty-btn" type="button" aria-label="<?php echo esc_attr__( 'Increase quantity', 'yatoon-menu-online-ordering' ); ?>">+</button>
          </div>
        </div>
        <div class="yatoon-modal-footer">
          <button id="yatoon-modal-add-btn" class="yatoon-modal-add-btn" type="button"><?php esc_html_e( 'Add to order', 'yatoon-menu-online-ordering' ); ?></button>
        </div>
      </div>
    </div>

    <div id="yatoon-cart-icon-wrap" class="yatoon-cart-icon-wrap" style="display:none">
      <button id="yatoon-cart-icon-btn" class="yatoon-account-btn" type="button" aria-label="<?php echo esc_attr__( 'View cart', 'yatoon-menu-online-ordering' ); ?>">
        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
          <circle cx="9" cy="20" r="1.5"></circle>
          <circle cx="18" cy="20" r="1.5"></circle>
          <path d="M3 4h2l2.4 11.2a2 2 0 0 0 2 1.6h7.9a2 2 0 0 0 1.9-1.4L21 8H7"></path>
        </svg>
        <span class="yatoon-cart-icon-copy">
          <strong id="yatoon-cart-icon-items"><?php esc_html_e( '0 items', 'yatoon-menu-online-ordering' ); ?></strong>
          <small id="yatoon-cart-icon-total"><?php echo esc_html(yatoon_frontend_money(0)); ?></small>
        </span>
      </button>
    </div>

    <div id="yatoon-fab" class="yatoon-fab" style="display:none" role="group" aria-label="<?php echo esc_attr__( 'Current order', 'yatoon-menu-online-ordering' ); ?>">
      <button class="yatoon-fab-cart" type="button" aria-label="<?php echo esc_attr__( 'View cart', 'yatoon-menu-online-ordering' ); ?>">
        <span class="yatoon-fab-icon" aria-hidden="true">
          <svg viewBox="0 0 24 24" focusable="false">
            <circle cx="9" cy="20" r="1.6"></circle>
            <circle cx="18" cy="20" r="1.6"></circle>
            <path d="M3 4h2l2.4 11.2a2 2 0 0 0 2 1.6h7.9a2 2 0 0 0 1.9-1.4L21 8H7"></path>
          </svg>
          <span id="yatoon-fab-count" class="yatoon-fab-count">0</span>
        </span>
        <span class="yatoon-fab-copy">
          <strong id="yatoon-fab-items"><?php esc_html_e( '0 items', 'yatoon-menu-online-ordering' ); ?></strong>
          <small id="yatoon-fab-subtitle"><?php esc_html_e( 'Tap cart', 'yatoon-menu-online-ordering' ); ?></small>
        </span>
      </button>
      <button id="yatoon-fab-checkout" class="yatoon-fab-checkout" type="button" disabled>
        <span><?php echo esc_html(yatoon_frontend_text_setting('text_bottom_checkout_btn', 'Checkout')); ?></span>
        <span id="yatoon-fab-total"><?php echo esc_html(yatoon_frontend_money(0)); ?></span>
      </button>
    </div>

    <div id="yatoon-backdrop" class="yatoon-backdrop"></div>
    <aside id="yatoon-drawer" class="yatoon-drawer" role="dialog" aria-modal="true" aria-labelledby="yatoon-drawer-title" aria-hidden="true">
      <div class="yatoon-drawer-head">
        <h3 id="yatoon-drawer-title"><?php esc_html_e( 'Your order', 'yatoon-menu-online-ordering' ); ?></h3>
        <div class="yatoon-drawer-head-actions">
          <button id="yatoon-share-cart" type="button" class="yatoon-clear-cart-btn" style="display:none"><?php esc_html_e( 'Share order', 'yatoon-menu-online-ordering' ); ?></button>
          <button id="yatoon-clear-cart" type="button" class="yatoon-clear-cart-btn" aria-label="<?php echo esc_attr__( 'Clear cart', 'yatoon-menu-online-ordering' ); ?>" style="display:none"><?php esc_html_e( 'Clear all', 'yatoon-menu-online-ordering' ); ?></button>
          <button id="yatoon-drawer-close" type="button" aria-label="<?php echo esc_attr__( 'Close order', 'yatoon-menu-online-ordering' ); ?>">&times;</button>
        </div>
      </div>
      <div id="yatoon-drawer-body" class="yatoon-drawer-body"></div>
      <div class="yatoon-drawer-foot">
        <div class="yatoon-drawer-total"><span><?php esc_html_e( 'Total', 'yatoon-menu-online-ordering' ); ?></span><span id="yatoon-drawer-total"><?php echo esc_html(yatoon_frontend_money(0)); ?></span></div>
        <button id="yatoon-checkout-btn" class="yatoon-checkout-btn" type="button" disabled><?php echo esc_html(yatoon_frontend_text_setting('text_checkout_btn', 'Proceed to Checkout')); ?></button>
      </div>
    </aside>

    <div id="yatoon-confirm-overlay" class="yatoon-confirm-overlay" aria-hidden="true">
      <div class="yatoon-confirm-sheet" role="dialog" aria-modal="true" aria-labelledby="yatoon-confirm-title">
        <div class="yatoon-confirm-grabber" aria-hidden="true"></div>
        <div class="yatoon-confirm-icon" aria-hidden="true">!</div>
        <h3 id="yatoon-confirm-title"><?php esc_html_e( 'Clear order?', 'yatoon-menu-online-ordering' ); ?></h3>
        <p id="yatoon-confirm-message"><?php esc_html_e( 'This will remove all items from your cart.', 'yatoon-menu-online-ordering' ); ?></p>
        <div class="yatoon-confirm-actions">
          <button id="yatoon-confirm-cancel" class="yatoon-confirm-secondary" type="button"><?php esc_html_e( 'Keep order', 'yatoon-menu-online-ordering' ); ?></button>
          <button id="yatoon-confirm-ok" class="yatoon-confirm-danger" type="button"><?php esc_html_e( 'Clear all', 'yatoon-menu-online-ordering' ); ?></button>
        </div>
      </div>
    </div>

    <div id="yatoon-checkout-overlay" class="yatoon-checkout-overlay" aria-hidden="true">
      <div class="yatoon-checkout-sheet" role="dialog" aria-modal="true" aria-labelledby="yatoon-checkout-title">
        <button id="yatoon-checkout-close" class="yatoon-modal-close" type="button" aria-label="<?php echo esc_attr__( 'Close checkout', 'yatoon-menu-online-ordering' ); ?>">&times;</button>
        <h2 id="yatoon-checkout-title"><?php esc_html_e( 'Checkout', 'yatoon-menu-online-ordering' ); ?></h2>
        <div id="yatoon-checkout-alert" class="yatoon-checkout-alert" role="alert" style="display:none"></div>
        <?php if ($accounts) : ?>
        <div id="yatoon-checkout-auth-prompt" class="yatoon-checkout-auth-prompt" style="display:none">
          <div>
            <strong><?php echo esc_html(__( 'Sign in required', 'yatoon-menu-online-ordering' )); ?></strong>
            <p><?php echo esc_html(__( 'Please sign in or create an account before placing this order.', 'yatoon-menu-online-ordering' )); ?></p>
          </div>
          <div class="yatoon-checkout-auth-actions">
            <button id="yatoon-checkout-signin-btn" class="yatoon-auth-mini-primary" type="button"><?php esc_html_e( 'Sign in', 'yatoon-menu-online-ordering' ); ?></button>
          </div>
        </div>
        <?php endif; ?>
        <aside class="yatoon-co-summary">
        <div id="yatoon-order-review" class="yatoon-order-review"></div><p class="yatoon-allergy-notice"><?php echo esc_html(yatoon_menu_allergy_notice()); ?></p>
        <button id="yatoon-edit-cart-btn" class="yatoon-edit-cart-btn" type="button"><?php esc_html_e( 'Edit cart', 'yatoon-menu-online-ordering' ); ?></button>
        </aside>
        <div class="yatoon-co-main">
        <div class="yatoon-form-row" id="yatoon-fulfillment-section">
          <label><?php esc_html_e( 'How would you like to get it?', 'yatoon-menu-online-ordering' ); ?></label>
          <div class="yatoon-time-row" id="yatoon-fulfillment-row"></div>
        </div>
        <div class="yatoon-form-row">
          <label><?php esc_html_e( 'When?', 'yatoon-menu-online-ordering' ); ?></label>
          <div class="yatoon-time-row">
            <label class="yatoon-time-opt"><input type="radio" name="yt_pickup_mode" value="asap" checked><span><?php esc_html_e('ASAP','yatoon-menu-online-ordering'); ?></span></label>
            <label class="yatoon-time-opt"><input type="radio" name="yt_pickup_mode" value="later"><span><?php esc_html_e( 'Choose pickup time', 'yatoon-menu-online-ordering' ); ?></span></label>
          </div>
        </div>
        <p><small><?php echo esc_html( yatoon_restaurant_timezone_notice() ); ?></small></p>
        <p id="yatoon-checkout-asap-estimate" role="status" aria-live="polite" hidden></p>
        <div class="yatoon-form-row" id="yatoon-time-row" style="display:none">
          <label for="yatoon-time-val"><?php esc_html_e( 'Requested time', 'yatoon-menu-online-ordering' ); ?></label>
          <div class="yatoon-slot-picker"><label for="yatoon-slot-date"><?php esc_html_e( 'Pickup day', 'yatoon-menu-online-ordering' ); ?></label><select id="yatoon-slot-date"><option value=""><?php esc_html_e( 'Loading available dates…', 'yatoon-menu-online-ordering' ); ?></option></select><label for="yatoon-slot-time"><?php esc_html_e( 'Pickup time', 'yatoon-menu-online-ordering' ); ?></label><select id="yatoon-slot-time"><option value=""><?php esc_html_e( 'Choose a date first', 'yatoon-menu-online-ordering' ); ?></option></select><input id="yatoon-time-val" type="hidden"><p id="yatoon-slot-status" class="yatoon-slot-status" aria-live="polite"></p><button type="button" class="yatoon-edit-cart-btn" id="yatoon-refresh-times"><?php esc_html_e( 'Refresh times', 'yatoon-menu-online-ordering' ); ?></button></div>
        </div>
        <div class="yatoon-form-row" id="yatoon-delivery-row" style="display:none">
          <label for="yatoon-delivery-address"><?php esc_html_e( 'Delivery address', 'yatoon-menu-online-ordering' ); ?></label>
          <textarea id="yatoon-delivery-address" rows="2" placeholder="<?php echo esc_attr__( 'Street, apt, buzzer, delivery notes', 'yatoon-menu-online-ordering' ); ?>"></textarea><label for="yatoon-delivery-postal"><?php esc_html_e( 'Postal / ZIP code', 'yatoon-menu-online-ordering' ); ?></label><input id="yatoon-delivery-postal" type="text" autocomplete="postal-code" maxlength="16">
        </div>
        <div class="yatoon-form-row" id="yatoon-table-row" style="display:none">
          <label for="yatoon-table-label"><?php esc_html_e( 'Table number', 'yatoon-menu-online-ordering' ); ?></label>
          <input id="yatoon-table-label" type="text" maxlength="120" aria-describedby="yatoon-table-help" placeholder="<?php echo esc_attr__( 'Enter your table number', 'yatoon-menu-online-ordering' ); ?>">
          <p id="yatoon-table-help" class="yatoon-table-help"></p>
        </div>
        <div class="yatoon-form-row">
          <label for="yatoon-cust-name"><?php esc_html_e( 'Name *', 'yatoon-menu-online-ordering' ); ?></label>
          <input id="yatoon-cust-name" type="text" placeholder="<?php echo esc_attr__( 'Your name', 'yatoon-menu-online-ordering' ); ?>" autocomplete="name" required>
        </div>
        <div class="yatoon-form-row">
          <label for="yatoon-cust-phone"><?php esc_html_e( 'Phone *', 'yatoon-menu-online-ordering' ); ?></label>
          <div class="yatoon-phone-row">
            <?php yatoon_checkout_phone_control(); ?>
            
          </div>
          
        </div>
        <div class="yatoon-form-row">
          <label for="yatoon-cust-email"><?php esc_html_e( 'Email *', 'yatoon-menu-online-ordering' ); ?></label>
          <input id="yatoon-cust-email" type="email" placeholder="<?php echo esc_attr__( 'Email address', 'yatoon-menu-online-ordering' ); ?>" autocomplete="email" required>
        </div>
        <p class="yatoon-contact-purpose"><?php esc_html_e('Your contact details help the restaurant handle this order and send updates. Online payment requires an email; delivery requires a phone.','yatoon-menu-online-ordering'); ?></p><button id="yatoon-checkout-more-toggle" class="yatoon-checkout-more-toggle" type="button" aria-expanded="false" aria-controls="yatoon-checkout-more"><?php esc_html_e( 'Coupons, tip, and notes', 'yatoon-menu-online-ordering' ); ?></button>
        <div id="yatoon-checkout-more" class="yatoon-checkout-more">
        <div class="yatoon-form-row">
          <label for="yatoon-cust-notes"><?php esc_html_e( 'Order notes', 'yatoon-menu-online-ordering' ); ?></label>
          <textarea id="yatoon-cust-notes" rows="2" placeholder="<?php echo esc_attr__( 'Allergies, utensils, special requests', 'yatoon-menu-online-ordering' ); ?>"></textarea>
        </div>
        
        <div class="yatoon-form-row">
          <label for="yatoon-coupon-code"><?php esc_html_e( 'Coupon code', 'yatoon-menu-online-ordering' ); ?></label>
          <div class="yatoon-otp-input-row">
            <input id="yatoon-coupon-code" type="text" placeholder="<?php echo esc_attr__( 'Enter code', 'yatoon-menu-online-ordering' ); ?>">
            <button id="yatoon-coupon-apply" class="yatoon-otp-send-btn" type="button"><?php esc_html_e( 'Apply', 'yatoon-menu-online-ordering' ); ?></button>
          </div>
          <div id="yatoon-coupon-status" style="font-size:12px;margin-top:6px;color:#888"></div>
        </div>
        <?php if (function_exists('yatoon_gift_card_checkout_field')) { yatoon_gift_card_checkout_field(); } ?>
        </div>
        <div class="yatoon-order-review" id="yatoon-order-totals"></div>
        <div class="yatoon-form-row" id="yatoon-payment-section">
          <label><?php esc_html_e( 'Payment', 'yatoon-menu-online-ordering' ); ?></label>
          <div class="yatoon-time-row">
            <label class="yatoon-time-opt"><input type="radio" name="yatoon_payment" value="cash" checked><span><?php echo esc_html( yatoon_setting('allow_delivery', 0) ? __( 'Pay in person', 'yatoon-menu-online-ordering' ) : __( 'Pay at pickup', 'yatoon-menu-online-ordering' ) ); ?></span></label>
            <?php if ($stripe_on) : ?>
            <label class="yatoon-time-opt"><input type="radio" name="yatoon_payment" value="card"><span><?php esc_html_e( 'Debit or credit card', 'yatoon-menu-online-ordering' ); ?></span></label>
            <?php endif; ?>
          </div>
        </div>
        <?php if ($stripe_on) : ?>
        <div id="yatoon-stripe-payment-wrap" class="yatoon-stripe-payment-wrap" style="display:none">
          <div class="yatoon-wallet-note"><?php esc_html_e( 'Secure card payment by Stripe.', 'yatoon-menu-online-ordering' ); ?></div>
          <div id="yatoon-stripe-payment-element"></div>
          <div id="yatoon-stripe-status" class="yatoon-stripe-status" role="status" aria-live="polite"></div>
        </div>
        <?php endif; ?>
        <div id="yatoon-bot-box" class="yatoon-bot-box" style="display:none"><div class="yatoon-bot-widget"></div></div>
        <div class="yatoon-hp" aria-hidden="true"><label><?php esc_html_e( 'Website', 'yatoon-menu-online-ordering' ); ?> <input type="text" id="yatoon-hp-website" name="yt_website" tabindex="-1" autocomplete="off"></label></div>
        <button id="yatoon-place-btn" class="yatoon-checkout-btn" type="button"><?php echo esc_html(yatoon_frontend_text_setting('text_place_order', 'Place Order')); ?></button>
        </div>
      </div>
    </div>

    <div id="yatoon-success-overlay" class="yatoon-success-overlay" aria-hidden="true" style="display:none">
      <div class="yatoon-success-sheet" role="dialog" aria-modal="true" aria-labelledby="yatoon-success-heading"><button type="button" id="yatoon-success-close" class="yatoon-success-close" aria-label="<?php esc_attr_e('Close order confirmation','yatoon-menu-online-ordering'); ?>">×</button>
        <div class="yatoon-success-icon">&check;</div>
        <h2 id="yatoon-success-heading"><?php esc_html_e( 'Order confirmed', 'yatoon-menu-online-ordering' ); ?></h2>
        <p id="yatoon-success-msg"></p>
        <div class="yatoon-success-summary">
          <div><span><?php esc_html_e( 'Order', 'yatoon-menu-online-ordering' ); ?></span><strong id="yatoon-success-order">--</strong></div>
          <div><span><?php esc_html_e( 'Pickup', 'yatoon-menu-online-ordering' ); ?></span><strong id="yatoon-success-pickup"><?php esc_html_e('ASAP','yatoon-menu-online-ordering'); ?></strong></div>
          <div><span><?php esc_html_e( 'Total', 'yatoon-menu-online-ordering' ); ?></span><strong id="yatoon-success-total"><?php echo esc_html(yatoon_frontend_money(0)); ?></strong></div>
        </div>
        <div class="yatoon-pickup-reminder" id="yatoon-success-detail"><?php echo esc_html(__( 'Order received. Keep this number for pickup.', 'yatoon-menu-online-ordering' )); ?></div>
        <a id="yatoon-status-link" class="yatoon-status-link" href="#" style="display:none"><?php esc_html_e( 'Track order', 'yatoon-menu-online-ordering' ); ?></a>
        <button id="yatoon-new-order-btn" class="yatoon-checkout-btn" type="button"><?php esc_html_e( 'Start a new order', 'yatoon-menu-online-ordering' ); ?></button>
      </div>
    </div>
    <?php

    return ob_get_clean();
}

function yatoon_render_auth_markup($show_button = true) {
    ob_start();
    ?>
    <?php if ($show_button) : ?>
    <div class="yatoon-account-btn-wrap">
      <button id="yatoon-account-btn" class="yatoon-account-btn" type="button" aria-label="<?php echo esc_attr__( 'Account', 'yatoon-menu-online-ordering' ); ?>">
        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
          <circle cx="12" cy="8" r="4"></circle>
          <path d="M4 21a8 8 0 0 1 16 0"></path>
        </svg>
      </button>
    </div>
    <?php endif; ?>
    <?php $yatoon_auth_theme = function_exists('yatoon_menu_visual_theme_key') ? yatoon_menu_visual_theme_key() : 'custom'; ?>
    <div id="yatoon-auth-overlay" class="yatoon-auth-overlay<?php echo 'dark' === $yatoon_auth_theme ? ' yatoon-dark' : ''; ?>" data-yatoon-theme="<?php echo esc_attr($yatoon_auth_theme); ?>" aria-hidden="true">
      <div class="yatoon-auth-sheet" role="dialog" aria-modal="true" aria-label="<?php echo esc_attr__('Your account', 'yatoon-menu-online-ordering'); ?>">
        <button id="yatoon-auth-close" class="yatoon-auth-close" type="button" aria-label="<?php echo esc_attr__( 'Close account', 'yatoon-menu-online-ordering' ); ?>">&times;</button>
        <div id="yatoon-auth-guest">
          <div class="yatoon-auth-tabs">
            <button class="yatoon-auth-tab active" data-tab="login" type="button"><?php esc_html_e( 'Sign in', 'yatoon-menu-online-ordering' ); ?></button>
            <button class="yatoon-auth-tab" data-tab="register" type="button"><?php esc_html_e( 'Create account', 'yatoon-menu-online-ordering' ); ?></button>
          </div>
          <div id="yatoon-auth-msg" class="yatoon-auth-msg"></div>
          <div class="yatoon-auth-panel active" data-panel="login">
            <h3 class="yatoon-auth-title"><?php esc_html_e( 'Welcome back', 'yatoon-menu-online-ordering' ); ?></h3>
            <p class="yatoon-auth-sub"><?php esc_html_e( 'Sign in to save favorites and reorder faster.', 'yatoon-menu-online-ordering' ); ?></p>
            <?php if (function_exists('yatoon_passkey_login_button')) { yatoon_passkey_login_button(); } ?>
            <?php if (trim((string) yatoon_setting('google_login_client_id', '')) !== '' || trim((string) yatoon_setting('facebook_login_app_id', '')) !== '' || trim((string) yatoon_setting('apple_login_client_id', '')) !== '') : ?>
            <div class="yatoon-social-login-list">
            <?php if (trim((string) yatoon_setting('google_login_client_id', '')) !== '') : ?>
            <div id="yatoon-google-login" class="yatoon-google-login"></div>
            <?php endif; ?>
            <?php if (trim((string) yatoon_setting('facebook_login_app_id', '')) !== '') : ?>
            <button id="yatoon-facebook-login" class="yatoon-social-login yatoon-facebook-login" type="button"><?php esc_html_e( 'Continue with Facebook', 'yatoon-menu-online-ordering' ); ?></button>
            <?php endif; ?>
            <?php if (trim((string) yatoon_setting('apple_login_client_id', '')) !== '') : ?>
            <button id="yatoon-apple-login" class="yatoon-social-login yatoon-apple-login" type="button"><?php esc_html_e( 'Continue with Apple', 'yatoon-menu-online-ordering' ); ?></button>
            <?php endif; ?>
            </div>
            <div class="yatoon-auth-divider"><span><?php esc_html_e('or','yatoon-menu-online-ordering'); ?></span></div>
            <?php endif; ?>
            <div class="yatoon-auth-field"><label><?php esc_html_e( 'Email', 'yatoon-menu-online-ordering' ); ?></label><input id="yatoon-login-email" type="email"></div>
            <div class="yatoon-auth-field"><label><?php esc_html_e( 'Password', 'yatoon-menu-online-ordering' ); ?></label><input id="yatoon-login-password" type="password"></div>
            <button id="yatoon-login-submit" class="yatoon-auth-submit" type="button"><?php esc_html_e( 'Sign in', 'yatoon-menu-online-ordering' ); ?></button><p><a href="<?php echo esc_url(wp_lostpassword_url()); ?>"><?php esc_html_e( 'Forgot password / verify email', 'yatoon-menu-online-ordering' ); ?></a></p>
          </div>
          <div class="yatoon-auth-panel" data-panel="register">
            <h3 class="yatoon-auth-title"><?php esc_html_e( 'Create your account', 'yatoon-menu-online-ordering' ); ?></h3>
            <p class="yatoon-auth-sub"><?php esc_html_e( 'Save favorites, see order history, and check out faster.', 'yatoon-menu-online-ordering' ); ?></p>
            <?php if (trim((string) yatoon_setting('google_login_client_id', '')) !== '' || trim((string) yatoon_setting('facebook_login_app_id', '')) !== '' || trim((string) yatoon_setting('apple_login_client_id', '')) !== '') : ?>
            <div class="yatoon-social-login-list">
            <?php if (trim((string) yatoon_setting('google_login_client_id', '')) !== '') : ?>
            <div id="yatoon-google-register" class="yatoon-google-login"></div>
            <?php endif; ?>
            <?php if (trim((string) yatoon_setting('facebook_login_app_id', '')) !== '') : ?>
            <button id="yatoon-facebook-register" class="yatoon-social-login yatoon-facebook-login" type="button"><?php esc_html_e( 'Continue with Facebook', 'yatoon-menu-online-ordering' ); ?></button>
            <?php endif; ?>
            <?php if (trim((string) yatoon_setting('apple_login_client_id', '')) !== '') : ?>
            <button id="yatoon-apple-register" class="yatoon-social-login yatoon-apple-login" type="button"><?php esc_html_e( 'Continue with Apple', 'yatoon-menu-online-ordering' ); ?></button>
            <?php endif; ?>
            </div>
            <div class="yatoon-auth-divider"><span><?php esc_html_e('or','yatoon-menu-online-ordering'); ?></span></div>
            <?php endif; ?>
            <div class="yatoon-auth-field"><label><?php esc_html_e( 'Name', 'yatoon-menu-online-ordering' ); ?></label><input id="yatoon-register-name" type="text"></div>
            <div class="yatoon-auth-field"><label><?php esc_html_e( 'Email', 'yatoon-menu-online-ordering' ); ?></label><input id="yatoon-register-email" type="email"></div>
            <?php $yatoon_phone_mode = yatoon_account_phone_mode(); if ('off' !== $yatoon_phone_mode) { yatoon_account_phone_field('yatoon-register-phone', 'required' === $yatoon_phone_mode); } ?>
            <div class="yatoon-auth-field"><label><?php esc_html_e( 'Password', 'yatoon-menu-online-ordering' ); ?></label><input id="yatoon-register-password" type="password" autocomplete="new-password"></div>
            <button id="yatoon-register-submit" class="yatoon-auth-submit" type="button"><?php esc_html_e( 'Create account', 'yatoon-menu-online-ordering' ); ?></button>
          </div>
          <?php yatoon_account_step_panels(); ?>
        </div>
        <div id="yatoon-account-dash" class="yatoon-account-dash">
          <!-- Stats bar -->
          <div class="yatoon-dash-stats">
            <div class="yatoon-dash-avatar">
              <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="12" cy="8" r="4"></circle><path d="M4 21a8 8 0 0 1 16 0"></path></svg>
            </div>
            <div class="yatoon-dash-info">
              <p id="yatoon-dash-name" class="yatoon-dash-name"></p>
              <p id="yatoon-dash-email" class="yatoon-dash-email"></p>
            <button id="yatoon-logout-btn" class="yatoon-logout-btn" type="button"><?php esc_html_e( 'Log out', 'yatoon-menu-online-ordering' ); ?></button>
            </div>
            <div class="yatoon-dash-stat-cols">
              <div class="yatoon-dash-stat-col"><span id="yatoon-stat-spend"><?php echo esc_html(yatoon_frontend_money(0)); ?></span><small><?php esc_html_e( 'Spent', 'yatoon-menu-online-ordering' ); ?></small></div>
              <div class="yatoon-dash-stat-col"><span id="yatoon-stat-orders">0</span><small><?php esc_html_e( 'Orders', 'yatoon-menu-online-ordering' ); ?></small></div>
              <div class="yatoon-dash-stat-col"><span id="yatoon-stat-favs">0</span><small><?php esc_html_e( 'Saved', 'yatoon-menu-online-ordering' ); ?></small></div>
            </div>
          </div>
          <?php if (trim((string) yatoon_setting('google_login_client_id', '')) !== '') : ?>
            <div class="yatoon-social-login-list">
              <?php if (get_user_meta(get_current_user_id(), 'yatoon_google_sub', true)) : ?>
                <p><?php esc_html_e( 'Google account linked.', 'yatoon-menu-online-ordering' ); ?></p>
              <?php else : ?>
                <p><?php esc_html_e( 'Link Google to this account', 'yatoon-menu-online-ordering' ); ?></p>
                <div id="yatoon-google-link" class="yatoon-google-login"></div>
              <?php endif; ?>
            </div>
          <?php endif; ?>
          <?php if (function_exists('yatoon_passkey_dashboard_prompt')) { yatoon_passkey_dashboard_prompt(); } ?>
          <!-- Tabs -->
          <div class="yatoon-dash-tabs">
            <button class="yatoon-dash-tab active" data-tab="orders" type="button"><?php esc_html_e( 'Orders', 'yatoon-menu-online-ordering' ); ?></button>
            <button class="yatoon-dash-tab" data-tab="favorites" type="button"><?php esc_html_e( 'Favorites', 'yatoon-menu-online-ordering' ); ?></button>
            <button class="yatoon-dash-tab" data-tab="profile" type="button"><?php esc_html_e( 'Profile', 'yatoon-menu-online-ordering' ); ?></button>
          </div>
          <!-- Orders panel -->
          <div class="yatoon-dash-panel active" data-panel="orders">
            <div id="yatoon-order-history"></div>
          </div>
          <!-- Favorites panel -->
          <div class="yatoon-dash-panel" data-panel="favorites">
            <div id="yatoon-favorites-list"></div>
          </div>
          <!-- Profile panel -->
          <div class="yatoon-dash-panel" data-panel="profile">
            <div id="yatoon-profile-msg" class="yatoon-auth-msg" style="display:none"></div>
            <div class="yatoon-auth-field">
              <label><?php esc_html_e( 'Name', 'yatoon-menu-online-ordering' ); ?></label>
              <input id="yatoon-profile-name" type="text" placeholder="<?php echo esc_attr__( 'Your name', 'yatoon-menu-online-ordering' ); ?>">
            </div>
            <div class="yatoon-auth-field">
              <label><?php esc_html_e( 'Phone', 'yatoon-menu-online-ordering' ); ?></label>
              <input id="yatoon-profile-phone" type="text" placeholder="<?php echo esc_attr__( 'Phone number', 'yatoon-menu-online-ordering' ); ?>">
              <div id="yatoon-profile-phone-badge" class="yatoon-phone-verify-badge" style="display:none"><?php esc_html_e( 'Verified', 'yatoon-menu-online-ordering' ); ?></div>
            </div>
            <button id="yatoon-profile-save" class="yatoon-auth-submit" type="button" style="margin-bottom:16px"><?php esc_html_e( 'Save changes', 'yatoon-menu-online-ordering' ); ?></button>

            <?php if (function_exists('yatoon_passkey_profile_section')) { yatoon_passkey_profile_section(); } ?>

            <!-- Address book -->
            <div class="yatoon-profile-section-title"><?php esc_html_e( 'Saved addresses', 'yatoon-menu-online-ordering' ); ?></div>
            <div id="yatoon-address-list"></div>
            <div class="yatoon-auth-2col" style="margin-top:8px">
              <div class="yatoon-auth-field"><label><?php esc_html_e( 'Label', 'yatoon-menu-online-ordering' ); ?></label><input id="yatoon-addr-label" type="text" placeholder="<?php echo esc_attr__( 'Home, Work…', 'yatoon-menu-online-ordering' ); ?>"></div>
              <div class="yatoon-auth-field"><label><?php esc_html_e( 'Address', 'yatoon-menu-online-ordering' ); ?></label><input id="yatoon-addr-value" type="text" placeholder="<?php esc_attr_e( '123 Main St', 'yatoon-menu-online-ordering' ); ?>"></div>
            </div>
            <button id="yatoon-addr-save" class="button" type="button"><?php esc_html_e( '+ Save address', 'yatoon-menu-online-ordering' ); ?></button>


          </div>
        </div>
      </div>
    </div>
    <?php
    return ob_get_clean();
}

function yatoon_kitchen_shortcode() {
    if (!yatoon_menu_can_manage_kitchen()) {
        yatoon_menu_frontend_assets();
        return '<p class="yatoon-kds-denied">' . esc_html__('Please log in with kitchen access to view this display.', 'yatoon-menu-online-ordering') . '</p>';
    }
    yatoon_menu_frontend_assets();
    wp_enqueue_style('yatoon-kitchen', YATOON_MENU_URL . 'assets/css/kitchen.css', ['yatoon-menu'], filemtime(YATOON_MENU_PATH . 'assets/css/kitchen.css'));

    wp_localize_script('yatoon-menu', 'yatoonKitchenData', [
        'ajaxUrl' => admin_url('admin-ajax.php'),
        'nonce'   => wp_create_nonce('yatoon_admin_nonce'),
        'languageContext' => function_exists('yatoon_is_kitchen_screen_request') && yatoon_is_kitchen_screen_request(),
    ]);

    ob_start();
    ?>
    <?php yatoon_workflow_ops_bar(); ?><div id="yk-wrap" class="yk2"><div class="yatoon-practice-host" aria-live="polite"></div>
      <header class="yk-top">
        <div class="yk-brand">
          <span class="yk-kicker"><?php esc_html_e( 'Live Kitchen', 'yatoon-menu-online-ordering' ); ?></span>
          <strong class="yk-clock" id="yk-clock" aria-hidden="true"></strong>
        </div>
        <div class="yk-tools">
          <?php if (function_exists('yatoon_is_kitchen_screen_request') && yatoon_is_kitchen_screen_request()) yatoon_kitchen_language_picker(); ?>
          <span class="yk-sync" id="yk-last-update" role="status"><?php esc_html_e( 'Updating...', 'yatoon-menu-online-ordering' ); ?></span>
          <label class="yk-toggle"><input type="checkbox" id="yk-auto-print"><span><?php esc_html_e( 'Auto print', 'yatoon-menu-online-ordering' ); ?></span></label>
          <button type="button" class="yk-tool" id="yk-sound" aria-pressed="false"><span class="yk-tool-ico" aria-hidden="true">&#128276;</span><span class="yk-tool-txt"><?php esc_html_e( 'Sound on', 'yatoon-menu-online-ordering' ); ?></span></button>
          <button type="button" class="yk-tool" id="yk-size" title="<?php echo esc_attr__( 'Text size', 'yatoon-menu-online-ordering' ); ?>"><span class="yk-tool-ico" aria-hidden="true">Aa</span><span class="yk-tool-txt"><?php esc_html_e( 'Text size', 'yatoon-menu-online-ordering' ); ?></span></button>
          <button type="button" class="yk-tool" id="yk-fullscreen"><span class="yk-tool-ico" aria-hidden="true">&#9974;</span><span class="yk-tool-txt"><?php esc_html_e( 'Full screen', 'yatoon-menu-online-ordering' ); ?></span></button>
          <?php if ( ! defined( 'YATOON_KDS_SCREEN' ) ) : ?><a class="yk-tool" href="<?php echo esc_url( yatoon_kitchen_screen_url() ); ?>" target="_blank" rel="noopener"><span class="yk-tool-ico" aria-hidden="true">&#8599;</span><span class="yk-tool-txt"><?php esc_html_e( 'Kitchen screen', 'yatoon-menu-online-ordering' ); ?></span></a><?php endif; ?>
          <span class="yk-awake" id="yk-awake" hidden><?php esc_html_e( 'Screen stays on', 'yatoon-menu-online-ordering' ); ?></span>
        </div>
      </header>
      <div id="yk-columns" class="yk-lanes">
        <section class="yk-lane yk-lane-new" aria-labelledby="yk-title-new"><h2 id="yk-title-new"><span><?php esc_html_e( 'New', 'yatoon-menu-online-ordering' ); ?></span><strong id="yk-head-new" aria-live="polite">0</strong></h2><div class="yk-col" id="yk-col-new"></div></section>
        <section class="yk-lane yk-lane-preparing" aria-labelledby="yk-title-preparing"><h2 id="yk-title-preparing"><span><?php esc_html_e( 'Preparing', 'yatoon-menu-online-ordering' ); ?></span><strong id="yk-head-preparing" aria-live="polite">0</strong></h2><div class="yk-col" id="yk-col-preparing"></div></section>
        <section class="yk-lane yk-lane-ready" aria-labelledby="yk-title-ready"><h2 id="yk-title-ready"><span><?php esc_html_e( 'Ready', 'yatoon-menu-online-ordering' ); ?></span><strong id="yk-head-ready" aria-live="polite">0</strong></h2><div class="yk-col" id="yk-col-ready"></div></section>
      </div>
    </div>
    <?php

    yatoon_workflow_assets(false);
    wp_enqueue_script('yatoon-kitchen-workflow',YATOON_MENU_URL.'assets/js/kitchen-workflow.js',['yatoon-menu','yatoon-workflow','yatoon-restaurant-time'],filemtime(YATOON_MENU_PATH.'assets/js/kitchen-workflow.js'),true);
    wp_set_script_translations('yatoon-kitchen-workflow','yatoon-menu-online-ordering',YATOON_MENU_PATH.'languages');
    return ob_get_clean();
}

function yatoon_order_status_shortcode() {
    yatoon_menu_frontend_assets();
    ob_start();
    ?>
    <div class="yos" id="yos-wrap">
      <h2 class="yos-title"><?php esc_html_e( 'Track your order', 'yatoon-menu-online-ordering' ); ?></h2>
      <p class="yos-sub"><?php esc_html_e( 'Enter your order number and the email or phone number you used.', 'yatoon-menu-online-ordering' ); ?></p>
      <form class="yos-form" id="yos-form" novalidate>
        <div class="yos-field">
          <label for="yos-input"><?php esc_html_e( 'Order number', 'yatoon-menu-online-ordering' ); ?></label>
          <input id="yos-input" type="text" autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="e.g. A1001">
        </div>
        <div class="yos-field">
          <label for="yos-contact"><?php esc_html_e( 'Email or phone', 'yatoon-menu-online-ordering' ); ?></label>
          <input id="yos-contact" type="text" autocomplete="email" placeholder="<?php echo esc_attr__( 'Used when you ordered', 'yatoon-menu-online-ordering' ); ?>">
        </div>
        <button id="yos-btn" class="yos-btn" type="submit"><?php esc_html_e( 'Track order', 'yatoon-menu-online-ordering' ); ?></button>
      </form>
      <div id="yos-result" class="yos-result" aria-live="polite"></div>
    </div>
    <?php

    wp_enqueue_script( 'yatoon-order-status', YATOON_MENU_URL . 'assets/js/order-status.js', array( 'yatoon-menu', 'wp-i18n' ), filemtime( YATOON_MENU_PATH . 'assets/js/order-status.js' ), true );
    wp_set_script_translations( 'yatoon-order-status', 'yatoon-menu-online-ordering', YATOON_MENU_PATH . 'languages' );

    return ob_get_clean();
}

function yatoon_reservations_shortcode() {
    yatoon_menu_frontend_assets();
    $locations = yatoon_parse_locations();
    $slots = array_filter(array_map('trim', explode(',', (string) yatoon_setting('reservation_slots', '17:00,17:30,18:00,18:30,19:00,19:30,20:00'))));
    $max_party = max(1, (int) yatoon_setting('reservation_max_party', 12));
    ob_start();
    ?>
    <div class="yatoon-reservation-wrap" id="yatoon-reservation-wrap">
      <h2><?php esc_html_e( 'Reserve a table', 'yatoon-menu-online-ordering' ); ?></h2>
      <p class="yr-sub"><?php esc_html_e( 'Send a request and we will confirm it by phone or email.', 'yatoon-menu-online-ordering' ); ?></p>
      <form class="yr-form" id="yr-form" novalidate>
        <div class="yatoon-res-grid">
          <div class="yr-field yr-wide"><label for="yr-name"><?php esc_html_e( 'Name', 'yatoon-menu-online-ordering' ); ?></label><input id="yr-name" type="text" autocomplete="name" required></div>
          <div class="yr-field"><label for="yr-phone"><?php esc_html_e( 'Phone', 'yatoon-menu-online-ordering' ); ?></label><input id="yr-phone" type="tel" autocomplete="tel" inputmode="tel" required></div>
          <div class="yr-field"><label for="yr-email"><?php esc_html_e( 'Email', 'yatoon-menu-online-ordering' ); ?> <em><?php esc_html_e( '(optional)', 'yatoon-menu-online-ordering' ); ?></em></label><input id="yr-email" type="email" autocomplete="email"></div>
          <div class="yr-field"><label for="yr-party"><?php esc_html_e( 'Guests', 'yatoon-menu-online-ordering' ); ?></label><input id="yr-party" type="number" min="1" max="<?php echo esc_attr($max_party); ?>" value="2" inputmode="numeric" required></div>
          <div class="yr-field"><label for="yr-date"><?php esc_html_e( 'Date', 'yatoon-menu-online-ordering' ); ?></label><input id="yr-date" type="date" min="<?php echo esc_attr(wp_date('Y-m-d')); ?>" required></div>
          <div class="yr-field"><label for="yr-time"><?php echo esc_html( yatoon_restaurant_timezone_notice() ); ?></label>
            <select id="yr-time" required>
              <?php foreach ($slots as $slot) : ?><option value="<?php echo esc_attr($slot); ?>"><?php echo esc_html($slot); ?></option><?php endforeach; ?>
            </select>
          </div>
          <?php if (count($locations) > 1) : ?>
          <div class="yr-field"><label for="yr-location"><?php esc_html_e( 'Location', 'yatoon-menu-online-ordering' ); ?></label>
            <select id="yr-location">
              <?php foreach ($locations as $loc) : ?><option value="<?php echo esc_attr($loc['key']); ?>"><?php echo esc_html($loc['name']); ?></option><?php endforeach; ?>
            </select>
          </div>
          <?php else : ?>
          <input id="yr-location" type="hidden" value="<?php echo esc_attr($locations[0]['key'] ?? ''); ?>">
          <?php endif; ?>
          <div class="yr-field yr-wide"><label for="yr-notes"><?php esc_html_e( 'Notes', 'yatoon-menu-online-ordering' ); ?> <em><?php esc_html_e( '(optional)', 'yatoon-menu-online-ordering' ); ?></em></label><textarea id="yr-notes" rows="3" placeholder="<?php echo esc_attr__( 'Allergies, high chair, special occasion…', 'yatoon-menu-online-ordering' ); ?>"></textarea></div>
        </div>
        <button id="yr-submit" class="yr-btn" type="submit"><?php esc_html_e( 'Request reservation', 'yatoon-menu-online-ordering' ); ?></button>
        <div id="yr-status" class="yr-status" role="status" aria-live="polite"></div>
      </form>
    </div>
    <?php
    wp_enqueue_script( 'yatoon-reservations', YATOON_MENU_URL . 'assets/js/reservations.js', array( 'yatoon-menu', 'wp-i18n' ), filemtime( YATOON_MENU_PATH . 'assets/js/reservations.js' ), true );
    wp_set_script_translations( 'yatoon-reservations', 'yatoon-menu-online-ordering', YATOON_MENU_PATH . 'languages' );
    return ob_get_clean();
}


/** Address of the theme-free kitchen screen (full-screen board for a tablet or wall display). */
function yatoon_kitchen_screen_url() {
    return add_query_arg( 'yatoon_kds', '1', home_url( '/' ) );
}

/**
 * Serve the kitchen board without the site theme: no header, footer or sidebars, so a tablet shows nothing but the board.
 * Access is limited to signed-in staff with kitchen permission; everyone else is sent to the login form.
 */
add_action( 'template_redirect', function () {
    if ( ! isset( $_GET['yatoon_kds'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only route flag; capability is checked below.
        return;
    }
    if ( ! is_user_logged_in() ) {
        wp_safe_redirect( wp_login_url( yatoon_kitchen_screen_url() ) );
        exit;
    }
    if ( ! function_exists( 'yatoon_menu_can_manage_kitchen' ) || ! yatoon_menu_can_manage_kitchen() ) {
        wp_die( esc_html__( 'You need kitchen access to view this screen.', 'yatoon-menu-online-ordering' ), '', array( 'response' => 403 ) );
    }
    if ( ! defined( 'YATOON_KDS_SCREEN' ) ) { define( 'YATOON_KDS_SCREEN', true ); }
    nocache_headers();
    add_filter( 'show_admin_bar', '__return_false' );
    $board = do_shortcode( '[yatoon_kitchen]' );
    ?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex,nofollow">
<title><?php echo esc_html( sprintf( /* translators: %s: site name */ __( 'Kitchen – %s', 'yatoon-menu-online-ordering' ), get_bloginfo( 'name' ) ) ); ?></title>
<?php wp_head(); ?>
</head>
<body class="yatoon-kds-screen">
<?php echo $board; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Markup is produced by the escaped kitchen shortcode. ?>
<?php wp_footer(); ?>
</body>
</html>
<?php
    exit;
}, 1 );
