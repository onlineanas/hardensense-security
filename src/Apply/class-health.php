<?php
/**
 * Live site checks.
 *
 * @package Hardensense
 */

namespace Hardensense\Apply;

defined( 'ABSPATH' ) || exit;

/**
 * Opens the site's own pages the way a visitor would.
 */
class Health {

	/**
	 * Answers of page() in this test run.
	 *
	 * @var array
	 */
	private static $pages = array();

	/**
	 * Pages to test. Only addresses of this site, never user input.
	 *
	 * @return string[]
	 */
	public function targets() {
		return array(
			'home'  => home_url( '/' ),
			'login' => wp_login_url(),
			'admin' => admin_url(),
			'rest'  => home_url( '/?rest_route=/' ),
		);
	}

	/**
	 * Opens every page once.
	 *
	 * @return array Response by page, null when the page could not be reached.
	 */
	public function probe() {
		$results = array();
		foreach ( $this->targets() as $name => $url ) {
			$results[ $name ] = static::request( $url );
		}
		return $results;
	}

	/**
	 * Compares the site after a change with the site before it.
	 *
	 * @param array $before Earlier probe() result.
	 * @return string[] Names of the pages that broke.
	 */
	public function regressions( array $before ) {
		$broken = array();
		foreach ( $this->targets() as $name => $url ) {
			if ( ! isset( $before[ $name ] ) || ! self::works( $before[ $name ] ) ) {
				continue;
			}
			$after = static::request( $url );
			if ( self::worse( $name, $before[ $name ], $after, $url ) ) {
				// One more try, so that a short hiccup does not undo a good change.
				usleep( 500000 );
				$after = static::request( $url );
			}
			if ( self::worse( $name, $before[ $name ], $after, $url ) ) {
				$broken[] = $name;
			}
		}
		return $broken;
	}

	/**
	 * Whether a page got worse.
	 *
	 * @param string     $name   Page.
	 * @param array      $before Earlier response.
	 * @param array|null $after  Response now.
	 * @param string     $this_page Address of the page.
	 * @return bool
	 */
	public static function worse( $name, array $before, $after, $this_page = '' ) {
		if ( ! self::works( $after ) ) {
			return true;
		}
		if ( 'rest' === $name ) {
			return false; // A control may refuse visitors here on purpose.
		}
		// A page that sends visitors to itself never opens.
		$to = self::header( $after, 'location' );
		if ( $to && self::header( $before, 'location' ) !== $to && self::plain( $to[0] ) === self::plain( $this_page ) ) {
			return true;
		}
		// A PHP error can cut a page short and still answer 200.
		$cut = false !== stripos( $before['body'], '</html>' ) && false === stripos( $after['body'], '</html>' ) && $after['status'] < 300;
		return $cut || ( $before['status'] < 400 && $after['status'] >= 400 );
	}

	/**
	 * Address without what we add to skip caches.
	 *
	 * @param string $url Address.
	 * @return string
	 */
	private static function plain( $url ) {
		return untrailingslashit( remove_query_arg( 'hardensense_nocache', $url ) );
	}

	/**
	 * Whether the server gave an answer that is not a server error.
	 *
	 * @param array|null $response Response.
	 * @return bool
	 */
	public static function works( $response ) {
		return is_array( $response ) && $response['status'] > 0 && $response['status'] < 500;
	}

	/**
	 * Opens a page of this site.
	 *
	 * @param string $url  Address.
	 * @param array  $args Extra request arguments.
	 * @return array|null Status, body and headers, or null when the site can't reach itself.
	 */
	public static function request( $url, array $args = array() ) {
		$response = wp_remote_request(
			add_query_arg( 'hardensense_nocache', wp_generate_password( 8, false ), $url ),
			array_merge(
				array(
					'timeout'     => 8,
					'redirection' => 0,
					'headers'     => array( 'Cache-Control' => 'no-cache' ),
					/** This filter is documented in wp-includes/class-wp-http-streams.php */
					'sslverify'   => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core filter.
				),
				$args
			)
		);
		if ( is_wp_error( $response ) ) {
			return null;
		}
		$headers = wp_remote_retrieve_headers( $response );
		return array(
			'status'  => (int) wp_remote_retrieve_response_code( $response ),
			'body'    => (string) wp_remote_retrieve_body( $response ),
			'headers' => array_change_key_case( is_object( $headers ) ? $headers->getAll() : (array) $headers ),
		);
	}

	/**
	 * Opens a page once per test run. Many controls look at the same few pages.
	 *
	 * @param string $url Address.
	 * @return array|null
	 */
	public static function page( $url ) {
		if ( ! array_key_exists( $url, self::$pages ) ) {
			self::$pages[ $url ] = self::request( $url );
		}
		return self::$pages[ $url ];
	}

	/**
	 * Forgets earlier answers of page().
	 */
	public static function forget() {
		self::$pages = array();
	}

	/**
	 * Values of one response header.
	 *
	 * @param array|null $response Response.
	 * @param string     $name     Header, in lower case.
	 * @return string[]
	 */
	public static function header( $response, $name ) {
		return isset( $response['headers'][ $name ] ) ? array_values( (array) $response['headers'][ $name ] ) : array();
	}
}
