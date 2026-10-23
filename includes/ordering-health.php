<?php
/** Selected order receivers and a read-time safeguard for new checkouts. */
defined( 'ABSPATH' ) || exit;

/** No cron dependency: an expired receiver stops new orders on the next request. */
function yatoon_ordering_receiver_health( $now = null ) {
    $now = null === $now ? time() : (int) $now;
    $timeout = 60 * max( 2, min( 30, (int) get_option( 'yatoon_ops_guard_minutes', 5 ) ) );
    $selected = array_filter( (array) get_option( 'yatoon_ops_guard_devices', array() ), static function ( $id ) {
        return is_string( $id ) && preg_match( '/^[a-f0-9]{64}$/D', $id );
    } );
    $devices = (array) get_option( 'yatoon_ops_devices', array() );
    $latest = 0;
    foreach ( $selected as $id ) {
        $device = $devices[ $id ] ?? array();
        $seen = (int) ( $device['order_seen'] ?? 0 );
        // Legacy page heartbeats are not proof that order polling succeeded.
        if ( $seen > 0 && $seen <= $now ) {
            $latest = max( $latest, $seen );
        }
    }
    $online = $latest > 0 && $now - $latest < $timeout;
    return array(
        'enabled' => (bool) get_option( 'yatoon_ops_guard_enabled', 0 ),
        'blocked' => (bool) get_option( 'yatoon_ops_guard_enabled', 0 ) && ! $online,
        'online' => $online,
        'last_seen' => $latest,
        'timeout' => $timeout,
        'selected' => array_values( $selected ),
    );
}

function yatoon_ordering_receiver_blocked() {
    return yatoon_ordering_receiver_health()['blocked'];
}

/** Never alter a pending payment, order status, inventory hold or manual pause. */
function yatoon_ordering_receiver_error( $existing_order_id = 0 ) {
    if ( ! $existing_order_id && yatoon_ordering_receiver_blocked() ) {
        return new WP_Error( 'receiver_offline', __( 'Online ordering is temporarily paused. Please try again later or contact the restaurant.', 'yatoon-menu-online-ordering' ) );
    }
    return null;
}

/** Only an administrator can select receivers; enabling requires a recent order poll. */
function yatoon_ordering_receiver_save( $enabled, $minutes, $selected ) {
    if ( ! current_user_can( 'manage_options' ) ) {
        return new WP_Error( 'forbidden', __( 'Unauthorized.', 'yatoon-menu-online-ordering' ) );
    }
    $minutes = max( 2, min( 30, absint( $minutes ) ) );
    $devices = (array) get_option( 'yatoon_ops_devices', array() );
    $selected = array_values( array_unique( array_filter( (array) $selected, static function ( $id ) use ( $devices ) {
        return is_string( $id ) && preg_match( '/^[a-f0-9]{64}$/D', $id ) && isset( $devices[ $id ] );
    } ) ) );
    $recent = false;
    foreach ( $selected as $id ) {
        $seen = (int) ( $devices[ $id ]['order_seen'] ?? 0 );
        if ( $seen > 0 && $seen <= time() && time() - $seen < $minutes * 60 ) {
            $recent = true;
        }
    }
    if ( $enabled && ! $recent ) {
        return new WP_Error( 'receiver_missing', __( 'Open Orders or Kitchen Display on the receiving device, then refresh this page and select a connected device before enabling protection.', 'yatoon-menu-online-ordering' ) );
    }
    $lock = yatoon_acquire_lock( 'checkout_inventory' );
    if ( is_wp_error( $lock ) ) { return $lock; }
    try {
        // Disable before changing the receiver set; enable only after the set is saved.
        if ( ! $enabled && ! yatoon_ordering_receiver_store_option( 'yatoon_ops_guard_enabled', 0 ) ) {
            return new WP_Error( 'receiver_save', __( 'Could not save receiver protection. Please retry.', 'yatoon-menu-online-ordering' ) );
        }
        foreach ( array( 'yatoon_ops_guard_minutes' => $minutes, 'yatoon_ops_guard_devices' => $selected ) as $key => $value ) {
            if ( ! yatoon_ordering_receiver_store_option( $key, $value ) ) {
                return new WP_Error( 'receiver_save', __( 'Could not save receiver protection. Please retry.', 'yatoon-menu-online-ordering' ) );
            }
        }
        $value = $enabled ? 1 : 0;
        if ( ! yatoon_ordering_receiver_store_option( 'yatoon_ops_guard_enabled', $value ) ) {
            return new WP_Error( 'receiver_save', __( 'Could not save receiver protection. Please retry.', 'yatoon-menu-online-ordering' ) );
        }
    } finally { yatoon_release_lock( $lock ); }
    return true;
}

/** WordPress update_option() returns false both on storage errors and on no-op writes. Verify the resulting value. */
function yatoon_ordering_receiver_store_option( $key, $value ) {
    if ( get_option( $key, null ) === $value ) { return true; }
    update_option( $key, $value, false );
    return get_option( $key, null ) === $value;
}

function yatoon_ordering_receiver_fields() {
    $health = yatoon_ordering_receiver_health();
    $devices = (array) get_option( 'yatoon_ops_devices', array() );
    ?>
    <fieldset class="yatoon-receiver-settings"><legend><strong><?php esc_html_e( 'Order receiver protection', 'yatoon-menu-online-ordering' ); ?></strong></legend>
    <p><label><input type="checkbox" name="guard_enabled" value="1" <?php checked( $health['enabled'] ); ?>> <?php esc_html_e( 'Pause new online orders when all selected receiving devices stop checking orders.', 'yatoon-menu-online-ordering' ); ?></label></p>
    <p><label><?php esc_html_e( 'Minutes without an order check', 'yatoon-menu-online-ordering' ); ?> <input type="number" name="guard_minutes" min="2" max="30" value="<?php echo (int) ( $health['timeout'] / 60 ); ?>" required></label></p>
    <p><?php esc_html_e( 'Keep Orders or Kitchen Display open on a selected device. New orders resume after a successful order check; manual pauses remain in effect. Existing orders and payments are preserved. This setting applies to this entire WordPress site.', 'yatoon-menu-online-ordering' ); ?></p>
    <div class="yatoon-receiver-list">
    <?php foreach ( $devices as $id => $device ) :
        if ( ! preg_match( '/^[a-f0-9]{64}$/D', (string) $id ) ) { continue; }
        $seen = (int) ( $device['order_seen'] ?? 0 );
        $online = $seen > 0 && $seen <= time() && time() - $seen < $health['timeout'];
        ?>
        <p><label><input type="checkbox" name="guard_devices[]" value="<?php echo esc_attr( $id ); ?>" <?php checked( in_array( $id, $health['selected'], true ) ); ?>> <?php echo esc_html( ( $device['name'] ?? __( 'Kitchen device', 'yatoon-menu-online-ordering' ) ) . ' · ' . substr( $id, 0, 8 ) . ' · ' . ( $online ? __( 'Connected', 'yatoon-menu-online-ordering' ) : __( 'No recent order check', 'yatoon-menu-online-ordering' ) ) ); ?></label></p>
    <?php endforeach; ?>
    <?php if ( ! $devices ) : ?><p><?php esc_html_e( 'No receiving device yet. Open Orders or Kitchen Display, then refresh this page.', 'yatoon-menu-online-ordering' ); ?></p><?php endif; ?>
    </div>
    <p role="status"><?php echo esc_html( ! $health['enabled'] ? __( 'Receiver protection is off.', 'yatoon-menu-online-ordering' ) : ( $health['blocked'] ? __( 'New orders are paused: reconnect a selected receiving device.', 'yatoon-menu-online-ordering' ) : __( 'A selected device is checking orders.', 'yatoon-menu-online-ordering' ) ) ); ?></p>
    </fieldset>
    <?php
}

function yatoon_ordering_receiver_notice() {
    if ( yatoon_ordering_receiver_blocked() ) {
        echo '<div class="notice notice-warning" role="status"><p>' . esc_html__( 'New orders are paused: reconnect a selected receiving device.', 'yatoon-menu-online-ordering' ) . '</p><p>' . esc_html__( 'Keep Orders or Kitchen Display open. Receiving a poll does not mean that a person accepted an order.', 'yatoon-menu-online-ordering' ) . '</p></div>';
    }
}
