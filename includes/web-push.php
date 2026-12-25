<?php
/**
 * Notifications on a person's phone or computer (Web Push), as well as email.
 *
 * - Off until the site owner turns it on (option famnb_web_push, filter famnb_web_push_enabled).
 * - Then each person chooses it per device in Email Alerts ("Notifications on this device").
 *   A notification goes out for the same alerts as the person's email choices (mentions,
 *   comments, date reminders; never the weekly summary), and the email is still sent.
 * - The browser's push service delivers them: Apple (web.push.apple.com) for Safari and
 *   iPhone/iPad apps added to the Home Screen (iOS/iPadOS 16.4 or later), Google
 *   (fcm.googleapis.com) for Chrome, Edge, Samsung Internet and Android, Mozilla for Firefox,
 *   Microsoft for older Edge on Windows. Only those hosts are accepted as endpoints.
 * - Every message is encrypted for the device (RFC 8291, aes128gcm), so the push service
 *   sees only who to wake and an encrypted blob. Requests are signed with the site's own
 *   VAPID key (RFC 8292), made on first use and kept in option famnb_push_vapid.
 * - A device the push service says is gone (404/410) is forgotten.
 *
 * Routes: GET /me/push, POST /me/push (subscribe), POST /me/push/remove, POST /me/push/test.
 *
 * @package FamilyNotebook
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const FAMNB_PUSH_META    = 'famnb_push_subs';
const FAMNB_PUSH_MAX     = 10;
const FAMNB_PUSH_KEY_DER = '3059301306072a8648ce3d020106082a8648ce3d030107034200';

/** Whether this PHP can encrypt and sign push messages. */
function famnb_push_supported() {
	return function_exists( 'openssl_pkey_derive' ) && function_exists( 'openssl_pkey_new' )
		&& in_array( 'aes-128-gcm', array_map( 'strtolower', openssl_get_cipher_methods() ), true );
}

/** Whether the site owner turned notifications on (default off). */
function famnb_web_push_enabled() {
	return famnb_push_supported() && (bool) apply_filters( 'famnb_web_push_enabled', '1' === (string) get_option( 'famnb_web_push', '0' ) );
}

add_action( 'admin_init', 'famnb_register_web_push_setting' );
function famnb_register_web_push_setting() {
	register_setting(
		'famnb_settings_group',
		'famnb_web_push',
		array(
			'type'              => 'string',
			'sanitize_callback' => function ( $v ) {
				return $v ? '1' : '0';
			},
			'default'           => '0',
		)
	);
}

function famnb_b64url( $bin ) {
	return rtrim( strtr( base64_encode( $bin ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- binary keys and messages for Web Push.
}

function famnb_b64url_decode( $text ) {
	$text = strtr( (string) $text, '-_', '+/' );
	return (string) base64_decode( $text . str_repeat( '=', ( 4 - strlen( $text ) % 4 ) % 4 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- binary keys for Web Push.
}

/** The raw 65-byte public point of an EC key. */
function famnb_push_public_point( $key ) {
	$d = openssl_pkey_get_details( $key );
	return "\x04" . str_pad( $d['ec']['x'], 32, "\0", STR_PAD_LEFT ) . str_pad( $d['ec']['y'], 32, "\0", STR_PAD_LEFT );
}

function famnb_push_new_key() {
	return openssl_pkey_new(
		array(
			'curve_name'       => 'prime256v1',
			'private_key_type' => OPENSSL_KEYTYPE_EC,
		)
	);
}

/** The site's VAPID key pair: [ private PEM, public key base64url ]. Made on first use. */
function famnb_push_vapid() {
	$saved = get_option( 'famnb_push_vapid' );
	if ( is_array( $saved ) && ! empty( $saved['private'] ) && ! empty( $saved['public'] ) ) {
		return $saved;
	}
	$key = famnb_push_new_key();
	if ( ! $key ) {
		return null;
	}
	openssl_pkey_export( $key, $pem );
	$saved = array(
		'private' => $pem,
		'public'  => famnb_b64url( famnb_push_public_point( $key ) ),
	);
	update_option( 'famnb_push_vapid', $saved, false );
	return $saved;
}

/** Push services the site will send to. */
function famnb_push_hosts() {
	return (array) apply_filters( 'famnb_push_hosts', array( 'fcm.googleapis.com', 'push.apple.com', 'push.services.mozilla.com', 'notify.windows.com' ) );
}

/** Whether an endpoint is an https address on one of the known push services. */
function famnb_push_endpoint_ok( $endpoint ) {
	if ( ! is_string( $endpoint ) || strlen( $endpoint ) > 1024 || 0 !== stripos( $endpoint, 'https://' ) ) {
		return false;
	}
	$host = strtolower( (string) wp_parse_url( $endpoint, PHP_URL_HOST ) );
	if ( '' === $host || null !== wp_parse_url( $endpoint, PHP_URL_PORT ) || null !== wp_parse_url( $endpoint, PHP_URL_USER ) ) {
		return false;
	}
	foreach ( famnb_push_hosts() as $allowed ) {
		$allowed = strtolower( $allowed );
		if ( $host === $allowed || substr( $host, -strlen( '.' . $allowed ) ) === '.' . $allowed ) {
			return true;
		}
	}
	return false;
}

/** A person's devices: [ key => { endpoint, p256dh, auth, label, created } ]. */
function famnb_push_subs( $user_id ) {
	$subs = get_user_meta( $user_id, FAMNB_PUSH_META, true );
	return is_array( $subs ) ? $subs : array();
}

function famnb_push_sub_key( $endpoint ) {
	return substr( hash( 'sha256', $endpoint ), 0, 16 );
}

/* ---------- Routes ---------- */

add_action( 'rest_api_init', 'famnb_register_push_routes' );
function famnb_register_push_routes() {
	register_rest_route(
		'family-notebook/v1',
		'/me/push',
		array(
			array(
				'methods'             => 'GET',
				'callback'            => 'famnb_api_get_push',
				'permission_callback' => 'is_user_logged_in',
			),
			array(
				'methods'             => 'POST',
				'callback'            => 'famnb_api_add_push',
				'permission_callback' => 'is_user_logged_in',
			),
		)
	);
	register_rest_route(
		'family-notebook/v1',
		'/me/push/remove',
		array(
			'methods'             => 'POST',
			'callback'            => 'famnb_api_remove_push',
			'permission_callback' => 'is_user_logged_in',
		)
	);
	register_rest_route(
		'family-notebook/v1',
		'/me/push/test',
		array(
			'methods'             => 'POST',
			'callback'            => 'famnb_api_test_push',
			'permission_callback' => 'is_user_logged_in',
		)
	);
}

/** GET /me/push?endpoint=: whether it is on, the public key, and whether this device is on. */
function famnb_api_get_push( $request ) {
	$enabled = famnb_web_push_enabled();
	$vapid   = $enabled ? famnb_push_vapid() : null;
	$subs    = famnb_push_subs( get_current_user_id() );
	$here    = (string) $request->get_param( 'endpoint' );
	return rest_ensure_response(
		array(
			'enabled'   => $enabled && $vapid,
			'publicKey' => $vapid ? $vapid['public'] : '',
			'devices'   => count( $subs ),
			'thisOne'   => '' !== $here && isset( $subs[ famnb_push_sub_key( $here ) ] ),
		)
	);
}

/** POST /me/push { endpoint, keys: { p256dh, auth }, label }: notifications on this device. */
function famnb_api_add_push( $request ) {
	if ( ! famnb_web_push_enabled() ) {
		return famnb_forbidden( __( 'Notifications are turned off on this site.', 'family-notebook' ) );
	}
	$p        = (array) $request->get_json_params();
	$endpoint = isset( $p['endpoint'] ) ? $p['endpoint'] : '';
	$keys     = isset( $p['keys'] ) && is_array( $p['keys'] ) ? $p['keys'] : array();
	$p256dh   = famnb_b64url_decode( isset( $keys['p256dh'] ) ? $keys['p256dh'] : '' );
	$auth     = famnb_b64url_decode( isset( $keys['auth'] ) ? $keys['auth'] : '' );
	if ( ! famnb_push_endpoint_ok( $endpoint ) || 65 !== strlen( $p256dh ) || "\x04" !== $p256dh[0] || 16 !== strlen( $auth ) ) {
		return new WP_Error( 'famnb_bad_push', __( 'This browser sent a subscription the site can\'t use.', 'family-notebook' ), array( 'status' => 400 ) );
	}
	$uid  = get_current_user_id();
	$subs = famnb_push_subs( $uid );
	unset( $subs[ famnb_push_sub_key( $endpoint ) ] );
	$subs[ famnb_push_sub_key( $endpoint ) ] = array(
		'endpoint' => $endpoint,
		'p256dh'   => famnb_b64url( $p256dh ),
		'auth'     => famnb_b64url( $auth ),
		'label'    => isset( $p['label'] ) ? substr( sanitize_text_field( (string) $p['label'] ), 0, 60 ) : '',
		'created'  => time(),
	);
	// Keep the newest few devices.
	$subs = array_slice( $subs, -FAMNB_PUSH_MAX, null, true );
	update_user_meta( $uid, FAMNB_PUSH_META, $subs );
	$request->set_param( 'endpoint', $endpoint );
	return famnb_api_get_push( $request );
}

/** POST /me/push/remove { endpoint }: no more notifications on this device. */
function famnb_api_remove_push( $request ) {
	$p        = (array) $request->get_json_params();
	$endpoint = isset( $p['endpoint'] ) ? (string) $p['endpoint'] : '';
	$uid      = get_current_user_id();
	$subs     = famnb_push_subs( $uid );
	unset( $subs[ famnb_push_sub_key( $endpoint ) ] );
	if ( $subs ) {
		update_user_meta( $uid, FAMNB_PUSH_META, $subs );
	} else {
		delete_user_meta( $uid, FAMNB_PUSH_META );
	}
	$request->set_param( 'endpoint', $endpoint );
	return famnb_api_get_push( $request );
}

/** POST /me/push/test: a test notification to this person's devices, at most once in 30 seconds. */
function famnb_api_test_push() {
	if ( ! famnb_web_push_enabled() ) {
		return famnb_forbidden( __( 'Notifications are turned off on this site.', 'family-notebook' ) );
	}
	$uid = get_current_user_id();
	if ( get_transient( 'famnb_push_test_' . $uid ) ) {
		return new WP_Error( 'famnb_busy', __( 'Please wait a moment before sending another test.', 'family-notebook' ), array( 'status' => 429 ) );
	}
	set_transient( 'famnb_push_test_' . $uid, 1, 30 );
	$sent = famnb_push_to_user( $uid, famnb_app_name(), __( 'Notifications work on this device.', 'family-notebook' ), famnb_app_url(), 'famnb-test' );
	return rest_ensure_response( array( 'sent' => $sent ) );
}

/* ---------- Sending ---------- */

/** Alerts that went out by email also go to the person's devices (not the weekly summary). */
add_action( 'famnb_alert_sent', 'famnb_push_alert', 10, 5 );
function famnb_push_alert( $user, $subject, $url, $text, $kind ) {
	if ( 'digest' === $kind || ! $user || ! famnb_web_push_enabled() || ! famnb_push_subs( $user->ID ) ) {
		return;
	}
	famnb_push_to_user( $user->ID, $subject, $text, $url, 'famnb-' . $kind );
}

/**
 * Send one notification to every device of a person.
 *
 * @return int How many push services took it.
 */
function famnb_push_to_user( $user_id, $title, $body, $url, $tag = '' ) {
	$vapid = famnb_push_vapid();
	$subs  = famnb_push_subs( $user_id );
	if ( ! $vapid || ! $subs ) {
		return 0;
	}
	$payload = wp_json_encode(
		array(
			'title' => wp_html_excerpt( wp_strip_all_tags( (string) $title ), 120, '…' ),
			'body'  => wp_html_excerpt( wp_strip_all_tags( (string) $body ), 240, '…' ),
			'url'   => (string) $url,
			'tag'   => (string) $tag,
			'icon'  => famnb_app_icon( 192 )[0],
		)
	);
	$sent = 0;
	$gone = array();
	foreach ( $subs as $key => $sub ) {
		$res = famnb_push_send( $sub, $payload, $vapid );
		if ( in_array( $res, array( 404, 410 ), true ) ) {
			$gone[] = $key;
		} elseif ( $res >= 200 && $res < 300 ) {
			++$sent;
		}
	}
	if ( $gone ) {
		$subs = array_diff_key( famnb_push_subs( $user_id ), array_flip( $gone ) );
		if ( $subs ) {
			update_user_meta( $user_id, FAMNB_PUSH_META, $subs );
		} else {
			delete_user_meta( $user_id, FAMNB_PUSH_META );
		}
	}
	return $sent;
}

/**
 * Encrypt and post one message. Returns the HTTP status, or 0 on a network error.
 */
function famnb_push_send( $sub, $payload, $vapid ) {
	if ( ! famnb_push_endpoint_ok( $sub['endpoint'] ) ) {
		return 0;
	}
	$body = famnb_push_encrypt( $payload, famnb_b64url_decode( $sub['p256dh'] ), famnb_b64url_decode( $sub['auth'] ) );
	$jwt  = famnb_push_vapid_jwt( $sub['endpoint'], $vapid );
	if ( null === $body || null === $jwt ) {
		return 0;
	}
	$res = wp_remote_post(
		$sub['endpoint'],
		array(
			'timeout'     => 8,
			'redirection' => 0,
			'headers'     => array(
				'Content-Type'     => 'application/octet-stream',
				'Content-Encoding' => 'aes128gcm',
				'TTL'              => (string) DAY_IN_SECONDS,
				'Urgency'          => 'normal',
				'Authorization'    => 'vapid t=' . $jwt . ', k=' . $vapid['public'],
			),
			'body'        => $body,
		)
	);
	return is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
}

/** HKDF (RFC 5869) with SHA-256, for lengths up to 32 bytes. */
function famnb_hkdf( $salt, $ikm, $info, $length ) {
	$prk = hash_hmac( 'sha256', $ikm, $salt, true );
	return substr( hash_hmac( 'sha256', $info . "\x01", $prk, true ), 0, $length );
}

/**
 * RFC 8291 message encryption (aes128gcm, one record).
 *
 * @param string $payload    The message.
 * @param string $ua_public  The device's 65-byte public key.
 * @param string $auth       The device's 16-byte auth secret.
 * @return string|null Body to post.
 */
function famnb_push_encrypt( $payload, $ua_public, $auth ) {
	if ( 65 !== strlen( $ua_public ) || 16 !== strlen( $auth ) ) {
		return null;
	}
	$peer = openssl_pkey_get_public( "-----BEGIN PUBLIC KEY-----\n" . chunk_split( base64_encode( hex2bin( FAMNB_PUSH_KEY_DER ) . $ua_public ), 64, "\n" ) . "-----END PUBLIC KEY-----\n" ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- a PEM key.
	$mine = famnb_push_new_key();
	if ( ! $peer || ! $mine ) {
		return null;
	}
	$secret = openssl_pkey_derive( $peer, $mine, 32 );
	if ( ! $secret ) {
		return null;
	}
	$as_public = famnb_push_public_point( $mine );
	$ikm       = famnb_hkdf( $auth, $secret, "WebPush: info\0" . $ua_public . $as_public, 32 );
	$salt      = random_bytes( 16 );
	$cek       = famnb_hkdf( $salt, $ikm, "Content-Encoding: aes128gcm\0", 16 );
	$nonce     = famnb_hkdf( $salt, $ikm, "Content-Encoding: nonce\0", 12 );
	$tag       = '';
	$cipher    = openssl_encrypt( $payload . "\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag );
	if ( false === $cipher ) {
		return null;
	}
	return $salt . pack( 'N', 4096 ) . chr( 65 ) . $as_public . $cipher . $tag;
}

/** The VAPID token (RFC 8292) for one push service, ES256-signed with the site's key. */
function famnb_push_vapid_jwt( $endpoint, $vapid ) {
	$parts = wp_parse_url( $endpoint );
	$home  = home_url( '/' );
	$sub   = 0 === stripos( $home, 'https://' ) ? $home : 'mailto:' . get_option( 'admin_email' );
	$data  = famnb_b64url( wp_json_encode( array( 'typ' => 'JWT', 'alg' => 'ES256' ) ) ) . '.' . famnb_b64url(
		wp_json_encode(
			array(
				'aud' => $parts['scheme'] . '://' . $parts['host'],
				'exp' => time() + 12 * HOUR_IN_SECONDS,
				'sub' => $sub,
			),
			JSON_UNESCAPED_SLASHES
		)
	);
	$key = openssl_pkey_get_private( $vapid['private'] );
	if ( ! $key || ! openssl_sign( $data, $der, $key, OPENSSL_ALGO_SHA256 ) ) {
		return null;
	}
	$raw = famnb_push_der_to_raw( $der );
	return null === $raw ? null : $data . '.' . famnb_b64url( $raw );
}

/** An ECDSA signature from DER (SEQUENCE of two INTEGERs) to the 64-byte r||s form JWT wants. */
function famnb_push_der_to_raw( $der ) {
	$pos = 2;
	if ( "\x30" !== $der[0] ) {
		return null;
	}
	if ( ord( $der[1] ) & 0x80 ) {
		$pos += ord( $der[1] ) & 0x7f;
	}
	$out = '';
	for ( $i = 0; $i < 2; $i++ ) {
		if ( "\x02" !== $der[ $pos ] ) {
			return null;
		}
		$len  = ord( $der[ $pos + 1 ] );
		$int  = ltrim( substr( $der, $pos + 2, $len ), "\0" );
		$out .= str_pad( $int, 32, "\0", STR_PAD_LEFT );
		$pos += 2 + $len;
	}
	return 64 === strlen( $out ) ? $out : null;
}
