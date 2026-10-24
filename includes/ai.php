<?php
defined('ABSPATH') || exit;

add_action('wp_ajax_yatoon_menu_ai_recommendations', 'yatoon_menu_ai_recommendations');
add_action('wp_ajax_nopriv_yatoon_menu_ai_recommendations', 'yatoon_menu_ai_recommendations');
add_action('admin_post_yatoon_menu_save_ai_settings', 'yatoon_menu_save_ai_settings');

add_action('wp_ajax_yatoon_menu_ai_status', 'yatoon_menu_ai_status');
add_action('wp_ajax_nopriv_yatoon_menu_ai_status', 'yatoon_menu_ai_status');
function yatoon_menu_ai_status() {
    check_ajax_referer('yatoon_order_nonce', 'nonce');
    if (!yatoon_security_rate_limit('ai_status', 60, MINUTE_IN_SECONDS)) {
        wp_send_json_error(array('message' => __('Please try again later.', 'yatoon-menu-online-ordering')), 429);
    }
    $enabled = get_option('yatoon_menu_ai_helper_enabled', '1') === '1';
    wp_send_json_success(array('available' => $enabled && yatoon_menu_ai_text_available(), 'status' => $enabled ? yatoon_menu_ai_status_message() : ''));
}

function yatoon_menu_ai_text_available() {
    static $available = null; // Resolved once per request; the menu, script config and status message all ask.
    if (null !== $available) {
        return $available;
    }
    $available = yatoon_menu_ai_text_probe();
    return $available;
}

function yatoon_menu_ai_prompt_builder($prompt, $system_instruction = '', $models = null) {
    if (!function_exists('wp_ai_client_prompt')) {
        return new WP_Error('yatoon_menu_ai_unavailable', __('AI requires WordPress 7.0 or newer.', 'yatoon-menu-online-ordering'));
    }
    $client = 'wp_ai_client_prompt';
    $builder = $client($prompt);
    if (is_wp_error($builder) || !is_object($builder)) { return new WP_Error('yatoon_menu_ai_unavailable', __('AI is not available.', 'yatoon-menu-online-ordering')); }
    // WordPress proxies these documented methods through __call().
    if (!is_callable(array($builder, 'using_model_preference')) || !is_callable(array($builder, 'using_max_tokens'))) {
        return new WP_Error('yatoon_menu_ai_unsupported', __('Update the WordPress AI Client to configure this assistant.', 'yatoon-menu-online-ordering'));
    }
    $builder = $builder->using_model_preference(...($models ?? yatoon_menu_ai_model_preferences()));
    $builder = $builder->using_max_tokens(700);
    if ($system_instruction !== '' && is_callable(array($builder, 'using_system_instruction'))) {
        $builder = $builder->using_system_instruction($system_instruction);
    }
    // Temperature is deliberately left to the provider: some reasoning models do not support it.
    return $builder;
}

function yatoon_menu_ai_text_probe() {
    try {
        $builder = yatoon_menu_ai_prompt_builder(__( 'Suggest a dish from the supplied restaurant menu.', 'yatoon-menu-online-ordering' ));
        if (is_wp_error($builder) || !is_callable(array($builder, 'is_supported_for_text_generation'))) { return false; }
        $supported = $builder->is_supported_for_text_generation();
        return !is_wp_error($supported) && $supported === true;
    } catch (Throwable $e) {
        return false;
    }
}

function yatoon_menu_ai_status_message() {
    if (!function_exists('wp_ai_client_prompt')) {
        return __('AI requires WordPress 7.0 or newer. Ordering keeps working normally without AI.', 'yatoon-menu-online-ordering');
    }
    if (!yatoon_menu_ai_text_available()) {
        return __('AI is not available yet. Connect an AI provider in WordPress Settings > Connectors.', 'yatoon-menu-online-ordering');
    }
    return __('AI is ready.', 'yatoon-menu-online-ordering');
}

function yatoon_menu_ai_trim_text($text) {
    $text = wp_strip_all_tags((string) $text);
    $text = str_replace(['**', '__', '*', '###', '##', '#'], '', $text);
    $text = trim(preg_replace("/[ \t]+\n/", "\n", $text));
    return mb_substr($text, 0, 2000);
}

function yatoon_menu_ai_model_choices() {
    return [
        'google'    => [
            'label'   => __('Google Gemini', 'yatoon-menu-online-ordering'),
            'default' => 'gemini-3.8-flash',
            'models'  => [
                'gemini-3.8-flash'      => 'Gemini 3.8 Flash (recommended)',
                'gemini-4-argon'        => __( 'Gemini 4 Argon (flagship)', 'yatoon-menu-online-ordering' ),
                'gemini-3.6-flash'      => __( 'Gemini 3.6 Flash', 'yatoon-menu-online-ordering' ),
                'gemini-3.5-flash-lite' => __( 'Gemini 3.5 Flash-Lite (low cost)', 'yatoon-menu-online-ordering' ),
            ],
        ],
        'openai'    => [
            'label'   => __('OpenAI GPT', 'yatoon-menu-online-ordering'),
            'default' => 'gpt-6-luna',
            'models'  => [
                'gpt-6-luna'   => 'GPT-6 Luna (recommended, low cost)',
                'gpt-6.1-sol'  => 'GPT-6.1 Sol (balanced)',
                'gpt-6-astra'  => 'GPT-6 Astra (flagship)',
            ],
        ],
        'anthropic' => [
            'label'   => __('Anthropic Claude', 'yatoon-menu-online-ordering'),
            'default' => 'claude-haiku-4-5-20251001',
            'models'  => [
                'claude-haiku-4-5-20251001' => __( 'Claude Haiku 4.5 (recommended)', 'yatoon-menu-online-ordering' ),
                'claude-sonnet-5-5'           => __( 'Claude Sonnet 5.5 (balanced)', 'yatoon-menu-online-ordering' ),
                'claude-opus-5'             => __( 'Claude Opus 5 (flagship)', 'yatoon-menu-online-ordering' ),
            ],
        ],
    ];
}

function yatoon_menu_ai_provider_order() {
    $choices = yatoon_menu_ai_model_choices();
    $allowed = array_keys($choices);
    $providers = get_option('yatoon_menu_ai_provider_order', ['google', 'openai', 'anthropic']);
    if (is_string($providers)) {
        $decoded = json_decode($providers, true);
        $providers = is_array($decoded) ? $decoded : explode(',', $providers);
    }
    $providers = array_values(array_unique(array_intersect(array_map('sanitize_key', (array) $providers), $allowed)));
    foreach ($allowed as $provider) {
        if (!in_array($provider, $providers, true)) {
            $providers[] = $provider;
        }
    }
    return $providers;
}

function yatoon_menu_ai_model_preferences() {
    $choices = yatoon_menu_ai_model_choices();
    $preferences = [];
    foreach (yatoon_menu_ai_provider_order() as $provider) {
        $model = sanitize_text_field(get_option('yatoon_menu_ai_model_' . $provider, $choices[$provider]['default']));
        if (!isset($choices[$provider]['models'][$model])) {
            $model = $choices[$provider]['default'];
        }
        if ($model !== '') {
            $preferences[] = $model;
        }
    }
    return $preferences;
}

function yatoon_menu_ai_generate_text($prompt, $system_instruction = '') {
    if (!yatoon_menu_ai_text_available()) {
        return new WP_Error('yatoon_menu_ai_unavailable', yatoon_menu_ai_status_message());
    }
    // Try only the configured models, in the saved order. A failed provider must not block the next one.
    foreach (yatoon_menu_ai_model_preferences() as $model) {
        try {
            $builder = yatoon_menu_ai_prompt_builder($prompt, $system_instruction, array($model));
            if (is_wp_error($builder)) { continue; }
            $supported = $builder->is_supported_for_text_generation();
            if (is_wp_error($supported) || $supported !== true) { continue; }
            $result = $builder->generate_text();
            if (!is_wp_error($result) && is_string($result) && trim($result) !== '') { return $result; }
        } catch (Throwable $e) {
            continue;
        }
    }
    return new WP_Error('yatoon_menu_ai_error', __('AI could not generate a response right now. Please try again later.', 'yatoon-menu-online-ordering'));
}

function yatoon_menu_ai_items_for_prompt() {
    $items = function_exists('yatoon_get_menu_items') ? yatoon_get_menu_items(false) : [];
    $available = [];
    foreach ((array) $items as $item) {
        if (isset($item->stock_qty) && (int) $item->stock_qty === 0) {
            continue;
        }
        if (function_exists('yatoon_item_is_available_now') && !yatoon_item_is_available_now($item)) {
            continue;
        }
        $available[] = [
            'id'          => (int) $item->id,
            'name'        => sanitize_text_field($item->name),
            'category'    => sanitize_text_field($item->category),
            'description' => wp_strip_all_tags((string) $item->description),
            'price'       => (float) $item->price,
            'confirmed_allergens' => array_keys(yatoon_menu_dish_allergens($item->id)),
            'allergen_information' => yatoon_menu_dish_allergens($item->id) ? 'confirmed_contains_list_not_a_safety_guarantee' : 'not_supplied_not_allergen_free',
            'tags'        => array_values(array_map('sanitize_text_field', (array) $item->tags)),
        ];
        if (count($available) >= 80) {
            break;
        }
    }
    return $available;
}

function yatoon_menu_ai_match_items_from_text($text, $items) {
    $matches = [];
    $haystack = mb_strtolower(wp_strip_all_tags((string) $text));
    foreach ((array) $items as $item) {
        $name = isset($item['name']) ? (string) $item['name'] : '';
        if ($name === '' || mb_strpos($haystack, mb_strtolower($name)) === false) {
            continue;
        }
        $matches[] = [
            'id'       => (int) $item['id'],
            'name'     => sanitize_text_field($item['name']),
            'price'    => (float) $item['price'],
            'category' => sanitize_text_field($item['category']),
        ];
        if (count($matches) >= 4) {
            break;
        }
    }
    return $matches;
}

function yatoon_menu_ai_recommendations() {
    check_ajax_referer('yatoon_order_nonce', 'nonce');
    if (get_option('yatoon_menu_ai_helper_enabled', '1') !== '1') {
        wp_send_json_error(['message' => __('AI food assistant is disabled.', 'yatoon-menu-online-ordering')]);
    }
    if (!yatoon_security_rate_limit('ai_food', 8, 10 * MINUTE_IN_SECONDS)) {
        wp_send_json_error(['message' => __('Too many AI requests. Please wait a moment and try again.', 'yatoon-menu-online-ordering')]);
    }
    $need = isset($_POST['need']) ? sanitize_textarea_field(wp_unslash($_POST['need'])) : '';
    if (strlen($need) < 3) {
        wp_send_json_error(['message' => __('Tell us what you feel like eating first.', 'yatoon-menu-online-ordering')]);
    }
    $items = yatoon_menu_ai_items_for_prompt();
    if (!$items) {
        wp_send_json_error(['message' => __('No menu items are available for AI recommendations yet.', 'yatoon-menu-online-ordering')]);
    }

    $restaurant = sanitize_text_field(yatoon_setting('restaurant_name', get_bloginfo('name')));
    $prompt = "A customer is choosing food from {$restaurant}.\n\n";
    $prompt .= "Customer request:\n{$need}\n\n";
    $prompt .= __( 'Available menu items:
', 'yatoon-menu-online-ordering' ) . wp_json_encode($items) . "\n\n";
    $prompt .= __( 'Recommend up to 4 matching menu items. Use exact item names from the available menu so the ordering page can make them clickable. Use the customer\'s language when possible. Be concise, friendly, and practical. Format as clean plain text with numbered recommendations. Do not use Markdown, asterisks, headings, or tables. Mention why each item matches, and note spice, portion, budget, vegetarian, or allergy considerations only when supported by menu data. Do not invent ingredients, dietary claims, discounts, prep times, or availability. If the customer mentions allergies, pregnancy, medical needs, or severe dietary restrictions, add a short note to contact the restaurant before ordering.', 'yatoon-menu-online-ordering' );

    $text = yatoon_menu_ai_generate_text($prompt, __( 'You are a careful restaurant menu assistant. Recommend only from the provided menu items and avoid unsupported dietary or allergy claims.', 'yatoon-menu-online-ordering' ));
    if (is_wp_error($text)) {
        wp_send_json_error(['message' => $text->get_error_message(), 'status' => yatoon_menu_ai_status_message()]);
    }

    $clean = yatoon_menu_ai_trim_text($text);
    wp_send_json_success([
        'answer'          => wp_kses_post(wpautop($clean)),
        'recommendations' => yatoon_menu_ai_match_items_from_text($clean, $items),
    ]);
}

function yatoon_menu_save_ai_settings() {
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('Permission denied.', 'yatoon-menu-online-ordering'));
    }
    check_admin_referer('yatoon_menu_save_ai_settings');
    update_option('yatoon_menu_ai_helper_enabled', isset($_POST['yatoon_menu_ai_helper_enabled']) ? '1' : '0');
    $frontend_title = isset($_POST['yatoon_menu_ai_frontend_title']) ? sanitize_text_field(wp_unslash($_POST['yatoon_menu_ai_frontend_title'])) : '';
    update_option('yatoon_menu_ai_frontend_title', $frontend_title !== '' ? $frontend_title : __('AI Food Assistant', 'yatoon-menu-online-ordering'));
    $privacy_note = isset($_POST['yatoon_menu_ai_privacy_note']) ? sanitize_text_field(wp_unslash($_POST['yatoon_menu_ai_privacy_note'])) : '';
    update_option('yatoon_menu_ai_privacy_note', $privacy_note !== '' ? $privacy_note : __('Privacy note: Please avoid sensitive, medical, or payment details.', 'yatoon-menu-online-ordering'));
    $frontend_font_size = isset($_POST['yatoon_menu_ai_frontend_font_size']) ? absint(wp_unslash($_POST['yatoon_menu_ai_frontend_font_size'])) : 14;
    update_option('yatoon_menu_ai_frontend_font_size', (string) min(24, max(11, $frontend_font_size)));
    $frontend_text_color = isset($_POST['yatoon_menu_ai_frontend_text_color']) ? sanitize_hex_color(wp_unslash($_POST['yatoon_menu_ai_frontend_text_color'])) : '#111827';
    update_option('yatoon_menu_ai_frontend_text_color', $frontend_text_color ?: '#111827');
    $frontend_bg_color = isset($_POST['yatoon_menu_ai_frontend_bg_color']) ? sanitize_hex_color(wp_unslash($_POST['yatoon_menu_ai_frontend_bg_color'])) : '#f8fafc';
    update_option('yatoon_menu_ai_frontend_bg_color', $frontend_bg_color ?: '#f8fafc');
    $display_mode = isset($_POST['yatoon_menu_ai_display_mode']) ? sanitize_key(wp_unslash($_POST['yatoon_menu_ai_display_mode'])) : 'collapsed';
    update_option('yatoon_menu_ai_display_mode', in_array($display_mode, ['expanded', 'collapsed'], true) ? $display_mode : 'collapsed');

    $choices = yatoon_menu_ai_model_choices();
    $allowed_providers = array_keys($choices);
    $provider_order = [];
    if (isset($_POST['yatoon_menu_ai_provider_order']) && is_array($_POST['yatoon_menu_ai_provider_order'])) {
        foreach (wp_unslash($_POST['yatoon_menu_ai_provider_order']) as $provider) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each $provider is sanitize_key()'d on the next line before any use.
            $provider = sanitize_key($provider);
            if (in_array($provider, $allowed_providers, true) && !in_array($provider, $provider_order, true)) {
                $provider_order[] = $provider;
            }
        }
    }
    foreach ($allowed_providers as $provider) {
        if (!in_array($provider, $provider_order, true)) {
            $provider_order[] = $provider;
        }
    }
    update_option('yatoon_menu_ai_provider_order', $provider_order);

    foreach ($choices as $provider => $config) {
        $model_key = 'yatoon_menu_ai_model_' . $provider;
        $model = isset($_POST[$model_key]) ? sanitize_text_field(wp_unslash($_POST[$model_key])) : $config['default'];
        if (!isset($config['models'][$model])) {
            $model = $config['default'];
        }
        update_option($model_key, $model);
    }

    wp_safe_redirect(admin_url('admin.php?page=yatoon-menu-ai&saved=1'));
    exit;
}

function yatoon_menu_ai_admin_page() {
    $ai_available = yatoon_menu_ai_text_available();
    $ai_status = yatoon_menu_ai_status_message();
    $connector_url = admin_url('options-connectors.php');
    $model_choices = yatoon_menu_ai_model_choices();
    $provider_order = yatoon_menu_ai_provider_order();
    ?>
    <div class="wrap yatoon-ai-admin-page">
      <?php if (isset($_GET['saved'])) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display flag after a redirect; no form data is processed here (saving itself is nonce-verified in yatoon_menu_save_ai_settings()). ?><div class="notice notice-success is-dismissible"><p><?php esc_html_e('AI settings saved.', 'yatoon-menu-online-ordering'); ?></p></div><?php endif; ?>
      <div style="margin:18px 0 20px;padding:22px;border-radius:8px;background:linear-gradient(135deg,#eef2ff 0%,#fdf2f8 100%);border:1px solid #dbe4ef;">
        <h1><?php esc_html_e('Yatoon AI Food Assistant', 'yatoon-menu-online-ordering'); ?></h1>
        <p style="max-width:760px;font-size:15px;"><?php esc_html_e('Help customers choose dishes from your real menu by taste, budget, group size, spice preference, dietary notes, or cravings.', 'yatoon-menu-online-ordering'); ?></p>
        <span style="display:inline-flex;align-items:center;gap:8px;padding:7px 10px;border-radius:999px;font-weight:700;background:<?php echo $ai_available ? '#ecfdf5' : '#fffbeb'; ?>;color:<?php echo $ai_available ? '#166534' : '#92400e'; ?>;"><span style="width:8px;height:8px;border-radius:999px;background:<?php echo $ai_available ? '#22c55e' : '#f59e0b'; ?>;"></span><?php echo esc_html($ai_status); ?></span>
      </div>
      <div class="yatoon-ai-grid" style="display:grid;grid-template-columns:minmax(0,1fr) minmax(280px,.9fr);gap:16px;">
        <div style="background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:18px;">
          <h2><?php esc_html_e('AI Feature Switches', 'yatoon-menu-online-ordering'); ?></h2>
          <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <?php wp_nonce_field('yatoon_menu_save_ai_settings'); ?>
            <input type="hidden" name="action" value="yatoon_menu_save_ai_settings">
            <table class="form-table" role="presentation">
              <tr><th scope="row"><?php esc_html_e('Customer Food Helper', 'yatoon-menu-online-ordering'); ?></th><td><label><input type="checkbox" name="yatoon_menu_ai_helper_enabled" value="1" <?php checked(get_option('yatoon_menu_ai_helper_enabled', '1'), '1'); ?>> <?php esc_html_e('Show the AI Food Assistant on the menu page.', 'yatoon-menu-online-ordering'); ?></label><p class="description"><?php esc_html_e('Customers describe what they want; AI suggests clickable items from your real menu.', 'yatoon-menu-online-ordering'); ?></p></td></tr>
              <tr><th scope="row"><?php esc_html_e('Frontend Assistant Text', 'yatoon-menu-online-ordering'); ?></th><td><input type="text" class="regular-text" name="yatoon_menu_ai_frontend_title" value="<?php echo esc_attr(get_option('yatoon_menu_ai_frontend_title', __('AI Food Assistant', 'yatoon-menu-online-ordering'))); ?>" placeholder="<?php esc_attr_e('AI Food Assistant', 'yatoon-menu-online-ordering'); ?>"><p class="description"><?php esc_html_e('This text appears on the collapsed AI button and the expanded assistant title.', 'yatoon-menu-online-ordering'); ?></p></td></tr>
              <tr><th scope="row"><?php esc_html_e('Privacy Note Text', 'yatoon-menu-online-ordering'); ?></th><td><input type="text" class="regular-text" name="yatoon_menu_ai_privacy_note" value="<?php echo esc_attr(get_option('yatoon_menu_ai_privacy_note', __('Privacy note: Please avoid sensitive, medical, or payment details.', 'yatoon-menu-online-ordering'))); ?>" placeholder="<?php esc_attr_e('Privacy note: Please avoid sensitive, medical, or payment details.', 'yatoon-menu-online-ordering'); ?>"><p class="description"><?php esc_html_e('Small text shown under the AI input box. Keep it short so the customer form stays clean.', 'yatoon-menu-online-ordering'); ?></p></td></tr>
              <tr><th scope="row"><?php esc_html_e('Frontend Assistant Style', 'yatoon-menu-online-ordering'); ?></th><td><label><?php esc_html_e('Text size', 'yatoon-menu-online-ordering'); ?> <input type="number" name="yatoon_menu_ai_frontend_font_size" value="<?php echo esc_attr(get_option('yatoon_menu_ai_frontend_font_size', '14')); ?>" min="11" max="24" step="1" style="width:80px;"> px</label><label style="margin-left:14px;"><?php esc_html_e('Text color', 'yatoon-menu-online-ordering'); ?> <input type="color" name="yatoon_menu_ai_frontend_text_color" value="<?php echo esc_attr(get_option('yatoon_menu_ai_frontend_text_color', '#111827')); ?>"></label><label style="margin-left:14px;"><?php esc_html_e('Background', 'yatoon-menu-online-ordering'); ?> <input type="color" name="yatoon_menu_ai_frontend_bg_color" value="<?php echo esc_attr(get_option('yatoon_menu_ai_frontend_bg_color', '#f8fafc')); ?>"></label><p class="description"><?php esc_html_e('Controls the collapsed AI button style. Text size and color also apply to the expanded assistant title.', 'yatoon-menu-online-ordering'); ?></p></td></tr>
              <tr><th scope="row"><?php esc_html_e('Frontend Display', 'yatoon-menu-online-ordering'); ?></th><td><select name="yatoon_menu_ai_display_mode"><option value="collapsed" <?php selected(get_option('yatoon_menu_ai_display_mode', 'collapsed'), 'collapsed'); ?>><?php esc_html_e('Collapsed button', 'yatoon-menu-online-ordering'); ?></option><option value="expanded" <?php selected(get_option('yatoon_menu_ai_display_mode', 'collapsed'), 'expanded'); ?>><?php esc_html_e('Expanded panel', 'yatoon-menu-online-ordering'); ?></option></select><p class="description"><?php esc_html_e('Choose whether the AI Food Assistant opens visibly or starts as a compact button customers can expand.', 'yatoon-menu-online-ordering'); ?></p></td></tr>
              <tr><th scope="row"><?php esc_html_e('AI Providers & Models', 'yatoon-menu-online-ordering'); ?></th><td><div style="display:grid;gap:10px;max-width:620px;"><?php for ($i = 0; $i < 3; $i++) : $current_provider = $provider_order[$i] ?? array_keys($model_choices)[$i]; ?><div style="display:grid;grid-template-columns:70px minmax(150px,1fr) minmax(170px,1fr);gap:10px;align-items:center;"><strong><?php
                /* translators: %d: priority position number (1, 2, or 3) for the AI provider fallback order. */
                echo esc_html(sprintf(__('Priority %d', 'yatoon-menu-online-ordering'), $i + 1));
                ?></strong><select name="yatoon_menu_ai_provider_order[]"><?php foreach ($model_choices as $provider_key => $config) : ?><option value="<?php echo esc_attr($provider_key); ?>" <?php selected($current_provider, $provider_key); ?>><?php echo esc_html($config['label']); ?></option><?php endforeach; ?></select></div><?php endfor; ?><?php foreach ($model_choices as $provider_key => $config) : ?><p style="margin:0 0 4px;"><label><strong><?php echo esc_html($config['label']); ?></strong> <select name="<?php echo esc_attr('yatoon_menu_ai_model_' . $provider_key); ?>"><?php $saved_model = get_option('yatoon_menu_ai_model_' . $provider_key, $config['default']); foreach ($config['models'] as $model_key => $model_label) : ?><option value="<?php echo esc_attr($model_key); ?>" <?php selected($saved_model, $model_key); ?>><?php echo esc_html($model_label); ?></option><?php endforeach; ?></select></label></p><?php endforeach; ?></div><p class="description"><?php esc_html_e('Choose which connected AI provider Yatoon tries first and select a current model for each provider. Available models depend on the connected provider, account, and region; provider usage charges may apply. WordPress AI Client can fall back to the next provider if the first is unavailable.', 'yatoon-menu-online-ordering'); ?></p></td></tr>
            </table>
            <?php submit_button(__('Save AI Settings', 'yatoon-menu-online-ordering')); ?>
          </form>
        </div>
        <div style="background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:18px;">
          <h2><?php esc_html_e('Setup Checklist', 'yatoon-menu-online-ordering'); ?></h2>
          <p><strong><?php esc_html_e('1. WordPress 7.0 AI Client', 'yatoon-menu-online-ordering'); ?></strong><br><?php esc_html_e('WordPress 6.9 and older remain supported; ordering works normally without AI generation.', 'yatoon-menu-online-ordering'); ?></p>
          <p><strong><?php esc_html_e('2. Connect an AI provider', 'yatoon-menu-online-ordering'); ?></strong><br><?php esc_html_e('Use WordPress Settings > Connectors. Yatoon does not store AI API keys or charge for AI usage.', 'yatoon-menu-online-ordering'); ?></p>
          <p><strong><?php esc_html_e('3. Provider priority', 'yatoon-menu-online-ordering'); ?></strong><br><?php esc_html_e('Choose a connected provider and current model. Gemini is first by default; OpenAI and Claude can be moved higher or used as fallbacks. Model availability and usage charges depend on the provider and account.', 'yatoon-menu-online-ordering'); ?></p>
          <p><a class="button button-primary" href="<?php echo esc_url($connector_url); ?>"><?php esc_html_e('Open Connectors', 'yatoon-menu-online-ordering'); ?></a></p>
        </div>
      </div>
    </div>
    <?php
}
