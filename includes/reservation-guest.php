<?php
/** Private, signed guest management links. GET is read-only; mutations require POST and a scoped nonce.
 * @package Yatoon_Menu
 */
// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Reservation updates use live custom tables and transaction-protected writes.
defined( 'ABSPATH' ) || exit;
if ( isset( $_GET['yatoon_reservation_manage'] ) && ! defined( 'DONOTCACHEPAGE' ) ) { define( 'DONOTCACHEPAGE', true ); } // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Standard page-cache opt-out constant.

function yatoon_reservation_guest_key( $booking ) {
    return hash_hmac( 'sha256', 'yatoon-reservation|' . (int) $booking->id . '|' . (string) $booking->created_at, wp_salt( 'auth' ) );
}

function yatoon_reservation_manage_url( $booking ) {
    return add_query_arg( array( 'yatoon_reservation_manage' => (int) $booking->id, 'key' => yatoon_reservation_guest_key( $booking ) ), home_url( '/' ) );
}

function yatoon_reservation_guest_authorize( $id, $key ) {
    if ( ! is_scalar( $key ) || ! preg_match( '/^[a-f0-9]{64}$/D', (string) $key ) ) { return null; }
    $booking = yatoon_get_reservation( absint( $id ) );
    if ( ! $booking || ! hash_equals( yatoon_reservation_guest_key( $booking ), (string) $key ) ) { return null; }
    $slot = yatoon_reservation_slot_time( $booking );
    return $slot && time() <= $slot->getTimestamp() + DAY_IN_SECONDS ? $booking : null;
}

function yatoon_reservation_guest_can_change( $booking ) {
    if ( ! in_array( $booking->status, array( 'pending', 'confirmed' ), true ) || yatoon_reservation_hold_expired( $booking ) ) { return false; }
    $slot = yatoon_reservation_slot_time( $booking );
    $cutoff = 'pending' === $booking->status ? 0 : yatoon_reservation_rules()['cutoff'];
    return $slot && $slot->getTimestamp() > time() + $cutoff * MINUTE_IN_SECONDS;
}

/** Rechecks all authorization, version and availability under the same lock as staff/new requests. */
function yatoon_reservation_guest_update( $id, $key, $version, $operation, $date = '', $time = '' ) {
    if ( ! in_array( $operation, array( 'cancel', 'reschedule' ), true ) || (int) $version < 1 ) { return new WP_Error( 'action', __( 'Choose a valid reservation action.', 'yatoon-menu-online-ordering' ) ); }
    $lock = yatoon_acquire_lock( 'reservation_capacity' );
    if ( is_wp_error( $lock ) ) { return $lock; }
    global $wpdb; $transaction = false; $committed = false;
    try {
        $booking = yatoon_reservation_guest_authorize( $id, $key );
        if ( ! $booking ) { return new WP_Error( 'link', __( 'This reservation link is invalid or expired.', 'yatoon-menu-online-ordering' ) ); }
        if ( (int) $booking->booking_version !== (int) $version ) { return new WP_Error( 'conflict', __( 'This reservation changed. Refresh the page before trying again.', 'yatoon-menu-online-ordering' ) ); }
        if ( ! yatoon_reservation_guest_can_change( $booking ) ) { return new WP_Error( 'cutoff', __( 'Online changes are closed for this reservation. Please contact the restaurant.', 'yatoon-menu-online-ordering' ) ); }
        $data = array( 'updated_at' => gmdate( 'Y-m-d H:i:s' ), 'booking_version' => (int) $booking->booking_version + 1, 'seated_at' => null );
        $data['notification_version'] = yatoon_reservation_notice_version( $booking ) + 1;
        $data['notification_updated_at'] = $data['updated_at'];
        if ( 'cancel' === $operation ) {
            $data += array( 'status' => 'cancelled', 'table_label' => '', 'hold_expires_at' => null );
            $event = 'cancel';
        } else {
            $valid = yatoon_reservation_validate_slot( $date, $time );
            if ( is_wp_error( $valid ) ) { return $valid; }
            if ( $booking->reservation_date === $date && $booking->reservation_time === $time ) { return new WP_Error( 'same_time', __( 'Choose a different reservation time.', 'yatoon-menu-online-ordering' ) ); }
            $default_location = (string) array_key_first( yatoon_parse_locations() );
            $location = (string) ( $booking->location_key ?: $default_location );
            $duplicate = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}yatoon_reservations WHERE id<>%d AND customer_phone=%s AND reservation_date=%s AND reservation_time=%s AND (location_key=%s OR (%s=%s AND location_key='')) AND status IN ('pending','confirmed','seated') AND (status<>'pending' OR hold_expires_at IS NULL OR hold_expires_at>%s) LIMIT 1", $booking->id, $booking->customer_phone, $date, $time, $location, $location, $default_location, gmdate( 'Y-m-d H:i:s' ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            if ( $wpdb->last_error ) { return new WP_Error( 'availability', __( 'Could not check reservation availability. Please try again.', 'yatoon-menu-online-ordering' ) ); }
            if ( $duplicate ) { return new WP_Error( 'duplicate', __( 'You already have a reservation at that time. Please contact the restaurant to combine or change your bookings.', 'yatoon-menu-online-ordering' ) ); }
            $candidate = clone $booking;
            $candidate->reservation_date = $date; $candidate->reservation_time = $time; $candidate->table_label = '';
            $assignment = yatoon_reservation_allocate( $candidate, $booking->id, '' );
            if ( is_wp_error( $assignment ) ) { return $assignment; }
            $fields = yatoon_reservation_request_fields();
            $data += array( 'reservation_date' => $date, 'reservation_time' => $time, 'status' => 'pending', 'table_label' => $assignment, 'hold_expires_at' => $fields['hold_expires_at'] );
            $event = 'change';
        }
        if ( false === $wpdb->query( 'START TRANSACTION' ) ) { return new WP_Error( 'save', __( 'Could not save your reservation. Please try again.', 'yatoon-menu-online-ordering' ) ); }
        $transaction = true;
        $saved = $wpdb->update( $wpdb->prefix . 'yatoon_reservations', $data, array( 'id' => $booking->id, 'status' => $booking->status, 'booking_version' => $booking->booking_version ) );
        if ( 1 !== $saved || ! yatoon_queue_reservation_notifications( $booking->id, $event ) || false === $wpdb->query( 'COMMIT' ) ) { return new WP_Error( 'save', __( 'Could not save your reservation. Please try again.', 'yatoon-menu-online-ordering' ) ); }
        $committed = true;
        return true;
    } finally {
        if ( $transaction && ! $committed ) { $wpdb->query( 'ROLLBACK' ); }
        yatoon_release_lock( $lock );
    }
}

/** Minimal private page with no third-party assets, advertising or referrer leakage. */
function yatoon_reservation_guest_page() {
    if ( ! isset( $_GET['yatoon_reservation_manage'] ) ) { return; } // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Signed read-only link.
    nocache_headers();
    header( 'Referrer-Policy: no-referrer' ); header( 'X-Robots-Tag: noindex, nofollow' );
    header( 'Content-Security-Policy: default-src \'none\'; style-src \'unsafe-inline\'; form-action \'self\'; base-uri \'none\'; frame-ancestors \'none\'' );
    $id = is_scalar( $_GET['yatoon_reservation_manage'] ) ? absint( $_GET['yatoon_reservation_manage'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $key = isset( $_GET['key'] ) && is_scalar( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    if ( ! yatoon_security_rate_limit( 'reservation_manage', 60, MINUTE_IN_SECONDS ) ) { status_header( 429 ); echo esc_html__( 'Please wait a moment and try again.', 'yatoon-menu-online-ordering' ); exit; }
    $booking = yatoon_reservation_guest_authorize( $id, $key );
    if ( ! $booking ) { status_header( 404 ); echo esc_html__( 'This reservation link is invalid or expired.', 'yatoon-menu-online-ordering' ); exit; }
    $message = ''; $bad = false;
    $method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
    if ( 'POST' === $method ) {
        $nonce = isset( $_POST['_wpnonce'] ) && is_scalar( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
        if ( ! wp_verify_nonce( $nonce, 'yatoon_reservation_guest|' . $id . '|' . $key ) ) { status_header( 403 ); echo esc_html__( 'Refresh this page before making a change.', 'yatoon-menu-online-ordering' ); exit; }
        if ( ! yatoon_security_rate_limit( 'reservation_guest_change', 8, 10 * MINUTE_IN_SECONDS ) ) { status_header( 429 ); echo esc_html__( 'Please wait before changing this reservation again.', 'yatoon-menu-online-ordering' ); exit; }
        $operation = isset( $_POST['operation'] ) && is_scalar( $_POST['operation'] ) ? sanitize_key( wp_unslash( $_POST['operation'] ) ) : '';
        $date = isset( $_POST['reservation_date'] ) && is_scalar( $_POST['reservation_date'] ) ? sanitize_text_field( wp_unslash( $_POST['reservation_date'] ) ) : '';
        $time = isset( $_POST['reservation_time'] ) && is_scalar( $_POST['reservation_time'] ) ? sanitize_text_field( wp_unslash( $_POST['reservation_time'] ) ) : '';
        $version = isset( $_POST['booking_version'] ) && is_scalar( $_POST['booking_version'] ) ? absint( $_POST['booking_version'] ) : 0;
        $result = yatoon_reservation_guest_update( $id, $key, $version, $operation, $date, $time );
        if ( is_wp_error( $result ) ) { $message = $result->get_error_message(); $bad = true; }
        else { $message = 'cancel' === $operation ? __( 'Your reservation has been cancelled.', 'yatoon-menu-online-ordering' ) : __( 'Your new time has been requested. The restaurant will confirm it.', 'yatoon-menu-online-ordering' ); }
        $booking = yatoon_get_reservation( $id );
    }
    $labels = yatoon_reservation_status_labels();
    $status = yatoon_reservation_hold_expired( $booking ) ? 'expired' : $booking->status;
    /* translators: %d: number of guests. */
    $guest_count = sprintf( _n( '%d guest', '%d guests', (int) $booking->party_size, 'yatoon-menu-online-ordering' ), (int) $booking->party_size );
    $slot = yatoon_reservation_slot_time( $booking );
    $when_label = $slot ? wp_date( get_option( 'date_format', 'M j, Y' ) . ' ' . get_option( 'time_format', 'g:i a' ), $slot->getTimestamp(), wp_timezone() ) : $booking->reservation_date . ' ' . $booking->reservation_time;
    $slots = array_filter( array_map( 'trim', explode( ',', (string) yatoon_setting( 'reservation_slots', '17:00,17:30,18:00,18:30,19:00,19:30,20:00' ) ) ) );
    ?>
    <!doctype html><html <?php language_attributes(); ?>><head><meta charset="<?php bloginfo( 'charset' ); ?>"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title><?php esc_html_e( 'Manage reservation', 'yatoon-menu-online-ordering' ); ?></title>
    <style>body{font:16px/1.6 system-ui,sans-serif;color:#172033;background:#f7f8fb;margin:0;padding:20px}main{box-sizing:border-box;max-width:560px;margin:20px auto;padding:24px;border:1px solid #e2e6ee;border-radius:16px;background:#fff}h1{font-size:24px}label{display:block;margin:14px 0}input,select,button{box-sizing:border-box;max-width:100%;font:inherit;padding:10px;border:1px solid #ccd4df;border-radius:8px}input,select{display:block;width:100%}button{cursor:pointer;background:#172033;color:#fff;margin:6px 0}button[name=operation][value=cancel]{background:#fff;color:#a12319;border-color:#d9b2ae}.error{color:#a12319}.message{padding:10px;background:#f1f5fa;border-radius:8px}a{overflow-wrap:anywhere}</style></head><body><main>
    <h1><?php echo esc_html( yatoon_setting( 'restaurant_name', __( 'Restaurant', 'yatoon-menu-online-ordering' ) ) ); ?></h1>
    <h2><?php esc_html_e( 'Manage reservation', 'yatoon-menu-online-ordering' ); ?></h2>
    <?php if ( $message ) : ?><p role="status" class="message <?php echo $bad ? 'error' : ''; ?>"><?php echo esc_html( $message ); ?></p><?php endif; ?>
    <p><strong>#<?php echo esc_html( $booking->reservation_number ); ?></strong> · <?php echo esc_html( $labels[ $status ] ?? $status ); ?><br><?php echo esc_html( $when_label ); ?> · <?php echo esc_html( $guest_count ); ?><?php if ( $booking->location_name ) { echo '<br>' . esc_html( $booking->location_name ); } ?></p>
    <?php if ( yatoon_reservation_guest_can_change( $booking ) ) : ?>
    <p><?php esc_html_e( 'Changing the time sends a new request for restaurant confirmation. Your current time is kept if the new time is unavailable.', 'yatoon-menu-online-ordering' ); ?></p>
    <form method="post" action="<?php echo esc_url( yatoon_reservation_manage_url( $booking ) ); ?>">
      <?php wp_nonce_field( 'yatoon_reservation_guest|' . $id . '|' . $key, '_wpnonce', false ); ?>
      <input type="hidden" name="booking_version" value="<?php echo (int) $booking->booking_version; ?>">
      <label><?php esc_html_e( 'New date', 'yatoon-menu-online-ordering' ); ?><input type="date" name="reservation_date" min="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>" max="<?php echo esc_attr( wp_date( 'Y-m-d', yatoon_service_now()->modify( '+' . max( 1, (int) apply_filters( 'yatoon_reservation_max_days', 90 ) ) . ' days' )->getTimestamp(), wp_timezone() ) ); ?>" value="<?php echo esc_attr( $booking->reservation_date ); ?>"></label>
      <label><?php esc_html_e( 'New time', 'yatoon-menu-online-ordering' ); ?><select name="reservation_time"><?php foreach ( $slots as $slot ) : ?><option value="<?php echo esc_attr( $slot ); ?>" <?php selected( $slot, $booking->reservation_time ); ?>><?php echo esc_html( $slot ); ?></option><?php endforeach; ?></select></label>
      <button name="operation" value="reschedule" type="submit"><?php esc_html_e( 'Request new time', 'yatoon-menu-online-ordering' ); ?></button>
    </form>
    <details><summary><?php esc_html_e( 'Cancel this reservation', 'yatoon-menu-online-ordering' ); ?></summary><p><?php esc_html_e( 'Cancelling releases your table. This cannot be undone online.', 'yatoon-menu-online-ordering' ); ?></p><form method="post" action="<?php echo esc_url( yatoon_reservation_manage_url( $booking ) ); ?>"><?php wp_nonce_field( 'yatoon_reservation_guest|' . $id . '|' . $key, '_wpnonce', false ); ?><input type="hidden" name="booking_version" value="<?php echo (int) $booking->booking_version; ?>"><button type="submit" name="operation" value="cancel"><?php esc_html_e( 'Confirm cancellation', 'yatoon-menu-online-ordering' ); ?></button></form></details>
    <?php else : ?><p><?php esc_html_e( 'For further changes, please contact the restaurant.', 'yatoon-menu-online-ordering' ); ?></p><?php endif; ?>
    <?php if ( yatoon_setting( 'restaurant_phone', '' ) ) : ?><p><?php echo esc_html( yatoon_setting( 'restaurant_phone', '' ) ); ?></p><?php endif; ?>
    <p><small><?php esc_html_e( 'This private link controls your reservation. Keep it safe.', 'yatoon-menu-online-ordering' ); ?></small></p>
    </main></body></html>
    <?php exit;
}
add_action( 'template_redirect', 'yatoon_reservation_guest_page', 0 );
