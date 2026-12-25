<?php
// Test site only (mu-plugin): writes every email to wp-content/mail.log, one JSON per line,
// and stops WordPress trying to send it. Tests read invitation links from here.
add_filter( 'pre_wp_mail', function ( $null, $atts ) {
	file_put_contents( WP_CONTENT_DIR . '/mail.log', wp_json_encode( array( 'to' => $atts['to'], 'subject' => $atts['subject'], 'message' => $atts['message'] ) ) . "\n", FILE_APPEND );
	return true;
}, 10, 2 );

// Test site only: push services at *.push.test are accepted, and messages to them are written
// to wp-content/push.log (endpoint, headers, body in base64) instead of being sent. An endpoint
// with "gone" in it answers 410, like a push service for a device that unsubscribed.
add_filter( 'famnb_push_hosts', function ( $hosts ) {
	$hosts[] = 'push.test';
	return $hosts;
} );
add_filter( 'pre_http_request', function ( $pre, $args, $url ) {
	$host = (string) wp_parse_url( $url, PHP_URL_HOST );
	if ( 'push.test' !== $host && substr( $host, -10 ) !== '.push.test' ) {
		return $pre;
	}
	file_put_contents( WP_CONTENT_DIR . '/push.log', wp_json_encode( array( 'url' => $url, 'headers' => $args['headers'], 'body' => base64_encode( $args['body'] ) ) ) . "\n", FILE_APPEND );
	$code = false !== strpos( $url, 'gone' ) ? 410 : 201;
	return array( 'headers' => array(), 'body' => '', 'response' => array( 'code' => $code, 'message' => '' ), 'cookies' => array(), 'filename' => null );
}, 10, 3 );
