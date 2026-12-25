<?php
/**
 * Light change check: GET /workspaces/<id>/changes?since=<unix time> tells the open app which
 * notes changed (saved, moved, renamed, or a new comment) since its last check, with their
 * version tokens, without sending any note's content. The app then downloads only a note that
 * is open and really changed, and keeps the folder lists and comment counts current.
 *
 * The answer: now (the server's time, the next "since"), count (notes in the workspace, so the
 * app notices notes that were deleted or restored) and notes (what changed). Without since, only
 * now and count. A two-second overlap with the last check means nothing falls between checks;
 * the app ignores versions it already has.
 *
 * @package FamilyNotebook
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'rest_api_init', 'famnb_register_changes_route' );
function famnb_register_changes_route() {
	register_rest_route(
		'family-notebook/v1',
		'/workspaces/(?P<id>\d+)/changes',
		array(
			'methods'             => 'GET',
			'callback'            => 'famnb_api_workspace_changes',
			'permission_callback' => 'is_user_logged_in',
		)
	);
}

function famnb_api_workspace_changes( $request ) {
	global $wpdb;
	$ws = (int) $request['id'];
	if ( $ws <= 0 || ! famnb_is_user_authorized_for_workspace( $ws ) ) {
		return famnb_forbidden();
	}
	$now   = time();
	$since = (int) $request->get_param( 'since' );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one small count per check; caching would hide changes.
	$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_famnb_workspace_id' WHERE m.meta_value = %s AND p.post_type = 'famnb_note_page' AND p.post_status = 'publish'", (string) $ws ) );
	$out   = array(
		'now'   => $now,
		'count' => $count,
		'notes' => array(),
	);
	if ( $since <= 0 ) {
		return rest_ensure_response( $out );
	}
	$from = gmdate( 'Y-m-d H:i:s', max( 0, min( $since, $now ) - 2 ) );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- titles and dates only, no content; caching would hide changes.
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT p.ID, p.post_title, p.post_parent, p.post_modified, p.post_modified_gmt, p.comment_count FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_famnb_workspace_id' WHERE m.meta_value = %s AND p.post_type = 'famnb_note_page' AND p.post_status = 'publish' AND ( p.post_modified_gmt >= %s OR p.ID IN ( SELECT c.comment_post_ID FROM {$wpdb->comments} c WHERE c.comment_type = 'famnb_comment' AND c.comment_date_gmt >= %s ) ) ORDER BY p.post_modified_gmt DESC LIMIT 200", (string) $ws, $from, $from ) );
	if ( $rows ) {
		update_meta_cache( 'post', wp_list_pluck( $rows, 'ID' ) );
	}
	foreach ( (array) $rows as $row ) {
		$rev            = (int) get_post_meta( (int) $row->ID, '_famnb_rev', true );
		$out['notes'][] = array(
			'id'        => (int) $row->ID,
			'title'     => $row->post_title,
			'parent_id' => (int) $row->post_parent,
			'modified'  => (int) strtotime( $row->post_modified_gmt . ' UTC' ),
			'comments'  => (int) $row->comment_count,
			// Same token as famnb_note_version(), which the note itself reports as last_modified.
			'version'   => $rev ? $row->post_modified . '#' . $rev : $row->post_modified,
		);
	}
	return rest_ensure_response( $out );
}
