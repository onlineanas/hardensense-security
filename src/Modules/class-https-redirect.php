<?php
/**
 * Sends visitors from HTTP to HTTPS.
 *
 * @package Hardensense
 */

namespace Hardensense\Modules;

use Hardensense\Apply\Health;
use Hardensense\Server\Rules;

defined( 'ABSPATH' ) || exit;

/**
 * Sends visitors from HTTP to HTTPS.
 */
final class Https_Redirect extends Module {

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'https_redirect';
	}

	/**
	 * {@inheritDoc}
	 */
	public function group() {
		return 'https';
	}

	/**
	 * {@inheritDoc}
	 */
	public function weight() {
		return 10;
	}

	/**
	 * {@inheritDoc}
	 */
	public function risk() {
		return self::TEST_FIRST;
	}

	/**
	 * {@inheritDoc}
	 */
	public function texts() {
		return array(
			'title'       => __( 'Send all visitors to HTTPS', 'hardensense-security' ),
			'description' => __( 'Nobody reads or changes your pages on the way.', 'hardensense-security' ),
			'does'        => __( 'Redirects every http:// page to its https:// address. Images and other files are not redirected.', 'hardensense-security' ),
			'breaks'      => __( 'Sites behind a proxy that hides HTTPS from WordPress. The live test catches this and undoes the change.', 'hardensense-security' ),
			'undo'        => __( 'Turn this off. The redirect stops at once.', 'hardensense-security' ),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function unavailable() {
		return self::needs_https();
	}

	/**
	 * {@inheritDoc}
	 */
	public function register() {
		if ( 'cli' === PHP_SAPI || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return; // Commands have no address to redirect, and WP-CLI must always work as a way back in.
		}
		add_action( 'init', array( $this, 'redirect' ), 0 );
	}

	/**
	 * Redirects page views. Anything that says it already came over HTTPS is left alone, so that a proxy can't cause a loop.
	 */
	public function redirect() {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_key( $_SERVER['REQUEST_METHOD'] ) : '';
		$path   = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
		if ( is_ssl() || self::came_over_https() || wp_doing_cron() || ! self::has_https() || ! in_array( $method, array( 'get', 'head' ), true ) || 0 === strpos( $path, '/.well-known/' ) ) {
			return;
		}
		$home = wp_parse_url( home_url() );
		wp_safe_redirect( 'https://' . $home['host'] . ( isset( $home['port'] ) ? ':' . $home['port'] : '' ) . '/' . ltrim( $path, '/' ), 301, 'Hardensense' );
		exit;
	}

	/**
	 * Whether a proxy says that the visitor used HTTPS.
	 *
	 * @return bool
	 */
	private static function came_over_https() {
		foreach ( array( 'HTTP_X_FORWARDED_PROTO', 'HTTP_X_FORWARDED_SSL', 'HTTP_CF_VISITOR', 'HTTP_FORWARDED', 'HTTP_FRONT_END_HTTPS' ) as $name ) {
			$value = isset( $_SERVER[ $name ] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER[ $name ] ) ) ) : '';
			if ( 'on' === $value || false !== strpos( $value, 'https' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Tests the live site.
	 *
	 * @param Rules $rules Server rules.
	 * @return string VERIFIED, INEFFECTIVE or UNKNOWN.
	 */
	public function verify( Rules $rules ) {
		unset( $rules );
		$response = Health::request( set_url_scheme( home_url( '/' ), 'http' ) );
		$to       = Health::header( $response, 'location' );
		return self::result( $response, $to && 0 === strpos( $to[0], 'https://' ) );
	}
}
