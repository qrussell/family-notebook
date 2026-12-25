<?php
/**
 * Fired when the plugin is deleted/uninstalled.
 * This file cleans up all traces of the Family Notebook plugin.
 *
 * Names before 1.2 used the prefix "fn_"; they are removed too, in case a site
 * is deleted before its data was moved to the "famnb_" names.
 */

// SECURITY CHECK: If uninstall is not called directly from WordPress, exit immediately.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Frees this site's license on Cielo Cloud's license store and removes the saved
// license. Only in the GitHub/GitLab builds; the WordPress.org build has no SDK.
if ( file_exists( __DIR__ . '/cielo-license/cielo-license.php' ) ) {
	require_once __DIR__ . '/cielo-license/cielo-license.php';
	cielo_license_uninstall( 'family-notebook' );
}

/**
 * Multisite: each site has its own notebook (tables with the site's prefix, options), so the
 * steps below run for every site of the network.
 */
function famnb_uninstall_site() {
	global $wpdb;

	/**
	 * 0. KEEP THE DATA UNLESS THE ADMINISTRATOR ASKED FOR IT TO BE DELETED
	 * Deleting the plugin by mistake (or to reinstall it from a zip) must not wipe every
	 * family's notebook. Settings > "When the plugin is deleted" (option famnb_delete_data)
	 * turns the full cleanup below on. Without it only the scheduled jobs go.
	 */
	$famnb_jobs = array( 'famnb_daily_emails', 'famnb_media_cleanup', 'famnb_trash_purge', 'famnb_send_comment_alerts' );
	foreach ( $famnb_jobs as $famnb_hook ) {
		wp_unschedule_hook( $famnb_hook ); // All events of the hook, whatever their arguments.
	}
	if ( '1' !== (string) get_option( 'famnb_delete_data', '0' ) ) {
		return;
	}

	/**
	 * 1. CLEAN UP CUSTOM POST TYPES (Notes & Templates)
	 * Direct SQL instead of wp_delete_post(): a family notebook can hold thousands
	 * of notes, and deleting them one by one could time out.
	 */
	$famnb_post_types = array( 'famnb_note_page', 'famnb_template', 'famnb_media', 'fn_note_page', 'fn_template' );

	// Note history: WordPress revisions of the notes (post_type 'revision'), before the notes go.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time cleanup on uninstall.
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE post_id IN ( SELECT ID FROM {$wpdb->posts} WHERE post_type = 'revision' AND post_parent IN ( SELECT ID FROM {$wpdb->posts} WHERE post_type = %s ) )", 'famnb_note_page' ) );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time cleanup on uninstall.
	$famnb_revisions = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'revision' AND post_parent IN ( SELECT ID FROM {$wpdb->posts} WHERE post_type = %s )", 'famnb_note_page' ) );
	foreach ( array_map( 'intval', (array) $famnb_revisions ) as $famnb_revision ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time cleanup on uninstall.
		$wpdb->delete( $wpdb->posts, array( 'ID' => $famnb_revision ), array( '%d' ) );
	}

	foreach ( $famnb_post_types as $famnb_post_type ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time cleanup on uninstall.
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->postmeta} WHERE post_id IN ( SELECT ID FROM {$wpdb->posts} WHERE post_type = %s )",
				$famnb_post_type
			)
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time cleanup on uninstall.
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->posts} WHERE post_type = %s",
				$famnb_post_type
			)
		);
	}

	/**
	 * 1b. NOTE COMMENTS (comment type famnb_comment, stored on the notes deleted above)
	 */
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time cleanup on uninstall.
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->commentmeta} WHERE comment_id IN ( SELECT comment_ID FROM {$wpdb->comments} WHERE comment_type = %s )", 'famnb_comment' ) );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time cleanup on uninstall.
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->comments} WHERE comment_type = %s", 'famnb_comment' ) );

	/**
	 * 2. DROP CUSTOM DATABASE TABLES (Workspaces and Roles)
	 */
	foreach ( array( 'famnb_workspaces', 'famnb_workspace_members', 'fn_workspaces', 'fn_workspace_members' ) as $famnb_table ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Removing the plugin's own tables on uninstall.
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . $famnb_table ) );
	}

	/**
	 * 3. DELETE PLUGIN OPTIONS
	 */
	foreach ( array( 'app_login_url', 'starter_workspace_id', 'offline_mode', 'offline_notice', 'toolbar_roles', 'app_name', 'app_icon_id', 'email_alerts', 'join_roles', 'media_quota_mb', 'media_file_mb', 'disabled_blocks', 'trashed_workspaces', 'delete_data', 'invites', 'page_layout', 'schema_version', 'mail_failed', 'calendar_feed', 'email_link', 'web_push', 'push_vapid' ) as $famnb_option ) {
		delete_option( 'famnb_' . $famnb_option );
		delete_option( 'fn_' . $famnb_option );
	}
	delete_option( 'famnb_data_version' );
	// Workspace cards: one option per workspace.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time cleanup on uninstall.
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'famnb_ws_card_' ) . '%' ) );
	delete_option( 'famnb_migration_lock' );

	/**
	 * 4. EMAIL ALERT SETTINGS (the scheduled jobs went in step 0)
	 */
	foreach ( array( 'famnb_email_prefs', 'famnb_reminders_sent', 'famnb_digest_sent', 'famnb_delete_token', 'famnb_calendar_token', 'famnb_signin_link', 'famnb_push_subs' ) as $famnb_meta_key ) {
		delete_metadata( 'user', 0, $famnb_meta_key, '', true );
	}

	/**
	 * 5. PRIVATE PHOTOS AND FILES (uploads/family-notebook)
	 */
	require_once ABSPATH . 'wp-admin/includes/file.php';
	if ( WP_Filesystem() ) {
		global $wp_filesystem;
		$famnb_uploads = wp_upload_dir( null, false );
		$wp_filesystem->rmdir( trailingslashit( $famnb_uploads['basedir'] ) . 'family-notebook', true );
	}
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $famnb_site_id ) {
		switch_to_blog( (int) $famnb_site_id );
		famnb_uninstall_site();
		restore_current_blog();
	}
} else {
	famnb_uninstall_site();
}
