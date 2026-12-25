<?php
/**
 * Site Health checks and the settings page's Health check box (1.3.2, from Professional Notebook).
 *
 * Under Tools > Site Health:
 * - A page shows the notebook, and App Login URL points at it.
 * - Email: invitations and alerts need working email. A failed wp_mail() is remembered (option
 *   famnb_mail_failed: time and error) and shown as critical for 7 days.
 * - Scheduled jobs: daily emails, trash and file cleanup run on WP-Cron. A job more than
 *   2 hours late means WP-Cron isn't running.
 *
 * The settings page shows the same three results, with a Send test email button.
 *
 * @package Family_Notebook
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Remember the last email WordPress could not send. */
add_action( 'wp_mail_failed', 'famnb_remember_mail_failure' );
function famnb_remember_mail_failure( $error ) {
	$message = is_wp_error( $error ) ? $error->get_error_message() : '';
	update_option( 'famnb_mail_failed', array( 'at' => time(), 'error' => mb_substr( sanitize_text_field( $message ), 0, 300 ) ), false );
}

add_filter( 'site_status_tests', 'famnb_site_health_tests' );
function famnb_site_health_tests( $tests ) {
	$tests['direct']['famnb_page'] = array( 'label' => __( 'A page shows the notebook', 'family-notebook' ), 'test' => 'famnb_site_health_page' );
	$tests['direct']['famnb_mail'] = array( 'label' => __( 'Family Notebook can send email', 'family-notebook' ), 'test' => 'famnb_site_health_mail' );
	$tests['direct']['famnb_cron'] = array( 'label' => __( 'Family Notebook scheduled jobs run', 'family-notebook' ), 'test' => 'famnb_site_health_cron' );
	return $tests;
}

function famnb_site_health_result( $test, $label, $description ) {
	return array(
		'label'       => $label,
		'status'      => 'good',
		'badge'       => array( 'label' => __( 'Family Notebook', 'family-notebook' ), 'color' => 'blue' ),
		'description' => '<p>' . $description . '</p>',
		'test'        => $test,
	);
}

function famnb_site_health_page() {
	$page = famnb_find_app_page();
	if ( ! $page ) {
		$result           = famnb_site_health_result( 'famnb_page', __( 'No page shows the notebook yet', 'family-notebook' ), esc_html__( 'People open the notebook on a page of this site. Create that page in the Family Notebook settings.', 'family-notebook' ) );
		$result['status'] = 'critical';
		return $result;
	}
	$link  = '<a href="' . esc_url( get_permalink( $page ) ) . '">' . esc_html( get_permalink( $page ) ) . '</a>';
	$login = (string) get_option( 'famnb_app_login_url', '' );
	if ( '' !== $login && famnb_app_page_url_key( $login ) !== famnb_app_page_url_key( get_permalink( $page ) ) && famnb_app_page_url_key( $login ) !== famnb_app_page_url_key( home_url() ) ) {
		/* translators: 1: address of the notebook page, 2: the App Login URL setting */
		$result           = famnb_site_health_result( 'famnb_page', __( 'Emails link to a different page than the notebook\'s', 'family-notebook' ), sprintf( esc_html__( 'The notebook is on %1$s, but App Login URL is %2$s. Sign-in links and invitations may not reach the notebook.', 'family-notebook' ), $link, esc_html( $login ) ) );
		$result['status'] = 'recommended';
		return $result;
	}
	/* translators: %s: address of the notebook page */
	return famnb_site_health_result( 'famnb_page', __( 'A page shows the notebook', 'family-notebook' ), sprintf( esc_html__( 'People open the notebook at %s.', 'family-notebook' ), $link ) );
}

/** The last failed email if it was in the last 7 days, else null. */
function famnb_recent_mail_failure() {
	$fail = get_option( 'famnb_mail_failed', array() );
	return is_array( $fail ) && ! empty( $fail['at'] ) && (int) $fail['at'] > time() - 7 * DAY_IN_SECONDS ? $fail : null;
}

function famnb_site_health_mail() {
	$fail = famnb_recent_mail_failure();
	if ( ! $fail ) {
		return famnb_site_health_result( 'famnb_mail', __( 'Family Notebook can send email', 'family-notebook' ), esc_html__( 'Invitations and email alerts are sent by email. No email has failed in the last 7 days.', 'family-notebook' ) );
	}
	$result           = famnb_site_health_result(
		'famnb_mail',
		__( 'Family Notebook emails are not being sent', 'family-notebook' ),
		esc_html(
			sprintf(
				/* translators: 1: date and time, 2: error message from WordPress */
				__( 'An email could not be sent on %1$s (%2$s). Invitations still show their link so you can send it yourself, but nobody gets alerts. Set up an SMTP plugin or your host\'s mail settings, then send a test email from the Family Notebook settings.', 'family-notebook' ),
				wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $fail['at'] ),
				'' !== (string) ( $fail['error'] ?? '' ) ? $fail['error'] : __( 'no reason given', 'family-notebook' )
			)
		)
	);
	$result['status'] = 'critical';
	return $result;
}

/** Notebook jobs more than 2 hours late, as [ hook => seconds late ]. */
function famnb_late_jobs( $now = null ) {
	$now  = $now ? (int) $now : time();
	$late = array();
	foreach ( array( 'famnb_daily_emails', 'famnb_media_cleanup', 'famnb_trash_purge' ) as $hook ) {
		$next = wp_next_scheduled( $hook );
		if ( $next && $next < $now - 2 * HOUR_IN_SECONDS ) {
			$late[ $hook ] = $now - $next;
		}
	}
	return $late;
}

function famnb_site_health_cron() {
	$late = famnb_late_jobs();
	if ( ! $late ) {
		return famnb_site_health_result( 'famnb_cron', __( 'Family Notebook scheduled jobs run', 'family-notebook' ), esc_html__( 'Daily reminders and summaries, the trash and the cleanup of unused files run on time through WP-Cron.', 'family-notebook' ) );
	}
	$hours            = (int) floor( max( $late ) / HOUR_IN_SECONDS );
	$result           = famnb_site_health_result(
		'famnb_cron',
		__( 'Family Notebook scheduled jobs are late', 'family-notebook' ),
		esc_html(
			sprintf(
				/* translators: %d: number of hours */
				_n( 'A notebook job is %d hour late, so reminders, summaries and the trash may not run.', 'A notebook job is %d hours late, so reminders, summaries and the trash may not run.', $hours, 'family-notebook' ),
				$hours
			)
		) . ' ' . esc_html(
			defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON
				? __( 'WP-Cron is turned off (DISABLE_WP_CRON) and no server cron seems to call wp-cron.php. Ask your host to add one every 5 to 15 minutes.', 'family-notebook' )
				: __( 'WP-Cron only runs when someone visits the site. On quiet sites, ask your host for a server cron that calls wp-cron.php every 5 to 15 minutes.', 'family-notebook' )
		)
	);
	$result['status'] = 'recommended';
	return $result;
}

/** The Health check box on the settings page: the three checks and Send test email. */
function famnb_render_health_box() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks the notice to show after a redirect.
	$sent   = isset( $_GET['famnb_test_mail'] ) ? sanitize_key( wp_unslash( $_GET['famnb_test_mail'] ) ) : '';
	$checks = array( famnb_site_health_page(), famnb_site_health_mail(), famnb_site_health_cron() );
	$icons  = array( 'good' => '✅', 'recommended' => '⚠️', 'critical' => '❌' );
	?>
	<div class="card" id="famnb-health-box" style="max-width: 760px; margin: 20px 0;">
		<h2 class="title"><?php esc_html_e( 'Health check', 'family-notebook' ); ?></h2>
		<?php if ( 'sent' === $sent ) : ?>
			<div class="notice notice-success inline"><p><?php esc_html_e( 'Test email sent. Check your inbox (and spam folder).', 'family-notebook' ); ?></p></div>
		<?php elseif ( 'failed' === $sent ) : ?>
			<div class="notice notice-error inline"><p><?php esc_html_e( 'The test email could not be sent. See Email below.', 'family-notebook' ); ?></p></div>
		<?php endif; ?>
		<ul class="famnb-health-list" style="margin: 0 0 12px;">
			<?php foreach ( $checks as $check ) : ?>
				<li class="famnb-health-<?php echo esc_attr( $check['status'] ); ?>" style="margin: 0 0 10px;">
					<strong><span aria-hidden="true"><?php echo esc_html( $icons[ $check['status'] ] ?? '' ); ?></span> <?php echo esc_html( $check['label'] ); ?></strong>
					<?php echo wp_kses( $check['description'], array( 'p' => array( 'style' => array() ), 'a' => array( 'href' => array() ) ) ); ?>
				</li>
			<?php endforeach; ?>
		</ul>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display: inline;">
			<input type="hidden" name="action" value="famnb_test_mail" />
			<?php wp_nonce_field( 'famnb_test_mail', 'famnb_test_mail_nonce' ); ?>
			<?php
			/* translators: %s: the administrator's email address */
			submit_button( sprintf( __( 'Send a test email to %s', 'family-notebook' ), wp_get_current_user()->user_email ), 'secondary', 'submit', false );
			?>
		</form>
		<a href="<?php echo esc_url( admin_url( 'site-health.php' ) ); ?>" style="margin-left: 10px;"><?php esc_html_e( 'Open Site Health', 'family-notebook' ); ?></a>
	</div>
	<?php
}

add_action( 'admin_post_famnb_test_mail', 'famnb_handle_test_mail' );
function famnb_handle_test_mail() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to do this.', 'family-notebook' ), 403 );
	}
	check_admin_referer( 'famnb_test_mail', 'famnb_test_mail_nonce' );
	$to = wp_get_current_user()->user_email;
	/* translators: %s: app name */
	$ok = wp_mail( $to, sprintf( __( 'Test email from %s', 'family-notebook' ), famnb_app_name() ), __( 'This is a test from the Family Notebook settings. If you can read it, your site can send invitations and email alerts.', 'family-notebook' ) );
	if ( $ok ) {
		delete_option( 'famnb_mail_failed' );
	} elseif ( ! famnb_recent_mail_failure() ) {
		// Refused before sending (a plugin on pre_wp_mail), so wp_mail_failed did not run.
		famnb_remember_mail_failure( new WP_Error( 'famnb_test_mail', __( 'WordPress did not send the test email.', 'family-notebook' ) ) );
	}
	wp_safe_redirect( add_query_arg( 'famnb_test_mail', $ok ? 'sent' : 'failed', admin_url( 'admin.php?page=family-notebook' ) ) . '#famnb-health-box' );
	exit;
}
