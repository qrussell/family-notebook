<?php
/**
 * Speed (1.3.2, from Professional Notebook).
 *
 * - The app is split: the note editor, the template gallery, the big blocks and the QR code
 *   are their own files in build/ and load when first needed. famnb_app_chunk_urls() lists
 *   them so the offline copy keeps them too.
 * - The app page carries the signed-in person's workspace list (window.famnbPreload), made by
 *   the same function as GET /workspaces, so the first screen draws without waiting for it.
 *
 * @package Family_Notebook
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Addresses of the app's on-demand files (build/*.js other than index.js). */
function famnb_app_chunk_urls() {
	$files = glob( FAMNB_PLUGIN_DIR . 'build/*.js' );
	$urls  = array();
	foreach ( (array) $files as $file ) {
		$name = basename( $file );
		if ( 'index.js' !== $name ) {
			$urls[] = FAMNB_PLUGIN_URL . 'build/' . $name;
		}
	}
	sort( $urls );
	return $urls;
}

/** window.famnbPreload for the app page: the workspace list, or '' when signed out. */
function famnb_app_preload_script() {
	if ( ! is_user_logged_in() ) {
		return '';
	}
	$list = famnb_api_get_workspaces();
	$data = $list instanceof WP_REST_Response ? $list->get_data() : array();
	return 'window.famnbPreload = ' . wp_json_encode( array( 'workspaces' => $data ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';';
}
