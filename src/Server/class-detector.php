<?php
/**
 * Web server detection.
 *
 * @package Hardensense
 */

namespace Hardensense\Server;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the server signature. A proxy can hide the real server, so controls also test their effect on the live site.
 */
final class Detector {

	const APACHE    = 'apache';
	const LITESPEED = 'litespeed';
	const NGINX     = 'nginx';
	const IIS       = 'iis';
	const UNKNOWN   = 'unknown';

	/**
	 * Option that remembers the server for WP-CLI, which has no web server of its own.
	 */
	const OPTION = 'hardensense_server';

	/**
	 * Detects the server.
	 *
	 * @return string One of the constants.
	 */
	public function detect() {
		$software = isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : '';
		if ( 'cli' === PHP_SAPI || '' === $software ) {
			$saved = get_site_option( self::OPTION, '' );
			if ( $saved && self::UNKNOWN !== $saved ) {
				return $saved;
			}
			$software = $this->ask_site();
		}
		$server = $this->parse( $software );
		if ( get_site_option( self::OPTION ) !== $server ) {
			update_site_option( self::OPTION, $server );
		}
		return $server;
	}

	/**
	 * Reads the signature from the site's own answer.
	 *
	 * @return string
	 */
	private function ask_site() {
		$response = wp_remote_head(
			home_url( '/' ),
			array(
				'timeout'   => 8,
				'sslverify' => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core filter.
			)
		);
		$header   = is_wp_error( $response ) ? '' : wp_remote_retrieve_header( $response, 'server' );
		return is_array( $header ) ? implode( ' ', $header ) : (string) $header;
	}

	/**
	 * Turns a server signature into a server type.
	 *
	 * @param string $software Signature, such as "Apache/2.4.62 (Debian)".
	 * @return string
	 */
	public function parse( $software ) {
		$names = array(
			'litespeed'     => self::LITESPEED,
			'apache'        => self::APACHE,
			'nginx'         => self::NGINX,
			'openresty'     => self::NGINX,
			'microsoft-iis' => self::IIS,
		);
		foreach ( $names as $needle => $server ) {
			if ( false !== stripos( $software, $needle ) ) {
				return $server;
			}
		}
		return self::UNKNOWN;
	}

	/**
	 * Whether the server reads .htaccess files.
	 *
	 * @param string $server Server type.
	 * @return bool
	 */
	public static function reads_htaccess( $server ) {
		return in_array( $server, array( self::APACHE, self::LITESPEED ), true );
	}
}
