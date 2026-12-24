<?php
/**
 * Invite links: each workspace has a join link (with a QR code in the app).
 * Owners and organizers choose the role people get when they join with it,
 * and can reset it so old links stop working. People can also type the code.
 *
 * @package FamilyNotebook
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Role given to people who join with the link: viewer (default) or user. */
function famnb_join_role( $ws_id ) {
	$roles = get_option( 'famnb_join_roles', array() );
	$role  = is_array( $roles ) && isset( $roles[ $ws_id ] ) ? $roles[ $ws_id ] : 'viewer';
	return in_array( $role, array( 'viewer', 'contributor', 'user' ), true ) ? $role : 'viewer';
}

/** The workspace's join link. */
function famnb_join_link( $code ) {
	return add_query_arg( 'famnb_join', rawurlencode( $code ), famnb_app_url() );
}

/**
 * Add a person to the workspace whose join code this is.
 *
 * @return int Workspace id, or 0 for an unknown code.
 */
function famnb_join_workspace_by_code( $user_id, $code ) {
	global $wpdb;
	$code = famnb_clean_join_code( $code );
	if ( '' === $code || ! $user_id ) {
		return 0;
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.
	$ws = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}famnb_workspaces WHERE join_code = %s", $code ) );
	// A workspace in the trash takes nobody in (includes/trash.php).
	if ( ! $ws || ( function_exists( 'famnb_is_workspace_trashed' ) && famnb_is_workspace_trashed( $ws ) ) ) {
		return 0;
	}
	$table = $wpdb->prefix . 'famnb_workspace_members';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.
	$existing = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE workspace_id = %d AND user_id = %d', $table, $ws, $user_id ) );
	if ( 0 === $existing ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- the plugin's own table.
		$wpdb->insert(
			$table,
			array(
				'workspace_id' => $ws,
				'user_id'      => $user_id,
				'app_role'     => famnb_join_role( $ws ),
			)
		);
	}
	return $ws;
}

/** A join code as people type or paste it: letters and digits, upper case. */
function famnb_clean_join_code( $code ) {
	return substr( strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) $code ) ), 0, 20 );
}

/**
 * Opening a join link never adds anyone by itself (an image or a link preview could open it):
 * the app shows a Join card with the code filled in and joins only on a tap (POST /join).
 * Someone who signs in or signs up first keeps the code in a cookie; the app reads it here.
 */
function famnb_pending_join_code() {
	if ( ! is_user_logged_in() ) {
		return '';
	}
	foreach ( array( 'famnb_pending_join_code', 'fn_pending_join_code' ) as $cookie ) {
		if ( ! empty( $_COOKIE[ $cookie ] ) ) {
			return famnb_clean_join_code( sanitize_text_field( wp_unslash( $_COOKIE[ $cookie ] ) ) );
		}
	}
	return '';
}

/** GET /workspaces/{id}/invite — the link, code and join role (owners and organizers). */
function famnb_api_get_invite( $request ) {
	global $wpdb;
	$ws = intval( $request['id'] );
	if ( ! famnb_user_can_manage_workspace( $ws ) ) {
		return famnb_forbidden();
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.
	$code = (string) $wpdb->get_var( $wpdb->prepare( "SELECT join_code FROM {$wpdb->prefix}famnb_workspaces WHERE id = %d", $ws ) );
	return rest_ensure_response(
		array(
			'code' => $code,
			'link' => famnb_join_link( $code ),
			'role' => famnb_join_role( $ws ),
		)
	);
}

/** PUT /workspaces/{id}/invite { role } */
function famnb_api_save_invite( $request ) {
	$ws = intval( $request['id'] );
	if ( ! famnb_user_can_manage_workspace( $ws ) ) {
		return famnb_forbidden();
	}
	$params = $request->get_json_params();
	$role   = in_array( $params['role'] ?? '', array( 'viewer', 'contributor', 'user' ), true ) ? $params['role'] : 'viewer';
	$roles  = get_option( 'famnb_join_roles', array() );
	$roles  = is_array( $roles ) ? $roles : array();
	$roles[ $ws ] = $role;
	update_option( 'famnb_join_roles', $roles, false );
	return famnb_api_get_invite( $request );
}

/** POST /workspaces/{id}/invite/reset — a new code; the old link stops working. */
function famnb_api_reset_invite( $request ) {
	global $wpdb;
	$ws = intval( $request['id'] );
	if ( ! famnb_user_can_manage_workspace( $ws ) ) {
		return famnb_forbidden();
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.
	$wpdb->update( $wpdb->prefix . 'famnb_workspaces', array( 'join_code' => famnb_generate_join_code() ), array( 'id' => $ws ) );
	return famnb_api_get_invite( $request );
}

/** POST /join { code } — join a workspace by typing its code. */
function famnb_api_join( $request ) {
	$uid   = get_current_user_id();
	$key   = 'famnb_join_fail_' . $uid;
	$fails = (int) get_transient( $key );
	if ( $fails >= 10 ) {
		return new WP_Error( 'too_many', __( 'Too many wrong codes. Try again in an hour.', 'family-notebook' ), array( 'status' => 429 ) );
	}
	$params = $request->get_json_params();
	$ws     = famnb_join_workspace_by_code( $uid, $params['code'] ?? '' );
	if ( ! $ws ) {
		set_transient( $key, $fails + 1, HOUR_IN_SECONDS );
		return new WP_Error( 'not_found', __( 'No workspace has that code. Check it with the person who shared it.', 'family-notebook' ), array( 'status' => 404 ) );
	}
	return rest_ensure_response(
		array(
			'workspace_id' => $ws,
			'name'         => famnb_workspace_name( $ws ),
			'role'         => famnb_get_workspace_role( $ws, $uid ),
		)
	);
}
