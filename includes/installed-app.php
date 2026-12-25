<?php
/**
 * The installed app (Add to Home Screen, Install App): it opens the notebook page on the
 * plugin's own screen, never the website around it, whatever Page layout the site uses in
 * a browser. From Professional Notebook (1.3.2).
 *
 * - The manifest's start address is the notebook page with ?famnb_app=1. That parameter
 *   makes the server use includes/app-screen.php and leave out the WordPress toolbar.
 * - A small script at the top of the page marks the installed app (html.fn-standalone) and,
 *   when an installed app opens the page inside the theme (an install from before 1.3.2, a
 *   link without the parameter), moves it to the app screen.
 *
 * @package Family_Notebook
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Whether this request asks for the installed app's screen. */
function famnb_is_installed_view() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks the page's layout.
	return ! empty( $_GET['famnb_app'] );
}

/** The page the installed app opens: the published page with the notebook, else App Login URL. */
function famnb_installed_app_page_url() {
	$page = famnb_find_app_page();
	return $page ? (string) get_permalink( $page ) : famnb_app_url();
}

/** What /fn-manifest.json answers. */
function famnb_manifest() {
	$url   = famnb_installed_app_page_url();
	$scope = (string) wp_parse_url( $url, PHP_URL_PATH );
	return array(
		'id'               => 'family-notebook-app-v1',
		'name'             => famnb_app_name(),
		'short_name'       => famnb_app_short_name(),
		'start_url'        => add_query_arg( 'famnb_app', '1', $url ),
		'scope'            => '' !== $scope ? $scope : '/',
		'display'          => 'standalone',
		'background_color' => '#f1f5f9',
		'theme_color'      => '#0f172a',
		'icons'            => array_map(
			function ( $size ) {
				$icon = famnb_app_icon( $size );
				return array(
					'src'   => $icon[0],
					'sizes' => $icon[1] . 'x' . $icon[2],
					'type'  => $icon[3],
				);
			},
			array( 192, 512 )
		),
	);
}

add_action( 'wp_head', 'famnb_installed_app_head', 0 );
/** The manifest, the status bar colour and the script that recognises the installed app. */
function famnb_installed_app_head() {
	if ( ! famnb_is_app_page() || famnb_in_page_builder() ) {
		return;
	}
	$move = 'theme' === famnb_page_layout() && ! famnb_is_installed_view();
	wp_print_inline_script_tag(
		"(function () {
	if (!(navigator.standalone || (window.matchMedia && matchMedia('(display-mode: standalone)').matches))) return;
	document.documentElement.classList.add('fn-standalone');
	if (" . ( $move ? 'true' : 'false' ) . " && !/[?&]famnb_app=/.test(location.search)) {
		location.replace(location.pathname + location.search + (location.search ? '&' : '?') + 'famnb_app=1' + location.hash);
	}
})();"
	);
	echo '<link rel="manifest" href="' . esc_url( home_url( '/fn-manifest.json' ) ) . '">' . "\n";
	echo '<meta name="theme-color" content="#0f172a">' . "\n";
}
