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
        'customer_accounts_enabled',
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
        'paypal_enabled',
        'paypal_test_mode',
        'alipay_enabled',
        'wechat_enabled',
        'sms_enabled',
        'customer_accounts_enabled',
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
    return false;
}

function yatoon_security_feature_allowed($feature) {
    return false;
}

function yatoon_security_require_feature($feature, $label = '') {
    $label = $label ?: 'This Pro feature';
    wp_send_json_error($label . ' requires Yatoon Pro.');
}

function yatoon_security_mask_secret($value) {
    return '';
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
