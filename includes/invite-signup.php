<?php
/**
 * Email invitations for people without an account (from Professional Notebook, simplified).
 *
 * Inviting an email that has no account on the site creates a single-use invitation that
 * expires after 14 days. The email links to the app page with ?famnb_invite=<token>; the token
 * is stored only as its sha256. On that page a signed-out visitor creates their account (even
 * when the site's own registration is closed: the token shows they received the email) or, if
 * the email already has an account, signs in. A signed-in visitor gets an Accept button.
 *
 * Before this, the email carried the workspace's shared join code, which only worked when the
 * site allowed registration and let anyone holding it join for as long as the code lived.
 *
 * Invitations are kept in the option famnb_invites (token hash => invitation), which suits the
 * size of a family notebook and needs no new table.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'FAMNB_INVITE_DAYS', 14 );

/** A 32-byte token as 64 hex characters, or '' if it isn't one. */
function famnb_clean_invite_token( $token ) {
	$token = strtolower( (string) $token );
	return ( 64 === strlen( $token ) && ctype_xdigit( $token ) ) ? $token : '';
}

/** All invitations, without ones that ended more than 30 days ago. */
function famnb_invites() {
	$list = get_option( 'famnb_invites', array() );
	return is_array( $list ) ? $list : array();
}

function famnb_save_invites( $list ) {
	$cut = time() - 30 * DAY_IN_SECONDS;
	foreach ( $list as $hash => $inv ) {
		if ( ! is_array( $inv ) || (int) ( $inv['expires'] ?? 0 ) < $cut || ( ! empty( $inv['accepted'] ) && (int) $inv['accepted'] < $cut ) ) {
			unset( $list[ $hash ] );
		}
	}
	update_option( 'famnb_invites', $list, false );
}

/** The invitation for a token (with its hash under 'hash'), or null. */
function famnb_find_invite( $token ) {
	$token = famnb_clean_invite_token( $token );
	if ( '' === $token ) {
		return null;
	}
	$hash = hash( 'sha256', $token );
	$list = famnb_invites();
	return isset( $list[ $hash ] ) && is_array( $list[ $hash ] ) ? $list[ $hash ] + array( 'hash' => $hash ) : null;
}

/** pending, accepted or expired. */
function famnb_invite_status( $invite ) {
	if ( ! empty( $invite['accepted'] ) ) {
		return 'accepted';
	}
	if ( (int) ( $invite['expires'] ?? 0 ) < time() || famnb_is_workspace_trashed( (int) $invite['ws'] ) || '' === famnb_workspace_name( (int) $invite['ws'] ) ) {
		return 'expired';
	}
	return 'pending';
}

/** Creates an invitation (replacing an open one for the same email and workspace). Returns the raw token. */
function famnb_create_invite( $ws, $email, $role, $by ) {
	$list = famnb_invites();
	foreach ( $list as $hash => $inv ) {
		if ( (int) $inv['ws'] === (int) $ws && strtolower( $inv['email'] ) === strtolower( $email ) && empty( $inv['accepted'] ) ) {
			unset( $list[ $hash ] );
		}
	}
	$token          = bin2hex( random_bytes( 32 ) );
	$list[ hash( 'sha256', $token ) ] = array(
		'ws'      => (int) $ws,
		'email'   => (string) $email,
		'role'    => in_array( $role, famnb_allowed_roles(), true ) ? $role : 'viewer',
		'by'      => (int) $by,
		'created' => time(),
		'expires' => time() + FAMNB_INVITE_DAYS * DAY_IN_SECONDS,
	);
	famnb_save_invites( $list );
	return $token;
}

/** The link in the email: the app page with the token. */
function famnb_invite_url( $token ) {
	return add_query_arg( 'famnb_invite', $token, famnb_app_url() );
}

/**
 * Marks an invitation used and adds the person to its workspace. Returns the workspace id or WP_Error.
 * Someone who is already a member keeps the access they have.
 */
function famnb_accept_invite( $invite, $user_id ) {
	global $wpdb;
	$status = famnb_invite_status( $invite );
	if ( 'pending' !== $status ) {
		return new WP_Error( 'invite_' . $status, 'accepted' === $status ? __( 'This invitation has already been used.', 'family-notebook' ) : __( 'This invitation has expired. Ask for a new one.', 'family-notebook' ), array( 'status' => 410 ) );
	}
	$list = famnb_invites();
	if ( ! isset( $list[ $invite['hash'] ] ) || ! empty( $list[ $invite['hash'] ]['accepted'] ) ) {
		return new WP_Error( 'invite_accepted', __( 'This invitation has already been used.', 'family-notebook' ), array( 'status' => 410 ) );
	}
	$list[ $invite['hash'] ]['accepted'] = time();
	$list[ $invite['hash'] ]['user']     = (int) $user_id;
	famnb_save_invites( $list );
	$ws = (int) $invite['ws'];
	if ( ! famnb_get_workspace_role( $ws, $user_id ) ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- the plugin's own table.
		$wpdb->insert( $wpdb->prefix . 'famnb_workspace_members', array( 'workspace_id' => $ws, 'user_id' => (int) $user_id, 'app_role' => $invite['role'] ) );
	}
	return $ws;
}

/** Fixed-window rate limit in a transient. True if the action may go ahead (and counts it). */
function famnb_rate_limit( $key, $limit, $window ) {
	$name  = 'famnb_rl_' . md5( $key );
	$entry = get_transient( $name );
	if ( ! is_array( $entry ) || empty( $entry['until'] ) || $entry['until'] < time() ) {
		$entry = array( 'count' => 0, 'until' => time() + $window );
	}
	if ( $entry['count'] >= $limit ) {
		return false;
	}
	++$entry['count'];
	set_transient( $name, $entry, max( 1, $entry['until'] - time() ) );
	return true;
}

/** The visitor's address for rate limits (REMOTE_ADDR only: proxy headers can be forged). */
function famnb_client_ip() {
	return isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
}

/** The token in the current page's address, if any. */
function famnb_invite_token_from_request() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The token itself is the credential; it is checked against its stored hash.
	return isset( $_GET['famnb_invite'] ) ? famnb_clean_invite_token( sanitize_text_field( wp_unslash( $_GET['famnb_invite'] ) ) ) : '';
}

/** Pages opened from an invitation link carry the token: no page caching, no referrer to other sites. */
add_action( 'template_redirect', 'famnb_invite_page_headers' );
function famnb_invite_page_headers() {
	if ( '' === famnb_invite_token_from_request() ) {
		return;
	}
	nocache_headers();
	header( 'Referrer-Policy: no-referrer' );
}

/**
 * The invitation card on the app page: create an account or sign in (signed out), or Accept
 * (signed in). '' when the page has no invitation.
 */
function famnb_render_invite_card() {
	$token = famnb_invite_token_from_request();
	if ( '' === $token ) {
		return '';
	}
	$invite = famnb_find_invite( $token );
	$status = $invite ? famnb_invite_status( $invite ) : 'invalid';
	$box    = 'max-width: 420px; margin: 40px auto; padding: 30px; background: #fff; border: 1px solid #e2e8f0; border-radius: 8px; box-shadow: 0 4px 6px -1px rgb(0 0 0 / 0.1); font-family: sans-serif; color: #334155;';
	$input  = 'width: 100%; padding: 10px; border: 1px solid #cbd5e1; border-radius: 4px; box-sizing: border-box; font-size: 16px;';
	$label  = 'display: block; font-size: 14px; color: #475569; margin-bottom: 5px; font-weight: bold;';
	$button = 'width: 100%; background-color: #0f172a; color: white; border: none; padding: 12px; border-radius: 4px; font-weight: bold; cursor: pointer; font-size: 16px;';
	$here   = famnb_invite_url( $token );

	ob_start();
	echo '<div class="fn-invite-card" style="' . esc_attr( $box ) . '">';
	echo '<h2 style="text-align: center; color: #1e293b; margin-top: 0;">' . esc_html( famnb_app_name() ) . '</h2>';
	if ( 'pending' !== $status ) {
		$msg = array(
			'accepted' => __( 'This invitation has already been used. Sign in to open your notebook.', 'family-notebook' ),
			'expired'  => __( 'This invitation has expired. Ask the person who invited you for a new one.', 'family-notebook' ),
			'invalid'  => __( 'This invitation link is not valid.', 'family-notebook' ),
		);
		echo '<p>' . esc_html( $msg[ $status ] ) . '</p>';
		echo '<p><a href="' . esc_url( remove_query_arg( array( 'famnb_invite', 'famnb_invite_error' ) ) ) . '">' . esc_html( is_user_logged_in() ? __( 'Open the notebook', 'family-notebook' ) : __( 'Go to sign in', 'family-notebook' ) ) . '</a></p></div>';
		return ob_get_clean();
	}

	/* translators: %s: workspace name */
	echo '<p style="text-align: center;">' . sprintf( esc_html__( 'You are invited to %s.', 'family-notebook' ), '<strong>' . esc_html( famnb_workspace_name( (int) $invite['ws'] ) ) . '</strong>' ) . '</p>';

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks which message to show.
	$error  = isset( $_GET['famnb_invite_error'] ) ? sanitize_key( wp_unslash( $_GET['famnb_invite_error'] ) ) : '';
	$errors = array(
		'name'     => __( 'Please enter your name.', 'family-notebook' ),
		'password' => __( 'Please choose a password of at least 8 characters.', 'family-notebook' ),
		'limit'    => __( 'Too many attempts. Please try again later.', 'family-notebook' ),
		'failed'   => __( 'That did not work. Please try again.', 'family-notebook' ),
	);
	if ( isset( $errors[ $error ] ) ) {
		echo '<p role="alert" style="padding: 10px; background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; border-radius: 4px;">' . esc_html( $errors[ $error ] ) . '</p>';
	}

	if ( is_user_logged_in() ) {
		echo '<form action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" method="post">';
		echo '<input type="hidden" name="action" value="famnb_invite_accept">';
		echo '<input type="hidden" name="famnb_invite" value="' . esc_attr( $token ) . '">';
		wp_nonce_field( 'famnb_invite_accept', 'famnb_invite_nonce' );
		echo '<p><input type="submit" value="' . esc_attr__( 'Accept invitation', 'family-notebook' ) . '" style="' . esc_attr( $button ) . '"></p>';
		echo '</form>';
		echo '<p style="text-align: center; font-size: 14px;"><a href="' . esc_url( remove_query_arg( array( 'famnb_invite', 'famnb_invite_error' ) ) ) . '">' . esc_html__( 'Not now', 'family-notebook' ) . '</a></p></div>';
		return ob_get_clean();
	}

	if ( email_exists( $invite['email'] ) ) {
		echo '<p>' . esc_html__( 'You already have an account. Sign in to accept.', 'family-notebook' ) . '</p>';
		echo '<form action="' . esc_url( site_url( 'wp-login.php', 'login_post' ) ) . '" method="post">';
		echo '<input type="hidden" name="famnb_login" value="1">';
		echo '<p><label for="user_login" style="' . esc_attr( $label ) . '">' . esc_html__( 'Email or Username', 'family-notebook' ) . '</label><input type="text" name="log" id="user_login" value="' . esc_attr( $invite['email'] ) . '" style="' . esc_attr( $input ) . '" required></p>';
		echo '<p><label for="user_pass" style="' . esc_attr( $label ) . '">' . esc_html__( 'Password', 'family-notebook' ) . '</label><input type="password" name="pwd" id="user_pass" style="' . esc_attr( $input ) . '" required></p>';
		/** Fields other plugins add to the sign-in form (CAPTCHA, login limits, two-factor). */
		do_action( 'login_form' );
		echo '<input type="hidden" name="redirect_to" value="' . esc_url( $here ) . '">';
		echo '<p><input type="submit" value="' . esc_attr__( 'Sign in', 'family-notebook' ) . '" style="' . esc_attr( $button ) . '"></p>';
		echo '<p style="text-align: center;"><a href="' . esc_url( wp_lostpassword_url( $here ) ) . '" style="font-size: 14px;">' . esc_html__( 'Forgot Password?', 'family-notebook' ) . '</a></p>';
		echo '</form></div>';
		return ob_get_clean();
	}

	echo '<form action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" method="post">';
	echo '<input type="hidden" name="action" value="famnb_invite_signup">';
	echo '<input type="hidden" name="famnb_invite" value="' . esc_attr( $token ) . '">';
	wp_nonce_field( 'famnb_invite_signup', 'famnb_invite_nonce' );
	echo '<p><label style="' . esc_attr( $label ) . '">' . esc_html__( 'Email', 'family-notebook' ) . '</label><input type="email" value="' . esc_attr( $invite['email'] ) . '" style="' . esc_attr( $input ) . ' background: #f8fafc;" readonly></p>';
	echo '<p><label for="fn-invite-name" style="' . esc_attr( $label ) . '">' . esc_html__( 'Your name', 'family-notebook' ) . '</label><input type="text" name="name" id="fn-invite-name" autocomplete="name" maxlength="100" style="' . esc_attr( $input ) . '" required></p>';
	echo '<p><label for="fn-invite-pass" style="' . esc_attr( $label ) . '">' . esc_html__( 'Choose a password', 'family-notebook' ) . '</label><input type="password" name="password" id="fn-invite-pass" autocomplete="new-password" minlength="8" style="' . esc_attr( $input ) . '" required></p>';
	echo '<p><input type="submit" value="' . esc_attr__( 'Create account and join', 'family-notebook' ) . '" style="' . esc_attr( $button ) . '"></p>';
	echo '</form>';
	echo '<p style="text-align: center; font-size: 14px;"><a href="' . esc_url( wp_login_url( $here ) ) . '">' . esc_html__( 'I already have an account', 'family-notebook' ) . '</a></p>';
	echo '</div>';
	return ob_get_clean();
}

/** Back to the invitation page with a message. */
function famnb_invite_back( $token, $code = '' ) {
	$url = famnb_invite_url( $token );
	wp_safe_redirect( $code ? add_query_arg( 'famnb_invite_error', $code, $url ) : $url );
	exit;
}

/** Creates the invited person's account (registration may be closed), signs them in and accepts. */
add_action( 'admin_post_nopriv_famnb_invite_signup', 'famnb_handle_invite_signup' );
add_action( 'admin_post_famnb_invite_signup', 'famnb_handle_invite_signup' );
function famnb_handle_invite_signup() {
	$token = isset( $_POST['famnb_invite'] ) ? famnb_clean_invite_token( sanitize_text_field( wp_unslash( $_POST['famnb_invite'] ) ) ) : '';
	if ( is_user_logged_in() ) {
		famnb_invite_back( $token ); // Signed in: the card offers Accept.
	}
	if ( ! isset( $_POST['famnb_invite_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['famnb_invite_nonce'] ) ), 'famnb_invite_signup' ) ) {
		famnb_invite_back( $token, 'failed' );
	}
	if ( ! famnb_rate_limit( 'invite-signup-' . famnb_client_ip(), 10, HOUR_IN_SECONDS ) ) {
		famnb_invite_back( $token, 'limit' );
	}
	$invite = famnb_find_invite( $token );
	if ( ! $invite || 'pending' !== famnb_invite_status( $invite ) || email_exists( $invite['email'] ) ) {
		famnb_invite_back( $token ); // The card explains, or offers sign-in for an email that has an account.
	}
	$name = isset( $_POST['name'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_POST['name'] ) ), 0, 100 ) : '';
	// Passwords are used as typed (WordPress hashes them); don't sanitize them.
	$pass = isset( $_POST['password'] ) ? (string) wp_unslash( $_POST['password'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	if ( '' === $name ) {
		famnb_invite_back( $token, 'name' );
	}
	if ( strlen( $pass ) < 8 ) {
		famnb_invite_back( $token, 'password' );
	}
	$base  = sanitize_user( strtok( $invite['email'], '@' ), true );
	$base  = '' !== $base ? $base : 'member';
	$login = $base;
	for ( $i = 2; username_exists( $login ); $i++ ) {
		$login = $base . $i;
	}
	$user_id = wp_insert_user(
		array(
			'user_login'   => $login,
			'user_email'   => $invite['email'],
			'user_pass'    => $pass,
			'display_name' => $name,
			'first_name'   => $name,
			'role'         => 'subscriber', // Never the site's default role: it could be one that edits the site.
		)
	);
	if ( is_wp_error( $user_id ) ) {
		famnb_invite_back( $token, 'failed' );
	}
	$ws = famnb_accept_invite( $invite, $user_id );
	wp_set_current_user( $user_id );
	wp_set_auth_cookie( $user_id, true );
	$to = remove_query_arg( array( 'famnb_invite', 'famnb_invite_error' ), famnb_app_url() );
	wp_safe_redirect( is_wp_error( $ws ) ? $to : $to . '#/w/' . $ws );
	exit;
}

/** A signed-in person accepts an invitation (the Accept button on the card). */
add_action( 'admin_post_famnb_invite_accept', 'famnb_handle_invite_accept' );
function famnb_handle_invite_accept() {
	$token = isset( $_POST['famnb_invite'] ) ? famnb_clean_invite_token( sanitize_text_field( wp_unslash( $_POST['famnb_invite'] ) ) ) : '';
	if ( ! isset( $_POST['famnb_invite_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['famnb_invite_nonce'] ) ), 'famnb_invite_accept' ) ) {
		famnb_invite_back( $token, 'failed' );
	}
	if ( ! famnb_rate_limit( 'invite-accept-' . get_current_user_id(), 20, HOUR_IN_SECONDS ) ) {
		famnb_invite_back( $token, 'limit' );
	}
	$invite = famnb_find_invite( $token );
	$ws     = $invite ? famnb_accept_invite( $invite, get_current_user_id() ) : new WP_Error( 'invalid', '' );
	if ( is_wp_error( $ws ) ) {
		famnb_invite_back( $token );
	}
	wp_safe_redirect( remove_query_arg( array( 'famnb_invite', 'famnb_invite_error' ), famnb_app_url() ) . '#/w/' . $ws );
	exit;
}
