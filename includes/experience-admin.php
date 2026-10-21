<?php
/**
 * Restaurant ordering experience and administration.
 *
 * @package Yatoon_Menu
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Custom plugin tables need fresh availability reads and transaction-protected writes.
defined( 'ABSPATH' ) || exit;
add_action(
	'admin_menu',
	function () {
		add_submenu_page( 'yatoon-menu', 'Hours & availability', 'Hours & availability', 'manage_options', 'yatoon-menu-hours', 'yatoon_experience_hours_page' );
		add_submenu_page( 'yatoon-menu', 'Launch checks', 'Launch checks', 'manage_options', 'yatoon-menu-checks', 'yatoon_experience_checks_page' );
	},
	30
);

/**
 * Render and save the restaurant availability settings.
 *
 * @return void Validated result.
 */
function yatoon_experience_hours_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return; }
	$message = '';
	$error   = '';
	if ( isset( $_POST['yatoon_hours_save'] ) ) {
		check_admin_referer( 'yatoon_hours' );
        $settings_lock = yatoon_acquire_lock('checkout_inventory');
        if (is_wp_error($settings_lock)) { wp_die(esc_html__('Checkout is busy. Please retry saving the hours.', 'yatoon-menu-online-ordering')); }
        try {
		$weekly = array();
		for ( $day = 1; $day <= 7; $day++ ) {
			$weekly[ $day ] = array();
			for ( $i = 0; $i < 2; $i++ ) {
				$from = sanitize_text_field( wp_unslash( $_POST['hours'][ $day ][ $i ][0] ?? '' ) );
				$to   = sanitize_text_field( wp_unslash( $_POST['hours'][ $day ][ $i ][1] ?? '' ) );
				if ( '' === $from && '' === $to ) {
					continue; }
				if ( ! yatoon_service_time_valid( $from ) || ! yatoon_service_time_valid( $to ) ) {
					$error = 'Enter both a valid opening and closing time for each period.';
					break 2; }
				$weekly[ $day ][] = array( $from, $to );
			}
		}
        $accept_from=sanitize_text_field(wp_unslash($_POST['acceptance_start']??''));$accept_to=sanitize_text_field(wp_unslash($_POST['acceptance_end']??''));
        if(isset($_POST['acceptance_hours_enabled'])&&(!yatoon_service_time_valid($accept_from)||!yatoon_service_time_valid($accept_to))){$error=__('Choose both online opening and cutoff times.','yatoon-menu-online-ordering');}
        if(!$error){foreach(array('acceptance_start'=>$accept_from,'acceptance_end'=>$accept_to,'acceptance_hours_enabled'=>isset($_POST['acceptance_hours_enabled'])?1:0,'schedule_when_closed'=>isset($_POST['schedule_when_closed'])?1:0,'allow_scheduled_orders'=>isset($_POST['allow_scheduled_orders'])?1:0)as$key=>$value){update_option('yatoon_menu_'.$key,$value);}}
		if ( ! $error ) {
			update_option( 'yatoon_menu_weekly_hours', $weekly );
			update_option( 'yatoon_menu_weekly_hours_enabled', isset( $_POST['weekly_enabled'] ) ? 1 : 0 );
			foreach ( array(
				'prep_time_minutes'         => array( 5, 480, 20 ),
				'prep_extra_unique_minutes' => array( 0, 120, 0 ),
				'prep_extra_same_minutes'   => array( 0, 120, 0 ),
				'busy_delay_minutes'        => array( 0, 240, 0 ),
				'schedule_interval_minutes' => array( 5, 120, 15 ),
				'schedule_max_days'         => array( 1, 31, 7 ),
				'max_orders_per_slot'       => array( 0, 10000, 0 ),
                'kitchen_units_per_slot' => array(1, 10000, 2),
			) as $key => $bounds ) {
				update_option( 'yatoon_menu_' . $key, max( $bounds[0], min( $bounds[1], intval( wp_unslash( $_POST[ $key ] ?? $bounds[2] ) ) ) ) );
			}
			delete_option('yatoon_menu_busy_window');
			update_option('yatoon_menu_prep_model', in_array($_POST['prep_model'] ?? '', array('capacity','parallel','per_item'), true) ? sanitize_key(wp_unslash($_POST['prep_model'])) : 'parallel');
            yatoon_kitchen_save_weights(isset($_POST['kitchen_category_units']) && is_array($_POST['kitchen_category_units']) ? array_map('sanitize_text_field', (array) wp_unslash($_POST['kitchen_category_units'])) : array()); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified by the hours settings handler above.
			$message = __( 'Pickup hours and capacity saved.', 'yatoon-menu-online-ordering' );
		}
        } finally { yatoon_release_lock($settings_lock); }
	}
	$weekly = get_option( 'yatoon_menu_weekly_hours', null );
	$names  = array(
		1 => 'Monday',
		2 => 'Tuesday',
		3 => 'Wednesday',
		4 => 'Thursday',
		5 => 'Friday',
		6 => 'Saturday',
		7 => 'Sunday',
	);
	?>
	<div class="wrap yatoon-wrap yatoon-experience-admin"><h1>Hours &amp; availability</h1><p>Customers choose from available times in your restaurant timezone: <strong><?php echo esc_html( wp_timezone_string() ); ?></strong>. <a href="<?php echo esc_url( admin_url( 'options-general.php' ) ); ?>">Timezone settings</a></p>
	<?php
	if ( $message || $error ) :
		?>
		<div class="notice <?php echo $error ? 'notice-error' : 'notice-success'; ?>"><p><?php echo esc_html( $error ? $error : $message ); ?></p></div><?php endif; ?>
	<form method="post"><?php wp_nonce_field( 'yatoon_hours' ); ?><input type="hidden" name="yatoon_hours_save" value="1">
	<div class="yatoon-card"><h2>Weekly pickup hours</h2><label><input type="checkbox" name="weekly_enabled" value="1" <?php checked( is_array( $weekly ) && get_option( 'yatoon_menu_weekly_hours_enabled', true ) ); ?>> Use weekly hours</label><p class="description">Leave a day blank to close. Add a second period for lunch and dinner. An end time earlier than the start continues into the next day. Equal start and end means 24 hours. Holiday closed dates still apply. With weekly hours off, your existing daily hours remain in use.</p>
	<div class="yatoon-weekly-hours">
	<?php
	foreach ( $names as $day => $name ) :
		?>
		<fieldset><legend><?php echo esc_html( $name ); ?></legend>
		<?php
		for ( $i = 0;$i < 2;$i++ ) :
			?>
	<div class="yatoon-hours-pair"><label><span class="screen-reader-text"><?php echo esc_html( $name . ' period ' . ( $i + 1 ) . ' opens' ); ?></span><input type="time" name="hours[<?php echo (int) $day; ?>][<?php echo (int) $i; ?>][0]" value="<?php echo esc_attr( $weekly[ $day ][ $i ][0] ?? '' ); ?>"></label><span>to</span><label><span class="screen-reader-text"><?php echo esc_html( $name . ' period ' . ( $i + 1 ) . ' closes' ); ?></span><input type="time" name="hours[<?php echo (int) $day; ?>][<?php echo (int) $i; ?>][1]" value="<?php echo esc_attr( $weekly[ $day ][ $i ][1] ?? '' ); ?>"></label></div><?php endfor; ?></fieldset><?php endforeach; ?></div></div>
	<div class="yatoon-card"><h2><?php esc_html_e( 'Kitchen timing & capacity', 'yatoon-menu-online-ordering' ); ?></h2><?php yatoon_kitchen_settings_fields(); ?><div class="yatoon-form-grid">
	<?php
	foreach ( array(
		'prep_time_minutes'         => array( 'Usual preparation time (minutes)', 20, 5, 480 ),
		'busy_delay_minutes'        => array( 'Current busy delay (minutes)', 0, 0, 240 ),
		'max_orders_per_slot'       => array( 'Orders per pickup window (0 = unlimited)', 0, 0, 10000 ),
		'schedule_interval_minutes' => array( 'Pickup window length (minutes)', 15, 5, 120 ),
		'schedule_max_days'         => array( 'Future pickup days (only when enabled)', 7, 1, 31 ),
	) as $key => $field ) :
		?>
<label><?php echo esc_html( $field[0] ); ?><input type="number" name="<?php echo esc_attr( $key ); ?>" value="<?php echo (int) yatoon_setting( $key, $field[1] ); ?>" min="<?php echo (int) $field[2]; ?>" max="<?php echo (int) $field[3]; ?>" required></label><?php endforeach; ?></div><p class="description">Immediate orders use the next available preparation window and count towards capacity, just like scheduled orders. Unpaid payment holds also reserve capacity.</p>
	<details><summary>Advanced preparation adjustments</summary><p>Dishes normally cook in parallel. Add extra minutes only when your kitchen needs them; existing saved adjustments are preserved.</p><div class="yatoon-form-grid">
	<?php
	foreach ( array(
		'prep_extra_unique_minutes' => 'Extra minutes per additional distinct dish',
		'prep_extra_same_minutes'   => 'Extra minutes per additional serving',
	) as $key => $label ) :
		?>
		<label><?php echo esc_html( $label ); ?><input type="number" min="0" max="120" name="<?php echo esc_attr( $key ); ?>" value="<?php echo (int) yatoon_setting( $key, 0 ); ?>"></label><?php endforeach; ?></div></details></div>
<div class="yatoon-card"><h2><?php esc_html_e('When can customers submit orders?','yatoon-menu-online-ordering'); ?></h2><p><label><input type="checkbox" name="allow_scheduled_orders" value="1" <?php checked(yatoon_setting('allow_scheduled_orders',0)); ?>> <?php esc_html_e('Allow pickup on future dates','yatoon-menu-online-ordering'); ?></label></p><p class="description"><?php esc_html_e('Customers can always choose an available pickup time today. Leave future dates off to show Today only. When enabled, dates follow the customer language / region and the number of days above.','yatoon-menu-online-ordering'); ?></p><p><label><input type="checkbox" name="schedule_when_closed" value="1" <?php checked(yatoon_setting('schedule_when_closed',1)); ?>> <?php esc_html_e('Accept advance orders outside pickup / online hours','yatoon-menu-online-ordering'); ?></label></p><details><summary><?php esc_html_e('Separate online order window and cutoff','yatoon-menu-online-ordering'); ?></summary><p><?php esc_html_e('Pickup follows the weekly hours above. Optionally stop immediate online orders earlier each day. Advance orders outside this window follow the separate setting above. Overnight windows are supported.','yatoon-menu-online-ordering'); ?></p><p><label><input type="checkbox" name="acceptance_hours_enabled" value="1" <?php checked(yatoon_setting('acceptance_hours_enabled',0)); ?>> <?php esc_html_e('Use a separate daily online window','yatoon-menu-online-ordering'); ?></label></p><div class="yatoon-form-grid"><label><?php esc_html_e('Online opens','yatoon-menu-online-ordering'); ?><input type="time" name="acceptance_start" value="<?php echo esc_attr(yatoon_setting('acceptance_start','')); ?>"></label><label><?php esc_html_e('Online cutoff','yatoon-menu-online-ordering'); ?><input type="time" name="acceptance_end" value="<?php echo esc_attr(yatoon_setting('acceptance_end','')); ?>"></label></div></details></div>
	<p><button class="button button-primary button-large">Save availability</button> <a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=yatoon-menu-setup' ) ); ?>">Setup guide</a></p></form></div>
	<?php
}

/**
 * Render explicit staff order and email checks.
 *
 * @return void Validated result.
 */
function yatoon_experience_checks_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return; }
	$message = '';
	$error   = '';
	if ( isset( $_POST['yatoon_verify_order'] ) ) {
		check_admin_referer( 'yatoon_verify_order' );
		$order  = yatoon_get_order( absint( $_POST['order_id'] ?? 0 ) );
		$online = $order && ! in_array( $order->payment_method, array( 'cash', 'manual' ), true );
		if ( ! $order || ! in_array( $order->status, array( 'new', 'preparing', 'ready', 'done' ), true ) || ( $online && 'paid' !== $order->payment_status ) || empty( $_POST['staff_confirmed'] ) ) {
			$error = 'Choose a received order, verify its kitchen details, and confirm below. Online orders must have a confirmed payment.'; } else {
			update_option(
				'yatoon_menu_order_verification',
				array(
					'order_id'    => (int) $order->id,
					'fingerprint' => yatoon_readiness_fingerprint(),
					'verified_at' => time(),
					'verified_by' => get_current_user_id(),
					'kind'        => 'staff_confirmation',
				)
			);
			$message = 'Staff verification saved. This records your confirmation, not an automatic payment or email delivery test.'; }
	}
	if ( isset( $_POST['yatoon_test_email'] ) ) {
		check_admin_referer( 'yatoon_test_email' );
		$email = sanitize_email( yatoon_setting( 'restaurant_email', '' ) );
		if ( ! $email || ! is_email( $email ) ) {
			$error = 'Set a valid restaurant email first.'; } else {
			$sent    = wp_mail( $email, 'Yatoon Menu email check', 'This is a settings check only. No customer order was created. Please confirm that you received this message.' );
			$message = $sent ? 'Your mail service accepted the check email. Check the restaurant inbox; acceptance does not guarantee delivery.' : '';
			if ( ! $sent ) {
				$error = 'Your mail service could not accept the check email.'; }
			}
	}
	?>
	<div class="wrap yatoon-wrap yatoon-experience-admin"><h1>Launch checks</h1><p>Check the customer-to-kitchen workflow before serving guests.</p>
	<?php
	if ( $message || $error ) :
		?>
		<div class="notice <?php echo $error ? 'notice-error' : 'notice-success'; ?>"><p><?php echo esc_html( $error ? $error : $message ); ?></p></div><?php endif; ?>
	<div class="yatoon-card"><h2><?php esc_html_e('Kitchen rehearsal (no live order)','yatoon-menu-online-ordering'); ?></h2><p><?php esc_html_e('Start a clearly marked practice ticket. It uses no stock, revenue or customer notifications. Rehearsing the kitchen controls does not replace a real checkout and payment sandbox test.','yatoon-menu-online-ordering'); ?></p><button type="button" class="button" id="yatoon-practice-start"><?php esc_html_e('Start kitchen rehearsal','yatoon-menu-online-ordering'); ?></button><div class="yatoon-practice-host" aria-live="polite"></div></div><div class="yatoon-card"><h2>1. Review and place an order</h2><p>Open your ordering page, add a dish with options and notes, and check the currency and pickup time. For online payment testing use the payment provider sandbox. A real order placed on a live site uses live stock and notifications.</p>
	<?php
	$id = (int) yatoon_setting( 'ordering_page_id', 0 ); if ( $id && yatoon_setup_page_ready( $id, 'yatoon_menu' ) ) :
		?>
		<a class="button button-primary" href="<?php echo esc_url( get_permalink( $id ) ); ?>" target="_blank" rel="noopener noreferrer">Open ordering page</a>
		<?php
else :
	?>
	<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=yatoon-menu-setup' ) ); ?>">Create ordering page</a><?php endif; ?></div>
	<div class="yatoon-card"><h2>2. Confirm the order arrived correctly</h2><p>Check the order, kitchen screen, selected options, per-dish notes, payment status and expected pickup time. The checklist records a staff confirmation only.</p><form method="post"><?php wp_nonce_field( 'yatoon_verify_order' ); ?><input type="hidden" name="yatoon_verify_order" value="1"><p><label>Order to verify <select name="order_id" required><option value="">Choose a received order…</option>
	<?php
	foreach ( yatoon_get_orders( 20 ) as $candidate ) :
		if ( ! in_array( $candidate->status, array( 'new', 'preparing', 'ready', 'done' ), true ) ) {
			continue;}
		?>
			<option value="<?php echo (int) $candidate->id; ?>"><?php echo esc_html( '#' . $candidate->order_number . ' · ' . $candidate->customer_name . ' · ' . yatoon_admin_money( $candidate->total, yatoon_order_currency( $candidate ) ) ); ?></option><?php endforeach; ?></select></label> <a href="<?php echo esc_url( admin_url( 'admin.php?page=yatoon-menu-orders' ) ); ?>">View orders</a></p><p><label><input type="checkbox" name="staff_confirmed" value="1" required> I checked this order in Orders and Kitchen Display.</label></p><button class="button button-primary">Record staff verification</button></form><p><?php echo yatoon_verified_test_order() ? 'A staff-verified order matches the current setup.' : 'The current setup has not been verified by staff.'; ?></p></div>
	<div class="yatoon-card"><h2>3. Check email</h2><form method="post"><?php wp_nonce_field( 'yatoon_test_email' ); ?><p>Send a single check message to the configured restaurant address.</p><button name="yatoon_test_email" value="1" class="button">Send check email</button></form></div></div>
	<?php
}

add_action(
	'admin_post_yatoon_quick_operations',
	function () {
// phpcs:ignore WordPress.WP.Capabilities.Unknown -- Existing capability registered by includes/roles.php.
		if ( ! yatoon_workflow_allowed() ) {
			wp_die( esc_html__( 'You cannot change ordering status.', 'yatoon-menu-online-ordering' ), '', array( 'response' => 403 ) ); }
		check_admin_referer( 'yatoon_quick_operations' );
		$action = sanitize_key( wp_unslash( $_POST['operation'] ?? '' ) );
		if ( 'pause' === $action ) {
			update_option( 'yatoon_menu_ordering_paused', 1 );
			update_option( 'yatoon_menu_pause_until', time() + max(5,min(1440,absint($_POST['pause_minutes']??30))) * MINUTE_IN_SECONDS ); } elseif ( 'resume' === $action ) {
				update_option( 'yatoon_menu_ordering_paused', 0 );
				update_option( 'yatoon_menu_pause_until', 0 ); } elseif ( 'busy' === $action ) {
				$result = yatoon_kitchen_set_busy('busy', absint($_POST['busy_minutes'] ?? 60));
                if (is_wp_error($result)) { wp_die(esc_html($result->get_error_message())); }
            } elseif ( 'normal' === $action ) {
                $result = yatoon_kitchen_set_busy('normal');
                if (is_wp_error($result)) { wp_die(esc_html($result->get_error_message())); }
            }
				wp_safe_redirect( wp_get_referer() ?: admin_url( 'admin.php?page=yatoon-menu-orders' ) );
				exit;
	}
);
add_action(
	'admin_notices',
	function () {
		$screen = get_current_screen();
// phpcs:ignore WordPress.WP.Capabilities.Unknown -- Existing capability registered by includes/roles.php.
		if ( ! $screen || ! preg_match( '/yatoon-menu-(orders|kitchen)$/', $screen->id ) || ( ! yatoon_workflow_allowed() ) ) {
			return; }
		?>
<?php yatoon_workflow_ops_bar(); ?>
		<?php
	}
);

add_action(
	'admin_head',
	function () {
		echo '<style>#adminmenu a[href$="page=yatoon-menu-add"],#adminmenu a[href$="page=yatoon-menu-categories"],#adminmenu a[href$="page=yatoon-cooking-prefs"]{display:none}</style>';
	}
);
add_action(
	'admin_post_yatoon_category_sort',
	function () {
		if ( ! yatoon_menu_manager_allowed() ) {
			wp_die( esc_html__( 'You cannot edit categories.', 'yatoon-menu-online-ordering' ), '', array( 'response' => 403 ) ); }
		check_admin_referer( 'yatoon_category_sort' );
		$lock = yatoon_acquire_lock( 'menu_categories' );
		if ( ! is_wp_error( $lock ) ) {
			try {
				$names     = array_column( yatoon_menu_categories(), 'name' );
				$name      = sanitize_text_field( wp_unslash( $_POST['category'] ?? '' ) );
				$index     = array_search( $name, $names, true );
				$direction = intval( wp_unslash( $_POST['direction'] ?? 0 ) );
				$target    = false === $index ? -1 : $index + ( $direction < 0 ? -1 : 1 );
				if ( false !== $index && $target >= 0 && $target < count( $names ) ) {
					[$names[ $index ],$names[ $target ]] = array( $names[ $target ], $names[ $index ] );
					update_option( 'yatoon_menu_category_order', $names, false );
				}
			} finally {
				yatoon_release_lock( $lock );}
		}
		wp_safe_redirect( admin_url( 'admin.php?page=yatoon-menu-categories' ) );
		exit;
	}
);
add_action(
	'admin_post_yatoon_category_order_save',
	function () {
		if ( ! yatoon_menu_manager_allowed() ) {
			wp_die( esc_html__( 'You cannot edit categories.', 'yatoon-menu-online-ordering' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'yatoon_category_order' );
		$positions = isset( $_POST['positions'] ) && is_array( $_POST['positions'] ) ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['positions'] ) ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce checked above; ranks are validated in the save function.
		$snapshot = isset( $_POST['order_snapshot'] ) && is_string( $_POST['order_snapshot'] ) ? sanitize_text_field( wp_unslash( $_POST['order_snapshot'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce checked above; compared with the current category snapshot under a lock.
		$save_result = yatoon_menu_save_category_order( $positions, $snapshot );
		wp_safe_redirect( add_query_arg( 'category_order_result', $save_result, admin_url( 'admin.php?page=yatoon-menu-categories' ) ) );
		exit;
	}
);
add_action(
	'admin_notices',
	function () {
		$screen = get_current_screen();
		if ( ! $screen || ! yatoon_menu_manager_allowed() ) {
			return;
		}
		if ( preg_match( '/yatoon-(menu-categories|cooking-prefs)$/', $screen->id ) ) {
			yatoon_workflow_menu_tabs();}
		if ( preg_match( '/(?:toplevel_page_|yatoon_page_)yatoon-menu$/', $screen->id ) && current_user_can( 'manage_options' ) ) {
			echo '<div class="notice notice-info"><p><a href="' . esc_url( admin_url( 'admin.php?page=yatoon-menu-hours' ) ) . '">Hours &amp; availability</a> · <a href="' . esc_url( admin_url( 'admin.php?page=yatoon-menu-checks' ) ) . '">Launch checks</a> — ' . ( yatoon_verified_test_order() ? 'Staff order check recorded.' : 'Staff order check has not been recorded for this setup.' ) . '</p></div>';}
	}
);
