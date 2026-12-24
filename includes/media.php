<?php
/**
 * Private photos and files for the Photos and Files blocks.
 *
 * - The app shrinks photos in the browser (2048 px, plus a 400 px thumbnail)
 *   before upload, so a phone photo is a few hundred KB.
 * - Files are stored in uploads/family-notebook/<workspace>/ under random
 *   names, behind a deny-all .htaccess, never in the Media Library and with no
 *   extra WordPress image sizes.
 * - They are served only through ?famnb_media=<id>, after a workspace
 *   membership check, with private caching.
 * - Each workspace has a storage limit; files no note uses any more are
 *   deleted by a weekly job 30 days later (the delay protects undo and offline
 *   edits). Deleting a workspace deletes its files at once.
 *
 * @package FamilyNotebook
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const FAMNB_MEDIA_DIR = 'family-notebook';

/** Days a file stays after the last note using it lets go of it. */
const FAMNB_MEDIA_GRACE_DAYS = 30;

add_action( 'init', 'famnb_register_media_type' );
function famnb_register_media_type() {
	register_post_type(
		'famnb_media',
		array(
			'public'              => false,
			'show_ui'             => false,
			'show_in_rest'        => false,
			'exclude_from_search' => true,
			'rewrite'             => false,
			'query_var'           => false,
			'supports'            => array( 'title' ),
			'label'               => __( 'Notebook files', 'family-notebook' ),
		)
	);
}

/** Workspace storage limit in bytes (0 = no limit). Filter: famnb_media_quota. */
function famnb_media_quota( $ws_id ) {
	$mb = (int) get_option( 'famnb_media_quota_mb', 500 );
	return (int) apply_filters( 'famnb_media_quota', max( 0, $mb ) * MB_IN_BYTES, $ws_id );
}

/** Largest single upload in bytes. Filter: famnb_media_file_max. */
function famnb_media_file_max() {
	$mb = (int) get_option( 'famnb_media_file_mb', 15 );
	return (int) apply_filters( 'famnb_media_file_max', max( 1, $mb ) * MB_IN_BYTES );
}

/** Types people can upload. Photos: images only. Files: documents and images. */
function famnb_media_mimes( $kind ) {
	$images = array(
		'jpg|jpeg|jpe' => 'image/jpeg',
		'png'          => 'image/png',
		'webp'         => 'image/webp',
		'gif'          => 'image/gif',
	);
	if ( 'photo' === $kind ) {
		return $images;
	}
	$docs = array(
		'pdf'  => 'application/pdf',
		'txt'  => 'text/plain',
		'csv'  => 'text/csv',
		'rtf'  => 'application/rtf',
		'doc'  => 'application/msword',
		'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
		'xls'  => 'application/vnd.ms-excel',
		'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
		'ppt'  => 'application/vnd.ms-powerpoint',
		'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
		'odt'  => 'application/vnd.oasis.opendocument.text',
		'ods'  => 'application/vnd.oasis.opendocument.spreadsheet',
		'odp'  => 'application/vnd.oasis.opendocument.presentation',
	);
	return apply_filters( 'famnb_media_mimes', array_merge( $images, $docs ), $kind );
}

/** Base folder (path and URL), created with its deny-all files on first use. */
function famnb_media_base() {
	$up   = wp_upload_dir( null, false );
	$base = trailingslashit( $up['basedir'] ) . FAMNB_MEDIA_DIR;
	if ( ! is_dir( $base ) ) {
		wp_mkdir_p( $base );
	}
	famnb_media_protect( $base );
	return $base;
}

/** Deny direct access: .htaccess for Apache, empty index.php against listings. */
function famnb_media_protect( $dir ) {
	global $wp_filesystem;
	if ( ! $wp_filesystem ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		WP_Filesystem();
	}
	if ( ! $wp_filesystem ) {
		return;
	}
	if ( ! $wp_filesystem->exists( $dir . '/.htaccess' ) ) {
		$wp_filesystem->put_contents( $dir . '/.htaccess', "# Family Notebook: files are served only to workspace members.\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n", FS_CHMOD_FILE );
	}
	if ( ! $wp_filesystem->exists( $dir . '/index.php' ) ) {
		$wp_filesystem->put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n", FS_CHMOD_FILE );
	}
}

/** Bytes used by a workspace's files. */
function famnb_media_used( $ws_id ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a sum over the plugin's own posts.
	return (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT COALESCE(SUM(CAST(s.meta_value AS UNSIGNED)),0) FROM {$wpdb->posts} p
			 INNER JOIN {$wpdb->postmeta} w ON w.post_id = p.ID AND w.meta_key = '_famnb_workspace_id' AND w.meta_value = %s
			 INNER JOIN {$wpdb->postmeta} s ON s.post_id = p.ID AND s.meta_key = '_famnb_size'
			 WHERE p.post_type = 'famnb_media'",
			(string) (int) $ws_id
		)
	);
}

/** The app's link to a file. */
function famnb_media_url( $id, $size = 'full' ) {
	return add_query_arg(
		array(
			'famnb_media' => (int) $id,
			'size'        => 'thumb' === $size ? 'thumb' : 'full',
		),
		home_url( '/' )
	);
}

/** A file record as the app sees it. */
function famnb_media_for_app( $post ) {
	return array(
		'id'    => (int) $post->ID,
		'name'  => $post->post_title,
		'mime'  => (string) get_post_meta( $post->ID, '_famnb_mime', true ),
		'size'  => (int) get_post_meta( $post->ID, '_famnb_size', true ),
		'w'     => (int) get_post_meta( $post->ID, '_famnb_width', true ),
		'h'     => (int) get_post_meta( $post->ID, '_famnb_height', true ),
		'thumb' => '' !== (string) get_post_meta( $post->ID, '_famnb_thumb', true ),
	);
}

/**
 * Move one uploaded file into the workspace folder under a random name, after
 * WordPress has checked that its content matches its type.
 *
 * @return array|WP_Error { file: relative path, mime, size }
 */
function famnb_media_store_upload( $file, $ws_id, $mimes ) {
	if ( ! is_array( $file ) || ! empty( $file['error'] ) || empty( $file['tmp_name'] ) ) {
		return new WP_Error( 'famnb_no_file', __( 'No file was uploaded.', 'family-notebook' ), array( 'status' => 400 ) );
	}
	require_once ABSPATH . 'wp-admin/includes/file.php';
	$base = famnb_media_base();
	$sub  = FAMNB_MEDIA_DIR . '/' . (int) $ws_id;
	$dir  = $base . '/' . (int) $ws_id;
	wp_mkdir_p( $dir );
	famnb_media_protect( $dir );

	$to_private = function ( $u ) use ( $dir, $sub ) {
		$u['path']   = $dir;
		$u['url']    = trailingslashit( $u['baseurl'] ) . $sub;
		$u['subdir'] = '/' . $sub;
		return $u;
	};
	$random_name = function ( $dir, $name, $ext ) {
		return wp_generate_password( 32, false, false ) . strtolower( $ext );
	};
	add_filter( 'upload_dir', $to_private, 999 );
	$result = wp_handle_upload(
		$file,
		array(
			'test_form'                => false,
			'mimes'                    => $mimes,
			'unique_filename_callback' => $random_name,
		)
	);
	remove_filter( 'upload_dir', $to_private, 999 );

	if ( isset( $result['error'] ) ) {
		return new WP_Error( 'famnb_upload_failed', $result['error'], array( 'status' => 400 ) );
	}
	return array(
		'file' => $sub . '/' . wp_basename( $result['file'] ),
		'path' => $result['file'],
		'mime' => $result['type'],
		'size' => (int) filesize( $result['file'] ),
	);
}

/** Delete one stored file by its relative path. */
function famnb_media_unlink( $relative ) {
	$relative = (string) $relative;
	if ( '' === $relative || false !== strpos( $relative, '..' ) || 0 !== strpos( $relative, FAMNB_MEDIA_DIR . '/' ) ) {
		return;
	}
	$up   = wp_upload_dir( null, false );
	$path = trailingslashit( $up['basedir'] ) . $relative;
	if ( is_file( $path ) ) {
		wp_delete_file( $path );
	}
}

/** Delete a file record and its files. */
function famnb_media_delete( $id ) {
	famnb_media_unlink( get_post_meta( $id, '_famnb_file', true ) );
	famnb_media_unlink( get_post_meta( $id, '_famnb_thumb', true ) );
	wp_delete_post( $id, true );
}

/**
 * POST /media (multipart): file, thumb (photos), workspace_id, note_id, kind (photo|file).
 * Users and above of the workspace.
 */
function famnb_api_upload_media( $request ) {
	$ws   = absint( $request->get_param( 'workspace_id' ) );
	$note = absint( $request->get_param( 'note_id' ) );
	$kind = 'photo' === $request->get_param( 'kind' ) ? 'photo' : 'file';
	if ( ! $ws || ! famnb_user_can_edit_workspace( $ws ) ) {
		return famnb_forbidden();
	}
	if ( $note && famnb_get_note_workspace_id( $note ) !== $ws ) {
		$note = 0;
	}
	$files = $request->get_file_params();
	$file  = isset( $files['file'] ) ? $files['file'] : null;
	$thumb = 'photo' === $kind && isset( $files['thumb'] ) ? $files['thumb'] : null;
	if ( ! $file ) {
		return new WP_Error( 'famnb_no_file', __( 'No file was uploaded.', 'family-notebook' ), array( 'status' => 400 ) );
	}
	$max = famnb_media_file_max();
	// PHP refused it for the server's own upload limit.
	if ( isset( $file['error'] ) && in_array( (int) $file['error'], array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ), true ) ) {
		/* translators: %s: size such as "15 MB" */
		return new WP_Error( 'famnb_too_big', sprintf( __( 'That file is too big. The limit is %s.', 'family-notebook' ), size_format( min( $max, wp_max_upload_size() ) ) ), array( 'status' => 413 ) );
	}
	$size  = (int) $file['size'] + ( $thumb ? (int) $thumb['size'] : 0 );
	if ( (int) $file['size'] > $max ) {
		/* translators: %s: size such as "15 MB" */
		return new WP_Error( 'famnb_too_big', sprintf( __( 'That file is too big. The limit is %s.', 'family-notebook' ), size_format( $max ) ), array( 'status' => 413 ) );
	}
	$quota = famnb_media_quota( $ws );
	if ( $quota > 0 && famnb_media_used( $ws ) + $size > $quota ) {
		/* translators: %s: size such as "500 MB" */
		return new WP_Error( 'famnb_quota', sprintf( __( 'This workspace has used its %s of storage. Remove some photos or files first; removed ones free their space within 30 days.', 'family-notebook' ), size_format( $quota ) ), array( 'status' => 413 ) );
	}

	$stored = famnb_media_store_upload( $file, $ws, famnb_media_mimes( $kind ) );
	if ( is_wp_error( $stored ) ) {
		return $stored;
	}
	$width  = 0;
	$height = 0;
	if ( 0 === strpos( $stored['mime'], 'image/' ) ) {
		$info = @getimagesize( $stored['path'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a broken image is expected input.
		if ( ! $info ) {
			famnb_media_unlink( $stored['file'] );
			return new WP_Error( 'famnb_bad_image', __( 'That picture could not be read.', 'family-notebook' ), array( 'status' => 400 ) );
		}
		$width  = (int) $info[0];
		$height = (int) $info[1];
	}
	$thumb_file = '';
	if ( $thumb && $width ) {
		$t = famnb_media_store_upload( $thumb, $ws, famnb_media_mimes( 'photo' ) );
		if ( ! is_wp_error( $t ) ) {
			$tinfo = @getimagesize( $t['path'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- see above.
			if ( $tinfo && $tinfo[0] <= 800 && $tinfo[1] <= 800 ) {
				$thumb_file       = $t['file'];
				$stored['size'] += $t['size'];
			} else {
				famnb_media_unlink( $t['file'] );
			}
		}
	}

	$name = sanitize_text_field( isset( $file['name'] ) ? wp_basename( (string) $file['name'] ) : '' );
	$id   = wp_insert_post(
		array(
			'post_type'   => 'famnb_media',
			'post_status' => 'publish',
			'post_title'  => '' !== $name ? mb_substr( $name, 0, 200 ) : __( 'File', 'family-notebook' ),
			'post_parent' => $note,
			'post_author' => get_current_user_id(),
		),
		true
	);
	if ( is_wp_error( $id ) ) {
		famnb_media_unlink( $stored['file'] );
		famnb_media_unlink( $thumb_file );
		return $id;
	}
	update_post_meta( $id, '_famnb_workspace_id', $ws );
	update_post_meta( $id, '_famnb_file', $stored['file'] );
	update_post_meta( $id, '_famnb_thumb', $thumb_file );
	update_post_meta( $id, '_famnb_mime', $stored['mime'] );
	update_post_meta( $id, '_famnb_size', $stored['size'] );
	update_post_meta( $id, '_famnb_width', $width );
	update_post_meta( $id, '_famnb_height', $height );
	return rest_ensure_response( famnb_media_for_app( get_post( $id ) ) );
}

/** GET /media/usage?workspace_id= — storage used and the limits (any member). */
function famnb_api_media_usage( $request ) {
	$ws = absint( $request->get_param( 'workspace_id' ) );
	if ( ! $ws || ! famnb_is_user_authorized_for_workspace( $ws ) ) {
		return famnb_forbidden();
	}
	return rest_ensure_response(
		array(
			'used'    => famnb_media_used( $ws ),
			'quota'   => famnb_media_quota( $ws ),
			'fileMax' => famnb_media_file_max(),
		)
	);
}

/** Serve ?famnb_media=<id>&size=thumb|full[&dl=1] to members of the file's workspace. */
add_action( 'init', 'famnb_serve_media', 20 );
function famnb_serve_media() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- a read-only file request, checked against workspace membership.
	if ( empty( $_GET['famnb_media'] ) ) {
		return;
	}
	$id       = absint( $_GET['famnb_media'] );
	$size     = isset( $_GET['size'] ) && 'thumb' === $_GET['size'] ? 'thumb' : 'full';
	$download = ! empty( $_GET['dl'] );
	// phpcs:enable
	$post = $id ? get_post( $id ) : null;
	$ws   = $post && 'famnb_media' === $post->post_type ? (int) get_post_meta( $id, '_famnb_workspace_id', true ) : 0;
	if ( ! $ws || ! is_user_logged_in() || ! famnb_is_user_authorized_for_workspace( $ws ) ) {
		status_header( 404 );
		nocache_headers();
		exit;
	}
	$relative = (string) get_post_meta( $id, 'thumb' === $size ? '_famnb_thumb' : '_famnb_file', true );
	if ( '' === $relative ) {
		$relative = (string) get_post_meta( $id, '_famnb_file', true );
	}
	$up   = wp_upload_dir( null, false );
	$path = trailingslashit( $up['basedir'] ) . $relative;
	if ( '' === $relative || false !== strpos( $relative, '..' ) || ! is_file( $path ) ) {
		status_header( 404 );
		nocache_headers();
		exit;
	}
	$mime   = 'thumb' === $size && $relative !== get_post_meta( $id, '_famnb_file', true ) ? ( wp_check_filetype( $path )['type'] ?: 'image/jpeg' ) : (string) get_post_meta( $id, '_famnb_mime', true );
	$inline = ! $download && ( 0 === strpos( $mime, 'image/' ) || 'application/pdf' === $mime );
	$name   = sanitize_file_name( $post->post_title );
	// Browsers keep a private copy but ask again each time (no-cache): someone removed from
	// the workspace, or a file that was deleted, stops showing at once. An unchanged file
	// answers 304 without sending it again.
	$etag = '"' . substr( md5( $id . '|' . $relative . '|' . filesize( $path ) . '|' . filemtime( $path ) . '|' . $size ), 0, 20 ) . '"';
	header( 'Cache-Control: private, no-cache' );
	header( 'ETag: ' . $etag );
	header( 'Vary: Cookie' );
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- compared to our own value only.
	if ( isset( $_SERVER['HTTP_IF_NONE_MATCH'] ) && trim( wp_unslash( $_SERVER['HTTP_IF_NONE_MATCH'] ) ) === $etag ) {
		status_header( 304 );
		exit;
	}
	status_header( 200 );
	header( 'Content-Type: ' . ( $mime ? $mime : 'application/octet-stream' ) );
	header( 'Content-Length: ' . filesize( $path ) );
	header( 'Content-Disposition: ' . ( $inline ? 'inline' : 'attachment' ) . "; filename*=UTF-8''" . rawurlencode( $name ) );
	header( 'X-Content-Type-Options: nosniff' );
	header( "Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox" );
	header( 'Referrer-Policy: no-referrer' );
	readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- streaming a private file to a member.
	exit;
}

/* -------------------------------------------------------------------------
 * Which notes use which files, and cleanup
 * ---------------------------------------------------------------------- */

/** Media ids used by note content (Photos and Files blocks). */
function famnb_media_ids_in_content( $content ) {
	$ids  = array();
	$tabs = isset( $content['tabs'] ) && is_array( $content['tabs'] ) ? $content['tabs'] : array( array( 'blocks' => is_array( $content ) ? $content : array() ) );
	foreach ( $tabs as $tab ) {
		foreach ( (array) ( $tab['blocks'] ?? array() ) as $block ) {
			if ( ! is_array( $block ) || ! in_array( $block['type'] ?? '', array( 'photos', 'files' ), true ) ) {
				continue;
			}
			foreach ( (array) ( $block['items'] ?? array() ) as $item ) {
				if ( is_array( $item ) && ! empty( $item['mediaId'] ) ) {
					$ids[] = absint( $item['mediaId'] );
				}
			}
		}
	}
	return array_values( array_unique( array_filter( $ids ) ) );
}

add_action( 'save_post_famnb_note_page', 'famnb_media_track_refs', 20 );
function famnb_media_track_refs( $post_id ) {
	$post    = get_post( $post_id );
	$content = $post ? json_decode( $post->post_content, true ) : null;
	delete_post_meta( $post_id, '_famnb_media_ref' );
	foreach ( famnb_media_ids_in_content( is_array( $content ) ? $content : array() ) as $id ) {
		add_post_meta( $post_id, '_famnb_media_ref', $id );
		delete_post_meta( $id, '_famnb_orphan_since' );
	}
}

/**
 * Weekly: a file no note uses is marked; once marked for 30 days it is deleted.
 *
 * @param int|null $now Time to use (tests).
 */
add_action( 'famnb_media_cleanup', 'famnb_run_media_cleanup' );
function famnb_run_media_cleanup( $now = null ) {
	global $wpdb;
	$now = $now ? (int) $now : time();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own posts.
	$ids = $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'famnb_media'" );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- see above.
	$used    = array_map( 'intval', $wpdb->get_col( "SELECT DISTINCT m.meta_value FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = '_famnb_media_ref' AND p.post_type = 'famnb_note_page'" ) ); // Notes in the trash keep their files until deleted for good.
	$used    = array_flip( $used );
	$deleted = 0;
	foreach ( array_map( 'intval', $ids ) as $id ) {
		if ( isset( $used[ $id ] ) ) {
			delete_post_meta( $id, '_famnb_orphan_since' );
			continue;
		}
		$since = (int) get_post_meta( $id, '_famnb_orphan_since', true );
		if ( ! $since ) {
			update_post_meta( $id, '_famnb_orphan_since', $now );
		} elseif ( $now - $since >= FAMNB_MEDIA_GRACE_DAYS * DAY_IN_SECONDS ) {
			famnb_media_delete( $id );
			++$deleted;
		}
	}
	return $deleted;
}

/** Schedule the weekly cleanup (also on sites updated without reactivation). */
add_action( 'init', 'famnb_schedule_media_cleanup' );
function famnb_schedule_media_cleanup() {
	if ( ! wp_next_scheduled( 'famnb_media_cleanup' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'weekly', 'famnb_media_cleanup' );
	}
}

/** Delete every file of a workspace (when the workspace is deleted). */
function famnb_delete_workspace_media( $ws_id ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own posts.
	$ids = $wpdb->get_col( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} w ON w.post_id = p.ID AND w.meta_key = '_famnb_workspace_id' AND w.meta_value = %s WHERE p.post_type = 'famnb_media'", (string) (int) $ws_id ) );
	foreach ( $ids as $id ) {
		famnb_media_delete( (int) $id );
	}
	// Then the workspace's folder itself.
	global $wp_filesystem;
	$up  = wp_upload_dir( null, false );
	$dir = trailingslashit( $up['basedir'] ) . FAMNB_MEDIA_DIR . '/' . (int) $ws_id;
	if ( (int) $ws_id > 0 && is_dir( $dir ) ) {
		if ( ! $wp_filesystem ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			WP_Filesystem();
		}
		if ( $wp_filesystem ) {
			$wp_filesystem->rmdir( $dir, true );
		}
	}
}

/* -------------------------------------------------------------------------
 * Site Health: files must not be reachable by address
 * ---------------------------------------------------------------------- */

add_filter( 'site_status_tests', 'famnb_media_site_health_test' );
function famnb_media_site_health_test( $tests ) {
	$tests['direct']['famnb_media_private'] = array(
		'label' => __( 'Family Notebook files are private', 'family-notebook' ),
		'test'  => 'famnb_media_site_health_result',
	);
	return $tests;
}

function famnb_media_site_health_result() {
	global $is_apache;
	$up     = wp_upload_dir( null, false );
	$folder = trailingslashit( wp_make_link_relative( $up['baseurl'] ) ) . FAMNB_MEDIA_DIR . '/';
	$result = array(
		'label'       => __( 'Family Notebook files are private', 'family-notebook' ),
		'status'      => 'good',
		'badge'       => array(
			'label' => __( 'Security', 'family-notebook' ),
			'color' => 'blue',
		),
		'description' => '<p>' . esc_html__( 'Photos and files in notebooks are served only to members of their workspace. On Apache, the folder they are stored in also refuses direct requests.', 'family-notebook' ) . '</p>',
		'test'        => 'famnb_media_private',
	);
	if ( ! $is_apache ) {
		$result['status']         = 'recommended';
		$result['label']          = __( 'Block direct access to Family Notebook files', 'family-notebook' );
		$result['description']    = '<p>' . esc_html__( 'Notebook photos and files have random names and are served to members only, but this server (for example Nginx) ignores the .htaccess file that blocks direct requests to their folder. Add this rule to the server configuration:', 'family-notebook' ) . '</p><pre>location ^~ ' . esc_html( $folder ) . " {\n    deny all;\n}</pre>";
	}
	return $result;
}
