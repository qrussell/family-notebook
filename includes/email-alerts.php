<?php
/**
 * Email alerts: mentions, comments on notes you take part in, date reminders
 * and an optional weekly digest. Each person chooses which they get; a site
 * admin can turn all of them off. Mail goes through wp_mail() from the
 * site's own server, only to members of the workspace.
 *
 * @package FamilyNotebook
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'FAMNB_PREFS_META', 'famnb_email_prefs' );

/** Site switch (Settings > Family Notebook). On by default. */
function famnb_email_alerts_enabled() {
	return '0' !== get_option( 'famnb_email_alerts', '1' );
}

/** Kinds of alert and whether each is on when a person has not chosen. */
function famnb_email_pref_defaults() {
	return array(
		'mentions'  => true,
		'comments'  => true,
		'reminders' => true,
		'digest'    => false,
	);
}

/** A person's alert choices. */
function famnb_get_email_prefs( $user_id ) {
	$saved = get_user_meta( $user_id, FAMNB_PREFS_META, true );
	$out   = famnb_email_pref_defaults();
	foreach ( $out as $k => $v ) {
		if ( is_array( $saved ) && array_key_exists( $k, $saved ) ) {
			$out[ $k ] = (bool) $saved[ $k ];
		}
	}
	return $out;
}

/** Whether a person wants one kind of alert (and the site sends any). */
function famnb_wants_email( $user_id, $kind ) {
	if ( ! famnb_email_alerts_enabled() ) {
		return false;
	}
	$prefs = famnb_get_email_prefs( $user_id );
	return ! empty( $prefs[ $kind ] );
}

/** GET /me/email-prefs */
function famnb_api_get_email_prefs() {
	return rest_ensure_response(
		array(
			'enabled' => famnb_email_alerts_enabled(),
			'prefs'   => famnb_get_email_prefs( get_current_user_id() ),
		)
	);
}

/** PUT /me/email-prefs { mentions, comments, reminders, digest } */
function famnb_api_save_email_prefs( $request ) {
	$params = $request->get_json_params();
	$prefs  = famnb_get_email_prefs( get_current_user_id() );
	foreach ( array_keys( $prefs ) as $k ) {
		if ( is_array( $params ) && array_key_exists( $k, $params ) ) {
			$prefs[ $k ] = rest_sanitize_boolean( $params[ $k ] );
		}
	}
	update_user_meta( get_current_user_id(), FAMNB_PREFS_META, $prefs );
	return famnb_api_get_email_prefs();
}

/** Link that opens a note in the app. */
function famnb_note_app_url( $note_id ) {
	$ws     = famnb_get_note_workspace_id( $note_id );
	$folder = (int) get_post_field( 'post_parent', $note_id );
	return famnb_app_url() . '#/w/' . $ws . '/f/' . $folder . '/n/' . (int) $note_id;
}

/** The app page address. */
function famnb_app_url() {
	$url = (string) get_option( 'famnb_app_login_url', '' );
	// Not set, or the site's front page (what the settings form used to fill in): use the page
	// that really shows the notebook when there is one.
	if ( '' === $url || in_array( famnb_app_page_url_key( $url ), array( famnb_app_page_url_key( home_url() ), famnb_app_page_url_key( site_url() ) ), true ) ) {
		$page = famnb_find_app_page();
		if ( $page ) {
			return (string) get_permalink( $page );
		}
	}
	return '' !== $url ? $url : site_url();
}

/** Workspace name by id. */
function famnb_workspace_name( $ws_id ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.
	return (string) $wpdb->get_var( $wpdb->prepare( "SELECT workspace_name FROM {$wpdb->prefix}famnb_workspaces WHERE id = %d", $ws_id ) );
}

/**
 * Send one alert email.
 *
 * @param WP_User $user      Recipient.
 * @param string  $subject   Plain-text subject.
 * @param string  $body_html Body HTML, already escaped.
 * @param string  $button    Button label.
 * @param string  $url       Button link.
 * @param string  $kind      mention, comment, reminders or digest (for famnb_alert_sent).
 * @param string  $text      A short plain-text version (for notifications on devices).
 * @return bool
 */
function famnb_send_alert_email( $user, $subject, $body_html, $button = '', $url = '', $kind = '', $text = '' ) {
	if ( ! $user ) {
		return false;
	}
	if ( $kind ) {
		/**
		 * An alert is going out to this person (web-push.php also sends it to their devices).
		 *
		 * @param WP_User $user    Recipient.
		 * @param string  $subject Plain-text subject.
		 * @param string  $url     Where it leads in the app.
		 * @param string  $text    Short plain text.
		 * @param string  $kind    mention, comment, reminders or digest.
		 */
		do_action( 'famnb_alert_sent', $user, $subject, $url, $text, $kind );
	}
	if ( ! is_email( $user->user_email ) ) {
		return false;
	}
	$app    = function_exists( 'famnb_app_name' ) ? famnb_app_name() : __( 'Family Notebook', 'family-notebook' );
	$button = $button && $url ? "<p style='margin:24px 0'><a href='" . esc_url( $url ) . "' style='background:#0284c7;color:#fff;padding:10px 20px;text-decoration:none;border-radius:6px;display:inline-block'>" . esc_html( $button ) . '</a></p>' : '';
	/* translators: %s: app name */
	$footer  = sprintf( esc_html__( 'You get this email because of your alert settings in %s. To change them, open the app and choose Email Alerts in the workspace menu.', 'family-notebook' ), esc_html( $app ) );
	$message = "<html><body style='font-family:-apple-system,Segoe UI,Roboto,sans-serif;color:#0f172a;line-height:1.5;max-width:560px'>" . $body_html . $button
		. "<p style='color:#64748b;font-size:13px;border-top:1px solid #e2e8f0;padding-top:12px;margin-top:28px'>" . $footer . '</p></body></html>';
	add_filter( 'wp_mail_content_type', 'famnb_set_html_mail_content_type' );
	$sent = wp_mail( $user->user_email, '[' . $app . '] ' . $subject, $message );
	remove_filter( 'wp_mail_content_type', 'famnb_set_html_mail_content_type' );
	return $sent;
}

/* -------------------------------------------------------------------------
 * Comment and mention alerts (sent by WP-Cron right after the comment)
 * ---------------------------------------------------------------------- */

add_action( 'famnb_comment_added', 'famnb_queue_comment_alerts', 10, 3 );
function famnb_queue_comment_alerts( $comment, $ws, $mentions ) {
	if ( famnb_email_alerts_enabled() ) {
		wp_schedule_single_event( time(), 'famnb_send_comment_alerts', array( (int) $comment->comment_ID, array_map( 'intval', $mentions ), true ) );
	}
}

add_action( 'famnb_comment_mentions_added', 'famnb_queue_mention_alerts', 10, 3 );
function famnb_queue_mention_alerts( $comment, $ws, $mentions ) {
	if ( famnb_email_alerts_enabled() ) {
		wp_schedule_single_event( time(), 'famnb_send_comment_alerts', array( (int) $comment->comment_ID, array_map( 'intval', $mentions ), false ) );
	}
}

/**
 * Who should hear about a comment: [ user id => 'mention' | 'comment' ].
 *
 * @param WP_Comment $c           The comment.
 * @param int[]      $mentions    Mentioned user ids.
 * @param bool       $with_thread Also people taking part in the note.
 * @return array
 */
function famnb_comment_alert_recipients( $c, $mentions, $with_thread ) {
	$note_id = (int) $c->comment_post_ID;
	$ws      = famnb_get_note_workspace_id( $note_id );
	$members = famnb_workspace_member_names( $ws );
	$author  = (int) $c->user_id;
	$out     = array();
	foreach ( $mentions as $uid ) {
		if ( $uid !== $author && isset( $members[ $uid ] ) && famnb_wants_email( $uid, 'mentions' ) ) {
			$out[ $uid ] = 'mention';
		}
	}
	if ( $with_thread ) {
		$people = array( (int) get_post_field( 'post_author', $note_id ) );
		foreach ( get_comments(
			array(
				'post_id'        => $note_id,
				'type'           => FAMNB_COMMENT_TYPE,
				'fields'         => 'ids',
				'number'         => 200,
				'famnb_comments' => true,
			)
		) as $cid ) {
			$people[] = (int) get_comment( $cid )->user_id;
		}
		foreach ( array_unique( $people ) as $uid ) {
			if ( $uid && $uid !== $author && ! isset( $out[ $uid ] ) && isset( $members[ $uid ] ) && famnb_wants_email( $uid, 'comments' ) ) {
				$out[ $uid ] = 'comment';
			}
		}
	}
	return $out;
}

add_action( 'famnb_send_comment_alerts', 'famnb_send_comment_alerts', 10, 3 );
function famnb_send_comment_alerts( $comment_id, $mentions = array(), $with_thread = true ) {
	$c = get_comment( $comment_id );
	if ( ! $c || FAMNB_COMMENT_TYPE !== $c->comment_type ) {
		return;
	}
	$note   = get_post( $c->comment_post_ID );
	$author = get_userdata( (int) $c->user_id );
	$name   = $author ? $author->display_name : __( 'Someone', 'family-notebook' );
	$quote  = "<blockquote style='margin:12px 0;padding:8px 14px;border-left:3px solid #cbd5e1;color:#334155;white-space:pre-wrap'>" . esc_html( $c->comment_content ) . '</blockquote>';
	foreach ( famnb_comment_alert_recipients( $c, (array) $mentions, $with_thread ) as $uid => $why ) {
		$user = get_userdata( $uid );
		if ( 'mention' === $why ) {
			/* translators: 1: person's name, 2: note title */
			$subject = sprintf( __( '%1$s mentioned you in "%2$s"', 'family-notebook' ), $name, $note->post_title );
		} else {
			/* translators: 1: person's name, 2: note title */
			$subject = sprintf( __( '%1$s commented on "%2$s"', 'family-notebook' ), $name, $note->post_title );
		}
		famnb_send_alert_email( $user, $subject, '<p>' . esc_html( $subject ) . '</p>' . $quote, __( 'Open the note', 'family-notebook' ), famnb_note_app_url( $note->ID ), $why, $c->comment_content );
	}
}

/* -------------------------------------------------------------------------
 * Daily job: date reminders, and the weekly digest on the first day of the week
 * ---------------------------------------------------------------------- */

add_action( 'init', 'famnb_schedule_daily_emails' );
function famnb_schedule_daily_emails() {
	if ( ! wp_next_scheduled( 'famnb_daily_emails' ) ) {
		// The next 7:00 in the site's time zone, then every day.
		$next = new DateTime( 'today 07:00', wp_timezone() );
		if ( $next->getTimestamp() <= time() ) {
			$next->modify( '+1 day' );
		}
		wp_schedule_event( $next->getTimestamp(), 'daily', 'famnb_daily_emails' );
	}
}

/** All workspace ids with their member ids. */
function famnb_all_workspace_members() {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table, once a day.
	$rows = $wpdb->get_results( "SELECT workspace_id, user_id FROM {$wpdb->prefix}famnb_workspace_members" );
	$out  = array();
	foreach ( (array) $rows as $r ) {
		$out[ (int) $r->workspace_id ][] = (int) $r->user_id;
	}
	return $out;
}

add_action( 'famnb_daily_emails', 'famnb_run_daily_emails' );
/**
 * Send today's reminders and, on the first day of the week, digests.
 *
 * @param string $today YYYY-MM-DD (tests); defaults to the site's today.
 */
function famnb_run_daily_emails( $today = '' ) {
	if ( ! famnb_email_alerts_enabled() ) {
		return;
	}
	$today      = $today ? $today : current_time( 'Y-m-d' );
	$is_digest  = (int) gmdate( 'w', strtotime( $today . ' 12:00 UTC' ) ) === (int) get_option( 'start_of_week', 1 );
	$reminders  = array(); // user id => [ lines ].
	$digests    = array(); // user id => [ sections ].
	foreach ( famnb_all_workspace_members() as $ws => $users ) {
		$ws_name  = famnb_workspace_name( $ws );
		$upcoming = famnb_workspace_upcoming( $ws, $today, 31 );
		$due      = array_filter(
			$upcoming,
			function ( $d ) {
				return $d['in_days'] === (int) $d['remind_days'];
			}
		);
		foreach ( $users as $uid ) {
			if ( $due && famnb_wants_email( $uid, 'reminders' ) && get_user_meta( $uid, 'famnb_reminders_sent', true ) !== $today ) {
				foreach ( $due as $d ) {
					// Something with a person's name on it reminds that person only (while they are a member).
					if ( $d['assignee'] && (int) $d['assignee'] !== (int) $uid && in_array( (int) $d['assignee'], array_map( 'intval', (array) $users ), true ) ) {
						continue;
					}
					$reminders[ $uid ][] = famnb_reminder_line( $d, $ws_name );
				}
			}
			if ( $is_digest && famnb_wants_email( $uid, 'digest' ) && get_user_meta( $uid, 'famnb_digest_sent', true ) !== $today ) {
				$section = famnb_digest_section( $ws, $ws_name, $upcoming, $today );
				if ( $section ) {
					$digests[ $uid ][] = $section;
				}
			}
		}
	}
	foreach ( $reminders as $uid => $lines ) {
		$subject = sprintf(
			/* translators: %d: number of dates */
			_n( '%d date coming up', '%d dates coming up', count( $lines ), 'family-notebook' ),
			count( $lines )
		);
		if ( famnb_send_alert_email( get_userdata( $uid ), $subject, '<p><strong>' . esc_html( $subject ) . '</strong></p><ul style="padding-left:18px">' . implode( '', $lines ) . '</ul>', __( 'Open the app', 'family-notebook' ), famnb_app_url(), 'reminders', implode( ' · ', array_map( 'trim', array_map( 'wp_strip_all_tags', $lines ) ) ) ) ) {
			update_user_meta( $uid, 'famnb_reminders_sent', $today );
		}
	}
	foreach ( $digests as $uid => $sections ) {
		if ( famnb_send_alert_email( get_userdata( $uid ), __( 'Your week in the notebook', 'family-notebook' ), implode( '', $sections ), __( 'Open the app', 'family-notebook' ), famnb_app_url(), 'digest' ) ) {
			update_user_meta( $uid, 'famnb_digest_sent', $today );
		}
	}
}

/** One reminder as a list item. */
function famnb_reminder_line( $d, $ws_name ) {
	if ( 0 === $d['in_days'] ) {
		$when = __( 'today', 'family-notebook' );
	} else {
		/* translators: %d: number of days */
		$when = sprintf( _n( 'in %d day', 'in %d days', $d['in_days'], 'family-notebook' ), $d['in_days'] );
	}
	$date = wp_date( get_option( 'date_format' ), strtotime( $d['date'] . ' 12:00 UTC' ), new DateTimeZone( 'UTC' ) );
	$time = $d['time'] ? ' ' . $d['time'] : '';
	return '<li style="margin-bottom:8px"><a href="' . esc_url( famnb_note_app_url( $d['note_id'] ) ) . '"><strong>' . esc_html( $d['title'] ? $d['title'] : $d['note_title'] ) . '</strong></a> · '
		. esc_html( $date . $time . ' (' . $when . ')' ) . '<br><span style="color:#64748b;font-size:13px">' . esc_html( $ws_name . ' › ' . $d['note_title'] ) . '</span></li>';
}

/** Digest for one workspace: changed notes, new comments, the week's dates. '' when quiet. */
function famnb_digest_section( $ws, $ws_name, $upcoming, $today ) {
	$since = gmdate( 'Y-m-d H:i:s', strtotime( $today . ' 00:00 UTC' ) - 7 * DAY_IN_SECONDS );
	$notes = get_posts(
		array(
			'post_type'      => 'famnb_note_page',
			'post_status'    => 'publish',
			'posts_per_page' => 15,
			'orderby'        => 'modified',
			'no_found_rows'  => true,
			'post_parent__not_in' => array( 0 ),
			'date_query'     => array(
				array(
					'column' => 'post_modified_gmt',
					'after'  => $since,
				),
			),
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- one workspace, once a week.
			'meta_query'     => array(
				array(
					'key'   => '_famnb_workspace_id',
					'value' => $ws,
				),
			),
		)
	);
	$comments = 0;
	foreach ( $notes as $n ) {
		$comments += count(
			get_comments(
				array(
					'post_id'        => $n->ID,
					'type'           => FAMNB_COMMENT_TYPE,
					'fields'         => 'ids',
					'date_query'     => array( array( 'after' => $since ) ),
					'famnb_comments' => true,
				)
			)
		);
	}
	$week = array_filter(
		$upcoming,
		function ( $d ) {
			return $d['in_days'] <= 7;
		}
	);
	if ( ! $notes && ! $week ) {
		return '';
	}
	$html = '<h3 style="margin:20px 0 6px">' . esc_html( $ws_name ) . '</h3>';
	if ( $notes ) {
		$html .= '<p style="margin:4px 0"><strong>' . esc_html__( 'Updated this week', 'family-notebook' ) . '</strong></p><ul style="padding-left:18px;margin:4px 0">';
		foreach ( $notes as $n ) {
			$html .= '<li><a href="' . esc_url( famnb_note_app_url( $n->ID ) ) . '">' . esc_html( $n->post_title ) . '</a></li>';
		}
		$html .= '</ul>';
		if ( $comments ) {
			/* translators: %d: number of comments */
			$html .= '<p style="margin:4px 0;color:#334155">' . esc_html( sprintf( _n( '%d new comment', '%d new comments', $comments, 'family-notebook' ), $comments ) ) . '</p>';
		}
	}
	if ( $week ) {
		$html .= '<p style="margin:12px 0 4px"><strong>' . esc_html__( 'Coming up this week', 'family-notebook' ) . '</strong></p><ul style="padding-left:18px;margin:4px 0">';
		foreach ( $week as $d ) {
			$html .= famnb_reminder_line( $d, $ws_name );
		}
		$html .= '</ul>';
	}
	return $html;
}
