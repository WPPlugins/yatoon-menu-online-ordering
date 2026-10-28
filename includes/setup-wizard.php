<?php
defined('ABSPATH') || exit;

function yatoon_setup_wizard_is_pro() {
    return function_exists('yatoon_menu_is_pro') && yatoon_menu_is_pro();
}

function yatoon_setup_page_ready($page_id, $tag) {
    $page = $page_id ? get_post($page_id) : null;
    if (!$page || $page->post_type !== 'page' || $page->post_status !== 'publish') { return false; }
    if (has_shortcode((string) $page->post_content, $tag)) { return true; }
    // Page builders may keep the shortcode in their editable page data.
    foreach ((array) get_post_meta($page->ID) as $values) {
        foreach ((array) $values as $value) {
            if (is_string($value) && has_shortcode($value, $tag)) { return true; }
        }
    }
    return false;
}

/** Reuse only a matching published page; never replace an unrelated page's content. */
function yatoon_setup_create_page($title, $shortcode, $option_key) {
    if (!current_user_can('manage_options') || !current_user_can('publish_pages')) { return 0; }
    $tag = trim($shortcode, '[]');
    $option = 'yatoon_menu_' . $option_key;
    $saved = (int) get_option($option, 0);
    if (yatoon_setup_page_ready($saved, $tag)) { return $saved; }
    $existing = get_page_by_path(sanitize_title($title));
    if ($existing && yatoon_setup_page_ready($existing->ID, $tag)) {
        update_option($option, (int) $existing->ID); return (int) $existing->ID;
    }
    $matches = get_posts(['post_type'=>'page','post_status'=>'publish','s'=>$tag,'numberposts'=>50]);
    foreach ($matches as $page) {
        if (yatoon_setup_page_ready($page->ID, $tag)) {
            update_option($option, (int) $page->ID); return (int) $page->ID;
        }
    }
    $id = wp_insert_post(['post_title'=>$title,'post_name'=>sanitize_title($title),'post_content'=>$shortcode,'post_status'=>'publish','post_type'=>'page','post_author'=>get_current_user_id()], true);
    if (is_wp_error($id) || !$id) { return 0; }
    update_option($option, (int) $id); return (int) $id;
}

function yatoon_setup_wizard_notice() {
    if (!current_user_can('manage_options') || get_option('yatoon_menu_setup_completed', 0)) { return; }
    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    if (!$screen || strpos((string) $screen->id, 'yatoon') === false || strpos((string) $screen->id, 'setup') !== false) { return; }
    echo '<div class="notice notice-info"><p>New to Yatoon Menu? Set your currency, create an ordering page and check your launch steps. <a href="' . esc_url(admin_url('admin.php?page=yatoon-menu-setup')) . '">Open setup guide</a></p></div>';
}
add_action('admin_notices', 'yatoon_setup_wizard_notice');

function yatoon_setup_wizard_save() {
    if (!isset($_POST['yatoon_setup_save'])) { return ''; }
    if (!current_user_can('manage_options')) { return ''; }
    check_admin_referer('yatoon_setup_wizard');
    $name = sanitize_text_field(wp_unslash($_POST['restaurant_name'] ?? ''));
    $email = sanitize_email(wp_unslash($_POST['restaurant_email'] ?? ''));
    $currency = yatoon_currency_selection(sanitize_text_field(wp_unslash($_POST['currency_code'] ?? yatoon_currency_code())));
    if ($name === '' || strlen($name) > 255 || !is_email($email) || is_wp_error($currency)) {
        return '<div class="notice notice-error"><p>Please enter a restaurant name, valid email and a currency from the list. Your settings were not changed.</p></div>';
    }
    if (isset($_POST['restaurant_country']) && !yatoon_sanitize_phone_country(sanitize_text_field(wp_unslash($_POST['restaurant_country'])))) {
        return '<div class="notice notice-error"><p>' . esc_html__('Choose your restaurant country to set the default phone code.', 'yatoon-menu-online-ordering') . '</p></div>';
    }
    $start = sanitize_text_field(wp_unslash($_POST['ordering_start_time'] ?? ''));
    $end = sanitize_text_field(wp_unslash($_POST['ordering_end_time'] ?? ''));
    if (($start !== '' || $end !== '') && (!preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/', $start) || !preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/', $end))) {
        return '<div class="notice notice-error"><p>Choose both a valid opening time and a closing time.</p></div>';
    }
    $dishes = isset($_POST['setup_skip_menu']) ? [] : yatoon_setup_parse_dishes(map_deep(wp_unslash($_POST['setup_dishes'] ?? []), 'sanitize_textarea_field'), $currency); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified by the setup handler before this runs.
    if (is_wp_error($dishes)) { return '<div class="notice notice-error"><p>' . esc_html($dishes->get_error_message()) . ' Your settings were not changed.</p></div>'; }
    if (isset($_POST['setup_menu_step']) && !isset($_POST['setup_skip_menu']) && !$dishes && !yatoon_get_menu_items(true)) { return '<div class="notice notice-error"><p>Add your first dish or choose to add dishes later. Your settings were not changed.</p></div>'; }
    $added = yatoon_setup_save_dishes($dishes, sanitize_text_field(wp_unslash($_POST['setup_dish_batch'] ?? '')));
    if (is_wp_error($added)) { return '<div class="notice notice-error"><p>' . esc_html($added->get_error_message()) . '</p></div>'; }
    $samples_note = isset($_POST['setup_remove_samples']) ? yatoon_onboarding_remove_samples() : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified above by check_admin_referer().
    $settings = [
        'restaurant_name'=>$name,'restaurant_email'=>$email,
        'restaurant_country'=>yatoon_sanitize_phone_country(sanitize_text_field(wp_unslash($_POST['restaurant_country'] ?? yatoon_setting('restaurant_country',yatoon_setting('phone_country',''))))),
        'restaurant_phone'=>sanitize_text_field(wp_unslash($_POST['restaurant_phone'] ?? '')),
        'restaurant_address'=>sanitize_textarea_field(wp_unslash($_POST['restaurant_address'] ?? '')),
        'currency_code'=>$currency['code'],'currency_symbol'=>$currency['symbol'],'currency_decimals'=>$currency['decimals'],
        'ordering_enabled'=>isset($_POST['ordering_enabled']) ? 1 : 0,
        'email_enabled'=>isset($_POST['email_enabled']) ? 1 : 0,
        'allow_pickup'=>1,'prep_time_minutes'=>max(5,min(480,intval(wp_unslash($_POST['prep_time_minutes'] ?? 20)))),
        'ordering_start_time'=>$start,'ordering_end_time'=>$end,
    ];
    foreach ($settings as $key=>$value) { update_option('yatoon_menu_'.$key, $value); }
    // Existing gateway credentials, delivery rules, stock and menu content are preserved.
    $failed = [];
    if (isset($_POST['create_pages'])) {
        if (!current_user_can('publish_pages')) {
            return '<div class="notice notice-warning"><p>Restaurant settings saved. Your account needs permission to publish pages before creating the ordering page.</p></div>';
        }
        $lock = yatoon_acquire_lock('setup_pages');
        if (is_wp_error($lock)) { return '<div class="notice notice-warning"><p>Settings saved. Page creation is busy; try saving this setup again.</p></div>'; }
        try {
            $title = sanitize_text_field(wp_unslash($_POST['ordering_page_title'] ?? 'Order Online'));
            $pages = ['ordering_page_id'=>[$title ?: 'Order Online','[yatoon_menu]'],'order_status_page_id'=>['Order Status','[yatoon_order_status]']];
            if (isset($_POST['create_kitchen_page'])) { $pages['kitchen_page_id'] = ['Kitchen Display','[yatoon_kitchen]']; }
            if (isset($_POST['create_reservations_page'])) { $pages['reservations_page_id'] = ['Reservations','[yatoon_reservations]']; }
            foreach ($pages as $option=>$page) {
                if (!yatoon_setup_create_page($page[0], $page[1], $option)) { $failed[] = $page[0]; }
            }
        } finally { yatoon_release_lock($lock); }
    }
    $status = (int) get_option('yatoon_menu_order_status_page_id', 0);
    if (yatoon_setup_page_ready($status, 'yatoon_order_status')) { update_option('yatoon_menu_order_status_page_url', get_permalink($status)); }
    $menu = (int) get_option('yatoon_menu_ordering_page_id', 0);
    $ready = yatoon_setup_page_ready($menu, 'yatoon_menu');
    $has_items = count(yatoon_get_menu_items(true)) > 0;
    update_option('yatoon_menu_setup_completed', $ready && $has_items && !$failed ? 1 : 0);
    $message = $failed ? 'Settings saved. Some pages could not be created: ' . implode(', ', $failed) . '. Try again or create them under Pages.' : ($ready ? 'Setup saved. Your ordering page is ready.' : 'Settings saved. Create or connect an ordering page to finish setup.');
    if ($added) { $message .= ' ' . count($added) . ' dishes saved. Add photos and options under Menu Items.'; }
    if ($samples_note) { $message .= ' ' . $samples_note; }
    if (!$has_items) { $message .= ' Add your first menu item before taking orders.'; }
    if ($ready && !(int) yatoon_setting('ordering_enabled', 0)) { $message .= ' Pickup ordering is off, so customers cannot order yet. Turn it on under Settings → Ordering & pickup.'; }
    $links = '<a class="button button-primary" href="' . esc_url(admin_url('admin.php?page=yatoon-menu-add')) . '">Add a menu item</a>';
    if ($ready) { $links .= ' <a class="button" href="' . esc_url(get_permalink($menu)) . '" target="_blank" rel="noopener noreferrer">Preview ordering page</a> <a class="button" href="' . esc_url(get_edit_post_link($menu)) . '">Edit page</a>'; }
    return '<div class="notice ' . ($failed || !$ready ? 'notice-warning' : 'notice-success') . ' yatoon-setup-result"><p>' . esc_html($message) . '</p><p>' . $links . '</p></div>';
}

function yatoon_setup_status_item($done, $label, $detail = '') {
    echo '<li><strong>' . ($done ? '✓ ' : '○ ') . esc_html($label) . '</strong>' . ($detail ? '<p class="description">' . wp_kses_post($detail) . '</p>' : '') . '</li>';
}

function yatoon_admin_setup_wizard_page() {
    if (!current_user_can('manage_options')) { return; }
    $message = yatoon_setup_wizard_save();
    $menu_id = (int) get_option('yatoon_menu_ordering_page_id', 0);
    $page_ready = yatoon_setup_page_ready($menu_id, 'yatoon_menu');
    $setup_keep_draft = strpos($message, 'notice-error') !== false;
    $setup_draft_rows = $setup_keep_draft && is_array($_POST['setup_dishes'] ?? null) ? array_values(array_filter(array_slice(map_deep(wp_unslash($_POST['setup_dishes']), 'sanitize_textarea_field'),0,20),'is_array')) : []; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Only refills the form after a handler that verified the nonce.
    if (!$setup_draft_rows) { $setup_draft_rows = [[]]; }
    $setup_batch = $setup_keep_draft ? sanitize_text_field(wp_unslash($_POST['setup_dish_batch'] ?? '')) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Only refills the form after a handler that verified the nonce.
    if (!preg_match('/^[A-Za-z0-9_-]{20,64}$/',$setup_batch)) { $setup_batch = wp_generate_password(32,false,false); }
    ?>
    <div class="wrap yatoon-wrap yatoon-setup-wizard">
      <h1>Set up your restaurant</h1><p>Choose your currency, add your restaurant details and create a page customers can order from.</p>
      <?php echo wp_kses_post($message); ?>
      <?php if (strpos($message, 'notice-success') === false || !empty($_GET['edit'])) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view switch. ?><ol class="yatoon-setup-progress" aria-label="Setup steps"><li>Restaurant</li><li>Ordering</li><li>Your dishes</li><li>Your pages</li><li>Review &amp; finish</li></ol><?php endif; ?>
      <?php if($page_ready): ?><div class="yatoon-card yatoon-setup-handoff"><h2><?php esc_html_e('Your ordering page & launch steps','yatoon-menu-online-ordering'); ?></h2><p><a class="button button-primary" target="_blank" rel="noopener noreferrer" href="<?php echo esc_url(get_permalink($menu_id)); ?>"><?php esc_html_e('Open ordering page','yatoon-menu-online-ordering'); ?></a> <a class="button" href="<?php echo esc_url(admin_url('admin.php?page=yatoon-menu-checks')); ?>"><?php esc_html_e('Run launch checks','yatoon-menu-online-ordering'); ?></a></p><ol class="yatoon-share-steps"><li><?php esc_html_e('Review three dishes, their categories, prices and options on your phone.','yatoon-menu-online-ordering'); ?></li><li><?php esc_html_e('Place an order using pickup payment or your payment provider sandbox. A live order affects live stock and notifications.','yatoon-menu-online-ordering'); ?></li><li><?php esc_html_e('Check Orders, accept it in Kitchen Display, verify notes and tracking, then record staff verification under Launch checks.','yatoon-menu-online-ordering'); ?></li><li><?php esc_html_e('Confirm email receipt and printer output separately before sharing the page.','yatoon-menu-online-ordering'); ?></li></ol><div data-yatoon-share-url="<?php echo esc_attr(get_permalink($menu_id)); ?>"></div></div><?php endif; ?>
      <?php $setup_done_now = strpos($message, 'notice-success') !== false; if ($setup_done_now && empty($_GET['edit'])) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view switch. ?>
      <p><a class="button" href="<?php echo esc_url(add_query_arg('edit', '1', admin_url('admin.php?page=yatoon-menu-setup'))); ?>">Change setup answers</a> <a class="button" href="<?php echo esc_url(admin_url('admin.php?page=yatoon-menu-items')); ?>">Add photos to dishes</a></p>
      <?php else : ?>
      <form method="post" class="yatoon-setup-form">
      <?php wp_nonce_field('yatoon_setup_wizard'); ?>
      <section class="yatoon-card" data-setup-step="1"><h2>1. Your restaurant</h2><table class="form-table">
        <tr><th><label for="setup-name">Restaurant name</label></th><td><input id="setup-name" type="text" name="restaurant_name" class="regular-text" required maxlength="255" value="<?php echo esc_attr(yatoon_setting('restaurant_name', get_bloginfo('name'))); ?>"></td></tr>
        <tr><th><label for="setup-email">Order email</label></th><td><input id="setup-email" type="email" name="restaurant_email" class="regular-text" required value="<?php echo esc_attr(yatoon_setting('restaurant_email', get_option('admin_email',''))); ?>"><p class="description">The inbox where your team receives new orders.</p></td></tr>
        <tr><th><label for="setup-phone">Phone</label></th><td><input id="setup-phone" type="text" inputmode="tel" autocomplete="tel" name="restaurant_phone" class="regular-text" value="<?php echo esc_attr(yatoon_setting('restaurant_phone','')); ?>"></td></tr>
        <tr><th><label for="setup-address">Address</label></th><td><textarea id="setup-address" name="restaurant_address" class="large-text" rows="2"><?php echo esc_textarea(yatoon_setting('restaurant_address','')); ?></textarea></td></tr>
        <tr><th><label for="setup-country"><?php esc_html_e('Country / region','yatoon-menu-online-ordering'); ?></label></th><td><?php yatoon_render_restaurant_country('setup-country',true); ?></td></tr>
        <tr><th>Currency</th><td><?php yatoon_render_currency_picker(); ?></td></tr>
      </table></section>
      <section class="yatoon-card" data-setup-step="2"><h2>2. Start with pickup ordering</h2><p>Customers can pay at the restaurant. You can add online payments and other options later.</p>
        <label class="yatoon-setup-check"><input type="checkbox" name="ordering_enabled" value="1" <?php checked(get_option('yatoon_menu_setup_completed',0) ? (int) yatoon_setting('ordering_enabled',0) : 1,1); ?>><span>Accept pickup orders when setup is finished</span></label><p class="description">If this is off, customers can see your menu but cannot order.</p>
        <label class="yatoon-setup-check"><input type="checkbox" name="email_enabled" value="1" <?php checked(yatoon_setting('email_enabled',1),1); ?>><span>Send order emails to your team and customers</span></label>
        <table class="form-table"><tr><th>Preparation time</th><td><input type="number" name="prep_time_minutes" min="5" max="480" value="<?php echo esc_attr(yatoon_setting('prep_time_minutes',20)); ?>"> minutes</td></tr>
        <tr><th>Ordering hours</th><td><div class="yatoon-fields yatoon-fields-2"><label class="yatoon-field"><span>Open</span><input type="time" name="ordering_start_time" value="<?php echo esc_attr(yatoon_setting('ordering_start_time','')); ?>"></label><label class="yatoon-field"><span>Close</span><input type="time" name="ordering_end_time" value="<?php echo esc_attr(yatoon_setting('ordering_end_time','')); ?>"></label></div><p class="description">Uses your WordPress timezone: <?php echo esc_html(wp_timezone_string()); ?>. Leave both blank if you do not want to limit ordering hours.</p></td></tr></table>
      </section>
      <section class="yatoon-card" data-setup-step="3"><h2>3. Add your dishes</h2><p>Add names, prices and categories now. Photos, descriptions and customer options can be added later under Menu Items.</p>
        <?php $setup_has_items = count(yatoon_get_menu_items(true)) > 0; ?>
        <input type="hidden" name="setup_menu_step" value="1"><input type="hidden" name="setup_dish_batch" value="<?php echo esc_attr($setup_batch); ?>">
        <?php if ($setup_has_items) : ?><p>Your existing menu is kept. Add more dishes below or continue with your current menu.</p><?php endif; ?>
        <?php yatoon_onboarding_render_sample_choice(); ?>
        <label class="yatoon-setup-check"><input type="checkbox" name="setup_skip_menu" value="1"><span>I will add dishes later</span></label>
        <div class="yatoon-setup-dishes" data-has-items="<?php echo $setup_has_items ? '1' : '0'; ?>">
          <div data-setup-dish-list><?php foreach ($setup_draft_rows as $index=>$row) { yatoon_render_setup_dish($index, $row); } ?></div>
          <template id="yatoon-setup-dish-template"><?php yatoon_render_setup_dish('__INDEX__'); ?></template>
          <button type="button" class="button" data-setup-add-dish>Add another dish</button><p class="description">Up to 20 dishes here. Create more anytime in Menu Items.</p>
        </div>
      </section>
      <section class="yatoon-card" data-setup-step="4"><h2>4. Give customers a place to order</h2>
        <label class="yatoon-setup-check"><input type="checkbox" name="create_pages" value="1" checked><span>Create or connect an ordering page and an order-tracking page</span></label>
        <p class="description">Matching pages are reused. New pages are published with the correct content; existing page content is kept.</p>
        <p><label>Ordering page title <input type="text" name="ordering_page_title" class="regular-text" maxlength="120" value="<?php echo esc_attr($page_ready ? get_the_title($menu_id) : 'Order Online'); ?>"></label></p>
        <label class="yatoon-setup-check"><input type="checkbox" name="create_kitchen_page" value="1" <?php checked((bool)get_option('yatoon_menu_kitchen_page_id',0)); ?>><span>Also create a front-end kitchen display page for a staff tablet</span></label><p class="description">Optional. Staff can always use Kitchen Display inside WordPress admin. Some themes add every new page to the site menu.</p>
        <label class="yatoon-setup-check"><input type="checkbox" name="create_reservations_page" value="1" <?php checked((bool)get_option('yatoon_menu_reservations_page_id',0)); ?>><span>Also create a table-reservation page</span></label>
        <?php if ($page_ready) : ?><p><a href="<?php echo esc_url(get_permalink($menu_id)); ?>" target="_blank" rel="noopener noreferrer">Preview your existing ordering page</a></p><?php endif; ?>
      </section>
      <section class="yatoon-card" data-setup-step="5"><h2>5. Review &amp; finish</h2><ul id="yatoon-setup-review"></ul><p>After saving, review your dishes and place a test order to check that it reaches Orders and your kitchen.</p>
        <ul><?php yatoon_setup_status_item($page_ready,'Ordering page', $page_ready ? 'A matching published page is connected.' : 'The selected pages will be created when you finish.'); yatoon_setup_status_item(count(yatoon_get_menu_items(true))>0,'Menu items', '<a href="'.esc_url(admin_url('admin.php?page=yatoon-menu-items')).'">Manage your menu</a>'); ?></ul>
        <?php if (yatoon_setup_wizard_is_pro()) : ?><p>Online payments are optional. Connect your provider under <a href="<?php echo esc_url(admin_url('admin.php?page=yatoon-menu#yatoon-settings-payments')); ?>">Settings → Payments</a>, match the store currency to your merchant account, and complete a sandbox test before taking live payments.</p><?php endif; ?>
      </section>
      <div class="yatoon-setup-actions"><button type="button" class="button" data-setup-back hidden>Back</button><button type="button" class="button button-primary" data-setup-next hidden>Continue</button><button type="submit" name="yatoon_setup_save" value="1" class="button button-primary button-large">Save &amp; create my pages</button><a href="<?php echo esc_url(admin_url('admin.php?page=yatoon-menu')); ?>">Full settings</a></div>
      </form>
      <?php endif; ?>
    </div>
    <?php
}
