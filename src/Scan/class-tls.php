<?php
/**
 * TLS check.
 *
 * @package Hardensense
 */

namespace Hardensense\Scan;

defined( 'ABSPATH' ) || exit;

/**
 * Tries old protocols and weak ciphers on this site's own address. Only the web server can change these, so the result is advice.
 *
 * Current OpenSSL and cURL versions refuse to speak the old protocols, or silently use a newer one. So this class sends the first message of a connection itself and reads which version the server picks. No connection is completed.
 */
final class Tls {

	const ON      = 'on';
	const OFF     = 'off';
	const UNKNOWN = 'unknown';

	// Cipher numbers from the IANA list.
	const LEGACY = array( 0xC014, 0xC013, 0xC00A, 0xC009, 0x0039, 0x0033, 0x0035, 0x002F, 0xC012, 0x0016, 0x000A, 0x0005, 0x0004 );
	const MODERN = array( 0xC02B, 0xC02F, 0xC02C, 0xC030, 0xCCA9, 0xCCA8, 0x009E, 0x009F );
	const BROKEN = array( 0x0005, 0x0004, 0xC011, 0xC007, 0x000A, 0x0016, 0xC012, 0xC008, 0x0009, 0x0015, 0x0003, 0x0008, 0x0000, 0x0001, 0x0002, 0x003B, 0x0018, 0x0034, 0x006C );
	const NO_PFS = array( 0x009C, 0x009D, 0x003C, 0x003D, 0x002F, 0x0035, 0xC09C, 0xC09D );

	/**
	 * Tests every protocol.
	 *
	 * @return array State by protocol, or an empty array when it can't be tested.
	 */
	public static function scan() {
		$home = wp_parse_url( home_url( '/' ) );
		if ( 'https' !== $home['scheme'] ) {
			return array();
		}
		$port    = isset( $home['port'] ) ? $home['port'] : 443;
		$results = array( 'tls12' => self::offer( $home['host'], $port, 0x0303, array_merge( self::MODERN, self::NO_PFS, self::LEGACY ) ) );
		foreach ( array(
			'sslv3'  => array( 0x0300, self::LEGACY ),
			'tls10'  => array( 0x0301, self::LEGACY ),
			'tls11'  => array( 0x0302, self::LEGACY ),
			'broken' => array( 0x0303, self::BROKEN ),
			'no_pfs' => array( 0x0303, self::NO_PFS ),
			'tls13'  => array( 0x0304, array( 0x1301, 0x1302, 0x1303 ) ),
		) as $name => $offer ) {
			$results[ $name ] = self::offer( $home['host'], $port, $offer[0], $offer[1] );
		}
		// When even the modern versions fail, something else is wrong and the rest means nothing.
		return in_array( self::ON, array( $results['tls12'], $results['tls13'] ), true ) ? $results : array();
	}

	/**
	 * Offers one version with some ciphers, and looks at what the server picks.
	 *
	 * @param string $host    This site's own host name.
	 * @param int    $port    Port.
	 * @param int    $version Version number, such as 0x0301 for TLS 1.0.
	 * @param int[]  $ciphers Cipher numbers.
	 * @return string
	 */
	private static function offer( $host, $port, $version, array $ciphers ) {
		// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors.Discouraged -- A raw connection to our own host. The HTTP API can't send this.
		$socket = @stream_socket_client( 'tcp://' . $host . ':' . $port, $code, $message, 4 );
		if ( ! $socket ) {
			return self::UNKNOWN;
		}
		stream_set_timeout( $socket, 4 );
		fwrite( $socket, self::hello( $host, $version, $ciphers ) );
		$answer = '';
		for ( $i = 0; $i < 5 && ! isset( $answer[119] ); $i++ ) {
			$answer .= (string) fread( $socket, 120 );
		}
		$slow = stream_get_meta_data( $socket )['timed_out'];
		fclose( $socket );
		// phpcs:enable
		return '' === $answer && $slow ? self::UNKNOWN : self::read( $answer, $version );
	}

	/**
	 * Reads the server's first message.
	 *
	 * @param string $answer  First bytes.
	 * @param int    $version Version that we offered.
	 * @return string
	 */
	public static function read( $answer, $version ) {
		// Record type 22 with message type 2 is "server hello". Anything else, such as an alert, is a refusal.
		if ( strlen( $answer ) < 11 || "\x16" !== $answer[0] || "\x02" !== $answer[5] ) {
			return self::OFF;
		}
		$picked = unpack( 'n', substr( $answer, 9, 2 ) )[1];
		if ( 0x0304 === $version ) {
			// TLS 1.3 pretends to be 1.2 and gives its real version in an extension.
			return false !== strpos( $answer, "\x00\x2b\x00\x02\x03\x04" ) ? self::ON : self::OFF;
		}
		return $picked === $version ? self::ON : self::OFF;
	}

	/**
	 * First message of a connection.
	 *
	 * @param string $host    Host name.
	 * @param int    $version Version number.
	 * @param int[]  $ciphers Cipher numbers.
	 * @return string
	 */
	public static function hello( $host, $version, array $ciphers ) {
		$sized      = static function ( $bytes ) {
			return pack( 'n', strlen( $bytes ) ) . $bytes;
		};
		$extensions = '';
		if ( $version > 0x0300 ) {
			$extensions .= "\x00\x00" . $sized( $sized( "\x00" . $sized( $host ) ) );
			$extensions .= "\x00\x0a" . $sized( $sized( "\x00\x1d\x00\x17\x00\x18" ) );
			$extensions .= "\x00\x0b\x00\x02\x01\x00";
		}
		if ( $version >= 0x0303 ) {
			$extensions .= "\x00\x0d" . $sized( $sized( "\x04\x03\x05\x03\x08\x04\x08\x05\x08\x06\x04\x01\x05\x01\x06\x01\x02\x01\x02\x03" ) );
		}
		if ( 0x0304 === $version ) {
			$extensions .= "\x00\x2b\x00\x03\x02\x03\x04";
			// Any 32 bytes are a valid X25519 key. The secret is never needed, because the connection is not completed.
			$extensions .= "\x00\x33" . $sized( $sized( "\x00\x1d" . $sized( random_bytes( 32 ) ) ) );
		}
		$legacy = min( $version, 0x0303 );
		$body   = pack( 'n', $legacy ) . random_bytes( 32 ) . "\x00" . $sized( pack( 'n*', ...$ciphers ) ) . "\x01\x00" . ( $extensions ? $sized( $extensions ) : '' );
		$body   = "\x01" . substr( pack( 'N', strlen( $body ) ), 1 ) . $body;
		return "\x16" . pack( 'n', min( $legacy, 0x0301 ) ) . $sized( $body );
	}
}
