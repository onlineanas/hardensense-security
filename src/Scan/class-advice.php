<?php
/**
 * Advice on things the plugin does not change.
 *
 * @package Hardensense
 */

namespace Hardensense\Scan;

defined( 'ABSPATH' ) || exit;

/**
 * Checks settings that only the owner or the host should change.
 */
final class Advice {

	/**
	 * Finds what needs attention.
	 *
	 * @return array Details by finding. Never holds secrets.
	 */
	public static function find() {
		$found = array();
		if ( 'https' !== wp_parse_url( home_url(), PHP_URL_SCHEME ) ) {
			$found['no_https'] = array();
		}
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_DISPLAY' ) && WP_DEBUG_DISPLAY ) {
			$found['debug_display'] = array();
		}
		if ( defined( 'WP_DEBUG_LOG' ) && true === WP_DEBUG_LOG ) {
			$found['debug_log'] = array();
		}
		if ( self::weak_salts() ) {
			$found['salts'] = array();
		}
		if ( username_exists( 'admin' ) ) {
			$found['admin_user'] = array();
		}
		if ( 'wp_' === $GLOBALS['wpdb']->base_prefix ) {
			$found['prefix'] = array();
		}
		$config = file_exists( ABSPATH . 'wp-config.php' ) ? ABSPATH . 'wp-config.php' : dirname( ABSPATH ) . '/wp-config.php';
		$mode   = '\\' === DIRECTORY_SEPARATOR || ! file_exists( $config ) ? 0 : fileperms( $config ) & 0777;
		if ( $mode & 0006 ) {
			$found['config_mode'] = array( substr( decoct( $mode | 01000 ), 1 ) );
		}
		$files = self::risky_files();
		if ( $files['phpinfo'] ) {
			$found['phpinfo'] = $files['phpinfo'];
		}
		if ( $files['copies'] ) {
			$found['copies'] = $files['copies'];
		}
		return $found;
	}

	/**
	 * Whether a login key is missing, short or used twice.
	 *
	 * @return bool
	 */
	private static function weak_salts() {
		$seen = array();
		foreach ( array( 'AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY', 'AUTH_SALT', 'SECURE_AUTH_SALT', 'LOGGED_IN_SALT', 'NONCE_SALT' ) as $name ) {
			$value = defined( $name ) ? (string) constant( $name ) : '';
			if ( strlen( $value ) < 32 || in_array( $value, $seen, true ) ) {
				return true;
			}
			$seen[] = $value;
		}
		return false;
	}

	/**
	 * Files in the main folder that show server details or hold copies of the site.
	 *
	 * @return array File names.
	 */
	private static function risky_files() {
		$found = array(
			'phpinfo' => array(),
			'copies'  => array(),
		);
		$names = is_readable( ABSPATH ) ? scandir( ABSPATH ) : array();
		foreach ( array_slice( (array) $names, 0, 2000 ) as $name ) {
			$path = ABSPATH . $name;
			if ( ! is_file( $path ) || ! is_readable( $path ) ) {
				continue;
			}
			if ( preg_match( '/\.(sql|zip|tar|t?gz|bak|old|wpress)$/i', $name ) ) {
				$found['copies'][] = $name;
			} elseif ( preg_match( '/\.php$/i', $name ) && 0 !== strpos( $name, 'wp-' ) && filesize( $path ) < 65536 ) {
				// Looks at the content, because these files have many names.
				$content = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.
				if ( preg_match( '/\bphpinfo\s*\(/i', (string) $content ) ) {
					$found['phpinfo'][] = $name;
				}
			}
		}
		return array_map(
			static function ( $names ) {
				return array_slice( $names, 0, 10 );
			},
			$found
		);
	}
}
