<?php
/**
 * Duplicate a workspace (from Professional Notebook 1.1.0, lab/professional-notebook!83).
 *
 * POST /workspaces/<id>/duplicate { name, members, fresh } makes a new workspace owned by the
 * person copying it, with the colour, the workspace card, folders, notes, the workspace's own
 * templates and the private photos and files the notes show. Owners and organizers can copy.
 *
 * - members: also copy the other people and their roles. Off by default.
 * - fresh (default on): boxes, chores and ingredients are unticked and due dates of to-dos and
 *   Board cards are cleared, for a packing list or a school year that starts again.
 *
 * Never copied: comments, note history, the trash, invitations and the invite link. Links
 * between the workspace's own notes, and Meal plan recipes, point at the copies.
 *
 * @package FamilyNotebook
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'rest_api_init', 'famnb_register_workspace_copy_route' );
function famnb_register_workspace_copy_route() {
	register_rest_route(
		'family-notebook/v1',
		'/workspaces/(?P<id>\d+)/duplicate',
		array(
			'methods'             => 'POST',
			'callback'            => 'famnb_api_duplicate_workspace',
			'permission_callback' => 'is_user_logged_in',
		)
	);
}

function famnb_api_duplicate_workspace( $request ) {
	global $wpdb;
	$from = absint( $request['id'] );
	if ( ! in_array( famnb_get_workspace_role( $from ), array( 'owner', 'organizer' ), true ) ) {
		return famnb_forbidden( __( 'Only owners and organizers can duplicate a workspace.', 'family-notebook' ) );
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.
	$source = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $wpdb->prefix . 'famnb_workspaces', $from ) );
	if ( ! $source ) {
		return new WP_Error( 'not_found', __( 'Workspace not found.', 'family-notebook' ), array( 'status' => 404 ) );
	}
	$p      = (array) $request->get_json_params();
	$name   = mb_substr( sanitize_text_field( (string) ( $p['name'] ?? '' ) ), 0, 120 );
	$people = rest_sanitize_boolean( $p['members'] ?? false );
	$fresh  = rest_sanitize_boolean( $p['fresh'] ?? true );
	if ( '' === $name ) {
		return new WP_Error( 'famnb_missing_name', __( 'Give the workspace a name.', 'family-notebook' ), array( 'status' => 400 ) );
	}
	$notes = famnb_copy_source_notes( $from );
	$media = famnb_copy_source_media( $notes );
	$size  = 0;
	foreach ( $media as $id ) {
		$size += (int) get_post_meta( $id, '_famnb_size', true );
	}
	$quota = famnb_media_quota( $from );
	if ( $quota > 0 && $size > $quota ) {
		/* translators: %s: size such as "500 MB" */
		return new WP_Error( 'famnb_quota', sprintf( __( 'The photos and files in this workspace are more than the %s a workspace can hold.', 'family-notebook' ), size_format( $quota ) ), array( 'status' => 413 ) );
	}

	$me = get_current_user_id();
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables.
	$wpdb->insert(
		$wpdb->prefix . 'famnb_workspaces',
		array(
			'workspace_name' => $name,
			'theme_color'    => $source->theme_color,
			'join_code'      => famnb_generate_join_code(),
			'created_by'     => $me,
		)
	);
	$to = (int) $wpdb->insert_id;
	if ( ! $to ) {
		return new WP_Error( 'copy_failed', __( 'Could not make the copy. Please try again.', 'family-notebook' ), array( 'status' => 500 ) );
	}
	$members = $wpdb->prefix . 'famnb_workspace_members';
	$wpdb->insert( $members, array( 'workspace_id' => $to, 'user_id' => $me, 'app_role' => 'owner' ) );
	if ( $people ) {
		foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT user_id, app_role FROM %i WHERE workspace_id = %d ORDER BY id', $members, $from ) ) ?: array() as $m ) {
			if ( (int) $m->user_id === $me || ! get_userdata( (int) $m->user_id ) ) {
				continue;
			}
			$wpdb->insert( $members, array( 'workspace_id' => $to, 'user_id' => (int) $m->user_id, 'app_role' => $m->app_role ) );
		}
	}
	// phpcs:enable

	$files = array();
	foreach ( $media as $id ) {
		$files[ $id ] = famnb_copy_media_file( $id, $to );
	}
	$map = famnb_copy_notes( $notes, $from, $to, array_filter( $files ), $fresh );
	famnb_copy_templates( $from, $to, $fresh );

	$card           = famnb_workspace_card( $from );
	$card['pinned'] = array_values(
		array_filter(
			array_map(
				function ( $id ) use ( $map ) {
					return $map[ $id ] ?? 0;
				},
				$card['pinned']
			)
		)
	);
	famnb_save_workspace_card( $to, $card );

	return rest_ensure_response(
		array(
			'id'    => $to,
			'name'  => $name,
			'color' => $source->theme_color,
			'role'  => 'owner',
			'notes' => count( $map ),
		)
	);
}

/** Folders first, then notes, oldest first (not the trash). */
function famnb_copy_source_notes( $ws ) {
	$posts   = get_posts(
		array(
			'post_type'      => 'famnb_note_page',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'orderby'        => array( 'date' => 'ASC', 'ID' => 'ASC' ),
			'meta_query'     => array( array( 'key' => '_famnb_workspace_id', 'value' => $ws ) ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- one workspace's notes.
		)
	);
	$folders = array();
	$notes   = array();
	foreach ( $posts as $post ) {
		if ( $post->post_parent ) {
			$notes[] = $post;
		} else {
			$folders[] = $post;
		}
	}
	return array_merge( $folders, $notes );
}

/** Ids of the private photos and files the notes show. */
function famnb_copy_source_media( $notes ) {
	$ids = array();
	foreach ( $notes as $post ) {
		$content = json_decode( $post->post_content, true );
		$ids     = array_merge( $ids, famnb_media_ids_in_content( is_array( $content ) ? $content : array() ) );
	}
	return array_values( array_unique( $ids ) );
}

/** A private file copied into another workspace's folder. Returns the new id, or 0. */
function famnb_copy_media_file( $id, $to ) {
	$post = get_post( $id );
	if ( ! $post || 'famnb_media' !== $post->post_type ) {
		return 0;
	}
	$base = trailingslashit( wp_upload_dir( null, false )['basedir'] );
	$dir  = famnb_media_base() . '/' . $to;
	wp_mkdir_p( $dir );
	famnb_media_protect( $dir );
	$copied = array();
	foreach ( array( '_famnb_file', '_famnb_thumb' ) as $key ) {
		$relative = (string) get_post_meta( $id, $key, true );
		if ( '' === $relative || false !== strpos( $relative, '..' ) || ! is_file( $base . $relative ) ) {
			$copied[ $key ] = '';
			continue;
		}
		$target         = $dir . '/' . wp_generate_password( 32, false, false ) . '.' . pathinfo( $relative, PATHINFO_EXTENSION );
		$copied[ $key ] = copy( $base . $relative, $target ) ? substr( $target, strlen( $base ) ) : '';
	}
	if ( '' === $copied['_famnb_file'] ) {
		famnb_media_unlink( $copied['_famnb_thumb'] );
		return 0;
	}
	$new = wp_insert_post(
		array(
			'post_type'   => 'famnb_media',
			'post_status' => 'publish',
			'post_title'  => wp_slash( $post->post_title ),
			'post_author' => get_current_user_id(),
		)
	);
	if ( ! $new || is_wp_error( $new ) ) {
		array_map( 'famnb_media_unlink', $copied );
		return 0;
	}
	update_post_meta( $new, '_famnb_workspace_id', $to );
	foreach ( $copied as $key => $relative ) {
		update_post_meta( $new, $key, $relative );
	}
	foreach ( array( '_famnb_mime', '_famnb_size', '_famnb_width', '_famnb_height' ) as $key ) {
		update_post_meta( $new, $key, get_post_meta( $id, $key, true ) );
	}
	return (int) $new;
}

/** Copies the notes. Returns old id => new id. */
function famnb_copy_notes( $notes, $from, $to, $files, $fresh ) {
	$map  = array();
	$left = count( $notes );
	foreach ( $notes as $post ) {
		if ( $post->post_parent && empty( $map[ $post->post_parent ] ) ) {
			continue; // Its folder is in the trash.
		}
		$content = json_decode( $post->post_content, true );
		$content = famnb_backup_remap_media( is_array( $content ) ? $content : array(), $files );
		$new     = wp_insert_post(
			array(
				'post_type'    => 'famnb_note_page',
				'post_status'  => 'publish',
				'post_title'   => wp_slash( $post->post_title ),
				'post_content' => famnb_encode_note_content( famnb_copy_reset_content( $content, $to, $fresh ) ),
				'post_parent'  => $post->post_parent ? $map[ $post->post_parent ] : 0,
				'menu_order'   => (int) $post->menu_order,
				// One second apart, so the copies keep the order of the originals.
				'post_date'    => wp_date( 'Y-m-d H:i:s', time() - $left-- ),
			)
		);
		if ( $new && ! is_wp_error( $new ) ) {
			update_post_meta( $new, '_famnb_workspace_id', $to );
			$map[ $post->ID ] = (int) $new;
		}
	}
	// Links between these notes, now that every copy has its id.
	foreach ( $map as $new ) {
		$content = json_decode( get_post( $new )->post_content, true );
		$linked  = famnb_copy_relink( $content, $map, $from, $to );
		if ( $linked !== $content ) {
			wp_update_post( array( 'ID' => $new, 'post_content' => famnb_encode_note_content( $linked ) ) );
		}
	}
	return $map;
}

/** Runs $fn on every block of a note, tabs or the old plain list. */
function famnb_copy_map_blocks( $content, $fn ) {
	if ( ! is_array( $content ) ) {
		return array();
	}
	if ( ! isset( $content['tabs'] ) ) {
		return array_map( $fn, $content );
	}
	foreach ( (array) $content['tabs'] as $i => $tab ) {
		if ( isset( $tab['blocks'] ) && is_array( $tab['blocks'] ) ) {
			$content['tabs'][ $i ]['blocks'] = array_map( $fn, $tab['blocks'] );
		}
	}
	return $content;
}

/** People who are not in the copy are taken off to-dos and cards; $fresh also clears ticks and due dates. */
function famnb_copy_reset_content( $content, $to, $fresh ) {
	return famnb_copy_map_blocks(
		$content,
		function ( $block ) use ( $to, $fresh ) {
			$type = is_array( $block ) ? ( $block['type'] ?? '' ) : '';
			if ( in_array( $type, array( 'checklist', 'board' ), true ) ) {
				foreach ( (array) ( $block['items'] ?? array() ) as $i => $item ) {
					if ( ! empty( $item['assignee'] ) && ! famnb_get_workspace_role( $to, (int) $item['assignee'] ) ) {
						$block['items'][ $i ]['assignee'] = 0;
					}
					if ( $fresh && ! empty( $item['due'] ) ) {
						$block['items'][ $i ]['due'] = '';
					}
					if ( $fresh && 'checklist' === $type ) {
						$block['items'][ $i ]['completed'] = false;
					}
				}
			} elseif ( $fresh && 'recipe-prep' === $type ) {
				foreach ( (array) ( $block['ingredients'] ?? array() ) as $i => $item ) {
					$block['ingredients'][ $i ]['completed'] = false;
				}
			} elseif ( $fresh && 'chore-chart' === $type ) {
				foreach ( (array) ( $block['rows'] ?? array() ) as $i => $row ) {
					$block['rows'][ $i ]['days'] = array_fill( 0, count( (array) ( $row['days'] ?? array() ) ), false );
				}
			}
			return $block;
		}
	);
}

/** Note links in text and recipe links of meal plans point at the copies. */
function famnb_copy_relink( $content, $map, $from, $to ) {
	$link = function ( $m ) use ( $map, $from, $to ) {
		$tag = $m[0];
		if ( false === strpos( $tag, 'fn-note-link' ) || ! preg_match( '/data-note="(\d+)"/', $tag, $n ) || empty( $map[ (int) $n[1] ] ) ) {
			return $tag;
		}
		$note   = $map[ (int) $n[1] ];
		$folder = (int) wp_get_post_parent_id( $note );
		$tag    = preg_replace( array( '/data-note="\d+"/', '/data-folder="\d+"/', '/data-ws="[^"]*"/' ), array( 'data-note="' . $note . '"', 'data-folder="' . $folder . '"', 'data-ws="' . $to . '"' ), $tag );
		return preg_replace( '~#/w/' . $from . '/f/\d+/n/\d+~', '#/w/' . $to . '/f/' . $folder . '/n/' . $note, $tag );
	};
	return famnb_copy_map_blocks(
		$content,
		function ( $block ) use ( $link, $map ) {
			if ( ! is_array( $block ) ) {
				return $block;
			}
			foreach ( array( 'content', 'instructions' ) as $key ) {
				if ( isset( $block[ $key ] ) && is_string( $block[ $key ] ) ) {
					$block[ $key ] = preg_replace_callback( '/<a\b[^>]*>/i', $link, $block[ $key ] );
				}
			}
			if ( 'meal-plan' === ( $block['type'] ?? '' ) ) {
				foreach ( (array) ( $block['items'] ?? array() ) as $i => $item ) {
					if ( ! empty( $item['noteId'] ) ) {
						$block['items'][ $i ]['noteId'] = $map[ (int) $item['noteId'] ] ?? 0;
					}
				}
			}
			return $block;
		}
	);
}

/** The workspace's own note, page and text templates. */
function famnb_copy_templates( $from, $to, $fresh ) {
	$templates = get_posts(
		array(
			'post_type'      => 'famnb_template',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'orderby'        => array( 'date' => 'ASC', 'ID' => 'ASC' ),
			'meta_query'     => array( array( 'key' => '_famnb_workspace_id', 'value' => $from ) ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- one workspace's templates.
		)
	);
	foreach ( $templates as $post ) {
		$content = json_decode( $post->post_content, true );
		$new     = wp_insert_post(
			array(
				'post_type'    => 'famnb_template',
				'post_status'  => 'publish',
				'post_title'   => wp_slash( $post->post_title ),
				// Files stay with the original workspace, so a template's own copies are dropped.
				'post_content' => famnb_encode_note_content( famnb_copy_reset_content( famnb_backup_remap_media( is_array( $content ) ? $content : array(), array() ), $to, $fresh ) ),
			)
		);
		if ( ! $new || is_wp_error( $new ) ) {
			continue;
		}
		update_post_meta( $new, '_famnb_workspace_id', $to );
		foreach ( array( '_famnb_template_kind', '_famnb_template_info' ) as $key ) {
			$value = get_post_meta( $post->ID, $key, true );
			if ( $value ) {
				update_post_meta( $new, $key, wp_slash( $value ) );
			}
		}
	}
}
