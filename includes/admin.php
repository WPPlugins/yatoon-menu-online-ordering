<?php
defined('ABSPATH') || exit;

add_action('admin_menu', 'yatoon_menu_admin_menu');
add_action('admin_enqueue_scripts', 'yatoon_menu_admin_scripts');
add_action('admin_post_yatoon_export_orders_csv', 'yatoon_admin_export_orders_csv');
add_action('admin_post_yatoon_print_order_ticket', 'yatoon_admin_print_order_ticket');

function yatoon_menu_admin_menu() {
    add_menu_page('Yatoon Restaurant Menu', 'Yatoon Restaurant Menu', 'manage_options', 'yatoon-menu', 'yatoon_admin_page', 'dashicons-food', 26);
    add_submenu_page('yatoon-menu', 'Settings', 'Settings', 'manage_options', 'yatoon-menu', 'yatoon_admin_page');
    add_submenu_page('yatoon-menu', 'AI Assistant', 'AI Assistant', 'manage_options', 'yatoon-menu-ai', 'yatoon_menu_ai_admin_page');
    add_submenu_page('yatoon-menu', 'Setup Wizard', 'Setup Wizard', 'manage_options', 'yatoon-menu-setup', 'yatoon_admin_setup_wizard_page');
    add_submenu_page('yatoon-menu', 'Menu Items', 'Menu Items', 'manage_options', 'yatoon-menu-items', 'yatoon_admin_items_page');
    add_submenu_page('yatoon-menu', 'Orders', 'Orders', 'manage_options', 'yatoon-menu-orders', 'yatoon_admin_orders_page');
    add_submenu_page('yatoon-menu', 'Reservations', 'Reservations', 'manage_options', 'yatoon-menu-reservations', 'yatoon_admin_reservations_page');
    add_submenu_page('yatoon-menu', 'Kitchen Display', 'Kitchen Display', 'manage_options', 'yatoon-menu-kitchen', 'yatoon_admin_kitchen_page');
    add_submenu_page('yatoon-menu', 'Reports', 'Reports', 'manage_options', 'yatoon-menu-reports', 'yatoon_admin_reports_page');
    add_submenu_page('yatoon-menu', 'QR Tables', 'QR Tables', 'manage_options', 'yatoon-menu-qr-tables', 'yatoon_admin_qr_tables_page');
    add_submenu_page('yatoon-menu', 'Add Item', 'Add Item', 'manage_options', 'yatoon-menu-add', 'yatoon_admin_add_page');
    add_submenu_page('yatoon-menu', 'Upgrade to Pro', 'Upgrade to Pro', 'manage_options', 'yatoon-menu-upgrade', 'yatoon_admin_upgrade_page');
}

function yatoon_menu_admin_scripts($hook) {
    if (strpos($hook, 'yatoon-menu') === false) {
        return;
    }

    wp_enqueue_media();
    wp_enqueue_style('yatoon-admin', YATOON_MENU_URL . 'assets/css/admin.css', [], YATOON_MENU_VERSION);
    wp_enqueue_script('yatoon-admin', YATOON_MENU_URL . 'assets/js/admin.js', ['jquery'], YATOON_MENU_VERSION, true);
    wp_localize_script('yatoon-admin', 'yatoonAdmin', [
        'ajaxurl' => admin_url('admin-ajax.php'),
        'nonce'   => wp_create_nonce('yatoon_admin_nonce'),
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

function yatoon_admin_upgrade_banner() {
    ?>
    <div class="yatoon-upgrade-banner">
      <div>
        <h2>Upgrade to Yatoon Restaurant Menu Pro</h2>
        <p>Accept Stripe card payments, Apple Pay, Google Pay, Alipay, WeChat Pay, PayPal, and Twilio SMS notifications with the Pro add-on.</p>
      </div>
      <a class="button button-primary button-large" href="<?php echo esc_url(yatoon_menu_upgrade_url()); ?>" target="_blank" rel="noopener noreferrer">View Pro Plans</a>
    </div>
    <?php
}

function yatoon_admin_pro_locked_feature($label) {
    ?>
    <div class="yatoon-pro-lock">
      <span class="yatoon-pro-badge">Pro</span>
      <strong><?php echo esc_html($label); ?></strong>
      <p>This feature is not included in the WordPress.org free version. Install Yatoon Restaurant Menu Pro to enable it.</p>
      <a href="<?php echo esc_url(yatoon_menu_upgrade_url()); ?>" target="_blank" rel="noopener noreferrer">Upgrade to Pro</a>
    </div>
    <?php
}

function yatoon_admin_upgrade_page() {
    if (!current_user_can('manage_options')) {
        return;
    }
    ?>
    <div class="wrap yatoon-wrap">
      <h1>Upgrade to Yatoon Restaurant Menu Pro</h1>
      <div class="yatoon-card yatoon-upgrade-page-card">
        <h2>Online payments and premium restaurant tools</h2>
        <p>Yatoon Restaurant Menu Free is built for menu display and pay-at-restaurant orders. Pro is distributed outside WordPress.org and adds payment and SMS features.</p>
        <ul class="yatoon-pro-list">
          <li>Stripe credit card payments</li>
          <li>Apple Pay and Google Pay through Stripe</li>
          <li>Alipay and WeChat Pay through Stripe</li>
          <li>PayPal Smart Buttons</li>
          <li>Stripe webhook recovery for safer paid orders</li>
          <li>Twilio SMS verification and order notifications</li>
        </ul>
        <p>
          <a class="button button-primary button-large" href="<?php echo esc_url(yatoon_menu_upgrade_url()); ?>" target="_blank" rel="noopener noreferrer">View Pro Plans</a>
        </p>
        <p class="description">After purchase, download the Pro ZIP, deactivate the free version, upload Pro, and activate your license.</p>
      </div>
    </div>
    <?php
}

function yatoon_admin_dashboard_cards() {
    global $wpdb;

    $orders_table = esc_sql($wpdb->prefix . 'yatoon_orders');
    $today_start  = gmdate('Y-m-d 00:00:00', current_time('timestamp', true));
    $today_end    = gmdate('Y-m-d 23:59:59', current_time('timestamp', true));

    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Admin dashboard summary reads plugin-owned order data.
    $today_orders = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM `' . $orders_table . '` WHERE created_at BETWEEN %s AND %s', $today_start, $today_end));
    $today_sales  = (float) $wpdb->get_var($wpdb->prepare('SELECT COALESCE(SUM(total),0) FROM `' . $orders_table . '` WHERE created_at BETWEEN %s AND %s', $today_start, $today_end));
    $open_orders  = (int) $wpdb->get_var('SELECT COUNT(*) FROM `' . $orders_table . "` WHERE status IN ('new','preparing','ready')");
    // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared

    $payment_ready = function_exists('yatoon_get_stripe_publishable_key') && yatoon_get_stripe_publishable_key();
    $delivery_on   = (int) yatoon_setting('allow_delivery', 0) === 1;
    $print_ready   = (bool) yatoon_setting('cloud_print_webhook', '');
    $google_url    = yatoon_setting('google_business_url', '');
    ?>
    <div class="yatoon-ops-grid">
      <div class="yatoon-ops-card yatoon-ops-card-hero">
        <span class="yatoon-ops-label">Today</span>
        <strong>$<?php echo esc_html(number_format($today_sales, 2)); ?></strong>
        <p><?php echo esc_html((string) $today_orders); ?> orders today, <?php echo esc_html((string) $open_orders); ?> still open</p>
      </div>
      <div class="yatoon-ops-card"><span class="yatoon-dot <?php echo yatoon_setting('ordering_enabled', 0) && !yatoon_setting('ordering_paused', 0) ? 'is-on' : ''; ?>"></span><strong>Ordering</strong><p><?php echo yatoon_setting('ordering_paused', 0) ? 'Paused' : (yatoon_setting('ordering_enabled', 0) ? 'Accepting orders' : 'Disabled'); ?></p></div>
      <div class="yatoon-ops-card"><span class="yatoon-dot <?php echo $payment_ready ? 'is-on' : ''; ?>"></span><strong>Payments</strong><p><?php echo $payment_ready ? 'Configured' : 'Pay-at-restaurant mode'; ?></p></div>
      <div class="yatoon-ops-card"><span class="yatoon-dot <?php echo $delivery_on ? 'is-on' : ''; ?>"></span><strong>Delivery</strong><p><?php echo $delivery_on ? 'Delivery enabled' : 'Pickup only'; ?></p></div>
      <div class="yatoon-ops-card"><span class="yatoon-dot <?php echo $print_ready ? 'is-on' : ''; ?>"></span><strong>Kitchen Print</strong><p><?php echo $print_ready ? 'Cloud print webhook ready' : 'Use browser print/KDS'; ?></p></div>
      <div class="yatoon-ops-card"><span class="yatoon-dot <?php echo $google_url ? 'is-on' : ''; ?>"></span><strong>Google Growth</strong><p><?php echo $google_url ? 'Business link saved' : 'Add your Google Business link'; ?></p></div>
    </div>
    <?php
}

function yatoon_admin_launch_panel() {
    $menu_page_id    = (int) get_option('yatoon_menu_ordering_page_id', 0);
    $has_items       = count(yatoon_get_menu_items(true)) > 0;
    $ordering_on     = (bool) yatoon_setting('ordering_enabled', 0);
    $restaurant_name = yatoon_setting('restaurant_name', 'Your Restaurant');
    $restaurant_set  = $restaurant_name && $restaurant_name !== 'Your Restaurant';
    $email_set       = (bool) yatoon_setting('restaurant_email', '');
    $test_order_done = count(yatoon_get_orders(1)) > 0;
    $ready_items     = [
        'Restaurant profile' => $restaurant_set,
        'Menu items'         => $has_items,
        'Ordering page'      => $menu_page_id && get_post($menu_page_id),
        'Email contact'      => $email_set,
        'Checkout enabled'   => $ordering_on,
        'Test order'         => $test_order_done,
    ];
    $ready_links     = [
        'Restaurant profile' => admin_url('admin.php?page=yatoon-menu#yatoon-settings-business'),
        'Menu items'         => admin_url('admin.php?page=yatoon-menu-items'),
        'Ordering page'      => admin_url('admin.php?page=yatoon-menu-setup'),
        'Email contact'      => admin_url('admin.php?page=yatoon-menu#yatoon-settings-email'),
        'Checkout enabled'   => admin_url('admin.php?page=yatoon-menu#yatoon-settings-ordering'),
        'Test order'         => admin_url('admin.php?page=yatoon-menu-orders'),
    ];
    $ready_count = count(array_filter($ready_items));
    $ready_total = count($ready_items);
    $progress    = (int) round(($ready_count / max(1, $ready_total)) * 100);
    ?>
    <div class="yatoon-product-hero">
      <div class="yatoon-product-copy">
        <span class="yatoon-product-kicker">Commission-free ordering for WordPress restaurants</span>
        <h2>Launch restaurant ordering in a few clear steps.</h2>
        <p>Set the restaurant profile, add food, turn on checkout, then place one test pickup order before going live.</p>
        <div class="yatoon-product-actions">
          <a class="button button-primary button-large" href="<?php echo esc_url(admin_url('admin.php?page=yatoon-menu-setup')); ?>">Finish Launch Checklist</a>
          <a class="button button-large" href="<?php echo esc_url(admin_url('admin.php?page=yatoon-menu-add')); ?>">Add Menu Item</a>
          <a class="button button-large" href="<?php echo esc_url(admin_url('admin.php?page=yatoon-menu-orders')); ?>">View Orders</a>
        </div>
      </div>
      <div class="yatoon-launch-card">
        <div class="yatoon-launch-ring" style="--yatoon-progress: <?php echo esc_attr((string) $progress); ?>;">
          <span><?php echo esc_html((string) $progress); ?>%</span>
        </div>
        <strong>Launch readiness</strong>
        <p class="yatoon-launch-note">Click any todo to jump straight to that setting.</p>
        <ul>
          <?php foreach ($ready_items as $label => $done) : ?>
            <li class="<?php echo $done ? 'is-done' : 'is-todo'; ?>">
              <a href="<?php echo esc_url($ready_links[$label] ?? admin_url('admin.php?page=yatoon-menu')); ?>">
                <span><?php echo $done ? 'Ready' : 'Todo'; ?></span><?php echo esc_html($label); ?>
              </a>
            </li>
          <?php endforeach; ?>
        </ul>
      </div>
    </div>
    <?php
}

function yatoon_admin_page() {
    if (!current_user_can('manage_options')) {
        return;
    }

    $message = '';

    if (isset($_POST['yatoon_settings_save']) && check_admin_referer('yatoon_settings')) {
        $keys = [
            'ordering_enabled'         => isset($_POST['ordering_enabled']) ? 1 : 0,
            'ordering_paused'          => isset($_POST['ordering_paused']) ? 1 : 0,
            'ordering_pause_message'   => sanitize_text_field(wp_unslash($_POST['ordering_pause_message'] ?? '')),
            'closed_message'           => sanitize_text_field(wp_unslash($_POST['closed_message'] ?? '')),
            'closed_dates'             => sanitize_textarea_field(wp_unslash($_POST['closed_dates'] ?? '')),
            'email_enabled'            => isset($_POST['email_enabled']) ? 1 : 0,
            'industry_template'        => sanitize_key(wp_unslash($_POST['industry_template'] ?? 'custom')),
            'customer_accounts_enabled'=> isset($_POST['customer_accounts_enabled']) ? 1 : 0,
            'loyalty_enabled'          => isset($_POST['loyalty_enabled']) ? 1 : 0,
            'loyalty_points_per_dollar'=> max(0, (float) sanitize_text_field(wp_unslash($_POST['loyalty_points_per_dollar'] ?? 1))),
            'loyalty_reward_threshold' => max(1, (int) sanitize_text_field(wp_unslash($_POST['loyalty_reward_threshold'] ?? 100))),
            'birthday_coupon_code'      => sanitize_text_field(wp_unslash($_POST['birthday_coupon_code'] ?? '')),
            'followup_email_enabled'   => isset($_POST['followup_email_enabled']) ? 1 : 0,
            'followup_email_delay_days'=> max(1, (int) sanitize_text_field(wp_unslash($_POST['followup_email_delay_days'] ?? 7))),
            'followup_coupon_code'     => sanitize_text_field(wp_unslash($_POST['followup_coupon_code'] ?? '')),
            'followup_email_subject'   => sanitize_text_field(wp_unslash($_POST['followup_email_subject'] ?? 'Ready for your next order?')),
            'followup_email_body'      => sanitize_textarea_field(wp_unslash($_POST['followup_email_body'] ?? '')),
            'abandoned_cart_enabled'   => isset($_POST['abandoned_cart_enabled']) ? 1 : 0,
            'google_business_url'      => esc_url_raw(wp_unslash($_POST['google_business_url'] ?? '')),
            'allow_pickup'             => isset($_POST['allow_pickup']) ? 1 : 0,
            'allow_delivery'           => isset($_POST['allow_delivery']) ? 1 : 0,
            'allow_dinein'             => isset($_POST['allow_dinein']) ? 1 : 0,
            'allow_scheduled_orders'   => isset($_POST['allow_scheduled_orders']) ? 1 : 0,
            'show_hours'               => isset($_POST['show_hours']) ? 1 : 0,
            'restaurant_name'          => sanitize_text_field(wp_unslash($_POST['restaurant_name'] ?? '')),
            'restaurant_email'         => sanitize_email(wp_unslash($_POST['restaurant_email'] ?? '')),
            'restaurant_phone'         => sanitize_text_field(wp_unslash($_POST['restaurant_phone'] ?? '')),
            'restaurant_address'       => sanitize_textarea_field(wp_unslash($_POST['restaurant_address'] ?? '')),
            'business_hours'           => sanitize_text_field(wp_unslash($_POST['business_hours'] ?? '')),
            'location_name'            => sanitize_text_field(wp_unslash($_POST['location_name'] ?? '')),
            'locations'                => sanitize_textarea_field(wp_unslash($_POST['locations'] ?? '')),
            'reservation_slots'        => sanitize_text_field(wp_unslash($_POST['reservation_slots'] ?? '17:00,17:30,18:00,18:30,19:00,19:30,20:00')),
            'reservation_max_party'    => max(1, (int) sanitize_text_field(wp_unslash($_POST['reservation_max_party'] ?? 12))),
            'reservation_capacity_per_slot' => max(0, (int) sanitize_text_field(wp_unslash($_POST['reservation_capacity_per_slot'] ?? 0))),
            'reservation_request_subject' => sanitize_text_field(wp_unslash($_POST['reservation_request_subject'] ?? 'Reservation request received #{reservation_number}')),
            'reservation_request_body' => sanitize_textarea_field(wp_unslash($_POST['reservation_request_body'] ?? '')),
            'reservation_confirm_subject' => sanitize_text_field(wp_unslash($_POST['reservation_confirm_subject'] ?? 'Reservation confirmed #{reservation_number}')),
            'reservation_confirm_body' => sanitize_textarea_field(wp_unslash($_POST['reservation_confirm_body'] ?? '')),
            'reservation_cancel_subject' => sanitize_text_field(wp_unslash($_POST['reservation_cancel_subject'] ?? 'Reservation update #{reservation_number}')),
            'reservation_cancel_body' => sanitize_textarea_field(wp_unslash($_POST['reservation_cancel_body'] ?? '')),
            'prep_time_minutes'        => max(5, (int) sanitize_text_field(wp_unslash($_POST['prep_time_minutes'] ?? 20))),
            'prep_extra_unique_minutes'=> max(0, (int) sanitize_text_field(wp_unslash($_POST['prep_extra_unique_minutes'] ?? 20))),
            'prep_extra_same_minutes'  => max(0, (int) sanitize_text_field(wp_unslash($_POST['prep_extra_same_minutes'] ?? 10))),
            'ordering_start_time'      => sanitize_text_field(wp_unslash($_POST['ordering_start_time'] ?? '')),
            'ordering_end_time'        => sanitize_text_field(wp_unslash($_POST['ordering_end_time'] ?? '')),
            'schedule_interval_minutes'=> max(5, (int) sanitize_text_field(wp_unslash($_POST['schedule_interval_minutes'] ?? 15))),
            'schedule_max_days'        => max(0, (int) sanitize_text_field(wp_unslash($_POST['schedule_max_days'] ?? 7))),
            'max_orders_per_slot'      => max(0, (int) sanitize_text_field(wp_unslash($_POST['max_orders_per_slot'] ?? 0))),
            'tax_rate'                 => max(0, (float) sanitize_text_field(wp_unslash($_POST['tax_rate'] ?? 0))),
            'service_fee'              => max(0, (float) sanitize_text_field(wp_unslash($_POST['service_fee'] ?? 0))),
            'delivery_fee'             => max(0, (float) sanitize_text_field(wp_unslash($_POST['delivery_fee'] ?? 0))),
            'delivery_zones'           => sanitize_textarea_field(wp_unslash($_POST['delivery_zones'] ?? '')),
            'cloud_print_webhook'      => esc_url_raw(wp_unslash($_POST['cloud_print_webhook'] ?? '')),
            'cloud_print_token'        => sanitize_text_field(wp_unslash($_POST['cloud_print_token'] ?? '')),
            'coupon_rules'             => sanitize_textarea_field(wp_unslash($_POST['coupon_rules'] ?? '')),
            'text_banner'              => sanitize_text_field(wp_unslash($_POST['text_banner'] ?? '')),
            'hero_enabled'             => isset($_POST['hero_enabled']) ? 1 : 0,
            'hero_tag'                 => sanitize_text_field(wp_unslash($_POST['hero_tag'] ?? '')),
            'hero_title'               => sanitize_text_field(wp_unslash($_POST['hero_title'] ?? '')),
            'hero_subtitle'            => sanitize_text_field(wp_unslash($_POST['hero_subtitle'] ?? '')),
            'hero_btn_label'           => sanitize_text_field(wp_unslash($_POST['hero_btn_label'] ?? '')),
            'hero_bg'                  => sanitize_hex_color(wp_unslash($_POST['hero_bg'] ?? '#111111')),
            'text_search_placeholder'  => sanitize_text_field(wp_unslash($_POST['text_search_placeholder'] ?? '')),
            'text_add_btn'             => sanitize_text_field(wp_unslash($_POST['text_add_btn'] ?? '')),
            'text_view_order'          => sanitize_text_field(wp_unslash($_POST['text_view_order'] ?? '')),
            'text_checkout_btn'        => sanitize_text_field(wp_unslash($_POST['text_checkout_btn'] ?? '')),
            'text_place_order'         => sanitize_text_field(wp_unslash($_POST['text_place_order'] ?? '')),
            'text_pickup_notice'       => sanitize_textarea_field(wp_unslash($_POST['text_pickup_notice'] ?? '')),
            'text_featured_title'      => sanitize_text_field(wp_unslash($_POST['text_featured_title'] ?? '')),
            'email_from_name'          => sanitize_text_field(wp_unslash($_POST['email_from_name'] ?? '')),
            'email_from_addr'          => sanitize_email(wp_unslash($_POST['email_from_addr'] ?? '')),
            'email_subject'            => sanitize_text_field(wp_unslash($_POST['email_subject'] ?? '')),
            'email_body'               => sanitize_textarea_field(wp_unslash($_POST['email_body'] ?? '')),
            'email_footer'             => sanitize_textarea_field(wp_unslash($_POST['email_footer'] ?? '')),
            'order_status_page_url'    => esc_url_raw(wp_unslash($_POST['order_status_page_url'] ?? '')),
            'order_status_contact_required' => isset($_POST['order_status_contact_required']) ? 1 : 0,
            'special_instructions_enabled' => isset($_POST['special_instructions_enabled']) ? 1 : 0,
            'customer_accounts_enabled'=> isset($_POST['customer_accounts_enabled']) ? 1 : 0,
            'tip_option_1'             => max(0, (float) sanitize_text_field(wp_unslash($_POST['tip_option_1'] ?? 15))),
            'tip_option_2'             => max(0, (float) sanitize_text_field(wp_unslash($_POST['tip_option_2'] ?? 18))),
            'tip_option_3'             => max(0, (float) sanitize_text_field(wp_unslash($_POST['tip_option_3'] ?? 20))),
            'nav_bg'                   => sanitize_hex_color(wp_unslash($_POST['nav_bg'] ?? '#ffffff')),
            'tab_color'                => sanitize_hex_color(wp_unslash($_POST['tab_color'] ?? '#666666')),
            'tab_active_bg'            => sanitize_hex_color(wp_unslash($_POST['tab_active_bg'] ?? '#111111')),
            'tab_fontsize'             => (int) sanitize_text_field(wp_unslash($_POST['tab_fontsize'] ?? 14)),
            'heading_color'            => sanitize_hex_color(wp_unslash($_POST['heading_color'] ?? '#111111')),
            'heading_line'             => sanitize_hex_color(wp_unslash($_POST['heading_line'] ?? '#ebebeb')),
            'price_color'              => sanitize_hex_color(wp_unslash($_POST['price_color'] ?? '#111111')),
            'btn_bg'                   => sanitize_hex_color(wp_unslash($_POST['btn_bg'] ?? '#111111')),
            'btn_color'                => sanitize_hex_color(wp_unslash($_POST['btn_color'] ?? '#ffffff')),
            'btn_radius'               => (int) sanitize_text_field(wp_unslash($_POST['btn_radius'] ?? 999)),
            'menu_layout'              => sanitize_text_field(wp_unslash($_POST['menu_layout'] ?? 'single')),
        ];

        $templates = yatoon_menu_industry_templates();
        if (!isset($templates[$keys['industry_template']])) {
            $keys['industry_template'] = 'custom';
        }
        if (!empty($_POST['apply_industry_template']) && !empty($templates[$keys['industry_template']]['settings'])) {
            foreach ($templates[$keys['industry_template']]['settings'] as $preset_key => $preset_value) {
                $keys[$preset_key] = $preset_value;
            }
            $keys['hero_enabled'] = 1;
        }

        $extra_fields = apply_filters('yatoon_settings_extra_fields', []);
        foreach ($extra_fields as $key => $field) {
            $type = $field['type'] ?? 'text';
            if ($type === 'checkbox') {
                $keys[$key] = isset($_POST[$key]) ? 1 : 0;
            } elseif ($type === 'url') {
                $keys[$key] = esc_url_raw(wp_unslash($_POST[$key] ?? ''));
            } else {
                $keys[$key] = sanitize_text_field(wp_unslash($_POST[$key] ?? ($field['default'] ?? '')));
            }
        }

        foreach ($keys as $key => $value) {
            if (function_exists('yatoon_security_is_protected_setting') && yatoon_security_is_protected_setting($key)) {
                continue;
            }
            update_option('yatoon_menu_' . $key, $value);
        }

        $message = '<div class="notice notice-success is-dismissible"><p>Settings saved.</p></div>';
    }

    $default_body = "Hi {customer_name},\n\nThank you for your order!\n\nOrder #: {order_number}\nItems: {items}\nTotal: {total}\nService: {fulfillment_label}\nPickup Time: {pickup_time}\n\n{restaurant_name}\n{restaurant_address}\n{restaurant_phone}";
    ?>
    <div class="wrap yatoon-wrap">
      <h1>Yatoon Restaurant Menu</h1>
      <?php echo wp_kses_post($message); ?>
      <?php yatoon_admin_upgrade_banner(); ?>
      <?php yatoon_admin_launch_panel(); ?>
      <?php yatoon_admin_dashboard_cards(); ?>
      <form method="post">
        <?php wp_nonce_field('yatoon_settings'); ?>

        <div class="yatoon-card">
          <h2>Shortcode</h2>
          <code class="yatoon-code">[yatoon_menu]</code>
          <p class="description">Kitchen screen: <code>[yatoon_kitchen]</code> | Order status page: <code>[yatoon_order_status]</code></p>
        </div>

        <div class="yatoon-card yatoon-growth-card">
          <h2>Growth Tools</h2>
          <table class="form-table">
            <tr><th>Loyalty Points</th><td><label><input type="checkbox" name="loyalty_enabled" <?php checked(yatoon_setting('loyalty_enabled', 1), 1); ?>> Give signed-in customers points after each order</label></td></tr>
            <tr><th>Points Rule</th><td><input type="number" step="0.1" min="0" name="loyalty_points_per_dollar" class="small-text" value="<?php echo esc_attr(yatoon_setting('loyalty_points_per_dollar', 1)); ?>"> points per $1, reward reminder every <input type="number" min="1" name="loyalty_reward_threshold" class="small-text" value="<?php echo esc_attr(yatoon_setting('loyalty_reward_threshold', 100)); ?>"> points</td></tr>
            <tr><th>Birthday Coupon</th><td><input type="text" name="birthday_coupon_code" class="regular-text" value="<?php echo esc_attr(yatoon_setting('birthday_coupon_code', 'BIRTHDAY')); ?>"><p class="description">Use this code in your birthday emails, printed cards, or SMS campaigns.</p></td></tr>
            <tr><th>Follow-up Email</th><td><label><input type="checkbox" name="followup_email_enabled" <?php checked(yatoon_setting('followup_email_enabled', 0), 1); ?>> Email customers after an order</label> <input type="number" min="1" name="followup_email_delay_days" class="small-text" value="<?php echo esc_attr(yatoon_setting('followup_email_delay_days', 7)); ?>"> days later</td></tr>
            <tr><th>Follow-up Coupon</th><td><input type="text" name="followup_coupon_code" class="regular-text" value="<?php echo esc_attr(yatoon_setting('followup_coupon_code', 'WELCOME10')); ?>"></td></tr>
            <tr><th>Follow-up Subject</th><td><input type="text" name="followup_email_subject" class="large-text" value="<?php echo esc_attr(yatoon_setting('followup_email_subject', 'Ready for your next order?')); ?>"></td></tr>
            <tr><th>Follow-up Body</th><td><textarea name="followup_email_body" class="large-text" rows="5"><?php echo esc_textarea(yatoon_setting('followup_email_body', "Hi {customer_name},\n\nThanks again for ordering from {restaurant_name}. We would love to cook for you again soon.\n\n{coupon_line}\n\nOrder online: {ordering_url}")); ?></textarea><p class="description">Placeholders: <code>{customer_name}</code>, <code>{restaurant_name}</code>, <code>{coupon_code}</code>, <code>{coupon_line}</code>, <code>{ordering_url}</code>.</p></td></tr>
            <tr><th>Abandoned Cart</th><td><label><input type="checkbox" name="abandoned_cart_enabled" <?php checked(yatoon_setting('abandoned_cart_enabled', 0), 1); ?>> Reserve this campaign slot for cart recovery when email capture is enabled</label></td></tr>
            <tr><th>Google Business URL</th><td><input type="url" name="google_business_url" class="large-text" value="<?php echo esc_attr(yatoon_setting('google_business_url', '')); ?>" placeholder="https://g.page/r/..."><p class="description">Use this to point customers toward reviews and your Google ordering/discovery profile.</p></td></tr>
          </table>
        </div>

        <div class="yatoon-card" id="yatoon-settings-business">
          <h2>Restaurant</h2>
          <table class="form-table">
            <tr><th>Name</th><td><input type="text" name="restaurant_name" class="regular-text" value="<?php echo esc_attr(yatoon_setting('restaurant_name', 'Your Restaurant')); ?>"></td></tr>
            <tr><th>Location Label</th><td><input type="text" name="location_name" class="regular-text" value="<?php echo esc_attr(yatoon_setting('location_name', 'Main Location')); ?>"><p class="description">Used on orders and for future multi-location expansion.</p></td></tr>
            <tr><th>Locations</th><td><textarea name="locations" id="yatoon-locations-raw" class="large-text code yatoon-visual-source" rows="4" placeholder="main|Main Location|Mon-Sun 11 AM - 9 PM|123 Main St"><?php echo esc_textarea(yatoon_setting('locations', '')); ?></textarea><div id="yatoon-locations-editor" class="yatoon-rule-editor" data-target="yatoon-locations-raw" data-kind="locations"></div><p class="description">One location per line: <code>key|Name|Hours|Address</code>. Menu items can be limited to specific keys.</p></td></tr>
            <tr><th>Restaurant Email</th><td><input type="email" name="restaurant_email" class="regular-text" value="<?php echo esc_attr(yatoon_setting('restaurant_email', '')); ?>"></td></tr>
            <tr><th>Phone</th><td><input type="text" name="restaurant_phone" class="regular-text" value="<?php echo esc_attr(yatoon_setting('restaurant_phone', '')); ?>"></td></tr>
            <tr><th>Address</th><td><textarea name="restaurant_address" class="large-text" rows="2"><?php echo esc_textarea(yatoon_setting('restaurant_address', '')); ?></textarea></td></tr>
            <tr><th>Business Hours</th><td><input type="text" name="business_hours" class="regular-text" value="<?php echo esc_attr(yatoon_setting('business_hours', '')); ?>" placeholder="Mon-Sun | 11 AM - 9 PM"></td></tr>
            <tr><th>Show Hours</th><td><label><input type="checkbox" name="show_hours" <?php checked(yatoon_setting('show_hours', 1), 1); ?>> Show hours on menu</label></td></tr>
          </table>
        </div>

        <div class="yatoon-card" id="yatoon-settings-ordering">
          <h2>Ordering Controls</h2>
          <table class="form-table">
            <tr><th>Online Ordering</th><td><label><input type="checkbox" name="ordering_enabled" <?php checked(yatoon_setting('ordering_enabled', 0), 1); ?>> Enable checkout</label></td></tr>
            <tr><th>Pause Orders</th><td><label><input type="checkbox" name="ordering_paused" <?php checked(yatoon_setting('ordering_paused', 0), 1); ?>> Temporarily stop accepting new orders</label></td></tr>
            <tr><th>Pause Message</th><td><input type="text" name="ordering_pause_message" class="large-text" value="<?php echo esc_attr(yatoon_setting('ordering_pause_message', 'Online ordering is temporarily paused. Please try again later.')); ?>"></td></tr>
            <tr><th>Closed Dates</th><td>
              <textarea name="closed_dates" id="yatoon-closed-dates-raw" class="large-text code yatoon-visual-source" rows="4" placeholder="2026-12-25|Closed for Christmas"><?php echo esc_textarea(yatoon_setting('closed_dates', '')); ?></textarea><div id="yatoon-closed-dates-editor" class="yatoon-rule-editor" data-target="yatoon-closed-dates-raw" data-kind="closed_dates"></div>
              <p class="description">Optional. One date per line: <code>YYYY-MM-DD|Message</code>. Orders are blocked on matching dates in the site timezone.</p>
            </td></tr>
            <tr><th>Closed Message</th><td><input type="text" name="closed_message" class="large-text" value="<?php echo esc_attr(yatoon_setting('closed_message', 'Online ordering is closed today. Please choose another day.')); ?>"></td></tr>
            <tr><th>Online Payments</th><td><?php yatoon_admin_pro_locked_feature('Stripe cards, Apple Pay, Google Pay, Alipay, WeChat Pay, and PayPal'); ?></td></tr>
            <tr><th>Email Confirmations</th><td><label><input type="checkbox" name="email_enabled" <?php checked(yatoon_setting('email_enabled', 1), 1); ?>> Send customer confirmation emails</label></td></tr>
            <tr><th>SMS Verification</th><td><?php yatoon_admin_pro_locked_feature('Twilio SMS verification and SMS order notifications'); ?></td></tr>
            <tr><th>Customer Accounts</th><td><label><input type="checkbox" name="customer_accounts_enabled" <?php checked(yatoon_setting('customer_accounts_enabled', 1), 1); ?>> Enable native sign in, favorites, and order history</label></td></tr>
            <tr><th>Fulfillment Types</th><td>
              <label><input type="checkbox" name="allow_pickup" <?php checked(yatoon_setting('allow_pickup', 1), 1); ?>> Pickup</label><br>
              <label><input type="checkbox" name="allow_delivery" <?php checked(yatoon_setting('allow_delivery', 0), 1); ?>> Delivery</label><br>
              <label><input type="checkbox" name="allow_dinein" <?php checked(yatoon_setting('allow_dinein', 0), 1); ?>> Dine-in / QR ordering</label>
            </td></tr>
            <tr><th>Scheduled Orders</th><td><label><input type="checkbox" name="allow_scheduled_orders" <?php checked(yatoon_setting('allow_scheduled_orders', 1), 1); ?>> Allow customers to choose a later time</label></td></tr>
            <tr><th>Smart Prep Time</th><td>
              Base <input type="number" min="5" name="prep_time_minutes" class="small-text" value="<?php echo esc_attr(yatoon_setting('prep_time_minutes', 20)); ?>"> min
              &nbsp; Different item +<input type="number" min="0" name="prep_extra_unique_minutes" class="small-text" value="<?php echo esc_attr(yatoon_setting('prep_extra_unique_minutes', 20)); ?>"> min
              &nbsp; Same item +<input type="number" min="0" name="prep_extra_same_minutes" class="small-text" value="<?php echo esc_attr(yatoon_setting('prep_extra_same_minutes', 10)); ?>"> min
              <p class="description">Example: 1 dish uses the base time. Each different dish adds the different-item time. Extra quantity of the same dish adds the same-item time.</p>
            </td></tr>
            <tr><th>Ordering Window</th><td><input type="time" name="ordering_start_time" value="<?php echo esc_attr(yatoon_setting('ordering_start_time', '')); ?>"> <input type="time" name="ordering_end_time" value="<?php echo esc_attr(yatoon_setting('ordering_end_time', '')); ?>"><p class="description">Optional daily service window for scheduled orders.</p></td></tr>
            <tr><th>Schedule Interval</th><td><input type="number" min="5" step="5" name="schedule_interval_minutes" class="small-text" value="<?php echo esc_attr(yatoon_setting('schedule_interval_minutes', 15)); ?>"> minutes</td></tr>
            <tr><th>Max Scheduled Orders</th><td><input type="number" min="0" name="max_orders_per_slot" class="small-text" value="<?php echo esc_attr(yatoon_setting('max_orders_per_slot', 0)); ?>"> per time slot <p class="description">Use 0 for unlimited.</p></td></tr>
            <tr><th>Advance Scheduling</th><td><input type="number" min="0" name="schedule_max_days" class="small-text" value="<?php echo esc_attr(yatoon_setting('schedule_max_days', 7)); ?>"> days</td></tr>
            <tr><th>Reservation Slots</th><td><input type="text" name="reservation_slots" id="yatoon-reservation-slots-raw" class="large-text yatoon-visual-source" value="<?php echo esc_attr(yatoon_setting('reservation_slots', '17:00,17:30,18:00,18:30,19:00,19:30,20:00')); ?>"><div id="yatoon-reservation-slots-editor" class="yatoon-rule-editor" data-target="yatoon-reservation-slots-raw" data-kind="reservation_slots"></div><p class="description">Times used by <code>[yatoon_reservations]</code>.</p></td></tr>
            <tr><th>Max Reservation Party</th><td><input type="number" min="1" name="reservation_max_party" class="small-text" value="<?php echo esc_attr(yatoon_setting('reservation_max_party', 12)); ?>"></td></tr>
            <tr><th>Reservation Capacity</th><td><input type="number" min="0" name="reservation_capacity_per_slot" class="small-text" value="<?php echo esc_attr(yatoon_setting('reservation_capacity_per_slot', 0)); ?>"> guests per location/time slot <p class="description">Use 0 for unlimited.</p></td></tr>
            <tr><th>Tax Rate (%)</th><td><input type="number" step="0.01" min="0" name="tax_rate" class="small-text" value="<?php echo esc_attr(yatoon_setting('tax_rate', 0)); ?>"></td></tr>
            <tr><th>Service Fee</th><td><input type="number" step="0.01" min="0" name="service_fee" class="small-text" value="<?php echo esc_attr(yatoon_setting('service_fee', 0)); ?>"></td></tr>
            <tr><th>Delivery Fee</th><td><input type="number" step="0.01" min="0" name="delivery_fee" class="small-text" value="<?php echo esc_attr(yatoon_setting('delivery_fee', 0)); ?>"></td></tr>
            <tr><th>Delivery Zones</th><td>
              <textarea name="delivery_zones" id="yatoon-delivery-zones-raw" class="large-text code yatoon-visual-source" rows="5" placeholder="Downtown|46204,46225|25|3.99|35 min"><?php echo esc_textarea(yatoon_setting('delivery_zones', '')); ?></textarea><div id="yatoon-delivery-zones-editor" class="yatoon-rule-editor" data-target="yatoon-delivery-zones-raw" data-kind="delivery_zones"></div>
              <p class="description">Optional. One zone per line: <code>Name|ZIP or keywords|Minimum order|Delivery fee|ETA</code>. If zones are listed, delivery addresses must match one of them.</p>
            </td></tr>
            <tr><th>Cloud Print Webhook</th><td><input type="url" name="cloud_print_webhook" class="large-text" value="<?php echo esc_attr(yatoon_setting('cloud_print_webhook', '')); ?>" placeholder="https://print-service.example/webhook"><p class="description">Optional. Send new-order ticket JSON to a print bridge or cloud printer service.</p></td></tr>
            <tr><th>Cloud Print Token</th><td><input type="text" name="cloud_print_token" class="regular-text" value="<?php echo esc_attr(yatoon_setting('cloud_print_token', '')); ?>" placeholder="Optional shared secret"></td></tr>
            <tr><th>Online Tip Percentages</th><td>
              <input type="number" step="0.01" min="0" name="tip_option_1" class="small-text" value="<?php echo esc_attr(yatoon_setting('tip_option_1', 15)); ?>">%
              <input type="number" step="0.01" min="0" name="tip_option_2" class="small-text" value="<?php echo esc_attr(yatoon_setting('tip_option_2', 18)); ?>">%
              <input type="number" step="0.01" min="0" name="tip_option_3" class="small-text" value="<?php echo esc_attr(yatoon_setting('tip_option_3', 20)); ?>">%
              <p class="description">Shown only when an online payment method is available in Pro.</p>
            </td></tr>
          </table>
        </div>

        <div class="yatoon-card">
          <h2>Coupons</h2>
          <p class="description">One rule per line: <code>CODE|percent|10|20|10% off over $20</code> or <code>SAVE5|fixed|5|0|$5 off</code></p>
          <p class="description">Add coupon codes below. Each row is one coupon.</p>
          <div id="yatoon-coupon-manager" style="border:1px solid #ddd;border-radius:6px;overflow:hidden;margin-bottom:8px">
            <table style="width:100%;border-collapse:collapse;font-size:13px">
              <thead><tr style="background:#f9f9f9;border-bottom:1px solid #ddd">
                <th style="padding:8px 10px;text-align:left;font-weight:600;width:130px">Code</th>
                <th style="padding:8px 10px;text-align:left;font-weight:600;width:100px">Type</th>
                <th style="padding:8px 10px;text-align:left;font-weight:600;width:80px">Amount</th>
                <th style="padding:8px 10px;text-align:left;font-weight:600;width:100px">Min. Order</th>
                <th style="padding:8px 10px;text-align:left;font-weight:600">Label / Note</th>
                <th style="padding:8px 10px;width:40px"></th>
              </tr></thead>
              <tbody id="yatoon-coupon-rows">
                <?php
                $coupon_rules = yatoon_parse_coupon_rules();
                if (empty($coupon_rules)) {
                    $coupon_rules = [
                        'WELCOME10' => ['code'=>'WELCOME10','type'=>'percent','amount'=>10,'minimum'=>20,'label'=>'10% off over $20'],
                        'SAVE5'     => ['code'=>'SAVE5','type'=>'fixed','amount'=>5,'minimum'=>0,'label'=>'$5 off any order'],
                    ];
                }
                foreach ($coupon_rules as $c) : ?>
                <tr class="yatoon-coupon-row" style="border-bottom:1px solid #f0f0f0">
                  <td style="padding:6px 10px"><input type="text" class="yc-code" style="width:100%;font-family:monospace;font-weight:600;text-transform:uppercase" value="<?php echo esc_attr($c['code']); ?>"></td>
                  <td style="padding:6px 10px">
                    <select class="yc-type" style="width:100%">
                      <option value="percent" <?php selected($c['type'],'percent'); ?>>% Off</option>
                      <option value="fixed" <?php selected($c['type'],'fixed'); ?>>$ Fixed</option>
                    </select>
                  </td>
                  <td style="padding:6px 10px"><input type="number" class="yc-amount" step="0.01" min="0" style="width:100%" value="<?php echo esc_attr($c['amount']); ?>"></td>
                  <td style="padding:6px 10px"><input type="number" class="yc-min" step="0.01" min="0" style="width:100%" value="<?php echo esc_attr($c['minimum']); ?>"></td>
                  <td style="padding:6px 10px"><input type="text" class="yc-label" style="width:100%" value="<?php echo esc_attr($c['label']); ?>"></td>
                  <td style="padding:6px 10px;text-align:center"><button type="button" class="yatoon-del-coupon button" style="color:#d63638;border-color:#d63638;padding:2px 8px">✕</button></td>
                </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <button type="button" id="yatoon-add-coupon" class="button">+ Add Coupon</button>
          <input type="hidden" name="coupon_rules" id="yatoon-coupon-rules-hidden" value="<?php echo esc_attr(yatoon_setting('coupon_rules', '')); ?>">
          <p class="description" style="margin-top:8px">
            <strong>Type:</strong> "% Off" = percentage discount | "$ Fixed" = dollar amount off<br>
            <strong>Min. Order:</strong> minimum subtotal required (0 = no minimum)<br>
            <strong>Label:</strong> internal note shown in order details
          </p>
        </div>

        <div class="yatoon-card">
          <h2>Customer Text</h2>
          <table class="form-table">
            <tr><th>Banner</th><td><input type="text" name="text_banner" class="regular-text" value="<?php echo esc_attr(yatoon_setting('text_banner', 'Order for Pickup')); ?>"></td></tr>
            <tr>
              <th>Hero Promo Banner</th>
              <td>
                <label><input type="checkbox" name="hero_enabled" <?php checked(yatoon_setting('hero_enabled', 0), 1); ?>> Enable hero promotional banner at top of menu</label>
                <div id="yatoon-hero-fields" style="margin-top:12px;padding:12px;background:#f9f9f9;border-radius:6px;border:1px solid #e0e0e0;<?php echo yatoon_setting('hero_enabled', 0) ? '' : 'display:none'; ?>">
                  <table class="form-table" style="margin:0">
                    <tr><th style="padding:4px 0;width:120px">Tag line</th><td><input type="text" name="hero_tag" class="regular-text" value="<?php echo esc_attr(yatoon_setting('hero_tag', 'Limited time')); ?>" placeholder="Limited time"></td></tr>
                    <tr><th style="padding:4px 0">Headline</th><td><input type="text" name="hero_title" class="regular-text" value="<?php echo esc_attr(yatoon_setting('hero_title', 'Free delivery this weekend')); ?>"></td></tr>
                    <tr><th style="padding:4px 0">Subtitle</th><td><input type="text" name="hero_subtitle" class="regular-text" value="<?php echo esc_attr(yatoon_setting('hero_subtitle', '')); ?>" placeholder="Use code WEEKEND at checkout"></td></tr>
                    <tr><th style="padding:4px 0">Button Label</th><td><input type="text" name="hero_btn_label" class="regular-text" value="<?php echo esc_attr(yatoon_setting('hero_btn_label', 'Order now')); ?>"></td></tr>
                    <tr><th style="padding:4px 0">Background Color</th><td><input type="color" name="hero_bg" value="<?php echo esc_attr(yatoon_setting('hero_bg', '#111111')); ?>"></td></tr>
                  </table>
                </div>
              </td>
            </tr>
            <tr><th>Featured Title</th><td><input type="text" name="text_featured_title" class="regular-text" value="<?php echo esc_attr(yatoon_setting('text_featured_title', 'Featured Items')); ?>"></td></tr>
            <tr><th>Search Placeholder</th><td><input type="text" name="text_search_placeholder" class="regular-text" value="<?php echo esc_attr(yatoon_setting('text_search_placeholder', 'Search menu...')); ?>"></td></tr>
            <tr><th>Add Button</th><td><input type="text" name="text_add_btn" class="regular-text" value="<?php echo esc_attr(yatoon_setting('text_add_btn', 'Add {qty} to order - ${total}')); ?>"></td></tr>
            <tr><th>View Order</th><td><input type="text" name="text_view_order" class="regular-text" value="<?php echo esc_attr(yatoon_setting('text_view_order', 'View Order')); ?>"></td></tr>
            <tr><th>Checkout</th><td><input type="text" name="text_checkout_btn" class="regular-text" value="<?php echo esc_attr(yatoon_setting('text_checkout_btn', 'Proceed to Checkout')); ?>"></td></tr>
            <tr><th>Place Order</th><td><input type="text" name="text_place_order" class="regular-text" value="<?php echo esc_attr(yatoon_setting('text_place_order', 'Place Order')); ?>"></td></tr>
            <tr><th>Pickup Notice</th><td><textarea name="text_pickup_notice" class="large-text" rows="2"><?php echo esc_textarea(yatoon_setting('text_pickup_notice', 'Pickup is available for this order.')); ?></textarea></td></tr>
          </table>
        </div>

        <div class="yatoon-card" id="yatoon-settings-email">
          <h2>Emails & SMS</h2>
          <table class="form-table">
            <tr><th>Email From Name</th><td><input type="text" name="email_from_name" class="regular-text" value="<?php echo esc_attr(yatoon_setting('email_from_name', yatoon_setting('restaurant_name', 'Restaurant'))); ?>"></td></tr>
            <tr><th>Email From Address</th><td><input type="email" name="email_from_addr" class="regular-text" value="<?php echo esc_attr(yatoon_setting('email_from_addr', '')); ?>"></td></tr>
            <tr><th>Email Subject</th><td><input type="text" name="email_subject" class="large-text" value="<?php echo esc_attr(yatoon_setting('email_subject', 'Your Order #{order_number} is Confirmed!')); ?>"></td></tr>
            <tr><th>Email Body</th><td><textarea name="email_body" class="large-text" rows="10"><?php echo esc_textarea(yatoon_setting('email_body', $default_body)); ?></textarea></td></tr>
            <tr><th>Email Footer</th><td><textarea name="email_footer" class="large-text" rows="3"><?php echo esc_textarea(yatoon_setting('email_footer', '')); ?></textarea></td></tr>
            <tr><th>Reservation Request Email</th><td><input type="text" name="reservation_request_subject" class="large-text" value="<?php echo esc_attr(yatoon_setting('reservation_request_subject', 'Reservation request received #{reservation_number}')); ?>"><textarea name="reservation_request_body" class="large-text" rows="4"><?php echo esc_textarea(yatoon_setting('reservation_request_body', "Hi {customer_name},\n\nWe received your reservation request for {party_size} guests on {reservation_date} at {reservation_time}.\n\nWe will confirm shortly.\n\n{restaurant_name}")); ?></textarea></td></tr>
            <tr><th>Reservation Confirm Email</th><td><input type="text" name="reservation_confirm_subject" class="large-text" value="<?php echo esc_attr(yatoon_setting('reservation_confirm_subject', 'Reservation confirmed #{reservation_number}')); ?>"><textarea name="reservation_confirm_body" class="large-text" rows="4"><?php echo esc_textarea(yatoon_setting('reservation_confirm_body', "Hi {customer_name},\n\nYour reservation is confirmed for {party_size} guests on {reservation_date} at {reservation_time}.\n\n{restaurant_name}")); ?></textarea></td></tr>
            <tr><th>Reservation Cancel Email</th><td><input type="text" name="reservation_cancel_subject" class="large-text" value="<?php echo esc_attr(yatoon_setting('reservation_cancel_subject', 'Reservation update #{reservation_number}')); ?>"><textarea name="reservation_cancel_body" class="large-text" rows="4"><?php echo esc_textarea(yatoon_setting('reservation_cancel_body', "Hi {customer_name},\n\nYour reservation request #{reservation_number} has been cancelled. Please contact us if you need help.\n\n{restaurant_name}")); ?></textarea></td></tr>
            <tr><th>Order Status Page URL</th><td><input type="url" name="order_status_page_url" class="large-text" value="<?php echo esc_attr(yatoon_setting('order_status_page_url', '')); ?>"><p class="description">Full URL of the page with <code>[yatoon_order_status]</code>. Included in all customer status emails so they can track their order.</p></td></tr>
            <tr><th>Status Page Privacy</th><td><label><input type="checkbox" name="order_status_contact_required" value="1" <?php checked(yatoon_setting('order_status_contact_required', 1), 1); ?>> Require email or phone verification when the tracking link does not include a secure key</label></td></tr>
            <tr><th>Special Instructions</th><td><label><input type="checkbox" name="special_instructions_enabled" value="1" <?php checked(yatoon_setting('special_instructions_enabled', 1), 1); ?>> Show free-text "Special instructions" box in the item modal</label></td></tr>
            <tr><th>Customer Accounts</th><td><label><input type="checkbox" name="customer_accounts_enabled" value="1" <?php checked(yatoon_setting('customer_accounts_enabled', 1), 1); ?>> Enable customer accounts (sign-in, order history, favorites, addresses)</label></td></tr>
            <tr><th>SMS Notifications</th><td><?php yatoon_admin_pro_locked_feature('Twilio SMS setup for customer updates and restaurant alerts'); ?></td></tr>
          </table>
        </div>

        <?php $extra_fields = apply_filters('yatoon_settings_extra_fields', []); ?>
        <?php if (!empty($extra_fields)) : ?>
        <div class="yatoon-card">
          <h2>Kitchen Alerts</h2>
          <table class="form-table">
            <?php foreach ($extra_fields as $key => $field) :
                $type    = $field['type'] ?? 'text';
                $default = $field['default'] ?? '';
                $value   = yatoon_setting($key, $default);
                ?>
                <tr>
                  <th><?php echo esc_html($field['label'] ?? $key); ?></th>
                  <td>
                    <?php if ($type === 'checkbox') : ?>
                      <label><input type="checkbox" name="<?php echo esc_attr($key); ?>" value="1" <?php checked($value, 1); ?>> <?php echo esc_html($field['desc'] ?? ''); ?></label>
                    <?php elseif ($type === 'url') : ?>
                      <input type="url" name="<?php echo esc_attr($key); ?>" class="large-text" value="<?php echo esc_attr($value); ?>">
                      <?php if (!empty($field['desc'])) : ?><p class="description"><?php echo esc_html($field['desc']); ?></p><?php endif; ?>
                    <?php else : ?>
                      <input type="text" name="<?php echo esc_attr($key); ?>" class="regular-text" value="<?php echo esc_attr($value); ?>">
                      <?php if (!empty($field['desc'])) : ?><p class="description"><?php echo esc_html($field['desc']); ?></p><?php endif; ?>
                    <?php endif; ?>
                  </td>
                </tr>
            <?php endforeach; ?>
          </table>
        </div>
        <?php endif; ?>

        <div class="yatoon-card">
          <h2>Appearance</h2>
          <?php
          $industry_templates = yatoon_menu_industry_templates();
          $current_template   = yatoon_setting('industry_template', 'custom');
          $current_label      = $industry_templates[$current_template]['label'] ?? 'Custom';
          ?>
          <div class="yatoon-template-status">
            <strong>Current style: <?php echo esc_html($current_label); ?></strong>
            <span>Pick a template, check Apply template, then save to copy its colors and customer-facing text.</span>
          </div>
          <div class="yatoon-template-grid" aria-label="Industry templates">
            <?php foreach ($industry_templates as $template_key => $template) : ?>
              <label class="yatoon-template-option <?php echo $current_template === $template_key ? 'is-selected' : ''; ?>">
                <input type="radio" name="industry_template" value="<?php echo esc_attr($template_key); ?>" <?php checked($current_template, $template_key); ?>>
                <span>
                  <strong><?php echo esc_html($template['label']); ?></strong>
                  <small><?php echo esc_html($template['desc']); ?></small>
                </span>
              </label>
            <?php endforeach; ?>
          </div>
          <label class="yatoon-apply-template"><input type="checkbox" name="apply_industry_template" value="1"> Apply selected template colors and customer text on save</label>
          <table class="form-table">
            <tr><th>Nav Background</th><td><input type="color" name="nav_bg" value="<?php echo esc_attr(yatoon_setting('nav_bg', '#ffffff')); ?>"></td></tr>
            <tr><th>Tab Color</th><td><input type="color" name="tab_color" value="<?php echo esc_attr(yatoon_setting('tab_color', '#666666')); ?>"></td></tr>
            <tr><th>Active Tab</th><td><input type="color" name="tab_active_bg" value="<?php echo esc_attr(yatoon_setting('tab_active_bg', '#111111')); ?>"></td></tr>
            <tr><th>Tab Font Size</th><td><input type="number" min="10" max="20" name="tab_fontsize" class="small-text" value="<?php echo esc_attr(yatoon_setting('tab_fontsize', 14)); ?>"></td></tr>
            <tr><th>Heading Color</th><td><input type="color" name="heading_color" value="<?php echo esc_attr(yatoon_setting('heading_color', '#111111')); ?>"></td></tr>
            <tr><th>Heading Line</th><td><input type="color" name="heading_line" value="<?php echo esc_attr(yatoon_setting('heading_line', '#ebebeb')); ?>"></td></tr>
            <tr><th>Price Color</th><td><input type="color" name="price_color" value="<?php echo esc_attr(yatoon_setting('price_color', '#111111')); ?>"></td></tr>
            <tr><th>Button Background</th><td><input type="color" name="btn_bg" value="<?php echo esc_attr(yatoon_setting('btn_bg', '#111111')); ?>"></td></tr>
            <tr><th>Button Text</th><td><input type="color" name="btn_color" value="<?php echo esc_attr(yatoon_setting('btn_color', '#ffffff')); ?>"></td></tr>
            <tr><th>Button Radius</th><td><input type="number" min="0" max="999" name="btn_radius" class="small-text" value="<?php echo esc_attr(yatoon_setting('btn_radius', 999)); ?>"></td></tr>
            <tr>
              <th>菜单布局 / Menu Layout</th>
              <td>
                <select name="menu_layout">
                  <option value="single" <?php selected(yatoon_setting('menu_layout', 'single'), 'single'); ?>>单列 — 每行一个菜品 (Single column)</option>
                  <option value="auto2" <?php selected(yatoon_setting('menu_layout', 'single'), 'auto2'); ?>>最多两列 (Max 2 columns)</option>
                  <option value="auto3" <?php selected(yatoon_setting('menu_layout', 'single'), 'auto3'); ?>>自动多列 (Auto multi-column)</option>
                </select>
                <p class="description">选择菜单在桌面端的显示方式。手机端始终单列显示。</p>
              </td>
            </tr>
          </table>
        </div>

        <p class="yatoon-save-bar"><button type="submit" name="yatoon_settings_save" class="button button-primary button-large">Save Settings</button><span>Changes apply to your live ordering page.</span></p>
      </form>
    </div>
    <?php
}

function yatoon_admin_items_page() {
    if (!current_user_can('manage_options')) {
        return;
    }

    if (isset($_GET['delete'], $_GET['_wpnonce'])) {
        $delete_id = (int) $_GET['delete'];
        if (wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'])), 'yatoon_delete_' . $delete_id)) {
            global $wpdb;
            $wpdb->delete($wpdb->prefix . 'yatoon_menu_items', ['id' => $delete_id]); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            wp_safe_redirect(admin_url('admin.php?page=yatoon-menu-items'));
            exit;
        }
    }

    $items = yatoon_get_all_items();
    ?>
    <div class="wrap yatoon-wrap">
      <h1>Menu Items <a href="<?php echo esc_url(admin_url('admin.php?page=yatoon-menu-add')); ?>" class="page-title-action">Add New</a></h1>
      <table class="wp-list-table widefat fixed striped yatoon-items-table">
        <thead><tr><th width="80">Image</th><th>Name</th><th width="120">Category</th><th width="110">Locations</th><th width="80">Price</th><th width="70">Stock</th><th width="80">Featured</th><th width="160">Actions</th></tr></thead>
        <tbody>
        <?php if (!$items) : ?>
          <tr><td colspan="8">No items yet.</td></tr>
        <?php endif; ?>
        <?php foreach ($items as $item) : ?>
          <tr>
            <td><?php if ($item->image_url) : ?><img src="<?php echo esc_url($item->image_url); ?>" style="width:70px;height:52px;object-fit:cover;border-radius:4px;"><?php else : ?><span class="yatoon-no-img">No img</span><?php endif; ?></td>
            <td><strong><?php echo esc_html($item->name); ?></strong><br><small style="color:#666"><?php echo esc_html(wp_trim_words($item->description, 12)); ?></small></td>
            <td><?php echo esc_html($item->category); ?></td>
            <td><?php echo empty($item->location_keys) ? esc_html__('All', 'yatoon-menu-online-ordering') : esc_html(implode(', ', $item->location_keys)); ?></td>
            <td>$<?php echo esc_html(number_format((float) $item->price, 2)); ?></td>
            <td><?php echo $item->stock_qty < 0 ? esc_html__('Unlimited', 'yatoon-menu-online-ordering') : esc_html($item->stock_qty); ?></td>
            <td style="text-align:center"><button class="yatoon-feat-toggle <?php echo $item->featured ? 'is-featured' : ''; ?>" data-id="<?php echo esc_attr($item->id); ?>" data-nonce="<?php echo esc_attr(wp_create_nonce('yatoon_toggle_featured_' . $item->id)); ?>" type="button" aria-label="<?php echo esc_attr__('Toggle featured item', 'yatoon-menu-online-ordering'); ?>" style="background:none;border:none;cursor:pointer;font-size:20px;padding:2px 4px;opacity:<?php echo $item->featured ? '1' : '0.3'; ?>">&#9733;</button></td>
            <td>
              <a href="<?php echo esc_url(admin_url('admin.php?page=yatoon-menu-add&edit=' . $item->id)); ?>" class="button button-small">Edit</a>
              <a href="<?php echo esc_url(wp_nonce_url(admin_url('admin.php?page=yatoon-menu-items&delete=' . $item->id), 'yatoon_delete_' . $item->id)); ?>" class="button button-small" onclick="return confirm('Delete this item?')">Delete</a>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php
}

function yatoon_admin_add_page() {
    if (!current_user_can('manage_options')) {
        return;
    }

    global $wpdb;
    $table = $wpdb->prefix . 'yatoon_menu_items';
    $edit  = isset($_GET['edit']) ? (int) $_GET['edit'] : 0;
    $item  = $edit ? yatoon_get_menu_item($edit) : null;
    $msg   = '';

    if (isset($_POST['yatoon_item_save']) && check_admin_referer('yatoon_item')) {
        $availability = [
            'start' => sanitize_text_field(wp_unslash($_POST['available_from'] ?? '')),
            'end'   => sanitize_text_field(wp_unslash($_POST['available_until'] ?? '')),
        ];
        $selected_locations = array_values(array_filter(array_map('sanitize_key', (array) ($_POST['item_locations'] ?? []))));
        $all_location_keys  = array_keys(yatoon_parse_locations());
        $location_keys      = count(array_intersect($all_location_keys, $selected_locations)) === count($all_location_keys) ? '' : implode(',', $selected_locations);

        $data = [
            'name'             => sanitize_text_field(wp_unslash($_POST['item_name'] ?? '')),
            'description'      => sanitize_textarea_field(wp_unslash($_POST['item_desc'] ?? '')),
            'price'            => (float) sanitize_text_field(wp_unslash($_POST['item_price'] ?? 0)),
            'category'         => sanitize_text_field(wp_unslash($_POST['item_cat'] ?? '')),
            'image_url'        => esc_url_raw(wp_unslash($_POST['item_image'] ?? '')),
            'sort_order'       => (int) sanitize_text_field(wp_unslash($_POST['item_order'] ?? 0)),
            'active'           => isset($_POST['item_active']) ? 1 : 0,
            'featured'         => isset($_POST['item_featured']) ? 1 : 0,
            'stock_qty'        => (int) sanitize_text_field(wp_unslash($_POST['item_stock'] ?? -1)),
            'max_per_order'    => max(1, (int) sanitize_text_field(wp_unslash($_POST['item_max_per_order'] ?? 10))),
            'modifiers_json'   => wp_json_encode(yatoon_admin_parse_modifiers(sanitize_textarea_field(wp_unslash($_POST['item_modifiers'] ?? '')))),
            'availability_json'=> wp_json_encode($availability),
            'tags'             => sanitize_text_field(wp_unslash($_POST['item_tags'] ?? '')),
            'location_keys'    => $location_keys,
        ];

        if ($edit) {
            $wpdb->update($table, $data, ['id' => $edit]); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $msg = '<div class="notice notice-success is-dismissible"><p>Item updated.</p></div>';
            $item = yatoon_get_menu_item($edit);
        } else {
            $wpdb->insert($table, $data); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $msg = '<div class="notice notice-success is-dismissible"><p>Item added.</p></div>';
            $item = null;
        }
    }

    $modifier_text = $item ? yatoon_admin_modifiers_to_text($item->modifiers) : "Size|Regular|0|1|1\nSize|Large|2|1|1\nExtras|Extra Sauce|1.5|0|3";
    $availability  = $item ? $item->availability : [];
    ?>
    <div class="wrap yatoon-wrap">
      <h1><?php echo esc_html($edit ? 'Edit Item' : 'Add Menu Item'); ?></h1>
      <?php echo wp_kses_post($msg); ?>
      <div class="yatoon-card" style="max-width:760px">
        <form method="post">
          <?php wp_nonce_field('yatoon_item'); ?>
          <table class="form-table">
            <tr><th>Item Name *</th><td><input type="text" name="item_name" class="large-text" required value="<?php echo esc_attr($item->name ?? ''); ?>"></td></tr>
            <tr><th>Description</th><td><textarea name="item_desc" class="large-text" rows="4"><?php echo esc_textarea($item->description ?? ''); ?></textarea></td></tr>
            <tr><th>Price *</th><td><input type="number" step="0.01" min="0" name="item_price" class="small-text" required value="<?php echo esc_attr($item->price ?? ''); ?>"></td></tr>
            <tr><th>Category</th><td><input type="text" name="item_cat" class="regular-text" value="<?php echo esc_attr($item->category ?? ''); ?>"></td></tr>
            <tr><th>Locations</th><td>
              <?php foreach (yatoon_parse_locations() as $loc) : ?>
                <label style="display:inline-block;margin:0 12px 6px 0"><input type="checkbox" name="item_locations[]" value="<?php echo esc_attr($loc['key']); ?>" <?php checked(empty($item->location_keys) || in_array($loc['key'], (array) ($item->location_keys ?? []), true)); ?>> <?php echo esc_html($loc['name']); ?></label>
              <?php endforeach; ?>
              <p class="description">Leave all selected for every location.</p>
            </td></tr>
            <tr><th>Image</th><td><input type="text" name="item_image" id="yatoon-image-url" class="large-text" value="<?php echo esc_attr($item->image_url ?? ''); ?>"><button type="button" id="yatoon-media-btn" class="button">Choose Image</button><br><img id="yatoon-preview" src="<?php echo esc_attr($item->image_url ?? ''); ?>" style="margin-top:8px;max-width:200px;border-radius:6px;<?php echo empty($item->image_url) ? 'display:none' : ''; ?>"></td></tr>
            <tr><th>Sort Order</th><td><input type="number" name="item_order" class="small-text" value="<?php echo esc_attr($item->sort_order ?? 0); ?>"></td></tr>
            <tr><th>Stock</th><td><input type="number" name="item_stock" class="small-text" value="<?php echo esc_attr($item->stock_qty ?? -1); ?>"><p class="description">Use <code>-1</code> for unlimited stock.</p></td></tr>
            <tr><th>Max Per Order</th><td><input type="number" name="item_max_per_order" class="small-text" min="1" value="<?php echo esc_attr($item->max_per_order ?? 10); ?>"></td></tr>
            <tr><th>Available From</th><td><input type="time" name="available_from" value="<?php echo esc_attr($availability['start'] ?? ''); ?>"> <input type="time" name="available_until" value="<?php echo esc_attr($availability['end'] ?? ''); ?>"><p class="description">Leave blank for all-day availability.</p></td></tr>
            <tr><th>Modifiers</th><td><textarea name="item_modifiers" class="large-text code" rows="8"><?php echo esc_textarea($modifier_text); ?></textarea><p class="description">One option per line: <code>Group|Option|Price|Required(1/0)|Max choices</code></p><?php do_action('yatoon_after_modifier_field'); ?></td></tr>
            <tr><th>Active</th><td><label><input type="checkbox" name="item_active" <?php checked($item->active ?? 1, 1); ?>> Show on menu</label></td></tr>
            <tr><th>Featured</th><td><label><input type="checkbox" name="item_featured" <?php checked($item->featured ?? 0, 1); ?>> Show in featured carousel</label></td></tr>
            <tr>
              <th>Tags</th>
              <td>
                <?php
                $all_tags   = ['popular', 'new', 'spicy', 'vegan', 'gluten-free', 'chef-special', 'limited'];
                $tag_labels = ['popular' => '🔥 Popular', 'new' => '✨ New', 'spicy' => '🌶 Spicy', 'vegan' => '🌿 Vegan', 'gluten-free' => '🌾 Gluten-Free', 'chef-special' => '👨‍🍳 Chef Special', 'limited' => '⏳ Limited'];
                $item_tags  = isset($item->tags) ? (is_array($item->tags) ? $item->tags : array_filter(array_map('trim', explode(',', (string)$item->tags)))) : [];
                foreach ($all_tags as $tag) :
                ?>
                <label style="display:inline-flex;align-items:center;gap:5px;margin:0 12px 6px 0;cursor:pointer">
                  <input type="checkbox" name="item_tags_cb[]" value="<?php echo esc_attr($tag); ?>" <?php checked(in_array($tag, $item_tags, true), true); ?>>
                  <?php echo esc_html($tag_labels[$tag]); ?>
                </label>
                <?php endforeach; ?>
                <input type="hidden" name="item_tags" id="yatoon-tags-hidden" value="<?php echo esc_attr(implode(',', $item_tags)); ?>">
                <p class="description">Tags display as colored badges on menu items.</p>
              </td>
            </tr>
          </table>
          <p><button type="submit" name="yatoon_item_save" class="button button-primary button-large"><?php echo esc_html($edit ? 'Update Item' : 'Add Item'); ?></button></p>
        </form>
      </div>
    </div>
    <?php
}

function yatoon_admin_kitchen_page() {
    if (!current_user_can('manage_options')) {
        return;
    }

    echo '<div class="wrap yatoon-wrap"><h1>' . esc_html__('Kitchen Display', 'yatoon-menu-online-ordering') . '</h1>';

    if (shortcode_exists('yatoon_kitchen')) {
        echo do_shortcode('[yatoon_kitchen]');
    } else {
        echo '<p>' . esc_html__('The Kitchen Display shortcode is unavailable. Please re-activate the plugin.', 'yatoon-menu-online-ordering') . '</p>';
    }

    echo '</div>';
}

function yatoon_admin_reservations_page() {
    if (!current_user_can('manage_options')) {
        return;
    }
    $reservations = yatoon_get_reservations(200);
    ?>
    <div class="wrap yatoon-wrap">
      <h1>Reservations</h1>
      <div class="yatoon-card">
        <p class="description">Add <code>[yatoon_reservations]</code> to any page to collect table requests.</p>
        <?php if (!$reservations) : ?><p>No reservations yet.</p><?php endif; ?>
        <?php foreach ($reservations as $reservation) : ?>
          <div class="yatoon-res-row">
            <div>
              <strong>#<?php echo esc_html($reservation->reservation_number); ?></strong>
              <span class="yatoon-status-<?php echo esc_attr($reservation->status); ?>"><?php echo esc_html(ucfirst($reservation->status)); ?></span>
              <div><?php echo esc_html($reservation->reservation_date . ' ' . $reservation->reservation_time); ?> | <?php echo esc_html((string) $reservation->party_size); ?> guests | <?php echo esc_html($reservation->location_name); ?></div>
              <div><?php echo esc_html($reservation->customer_name); ?> <?php echo esc_html($reservation->customer_phone); ?> <?php if ($reservation->customer_email) : ?><a href="mailto:<?php echo esc_attr($reservation->customer_email); ?>"><?php echo esc_html($reservation->customer_email); ?></a><?php endif; ?></div>
              <?php if ($reservation->notes) : ?><em><?php echo esc_html($reservation->notes); ?></em><?php endif; ?>
            </div>
            <div class="yatoon-order-actions">
              <?php foreach (['confirmed' => 'Confirm', 'seated' => 'Seat', 'cancelled' => 'Cancel'] as $status => $label) : ?>
                <button class="button yatoon-res-status-btn" data-id="<?php echo esc_attr($reservation->id); ?>" data-status="<?php echo esc_attr($status); ?>"><?php echo esc_html($label); ?></button>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
    <script>
    jQuery(function($){
      $('.yatoon-res-status-btn').on('click', function(){
        var btn = $(this);
        $.post(ajaxurl, {action:'yatoon_update_reservation_status', nonce:yatoonAdmin.nonce, reservation_id:btn.data('id'), status:btn.data('status')}, function(res){
          if (res.success) { window.location.reload(); }
        });
      });
    });
    </script>
    <?php
}

function yatoon_admin_reports_page() {
    if (!current_user_can('manage_options')) {
        return;
    }

    if (!yatoon_security_feature_allowed('reports')) {
        echo '<div class="wrap yatoon-wrap"><h1>Reports</h1><div class="yatoon-card"><h2>Upgrade required</h2><p>Sales reports and CSV exports are available in Yatoon Pro.</p><p><a class="button button-primary" href="' . esc_url(yatoon_menu_upgrade_url()) . '" target="_blank" rel="noopener noreferrer">Upgrade to Pro</a></p></div></div>';
        return;
    }

    global $wpdb;
    $table = esc_sql($wpdb->prefix . 'yatoon_orders');
    $date_from = sanitize_text_field(wp_unslash($_GET['date_from'] ?? gmdate('Y-m-d', strtotime('-30 days')))); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only report filter.
    $date_to = sanitize_text_field(wp_unslash($_GET['date_to'] ?? gmdate('Y-m-d'))); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only report filter.
    $since = gmdate('Y-m-d 00:00:00', strtotime($date_from));
    $until = gmdate('Y-m-d 23:59:59', strtotime($date_to));

    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Admin report reads from the plugin order table.
    $orders = $wpdb->get_results($wpdb->prepare('SELECT * FROM `' . $table . '` WHERE created_at BETWEEN %s AND %s ORDER BY created_at DESC', $since, $until)); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Table name is derived from $wpdb->prefix.
    // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared

    $gross = 0;
    $status_counts = [];
    $fulfillment_counts = [];
    $top_items = [];
    $top_revenue = [];
    $daily_sales = [];

    foreach ($orders as $order) {
        $prepared = yatoon_prepare_order($order);
        $gross += (float) $prepared->total;
        $day = get_date_from_gmt($prepared->created_at, 'Y-m-d');
        $daily_sales[$day] = ($daily_sales[$day] ?? 0) + (float) $prepared->total;
        $status_counts[$prepared->status] = ($status_counts[$prepared->status] ?? 0) + 1;
        $fulfillment_counts[$prepared->fulfillment_type] = ($fulfillment_counts[$prepared->fulfillment_type] ?? 0) + 1;

        foreach ($prepared->items as $item) {
            $name = sanitize_text_field($item['name'] ?? '');
            if ($name === '') {
                continue;
            }
            $top_items[$name] = ($top_items[$name] ?? 0) + (int) ($item['qty'] ?? 1);
            $top_revenue[$name] = ($top_revenue[$name] ?? 0) + (float) ($item['line_total'] ?? 0);
        }
    }

    arsort($top_items);
    arsort($top_revenue);
    $order_count = count($orders);
    $average = $order_count > 0 ? $gross / $order_count : 0;
    ksort($daily_sales);
    $max_day = empty($daily_sales) ? 0 : max($daily_sales);
    ?>
    <div class="wrap yatoon-wrap">
      <h1>Reports</h1>
      <form method="get" class="yatoon-report-filter">
        <input type="hidden" name="page" value="yatoon-menu-reports">
        <label>From <input type="date" name="date_from" value="<?php echo esc_attr($date_from); ?>"></label>
        <label>To <input type="date" name="date_to" value="<?php echo esc_attr($date_to); ?>"></label>
        <button class="button button-primary">Apply</button>
        <a class="button" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=yatoon_export_orders_csv&date_from=' . rawurlencode($date_from) . '&date_to=' . rawurlencode($date_to)), 'yatoon_export_orders_csv')); ?>">Export CSV</a>
      </form>
      <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:14px;margin:18px 0">
        <div class="yatoon-card"><h2>Gross Sales</h2><p style="font-size:28px;font-weight:800;margin:0">$<?php echo esc_html(number_format($gross, 2)); ?></p></div>
        <div class="yatoon-card"><h2>Orders</h2><p style="font-size:28px;font-weight:800;margin:0"><?php echo esc_html((string) $order_count); ?></p></div>
        <div class="yatoon-card"><h2>Average Order</h2><p style="font-size:28px;font-weight:800;margin:0">$<?php echo esc_html(number_format($average, 2)); ?></p></div>
      </div>
      <div class="yatoon-card">
        <h2>Sales Chart</h2>
        <?php if (empty($daily_sales)) : ?><p>No sales in this range.</p><?php endif; ?>
        <?php foreach ($daily_sales as $day => $amount) : ?>
          <div style="display:grid;grid-template-columns:92px 1fr 80px;align-items:center;gap:10px;margin:8px 0">
            <span><?php echo esc_html($day); ?></span>
            <span style="height:12px;background:#eef2f7;border-radius:999px;overflow:hidden"><span style="display:block;height:12px;width:<?php echo esc_attr($max_day > 0 ? (string) max(4, round(($amount / $max_day) * 100)) : '0'); ?>%;background:#111;border-radius:999px"></span></span>
            <strong>$<?php echo esc_html(number_format((float) $amount, 2)); ?></strong>
          </div>
        <?php endforeach; ?>
      </div>
      <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:14px">
        <div class="yatoon-card">
          <h2>Top Items by Quantity</h2>
          <?php if (empty($top_items)) : ?><p>No item sales yet.</p><?php endif; ?>
          <?php foreach (array_slice($top_items, 0, 10, true) as $name => $qty) : ?>
            <p style="display:flex;justify-content:space-between;border-bottom:1px solid #eee;padding:8px 0;margin:0"><span><?php echo esc_html($name); ?></span><strong><?php echo esc_html((string) $qty); ?></strong></p>
          <?php endforeach; ?>
        </div>
        <div class="yatoon-card">
          <h2>Top Items by Sales</h2>
          <?php if (empty($top_revenue)) : ?><p>No item sales yet.</p><?php endif; ?>
          <?php foreach (array_slice($top_revenue, 0, 10, true) as $name => $amount) : ?>
            <p style="display:flex;justify-content:space-between;border-bottom:1px solid #eee;padding:8px 0;margin:0"><span><?php echo esc_html($name); ?></span><strong>$<?php echo esc_html(number_format((float) $amount, 2)); ?></strong></p>
          <?php endforeach; ?>
        </div>
        <div class="yatoon-card">
          <h2>Fulfillment</h2>
          <?php foreach (['pickup', 'delivery', 'dinein'] as $type) : ?>
            <p style="display:flex;justify-content:space-between;border-bottom:1px solid #eee;padding:8px 0;margin:0"><span><?php echo esc_html(yatoon_fulfillment_label($type)); ?></span><strong><?php echo esc_html((string) ($fulfillment_counts[$type] ?? 0)); ?></strong></p>
          <?php endforeach; ?>
        </div>
        <div class="yatoon-card">
          <h2>Status</h2>
          <?php foreach (['new', 'preparing', 'ready', 'done', 'cancelled'] as $status) : ?>
            <p style="display:flex;justify-content:space-between;border-bottom:1px solid #eee;padding:8px 0;margin:0"><span><?php echo esc_html(ucfirst($status)); ?></span><strong><?php echo esc_html((string) ($status_counts[$status] ?? 0)); ?></strong></p>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
    <?php
}

function yatoon_admin_qr_tables_page() {
    if (!current_user_can('manage_options')) {
        return;
    }

    if (!yatoon_security_feature_allowed('qr_tables')) {
        echo '<div class="wrap yatoon-wrap"><h1>QR Tables</h1><div class="yatoon-card"><h2>Upgrade required</h2><p>QR table ordering is available in Yatoon Pro.</p><p><a class="button button-primary" href="' . esc_url(yatoon_menu_upgrade_url()) . '" target="_blank" rel="noopener noreferrer">Upgrade to Pro</a></p></div></div>';
        return;
    }

    $message = '';
    if (isset($_POST['yatoon_qr_tables_save']) && check_admin_referer('yatoon_qr_tables')) {
        update_option('yatoon_menu_qr_tables', sanitize_textarea_field(wp_unslash($_POST['qr_tables'] ?? '')));
        update_option('yatoon_menu_ordering_page_id', absint($_POST['ordering_page_id'] ?? 0));
        $message = '<div class="notice notice-success is-dismissible"><p>QR table settings saved.</p></div>';
    }

    $base_url = yatoon_ordering_page_url();
    $tables   = yatoon_get_table_labels();
    ?>
    <div class="wrap yatoon-wrap">
      <h1>QR Tables</h1>
      <?php echo wp_kses_post($message); ?>
      <div class="yatoon-card">
        <form method="post">
          <?php wp_nonce_field('yatoon_qr_tables'); ?>
          <table class="form-table">
            <tr><th>Ordering Page</th><td>
              <?php wp_dropdown_pages(['name' => 'ordering_page_id', 'selected' => absint(yatoon_setting('ordering_page_id', 0)), 'show_option_none' => 'Homepage / current menu page']); ?>
              <p class="description">QR links open this page and prefill dine-in ordering with the table label.</p>
            </td></tr>
            <tr><th>Tables</th><td>
              <textarea name="qr_tables" id="yatoon-qr-tables-raw" class="large-text code yatoon-visual-source" rows="8" placeholder="Table 1&#10;Table 2&#10;Patio 1"><?php echo esc_textarea(yatoon_setting('qr_tables', '')); ?></textarea><div id="yatoon-qr-tables-editor" class="yatoon-rule-editor" data-target="yatoon-qr-tables-raw" data-kind="qr_tables"></div>
              <p class="description">One table or pickup spot per line.</p>
            </td></tr>
          </table>
          <p><button class="button button-primary" name="yatoon_qr_tables_save" value="1">Save QR Tables</button></p>
        </form>
      </div>
      <div class="yatoon-card">
        <h2>Printable QR Cards</h2>
        <?php if (empty($tables)) : ?><p>Add tables above, then save to generate cards.</p><?php endif; ?>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:16px">
          <?php foreach ($tables as $table_label) :
              $table_url = add_query_arg('yatoon_table', $table_label, $base_url);
              $qr_url    = add_query_arg(['size' => '180x180', 'data' => $table_url], 'https://api.qrserver.com/v1/create-qr-code/');
              ?>
            <div style="border:1px solid #ddd;border-radius:8px;padding:16px;text-align:center;background:#fff">
              <h3 style="margin-top:0"><?php echo esc_html($table_label); ?></h3>
              <img src="<?php echo esc_url($qr_url); ?>" alt="<?php echo esc_attr($table_label); ?> QR code" width="180" height="180">
              <p><a href="<?php echo esc_url($table_url); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html($table_url); ?></a></p>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
    <?php
}

function yatoon_admin_orders_page() {
    if (!current_user_can('manage_options')) {
        return;
    }

    $orders = yatoon_get_orders(100);
    ?>
    <div class="wrap yatoon-wrap">
      <h1>Orders</h1>
      <div class="yatoon-orders-toolbar">
        <a class="button" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=yatoon_export_orders_csv&range=all'), 'yatoon_export_orders_csv')); ?>">Export Orders CSV</a>
      </div>
      <?php if (!$orders) : ?><p>No orders yet.</p><?php endif; ?>
      <div class="yatoon-orders-list">
      <?php foreach ($orders as $order) : ?>
        <div class="yatoon-order-card">
          <div class="yatoon-order-head">
            <div>
              <span class="yatoon-order-number">#<?php echo esc_html($order->order_number); ?></span>
              <span class="yatoon-status-<?php echo esc_attr($order->status); ?>"><?php echo esc_html(ucfirst($order->status)); ?></span>
            </div>
            <div class="yatoon-order-meta">
              <?php echo esc_html(get_date_from_gmt($order->created_at, 'M j, g:i a')); ?> | <?php echo esc_html(yatoon_fulfillment_label($order->fulfillment_type)); ?><?php if (!empty($order->order_meta['table_label'])) : ?> | <strong><?php echo esc_html(yatoon_format_table_label($order->order_meta['table_label'])); ?></strong><?php endif; ?> | <strong>$<?php echo esc_html(number_format((float) $order->total, 2)); ?></strong>
            </div>
          </div>
          <div class="yatoon-order-body">
            <div>
              <strong><?php echo esc_html($order->customer_name); ?></strong><br>
              <?php if ($order->customer_phone) : ?><?php echo esc_html($order->customer_phone); ?><br><?php endif; ?>
              <?php if ($order->customer_email) : ?><a href="mailto:<?php echo esc_attr($order->customer_email); ?>"><?php echo esc_html($order->customer_email); ?></a><br><?php endif; ?>
              <?php if ($order->pickup_slot) : ?><span><?php echo esc_html($order->pickup_slot); ?></span><br><?php endif; ?>
              <?php if (!empty($order->order_meta['delivery_address'])) : ?><em><?php echo esc_html($order->order_meta['delivery_address']); ?></em><br><?php endif; ?>
              <?php if (!empty($order->order_meta['table_label'])) : ?><em><?php echo esc_html(yatoon_format_table_label($order->order_meta['table_label'])); ?></em><br><?php endif; ?>
              <?php if ($order->notes) : ?><p><em><?php echo esc_html($order->notes); ?></em></p><?php endif; ?>
            </div>
            <div class="yatoon-order-items">
              <?php foreach ($order->items as $item) : ?>
                <span class="yatoon-order-item-pill"><?php echo esc_html($item['name']); ?> x<?php echo esc_html($item['qty']); ?></span>
              <?php endforeach; ?>
            </div>
          </div>
          <div class="yatoon-order-actions">
            <?php if ($order->status === 'new') : ?><button class="button yatoon-status-btn" data-id="<?php echo esc_attr($order->id); ?>" data-status="preparing">Mark Preparing</button><?php endif; ?>
            <?php if ($order->status === 'preparing') : ?><button class="button button-primary yatoon-ready-btn" data-id="<?php echo esc_attr($order->id); ?>">Mark Ready</button><?php endif; ?>
            <?php if ($order->status === 'ready') : ?><button class="button yatoon-status-btn" data-id="<?php echo esc_attr($order->id); ?>" data-status="done">Complete</button><?php endif; ?>
            <a class="button" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=yatoon_print_order_ticket&order_id=' . absint($order->id)), 'yatoon_print_order_ticket_' . absint($order->id))); ?>" target="_blank" rel="noopener noreferrer">Print Ticket</a>
            <button class="button yatoon-delete-order-btn" data-id="<?php echo esc_attr($order->id); ?>">Delete</button>
          </div>
        </div>
      <?php endforeach; ?>
      </div>
    </div>
    <?php
}

function yatoon_admin_export_orders_csv() {
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('Unauthorized', 'yatoon-menu-online-ordering'));
    }
    if (!yatoon_security_feature_allowed('reports')) {
        wp_die(esc_html__('CSV export requires Yatoon Pro.', 'yatoon-menu-online-ordering'));
    }

    check_admin_referer('yatoon_export_orders_csv');

    $range = sanitize_key(wp_unslash($_GET['range'] ?? '30'));
    global $wpdb;
    $table = esc_sql($wpdb->prefix . 'yatoon_orders');

    $date_from = sanitize_text_field(wp_unslash($_GET['date_from'] ?? ''));
    $date_to = sanitize_text_field(wp_unslash($_GET['date_to'] ?? ''));
    if ($date_from && $date_to) {
        $since = gmdate('Y-m-d 00:00:00', strtotime($date_from));
        $until = gmdate('Y-m-d 23:59:59', strtotime($date_to));
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Admin CSV export reads from the plugin order table.
        $orders = $wpdb->get_results($wpdb->prepare('SELECT * FROM `' . $table . '` WHERE created_at BETWEEN %s AND %s ORDER BY created_at DESC', $since, $until)); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Table name is derived from $wpdb->prefix.
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
        $suffix = $date_from . '-to-' . $date_to;
    } elseif ($range === 'all') {
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Admin CSV export reads from the plugin order table.
        $orders = $wpdb->get_results('SELECT * FROM `' . $table . '` ORDER BY created_at DESC'); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Table name is derived from $wpdb->prefix.
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
        $suffix = 'all';
    } else {
        $since = gmdate('Y-m-d H:i:s', strtotime('-30 days'));
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Admin CSV export reads from the plugin order table.
        $orders = $wpdb->get_results($wpdb->prepare('SELECT * FROM `' . $table . '` WHERE created_at >= %s ORDER BY created_at DESC', $since)); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Table name is derived from $wpdb->prefix.
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
        $suffix = 'last-30-days';
    }

    nocache_headers();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=yatoon-orders-' . $suffix . '-' . gmdate('Ymd') . '.csv');

    $output = fopen('php://output', 'w'); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- CSV stream response.
    fputcsv($output, ['Order Number', 'Created', 'Customer', 'Phone', 'Email', 'Status', 'Fulfillment', 'Pickup Slot', 'Items', 'Subtotal', 'Discount', 'Tax', 'Tip', 'Fees', 'Total', 'Payment Method', 'Payment Status', 'Coupon', 'Delivery Address', 'Table', 'Notes']);

    foreach ($orders as $order) {
        $prepared = yatoon_prepare_order($order);
        fputcsv($output, [
            $prepared->order_number,
            get_date_from_gmt($prepared->created_at, 'Y-m-d H:i:s'),
            $prepared->customer_name,
            $prepared->customer_phone,
            $prepared->customer_email,
            $prepared->status,
            $prepared->fulfillment_type,
            $prepared->pickup_slot,
            yatoon_render_items_text($prepared->items),
            number_format((float) $prepared->subtotal, 2, '.', ''),
            number_format((float) $prepared->discount_total, 2, '.', ''),
            number_format((float) $prepared->tax_total, 2, '.', ''),
            number_format((float) $prepared->tip_total, 2, '.', ''),
            number_format((float) $prepared->service_total, 2, '.', ''),
            number_format((float) $prepared->total, 2, '.', ''),
            $prepared->payment_method,
            $prepared->payment_status,
            $prepared->coupon_code,
            $prepared->order_meta['delivery_address'] ?? '',
            $prepared->order_meta['table_label'] ?? '',
            $prepared->notes,
        ]);
    }

    fclose($output); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- CSV stream response.
    exit;
}

function yatoon_admin_print_order_ticket() {
    $order_id = absint($_GET['order_id'] ?? 0);
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('Unauthorized', 'yatoon-menu-online-ordering'));
    }

    check_admin_referer('yatoon_print_order_ticket_' . $order_id);
    $order = yatoon_get_order($order_id);
    if (!$order) {
        wp_die(esc_html__('Order not found.', 'yatoon-menu-online-ordering'));
    }

    ?>
    <!doctype html>
    <html>
    <head>
      <meta charset="<?php bloginfo('charset'); ?>">
      <title><?php echo esc_html('#' . $order->order_number); ?></title>
      <style>
        body{font-family:Arial,sans-serif;margin:0;padding:18px;color:#111}
        .ticket{max-width:360px;margin:0 auto}
        h1{font-size:28px;margin:0 0 8px}
        .meta{border-top:1px dashed #999;border-bottom:1px dashed #999;padding:10px 0;margin:10px 0;font-size:14px}
        .row{display:flex;justify-content:space-between;gap:12px;margin:6px 0}
        .item{border-bottom:1px solid #eee;padding:8px 0}
        .mods{font-size:12px;color:#555;margin-top:4px}
        .total{font-size:20px;font-weight:700;border-top:1px dashed #999;margin-top:10px;padding-top:10px}
        @media print{button{display:none} body{padding:0}}
      </style>
    </head>
    <body onload="window.print()">
      <div class="ticket">
        <button type="button" onclick="window.print()">Print</button>
        <h1>#<?php echo esc_html($order->order_number); ?></h1>
        <div><?php echo esc_html(get_date_from_gmt($order->created_at, 'M j, Y g:i A')); ?></div>
        <div class="meta">
          <div><strong><?php echo esc_html($order->customer_name); ?></strong></div>
          <div><?php echo esc_html(yatoon_fulfillment_label($order->fulfillment_type)); ?> | <?php echo esc_html($order->pickup_slot); ?></div>
          <?php if (!empty($order->order_meta['table_label'])) : ?><div><strong><?php echo esc_html(yatoon_format_table_label($order->order_meta['table_label'])); ?></strong></div><?php endif; ?>
          <?php if (!empty($order->order_meta['delivery_address'])) : ?><div><?php echo esc_html($order->order_meta['delivery_address']); ?></div><?php endif; ?>
          <?php if ($order->notes) : ?><div><em><?php echo esc_html($order->notes); ?></em></div><?php endif; ?>
        </div>
        <?php foreach ($order->items as $item) : ?>
          <div class="item">
            <div class="row"><strong><?php echo esc_html($item['qty'] ?? 1); ?> x <?php echo esc_html($item['name'] ?? 'Item'); ?></strong><span>$<?php echo esc_html(number_format((float) ($item['line_total'] ?? 0), 2)); ?></span></div>
            <?php foreach ((array) ($item['modifiers'] ?? []) as $group) : ?>
              <div class="mods"><?php echo esc_html($group['group'] ?? 'Options'); ?>: <?php echo esc_html(implode(', ', wp_list_pluck((array) ($group['options'] ?? []), 'name'))); ?></div>
            <?php endforeach; ?>
          </div>
        <?php endforeach; ?>
        <div class="row"><span>Subtotal</span><span>$<?php echo esc_html(number_format((float) $order->subtotal, 2)); ?></span></div>
        <div class="row"><span>Tax</span><span>$<?php echo esc_html(number_format((float) $order->tax_total, 2)); ?></span></div>
        <div class="row"><span>Fees</span><span>$<?php echo esc_html(number_format((float) $order->service_total, 2)); ?></span></div>
        <div class="row total"><span>Total</span><span>$<?php echo esc_html(number_format((float) $order->total, 2)); ?></span></div>
      </div>
    </body>
    </html>
    <?php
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
