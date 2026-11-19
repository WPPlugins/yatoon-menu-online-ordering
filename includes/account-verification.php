<?php
/**
 * Customer sign-up: phone number collection, verification codes and social sign-in phone step.
 *
 * Settings (Checkout & language > Customer sign-up):
 *  - register_phone:  off | optional | required   (phone field on Create account)
 *  - register_verify: email | sms                 (how a new account is confirmed)
 *
 * Email codes work in Free and Pro. SMS codes need Pro with SMS enabled; when SMS is not
 * available the plugin quietly falls back to email codes. SMS verification always requires a phone.
 */
defined( 'ABSPATH' ) || exit;

add_action( 'wp_ajax_nopriv_yatoon_auth_verify_code', 'yatoon_ajax_auth_verify_code' );
add_action( 'wp_ajax_yatoon_auth_verify_code', 'yatoon_ajax_auth_verify_code' );
add_action( 'wp_ajax_nopriv_yatoon_auth_resend_code', 'yatoon_ajax_auth_resend_code' );
add_action( 'wp_ajax_yatoon_auth_resend_code', 'yatoon_ajax_auth_resend_code' );
add_action( 'wp_ajax_nopriv_yatoon_auth_social_phone', 'yatoon_ajax_auth_social_phone' );
add_action( 'wp_ajax_yatoon_auth_social_phone', 'yatoon_ajax_auth_social_phone' );
add_action( 'wp_scheduled_delete', 'yatoon_account_purge_pending' );
add_action( 'admin_init', 'yatoon_account_save_signup_settings' );

const YATOON_ACCOUNT_CODE_TTL      = 600; // Seconds a code stays valid.
const YATOON_ACCOUNT_RESEND_WAIT   = 45;  // Seconds before another code can be requested for the same destination.
const YATOON_ACCOUNT_MAX_ATTEMPTS  = 5;   // Wrong guesses before the code is discarded.

/* ── Settings ─────────────────────────────────────────────────────────────── */

/** Can this site send SMS codes right now? Pro license, SMS switched on and a sender configured. */
function yatoon_account_sms_available() {
	if ( ! function_exists( 'yatoon_menu_is_pro' ) || ! yatoon_menu_is_pro() ) {
		return false;
	}
	if ( 1 !== (int) yatoon_setting( 'sms_enabled', 0 ) ) {
		return false;
	}
	if ( is_callable( apply_filters( 'yatoon_send_sms_callable', null ) ) ) {
		return true;
	}
	return '' !== trim( (string) yatoon_setting( 'twilio_sid', '' ) ) && '' !== trim( (string) yatoon_setting( 'twilio_token', '' ) ) && '' !== trim( (string) yatoon_setting( 'twilio_from', '' ) );
}

/** How a new account is confirmed: "sms" only when the owner chose it and SMS is really available. */
function yatoon_account_verify_method() {
	return 'sms' === sanitize_key( (string) yatoon_setting( 'register_verify', 'email' ) ) && yatoon_account_sms_available() ? 'sms' : 'email';
}

/** Phone field on sign-up: off, optional or required. SMS verification forces required. */
function yatoon_account_phone_mode() {
	if ( 'sms' === yatoon_account_verify_method() ) {
		return 'required';
	}
	$mode = sanitize_key( (string) yatoon_setting( 'register_phone', 'optional' ) );
	return in_array( $mode, array( 'off', 'optional', 'required' ), true ) ? $mode : 'optional';
}

/** Values the front end needs to draw the sign-up form. */
function yatoon_account_config() {
	return array(
		'phone_mode'     => yatoon_account_phone_mode(),
		'verify'         => yatoon_account_verify_method(),
		'resend_seconds' => YATOON_ACCOUNT_RESEND_WAIT,
	);
}

/* ── Small helpers ────────────────────────────────────────────────────────── */

function yatoon_account_restaurant_name() {
	$name = trim( (string) yatoon_setting( 'restaurant_name', '' ) );
	return '' !== $name ? $name : wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
}

/** Hide most of an address or number when echoing it back to the browser. */
function yatoon_account_mask( $channel, $target ) {
	$target = (string) $target;
	if ( 'sms' === $channel ) {
		return strlen( $target ) > 4 ? str_repeat( '•', max( 3, strlen( $target ) - 4 ) ) . substr( $target, -4 ) : $target;
	}
	$parts = explode( '@', $target );
	if ( 2 !== count( $parts ) ) {
		return $target;
	}
	return mb_substr( $parts[0], 0, 1 ) . '***@' . $parts[1];
}

function yatoon_account_is_pending_user( $user ) {
	if ( ! $user instanceof WP_User ) {
		return false;
	}
	return '' !== (string) get_user_meta( $user->ID, 'yatoon_pending_verify', true ) && in_array( 'subscriber', (array) $user->roles, true ) && 1 === count( (array) $user->roles );
}

/** An unconfirmed sign-up has never been usable, so it can be discarded safely. */
function yatoon_account_discard_pending_user( $user ) {
	if ( ! yatoon_account_is_pending_user( $user ) ) {
		return false;
	}
	require_once ABSPATH . 'wp-admin/includes/user.php';
	return (bool) wp_delete_user( $user->ID );
}

function yatoon_account_purge_pending() {
	$ids = get_users( array(
		'role'       => 'subscriber',
		'number'     => 50,
		'fields'     => 'ids',
		'meta_query' => array( array( 'key' => 'yatoon_pending_since', 'value' => time() - 3 * DAY_IN_SECONDS, 'compare' => '<', 'type' => 'NUMERIC' ) ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Daily cleanup of a few stale rows.
	) );
	foreach ( $ids as $id ) {
		yatoon_account_discard_pending_user( get_userdata( (int) $id ) );
	}
}

/** A verified number belongs to one account only, so one phone cannot farm accounts or points. */
function yatoon_account_phone_taken( $phone, $exclude_user_id = 0 ) {
	$ids = get_users( array(
		'meta_key'   => 'yatoon_verified_phone', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Single lookup while signing up.
		'meta_value' => $phone, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Single lookup while signing up.
		'exclude'    => array( (int) $exclude_user_id ),
		'number'     => 1,
		'fields'     => 'ids',
	) );
	return ! empty( $ids );
}

function yatoon_account_sign_in( $user_id ) {
	$user = get_userdata( (int) $user_id );
	if ( ! $user ) {
		return false;
	}
	wp_clear_auth_cookie();
	wp_set_current_user( $user->ID );
	wp_set_auth_cookie( $user->ID, true );
	do_action( 'wp_login', $user->user_login, $user ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core WordPress hook, fired so security and logging plugins see this sign-in.
	return true;
}

/* ── Codes ────────────────────────────────────────────────────────────────── */

function yatoon_account_code_key( $channel, $target ) {
	return 'yatoon_acct_code_' . md5( $channel . '|' . strtolower( (string) $target ) );
}

function yatoon_account_cooldown_key( $channel, $target ) {
	return 'yatoon_acct_wait_' . md5( $channel . '|' . strtolower( (string) $target ) );
}

/** Seconds left before a new code may be requested for this destination (0 = now). */
function yatoon_account_cooldown_left( $channel, $target ) {
	$until = (int) get_transient( yatoon_account_cooldown_key( $channel, $target ) );
	return max( 0, $until - time() );
}

/**
 * Create and deliver a six-digit code.
 *
 * @return true|WP_Error WP_Error code "yatoon_cooldown" carries the wait in its data.
 */
function yatoon_account_issue_code( $channel, $target ) {
	$channel = 'sms' === $channel ? 'sms' : 'email';
	$left    = yatoon_account_cooldown_left( $channel, $target );
	if ( $left > 0 ) {
		return new WP_Error( 'yatoon_cooldown', __( 'A code was just sent. Please wait a moment before requesting another.', 'yatoon-menu-online-ordering' ), array( 'wait' => $left ) );
	}

	$ip      = yatoon_get_request_ip();
	$busy    = new WP_Error( 'yatoon_busy', __( 'Too many verification requests. Please try again later.', 'yatoon-menu-online-ordering' ) );
	if ( ! yatoon_rate_limit_ok( 'acct_send_' . $channel . '_' . md5( strtolower( (string) $target ) ), 5, 30 * MINUTE_IN_SECONDS ) ) {
		return $busy;
	}
	if ( 'sms' === $channel ) {
		// Same ceilings as checkout verification so the endpoint cannot be used to text many different numbers.
		if ( '' !== $ip && ! yatoon_rate_limit_ok( 'otp_send_ip_' . $ip, (int) apply_filters( 'yatoon_otp_ip_hourly_limit', 10 ), HOUR_IN_SECONDS ) ) {
			return $busy;
		}
		if ( ! yatoon_rate_limit_ok( 'otp_send_site', (int) apply_filters( 'yatoon_otp_site_hourly_limit', 60 ), HOUR_IN_SECONDS ) ) {
			return new WP_Error( 'yatoon_busy', __( 'Verification is busy right now. Please try again later or contact the restaurant.', 'yatoon-menu-online-ordering' ) );
		}
	} elseif ( '' !== $ip && ! yatoon_rate_limit_ok( 'acct_mail_ip_' . $ip, 20, HOUR_IN_SECONDS ) ) {
		return $busy;
	}

	$code = (string) wp_rand( 100000, 999999 );
	set_transient( yatoon_account_code_key( $channel, $target ), array( 'hash' => wp_hash_password( $code ), 'attempts' => 0 ), YATOON_ACCOUNT_CODE_TTL );

	$name = yatoon_account_restaurant_name();
	if ( 'sms' === $channel ) {
		/* translators: 1: restaurant name, 2: six-digit code */
		$sent = yatoon_send_sms( $target, sprintf( __( '%1$s: your verification code is %2$s. It expires in 10 minutes.', 'yatoon-menu-online-ordering' ), $name, $code ) );
	} else {
		/* translators: 1: six-digit code, 2: restaurant name */
		$subject = sprintf( __( '%1$s is your %2$s verification code', 'yatoon-menu-online-ordering' ), $code, $name );
		/* translators: 1: restaurant name, 2: six-digit code */
		$body = sprintf( __( "Your %1\$s verification code is %2\$s.\n\nIt expires in 10 minutes. If you did not request it, you can ignore this email.", 'yatoon-menu-online-ordering' ), $name, $code );
		$sent = wp_mail( $target, $subject, $body, array( 'Content-Type: text/plain; charset=UTF-8' ) );
	}

	if ( ! $sent ) {
		delete_transient( yatoon_account_code_key( $channel, $target ) );
		return new WP_Error(
			'yatoon_send_failed',
			'sms' === $channel
				? __( 'Could not send the verification code. Please check the phone number or try again later.', 'yatoon-menu-online-ordering' )
				: __( 'Could not send the verification email. Please check the address or try again later.', 'yatoon-menu-online-ordering' )
		);
	}

	set_transient( yatoon_account_cooldown_key( $channel, $target ), time() + YATOON_ACCOUNT_RESEND_WAIT, YATOON_ACCOUNT_RESEND_WAIT );
	return true;
}

/** @return true|WP_Error */
function yatoon_account_check_code( $channel, $target, $code ) {
	$channel = 'sms' === $channel ? 'sms' : 'email';
	$code    = preg_replace( '/\D+/', '', (string) $code );
	if ( 6 !== strlen( $code ) ) {
		return new WP_Error( 'yatoon_code_format', __( 'Please enter the 6-digit verification code.', 'yatoon-menu-online-ordering' ) );
	}
	if ( ! yatoon_rate_limit_ok( 'acct_verify_' . yatoon_get_request_ip() . '_' . md5( strtolower( (string) $target ) ), 10, 10 * MINUTE_IN_SECONDS ) ) {
		return new WP_Error( 'yatoon_busy', __( 'Too many verification attempts. Please request a new code.', 'yatoon-menu-online-ordering' ) );
	}

	$key     = yatoon_account_code_key( $channel, $target );
	$pending = get_transient( $key );
	if ( ! is_array( $pending ) || empty( $pending['hash'] ) ) {
		return new WP_Error( 'yatoon_code_expired', __( 'Verification code expired. Please request a new code.', 'yatoon-menu-online-ordering' ) );
	}
	$attempts = (int) ( $pending['attempts'] ?? 0 );
	if ( $attempts >= YATOON_ACCOUNT_MAX_ATTEMPTS ) {
		delete_transient( $key );
		return new WP_Error( 'yatoon_code_locked', __( 'Too many incorrect codes. Please request a new code.', 'yatoon-menu-online-ordering' ) );
	}
	if ( ! wp_check_password( $code, $pending['hash'] ) ) {
		$pending['attempts'] = $attempts + 1;
		set_transient( $key, $pending, YATOON_ACCOUNT_CODE_TTL );
		return new WP_Error( 'yatoon_code_wrong', __( 'Incorrect verification code.', 'yatoon-menu-online-ordering' ) );
	}

	delete_transient( $key );
	return true;
}

/** Response shape the browser uses to show the "enter your code" step. */
function yatoon_account_verification_response( $user, $extra = array() ) {
	$method = (string) get_user_meta( $user->ID, 'yatoon_pending_verify', true );
	$method = 'sms' === $method ? 'sms' : 'email';
	$target = 'sms' === $method ? (string) get_user_meta( $user->ID, 'yatoon_phone', true ) : $user->user_email;
	return array_merge( array(
		'verificationRequired' => true,
		'method'               => $method,
		'email'                => $user->user_email,
		'destination'          => yatoon_account_mask( $method, $target ),
		'resendIn'             => max( yatoon_account_cooldown_left( $method, $target ), 0 ),
		'message'              => 'sms' === $method
			? __( 'We sent a verification code by text message.', 'yatoon-menu-online-ordering' )
			: __( 'We sent a verification code to your email.', 'yatoon-menu-online-ordering' ),
	), $extra );
}

/* ── Create account ───────────────────────────────────────────────────────── */

function yatoon_ajax_auth_register() {
	check_ajax_referer( 'yatoon_order_nonce', 'nonce' );
	if ( ! yatoon_setting( 'customer_accounts_enabled', 1 ) ) {
		wp_send_json_error( __( 'Customer accounts are disabled.', 'yatoon-menu-online-ordering' ) );
	}

	$name      = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) );
	$email     = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );
	$password  = (string) wp_unslash( $_POST['password'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Passwords must not be sanitized before hashing/authentication.
	$phone_raw = sanitize_text_field( wp_unslash( $_POST['phone'] ?? '' ) );
	$phone     = yatoon_normalize_phone( $phone_raw );
	$mode      = yatoon_account_phone_mode();
	$method    = yatoon_account_verify_method();

	if ( '' === $name || ! $email || strlen( $password ) < 6 ) {
		wp_send_json_error( __( 'Please provide name, email, and a password with at least 6 characters.', 'yatoon-menu-online-ordering' ) );
	}
	if ( 'off' === $mode ) {
		$phone = '';
	} elseif ( '' !== $phone_raw && '' === $phone ) {
		wp_send_json_error( __( 'Please enter a valid phone number.', 'yatoon-menu-online-ordering' ) );
	} elseif ( 'required' === $mode && '' === $phone ) {
		wp_send_json_error( __( 'Please enter your phone number.', 'yatoon-menu-online-ordering' ) );
	}

	if ( ! yatoon_rate_limit_ok( 'register_' . yatoon_get_request_ip(), 8, HOUR_IN_SECONDS ) ) {
		wp_send_json_error( __( 'Too many registration attempts. Please try again later.', 'yatoon-menu-online-ordering' ) );
	}

	$generic = __( 'We could not create that account. Please sign in or use a different email or phone number.', 'yatoon-menu-online-ordering' );
	$user    = get_user_by( 'email', $email );
	$user_id = 0;
	if ( $user ) {
		// A sign-up that was never confirmed can be resumed; anything else is an existing account.
		if ( ! yatoon_account_is_pending_user( $user ) ) {
			wp_send_json_error( $generic );
		}
		$user_id = (int) $user->ID;
	}
	if ( 'sms' === $method && yatoon_account_phone_taken( $phone, $user_id ) ) {
		wp_send_json_error( $generic );
	}

	if ( $user_id ) {
		wp_set_password( $password, $user_id );
		wp_update_user( array( 'ID' => $user_id, 'display_name' => $name, 'first_name' => $name ) );
	} else {
		$base     = sanitize_user( current( explode( '@', $email ) ), true ) ?: 'yatoonuser';
		$username = $base;
		$suffix   = 1;
		while ( username_exists( $username ) ) {
			$username = $base . $suffix;
			++$suffix;
		}
		$user_id = wp_insert_user( array( 'user_login' => $username, 'user_pass' => $password, 'user_email' => $email, 'role' => 'subscriber' ) );
		if ( is_wp_error( $user_id ) ) {
			wp_send_json_error( $user_id->get_error_message() );
		}
		wp_update_user( array( 'ID' => $user_id, 'display_name' => $name, 'first_name' => $name ) );
		update_user_meta( $user_id, 'yatoon_pending_since', time() );
	}

	if ( '' !== $phone ) {
		update_user_meta( $user_id, 'yatoon_phone', $phone );
	} else {
		delete_user_meta( $user_id, 'yatoon_phone' );
	}
	delete_user_meta( $user_id, 'yatoon_phone_verified' );
	delete_user_meta( $user_id, 'yatoon_verified_phone' );
	update_user_meta( $user_id, 'yatoon_email_unverified', 1 ); // Keeps the account from signing in until it is confirmed.
	update_user_meta( $user_id, 'yatoon_pending_verify', $method );

	$issued = yatoon_account_issue_code( $method, 'sms' === $method ? $phone : $email );
	if ( is_wp_error( $issued ) && 'yatoon_cooldown' !== $issued->get_error_code() ) {
		yatoon_account_discard_pending_user( get_userdata( $user_id ) );
		wp_send_json_error( $issued->get_error_message() );
	}

	wp_send_json_success( yatoon_account_verification_response( get_userdata( $user_id ) ) );
}

/** Pending accounts (and only those) are found by email. */
function yatoon_account_pending_user_from_request() {
	$email = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Callers verify the nonce first.
	$user  = $email ? get_user_by( 'email', $email ) : false;
	return $user && yatoon_account_is_pending_user( $user ) ? $user : null;
}

function yatoon_ajax_auth_verify_code() {
	check_ajax_referer( 'yatoon_order_nonce', 'nonce' );
	$user = yatoon_account_pending_user_from_request();
	if ( ! $user ) {
		wp_send_json_error( __( 'This verification has expired. Please create your account again.', 'yatoon-menu-online-ordering' ) );
	}

	$method = 'sms' === get_user_meta( $user->ID, 'yatoon_pending_verify', true ) ? 'sms' : 'email';
	$target = 'sms' === $method ? (string) get_user_meta( $user->ID, 'yatoon_phone', true ) : $user->user_email;
	$result = yatoon_account_check_code( $method, $target, sanitize_text_field( wp_unslash( $_POST['code'] ?? '' ) ) );
	if ( is_wp_error( $result ) ) {
		wp_send_json_error( $result->get_error_message() );
	}

	if ( 'sms' === $method ) {
		if ( yatoon_account_phone_taken( $target, $user->ID ) ) {
			wp_send_json_error( __( 'That phone number is already linked to another account.', 'yatoon-menu-online-ordering' ) );
		}
		update_user_meta( $user->ID, 'yatoon_phone_verified', 1 );
		update_user_meta( $user->ID, 'yatoon_verified_phone', $target );
	}
	delete_user_meta( $user->ID, 'yatoon_email_unverified' );
	if ( 'email' === $method ) {
		update_user_meta( $user->ID, 'yatoon_email_proven', 1 );
	}
	delete_user_meta( $user->ID, 'yatoon_pending_verify' );
	delete_user_meta( $user->ID, 'yatoon_pending_since' );

	yatoon_account_sign_in( $user->ID );
	wp_send_json_success( yatoon_auth_payload( $user->ID ) );
}

function yatoon_ajax_auth_resend_code() {
	check_ajax_referer( 'yatoon_order_nonce', 'nonce' );
	$user = yatoon_account_pending_user_from_request();
	if ( ! $user ) {
		wp_send_json_error( __( 'This verification has expired. Please create your account again.', 'yatoon-menu-online-ordering' ) );
	}

	$method = 'sms' === get_user_meta( $user->ID, 'yatoon_pending_verify', true ) ? 'sms' : 'email';
	$target = 'sms' === $method ? (string) get_user_meta( $user->ID, 'yatoon_phone', true ) : $user->user_email;
	$issued = yatoon_account_issue_code( $method, $target );
	if ( is_wp_error( $issued ) && 'yatoon_cooldown' !== $issued->get_error_code() ) {
		wp_send_json_error( $issued->get_error_message() );
	}
	wp_send_json_success( yatoon_account_verification_response( $user, array( 'resent' => ! is_wp_error( $issued ) ) ) );
}

/* ── Sign in: an unconfirmed account that signs in is taken back to its code step ── */

/**
 * Called by the sign-in handler for a correct password on an account that is still waiting for its code.
 * Sends the browser to the code step, issuing a fresh code unless one was just sent.
 */
function yatoon_account_resume_verification( $user ) {
	$method = 'sms' === get_user_meta( $user->ID, 'yatoon_pending_verify', true ) ? 'sms' : 'email';
	$target = 'sms' === $method ? (string) get_user_meta( $user->ID, 'yatoon_phone', true ) : $user->user_email;
	$issued = yatoon_account_issue_code( $method, $target );
	if ( is_wp_error( $issued ) && 'yatoon_cooldown' !== $issued->get_error_code() ) {
		wp_send_json_error( $issued->get_error_message() );
	}
	wp_send_json_success( yatoon_account_verification_response( $user ) );
}

/* ── Google / Facebook / Apple ────────────────────────────────────────────── */

/** After a social sign-in, does this person still owe us a phone number (or a verified one)? */
function yatoon_social_phone_gate_needed( $user_id ) {
	if ( 'required' !== yatoon_account_phone_mode() ) {
		return false;
	}
	if ( ! $user_id ) {
		return true;
	}
	$phone = yatoon_normalize_phone( get_user_meta( $user_id, 'yatoon_phone', true ) );
	if ( '' === $phone ) {
		return true;
	}
	if ( 'sms' === yatoon_account_verify_method() ) {
		return ! ( get_user_meta( $user_id, 'yatoon_phone_verified', true ) && hash_equals( (string) get_user_meta( $user_id, 'yatoon_verified_phone', true ), $phone ) );
	}
	return false;
}

/**
 * May this verified social sign-in be attached to an account that already uses this email?
 *
 * Yes when it is already linked to the same provider identity, or the customer is signed in to that account.
 * Apple also allows confirmed customer email matches. Google and Facebook require the existing account
 * to be signed in before linking a new provider identity.
 */
function yatoon_social_may_link( $user, $provider, $sub ) {
	$linked = (string) get_user_meta( $user->ID, 'yatoon_' . $provider . '_sub', true );
	if ( $linked ) {
		return '' !== $sub && hash_equals( $linked, $sub );
	}
	if ( get_current_user_id() === (int) $user->ID ) {
		return true;
	}
	if ( 'apple' !== $provider || '' === $sub ) {
		return false;
	}
	$roles = (array) $user->roles;
	if ( 1 !== count( $roles ) || ! in_array( $roles[0], array( 'subscriber', 'customer' ), true ) ) {
		return false;
	}
	if ( get_user_meta( $user->ID, 'yatoon_email_unverified', true ) ) {
		return false;
	}
	// Confirmed by phone only: the email was never proven, so someone could have signed up with another person's address.
	if ( get_user_meta( $user->ID, 'yatoon_phone_verified', true ) && ! get_user_meta( $user->ID, 'yatoon_email_proven', true ) ) {
		return false;
	}
	return true;
}

/**
 * Dry run of the account linking rules, without creating anything.
 *
 * @return int|WP_Error Existing user ID, 0 when a new account would be created.
 */
function yatoon_social_precheck( $email, $args ) {
	$provider = sanitize_key( $args['provider'] ?? 'social' );
	$sub      = (string) ( $args['sub'] ?? '' );
	if ( 'google' === $provider ) {
		return yatoon_google_account_target( $email, $sub, ! empty( $args['email_authoritative'] ) );
	}

	$user = get_user_by( 'email', $email );
	if ( ! $user || yatoon_account_is_pending_user( $user ) ) {
		return 0;
	}
	if ( ! yatoon_social_may_link( $user, $provider, $sub ) ) {
		return new WP_Error( 'social_link_required', __( 'Sign in with email first to link this social account. Use the password reset link if needed.', 'yatoon-menu-online-ordering' ) );
	}
	return (int) $user->ID;
}

/** Resolve Google sign-ins by subject. Use email only to locate an account for a signed-in link. */
function yatoon_google_account_target( $email, $sub, $email_authoritative ) {
	if ( '' === $sub ) {
		return new WP_Error( 'google_missing_subject', __( 'Google sign-in could not be verified.', 'yatoon-menu-online-ordering' ) );
	}
	$current_id = get_current_user_id();
	$linked_ids = get_users( array(
		'blog_id'    => 0,
		'meta_key'   => 'yatoon_google_sub', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Resolve a stable Google identity at sign-in.
		'meta_value' => $sub, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Resolve a stable Google identity at sign-in.
		'number'     => 2,
		'fields'     => 'ids',
	) );
	if ( $linked_ids ) {
		$linked_id = (int) $linked_ids[0];
		if ( count( $linked_ids ) !== 1 || ! hash_equals( (string) get_user_meta( $linked_id, 'yatoon_google_sub', true ), $sub )
			|| ( $current_id && $current_id !== $linked_id ) || yatoon_account_is_pending_user( get_userdata( $linked_id ) ) ) {
			return new WP_Error( 'google_link_conflict', __( 'This Google account could not be linked. Please sign in with email.', 'yatoon-menu-online-ordering' ) );
		}
		return $linked_id;
	}

	$user = get_user_by( 'email', $email );
	if ( $user && $current_id === (int) $user->ID && ! yatoon_account_is_pending_user( $user ) && yatoon_social_may_link( $user, 'google', $sub ) ) {
		return $current_id;
	}
	if ( $current_id ) {
		return new WP_Error( 'google_link_mismatch', __( 'Choose an unlinked Google account with the same email address as this account.', 'yatoon-menu-online-ordering' ) );
	}
	if ( $user || ! $email_authoritative ) {
		return new WP_Error( 'social_link_required', __( 'Sign in or create an account with email first, then link Google from your account.', 'yatoon-menu-online-ordering' ) );
	}
	return 0;
}

/** Hold a verified social identity for a few minutes while the phone step is completed. */
function yatoon_social_phone_ticket( $data ) {
	$ticket = wp_generate_password( 32, false, false );
	set_transient( 'yatoon_social_' . $ticket, $data, 15 * MINUTE_IN_SECONDS );
	return $ticket;
}

function yatoon_social_phone_response( $ticket, $user_id, $name, $email ) {
	$phone = $user_id ? yatoon_normalize_phone( get_user_meta( $user_id, 'yatoon_phone', true ) ) : '';
	return array(
		'phoneRequired' => true,
		'ticket'        => $ticket,
		'method'        => yatoon_account_verify_method(),
		'name'          => $name,
		'email'         => $email,
		'phone'         => $phone,
		'resendIn'      => 0,
	);
}

/**
 * Finish a verified social sign-in: either sign the customer in, or ask for the phone number first.
 * Replaces the sign-in tail of the Google, Facebook and Apple handlers. Always ends the request.
 */
function yatoon_social_finish( $email, $args ) {
	$email = sanitize_email( $email );
	$check = yatoon_social_precheck( $email, $args );
	if ( is_wp_error( $check ) ) {
		wp_send_json_error( $check->get_error_message() );
	}

	$google_link = ( $args['provider'] ?? '' ) === 'google' && $check && get_current_user_id() === (int) $check;
	if ( ! $google_link && yatoon_social_phone_gate_needed( (int) $check ) ) {
		$ticket = yatoon_social_phone_ticket( array( 'email' => $email, 'args' => $args, 'user_id' => (int) $check, 'direct' => false ) );
		wp_send_json_success( yatoon_social_phone_response( $ticket, (int) $check, (string) ( $args['name'] ?? '' ), $email ) );
	}

	$result = yatoon_auth_login_or_create_social_user( $email, $args );
	if ( is_wp_error( $result ) ) {
		wp_send_json_error( $result->get_error_message() );
	}
	yatoon_account_sign_in( (int) $result );
	wp_send_json_success( yatoon_auth_payload( (int) $result ) );
}

/** Apple can return only its stable ID (no email) for a customer who linked before. */
function yatoon_social_finish_existing_user( $user_id ) {
	$user_id = (int) $user_id;
	if ( yatoon_social_phone_gate_needed( $user_id ) ) {
		$user   = get_userdata( $user_id );
		$ticket = yatoon_social_phone_ticket( array( 'email' => $user ? $user->user_email : '', 'args' => array(), 'user_id' => $user_id, 'direct' => true ) );
		wp_send_json_success( yatoon_social_phone_response( $ticket, $user_id, $user ? $user->display_name : '', $user ? $user->user_email : '' ) );
	}
	yatoon_account_sign_in( $user_id );
	wp_send_json_success( yatoon_auth_payload( $user_id ) );
}

/**
 * Second step for a social sign-in: save the phone number, and in SMS mode confirm it with a code.
 * First call (no code) sends the code; second call (with code) completes the sign-in.
 */
function yatoon_ajax_auth_social_phone() {
	check_ajax_referer( 'yatoon_order_nonce', 'nonce' );
	if ( ! yatoon_setting( 'customer_accounts_enabled', 1 ) ) {
		wp_send_json_error( __( 'Customer accounts are disabled.', 'yatoon-menu-online-ordering' ) );
	}

	$ticket = sanitize_text_field( wp_unslash( $_POST['ticket'] ?? '' ) );
	$data   = '' !== $ticket ? get_transient( 'yatoon_social_' . $ticket ) : false;
	if ( ! is_array( $data ) ) {
		wp_send_json_error( __( 'Your sign-in session expired. Please sign in again.', 'yatoon-menu-online-ordering' ) );
	}

	$phone = yatoon_normalize_phone( sanitize_text_field( wp_unslash( $_POST['phone'] ?? '' ) ) );
	if ( '' === $phone ) {
		wp_send_json_error( __( 'Please enter a valid phone number.', 'yatoon-menu-online-ordering' ) );
	}

	$user_id = (int) ( $data['user_id'] ?? 0 );
	$sms     = 'sms' === yatoon_account_verify_method();
	if ( $sms ) {
		if ( yatoon_account_phone_taken( $phone, $user_id ) ) {
			wp_send_json_error( __( 'That phone number is already linked to another account.', 'yatoon-menu-online-ordering' ) );
		}
		$code = preg_replace( '/\D+/', '', sanitize_text_field( wp_unslash( $_POST['code'] ?? '' ) ) );
		if ( '' === $code ) {
			$issued = yatoon_account_issue_code( 'sms', $phone );
			if ( is_wp_error( $issued ) && 'yatoon_cooldown' !== $issued->get_error_code() ) {
				wp_send_json_error( $issued->get_error_message() );
			}
			wp_send_json_success( array(
				'codeSent'    => true,
				'destination' => yatoon_account_mask( 'sms', $phone ),
				'resendIn'    => max( yatoon_account_cooldown_left( 'sms', $phone ), 0 ),
			) );
		}
		$checked = yatoon_account_check_code( 'sms', $phone, $code );
		if ( is_wp_error( $checked ) ) {
			wp_send_json_error( $checked->get_error_message() );
		}
	}

	if ( ! empty( $data['direct'] ) ) {
		$result = $user_id;
	} else {
		$result = yatoon_auth_login_or_create_social_user( (string) $data['email'], (array) $data['args'] );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( $result->get_error_message() );
		}
	}
	$result = (int) $result;
	delete_transient( 'yatoon_social_' . $ticket );

	update_user_meta( $result, 'yatoon_phone', $phone );
	if ( $sms ) {
		update_user_meta( $result, 'yatoon_phone_verified', 1 );
		update_user_meta( $result, 'yatoon_verified_phone', $phone );
	} else {
		delete_user_meta( $result, 'yatoon_phone_verified' );
		delete_user_meta( $result, 'yatoon_verified_phone' );
	}

	yatoon_account_sign_in( $result );
	wp_send_json_success( yatoon_auth_payload( $result ) );
}

/* ── Admin: Checkout & language > Customer sign-up ────────────────────────── */

function yatoon_account_save_signup_settings() {
	if ( ! isset( $_POST['yatoon_workflow_settings'], $_POST['yatoon_signup_settings'] ) || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ?? '' ) ), 'yatoon_workflow_settings' ) ) {
		return;
	}
	$phone = sanitize_key( wp_unslash( $_POST['register_phone'] ?? 'optional' ) );
	update_option( 'yatoon_menu_register_phone', in_array( $phone, array( 'off', 'optional', 'required' ), true ) ? $phone : 'optional' );
	update_option( 'yatoon_menu_register_verify', 'sms' === sanitize_key( wp_unslash( $_POST['register_verify'] ?? 'email' ) ) ? 'sms' : 'email' );
	update_option( 'yatoon_menu_passkeys_enabled', isset( $_POST['passkeys_enabled'] ) ? 1 : 0 );
}

function yatoon_account_signup_settings_card() {
	$phone     = sanitize_key( (string) yatoon_setting( 'register_phone', 'optional' ) );
	$phone     = in_array( $phone, array( 'off', 'optional', 'required' ), true ) ? $phone : 'optional';
	$verify    = 'sms' === sanitize_key( (string) yatoon_setting( 'register_verify', 'email' ) ) ? 'sms' : 'email';
	$available = yatoon_account_sms_available();
	?>
	<div class="yatoon-card">
		<h2><?php esc_html_e( 'Customer sign-up', 'yatoon-menu-online-ordering' ); ?></h2>
		<p><?php esc_html_e( 'Applies when customers create an account, including their first sign-in with Google, Facebook or Apple. Existing customers are never locked out; checkout keeps its own phone rule.', 'yatoon-menu-online-ordering' ); ?></p>
		<input type="hidden" name="yatoon_signup_settings" value="1">
		<div class="yatoon-form-grid">
			<label><?php esc_html_e( 'Phone number on sign-up', 'yatoon-menu-online-ordering' ); ?>
				<select name="register_phone">
					<option value="off" <?php selected( $phone, 'off' ); ?>><?php esc_html_e( 'Do not ask', 'yatoon-menu-online-ordering' ); ?></option>
					<option value="optional" <?php selected( $phone, 'optional' ); ?>><?php esc_html_e( 'Ask, but optional', 'yatoon-menu-online-ordering' ); ?></option>
					<option value="required" <?php selected( $phone, 'required' ); ?>><?php esc_html_e( 'Required', 'yatoon-menu-online-ordering' ); ?></option>
				</select>
			</label>
			<label><?php esc_html_e( 'Confirm new accounts with', 'yatoon-menu-online-ordering' ); ?>
				<select name="register_verify">
					<option value="email" <?php selected( $verify, 'email' ); ?>><?php esc_html_e( 'Email code', 'yatoon-menu-online-ordering' ); ?></option>
					<option value="sms" <?php selected( $verify, 'sms' ); ?> <?php disabled( ! $available ); ?>><?php esc_html_e( 'Text message (SMS) code', 'yatoon-menu-online-ordering' ); ?></option>
				</select>
			</label>
		</div>
		<p class="description">
			<?php esc_html_e( 'Email code: customers receive a 6-digit code by email. Text message code: customers receive the code by SMS instead, the phone number becomes required, and a verified number can belong to one account only. A number confirmed this way is not asked for again at checkout.', 'yatoon-menu-online-ordering' ); ?>
			<?php if ( ! $available ) : ?>
				<br><strong><?php esc_html_e( 'SMS is not available yet: it needs Yatoon Pro with Twilio SMS switched on and filled in under Settings. Until then new accounts are confirmed by email code, and a phone number can still be collected without verification.', 'yatoon-menu-online-ordering' ); ?></strong>
			<?php endif; ?>
		</p>
		<?php if ( function_exists( 'yatoon_passkey_settings_row' ) ) { yatoon_passkey_settings_row(); } ?>
	</div>
	<?php
}

/* ── Markup helpers for the account sheet ─────────────────────────────────── */

/** Country code + national number field used on Create account and the social "one more step" panel. */
function yatoon_account_phone_field( $id, $required ) {
	$countries = function_exists( 'yatoon_phone_countries' ) ? yatoon_phone_countries() : array();
	$selected  = function_exists( 'yatoon_default_phone_country' ) ? yatoon_default_phone_country() : '';
	$sms       = 'sms' === yatoon_account_verify_method();
	?>
	<div class="yatoon-auth-field yatoon-auth-phone-field">
		<label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $required ? __( 'Phone *', 'yatoon-menu-online-ordering' ) : __( 'Phone (optional)', 'yatoon-menu-online-ordering' ) ); ?></label>
		<div class="yatoon-auth-phone-row">
			<select id="<?php echo esc_attr( $id ); ?>-country" class="yatoon-auth-phone-country" autocomplete="off" aria-label="<?php esc_attr_e( 'Phone country code', 'yatoon-menu-online-ordering' ); ?>">
				<?php foreach ( $countries as $code => $country ) : ?>
					<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $selected, $code ); ?>><?php echo esc_html( $country[0] . ( $country[1] ? ' +' . $country[1] : '' ) ); ?></option>
				<?php endforeach; ?>
			</select>
			<input id="<?php echo esc_attr( $id ); ?>" type="tel" inputmode="tel" autocomplete="tel-national" placeholder="<?php esc_attr_e( 'Phone number', 'yatoon-menu-online-ordering' ); ?>">
		</div>
		<?php if ( $sms ) : ?>
			<small class="yatoon-auth-hint"><?php esc_html_e( 'We will text you a verification code.', 'yatoon-menu-online-ordering' ); ?></small>
		<?php endif; ?>
	</div>
	<?php
}

/** The "enter your code" and "one more step" panels. Shown by the script after sign-up or a social sign-in. */
function yatoon_account_step_panels() {
	?>
	<div class="yatoon-auth-panel" data-panel="verify">
		<h3 class="yatoon-auth-title"><?php esc_html_e( 'Enter your code', 'yatoon-menu-online-ordering' ); ?></h3>
		<p id="yatoon-verify-sub" class="yatoon-auth-sub"></p>
		<div class="yatoon-auth-field"><label for="yatoon-verify-code"><?php esc_html_e( 'Verification code', 'yatoon-menu-online-ordering' ); ?></label><input id="yatoon-verify-code" class="yatoon-auth-code" type="text" inputmode="numeric" pattern="[0-9]*" maxlength="6" autocomplete="one-time-code" placeholder="000000"></div>
		<button id="yatoon-verify-submit" class="yatoon-auth-submit" type="button"><?php esc_html_e( 'Verify and continue', 'yatoon-menu-online-ordering' ); ?></button>
		<p class="yatoon-auth-steps"><button id="yatoon-verify-resend" class="yatoon-auth-link" type="button"><?php esc_html_e( 'Resend code', 'yatoon-menu-online-ordering' ); ?></button><button id="yatoon-verify-back" class="yatoon-auth-link" type="button"><?php esc_html_e( 'Back', 'yatoon-menu-online-ordering' ); ?></button></p>
	</div>
	<div class="yatoon-auth-panel" data-panel="social-phone">
		<h3 class="yatoon-auth-title"><?php esc_html_e( 'One more step', 'yatoon-menu-online-ordering' ); ?></h3>
		<p id="yatoon-social-sub" class="yatoon-auth-sub"></p>
		<?php yatoon_account_phone_field( 'yatoon-social-phone', true ); ?>
		<div id="yatoon-social-code-field" class="yatoon-auth-field" hidden><label for="yatoon-social-code"><?php esc_html_e( 'Verification code', 'yatoon-menu-online-ordering' ); ?></label><input id="yatoon-social-code" class="yatoon-auth-code" type="text" inputmode="numeric" pattern="[0-9]*" maxlength="6" autocomplete="one-time-code" placeholder="000000"></div>
		<button id="yatoon-social-submit" class="yatoon-auth-submit" type="button"><?php esc_html_e( 'Continue', 'yatoon-menu-online-ordering' ); ?></button>
		<p class="yatoon-auth-steps"><button id="yatoon-social-resend" class="yatoon-auth-link" type="button" hidden><?php esc_html_e( 'Resend code', 'yatoon-menu-online-ordering' ); ?></button><button id="yatoon-social-back" class="yatoon-auth-link" type="button"><?php esc_html_e( 'Cancel', 'yatoon-menu-online-ordering' ); ?></button></p>
	</div>
	<?php
}
