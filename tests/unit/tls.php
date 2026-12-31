<?php
/**
 * Checks how server answers are read. Run: php tests/unit/tls.php
 *
 * @package Hardensense
 */

// phpcs:disable
define( 'ABSPATH', __DIR__ );
require __DIR__ . '/../../src/Scan/class-tls.php';
use Hardensense\Scan\Tls;
$hello  = static function ( $version, $extra = '' ) { return "\x16\x03\x00\x00\x4a\x02\x00\x00\x46" . pack( 'n', $version ) . str_repeat( 'r', 32 ) . "\x00\x00\x05\x00" . $extra; };
$checks = array(
	'SSL 3.0 server that accepts it'       => array( Tls::read( $hello( 0x0300 ), 0x0300 ), Tls::ON ),
	'TLS 1.0 accepted'                     => array( Tls::read( $hello( 0x0301 ), 0x0301 ), Tls::ON ),
	'weak cipher accepted'                 => array( Tls::read( $hello( 0x0303 ), 0x0303 ), Tls::ON ),
	'server picks another version'         => array( Tls::read( $hello( 0x0303 ), 0x0301 ), Tls::OFF ),
	'alert'                                => array( Tls::read( "\x15\x03\x01\x00\x02\x02\x46", 0x0301 ), Tls::OFF ),
	'closed connection'                    => array( Tls::read( '', 0x0301 ), Tls::OFF ),
	'plain HTTP answer'                    => array( Tls::read( 'HTTP/1.1 400 Bad Request', 0x0303 ), Tls::OFF ),
	'TLS 1.3 accepted'                     => array( Tls::read( $hello( 0x0303, "\x00\x06\x00\x2b\x00\x02\x03\x04" ), 0x0304 ), Tls::ON ),
	'TLS 1.2 answer to a TLS 1.3 offer'    => array( Tls::read( $hello( 0x0303 ), 0x0304 ), Tls::OFF ),
	'lengths in the first message add up'  => array( strlen( Tls::hello( 'example.org', 0x0303, array( 1 ) ) ) - 5, unpack( 'n', substr( Tls::hello( 'example.org', 0x0303, array( 1 ) ), 3, 2 ) )[1] ),
);
$failed = 0;
foreach ( $checks as $name => $pair ) {
	$failed += $pair[0] === $pair[1] ? 0 : 1;
	echo ( $pair[0] === $pair[1] ? 'PASS ' : 'FAIL ' ) . $name . "\n";
}
exit( $failed ? 1 : 0 );
