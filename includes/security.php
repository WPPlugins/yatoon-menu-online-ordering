<?php
defined('ABSPATH') || exit;

function yatoon_security_protected_settings() {
    return [
        'stripe_enabled',
        'stripe_test_mode',
        'stripe_pub_key',
        'stripe_secret_key',
        'stripe_test_pub',
        'stripe_test_secret',
        'stripe_webhook_secret',
        'square_enabled',
        'square_test_mode',
        'square_application_id',
        'square_location_id',
        'square_access_token',
        'square_sandbox_application_id',
        'square_sandbox_location_id',
        'square_sandbox_access_token',
        'square_webhook_signature_key',
        'square_country_code',
        'paypal_enabled',
        'paypal_test_mode',
        'paypal_client_id',
        'paypal_client_secret',
        'paypal_sandbox_client_id',
        'paypal_sandbox_secret',
        'paypal_webhook_id',
        'paypal_sandbox_webhook_id',
        'alipay_enabled',
        'wechat_enabled',
        'sms_enabled',
        'twilio_sid',
        'twilio_token',
        'twilio_from',
        'loyalty_enabled',
        'loyalty_points_per_dollar',
        'loyalty_reward_threshold',
        'birthday_coupon_code',
        'followup_email_enabled',
        'followup_email_delay_days',
        'followup_coupon_code',
        'followup_email_subject',
        'followup_email_body',
        'abandoned_cart_enabled',
        'allow_delivery',
        'allow_dinein',
        'delivery_fee',
        'delivery_zones',
        'cloud_print_webhook',
        'cloud_print_token',
        'locations',
    ];
}

function yatoon_security_is_protected_setting($key) {
    return in_array((string) $key, yatoon_security_protected_settings(), true);
}

function yatoon_security_default_for_locked_setting($key, $default = '') {
    $bools = [
        'stripe_enabled',
        'stripe_test_mode',
        'square_enabled',
        'square_test_mode',
        'paypal_enabled',
        'paypal_test_mode',
        'alipay_enabled',
        'wechat_enabled',
        'sms_enabled',
        'loyalty_enabled',
        'followup_email_enabled',
        'abandoned_cart_enabled',
        'allow_delivery',
        'allow_dinein',
    ];

    if (in_array((string) $key, $bools, true)) {
        return 0;
    }

    return is_numeric($default) ? 0 : '';
}

function yatoon_security_can_use_pro_features() {
    return function_exists('yatoon_menu_is_pro') && yatoon_menu_is_pro();
}

function yatoon_security_feature_allowed($feature) {
    return yatoon_security_can_use_pro_features();
}

function yatoon_security_require_feature($feature, $label = '') {
    if (yatoon_security_feature_allowed($feature)) {
        return true;
    }

    $label = $label ?: 'This Pro feature';
    wp_send_json_error($label . ' requires the paid edition.');
}

function yatoon_security_mask_secret($value) {
    $value = (string) $value;
    if ($value === '') {
        return '';
    }
    if (strlen($value) <= 8) {
        return str_repeat('*', strlen($value));
    }
    return substr($value, 0, 4) . str_repeat('*', max(4, strlen($value) - 8)) . substr($value, -4);
}

/**
 * Neutralize CSV/Excel/Sheets formula injection in customer-supplied text.
 * If a field starts with =, +, -, @, tab, or CR, prefix it with a leading
 * apostrophe so spreadsheet apps render it as text instead of evaluating it
 * as a formula (e.g. a delivery address or order note like
 * "=cmd|'/c calc'!A1" or "=HYPERLINK(...)" used against the admin who opens
 * the exported CSV in Excel/Sheets).
 */
function yatoon_csv_safe($value) {
    $value = (string) $value;
    if ($value === '') {
        return $value;
    }
    if (preg_match('/^[=+\-@\t\r]/', $value)) {
        return "'" . $value;
    }
    return $value;
}

function yatoon_security_rate_limit($scope, $limit, $ttl) {
    $scope = sanitize_key((string) $scope);
    $ip    = function_exists('yatoon_get_request_ip') ? yatoon_get_request_ip() : '';
    $key   = 'yatoon_sec_' . md5($scope . '|' . $ip);
    $hits  = (int) get_transient($key);

    if ($hits >= (int) $limit) {
        return false;
    }

    set_transient($key, $hits + 1, max(1, (int) $ttl));
    return true;
}

function yatoon_security_admin_notice() {
    if (defined('YATOON_MENU_EDITION') && YATOON_MENU_EDITION === 'free') {
        return;
    }

    if (!current_user_can('manage_options') || !function_exists('yatoon_menu_is_pro') || yatoon_menu_is_pro()) {
        return;
    }

    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    if (!$screen || strpos((string) $screen->id, 'yatoon-menu') === false) {
        return;
    }

    echo '<div class="notice notice-warning"><p><strong>Yatoon:</strong> Paid-edition capabilities are locked in this free version. Basic pickup ordering and customer accounts remain available.</p></div>';
}
add_action('admin_notices', 'yatoon_security_admin_notice');
