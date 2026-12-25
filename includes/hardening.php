<?php
/**
 * Security hardening, carried over from Professional Notebook's review of 2026-12-21.
 *
 * - The app page can't be shown inside another site's frame (clickjacking of the sign-in
 *   card and the app): Content-Security-Policy frame-ancestors, plus X-Frame-Options for old
 *   browsers. Filter famnb_frame_ancestors: the allowed sources ("'self'" by default, so the
 *   block editor, the Customizer and page builders on this site still work); '' sends nothing.
 * - A deleted account leaves every workspace. A workspace it owned goes to its next member
 *   (organizer first), or is deleted when nobody else is in it.
 * - A wrong email or password typed on the app's sign-in card goes back to the card with a
 *   message (the card also fires login_form, so CAPTCHA and login limit plugins work there).
 * - Opening an invite link never joins by itself: the app shows a Join card and joins on a tap
 *   (see includes/invites.php and src/components/Invite.js).
 *
 * Elsewhere for the same review: private files are no longer cached for 7 days
 * (includes/media.php) and an invitation email that could not be sent says so.
 *
 * @package FamilyNotebook
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'template_redirect', 'famnb_send_frame_headers' );
function famnb_send_frame_headers() {
	if ( headers_sent() || ! famnb_is_app_page() || famnb_in_page_builder() ) {
		return;
	}
	$ancestors = trim( preg_replace( '/[\r\n;,]+/', ' ', (string) apply_filters( 'famnb_frame_ancestors', "'self'" ) ) );
	if ( '' === $ancestors ) {
		return;
	}
	header( 'Content-Security-Policy: frame-ancestors ' . $ancestors );
	if ( "'self'" === $ancestors ) {
		header( 'X-Frame-Options: SAMEORIGIN' );
	}
}

/** A deleted account: its memberships, and workspaces nobody else owns. */
add_action( 'delete_user', 'famnb_on_delete_user' );
add_action( 'wpmu_delete_user', 'famnb_on_delete_user' );
function famnb_on_delete_user( $user_id ) {
	global $wpdb;
	$user_id = (int) $user_id;
	$members = $wpdb->prefix . 'famnb_workspace_members';
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables.
	$owned = $wpdb->get_col( $wpdb->prepare( 'SELECT workspace_id FROM %i WHERE user_id = %d AND app_role = %s', $members, $user_id, 'owner' ) );
	$wpdb->delete( $members, array( 'user_id' => $user_id ) );
	// phpcs:enable
	foreach ( (array) $owned as $ws ) {
		famnb_rehome_or_delete_workspace( (int) $ws );
	}
}

/**
 * A workspace with no owner left: the longest-standing organizer, else user, else viewer
 * becomes its owner; with no members left it is deleted with everything in it.
 *
 * @return string kept, rehomed or deleted.
 */
function famnb_rehome_or_delete_workspace( $ws ) {
	global $wpdb;
	$members = $wpdb->prefix . 'famnb_workspace_members';
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables.
	if ( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE workspace_id = %d AND app_role = %s', $members, $ws, 'owner' ) ) > 0 ) {
		return 'kept';
	}
	$next = $wpdb->get_var( $wpdb->prepare( "SELECT user_id FROM %i WHERE workspace_id = %d ORDER BY CASE app_role WHEN 'organizer' THEN 1 WHEN 'user' THEN 2 ELSE 3 END, id LIMIT 1", $members, $ws ) );
	if ( $next ) {
		$wpdb->update( $members, array( 'app_role' => 'owner' ), array( 'workspace_id' => $ws, 'user_id' => (int) $next ) );
		return 'rehomed';
	}
	// phpcs:enable
	famnb_delete_workspace_everything( $ws );
	return 'deleted';
}

/** Deletes a workspace and everything in it, as Delete workspace in the app does. */
function famnb_delete_workspace_everything( $ws ) {
	global $wpdb;
	$ws = (int) $ws;
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables.
	$wpdb->delete( $wpdb->prefix . 'famnb_workspaces', array( 'id' => $ws ) );
	$wpdb->delete( $wpdb->prefix . 'famnb_workspace_members', array( 'workspace_id' => $ws ) );
	// phpcs:enable
	famnb_delete_workspace_card( $ws );
	famnb_delete_workspace_media( $ws );
	$roles = get_option( 'famnb_join_roles', array() );
	if ( is_array( $roles ) && isset( $roles[ $ws ] ) ) {
		unset( $roles[ $ws ] );
		update_option( 'famnb_join_roles', $roles, false );
	}
	$posts = get_posts(
		array(
			'post_type'      => array( 'famnb_note_page', 'famnb_template' ),
			'post_status'    => array( 'any', 'trash' ),
			'meta_key'       => '_famnb_workspace_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'meta_value'     => $ws, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			'posts_per_page' => -1,
			'fields'         => 'ids',
		)
	);
	foreach ( $posts as $id ) {
		wp_delete_post( $id, true );
	}
}

/**
 * A wrong email or password typed on the app's sign-in card goes back to the card with a
 * message, instead of WordPress's own login page. Other errors (a CAPTCHA, a lockout from a
 * login limit plugin) stay on wp-login.php, which shows that plugin's own message.
 */
add_action( 'wp_login_failed', 'famnb_login_failed_back_to_app', 10, 2 );
function famnb_login_failed_back_to_app( $username, $error = null ) {
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- wp-login.php has no nonce; this only picks where a failed sign-in lands.
	if ( empty( $_POST['famnb_login'] ) || empty( $_POST['redirect_to'] ) ) {
		return;
	}
	$codes = is_wp_error( $error ) ? $error->get_error_codes() : array( 'incorrect_password' );
	if ( array_diff( $codes, array( 'invalid_username', 'invalid_email', 'incorrect_password', 'empty_username', 'empty_password' ) ) ) {
		return;
	}
	$back = wp_validate_redirect( esc_url_raw( wp_unslash( $_POST['redirect_to'] ) ), '' );
	// phpcs:enable
	if ( '' === $back ) {
		return;
	}
	wp_safe_redirect( add_query_arg( 'famnb_login_error', '1', $back ) );
	exit;
}
