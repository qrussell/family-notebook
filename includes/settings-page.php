<?php
/**
 * Tabs for the settings page (Family Notebook in the admin menu): Overview, App, Notes and email,
 * Backup, Advanced. The page itself is famnb_render_admin_settings() in family-notebook.php.
 *
 * Every tab is in the page and only the current one shows. All plain settings are one form (one
 * settings group, so a setting missing from the form would be reset on save), and switching tabs
 * keeps what was typed. ?tab=<id> picks the tab, also without JavaScript; assets/js/admin-settings.js
 * switches without a reload and opens the tab that holds a link's #anchor.
 *
 * New settings: add a row to the tab it belongs to, inside #famnb-settings-form, and register it
 * in famnb_settings_group.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The tabs, in order: id => label. */
function famnb_settings_tabs() {
	return array(
		'overview' => __( 'Overview', 'family-notebook' ),
		'app'      => __( 'App', 'family-notebook' ),
		'notes'    => __( 'Notes and email', 'family-notebook' ),
		'backup'   => __( 'Backup', 'family-notebook' ),
		'advanced' => __( 'Advanced', 'family-notebook' ),
	);
}

/** Address of a tab, with an optional #anchor. */
function famnb_settings_url( $tab = 'overview', $anchor = '' ) {
	return admin_url( 'admin.php?page=family-notebook&tab=' . $tab ) . ( '' !== $anchor ? '#' . $anchor : '' );
}

/** The tab asked for in ?tab=, or Overview. */
function famnb_settings_current_tab() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks which tab shows.
	$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
	return isset( famnb_settings_tabs()[ $tab ] ) ? $tab : 'overview';
}

/** Attributes of a tab's part of the page; $tabs may name several (space separated). */
function famnb_settings_panel( $tabs, $current ) {
	printf( 'class="famnb-tab-panel" data-tab="%s"%s', esc_attr( $tabs ), in_array( $current, explode( ' ', $tabs ), true ) ? '' : ' hidden' );
}
