<?php
/** Versioned reservation email outbox shared by Free and Pro.
 * @package Yatoon_Menu
 */
// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Durable notification inserts participate in the reservation transaction.
defined( 'ABSPATH' ) || exit;

function yatoon_reservation_notification_event( $channel ) {
    if ( preg_match( '/^reservation_(request|confirm|cancel|staff|change|expire|remind)_(\d+)$/D', $channel, $match ) ) { return array( $match[1], (int) $match[2] ); }
    if ( preg_match( '/^reservation_(request|confirm|cancel|staff)$/D', $channel, $match ) ) { return array( $match[1], 1 ); }
    return array( '', 0 );
}

function yatoon_queue_reservation_notifications( $id, $event ) {
    $row = yatoon_get_reservation( $id );
    if ( ! $row || ! in_array( $event, array( 'request', 'confirm', 'cancel', 'change', 'expire', 'remind' ), true ) ) { return false; }
    if ( 'remind' !== $event ) { do_action( 'yatoon_reservation_event', (int) $id, $event ); }
    if ( ! yatoon_setting( 'email_enabled', 1 ) ) { return true; }
    $channels = array();
    $version = yatoon_reservation_notice_version( $row );
    if ( is_email( $row->customer_email ) ) { $channels[] = 'reservation_' . $event . '_' . $version; }
    if ( in_array( $event, array( 'request', 'change', 'cancel', 'expire' ), true ) && is_email( yatoon_setting( 'restaurant_email', '' ) ) && apply_filters( 'yatoon_reservation_staff_alert', true, $row ) ) { $channels[] = 'reservation_staff_' . $version; }
    global $wpdb;
    foreach ( $channels as $channel ) {
        $key = hash( 'sha256', 'reservation|' . $id . '|' . $channel );
        // Never reset a sent reminder or a failed job on each maintenance tick.
        $saved = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->prefix}yatoon_notification_jobs (job_key,order_id,channel,state,attempts,next_attempt,last_error) VALUES (%s,%d,%s,'pending',0,%s,'')", $key, $id, $channel, gmdate( 'Y-m-d H:i:s' ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        if ( false === $saved ) { return false; }
    }
    if ( $channels && ! wp_next_scheduled( 'yatoon_run_notification_jobs' ) ) { wp_schedule_single_event( time() + 5, 'yatoon_run_notification_jobs' ); }
    return true;
}

function yatoon_reservation_notification_applicable( $row, $channel ) {
    if ( ! $row || ! yatoon_setting( 'email_enabled', 1 ) ) { return false; }
    list( $event, $version ) = yatoon_reservation_notification_event( $channel );
    if ( ! $event || $version !== yatoon_reservation_notice_version( $row ) ) { return false; }
    if ( 'staff' === $event ) { return is_email( yatoon_setting( 'restaurant_email', '' ) ) && apply_filters( 'yatoon_reservation_staff_alert', true, $row ); }
    if ( ! is_email( $row->customer_email ) ) { return false; }
    if ( 'remind' === $event ) {
        $slot = yatoon_reservation_slot_time( $row );
        return 'confirmed' === $row->status && $slot && $slot->getTimestamp() > time();
    }
    $allowed = array( 'request' => array( 'pending' ), 'change' => array( 'pending' ), 'confirm' => array( 'confirmed' ), 'cancel' => array( 'cancelled' ), 'expire' => array( 'expired' ) );
    return isset( $allowed[ $event ] ) && in_array( $row->status, $allowed[ $event ], true ) && ! yatoon_reservation_hold_expired( $row );
}

function yatoon_deliver_reservation_notification( $row, $channel ) {
    list( $event ) = yatoon_reservation_notification_event( $channel );
    return 'staff' === $event ? yatoon_reservation_notify_staff( $row ) : yatoon_send_reservation_email( $row, $event );
}
