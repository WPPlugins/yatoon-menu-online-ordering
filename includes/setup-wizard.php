<?php
defined('ABSPATH') || exit;

add_action('admin_notices', 'yatoon_setup_wizard_notice');

function yatoon_setup_wizard_notice() {
    if (!current_user_can('manage_options') || (int) get_option('yatoon_menu_setup_completed', 0) === 1) {
        return;
    }

    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    if ($screen && strpos((string) $screen->id, 'yatoon') !== false) {
        return;
    }

    ?>
    <div class="notice notice-info">
      <p><strong>Yatoon Restaurant Menu:</strong> Finish setup to create pages, configure ordering, and check launch readiness. <a class="button button-primary" href="<?php echo esc_url(admin_url('admin.php?page=yatoon-menu-setup')); ?>">Open Setup Wizard</a></p>
    </div>
    <?php
}

function yatoon_setup_wizard_is_pro() {
    return function_exists('yatoon_menu_is_pro') && yatoon_menu_is_pro();
}

function yatoon_setup_create_page($title, $shortcode, $option_key) {
    $page_id = (int) get_option('yatoon_menu_' . $option_key, 0);
    if ($page_id && get_post($page_id)) {
        return $page_id;
    }

    $existing = get_page_by_path(sanitize_title($title));
    if ($existing) {
        update_option('yatoon_menu_' . $option_key, (int) $existing->ID);
        return (int) $existing->ID;
    }

    $page_id = wp_insert_post([
        'post_title'   => $title,
        'post_name'    => sanitize_title($title),
        'post_content' => $shortcode,
        'post_status'  => 'publish',
        'post_type'    => 'page',
    ]);

    if (!is_wp_error($page_id) && $page_id) {
        update_option('yatoon_menu_' . $option_key, (int) $page_id);
        return (int) $page_id;
    }

    return 0;
}

function yatoon_setup_wizard_save() {
    if (!isset($_POST['yatoon_setup_save']) || !check_admin_referer('yatoon_setup_wizard')) {
        return '';
    }

    $settings = [
        'restaurant_name'          => sanitize_text_field(wp_unslash($_POST['restaurant_name'] ?? '')),
        'restaurant_email'         => sanitize_email(wp_unslash($_POST['restaurant_email'] ?? '')),
        'restaurant_phone'         => sanitize_text_field(wp_unslash($_POST['restaurant_phone'] ?? '')),
        'restaurant_address'       => sanitize_textarea_field(wp_unslash($_POST['restaurant_address'] ?? '')),
        'business_hours'           => sanitize_text_field(wp_unslash($_POST['business_hours'] ?? '')),
        'ordering_enabled'         => isset($_POST['ordering_enabled']) ? 1 : 0,
        'email_enabled'            => isset($_POST['email_enabled']) ? 1 : 0,
        'allow_pickup'             => isset($_POST['allow_pickup']) ? 1 : 0,
        'allow_delivery'           => isset($_POST['allow_delivery']) ? 1 : 0,
        'allow_dinein'             => isset($_POST['allow_dinein']) ? 1 : 0,
        'allow_scheduled_orders'   => isset($_POST['allow_scheduled_orders']) ? 1 : 0,
        'prep_time_minutes'        => max(5, (int) sanitize_text_field(wp_unslash($_POST['prep_time_minutes'] ?? 20))),
        'prep_extra_unique_minutes'=> max(0, (int) sanitize_text_field(wp_unslash($_POST['prep_extra_unique_minutes'] ?? 20))),
        'prep_extra_same_minutes'  => max(0, (int) sanitize_text_field(wp_unslash($_POST['prep_extra_same_minutes'] ?? 10))),
        'schedule_interval_minutes'=> max(5, (int) sanitize_text_field(wp_unslash($_POST['schedule_interval_minutes'] ?? 15))),
        'max_orders_per_slot'      => max(0, (int) sanitize_text_field(wp_unslash($_POST['max_orders_per_slot'] ?? 0))),
        'tax_rate'                 => max(0, (float) sanitize_text_field(wp_unslash($_POST['tax_rate'] ?? 0))),
        'service_fee'              => max(0, (float) sanitize_text_field(wp_unslash($_POST['service_fee'] ?? 0))),
        'delivery_fee'             => max(0, (float) sanitize_text_field(wp_unslash($_POST['delivery_fee'] ?? 0))),
    ];

    if (yatoon_setup_wizard_is_pro()) {
        $settings['stripe_enabled']       = isset($_POST['stripe_enabled']) ? 1 : 0;
        $settings['stripe_test_mode']     = isset($_POST['stripe_test_mode']) ? 1 : 0;
        $settings['stripe_test_pub']      = sanitize_text_field(wp_unslash($_POST['stripe_test_pub'] ?? ''));
        $settings['stripe_test_secret']   = sanitize_text_field(wp_unslash($_POST['stripe_test_secret'] ?? ''));
        $settings['stripe_pub_key']       = sanitize_text_field(wp_unslash($_POST['stripe_pub_key'] ?? ''));
        $settings['stripe_secret_key']    = sanitize_text_field(wp_unslash($_POST['stripe_secret_key'] ?? ''));
        $settings['stripe_webhook_secret']= sanitize_text_field(wp_unslash($_POST['stripe_webhook_secret'] ?? ''));
        $settings['square_enabled']       = isset($_POST['square_enabled']) ? 1 : 0;
        $settings['square_test_mode']     = isset($_POST['square_test_mode']) ? 1 : 0;
        $settings['square_sandbox_application_id'] = sanitize_text_field(wp_unslash($_POST['square_sandbox_application_id'] ?? ''));
        $settings['square_sandbox_location_id']    = sanitize_text_field(wp_unslash($_POST['square_sandbox_location_id'] ?? ''));
        $settings['square_sandbox_access_token']   = sanitize_text_field(wp_unslash($_POST['square_sandbox_access_token'] ?? ''));
        $settings['alipay_enabled']       = isset($_POST['alipay_enabled']) ? 1 : 0;
        $settings['wechat_enabled']       = isset($_POST['wechat_enabled']) ? 1 : 0;
        $settings['sms_enabled']          = isset($_POST['sms_enabled']) ? 1 : 0;
        $settings['twilio_sid']           = sanitize_text_field(wp_unslash($_POST['twilio_sid'] ?? ''));
        $settings['twilio_token']         = sanitize_text_field(wp_unslash($_POST['twilio_token'] ?? ''));
        $settings['twilio_from']          = sanitize_text_field(wp_unslash($_POST['twilio_from'] ?? ''));
    }

    foreach ($settings as $key => $value) {
        if (function_exists('yatoon_security_is_protected_setting') && yatoon_security_is_protected_setting($key) && !yatoon_security_can_use_pro_features()) {
            continue;
        }
        update_option('yatoon_menu_' . $key, $value);
    }

    if (isset($_POST['create_pages'])) {
        $menu_page    = yatoon_setup_create_page('Order Online', '[yatoon_menu]', 'ordering_page_id');
        $kitchen_page = yatoon_setup_create_page('Kitchen Display', '[yatoon_kitchen]', 'kitchen_page_id');
        $status_page  = yatoon_setup_create_page('Order Status', '[yatoon_order_status]', 'order_status_page_id');
        yatoon_setup_create_page('Reservations', '[yatoon_reservations]', 'reservations_page_id');

        if ($status_page) {
            update_option('yatoon_menu_order_status_page_url', get_permalink($status_page));
        }
    }

    update_option('yatoon_menu_setup_completed', 1);

    $links = [];
    $ordering_page_id = (int) get_option('yatoon_menu_ordering_page_id', 0);
    $kitchen_page_id  = (int) get_option('yatoon_menu_kitchen_page_id', 0);
    $status_page_id   = (int) get_option('yatoon_menu_order_status_page_id', 0);
    if ($ordering_page_id && get_post($ordering_page_id)) {
        $links[] = '<a class="button button-primary" href="' . esc_url(get_permalink($ordering_page_id)) . '" target="_blank" rel="noopener noreferrer">View Ordering Page</a>';
    }
    if ($kitchen_page_id && get_post($kitchen_page_id)) {
        $links[] = '<a class="button" href="' . esc_url(get_permalink($kitchen_page_id)) . '" target="_blank" rel="noopener noreferrer">Open Kitchen Display</a>';
    }
    if ($status_page_id && get_post($status_page_id)) {
        $links[] = '<a class="button" href="' . esc_url(get_permalink($status_page_id)) . '" target="_blank" rel="noopener noreferrer">View Order Status Page</a>';
    }
    $links[] = '<a class="button" href="' . esc_url(admin_url('admin.php?page=yatoon-menu-add')) . '">Add Menu Item</a>';

    return '<div class="notice notice-success is-dismissible"><p><strong>Setup saved.</strong> Required pages are ready and your launch checklist has been updated.</p><p>' . implode(' ', $links) . '</p></div>';
}

function yatoon_setup_status_item($done, $label, $detail = '') {
    ?>
    <li style="margin:0 0 10px;display:flex;gap:8px;align-items:flex-start">
      <span style="font-weight:700;color:<?php echo $done ? '#008a20' : '#b32d2e'; ?>"><?php echo $done ? 'Done' : 'Todo'; ?></span>
      <span><strong><?php echo esc_html($label); ?></strong><?php if ($detail) : ?><br><span class="description"><?php echo wp_kses_post($detail); ?></span><?php endif; ?></span>
    </li>
    <?php
}

function yatoon_admin_setup_wizard_page() {
    if (!current_user_can('manage_options')) {
        return;
    }

    $message = yatoon_setup_wizard_save();
    $menu_page_id    = (int) get_option('yatoon_menu_ordering_page_id', 0);
    $kitchen_page_id = (int) get_option('yatoon_menu_kitchen_page_id', 0);
    $status_page_id  = (int) get_option('yatoon_menu_order_status_page_id', 0);
    $has_items       = count(yatoon_get_menu_items(true)) > 0;
    $webhook_url     = rest_url('yatoon/v1/stripe/webhook');
    ?>
    <div class="wrap yatoon-wrap">
      <h1>Yatoon Setup Wizard</h1>
      <?php echo wp_kses_post($message); ?>
      <p class="description">Use this page to get the restaurant live without hunting through every setting.</p>

      <form method="post">
        <?php wp_nonce_field('yatoon_setup_wizard'); ?>

        <div class="yatoon-card">
          <h2>1. One-click Page Setup</h2>
          <p><label><input type="checkbox" name="create_pages" value="1" checked> Create or connect Order Online, Kitchen Display, Order Status, and Reservations pages</label></p>
          <p class="description">Recommended for new installs. Yatoon will publish the required pages with <code>[yatoon_menu]</code>, <code>[yatoon_kitchen]</code>, <code>[yatoon_order_status]</code>, and <code>[yatoon_reservations]</code>.</p>
        </div>

        <div class="yatoon-card">
          <h2>2. Restaurant Basics</h2>
          <table class="form-table">
            <tr><th>Name</th><td><input type="text" name="restaurant_name" class="regular-text" value="<?php echo esc_attr(yatoon_setting('restaurant_name', 'Your Restaurant')); ?>"></td></tr>
            <tr><th>Email</th><td><input type="email" name="restaurant_email" class="regular-text" value="<?php echo esc_attr(yatoon_setting('restaurant_email', '')); ?>"></td></tr>
            <tr><th>Phone</th><td><input type="text" name="restaurant_phone" class="regular-text" value="<?php echo esc_attr(yatoon_setting('restaurant_phone', '')); ?>"></td></tr>
            <tr><th>Address</th><td><textarea name="restaurant_address" class="large-text" rows="2"><?php echo esc_textarea(yatoon_setting('restaurant_address', '')); ?></textarea></td></tr>
            <tr><th>Business Hours</th><td><input type="text" name="business_hours" class="regular-text" value="<?php echo esc_attr(yatoon_setting('business_hours', '')); ?>" placeholder="Mon-Sun | 11 AM - 9 PM"></td></tr>
          </table>
        </div>

        <div class="yatoon-card">
          <h2>3. Ordering Rules</h2>
          <table class="form-table">
            <tr><th>Checkout</th><td><label><input type="checkbox" name="ordering_enabled" value="1" <?php checked(yatoon_setting('ordering_enabled', 0), 1); ?>> Enable online ordering</label></td></tr>
            <tr><th>Email</th><td><label><input type="checkbox" name="email_enabled" value="1" <?php checked(yatoon_setting('email_enabled', 1), 1); ?>> Send customer and restaurant emails</label></td></tr>
            <tr><th>Fulfillment</th><td>
              <label><input type="checkbox" name="allow_pickup" value="1" <?php checked(yatoon_setting('allow_pickup', 1), 1); ?>> Pickup</label><br>
              <label><input type="checkbox" name="allow_delivery" value="1" <?php checked(yatoon_setting('allow_delivery', 0), 1); ?>> Delivery</label><br>
              <label><input type="checkbox" name="allow_dinein" value="1" <?php checked(yatoon_setting('allow_dinein', 0), 1); ?>> Dine-in / QR ordering</label>
            </td></tr>
            <tr><th>Scheduling</th><td><label><input type="checkbox" name="allow_scheduled_orders" value="1" <?php checked(yatoon_setting('allow_scheduled_orders', 1), 1); ?>> Allow scheduled orders</label></td></tr>
            <tr><th>Smart Prep</th><td>
              Base <input type="number" min="5" name="prep_time_minutes" class="small-text" value="<?php echo esc_attr(yatoon_setting('prep_time_minutes', 20)); ?>"> min
              &nbsp; Different item +<input type="number" min="0" name="prep_extra_unique_minutes" class="small-text" value="<?php echo esc_attr(yatoon_setting('prep_extra_unique_minutes', 20)); ?>"> min
              &nbsp; Same item +<input type="number" min="0" name="prep_extra_same_minutes" class="small-text" value="<?php echo esc_attr(yatoon_setting('prep_extra_same_minutes', 10)); ?>"> min
            </td></tr>
            <tr><th>Slot Interval</th><td><input type="number" min="5" step="5" name="schedule_interval_minutes" class="small-text" value="<?php echo esc_attr(yatoon_setting('schedule_interval_minutes', 15)); ?>"> minutes</td></tr>
            <tr><th>Max Orders Per Slot</th><td><input type="number" min="0" name="max_orders_per_slot" class="small-text" value="<?php echo esc_attr(yatoon_setting('max_orders_per_slot', 0)); ?>"> <span class="description">0 means unlimited.</span></td></tr>
            <tr><th>Fees</th><td>Tax <input type="number" step="0.01" min="0" name="tax_rate" class="small-text" value="<?php echo esc_attr(yatoon_setting('tax_rate', 0)); ?>"> % Service <input type="number" step="0.01" min="0" name="service_fee" class="small-text" value="<?php echo esc_attr(yatoon_setting('service_fee', 0)); ?>"> Delivery <input type="number" step="0.01" min="0" name="delivery_fee" class="small-text" value="<?php echo esc_attr(yatoon_setting('delivery_fee', 0)); ?>"></td></tr>
          </table>
        </div>

        <?php if (yatoon_setup_wizard_is_pro()) : ?>
        <div class="yatoon-card">
          <h2>4. Pro Payments & SMS</h2>
          <table class="form-table">
            <tr><th>Stripe</th><td><label><input type="checkbox" name="stripe_enabled" value="1" <?php checked(yatoon_setting('stripe_enabled', 0), 1); ?>> Enable Stripe payments</label> <label style="margin-left:16px"><input type="checkbox" name="stripe_test_mode" value="1" <?php checked(yatoon_setting('stripe_test_mode', 1), 1); ?>> Test mode</label></td></tr>
            <tr><th>Stripe Test Keys</th><td><input type="text" name="stripe_test_pub" class="large-text" value="<?php echo esc_attr(yatoon_setting('stripe_test_pub', '')); ?>" placeholder="pk_test_..."><br><input type="password" name="stripe_test_secret" class="large-text" value="<?php echo esc_attr(yatoon_setting('stripe_test_secret', '')); ?>" placeholder="sk_test_..."></td></tr>
            <tr><th>Stripe Live Keys</th><td><input type="text" name="stripe_pub_key" class="large-text" value="<?php echo esc_attr(yatoon_setting('stripe_pub_key', '')); ?>" placeholder="pk_live_..."><br><input type="password" name="stripe_secret_key" class="large-text" value="<?php echo esc_attr(yatoon_setting('stripe_secret_key', '')); ?>" placeholder="sk_live_..."></td></tr>
            <tr><th>Webhook</th><td><input type="text" class="large-text code" readonly value="<?php echo esc_attr($webhook_url); ?>"><p class="description">Add this endpoint in Stripe and paste the signing secret below.</p><input type="password" name="stripe_webhook_secret" class="large-text" value="<?php echo esc_attr(yatoon_setting('stripe_webhook_secret', '')); ?>" placeholder="whsec_..."></td></tr>
            <tr><th>Square Sandbox</th><td><label><input type="checkbox" name="square_enabled" value="1" <?php checked(yatoon_setting('square_enabled', 0), 1); ?>> Enable Square</label> <label style="margin-left:16px"><input type="checkbox" name="square_test_mode" value="1" <?php checked(yatoon_setting('square_test_mode', 1), 1); ?>> Sandbox mode</label><br><input type="text" name="square_sandbox_application_id" class="large-text" value="<?php echo esc_attr(yatoon_setting('square_sandbox_application_id', '')); ?>" placeholder="Sandbox Application ID"><br><input type="text" name="square_sandbox_location_id" class="large-text" value="<?php echo esc_attr(yatoon_setting('square_sandbox_location_id', '')); ?>" placeholder="Sandbox Location ID"><br><input type="password" name="square_sandbox_access_token" class="large-text" value="<?php echo esc_attr(yatoon_setting('square_sandbox_access_token', '')); ?>" placeholder="Sandbox Access Token"><p class="description">Test Square first, then add production credentials in Settings → Payments.</p></td></tr>
            <tr><th>Wallets</th><td><label><input type="checkbox" name="alipay_enabled" value="1" <?php checked(yatoon_setting('alipay_enabled', 0), 1); ?>> Alipay</label> <label style="margin-left:16px"><input type="checkbox" name="wechat_enabled" value="1" <?php checked(yatoon_setting('wechat_enabled', 0), 1); ?>> WeChat Pay</label></td></tr>
            <tr><th>Twilio SMS</th><td><label><input type="checkbox" name="sms_enabled" value="1" <?php checked(yatoon_setting('sms_enabled', 0), 1); ?>> Enable OTP and status SMS</label><br><input type="text" name="twilio_sid" class="large-text" value="<?php echo esc_attr(yatoon_setting('twilio_sid', '')); ?>" placeholder="Account SID"><br><input type="password" name="twilio_token" class="large-text" value="<?php echo esc_attr(yatoon_setting('twilio_token', '')); ?>" placeholder="Auth Token"><br><input type="text" name="twilio_from" class="regular-text" value="<?php echo esc_attr(yatoon_setting('twilio_from', '')); ?>" placeholder="+12025551234"></td></tr>
          </table>
        </div>
        <?php endif; ?>

        <div class="yatoon-card">
          <h2>Launch Checklist</h2>
          <ul>
            <?php yatoon_setup_status_item($menu_page_id && get_post($menu_page_id), 'Ordering page exists', $menu_page_id ? '<a href="' . esc_url(get_permalink($menu_page_id)) . '" target="_blank" rel="noopener noreferrer">View page</a>' : 'Create pages from this wizard.'); ?>
            <?php yatoon_setup_status_item($kitchen_page_id && get_post($kitchen_page_id), 'Kitchen display page exists', $kitchen_page_id ? '<a href="' . esc_url(get_permalink($kitchen_page_id)) . '" target="_blank" rel="noopener noreferrer">View page</a>' : 'Create pages from this wizard.'); ?>
            <?php yatoon_setup_status_item($status_page_id && get_post($status_page_id), 'Order status page exists', $status_page_id ? '<a href="' . esc_url(get_permalink($status_page_id)) . '" target="_blank" rel="noopener noreferrer">View page</a>' : 'Create pages from this wizard.'); ?>
            <?php yatoon_setup_status_item($has_items, 'Menu has items', '<a href="' . esc_url(admin_url('admin.php?page=yatoon-menu-add')) . '">Add or edit menu items</a>.'); ?>
            <?php yatoon_setup_status_item((bool) yatoon_setting('ordering_enabled', 0), 'Checkout is enabled', 'Turn this on when the menu and notifications are ready.'); ?>
            <?php if (yatoon_setup_wizard_is_pro()) : ?>
              <?php yatoon_setup_status_item((bool) yatoon_setting('stripe_enabled', 0) && (bool) yatoon_get_stripe_publishable_key(), 'Stripe is configured', 'Add keys before accepting paid orders.'); ?>
              <?php yatoon_setup_status_item(!(bool) yatoon_setting('sms_enabled', 0) || ((bool) yatoon_setting('twilio_sid', '') && (bool) yatoon_setting('twilio_token', '') && (bool) yatoon_setting('twilio_from', '')), 'SMS is configured or disabled', 'Add Twilio credentials if SMS is enabled.'); ?>
            <?php endif; ?>
          </ul>
        </div>

        <p><button type="submit" name="yatoon_setup_save" class="button button-primary button-large">Create Pages & Save Setup</button></p>
      </form>
    </div>
    <?php
}
