<?php
/**
 * Password reset in the app, and Sign out on other devices (1.3.2, from Professional Notebook).
 *
 * - Branded password reset: "Forgot password?" on the app's sign-in card opens a card on the
 *   app page (?famnb_lost=1) in the notebook's brand, not wp-login.php. It sends WordPress's own
 *   reset key (retrieve_password(), so plugins hooked on lostpassword_post and lostpassword_form,
 *   such as CAPTCHAs, still work) in a branded email whose link opens the app page again
 *   (?famnb_reset=<key>&login=<login>) to choose a new password. Afterwards every other session
 *   of the account ends and the person is signed in. The answer never says whether an account
 *   exists; 5 requests an hour from one address (filterable through famnb_client_ip()).
 *   Requests made on wp-login.php keep WordPress's own screens and email.
 * - Sign out on other devices: GET /me/sessions (how many), POST /me/sessions/end (ends all but
 *   this one, WP_Session_Tokens::destroy_others()), button in the Account sheet.
 *
 * The rate limit and famnb_client_ip() are in includes/invite-signup.php.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Where the app's sign-in card sends "Forgot password?". */
function famnb_lost_password_url() {
	return add_query_arg( 'famnb_lost', '1', famnb_app_url() );
}

/* ---------- The cards ---------- */

/**
 * The inside of the sign-in card while someone asks for a reset link or chooses a new password,
 * or '' for the usual sign-in form. Printed by famnb_render_app_shortcode().
 */
function famnb_password_card_body() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- these only pick which card to show.
	$lost  = isset( $_GET['famnb_lost'] ) ? sanitize_key( wp_unslash( $_GET['famnb_lost'] ) ) : '';
	$key   = isset( $_GET['famnb_reset'] ) ? sanitize_text_field( wp_unslash( $_GET['famnb_reset'] ) ) : '';
	$login = isset( $_GET['login'] ) ? sanitize_user( wp_unslash( $_GET['login'] ) ) : '';
	$error = isset( $_GET['famnb_pw_error'] ) ? sanitize_key( wp_unslash( $_GET['famnb_pw_error'] ) ) : '';
	// phpcs:enable
	if ( '' === $lost && '' === $key ) {
		return '';
	}
	$back = '<p style="text-align: center; margin: 16px 0 0; font-size: 14px;"><a style="color: #0284c7;" href="' . esc_url( remove_query_arg( array( 'famnb_lost', 'famnb_reset', 'login', 'famnb_pw_error' ) ) ) . '">' . esc_html__( 'Back to sign in', 'family-notebook' ) . '</a></p>';
	$alert = function ( $text ) {
		return '<p class="fn-login-error" role="alert" style="padding: 10px 12px; background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; border-radius: 8px; font-size: 14px;">' . esc_html( $text ) . '</p>';
	};
	ob_start();
	if ( '' !== $key ) {
		$user = check_password_reset_key( $key, $login );
		echo '<h3 style="margin: 0 0 12px; font-size: 18px; color: #1e293b;">' . esc_html__( 'Choose a new password', 'family-notebook' ) . '</h3>';
		if ( is_wp_error( $user ) ) {
			echo $alert( __( 'This link has expired or was already used. Ask for a new one.', 'family-notebook' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in $alert.
			echo '<p style="text-align: center;"><a href="' . esc_url( famnb_lost_password_url() ) . '">' . esc_html__( 'Send me a new link', 'family-notebook' ) . '</a></p>';
			echo $back; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built above with esc_url and esc_html.
			return ob_get_clean();
		}
		if ( 'mismatch' === $error ) {
			echo $alert( __( 'The two passwords are not the same.', 'family-notebook' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in $alert.
		} elseif ( 'short' === $error ) {
			echo $alert( __( 'Please use at least 8 characters.', 'family-notebook' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in $alert.
		} elseif ( 'other' === $error ) {
			echo $alert( __( 'That password could not be used. Please try another one.', 'family-notebook' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in $alert.
		}
		echo '<form id="fn-reset-form" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" method="post">';
		echo '<input type="hidden" name="action" value="famnb_reset_password">';
		echo '<input type="hidden" name="rp_key" value="' . esc_attr( $key ) . '">';
		echo '<input type="hidden" name="rp_login" value="' . esc_attr( $login ) . '">';
		wp_nonce_field( 'famnb_reset_password', 'famnb_reset_nonce' );
		/* translators: %s: account email */
		echo '<p style="font-size: 14px; color: #475569;">' . sprintf( esc_html__( 'For %s', 'family-notebook' ), '<strong>' . esc_html( $user->user_email ) . '</strong>' ) . '</p>';
		echo '<p><label for="pass1" style="display: block; font-size: 14px; color: #475569; margin-bottom: 5px; font-weight: bold;">' . esc_html__( 'New password', 'family-notebook' ) . '</label><input type="password" name="pass1" id="pass1" autocomplete="new-password" minlength="8" required style="width: 100%; padding: 10px; border: 1px solid #cbd5e1; border-radius: 4px; box-sizing: border-box; font-size: 16px;"></p>';
		echo '<p><label for="pass2" style="display: block; font-size: 14px; color: #475569; margin-bottom: 5px; font-weight: bold;">' . esc_html__( 'Type it again', 'family-notebook' ) . '</label><input type="password" name="pass2" id="pass2" autocomplete="new-password" minlength="8" required style="width: 100%; padding: 10px; border: 1px solid #cbd5e1; border-radius: 4px; box-sizing: border-box; font-size: 16px;"></p>';
		/** Fields other plugins add to the reset form, as on wp-login.php. */
		do_action( 'resetpass_form', $user ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core's own hook.
		echo '<p style="font-size: 13px; color: #475569;">' . esc_html__( 'You will be signed in, and signed out everywhere else.', 'family-notebook' ) . '</p>';
		echo '<p style="margin: 0;"><input type="submit" id="wp-submit" style="width: 100%; background-color: #0f172a; color: white; border: none; padding: 12px; border-radius: 4px; font-weight: bold; cursor: pointer; font-size: 16px;" value="' . esc_attr__( 'Save password and sign in', 'family-notebook' ) . '"></p>';
		echo '</form>';
		echo $back; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built above with esc_url and esc_html.
		return ob_get_clean();
	}
	echo '<h3 style="margin: 0 0 12px; font-size: 18px; color: #1e293b;">' . esc_html__( 'Forgot your password?', 'family-notebook' ) . '</h3>';
	if ( 'sent' === $lost ) {
		echo '<p class="fn-login-sent" role="status" style="padding: 10px 12px; background: #f0fdf4; border: 1px solid #bbf7d0; color: #166534; border-radius: 8px; font-size: 14px;">' . esc_html__( 'If there is an account with that email, a link to choose a new password is on its way. It works for 24 hours.', 'family-notebook' ) . '</p>';
		echo $back; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built above with esc_url and esc_html.
		return ob_get_clean();
	}
	if ( 'busy' === $error ) {
		echo $alert( __( 'Too many requests. Please wait a while and try again.', 'family-notebook' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in $alert.
	} elseif ( 'check' === $error ) {
		echo $alert( __( 'Please complete the check below and try again.', 'family-notebook' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in $alert.
	}
	echo '<p style="font-size: 14px; color: #475569;">' . esc_html__( 'Type the email you sign in with. We will send you a link to choose a new password.', 'family-notebook' ) . '</p>';
	echo '<form id="fn-lost-form" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" method="post">';
	echo '<input type="hidden" name="action" value="famnb_lost_password">';
	wp_nonce_field( 'famnb_lost_password', 'famnb_lost_nonce' );
	echo '<p><label for="user_login" style="display: block; font-size: 14px; color: #475569; margin-bottom: 5px; font-weight: bold;">' . esc_html__( 'Email', 'family-notebook' ) . '</label><input type="text" name="user_login" id="user_login" autocomplete="username" autocapitalize="none" required style="width: 100%; padding: 10px; border: 1px solid #cbd5e1; border-radius: 4px; box-sizing: border-box; font-size: 16px;"></p>';
	/** Fields other plugins add to the lost password form (CAPTCHA), as on wp-login.php. */
	do_action( 'lostpassword_form' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core's own hook.
	echo '<p style="margin: 0;"><input type="submit" id="wp-submit" style="width: 100%; background-color: #0f172a; color: white; border: none; padding: 12px; border-radius: 4px; font-weight: bold; cursor: pointer; font-size: 16px;" value="' . esc_attr__( 'Email me a link', 'family-notebook' ) . '"></p>';
	echo '</form>';
	echo $back; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built above with esc_url and esc_html.
	return ob_get_clean();
}

/* ---------- Asking for a link ---------- */

add_action( 'admin_post_nopriv_famnb_lost_password', 'famnb_handle_lost_password' );
add_action( 'admin_post_famnb_lost_password', 'famnb_handle_lost_password' );
function famnb_handle_lost_password() {
	$app = famnb_app_url();
	if ( ! isset( $_POST['famnb_lost_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['famnb_lost_nonce'] ) ), 'famnb_lost_password' ) ) {
		wp_safe_redirect( add_query_arg( 'famnb_lost', '1', $app ) );
		exit;
	}
	if ( ! famnb_rate_limit( 'lost-password-' . famnb_client_ip(), (int) apply_filters( 'famnb_lost_password_limit', 5 ), HOUR_IN_SECONDS ) ) {
		wp_safe_redirect( add_query_arg( array( 'famnb_lost' => '1', 'famnb_pw_error' => 'busy' ), $app ) );
		exit;
	}
	$login = isset( $_POST['user_login'] ) ? sanitize_text_field( wp_unslash( $_POST['user_login'] ) ) : '';
	if ( '' !== $login && function_exists( 'retrieve_password' ) ) {
		$GLOBALS['famnb_branded_reset'] = true;
		$res = retrieve_password( $login );
		unset( $GLOBALS['famnb_branded_reset'] );
		// A plugin on lostpassword_post (a CAPTCHA) said no: show it. "No such account" is never shown.
		if ( is_wp_error( $res ) && array_diff( $res->get_error_codes(), array( 'invalid_email', 'invalidcombo', 'empty_username', 'retrieve_password_email_failure', 'no_password_reset' ) ) ) {
			wp_safe_redirect( add_query_arg( array( 'famnb_lost' => '1', 'famnb_pw_error' => 'check' ), $app ) );
			exit;
		}
	}
	wp_safe_redirect( add_query_arg( 'famnb_lost', 'sent', $app ) );
	exit;
}

/**
 * The reset email for requests made on the app's card: the notebook's brand and a link back to
 * the app page. Other requests (wp-login.php) keep WordPress's own email.
 */
add_filter( 'retrieve_password_notification_email', 'famnb_branded_reset_email', 10, 4 );
function famnb_branded_reset_email( $defaults, $key, $user_login, $user_data ) {
	if ( empty( $GLOBALS['famnb_branded_reset'] ) || ! $user_data ) {
		return $defaults;
	}
	$link = add_query_arg( array( 'famnb_reset' => rawurlencode( $key ), 'login' => rawurlencode( $user_login ) ), famnb_app_url() );
	$app  = famnb_app_name();
	$html = '<html><body style="font-family: sans-serif; color: #334155;">'
		/* translators: %s: app name */
		. '<h2>' . esc_html( sprintf( __( 'Choose a new password for %s', 'family-notebook' ), $app ) ) . '</h2>'
		. '<p>' . esc_html__( 'Someone asked for a new password for your account. If it was you, use this link within 24 hours:', 'family-notebook' ) . '</p>'
		. '<p><a href="' . esc_url( $link ) . '" style="display: inline-block; padding: 12px 18px; background: ' . '#0284c7' . '; color: #fff; border-radius: 8px; text-decoration: none; font-weight: bold;">' . esc_html__( 'Choose a new password', 'family-notebook' ) . '</a></p>'
		. '<p style="font-size: 13px; color: #64748b;">' . esc_html__( 'If you did not ask for this, you can ignore this email: your password stays the same.', 'family-notebook' ) . '</p>'
		. '</body></html>';
	$defaults['message'] = $html;
	/* translators: %s: app name */
	$defaults['subject'] = sprintf( __( 'Choose a new password: %s', 'family-notebook' ), $app );
	$headers             = is_array( $defaults['headers'] ?? null ) ? $defaults['headers'] : array_filter( array( (string) ( $defaults['headers'] ?? '' ) ) );
	$headers[]           = 'Content-Type: text/html; charset=UTF-8';
	$defaults['headers'] = $headers;
	return $defaults;
}

/* ---------- Choosing the new password ---------- */

add_action( 'admin_post_nopriv_famnb_reset_password', 'famnb_handle_reset_password' );
add_action( 'admin_post_famnb_reset_password', 'famnb_handle_reset_password' );
function famnb_handle_reset_password() {
	$key   = isset( $_POST['rp_key'] ) ? sanitize_text_field( wp_unslash( $_POST['rp_key'] ) ) : '';
	$login = isset( $_POST['rp_login'] ) ? sanitize_user( wp_unslash( $_POST['rp_login'] ) ) : '';
	$back  = add_query_arg( array( 'famnb_reset' => rawurlencode( $key ), 'login' => rawurlencode( $login ) ), famnb_app_url() );
	if ( ! isset( $_POST['famnb_reset_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['famnb_reset_nonce'] ) ), 'famnb_reset_password' ) || ! famnb_rate_limit( 'reset-password-' . famnb_client_ip(), 20, HOUR_IN_SECONDS ) ) {
		wp_safe_redirect( $back );
		exit;
	}
	$user = check_password_reset_key( $key, $login );
	if ( is_wp_error( $user ) ) {
		wp_safe_redirect( $back );
		exit;
	}
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- passwords are used as typed, like wp-login.php.
	$pass1 = isset( $_POST['pass1'] ) ? (string) wp_unslash( $_POST['pass1'] ) : '';
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- passwords are used as typed, like wp-login.php.
	$pass2 = isset( $_POST['pass2'] ) ? (string) wp_unslash( $_POST['pass2'] ) : '';
	if ( $pass1 !== $pass2 ) {
		wp_safe_redirect( add_query_arg( 'famnb_pw_error', 'mismatch', $back ) );
		exit;
	}
	if ( strlen( $pass1 ) < (int) apply_filters( 'famnb_min_password_length', 8 ) ) {
		wp_safe_redirect( add_query_arg( 'famnb_pw_error', 'short', $back ) );
		exit;
	}
	$errors = new WP_Error();
	/** Plugins that check passwords (strength, breached lists) answer here, as on wp-login.php. */
	do_action( 'validate_password_reset', $errors, $user ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core's own hook.
	if ( $errors->has_errors() ) {
		wp_safe_redirect( add_query_arg( 'famnb_pw_error', 'other', $back ) );
		exit;
	}
	reset_password( $user, $pass1 );
	// Anyone who had the old password is signed out; this browser is signed in.
	WP_Session_Tokens::get_instance( $user->ID )->destroy_all();
	wp_set_current_user( $user->ID );
	wp_set_auth_cookie( $user->ID, false );
	wp_safe_redirect( famnb_app_url() );
	exit;
}

/* ---------- Sign out on other devices ---------- */

add_action( 'rest_api_init', 'famnb_register_session_routes' );
function famnb_register_session_routes() {
	$ns = 'family-notebook/v1';
	register_rest_route( $ns, '/me/sessions', array( 'methods' => 'GET', 'callback' => 'famnb_api_my_sessions', 'permission_callback' => 'is_user_logged_in' ) );
	register_rest_route( $ns, '/me/sessions/end', array( 'methods' => 'POST', 'callback' => 'famnb_api_end_other_sessions', 'permission_callback' => 'is_user_logged_in' ) );
}

/** How many other places this account is signed in. */
function famnb_api_my_sessions() {
	$all = WP_Session_Tokens::get_instance( get_current_user_id() )->get_all();
	return rest_ensure_response( array( 'others' => max( 0, count( $all ) - ( wp_get_session_token() ? 1 : 0 ) ) ) );
}

function famnb_api_end_other_sessions() {
	$token = wp_get_session_token();
	$tokens = WP_Session_Tokens::get_instance( get_current_user_id() );
	if ( $token ) {
		$tokens->destroy_others( $token );
	} else {
		// Signed in another way (an application password): end every browser session.
		$tokens->destroy_all();
	}
	return famnb_api_my_sessions();
}
