<?php
/**
 * Download my data and delete my account (from Professional Notebook 1.1.0, 4efc888).
 *
 * - "Your Data" in the workspace menu and on the phone's Me tab.
 * - Download my data: GET /me/export answers a zip (data.json plus the photos and files the
 *   person uploaded to workspaces they own), or data.json alone where PHP has no ZipArchive.
 *   The JSON holds their profile, email alert choices, memberships, the notes of the
 *   workspaces they own and the comments they wrote. 5 downloads an hour.
 * - Delete my account: POST /me/delete emails a confirmation link (?famnb_delete=<token> on the
 *   app page; sha256 in user meta famnb_delete_token, 24 hours, single use). The card on the app
 *   page says what happens and deletes on a button press. Their workspaces that others use go
 *   to the next member and the others are deleted (famnb_on_delete_user in hardening.php).
 *   Site administrators can't delete themselves here.
 * - When any account is deleted, its comments stay without its name.
 * - Suggested privacy policy text (Settings > Privacy > Policy Guide).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'FAMNB_DELETE_LINK_HOURS', 24 );

add_action( 'rest_api_init', 'famnb_register_privacy_routes' );
function famnb_register_privacy_routes() {
	$ns = 'family-notebook/v1';
	register_rest_route( $ns, '/me/privacy', array( 'methods' => 'GET', 'callback' => 'famnb_api_my_privacy', 'permission_callback' => 'is_user_logged_in' ) );
	register_rest_route( $ns, '/me/export', array( 'methods' => 'GET', 'callback' => 'famnb_api_my_export', 'permission_callback' => 'is_user_logged_in' ) );
	register_rest_route( $ns, '/me/delete', array( 'methods' => 'POST', 'callback' => 'famnb_api_my_delete_request', 'permission_callback' => 'is_user_logged_in' ) );
}

/** '' when the person may delete their own account here, else why not. */
function famnb_self_delete_refusal( $user_id ) {
	if ( user_can( $user_id, 'manage_options' ) || is_super_admin( $user_id ) ) {
		return __( 'You look after this website, so your account can\'t be deleted from the app. Use Users in the WordPress dashboard.', 'family-notebook' );
	}
	return (string) apply_filters( 'famnb_self_delete_refusal', '', $user_id );
}

/** IDs of the workspaces the person owns. */
function famnb_my_owned_workspace_ids( $user_id ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.
	return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT workspace_id FROM %i WHERE user_id = %d AND app_role = %s', $wpdb->prefix . 'famnb_workspace_members', $user_id, 'owner' ) ) );
}

/** What deleting would do: the person's own workspaces, with or without other members. */
function famnb_my_workspaces_summary( $user_id ) {
	global $wpdb;
	$m = $wpdb->prefix . 'famnb_workspace_members';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables.
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT w.workspace_name, (SELECT COUNT(*) FROM %i o WHERE o.workspace_id = w.id AND o.user_id <> %d) AS others FROM %i w INNER JOIN %i m ON m.workspace_id = w.id WHERE m.user_id = %d AND m.app_role = %s ORDER BY w.workspace_name', $m, $user_id, $wpdb->prefix . 'famnb_workspaces', $m, $user_id, 'owner' ) ) ?: array();
	$out = array( 'deleted' => array(), 'handed_over' => array() );
	foreach ( $rows as $r ) {
		$out[ (int) $r->others ? 'handed_over' : 'deleted' ][] = $r->workspace_name;
	}
	return $out;
}

function famnb_api_my_privacy() {
	$uid     = get_current_user_id();
	$refusal = famnb_self_delete_refusal( $uid );
	return rest_ensure_response(
		array(
			'can_delete' => '' === $refusal,
			'refusal'    => $refusal,
			'workspaces' => famnb_my_workspaces_summary( $uid ),
			'link_hours' => FAMNB_DELETE_LINK_HOURS,
			'zip'        => class_exists( 'ZipArchive' ),
		)
	);
}

/* ---------- Download my data ---------- */

/** Everything this plugin keeps about the person, as one array. */
function famnb_my_data( $user ) {
	global $wpdb;
	$data = array(
		'about'        => sprintf( 'Family Notebook data of %s, made %s UTC.', $user->user_email, gmdate( 'Y-m-d H:i' ) ),
		'profile'      => array(
			'name'       => $user->display_name,
			'email'      => $user->user_email,
			'username'   => $user->user_login,
			'registered' => $user->user_registered,
		),
		'email_alerts' => function_exists( 'famnb_get_email_prefs' ) ? famnb_get_email_prefs( $user->ID ) : array(),
		'memberships'  => array(),
		'workspaces'   => array(),
		'comments'     => array(),
	);
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables.
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT w.id, w.workspace_name, m.app_role FROM %i m INNER JOIN %i w ON w.id = m.workspace_id WHERE m.user_id = %d ORDER BY w.workspace_name', $wpdb->prefix . 'famnb_workspace_members', $wpdb->prefix . 'famnb_workspaces', $user->ID ) ) ?: array();
	foreach ( $rows as $r ) {
		$data['memberships'][] = array( 'workspace' => $r->workspace_name, 'role' => $r->app_role );
		if ( 'owner' !== $r->app_role ) {
			continue;
		}
		// The notes of the workspaces they own (not the trash).
		$posts = get_posts( array( 'post_type' => 'famnb_note_page', 'post_status' => 'publish', 'meta_key' => '_famnb_workspace_id', 'meta_value' => (int) $r->id, 'posts_per_page' => -1, 'orderby' => 'ID', 'order' => 'ASC' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
		$notes = array();
		foreach ( $posts as $p ) {
			$content = json_decode( $p->post_content, true );
			$notes[] = array( 'id' => $p->ID, 'folder' => (int) $p->post_parent, 'title' => $p->post_title, 'modified' => $p->post_modified_gmt, 'content' => is_array( $content ) ? $content : $p->post_content );
		}
		$data['workspaces'][] = array( 'name' => $r->workspace_name, 'notes' => $notes );
	}
	$comments = get_comments( array( 'user_id' => $user->ID, 'type' => FAMNB_COMMENT_TYPE, 'famnb_comments' => true, 'status' => 'all' ) );
	foreach ( $comments as $c ) {
		$data['comments'][] = array( 'note' => get_the_title( (int) $c->comment_post_ID ), 'date' => $c->comment_date_gmt, 'text' => $c->comment_content );
	}
	return $data;
}

/** Photos and files the person uploaded to workspaces they own: [ zip name => path ]. */
function famnb_my_files( $user ) {
	$own   = famnb_my_owned_workspace_ids( $user->ID );
	$files = array();
	$up    = wp_upload_dir( null, false );
	$total = 0;
	$posts = get_posts( array( 'post_type' => 'famnb_media', 'post_status' => 'any', 'author' => $user->ID, 'posts_per_page' => -1 ) );
	foreach ( $posts as $p ) {
		$rel = (string) get_post_meta( $p->ID, '_famnb_file', true );
		if ( ! in_array( (int) get_post_meta( $p->ID, '_famnb_workspace_id', true ), $own, true ) || '' === $rel || false !== strpos( $rel, '..' ) ) {
			continue;
		}
		$path = trailingslashit( $up['basedir'] ) . $rel;
		if ( ! is_file( $path ) ) {
			continue;
		}
		$total += filesize( $path );
		if ( $total > (int) apply_filters( 'famnb_my_export_max_bytes', 500 * MB_IN_BYTES ) ) {
			break;
		}
		$name = sanitize_file_name( $p->post_title ? $p->post_title : basename( $path ) );
		$files[ 'files/' . $p->ID . '-' . $name ] = $path;
	}
	return $files;
}

function famnb_api_my_export() {
	$user = wp_get_current_user();
	if ( ! famnb_rate_limit( 'my-export-' . $user->ID, 5, HOUR_IN_SECONDS ) ) {
		return new WP_Error( 'too_many', __( 'You have downloaded your data a few times already. Please try again in an hour.', 'family-notebook' ), array( 'status' => 429 ) );
	}
	$json = wp_json_encode( famnb_my_data( $user ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	$day  = gmdate( 'Y-m-d' );
	if ( ! class_exists( 'ZipArchive' ) ) {
		$response = new WP_REST_Response( $json );
		$response->header( 'Content-Type', 'application/json; charset=utf-8' );
		$response->header( 'Content-Disposition', 'attachment; filename="my-notebook-data-' . $day . '.json"' );
		return $response;
	}
	require_once ABSPATH . 'wp-admin/includes/file.php';
	$tmp = wp_tempnam( 'famnb-export' );
	$zip = new ZipArchive();
	if ( true !== $zip->open( $tmp, ZipArchive::OVERWRITE ) ) {
		return new WP_Error( 'export_failed', __( 'Could not make the download. Please try again.', 'family-notebook' ), array( 'status' => 500 ) );
	}
	$zip->addFromString( 'data.json', $json );
	foreach ( famnb_my_files( $user ) as $name => $path ) {
		$zip->addFile( $path, $name );
	}
	$zip->close();
	$bytes = (string) file_get_contents( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local temporary file.
	wp_delete_file( $tmp );
	$response = new WP_REST_Response( $bytes );
	$response->header( 'Content-Type', 'application/zip' );
	$response->header( 'Content-Disposition', 'attachment; filename="my-notebook-data-' . $day . '.zip"' );
	return $response;
}

/** Sends the export as the file itself, not as JSON-encoded text. */
add_filter( 'rest_pre_serve_request', 'famnb_serve_my_export', 10, 4 );
function famnb_serve_my_export( $served, $result, $request, $server ) {
	if ( $served || '/family-notebook/v1/me/export' !== $request->get_route() || 200 !== $result->get_status() || ! is_string( $result->get_data() ) ) {
		return $served;
	}
	foreach ( $result->get_headers() as $name => $value ) {
		$server->send_header( $name, $value );
	}
	$server->send_header( 'Cache-Control', 'no-store' );
	$server->send_header( 'X-Content-Type-Options', 'nosniff' );
	echo $result->get_data(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a file download (zip or JSON), not HTML.
	return true;
}

/* ---------- Delete my account ---------- */

function famnb_api_my_delete_request() {
	$user    = wp_get_current_user();
	$refusal = famnb_self_delete_refusal( $user->ID );
	if ( '' !== $refusal ) {
		return famnb_forbidden( $refusal );
	}
	if ( ! famnb_rate_limit( 'my-delete-' . $user->ID, 3, HOUR_IN_SECONDS ) ) {
		return new WP_Error( 'too_many', __( 'We already sent you a few links. Please check your email, or try again in an hour.', 'family-notebook' ), array( 'status' => 429 ) );
	}
	$token = bin2hex( random_bytes( 32 ) );
	update_user_meta( $user->ID, 'famnb_delete_token', array( 'hash' => hash( 'sha256', $token ), 'expires' => time() + FAMNB_DELETE_LINK_HOURS * HOUR_IN_SECONDS ) );
	$link = add_query_arg( 'famnb_delete', $token, famnb_app_url() );
	$app  = famnb_app_name();
	$html = "<html><body style='font-family:-apple-system,Segoe UI,Roboto,sans-serif;color:#0f172a;line-height:1.5;max-width:560px'>"
		. '<h2>' . esc_html__( 'Delete your account', 'family-notebook' ) . '</h2>'
		/* translators: %s: person's name */
		. '<p>' . sprintf( esc_html__( 'Hi %s,', 'family-notebook' ), esc_html( $user->display_name ) ) . '</p>'
		/* translators: %s: app name */
		. '<p>' . sprintf( esc_html__( 'You asked to delete your %s account. Open this link to see what will be deleted and confirm. Nothing happens until you press the button there.', 'family-notebook' ), esc_html( $app ) ) . '</p>'
		. "<p style='margin:24px 0'><a href='" . esc_url( $link ) . "' style='background:#b91c1c;color:#fff;padding:10px 20px;text-decoration:none;border-radius:6px;display:inline-block'>" . esc_html__( 'Review and delete my account', 'family-notebook' ) . '</a></p>'
		/* translators: %d: number of hours */
		. "<p style='color:#64748b;font-size:13px'>" . sprintf( esc_html__( 'This link works once and expires in %d hours. If you didn\'t ask for this, ignore this email: your account stays as it is.', 'family-notebook' ), FAMNB_DELETE_LINK_HOURS ) . '</p>'
		. '</body></html>';
	add_filter( 'wp_mail_content_type', 'famnb_set_html_mail_content_type' );
	/* translators: %s: app name */
	$sent = wp_mail( $user->user_email, sprintf( __( 'Confirm deleting your %s account', 'family-notebook' ), $app ), $html );
	remove_filter( 'wp_mail_content_type', 'famnb_set_html_mail_content_type' );
	if ( ! $sent ) {
		delete_user_meta( $user->ID, 'famnb_delete_token' );
		return new WP_Error( 'mail_failed', __( 'The email could not be sent. Please try again later, or ask the person who looks after the website.', 'family-notebook' ), array( 'status' => 500 ) );
	}
	return rest_ensure_response( array( 'sent' => true, 'email' => $user->user_email ) );
}

function famnb_delete_token_from_request() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The token itself is the credential; it is checked against its stored hash.
	return isset( $_GET['famnb_delete'] ) ? famnb_clean_invite_token( sanitize_text_field( wp_unslash( $_GET['famnb_delete'] ) ) ) : '';
}

/** The account a delete link belongs to, or null (unknown, used or expired). */
function famnb_user_for_delete_token( $token ) {
	if ( '' === $token ) {
		return null;
	}
	$users = get_users(
		array(
			'meta_key'     => 'famnb_delete_token', // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_compare' => 'EXISTS',
			'number'       => 50,
		)
	);
	$hash = hash( 'sha256', $token );
	foreach ( $users as $u ) {
		$t = get_user_meta( $u->ID, 'famnb_delete_token', true );
		if ( is_array( $t ) && isset( $t['hash'], $t['expires'] ) && hash_equals( (string) $t['hash'], $hash ) ) {
			return (int) $t['expires'] >= time() ? $u : null;
		}
	}
	return null;
}

add_action( 'template_redirect', 'famnb_delete_page_headers' );
function famnb_delete_page_headers() {
	if ( '' === famnb_delete_token_from_request() ) {
		return;
	}
	nocache_headers();
	header( 'Referrer-Policy: no-referrer' );
}

/** Card on the app page for a delete link, or after a deletion ('' otherwise). */
function famnb_render_delete_card() {
	$token = famnb_delete_token_from_request();
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks which message to show.
	$done = isset( $_GET['famnb_deleted'] ) && ! is_user_logged_in();
	if ( '' === $token && ! $done ) {
		return '';
	}
	$box    = 'max-width: 460px; margin: 40px auto; padding: 30px; background: #fff; border: 1px solid #e2e8f0; border-radius: 8px; box-shadow: 0 4px 6px -1px rgb(0 0 0 / 0.1); font-family: sans-serif; color: #334155;';
	$button = 'width: 100%; background-color: #b91c1c; color: white; border: none; padding: 12px; border-radius: 4px; font-weight: bold; cursor: pointer; font-size: 16px;';
	ob_start();
	echo '<div class="fn-delete-card" style="' . esc_attr( $box ) . '">';
	if ( $done ) {
		echo '<h2 style="margin-top: 0;">' . esc_html__( 'Your account was deleted', 'family-notebook' ) . '</h2>';
		echo '<p>' . esc_html__( 'Your account and your notebook data are gone. Thank you for using the notebook.', 'family-notebook' ) . '</p></div>';
		return ob_get_clean();
	}
	echo '<h2 style="margin-top: 0;">' . esc_html__( 'Delete your account', 'family-notebook' ) . '</h2>';
	$user = famnb_user_for_delete_token( $token );
	if ( ! $user || '' !== famnb_self_delete_refusal( $user->ID ) ) {
		echo '<p>' . esc_html__( 'This link has expired or was already used. Ask for a new one from Your Data in the notebook.', 'family-notebook' ) . '</p>';
		echo '<p><a href="' . esc_url( remove_query_arg( 'famnb_delete' ) ) . '">' . esc_html__( 'Go to the notebook', 'family-notebook' ) . '</a></p></div>';
		return ob_get_clean();
	}
	$sum = famnb_my_workspaces_summary( $user->ID );
	/* translators: %s: email address */
	echo '<p>' . sprintf( esc_html__( 'This deletes the account %s for good. It can\'t be undone.', 'family-notebook' ), '<strong>' . esc_html( $user->user_email ) . '</strong>' ) . '</p><ul>';
	if ( $sum['deleted'] ) {
		/* translators: %s: list of workspace names */
		echo '<li>' . sprintf( esc_html__( 'Your workspaces deleted with their notes and files: %s', 'family-notebook' ), esc_html( implode( ', ', $sum['deleted'] ) ) ) . '</li>';
	}
	if ( $sum['handed_over'] ) {
		/* translators: %s: list of workspace names */
		echo '<li>' . sprintf( esc_html__( 'Your workspaces that others use go to the next member: %s', 'family-notebook' ), esc_html( implode( ', ', $sum['handed_over'] ) ) ) . '</li>';
	}
	echo '<li>' . esc_html__( 'You leave every workspace you were invited to. Notes you added there stay, and your comments stay without your name.', 'family-notebook' ) . '</li>';
	echo '<li>' . esc_html__( 'Your email alert settings are deleted.', 'family-notebook' ) . '</li></ul>';
	echo '<p>' . esc_html__( 'Want a copy first? Use Your Data in the notebook menu.', 'family-notebook' ) . '</p>';
	echo '<form action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" method="post">';
	echo '<input type="hidden" name="action" value="famnb_delete_account">';
	echo '<input type="hidden" name="famnb_delete" value="' . esc_attr( $token ) . '">';
	wp_nonce_field( 'famnb_delete_account', 'famnb_delete_nonce' );
	echo '<p><input type="submit" value="' . esc_attr__( 'Delete my account', 'family-notebook' ) . '" style="' . esc_attr( $button ) . '"></p>';
	echo '</form>';
	echo '<p style="text-align: center;"><a href="' . esc_url( remove_query_arg( 'famnb_delete' ) ) . '">' . esc_html__( 'Keep my account', 'family-notebook' ) . '</a></p></div>';
	return ob_get_clean();
}

add_action( 'admin_post_nopriv_famnb_delete_account', 'famnb_handle_delete_account' );
add_action( 'admin_post_famnb_delete_account', 'famnb_handle_delete_account' );
function famnb_handle_delete_account() {
	$token = isset( $_POST['famnb_delete'] ) ? famnb_clean_invite_token( sanitize_text_field( wp_unslash( $_POST['famnb_delete'] ) ) ) : '';
	$back  = add_query_arg( 'famnb_delete', $token, famnb_app_url() );
	if ( ! isset( $_POST['famnb_delete_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['famnb_delete_nonce'] ) ), 'famnb_delete_account' ) || ! famnb_rate_limit( 'delete-account-' . famnb_client_ip(), 10, HOUR_IN_SECONDS ) ) {
		wp_safe_redirect( $back );
		exit;
	}
	$user = famnb_user_for_delete_token( $token );
	if ( ! $user || '' !== famnb_self_delete_refusal( $user->ID ) ) {
		wp_safe_redirect( $back );
		exit;
	}
	delete_user_meta( $user->ID, 'famnb_delete_token' );
	famnb_delete_own_account( $user );
	wp_safe_redirect( add_query_arg( 'famnb_deleted', '1', famnb_app_url() ) );
	exit;
}

/** Deletes the person's account; famnb_on_delete_user hands over or deletes their workspaces. */
function famnb_delete_own_account( $user ) {
	if ( get_current_user_id() === $user->ID ) {
		wp_logout();
	}
	require_once ABSPATH . 'wp-admin/includes/user.php';
	/** Fires just before a person deletes their own account from the notebook. */
	do_action( 'famnb_before_self_delete', $user->ID );
	if ( is_multisite() ) {
		// One notebook per site: on Multisite the account leaves this site, with its notebook data.
		famnb_on_delete_user( $user->ID );
		famnb_anonymize_comments_of_deleted_user( $user->ID );
		delete_user_meta( $user->ID, FAMNB_PREFS_META );
		return remove_user_from_blog( $user->ID, get_current_blog_id() );
	}
	return wp_delete_user( $user->ID );
}

/** When any account is deleted, its notebook comments stay without its name. */
add_action( 'delete_user', 'famnb_anonymize_comments_of_deleted_user', 20 );
add_action( 'wpmu_delete_user', 'famnb_anonymize_comments_of_deleted_user', 20 );
function famnb_anonymize_comments_of_deleted_user( $user_id ) {
	$comments = get_comments( array( 'user_id' => (int) $user_id, 'type' => FAMNB_COMMENT_TYPE, 'famnb_comments' => true, 'status' => 'all', 'fields' => 'ids' ) );
	foreach ( $comments as $cid ) {
		wp_update_comment(
			array(
				'comment_ID'           => $cid,
				'user_id'              => 0,
				'comment_author'       => __( 'Former member', 'family-notebook' ),
				'comment_author_email' => '',
				'comment_author_IP'    => '',
			)
		);
	}
}

/* ---------- Privacy policy text ---------- */

add_action( 'admin_init', 'famnb_privacy_policy_content' );
function famnb_privacy_policy_content() {
	if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
		return;
	}
	$p    = function ( $text ) {
		return '<p>' . esc_html( $text ) . '</p>';
	};
	$html = '<h2>' . esc_html__( 'Family notebook', 'family-notebook' ) . '</h2>'
		. $p( __( 'When you use our family notebook, we store your name, email address and password (as a hash) in your account on this website, and the workspaces you belong to with your role in each.', 'family-notebook' ) )
		. $p( __( 'We store what you write and upload in the notebook: notes, checklists, comments, photos and files. Photos and files are kept in a private folder and shown only to the members of their workspace. Earlier versions of notes are kept for a while so changes can be undone, and deleted items stay in a trash for 30 days.', 'family-notebook' ) )
		. $p( __( 'Invitation, comment and reminder emails are sent through this website\'s email service, and you choose which ones you get under Email Alerts. The notebook sends nothing to other companies and uses no analytics or tracking.', 'family-notebook' ) )
		. $p( __( 'If you add the notebook\'s dates to your calendar, your calendar app fetches them from a private address that only you have. You can make a new address or turn it off under Upcoming.', 'family-notebook' ) )
		. $p( __( 'If notifications are on for this site and you turn them on for a device, each alert you chose is also sent, encrypted, through your browser\'s push service (Apple, Google, Mozilla or Microsoft, depending on the browser), which delivers it but cannot read it. You can turn this off under Email Alerts or in your device settings.', 'family-notebook' ) )
		. $p( __( 'You can download your data or delete your account at any time under Your Data in the notebook.', 'family-notebook' ) );
	wp_add_privacy_policy_content( 'Family Notebook', wp_kses_post( $html ) );
}
