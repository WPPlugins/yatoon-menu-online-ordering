<?php

/**
 * Plugin Name: Yatoon Restaurant Menu & Online Ordering Pro with AI Assistant Pro
 * Plugin URI:  https://yatoon.com/menuorderingdemo/
 * Description: Premium AI-ready commission-free restaurant ordering with Square, Stripe, Apple Pay, Google Pay, PayPal, Alipay, WeChat Pay, and Twilio SMS.
 * Version:     3.3.0
 * Author:      Yatoon
 * Author URI:  https://yatoon.com
 * License:     GPL v2 or later
 * Text Domain: yatoon-menu-online-ordering
 * Requires at least: 5.8
 * Requires PHP: 7.4
 */
defined( 'ABSPATH' ) || exit;
// Prevent conflict if free version is also active
if ( defined( 'YATOON_MENU_PATH' ) || function_exists( 'yatoon_menu_create_tables' ) ) {
    add_action( 'admin_notices', function () {
        echo '<div class="notice notice-error"><p><strong>Yatoon Restaurant Menu Pro:</strong> Another Yatoon Restaurant Menu plugin version is already active. Please deactivate it before activating Pro.</p></div>';
    } );
    add_action( 'admin_init', function () {
        if ( function_exists( 'deactivate_plugins' ) ) {
            deactivate_plugins( plugin_basename( __FILE__ ) );
        }
    } );
    return;
}
define( 'YATOON_MENU_VERSION', '3.3.0' );
define( 'YATOON_MENU_PATH', plugin_dir_path( __FILE__ ) );
define( 'YATOON_MENU_URL', plugin_dir_url( __FILE__ ) );
define( 'YATOON_MENU_EDITION', 'premium' );
// Freemius integration.
if ( !function_exists( 'yatoon_menu_fs' ) ) {
    function yatoon_menu_fs() {
        global $yatoon_menu_fs;
        if ( !isset( $yatoon_menu_fs ) ) {
            $sdk = YATOON_MENU_PATH . 'vendor/freemius/start.php';
            if ( file_exists( $sdk ) ) {
                require_once $sdk;
                $yatoon_menu_fs = fs_dynamic_init( [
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
                ] );
            }
        }
        return $yatoon_menu_fs;
    }

    yatoon_menu_fs();
    do_action( 'yatoon_menu_fs_loaded' );
}
// Upgrade URL helper.
if ( !function_exists( 'yatoon_menu_upgrade_url' ) ) {
    function yatoon_menu_upgrade_url() {
        if ( function_exists( 'yatoon_menu_fs' ) ) {
            $fs = yatoon_menu_fs();
            if ( is_object( $fs ) && method_exists( $fs, 'pricing_url' ) ) {
                return $fs->pricing_url();
            }
        }
        return 'https://checkout.freemius.com/plugin/26363/plan/43705/';
    }

}
// Pro license check helpers.
function yatoon_menu_is_pro() {
    global $yatoon_menu_fs;
    if ( isset( $yatoon_menu_fs ) && is_object( $yatoon_menu_fs ) ) {
        return $yatoon_menu_fs->can_use_premium_code();
    }
    return false;
}

function yatoon_menu_pro_feature_enabled(  $setting_key, $default = 0  ) {
    return yatoon_menu_is_pro() && (bool) yatoon_setting( $setting_key, $default );
}

function yatoon_menu_require_premium_feature(  $feature_name = 'This feature'  ) {
    if ( yatoon_menu_is_pro() ) {
        return true;
    }
    wp_send_json_error( sprintf( '%s requires an active Pro license.', $feature_name ) );
}

// Load all modules.
require_once YATOON_MENU_PATH . 'includes/db.php';
require_once YATOON_MENU_PATH . 'includes/security.php';
require_once YATOON_MENU_PATH . 'includes/roles.php';
require_once YATOON_MENU_PATH . 'includes/paid-orders.php';
require_once YATOON_MENU_PATH . 'includes/setup-wizard.php';
require_once YATOON_MENU_PATH . 'includes/admin.php';
require_once YATOON_MENU_PATH . 'includes/ai.php';
require_once YATOON_MENU_PATH . 'includes/shortcode.php';
require_once YATOON_MENU_PATH . 'includes/ajax.php';
require_once YATOON_MENU_PATH . 'includes/notifications.php';
require_once YATOON_MENU_PATH . 'includes/stripe.php';
require_once YATOON_MENU_PATH . 'includes/square.php';
require_once YATOON_MENU_PATH . 'includes/alipay.php';
require_once YATOON_MENU_PATH . 'includes/paypal.php';
require_once YATOON_MENU_PATH . 'includes/cooking-prefs.php';
require_once YATOON_MENU_PATH . 'includes/push-notify.php';
// Activation.
register_activation_hook( __FILE__, 'yatoon_menu_activate' );
function yatoon_menu_activate() {
    yatoon_menu_create_tables();
    yatoon_menu_seed_defaults();
    yatoon_menu_enable_free_customer_accounts();
    yatoon_menu_register_roles();
    if ( function_exists( 'yatoon_square_add_apple_pay_rewrite' ) ) {
        yatoon_square_add_apple_pay_rewrite();
        flush_rewrite_rules();
    }
}

function yatoon_menu_enable_free_customer_accounts() {
    if ( get_option( 'yatoon_menu_accounts_free_migrated', '' ) === '3.2.1' ) {
        return;
    }
    $saved = get_option( 'yatoon_menu_customer_accounts_enabled', null );
    if ( $saved === null || $saved === false || (string) $saved === '0' ) {
        update_option( 'yatoon_menu_customer_accounts_enabled', 1 );
    }
    add_option( 'yatoon_menu_require_login_checkout', 0 );
    update_option( 'yatoon_menu_accounts_free_migrated', '3.2.1' );
}

add_action( 'init', 'yatoon_menu_enable_free_customer_accounts', 5 );
