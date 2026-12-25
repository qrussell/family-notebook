<?php
/**
 * The notebook page: the WordPress page that shows the app through the
 * [family_notebook_app] shortcode.
 *
 * The settings page shows which page that is, and when there is none a
 * "Create the notebook page" button makes one and fills in App Login URL
 * (option famnb_app_login_url). The Plugins screen reminds administrators
 * until a published page has the shortcode.
 *
 * From Professional Notebook (1.3.2).
 *
 * @package Family_Notebook
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The published page that shows the notebook, or null. Prefers the page at the
 * App Login URL when several pages have the shortcode.
 *
 * @return WP_Post|null
 */
function famnb_find_app_page() {
	$saved = (string) get_option( 'famnb_app_login_url', '' );
	if ( '' !== $saved ) {
		$id = url_to_postid( $saved );
		if ( $id ) {
			$post = get_post( $id );
			if ( $post && 'publish' === $post->post_status && has_shortcode( $post->post_content, 'family_notebook_app' ) ) {
				return $post;
			}
		}
	}
	$pages = get_posts(
		array(
			'post_type'        => 'page',
			'post_status'      => 'publish',
			's'                => 'family_notebook_app',
			'numberposts'      => 20,
			'orderby'          => 'ID',
			'order'            => 'ASC',
			'suppress_filters' => true,
		)
	);
	foreach ( $pages as $page ) {
		if ( has_shortcode( $page->post_content, 'family_notebook_app' ) ) {
			return $page;
		}
	}
	return null;
}

/** Normalised URL for comparing App Login URL with a page's address. */
function famnb_app_page_url_key( $url ) {
	return untrailingslashit( preg_replace( '#^https?://#', '', strtolower( (string) $url ) ) );
}

/** The "Notebook page" box at the top of the settings page. */
function famnb_render_app_page_box() {
	$page = famnb_find_app_page();
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks which notice to show after a redirect.
	$notice = isset( $_GET['famnb_page'] ) ? sanitize_key( wp_unslash( $_GET['famnb_page'] ) ) : '';
	?>
	<div class="card" id="famnb-app-page-box" style="max-width: 760px; margin: 20px 0;">
		<h2 class="title"><?php esc_html_e( 'Notebook page', 'family-notebook' ); ?></h2>
		<?php if ( 'created' === $notice && $page ) : ?>
			<div class="notice notice-success inline"><p><?php esc_html_e( 'Notebook page created and App Login URL saved.', 'family-notebook' ); ?></p></div>
		<?php elseif ( 'layout' === $notice ) : ?>
			<div class="notice notice-success inline"><p><?php esc_html_e( 'Page layout saved.', 'family-notebook' ); ?></p></div>
		<?php elseif ( 'used' === $notice ) : ?>
			<div class="notice notice-success inline"><p><?php esc_html_e( 'App Login URL saved.', 'family-notebook' ); ?></p></div>
		<?php endif; ?>
		<?php if ( $page ) : ?>
			<p>
				<?php
				echo wp_kses(
					sprintf(
						/* translators: %s: link to the page that shows the notebook */
						__( 'The notebook is shown on %s. Send people to this page to sign in.', 'family-notebook' ),
						'<a href="' . esc_url( get_permalink( $page ) ) . '">' . esc_html( get_the_title( $page ) ? get_the_title( $page ) : get_permalink( $page ) ) . '</a>'
					),
					array( 'a' => array( 'href' => array() ) )
				);
				?>
				<a href="<?php echo esc_url( (string) get_edit_post_link( $page->ID ) ); ?>"><?php esc_html_e( 'Edit page', 'family-notebook' ); ?></a>
			</p>
			<?php if ( famnb_app_page_url_key( get_option( 'famnb_app_login_url', '' ) ) !== famnb_app_page_url_key( get_permalink( $page ) ) ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="famnb_app_page" />
					<input type="hidden" name="do" value="use" />
					<?php wp_nonce_field( 'famnb_app_page', 'famnb_page_nonce' ); ?>
					<p><?php esc_html_e( 'App Login URL below points somewhere else, so emails and sign-in links may not reach this page.', 'family-notebook' ); ?></p>
					<?php submit_button( __( 'Use this page as App Login URL', 'family-notebook' ), 'secondary', 'submit', false ); ?>
				</form>
			<?php endif; ?>
		<?php else : ?>
			<p><?php esc_html_e( 'The notebook needs a page on your site. Create one here, or add the shortcode below to any page and paste that page\'s address into App Login URL.', 'family-notebook' ); ?></p>
			<p><code>[family_notebook_app]</code></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="famnb_app_page" />
				<input type="hidden" name="do" value="create" />
				<?php wp_nonce_field( 'famnb_app_page', 'famnb_page_nonce' ); ?>
				<?php submit_button( __( 'Create the notebook page', 'family-notebook' ), 'primary', 'submit', false ); ?>
			</form>
		<?php endif; ?>
		<hr />
		<?php famnb_render_page_layout_form(); ?>
	</div>
	<?php
}

add_action( 'admin_post_famnb_app_page', 'famnb_handle_app_page' );
/** Creates the notebook page, or points App Login URL at the one there is. */
function famnb_handle_app_page() {
	if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'publish_pages' ) ) {
		wp_die( esc_html__( 'You do not have permission to do this.', 'family-notebook' ), 403 );
	}
	check_admin_referer( 'famnb_app_page', 'famnb_page_nonce' );
	$do   = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
	$page = famnb_find_app_page();
	$back = admin_url( 'admin.php?page=family-notebook' );

	if ( 'layout' === $do ) {
		$layout = isset( $_POST['famnb_page_layout'] ) ? sanitize_key( wp_unslash( $_POST['famnb_page_layout'] ) ) : '';
		if ( in_array( $layout, array( 'app', 'theme' ), true ) ) {
			update_option( 'famnb_page_layout', $layout );
		}
		wp_safe_redirect( add_query_arg( 'famnb_page', 'layout', $back ) . '#famnb-app-page-box' );
		exit;
	}

	if ( 'create' === $do && ! $page ) {
		$title = famnb_app_name();
		$id    = wp_insert_post(
			array(
				'post_type'      => 'page',
				'post_status'    => 'publish',
				'post_title'     => $title,
				'post_content'   => "<!-- wp:shortcode -->\n[family_notebook_app]\n<!-- /wp:shortcode -->",
				'comment_status' => 'closed',
				'ping_status'    => 'closed',
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			wp_die( esc_html( $id->get_error_message() ) );
		}
		update_option( 'famnb_app_login_url', esc_url_raw( get_permalink( $id ) ) );
		wp_safe_redirect( add_query_arg( 'famnb_page', 'created', $back ) );
		exit;
	}
	if ( $page ) {
		update_option( 'famnb_app_login_url', esc_url_raw( get_permalink( $page ) ) );
		wp_safe_redirect( add_query_arg( 'famnb_page', 'used', $back ) );
		exit;
	}
	wp_safe_redirect( $back );
	exit;
}

add_action( 'admin_notices', 'famnb_app_page_notice' );
/** Reminds administrators on the Plugins screen until a page shows the notebook. */
function famnb_app_page_notice() {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $screen || 'plugins' !== $screen->id || ! current_user_can( 'manage_options' ) || famnb_find_app_page() ) {
		return;
	}
	printf(
		'<div class="notice notice-info"><p>%s <a href="%s">%s</a></p></div>',
		esc_html__( 'Family Notebook is active. Add it to a page so people can open it.', 'family-notebook' ),
		esc_url( admin_url( 'admin.php?page=family-notebook#famnb-app-page-box' ) ),
		esc_html__( 'Create the notebook page', 'family-notebook' )
	);
}

/**
 * How the notebook page is laid out: 'app' shows only the notebook, full width, with a small
 * link back to the site (no theme header, page title or footer); 'theme' keeps the theme's
 * page around it. New sites start with 'app'; sites that already had a notebook page when
 * this setting arrived (1.3.2) keep 'theme' until someone switches.
 *
 * @return string 'app' or 'theme'.
 */
function famnb_page_layout() {
	$layout = get_option( 'famnb_page_layout', '' );
	if ( 'app' !== $layout && 'theme' !== $layout ) {
		$layout = '' !== (string) get_option( 'famnb_app_login_url', '' ) && famnb_find_app_page() ? 'theme' : 'app';
		update_option( 'famnb_page_layout', $layout );
	}
	/**
	 * Filters the notebook page layout.
	 *
	 * @param string $layout 'app' or 'theme'.
	 */
	$layout = apply_filters( 'famnb_page_layout', $layout );
	return 'theme' === $layout ? 'theme' : 'app';
}

/** Whether this request shows the notebook on the plugin's own screen. */
function famnb_uses_app_screen() {
	return famnb_is_app_page() && ! famnb_in_page_builder() && ( 'app' === famnb_page_layout() || famnb_is_installed_view() );
}

add_filter( 'template_include', 'famnb_app_screen_template', 99 );
/** Serves the notebook page with the plugin's own screen when the layout is 'app' (or for the installed app). */
function famnb_app_screen_template( $template ) {
	return famnb_uses_app_screen() ? FAMNB_PLUGIN_DIR . 'includes/app-screen.php' : $template;
}

add_filter( 'body_class', 'famnb_app_screen_body_class' );
function famnb_app_screen_body_class( $classes ) {
	if ( famnb_uses_app_screen() ) {
		$classes[] = 'famnb-app-screen';
	}
	return $classes;
}

/** The layout choice in the Notebook page box. */
function famnb_render_page_layout_form() {
	$layout = famnb_page_layout();
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="famnb-page-layout">
		<input type="hidden" name="action" value="famnb_app_page" />
		<input type="hidden" name="do" value="layout" />
		<?php wp_nonce_field( 'famnb_app_page', 'famnb_page_nonce' ); ?>
		<fieldset>
			<legend style="font-weight: 600; margin-bottom: 6px;"><?php esc_html_e( 'Page layout', 'family-notebook' ); ?></legend>
			<label style="display: block; margin-bottom: 6px;">
				<input type="radio" name="famnb_page_layout" value="app" <?php checked( 'app', $layout ); ?> />
				<?php esc_html_e( 'App screen (recommended): only the notebook, full width, with a small link back to your site', 'family-notebook' ); ?>
			</label>
			<label style="display: block; margin-bottom: 6px;">
				<input type="radio" name="famnb_page_layout" value="theme" <?php checked( 'theme', $layout ); ?> />
				<?php esc_html_e( 'Inside my theme: your site\'s menu, page title and footer around the notebook (the installed app still shows only the notebook)', 'family-notebook' ); ?>
			</label>
		</fieldset>
		<?php submit_button( __( 'Save layout', 'family-notebook' ), 'secondary', 'submit', false ); ?>
	</form>
	<?php
}
