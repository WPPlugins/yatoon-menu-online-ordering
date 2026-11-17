<?php
/**
 * Passkey sign-in for customer accounts (WebAuthn).
 *
 * Customers add a passkey from their account, then sign in with Face ID,
 * Touch ID, Windows Hello or the phone's screen lock. Only the public key is
 * stored on the site; the private key never leaves the customer's device.
 * Attestation is not requested ("none"), so no certificate chains are handled.
 * Supported keys: ES256 (P-256) and RS256, which cover every current platform.
 *
 * @package YatoonMenu
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'wp_ajax_nopriv_yatoon_passkey_login_options', 'yatoon_ajax_passkey_login_options' );
add_action( 'wp_ajax_yatoon_passkey_login_options', 'yatoon_ajax_passkey_login_options' );
add_action( 'wp_ajax_nopriv_yatoon_passkey_login', 'yatoon_ajax_passkey_login' );
add_action( 'wp_ajax_yatoon_passkey_login', 'yatoon_ajax_passkey_login' );
add_action( 'wp_ajax_yatoon_passkey_register_options', 'yatoon_ajax_passkey_register_options' );
add_action( 'wp_ajax_yatoon_passkey_register', 'yatoon_ajax_passkey_register' );
add_action( 'wp_ajax_yatoon_passkey_list', 'yatoon_ajax_passkey_list' );
add_action( 'wp_ajax_yatoon_passkey_delete', 'yatoon_ajax_passkey_delete' );
add_action( 'wp_login', 'yatoon_passkey_flag_fresh_login', 10, 2 );

const YATOON_PASSKEY_MAX_PER_USER = 10;
const YATOON_PASSKEY_CHALLENGE_TTL = 300;

/* ── Settings ─────────────────────────────────────────────────────────────── */

/** Browsers only offer passkeys on HTTPS pages (and on localhost while developing). */
function yatoon_passkey_secure_site() {
	$host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	return 'https' === wp_parse_url( home_url(), PHP_URL_SCHEME ) || 'localhost' === $host || '127.0.0.1' === $host;
}

function yatoon_passkeys_enabled() {
	return (int) yatoon_setting( 'customer_accounts_enabled', 1 ) === 1
		&& (int) get_option( 'yatoon_menu_passkeys_enabled', 1 ) === 1
		&& yatoon_passkey_secure_site()
		&& function_exists( 'openssl_verify' );
}

/** Relying party ID: the site's host name, without port. */
function yatoon_passkey_rp_id() {
	return strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
}

/** Origins a sign-in may come from: the public site and, if different, the WordPress address. */
function yatoon_passkey_origins() {
	$origins = array();
	foreach ( array( home_url(), site_url() ) as $url ) {
		$parts = wp_parse_url( $url );
		if ( empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			continue;
		}
		$origins[] = strtolower( $parts['scheme'] . '://' . $parts['host'] ) . ( empty( $parts['port'] ) ? '' : ':' . (int) $parts['port'] );
	}
	return array_values( array_unique( $origins ) );
}

/* ── Encoding helpers ─────────────────────────────────────────────────────── */

function yatoon_passkey_b64u_encode( $bytes ) {
	return rtrim( strtr( base64_encode( $bytes ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- WebAuthn uses base64url for binary values.
}

/** Strict base64url decode; returns null for anything that is not base64url. */
function yatoon_passkey_b64u_decode( $text ) {
	$text = (string) $text;
	if ( '' === $text || ! preg_match( '/^[A-Za-z0-9_-]+$/D', $text ) ) {
		return null;
	}
	$decoded = base64_decode( strtr( $text, '-_', '+/' ) . str_repeat( '=', ( 4 - strlen( $text ) % 4 ) % 4 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- WebAuthn uses base64url for binary values.
	return false === $decoded ? null : $decoded;
}

/**
 * Minimal CBOR decoder for WebAuthn: integers, byte and text strings, arrays,
 * maps and simple values with definite lengths. Throws on anything else.
 *
 * @param string $data   CBOR bytes.
 * @param int    $offset Read position, advanced past the decoded item.
 * @param int    $depth  Nesting guard.
 * @return mixed
 * @throws UnexpectedValueException On malformed or unsupported input.
 */
function yatoon_passkey_cbor_decode( $data, &$offset, $depth = 0 ) {
	if ( $depth > 16 || $offset >= strlen( $data ) ) {
		throw new UnexpectedValueException( 'cbor' );
	}
	$initial = ord( $data[ $offset++ ] );
	$major   = $initial >> 5;
	$info    = $initial & 31;
	if ( $info < 24 ) {
		$value = $info;
	} elseif ( $info <= 27 ) {
		$size = 1 << ( $info - 24 );
		if ( $offset + $size > strlen( $data ) ) {
			throw new UnexpectedValueException( 'cbor' );
		}
		$value = 0;
		for ( $i = 0; $i < $size; $i++ ) {
			$value = ( $value << 8 ) | ord( $data[ $offset + $i ] );
		}
		$offset += $size;
		if ( $value < 0 ) {
			throw new UnexpectedValueException( 'cbor' );
		}
	} else {
		throw new UnexpectedValueException( 'cbor' ); // Indefinite lengths are never used here.
	}
	switch ( $major ) {
		case 0:
			return $value;
		case 1:
			return -1 - $value;
		case 2:
		case 3:
			if ( $value > strlen( $data ) - $offset ) {
				throw new UnexpectedValueException( 'cbor' );
			}
			$bytes   = substr( $data, $offset, $value );
			$offset += $value;
			return $bytes;
		case 4:
			$list = array();
			for ( $i = 0; $i < $value; $i++ ) {
				$list[] = yatoon_passkey_cbor_decode( $data, $offset, $depth + 1 );
			}
			return $list;
		case 5:
			$map = array();
			for ( $i = 0; $i < $value; $i++ ) {
				$key = yatoon_passkey_cbor_decode( $data, $offset, $depth + 1 );
				if ( ! is_int( $key ) && ! is_string( $key ) ) {
					throw new UnexpectedValueException( 'cbor' );
				}
				$map[ $key ] = yatoon_passkey_cbor_decode( $data, $offset, $depth + 1 );
			}
			return $map;
		case 7:
			if ( 20 === $value ) {
				return false;
			}
			if ( 21 === $value ) {
				return true;
			}
			if ( 22 === $value ) {
				return null;
			}
	}
	throw new UnexpectedValueException( 'cbor' );
}

function yatoon_passkey_der_length( $length ) {
	if ( $length < 128 ) {
		return chr( $length );
	}
	$bytes = ltrim( pack( 'N', $length ), "\0" );
	return chr( 0x80 | strlen( $bytes ) ) . $bytes;
}

function yatoon_passkey_der( $tag, $content ) {
	return chr( $tag ) . yatoon_passkey_der_length( strlen( $content ) ) . $content;
}

/** Convert a COSE public key (map) to a PEM key OpenSSL can verify with. */
function yatoon_passkey_cose_to_pem( $cose ) {
	if ( ! is_array( $cose ) || ! isset( $cose[1], $cose[3] ) ) {
		return null;
	}
	$der = '';
	if ( 2 === $cose[1] && -7 === $cose[3] ) { // EC2, ES256 on P-256.
		if ( ( $cose[-1] ?? 0 ) !== 1 || ! is_string( $cose[-2] ?? null ) || ! is_string( $cose[-3] ?? null ) || 32 !== strlen( $cose[-2] ) || 32 !== strlen( $cose[-3] ) ) {
			return null;
		}
		$der = hex2bin( '3059301306072a8648ce3d020106082a8648ce3d030107034200' ) . "\x04" . $cose[-2] . $cose[-3];
	} elseif ( 3 === $cose[1] && -257 === $cose[3] ) { // RSA, RS256.
		$n = $cose[-1] ?? null;
		$e = $cose[-2] ?? null;
		if ( ! is_string( $n ) || ! is_string( $e ) || strlen( $n ) < 256 || '' === $e ) {
			return null;
		}
		$int = static function ( $bytes ) {
			$bytes = ltrim( $bytes, "\0" );
			if ( '' === $bytes || ord( $bytes[0] ) > 127 ) {
				$bytes = "\0" . $bytes;
			}
			return yatoon_passkey_der( 0x02, $bytes );
		};
		$key = yatoon_passkey_der( 0x30, $int( $n ) . $int( $e ) );
		$alg = yatoon_passkey_der( 0x30, hex2bin( '06092a864886f70d010101' ) . "\x05\x00" );
		$der = yatoon_passkey_der( 0x30, $alg . yatoon_passkey_der( 0x03, "\0" . $key ) );
	} else {
		return null;
	}
	return "-----BEGIN PUBLIC KEY-----\n" . chunk_split( base64_encode( $der ), 64, "\n" ) . "-----END PUBLIC KEY-----\n"; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- PEM encoding.
}

/* ── Verification (pure functions, no WordPress state) ────────────────────── */

/**
 * Check clientDataJSON against the expected ceremony, challenge and origins.
 *
 * @return true|WP_Error
 */
function yatoon_passkey_check_client_data( $client_data_json, $type, $challenge, $origins ) {
	$client = json_decode( (string) $client_data_json, true );
	if ( ! is_array( $client ) || ( $client['type'] ?? '' ) !== $type ) {
		return new WP_Error( 'passkey_client', 'type' );
	}
	if ( ! is_string( $client['challenge'] ?? null ) || ! hash_equals( (string) $challenge, $client['challenge'] ) ) {
		return new WP_Error( 'passkey_client', 'challenge' );
	}
	if ( ! in_array( strtolower( (string) ( $client['origin'] ?? '' ) ), (array) $origins, true ) || ! empty( $client['crossOrigin'] ) ) {
		return new WP_Error( 'passkey_client', 'origin' );
	}
	return true;
}

/**
 * Check the authenticator data header: relying party, user presence and verification.
 *
 * @return array|WP_Error Parsed header: flags, count.
 */
function yatoon_passkey_check_auth_data( $auth_data, $rp_id ) {
	if ( strlen( (string) $auth_data ) < 37 ) {
		return new WP_Error( 'passkey_data', 'short' );
	}
	if ( ! hash_equals( hash( 'sha256', $rp_id, true ), substr( $auth_data, 0, 32 ) ) ) {
		return new WP_Error( 'passkey_data', 'rp' );
	}
	$flags = ord( $auth_data[32] );
	if ( ! ( $flags & 0x01 ) || ! ( $flags & 0x04 ) ) { // User present and user verified.
		return new WP_Error( 'passkey_data', 'flags' );
	}
	$count = unpack( 'N', substr( $auth_data, 33, 4 ) );
	return array(
		'flags' => $flags,
		'count' => (int) $count[1],
	);
}

/**
 * Verify a registration (navigator.credentials.create) response.
 *
 * @return array|WP_Error { id: raw credential id, pem, count }.
 */
function yatoon_passkey_verify_registration( $challenge, $client_data_json, $attestation_object, $rp_id, $origins ) {
	$client = yatoon_passkey_check_client_data( $client_data_json, 'webauthn.create', $challenge, $origins );
	if ( is_wp_error( $client ) ) {
		return $client;
	}
	try {
		$offset = 0;
		$object = yatoon_passkey_cbor_decode( (string) $attestation_object, $offset );
	} catch ( UnexpectedValueException $e ) {
		return new WP_Error( 'passkey_data', 'cbor' );
	}
	if ( ! is_array( $object ) || ! is_string( $object['authData'] ?? null ) ) {
		return new WP_Error( 'passkey_data', 'attestation' );
	}
	$auth_data = $object['authData'];
	$header    = yatoon_passkey_check_auth_data( $auth_data, $rp_id );
	if ( is_wp_error( $header ) ) {
		return $header;
	}
	if ( ! ( $header['flags'] & 0x40 ) || strlen( $auth_data ) < 55 ) { // Attested credential data must be present.
		return new WP_Error( 'passkey_data', 'credential' );
	}
	$length = unpack( 'n', substr( $auth_data, 53, 2 ) );
	$length = (int) $length[1];
	if ( $length < 16 || $length > 1023 || strlen( $auth_data ) < 55 + $length + 1 ) {
		return new WP_Error( 'passkey_data', 'credential' );
	}
	$id     = substr( $auth_data, 55, $length );
	$offset = 55 + $length;
	try {
		$cose = yatoon_passkey_cbor_decode( $auth_data, $offset );
	} catch ( UnexpectedValueException $e ) {
		return new WP_Error( 'passkey_data', 'key' );
	}
	$pem = yatoon_passkey_cose_to_pem( $cose );
	if ( ! $pem || false === openssl_pkey_get_public( $pem ) ) {
		return new WP_Error( 'passkey_key', 'unsupported' );
	}
	return array(
		'id'    => $id,
		'pem'   => $pem,
		'count' => $header['count'],
	);
}

/**
 * Verify a sign-in (navigator.credentials.get) response against a stored key.
 *
 * @return int|WP_Error New signature counter.
 */
function yatoon_passkey_verify_assertion( $challenge, $client_data_json, $auth_data, $signature, $pem, $stored_count, $rp_id, $origins ) {
	$client = yatoon_passkey_check_client_data( $client_data_json, 'webauthn.get', $challenge, $origins );
	if ( is_wp_error( $client ) ) {
		return $client;
	}
	$header = yatoon_passkey_check_auth_data( $auth_data, $rp_id );
	if ( is_wp_error( $header ) ) {
		return $header;
	}
	if ( 1 !== openssl_verify( $auth_data . hash( 'sha256', (string) $client_data_json, true ), (string) $signature, (string) $pem, OPENSSL_ALGO_SHA256 ) ) {
		return new WP_Error( 'passkey_signature', 'signature' );
	}
	// A counter that stops increasing points to a cloned key; synced passkeys always report 0.
	if ( ( $header['count'] > 0 || $stored_count > 0 ) && $header['count'] <= (int) $stored_count ) {
		return new WP_Error( 'passkey_counter', 'counter' );
	}
	return $header['count'];
}

/* ── Storage ──────────────────────────────────────────────────────────────── */

function yatoon_passkey_get_all( $user_id ) {
	$list = get_user_meta( (int) $user_id, 'yatoon_passkeys', true );
	return is_array( $list ) ? $list : array();
}

/** Random per-user handle given to the authenticator instead of anything personal. */
function yatoon_passkey_user_handle( $user_id, $create = false ) {
	$handle = (string) get_user_meta( (int) $user_id, 'yatoon_passkey_handle', true );
	if ( '' === $handle && $create ) {
		$handle = yatoon_passkey_b64u_encode( random_bytes( 32 ) );
		update_user_meta( (int) $user_id, 'yatoon_passkey_handle', $handle );
	}
	return $handle;
}

function yatoon_passkey_user_by_handle( $handle ) {
	if ( ! is_string( $handle ) || ! preg_match( '/^[A-Za-z0-9_-]{43}$/D', $handle ) ) {
		return 0;
	}
	$ids = get_users(
		array(
			'meta_key'   => 'yatoon_passkey_handle', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One indexed lookup per sign-in.
			'meta_value' => $handle, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- One indexed lookup per sign-in.
			'number'     => 1,
			'fields'     => 'ids',
		)
	);
	return $ids ? (int) $ids[0] : 0;
}

/** Passkeys as shown to the customer: no key material. */
function yatoon_passkey_public_list( $user_id ) {
	$out = array();
	foreach ( yatoon_passkey_get_all( $user_id ) as $id => $key ) {
		$out[] = array(
			'id'       => (string) $id,
			'label'    => (string) ( $key['label'] ?? '' ),
			'created'  => gmdate( 'c', (int) ( $key['created'] ?? 0 ) ),
			'lastUsed' => empty( $key['used'] ) ? '' : gmdate( 'c', (int) $key['used'] ),
		);
	}
	return $out;
}

/** Accounts that can use passkeys here: signed-up customers, not site administrators. */
function yatoon_passkey_user_allowed( $user_id ) {
	$user = get_userdata( (int) $user_id );
	if ( ! $user || user_can( $user, 'manage_options' ) ) {
		return false;
	}
	return ! ( function_exists( 'yatoon_account_is_pending_user' ) && yatoon_account_is_pending_user( $user ) );
}

/* ── Challenges ───────────────────────────────────────────────────────────── */

function yatoon_passkey_issue_challenge( $ceremony, $user_id = 0 ) {
	$token     = yatoon_passkey_b64u_encode( random_bytes( 24 ) );
	$challenge = yatoon_passkey_b64u_encode( random_bytes( 32 ) );
	set_transient(
		'yatoon_pk_' . $token,
		array(
			'challenge' => $challenge,
			'ceremony'  => $ceremony,
			'user'      => (int) $user_id,
		),
		YATOON_PASSKEY_CHALLENGE_TTL
	);
	return array( $token, $challenge );
}

/** Each challenge works once: it is removed as soon as it is read. */
function yatoon_passkey_take_challenge( $token, $ceremony, $user_id = 0 ) {
	if ( ! is_string( $token ) || ! preg_match( '/^[A-Za-z0-9_-]{32}$/D', $token ) ) {
		return null;
	}
	$stored = get_transient( 'yatoon_pk_' . $token );
	delete_transient( 'yatoon_pk_' . $token );
	if ( ! is_array( $stored ) || ( $stored['ceremony'] ?? '' ) !== $ceremony || (int) ( $stored['user'] ?? 0 ) !== (int) $user_id ) {
		return null;
	}
	return (string) $stored['challenge'];
}

/* ── AJAX ─────────────────────────────────────────────────────────────────── */

function yatoon_passkey_guard( $signed_in ) {
	check_ajax_referer( 'yatoon_order_nonce', 'nonce' );
	if ( ! yatoon_passkeys_enabled() ) {
		wp_send_json_error( __( 'Passkey sign-in is not available on this site.', 'yatoon-menu-online-ordering' ) );
	}
	if ( $signed_in && ( ! is_user_logged_in() || ! yatoon_passkey_user_allowed( get_current_user_id() ) ) ) {
		wp_send_json_error( __( 'Please sign in to your customer account first.', 'yatoon-menu-online-ordering' ) );
	}
}

function yatoon_passkey_post( $key ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in yatoon_passkey_guard().
	return isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
}

function yatoon_ajax_passkey_login_options() {
	yatoon_passkey_guard( false );
	if ( ! yatoon_rate_limit_ok( 'passkey_opt_' . yatoon_get_request_ip(), 40, 15 * MINUTE_IN_SECONDS ) ) {
		wp_send_json_error( __( 'Too many sign-in attempts. Please wait a few minutes and try again.', 'yatoon-menu-online-ordering' ) );
	}
	list( $token, $challenge ) = yatoon_passkey_issue_challenge( 'get' );
	wp_send_json_success(
		array(
			'token'     => $token,
			'publicKey' => array(
				'challenge'        => $challenge,
				'rpId'             => yatoon_passkey_rp_id(),
				'timeout'          => 120000,
				'userVerification' => 'required',
				'allowCredentials' => array(),
			),
		)
	);
}

function yatoon_ajax_passkey_login() {
	yatoon_passkey_guard( false );
	$failed = __( 'That passkey could not be used. Please sign in another way.', 'yatoon-menu-online-ordering' );
	if ( ! yatoon_rate_limit_ok( 'passkey_login_' . yatoon_get_request_ip(), 20, 15 * MINUTE_IN_SECONDS ) ) {
		wp_send_json_error( __( 'Too many sign-in attempts. Please wait a few minutes and try again.', 'yatoon-menu-online-ordering' ) );
	}
	$challenge = yatoon_passkey_take_challenge( yatoon_passkey_post( 'token' ), 'get' );
	if ( null === $challenge ) {
		wp_send_json_error( __( 'The sign-in request expired. Please try again.', 'yatoon-menu-online-ordering' ) );
	}
	$id        = yatoon_passkey_post( 'id' );
	$client    = yatoon_passkey_b64u_decode( yatoon_passkey_post( 'clientDataJSON' ) );
	$auth_data = yatoon_passkey_b64u_decode( yatoon_passkey_post( 'authenticatorData' ) );
	$signature = yatoon_passkey_b64u_decode( yatoon_passkey_post( 'signature' ) );
	$user_id   = yatoon_passkey_user_by_handle( yatoon_passkey_b64u_encode( (string) yatoon_passkey_b64u_decode( yatoon_passkey_post( 'userHandle' ) ) ) );
	$keys      = $user_id ? yatoon_passkey_get_all( $user_id ) : array();
	if ( null === $client || null === $auth_data || null === $signature || ! isset( $keys[ $id ] ) ) {
		wp_send_json_error( __( 'This passkey is no longer linked to an account here. Please sign in another way, then add it again.', 'yatoon-menu-online-ordering' ) );
	}
	if ( ! yatoon_passkey_user_allowed( $user_id ) ) {
		wp_send_json_error( $failed );
	}
	$count = yatoon_passkey_verify_assertion( $challenge, $client, $auth_data, $signature, $keys[ $id ]['pem'] ?? '', (int) ( $keys[ $id ]['count'] ?? 0 ), yatoon_passkey_rp_id(), yatoon_passkey_origins() );
	if ( is_wp_error( $count ) ) {
		wp_send_json_error( $failed );
	}
	$keys[ $id ]['count'] = $count;
	$keys[ $id ]['used']  = time();
	update_user_meta( $user_id, 'yatoon_passkeys', $keys );
	yatoon_account_sign_in( $user_id );
	wp_send_json_success( yatoon_auth_payload( $user_id ) );
}

function yatoon_ajax_passkey_register_options() {
	yatoon_passkey_guard( true );
	$user_id = get_current_user_id();
	$keys    = yatoon_passkey_get_all( $user_id );
	if ( count( $keys ) >= YATOON_PASSKEY_MAX_PER_USER ) {
		wp_send_json_error( __( 'You already have the maximum number of passkeys. Remove one first.', 'yatoon-menu-online-ordering' ) );
	}
	$user                      = wp_get_current_user();
	list( $token, $challenge ) = yatoon_passkey_issue_challenge( 'create', $user_id );
	$exclude                   = array();
	foreach ( array_keys( $keys ) as $id ) {
		$exclude[] = array(
			'type' => 'public-key',
			'id'   => (string) $id,
		);
	}
	$restaurant = (string) yatoon_setting( 'restaurant_name', get_bloginfo( 'name' ) );
	wp_send_json_success(
		array(
			'token'     => $token,
			'publicKey' => array(
				'challenge'              => $challenge,
				'rp'                     => array(
					'id'   => yatoon_passkey_rp_id(),
					'name' => '' !== $restaurant ? $restaurant : yatoon_passkey_rp_id(),
				),
				'user'                   => array(
					'id'          => yatoon_passkey_user_handle( $user_id, true ),
					'name'        => (string) $user->user_email,
					'displayName' => (string) ( $user->display_name ? $user->display_name : $user->user_email ),
				),
				'pubKeyCredParams'       => array(
					array(
						'type' => 'public-key',
						'alg'  => -7,
					),
					array(
						'type' => 'public-key',
						'alg'  => -257,
					),
				),
				'timeout'                => 120000,
				'attestation'            => 'none',
				'excludeCredentials'     => $exclude,
				'authenticatorSelection' => array(
					'residentKey'        => 'required',
					'requireResidentKey' => true,
					'userVerification'   => 'required',
				),
			),
		)
	);
}

function yatoon_ajax_passkey_register() {
	yatoon_passkey_guard( true );
	$user_id   = get_current_user_id();
	$challenge = yatoon_passkey_take_challenge( yatoon_passkey_post( 'token' ), 'create', $user_id );
	if ( null === $challenge ) {
		wp_send_json_error( __( 'The request expired. Please try again.', 'yatoon-menu-online-ordering' ) );
	}
	$client      = yatoon_passkey_b64u_decode( yatoon_passkey_post( 'clientDataJSON' ) );
	$attestation = yatoon_passkey_b64u_decode( yatoon_passkey_post( 'attestationObject' ) );
	$result      = ( null === $client || null === $attestation ) ? new WP_Error( 'passkey_data', 'input' ) : yatoon_passkey_verify_registration( $challenge, $client, $attestation, yatoon_passkey_rp_id(), yatoon_passkey_origins() );
	if ( is_wp_error( $result ) ) {
		wp_send_json_error( __( 'This device could not create a passkey. Please try again or use another device.', 'yatoon-menu-online-ordering' ) );
	}
	$keys = yatoon_passkey_get_all( $user_id );
	$id   = yatoon_passkey_b64u_encode( $result['id'] );
	if ( count( $keys ) >= YATOON_PASSKEY_MAX_PER_USER && ! isset( $keys[ $id ] ) ) {
		wp_send_json_error( __( 'You already have the maximum number of passkeys. Remove one first.', 'yatoon-menu-online-ordering' ) );
	}
	$label       = mb_substr( trim( preg_replace( '/[^\p{L}\p{N} ._()-]/u', '', yatoon_passkey_post( 'label' ) ) ), 0, 40 );
	$keys[ $id ] = array(
		'pem'     => $result['pem'],
		'count'   => $result['count'],
		'label'   => '' !== $label ? $label : __( 'Passkey', 'yatoon-menu-online-ordering' ),
		'created' => time(),
		'used'    => 0,
	);
	update_user_meta( $user_id, 'yatoon_passkeys', $keys );
	wp_send_json_success( array( 'passkeys' => yatoon_passkey_public_list( $user_id ) ) );
}

function yatoon_ajax_passkey_list() {
	yatoon_passkey_guard( true );
	wp_send_json_success( array( 'passkeys' => yatoon_passkey_public_list( get_current_user_id() ) ) );
}

function yatoon_ajax_passkey_delete() {
	yatoon_passkey_guard( true );
	$user_id = get_current_user_id();
	$keys    = yatoon_passkey_get_all( $user_id );
	unset( $keys[ yatoon_passkey_post( 'id' ) ] );
	if ( $keys ) {
		update_user_meta( $user_id, 'yatoon_passkeys', $keys );
	} else {
		delete_user_meta( $user_id, 'yatoon_passkeys' );
	}
	wp_send_json_success( array( 'passkeys' => yatoon_passkey_public_list( $user_id ) ) );
}

/* ── Front end ────────────────────────────────────────────────────────────── */

/** A customer without a passkey who has just signed in gets one gentle offer on the next page. */
function yatoon_passkey_flag_fresh_login( $user_login, $user ) {
	unset( $user_login );
	if ( ! $user instanceof WP_User || ! yatoon_passkeys_enabled() || ! yatoon_passkey_user_allowed( $user->ID ) ) {
		return;
	}
	if ( array() === yatoon_passkey_get_all( $user->ID ) ) {
		set_transient( 'yatoon_pk_offer_' . $user->ID, 1, 10 * MINUTE_IN_SECONDS );
	}
}

function yatoon_passkey_enqueue() {
	if ( ! yatoon_passkeys_enabled() ) {
		return;
	}
	$file = YATOON_MENU_PATH . 'assets/js/passkeys.js';
	wp_enqueue_script( 'yatoon-passkeys', YATOON_MENU_URL . 'assets/js/passkeys.js', array( 'wp-i18n', 'yatoon-menu' ), YATOON_MENU_VERSION . '.' . ( is_readable( $file ) ? filemtime( $file ) : '1' ), true );
	wp_set_script_translations( 'yatoon-passkeys', 'yatoon-menu-online-ordering', YATOON_MENU_PATH . 'languages' );
	if ( is_user_logged_in() && get_transient( 'yatoon_pk_offer_' . get_current_user_id() ) ) {
		delete_transient( 'yatoon_pk_offer_' . get_current_user_id() );
		wp_add_inline_script( 'yatoon-passkeys', 'window.yatoonPasskeyOffer=true;', 'before' );
	}
}

function yatoon_passkey_icon() {
	return '<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="8" r="4"/><path d="M2 21a7 7 0 0 1 11-5.7"/><circle cx="17.5" cy="13.5" r="2.5"/><path d="M17.5 16v5l1.5-1.2M17.5 19h1.5"/></svg>';
}

/** "Sign in with a passkey" at the top of the sign-in panel; shown by script on supporting browsers. */
function yatoon_passkey_login_button() {
	if ( ! yatoon_passkeys_enabled() ) {
		return;
	}
	echo '<div class="yatoon-passkey-signin" hidden><button id="yatoon-passkey-login" class="yatoon-social-login yatoon-passkey-login" type="button">' . yatoon_passkey_icon() . '<span>' . esc_html__( 'Sign in with a passkey', 'yatoon-menu-online-ordering' ) . '</span></button>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG.
	echo '<p class="yatoon-passkey-hint">' . esc_html__( 'Use Face ID, Touch ID, or your screen lock. No password needed.', 'yatoon-menu-online-ordering' ) . '</p>';
	echo '<div class="yatoon-auth-divider"><span>' . esc_html__( 'or', 'yatoon-menu-online-ordering' ) . '</span></div></div>';
}

/** Suggestion card on the account dashboard for customers without a passkey on this device. */
function yatoon_passkey_dashboard_prompt() {
	if ( ! yatoon_passkeys_enabled() ) {
		return;
	}
	echo '<div class="yatoon-passkey-prompt" hidden><div class="yatoon-passkey-prompt-icon">' . yatoon_passkey_icon() . '</div><div class="yatoon-passkey-prompt-text"><strong>' . esc_html__( 'Sign in faster next time', 'yatoon-menu-online-ordering' ) . '</strong><span>' . esc_html__( 'Add a passkey to sign in with Face ID, Touch ID, or your screen lock.', 'yatoon-menu-online-ordering' ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG.
	echo '<div class="yatoon-passkey-prompt-actions"><button type="button" class="yatoon-passkey-add yatoon-auth-mini-primary">' . esc_html__( 'Add a passkey', 'yatoon-menu-online-ordering' ) . '</button><button type="button" class="yatoon-passkey-dismiss">' . esc_html__( 'Not now', 'yatoon-menu-online-ordering' ) . '</button></div></div></div>';
}

/** Passkey list in the Profile tab. */
function yatoon_passkey_profile_section() {
	if ( ! yatoon_passkeys_enabled() ) {
		return;
	}
	echo '<div class="yatoon-passkey-section" hidden><div class="yatoon-profile-section-title">' . esc_html__( 'Passkeys', 'yatoon-menu-online-ordering' ) . '</div>';
	echo '<p class="yatoon-passkey-hint">' . esc_html__( 'Sign in with Face ID, Touch ID, or your screen lock instead of a password. Passkeys stay on your devices.', 'yatoon-menu-online-ordering' ) . '</p>';
	echo '<div id="yatoon-passkey-msg" class="yatoon-auth-msg" role="status"></div><ul id="yatoon-passkey-list" class="yatoon-passkey-list"></ul>';
	echo '<button type="button" class="yatoon-passkey-add yatoon-auth-submit">' . esc_html__( 'Add a passkey', 'yatoon-menu-online-ordering' ) . '</button></div>';
}

/* ── Admin setting (Customer sign-up card) ────────────────────────────────── */

function yatoon_passkey_settings_row() {
	$on = (int) get_option( 'yatoon_menu_passkeys_enabled', 1 ) === 1;
	echo '<p><label><input type="checkbox" name="passkeys_enabled" value="1" ' . checked( $on, true, false ) . '> ' . esc_html__( 'Let customers sign in with a passkey (Face ID, Touch ID, Windows Hello, or a phone screen lock)', 'yatoon-menu-online-ordering' ) . '</label></p>';
	if ( ! yatoon_passkey_secure_site() ) {
		echo '<p class="description"><strong>' . esc_html__( 'Passkeys need the site to use HTTPS. They stay hidden until it does.', 'yatoon-menu-online-ordering' ) . '</strong></p>';
	} else {
		echo '<p class="description">' . esc_html__( 'Customers add a passkey from their account. Only a public key is stored on this site. If the site address changes, customers need to add their passkeys again.', 'yatoon-menu-online-ordering' ) . '</p>';
	}
}
