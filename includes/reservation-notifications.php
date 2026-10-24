<?php
/** Reservation notification status and retry UI. @package Yatoon_Menu */
// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Live notification states and explicit retries use custom tables.
defined( 'ABSPATH' ) || exit;

/**
 * Retry a failed email without changing the reservation.
 *
 * @param string $key Queue job key.
 * @return true|WP_Error Retry outcome.
 */
function yatoon_reservation_retry_notification( $key ) {
	if ( ! yatoon_reservation_can_manage() || ! preg_match( '/^[a-f0-9]{64}$/D', (string) $key ) ) {
		return new WP_Error( 'forbidden', __( 'You cannot retry this notification.', 'yatoon-menu-online-ordering' ) ); }
	$lock = yatoon_acquire_lock( 'notification|' . $key, 600 );
	if ( is_wp_error( $lock ) ) {
		return $lock; }
	global $wpdb;
	try {
		$job = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}yatoon_notification_jobs WHERE job_key=%s", $key ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $job || 0 !== strpos( $job->channel, 'reservation_' ) || 'failed' !== $job->state || get_transient( 'yatoon_retry_' . $key ) || ! yatoon_reservation_notification_applicable( yatoon_get_reservation( $job->order_id ), $job->channel ) ) {
			return new WP_Error( 'retry', __( 'Only failed, applicable emails can be retried. Please wait a minute between attempts.', 'yatoon-menu-online-ordering' ) ); }
		if ( 1 !== $wpdb->update(
			$wpdb->prefix . 'yatoon_notification_jobs',
			array(
				'state'        => 'pending',
				'attempts'     => 0,
				'next_attempt' => gmdate( 'Y-m-d H:i:s' ),
				'last_error'   => '',
			),
			array(
				'job_key' => $key,
				'state'   => 'failed',
			)
		) ) {
			return new WP_Error( 'retry', __( 'Could not queue the retry.', 'yatoon-menu-online-ordering' ) ); }
		set_transient( 'yatoon_retry_' . $key, 1, MINUTE_IN_SECONDS );
		if ( ! wp_next_scheduled( 'yatoon_run_notification_jobs' ) ) {
			wp_schedule_single_event( time() + 1, 'yatoon_run_notification_jobs' ); }
		return true;
	} finally {
		yatoon_release_lock( $lock ); }
}

add_action(
	'wp_ajax_yatoon_reservation_notification_retry',
	function () {
		check_ajax_referer( 'yatoon_admin_nonce', 'nonce' );
		$result = yatoon_reservation_retry_notification( sanitize_text_field( wp_unslash( $_POST['job_key'] ?? '' ) ) );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( $result->get_error_message() ); }
		wp_send_json_success();
	}
);

/** Staff can see queued, failed and accepted-by-mail-service states and retry failures. */
function yatoon_reservation_notification_panel() {
	if ( ! yatoon_reservation_can_manage() ) {
		return; }
	global $wpdb;
	$jobs = $wpdb->get_results( "SELECT j.*,r.reservation_number FROM {$wpdb->prefix}yatoon_notification_jobs j INNER JOIN {$wpdb->prefix}yatoon_reservations r ON r.id=j.order_id WHERE LEFT(j.channel,12)='reservation_' ORDER BY (j.state='failed') DESC,(j.state='pending') DESC,j.next_attempt DESC LIMIT 100" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared
	if ( ! $jobs ) {
		return; }
	$failed   = count(
		array_filter(
			$jobs,
			static function ( $job ) {
				return 'failed' === $job->state;
			}
		)
	);
	$states   = array(
		'pending'    => __( 'Queued for automatic retry', 'yatoon-menu-online-ordering' ),
		'processing' => __( 'Sending', 'yatoon-menu-online-ordering' ),
		'sent'       => __( 'Accepted by mail service; delivery unconfirmed', 'yatoon-menu-online-ordering' ),
		'failed'     => __( 'Failed after retries', 'yatoon-menu-online-ordering' ),
		'skipped'    => __( 'Disabled / superseded', 'yatoon-menu-online-ordering' ),
	);
	$channels = array(
		'reservation_request' => __( 'Guest request receipt', 'yatoon-menu-online-ordering' ),
		'reservation_staff'   => __( 'Restaurant alert', 'yatoon-menu-online-ordering' ),
		'reservation_confirm' => __( 'Guest confirmation', 'yatoon-menu-online-ordering' ),
		'reservation_cancel'  => __( 'Guest cancellation', 'yatoon-menu-online-ordering' ),
        'reservation_change' => __( 'Guest time change', 'yatoon-menu-online-ordering' ),
        'reservation_expire' => __( 'Expired request', 'yatoon-menu-online-ordering' ),
        'reservation_remind' => __( 'Arrival reminder', 'yatoon-menu-online-ordering' ),
	);
	?>
	<details class="yatoon-card yatoon-reservation-notifications" <?php echo $failed ? 'open' : ''; ?>><summary><?php esc_html_e( 'Reservation emails', 'yatoon-menu-online-ordering' ); ?>
	<?php
	if ( $failed ) {
		echo ' (' . (int) $failed . ')'; }
	?>
	</summary>
	<p class="description"><?php esc_html_e( 'Email is queued durably and retried automatically up to five times. Check your mail settings if sending fails. Acceptance by your mail service does not confirm inbox delivery.', 'yatoon-menu-online-ordering' ); ?></p>
	<?php
	foreach ( $jobs as $job ) :
		?>
		<p><strong>#<?php echo esc_html( $job->reservation_number ); ?></strong> · <?php echo esc_html( $channels[ 'reservation_' . yatoon_reservation_notification_event( $job->channel )[0] ] ?? $job->channel ); ?> · <?php echo esc_html( $states[ $job->state ] ?? $job->state ); ?>
		<?php
		if ( $job->last_error ) :
			?>
		<small><?php echo esc_html( $job->last_error ); ?></small><?php endif; ?>
		<?php
		if ( 'failed' === $job->state ) :
			?>
	<button type="button" class="button yatoon-reservation-email-retry" data-job="<?php echo esc_attr( $job->job_key ); ?>"><?php esc_html_e( 'Retry email', 'yatoon-menu-online-ordering' ); ?></button><?php endif; ?></p><?php endforeach; ?>
	<p class="yatoon-reservation-email-message" role="status" aria-live="polite"></p></details>
	<script>
	jQuery(function($){$('.yatoon-reservation-email-retry').on('click',function(){var btn=$(this),msg=$('.yatoon-reservation-email-message');btn.prop('disabled',true);$.post(yatoonAdmin.ajaxurl,{action:'yatoon_reservation_notification_retry',nonce:yatoonAdmin.nonce,job_key:btn.data('job')}).done(function(res){if(res&&res.success){window.location.reload();return;}msg.text(res&&typeof res.data==='string'?res.data:<?php echo wp_json_encode( __( 'Could not queue the retry.', 'yatoon-menu-online-ordering' ) ); ?>);btn.prop('disabled',false);}).fail(function(){msg.text(<?php echo wp_json_encode( __( 'Could not reach the server. Please try again.', 'yatoon-menu-online-ordering' ) ); ?>);btn.prop('disabled',false);});});});
	</script>
	<?php
}
