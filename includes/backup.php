<?php
/**
 * Full backup (from Professional Notebook, lab/professional-notebook!52, commit 4c7a13a).
 *
 * Backup version 2 adds to Settings > Export Backup what version 1 left out:
 * - note comments (author and mentions by email, threads and the page they are on kept);
 * - private Photos and Files (optional, "Include photos and files"), with the notes' blocks
 *   pointed at the new copies on import;
 * - the notebook's settings (optional, "Include settings": app name and icon, blocks, offline,
 *   email alerts, storage), restored only when "Also restore the settings" is ticked on import,
 *   through each setting's own cleaning.
 * Join codes and trashed workspaces are left out. Files are checked on import like uploads
 * (allowed types only, content must match the type). Version 1 backups still import as before.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'FAMNB_BACKUP_VERSION', '2' );

/** Settings carried by a backup (without the famnb_ prefix). Never site-specific ids or URLs. */
function famnb_backup_setting_keys() {
	/**
	 * Filters which famnb_ options a backup carries.
	 *
	 * @param string[] $keys Option names without the famnb_ prefix.
	 */
	return apply_filters( 'famnb_backup_setting_keys', array( 'app_name', 'app_icon_id', 'disabled_blocks', 'toolbar_roles', 'offline_mode', 'offline_notice', 'email_alerts', 'media_quota_mb', 'media_file_mb' ) );
}

/* ---------- File helpers ---------- */

/** An image attachment as { name, mime, data } (base64), or null. At most 8 MB. */
function famnb_backup_image_out( $id ) {
	$id   = absint( $id );
	$path = $id && wp_attachment_is_image( $id ) ? get_attached_file( $id ) : '';
	if ( ! $path || ! is_readable( $path ) || filesize( $path ) > 8 * MB_IN_BYTES ) {
		return null;
	}
	return array(
		'name' => wp_basename( $path ),
		'mime' => (string) get_post_mime_type( $id ),
		'data' => base64_encode( (string) file_get_contents( $path ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Backup of the site's own file.
	);
}

/** Decodes base64 file data; '' when it is not valid or larger than $max bytes. */
function famnb_backup_bytes( $item, $max ) {
	if ( ! is_array( $item ) || ! isset( $item['data'] ) || ! is_string( $item['data'] ) || strlen( $item['data'] ) > ( $max * 4 / 3 ) + 8 ) {
		return '';
	}
	$bytes = base64_decode( $item['data'], true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Backup file data.
	return false === $bytes ? '' : $bytes;
}

/**
 * Writes bytes to a temp file and lets WordPress check that the content matches an allowed type.
 *
 * @return array|null { tmp, ext, type, name } or null.
 */
function famnb_backup_checked_file( $bytes, $name, $mimes ) {
	if ( '' === $bytes ) {
		return null;
	}
	require_once ABSPATH . 'wp-admin/includes/file.php';
	$name = sanitize_file_name( wp_basename( (string) $name ) );
	$tmp  = wp_tempnam( $name );
	file_put_contents( $tmp, $bytes ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_put_contents_file_put_contents -- Temp file for the type check.
	$check = wp_check_filetype_and_ext( $tmp, $name, $mimes );
	if ( empty( $check['ext'] ) || empty( $check['type'] ) ) {
		wp_delete_file( $tmp );
		return null;
	}
	return array( 'tmp' => $tmp, 'ext' => $check['ext'], 'type' => $check['type'], 'name' => $name );
}

/** Puts a backed-up picture in the media library; returns the new attachment id or 0. */
function famnb_backup_image_in( $item ) {
	$mimes = array( 'jpg|jpeg|jpe' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif' );
	$file  = famnb_backup_checked_file( famnb_backup_bytes( $item, 8 * MB_IN_BYTES ), is_array( $item ) ? ( $item['name'] ?? 'image' ) : 'image', $mimes );
	if ( ! $file ) {
		return 0;
	}
	$upload = wp_upload_bits( pathinfo( $file['name'], PATHINFO_FILENAME ) . '.' . $file['ext'], null, (string) file_get_contents( $file['tmp'] ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Checked temp file.
	wp_delete_file( $file['tmp'] );
	if ( ! empty( $upload['error'] ) ) {
		return 0;
	}
	$id = wp_insert_attachment( array( 'post_mime_type' => $file['type'], 'post_title' => sanitize_text_field( pathinfo( $file['name'], PATHINFO_FILENAME ) ), 'post_status' => 'inherit' ), $upload['file'] );
	if ( ! $id || is_wp_error( $id ) ) {
		return 0;
	}
	require_once ABSPATH . 'wp-admin/includes/image.php';
	wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $upload['file'] ) );
	return (int) $id;
}

/** Workspace ids for an export: the chosen ones that exist and are not in the trash. */
function famnb_backup_workspace_ids( $ids ) {
	$out = array();
	foreach ( (array) $ids as $id ) {
		$id = absint( $id );
		if ( $id && ! famnb_is_workspace_trashed( $id ) ) {
			$out[] = $id;
		}
	}
	return array_values( array_unique( $out ) );
}

/* ---------- Export ---------- */

/**
 * Adds the version 2 parts to an export.
 *
 * @param array $data     Version 1 export (workspaces, members, cards, notes, templates).
 * @param int[] $ws_ids   Workspaces chosen.
 * @param bool  $files    Include private photos and files.
 * @param bool  $settings Include the notebook's settings.
 */
function famnb_backup_export_extras( $data, $ws_ids, $files, $settings ) {
	$data['version'] = FAMNB_BACKUP_VERSION;
	$data['images']  = array();

	foreach ( $data['workspaces'] as $i => $ws ) {
		unset( $data['workspaces'][ $i ]['join_code'] );
	}

	$email_of = function ( $user_id ) {
		$u = $user_id ? get_userdata( (int) $user_id ) : false;
		return $u ? $u->user_email : '';
	};

	// Comments on the exported notes.
	$data['comments'] = array();
	$note_ids         = array_map( 'intval', wp_list_pluck( $data['notes'], 'old_id' ) );
	if ( $note_ids ) {
		$comments = get_comments(
			array(
				'famnb_comments' => true,
				'type'           => FAMNB_COMMENT_TYPE,
				'post__in'       => $note_ids,
				'status'         => 'all',
				'orderby'        => 'comment_ID',
				'order'          => 'ASC',
			)
		);
		foreach ( $comments as $c ) {
			$mentions = array_values( array_filter( array_map( $email_of, (array) get_comment_meta( $c->comment_ID, '_famnb_mentions', true ) ) ) );
			$data['comments'][] = array(
				'old_id'   => (int) $c->comment_ID,
				'note_id'  => (int) $c->comment_post_ID,
				'parent'   => (int) $c->comment_parent,
				'email'    => $email_of( $c->user_id ) ? $email_of( $c->user_id ) : (string) $c->comment_author_email,
				'name'     => (string) $c->comment_author,
				'content'  => (string) $c->comment_content,
				'date_gmt' => (string) $c->comment_date_gmt,
				'page_id'  => (string) get_comment_meta( $c->comment_ID, '_famnb_page_id', true ),
				'mentions' => $mentions,
				'edited'   => (bool) get_comment_meta( $c->comment_ID, '_famnb_edited', true ),
			);
		}
	}

	// Private photos and files.
	$data['media'] = array();
	if ( $files && $ws_ids ) {
		$posts = get_posts( array( 'post_type' => 'famnb_media', 'post_status' => 'any', 'posts_per_page' => -1, 'meta_query' => array( array( 'key' => '_famnb_workspace_id', 'value' => array_map( 'intval', $ws_ids ), 'compare' => 'IN' ) ) ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Admin export.
		$up    = wp_upload_dir( null, false );
		foreach ( $posts as $m ) {
			$entry = array( 'old_id' => (int) $m->ID, 'workspace_id' => (int) get_post_meta( $m->ID, '_famnb_workspace_id', true ), 'note_id' => (int) $m->post_parent, 'name' => $m->post_title );
			foreach ( array( 'file' => '_famnb_file', 'thumb' => '_famnb_thumb' ) as $key => $meta ) {
				$rel  = (string) get_post_meta( $m->ID, $meta, true );
				$path = '' !== $rel && false === strpos( $rel, '..' ) ? trailingslashit( $up['basedir'] ) . $rel : '';
				$entry[ $key ] = $path && is_readable( $path ) ? array( 'name' => wp_basename( $path ), 'data' => base64_encode( (string) file_get_contents( $path ) ) ) : null; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Backup of the plugin's own files.
			}
			if ( $entry['file'] ) {
				$data['media'][] = $entry;
			}
		}
	}

	// Settings (the app icon goes along as a picture).
	if ( $settings ) {
		$data['settings'] = array();
		foreach ( famnb_backup_setting_keys() as $key ) {
			$v = get_option( 'famnb_' . $key, null );
			if ( null !== $v ) {
				$data['settings'][ $key ] = $v;
			}
		}
		if ( ! empty( $data['settings']['app_icon_id'] ) ) {
			$icon = famnb_backup_image_out( $data['settings']['app_icon_id'] );
			if ( $icon ) {
				$data['images'][ (int) $data['settings']['app_icon_id'] ] = $icon;
			} else {
				$data['settings']['app_icon_id'] = 0;
			}
		}
	}
	return $data;
}

/* ---------- Import ---------- */

/**
 * Restores the version 2 parts after workspaces and notes were imported.
 *
 * @param array $data          Backup.
 * @param array $workspace_map Old workspace id => new id.
 * @param array $note_map      Old note id => new id.
 * @param bool  $settings      Restore the notebook's settings.
 * @return array { media, comments } counts.
 */
function famnb_backup_import_extras( $data, $workspace_map, $note_map, $settings ) {
	// Photos and files, then the notes' blocks point at the new copies.
	$media_map = array();
	foreach ( (array) ( $data['media'] ?? array() ) as $m ) {
		if ( ! is_array( $m ) || ! isset( $workspace_map[ $m['workspace_id'] ?? '' ] ) ) {
			continue;
		}
		$new = famnb_backup_media_in( $m, (int) $workspace_map[ $m['workspace_id'] ], (int) ( $note_map[ $m['note_id'] ?? 0 ] ?? 0 ) );
		if ( $new ) {
			$media_map[ (int) ( $m['old_id'] ?? 0 ) ] = $new;
		}
	}
	foreach ( $note_map as $new_note ) {
		$post    = get_post( $new_note );
		$content = $post ? json_decode( $post->post_content, true ) : null;
		if ( ! is_array( $content ) || ! famnb_media_ids_in_content( $content ) ) {
			continue;
		}
		$content = famnb_backup_remap_media( $content, $media_map );
		wp_update_post( array( 'ID' => $new_note, 'post_content' => famnb_encode_note_content( $content ) ) );
	}

	// Comments: authors and mentions found by email on this site; others keep their name only.
	$comment_map = array();
	$date_ok     = function ( $d ) {
		return is_string( $d ) && preg_match( '/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/', $d );
	};
	foreach ( (array) ( $data['comments'] ?? array() ) as $c ) {
		if ( ! is_array( $c ) || ! isset( $note_map[ $c['note_id'] ?? '' ] ) ) {
			continue;
		}
		$content = famnb_clean_comment_text( $c['content'] ?? '' );
		if ( '' === $content ) {
			continue;
		}
		$user = ! empty( $c['email'] ) && is_string( $c['email'] ) ? get_user_by( 'email', sanitize_email( $c['email'] ) ) : false;
		$date = $date_ok( $c['date_gmt'] ?? '' ) ? $c['date_gmt'] : current_time( 'mysql', true );
		$id   = wp_insert_comment(
			array(
				'comment_post_ID'      => (int) $note_map[ $c['note_id'] ],
				'comment_parent'       => (int) ( $comment_map[ $c['parent'] ?? 0 ] ?? 0 ),
				'comment_type'         => FAMNB_COMMENT_TYPE,
				'comment_approved'     => 1,
				'user_id'              => $user ? $user->ID : 0,
				'comment_author'       => $user ? $user->display_name : sanitize_text_field( (string) ( $c['name'] ?? '' ) ),
				'comment_author_email' => '',
				'comment_content'      => $content,
				'comment_date_gmt'     => $date,
				'comment_date'         => get_date_from_gmt( $date ),
			)
		);
		if ( ! $id ) {
			continue;
		}
		$comment_map[ (int) ( $c['old_id'] ?? 0 ) ] = (int) $id;
		$page_id = substr( preg_replace( '/[^A-Za-z0-9_-]/', '', (string) ( $c['page_id'] ?? '' ) ), 0, 64 );
		if ( '' !== $page_id ) {
			update_comment_meta( $id, '_famnb_page_id', $page_id );
		}
		$mentions = array();
		$members  = famnb_workspace_member_names( famnb_get_note_workspace_id( (int) $note_map[ $c['note_id'] ] ) );
		foreach ( array_slice( (array) ( $c['mentions'] ?? array() ), 0, 20 ) as $email ) {
			$u = is_string( $email ) ? get_user_by( 'email', sanitize_email( $email ) ) : false;
			if ( $u && isset( $members[ $u->ID ] ) ) {
				$mentions[] = (int) $u->ID;
			}
		}
		if ( $mentions ) {
			update_comment_meta( $id, '_famnb_mentions', $mentions );
		}
		if ( ! empty( $c['edited'] ) ) {
			update_comment_meta( $id, '_famnb_edited', 1 );
		}
	}

	// Settings, each through its own cleaning (register_setting's sanitize callbacks).
	if ( $settings && ! empty( $data['settings'] ) && is_array( $data['settings'] ) ) {
		$s = $data['settings'];
		if ( isset( $s['app_icon_id'] ) ) {
			$old              = absint( $s['app_icon_id'] );
			$s['app_icon_id'] = $old && ! empty( $data['images'][ $old ] ) ? famnb_backup_image_in( $data['images'][ $old ] ) : 0;
		}
		famnb_backup_restore_settings( $s );
	}
	return array( 'media' => count( $media_map ), 'comments' => count( $comment_map ) );
}

/** Photos and Files blocks: old media ids to new ones (a file that didn't come back is dropped). */
function famnb_backup_remap_media( $content, $map ) {
	$fix = function ( $blocks ) use ( $map ) {
		foreach ( $blocks as $bi => $block ) {
			if ( ! is_array( $block ) || ! in_array( $block['type'] ?? '', array( 'photos', 'files' ), true ) ) {
				continue;
			}
			$items = array();
			foreach ( (array) ( $block['items'] ?? array() ) as $item ) {
				if ( is_array( $item ) && ! empty( $item['mediaId'] ) ) {
					if ( empty( $map[ (int) $item['mediaId'] ] ) ) {
						continue;
					}
					$item['mediaId'] = $map[ (int) $item['mediaId'] ];
					unset( $item['url'], $item['thumb'] );
				}
				$items[] = $item;
			}
			$blocks[ $bi ]['items'] = $items;
		}
		return $blocks;
	};
	if ( isset( $content['tabs'] ) && is_array( $content['tabs'] ) ) {
		foreach ( $content['tabs'] as $ti => $tab ) {
			if ( is_array( $tab ) && isset( $tab['blocks'] ) && is_array( $tab['blocks'] ) ) {
				$content['tabs'][ $ti ]['blocks'] = $fix( $tab['blocks'] );
			}
		}
		return $content;
	}
	return $fix( $content );
}

/** One private file back into a workspace's folder, checked like an upload. Returns the new id or 0. */
function famnb_backup_media_in( $m, $ws, $note ) {
	$base = is_array( $m['file'] ?? null ) ? (string) ( $m['file']['name'] ?? '' ) : '';
	$ext  = strtolower( pathinfo( $base, PATHINFO_EXTENSION ) );
	$name = sanitize_file_name( pathinfo( (string) ( $m['name'] ?? 'file' ), PATHINFO_FILENAME ) ) . ( $ext ? '.' . $ext : '' );
	$file = famnb_backup_checked_file( famnb_backup_bytes( $m['file'] ?? null, 200 * MB_IN_BYTES ), $name, famnb_media_mimes( 'file' ) );
	if ( ! $file ) {
		return 0;
	}
	$store = function ( $tmp, $ext ) use ( $ws ) {
		$dir = famnb_media_base() . '/' . $ws;
		wp_mkdir_p( $dir );
		famnb_media_protect( $dir );
		$fname = wp_generate_password( 32, false, false ) . '.' . $ext;
		if ( ! @rename( $tmp, $dir . '/' . $fname ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.rename_rename -- Moving a checked temp file into the private folder.
			wp_delete_file( $tmp );
			return '';
		}
		return FAMNB_MEDIA_DIR . '/' . $ws . '/' . $fname;
	};
	$rel = $store( $file['tmp'], $file['ext'] );
	if ( '' === $rel ) {
		return 0;
	}
	$thumb_rel = '';
	if ( 0 === strpos( $file['type'], 'image/' ) && ! empty( $m['thumb'] ) && is_array( $m['thumb'] ) ) {
		$thumb     = famnb_backup_checked_file( famnb_backup_bytes( $m['thumb'], 8 * MB_IN_BYTES ), 'thumb.' . strtolower( pathinfo( (string) ( $m['thumb']['name'] ?? '' ), PATHINFO_EXTENSION ) ), famnb_media_mimes( 'photo' ) );
		$thumb_rel = $thumb ? $store( $thumb['tmp'], $thumb['ext'] ) : '';
	}
	$up    = wp_upload_dir( null, false );
	$path  = trailingslashit( $up['basedir'] ) . $rel;
	$size  = 0 === strpos( $file['type'], 'image/' ) ? @getimagesize( $path ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- bad bytes are expected input.
	$title = mb_substr( sanitize_text_field( (string) ( $m['name'] ?? '' ) ), 0, 200 );
	$id    = wp_insert_post( array( 'post_type' => 'famnb_media', 'post_status' => 'publish', 'post_title' => '' !== $title ? $title : __( 'File', 'family-notebook' ), 'post_parent' => $note, 'post_author' => get_current_user_id() ), true );
	if ( is_wp_error( $id ) ) {
		famnb_media_unlink( $rel );
		famnb_media_unlink( $thumb_rel );
		return 0;
	}
	update_post_meta( $id, '_famnb_workspace_id', $ws );
	update_post_meta( $id, '_famnb_file', $rel );
	update_post_meta( $id, '_famnb_thumb', $thumb_rel );
	update_post_meta( $id, '_famnb_mime', $file['type'] );
	update_post_meta( $id, '_famnb_size', (int) filesize( $path ) );
	update_post_meta( $id, '_famnb_width', $size ? (int) $size[0] : 0 );
	update_post_meta( $id, '_famnb_height', $size ? (int) $size[1] : 0 );
	return (int) $id;
}

/** Saves backed-up settings; update_option runs each setting's registered sanitize callback. */
function famnb_backup_restore_settings( $s ) {
	$allowed = famnb_backup_setting_keys();
	foreach ( $s as $key => $v ) {
		if ( ! in_array( $key, $allowed, true ) ) {
			continue;
		}
		update_option( 'famnb_' . $key, $v );
	}
}
