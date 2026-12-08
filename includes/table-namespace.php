<?php
/** Storage transition for historical tables shared with Yatoon Booking. */
defined( 'ABSPATH' ) || exit;

function yatoon_menu_namespace_columns( $table ) {
    global $wpdb;
    return (array) $wpdb->get_col( 'SHOW COLUMNS FROM `' . $table . '`' );
}

/**
 * Finish the migration under a per-site database lock. This revision is independent
 * of the plugin version because both releases identify themselves as 4.2.0.
 */
function yatoon_menu_rename_shared_tables() {
    if ( '2' === get_option( 'yatoon_menu_table_names' ) ) {
        return true;
    }
    global $wpdb;
    // A new install (none of the shared table names exist yet) has nothing to move, so it needs no
    // database lock. This also keeps ordering working on databases without named locks, such as SQLite.
    $notice = get_option( 'yatoon_menu_table_notice', array() );
    if ( empty( $notice['failed'] ) && empty( $notice['shared'] ) ) {
        $legacy = false;
        foreach ( array( 'orders', 'gift_cards', 'loyalty_ledger', 'loyalty_rewards' ) as $suffix ) {
            $exists = yatoon_menu_table_exists_exactly( $wpdb->prefix . 'yatoon_' . $suffix );
            // A later successful query clears last_error, so check each probe before continuing.
            if ( $wpdb->last_error ) {
                return false;
            }
            if ( $exists ) {
                $legacy = true;
                break;
            }
        }
        if ( ! $legacy ) {
            update_option( 'yatoon_menu_table_names', '2', true );
            return true;
        }
    }
    $lock = 'ym_tables_' . substr( hash( 'sha256', DB_NAME . '|' . $wpdb->prefix ), 0, 40 );
    if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 3)', $lock ) ) ) {
        return false;
    }
    try {
        wp_cache_delete( 'alloptions', 'options' );
        wp_cache_delete( 'yatoon_menu_table_names', 'options' );
        if ( '2' === get_option( 'yatoon_menu_table_names' ) ) {
            return true;
        }
        return yatoon_menu_move_legacy_tables( $lock );
    } finally {
        $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
    }
}

/** Paid and pending legacy records still use the original IDs. Pause order writes if those IDs need reconciliation. */
function yatoon_menu_namespace_error() {
    $notice = get_option( 'yatoon_menu_table_notice', array() );
    if ( '2' === get_option( 'yatoon_menu_table_names' ) && empty( $notice['shared'] ) ) { return null; }
    return new WP_Error( 'menu_storage_review', __( 'Ordering is temporarily paused while this restaurant reviews its order storage. Please contact the restaurant before trying to pay again.', 'yatoon-menu-online-ordering' ), array( 'status' => 503 ) );
}

function yatoon_menu_table_exists_exactly( $name ) {
    global $wpdb;
    return $name === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $name ) ) );
}

function yatoon_menu_namespace_owns_lock( $lock ) {
    global $wpdb;
    return '1' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT IS_USED_LOCK(%s) = CONNECTION_ID()', $lock ) );
}

function yatoon_menu_move_legacy_tables( $lock ) {
    global $wpdb;
    $map = array(
        'orders'          => array( 'items_json', 'source_key', "LEFT(LTRIM(s.items_json), 1) = '['", "COALESCE(s.source_key, '') <> ''" ),
        'gift_cards'      => array( 'code_hash', 'purchased_by', "s.code_hash REGEXP '^[[:xdigit:]]{64}$'", "COALESCE(s.code, '') <> ''" ),
        'loyalty_ledger'  => array( 'event_key', 'points_change', "s.event_key REGEXP '^[[:xdigit:]]{64}$' AND s.user_id > 0", "COALESCE(s.client_id, 0) > 0" ),
        'loyalty_rewards' => array( 'amount_minor', 'points_required', 's.amount_minor > 0 AND s.user_id > 0', 'COALESCE(s.points_required, 0) > 0' ),
    );
    $failed = array();
    $ambiguous = array();
    $plans = array();

    foreach ( $map as $suffix => $spec ) {
        list( $menu_marker, $booking_marker, $menu_rule, $booking_rule ) = $spec;
        $old = $wpdb->prefix . 'yatoon_' . $suffix;
        $new = $wpdb->prefix . 'yatoon_menu_' . $suffix;
        if ( ! yatoon_menu_table_exists_exactly( $old ) ) {
            if ( $wpdb->last_error ) { $failed[] = $suffix; }
            continue;
        }
        $columns = yatoon_menu_namespace_columns( $old );
        if ( ! $columns || $wpdb->last_error ) { $failed[] = $suffix; continue; }
        if ( ! in_array( $menu_marker, $columns, true ) ) { continue; }

        $mixed = in_array( $booking_marker, $columns, true );
        if ( ! $mixed && ! yatoon_menu_table_exists_exactly( $new ) && yatoon_menu_namespace_owns_lock( $lock )
            && false !== $wpdb->query( 'RENAME TABLE `' . $old . '` TO `' . $new . '`' ) ) {
            continue;
        }
        if ( 'orders' === $suffix ) {
            yatoon_menu_create_tables();
        } else {
            yatoon_menu_create_namespace_table( $suffix );
        }
        $new_columns = yatoon_menu_namespace_columns( $new );
        $required = array( 'id', $menu_marker );
        if ( 'loyalty_ledger' === $suffix || 'loyalty_rewards' === $suffix ) { $required[] = 'user_id'; }
        if ( array_diff( $required, $columns ) || array_diff( $required, $new_columns )
            || in_array( $booking_marker, $new_columns, true ) ) {
            $failed[] = $suffix;
            continue;
        }
        foreach ( array( $old, $new ) as $table ) {
            $status = $wpdb->get_row( $wpdb->prepare( 'SHOW TABLE STATUS WHERE Name = %s', $table ) );
            if ( ! $status || 'innodb' !== strtolower( (string) $status->Engine ) ) {
                $failed[] = $suffix;
                continue 2;
            }
        }
        if ( $mixed && 'gift_cards' === $suffix && ! in_array( 'code', $columns, true ) ) { $booking_rule = "COALESCE(s.purchased_by, '') <> ''"; }
        if ( $mixed && 'loyalty_ledger' === $suffix && ! in_array( 'client_id', $columns, true ) ) { $booking_rule = 'COALESCE(s.points_change, 0) <> 0'; }
        $is_menu = $mixed ? "COALESCE(($menu_rule), 0) AND NOT ($booking_rule)" : '1 = 1';

        $common = array_values( array_intersect( $new_columns, $columns ) );
        if ( array_filter( $common, static function ( $column ) { return ! preg_match( '/^[A-Za-z0-9_]+$/D', $column ); } ) ) {
            $failed[] = $suffix;
            continue;
        }
        $archive = $mixed ? '' : $wpdb->prefix . 'yatoon_menu_legacy_' . $suffix;
        if ( $archive && ( strlen( $archive ) > 64 || yatoon_menu_table_exists_exactly( $archive ) ) ) {
            $failed[] = $suffix;
            continue;
        }
        $plans[ $suffix ] = array( $old, $new, $common, $is_menu, $archive );
    }

    if ( ! $failed && $plans ) {
        $moved = yatoon_menu_copy_namespace_rows( $plans, $lock );
        if ( is_wp_error( $moved ) ) {
            $failed = array_keys( $plans );
        } else {
            $ambiguous = $moved;
            foreach ( $plans as $suffix => $plan ) {
                list( $old, , , , $archive ) = $plan;
                if ( ! $archive && ! yatoon_menu_release_booking_constraints( $suffix, $old, $lock ) ) {
                    $failed[] = $suffix;
                }
                if ( $archive && ( ! yatoon_menu_namespace_owns_lock( $lock ) || false === $wpdb->query( 'RENAME TABLE `' . $old . '` TO `' . $archive . '`' ) ) ) {
                    $failed[] = $suffix;
                }
            }
        }
    }
    update_option( 'yatoon_menu_table_notice', array( 'failed' => array_values( array_unique( $failed ) ), 'shared' => $ambiguous ), false );
    if ( ! $failed ) {
        update_option( 'yatoon_menu_table_names', '2', true );
    }
    return ! $failed;
}

/** Keep the original IDs used by payment attempts, refunds, ledgers and tracking links. */
function yatoon_menu_copy_namespace_rows( array $plans, $lock ) {
    global $wpdb;
    $failure = new WP_Error( 'menu_tables', 'Existing Menu records could not be safely merged.' );
    if ( ! yatoon_menu_namespace_owns_lock( $lock ) || false === $wpdb->query( 'START TRANSACTION' ) ) {
        return $failure;
    }
    $committed = false;
    $ambiguous = array();
    try {
        foreach ( $plans as $suffix => $plan ) {
            list( $old, $new, $columns, $is_menu, $archive ) = $plan;
            $target = array();
            $source = array();
            $same = array();
            foreach ( $columns as $column ) {
                $target[] = "`{$column}`";
                $source[] = "s.`{$column}`";
                $same[] = "(BINARY s.`{$column}` <=> BINARY d.`{$column}`)";
            }
            $identical = implode( ' AND ', $same );
            $join = "`{$old}` s LEFT JOIN `{$new}` d ON d.id = s.id";
            // Never overwrite a live order or refund reference when an ID already means something else.
            $collision = $wpdb->get_var( "SELECT s.id FROM {$join} WHERE ({$is_menu}) AND d.id IS NOT NULL AND NOT ({$identical}) LIMIT 1 FOR UPDATE" );
            if ( $wpdb->last_error || null !== $collision ) {
                return $failure;
            }
            $into = implode( ', ', $target );
            $from = implode( ', ', $source );
            if ( false === $wpdb->query( "INSERT INTO `{$new}` ({$into}) SELECT {$from} FROM {$join} WHERE ({$is_menu}) AND d.id IS NULL" ) ) {
                return $failure;
            }
            if ( ! $archive ) {
                $unmatched = $wpdb->get_var( "SELECT s.id FROM {$join} WHERE ({$is_menu}) AND (d.id IS NULL OR NOT ({$identical})) LIMIT 1" );
                if ( $wpdb->last_error || null !== $unmatched || ! yatoon_menu_namespace_owns_lock( $lock ) ) {
                    return $failure;
                }
                if ( false === $wpdb->query( "DELETE s FROM {$join} WHERE ({$is_menu}) AND d.id IS NOT NULL AND ({$identical})" ) ) {
                    return $failure;
                }
                // Rows with a credible marker on both sides are preserved for manual reconciliation.
                $marker = array( 'orders' => 'items_json', 'gift_cards' => 'code_hash', 'loyalty_ledger' => 'event_key', 'loyalty_rewards' => 'amount_minor' )[ $suffix ];
                $unknown = $wpdb->get_var( "SELECT id FROM `{$old}` s WHERE COALESCE(s.`{$marker}`, '') NOT IN ('', '0') LIMIT 1" );
                if ( $wpdb->last_error ) {
                    return $failure;
                }
                if ( null !== $unknown ) {
                    $ambiguous[] = $suffix;
                }
            }
        }
        $committed = yatoon_menu_namespace_owns_lock( $lock ) && false !== $wpdb->query( 'COMMIT' );
        return $committed ? $ambiguous : $failure;
    } finally {
        if ( ! $committed ) {
            $wpdb->query( 'ROLLBACK' );
        }
    }
}


/** Keep older Menu-only defaults and unique keys from blocking new Booking writes. */
function yatoon_menu_release_booking_constraints( $suffix, $table, $lock ) {
    global $wpdb;
    $owned = array(
        'orders'          => array( 'items_json' ),
        'gift_cards'      => array( 'code_hash', 'source_ref', 'updated_at' ),
        'loyalty_ledger'  => array( 'event_key', 'user_id', 'kind', 'points', 'balance' ),
        'loyalty_rewards' => array( 'code', 'user_id', 'points', 'amount_minor', 'currency' ),
    )[ $suffix ];
    $changes = array();
    $fields = $wpdb->get_results( 'SHOW FULL COLUMNS FROM `' . $table . '`' );
    if ( $wpdb->last_error || ! $fields ) { return false; }
    foreach ( $fields as $field ) {
        if ( ! in_array( $field->Field, $owned, true ) || 'NO' !== $field->Null || null !== $field->Default ) { continue; }
        if ( ! preg_match( '/^[a-z]+(?:\([0-9,]+\))?(?: unsigned)?$/iD', $field->Type ) ) { return false; }
        $collation = ! empty( $field->Collation ) && preg_match( '/^[a-z0-9_]+$/iD', $field->Collation ) ? ' COLLATE ' . $field->Collation : '';
        $changes[] = 'MODIFY COLUMN `' . $field->Field . '` ' . $field->Type . $collation . ' NULL DEFAULT NULL';
    }
    // A nullable column permits multiple absent values under these indexes.
    // Leave the indexes in place so ambiguous historical values stay intact.
    return ! $changes || ( yatoon_menu_namespace_owns_lock( $lock ) && false !== $wpdb->query( 'ALTER TABLE `' . $table . '` ' . implode( ', ', $changes ) ) );
}

add_action( 'admin_notices', static function () {
    if ( ! current_user_can( 'manage_options' ) ) { return; }
    $notice = get_option( 'yatoon_menu_table_notice', array() );
    if ( ! empty( $notice['failed'] ) ) {
        echo '<div class="notice notice-error"><p>' . esc_html__( 'Yatoon Menu could not safely move its older data. Existing records were preserved. Review the migration before retrying payments, refunds or redeeming old gift cards.', 'yatoon-menu-online-ordering' ) . '</p></div>';
    } elseif ( ! empty( $notice['shared'] ) ) {
        echo '<div class="notice notice-warning"><p>' . esc_html__( 'Yatoon Menu moved identifiable records. Records whose ownership could not be determined remain in the original tables for review.', 'yatoon-menu-online-ordering' ) . '</p></div>';
    }
} );

function yatoon_menu_create_namespace_table( $suffix ) {
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $charset = $wpdb->get_charset_collate();
    $schemas = array(
        'gift_cards' => "CREATE TABLE {$wpdb->prefix}yatoon_menu_gift_cards (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		code_hash CHAR(64) NOT NULL,
		code_last4 VARCHAR(4) NOT NULL DEFAULT '',
		initial_minor BIGINT NOT NULL DEFAULT 0,
		balance_minor BIGINT NOT NULL DEFAULT 0,
		currency CHAR(3) NOT NULL DEFAULT 'USD',
		status VARCHAR(20) NOT NULL DEFAULT 'active',
		environment VARCHAR(12) NOT NULL DEFAULT 'legacy',
		delivery_status VARCHAR(12) NOT NULL DEFAULT 'legacy',
		recipient_name VARCHAR(190) NOT NULL DEFAULT '',
		recipient_email VARCHAR(254) NOT NULL DEFAULT '',
		purchaser_name VARCHAR(190) NOT NULL DEFAULT '',
		purchaser_email VARCHAR(254) NOT NULL DEFAULT '',
		message TEXT NULL,
		source VARCHAR(20) NOT NULL DEFAULT 'staff',
		source_ref VARCHAR(190) NULL,
		expires_on DATE NULL,
		created_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
		created_at DATETIME NOT NULL,
		updated_at DATETIME NOT NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY code_hash (code_hash),
		UNIQUE KEY source_ref (source_ref),
		KEY code_last4 (code_last4),
		KEY recipient_email (recipient_email(190)),
		KEY purchaser_email (purchaser_email(190))
		) ENGINE=InnoDB {$charset};",
        'loyalty_ledger' => "CREATE TABLE {$wpdb->prefix}yatoon_menu_loyalty_ledger (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        event_key VARCHAR(64) NOT NULL,
        user_id BIGINT UNSIGNED NOT NULL,
        order_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
        kind VARCHAR(25) NOT NULL,
        points BIGINT NOT NULL,
        balance BIGINT NOT NULL,
        detail LONGTEXT NULL,
        created_at DATETIME NOT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY event_key (event_key),
        KEY user_id (user_id),
        KEY order_id (order_id)
    ) ENGINE=InnoDB {$charset};",
        'loyalty_rewards' => "CREATE TABLE {$wpdb->prefix}yatoon_menu_loyalty_rewards (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        code VARCHAR(50) NOT NULL,
        user_id BIGINT UNSIGNED NOT NULL,
        points BIGINT NOT NULL,
        amount_minor BIGINT NOT NULL,
        currency VARCHAR(3) NOT NULL,
        state VARCHAR(20) NOT NULL DEFAULT 'available',
        created_at DATETIME NOT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY code (code),
        KEY user_state (user_id,state)
    ) ENGINE=InnoDB {$charset};",
    );
    if ( isset( $schemas[ $suffix ] ) ) { dbDelta( $schemas[ $suffix ] ); }
}
