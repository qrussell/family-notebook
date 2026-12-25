<?php
/**
 * The notebook page in "App screen" layout: only the notebook, full width, with a small
 * link back to the site. Used by famnb_app_screen_template() instead of the theme's page
 * template. wp_head() and wp_footer() still run, so the app's scripts, the toolbar and
 * plugins that hook the page keep working. From Professional Notebook (1.3.2).
 *
 * @package Family_Notebook
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<?php wp_head(); ?>
<style id="famnb-app-screen-css">
	html, body.famnb-app-screen { margin: 0; padding: 0; background: #f1f5f9; }
	body.famnb-app-screen { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif; color: #0f172a; min-height: 100vh; }
	.famnb-screen-back { display: block; max-width: 1080px; margin: 0 auto; padding: 8px 20px; padding-left: max(20px, env(safe-area-inset-left)); font-size: 13px; line-height: 1.4; }
	.famnb-screen-back a { color: #475569; text-decoration: none; }
	.famnb-screen-back a:hover, .famnb-screen-back a:focus { color: #0284c7; text-decoration: underline; }
	.famnb-screen-main { max-width: 1080px; margin: 0 auto; padding: 0 0 max(24px, env(safe-area-inset-bottom)); }
	html.fn-standalone .famnb-screen-back, body.fn-is-standalone .famnb-screen-back { display: none; }
	@media (display-mode: standalone) { .famnb-screen-back { display: none; } }
	@media print { .famnb-screen-back { display: none; } }
</style>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<nav class="famnb-screen-back" aria-label="<?php esc_attr_e( 'Website', 'family-notebook' ); ?>">
	<a href="<?php echo esc_url( home_url( '/' ) ); ?>">&larr; <?php echo esc_html( get_bloginfo( 'name' ) ? get_bloginfo( 'name' ) : __( 'Website', 'family-notebook' ) ); ?></a>
</nav>
<main class="famnb-screen-main" id="famnb-screen">
	<?php echo do_shortcode( '[family_notebook_app]' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the shortcode escapes its own output. ?>
</main>
<?php wp_footer(); ?>
</body>
</html>
