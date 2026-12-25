<?php
/**
 * Save a workspace as a template, and start a new workspace from one.
 *
 * Owners and organizers save a snapshot of a workspace: its colour, workspace card (logo, about
 * and pinned notes), folders and notes, and the workspace's own note, page and text templates. The snapshot
 * starts fresh: boxes, chores and ingredients unticked, due dates and people taken off to-dos and
 * cards. Never saved: members, comments, note history, invitations, photos and files (they belong
 * to the workspace they were added to, so the blocks are kept empty).
 *
 * A template is a famnb_template post (kind "workspace", no workspace) and is independent of the
 * workspace it came from: later edits, or deleting that workspace, don't change it. The person who
 * saved it sees it when creating a workspace; with "everyone on this site" ticked, so does
 * everyone. Its author and site administrators can delete it.
 *
 * Routes: POST /workspaces/<id>/save-template { name, description, shared },
 * GET /workspace-templates, DELETE /workspace-templates/<id>, and template_id on
 * POST /workspaces/create.
 *
 * @package FamilyNotebook
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const FAMNB_WS_TEMPLATE_KIND = 'workspace';

add_action( 'rest_api_init', 'famnb_register_workspace_template_routes' );
function famnb_register_workspace_template_routes() {
	$ns = 'family-notebook/v1';
	register_rest_route(
		$ns,
		'/workspaces/(?P<id>\d+)/save-template',
		array(
			'methods'             => 'POST',
			'callback'            => 'famnb_api_save_workspace_template',
			'permission_callback' => 'is_user_logged_in',
		)
	);
	register_rest_route(
		$ns,
		'/workspace-templates',
		array(
			'methods'             => 'GET',
			'callback'            => 'famnb_api_list_workspace_templates',
			'permission_callback' => 'is_user_logged_in',
		)
	);
	register_rest_route(
		$ns,
		'/workspace-templates/(?P<id>\d+)',
		array(
			'methods'             => 'DELETE',
			'callback'            => 'famnb_api_delete_workspace_template',
			'permission_callback' => 'is_user_logged_in',
		)
	);
}

/** Whether a template post is a workspace template. */
function famnb_is_workspace_template( $post ) {
	$post = get_post( $post );
	return $post && 'famnb_template' === $post->post_type && 'publish' === $post->post_status && FAMNB_WS_TEMPLATE_KIND === get_post_meta( $post->ID, '_famnb_template_kind', true );
}

/** Whether the current person may use (see) a workspace template. */
function famnb_can_use_workspace_template( $post ) {
	$post = get_post( $post );
	if ( ! famnb_is_workspace_template( $post ) ) {
		return false;
	}
	return (int) $post->post_author === get_current_user_id() || '1' === get_post_meta( $post->ID, '_famnb_ws_template_shared', true ) || current_user_can( 'manage_options' );
}

/** Note content as a template keeps it: no photos or files, nobody's name, unticked, no due dates. */
function famnb_ws_template_clean_content( $content ) {
	$content = famnb_backup_remap_media( is_array( $content ) ? $content : array(), array() );
	// Workspace 0 has no members, so people are taken off to-dos and cards.
	return famnb_sanitize_note_content( famnb_copy_reset_content( $content, 0, true ) );
}

function famnb_api_save_workspace_template( $request ) {
	global $wpdb;
	$ws = absint( $request['id'] );
	if ( ! in_array( famnb_get_workspace_role( $ws ), array( 'owner', 'organizer' ), true ) ) {
		return famnb_forbidden( __( 'Only owners and organizers can save a workspace as a template.', 'family-notebook' ) );
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.
	$source = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $wpdb->prefix . 'famnb_workspaces', $ws ) );
	if ( ! $source ) {
		return new WP_Error( 'not_found', __( 'Workspace not found.', 'family-notebook' ), array( 'status' => 404 ) );
	}
	$p    = (array) $request->get_json_params();
	$name = mb_substr( sanitize_text_field( (string) ( $p['name'] ?? '' ) ), 0, 120 );
	if ( '' === $name ) {
		return new WP_Error( 'famnb_missing_name', __( 'Give the template a name.', 'family-notebook' ), array( 'status' => 400 ) );
	}
	$description = mb_substr( sanitize_textarea_field( (string) ( $p['description'] ?? '' ) ), 0, 300 );
	$shared      = rest_sanitize_boolean( $p['shared'] ?? false );

	$notes   = array();
	$folders = 0;
	foreach ( famnb_copy_source_notes( $ws ) as $post ) {
		if ( $post->post_parent && ! isset( $notes[ $post->post_parent ] ) ) {
			continue; // Its folder is in the trash.
		}
		$notes[ $post->ID ] = array(
			'id'      => (int) $post->ID,
			'parent'  => (int) $post->post_parent,
			'title'   => $post->post_title,
			'order'   => (int) $post->menu_order,
			'content' => famnb_ws_template_clean_content( json_decode( $post->post_content, true ) ),
		);
		$folders += $post->post_parent ? 0 : 1;
	}
	$templates = array();
	foreach ( get_posts(
		array(
			'post_type'      => 'famnb_template',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'orderby'        => array( 'date' => 'ASC', 'ID' => 'ASC' ),
			'meta_query'     => array( array( 'key' => '_famnb_workspace_id', 'value' => $ws ) ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- one workspace's templates.
		)
	) as $tpl ) {
		$templates[] = array(
			'title'   => $tpl->post_title,
			'kind'    => famnb_template_kind( $tpl->ID ),
			'info'    => famnb_template_info( $tpl->ID ),
			'content' => 'snippet' === famnb_template_kind( $tpl->ID ) ? json_decode( $tpl->post_content, true ) : famnb_ws_template_clean_content( json_decode( $tpl->post_content, true ) ),
		);
	}
	$card = famnb_workspace_card( $ws );

	$snapshot = array(
		'version'   => 1,
		'color'     => (string) $source->theme_color,
		'card'      => $card,
		'notes'     => array_values( $notes ),
		'templates' => $templates,
	);
	$id       = wp_insert_post(
		array(
			'post_type'    => 'famnb_template',
			'post_status'  => 'publish',
			'post_title'   => wp_slash( $name ),
			'post_author'  => get_current_user_id(),
			// Each note was cleaned above (famnb_sanitize_note_content); the whole is plain JSON.
			'post_content' => wp_slash( wp_json_encode( $snapshot, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) ),
		)
	);
	if ( ! $id || is_wp_error( $id ) ) {
		return new WP_Error( 'save_failed', __( 'Could not save the template. Please try again.', 'family-notebook' ), array( 'status' => 500 ) );
	}
	update_post_meta( $id, '_famnb_workspace_id', 0 );
	update_post_meta( $id, '_famnb_template_kind', FAMNB_WS_TEMPLATE_KIND );
	update_post_meta( $id, '_famnb_ws_template_shared', $shared ? '1' : '0' );
	update_post_meta( $id, '_famnb_template_info', array( 'description' => $description ) );
	update_post_meta(
		$id,
		'_famnb_ws_template_counts',
		array(
			'folders' => $folders,
			'notes'   => count( $notes ) - $folders,
		)
	);
	return rest_ensure_response( famnb_workspace_template_summary( get_post( $id ) ) );
}

/** What the app shows about a workspace template. */
function famnb_workspace_template_summary( $post ) {
	$counts = get_post_meta( $post->ID, '_famnb_ws_template_counts', true );
	$info   = get_post_meta( $post->ID, '_famnb_template_info', true );
	$data   = json_decode( $post->post_content, true );
	$author = get_userdata( (int) $post->post_author );
	return array(
		'id'          => (int) $post->ID,
		'name'        => $post->post_title,
		'description' => is_array( $info ) ? (string) ( $info['description'] ?? '' ) : '',
		'color'       => is_array( $data ) ? (string) ( $data['color'] ?? '' ) : '',
		'folders'     => is_array( $counts ) ? (int) ( $counts['folders'] ?? 0 ) : 0,
		'notes'       => is_array( $counts ) ? (int) ( $counts['notes'] ?? 0 ) : 0,
		'shared'      => '1' === get_post_meta( $post->ID, '_famnb_ws_template_shared', true ),
		'mine'        => (int) $post->post_author === get_current_user_id(),
		'by'          => $author ? $author->display_name : '',
		'can_delete'  => (int) $post->post_author === get_current_user_id() || current_user_can( 'manage_options' ),
	);
}

/** GET /workspace-templates: the person's own templates and those shared with everyone. */
function famnb_api_list_workspace_templates() {
	$posts = get_posts(
		array(
			'post_type'      => 'famnb_template',
			'post_status'    => 'publish',
			'posts_per_page' => 200,
			'orderby'        => 'title',
			'order'          => 'ASC',
			'meta_query'     => array( array( 'key' => '_famnb_template_kind', 'value' => FAMNB_WS_TEMPLATE_KIND ) ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- a short list of templates.
		)
	);
	$out   = array();
	foreach ( $posts as $post ) {
		// Administrators see everyone's, so they can tidy up; others their own and the shared ones.
		if ( (int) $post->post_author === get_current_user_id() || '1' === get_post_meta( $post->ID, '_famnb_ws_template_shared', true ) || current_user_can( 'manage_options' ) ) {
			$out[] = famnb_workspace_template_summary( $post );
		}
	}
	return rest_ensure_response( $out );
}

function famnb_api_delete_workspace_template( $request ) {
	$post = get_post( absint( $request['id'] ) );
	if ( ! famnb_is_workspace_template( $post ) ) {
		return new WP_Error( 'not_found', __( 'Template not found.', 'family-notebook' ), array( 'status' => 404 ) );
	}
	if ( (int) $post->post_author !== get_current_user_id() && ! current_user_can( 'manage_options' ) ) {
		return famnb_forbidden( __( 'Only the person who saved this template can delete it.', 'family-notebook' ) );
	}
	wp_delete_post( $post->ID, true );
	return rest_ensure_response( array( 'deleted' => true ) );
}

/**
 * Fills a new, empty workspace from a template: folders, notes (links between them point at the
 * new notes), the workspace's own templates and the card. Returns the number of notes made.
 */
function famnb_apply_workspace_template( $template_id, $ws ) {
	$data = json_decode( (string) get_post_field( 'post_content', $template_id ), true );
	if ( ! is_array( $data ) ) {
		return 0;
	}
	$map   = array();
	$notes = is_array( $data['notes'] ?? null ) ? $data['notes'] : array();
	$left  = count( $notes );
	foreach ( $notes as $n ) {
		if ( ! is_array( $n ) ) {
			continue;
		}
		$parent = (int) ( $n['parent'] ?? 0 );
		if ( $parent && empty( $map[ $parent ] ) ) {
			continue;
		}
		$new = wp_insert_post(
			array(
				'post_type'    => 'famnb_note_page',
				'post_status'  => 'publish',
				'post_title'   => wp_slash( sanitize_text_field( (string) ( $n['title'] ?? '' ) ) ),
				'post_content' => famnb_encode_note_content( famnb_ws_template_clean_content( $n['content'] ?? array() ) ),
				'post_parent'  => $parent ? $map[ $parent ] : 0,
				'menu_order'   => (int) ( $n['order'] ?? 0 ),
				// One second apart, so the notes keep the template's order.
				'post_date'    => wp_date( 'Y-m-d H:i:s', time() - $left-- ),
			)
		);
		if ( $new && ! is_wp_error( $new ) ) {
			update_post_meta( $new, '_famnb_workspace_id', $ws );
			$map[ (int) ( $n['id'] ?? 0 ) ] = (int) $new;
		}
	}
	// Links between the notes. Old links carry the workspace the template was saved from.
	foreach ( $map as $new ) {
		$content = json_decode( get_post( $new )->post_content, true );
		$linked  = famnb_copy_relink( $content, $map, '\d+', $ws );
		if ( $linked !== $content ) {
			wp_update_post(
				array(
					'ID'           => $new,
					'post_content' => famnb_encode_note_content( $linked ),
				)
			);
		}
	}
	foreach ( (array) ( $data['templates'] ?? array() ) as $tpl ) {
		if ( ! is_array( $tpl ) || '' === trim( (string) ( $tpl['title'] ?? '' ) ) ) {
			continue;
		}
		$kind    = in_array( $tpl['kind'] ?? '', famnb_template_kinds(), true ) ? $tpl['kind'] : 'note';
		$content = 'snippet' === $kind ? famnb_encode_snippet( (string) ( $tpl['content']['html'] ?? '' ) ) : famnb_encode_note_content( famnb_ws_template_clean_content( $tpl['content'] ?? array() ) );
		$new     = wp_insert_post(
			array(
				'post_type'    => 'famnb_template',
				'post_status'  => 'publish',
				'post_title'   => wp_slash( sanitize_text_field( (string) $tpl['title'] ) ),
				'post_content' => $content,
			)
		);
		if ( $new && ! is_wp_error( $new ) ) {
			update_post_meta( $new, '_famnb_workspace_id', $ws );
			if ( 'note' !== $kind ) {
				update_post_meta( $new, '_famnb_template_kind', $kind );
			}
			if ( ! empty( $tpl['info'] ) && is_array( $tpl['info'] ) ) {
				update_post_meta( $new, '_famnb_template_info', famnb_clean_template_info( $tpl['info'] ) );
			}
		}
	}
	if ( ! empty( $data['card'] ) && is_array( $data['card'] ) ) {
		$card           = array_intersect_key( $data['card'], array_flip( array( 'logo', 'about' ) ) );
		$card['pinned'] = array_values(
			array_filter(
				array_map(
					function ( $id ) use ( $map ) {
						return $map[ (int) $id ] ?? 0;
					},
					(array) ( $data['card']['pinned'] ?? array() )
				)
			)
		);
		famnb_save_workspace_card( $ws, $card );
	}
	return count( $map );
}
