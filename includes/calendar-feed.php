<?php
/**
 * Calendar subscription: a private .ics feed per person with the dates from Upcoming
 * (Dates blocks, date chips in text, checklist to-dos and board cards with a due date)
 * in every workspace they belong to, so family dates show up in their phone's calendar.
 *
 * - The feed address carries a random token (user meta famnb_calendar_token). Anyone with
 *   the address can read the dates, as with any calendar subscription, so the person can
 *   make a new address (the old one stops working at once) or turn it off.
 * - Each request reads the workspaces the person belongs to at that moment: someone removed
 *   from a workspace stops seeing its dates on the calendar's next refresh.
 * - Repeating dates are sent once with a repeat rule, not as one event a year.
 * - Site owners can turn the feature off (option famnb_calendar_feed, filter
 *   famnb_calendar_feed_enabled); existing addresses then answer 404.
 *
 * Routes: GET /me/calendar (the address, made on first use), POST /me/calendar/reset,
 * DELETE /me/calendar. The feed itself: home_url( '?famnb_calendar=<token>' ).
 *
 * @package FamilyNotebook
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const FAMNB_CALENDAR_META = 'famnb_calendar_token';

/** Whether calendar subscriptions are on for this site (default on). */
function famnb_calendar_feed_enabled() {
	return (bool) apply_filters( 'famnb_calendar_feed_enabled', '0' !== (string) get_option( 'famnb_calendar_feed', '1' ) );
}

add_action( 'admin_init', 'famnb_register_calendar_setting' );
function famnb_register_calendar_setting() {
	register_setting(
		'famnb_settings_group',
		'famnb_calendar_feed',
		array(
			'type'              => 'string',
			'sanitize_callback' => function ( $v ) {
				return $v ? '1' : '0';
			},
			'default'           => '1',
		)
	);
}

/** A token is 32 letters and digits. */
function famnb_clean_calendar_token( $token ) {
	$token = is_string( $token ) ? $token : '';
	return preg_match( '/^[A-Za-z0-9]{32}$/', $token ) ? $token : '';
}

/** The person's feed address, making a token first when $create is true. '' when there is none. */
function famnb_calendar_feed_url( $user_id, $create = false ) {
	$token = famnb_clean_calendar_token( get_user_meta( $user_id, FAMNB_CALENDAR_META, true ) );
	if ( '' === $token && $create ) {
		$token = wp_generate_password( 32, false, false );
		update_user_meta( $user_id, FAMNB_CALENDAR_META, $token );
	}
	return '' === $token ? '' : add_query_arg( 'famnb_calendar', $token, home_url( '/' ) );
}

/* ---------- Routes for the app ---------- */

add_action( 'rest_api_init', 'famnb_register_calendar_routes' );
function famnb_register_calendar_routes() {
	register_rest_route(
		'family-notebook/v1',
		'/me/calendar',
		array(
			array(
				'methods'             => 'GET',
				'callback'            => 'famnb_api_get_calendar',
				'permission_callback' => 'is_user_logged_in',
			),
			array(
				'methods'             => 'DELETE',
				'callback'            => 'famnb_api_delete_calendar',
				'permission_callback' => 'is_user_logged_in',
			),
		)
	);
	register_rest_route(
		'family-notebook/v1',
		'/me/calendar/reset',
		array(
			'methods'             => 'POST',
			'callback'            => 'famnb_api_reset_calendar',
			'permission_callback' => 'is_user_logged_in',
		)
	);
}

/** The answer the app shows: the address, its webcal:// form and a Google Calendar link. */
function famnb_calendar_answer( $url ) {
	if ( '' === $url ) {
		return rest_ensure_response( array( 'enabled' => famnb_calendar_feed_enabled(), 'url' => '' ) );
	}
	$webcal = preg_replace( '#^https?://#i', 'webcal://', $url );
	return rest_ensure_response(
		array(
			'enabled' => true,
			'url'     => $url,
			'webcal'  => $webcal,
			// Google Calendar's "add by URL" link takes the webcal:// address.
			'google'  => 'https://calendar.google.com/calendar/render?cid=' . rawurlencode( $webcal ),
		)
	);
}

/** GET /me/calendar?create=1: the person's address; made when asked for the first time. */
function famnb_api_get_calendar( $request ) {
	if ( ! famnb_calendar_feed_enabled() ) {
		return famnb_calendar_answer( '' );
	}
	return famnb_calendar_answer( famnb_calendar_feed_url( get_current_user_id(), (bool) $request->get_param( 'create' ) ) );
}

/** POST /me/calendar/reset: a new address; the old one stops working. */
function famnb_api_reset_calendar() {
	if ( ! famnb_calendar_feed_enabled() ) {
		return famnb_forbidden( __( 'Calendar subscriptions are turned off on this site.', 'family-notebook' ) );
	}
	delete_user_meta( get_current_user_id(), FAMNB_CALENDAR_META );
	return famnb_calendar_answer( famnb_calendar_feed_url( get_current_user_id(), true ) );
}

/** DELETE /me/calendar: no address any more. */
function famnb_api_delete_calendar() {
	delete_user_meta( get_current_user_id(), FAMNB_CALENDAR_META );
	return famnb_calendar_answer( '' );
}

/* ---------- The feed ---------- */

add_action( 'init', 'famnb_maybe_serve_calendar', 5 );
function famnb_maybe_serve_calendar() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the token itself is the credential.
	if ( ! isset( $_GET['famnb_calendar'] ) ) {
		return;
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the token itself is the credential.
	$token = famnb_clean_calendar_token( sanitize_text_field( wp_unslash( $_GET['famnb_calendar'] ) ) );
	nocache_headers();
	header( 'X-Robots-Tag: noindex, nofollow' );
	header( 'Referrer-Policy: no-referrer' );
	$user_id = 0;
	if ( '' !== $token && famnb_calendar_feed_enabled() ) {
		$users = get_users(
			array(
				'meta_key'    => FAMNB_CALENDAR_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one lookup per calendar refresh.
				'meta_value'  => $token, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- one lookup per calendar refresh.
				'number'      => 2,
				'fields'      => 'ID',
				'count_total' => false,
			)
		);
		$user_id = 1 === count( $users ) ? (int) $users[0] : 0;
	}
	if ( ! $user_id ) {
		status_header( 404 );
		header( 'Content-Type: text/plain; charset=utf-8' );
		echo esc_html__( 'This calendar address is not in use. Open the notebook and copy the address again from Upcoming.', 'family-notebook' );
		exit;
	}
	$ics = famnb_calendar_ics( $user_id );
	status_header( 200 );
	header( 'Content-Type: text/calendar; charset=utf-8' );
	header( 'Content-Disposition: inline; filename="' . sanitize_file_name( famnb_app_name() ) . '.ics"' );
	echo $ics; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- an iCalendar file; every text value is escaped by famnb_ics_text().
	exit;
}

/** Workspaces the person belongs to, not in the trash: id => name. */
function famnb_calendar_workspaces( $user_id ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables.
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT w.id, w.workspace_name FROM {$wpdb->prefix}famnb_workspaces w INNER JOIN {$wpdb->prefix}famnb_workspace_members m ON w.id = m.workspace_id WHERE m.user_id = %d ORDER BY w.workspace_name", $user_id ) );
	$out  = array();
	foreach ( (array) $rows as $row ) {
		if ( ! famnb_is_workspace_trashed( (int) $row->id ) ) {
			$out[ (int) $row->id ] = (string) $row->workspace_name;
		}
	}
	return $out;
}

/** Escapes a TEXT value (RFC 5545 3.3.11). */
function famnb_ics_text( $text ) {
	$text = str_replace( array( "\r\n", "\r" ), "\n", (string) $text );
	return str_replace( array( '\\', ';', ',', "\n" ), array( '\\\\', '\;', '\,', '\n' ), $text );
}

/** Folds a content line at 75 octets without splitting a UTF-8 character (RFC 5545 3.1). */
function famnb_ics_fold( $line ) {
	$out = '';
	while ( strlen( $line ) > 75 ) {
		$cut = 75;
		// Step back to the start of a character.
		while ( $cut > 1 && ( ord( $line[ $cut ] ) & 0xC0 ) === 0x80 ) {
			--$cut;
		}
		$out .= substr( $line, 0, $cut ) . "\r\n ";
		$line = substr( $line, $cut );
	}
	return $out . $line . "\r\n";
}

/**
 * The repeat rule for a date, matching famnb_next_occurrence(): a monthly date on the 31st
 * falls on the last day of shorter months, and 29 February on the 28th in other years.
 */
function famnb_ics_rrule( $date, $repeat ) {
	$day   = (int) substr( $date, 8, 2 );
	$month = (int) substr( $date, 5, 2 );
	if ( 'weekly' === $repeat ) {
		return 'FREQ=WEEKLY';
	}
	if ( 'monthly' === $repeat ) {
		return $day > 28 ? 'FREQ=MONTHLY;BYMONTHDAY=' . implode( ',', range( 28, $day ) ) . ';BYSETPOS=-1' : 'FREQ=MONTHLY';
	}
	if ( 'yearly' === $repeat ) {
		return 2 === $month && 29 === $day ? 'FREQ=YEARLY;BYMONTH=2;BYMONTHDAY=28,29;BYSETPOS=-1' : 'FREQ=YEARLY';
	}
	return '';
}

/** An offset in seconds as +HHMM. */
function famnb_ics_offset( $seconds ) {
	$sign = $seconds < 0 ? '-' : '+';
	$abs  = abs( (int) $seconds );
	return $sign . sprintf( '%02d%02d', intdiv( $abs, 3600 ), intdiv( $abs % 3600, 60 ) );
}

/**
 * VTIMEZONE for the site's zone: its clock changes from last year to five years ahead, so
 * calendar apps that don't know the zone by name (Outlook) still place times right.
 */
function famnb_ics_vtimezone( DateTimeZone $tz ) {
	$from  = time() - YEAR_IN_SECONDS;
	$trans = $tz->getTransitions( $from, time() + 5 * YEAR_IN_SECONDS );
	$out   = array( 'BEGIN:VTIMEZONE', 'TZID:' . $tz->getName() );
	$prev  = $trans ? (int) $trans[0]['offset'] : 0;
	foreach ( (array) $trans as $i => $t ) {
		$offset = (int) $t['offset'];
		// The first entry is the state at $from, not a change: start it in 1970.
		$local  = 0 === $i ? '19700101T000000' : gmdate( 'Ymd\THis', (int) $t['ts'] + $prev );
		$kind   = ! empty( $t['isdst'] ) ? 'DAYLIGHT' : 'STANDARD';
		$out[]  = 'BEGIN:' . $kind;
		$out[]  = 'DTSTART:' . $local;
		$out[]  = 'TZOFFSETFROM:' . famnb_ics_offset( $prev );
		$out[]  = 'TZOFFSETTO:' . famnb_ics_offset( $offset );
		if ( ! empty( $t['abbr'] ) && preg_match( '/^[A-Za-z]+$/', $t['abbr'] ) ) {
			$out[] = 'TZNAME:' . $t['abbr'];
		}
		$out[] = 'END:' . $kind;
		$prev  = $offset;
	}
	$out[] = 'END:VTIMEZONE';
	return $out;
}

/**
 * The iCalendar file for one person.
 *
 * Dates that don't repeat are kept from 90 days back to two years ahead; repeating dates are
 * always sent with their rule. Dates with a time last an hour in the site's time zone.
 */
function famnb_calendar_ics( $user_id ) {
	$today   = current_time( 'Y-m-d' );
	$tz      = wp_timezone();
	$tz_name = $tz->getName();
	// A named zone (Europe/Paris) goes in TZID; an offset (+02:00) can't, so those times float.
	$named   = false !== strpos( $tz_name, '/' ) || 'UTC' === $tz_name;
	$host    = (string) wp_parse_url( home_url(), PHP_URL_HOST );
	$stamp   = gmdate( 'Ymd\THis\Z' );
	$names   = array();
	$lines   = array(
		'BEGIN:VCALENDAR',
		'VERSION:2.0',
		'PRODID:-//Cielo Cloud//Family Notebook//EN',
		'CALSCALE:GREGORIAN',
		'METHOD:PUBLISH',
		'X-WR-CALNAME:' . famnb_ics_text( famnb_app_name() ),
		'X-WR-CALDESC:' . famnb_ics_text( __( 'Dates from your notebook', 'family-notebook' ) ),
		'REFRESH-INTERVAL;VALUE=DURATION:PT4H',
		'X-PUBLISHED-TTL:PT4H',
	);
	if ( $named ) {
		$lines[] = 'X-WR-TIMEZONE:' . $tz_name;
		if ( 'UTC' !== $tz_name ) {
			$lines = array_merge( $lines, famnb_ics_vtimezone( $tz ) );
		}
	}
	$seen       = array();
	$workspaces = famnb_calendar_workspaces( $user_id );
	foreach ( $workspaces as $ws_id => $ws_name ) {
		if ( ! isset( $names[ $ws_id ] ) ) {
			$names[ $ws_id ] = famnb_workspace_member_names( $ws_id );
		}
		$notes = get_posts(
			array(
				'post_type'      => 'famnb_note_page',
				'post_status'    => 'publish',
				'posts_per_page' => 2000,
				'no_found_rows'  => true,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- one workspace's notes, the same lookup Upcoming uses.
				'meta_query'     => array(
					array(
						'key'   => '_famnb_workspace_id',
						'value' => $ws_id,
					),
				),
			)
		);
		$folders = array();
		foreach ( $notes as $note ) {
			if ( $note->post_parent <= 0 ) {
				continue;
			}
			if ( false === strpos( $note->post_content, '"dates"' ) && false === strpos( $note->post_content, '"board"' ) && false === strpos( $note->post_content, '"due"' ) && false === strpos( $note->post_content, 'fn-date' ) ) {
				continue;
			}
			if ( ! isset( $folders[ $note->post_parent ] ) ) {
				$folders[ $note->post_parent ] = (string) get_the_title( $note->post_parent );
			}
			foreach ( famnb_note_dates( json_decode( $note->post_content, true ) ) as $d ) {
				$date = famnb_next_occurrence( $d['date'], 'none', $today );
				if ( '' === $date ) {
					continue;
				}
				$repeat = 'none' === $d['repeat'] ? '' : famnb_ics_rrule( $date, $d['repeat'] );
				if ( '' === $repeat ) {
					$in = famnb_days_between( $today, $date );
					if ( $in < -90 || $in > 731 ) {
						continue;
					}
				}
				$title = '' !== trim( $d['title'] ) ? trim( $d['title'] ) : $note->post_title;
				if ( 'checklist' === $d['source'] || 'board' === $d['source'] ) {
					$who = $names[ $ws_id ][ (int) ( $d['assignee'] ?? 0 ) ] ?? '';
					/* translators: 1: to-do, 2: person's name */
					$title = '' !== $who ? sprintf( __( '%1$s (for %2$s)', 'family-notebook' ), $title, $who ) : $title;
				}
				$where = implode( ' › ', array_filter( array( $ws_name, $folders[ $note->post_parent ], $note->post_title, $d['page_title'] ) ) );
				$link  = famnb_app_url() . '#/w/' . $ws_id . '/f/' . (int) $note->post_parent . '/n/' . (int) $note->ID;
				$uid   = md5( implode( '|', array( $ws_id, $note->ID, $d['page_id'], $d['source'], $d['title'], $d['date'], $d['time'] ) ) );
				if ( isset( $seen[ $uid ] ) ) {
					continue; // The same date twice on one page.
				}
				$seen[ $uid ] = true;

				$lines[] = 'BEGIN:VEVENT';
				$lines[] = 'UID:' . $uid . '@' . $host;
				$lines[] = 'DTSTAMP:' . $stamp;
				$time    = preg_match( '/^([01]\d|2[0-3]):([0-5]\d)$/', $d['time'], $tm ) ? $tm : null;
				$ymd     = str_replace( '-', '', $date );
				if ( $time ) {
					$start = $ymd . 'T' . $tm[1] . $tm[2] . '00';
					$end   = gmdate( 'Ymd\THis', strtotime( $date . ' ' . $tm[1] . ':' . $tm[2] . ':00 UTC' ) + HOUR_IN_SECONDS );
					if ( 'UTC' === $tz_name ) {
						$lines[] = 'DTSTART:' . $start . 'Z';
						$lines[] = 'DTEND:' . $end . 'Z';
					} elseif ( $named ) {
						$lines[] = 'DTSTART;TZID=' . $tz_name . ':' . $start;
						$lines[] = 'DTEND;TZID=' . $tz_name . ':' . $end;
					} else {
						$lines[] = 'DTSTART:' . $start;
						$lines[] = 'DTEND:' . $end;
					}
				} else {
					$lines[] = 'DTSTART;VALUE=DATE:' . $ymd;
					$lines[] = 'DTEND;VALUE=DATE:' . gmdate( 'Ymd', strtotime( $date . ' 00:00:00 UTC' ) + DAY_IN_SECONDS );
					$lines[] = 'TRANSP:TRANSPARENT';
				}
				if ( '' !== $repeat ) {
					$lines[] = 'RRULE:' . $repeat;
				}
				$lines[] = 'SUMMARY:' . famnb_ics_text( $title );
				$lines[] = 'DESCRIPTION:' . famnb_ics_text( $where . "\n" . $link );
				$lines[] = 'CATEGORIES:' . famnb_ics_text( $ws_name );
				$lines[] = 'URL:' . $link;
				$lines[] = 'END:VEVENT';
			}
		}
	}
	$lines[] = 'END:VCALENDAR';
	return implode( '', array_map( 'famnb_ics_fold', $lines ) );
}
