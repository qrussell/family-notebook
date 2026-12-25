<?php
/**
 * Trash and note history (from Professional Notebook 1.0.0-beta.6, lab/professional-notebook!51).
 *
 * Trash
 * - Deleting a note or folder moves it to WordPress's trash (wp_trash_post); a folder's notes go
 *   with it (meta _famnb_trashed_with = the folder) and come back with it. WordPress empties
 *   its trash after EMPTY_TRASH_DAYS (30 by default) with its own daily job.
 * - Deleting a workspace keeps it for the same number of days: its members rows are put aside
 *   in option famnb_trashed_workspaces (id => name, members, at, by). With no members nothing
 *   in the plugin shows it, and its join code stops working. The daily job famnb_trash_purge
 *   deletes it for good.
 * - Owners, organizers and users see a workspace's trash and restore from it; only the
 *   workspace owner deletes forever or empties it. A deleted workspace comes back from
 *   Recently deleted, for the people who were its owners.
 *
 * History
 * - Notes keep WordPress revisions: at most 20 (filter famnb_note_revisions), at most one
 *   every 10 minutes per person while they keep typing (filter famnb_revision_gap).
 * - Editors and up list them, read one, and restore it; the current text is kept as a version
 *   first, so a restore can be undone.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Days items stay in the trash (WordPress's EMPTY_TRASH_DAYS; 0 = deleted at once). */
function famnb_trash_days() {
	return max( 0, (int) apply_filters( 'famnb_trash_days', defined( 'EMPTY_TRASH_DAYS' ) ? (int) EMPTY_TRASH_DAYS : 30 ) );
}

/** Workspace id of a note in the trash, or 0. */
function famnb_trashed_note_workspace_id( $note_id ) {
	$post = get_post( $note_id );
	if ( ! $post || 'famnb_note_page' !== $post->post_type || 'trash' !== $post->post_status ) {
		return 0;
	}
	return (int) get_post_meta( $post->ID, '_famnb_workspace_id', true );
}

/** WordPress restores trashed posts as drafts since 5.6; notes go back to what they were. */
add_filter( 'wp_untrash_post_status', 'famnb_untrash_status', 10, 3 );
function famnb_untrash_status( $status, $post_id, $previous ) {
	return 'famnb_note_page' === get_post_type( $post_id ) && $previous ? $previous : $status;
}

/** Moves a note (and a folder's notes) to the trash. */
function famnb_trash_note( $id ) {
	if ( 0 === famnb_trash_days() ) {
		foreach ( get_posts( array( 'post_type' => 'famnb_note_page', 'post_parent' => $id, 'post_status' => array( 'any', 'trash' ), 'posts_per_page' => -1, 'fields' => 'ids' ) ) as $child ) {
			wp_delete_post( $child, true );
		}
		wp_delete_post( $id, true );
		return;
	}
	foreach ( get_posts( array( 'post_type' => 'famnb_note_page', 'post_parent' => $id, 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids' ) ) as $child ) {
		update_post_meta( $child, '_famnb_trashed_with', (int) $id );
		wp_trash_post( $child );
	}
	update_post_meta( $id, '_famnb_trashed_by', get_current_user_id() );
	delete_post_meta( $id, '_famnb_trashed_with' );
	wp_trash_post( $id );
}

/* ---------- Routes ---------- */

add_action( 'rest_api_init', 'famnb_register_trash_routes' );
function famnb_register_trash_routes() {
	$ns  = 'family-notebook/v1';
	$int = array( 'validate_callback' => function ( $v ) { return is_numeric( $v ); } );
	register_rest_route( $ns, '/workspaces/(?P<id>\d+)/trash', array(
		array( 'methods' => 'GET', 'callback' => 'famnb_api_list_trash', 'permission_callback' => 'is_user_logged_in', 'args' => array( 'id' => $int ) ),
		array( 'methods' => 'DELETE', 'callback' => 'famnb_api_empty_trash', 'permission_callback' => 'is_user_logged_in', 'args' => array( 'id' => $int ) ),
	) );
	register_rest_route( $ns, '/notes/(?P<id>\d+)/restore', array( 'methods' => 'POST', 'callback' => 'famnb_api_restore_note', 'permission_callback' => 'is_user_logged_in' ) );
	register_rest_route( $ns, '/notes/(?P<id>\d+)/forever', array( 'methods' => 'DELETE', 'callback' => 'famnb_api_delete_note_forever', 'permission_callback' => 'is_user_logged_in' ) );
	register_rest_route( $ns, '/trash/workspaces', array( 'methods' => 'GET', 'callback' => 'famnb_api_trashed_workspaces', 'permission_callback' => 'is_user_logged_in' ) );
	register_rest_route( $ns, '/trash/workspaces/(?P<id>\d+)', array(
		array( 'methods' => 'POST', 'callback' => 'famnb_api_restore_workspace', 'permission_callback' => 'is_user_logged_in' ),
		array( 'methods' => 'DELETE', 'callback' => 'famnb_api_delete_workspace_forever', 'permission_callback' => 'is_user_logged_in' ),
	) );
	register_rest_route( $ns, '/notes/(?P<id>\d+)/history', array( 'methods' => 'GET', 'callback' => 'famnb_api_note_history', 'permission_callback' => 'is_user_logged_in' ) );
	register_rest_route( $ns, '/notes/(?P<id>\d+)/history/(?P<rev>\d+)', array( 'methods' => 'GET', 'callback' => 'famnb_api_note_version', 'permission_callback' => 'is_user_logged_in' ) );
	register_rest_route( $ns, '/notes/(?P<id>\d+)/history/(?P<rev>\d+)/restore', array( 'methods' => 'POST', 'callback' => 'famnb_api_restore_note_version', 'permission_callback' => 'is_user_logged_in' ) );
}

function famnb_trash_item( $post ) {
	$by    = get_userdata( (int) get_post_meta( $post->ID, '_famnb_trashed_by', true ) );
	$at    = (int) get_post_meta( $post->ID, '_wp_trash_meta_time', true );
	$count = 0;
	if ( 0 === (int) $post->post_parent ) {
		$count = count( get_posts( array( 'post_type' => 'famnb_note_page', 'post_status' => 'trash', 'posts_per_page' => -1, 'fields' => 'ids', 'meta_key' => '_famnb_trashed_with', 'meta_value' => $post->ID ) ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
	}
	return array(
		'id'         => (int) $post->ID,
		'title'      => $post->post_title,
		'folder'     => 0 === (int) $post->post_parent,
		'notes'      => $count,
		'deleted_at' => $at ? gmdate( 'c', $at ) : '',
		'deleted_by' => $by ? $by->display_name : '',
		'purge_at'   => $at ? gmdate( 'c', $at + famnb_trash_days() * DAY_IN_SECONDS ) : '',
	);
}

/** GET /workspaces/{id}/trash: what was deleted in this workspace (Editors and up). */
function famnb_api_list_trash( $request ) {
	$ws = (int) $request['id'];
	if ( ! famnb_user_can_edit_workspace( $ws ) ) {
		return famnb_forbidden();
	}
	$posts = get_posts( array(
		'post_type'      => 'famnb_note_page',
		'post_status'    => 'trash',
		'posts_per_page' => 200,
		'meta_key'       => '_famnb_workspace_id', // phpcs:ignore WordPress.DB.SlowDBQuery
		'meta_value'     => $ws, // phpcs:ignore WordPress.DB.SlowDBQuery
		'orderby'        => 'modified',
	) );
	$items = array();
	foreach ( $posts as $p ) {
		if ( ! get_post_meta( $p->ID, '_famnb_trashed_with', true ) ) {
			$items[] = famnb_trash_item( $p );
		}
	}
	usort( $items, function ( $a, $b ) { return strcmp( $b['deleted_at'], $a['deleted_at'] ); } );
	return rest_ensure_response( array( 'items' => $items, 'days' => famnb_trash_days(), 'can_empty' => 'owner' === famnb_get_workspace_role( $ws ) ) );
}

/** POST /notes/{id}/restore: back where it was; a folder brings its notes, a note its folder. */
function famnb_api_restore_note( $request ) {
	$id = (int) $request['id'];
	$ws = famnb_trashed_note_workspace_id( $id );
	if ( ! $ws || ! famnb_user_can_edit_workspace( $ws ) ) {
		return new WP_Error( 'not_found', __( 'That item is not in the trash.', 'family-notebook' ), array( 'status' => 404 ) );
	}
	$post = get_post( $id );
	if ( $post->post_parent && 'trash' === get_post_status( $post->post_parent ) ) {
		wp_untrash_post( $post->post_parent );
		delete_post_meta( $post->post_parent, '_famnb_trashed_by' );
	}
	wp_untrash_post( $id );
	delete_post_meta( $id, '_famnb_trashed_by' );
	delete_post_meta( $id, '_famnb_trashed_with' );
	foreach ( get_posts( array( 'post_type' => 'famnb_note_page', 'post_status' => 'trash', 'posts_per_page' => -1, 'fields' => 'ids', 'meta_key' => '_famnb_trashed_with', 'meta_value' => $id ) ) as $child ) { // phpcs:ignore WordPress.DB.SlowDBQuery
		wp_untrash_post( $child );
		delete_post_meta( $child, '_famnb_trashed_with' );
	}
	return rest_ensure_response( array( 'restored' => true, 'id' => $id, 'parent_id' => (int) $post->post_parent ) );
}

function famnb_delete_trashed_note( $id ) {
	foreach ( get_posts( array( 'post_type' => 'famnb_note_page', 'post_status' => 'trash', 'posts_per_page' => -1, 'fields' => 'ids', 'meta_key' => '_famnb_trashed_with', 'meta_value' => $id ) ) as $child ) { // phpcs:ignore WordPress.DB.SlowDBQuery
		wp_delete_post( $child, true );
	}
	wp_delete_post( $id, true );
}

/** DELETE /notes/{id}/forever: only the workspace owner. */
function famnb_api_delete_note_forever( $request ) {
	$id = (int) $request['id'];
	$ws = famnb_trashed_note_workspace_id( $id );
	if ( ! $ws ) {
		return new WP_Error( 'not_found', __( 'That item is not in the trash.', 'family-notebook' ), array( 'status' => 404 ) );
	}
	if ( 'owner' !== famnb_get_workspace_role( $ws ) ) {
		return famnb_forbidden( __( 'Only the workspace owner can delete things for good.', 'family-notebook' ) );
	}
	famnb_delete_trashed_note( $id );
	return rest_ensure_response( array( 'deleted' => true ) );
}

/** DELETE /workspaces/{id}/trash: empty it (workspace owner). */
function famnb_api_empty_trash( $request ) {
	$ws = (int) $request['id'];
	if ( 'owner' !== famnb_get_workspace_role( $ws ) ) {
		return famnb_forbidden( __( 'Only the workspace owner can empty the trash.', 'family-notebook' ) );
	}
	$ids = get_posts( array( 'post_type' => 'famnb_note_page', 'post_status' => 'trash', 'posts_per_page' => -1, 'fields' => 'ids', 'meta_key' => '_famnb_workspace_id', 'meta_value' => $ws ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
	foreach ( $ids as $id ) {
		wp_delete_post( $id, true );
	}
	return rest_ensure_response( array( 'deleted' => count( $ids ) ) );
}

/* ---------- Workspaces in the trash ---------- */

function famnb_trashed_workspaces() {
	$list = get_option( 'famnb_trashed_workspaces', array() );
	return is_array( $list ) ? $list : array();
}

/** Whether this workspace is in the trash. */
function famnb_is_workspace_trashed( $ws ) {
	return isset( famnb_trashed_workspaces()[ (int) $ws ] );
}

/** Moves a workspace to the trash (the caller checked the user may delete it). */
function famnb_trash_workspace( $ws ) {
	global $wpdb;
	$ws = (int) $ws;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.
	$name = $wpdb->get_var( $wpdb->prepare( "SELECT workspace_name FROM {$wpdb->prefix}famnb_workspaces WHERE id = %d", $ws ) );
	if ( null === $name || famnb_is_workspace_trashed( $ws ) ) {
		return;
	}
	if ( 0 === famnb_trash_days() ) {
		famnb_delete_workspace_everything( $ws );
		return;
	}
	$members = $wpdb->get_results( $wpdb->prepare( "SELECT user_id, app_role FROM {$wpdb->prefix}famnb_workspace_members WHERE workspace_id = %d", $ws ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$list        = famnb_trashed_workspaces();
	$list[ $ws ] = array(
		'name'    => $name,
		'members' => array_map( function ( $m ) { return array( (int) $m['user_id'], $m['app_role'] ); }, (array) $members ),
		'at'      => time(),
		'by'      => get_current_user_id(),
	);
	update_option( 'famnb_trashed_workspaces', $list, false );
	$wpdb->delete( $wpdb->prefix . 'famnb_workspace_members', array( 'workspace_id' => $ws ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
}

/** Whether the current user may restore or delete this trashed workspace: one of its owners. */
function famnb_can_manage_trashed_workspace( $entry ) {
	foreach ( $entry['members'] as $m ) {
		if ( (int) $m[0] === get_current_user_id() && 'owner' === $m[1] ) {
			return true;
		}
	}
	return false;
}

/** GET /trash/workspaces: deleted workspaces the user can bring back. */
function famnb_api_trashed_workspaces() {
	$out = array();
	foreach ( famnb_trashed_workspaces() as $id => $e ) {
		if ( famnb_can_manage_trashed_workspace( $e ) ) {
			$out[] = array(
				'id'         => (int) $id,
				'name'       => $e['name'],
				'deleted_at' => gmdate( 'c', (int) $e['at'] ),
				'purge_at'   => gmdate( 'c', (int) $e['at'] + famnb_trash_days() * DAY_IN_SECONDS ),
			);
		}
	}
	return rest_ensure_response( array( 'items' => $out, 'days' => famnb_trash_days() ) );
}

/** POST /trash/workspaces/{id}: restore, with the members it had (accounts that still exist). */
function famnb_api_restore_workspace( $request ) {
	global $wpdb;
	$id   = (int) $request['id'];
	$list = famnb_trashed_workspaces();
	if ( ! isset( $list[ $id ] ) || ! famnb_can_manage_trashed_workspace( $list[ $id ] ) ) {
		return new WP_Error( 'not_found', __( 'That workspace is not in the trash.', 'family-notebook' ), array( 'status' => 404 ) );
	}
	$e = $list[ $id ];
	foreach ( $e['members'] as $m ) {
		if ( get_userdata( (int) $m[0] ) && ! famnb_get_workspace_role( $id, (int) $m[0] ) ) {
			$wpdb->insert( $wpdb->prefix . 'famnb_workspace_members', array( 'workspace_id' => $id, 'user_id' => (int) $m[0], 'app_role' => sanitize_key( $m[1] ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
	}
	unset( $list[ $id ] );
	update_option( 'famnb_trashed_workspaces', $list, false );
	return rest_ensure_response( array( 'restored' => true, 'id' => $id ) );
}

/** DELETE /trash/workspaces/{id}: delete for good. */
function famnb_api_delete_workspace_forever( $request ) {
	$id   = (int) $request['id'];
	$list = famnb_trashed_workspaces();
	if ( ! isset( $list[ $id ] ) || ! famnb_can_manage_trashed_workspace( $list[ $id ] ) ) {
		return new WP_Error( 'not_found', __( 'That workspace is not in the trash.', 'family-notebook' ), array( 'status' => 404 ) );
	}
	famnb_purge_trashed_workspace( $id );
	return rest_ensure_response( array( 'deleted' => true ) );
}

function famnb_purge_trashed_workspace( $id ) {
	$posts = get_posts( array( 'post_type' => 'famnb_note_page', 'post_status' => 'trash', 'meta_key' => '_famnb_workspace_id', 'meta_value' => $id, 'posts_per_page' => -1, 'fields' => 'ids' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
	foreach ( $posts as $p ) {
		wp_delete_post( $p, true );
	}
	famnb_delete_workspace_everything( $id );
	$list = famnb_trashed_workspaces();
	unset( $list[ $id ] );
	update_option( 'famnb_trashed_workspaces', $list, false );
}

/** Daily: workspaces in the trash longer than famnb_trash_days() go for good. */
add_action( 'famnb_trash_purge', 'famnb_run_trash_purge' );
function famnb_run_trash_purge( $now = null ) {
	$now   = $now ? (int) $now : time();
	$limit = famnb_trash_days() * DAY_IN_SECONDS;
	foreach ( famnb_trashed_workspaces() as $id => $e ) {
		if ( (int) $e['at'] + $limit <= $now ) {
			famnb_purge_trashed_workspace( (int) $id );
		}
	}
}
add_action( 'init', 'famnb_schedule_trash_purge' );
function famnb_schedule_trash_purge() {
	if ( ! wp_next_scheduled( 'famnb_trash_purge' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'famnb_trash_purge' );
	}
}

/* ---------- Note history (WordPress revisions) ---------- */

add_action( 'init', 'famnb_note_revisions_support', 20 );
function famnb_note_revisions_support() {
	add_post_type_support( 'famnb_note_page', 'revisions' );
}

add_filter( 'wp_revisions_to_keep', 'famnb_note_revisions_to_keep', 10, 2 );
function famnb_note_revisions_to_keep( $num, $post ) {
	return 'famnb_note_page' === $post->post_type ? (int) apply_filters( 'famnb_note_revisions', 20 ) : $num;
}

/**
 * While someone keeps editing, a version at most every 10 minutes (autosave saves every few
 * seconds). A save by someone else, or after the gap, always makes one.
 */
add_filter( 'wp_save_post_revision_post_has_changed', 'famnb_revision_gap', 10, 3 );
function famnb_revision_gap( $changed, $latest, $post ) {
	if ( ! $changed || 'famnb_note_page' !== $post->post_type || ! $latest || ! empty( $GLOBALS['famnb_force_revision'] ) ) {
		return $changed;
	}
	$gap = (int) apply_filters( 'famnb_revision_gap', 10 * MINUTE_IN_SECONDS );
	$age = time() - (int) strtotime( $latest->post_modified_gmt . ' UTC' );
	return ! ( (int) $latest->post_author === get_current_user_id() && $age < $gap );
}

function famnb_history_guard( $id ) {
	$ws = famnb_get_note_workspace_id( $id );
	if ( ! $ws || ! famnb_user_can_edit_workspace( $ws ) ) {
		return famnb_forbidden();
	}
	return null;
}

function famnb_note_revision( $id, $rev ) {
	$r = wp_get_post_revision( $rev );
	return ( $r && (int) $r->post_parent === (int) $id && false === strpos( $r->post_name, 'autosave' ) ) ? $r : null;
}

/** GET /notes/{id}/history: newest first. */
function famnb_api_note_history( $request ) {
	$id = (int) $request['id'];
	if ( $e = famnb_history_guard( $id ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition
		return $e;
	}
	$out = array();
	foreach ( wp_get_post_revisions( $id, array( 'order' => 'DESC', 'orderby' => 'ID' ) ) as $r ) {
		if ( false !== strpos( $r->post_name, 'autosave' ) ) {
			continue;
		}
		$by    = get_userdata( (int) $r->post_author );
		$out[] = array(
			'id'    => (int) $r->ID,
			'date'  => mysql_to_rfc3339( $r->post_modified_gmt ),
			'by'    => $by ? $by->display_name : '',
			'title' => $r->post_title,
		);
	}
	return rest_ensure_response( $out );
}

/** GET /notes/{id}/history/{rev}: one version, with its text for a preview. */
function famnb_api_note_version( $request ) {
	$id = (int) $request['id'];
	if ( $e = famnb_history_guard( $id ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition
		return $e;
	}
	$r = famnb_note_revision( $id, (int) $request['rev'] );
	if ( ! $r ) {
		return new WP_Error( 'not_found', __( 'That version was not found.', 'family-notebook' ), array( 'status' => 404 ) );
	}
	$content = json_decode( $r->post_content, true );
	$pages   = array();
	foreach ( famnb_note_pages_text( is_array( $content ) ? $content : array() ) as $page ) {
		$pages[] = $page;
	}
	$by = get_userdata( (int) $r->post_author );
	return rest_ensure_response( array(
		'id'      => (int) $r->ID,
		'title'   => $r->post_title,
		'date'    => mysql_to_rfc3339( $r->post_modified_gmt ),
		'by'      => $by ? $by->display_name : '',
		'pages'   => $pages,
		'content' => $content,
	) );
}

/** POST /notes/{id}/history/{rev}/restore: the current text is kept as a version first. */
function famnb_api_restore_note_version( $request ) {
	$id = (int) $request['id'];
	if ( $e = famnb_history_guard( $id ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition
		return $e;
	}
	$r = famnb_note_revision( $id, (int) $request['rev'] );
	if ( ! $r ) {
		return new WP_Error( 'not_found', __( 'That version was not found.', 'family-notebook' ), array( 'status' => 404 ) );
	}
	$GLOBALS['famnb_force_revision'] = true;
	wp_save_post_revision( $id );
	$content = json_decode( $r->post_content, true );
	wp_update_post( array(
		'ID'           => $id,
		'post_title'   => wp_slash( $r->post_title ),
		'post_content' => famnb_encode_note_content( is_array( $content ) ? $content : array() ),
	) );
	$GLOBALS['famnb_force_revision'] = false;
	update_post_meta( $id, '_famnb_rev', (int) get_post_meta( $id, '_famnb_rev', true ) + 1 );
	clean_post_cache( $id );
	$post = get_post( $id );
	return rest_ensure_response( array(
		'restored'      => true,
		'title'         => $post->post_title,
		'content'       => json_decode( $post->post_content, true ),
		'last_modified' => famnb_note_version( $post ),
	) );
}
