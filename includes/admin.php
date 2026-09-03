<?php
defined('ABSPATH') || exit;

add_action('admin_menu', 'yatoon_menu_admin_menu');
add_action('admin_enqueue_scripts', 'yatoon_menu_admin_scripts');
add_action('admin_post_yatoon_export_orders_csv', 'yatoon_admin_export_orders_csv');
add_action('admin_post_yatoon_print_order_ticket', 'yatoon_admin_print_order_ticket');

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
        if (current_user_can('yatoon_view_reports')) {
            add_menu_page('Restaurant Reports', 'Reports', 'yatoon_view_reports', 'yatoon-menu-reports', 'yatoon_admin_reports_page', 'dashicons-chart-area', 29);
        }
        return;
    }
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

    $payment_ready = (function_exists('yatoon_get_stripe_publishable_key') && yatoon_get_stripe_publishable_key())
        || (function_exists('yatoon_square_enabled') && yatoon_square_enabled())
        || (function_exists('yatoon_paypal_enabled') && yatoon_paypal_enabled());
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
      <div class="yatoon-ops-card"><span class="yatoon-dot <?php echo $payment_ready ? 'is-on' : ''; ?>"></span><strong>Payments</strong><p><?php echo $payment_ready ? 'Configured' : 'Needs setup'; ?></p></div>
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
    $payment_ready   = (function_exists('yatoon_get_stripe_publishable_key') && yatoon_get_stripe_publishable_key())
        || (function_exists('yatoon_square_enabled') && yatoon_square_enabled())
        || (function_exists('yatoon_paypal_enabled') && yatoon_paypal_enabled());
    $test_order_done = count(yatoon_get_orders(1)) > 0;
    $ready_items     = [
        'Restaurant profile' => $restaurant_set,
        'Menu items'         => $has_items,
        'Ordering page'      => $menu_page_id && get_post($menu_page_id),
        'Email contact'      => $email_set,
        'Checkout enabled'   => $ordering_on,
        'Online payments'    => $payment_ready,
        'Test order'         => $test_order_done,
    ];
    $ready_links     = [
        'Restaurant profile' => admin_url('admin.php?page=yatoon-menu#yatoon-settings-business'),
        'Menu items'         => admin_url('admin.php?page=yatoon-menu-items'),
        'Ordering page'      => admin_url('admin.php?page=yatoon-menu-setup'),
        'Email contact'      => admin_url('admin.php?page=yatoon-menu#yatoon-settings-email'),
        'Checkout enabled'   => admin_url('admin.php?page=yatoon-menu#yatoon-settings-ordering'),
        'Online payments'    => admin_url('admin.php?page=yatoon-menu#yatoon-settings-payments'),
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
        <p>Set your restaurant profile, add food, turn on checkout, then test one pickup order before going live.</p>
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
            'stripe_enabled'           => isset($_POST['stripe_enabled']) ? 1 : 0,
            'stripe_test_mode'         => isset($_POST['stripe_test_mode']) ? 1 : 0,
            'stripe_test_pub'          => sanitize_text_field(wp_unslash($_POST['stripe_test_pub'] ?? '')),
            'stripe_test_secret'       => sanitize_text_field(wp_unslash($_POST['stripe_test_secret'] ?? '')),
            'stripe_pub_key'           => sanitize_text_field(wp_unslash($_POST['stripe_pub_key'] ?? '')),
            'stripe_secret_key'        => sanitize_text_field(wp_unslash($_POST['stripe_secret_key'] ?? '')),
            'stripe_webhook_secret'    => sanitize_text_field(wp_unslash($_POST['stripe_webhook_secret'] ?? '')),
            'square_enabled'           => isset($_POST['square_enabled']) ? 1 : 0,
            'square_test_mode'         => isset($_POST['square_test_mode']) ? 1 : 0,
            'square_application_id'    => sanitize_text_field(wp_unslash($_POST['square_application_id'] ?? '')),
            'square_location_id'       => sanitize_text_field(wp_unslash($_POST['square_location_id'] ?? '')),
            'square_access_token'      => sanitize_text_field(wp_unslash($_POST['square_access_token'] ?? '')),
            'square_sandbox_application_id' => sanitize_text_field(wp_unslash($_POST['square_sandbox_application_id'] ?? '')),
            'square_sandbox_location_id'    => sanitize_text_field(wp_unslash($_POST['square_sandbox_location_id'] ?? '')),
            'square_sandbox_access_token'   => sanitize_text_field(wp_unslash($_POST['square_sandbox_access_token'] ?? '')),
            'square_webhook_signature_key' => sanitize_text_field(wp_unslash($_POST['square_webhook_signature_key'] ?? '')),
            'square_country_code'      => preg_match('/^[A-Z]{2}$/', strtoupper(sanitize_text_field(wp_unslash($_POST['square_country_code'] ?? 'US')))) ? strtoupper(sanitize_text_field(wp_unslash($_POST['square_country_code'] ?? 'US'))) : 'US',
            'paypal_enabled'           => isset($_POST['paypal_enabled']) ? 1 : 0,
            'paypal_test_mode'         => isset($_POST['paypal_test_mode']) ? 1 : 0,
            'paypal_client_id'         => sanitize_text_field(wp_unslash($_POST['paypal_client_id'] ?? '')),
            'paypal_client_secret'     => sanitize_text_field(wp_unslash($_POST['paypal_client_secret'] ?? '')),
            'paypal_sandbox_client_id' => sanitize_text_field(wp_unslash($_POST['paypal_sandbox_client_id'] ?? '')),
            'paypal_sandbox_secret'    => sanitize_text_field(wp_unslash($_POST['paypal_sandbox_secret'] ?? '')),
            'paypal_webhook_id'        => sanitize_text_field(wp_unslash($_POST['paypal_webhook_id'] ?? '')),
            'paypal_sandbox_webhook_id'=> sanitize_text_field(wp_unslash($_POST['paypal_sandbox_webhook_id'] ?? '')),
            'alipay_enabled'           => isset($_POST['alipay_enabled']) ? 1 : 0,
            'wechat_enabled'           => isset($_POST['wechat_enabled']) ? 1 : 0,
            'sms_enabled'              => isset($_POST['sms_enabled']) ? 1 : 0,
            'twilio_sid'               => sanitize_text_field(wp_unslash($_POST['twilio_sid'] ?? '')),
            'twilio_token'             => sanitize_text_field(wp_unslash($_POST['twilio_token'] ?? '')),
            'twilio_from'              => sanitize_text_field(wp_unslash($_POST['twilio_from'] ?? '')),
            'customer_accounts_enabled'=> isset($_POST['customer_accounts_enabled']) ? 1 : 0,
            'require_login_checkout'   => isset($_POST['require_login_checkout']) ? 1 : 0,
            'show_account_floating_button' => isset($_POST['show_account_floating_button']) ? 1 : 0,
            'google_login_client_id'    => sanitize_text_field(wp_unslash($_POST['google_login_client_id'] ?? '')),
            'facebook_login_app_id'     => sanitize_text_field(wp_unslash($_POST['facebook_login_app_id'] ?? '')),
            'facebook_login_app_secret' => sanitize_text_field(wp_unslash($_POST['facebook_login_app_secret'] ?? '')),
            'apple_login_client_id'      => sanitize_text_field(wp_unslash($_POST['apple_login_client_id'] ?? '')),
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
            'currency_symbol'          => sanitize_text_field(wp_unslash($_POST['currency_symbol'] ?? '$')),
            'currency_code'            => preg_match('/^[A-Z]{3}$/', strtoupper(sanitize_text_field(wp_unslash($_POST['currency_code'] ?? 'USD')))) ? strtoupper(sanitize_text_field(wp_unslash($_POST['currency_code'] ?? 'USD'))) : 'USD',
            'currency_position'        => in_array(sanitize_key(wp_unslash($_POST['currency_position'] ?? 'left')), ['left', 'right'], true) ? sanitize_key(wp_unslash($_POST['currency_position'] ?? 'left')) : 'left',
            'currency_decimals'        => max(0, min(4, (int) sanitize_text_field(wp_unslash($_POST['currency_decimals'] ?? 2)))),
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
            'require_login_checkout'   => isset($_POST['require_login_checkout']) ? 1 : 0,
            'show_account_floating_button' => isset($_POST['show_account_floating_button']) ? 1 : 0,
            'google_login_client_id'    => sanitize_text_field(wp_unslash($_POST['google_login_client_id'] ?? '')),
            'facebook_login_app_id'     => sanitize_text_field(wp_unslash($_POST['facebook_login_app_id'] ?? '')),
            'facebook_login_app_secret' => sanitize_text_field(wp_unslash($_POST['facebook_login_app_secret'] ?? '')),
            'apple_login_client_id'      => sanitize_text_field(wp_unslash($_POST['apple_login_client_id'] ?? '')),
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
        if (!empty($keys['require_login_checkout'])) {
            $keys['customer_accounts_enabled'] = 1;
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
            if (function_exists('yatoon_security_is_protected_setting') && yatoon_security_is_protected_setting($key) && !yatoon_security_can_use_pro_features()) {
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
      <?php yatoon_admin_launch_panel(); ?>
      <?php yatoon_admin_dashboard_cards(); ?>
      <form method="post">
        <?php wp_nonce_field('yatoon_settings'); ?>

        <div class="yatoon-card">
          <h2>Shortcode</h2>
          <code class="yatoon-code">[yatoon_menu]</code>
          <p class="description">Kitchen screen: <code>[yatoon_kitchen]</code> | Order status page: <code>[yatoon_order_status]</code></p>
        </div>

        <div class="yatoon-card">
          <h2>Quick Launch</h2>
          <p>Use the setup wizard to create required pages, connect ordering links, and verify launch readiness.</p>
          <p>
            <a class="button button-primary button-large" href="<?php echo esc_url(admin_url('admin.php?page=yatoon-menu-setup')); ?>">Create Pages & Finish Setup</a>
            <a class="button button-large" href="<?php echo esc_url(admin_url('admin.php?page=yatoon-menu-add')); ?>">Add First Menu Item</a>
          </p>
        </div>

        <div class="yatoon-card">
          <h2>Restaurant Basics</h2>
          <table class="form-table">
            <tr><th>Name</th><td><input type="text" name="restaurant_name" class="regular-text" value="<?php echo esc_attr(yatoon_setting('restaurant_name', 'Your Restaurant')); ?>"></td></tr>
            <tr><th>Email</th><td><input type="email" name="restaurant_email" class="regular-text" value="<?php echo esc_attr(yatoon_setting('restaurant_email', '')); ?>"></td></tr>
            <tr><th>Phone</th><td><input type="text" name="restaurant_phone" class="regular-text" value="<?php echo esc_attr(yatoon_setting('restaurant_phone', '')); ?>"></td></tr>
            <tr><th>Address</th><td><textarea name="restaurant_address" class="large-text" rows="2"><?php echo esc_textarea(yatoon_setting('restaurant_address', '')); ?></textarea></td></tr>
            <tr><th>Business Hours</th><td><input type="text" name="business_hours" class="regular-text" value="<?php echo esc_attr(yatoon_setting('business_hours', '')); ?>" placeholder="Mon-Sun | 11 AM - 9 PM"></td></tr>
          </table>
        </div>

        <div class="yatoon-card">
          <h2>Ordering</h2>
          <table class="form-table">
            <tr><th>Checkout</th><td><label><input type="checkbox" name="ordering_enabled" value="1" <?php checked(yatoon_setting('ordering_enabled', 0), 1); ?>> Enable online ordering</label><br><label><input type="checkbox" name="ordering_paused" value="1" <?php checked(yatoon_setting('ordering_paused', 0), 1); ?>> Temporarily pause ordering</label></td></tr>
            <tr><th>Fulfillment</th><td><label><input type="checkbox" name="allow_pickup" value="1" <?php checked(yatoon_setting('allow_pickup', 1), 1); ?>> Pickup</label><br><label><input type="checkbox" name="allow_delivery" value="1" <?php checked(yatoon_setting('allow_delivery', 0), 1); ?>> Delivery</label><br><label><input type="checkbox" name="allow_dinein" value="1" <?php checked(yatoon_setting('allow_dinein', 0), 1); ?>> Dine-in / QR ordering</label></td></tr>
            <tr><th>Fees</th><td>Tax <input type="number" step="0.01" min="0" name="tax_rate" class="small-text" value="<?php echo esc_attr(yatoon_setting('tax_rate', 0)); ?>"> % &nbsp; Service <input type="number" step="0.01" min="0" name="service_fee" class="small-text" value="<?php echo esc_attr(yatoon_setting('service_fee', 0)); ?>"> &nbsp; Delivery <input type="number" step="0.01" min="0" name="delivery_fee" class="small-text" value="<?php echo esc_attr(yatoon_setting('delivery_fee', 0)); ?>"></td></tr>
            <tr><th>Currency</th><td><input type="text" name="currency_symbol" class="small-text" value="<?php echo esc_attr(yatoon_setting('currency_symbol', '$')); ?>" maxlength="8" aria-label="Currency symbol"> <input type="text" name="currency_code" class="small-text" value="<?php echo esc_attr(yatoon_setting('currency_code', 'USD')); ?>" maxlength="3" pattern="[A-Za-z]{3}" aria-label="ISO currency code" placeholder="USD"> <select name="currency_position"><option value="left" <?php selected(yatoon_setting('currency_position', 'left'), 'left'); ?>>Symbol before amount</option><option value="right" <?php selected(yatoon_setting('currency_position', 'left'), 'right'); ?>>Symbol after amount</option></select> Decimals <input type="number" min="0" max="4" name="currency_decimals" class="small-text" value="<?php echo esc_attr(yatoon_setting('currency_decimals', 2)); ?>"><p class="description">The 3-letter ISO code must match Stripe and Square (for example USD, CAD, GBP, EUR).</p></td></tr>
          </table>
        </div>

        <div class="yatoon-card">
          <h2>Payments & Notifications</h2>
          <table class="form-table">
            <tr><th>Email</th><td><label><input type="checkbox" name="email_enabled" value="1" <?php checked(yatoon_setting('email_enabled', 1), 1); ?>> Send customer and restaurant emails</label></td></tr>
            <tr><th>Stripe</th><td>
              <label><input type="checkbox" name="stripe_enabled" value="1" <?php checked(yatoon_setting('stripe_enabled', 0), 1); ?>> Enable Stripe</label>
              <label style="margin-left:16px"><input type="checkbox" name="stripe_test_mode" value="1" <?php checked(yatoon_setting('stripe_test_mode', 1), 1); ?>> Test mode</label>
              <p class="description" style="margin:10px 0 4px">Live keys</p>
              <input type="text" name="stripe_pub_key" class="regular-text" value="<?php echo esc_attr(yatoon_setting('stripe_pub_key', '')); ?>" placeholder="pk_live_...">
              <input type="password" name="stripe_secret_key" class="regular-text" value="<?php echo esc_attr(yatoon_setting('stripe_secret_key', '')); ?>" placeholder="sk_live_...">
              <p class="description" style="margin:10px 0 4px">Test keys</p>
              <input type="text" name="stripe_test_pub" class="regular-text" value="<?php echo esc_attr(yatoon_setting('stripe_test_pub', '')); ?>" placeholder="pk_test_...">
              <input type="password" name="stripe_test_secret" class="regular-text" value="<?php echo esc_attr(yatoon_setting('stripe_test_secret', '')); ?>" placeholder="sk_test_...">
              <p class="description" style="margin:10px 0 4px">Webhook signing secret <span title="Add /wp-json/yatoon/v1/stripe/webhook as the endpoint in your Stripe Dashboard.">(?)</span></p>
              <input type="password" name="stripe_webhook_secret" class="regular-text" value="<?php echo esc_attr(yatoon_setting('stripe_webhook_secret', '')); ?>" placeholder="whsec_...">
            </td></tr>
            <tr><th>Square</th><td>
              <label><input type="checkbox" name="square_enabled" value="1" <?php checked(yatoon_setting('square_enabled', 0), 1); ?>> Enable Square card and Apple Pay</label>
              <label style="margin-left:16px"><input type="checkbox" name="square_test_mode" value="1" <?php checked(yatoon_setting('square_test_mode', 1), 1); ?>> Sandbox</label>
              <label style="margin-left:16px">Merchant country <input type="text" name="square_country_code" class="small-text" value="<?php echo esc_attr(yatoon_setting('square_country_code', 'US')); ?>" maxlength="2" pattern="[A-Za-z]{2}" placeholder="US"></label>
              <p class="description" style="margin:10px 0 4px">Sandbox credentials</p>
              <input type="text" name="square_sandbox_application_id" class="regular-text" value="<?php echo esc_attr(yatoon_setting('square_sandbox_application_id', '')); ?>" placeholder="Sandbox Application ID">
              <input type="text" name="square_sandbox_location_id" class="regular-text" value="<?php echo esc_attr(yatoon_setting('square_sandbox_location_id', '')); ?>" placeholder="Sandbox Location ID">
              <input type="password" name="square_sandbox_access_token" class="regular-text" value="<?php echo esc_attr(yatoon_setting('square_sandbox_access_token', '')); ?>" placeholder="Sandbox Access Token" autocomplete="new-password">
              <p class="description" style="margin:10px 0 4px">Production credentials</p>
              <input type="text" name="square_application_id" class="regular-text" value="<?php echo esc_attr(yatoon_setting('square_application_id', '')); ?>" placeholder="Production Application ID">
              <input type="text" name="square_location_id" class="regular-text" value="<?php echo esc_attr(yatoon_setting('square_location_id', '')); ?>" placeholder="Production Location ID">
              <input type="password" name="square_access_token" class="regular-text" value="<?php echo esc_attr(yatoon_setting('square_access_token', '')); ?>" placeholder="Production Access Token" autocomplete="new-password">
              <p class="description" style="margin:10px 0 4px">Webhook signature key</p>
              <input type="password" name="square_webhook_signature_key" class="regular-text" value="<?php echo esc_attr(yatoon_setting('square_webhook_signature_key', '')); ?>" placeholder="Signature key" autocomplete="new-password">
              <p class="description">Create a Square webhook for <code><?php echo esc_html(rest_url('yatoon/v1/square/webhook')); ?></code> and subscribe to <code>payment.updated</code>. Register this HTTPS Apple Pay domain file in Square: <code><?php echo esc_html(home_url('/.well-known/apple-developer-merchantid-domain-association')); ?></code>.</p>
            </td></tr>
            <tr><th>PayPal</th><td>
              <label><input type="checkbox" name="paypal_enabled" value="1" <?php checked(yatoon_setting('paypal_enabled', 0), 1); ?>> Enable PayPal</label>
              <label style="margin-left:16px"><input type="checkbox" name="paypal_test_mode" value="1" <?php checked(yatoon_setting('paypal_test_mode', 1), 1); ?>> Sandbox</label>
              <p class="description" style="margin:10px 0 4px">Live credentials</p>
              <input type="text" name="paypal_client_id" class="regular-text" value="<?php echo esc_attr(yatoon_setting('paypal_client_id', '')); ?>" placeholder="Live Client ID">
              <input type="password" name="paypal_client_secret" class="regular-text" value="<?php echo esc_attr(yatoon_setting('paypal_client_secret', '')); ?>" placeholder="Live Secret">
              <input type="text" name="paypal_webhook_id" class="regular-text" value="<?php echo esc_attr(yatoon_setting('paypal_webhook_id', '')); ?>" placeholder="Live Webhook ID">
              <p class="description" style="margin:10px 0 4px">Sandbox credentials</p>
              <input type="text" name="paypal_sandbox_client_id" class="regular-text" value="<?php echo esc_attr(yatoon_setting('paypal_sandbox_client_id', '')); ?>" placeholder="Sandbox Client ID">
              <input type="password" name="paypal_sandbox_secret" class="regular-text" value="<?php echo esc_attr(yatoon_setting('paypal_sandbox_secret', '')); ?>" placeholder="Sandbox Secret">
              <input type="text" name="paypal_sandbox_webhook_id" class="regular-text" value="<?php echo esc_attr(yatoon_setting('paypal_sandbox_webhook_id', '')); ?>" placeholder="Sandbox Webhook ID">
              <p class="description">Webhook ID comes from your PayPal app dashboard &rarr; Webhooks. Use endpoint /wp-json/yatoon/v1/paypal/webhook. Required for us to trust incoming webhook events.</p>
            </td></tr>
            <tr><th>SMS</th><td>
              <label><input type="checkbox" name="sms_enabled" value="1" <?php checked(yatoon_setting('sms_enabled', 0), 1); ?>> Enable Twilio SMS</label>
              <div id="yatoon-twilio-fields" style="margin-top:10px;<?php echo yatoon_setting('sms_enabled', 0) ? '' : 'display:none;'; ?>">
                <input type="text" name="twilio_sid" class="regular-text" value="<?php echo esc_attr(yatoon_setting('twilio_sid', '')); ?>" placeholder="Account SID">
                <input type="password" name="twilio_token" class="regular-text" value="<?php echo esc_attr(yatoon_setting('twilio_token', '')); ?>" placeholder="Auth Token">
                <input type="text" name="twilio_from" class="regular-text" value="<?php echo esc_attr(yatoon_setting('twilio_from', '')); ?>" placeholder="+15551234567">
              </div>
            </td></tr>
            <tr><th>Customer Accounts</th><td>
              <label><input type="checkbox" name="customer_accounts_enabled" value="1" <?php checked(yatoon_setting('customer_accounts_enabled', 1), 1); ?>> Enable customer accounts</label><br>
              <label><input type="checkbox" name="require_login_checkout" value="1" <?php checked(yatoon_setting('require_login_checkout', 0), 1); ?>> Require sign-in before checkout</label><br>
              <label><input type="checkbox" name="show_account_floating_button" value="1" <?php checked(yatoon_setting('show_account_floating_button', 0), 1); ?>> Show floating account button on the menu</label>
              <p class="description">If sign-in is not required, checkout will show a sign-in prompt and a "Continue as guest" option.</p>
            </td></tr>
            <tr><th>Google Sign-In</th><td>
              <input type="text" name="google_login_client_id" class="regular-text" value="<?php echo esc_attr(yatoon_setting('google_login_client_id', '')); ?>" placeholder="Google Web OAuth Client ID">
              <p class="description">
                Optional. Add a Google Cloud Web OAuth Client ID to show "Continue with Google" in the customer account popup.
                <a href="https://console.cloud.google.com/auth/clients" target="_blank" rel="noopener">Create or manage OAuth clients</a>.
                Choose <strong>Web application</strong>, then add <code><?php echo esc_html(home_url()); ?></code> under Authorized JavaScript origins.
                <a href="https://developers.google.com/identity/gsi/web/guides/get-google-api-clientid" target="_blank" rel="noopener">Google setup guide</a>.
              </p>
            </td></tr>
            <tr><th>Facebook Login</th><td>
              <input type="text" name="facebook_login_app_id" class="regular-text" value="<?php echo esc_attr(yatoon_setting('facebook_login_app_id', '')); ?>" placeholder="Facebook App ID">
              <input type="password" name="facebook_login_app_secret" class="regular-text" value="<?php echo esc_attr(yatoon_setting('facebook_login_app_secret', '')); ?>" placeholder="Facebook App Secret" autocomplete="new-password">
              <p class="description">
                Optional. Create a Meta app and enable Facebook Login for web.
                <a href="https://developers.facebook.com/apps/" target="_blank" rel="noopener">Create or manage Meta apps</a>.
                In Facebook Login settings, add your site URL and use <code><?php echo esc_html(home_url('/')); ?></code> as a valid OAuth redirect URI.
                <a href="https://developers.facebook.com/docs/facebook-login/web/" target="_blank" rel="noopener">Facebook setup guide</a>.
              </p>
            </td></tr>
            <tr><th>Apple Sign In</th><td>
              <input type="text" name="apple_login_client_id" class="regular-text" value="<?php echo esc_attr(yatoon_setting('apple_login_client_id', '')); ?>" placeholder="Apple Services ID / Client ID">
              <p class="description">
                Optional. Create a Sign in with Apple Services ID and configure web authentication for this domain.
                <a href="https://developer.apple.com/account/resources/identifiers/list" target="_blank" rel="noopener">Create or manage Apple identifiers</a>.
                Use the Services ID identifier here, add <code><?php echo esc_html(wp_parse_url(home_url(), PHP_URL_HOST)); ?></code> as the domain, and add <code><?php echo esc_html(home_url('/')); ?></code> as a return URL.
                <a href="https://developer.apple.com/help/account/capabilities/configure-sign-in-with-apple-for-the-web/" target="_blank" rel="noopener">Apple setup guide</a>.
              </p>
            </td></tr>
          </table>
        </div>

        <div class="yatoon-card yatoon-growth-card">
          <h2>Appearance</h2>
          <table class="form-table">
            <tr><th>Menu Layout</th><td><select name="menu_layout"><option value="single" <?php selected(yatoon_setting('menu_layout', 'single'), 'single'); ?>>Single column</option><option value="auto2" <?php selected(yatoon_setting('menu_layout', 'single'), 'auto2'); ?>>Max 2 columns</option><option value="auto3" <?php selected(yatoon_setting('menu_layout', 'single'), 'auto3'); ?>>Auto multi-column</option></select><p class="description">Choose how menu items are arranged on larger screens. Mobile always uses one column.</p></td></tr>
            <tr><th>Hero</th><td><label><input type="checkbox" name="hero_enabled" value="1" <?php checked(yatoon_setting('hero_enabled', 0), 1); ?>> Show hero section</label><br><input type="text" name="hero_title" class="regular-text" value="<?php echo esc_attr(yatoon_setting('hero_title', 'Order direct from us')); ?>" placeholder="Hero title"></td></tr>
            <tr><th>Button Color</th><td><input type="color" name="btn_bg" value="<?php echo esc_attr(yatoon_setting('btn_bg', '#111111')); ?>"> <input type="color" name="btn_color" value="<?php echo esc_attr(yatoon_setting('btn_color', '#ffffff')); ?>"></td></tr>
          </table>
        </div>

        <p><button type="submit" name="yatoon_settings_save" class="button button-primary button-large">Save Settings</button></p>
      </form>
    </div>
    <?php
}

function yatoon_admin_item_tag_labels() {
    return [
        'popular'      => 'Popular',
        'new'          => 'New',
        'spicy'        => 'Spicy',
        'vegan'        => 'Vegan',
        'gluten-free'  => 'Gluten-Free',
        'chef-special' => 'Chef Special',
        'limited'      => 'Limited',
    ];
}

function yatoon_admin_items_page() {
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
            $message = '<div class="notice notice-success is-dismissible"><p>Menu item deleted.</p></div>';
        }
    }

    $items = yatoon_get_all_items();
    ?>
    <div class="wrap yatoon-wrap">
      <h1 class="wp-heading-inline">Menu Items</h1>
      <a href="<?php echo esc_url(admin_url('admin.php?page=yatoon-menu-add')); ?>" class="page-title-action">Add Item</a>
      <?php echo wp_kses_post($message); ?>
      <div class="yatoon-card">
        <?php if (!$items) : ?>
          <div class="yatoon-empty-state">
            <h2>No menu items yet</h2>
            <p>Add your first dish or keep the sample items created during activation.</p>
            <p><a class="button button-primary button-large" href="<?php echo esc_url(admin_url('admin.php?page=yatoon-menu-add')); ?>">Add First Menu Item</a></p>
          </div>
        <?php else : ?>
          <div class="yatoon-admin-table-scroll">
            <table class="widefat striped yatoon-items-table yatoon-resizable-table">
              <thead><tr><th>Image</th><th>Name</th><th>Category</th><th>Price</th><th>Stock</th><th>Status</th><th>Featured</th><th>Sort</th><th>Actions</th></tr></thead>
              <tbody>
              <?php foreach ($items as $item) : ?>
                <tr>
                  <td><?php if (!empty($item->image_url)) : ?><img src="<?php echo esc_url($item->image_url); ?>" alt="" style="width:54px;height:54px;object-fit:cover;border-radius:8px"><?php else : ?><span class="yatoon-no-img">No image</span><?php endif; ?></td>
                  <td><strong><?php echo esc_html($item->name); ?></strong><br><small><?php echo esc_html(wp_trim_words((string) $item->description, 12)); ?></small></td>
                  <td><?php echo esc_html($item->category); ?></td>
                  <td>$<?php echo esc_html(number_format((float) $item->price, 2)); ?></td>
                  <td><?php echo (int) $item->stock_qty < 0 ? 'Unlimited' : esc_html((string) $item->stock_qty); ?></td>
                  <td><span class="<?php echo (int) $item->active ? 'yatoon-badge-on' : 'yatoon-badge-off'; ?>"><?php echo (int) $item->active ? 'Active' : 'Hidden'; ?></span></td>
                  <td><?php echo (int) $item->featured ? 'Yes' : 'No'; ?></td>
                  <td><?php echo esc_html((string) $item->sort_order); ?></td>
                  <td>
                    <a class="button button-small" href="<?php echo esc_url(admin_url('admin.php?page=yatoon-menu-add&item_id=' . absint($item->id))); ?>">Edit</a>
                    <a class="button button-small yatoon-del-btn" onclick="return confirm('Delete this menu item?');" href="<?php echo esc_url(wp_nonce_url(admin_url('admin.php?page=yatoon-menu-items&yatoon_action=delete&item_id=' . absint($item->id)), 'yatoon_delete_item_' . absint($item->id))); ?>">Delete</a>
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
        $modifiers = yatoon_admin_parse_modifiers_json($_POST['item_modifiers_json'] ?? '[]'); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- yatoon_admin_parse_modifiers_json() wp_unslash()es the raw JSON once, then sanitizes every field (name, price, etc.) individually; unslashing here too would double-unslash and corrupt escaped quotes inside the JSON.

        $data = [
            'name'              => sanitize_text_field(wp_unslash($_POST['item_name'] ?? '')),
            'description'       => sanitize_textarea_field(wp_unslash($_POST['item_description'] ?? '')),
            'price'             => max(0, (float) sanitize_text_field(wp_unslash($_POST['item_price'] ?? 0))),
            'category'          => sanitize_text_field(wp_unslash($_POST['item_category'] ?? '')),
            'image_url'         => esc_url_raw(wp_unslash($_POST['item_image'] ?? '')),
            'sort_order'        => (int) sanitize_text_field(wp_unslash($_POST['item_order'] ?? 0)),
            'active'            => isset($_POST['item_active']) ? 1 : 0,
            'featured'          => isset($_POST['item_featured']) ? 1 : 0,
            'modifiers_json'    => wp_json_encode($modifiers),
            'availability_json' => wp_json_encode($availability),
            'stock_qty'         => (int) sanitize_text_field(wp_unslash($_POST['item_stock'] ?? -1)),
            'max_per_order'     => max(1, (int) sanitize_text_field(wp_unslash($_POST['item_max_per_order'] ?? 10))),
            'tags'              => implode(',', $posted_tags),
            'location_keys'     => sanitize_text_field(wp_unslash($_POST['item_location_keys'] ?? '')),
        ];

        $formats = ['%s','%s','%f','%s','%s','%d','%d','%d','%s','%s','%d','%d','%s','%s'];
        if ($item_id && yatoon_get_menu_item($item_id)) {
            $wpdb->update($table, $data, ['id' => $item_id], $formats, ['%d']); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $message = '<div class="notice notice-success is-dismissible"><p>Menu item updated.</p></div>';
        } else {
            $wpdb->insert($table, $data, $formats); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $item_id = (int) $wpdb->insert_id;
            $message = '<div class="notice notice-success is-dismissible"><p>Menu item added.</p></div>';
        }
        $item = $item_id ? yatoon_get_menu_item($item_id) : null;
        $edit = (bool) $item;
    }

    $availability = $item && is_array($item->availability) ? $item->availability : [];
    $default_modifiers = [['name' => 'Size', 'required' => true, 'max' => 1, 'options' => [['name' => 'Regular', 'price' => 0], ['name' => 'Large', 'price' => 2]]]];
    $modifiers = $item ? $item->modifiers : $default_modifiers;
    $tag_labels = yatoon_admin_item_tag_labels();
    $item_tags = $item && is_array($item->tags) ? $item->tags : [];
    ?>
    <div class="wrap yatoon-wrap">
      <h1><?php echo esc_html($edit ? 'Edit Menu Item' : 'Add Menu Item'); ?></h1>
      <?php echo wp_kses_post($message); ?>
      <div class="yatoon-card">
        <form method="post">
          <?php wp_nonce_field('yatoon_item_save'); ?>
          <table class="form-table">
            <tr><th>Name</th><td><input type="text" name="item_name" class="regular-text" required value="<?php echo esc_attr($item->name ?? ''); ?>"></td></tr>
            <tr><th>Description</th><td><textarea name="item_description" class="large-text" rows="3"><?php echo esc_textarea($item->description ?? ''); ?></textarea></td></tr>
            <tr><th>Price</th><td><input type="number" step="0.01" min="0" name="item_price" class="small-text" required value="<?php echo esc_attr($item->price ?? '0'); ?>"></td></tr>
            <tr><th>Category</th><td><input type="text" name="item_category" class="regular-text" value="<?php echo esc_attr($item->category ?? 'Entrees'); ?>"></td></tr>
            <tr><th>Image</th><td><input type="text" name="item_image" id="yatoon-image-url" class="large-text" value="<?php echo esc_attr($item->image_url ?? ''); ?>"> <button type="button" id="yatoon-media-btn" class="button">Choose Image</button><br><img id="yatoon-preview" src="<?php echo esc_url($item->image_url ?? ''); ?>" style="margin-top:8px;max-width:200px;border-radius:8px;<?php echo empty($item->image_url) ? 'display:none' : ''; ?>" alt=""></td></tr>
            <tr><th>Sort Order</th><td><input type="number" name="item_order" class="small-text" value="<?php echo esc_attr($item->sort_order ?? 0); ?>"></td></tr>
            <tr><th>Stock</th><td><input type="number" name="item_stock" class="small-text" value="<?php echo esc_attr($item->stock_qty ?? -1); ?>"><p class="description">Use -1 for unlimited stock.</p></td></tr>
            <tr><th>Max Per Order</th><td><input type="number" name="item_max_per_order" class="small-text" min="1" value="<?php echo esc_attr($item->max_per_order ?? 10); ?>"></td></tr>
            <tr><th>Available From</th><td><input type="time" name="available_from" value="<?php echo esc_attr($availability['start'] ?? ''); ?>"> <input type="time" name="available_until" value="<?php echo esc_attr($availability['end'] ?? ''); ?>"></td></tr>
            <tr><th style="vertical-align:top;padding-top:14px">Modifiers</th><td><input type="hidden" name="item_modifiers_json" id="yatoon-modifiers-json" value="<?php echo esc_attr(wp_json_encode($modifiers)); ?>"><div id="yatoon-modifier-builder" style="border:1px solid #ddd;border-radius:8px;overflow:hidden;margin-bottom:8px"></div><button type="button" id="yatoon-add-modifier-group" class="button">+ Add modifier group</button><p class="description" style="margin-top:8px">Define option groups like Size, Extras, Spicy Level. Options with a price add to the item total.</p><?php do_action('yatoon_after_modifier_field'); ?></td></tr>
            <tr><th>Tags</th><td><?php foreach ($tag_labels as $tag => $label) : ?><label style="display:inline-flex;align-items:center;gap:5px;margin:0 12px 6px 0"><input type="checkbox" name="item_tags_cb[]" value="<?php echo esc_attr($tag); ?>" <?php checked(in_array($tag, $item_tags, true), true); ?>> <?php echo esc_html($label); ?></label><?php endforeach; ?></td></tr>
            <tr><th>Location Keys</th><td><input type="text" name="item_location_keys" class="regular-text" value="<?php echo esc_attr($item->location_keys ? implode(',', (array) $item->location_keys) : ''); ?>"><p class="description">Optional comma-separated location keys.</p></td></tr>
            <tr><th>Visibility</th><td><label><input type="checkbox" name="item_active" <?php checked($item->active ?? 1, 1); ?>> Show on menu</label><br><label><input type="checkbox" name="item_featured" <?php checked($item->featured ?? 0, 1); ?>> Show in featured carousel</label></td></tr>
          </table>
          <p><button type="submit" name="yatoon_item_save" class="button button-primary button-large"><?php echo esc_html($edit ? 'Update Item' : 'Add Item'); ?></button> <a class="button button-large" href="<?php echo esc_url(admin_url('admin.php?page=yatoon-menu-items')); ?>">Back to Items</a></p>
        </form>
      </div>
    </div>
    <?php
}

function yatoon_admin_kitchen_page() {
    if (!yatoon_menu_can_manage_kitchen()) {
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
    if (!current_user_can('manage_options') && !current_user_can('yatoon_manage_reservations')) {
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
    if (!current_user_can('manage_options') && !current_user_can('yatoon_view_reports')) {
        return;
    }

    if (!yatoon_security_feature_allowed('reports')) {
        echo '<div class="wrap yatoon-wrap"><h1>Reports</h1><div class="yatoon-card"><h2>Pro license required</h2><p>Sales reports and CSV exports require an active Yatoon Pro license.</p></div></div>';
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
        echo '<div class="wrap yatoon-wrap"><h1>QR Tables</h1><div class="yatoon-card"><h2>Pro license required</h2><p>QR table ordering requires an active Yatoon Pro license.</p></div></div>';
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
        <?php if (!empty($tables)) : ?>
        <p>
          <button type="button" class="button button-primary" onclick="window.print()">Print all cards</button>
          <button type="button" class="button" id="yatoon-qr-download-all" style="margin-left:8px">Download all as ZIP</button>
        </p>
        <?php endif; ?>
        <div id="yatoon-qr-grid" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:16px">
          <?php foreach ($tables as $table_label) :
              $table_url = add_query_arg('yatoon_table', rawurlencode($table_label), $base_url);
              $qr_url    = add_query_arg(['size' => '200x200', 'data' => $table_url, 'format' => 'png', 'margin' => '1'], 'https://api.qrserver.com/v1/create-qr-code/');
              ?>
            <div class="yatoon-qr-card" data-label="<?php echo esc_attr($table_label); ?>" data-qr-url="<?php echo esc_attr($qr_url); ?>" style="border:1px solid #ddd;border-radius:8px;padding:16px;text-align:center;background:#fff">
              <h3 style="margin-top:0;font-size:15px"><?php echo esc_html($table_label); ?></h3>
              <img src="<?php echo esc_url($qr_url); ?>" alt="<?php echo esc_attr($table_label); ?> QR code" width="200" height="200" crossorigin="anonymous">
              <p style="font-size:11px;word-break:break-all;color:#666;margin:8px 0 4px"><a href="<?php echo esc_url($table_url); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html($table_url); ?></a></p>
              <a href="<?php echo esc_url($qr_url); ?>" download="<?php echo esc_attr(sanitize_file_name($table_label)); ?>-qr.png" class="button button-small">Download PNG</a>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
    <style>
    @media print {
      #adminmenuwrap, #wpfooter, #wpadminbar, .yatoon-card form, .yatoon-card > p, h1, .notice { display:none!important; }
      .yatoon-qr-card { break-inside:avoid; border:2px solid #000!important; margin:8px; page-break-inside:avoid; }
      #yatoon-qr-grid { grid-template-columns: repeat(3,1fr)!important; }
    }
    </style>
    <script>
    document.getElementById('yatoon-qr-download-all') && document.getElementById('yatoon-qr-download-all').addEventListener('click', function() {
      var cards = document.querySelectorAll('.yatoon-qr-card');
      cards.forEach(function(card) {
        var label = card.dataset.label;
        var qrUrl = card.dataset.qrUrl;
        var a = document.createElement('a');
        a.href = qrUrl;
        a.download = label.replace(/[^a-z0-9]/gi, '-') + '-qr.png';
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
      });
    });
    </script>
    <?php
}

function yatoon_admin_orders_page() {
    if (!yatoon_menu_can_manage_orders()) {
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
            <?php if (current_user_can('manage_options')) : ?><button class="button yatoon-delete-order-btn" data-id="<?php echo esc_attr($order->id); ?>">Delete</button><?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
      </div>
    </div>
    <?php
}

function yatoon_admin_export_orders_csv() {
    if (!current_user_can('manage_options') && !current_user_can('yatoon_view_reports')) {
        wp_die(esc_html__('Unauthorized', 'yatoon-menu-online-ordering'));
    }
    if (!yatoon_security_feature_allowed('reports')) {
        wp_die(esc_html__('CSV export requires an active Yatoon Pro license.', 'yatoon-menu-online-ordering'));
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
            yatoon_csv_safe($prepared->customer_name),
            yatoon_csv_safe($prepared->customer_phone),
            yatoon_csv_safe($prepared->customer_email),
            $prepared->status,
            $prepared->fulfillment_type,
            yatoon_csv_safe($prepared->pickup_slot),
            yatoon_csv_safe(yatoon_render_items_text($prepared->items)),
            number_format((float) $prepared->subtotal, 2, '.', ''),
            number_format((float) $prepared->discount_total, 2, '.', ''),
            number_format((float) $prepared->tax_total, 2, '.', ''),
            number_format((float) $prepared->tip_total, 2, '.', ''),
            number_format((float) $prepared->service_total, 2, '.', ''),
            number_format((float) $prepared->total, 2, '.', ''),
            $prepared->payment_method,
            $prepared->payment_status,
            yatoon_csv_safe($prepared->coupon_code),
            yatoon_csv_safe($prepared->order_meta['delivery_address'] ?? ''),
            yatoon_csv_safe($prepared->order_meta['table_label'] ?? ''),
            yatoon_csv_safe($prepared->notes),
        ]);
    }

    fclose($output); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- CSV stream response.
    exit;
}

function yatoon_admin_print_order_ticket() {
    $order_id = absint($_GET['order_id'] ?? 0);
    if (!yatoon_menu_can_manage_orders() && !yatoon_menu_can_manage_kitchen()) {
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
                'name'  => $opt_name,
                'price' => max(0, (float) ($opt['price'] ?? 0)),
            ];
        }
        if (empty($options)) {
            continue;
        }
        $groups[] = [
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
