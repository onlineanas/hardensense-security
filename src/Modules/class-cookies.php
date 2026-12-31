<?php
/**
 * Protects cookies.
 *
 * @package Hardensense
 */

namespace Hardensense\Modules;

use Hardensense\Apply\Health;
use Hardensense\Server\Rules;

defined( 'ABSPATH' ) || exit;

/**
 * Protects cookies.
 */
final class Cookies extends Module {

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'cookies';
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
		return 5;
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
			'title'       => __( 'Protect cookies', 'hardensense-security' ),
			'description' => __( 'Makes login cookies harder to steal or misuse from another site.', 'hardensense-security' ),
			'does'        => __( 'Adds Secure (on HTTPS sites) and SameSite to every cookie that WordPress and plugins send, and HttpOnly to login and session cookies. Cookies that scripts need stay readable.', 'hardensense-security' ),
			'breaks'      => __( 'Strict can log people out when they arrive from another site, such as a payment page or an external login. Lax rarely breaks anything.', 'hardensense-security' ),
			'undo'        => __( 'Turn this off. People may need to log in again.', 'hardensense-security' ),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function options() {
		return array(
			'samesite' => array(
				'type'    => 'select',
				'label'   => __( 'SameSite for login cookies', 'hardensense-security' ),
				'default' => 'Lax',
				'choices' => array(
					'Lax'    => __( 'Lax (recommended)', 'hardensense-security' ),
					'Strict' => __( 'Strict (never sent from links on other sites)', 'hardensense-security' ),
				),
			),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function register() {
		header_register_callback( array( $this, 'rewrite' ) );
	}

	/**
	 * Adds the missing attributes just before the headers are sent.
	 */
	public function rewrite() {
		$cookies = preg_grep( '/^Set-Cookie:/i', headers_list() );
		if ( ! $cookies ) {
			return;
		}
		header_remove( 'Set-Cookie' );
		foreach ( $cookies as $cookie ) {
			header( $this->harden( $cookie ), false );
		}
	}

	/**
	 * Adds what one cookie lacks. An existing SameSite choice stays.
	 *
	 * @param string $cookie Complete Set-Cookie line.
	 * @return string
	 */
	public function harden( $cookie ) {
		$login = (bool) preg_match( '/^Set-Cookie:\s*(wordpress_(?!test_cookie)|wp-postpass_|PHPSESSID=)/i', $cookie );
		if ( ! preg_match( '/;\s*secure\b/i', $cookie ) && is_ssl() ) {
			$cookie .= '; Secure';
		}
		if ( $login && ! preg_match( '/;\s*httponly\b/i', $cookie ) ) {
			$cookie .= '; HttpOnly';
		}
		if ( ! preg_match( '/;\s*samesite\s*=/i', $cookie ) ) {
			$cookie .= '; SameSite=' . ( $login ? $this->option( 'samesite' ) : 'Lax' );
		}
		return $cookie;
	}

	/**
	 * Tests the live site.
	 *
	 * @param Rules $rules Server rules.
	 * @return string VERIFIED, INEFFECTIVE or UNKNOWN.
	 */
	public function verify( Rules $rules ) {
		unset( $rules );
		$response = Health::page( wp_login_url() );
		$cookies  = Health::header( $response, 'set-cookie' );
		if ( ! $cookies ) {
			return self::UNKNOWN;
		}
		$weak = preg_grep( '/;\s*samesite\s*=/i', $cookies, PREG_GREP_INVERT );
		if ( self::has_https() ) {
			$weak = array_merge( $weak, preg_grep( '/;\s*secure\b/i', $cookies, PREG_GREP_INVERT ) );
		}
		return self::result( $response, ! $weak );
	}
}
