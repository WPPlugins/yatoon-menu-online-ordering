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
function yatoon_menu_page_needs_assets() {
    $needs = false;
    if (is_singular()) {
        $post = get_queried_object();
        if ($post instanceof WP_Post) {
            foreach (['yatoon_menu', 'yatoon_order_status', 'yatoon_kitchen', 'yatoon_reservations'] as $tag) {
                if (has_shortcode((string) $post->post_content, $tag)) {
                    $needs = true;
                    break;
                }
            }
            if (!$needs) {
                // Page builders such as Elementor keep shortcodes in post meta.
                foreach (get_post_meta($post->ID) as $values) {
                    foreach ((array) $values as $value) {
                        if (is_string($value) && strpos($value, '[yatoon_') !== false) {
                            $needs = true;
                            break 2;
                        }
                    }
                }
            }
        }
    }
    return (bool) apply_filters('yatoon_menu_load_assets', $needs);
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
    $value = number_format((float)$amount,yatoon_currency_decimals());
    return yatoon_setting('currency_position','left') === 'right' ? $value.$symbol : $symbol.$value;
}

function yatoon_frontend_text_setting($key, $default) {
    $value = trim((string) yatoon_setting($key, $default));
    return $value === '' ? $default : $value;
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
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    $menu_css_file = YATOON_MENU_PATH . 'assets/css/menu.css';
    $menu_js_file  = YATOON_MENU_PATH . 'assets/js/menu.js';
    $menu_css_ver  = file_exists($menu_css_file) ? YATOON_MENU_VERSION . '.' . filemtime($menu_css_file) : YATOON_MENU_VERSION;
    $menu_js_ver   = file_exists($menu_js_file) ? YATOON_MENU_VERSION . '.' . filemtime($menu_js_file) : YATOON_MENU_VERSION;
    wp_enqueue_style('yatoon-menu', YATOON_MENU_URL . 'assets/css/menu.css', [], $menu_css_ver);

    $stripe_publishable_key = '';
    $script_dependencies = ['jquery'];
    $google_login_client_id = trim((string) yatoon_setting('google_login_client_id', ''));
    $facebook_login_app_id  = trim((string) yatoon_setting('facebook_login_app_id', ''));
    $apple_login_client_id  = trim((string) yatoon_setting('apple_login_client_id', ''));
    $accounts_enabled       = (int) yatoon_setting('customer_accounts_enabled', 1) === 1 || (int) yatoon_setting('require_login_checkout', 0) === 1;
    if ($google_login_client_id !== '') {
        wp_enqueue_script('google-identity-services', 'https://accounts.google.com/gsi/client', [], YATOON_MENU_VERSION, true);
        $script_dependencies[] = 'google-identity-services';
    }
    if ($apple_login_client_id !== '') {
        wp_enqueue_script('apple-signin-js', 'https://appleid.cdn-apple.com/appleauth/static/jsapi/appleid/1/en_US/appleid.auth.js', [], YATOON_MENU_VERSION, true);
        $script_dependencies[] = 'apple-signin-js';
    }

    wp_enqueue_script('yatoon-menu', YATOON_MENU_URL . 'assets/js/menu.js', $script_dependencies, $menu_js_ver, true);

    $fulfillment = [];
    foreach (yatoon_enabled_fulfillment_types() as $type) {
        $fulfillment[$type] = yatoon_fulfillment_label($type);
    }

    $table_label = isset($_GET['yatoon_table']) ? sanitize_text_field(wp_unslash($_GET['yatoon_table'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public QR table label only pre-fills the checkout form.

    $closed_message = yatoon_closed_message_for_today();

    wp_localize_script('yatoon-menu', 'yatoonMenu', [
        'ajaxurl'           => admin_url('admin-ajax.php'),
        'nonce'             => wp_create_nonce('yatoon_order_nonce'),
        'nonceTs'           => time(),
        'bot'               => function_exists('yatoon_bot_public_config') ? yatoon_bot_public_config() : ['provider' => '', 'siteKey' => ''],
        'orderStatusNonce'  => wp_create_nonce('yatoon_order_status_nonce'),
        'ordering_enabled'  => (int) yatoon_setting('ordering_enabled', 0),
        'ordering_paused'   => (int) (yatoon_setting('ordering_paused', 0) || $closed_message !== ''),
        'pause_message'     => $closed_message !== '' ? $closed_message : yatoon_setting('ordering_pause_message', 'Online ordering is temporarily paused. Please try again later.'),
        'otp_enabled'       => (int) yatoon_setting('sms_enabled', 0),
        'tax_rate'          => (float) yatoon_setting('tax_rate', 0),
        'service_fee'       => (float) yatoon_setting('service_fee', 0),
        'delivery_fee'      => (float) yatoon_setting('delivery_fee', 0),
        'currency'          => [
            'symbol'   => yatoon_setting('currency_symbol', '$'),
            'position' => yatoon_setting('currency_position', 'left'),
            'decimals' => yatoon_currency_decimals(),
            'code'     => strtoupper((string) yatoon_setting('currency_code', 'USD')),
        ],
        'prep_time_minutes' => (int) yatoon_setting('prep_time_minutes', 20),
        'prep_extra_unique_minutes' => (int) yatoon_setting('prep_extra_unique_minutes', 20),
        'prep_extra_same_minutes' => (int) yatoon_setting('prep_extra_same_minutes', 10),
        'allow_scheduled'   => (int) yatoon_setting('allow_scheduled_orders', 1),
        'schedule_interval' => (int) yatoon_setting('schedule_interval_minutes', 15),
        'schedule_max_days' => (int) yatoon_setting('schedule_max_days', 7),
        'ordering_start_time' => yatoon_setting('ordering_start_time', ''),
        'ordering_end_time' => yatoon_setting('ordering_end_time', ''),
        'special_instructions' => (int) yatoon_setting('special_instructions_enabled', 1),
        'fulfillment'       => $fulfillment,
        'table_label'       => $table_label,
        'location_key'      => yatoon_current_location_key(),
        'account_enabled'   => $accounts_enabled ? 1 : 0,
        'require_login_checkout' => (int) yatoon_setting('require_login_checkout', 0),
        'google_client_id'  => $google_login_client_id,
        'facebook_app_id'   => $facebook_login_app_id,
        'apple_client_id'   => $apple_login_client_id,
        'apple_redirect_uri'=> home_url('/'),
        'ai'                => [
            'helperEnabled' => get_option('yatoon_menu_ai_helper_enabled', '1') === '1',
            'available'     => function_exists('yatoon_menu_ai_text_available') ? yatoon_menu_ai_text_available() : false,
            'status'        => function_exists('yatoon_menu_ai_status_message') ? yatoon_menu_ai_status_message() : __('AI requires WordPress 7.0 or newer.', 'yatoon-menu-online-ordering'),
        ],
        'tip_options'       => [
            (float) yatoon_setting('tip_option_1', 15),
            (float) yatoon_setting('tip_option_2', 18),
            (float) yatoon_setting('tip_option_3', 20),
        ],
        'texts'             => [
            'add'         => yatoon_setting('text_add_btn', 'Add {qty} to order - ${total}'),
            'view'        => yatoon_setting('text_view_order', 'View Order'),
            'checkout'    => yatoon_frontend_text_setting('text_checkout_btn', 'Proceed to Checkout'),
            'place'       => yatoon_frontend_text_setting('text_place_order', 'Place Order'),
            'pickup'      => yatoon_setting('text_pickup_notice', 'Pickup is available for this order.'),
            'featured'    => yatoon_setting('text_featured_title', 'Featured Items'),
            'search'      => yatoon_setting('text_search_placeholder', 'Search menu...'),
        ],
        'auth'              => yatoon_auth_payload(),
    ]);

    $template       = yatoon_menu_template_key();
    $active_tab_bg  = sanitize_hex_color(yatoon_setting('tab_active_bg', '#111111')) ?: '#111111';
    $active_tab_fg  = yatoon_frontend_contrast_color($active_tab_bg);
    $css = "
    #yatoon-wrap {
        --yatoon-accent: " . $active_tab_bg . ";
        --yatoon-accent-contrast: " . $active_tab_fg . ";
    }
    #yatoon-wrap .yatoon-cat-nav { background: " . sanitize_hex_color(yatoon_setting('nav_bg', '#ffffff')) . " !important; }
    #yatoon-wrap .yatoon-cat-tab { font-size: " . (int) yatoon_setting('tab_fontsize', 14) . "px !important; color: " . sanitize_hex_color(yatoon_setting('tab_color', '#666666')) . " !important; }
    #yatoon-wrap .yatoon-cat-tab.active { color: " . $active_tab_fg . " !important; background: " . $active_tab_bg . " !important; border-color: " . $active_tab_bg . " !important; border-bottom-color: " . $active_tab_bg . " !important; }
    #yatoon-wrap .yatoon-section-title { color: " . sanitize_hex_color(yatoon_setting('heading_color', '#111111')) . " !important; border-bottom-color: " . sanitize_hex_color(yatoon_setting('heading_line', '#ebebeb')) . " !important; }
    #yatoon-wrap .yatoon-item-price { color: " . sanitize_hex_color(yatoon_setting('price_color', '#111111')) . " !important; }
    .yatoon-modal-add-btn, .yatoon-checkout-btn, .yatoon-fab-checkout { background: " . sanitize_hex_color(yatoon_setting('btn_bg', '#111111')) . " !important; color: " . sanitize_hex_color(yatoon_setting('btn_color', '#ffffff')) . " !important; border-radius: " . (int) yatoon_setting('btn_radius', 999) . "px !important; }
    ";

    // Menu layout override
    $menu_layout = yatoon_setting('menu_layout', 'single');
    if ($menu_layout === 'single') {
        $css .= "
    #yatoon-wrap .yatoon-items-list { display: flex !important; flex-direction: column !important; grid-template-columns: unset !important; }
        ";
    } elseif ($menu_layout === 'auto2') {
        $css .= "
    #yatoon-wrap .yatoon-items-list { display: grid !important; grid-template-columns: repeat(2, 1fr) !important; gap: 12px !important; }
    @media (max-width: 640px) { #yatoon-wrap .yatoon-items-list { grid-template-columns: 1fr !important; } }
        ";
    }
    // auto3 = default plugin behaviour, no override needed
    $css .= yatoon_menu_template_css($template);
    $css .= "
    #yatoon-wrap .yatoon-cat-tab.active,
    #yatoon-wrap .yatoon-cat-tab.active:hover,
    #yatoon-wrap .yatoon-mobile-cat-pill.active,
    #yatoon-wrap .yatoon-mobile-cat-pill.active:hover {
        color: " . $active_tab_fg . " !important;
        background: " . $active_tab_bg . " !important;
        border-color: " . $active_tab_bg . " !important;
    }
    ";
    wp_add_inline_style('yatoon-menu', $css);
    do_action('yatoon_menu_assets_enqueued');
}

function yatoon_menu_shortcode() {
    yatoon_menu_frontend_assets();
    if (isset($_GET['order']) && sanitize_text_field(wp_unslash($_GET['order'])) !== '') { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public order tracker reads signed tracking parameters.
        return yatoon_order_status_shortcode();
    }

    $items        = yatoon_get_menu_items();
    $featured     = array_slice(yatoon_get_featured_items(), 0, 10);
    $ordering     = (bool) yatoon_setting('ordering_enabled', 0);
    $closed_msg   = yatoon_closed_message_for_today();
    $paused       = (bool) yatoon_setting('ordering_paused', 0) || $closed_msg !== '';
    $accounts     = (bool) yatoon_setting('customer_accounts_enabled', 1) || (int) yatoon_setting('require_login_checkout', 0) === 1;
    $restaurant   = yatoon_setting('restaurant_name', 'Your Restaurant');
    $business     = yatoon_setting('business_hours', '');
    $show_hours   = (bool) yatoon_setting('show_hours', 1);
    $banner_text  = yatoon_setting('text_banner', 'Order for Pickup');
    $search_ph    = yatoon_setting('text_search_placeholder', 'Search menu...');
    $pickup_text  = yatoon_setting('text_pickup_notice', 'Pickup is available for this order.');
    $sms_enabled  = (bool) yatoon_setting('sms_enabled', 0);
    $hero_enabled = (bool) yatoon_setting('hero_enabled', 0);
    $hero_tag     = yatoon_setting('hero_tag', '');
    $hero_title   = yatoon_setting('hero_title', '');
    $hero_sub     = yatoon_setting('hero_subtitle', '');
    $hero_btn     = yatoon_setting('hero_btn_label', 'Order now');
    $hero_bg      = sanitize_hex_color(yatoon_setting('hero_bg', '#111111')) ?: '#111111';
    $locations    = yatoon_parse_locations();
    $active_loc   = yatoon_get_location();

    $grouped = [];
    foreach ($items as $item) {
        $grouped[$item->category ?: 'Menu'][] = $item;
    }

    ob_start();
    ?>
    <?php $template = yatoon_menu_template_key(); ?>
    <div class="yatoon-wrap yatoon-template-<?php echo esc_attr($template); ?> yatoon-template-<?php echo esc_attr($template); ?>-ui" id="yatoon-wrap">
      <div class="yatoon-app-topbar">
        <div class="yatoon-app-brand">
          <span class="yatoon-app-mark" aria-hidden="true">
            <svg viewBox="0 0 24 24" focusable="false"><path d="M4 16h16"></path><path d="M6 16a6 6 0 0 1 12 0"></path><path d="M12 8V6"></path><path d="M4 19h16"></path></svg>
          </span>
          <div class="yatoon-app-title">
            <span class="yatoon-app-kicker"><?php echo $ordering ? esc_html('Order online') : esc_html('Menu'); ?></span>
            <strong><?php echo esc_html($restaurant); ?></strong>
          </div>
        </div>
        <?php if ($ordering) : ?>
        <div class="yatoon-app-chip <?php echo $paused ? 'is-paused' : 'is-open'; ?>">
          <?php echo $paused ? esc_html('Paused') : esc_html('Open'); ?>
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

      <?php if (($ordering && $banner_text) || ($show_hours && $business)) : ?>
      <div class="yatoon-menu-header">
        <?php if ($show_hours && $business) : ?>
        <div class="yatoon-biz-hours"><?php echo esc_html($business); ?></div>
        <?php endif; ?>
        <?php if ($ordering && $banner_text) : ?>
        <div class="yatoon-pickup-banner">
          <span class="yatoon-banner-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" focusable="false"><path d="M6.5 8.5h11l-1 11h-9l-1-11Z"></path><path d="M9 8.5v-2a3 3 0 0 1 6 0v2"></path></svg>
          </span>
          <span class="yatoon-banner-text"><?php echo esc_html($banner_text); ?></span>
        </div>
        <?php endif; ?>
        <?php if ($ordering) : ?>
        <div class="yatoon-ordering-status <?php echo $paused ? 'is-paused' : 'is-open'; ?>">
          <span><?php echo $paused ? esc_html($closed_msg !== '' ? $closed_msg : yatoon_setting('ordering_pause_message', 'Online ordering is temporarily paused. Please try again later.')) : esc_html('Accepting orders'); ?></span>
          <?php if (!$paused) : ?><strong id="yatoon-asap-estimate"><?php echo esc_html('ASAP ~' . max(5, (int) yatoon_setting('prep_time_minutes', 20)) . ' min'); ?></strong><?php endif; ?>
        </div>
        <?php if (!$paused) : ?>
        <div class="yatoon-trust-row" aria-label="Ordering benefits">
          <span>Direct restaurant ordering</span>
          <span><?php echo (function_exists('yatoon_get_stripe_publishable_key') && yatoon_get_stripe_publishable_key()) || (function_exists('yatoon_square_enabled') && yatoon_square_enabled()) || (function_exists('yatoon_paypal_enabled') && yatoon_paypal_enabled()) ? 'Secure online payments' : 'Pay at the restaurant'; ?></span>
          <span>Order updates available</span>
        </div>
        <?php endif; ?>
        <?php endif; ?>
      </div>
      <?php endif; ?>

      <?php if (!empty($featured)) : ?>
      <div class="yatoon-featured-wrap" id="yatoon-featured-wrap">
        <div class="yatoon-featured-header">
          <h3 class="yatoon-featured-title"><?php echo esc_html(yatoon_frontend_text_setting('text_featured_title', 'Featured Items')); ?></h3>
          <div class="yatoon-featured-arrows">
            <button class="yatoon-feat-arrow" id="yatoon-feat-prev" type="button" aria-label="Previous featured item">&lsaquo;</button>
            <button class="yatoon-feat-arrow" id="yatoon-feat-next" type="button" aria-label="Next featured item">&rsaquo;</button>
          </div>
        </div>
        <div class="yatoon-featured-track" id="yatoon-featured-track">
          <?php foreach ($featured as $featured_index => $item) : ?>
            <?php echo yatoon_render_menu_card($item, $ordering, true, $featured_index === 0); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Renderer escapes each dynamic field before returning markup. ?>
          <?php endforeach; ?>
        </div>
      </div>
      <?php endif; ?>

      <div class="yatoon-search-wrap">
        <?php if (count($locations) > 1) : ?>
        <div class="yatoon-location-switcher">
          <?php foreach ($locations as $loc) : ?>
            <a class="<?php echo $loc['key'] === $active_loc['key'] ? 'active' : ''; ?>" href="<?php echo esc_url(add_query_arg('yatoon_location', $loc['key'])); ?>"><?php echo esc_html($loc['name']); ?></a>
          <?php endforeach; ?>
        </div>
        <?php elseif (!empty($active_loc['hours']) || !empty($active_loc['address'])) : ?>
        <div class="yatoon-location-note"><?php echo esc_html(trim(($active_loc['name'] ?? '') . ' ' . ($active_loc['hours'] ? '- ' . $active_loc['hours'] : ''))); ?></div>
        <?php endif; ?>
        <form class="yatoon-search-box" role="search" autocomplete="off" data-form-type="other">
          <span class="yatoon-search-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" focusable="false"><circle cx="11" cy="11" r="6"></circle><path d="m16 16 4 4"></path></svg>
          </span>
          <input type="search" id="yatoon-search" aria-label="Search menu" name="yatoon_menu_filter_<?php echo esc_attr(wp_rand(1000, 9999)); ?>" class="yatoon-search-input" placeholder="<?php echo esc_attr($search_ph); ?>" autocomplete="off" autocorrect="off" autocapitalize="none" spellcheck="false" inputmode="search" data-lpignore="true" data-form-type="other" data-1p-ignore="true" readonly>
          <button class="yatoon-search-clear" id="yatoon-search-clear" style="display:none" type="button" aria-label="Clear search">&times;</button>
        </form>
      </div>

      <?php if (get_option('yatoon_menu_ai_helper_enabled', '1') === '1') : ?>
        <?php
        $yatoon_menu_ai_available = function_exists('yatoon_menu_ai_text_available') && yatoon_menu_ai_text_available();
        $yatoon_menu_ai_status    = function_exists('yatoon_menu_ai_status_message') ? yatoon_menu_ai_status_message() : __('AI requires WordPress 7.0 or newer.', 'yatoon-menu-online-ordering');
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
          <textarea id="yatoon-ai-food-need" name="yatoon_ai_food_need_prompt" rows="2" autocomplete="off" autocorrect="off" autocapitalize="sentences" spellcheck="true" data-lpignore="true" data-form-type="other" data-1p-ignore="true" readonly placeholder="<?php echo esc_attr(sprintf(__('Example: something spicy under %s, good for sharing, no seafood', 'yatoon-menu-online-ordering'), yatoon_frontend_money(15))); ?>" <?php disabled(!$yatoon_menu_ai_available); ?>></textarea>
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

      <div class="yatoon-search-results" id="yatoon-search-results" style="display:none">
        <div class="yatoon-section-label">Search results</div>
        <div class="yatoon-items-list" id="yatoon-search-list"></div>
      </div>

      <?php if (count($grouped) > 1) : ?>
      <nav class="yatoon-cat-nav" id="yatoon-cat-nav">
        <button class="yatoon-cat-hamburger" id="yatoon-cat-hamburger" type="button" aria-label="Browse menu categories" aria-expanded="false" aria-controls="yatoon-cat-panel">
          <span class="yatoon-cat-menu-icon" aria-hidden="true"><span></span><span></span><span></span></span>
          <span class="yatoon-cat-hamburger-label" id="yatoon-cat-current">Full Menu</span>
          <span class="yatoon-cat-hamburger-arrow" aria-hidden="true">v</span>
        </button>
        <div class="yatoon-mobile-cat-strip" id="yatoon-mobile-cat-strip">
          <?php foreach ($grouped as $cat => $cat_items) : ?>
          <a class="yatoon-mobile-cat-pill" href="#<?php echo esc_attr('yatoon-sec-' . sanitize_title($cat)); ?>" data-target="<?php echo esc_attr('yatoon-sec-' . sanitize_title($cat)); ?>"><?php echo esc_html($cat); ?></a>
          <?php endforeach; ?>
        </div>
        <div class="yatoon-cat-nav-row" id="yatoon-cat-nav-row">
        <button class="yatoon-cat-nav-icon" id="yatoon-cat-nav-icon" type="button" aria-label="Open menu categories" aria-expanded="false" aria-controls="yatoon-cat-panel"><span class="yatoon-cat-menu-icon" aria-hidden="true"><span></span><span></span><span></span></span></button>
          <button class="yatoon-cat-arrow yatoon-cat-prev" id="yatoon-cat-prev" type="button" aria-label="Previous category">&lsaquo;</button>
          <div class="yatoon-cat-nav-inner" id="yatoon-cat-nav-inner">
            <?php foreach ($grouped as $cat => $cat_items) : ?>
            <a class="yatoon-cat-tab" href="#<?php echo esc_attr('yatoon-sec-' . sanitize_title($cat)); ?>" data-target="<?php echo esc_attr('yatoon-sec-' . sanitize_title($cat)); ?>"><?php echo esc_html($cat); ?></a>
            <?php endforeach; ?>
          </div>
          <button class="yatoon-cat-arrow yatoon-cat-next" id="yatoon-cat-next" type="button" aria-label="Next category">&rsaquo;</button>
        </div>
      </nav>
      <?php endif; ?>

      <div class="yatoon-menu-body" id="yatoon-menu-body">
        <?php foreach ($grouped as $cat => $cat_items) : ?>
        <section class="yatoon-section" id="<?php echo esc_attr('yatoon-sec-' . sanitize_title($cat)); ?>">
          <h2 class="yatoon-section-title"><?php echo esc_html($cat); ?></h2>
          <div class="yatoon-items-list">
            <?php foreach ($cat_items as $item) : ?>
              <?php echo yatoon_render_menu_card($item, $ordering); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Renderer escapes each dynamic field before returning markup. ?>
            <?php endforeach; ?>
          </div>
        </section>
        <?php endforeach; ?>
      </div>
    </div>

    <?php echo yatoon_render_cart_markup($ordering, $pickup_text, $restaurant); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Renderer only returns controlled markup with escaped dynamic values. ?>

    <?php if (count($grouped) > 1) : ?>
    <div id="yatoon-cat-panel" class="yatoon-cat-panel" style="display:none;" aria-hidden="true">
      <div class="yatoon-cat-panel-sheet">
        <div class="yatoon-cat-panel-head">
          <div>
            <div class="yatoon-cat-panel-title"><?php echo esc_html($restaurant); ?></div>
            <?php if ($business) : ?><div class="yatoon-cat-panel-subtitle"><?php echo esc_html($business); ?></div><?php endif; ?>
          </div>
          <button id="yatoon-cat-panel-close" class="yatoon-cat-panel-close" type="button" aria-label="Close categories">&times;</button>
        </div>
        <?php foreach ($grouped as $cat => $cat_items) : ?>
        <button class="yatoon-cat-panel-item" data-target="<?php echo esc_attr('yatoon-sec-' . sanitize_title($cat)); ?>" data-label="<?php echo esc_attr($cat); ?>" type="button">
          <span><?php echo esc_html($cat); ?></span>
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

    return ob_get_clean();
}

function yatoon_render_menu_card($item, $ordering, $featured = false, $priority = false) {
    $modifier_json = wp_json_encode($item->modifiers);
    $search        = strtolower($item->name . ' ' . $item->description . ' ' . $item->category);
    $sold_out      = $item->stock_qty === 0;
    $wrapper_class = $featured ? 'yatoon-feat-card' : 'yatoon-item';

    ob_start();
    ?>
    <div
      class="<?php echo esc_attr($wrapper_class); ?>"
      data-id="<?php echo esc_attr($item->id); ?>"
      data-name="<?php echo esc_attr($item->name); ?>"
      data-price="<?php echo esc_attr(number_format((float) $item->price, 2, '.', '')); ?>"
      data-desc="<?php echo esc_attr($item->description); ?>"
      data-img="<?php echo esc_attr($item->image_url); ?>"
      data-modifiers="<?php echo esc_attr($modifier_json); ?>"
      data-max="<?php echo esc_attr($item->max_per_order); ?>"
      data-stock="<?php echo esc_attr($item->stock_qty); ?>"
      <?php if (!$featured) : ?>data-search="<?php echo esc_attr($search); ?>"<?php endif; ?>
    >
      <?php if ($featured) : ?>
        <div class="yatoon-feat-img-wrap">
          <?php if ($item->image_url) : ?>
          <img src="<?php echo esc_url($item->image_url); ?>" alt="<?php echo esc_attr($item->name); ?>" class="yatoon-feat-img" width="360" height="240" loading="<?php echo $priority ? 'eager' : 'lazy'; ?>" <?php if ($priority) : ?>fetchpriority="high"<?php endif; ?>>
          <?php else : ?>
          <div class="yatoon-feat-img yatoon-feat-no-img">No image</div>
          <?php endif; ?>
          <?php if ($ordering && !$sold_out) : ?><button class="yatoon-feat-add" type="button" aria-label="Add <?php echo esc_attr($item->name); ?>">+</button><?php endif; ?>
        </div>
        <div class="yatoon-feat-name"><?php echo esc_html($item->name); ?></div>
        <div class="yatoon-feat-price"><?php echo esc_html(yatoon_frontend_money((float) $item->price)); ?></div>
      <?php else : ?>
        <div class="yatoon-item-info">
          <div class="yatoon-item-name-row">
            <div class="yatoon-item-name"><?php echo esc_html($item->name); ?></div>
            <?php if (!empty($item->tags)) : ?>
            <div class="yatoon-item-tags">
              <?php foreach ((array) $item->tags as $tag) : ?>
              <span class="yatoon-item-tag yatoon-tag-<?php echo esc_attr(strtolower(str_replace([' ', '-'], '_', $tag))); ?>"><?php echo esc_html(ucfirst($tag)); ?></span>
              <?php endforeach; ?>
            </div>
            <?php endif; ?>
          </div>
          <?php if ($item->description) : ?><div class="yatoon-item-desc"><?php echo esc_html(wp_trim_words($item->description, 18, '...')); ?></div><?php endif; ?>
          <div class="yatoon-item-price"><?php echo esc_html(yatoon_frontend_money((float) $item->price)); ?></div>
          <?php if ($sold_out) : ?><div class="yatoon-item-desc" style="color:#e53e3e">Sold out</div><?php endif; ?>
        </div>
        <div class="yatoon-item-img-wrap" style="position:relative">
          <?php if ($item->image_url) : ?>
          <img src="<?php echo esc_url($item->image_url); ?>" alt="<?php echo esc_attr($item->name); ?>" class="yatoon-item-img" width="160" height="120" loading="lazy">
          <?php endif; ?>
          <?php if ($ordering && !$sold_out) : ?><button class="yatoon-item-add-circle" aria-label="Add <?php echo esc_attr($item->name); ?>" type="button">+</button><?php endif; ?>
          <button class="yatoon-fav-btn" data-item-id="<?php echo esc_attr($item->id); ?>" aria-label="Favorite" title="Save to favorites" type="button" style="<?php echo is_user_logged_in() && !current_user_can('manage_options') ? '' : 'display:none'; ?>">&#9825;</button>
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
    $stripe_on = false;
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
        <button id="yatoon-modal-close" class="yatoon-modal-close" type="button" aria-label="Close item">&times;</button>
        <div id="yatoon-modal-img-wrap" class="yatoon-modal-img-wrap no-img"></div>
        <div class="yatoon-modal-content">
          <h3 id="yatoon-modal-name" class="yatoon-modal-name"></h3>
          <div id="yatoon-modal-price" class="yatoon-modal-price"></div>
          <div id="yatoon-modal-desc" class="yatoon-modal-desc"></div>
          <div id="yatoon-modal-modifiers"></div>
          <div id="yatoon-modal-special-wrap" style="display:none">
            <label class="yatoon-special-label">Special instructions <span class="yatoon-note">(optional)</span></label>
            <textarea id="yatoon-modal-special" class="yatoon-special-instructions" placeholder="e.g. No cilantro, extra sauce on the side..." maxlength="200"></textarea>
          </div>
          <div class="yatoon-modal-qty">
            <button id="yatoon-modal-minus" class="yatoon-qty-btn" type="button" aria-label="Decrease quantity">-</button>
            <span id="yatoon-modal-qty">1</span>
            <button id="yatoon-modal-plus" class="yatoon-qty-btn" type="button" aria-label="Increase quantity">+</button>
          </div>
        </div>
        <div class="yatoon-modal-footer">
          <button id="yatoon-modal-add-btn" class="yatoon-modal-add-btn" type="button">Add to order</button>
        </div>
      </div>
    </div>

    <div id="yatoon-cart-icon-wrap" class="yatoon-cart-icon-wrap" style="display:none">
      <button id="yatoon-cart-icon-btn" class="yatoon-account-btn" type="button" aria-label="View cart">
        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
          <circle cx="9" cy="20" r="1.5"></circle>
          <circle cx="18" cy="20" r="1.5"></circle>
          <path d="M3 4h2l2.4 11.2a2 2 0 0 0 2 1.6h7.9a2 2 0 0 0 1.9-1.4L21 8H7"></path>
        </svg>
        <span class="yatoon-cart-icon-copy">
          <strong id="yatoon-cart-icon-items">0 items</strong>
          <small id="yatoon-cart-icon-total"><?php echo esc_html(yatoon_frontend_money(0)); ?></small>
        </span>
      </button>
    </div>

    <div id="yatoon-fab" class="yatoon-fab" style="display:none" role="group" aria-label="Current order">
      <button class="yatoon-fab-cart" type="button" aria-label="View cart">
        <span class="yatoon-fab-icon" aria-hidden="true">
          <svg viewBox="0 0 24 24" focusable="false">
            <circle cx="9" cy="20" r="1.6"></circle>
            <circle cx="18" cy="20" r="1.6"></circle>
            <path d="M3 4h2l2.4 11.2a2 2 0 0 0 2 1.6h7.9a2 2 0 0 0 1.9-1.4L21 8H7"></path>
          </svg>
          <span id="yatoon-fab-count" class="yatoon-fab-count">0</span>
        </span>
        <span class="yatoon-fab-copy">
          <strong id="yatoon-fab-items">0 items</strong>
          <small id="yatoon-fab-subtitle">Tap cart</small>
        </span>
      </button>
      <button id="yatoon-fab-checkout" class="yatoon-fab-checkout" type="button" disabled>
        <span><?php echo esc_html(yatoon_setting('text_bottom_checkout_btn', 'Checkout')); ?></span>
        <span id="yatoon-fab-total"><?php echo esc_html(yatoon_frontend_money(0)); ?></span>
      </button>
    </div>

    <div id="yatoon-backdrop" class="yatoon-backdrop"></div>
    <aside id="yatoon-drawer" class="yatoon-drawer" role="dialog" aria-modal="true" aria-labelledby="yatoon-drawer-title" aria-hidden="true">
      <div class="yatoon-drawer-head">
        <h3 id="yatoon-drawer-title">Your order</h3>
        <div class="yatoon-drawer-head-actions">
          <button id="yatoon-clear-cart" type="button" class="yatoon-clear-cart-btn" aria-label="Clear cart" style="display:none">Clear all</button>
          <button id="yatoon-drawer-close" type="button" aria-label="Close order">&times;</button>
        </div>
      </div>
      <div id="yatoon-drawer-body" class="yatoon-drawer-body"></div>
      <div class="yatoon-drawer-foot">
        <div class="yatoon-drawer-total"><span>Total</span><span id="yatoon-drawer-total"><?php echo esc_html(yatoon_frontend_money(0)); ?></span></div>
        <button id="yatoon-checkout-btn" class="yatoon-checkout-btn" type="button" disabled><?php echo esc_html(yatoon_frontend_text_setting('text_checkout_btn', 'Proceed to Checkout')); ?></button>
      </div>
    </aside>

    <div id="yatoon-confirm-overlay" class="yatoon-confirm-overlay" aria-hidden="true">
      <div class="yatoon-confirm-sheet" role="dialog" aria-modal="true" aria-labelledby="yatoon-confirm-title">
        <div class="yatoon-confirm-grabber" aria-hidden="true"></div>
        <div class="yatoon-confirm-icon" aria-hidden="true">!</div>
        <h3 id="yatoon-confirm-title">Clear order?</h3>
        <p id="yatoon-confirm-message">This will remove all items from your cart.</p>
        <div class="yatoon-confirm-actions">
          <button id="yatoon-confirm-cancel" class="yatoon-confirm-secondary" type="button">Keep order</button>
          <button id="yatoon-confirm-ok" class="yatoon-confirm-danger" type="button">Clear all</button>
        </div>
      </div>
    </div>

    <div id="yatoon-checkout-overlay" class="yatoon-checkout-overlay" aria-hidden="true">
      <div class="yatoon-checkout-sheet" role="dialog" aria-modal="true" aria-labelledby="yatoon-checkout-title">
        <button id="yatoon-checkout-close" class="yatoon-modal-close" type="button" aria-label="Close checkout">&times;</button>
        <h2 id="yatoon-checkout-title">Checkout</h2>
        <div class="yatoon-checkout-steps" aria-hidden="true">
          <span class="is-active">Service</span>
          <span>Details</span>
          <span>Pay</span>
        </div>
        <?php if ($pickup_text) : ?><div class="yatoon-pickup-notice"><?php echo esc_html($pickup_text); ?></div><?php endif; ?>
        <div id="yatoon-checkout-alert" class="yatoon-checkout-alert" role="alert" style="display:none"></div>
        <?php if ($accounts) : ?>
        <div id="yatoon-checkout-auth-prompt" class="yatoon-checkout-auth-prompt" style="display:none">
          <div>
            <strong><?php echo esc_html('Sign in required'); ?></strong>
            <p><?php echo esc_html('Please sign in or create an account before placing this order.'); ?></p>
          </div>
          <div class="yatoon-checkout-auth-actions">
            <button id="yatoon-checkout-signin-btn" class="yatoon-auth-mini-primary" type="button">Sign in</button>
          </div>
        </div>
        <?php endif; ?>
        <div id="yatoon-order-review" class="yatoon-order-review"></div>
        <button id="yatoon-edit-cart-btn" class="yatoon-edit-cart-btn" type="button">Edit cart</button>
        <div class="yatoon-form-row" id="yatoon-fulfillment-section">
          <label>How would you like to get it?</label>
          <div class="yatoon-time-row" id="yatoon-fulfillment-row"></div>
        </div>
        <div class="yatoon-form-row">
          <label>When?</label>
          <div class="yatoon-time-row">
            <label class="yatoon-time-opt"><input type="radio" name="yt_pickup_mode" value="asap" checked><span>ASAP</span></label>
            <label class="yatoon-time-opt"><input type="radio" name="yt_pickup_mode" value="later"><span>Schedule</span></label>
          </div>
        </div>
        <div class="yatoon-form-row" id="yatoon-time-row" style="display:none">
          <label for="yatoon-time-val">Requested time</label>
          <input id="yatoon-time-val" type="datetime-local">
        </div>
        <div class="yatoon-form-row" id="yatoon-delivery-row" style="display:none">
          <label for="yatoon-delivery-address">Delivery address</label>
          <textarea id="yatoon-delivery-address" rows="2" placeholder="Street, apt, buzzer, delivery notes"></textarea><label for="yatoon-delivery-postal">Postal / ZIP code</label><input id="yatoon-delivery-postal" type="text" autocomplete="postal-code" maxlength="16">
        </div>
        <div class="yatoon-form-row" id="yatoon-table-row" style="display:none">
          <label for="yatoon-table-label">Table / pickup spot</label>
          <input id="yatoon-table-label" type="text" placeholder="Table 12 / Parking Spot 3">
        </div>
        <div class="yatoon-form-row">
          <label for="yatoon-cust-name">Name *</label>
          <input id="yatoon-cust-name" type="text" placeholder="Your name" autocomplete="name" required>
        </div>
        <div class="yatoon-form-row">
          <label for="yatoon-cust-phone">Phone *</label>
          <div class="yatoon-phone-row">
            <input id="yatoon-cust-phone" type="tel" inputmode="tel" placeholder="Phone number" autocomplete="tel" required>
            
          </div>
          
        </div>
        <div class="yatoon-form-row">
          <label for="yatoon-cust-email">Email *</label>
          <input id="yatoon-cust-email" type="email" placeholder="Email address" autocomplete="email" required>
        </div>
        <button id="yatoon-checkout-more-toggle" class="yatoon-checkout-more-toggle" type="button" aria-expanded="false" aria-controls="yatoon-checkout-more">Coupons, tip, and notes</button>
        <div id="yatoon-checkout-more" class="yatoon-checkout-more">
        <div class="yatoon-form-row">
          <label for="yatoon-cust-notes">Order notes</label>
          <textarea id="yatoon-cust-notes" rows="2" placeholder="Allergies, utensils, special requests"></textarea>
        </div>
        
        <div class="yatoon-form-row">
          <label for="yatoon-coupon-code">Coupon code</label>
          <div class="yatoon-otp-input-row">
            <input id="yatoon-coupon-code" type="text" placeholder="Enter code">
            <button id="yatoon-coupon-apply" class="yatoon-otp-send-btn" type="button">Apply</button>
          </div>
          <div id="yatoon-coupon-status" style="font-size:12px;margin-top:6px;color:#888"></div>
        </div>
        </div>
        <div class="yatoon-order-review" id="yatoon-order-totals"></div>
        <div class="yatoon-form-row" id="yatoon-payment-section">
          <label>Payment</label>
          <div class="yatoon-time-row">
            <label class="yatoon-time-opt"><input type="radio" name="yatoon_payment" value="cash" checked><span>Pay at pickup</span></label>
            
            
            
          </div>
        </div>
        
        
        
        <div id="yatoon-bot-box" class="yatoon-bot-box" style="display:none"><div class="yatoon-bot-widget"></div></div>
        <div class="yatoon-hp" aria-hidden="true"><label>Website <input type="text" id="yatoon-hp-website" name="yt_website" tabindex="-1" autocomplete="off"></label></div>
        <button id="yatoon-place-btn" class="yatoon-checkout-btn" type="button"><?php echo esc_html(yatoon_frontend_text_setting('text_place_order', 'Place Order')); ?></button>
      </div>
    </div>

    <div id="yatoon-success-overlay" class="yatoon-success-overlay" style="display:none">
      <div class="yatoon-success-sheet">
        <div class="yatoon-success-icon">&check;</div>
        <h2>Order confirmed</h2>
        <p id="yatoon-success-msg"></p>
        <div class="yatoon-success-summary">
          <div><span>Order</span><strong id="yatoon-success-order">--</strong></div>
          <div><span>Pickup</span><strong id="yatoon-success-pickup">ASAP</strong></div>
          <div><span>Total</span><strong id="yatoon-success-total"><?php echo esc_html(yatoon_frontend_money(0)); ?></strong></div>
        </div>
        <div class="yatoon-pickup-reminder" id="yatoon-success-detail"><?php echo esc_html('Restaurant notified'); ?></div>
        <a id="yatoon-status-link" class="yatoon-status-link" href="#" style="display:none">Track order</a>
        <button id="yatoon-new-order-btn" class="yatoon-checkout-btn" type="button">Start a new order</button>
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
      <button id="yatoon-account-btn" class="yatoon-account-btn" type="button" aria-label="Account">
        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
          <circle cx="12" cy="8" r="4"></circle>
          <path d="M4 21a8 8 0 0 1 16 0"></path>
        </svg>
      </button>
    </div>
    <?php endif; ?>
    <div id="yatoon-auth-overlay" class="yatoon-auth-overlay">
      <div class="yatoon-auth-sheet">
        <button id="yatoon-auth-close" class="yatoon-auth-close" type="button" aria-label="Close account">&times;</button>
        <div id="yatoon-auth-guest">
          <div class="yatoon-auth-tabs">
            <button class="yatoon-auth-tab active" data-tab="login" type="button">Sign in</button>
            <button class="yatoon-auth-tab" data-tab="register" type="button">Create account</button>
          </div>
          <div id="yatoon-auth-msg" class="yatoon-auth-msg"></div>
          <div class="yatoon-auth-panel active" data-panel="login">
            <h3 class="yatoon-auth-title">Welcome back</h3>
            <p class="yatoon-auth-sub">Sign in to save favorites and reorder faster.</p>
            <?php if (trim((string) yatoon_setting('google_login_client_id', '')) !== '' || trim((string) yatoon_setting('facebook_login_app_id', '')) !== '' || trim((string) yatoon_setting('apple_login_client_id', '')) !== '') : ?>
            <div class="yatoon-social-login-list">
            <?php if (trim((string) yatoon_setting('google_login_client_id', '')) !== '') : ?>
            <div id="yatoon-google-login" class="yatoon-google-login"></div>
            <?php endif; ?>
            <?php if (trim((string) yatoon_setting('facebook_login_app_id', '')) !== '') : ?>
            <button id="yatoon-facebook-login" class="yatoon-social-login yatoon-facebook-login" type="button">Continue with Facebook</button>
            <?php endif; ?>
            <?php if (trim((string) yatoon_setting('apple_login_client_id', '')) !== '') : ?>
            <button id="yatoon-apple-login" class="yatoon-social-login yatoon-apple-login" type="button">Continue with Apple</button>
            <?php endif; ?>
            </div>
            <div class="yatoon-auth-divider"><span>or</span></div>
            <?php endif; ?>
            <div class="yatoon-auth-field"><label>Email</label><input id="yatoon-login-email" type="email"></div>
            <div class="yatoon-auth-field"><label>Password</label><input id="yatoon-login-password" type="password"></div>
            <button id="yatoon-login-submit" class="yatoon-auth-submit" type="button">Sign in</button><p><a href="<?php echo esc_url(wp_lostpassword_url()); ?>">Forgot password / verify email</a></p>
          </div>
          <div class="yatoon-auth-panel" data-panel="register">
            <h3 class="yatoon-auth-title">Create your account</h3>
            <p class="yatoon-auth-sub">Save favorites, see order history, and check out faster.</p>
            <?php if (trim((string) yatoon_setting('google_login_client_id', '')) !== '' || trim((string) yatoon_setting('facebook_login_app_id', '')) !== '' || trim((string) yatoon_setting('apple_login_client_id', '')) !== '') : ?>
            <div class="yatoon-social-login-list">
            <?php if (trim((string) yatoon_setting('google_login_client_id', '')) !== '') : ?>
            <div id="yatoon-google-register" class="yatoon-google-login"></div>
            <?php endif; ?>
            <?php if (trim((string) yatoon_setting('facebook_login_app_id', '')) !== '') : ?>
            <button id="yatoon-facebook-register" class="yatoon-social-login yatoon-facebook-login" type="button">Continue with Facebook</button>
            <?php endif; ?>
            <?php if (trim((string) yatoon_setting('apple_login_client_id', '')) !== '') : ?>
            <button id="yatoon-apple-register" class="yatoon-social-login yatoon-apple-login" type="button">Continue with Apple</button>
            <?php endif; ?>
            </div>
            <div class="yatoon-auth-divider"><span>or</span></div>
            <?php endif; ?>
            <div class="yatoon-auth-field"><label>Name</label><input id="yatoon-register-name" type="text"></div>
            <div class="yatoon-auth-field"><label>Email</label><input id="yatoon-register-email" type="email"></div>
            <div class="yatoon-auth-2col">
              <div class="yatoon-auth-field"><label>Phone</label><input id="yatoon-register-phone" type="text"></div>
              <div class="yatoon-auth-field"><label>Password</label><input id="yatoon-register-password" type="password"></div>
            </div>
            <button id="yatoon-register-submit" class="yatoon-auth-submit" type="button">Create account</button>
          </div>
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
            </div>
            <div class="yatoon-dash-stat-cols">
              <div class="yatoon-dash-stat-col"><span id="yatoon-stat-spend"><?php echo esc_html(yatoon_frontend_money(0)); ?></span><small>Spent</small></div>
              <div class="yatoon-dash-stat-col"><span id="yatoon-stat-orders">0</span><small>Orders</small></div>
              <div class="yatoon-dash-stat-col"><span id="yatoon-stat-favs">0</span><small>Saved</small></div>
            </div>
          </div>
          <!-- Tabs -->
          <div class="yatoon-dash-tabs">
            <button class="yatoon-dash-tab active" data-tab="orders" type="button">Orders</button>
            <button class="yatoon-dash-tab" data-tab="favorites" type="button">Favorites</button>
            <button class="yatoon-dash-tab" data-tab="profile" type="button">Profile</button>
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
              <label>Name</label>
              <input id="yatoon-profile-name" type="text" placeholder="Your name">
            </div>
            <div class="yatoon-auth-field">
              <label>Phone</label>
              <input id="yatoon-profile-phone" type="text" placeholder="Phone number">
              <div id="yatoon-profile-phone-badge" class="yatoon-phone-verify-badge" style="display:none">Verified</div>
            </div>
            <button id="yatoon-profile-save" class="yatoon-auth-submit" type="button" style="margin-bottom:16px">Save changes</button>

            <!-- Address book -->
            <div class="yatoon-profile-section-title">Saved addresses</div>
            <div id="yatoon-address-list"></div>
            <div class="yatoon-auth-2col" style="margin-top:8px">
              <div class="yatoon-auth-field"><label>Label</label><input id="yatoon-addr-label" type="text" placeholder="Home, Work…"></div>
              <div class="yatoon-auth-field"><label>Address</label><input id="yatoon-addr-value" type="text" placeholder="123 Main St"></div>
            </div>
            <button id="yatoon-addr-save" class="button" type="button">+ Save address</button>

            <button id="yatoon-logout-btn" class="yatoon-logout-btn" type="button" style="margin-top:20px">Log out</button>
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
        return '<p class="yatoon-kds-denied">Please log in with kitchen access to view this display.</p>';
    }
    yatoon_menu_frontend_assets();

    wp_localize_script('yatoon-menu', 'yatoonKitchenData', [
        'ajaxUrl' => admin_url('admin-ajax.php'),
        'nonce'   => wp_create_nonce('yatoon_admin_nonce'),
    ]);

    ob_start();
    ?>
    <div id="yk-wrap" class="yatoon-kds-wrap">
      <div class="yatoon-kds-topbar">
        <div>
          <span class="yatoon-kds-kicker">Live Kitchen</span>
          <h1>Kitchen Display</h1>
        </div>
        <div class="yatoon-kds-tools">
          <label class="yatoon-kds-toggle"><input type="checkbox" id="yk-auto-print"><span></span> Auto print</label>
          <div class="yatoon-kds-sync" id="yk-last-update">Updating...</div>
        </div>
      </div>
      <div class="yatoon-kds-metrics" aria-live="polite">
        <div><strong id="yk-count-new">0</strong><span>New</span></div>
        <div><strong id="yk-count-preparing">0</strong><span>Preparing</span></div>
        <div><strong id="yk-count-ready">0</strong><span>Ready</span></div>
      </div>
      <div id="yk-columns" class="yatoon-kds-columns">
        <section class="yatoon-kds-lane yatoon-kds-lane-new"><h3><span>New</span><strong id="yk-head-new">0</strong></h3><div id="yk-col-new"></div></section>
        <section class="yatoon-kds-lane yatoon-kds-lane-preparing"><h3><span>Preparing</span><strong id="yk-head-preparing">0</strong></h3><div id="yk-col-preparing"></div></section>
        <section class="yatoon-kds-lane yatoon-kds-lane-ready"><h3><span>Ready</span><strong id="yk-head-ready">0</strong></h3><div id="yk-col-ready"></div></section>
      </div>
    </div>
    <?php

    wp_add_inline_script('yatoon-menu', "
      (function(){
        if (!window.yatoonKitchenData) return;
        function esc(value) {
          var div = document.createElement('div');
          div.textContent = value == null ? '' : String(value);
          return div.innerHTML;
        }
        var autoPrint = document.getElementById('yk-auto-print');
        var printed = JSON.parse(localStorage.getItem('yatoonPrintedOrders') || '{}');
        autoPrint.checked = localStorage.getItem('yatoonAutoPrint') === '1';
        autoPrint.addEventListener('change', function(){ localStorage.setItem('yatoonAutoPrint', autoPrint.checked ? '1' : '0'); });
        function maybePrint(order) {
          if (!autoPrint.checked || order.status !== 'new' || printed[order.id] || !order.print_url) return;
          printed[order.id] = 1;
          localStorage.setItem('yatoonPrintedOrders', JSON.stringify(printed));
          window.open(order.print_url, '_blank', 'width=420,height=700');
        }
        function fetchOrders() {
          fetch(window.yatoonKitchenData.ajaxUrl + '?action=yatoon_kitchen_orders&nonce=' + window.yatoonKitchenData.nonce)
            .then(function(r){ return r.json(); })
            .then(function(res){
              if (!res.success) return;
              var counts = {new: 0, preparing: 0, ready: 0};
              ['new','preparing','ready'].forEach(function(status){
                var col = document.getElementById('yk-col-' + status);
                if (!col) return;
                col.innerHTML = '';
                var orders = res.data.filter(function(order){ return order.status === status; });
                counts[status] = orders.length;
                if (!orders.length) {
                  col.innerHTML = '<div class=\"yatoon-kds-empty\">No ' + esc(status === 'new' ? 'new' : status) + ' orders</div>';
                }
                orders.forEach(function(order){
                  maybePrint(order);
                  var items = order.items.map(function(item){ var detail = (item.modifiers || []).map(function(g){ return g.group + ': ' + (g.options || []).map(function(o){return o.name;}).join(', '); }).join('; '); return '<li><strong>' + esc(item.qty) + '</strong><span>' + esc(item.name) + (detail ? '<br><small>' + esc(detail) + '</small>' : '') + (item.special_instructions ? '<br><b>' + esc(item.special_instructions) + '</b>' : '') + '</span></li>'; }).join('');
                  var button = '';
                  if (status === 'new') button = '<button class=\"yk-btn yk-btn-primary\" data-status=\"preparing\" data-id=\"' + order.id + '\">Start Preparing</button>';
                  if (status === 'preparing') button = '<button class=\"yk-btn yk-btn-ready\" data-status=\"ready\" data-id=\"' + order.id + '\">Mark Ready</button>';
                  if (status === 'ready') button = '<button class=\"yk-btn yk-btn-done\" data-status=\"done\" data-id=\"' + order.id + '\">Complete</button>';
                  var location = order.table_label || order.delivery_zone || order.delivery_address || '';
                  var locationHtml = location ? '<div class=\"yatoon-kds-location\">' + esc(location) + '</div>' : '';
                  col.innerHTML += '<article class=\"yatoon-kds-ticket yatoon-kds-ticket-' + esc(status) + '\"><div class=\"yatoon-kds-ticket-head\"><div><strong>#' + esc(order.order_number) + '</strong><span>' + esc(order.customer_name) + '</span></div><b>' + esc(order.total_label || order.total) + '</b></div><ul class=\"yatoon-kds-items\">' + items + '</ul>' + locationHtml + '<div class=\"yatoon-kds-meta\"><span>' + esc(order.fulfillment_type) + '</span><span>' + esc(order.pickup_slot) + '</span></div>' + button + '</article>';
                });
              });
              ['new','preparing','ready'].forEach(function(status){
                var count = counts[status] || 0;
                var metric = document.getElementById('yk-count-' + status);
                var head = document.getElementById('yk-head-' + status);
                if (metric) metric.textContent = count;
                if (head) head.textContent = count;
              });
              var stamp = document.getElementById('yk-last-update');
              if (stamp) stamp.textContent = 'Updated: ' + new Date().toLocaleTimeString();
            });
        }
        document.addEventListener('click', function(e){
          var btn = e.target.closest('#yk-wrap .yk-btn');
          if (!btn) return;
          fetch(window.yatoonKitchenData.ajaxUrl, {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: 'action=yatoon_update_order_status&nonce=' + encodeURIComponent(window.yatoonKitchenData.nonce) + '&order_id=' + encodeURIComponent(btn.getAttribute('data-id')) + '&status=' + encodeURIComponent(btn.getAttribute('data-status'))
          }).then(function(){ btn.textContent = 'Updated'; fetchOrders(); });
        });
        fetchOrders();
        setInterval(fetchOrders, 8000);
      })();
    ");

    return ob_get_clean();
}

function yatoon_order_status_shortcode() {
    yatoon_menu_frontend_assets();
    ob_start();
    ?>
    <div class="yos" id="yos-wrap">
      <h2 class="yos-title">Track your order</h2>
      <p class="yos-sub">Enter your order number and the email or phone number you used.</p>
      <form class="yos-form" id="yos-form" novalidate>
        <div class="yos-field">
          <label for="yos-input">Order number</label>
          <input id="yos-input" type="text" autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="e.g. A1001">
        </div>
        <div class="yos-field">
          <label for="yos-contact">Email or phone</label>
          <input id="yos-contact" type="text" autocomplete="email" placeholder="Used when you ordered">
        </div>
        <button id="yos-btn" class="yos-btn" type="submit">Track order</button>
      </form>
      <div id="yos-result" class="yos-result" aria-live="polite"></div>
    </div>
    <?php

    wp_add_inline_script('yatoon-menu', <<<'JS'
(function(){
  var form = document.getElementById('yos-form');
  var btn = document.getElementById('yos-btn');
  var input = document.getElementById('yos-input');
  var contact = document.getElementById('yos-contact');
  var result = document.getElementById('yos-result');
  if (!form || !btn || !input || !result || !window.yatoonMenu) return;
  var STEPS = [['new', 'Received'], ['preparing', 'Preparing'], ['ready', 'Ready'], ['done', 'Picked up']];
  var MESSAGES = {
    new: 'We have your order. The kitchen will start on it shortly.',
    preparing: 'Your order is being prepared.',
    ready: 'Your order is ready. Enjoy!',
    done: 'This order is complete. Thank you!',
    cancelled: 'This order was cancelled.'
  };
  var timer = null, polls = 0, busy = false;
  function esc(value) {
    var div = document.createElement('div');
    div.textContent = value == null ? '' : String(value);
    return div.innerHTML;
  }
  function label(status) {
    var s = String(status || '').replace(/[_-]+/g, ' ');
    return s.charAt(0).toUpperCase() + s.slice(1);
  }
  function showError(message) {
    result.innerHTML = '<div class="yos-error" role="alert">' + esc(message) + '</div>';
  }
  function render(o) {
    var idx = -1;
    STEPS.forEach(function (s, i) { if (s[0] === o.status) idx = i; });
    var steps = idx < 0 ? '' : '<ol class="yos-steps">' + STEPS.map(function (s, i) {
      return '<li class="' + (i < idx ? 'is-done' : (i === idx ? 'is-current' : '')) + '"><span aria-hidden="true"></span>' + esc(s[1]) + '</li>';
    }).join('') + '</ol>';
    var items = (o.items || []).map(function (it) {
      return '<li><span>' + esc(it.name) + '</span><b>&times;' + esc(it.qty) + '</b></li>';
    }).join('');
    var meta = [o.fulfillment, o.pickup_slot].filter(Boolean).map(esc).join(' &middot; ');
    result.innerHTML = '<div class="yos-card yos-state-' + esc(o.status) + '">' +
      '<div class="yos-head"><div><small>Order</small><strong>#' + esc(o.order_number) + '</strong></div><span class="yos-pill">' + esc(label(o.status)) + '</span></div>' +
      steps +
      '<p class="yos-message">' + esc(MESSAGES[o.status] || label(o.status)) + '</p>' +
      (items ? '<ul class="yos-items">' + items + '</ul>' : '') +
      '<div class="yos-foot">' + (meta ? '<span>' + meta + '</span>' : '<span></span>') + '<strong>' + esc(o.total_label || o.total) + '</strong></div>' +
      '</div>';
    clearInterval(timer);
    if (o.status !== 'done' && o.status !== 'cancelled') {
      timer = setInterval(function () {
        polls++;
        if (polls > 120 || document.hidden) { return; }
        fetchStatus(false, true);
      }, 30000);
    }
  }
  // WordPress answers an expired nonce with plain text -1 (HTTP 403); read it safely.
  function readJson(r) {
    return r.text().then(function (t) {
      var s = String(t).trim();
      if (s === '-1') return -1;
      try { return JSON.parse(s); } catch (e) { return null; }
    });
  }
  function setBusy(on) {
    busy = on;
    btn.disabled = on;
    btn.textContent = on ? 'Checking…' : 'Track order';
  }
  function fetchStatus(isRetry, silent) {
    var order = input.value.trim().toUpperCase();
    var key = new URLSearchParams(window.location.search).get('key') || '';
    if (!order) { input.focus(); showError('Please enter your order number.'); return; }
    if (busy && !silent) return;
    if (!silent) setBusy(true);
    fetch(window.yatoonMenu.ajaxurl + '?action=yatoon_order_status&nonce=' + encodeURIComponent(window.yatoonMenu.orderStatusNonce) + '&order_number=' + encodeURIComponent(order) + '&order_contact=' + encodeURIComponent(contact ? contact.value.trim() : '') + '&order_key=' + encodeURIComponent(key))
      .then(readJson)
      .then(function (res) {
        if (res === -1 && isRetry !== true) {
          return fetch(window.yatoonMenu.ajaxurl + '?action=yatoon_refresh_nonce').then(readJson).then(function (n) {
            if (n && n.success && n.data && n.data.orderStatusNonce) { window.yatoonMenu.orderStatusNonce = n.data.orderStatusNonce; }
            return fetchStatus(true, silent);
          });
        }
        if (!silent) setBusy(false);
        if (!res || !res.success) {
          if (!silent) showError((res && res.data) || 'Order not found.');
          return;
        }
        render(res.data);
      })
      .catch(function () {
        if (!silent) { setBusy(false); showError('Could not reach the server. Please try again.'); }
      });
  }
  form.addEventListener('submit', function (e) { e.preventDefault(); polls = 0; fetchStatus(); });
  var params = new URLSearchParams(window.location.search);
  if (params.get('order')) {
    input.value = params.get('order');
    fetchStatus();
  }
})();
JS
    );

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
      <h2>Reserve a table</h2>
      <p class="yr-sub">Send a request and we will confirm it by phone or email.</p>
      <form class="yr-form" id="yr-form" novalidate>
        <div class="yatoon-res-grid">
          <div class="yr-field yr-wide"><label for="yr-name">Name</label><input id="yr-name" type="text" autocomplete="name" required></div>
          <div class="yr-field"><label for="yr-phone">Phone</label><input id="yr-phone" type="tel" autocomplete="tel" inputmode="tel" required></div>
          <div class="yr-field"><label for="yr-email">Email <em>(optional)</em></label><input id="yr-email" type="email" autocomplete="email"></div>
          <div class="yr-field"><label for="yr-party">Guests</label><input id="yr-party" type="number" min="1" max="<?php echo esc_attr($max_party); ?>" value="2" inputmode="numeric" required></div>
          <div class="yr-field"><label for="yr-date">Date</label><input id="yr-date" type="date" min="<?php echo esc_attr(wp_date('Y-m-d')); ?>" required></div>
          <div class="yr-field"><label for="yr-time">Time</label>
            <select id="yr-time" required>
              <?php foreach ($slots as $slot) : ?><option value="<?php echo esc_attr($slot); ?>"><?php echo esc_html($slot); ?></option><?php endforeach; ?>
            </select>
          </div>
          <?php if (count($locations) > 1) : ?>
          <div class="yr-field"><label for="yr-location">Location</label>
            <select id="yr-location">
              <?php foreach ($locations as $loc) : ?><option value="<?php echo esc_attr($loc['key']); ?>"><?php echo esc_html($loc['name']); ?></option><?php endforeach; ?>
            </select>
          </div>
          <?php else : ?>
          <input id="yr-location" type="hidden" value="<?php echo esc_attr($locations[0]['key'] ?? ''); ?>">
          <?php endif; ?>
          <div class="yr-field yr-wide"><label for="yr-notes">Notes <em>(optional)</em></label><textarea id="yr-notes" rows="3" placeholder="Allergies, high chair, special occasion&hellip;"></textarea></div>
        </div>
        <button id="yr-submit" class="yr-btn" type="submit">Request reservation</button>
        <div id="yr-status" class="yr-status" role="status" aria-live="polite"></div>
      </form>
    </div>
    <?php
    wp_add_inline_script('yatoon-menu', <<<'JS'
(function(){
  var form = document.getElementById('yr-form');
  var btn = document.getElementById('yr-submit');
  var statusBox = document.getElementById('yr-status');
  if (!form || !btn || !window.yatoonMenu || !window.jQuery) return;
  function val(id) { var el = document.getElementById(id); return el ? String(el.value || '').trim() : ''; }
  function say(message, ok) {
    statusBox.className = 'yr-status ' + (ok ? 'is-ok' : 'is-error');
    statusBox.textContent = message;
  }
  function done() { btn.disabled = false; btn.textContent = 'Request reservation'; }
  function send(retried) {
    var data = {
      action: 'yatoon_submit_reservation',
      nonce: window.yatoonMenu.nonce,
      customer_name: val('yr-name'),
      customer_phone: val('yr-phone'),
      customer_email: val('yr-email'),
      party_size: val('yr-party'),
      reservation_date: val('yr-date'),
      reservation_time: val('yr-time'),
      location_key: val('yr-location'),
      notes: val('yr-notes')
    };
    window.jQuery.post(window.yatoonMenu.ajaxurl, data).done(function (res) {
      done();
      if (res && res.success) {
        say('Request sent. Your reservation number is ' + res.data.reservation_number + '. We will confirm shortly.', true);
        ['yr-name', 'yr-phone', 'yr-email', 'yr-date', 'yr-notes'].forEach(function (id) { var el = document.getElementById(id); if (el) el.value = ''; });
      } else {
        say((res && typeof res.data === 'string' && res.data) || 'Could not send the request. Please try again.', false);
      }
    }).fail(function (xhr) {
      // An expired nonce on a cached page comes back as plain -1 (HTTP 403): refresh it and retry once.
      if (!retried && xhr && xhr.status === 403 && String(xhr.responseText || '').trim() === '-1') {
        window.jQuery.get(window.yatoonMenu.ajaxurl, { action: 'yatoon_refresh_nonce' }).done(function (n) {
          if (n && n.success && n.data && n.data.nonce) { window.yatoonMenu.nonce = n.data.nonce; }
          send(true);
        }).fail(function () { done(); say('Could not send the request. Please try again.', false); });
        return;
      }
      done();
      say('Could not send the request. Please try again.', false);
    });
  }
  form.addEventListener('submit', function (e) {
    e.preventDefault();
    statusBox.textContent = '';
    statusBox.className = 'yr-status';
    if (typeof form.reportValidity === 'function' && !form.reportValidity()) { return; }
    btn.disabled = true;
    btn.textContent = 'Sending…';
    send(false);
  });
})();
JS
    );
    return ob_get_clean();
}
