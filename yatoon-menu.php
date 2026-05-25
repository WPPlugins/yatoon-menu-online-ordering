<?php
/**
 * Plugin Name: Yatoon Restaurant Menu & Online Ordering with AI Assistant
 * Plugin URI:  https://yatoon.com/menuorderingdemo/
 * Description: AI-ready commission-free restaurant menu and online ordering for WordPress. Upgrade to Pro for Stripe, Apple Pay, Google Pay, PayPal, and SMS.
 * Version:     3.0.6
 * Author:      Yatoon
 * Author URI:  https://yatoon.com
 * License:     GPL v2 or later
 * Text Domain: yatoon-menu-online-ordering
 * Requires at least: 5.8
 * Requires PHP: 7.4
 */
defined('ABSPATH') || exit;

// Prevent conflict if Pro version is also active
if (defined('YATOON_MENU_PATH') || function_exists('yatoon_menu_create_tables')) {
    add_action('admin_notices', function () {
        echo '<div class="notice notice-error"><p><strong>Yatoon Restaurant Menu:</strong> Another Yatoon Restaurant Menu plugin version is already active. Please deactivate it before activating this one.</p></div>';
    });
    add_action('admin_init', function () {
        if (function_exists('deactivate_plugins')) {
            deactivate_plugins(plugin_basename(__FILE__));
        }
    });
    return;
}

define('YATOON_MENU_VERSION', '3.0.6');
define('YATOON_MENU_PATH',    plugin_dir_path(__FILE__));
define('YATOON_MENU_URL',     plugin_dir_url(__FILE__));
define('YATOON_MENU_UPGRADE_URL', 'https://checkout.freemius.com/plugin/26363/plan/43705/');
define('YATOON_MENU_EDITION', 'free');

// ── Freemius Integration ──────────────────────────────────────────
if (!function_exists('yatoon_menu_fs')) {
    function yatoon_menu_fs() {
        global $yatoon_menu_fs;
        if (!isset($yatoon_menu_fs)) {
            $sdk = YATOON_MENU_PATH . 'vendor/freemius/start.php';
            if (file_exists($sdk)) {
                require_once $sdk;
                if (function_exists('fs_dynamic_init')) {
                    $yatoon_menu_fs = fs_dynamic_init([
                        'id'               => '26363',
                        'slug'             => 'yatoon-menu-online-ordering',
                        'type'             => 'plugin',
                        'public_key'       => 'pk_9a9f64ad6dc21e41438984a0b0101',
                        'is_premium'       => false,
                        'premium_suffix'   => 'Pro',
                        'has_addons'       => false,
                        'has_paid_plans'   => true,
                        'menu'             => [
                            'slug'    => 'yatoon-menu',
                            'support' => false,
                        ],
                        'is_live'          => true,
                        'is_org_compliant' => true,
                    ]);
                }
            }
        }
        return $yatoon_menu_fs ?? null;
    }
    add_action('plugins_loaded', function () {
        yatoon_menu_fs();
        do_action('yatoon_menu_fs_loaded');
    });
}

function yatoon_menu_upgrade_url() {
    if (function_exists('yatoon_menu_fs')) {
        $fs = yatoon_menu_fs();
        if (is_object($fs) && method_exists($fs, 'pricing_url')) {
            return $fs->pricing_url();
        }
    }
    return YATOON_MENU_UPGRADE_URL;
}

function yatoon_menu_is_pro() {
    return false;
}

function yatoon_menu_pro_feature_enabled($setting_key, $default = 0) {
    return false;
}

function yatoon_menu_require_premium_feature($feature_name = 'This feature') {
    wp_send_json_error(sprintf('%s requires Yatoon Pro.', $feature_name));
}

// "Upgrade to Pro" link in plugins list
add_filter('plugin_action_links_' . plugin_basename(__FILE__), 'yatoon_menu_plugin_action_links');
function yatoon_menu_plugin_action_links($links) {
    $upgrade = sprintf(
        '<a href="%s" style="font-weight:700;color:#0a7d33;" target="_blank" rel="noopener noreferrer">%s</a>',
        esc_url(yatoon_menu_upgrade_url()),
        esc_html__('Upgrade to Pro', 'yatoon-menu-online-ordering')
    );
    array_unshift($links, $upgrade);
    return $links;
}

// ── Load all free modules ─────────────────────────────────────────
require_once YATOON_MENU_PATH . 'includes/db.php';
require_once YATOON_MENU_PATH . 'includes/security.php';
require_once YATOON_MENU_PATH . 'includes/setup-wizard.php';
require_once YATOON_MENU_PATH . 'includes/admin.php';
require_once YATOON_MENU_PATH . 'includes/ai.php';
require_once YATOON_MENU_PATH . 'includes/shortcode.php';
require_once YATOON_MENU_PATH . 'includes/ajax.php';
require_once YATOON_MENU_PATH . 'includes/notifications.php';
require_once YATOON_MENU_PATH . 'includes/cooking-prefs.php';
require_once YATOON_MENU_PATH . 'includes/push-notify.php';

// ── Activation ────────────────────────────────────────────────────
register_activation_hook(__FILE__, 'yatoon_menu_activate');
function yatoon_menu_activate() {
    yatoon_menu_create_tables();
    yatoon_menu_seed_defaults();
}
