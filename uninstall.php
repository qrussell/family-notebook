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

global $wpdb;

/**
 * 1. CLEAN UP CUSTOM POST TYPES (Notes & Templates)
 * Direct SQL instead of wp_delete_post(): a family notebook can hold thousands
 * of notes, and deleting them one by one could time out.
 */
$famnb_post_types = array( 'famnb_note_page', 'famnb_template', 'famnb_media', 'fn_note_page', 'fn_template' );

foreach ( $famnb_post_types as $famnb_post_type ) {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time cleanup on uninstall.
	$wpdb->query(
		$wpdb->prepare(
			"DELETE pm FROM {$wpdb->postmeta} pm
			 INNER JOIN {$wpdb->posts} p ON pm.post_id = p.ID
			 WHERE p.post_type = %s",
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
$wpdb->query( $wpdb->prepare( "DELETE cm FROM {$wpdb->commentmeta} cm INNER JOIN {$wpdb->comments} c ON cm.comment_id = c.comment_ID WHERE c.comment_type = %s", 'famnb_comment' ) );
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
foreach ( array( 'app_login_url', 'starter_workspace_id', 'offline_mode', 'offline_notice', 'toolbar_roles', 'app_name', 'app_icon_id', 'email_alerts', 'join_roles', 'media_quota_mb', 'media_file_mb', 'disabled_blocks' ) as $famnb_option ) {
	delete_option( 'famnb_' . $famnb_option );
	delete_option( 'fn_' . $famnb_option );
}
delete_option( 'famnb_data_version' );
// Workspace cards: one option per workspace.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time cleanup on uninstall.
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'famnb_ws_card_' ) . '%' ) );
delete_option( 'famnb_migration_lock' );

/**
 * 4. EMAIL ALERT SETTINGS AND THE DAILY EMAIL JOB
 */
foreach ( array( 'famnb_email_prefs', 'famnb_reminders_sent', 'famnb_digest_sent' ) as $famnb_meta_key ) {
	delete_metadata( 'user', 0, $famnb_meta_key, '', true );
}
wp_clear_scheduled_hook( 'famnb_daily_emails' );
wp_clear_scheduled_hook( 'famnb_media_cleanup' );

/**
 * 5. PRIVATE PHOTOS AND FILES (uploads/family-notebook)
 */
require_once ABSPATH . 'wp-admin/includes/file.php';
if ( WP_Filesystem() ) {
	global $wp_filesystem;
	$famnb_uploads = wp_upload_dir( null, false );
	$wp_filesystem->rmdir( trailingslashit( $famnb_uploads['basedir'] ) . 'family-notebook', true );
}
