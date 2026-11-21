<?php
defined('ABSPATH') || exit;
require_once YATOON_MENU_PATH . 'includes/admin-ui.php';
require_once YATOON_MENU_PATH . 'includes/menu-categories.php';
require_once YATOON_MENU_PATH . 'includes/menu-manager.php';
require_once YATOON_MENU_PATH . 'includes/experience-admin.php';

add_action('admin_menu', 'yatoon_menu_admin_menu');
add_action('admin_enqueue_scripts', 'yatoon_menu_admin_scripts');
add_action('admin_post_yatoon_print_order_ticket', 'yatoon_admin_print_order_ticket');
add_action('admin_menu', function () { add_submenu_page('yatoon-menu', 'Menu Translation', 'Translation', 'manage_options', 'yatoon-menu-translation', 'yatoon_menu_translation_settings_page'); });

/** Friendly money display for admin screens: $24.50 instead of 24.50 USD (other currencies keep the ISO code). */
function yatoon_admin_money($amount, $currency = '') {
    $store    = strtoupper((string) yatoon_currency_code());
    $currency = strtoupper((string) ($currency ?: $store));
    if ($currency !== $store) {
        return yatoon_money_label($amount, $currency);
    }
    $symbol = (string) yatoon_setting('currency_symbol', '$');
    $number = number_format((float) $amount, yatoon_currency_decimals($currency));
    return yatoon_setting('currency_position', 'left') === 'right' ? $number . ' ' . $symbol : $symbol . $number;
}

function yatoon_menu_admin_menu() {
    if (!current_user_can('manage_options')) {
        if (current_user_can('yatoon_manage_orders')) {
            add_menu_page('Restaurant Orders', 'Orders', 'yatoon_manage_orders', 'yatoon-menu-orders', 'yatoon_admin_orders_page', 'dashicons-clipboard', 25);
        }
        if (current_user_can('yatoon_manage_kitchen')) {
            add_menu_page('Kitchen Display', 'Kitchen', 'yatoon_manage_kitchen', 'yatoon-menu-kitchen', 'yatoon_admin_kitchen_page', 'dashicons-food', 26);
        }
        if (current_user_can('yatoon_manage_reservations')) {
            add_menu_page('Reservations', 'Reservations', 'yatoon_manage_reservations', 'yatoon-menu-reservations', 'yatoon_admin_reservations_page', 'dashicons-calendar-alt', 27);
        }
        if (current_user_can('yatoon_manage_menu')) {
            add_menu_page('Menu Items', 'Menu Items', 'yatoon_manage_menu', 'yatoon-menu-items', 'yatoon_admin_items_page', 'dashicons-list-view', 28);
            add_submenu_page('yatoon-menu-items', 'Add Item', 'Add Item', 'yatoon_manage_menu', 'yatoon-menu-add', 'yatoon_admin_add_page');
        }
        return;
    }
    add_menu_page('Yatoon Restaurant Menu', 'Yatoon Menu', 'manage_options', 'yatoon-menu', 'yatoon_admin_page', 'dashicons-food', 26);
    add_submenu_page('yatoon-menu', 'Settings', 'Settings', 'manage_options', 'yatoon-menu', 'yatoon_admin_page');
    add_submenu_page('yatoon-menu', 'AI Assistant', 'AI Assistant', 'manage_options', 'yatoon-menu-ai', 'yatoon_menu_ai_admin_page');
    add_submenu_page('yatoon-menu', 'Setup Wizard', 'Setup Wizard', 'manage_options', 'yatoon-menu-setup', 'yatoon_admin_setup_wizard_page');
    add_submenu_page('yatoon-menu', 'Menu Items', 'Menu Items', 'manage_options', 'yatoon-menu-items', 'yatoon_admin_items_page');
    add_submenu_page('yatoon-menu', 'Orders', 'Orders', 'manage_options', 'yatoon-menu-orders', 'yatoon_admin_orders_page');
    add_submenu_page('yatoon-menu', 'Reservations', 'Reservations', 'manage_options', 'yatoon-menu-reservations', 'yatoon_admin_reservations_page');
    add_submenu_page('yatoon-menu', 'Kitchen Display', 'Kitchen Display', 'manage_options', 'yatoon-menu-kitchen', 'yatoon_admin_kitchen_page');
    add_submenu_page('yatoon-menu', 'Add Item', 'Add Item', 'manage_options', 'yatoon-menu-add', 'yatoon_admin_add_page');
}

function yatoon_menu_admin_scripts($hook) {
    if (strpos($hook, 'yatoon-menu') === false && strpos($hook, 'yatoon-cooking-prefs') === false) {
        return;
    }

    if ($hook === 'toplevel_page_yatoon-menu' || strpos($hook, 'yatoon-menu-add') !== false || strpos($hook, 'yatoon-menu-appearance') !== false || strpos($hook, 'yatoon-menu-setup') !== false) {
        wp_enqueue_media();
    }
    $admin_css_version = YATOON_MENU_VERSION . '.' . filemtime(YATOON_MENU_PATH . 'assets/css/admin.css');
    $admin_js_version = YATOON_MENU_VERSION . '.' . filemtime(YATOON_MENU_PATH . 'assets/js/admin.js');
    wp_enqueue_style('yatoon-admin', YATOON_MENU_URL . 'assets/css/admin.css', [], $admin_css_version);
    wp_enqueue_script('yatoon-admin', YATOON_MENU_URL . 'assets/js/admin.js', ['jquery','wp-i18n'], $admin_js_version, true);
    if (strpos($hook, 'yatoon-menu-add') !== false) {
        wp_enqueue_style('yatoon-item-editor', YATOON_MENU_URL . 'assets/css/item-editor.css', ['yatoon-admin'], YATOON_MENU_VERSION . '.' . filemtime(YATOON_MENU_PATH . 'assets/css/item-editor.css'));
    }
    wp_enqueue_style('yatoon-admin-ui', YATOON_MENU_URL . 'assets/css/admin-ui.css', ['yatoon-admin'], YATOON_MENU_VERSION . '.' . filemtime(YATOON_MENU_PATH . 'assets/css/admin-ui.css'));
    wp_enqueue_script('yatoon-admin-onboarding', YATOON_MENU_URL . 'assets/js/admin-onboarding.js', ['yatoon-admin'], YATOON_MENU_VERSION . '.' . filemtime(YATOON_MENU_PATH . 'assets/js/admin-onboarding.js'), true);
    wp_enqueue_style('yatoon-experience-admin', YATOON_MENU_URL . 'assets/css/experience-admin.css', ['yatoon-admin-ui'], filemtime(YATOON_MENU_PATH . 'assets/css/experience-admin.css'));
    wp_enqueue_style('yatoon-admin-refresh', YATOON_MENU_URL . 'assets/css/admin-refresh.css', ['yatoon-experience-admin'], filemtime(YATOON_MENU_PATH . 'assets/css/admin-refresh.css'));
    wp_enqueue_script('yatoon-experience-admin', YATOON_MENU_URL . 'assets/js/experience-admin.js', ['jquery','jquery-ui-sortable'], filemtime(YATOON_MENU_PATH . 'assets/js/experience-admin.js'), true);
    wp_set_script_translations('yatoon-admin','yatoon-menu-online-ordering',YATOON_MENU_PATH.'languages');
    if (strpos($hook, 'yatoon-menu-add') !== false || strpos($hook, 'yatoon-menu-translation') !== false) {
        wp_enqueue_script('yatoon-menu-translations', YATOON_MENU_URL . 'assets/js/menu-translations.js', ['jquery','yatoon-admin'], YATOON_MENU_VERSION . '.' . filemtime(YATOON_MENU_PATH . 'assets/js/menu-translations.js'), true);
    }
    wp_localize_script('yatoon-admin', 'yatoonAdmin', [
        'ajaxurl' => admin_url('admin-ajax.php'),
        'nonce'   => wp_create_nonce('yatoon_admin_nonce'),
        'currencySymbol' => (string) yatoon_setting('currency_symbol', '$'),
        'currencyMap'    => yatoon_currency_symbol_map(),
    ]);
}

function yatoon_menu_industry_templates() {
    return [
        'custom' => [
            'label' => 'Custom',
            'desc'  => 'Use the manual colors and text below.',
        ],
        'apple' => [
            'label' => 'Apple Minimal',
            'desc'  => 'Clean black-and-white ordering for any modern restaurant.',
            'settings' => [
                'text_banner' => 'Order Online',
                'text_featured_title' => 'Popular Picks',
                'text_search_placeholder' => 'Search menu...',
                'text_checkout_btn' => 'Checkout',
                'hero_tag' => 'Fresh today',
                'hero_title' => 'Order direct from us',
                'hero_subtitle' => 'Pickup, delivery, and customer updates from our own website.',
                'hero_btn_label' => 'Start order',
                'hero_bg' => '#111827',
                'nav_bg' => '#ffffff',
                'tab_color' => '#64748b',
                'tab_active_bg' => '#111827',
                'heading_color' => '#111827',
                'heading_line' => '#e5e7eb',
                'price_color' => '#111827',
                'btn_bg' => '#111827',
                'btn_color' => '#ffffff',
                'btn_radius' => 999,
                'menu_layout' => 'single',
            ],
        ],
        'sushi' => [
            'label' => 'Sushi Bar',
            'desc'  => 'Rice-paper whites, deep ink buttons, and fresh wasabi accents.',
            'settings' => [
                'text_banner' => 'Fresh Sushi Pickup',
                'text_featured_title' => 'Chef Favorites',
                'text_search_placeholder' => 'Search rolls, sashimi, bento...',
                'text_checkout_btn' => 'Review Order',
                'hero_tag' => 'Made fresh',
                'hero_title' => 'Sushi night starts here',
                'hero_subtitle' => 'Order rolls, bento, and kitchen favorites direct from our sushi bar.',
                'hero_btn_label' => 'Browse menu',
                'hero_bg' => '#12352f',
                'nav_bg' => '#f7fbf8',
                'tab_color' => '#4b635d',
                'tab_active_bg' => '#12352f',
                'heading_color' => '#12352f',
                'heading_line' => '#dbece4',
                'price_color' => '#0f5132',
                'btn_bg' => '#12352f',
                'btn_color' => '#ffffff',
                'btn_radius' => 999,
                'menu_layout' => 'auto2',
            ],
        ],
        'chinese' => [
            'label' => 'Chinese Takeout',
            'desc'  => 'Warm red accents, fast scanning, and pickup-first wording.',
            'settings' => [
                'text_banner' => 'Pickup & Takeout',
                'text_featured_title' => 'House Specials',
                'text_search_placeholder' => 'Search combo, lo mein, fried rice...',
                'text_checkout_btn' => 'Place Takeout Order',
                'hero_tag' => 'Hot and ready',
                'hero_title' => 'Classic takeout, ordered direct',
                'hero_subtitle' => 'Skip marketplace fees and order pickup from our kitchen.',
                'hero_btn_label' => 'Order now',
                'hero_bg' => '#7f1d1d',
                'nav_bg' => '#fff8f1',
                'tab_color' => '#7c2d12',
                'tab_active_bg' => '#991b1b',
                'heading_color' => '#7f1d1d',
                'heading_line' => '#fed7aa',
                'price_color' => '#991b1b',
                'btn_bg' => '#991b1b',
                'btn_color' => '#ffffff',
                'btn_radius' => 12,
                'menu_layout' => 'single',
            ],
        ],
        'cafe' => [
            'label' => 'Cafe & Bakery',
            'desc'  => 'Soft, bright styling for coffee, pastries, and lunch.',
            'settings' => [
                'text_banner' => 'Cafe Pickup',
                'text_featured_title' => 'Today\'s Favorites',
                'text_search_placeholder' => 'Search coffee, pastry, sandwich...',
                'text_checkout_btn' => 'Checkout',
                'hero_tag' => 'Morning ready',
                'hero_title' => 'Coffee, pastry, and lunch to go',
                'hero_subtitle' => 'Order ahead and we will have it ready at the counter.',
                'hero_btn_label' => 'Start order',
                'hero_bg' => '#365314',
                'nav_bg' => '#fbfdf5',
                'tab_color' => '#4d7c0f',
                'tab_active_bg' => '#365314',
                'heading_color' => '#365314',
                'heading_line' => '#d9f99d',
                'price_color' => '#3f6212',
                'btn_bg' => '#365314',
                'btn_color' => '#ffffff',
                'btn_radius' => 999,
                'menu_layout' => 'auto2',
            ],
        ],
    ];
}

function yatoon_admin_dashboard_cards() { /* Free operations are available through Orders and Kitchen. */ }

function yatoon_admin_launch_panel() { echo '<p>' . esc_html__( 'Publish menu items, create pages with Setup Wizard, configure pickup and email, then place a test order.', 'yatoon-menu-online-ordering' ) . '</p><p><code>[yatoon_menu]</code> &middot; <code>[yatoon_kitchen]</code> &middot; <code>[yatoon_order_status]</code> &middot; <code>[yatoon_reservations]</code></p>'; }

function yatoon_free_settings_fields() {
    $fields = [
        'restaurant_name'=>[__('Restaurant name','yatoon-menu-online-ordering'),'text','Your Restaurant'], 'restaurant_logo_id'=>[__('Restaurant logo','yatoon-menu-online-ordering'),'media',0], 'restaurant_email'=>[__('Restaurant email','yatoon-menu-online-ordering'),'email',''],
        'restaurant_phone'=>[__('Phone','yatoon-menu-online-ordering'),'text',''], 'restaurant_address'=>[__('Address','yatoon-menu-online-ordering'),'textarea',''], 'restaurant_country'=>[__('Country / region','yatoon-menu-online-ordering'),'phone_country',''], 'restaurant_website'=>[__('Restaurant website','yatoon-menu-online-ordering'),'url',''], 'restaurant_yelp_url'=>[__('Yelp business page (receipt footer)','yatoon-menu-online-ordering'),'url',''],
        'ordering_enabled'=>[__('Enable pickup orders','yatoon-menu-online-ordering'),'checkbox',0], 'ordering_paused'=>[__('Pause new orders','yatoon-menu-online-ordering'),'checkbox',0],
        'ordering_pause_message'=>[__('Pause message','yatoon-menu-online-ordering'),'text','Ordering is temporarily paused.'], 'email_enabled'=>[__('Send order emails','yatoon-menu-online-ordering'),'checkbox',1],
        'currency_code'=>[__('Currency ISO code','yatoon-menu-online-ordering'),'text','USD'], 'currency_symbol'=>[__('Currency symbol','yatoon-menu-online-ordering'),'text','$'], 'currency_position'=>[__('Symbol position: left or right','yatoon-menu-online-ordering'),'text','left'],
        'tax_rate'=>[__('Standard tax rate (%)','yatoon-menu-online-ordering'),'number',0], 'tax_reduced_rate'=>[__('Reduced tax rate (%)','yatoon-menu-online-ordering'),'number',0],
        'prices_include_tax'=>[__('Menu prices already include tax','yatoon-menu-online-ordering'),'checkbox',0],
        'tax_delivery'=>[__('Charge tax on the delivery fee','yatoon-menu-online-ordering'),'checkbox',1], 'tax_service'=>[__('Charge tax on the service fee','yatoon-menu-online-ordering'),'checkbox',1],
        'service_fee'=>[__('Service fee','yatoon-menu-online-ordering'),'number',0],
        'allow_scheduled_orders'=>[__('Allow pickup on future dates','yatoon-menu-online-ordering'),'checkbox',0], 'ordering_start_time'=>[__('Ordering starts','yatoon-menu-online-ordering'),'time',''], 'ordering_end_time'=>[__('Ordering ends','yatoon-menu-online-ordering'),'time',''],
        'closed_dates'=>[__('Closed dates: YYYY-MM-DD|Message, one per line','yatoon-menu-online-ordering'),'textarea',''], 'closed_message'=>[__('Default closure message','yatoon-menu-online-ordering'),'text','Closed on this date.'],
        'prep_time_minutes'=>[__('Base preparation minutes','yatoon-menu-online-ordering'),'number',20], 'prep_extra_unique_minutes'=>[__('Additional different-item minutes','yatoon-menu-online-ordering'),'number',20],
        'prep_extra_same_minutes'=>[__('Additional same-item minutes','yatoon-menu-online-ordering'),'number',10], 'schedule_interval_minutes'=>[__('Slot interval minutes','yatoon-menu-online-ordering'),'number',15],
        'schedule_max_days'=>[__('Future pickup days (only when enabled)','yatoon-menu-online-ordering'),'number',7], 'max_orders_per_slot'=>[__('Orders per slot (0 = unlimited)','yatoon-menu-online-ordering'),'number',0],
        'customer_accounts_enabled'=>[__('Enable customer accounts','yatoon-menu-online-ordering'),'checkbox',1], 'require_login_checkout'=>[__('Require login at checkout','yatoon-menu-online-ordering'),'checkbox',0],
        'google_login_client_id'=>[__('Google login client ID','yatoon-menu-online-ordering'),'text',''], 'facebook_login_app_id'=>[__('Facebook login app ID','yatoon-menu-online-ordering'),'text',''],
        'facebook_login_app_secret'=>[__('Facebook login app secret','yatoon-menu-online-ordering'),'password',''], 'apple_login_client_id'=>[__('Apple login client ID','yatoon-menu-online-ordering'),'text',''],
        'special_instructions_enabled'=>[__('Allow item instructions','yatoon-menu-online-ordering'),'checkbox',1], 'reservation_slots'=>[__('Reservation times, comma separated','yatoon-menu-online-ordering'),'text','17:00,17:30,18:00,18:30,19:00,19:30,20:00'],
        'reservation_max_party'=>[__('Maximum reservation party','yatoon-menu-online-ordering'),'number',12], 'reservation_capacity_per_slot'=>[__('Maximum concurrent reservation guests (0 = unlimited)','yatoon-menu-online-ordering'),'number',0],
        'coupon_rules'=>[__('Coupons: CODE|percent or fixed|amount|minimum|label|max uses|expires YYYY-MM-DD, one per line (last three optional)','yatoon-menu-online-ordering'),'textarea',''],
        'trusted_proxy_header'=>[__('Visitor IP header behind a proxy/CDN (blank, cf-connecting-ip, x-real-ip or x-forwarded-for). Leave blank unless your site is behind Cloudflare or a reverse proxy','yatoon-menu-online-ordering'),'text',''],
        'bot_provider'=>[__('Order spam check (all checkouts)','yatoon-menu-online-ordering'),'select','','options'],
        'bot_site_key'=>[__('Spam check site key (Cloudflare Turnstile or hCaptcha)','yatoon-menu-online-ordering'),'text',''],
        'bot_secret_key'=>[__('Spam check secret key','yatoon-menu-online-ordering'),'password',''],
        'delete_data_on_uninstall'=>[__('Delete all Yatoon Menu orders, customer data and settings when the plugin is deleted (leave off when switching between Free and Pro)','yatoon-menu-online-ordering'),'checkbox',0],
        'menu_layout'=>[__('Desktop dishes per row','yatoon-menu-online-ordering'),'layout','single'],
        'show_dietary_filter'=>[__('Show dietary preference filter above the menu','yatoon-menu-online-ordering'),'checkbox',1], 'hero_enabled'=>[__('Show promo banner above the menu (off by default)','yatoon-menu-online-ordering'),'checkbox',0], 'hero_title'=>[__('Hero title','yatoon-menu-online-ordering'),'text','Order direct from us'],
        'btn_bg'=>[__('Button background','yatoon-menu-online-ordering'),'color','#111111'], 'btn_color'=>[__('Button text','yatoon-menu-online-ordering'),'color','#ffffff'],
        'email_from_addr'=>[__('Sender email','yatoon-menu-online-ordering'),'email',''], 'email_from_name'=>[__('Sender name','yatoon-menu-online-ordering'),'text',''], 'email_footer'=>[__('Email footer','yatoon-menu-online-ordering'),'textarea',''],
        'allow_delivery'=>[__('Offer delivery','yatoon-menu-online-ordering'),'checkbox',0],
        'delivery_fee'=>[__('Delivery fee','yatoon-menu-online-ordering'),'number',0],
        'delivery_minimum'=>[__('Minimum order for delivery (0 = no minimum)','yatoon-menu-online-ordering'),'number',0],
        'delivery_postal_codes'=>[__('Delivery postal codes, comma separated. Use 460* for every code starting with 460. Leave blank to accept any address','yatoon-menu-online-ordering'),'text',''],
        'postal_required'=>[__('Ask customers for a postal code','yatoon-menu-online-ordering'),'checkbox',1],
        'stripe_enabled'=>[__('Accept debit and credit cards with Stripe','yatoon-menu-online-ordering'),'checkbox',0],
        'stripe_test_mode'=>[__('Test mode (uses your Stripe test keys; no real charges)','yatoon-menu-online-ordering'),'checkbox',1],
        'stripe_test_pub'=>[__('Test publishable key (pk_test_...)','yatoon-menu-online-ordering'),'text',''],
        'stripe_test_secret'=>[__('Test secret key (sk_test_...)','yatoon-menu-online-ordering'),'password',''],
        'stripe_pub_key'=>[__('Live publishable key (pk_live_...)','yatoon-menu-online-ordering'),'text',''],
        'stripe_secret_key'=>[__('Live secret key (sk_live_...)','yatoon-menu-online-ordering'),'password',''],
        'stripe_webhook_url'=>[__('Stripe webhook URL','yatoon-menu-online-ordering'),'info',''],
        'stripe_webhook_secret'=>[__('Live webhook signing secret (whsec_..., optional)','yatoon-menu-online-ordering'),'password',''],
        'stripe_test_webhook_secret'=>[__('Test webhook signing secret (whsec_..., optional)','yatoon-menu-online-ordering'),'password',''],
    ];
    return array_diff_key($fields,array_fill_keys(['business_hours', 'ordering_start_time', 'ordering_end_time', 'closed_dates', 'allow_scheduled_orders', 'prep_time_minutes', 'prep_extra_unique_minutes', 'prep_extra_same_minutes', 'schedule_interval_minutes', 'schedule_max_days', 'max_orders_per_slot'],true));
}
/** The simple postal-code list becomes one delivery zone; zones written by Pro are left alone. */
function yatoon_free_sync_delivery_zones() {
    $current = (string) get_option('yatoon_menu_delivery_zones', '');
    if ($current !== '' && !get_option('yatoon_menu_delivery_zones_simple', 0)) { return; }
    $codes = array_filter(array_map('trim', explode(',', (string) get_option('yatoon_menu_delivery_postal_codes', ''))));
    $codes = array_values(array_filter($codes, static function ($code) { return (bool) preg_match('/^[A-Za-z0-9 -]{2,12}\*?$/', $code); }));
    if (!$codes) {
        update_option('yatoon_menu_delivery_zones', '');
        update_option('yatoon_menu_delivery_zones_simple', 1);
        return;
    }
    $line = implode('|', [__('Delivery', 'yatoon-menu-online-ordering'), implode(',', $codes), (float) get_option('yatoon_menu_delivery_minimum', 0), (float) get_option('yatoon_menu_delivery_fee', 0), '']);
    update_option('yatoon_menu_delivery_zones', $line);
    update_option('yatoon_menu_delivery_zones_simple', 1);
}

function yatoon_free_settings_groups() {
    return [
        'restaurant' => [__('Restaurant','yatoon-menu-online-ordering'), __('Name and contact details shown to customers.','yatoon-menu-online-ordering'), ['restaurant_name', 'restaurant_logo_id', 'restaurant_email', 'restaurant_phone', 'restaurant_address', 'restaurant_country', 'restaurant_website', 'restaurant_yelp_url'], true],
        'ordering'   => [__('Ordering & pickup','yatoon-menu-online-ordering'), __('When customers can order and how long it takes.','yatoon-menu-online-ordering'), ['ordering_enabled', 'ordering_paused', 'ordering_pause_message', 'allow_scheduled_orders', 'ordering_start_time', 'ordering_end_time', 'prep_time_minutes', 'prep_extra_unique_minutes', 'prep_extra_same_minutes', 'schedule_interval_minutes', 'schedule_max_days', 'max_orders_per_slot', 'special_instructions_enabled', 'closed_dates', 'closed_message'], true],
        'pricing'    => [__('Pricing & coupons','yatoon-menu-online-ordering'), __('Currency, tax, fees and discount codes.','yatoon-menu-online-ordering'), ['currency_code', 'currency_symbol', 'currency_position', 'tax_rate', 'tax_reduced_rate', 'prices_include_tax', 'tax_delivery', 'tax_service', 'service_fee', 'coupon_rules'], false],
        'emails'     => [__('Order emails','yatoon-menu-online-ordering'), __('Confirmation emails sent to customers.','yatoon-menu-online-ordering'), ['email_enabled', 'email_from_name', 'email_from_addr', 'email_footer'], false],
        'reserve'    => [__('Reservations','yatoon-menu-online-ordering'), __('Time slots and party size for table requests.','yatoon-menu-online-ordering'), ['reservation_slots', 'reservation_max_party', 'reservation_capacity_per_slot'], false],
        'accounts'   => [__('Customer accounts & login','yatoon-menu-online-ordering'), __('Optional sign-in so customers can reorder faster.','yatoon-menu-online-ordering'), ['customer_accounts_enabled', 'require_login_checkout', 'google_login_client_id', 'facebook_login_app_id', 'facebook_login_app_secret', 'apple_login_client_id'], false],
        'payments'   => [__('Online payments','yatoon-menu-online-ordering'), __('Let customers pay by card with Stripe. Pay at pickup stays available.','yatoon-menu-online-ordering'), ['stripe_enabled', 'stripe_test_mode', 'stripe_test_pub', 'stripe_test_secret', 'stripe_pub_key', 'stripe_secret_key', 'stripe_webhook_url', 'stripe_webhook_secret', 'stripe_test_webhook_secret'], false],
        'delivery'   => [__('Delivery','yatoon-menu-online-ordering'), __('Deliver to nearby customers for a flat fee.','yatoon-menu-online-ordering'), ['allow_delivery', 'delivery_fee', 'delivery_minimum', 'delivery_postal_codes', 'postal_required'], false],
        'look'       => [__('Appearance','yatoon-menu-online-ordering'), __('Choose a complete menu theme or customize the menu layout and colors.','yatoon-menu-online-ordering'), ['menu_layout', 'show_dietary_filter', 'hero_enabled', 'hero_title', 'btn_bg', 'btn_color'], false],
        'security'   => [__('Security & data','yatoon-menu-online-ordering'), __('Spam protection, proxy settings and uninstall behaviour.','yatoon-menu-online-ordering'), ['bot_provider', 'bot_site_key', 'bot_secret_key', 'trusted_proxy_header', 'delete_data_on_uninstall'], false],
    ];
}

function yatoon_free_render_field($key, $field) {
    if ($key === 'menu_layout') { ?>
            <tr><th><?php esc_html_e('Desktop dishes per row','yatoon-menu-online-ordering'); ?></th><td><select name="menu_layout"><?php foreach(yatoon_menu_layout_options() as $value=>$label): ?><option value="<?php echo esc_attr($value); ?>" <?php selected(yatoon_menu_layout_value(yatoon_setting('menu_layout','single')),$value); ?>><?php echo esc_html($label); ?></option><?php endforeach; ?></select><p class="description"><?php esc_html_e('Sets the maximum columns on large screens. Narrower menus reduce columns to keep dishes readable. Phones use one column.','yatoon-menu-online-ordering'); ?></p></td></tr>
<?php return; }
    if ($key === 'currency_symbol') { return; }
    if ($field[1] === 'info' && $key === 'stripe_webhook_url') {
        echo '<tr><th>' . esc_html($field[0]) . '</th><td><code>' . esc_html(rest_url('yatoon/v1/stripe/webhook')) . '</code><p class="description">' . esc_html__('Optional but recommended. In Stripe, add this endpoint for the payment_intent.succeeded event, then paste its signing secret below. It confirms payments even if a customer closes the page early.', 'yatoon-menu-online-ordering') . '</p></td></tr>';
        return;
    }
    if ($field[1] === 'media') {
        $logo_id = absint(yatoon_setting($key, 0));
        $logo_url = $logo_id ? wp_get_attachment_image_url($logo_id, 'medium') : false;
        echo '<tr><th><label for="restaurant_logo_id">' . esc_html($field[0]) . '</label></th><td><input type="hidden" id="restaurant_logo_id" name="restaurant_logo_id" value="' . esc_attr($logo_id) . '"><img class="yatoon-logo-preview" src="' . esc_url($logo_url ?: '') . '" alt=""' . ($logo_url ? '' : ' hidden') . '><p><button type="button" class="button yatoon-restaurant-logo-select">' . esc_html__('Upload restaurant logo', 'yatoon-menu-online-ordering') . '</button> <button type="button" class="button-link-delete yatoon-restaurant-logo-remove"' . ($logo_url ? '' : ' hidden') . '>' . esc_html__('Remove logo', 'yatoon-menu-online-ordering') . '</button></p><p class="description">' . esc_html__('Shown in the menu header. Use a square or landscape image for best results.', 'yatoon-menu-online-ordering') . '</p></td></tr>';
        return;
    }
    if ($key === 'restaurant_country') { echo '<tr><th><label for="yatoon-restaurant-country">' . esc_html($field[0]) . '</label></th><td>'; yatoon_render_restaurant_country(); echo '</td></tr>'; return; }
    if ($key === 'currency_code') { echo '<tr><th>' . esc_html__('Currency', 'yatoon-menu-online-ordering') . '</th><td>'; yatoon_render_currency_picker(); echo '</td></tr>'; return; }
    if ($key === 'currency_position') { echo '<tr><th>' . esc_html__('Currency symbol', 'yatoon-menu-online-ordering') . '</th><td><select name="currency_position"><option value="left"' . selected(yatoon_setting('currency_position','left'),'left',false) . '>' . esc_html__('Before amount', 'yatoon-menu-online-ordering') . '</option><option value="right"' . selected(yatoon_setting('currency_position','left'),'right',false) . '>' . esc_html__('After amount', 'yatoon-menu-online-ordering') . '</option></select></td></tr>'; return; }
    $value = $key==='ordering_paused' ? (int)yatoon_service_paused() : yatoon_setting($key, $field[2]);
    $is_check = $field[1] === 'checkbox';
    echo '<tr class="' . ($is_check ? 'yatoon-row-check' : '') . '"><th><label for="' . esc_attr($key) . '">' . esc_html($field[0]) . '</label></th><td>';
    if ($field[1] === 'select') {
        echo '<select id="' . esc_attr($key) . '" name="' . esc_attr($key) . '"><option value=""' . selected($value, '', false) . '>' . esc_html__('Off (hidden honeypot only)', 'yatoon-menu-online-ordering') . '</option><option value="turnstile"' . selected($value, 'turnstile', false) . '>Cloudflare Turnstile</option><option value="hcaptcha"' . selected($value, 'hcaptcha', false) . '>hCaptcha</option></select><p class="description">' . esc_html__('Customers must pass the check before any order or card payment. If it cannot load in a customer\'s browser, they are asked to retry. If your site cannot reach the provider, limited checkout attempts may be allowed per browser session, subject to a shared IP limit. Place a test order after saving the keys.', 'yatoon-menu-online-ordering') . '</p>';
    } elseif ($field[1] === 'textarea') {
        echo '<textarea class="large-text" rows="3" id="' . esc_attr($key) . '" name="' . esc_attr($key) . '">' . esc_textarea($value) . '</textarea>';
    } else {
        echo '<input id="' . esc_attr($key) . '" name="' . esc_attr($key) . '" type="' . esc_attr($field[1]) . '" value="' . esc_attr($is_check ? 1 : $value) . '"' . ($is_check ? checked($value, 1, false) : '') . ($field[1] === 'number' ? ' min="0" step="0.01"' : '') . ($field[1] === 'password' ? ' autocomplete="new-password"' : '') . '>';
    }
    echo '</td></tr>';
}

function yatoon_admin_page() {
    if (!current_user_can('manage_options')) { return; }
    $fields = yatoon_free_settings_fields();
    yatoon_menu_enqueue_appearance_admin();
    if (isset($_POST['yatoon_free_settings_save'])) {
        check_admin_referer('yatoon_free_settings');
        $yatoon_previous_pause=yatoon_service_paused();
        $currency = yatoon_currency_selection(sanitize_text_field(wp_unslash($_POST['currency_code'] ?? yatoon_currency_code())));
        if (is_wp_error($currency)) { wp_die(esc_html($currency->get_error_message())); }
        foreach ($fields as $key=>$field) {
            if ($field[1] === 'info') { continue; }
            $raw = wp_unslash($_POST[$key] ?? ''); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Every declared field is sanitized by its type below.
            if ($field[1] === 'checkbox') { $value = isset($_POST[$key]) ? 1 : 0; }
            elseif ($field[1] === 'number') { $value = max(0,min(999999,(float)sanitize_text_field($raw))); }
            elseif ($field[1] === 'phone_country') { $value = isset($_POST['restaurant_country']) ? yatoon_sanitize_phone_country($raw) : yatoon_setting('restaurant_country',yatoon_setting('phone_country','')); }
            elseif ($field[1] === 'email') { $value = sanitize_email($raw); }
            elseif ($field[1] === 'media') { $id = absint($raw); $value = $id && wp_attachment_is_image($id) ? $id : 0; }
            elseif ($field[1] === 'textarea') { $value = sanitize_textarea_field($raw); }
            elseif ($field[1] === 'layout') { $value = yatoon_menu_layout_value($raw); }
            elseif ($field[1] === 'select') { $value = sanitize_key($raw); if (!in_array($value, ['turnstile', 'hcaptcha'], true)) { $value = ''; } }
            elseif ($field[1] === 'color') { $value = sanitize_hex_color($raw) ?: $field[2]; }
            else { $value = sanitize_text_field($raw); }
            if ($key === 'currency_code') { $value = strtoupper(substr($value,0,3)); }
            if ($key === 'currency_symbol') { $value = $currency['symbol']; }
            if ($key === 'currency_code') { $value = $currency['code']; }
            if ($key === 'trusted_proxy_header') { $value = strtolower($value); if (!in_array($value, ['cf-connecting-ip', 'x-real-ip', 'x-forwarded-for'], true)) { $value = ''; } }
            if ($key === 'currency_position' && $value !== 'right') { $value = 'left'; }
            if (in_array($key,['prep_time_minutes','schedule_interval_minutes'],true)) { $value = max(5,(int)$value); }
            update_option('yatoon_menu_'.$key,$value);
        }
        $themes = yatoon_menu_visual_themes();
        $visual_theme = sanitize_key(wp_unslash($_POST['visual_theme'] ?? yatoon_menu_visual_theme_key()));
        if (isset($themes[$visual_theme])) { update_option('yatoon_menu_visual_theme', $visual_theme); }
        if ((bool)yatoon_setting('ordering_paused',0)!==$yatoon_previous_pause) { update_option('yatoon_menu_pause_until',0); }
        // Saving the same logo also refreshes an already-stale page cache.
        yatoon_menu_logo_cache_changed('yatoon_menu_restaurant_logo_id');
        yatoon_free_sync_delivery_zones();
        echo '<div class="notice notice-success"><p>' . esc_html__('Settings saved.', 'yatoon-menu-online-ordering') . '</p></div>';
        if ((int) get_option('yatoon_menu_stripe_enabled', 0) && (!get_option('yatoon_menu_' . (get_option('yatoon_menu_stripe_test_mode', 1) ? 'stripe_test_pub' : 'stripe_pub_key'), '') || !get_option('yatoon_menu_' . (get_option('yatoon_menu_stripe_test_mode', 1) ? 'stripe_test_secret' : 'stripe_secret_key'), ''))) {
            echo '<div class="notice notice-warning"><p>' . esc_html__('Stripe is on, but the publishable or secret key for the selected mode is missing. Customers will only see Pay at pickup until both keys are added.', 'yatoon-menu-online-ordering') . '</p></div>';
        }
    }
    echo '<div class="wrap yatoon-wrap"><h1>' . esc_html__( 'Yatoon Restaurant Menu — Settings', 'yatoon-menu-online-ordering' ) . '</h1>';
    yatoon_admin_launch_panel();
    echo '<p><a class="button button-primary" href="'.esc_url(admin_url('admin.php?page=yatoon-menu-hours')).'">'.esc_html__('Manage hours, holidays & kitchen capacity','yatoon-menu-online-ordering').'</a></p>';
    echo '<form method="post" class="yatoon-settings-form">'; wp_nonce_field('yatoon_free_settings');
    echo '<p class="yatoon-set-tools"><button type="button" class="button-link yatoon-set-toggle-all" data-open="1">' . esc_html__( 'Expand all', 'yatoon-menu-online-ordering' ) . '</button> &middot; <button type="button" class="button-link yatoon-set-toggle-all" data-open="0">' . esc_html__( 'Collapse all', 'yatoon-menu-online-ordering' ) . '</button></p>';
    $placed = [];
    foreach (yatoon_free_settings_groups() as $group_key => $group) {
        echo '<details id="yatoon-settings-' . esc_attr($group_key) . '" class="yatoon-set-group"' . ($group[3] ? ' open' : '') . '><summary><span class="yatoon-set-title">' . esc_html($group[0]) . '</span><span class="yatoon-set-hint">' . esc_html($group[1]) . '</span></summary><table class="form-table">';
        if ($group_key === 'look') {
            echo '</table><div class="yatoon-appearance-presets"><h3>' . esc_html__('Menu theme', 'yatoon-menu-online-ordering') . '</h3>';
            yatoon_menu_render_visual_theme_picker();
            echo '</div><table class="form-table">';
        }
        foreach ($group[2] as $key) {
            if (isset($fields[$key])) { yatoon_free_render_field($key, $fields[$key]); $placed[$key] = true; }
        }
        echo '</table></details>';
    }
    $rest = array_diff_key($fields, $placed);
    if ($rest) {
        echo '<details class="yatoon-set-group"><summary><span class="yatoon-set-title">' . esc_html__( 'Other', 'yatoon-menu-online-ordering' ) . '</span></summary><table class="form-table">';
        foreach ($rest as $key => $field) { yatoon_free_render_field($key, $field); }
        echo '</table></details>';
    }
    echo '<p class="description">' . esc_html__( 'Currency precision is derived from the currency code. Pickup is paid at the restaurant.', 'yatoon-menu-online-ordering' ) . '</p>';
    echo '<div class="yatoon-savebar"><button class="button button-primary button-large" name="yatoon_free_settings_save" value="1">' . esc_html__( 'Save settings', 'yatoon-menu-online-ordering' ) . '</button></div></form>';
    echo '<p class="description">' . esc_html__( 'Apple Pay, Google Pay, Square, PayPal, SMS alerts, delivery pricing by distance, tips and QR table ordering are available in the separately installed', 'yatoon-menu-online-ordering' ) . ' <a href="' . esc_url(yatoon_menu_upgrade_url()) . '">' . esc_html__( 'Yatoon Pro plugin', 'yatoon-menu-online-ordering' ) . '</a>.</p></div>';
}

function yatoon_admin_item_tag_labels() {
    $labels = [];
    foreach (yatoon_menu_tag_definitions() as $tag => $def) {
        if ('spice' !== $def['kind']) {
            $labels[$tag] = $def['label'];
        }
    }
    return $labels;
}

/** Spice level choices stored in the dish tags (spicy-1..3; plain spicy is the older, level-less tag). */
function yatoon_admin_spice_options() {
    return [
        ''        => __( 'Not spicy', 'yatoon-menu-online-ordering' ),
        'spicy-1' => __( 'Mild', 'yatoon-menu-online-ordering' ),
        'spicy-2' => __( 'Medium', 'yatoon-menu-online-ordering' ),
        'spicy-3' => __( 'Hot', 'yatoon-menu-online-ordering' ),
        'spicy'   => __( 'Spicy (level not set)', 'yatoon-menu-online-ordering' ),
    ];
}

function yatoon_admin_items_legacy_page() {
    if (!current_user_can('manage_options') && !current_user_can('yatoon_manage_menu')) {
        return;
    }

    $message = '';
    if (isset($_GET['yatoon_action'], $_GET['item_id']) && $_GET['yatoon_action'] === 'delete') {
        $item_id = absint($_GET['item_id']);
        if ($item_id && check_admin_referer('yatoon_delete_item_' . $item_id)) {
            global $wpdb;
            $table = esc_sql($wpdb->prefix . 'yatoon_menu_items');
            $wpdb->delete($table, ['id' => $item_id], ['%d']); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $message = '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Menu item deleted.', 'yatoon-menu-online-ordering' ) . '</p></div>';
        }
    }

    $items = yatoon_get_all_items();
    ?>
    <div class="wrap yatoon-wrap">
      <h1 class="wp-heading-inline"><?php esc_html_e( 'Menu Items', 'yatoon-menu-online-ordering' ); ?></h1><a href="<?php echo esc_url(admin_url('admin.php?page=yatoon-menu-categories')); ?>" class="page-title-action"><?php esc_html_e( 'Manage categories', 'yatoon-menu-online-ordering' ); ?></a>
      <a href="<?php echo esc_url(admin_url('admin.php?page=yatoon-menu-add')); ?>" class="page-title-action"><?php esc_html_e( 'Add Item', 'yatoon-menu-online-ordering' ); ?></a>
      <?php echo wp_kses_post($message); ?>
      <div class="yatoon-card">
        <?php if (!$items) : ?>
          <div class="yatoon-empty-state">
            <h2><?php esc_html_e( 'No menu items yet', 'yatoon-menu-online-ordering' ); ?></h2>
            <p><?php esc_html_e( 'Add your first dish or keep the sample items created during activation.', 'yatoon-menu-online-ordering' ); ?></p>
            <p><a class="button button-primary button-large" href="<?php echo esc_url(admin_url('admin.php?page=yatoon-menu-add')); ?>"><?php esc_html_e( 'Add First Menu Item', 'yatoon-menu-online-ordering' ); ?></a></p>
          </div>
        <?php else : ?>
          <div class="yatoon-admin-table-scroll">
            <table class="widefat striped yatoon-items-table yatoon-resizable-table">
              <thead><tr><th><?php esc_html_e( 'Image', 'yatoon-menu-online-ordering' ); ?></th><th><?php esc_html_e( 'Name', 'yatoon-menu-online-ordering' ); ?></th><th><?php esc_html_e( 'Category', 'yatoon-menu-online-ordering' ); ?></th><th><?php esc_html_e( 'Price', 'yatoon-menu-online-ordering' ); ?></th><th><?php esc_html_e( 'Stock', 'yatoon-menu-online-ordering' ); ?></th><th><?php esc_html_e( 'Status', 'yatoon-menu-online-ordering' ); ?></th><th><?php esc_html_e( 'Featured', 'yatoon-menu-online-ordering' ); ?></th><th><?php esc_html_e( 'Sort', 'yatoon-menu-online-ordering' ); ?></th><th><?php esc_html_e( 'Actions', 'yatoon-menu-online-ordering' ); ?></th></tr></thead>
              <tbody>
              <?php foreach ($items as $item) : ?>
                <tr>
                  <td><?php if (!empty($item->image_url)) : ?><img src="<?php echo esc_url($item->image_url); ?>" alt="" style="width:54px;height:54px;object-fit:cover;border-radius:8px"><?php else : ?><span class="yatoon-no-img"><?php esc_html_e( 'No image', 'yatoon-menu-online-ordering' ); ?></span><?php endif; ?></td>
                  <td><strong><?php echo esc_html($item->name); ?></strong><br><small><?php echo esc_html(wp_trim_words((string) $item->description, 12)); ?></small></td>
                  <td><?php echo esc_html($item->category); ?></td>
                  <td><?php echo esc_html(yatoon_admin_money($item->price)); ?></td>
                  <td><?php echo (int) $item->stock_qty < 0 ? 'Unlimited' : esc_html((string) $item->stock_qty); ?></td>
                  <td><span class="<?php echo (int) $item->active ? 'yatoon-badge-on' : 'yatoon-badge-off'; ?>"><?php echo (int) $item->active ? 'Active' : 'Hidden'; ?></span></td>
                  <td><?php echo (int) $item->featured ? 'Yes' : 'No'; ?></td>
                  <td><?php echo esc_html((string) $item->sort_order); ?></td>
                  <td>
                    <a class="button button-small" href="<?php echo esc_url(admin_url('admin.php?page=yatoon-menu-add&item_id=' . absint($item->id))); ?>"><?php esc_html_e( 'Edit', 'yatoon-menu-online-ordering' ); ?></a>
                    <a class="button button-small yatoon-del-btn" onclick="return confirm('Delete this menu item?');" href="<?php echo esc_url(wp_nonce_url(admin_url('admin.php?page=yatoon-menu-items&yatoon_action=delete&item_id=' . absint($item->id)), 'yatoon_delete_item_' . absint($item->id))); ?>"><?php esc_html_e( 'Delete', 'yatoon-menu-online-ordering' ); ?></a>
                  </td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>
    </div>
    <?php
}

function yatoon_admin_add_page() {
    if (!current_user_can('manage_options') && !current_user_can('yatoon_manage_menu')) {
        return;
    }

    $item_id = absint($_GET['item_id'] ?? 0);
    $item    = $item_id ? yatoon_get_menu_item($item_id) : null;
    $edit    = (bool) $item;
    $message = '';

    if (isset($_POST['yatoon_item_save']) && check_admin_referer('yatoon_item_save')) {
        global $wpdb;
        $table = esc_sql($wpdb->prefix . 'yatoon_menu_items');
        $availability = [
            'start' => sanitize_text_field(wp_unslash($_POST['available_from'] ?? '')),
            'end'   => sanitize_text_field(wp_unslash($_POST['available_until'] ?? '')),
        ];
        $tag_values = array_keys(yatoon_admin_item_tag_labels());
        $posted_tags = array_map('sanitize_key', (array) ($_POST['item_tags_cb'] ?? []));
        $posted_tags = array_values(array_intersect($tag_values, $posted_tags));
        $posted_spice = sanitize_key(wp_unslash($_POST['item_spice'] ?? ''));
        if ('' !== $posted_spice && array_key_exists($posted_spice, yatoon_admin_spice_options())) {
            $posted_tags[] = $posted_spice;
        }
        $modifiers = yatoon_admin_parse_modifiers_json($_POST['item_modifiers_json'] ?? '[]'); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- yatoon_admin_parse_modifiers_json() wp_unslash()es the raw JSON once, then sanitizes every field (name, price, etc.) individually; unslashing here too would double-unslash and corrupt escaped quotes inside the JSON.

        $category = yatoon_menu_category_from_request($_POST);
        if (is_wp_error($category)) { $message = '<div class="notice notice-error"><p>' . esc_html($category->get_error_message()) . '</p></div>'; } else {
        $data = [
            'name'              => sanitize_text_field(wp_unslash($_POST['item_name'] ?? '')),
            'description'       => sanitize_textarea_field(wp_unslash($_POST['item_description'] ?? '')),
            'price'             => max(0, (float) sanitize_text_field(wp_unslash($_POST['item_price'] ?? 0))),
            'category'          => $category,
            'image_url'         => esc_url_raw(wp_unslash($_POST['item_image'] ?? '')),
            'sort_order'        => (int) sanitize_text_field(wp_unslash($_POST['item_order'] ?? 0)),
            'active'            => isset($_POST['item_active']) ? 1 : 0,
            'featured'          => isset($_POST['item_featured']) ? 1 : 0,
            'modifiers_json'    => wp_json_encode($modifiers),
            'availability_json' => wp_json_encode($availability),
            'stock_qty'         => isset($_POST['item_unlimited']) ? -1 : max(0, (int) sanitize_text_field(wp_unslash($_POST['item_stock'] ?? 0))),
            'max_per_order'     => max(1, (int) sanitize_text_field(wp_unslash($_POST['item_max_per_order'] ?? 10))),
            'tags'              => implode(',', $posted_tags),
            'location_keys'     => sanitize_text_field(wp_unslash($_POST['item_location_keys'] ?? '')),
            'translations_json' => wp_json_encode(yatoon_menu_sanitize_translations($_POST['item_translations'] ?? [])), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Unslashed and sanitized per field inside yatoon_menu_sanitize_translations().
        ];

        $formats = ['%s','%s','%f','%s','%s','%d','%d','%d','%s','%s','%d','%d','%s','%s','%s'];
        $existing_id = $item_id && yatoon_get_menu_item($item_id) ? $item_id : 0;
        $saved = yatoon_menu_save_item($existing_id, $data, $formats);
        if (is_wp_error($saved)) { $message = '<div class="notice notice-error"><p>' . esc_html($saved->get_error_message()) . '</p></div>'; }
        else { $item_id = $saved; do_action('yatoon_menu_item_saved', $item_id); $message = '<div class="notice notice-success is-dismissible"><p>' . ($existing_id ? 'Menu item updated.' : 'Menu item added.') . '</p></div>'; }
        $item = $item_id ? yatoon_get_menu_item($item_id) : null;
        $edit = (bool) $item;
        }
    }

    $availability = $item && is_array($item->availability) ? $item->availability : [];
    $default_modifiers = [];
    $modifiers = $item ? $item->modifiers : $default_modifiers;
    $tag_labels = yatoon_admin_item_tag_labels();
    $item_tags = $item && is_array($item->tags) ? $item->tags : [];
    ?>
    <div class="wrap yatoon-wrap yatoon-item-editor">
      <div class="yatoon-editor-heading">
        <div><h1><?php echo esc_html($edit ? 'Edit Menu Item' : 'Add Menu Item'); ?></h1><p><?php esc_html_e( 'Set up your item, pricing and customer choices.', 'yatoon-menu-online-ordering' ); ?></p></div>
        <div class="yatoon-editor-currency"><span><?php esc_html_e( 'Menu currency', 'yatoon-menu-online-ordering' ); ?></span><strong><?php echo esc_html(yatoon_currency_code() . ' · ' . yatoon_setting('currency_symbol', '$')); ?></strong><?php if (current_user_can('manage_options')) : ?><a href="<?php echo esc_url(admin_url('admin.php?page=yatoon-menu#yatoon-settings-pricing')); ?>"><?php esc_html_e( 'Currency settings', 'yatoon-menu-online-ordering' ); ?></a><?php endif; ?></div>
      </div>
      <?php echo wp_kses_post($message); ?>
      <div class="yatoon-card">
        <form method="post">
          <?php wp_nonce_field('yatoon_item_save'); ?>
          <table class="form-table">
            <tr><th><?php esc_html_e( 'Name', 'yatoon-menu-online-ordering' ); ?></th><td><input type="text" name="item_name" class="regular-text" required value="<?php echo esc_attr($item->name ?? ''); ?>"></td></tr>
            <tr><th><?php esc_html_e( 'Description', 'yatoon-menu-online-ordering' ); ?></th><td><textarea name="item_description" class="large-text" rows="3"><?php echo esc_textarea($item->description ?? ''); ?></textarea></td></tr>
            <tr class="yatoon-translations-row"<?php echo (bool) yatoon_setting( 'customer_language_switcher', 1 ) ? '' : ' hidden style="display:none"'; // Keep the fields in the form when the switcher is off so saving never wipes stored translations. ?>><th style="vertical-align:top"><?php esc_html_e( 'Menu translations', 'yatoon-menu-online-ordering' ); ?></th><td><?php yatoon_menu_render_item_translation_fields($item); ?></td></tr>
            <tr><th><?php esc_html_e( 'Price', 'yatoon-menu-online-ordering' ); ?></th><td><span class="yatoon-money-input"><i><?php echo esc_html(yatoon_setting('currency_symbol', '$')); ?></i><input type="number" step="0.01" min="0" name="item_price" class="small-text" required value="<?php echo esc_attr($item->price ?? '0'); ?>"></span></td></tr>
            <tr><th><?php esc_html_e( 'Category', 'yatoon-menu-online-ordering' ); ?></th><td><?php yatoon_render_category_picker($item->category ?? ''); ?></td></tr>
            <tr><th><?php esc_html_e( 'Image', 'yatoon-menu-online-ordering' ); ?></th><td><input type="text" name="item_image" id="yatoon-image-url" class="large-text" value="<?php echo esc_attr($item->image_url ?? ''); ?>"> <button type="button" id="yatoon-media-btn" class="button"><?php esc_html_e( 'Choose Image', 'yatoon-menu-online-ordering' ); ?></button><br><img id="yatoon-preview" data-focus-x="<?php echo (int)(get_option('yatoon_menu_image_focus_'.($item->id??0),[50,50])[0]); ?>" data-focus-y="<?php echo (int)(get_option('yatoon_menu_image_focus_'.($item->id??0),[50,50])[1]); ?>" src="<?php echo esc_url($item->image_url ?? ''); ?>" style="margin-top:8px;max-width:200px;border-radius:8px;<?php echo empty($item->image_url) ? 'display:none' : ''; ?>" alt=""></td></tr>
            <tr><th><?php esc_html_e('Kitchen workload per serving','yatoon-menu-online-ordering'); ?></th><td><input type="number" name="item_kitchen_units" min="0" max="20" class="yatoon-kitchen-units" value="<?php echo esc_attr($item_id ? get_option('yatoon_menu_kitchen_item_units_'.$item_id,'') : ''); ?>" placeholder="<?php esc_attr_e('Category default','yatoon-menu-online-ordering'); ?>"><p class="description"><?php esc_html_e('Leave blank to inherit the category. 1 = normal, 2 = double workload, 0 = no hot-kitchen workload.','yatoon-menu-online-ordering'); ?></p></td></tr>
            <tr><th><?php esc_html_e( 'Sort Order', 'yatoon-menu-online-ordering' ); ?></th><td><input type="number" name="item_order" class="small-text" value="<?php echo esc_attr($item->sort_order ?? 0); ?>"></td></tr>
            <tr><th><?php esc_html_e( 'Stock', 'yatoon-menu-online-ordering' ); ?></th><td><input type="hidden" name="item_original_stock" value="<?php echo (int)($item->stock_qty ?? -1); ?>"><input type="number" name="item_stock" min="0" class="small-text" value="<?php echo esc_attr(max(0, (int) ($item->stock_qty ?? 0))); ?>"><label class="yatoon-stock-toggle"><input type="checkbox" name="item_unlimited" value="1" <?php checked((int) ($item->stock_qty ?? -1) < 0); ?>> <?php esc_html_e( 'Unlimited stock', 'yatoon-menu-online-ordering' ); ?></label><p class="description"><?php esc_html_e( 'Turn off unlimited stock to track the remaining quantity.', 'yatoon-menu-online-ordering' ); ?></p></td></tr>
            <tr><th><?php esc_html_e( 'Max Per Order', 'yatoon-menu-online-ordering' ); ?></th><td><input type="number" name="item_max_per_order" class="small-text" min="1" value="<?php echo esc_attr($item->max_per_order ?? 10); ?>"></td></tr>
            <tr><th><?php esc_html_e( 'Available From', 'yatoon-menu-online-ordering' ); ?></th><td><input type="time" name="available_from" value="<?php echo esc_attr($availability['start'] ?? ''); ?>"> <input type="time" name="available_until" value="<?php echo esc_attr($availability['end'] ?? ''); ?>"></td></tr>
            <?php $mod_names = array_values(array_filter(array_map(static function ($g) { return is_array($g) ? trim((string) ($g['name'] ?? '')) : ''; }, (array) $modifiers))); ?>
            <tr><th style="vertical-align:top;padding-top:14px"><?php esc_html_e( 'Modifiers', 'yatoon-menu-online-ordering' ); ?></th><td><details class="yatoon-editor-fold" id="yatoon-modifiers-fold"><summary><span class="yatoon-fold-title"><?php echo $mod_names ? esc_html(sprintf(/* translators: %d: number of option groups. */ _n('%d option group', '%d option groups', count($mod_names), 'yatoon-menu-online-ordering'), count($mod_names))) : esc_html__( 'No option groups yet', 'yatoon-menu-online-ordering' ); ?></span><?php if ($mod_names) : ?><span class="yatoon-fold-meta"><?php echo esc_html(implode(', ', $mod_names)); ?></span><?php endif; ?></summary><div class="yatoon-fold-body"><input type="hidden" name="item_modifiers_json" id="yatoon-modifiers-json" value="<?php echo esc_attr(wp_json_encode($modifiers)); ?>"><div id="yatoon-modifier-builder"></div><p id="yatoon-modifier-message" class="yatoon-mod-message" role="status" aria-live="polite"></p><button type="button" id="yatoon-add-modifier-group" class="button"><?php esc_html_e( '+ Add modifier group', 'yatoon-menu-online-ordering' ); ?></button><p class="description" style="margin-top:8px"><?php esc_html_e( 'Define option groups like Size, Extras, Spicy Level. Options with a price add to the item total.', 'yatoon-menu-online-ordering' ); ?></p><?php do_action('yatoon_after_modifier_field'); ?></div></details></td></tr>
            <tr><th><?php esc_html_e( 'Spice level', 'yatoon-menu-online-ordering' ); ?></th><td><?php $item_spice = ''; foreach ($item_tags as $item_tag) { $item_tag = yatoon_menu_tag_key($item_tag); if (0 === strpos($item_tag, 'spicy')) { $item_spice = $item_tag; break; } } ?><select name="item_spice"><?php foreach (yatoon_admin_spice_options() as $spice_value => $spice_label) : if ('spicy' === $spice_value && 'spicy' !== $item_spice) { continue; } ?><option value="<?php echo esc_attr($spice_value); ?>" <?php selected($item_spice, $spice_value); ?>><?php echo esc_html($spice_label); ?></option><?php endforeach; ?></select><p class="description"><?php esc_html_e( 'Shows chili icons on the menu. Customers can still choose their own heat with a Spicy Level option group.', 'yatoon-menu-online-ordering' ); ?></p></td></tr>
            <tr><th><?php esc_html_e( 'Tags', 'yatoon-menu-online-ordering' ); ?></th><td><div class="yatoon-check-grid"><?php $tag_defs = yatoon_menu_tag_definitions(); foreach ($tag_labels as $tag => $label) : ?><label class="yatoon-check-chip"><input type="checkbox" name="item_tags_cb[]" value="<?php echo esc_attr($tag); ?>" <?php checked(in_array($tag, array_map('yatoon_menu_tag_key', $item_tags), true), true); ?>><span class="yatoon-check-icon" aria-hidden="true"><?php echo esc_html($tag_defs[$tag]['icon'] ?? ''); ?></span><span class="yatoon-check-text"><?php echo esc_html($label); ?></span></label><?php endforeach; ?></div><p class="description"><?php esc_html_e( 'Only tick what your kitchen can stand behind. Dietary tags are shown to customers as restaurant-supplied information.', 'yatoon-menu-online-ordering' ); ?></p></td></tr>
            <?php yatoon_menu_dish_fields($item_id); ?>
            <tr><th><?php esc_html_e( 'Location Keys', 'yatoon-menu-online-ordering' ); ?></th><td><input type="text" name="item_location_keys" class="regular-text" value="<?php echo esc_attr(!empty($item->location_keys) ? implode(',', (array) $item->location_keys) : ''); ?>"><p class="description"><?php esc_html_e( 'Optional comma-separated location keys.', 'yatoon-menu-online-ordering' ); ?></p></td></tr>
            <tr><th><?php esc_html_e( 'Visibility', 'yatoon-menu-online-ordering' ); ?></th><td><label><input type="checkbox" name="item_active" <?php checked($item->active ?? 1, 1); ?>> <?php esc_html_e( 'Show on menu', 'yatoon-menu-online-ordering' ); ?></label><br><label><input type="checkbox" name="item_featured" <?php checked($item->featured ?? 0, 1); ?>> <?php esc_html_e( 'Show in featured carousel', 'yatoon-menu-online-ordering' ); ?></label></td></tr>
          </table>
          <p class="yatoon-editor-actions"><button type="submit" name="yatoon_item_save" class="button button-primary button-large"><?php echo esc_html($edit ? 'Update Item' : 'Add Item'); ?></button> <a class="button button-large" href="<?php echo esc_url(admin_url('admin.php?page=yatoon-menu-items')); ?>"><?php esc_html_e( 'Back to Items', 'yatoon-menu-online-ordering' ); ?></a></p>
        </form>
      </div>
    </div>
    <?php
}

function yatoon_admin_kitchen_page() {
    if (!yatoon_menu_can_manage_kitchen()) {
        return;
    }

    if (current_user_can('manage_options') && isset($_POST['yatoon_kitchen_language_save'])) {
        check_admin_referer('yatoon_kitchen_language_save');
        yatoon_save_language_preferences($_POST, 'kitchen');
        echo '<div class="notice notice-success"><p>'.esc_html__('Kitchen language settings saved.','yatoon-menu-online-ordering').'</p></div>';
    }
    echo '<div class="wrap yatoon-wrap"><h1>' . esc_html__('Kitchen Display', 'yatoon-menu-online-ordering') . '</h1>';
    if (current_user_can('manage_options')) {
        echo '<details class="yatoon-card" id="yatoon-kitchen-language-settings"><summary>'.esc_html__('Kitchen language settings','yatoon-menu-online-ordering').'</summary><form method="post">';
        wp_nonce_field('yatoon_kitchen_language_save');
        yatoon_render_kitchen_language_settings();
        echo '<p><button class="button button-primary" type="submit" name="yatoon_kitchen_language_save" value="1">'.esc_html__('Save kitchen language settings','yatoon-menu-online-ordering').'</button></p></form></details>';
    }


    if (shortcode_exists('yatoon_kitchen')) {
        yatoon_menu_frontend_assets();
        echo do_shortcode('[yatoon_kitchen]');
    } else {
        echo '<p>' . esc_html__('The Kitchen Display shortcode is unavailable. Please re-activate the plugin.', 'yatoon-menu-online-ordering') . '</p>';
    }

    echo '</div>';
}

function yatoon_admin_payment_badge($order) {
    $status = sanitize_key((string) $order->payment_status);
    $labels = [
        'pending' => 'Unpaid', 'paid' => 'Paid', 'refunded' => 'Refunded',
        'partially_refunded' => 'Partly refunded', 'disputed' => 'Disputed', 'chargeback' => 'Chargeback',
    ];
    $label = function_exists('yatoon_payment_status_label') ? yatoon_payment_status_label($status) : ($labels[$status] ?? ucwords(str_replace('_', ' ', $status)));
    $tones = ['paid' => 'ok', 'refunded' => 'muted', 'partially_refunded' => 'warn', 'disputed' => 'bad', 'chargeback' => 'bad', 'pending' => 'warn'];
    $tone  = $tones[$status] ?? 'muted';
    echo '<span class="yatoon-pay-badge yatoon-pay-' . esc_attr($tone) . '">' . esc_html($label) . '</span>';
}

function yatoon_admin_orders_page() {
    yatoon_staff_orders_page();
}

function yatoon_admin_print_order_ticket() {
    $order_id = absint($_GET['order_id'] ?? 0);
    if (!yatoon_menu_can_manage_orders() && !yatoon_menu_can_manage_kitchen()) { wp_die(esc_html__('Unauthorized', 'yatoon-menu-online-ordering')); }
    check_admin_referer('yatoon_print_order_ticket_' . $order_id);
    $order = yatoon_get_order($order_id);
    if (!$order) { wp_die(esc_html__('Order not found.', 'yatoon-menu-online-ordering')); }
    $sequence = yatoon_workflow_print_opened($order_id);
    $kitchen = isset($_GET['ticket']) && $_GET['ticket'] === 'kitchen'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce verified above; literal view selector.
    echo yatoon_render_order_receipt($order, $kitchen, $sequence); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Every variable is escaped by the shared renderer.
    exit;
}

function yatoon_admin_parse_modifiers($raw) {
    $lines  = preg_split('/\r\n|\r|\n/', trim((string) $raw));
    $groups = [];

    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '') {
            continue;
        }

        $parts    = array_map('trim', explode('|', $line));
        $group    = sanitize_text_field($parts[0] ?? '');
        $option   = sanitize_text_field($parts[1] ?? '');
        $price    = isset($parts[2]) ? (float) $parts[2] : 0;
        $required = !empty($parts[3]) && $parts[3] !== '0';
        $max      = isset($parts[4]) ? max(1, (int) $parts[4]) : 1;

        if ($group === '' || $option === '') {
            continue;
        }

        if (!isset($groups[$group])) {
            $groups[$group] = [
                'name'     => $group,
                'required' => $required,
                'max'      => $max,
                'options'  => [],
            ];
        }

        $groups[$group]['required'] = $required;
        $groups[$group]['max']      = $max;
        $groups[$group]['options'][] = [
            'name'  => $option,
            'price' => $price,
        ];
    }

    return array_values($groups);
}

// Parse modifier groups submitted as JSON from the visual editor
function yatoon_admin_parse_modifiers_json($raw_json) {
    $decoded = json_decode(wp_unslash((string) $raw_json), true);
    if (!is_array($decoded)) {
        return [];
    }

    $groups = [];
    foreach ($decoded as $group) {
        $name = sanitize_text_field($group['name'] ?? '');
        if ($name === '') {
            continue;
        }
        $options = [];
        foreach ((array) ($group['options'] ?? []) as $opt) {
            $opt_name = sanitize_text_field($opt['name'] ?? '');
            if ($opt_name === '') {
                continue;
            }
            $options[] = [
                'id'    => sanitize_text_field($opt['id']??('o-'.wp_generate_uuid4())),
                'name'  => $opt_name,
                'price' => max(0, (float) ($opt['price'] ?? 0)),
            ];
        }
        if (empty($options)) {
            continue;
        }
        $groups[] = [
            'id'       => sanitize_text_field($group['id']??('g-'.wp_generate_uuid4())),
            'name'     => $name,
            'required' => !empty($group['required']),
            'max'      => max(1, (int) ($group['max'] ?? 1)),
            'options'  => $options,
        ];
    }

    return $groups;
}

function yatoon_admin_modifiers_to_text($modifiers) {
    $lines = [];
    foreach ((array) $modifiers as $group) {
        foreach ((array) ($group['options'] ?? []) as $option) {
            $lines[] = implode('|', [
                $group['name'] ?? '',
                $option['name'] ?? '',
                $option['price'] ?? 0,
                !empty($group['required']) ? '1' : '0',
                $group['max'] ?? 1,
            ]);
        }
    }

    return implode("\n", $lines);
}

function yatoon_menu_handle_admin_post() {}
