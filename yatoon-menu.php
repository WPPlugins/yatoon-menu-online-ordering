<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- The plugin stores orders, reservations and jobs in its own tables; they must be read and written live, so object caching would serve stale data.

/**
 * Plugin Name: Yatoon Restaurant Menu & Online Ordering
 * Plugin URI:  https://yatoon.com/menuorderingdemo/
 * Description: Commission-free restaurant ordering: photo menus, pickup and delivery, card payments with Stripe, kitchen display, reservations and AI menu import.
 * Version:     4.2.0
 * Author:      Yatoon
 * Author URI:  https://yatoon.com
 * License:     GPL v2 or later
 * Text Domain: yatoon-menu-online-ordering
 * Domain Path: /languages
 * Requires at least: 5.8
 * Requires PHP: 7.4
 */
defined( 'ABSPATH' ) || exit;
// Prevent conflict if free version is also active
if ( defined( 'YATOON_MENU_PATH' ) || function_exists( 'yatoon_menu_create_tables' ) ) {
    add_action( 'admin_notices', function () {
        echo '<div class="notice notice-error"><p><strong>Yatoon Restaurant Menu:</strong> Another Yatoon Restaurant Menu edition is already active. Please deactivate it before activating this one.</p></div>';
    } );
    add_action( 'admin_init', function () {
        if ( function_exists( 'deactivate_plugins' ) ) {
            deactivate_plugins( plugin_basename( __FILE__ ) );
        }
    } );
    return;
}
define( 'YATOON_MENU_VERSION', '4.2.0' );
define( 'YATOON_MENU_PATH', plugin_dir_path( __FILE__ ) );
define( 'YATOON_MENU_URL', plugin_dir_url( __FILE__ ) );
define( 'YATOON_MENU_EDITION', 'free' );

/** Serve the minified copy of a plugin stylesheet when one ships next to it (SCRIPT_DEBUG serves the source). */
function yatoon_menu_minified_asset_url($src) {
    if (defined('SCRIPT_DEBUG') && SCRIPT_DEBUG) {
        return $src;
    }
    $relative = substr($src, strlen(YATOON_MENU_URL));
    $path     = (string) strtok($relative, '?');
    if (!preg_match('#^assets/css/[a-z0-9_-]+\.css$#D', $path)) {
        return $src;
    }
    $min = substr($path, 0, -4) . '.min.css';
    return file_exists(YATOON_MENU_PATH . $min) ? YATOON_MENU_URL . $min . substr($relative, strlen($path)) : $src;
}

// Preserve the public release number while invalidating assets from earlier builds.
function yatoon_menu_performance_asset_url($src) {
    if (is_string($src) && strpos($src, YATOON_MENU_URL . 'assets/') === 0) {
        $src = yatoon_menu_minified_asset_url($src);
        return add_query_arg('yatoon_build', str_replace( '.', '', YATOON_MENU_VERSION ) . '-' . YATOON_MENU_EDITION, $src);
    }
    return $src;
}
add_filter('script_loader_src', 'yatoon_menu_performance_asset_url', 9);
add_filter('style_loader_src', 'yatoon_menu_performance_asset_url', 9);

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
                        'slug'       => 'yatoon-menu',
                        'first-path' => 'admin.php?page=yatoon-menu-setup',
                        'support'    => false,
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
// Data cleanup on plugin deletion, registered through the Freemius after_uninstall hook.
// Self-contained on purpose: during uninstall the rest of the plugin is not loaded.
if ( !function_exists( 'yatoon_menu_uninstall_cleanup' ) ) {
    function yatoon_menu_uninstall_site() {
        global $wpdb;
        if ( !get_option( 'yatoon_menu_delete_data_on_uninstall', 0 ) ) {
            return;
        }
        foreach ( array(
            'yatoon_menu_items',
            'yatoon_orders',
            'yatoon_reservations',
            'yatoon_notification_jobs',
            'yatoon_tasks',
            'yatoon_import_records',
            'yatoon_loyalty_ledger',
            'yatoon_loyalty_rewards',
            'yatoon_funnel',
            'yatoon_pos_links',
            'yatoon_pos_exports',
            'yatoon_payment_attempts',
            'yatoon_menu_marketing_prefs',
            'yatoon_menu_campaigns',
            'yatoon_menu_campaign_log',
            'yatoon_gift_cards',
            'yatoon_gift_card_ledger'
        ) as $suffix ) {
            $table = $wpdb->prefix . $suffix;
            $wpdb->query( 'DROP TABLE IF EXISTS `' . esc_sql( $table ) . '`' );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.NotPrepared -- Fixed plugin tables derived from $wpdb->prefix.
        }
        $patterns = array(
            'yatoon\_menu\_%',
            'yatoon\_translation\_%',
            'yatoon\_ui\_%',
            'yatoon\_category\_translations\_%',
            'yatoon\_ops\_%',
            'yatoon\_pos\_%',
            'yatoon\_square\_pos\_%',
            'yatoon\_loyalty\_%',
            'yatoon\_funnel\_%',
            'yatoon\_platform\_%',
            'yatoon\_worker\_%',
            'yatoon\_print\_receipt\_%',
            'yatoon\_unsubscribe\_%',
            'yatoon\_order\_reward\_%',
            'yatoon\_lock\_%',
            'yatoon\_cooking\_prefs%',
            'yatoon\_customer\_language\_order',
            'yatoon\_kitchen\_language%',
            'yatoon\_reservation\_schema',
            '\_transient\_yatoon\_%',
            '\_transient\_timeout\_yatoon\_%'
        );
        foreach ( $patterns as $pattern ) {
            $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $pattern ) );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        }
        $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", 'yatoon\_%' ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        foreach ( array('yatoon_operations_tick', 'yatoon_task_tick', 'yatoon_task_wakeup', 'yatoon_run_notification_jobs', 'yatoon_reservation_tick', 'yatoon_expire_payment', 'yatoon_send_followup_email') as $hook ) {
            wp_unschedule_hook( $hook );
        }
        foreach ( array('yatoon_manager', 'yatoon_counter_staff', 'yatoon_kitchen_staff') as $role ) {
            remove_role( $role );
        }
        $administrator = get_role( 'administrator' );
        if ( $administrator ) {
            foreach ( array(
                'yatoon_manage_orders',
                'yatoon_manage_kitchen',
                'yatoon_manage_menu',
                'yatoon_manage_reservations',
                'yatoon_view_reports'
            ) as $capability ) {
                $administrator->remove_cap( $capability );
            }
        }
    }

    function yatoon_menu_uninstall_cleanup() {
        if ( is_multisite() ) {
            foreach ( get_sites( array(
                'fields' => 'ids',
            ) ) as $yatoon_blog_id ) {
                switch_to_blog( $yatoon_blog_id );
                yatoon_menu_uninstall_site();
                restore_current_blog();
            }
        } else {
            yatoon_menu_uninstall_site();
        }
    }

}
if ( function_exists( 'yatoon_menu_fs' ) && is_object( yatoon_menu_fs() ) ) {
    yatoon_menu_fs()->add_action( 'after_uninstall', 'yatoon_menu_uninstall_cleanup' );
}
// Without Freemius (SDK missing, or a Yatoon Cloud managed site) WordPress still needs an uninstall callback.
// The cleanup keeps all data unless the owner chose "Delete data on uninstall".
add_action( 'admin_init', function () {
    if ( function_exists( 'yatoon_menu_fs' ) && is_object( yatoon_menu_fs() ) ) {
        return;
    }
    $registered = (array) get_option( 'uninstall_plugins', array() );
    if ( ( $registered[ plugin_basename( __FILE__ ) ] ?? '' ) !== 'yatoon_menu_uninstall_cleanup' ) {
        register_uninstall_hook( __FILE__, 'yatoon_menu_uninstall_cleanup' );
    }
} );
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
function yatoon_menu_is_pro() { return false; }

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
require_once YATOON_MENU_PATH . 'includes/tax-fees.php';
require_once YATOON_MENU_PATH . 'includes/privacy.php';
require_once YATOON_MENU_PATH . 'includes/home-screen.php';
require_once YATOON_MENU_PATH . 'includes/restaurant-branding.php';
require_once YATOON_MENU_PATH . 'includes/share-preview.php';
require_once YATOON_MENU_PATH . 'includes/email-layout.php';
require_once YATOON_MENU_PATH . 'includes/security.php';
require_once YATOON_MENU_PATH . 'includes/roles.php';
require_once YATOON_MENU_PATH . 'includes/checkout-core.php';
require_once YATOON_MENU_PATH . 'includes/datetime-format.php';
require_once YATOON_MENU_PATH . 'includes/order-receipt.php';
require_once YATOON_MENU_PATH . 'includes/ordering-experience.php';
require_once YATOON_MENU_PATH . 'includes/restaurant-workflow.php';
require_once YATOON_MENU_PATH . 'includes/customer-language.php';
require_once YATOON_MENU_PATH . 'includes/language-preferences.php';
require_once YATOON_MENU_PATH . 'includes/menu-translations.php';
require_once YATOON_MENU_PATH . 'includes/menu-tools.php';
require_once YATOON_MENU_PATH . 'includes/data-import.php';
require_once YATOON_MENU_PATH . 'includes/setup-wizard.php';
require_once YATOON_MENU_PATH . 'includes/onboarding.php';
require_once YATOON_MENU_PATH . 'includes/menu-ai-import.php';
require_once YATOON_MENU_PATH . 'includes/menu-appearance.php';
require_once YATOON_MENU_PATH . 'includes/menu-polish.php';
require_once YATOON_MENU_PATH . 'includes/order-actions.php';
require_once YATOON_MENU_PATH . 'includes/staff-workspace.php';
require_once YATOON_MENU_PATH . 'includes/admin.php';
require_once YATOON_MENU_PATH . 'includes/ai.php';
require_once YATOON_MENU_PATH . 'includes/shortcode.php';
require_once YATOON_MENU_PATH . 'includes/components.php';
require_once YATOON_MENU_PATH . 'includes/blocks.php';
require_once YATOON_MENU_PATH . 'includes/builders.php';
require_once YATOON_MENU_PATH . 'includes/rest-api.php';
require_once YATOON_MENU_PATH . 'includes/api-admin.php';
require_once YATOON_MENU_PATH . 'includes/ajax.php';
require_once YATOON_MENU_PATH . 'includes/account-verification.php';
require_once YATOON_MENU_PATH . 'includes/passkeys.php';
require_once YATOON_MENU_PATH . 'includes/service-operations.php';
require_once YATOON_MENU_PATH . 'includes/notifications.php';
require_once YATOON_MENU_PATH . 'includes/reservation-notifications.php';
require_once YATOON_MENU_PATH . 'includes/reservation-core.php';
require_once YATOON_MENU_PATH . 'includes/reservation-transitions.php';
require_once YATOON_MENU_PATH . 'includes/reservation-events.php';
require_once YATOON_MENU_PATH . 'includes/reservation-settings.php';
require_once YATOON_MENU_PATH . 'includes/reservation-guest.php';
require_once YATOON_MENU_PATH . 'includes/cooking-prefs.php';
require_once YATOON_MENU_PATH . 'includes/push-notify.php';
// Online card payments (Stripe) share the Pro payment engine.
require_once YATOON_MENU_PATH . 'includes/payment-core.php';
require_once YATOON_MENU_PATH . 'includes/paid-orders.php';
require_once YATOON_MENU_PATH . 'includes/stripe.php';
// Activation.
register_activation_hook( __FILE__, 'yatoon_menu_activate' );
function yatoon_menu_activate() {
    if ( ! get_option( 'yatoon_menu_schema_version', '' ) ) {
        add_option( 'yatoon_menu_fresh_install', YATOON_MENU_VERSION );
    }
    yatoon_menu_create_tables();
    yatoon_menu_seed_defaults();
    yatoon_menu_enable_free_customer_accounts();
    yatoon_menu_register_roles();
    yatoon_menu_run_migrations();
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
// Operational and ordering improvements.
require_once YATOON_MENU_PATH . 'includes/task-queue.php';
require_once YATOON_MENU_PATH . 'includes/marketing-unsubscribe.php';
require_once YATOON_MENU_PATH . 'includes/marketing-upgrade.php';
require_once YATOON_MENU_PATH . 'includes/translation-workflow.php';
require_once YATOON_MENU_PATH . 'includes/operations-center.php';
require_once YATOON_MENU_PATH . 'includes/experience-upgrade.php';

register_deactivation_hook(__FILE__, function(){foreach(array('yatoon_task_tick','yatoon_task_wakeup','yatoon_operations_tick','yatoon_reservation_tick') as $hook){wp_clear_scheduled_hook($hook);}});
