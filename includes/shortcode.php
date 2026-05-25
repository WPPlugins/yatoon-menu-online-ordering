<?php
defined('ABSPATH') || exit;

add_shortcode('yatoon_menu', 'yatoon_menu_shortcode');
add_shortcode('yatoon_kitchen', 'yatoon_kitchen_shortcode');
add_shortcode('yatoon_order_status', 'yatoon_order_status_shortcode');
add_shortcode('yatoon_reservations', 'yatoon_reservations_shortcode');
add_action('wp_enqueue_scripts', 'yatoon_menu_frontend_assets');

function yatoon_menu_template_key() {
    $template = sanitize_key((string) yatoon_setting('industry_template', 'custom'));
    return in_array($template, ['custom', 'apple', 'sushi', 'chinese', 'cafe'], true) ? $template : 'custom';
}

function yatoon_menu_template_css($template) {
    if ($template === 'custom') {
        return '';
    }

    $palettes = [
        'apple' => ['bg' => '#f8fafc', 'surface' => '#ffffff', 'muted' => '#64748b', 'ink' => '#111827', 'accent' => '#111827', 'line' => '#e5e7eb', 'soft' => '#f1f5f9'],
        'sushi' => ['bg' => '#f7fbf8', 'surface' => '#ffffff', 'muted' => '#4b635d', 'ink' => '#12352f', 'accent' => '#0f5132', 'line' => '#dbece4', 'soft' => '#eef8f1'],
        'chinese' => ['bg' => '#fff8f1', 'surface' => '#ffffff', 'muted' => '#7c2d12', 'ink' => '#7f1d1d', 'accent' => '#991b1b', 'line' => '#fed7aa', 'soft' => '#fff1e6'],
        'cafe' => ['bg' => '#fbfdf5', 'surface' => '#ffffff', 'muted' => '#4d7c0f', 'ink' => '#365314', 'accent' => '#365314', 'line' => '#d9f99d', 'soft' => '#f2f8df'],
    ];

    $p = $palettes[$template] ?? $palettes['apple'];

    return "
    #yatoon-wrap.yatoon-template-{$template} { background: {$p['bg']} !important; color: {$p['ink']} !important; }
    #yatoon-wrap.yatoon-template-{$template} .yatoon-app-topbar,
    #yatoon-wrap.yatoon-template-{$template} .yatoon-search-wrap,
    #yatoon-wrap.yatoon-template-{$template} .yatoon-cat-nav,
    #yatoon-wrap.yatoon-template-{$template} .yatoon-item,
    #yatoon-wrap.yatoon-template-{$template} .yatoon-feat-card { background: {$p['surface']} !important; border-color: {$p['line']} !important; }
    #yatoon-wrap.yatoon-template-{$template} .yatoon-app-kicker,
    #yatoon-wrap.yatoon-template-{$template} .yatoon-item-desc,
    #yatoon-wrap.yatoon-template-{$template} .yatoon-location-note { color: {$p['muted']} !important; }
    #yatoon-wrap.yatoon-template-{$template} .yatoon-cat-tab { color: {$p['muted']} !important; }
    #yatoon-wrap.yatoon-template-{$template} .yatoon-cat-tab.active,
    #yatoon-wrap.yatoon-template-{$template} .yatoon-section-title,
    #yatoon-wrap.yatoon-template-{$template} .yatoon-item-name,
    #yatoon-wrap.yatoon-template-{$template} .yatoon-featured-title { color: {$p['ink']} !important; border-bottom-color: {$p['accent']} !important; }
    #yatoon-wrap.yatoon-template-{$template} .yatoon-item-price,
    #yatoon-wrap.yatoon-template-{$template} .yatoon-feat-price { color: {$p['accent']} !important; }
    #yatoon-wrap.yatoon-template-{$template} .yatoon-app-chip.is-open,
    #yatoon-wrap.yatoon-template-{$template} .yatoon-pickup-banner,
    #yatoon-wrap.yatoon-template-{$template} .yatoon-ordering-status.is-open { background: {$p['soft']} !important; border-color: {$p['line']} !important; color: {$p['accent']} !important; }
    #yatoon-wrap.yatoon-template-{$template} .yatoon-item-add-circle,
    #yatoon-wrap.yatoon-template-{$template} .yatoon-feat-add,
    .yatoon-template-{$template}-ui .yatoon-modal-add-btn,
    .yatoon-template-{$template}-ui .yatoon-checkout-btn,
    .yatoon-template-{$template}-ui .yatoon-fab-checkout { background: {$p['accent']} !important; color: #fff !important; border-color: {$p['accent']} !important; }
    ";
}

function yatoon_menu_frontend_assets() {
    $menu_css_file = YATOON_MENU_PATH . 'assets/css/menu.css';
    $menu_js_file  = YATOON_MENU_PATH . 'assets/js/menu.js';
    $menu_css_ver  = file_exists($menu_css_file) ? YATOON_MENU_VERSION . '.' . filemtime($menu_css_file) : YATOON_MENU_VERSION;
    $menu_js_ver   = file_exists($menu_js_file) ? YATOON_MENU_VERSION . '.' . filemtime($menu_js_file) : YATOON_MENU_VERSION;
    wp_enqueue_style('yatoon-menu', YATOON_MENU_URL . 'assets/css/menu.css', [], $menu_css_ver);

    $stripe_publishable_key = function_exists('yatoon_get_stripe_publishable_key') ? yatoon_get_stripe_publishable_key() : '';
    $script_dependencies    = ['jquery'];
    if ($stripe_publishable_key) {
        wp_enqueue_script('stripe-js', 'https://js.stripe.com/v3/', [], YATOON_MENU_VERSION, true);
        $script_dependencies[] = 'stripe-js';
    }

    wp_enqueue_script('yatoon-menu', YATOON_MENU_URL . 'assets/js/menu.js', $script_dependencies, $menu_js_ver, true);
    wp_enqueue_script('yatoon-cooking-prefs', YATOON_MENU_URL . 'assets/js/cooking-prefs-patch.js', ['yatoon-menu'], YATOON_MENU_VERSION, true);

    $fulfillment = [];
    foreach (yatoon_enabled_fulfillment_types() as $type) {
        $fulfillment[$type] = yatoon_fulfillment_label($type);
    }

    $table_label = isset($_GET['yatoon_table']) ? sanitize_text_field(wp_unslash($_GET['yatoon_table'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public QR table label only pre-fills the checkout form.

    $closed_message = yatoon_closed_message_for_today();

    wp_localize_script('yatoon-menu', 'yatoonMenu', [
        'ajaxurl'           => admin_url('admin-ajax.php'),
        'nonce'             => wp_create_nonce('yatoon_order_nonce'),
        'orderStatusNonce'  => wp_create_nonce('yatoon_order_status_nonce'),
        'ordering_enabled'  => (int) yatoon_setting('ordering_enabled', 0),
        'ordering_paused'   => (int) (yatoon_setting('ordering_paused', 0) || $closed_message !== ''),
        'pause_message'     => $closed_message !== '' ? $closed_message : yatoon_setting('ordering_pause_message', 'Online ordering is temporarily paused. Please try again later.'),
        'otp_enabled'       => (int) yatoon_setting('sms_enabled', 0),
        'stripe_pub_key'    => $stripe_publishable_key ?? '',
        'tax_rate'          => (float) yatoon_setting('tax_rate', 0),
        'service_fee'       => (float) yatoon_setting('service_fee', 0),
        'delivery_fee'      => (float) yatoon_setting('delivery_fee', 0),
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
        'account_enabled'   => (int) yatoon_setting('customer_accounts_enabled', 1),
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
            'checkout'    => yatoon_setting('text_checkout_btn', 'Proceed to Checkout'),
            'place'       => yatoon_setting('text_place_order', 'Place Order'),
            'pickup'      => yatoon_setting('text_pickup_notice', 'Pickup is available for this order.'),
            'featured'    => yatoon_setting('text_featured_title', 'Featured Items'),
            'search'      => yatoon_setting('text_search_placeholder', 'Search menu...'),
        ],
        'auth'              => yatoon_auth_payload(),
    ]);

    $template = yatoon_menu_template_key();
    $css = "
    #yatoon-wrap .yatoon-cat-nav { background: " . sanitize_hex_color(yatoon_setting('nav_bg', '#ffffff')) . " !important; }
    #yatoon-wrap .yatoon-cat-tab { font-size: " . (int) yatoon_setting('tab_fontsize', 14) . "px !important; color: " . sanitize_hex_color(yatoon_setting('tab_color', '#666666')) . " !important; }
    #yatoon-wrap .yatoon-cat-tab.active { color: " . sanitize_hex_color(yatoon_setting('tab_active_bg', '#111111')) . " !important; border-bottom-color: " . sanitize_hex_color(yatoon_setting('tab_active_bg', '#111111')) . " !important; }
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
    wp_add_inline_style('yatoon-menu', $css);
}

function yatoon_menu_shortcode() {
    $items        = yatoon_get_menu_items();
    $featured     = array_slice(yatoon_get_featured_items(), 0, 10);
    $ordering     = (bool) yatoon_setting('ordering_enabled', 0);
    $closed_msg   = yatoon_closed_message_for_today();
    $paused       = (bool) yatoon_setting('ordering_paused', 0) || $closed_msg !== '';
    $accounts     = (bool) yatoon_setting('customer_accounts_enabled', 1);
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
        <div class="yatoon-app-title">
          <span class="yatoon-app-kicker"><?php echo $ordering ? esc_html('Order online') : esc_html('Menu'); ?></span>
          <strong><?php echo esc_html($restaurant); ?></strong>
        </div>
        <?php if ($ordering) : ?>
        <div class="yatoon-app-chip <?php echo $paused ? 'is-paused' : 'is-open'; ?>">
          <?php echo $paused ? esc_html('Paused') : esc_html('Open'); ?>
        </div>
        <?php endif; ?>
      </div>

      <?php if ($hero_enabled && $hero_title) : ?>
      <div class="yatoon-hero-banner" style="background:<?php echo esc_attr($hero_bg); ?>">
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
          <span>No marketplace commission</span>
          <span>Order updates available</span>
        </div>
        <?php endif; ?>
        <?php endif; ?>
      </div>
      <?php endif; ?>

      <?php if (!empty($featured)) : ?>
      <div class="yatoon-featured-wrap" id="yatoon-featured-wrap">
        <div class="yatoon-featured-header">
          <h3 class="yatoon-featured-title"><?php echo esc_html(yatoon_setting('text_featured_title', 'Featured Items')); ?></h3>
          <div class="yatoon-featured-arrows">
            <button class="yatoon-feat-arrow" id="yatoon-feat-prev" type="button" aria-label="Previous featured item">&lsaquo;</button>
            <button class="yatoon-feat-arrow" id="yatoon-feat-next" type="button" aria-label="Next featured item">&rsaquo;</button>
          </div>
        </div>
        <div class="yatoon-featured-track" id="yatoon-featured-track">
          <?php foreach ($featured as $item) : ?>
            <?php echo yatoon_render_menu_card($item, $ordering, true); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Renderer escapes each dynamic field before returning markup. ?>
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
        <div class="yatoon-search-box">
          <span class="yatoon-search-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" focusable="false"><circle cx="11" cy="11" r="6"></circle><path d="m16 16 4 4"></path></svg>
          </span>
          <input type="search" id="yatoon-search" name="yatoon_menu_search" class="yatoon-search-input" placeholder="<?php echo esc_attr($search_ph); ?>" autocomplete="off" autocapitalize="none" spellcheck="false">
          <button class="yatoon-search-clear" id="yatoon-search-clear" style="display:none" type="button" aria-label="Clear search">&times;</button>
        </div>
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
          <textarea id="yatoon-ai-food-need" rows="2" placeholder="<?php esc_attr_e('Example: something spicy under $15, good for sharing, no seafood', 'yatoon-menu-online-ordering'); ?>" <?php disabled(!$yatoon_menu_ai_available); ?>></textarea>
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
        <button class="yatoon-cat-hamburger" id="yatoon-cat-hamburger" type="button">
          <span class="yatoon-cat-hamburger-icon" aria-hidden="true">Menu</span>
          <span class="yatoon-cat-hamburger-label" id="yatoon-cat-current">Full Menu</span>
          <span class="yatoon-cat-hamburger-arrow" aria-hidden="true">v</span>
        </button>
        <div class="yatoon-mobile-cat-strip" id="yatoon-mobile-cat-strip">
          <?php foreach ($grouped as $cat => $cat_items) : ?>
          <a class="yatoon-mobile-cat-pill" href="#<?php echo esc_attr('yatoon-sec-' . sanitize_title($cat)); ?>" data-target="<?php echo esc_attr('yatoon-sec-' . sanitize_title($cat)); ?>"><?php echo esc_html($cat); ?></a>
          <?php endforeach; ?>
        </div>
        <div class="yatoon-cat-nav-row" id="yatoon-cat-nav-row">
          <button class="yatoon-cat-nav-icon" id="yatoon-cat-nav-icon" type="button" aria-label="Open menu categories">Menu</button>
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
    <div id="yatoon-cat-panel" style="display:none;position:fixed;inset:0;z-index:99999;background:rgba(0,0,0,0.55);align-items:flex-end;justify-content:center;">
      <div style="background:#fff;border-radius:20px 20px 0 0;width:100%;max-width:560px;max-height:80vh;overflow-y:auto;font-family:'Nunito',sans-serif;">
        <div style="display:flex;justify-content:space-between;align-items:center;padding:20px 20px 16px;border-bottom:1px solid #f0f0f0;position:sticky;top:0;background:#fff;">
          <div>
            <div style="font-size:18px;font-weight:700;color:#111;"><?php echo esc_html($restaurant); ?></div>
            <?php if ($business) : ?><div style="font-size:13px;color:#888;margin-top:2px;"><?php echo esc_html($business); ?></div><?php endif; ?>
          </div>
          <button id="yatoon-cat-panel-close" type="button" aria-label="Close categories" style="background:none;border:none;font-size:22px;cursor:pointer;color:#aaa;padding:0;line-height:1;">&times;</button>
        </div>
        <?php foreach ($grouped as $cat => $cat_items) : ?>
        <button class="yatoon-cat-panel-item" data-target="<?php echo esc_attr('yatoon-sec-' . sanitize_title($cat)); ?>" data-label="<?php echo esc_attr($cat); ?>" type="button" style="display:flex;align-items:center;justify-content:space-between;width:100%;padding:16px 20px;font-size:16px;font-weight:600;color:#333;background:none;border:none;border-bottom:1px solid #f5f5f5;cursor:pointer;text-align:left;font-family:'Nunito',sans-serif;">
          <span><?php echo esc_html($cat); ?></span>
          <span style="color:#ccc;font-size:14px;">&rsaquo;</span>
        </button>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endif; ?>

    <?php if ($accounts) : ?>
      <?php echo yatoon_render_auth_markup(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Renderer returns controlled markup with nonce-generated values. ?>
    <?php endif; ?>
    <?php

    return ob_get_clean();
}

function yatoon_render_menu_card($item, $ordering, $featured = false) {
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
          <img src="<?php echo esc_url($item->image_url); ?>" alt="<?php echo esc_attr($item->name); ?>" class="yatoon-feat-img" loading="lazy">
          <?php else : ?>
          <div class="yatoon-feat-img yatoon-feat-no-img">No image</div>
          <?php endif; ?>
          <?php if ($ordering && !$sold_out) : ?><button class="yatoon-feat-add" type="button">+</button><?php endif; ?>
        </div>
        <div class="yatoon-feat-name"><?php echo esc_html($item->name); ?></div>
        <div class="yatoon-feat-price">$<?php echo esc_html(number_format((float) $item->price, 2)); ?></div>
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
          <div class="yatoon-item-price">$<?php echo esc_html(number_format((float) $item->price, 2)); ?></div>
          <?php if ($sold_out) : ?><div class="yatoon-item-desc" style="color:#e53e3e">Sold out</div><?php endif; ?>
        </div>
        <div class="yatoon-item-img-wrap" style="position:relative">
          <?php if ($item->image_url) : ?>
          <img src="<?php echo esc_url($item->image_url); ?>" alt="<?php echo esc_attr($item->name); ?>" class="yatoon-item-img" loading="lazy">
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
    $paypal_on    = function_exists('yatoon_paypal_enabled') && yatoon_paypal_enabled();
    $tip_percents = [
        (float) yatoon_setting('tip_option_1', 15),
        (float) yatoon_setting('tip_option_2', 18),
        (float) yatoon_setting('tip_option_3', 20),
    ];

    ob_start();
    ?>
    <div id="yatoon-modal-overlay" class="yatoon-modal-overlay">
      <div id="yatoon-modal-sheet" class="yatoon-modal-sheet">
        <button id="yatoon-modal-close" class="yatoon-modal-close" type="button" aria-label="Close item">&times;</button>
        <div id="yatoon-modal-img-wrap" class="yatoon-modal-img-wrap no-img"></div>
        <div class="yatoon-modal-content">
          <h3 id="yatoon-modal-name" class="yatoon-modal-name"></h3>
          <div id="yatoon-modal-price" class="yatoon-modal-price"></div>
          <div id="yatoon-modal-desc" class="yatoon-modal-desc"></div>
          <div id="yatoon-modal-modifiers"></div>
          <div id="yatoon-modal-special-wrap" style="display:none">
            <label class="yatoon-special-label">Special instructions <span class="yatoon-note">(optional)</span></label>
            <textarea id="yatoon-modal-special" class="yatoon-special-instructions" placeholder="e.g. No cilantro, extra sauce on the side…" maxlength="200"></textarea>
          </div>
          <div class="yatoon-modal-qty">
            <button id="yatoon-modal-minus" class="yatoon-qty-btn" type="button" aria-label="Decrease quantity">-</button>
            <span id="yatoon-modal-qty">1</span>
            <button id="yatoon-modal-plus" class="yatoon-qty-btn" type="button">+</button>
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
          <small id="yatoon-cart-icon-total">$0.00</small>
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
        <span id="yatoon-fab-total">$0.00</span>
      </button>
    </div>

    <div id="yatoon-backdrop" class="yatoon-backdrop"></div>
    <aside id="yatoon-drawer" class="yatoon-drawer">
      <div class="yatoon-drawer-head">
        <h3>Your order</h3>
        <div class="yatoon-drawer-head-actions">
          <button id="yatoon-clear-cart" type="button" class="yatoon-clear-cart-btn" aria-label="Clear cart" style="display:none">Clear all</button>
          <button id="yatoon-drawer-close" type="button" aria-label="Close order">&times;</button>
        </div>
      </div>
      <div id="yatoon-drawer-body" class="yatoon-drawer-body"></div>
      <div class="yatoon-drawer-foot">
        <div class="yatoon-drawer-total"><span>Total</span><span id="yatoon-drawer-total">$0.00</span></div>
        <button id="yatoon-checkout-btn" class="yatoon-checkout-btn" type="button" disabled><?php echo esc_html(yatoon_setting('text_checkout_btn', 'Proceed to Checkout')); ?></button>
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

    <div id="yatoon-checkout-overlay" class="yatoon-checkout-overlay">
      <div class="yatoon-checkout-sheet">
        <button id="yatoon-checkout-close" class="yatoon-modal-close" type="button" aria-label="Close checkout">&times;</button>
        <h2>Checkout</h2>
        <div class="yatoon-checkout-steps" aria-hidden="true">
          <span class="is-active">Service</span>
          <span>Details</span>
          <span>Pay</span>
        </div>
        <?php if ($pickup_text) : ?><div class="yatoon-pickup-notice"><?php echo esc_html($pickup_text); ?></div><?php endif; ?>
        <div id="yatoon-checkout-alert" class="yatoon-checkout-alert" role="alert" style="display:none"></div>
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
          <textarea id="yatoon-delivery-address" rows="2" placeholder="Street, apt, buzzer, delivery notes"></textarea>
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
            <?php if ($sms_enabled) : ?>
            <button id="yatoon-send-otp-btn" class="yatoon-otp-send-btn" type="button" style="display:none">Send Code</button>
            <?php endif; ?>
          </div>
          <?php if ($sms_enabled) : ?>
          <div id="yatoon-otp-row" class="yatoon-otp-input-row" style="display:none;margin-top:8px">
            <input id="yatoon-otp-input" type="text" placeholder="6-digit code">
            <button id="yatoon-verify-otp-btn" class="yatoon-otp-send-btn" type="button">Verify</button>
          </div>
          <div id="yatoon-otp-status" style="font-size:12px;margin-top:6px;color:#888"></div>
          <div id="yatoon-phone-verified" class="yatoon-verified-badge">Phone verified</div>
          <?php endif; ?>
        </div>
        <div class="yatoon-form-row">
          <label for="yatoon-cust-email">Email *</label>
          <input id="yatoon-cust-email" type="email" placeholder="Email address" autocomplete="email" required>
        </div>
        <div class="yatoon-form-row">
          <label for="yatoon-cust-notes">Order notes</label>
          <textarea id="yatoon-cust-notes" rows="2" placeholder="Allergies, utensils, special requests"></textarea>
        </div>
        <?php if ($paypal_on) : ?>
        <div class="yatoon-form-row" id="yatoon-tip-section" style="display:none">
          <label>Tip</label>
          <div class="yatoon-time-row" id="yatoon-tip-row">
            <label class="yatoon-time-opt">
              <input type="radio" name="yatoon_tip" value="0" checked>
              <span>No tip</span>
            </label>
            <?php foreach ($tip_percents as $tip_percent) : ?>
            <label class="yatoon-time-opt">
              <input type="radio" name="yatoon_tip" value="pct:<?php echo esc_attr($tip_percent); ?>">
              <span><?php echo esc_html($tip_percent); ?>%</span>
            </label>
            <?php endforeach; ?>
            <label class="yatoon-time-opt yatoon-tip-custom-opt">
              <input type="radio" name="yatoon_tip" value="custom">
              <span>Custom</span>
            </label>
          </div>
          <div id="yatoon-custom-tip-row" class="yatoon-otp-input-row" style="display:none;margin-top:8px">
            <input id="yatoon-custom-tip" type="number" min="0" step="0.01" inputmode="decimal" placeholder="Custom tip">
          </div>
        </div>
        <?php endif; ?>
        <div class="yatoon-form-row">
          <label for="yatoon-coupon-code">Coupon code</label>
          <div class="yatoon-otp-input-row">
            <input id="yatoon-coupon-code" type="text" placeholder="WELCOME10">
            <button id="yatoon-coupon-apply" class="yatoon-otp-send-btn" type="button">Apply</button>
          </div>
          <div id="yatoon-coupon-status" style="font-size:12px;margin-top:6px;color:#888"></div>
        </div>
        <div class="yatoon-order-review" id="yatoon-order-totals"></div>
        <div class="yatoon-form-row" id="yatoon-payment-section">
          <label>Payment</label>
          <div class="yatoon-time-row">
            <label class="yatoon-time-opt"><input type="radio" name="yatoon_payment" value="cash" checked><span>Pay at pickup</span></label>
          </div>
        </div>
        <button id="yatoon-place-btn" class="yatoon-checkout-btn" type="button"><?php echo esc_html(yatoon_setting('text_place_order', 'Place Order')); ?></button>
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
          <div><span>Total</span><strong id="yatoon-success-total">$0.00</strong></div>
        </div>
        <div class="yatoon-pickup-reminder" id="yatoon-success-detail"><?php echo esc_html('Restaurant notified'); ?></div>
        <a id="yatoon-status-link" class="yatoon-status-link" href="#" style="display:none">Track order</a>
        <button id="yatoon-new-order-btn" class="yatoon-checkout-btn" type="button">Start a new order</button>
      </div>
    </div>
    <?php

    return ob_get_clean();
}

function yatoon_render_auth_markup() {
    ob_start();
    ?>
    <div class="yatoon-account-btn-wrap">
      <button id="yatoon-account-btn" class="yatoon-account-btn" type="button" aria-label="Account">
        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
          <circle cx="12" cy="8" r="4"></circle>
          <path d="M4 21a8 8 0 0 1 16 0"></path>
        </svg>
      </button>
    </div>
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
            <div class="yatoon-auth-field"><label>Email</label><input id="yatoon-login-email" type="email"></div>
            <div class="yatoon-auth-field"><label>Password</label><input id="yatoon-login-password" type="password"></div>
            <button id="yatoon-login-submit" class="yatoon-auth-submit" type="button">Sign in</button>
          </div>
          <div class="yatoon-auth-panel" data-panel="register">
            <h3 class="yatoon-auth-title">Create your account</h3>
            <p class="yatoon-auth-sub">Save favorites, see order history, and check out faster.</p>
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
              <div class="yatoon-dash-stat-col"><span id="yatoon-stat-spend">$0</span><small>Spent</small></div>
              <div class="yatoon-dash-stat-col"><span id="yatoon-stat-orders">0</span><small>Orders</small></div>
              <div class="yatoon-dash-stat-col"><span id="yatoon-stat-favs">0</span><small>Saved</small></div>
              <div class="yatoon-dash-stat-col"><span id="yatoon-stat-points">0</span><small>Points</small></div>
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
    if (!current_user_can('manage_options')) {
        return '<p style="padding:20px;color:#e53e3e;font-weight:bold">Please log in as admin to view kitchen display.</p>';
    }

    wp_localize_script('yatoon-menu', 'yatoonKitchenData', [
        'ajaxUrl' => admin_url('admin-ajax.php'),
        'nonce'   => wp_create_nonce('yatoon_admin_nonce'),
    ]);

    ob_start();
    ?>
    <div id="yk-wrap" style="font-family:'Nunito',sans-serif;background:#f5f5f5;min-height:100vh;padding:16px;">
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px">
        <h1 style="margin:0;font-size:24px;font-weight:800">Kitchen Display</h1>
        <div style="display:flex;align-items:center;gap:10px"><label style="font-size:13px"><input type="checkbox" id="yk-auto-print"> Auto print new tickets</label><div style="font-size:13px;color:#888" id="yk-last-update">Updating...</div></div>
      </div>
      <div id="yk-columns" style="display:grid;grid-template-columns:repeat(3,1fr);gap:12px">
        <div><h3 style="text-align:center;background:#f6ad55;color:#fff;padding:8px;border-radius:8px;margin:0 0 8px">New</h3><div id="yk-col-new"></div></div>
        <div><h3 style="text-align:center;background:#63b3ed;color:#fff;padding:8px;border-radius:8px;margin:0 0 8px">Preparing</h3><div id="yk-col-preparing"></div></div>
        <div><h3 style="text-align:center;background:#68d391;color:#fff;padding:8px;border-radius:8px;margin:0 0 8px">Ready</h3><div id="yk-col-ready"></div></div>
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
              ['new','preparing','ready'].forEach(function(status){
                var col = document.getElementById('yk-col-' + status);
                if (!col) return;
                col.innerHTML = '';
                res.data.filter(function(order){ return order.status === status; }).forEach(function(order){
                  maybePrint(order);
                  var items = order.items.map(function(item){ return item.name + ' x' + item.qty; }).join(', ');
                  var button = '';
                  if (status === 'new') button = '<button class=\"yk-btn\" data-status=\"preparing\" data-id=\"' + order.id + '\">Start Preparing</button>';
                  if (status === 'preparing') button = '<button class=\"yk-btn\" data-status=\"ready\" data-id=\"' + order.id + '\">Mark Ready</button>';
                  if (status === 'ready') button = '<button class=\"yk-btn\" data-status=\"done\" data-id=\"' + order.id + '\">Complete</button>';
                  var location = order.table_label || order.delivery_zone || order.delivery_address || '';
                  var locationHtml = location ? '<div style=\"font-size:13px;font-weight:700;margin-top:6px\">' + esc(location) + '</div>' : '';
                  col.innerHTML += '<div style=\"background:#fff;border-radius:12px;padding:14px;margin-bottom:10px;box-shadow:0 2px 8px rgba(0,0,0,.08)\"><div style=\"font-size:18px;font-weight:800\">#' + esc(order.order_number) + '</div><div style=\"font-size:14px;font-weight:600;margin:4px 0\">' + esc(order.customer_name) + '</div><div style=\"font-size:13px;color:#666\">' + esc(items) + '</div>' + locationHtml + '<div style=\"font-size:12px;color:#999;margin-top:6px\">' + esc(order.fulfillment_type) + ' | ' + esc(order.pickup_slot) + ' | $' + esc(order.total) + '</div>' + button + '</div>';
                });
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
          }).then(function(){ fetchOrders(); });
        });
        fetchOrders();
        setInterval(fetchOrders, 8000);
      })();
    ");

    return ob_get_clean();
}

function yatoon_order_status_shortcode() {
    ob_start();
    ?>
    <div id="yos-wrap" style="font-family:'Nunito',sans-serif;max-width:480px;margin:0 auto;padding:24px 16px">
      <h2 style="text-align:center;font-weight:800;font-size:22px;margin-bottom:20px">Track Your Order</h2>
      <div id="yos-search" style="display:flex;gap:8px;margin-bottom:12px">
        <input id="yos-input" type="text" placeholder="Enter order number" style="flex:1;padding:12px 16px;border:2px solid #e0e0e0;border-radius:10px;font-size:16px;font-family:inherit;text-transform:uppercase">
        <button id="yos-btn" type="button" style="background:#111;color:#fff;border:none;border-radius:10px;padding:12px 20px;font-size:15px;font-weight:700;cursor:pointer">Track</button>
      </div>
      <input id="yos-contact" type="text" placeholder="Email or phone used for the order" style="width:100%;box-sizing:border-box;padding:12px 16px;border:2px solid #e0e0e0;border-radius:10px;font-size:15px;font-family:inherit;margin-bottom:20px">
      <div id="yos-result"></div>
    </div>
    <?php

    wp_add_inline_script('yatoon-menu', "
      (function(){
        var btn = document.getElementById('yos-btn');
        var input = document.getElementById('yos-input');
        var contact = document.getElementById('yos-contact');
        var result = document.getElementById('yos-result');
        if (!btn || !input || !result || !window.yatoonMenu) return;
        function esc(value) {
          var div = document.createElement('div');
          div.textContent = value == null ? '' : String(value);
          return div.innerHTML;
        }
        function render(res) {
          var o = res.data;
          var items = o.items.map(function(item){ return item.name + ' x' + item.qty; }).join(' | ');
          result.innerHTML = '<div style=\"background:#fff;border-radius:16px;padding:20px;box-shadow:0 2px 16px rgba(0,0,0,.1)\"><div style=\"text-align:center;margin-bottom:14px\"><div style=\"font-size:28px;font-weight:800\">#' + esc(o.order_number) + '</div><div style=\"color:#888\">' + esc(o.customer_name) + '</div></div><div style=\"background:#f9f9f9;border-radius:10px;padding:14px;margin-bottom:16px\"><div style=\"font-size:13px;color:#666\">' + esc(items) + '</div><div style=\"font-size:15px;font-weight:700;margin-top:4px\">Total: $' + esc(o.total) + '</div><div style=\"font-size:12px;color:#888;margin-top:4px\">' + esc(o.fulfillment) + ' | ' + esc(o.pickup_slot) + '</div></div><div style=\"font-size:16px;font-weight:700;text-align:center\">Status: ' + esc(o.status) + '</div></div>';
        }
        function fetchStatus() {
          var order = input.value.trim().toUpperCase();
          var key = new URLSearchParams(window.location.search).get('key') || '';
          if (!order) return;
          fetch(window.yatoonMenu.ajaxurl + '?action=yatoon_order_status&nonce=' + encodeURIComponent(window.yatoonMenu.orderStatusNonce) + '&order_number=' + encodeURIComponent(order) + '&order_contact=' + encodeURIComponent(contact ? contact.value.trim() : '') + '&order_key=' + encodeURIComponent(key))
            .then(function(r){ return r.json(); })
            .then(function(res){
              if (!res.success) {
                result.innerHTML = '<p style=\"text-align:center;color:#e53e3e\">' + (res.data || 'Order not found.') + '</p>';
                return;
              }
              render(res);
            });
        }
        btn.addEventListener('click', fetchStatus);
        input.addEventListener('keydown', function(e){ if (e.key === 'Enter') fetchStatus(); });
        if (contact) contact.addEventListener('keydown', function(e){ if (e.key === 'Enter') fetchStatus(); });
        var params = new URLSearchParams(window.location.search);
        if (params.get('order')) {
          input.value = params.get('order');
          fetchStatus();
        }
      })();
    ");

    return ob_get_clean();
}

function yatoon_reservations_shortcode() {
    $locations = yatoon_parse_locations();
    $slots = array_filter(array_map('trim', explode(',', (string) yatoon_setting('reservation_slots', '17:00,17:30,18:00,18:30,19:00,19:30,20:00'))));
    ob_start();
    ?>
    <div class="yatoon-reservation-wrap" id="yatoon-reservation-wrap">
      <h2>Reserve a Table</h2>
      <div class="yatoon-res-grid">
        <input id="yr-name" type="text" placeholder="Name">
        <input id="yr-phone" type="tel" placeholder="Phone">
        <input id="yr-email" type="email" placeholder="Email">
        <input id="yr-party" type="number" min="1" max="<?php echo esc_attr((int) yatoon_setting('reservation_max_party', 12)); ?>" value="2" placeholder="Guests">
        <input id="yr-date" type="date" min="<?php echo esc_attr(wp_date('Y-m-d')); ?>">
        <select id="yr-time">
          <?php foreach ($slots as $slot) : ?><option value="<?php echo esc_attr($slot); ?>"><?php echo esc_html($slot); ?></option><?php endforeach; ?>
        </select>
        <select id="yr-location">
          <?php foreach ($locations as $loc) : ?><option value="<?php echo esc_attr($loc['key']); ?>"><?php echo esc_html($loc['name']); ?></option><?php endforeach; ?>
        </select>
      </div>
      <textarea id="yr-notes" rows="3" placeholder="Notes"></textarea>
      <button id="yr-submit" type="button">Request Reservation</button>
      <div id="yr-status"></div>
    </div>
    <?php
    wp_add_inline_script('yatoon-menu', "
      (function(){
        var btn=document.getElementById('yr-submit'); if(!btn||!window.yatoonMenu)return;
        btn.addEventListener('click',function(){
          var data={action:'yatoon_submit_reservation',nonce:window.yatoonMenu.nonce,
            customer_name:document.getElementById('yr-name').value,
            customer_phone:document.getElementById('yr-phone').value,
            customer_email:document.getElementById('yr-email').value,
            party_size:document.getElementById('yr-party').value,
            reservation_date:document.getElementById('yr-date').value,
            reservation_time:document.getElementById('yr-time').value,
            location_key:document.getElementById('yr-location').value,
            notes:document.getElementById('yr-notes').value};
          btn.disabled=true;btn.textContent='Sending...';
          jQuery.post(window.yatoonMenu.ajaxurl,data,function(res){
            btn.disabled=false;btn.textContent='Request Reservation';
            document.getElementById('yr-status').textContent=res.success?'Reservation request sent. Number '+res.data.reservation_number:(res.data||'Could not send request.');
          });
        });
      })();
    ");
    return ob_get_clean();
}
