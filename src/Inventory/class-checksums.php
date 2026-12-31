<?php
/**
 * File check.
 *
 * @package Hardensense
 */

namespace Hardensense\Inventory;

use FilesystemIterator;
use Hardensense\Core\Store;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

defined( 'ABSPATH' ) || exit;

/**
 * Compares files with the official checksums of WordPress.org. Only reads files, and never changes one.
 */
final class Checksums {

	const SHOW = 50;

	/**
	 * Checks one component and saves the result.
	 *
	 * @param array $item From Components::all().
	 * @return array
	 */
	public static function check( array $item ) {
		$result = array(
			'time'    => time(),
			'version' => $item['version'],
			'error'   => '',
			'changed' => array(),
			'missing' => array(),
			'extra'   => array(),
			'count'   => 0,
		);
		$sums   = 'core' === $item['type'] ? self::core_sums( $item['version'] ) : self::plugin_sums( $item );
		if ( ! is_array( $sums ) ) {
			$result['error'] = $sums;
		} else {
			$result = array_merge( $result, 'core' === $item['type'] ? self::compare_core( $sums ) : self::compare_plugin( $item, $sums ) );
		}
		$saved                 = array_intersect_key( self::all(), Components::all() );
		$saved[ $item['key'] ] = $result;
		Store::set( Store::FILES, $saved );
		return $result;
	}

	/**
	 * Saved results.
	 *
	 * @return array
	 */
	public static function all() {
		$saved = Store::get( Store::FILES, array() );
		return is_array( $saved ) ? $saved : array();
	}

	/**
	 * Checksums of WordPress.
	 *
	 * @param string $version Version.
	 * @return array|string MD5 by file, or an error code.
	 */
	private static function core_sums( $version ) {
		global $wp_local_package;
		$locale = isset( $wp_local_package ) ? $wp_local_package : 'en_US';
		$data   = self::fetch( sprintf( 'https://api.wordpress.org/core/checksums/1.0/?version=%s&locale=%s', rawurlencode( $version ), rawurlencode( $locale ) ) );
		return is_array( $data ) ? ( ! empty( $data['checksums'] ) && is_array( $data['checksums'] ) ? $data['checksums'] : 'none' ) : $data;
	}

	/**
	 * Checksums of a plugin.
	 *
	 * @param array $item Component.
	 * @return array|string Checksums by file, or an error code.
	 */
	private static function plugin_sums( array $item ) {
		if ( ! $item['directory'] || ! preg_match( '/^[A-Za-z0-9._-]+$/D', $item['version'] ) ) {
			return 'none';
		}
		$data = self::fetch( 'https://downloads.wordpress.org/plugin-checksums/' . rawurlencode( $item['slug'] ) . '/' . rawurlencode( $item['version'] ) . '.json' );
		return is_array( $data ) ? ( ! empty( $data['files'] ) && is_array( $data['files'] ) ? $data['files'] : 'none' ) : $data;
	}

	/**
	 * Gets a list.
	 *
	 * @param string $url Address.
	 * @return array|string
	 */
	private static function fetch( $url ) {
		$answer = wp_remote_get(
			$url,
			array(
				'timeout'             => 20,
				'redirection'         => 0,
				'limit_response_size' => 10 * MB_IN_BYTES,
				'user-agent'          => 'Hardensense/' . HARDENSENSE_VERSION,
			)
		);
		if ( 404 === (int) wp_remote_retrieve_response_code( $answer ) ) {
			return 'none';
		}
		$data = json_decode( wp_remote_retrieve_body( $answer ), true );
		return 200 === (int) wp_remote_retrieve_response_code( $answer ) && is_array( $data ) ? $data : 'no_answer';
	}

	/**
	 * Compares WordPress itself. The content folder belongs to the owner.
	 *
	 * @param array $sums MD5 by file.
	 * @return array
	 */
	private static function compare_core( array $sums ) {
		$expected = array();
		foreach ( $sums as $file => $md5 ) {
			if ( 0 !== strpos( $file, 'wp-content/' ) && 0 === validate_file( $file ) ) {
				$expected[ $file ] = array( 'md5' => $md5 );
			}
		}
		// People often delete these, and that is a good thing.
		$optional = array( 'readme.html', 'license.txt', 'wp-config-sample.php', 'wp-admin/install.php', 'wp-admin/upgrade.php' );
		return self::compare( ABSPATH, $expected, array( 'wp-admin', 'wp-includes' ), $optional );
	}

	/**
	 * Compares a plugin.
	 *
	 * @param array $item Component.
	 * @param array $sums Checksums by file.
	 * @return array
	 */
	private static function compare_plugin( array $item, array $sums ) {
		$file     = substr( $item['key'], strlen( 'plugin:' ) );
		$single   = false === strpos( $file, '/' );
		$expected = array();
		foreach ( $sums as $name => $sum ) {
			if ( is_array( $sum ) && 0 === validate_file( $name ) && ( ! $single || $name === $file ) ) {
				$expected[ $name ] = $sum;
			}
		}
		$folder = WP_PLUGIN_DIR . '/' . ( $single ? '' : dirname( $file ) . '/' );
		return self::compare( $folder, $expected, $single ? array() : array( '' ), array( 'readme.txt', 'readme.md' ) );
	}

	/**
	 * Compares a folder with a list.
	 *
	 * @param string   $base     Folder with a slash at the end.
	 * @param array    $expected Checksums by file.
	 * @param string[] $folders  Folders in which every PHP file has to be on the list.
	 * @param string[] $optional Files that may differ or be gone.
	 * @return array
	 */
	private static function compare( $base, array $expected, array $folders, array $optional ) {
		$changed = array();
		$missing = array();
		$extra   = array();
		foreach ( $expected as $file => $sum ) {
			if ( in_array( strtolower( $file ), $optional, true ) ) {
				if ( ! file_exists( $base . $file ) || 0 === strpos( strtolower( $file ), 'readme.' ) ) {
					continue;
				}
			}
			if ( ! is_file( $base . $file ) ) {
				$missing[] = $file;
			} elseif ( ! is_readable( $base . $file ) || ! self::same( $base . $file, $sum ) ) {
				$changed[] = $file;
			}
		}
		foreach ( $folders as $folder ) {
			if ( ! is_dir( $base . $folder ) ) {
				continue;
			}
			$files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $base . $folder, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::LEAVES_ONLY, RecursiveIteratorIterator::CATCH_GET_CHILD );
			foreach ( $files as $path => $info ) {
				$name = ltrim( substr( wp_normalize_path( $path ), strlen( wp_normalize_path( $base ) ) ), '/' );
				// Only files that a server may run.
				if ( ! isset( $expected[ $name ] ) && preg_match( '/\.(php\d?|phtml|phar|inc)$/i', $name ) ) {
					$extra[] = $name;
				}
			}
		}
		return array(
			'changed' => array_slice( $changed, 0, self::SHOW ),
			'missing' => array_slice( $missing, 0, self::SHOW ),
			'extra'   => array_slice( $extra, 0, self::SHOW ),
			'count'   => count( $changed ) + count( $missing ) + count( $extra ),
		);
	}

	/**
	 * Whether a file has one of the allowed checksums.
	 *
	 * @param string $path File.
	 * @param array  $sum  md5 and maybe sha256, each a text or a list.
	 * @return bool
	 */
	private static function same( $path, array $sum ) {
		$kind = isset( $sum['sha256'] ) ? 'sha256' : 'md5';
		return isset( $sum[ $kind ] ) && in_array( hash_file( $kind, $path ), (array) $sum[ $kind ], true );
	}
}
