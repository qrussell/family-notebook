<?php
/**
 * Sign in with an email link: no password to remember.
 *
 * - "Email me a sign-in link" on the app's sign-in card opens a card (?famnb_link=1) that asks
 *   for the email (or username). If an account matches, a link is emailed that works once, for
 *   15 minutes. The answer is the same whether or not an account exists.
 * - The link (?famnb_signin=<token>&u=<id>) opens a card with a "Sign in" button; the account is
 *   signed in only when that button is pressed (a POST), so mail scanners and link previews that
 *   open the link can't use it up or sign anyone in.
 * - Only a hash of the token is kept (user meta famnb_signin_link, with its expiry); asking for a
 *   new link replaces the old one, and signing in removes it.
 * - Limits: 5 requests an hour from one address and 3 links per account every 15 minutes
 *   (famnb_rate_limit(), includes/invite-signup.php); 20 sign-in attempts an hour from one address.
 *   Plugins that guard the lost password form (CAPTCHAs) guard this form too: it shows the
 *   lostpassword_form fields and runs the lostpassword_post check. Signing in fires wp_login, so
 *   two-factor and login-logging plugins see it like any other sign-in.
 * - "Keep me signed in on this device" (ticked in the installed app) keeps the person signed in
 *   for 14 days, or 90 days in the installed app (also for the password form there).
 * - Administrators can't use links by default (they get an email saying so); filter
 *   famnb_email_link_allowed decides per account. Site owners can turn it off (option
 *   famnb_email_link, filter famnb_email_link_enabled).
 *
 * @package FamilyNotebook
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const FAMNB_SIGNIN_LINK_META = 'famnb_signin_link';
const FAMNB_SIGNIN_LINK_TTL  = 15 * MINUTE_IN_SECONDS;

/** Whether sign-in links are on for this site (default on). */
function famnb_email_link_enabled() {
	return (bool) apply_filters( 'famnb_email_link_enabled', '0' !== (string) get_option( 'famnb_email_link', '1' ) );
}

add_action( 'admin_init', 'famnb_register_email_link_setting' );
function famnb_register_email_link_setting() {
	register_setting(
		'famnb_settings_group',
		'famnb_email_link',
		array(
			'type'              => 'string',
			'sanitize_callback' => function ( $v ) {
				return $v ? '1' : '0';
			},
			'default'           => '1',
		)
	);
}

/** The address of the "email me a link" card. */
function famnb_email_link_url() {
	return add_query_arg( 'famnb_link', '1', famnb_app_url() );
}

/** A token is 40 letters and digits. */
function famnb_clean_signin_token( $token ) {
	$token = is_string( $token ) ? $token : '';
	return preg_match( '/^[A-Za-z0-9]{40}$/', $token ) ? $token : '';
}

/**
 * The account a link belongs to, when the token matches, is not used and has not expired.
 *
 * @return WP_User|null
 */
function famnb_signin_link_user( $user_id, $token ) {
	$token = famnb_clean_signin_token( $token );
	$user  = $user_id ? get_userdata( (int) $user_id ) : false;
	if ( '' === $token || ! $user ) {
		return null;
	}
	$link = get_user_meta( $user->ID, FAMNB_SIGNIN_LINK_META, true );
	if ( ! is_array( $link ) || empty( $link['hash'] ) || empty( $link['expires'] ) || (int) $link['expires'] < time() ) {
		return null;
	}
	return hash_equals( (string) $link['hash'], hash( 'sha256', $token ) ) ? $user : null;
}

/** Sign-in pages carry a token: no page caching, no referrer to other sites. */
add_action( 'template_redirect', 'famnb_signin_link_headers' );
function famnb_signin_link_headers() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only decides the headers.
	if ( isset( $_GET['famnb_signin'] ) || isset( $_GET['famnb_link'] ) ) {
		nocache_headers();
		header( 'Referrer-Policy: no-referrer' );
	}
}

/* ---------- The cards ---------- */

/** The link under the sign-in form. '' when the feature is off. */
function famnb_email_link_offer() {
	if ( ! famnb_email_link_enabled() ) {
		return '';
	}
	return '<p class="fn-email-link-offer" style="text-align: center; margin: 18px 0 0; font-size: 14px;"><a style="color: #0369a1;" href="' . esc_url( famnb_email_link_url() ) . '">' . esc_html__( 'Email me a sign-in link instead', 'family-notebook' ) . '</a></p>';
}

/** The "keep me signed in" box, ticked by a small script in the installed app. */
function famnb_keep_signed_in_field( $id ) {
	return '<p style="margin: 0 0 16px;"><label style="font-size: 14px; color: #475569; cursor: pointer;"><input type="checkbox" name="famnb_remember" id="' . esc_attr( $id ) . '" value="1" style="margin-right: 6px;">' . esc_html__( 'Keep me signed in on this device', 'family-notebook' ) . '</label>'
		. '<input type="hidden" name="famnb_installed" value="0" class="fn-installed-flag"></p>'
		. famnb_installed_app_script();
}

/** In the installed app (display-mode standalone): tick "keep me signed in" and say so to the server. */
function famnb_installed_app_script() {
	static $done = false;
	if ( $done ) {
		return '';
	}
	$done = true;
	return '<script>(function(){try{if(!(window.matchMedia&&window.matchMedia("(display-mode: standalone)").matches)&&!window.navigator.standalone)return;document.querySelectorAll(".fn-installed-flag").forEach(function(f){f.value="1";});document.querySelectorAll("#rememberme,input[name=famnb_remember]").forEach(function(b){b.checked=true;});}catch(e){}})();</script>';
}

/**
 * The inside of the sign-in card while someone asks for a link or follows one, or '' for the
 * usual sign-in form. Printed by famnb_render_app_shortcode().
 */
function famnb_email_link_card_body() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- these only pick which card to show; the token is checked against its hash.
	$ask   = isset( $_GET['famnb_link'] ) ? sanitize_key( wp_unslash( $_GET['famnb_link'] ) ) : '';
	$token = isset( $_GET['famnb_signin'] ) ? famnb_clean_signin_token( sanitize_text_field( wp_unslash( $_GET['famnb_signin'] ) ) ) : '';
	$uid   = isset( $_GET['u'] ) ? absint( $_GET['u'] ) : 0;
	$error = isset( $_GET['famnb_link_error'] ) ? sanitize_key( wp_unslash( $_GET['famnb_link_error'] ) ) : '';
	$has   = isset( $_GET['famnb_signin'] );
	// phpcs:enable
	if ( '' === $ask && ! $has ) {
		return '';
	}
	$back   = '<p style="text-align: center; margin: 16px 0 0; font-size: 14px;"><a style="color: #0369a1;" href="' . esc_url( remove_query_arg( array( 'famnb_link', 'famnb_signin', 'u', 'famnb_link_error' ) ) ) . '">' . esc_html__( 'Sign in with a password', 'family-notebook' ) . '</a></p>';
	$alert  = function ( $text ) {
		return '<p class="fn-login-error" role="alert" style="padding: 10px 12px; background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; border-radius: 8px; font-size: 14px;">' . esc_html( $text ) . '</p>';
	};
	$button = 'width: 100%; background-color: #0f172a; color: white; border: none; padding: 12px; border-radius: 4px; font-weight: bold; cursor: pointer; font-size: 16px;';
	ob_start();
	echo '<h3 style="margin: 0 0 12px; font-size: 18px; color: #1e293b;">' . esc_html__( 'Sign in with an email link', 'family-notebook' ) . '</h3>';
	if ( ! famnb_email_link_enabled() ) {
		echo $alert( __( 'Sign-in links are turned off on this site. Please sign in with your password.', 'family-notebook' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in $alert.
		echo $back; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built above with esc_url and esc_html.
		return ob_get_clean();
	}
	if ( $has ) {
		$user = famnb_signin_link_user( $uid, $token );
		if ( ! $user ) {
			echo $alert( __( 'This sign-in link has expired or was already used. Ask for a new one.', 'family-notebook' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in $alert.
			echo '<p style="text-align: center;"><a href="' . esc_url( famnb_email_link_url() ) . '">' . esc_html__( 'Email me a new link', 'family-notebook' ) . '</a></p>';
			echo $back; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built above with esc_url and esc_html.
			return ob_get_clean();
		}
		$link = get_user_meta( $user->ID, FAMNB_SIGNIN_LINK_META, true );
		/* translators: %s: the person's name */
		echo '<p style="font-size: 15px; color: #334155;">' . esc_html( sprintf( __( 'Welcome back, %s.', 'family-notebook' ), $user->display_name ) ) . '</p>';
		echo '<form id="fn-signin-link-form" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" method="post">';
		echo '<input type="hidden" name="action" value="famnb_signin_link">';
		echo '<input type="hidden" name="token" value="' . esc_attr( $token ) . '">';
		echo '<input type="hidden" name="u" value="' . esc_attr( (string) $user->ID ) . '">';
		wp_nonce_field( 'famnb_signin_link', 'famnb_signin_nonce' );
		echo famnb_keep_signed_in_field( 'fn-signin-remember' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with esc_attr and esc_html.
		if ( ! empty( $link['remember'] ) ) {
			echo '<script>document.getElementById("fn-signin-remember").checked=true;</script>';
		}
		echo '<p style="margin: 0;"><input type="submit" id="wp-submit" style="' . esc_attr( $button ) . '" value="' . esc_attr__( 'Sign in', 'family-notebook' ) . '"></p>';
		echo '</form>';
		echo '<p style="font-size: 13px; color: #64748b; margin: 12px 0 0;">' . esc_html__( 'This link works once. If you did not ask for it, close this page.', 'family-notebook' ) . '</p>';
		return ob_get_clean();
	}
	if ( 'sent' === $ask ) {
		echo '<p class="fn-login-sent" role="status" style="padding: 10px 12px; background: #f0fdf4; border: 1px solid #bbf7d0; color: #166534; border-radius: 8px; font-size: 14px;">' . esc_html__( 'If there is an account with that email, a sign-in link is on its way. It works once, for 15 minutes. Open it on this device.', 'family-notebook' ) . '</p>';
		echo '<p style="font-size: 13px; color: #64748b;">' . esc_html__( 'Nothing after a few minutes? Check your spam folder, or ask for a new link.', 'family-notebook' ) . '</p>';
		echo '<p style="text-align: center; font-size: 14px;"><a style="color: #0369a1;" href="' . esc_url( famnb_email_link_url() ) . '">' . esc_html__( 'Send another link', 'family-notebook' ) . '</a></p>';
		echo $back; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built above with esc_url and esc_html.
		return ob_get_clean();
	}
	if ( 'busy' === $error ) {
		echo $alert( __( 'Too many requests. Please wait a while and try again.', 'family-notebook' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in $alert.
	} elseif ( 'check' === $error ) {
		echo $alert( __( 'Please complete the check below and try again.', 'family-notebook' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in $alert.
	} elseif ( 'used' === $error ) {
		echo $alert( __( 'That sign-in link has expired or was already used. Ask for a new one.', 'family-notebook' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in $alert.
	}
	echo '<p style="font-size: 14px; color: #475569;">' . esc_html__( 'Type the email you sign in with. We will email you a link that signs you in, no password needed.', 'family-notebook' ) . '</p>';
	echo '<form id="fn-email-link-form" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" method="post">';
	echo '<input type="hidden" name="action" value="famnb_email_link">';
	wp_nonce_field( 'famnb_email_link', 'famnb_link_nonce' );
	echo '<p><label for="user_login" style="display: block; font-size: 14px; color: #475569; margin-bottom: 5px; font-weight: bold;">' . esc_html__( 'Email', 'family-notebook' ) . '</label><input type="text" name="user_login" id="user_login" autocomplete="username" autocapitalize="none" required style="width: 100%; padding: 10px; border: 1px solid #cbd5e1; border-radius: 4px; box-sizing: border-box; font-size: 16px;"></p>';
	echo famnb_keep_signed_in_field( 'fn-link-remember' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with esc_attr and esc_html.
	/** Fields other plugins add to the lost password form (CAPTCHA), as on wp-login.php. */
	do_action( 'lostpassword_form' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core's own hook.
	echo '<p style="margin: 0;"><input type="submit" id="wp-submit" style="' . esc_attr( $button ) . '" value="' . esc_attr__( 'Email me a link', 'family-notebook' ) . '"></p>';
	echo '</form>';
	echo $back; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built above with esc_url and esc_html.
	return ob_get_clean();
}

/* ---------- Asking for a link ---------- */

add_action( 'admin_post_nopriv_famnb_email_link', 'famnb_handle_email_link' );
add_action( 'admin_post_famnb_email_link', 'famnb_handle_email_link' );
function famnb_handle_email_link() {
	$card = famnb_email_link_url();
	if ( ! famnb_email_link_enabled() || ! isset( $_POST['famnb_link_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['famnb_link_nonce'] ) ), 'famnb_email_link' ) ) {
		wp_safe_redirect( $card );
		exit;
	}
	if ( ! famnb_rate_limit( 'email-link-' . famnb_client_ip(), (int) apply_filters( 'famnb_email_link_limit', 5 ), HOUR_IN_SECONDS ) ) {
		wp_safe_redirect( add_query_arg( 'famnb_link_error', 'busy', $card ) );
		exit;
	}
	$login = isset( $_POST['user_login'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['user_login'] ) ) ) : '';
	$user  = false;
	if ( '' !== $login ) {
		$user = is_email( $login ) ? get_user_by( 'email', $login ) : get_user_by( 'login', $login );
	}
	// CAPTCHA plugins that guard the lost password form answer here, whether or not the account exists.
	$errors = new WP_Error();
	do_action( 'lostpassword_post', $errors, $user ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core's own hook.
	if ( $errors->has_errors() ) {
		wp_safe_redirect( add_query_arg( 'famnb_link_error', 'check', $card ) );
		exit;
	}
	$remember = ! empty( $_POST['famnb_remember'] );
	if ( $user && famnb_rate_limit( 'email-link-user-' . $user->ID, 3, 15 * MINUTE_IN_SECONDS ) ) {
		if ( famnb_email_link_allowed( $user ) ) {
			famnb_send_signin_link( $user, $remember );
		} else {
			famnb_send_signin_link_refusal( $user );
		}
	}
	wp_safe_redirect( add_query_arg( 'famnb_link', 'sent', famnb_app_url() ) );
	exit;
}

/**
 * Whether this account may sign in with a link. Administrators can't by default: a link skips
 * the password, and two-factor plugins that check only the password form would not ask for
 * their code. Filter famnb_email_link_allowed changes that.
 */
function famnb_email_link_allowed( WP_User $user ) {
	$allowed = ! user_can( $user, 'manage_options' ) && ! is_super_admin( $user->ID );
	return (bool) apply_filters( 'famnb_email_link_allowed', $allowed, $user );
}

/** For an account that can't use links: says so by email, so the answer on the page stays the same. */
function famnb_send_signin_link_refusal( WP_User $user ) {
	$app  = famnb_app_name();
	$html = '<html><body style="font-family: sans-serif; color: #334155;">'
		/* translators: %s: app name */
		. '<h2>' . esc_html( sprintf( __( 'Sign in to %s', 'family-notebook' ), $app ) ) . '</h2>'
		. '<p>' . esc_html__( 'Someone asked for a sign-in link for your account. Sign-in links are not available for administrator accounts, so please sign in with your password.', 'family-notebook' ) . '</p>'
		. '<p><a href="' . esc_url( famnb_app_url() ) . '">' . esc_html( famnb_app_url() ) . '</a></p>'
		. '<p style="font-size: 13px; color: #64748b;">' . esc_html__( 'If you did not ask for this, you can ignore this email.', 'family-notebook' ) . '</p>'
		. '</body></html>';
	/* translators: %s: app name */
	return wp_mail( $user->user_email, sprintf( __( 'Your sign-in link: %s', 'family-notebook' ), $app ), $html, array( 'Content-Type: text/html; charset=UTF-8' ) );
}

/** Makes a new link (the old one stops working) and emails it. */
function famnb_send_signin_link( WP_User $user, $remember ) {
	$token = wp_generate_password( 40, false, false );
	update_user_meta(
		$user->ID,
		FAMNB_SIGNIN_LINK_META,
		array(
			'hash'     => hash( 'sha256', $token ),
			'expires'  => time() + FAMNB_SIGNIN_LINK_TTL,
			'remember' => (bool) $remember,
		)
	);
	$link = add_query_arg(
		array(
			'famnb_signin' => $token,
			'u'            => $user->ID,
		),
		famnb_app_url()
	);
	$app  = famnb_app_name();
	$html = '<html><body style="font-family: sans-serif; color: #334155;">'
		/* translators: %s: app name */
		. '<h2>' . esc_html( sprintf( __( 'Sign in to %s', 'family-notebook' ), $app ) ) . '</h2>'
		/* translators: %s: the person's name */
		. '<p>' . esc_html( sprintf( __( 'Hi %s, use this link to sign in. It works once, for 15 minutes:', 'family-notebook' ), $user->display_name ) ) . '</p>'
		. '<p><a href="' . esc_url( $link ) . '" style="display: inline-block; padding: 12px 18px; background: #0284c7; color: #fff; border-radius: 8px; text-decoration: none; font-weight: bold;">' . esc_html__( 'Sign in', 'family-notebook' ) . '</a></p>'
		. '<p style="font-size: 13px; color: #64748b;">' . esc_html__( 'If you did not ask for this, you can ignore this email. Nobody can sign in without the link, and your password stays the same.', 'family-notebook' ) . '</p>'
		. '</body></html>';
	/* translators: %s: app name */
	// A failure is remembered for Site Health by wp_mail_failed (includes/site-health.php).
	return wp_mail( $user->user_email, sprintf( __( 'Your sign-in link: %s', 'family-notebook' ), $app ), $html, array( 'Content-Type: text/html; charset=UTF-8' ) );
}

/* ---------- Following the link ---------- */

add_action( 'admin_post_nopriv_famnb_signin_link', 'famnb_handle_signin_link' );
add_action( 'admin_post_famnb_signin_link', 'famnb_handle_signin_link' );
function famnb_handle_signin_link() {
	$token = isset( $_POST['token'] ) ? famnb_clean_signin_token( sanitize_text_field( wp_unslash( $_POST['token'] ) ) ) : '';
	$uid   = isset( $_POST['u'] ) ? absint( $_POST['u'] ) : 0;
	$used  = add_query_arg( array( 'famnb_link' => '1', 'famnb_link_error' => 'used' ), famnb_app_url() );
	if ( ! famnb_email_link_enabled() || ! isset( $_POST['famnb_signin_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['famnb_signin_nonce'] ) ), 'famnb_signin_link' ) ) {
		wp_safe_redirect( add_query_arg( array( 'famnb_signin' => $token, 'u' => $uid ), famnb_app_url() ) );
		exit;
	}
	if ( ! famnb_rate_limit( 'signin-link-' . famnb_client_ip(), 20, HOUR_IN_SECONDS ) ) {
		wp_safe_redirect( add_query_arg( array( 'famnb_link' => '1', 'famnb_link_error' => 'busy' ), famnb_app_url() ) );
		exit;
	}
	$user = famnb_signin_link_user( $uid, $token );
	if ( ! $user || ! famnb_email_link_allowed( $user ) ) {
		wp_safe_redirect( $used );
		exit;
	}
	// Single use: gone before the session starts.
	delete_user_meta( $user->ID, FAMNB_SIGNIN_LINK_META );
	$remember = ! empty( $_POST['famnb_remember'] );
	if ( is_user_logged_in() && get_current_user_id() !== $user->ID ) {
		wp_logout();
	}
	wp_set_current_user( $user->ID );
	wp_set_auth_cookie( $user->ID, $remember );
	/** Like any other sign-in: login logs, two-factor plugins and last-login trackers see it. */
	do_action( 'wp_login', $user->user_login, $user ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core's own hook.
	wp_safe_redirect( famnb_app_url() );
	exit;
}

/**
 * How long "keep me signed in" lasts: 90 days in the installed app (the form says it is the
 * installed app), otherwise WordPress's 14 days. Only for the app's own sign-in forms.
 */
add_filter( 'auth_cookie_expiration', 'famnb_installed_app_cookie_expiration', 10, 3 );
function famnb_installed_app_cookie_expiration( $length, $user_id, $remember ) {
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- only the length of a session that is being started anyway.
	$from_app = ! empty( $_POST['famnb_login'] ) || ( isset( $_POST['action'] ) && 'famnb_signin_link' === $_POST['action'] );
	if ( $remember && $from_app && ! empty( $_POST['famnb_installed'] ) && '1' === $_POST['famnb_installed'] ) {
		return max( (int) $length, (int) apply_filters( 'famnb_installed_app_session_days', 90 ) * DAY_IN_SECONDS );
	}
	// phpcs:enable
	return $length;
}
