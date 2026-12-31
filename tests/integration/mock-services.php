<?php
/**
 * A must-use plugin for tests: answers in place of Wordfence, WPScan and WordPress.org. Never put it on a real site.
 *
 * /tmp/hs-mock/config.json maps the start of an address to: code, files (sent one after the other), headers and sleep.
 */
// phpcs:disable
if ( isset( $_GET['hs_mock'] ) ) {
	$rule = json_decode( file_get_contents( '/tmp/hs-mock/config.json' ), true )[ $_GET['hs_mock'] ];
	http_response_code( $rule['code'] );
	header( 'Content-Type: application/json' );
	foreach ( $rule['headers'] ?? array() as $line ) { header( $line ); }
	while ( ob_get_level() ) { ob_end_clean(); }
	foreach ( $rule['files'] ?? array() as $file ) { readfile( '/tmp/hs-mock/' . $file ); }
	sleep( $rule['sleep'] ?? 0 );
	exit;
}
add_filter( 'pre_http_request', static function ( $pre, $args, $url ) {
	if ( ! preg_match( '~^https://(www\.wordfence\.com|wpscan\.com|api\.wordpress\.org/(plugins/info|core/checksums)|downloads\.wordpress\.org/plugin-checksums)~', $url ) ) { return $pre; }
	file_put_contents( '/tmp/hs-mock/log', json_encode( array( 'url' => $url, 'headers' => $args['headers'], 'agent' => $args['user-agent'] ) ) . "\n", FILE_APPEND );
	$best = '';
	foreach ( array_keys( json_decode( file_get_contents( '/tmp/hs-mock/config.json' ), true ) ) as $start ) {
		if ( 0 === strpos( $url, $start ) && strlen( $start ) > strlen( $best ) ) { $best = $start; }
	}
	if ( '' === $best ) { return new WP_Error( 'http_request_failed', 'No route to host' ); }
	return wp_remote_get( home_url( '/?hs_mock=' . rawurlencode( $best ) ), array_merge( $args, array( 'headers' => array(), 'sslverify' => false ) ) );
}, 10, 3 );
add_filter( 'pre_wp_mail', static function ( $pre, $mail ) { file_put_contents( '/tmp/hs-mock/mail', json_encode( $mail ) . "\n", FILE_APPEND ); return true; }, 10, 2 );
register_shutdown_function( static function () {
	if ( false !== strpos( $_SERVER['REQUEST_URI'] ?? '', 'hardensense/v1/scan' ) ) { file_put_contents( '/tmp/hs-mock/memory', memory_get_peak_usage( true ) . ' ' . ini_get( 'memory_limit' ) . "\n", FILE_APPEND ); }
} );
