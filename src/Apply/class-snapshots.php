<?php
/**
 * Snapshots.
 *
 * @package Hardensense
 */

namespace Hardensense\Apply;

use Hardensense\Server\Rules;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Saves the settings and server rules files as they were. Never copies wp-config.php, which holds the database password.
 */
final class Snapshots {

	const KEEP = 20;

	/**
	 * Snapshot folder.
	 *
	 * @var Storage
	 */
	private $storage;

	/**
	 * Server rules.
	 *
	 * @var Rules
	 */
	private $rules;

	/**
	 * Sets up the snapshots.
	 *
	 * @param Storage $storage Snapshot folder.
	 * @param Rules   $rules   Server rules.
	 */
	public function __construct( Storage $storage, Rules $rules ) {
		$this->storage = $storage;
		$this->rules   = $rules;
	}

	/**
	 * Saves a snapshot. Rules files are kept as plain files, so that they can be copied back by hand.
	 *
	 * @param array $settings Current settings.
	 * @return string|WP_Error Snapshot id.
	 */
	public function create( array $settings ) {
		$error = new WP_Error( 'hardensense_no_snapshot', __( 'A snapshot could not be saved, so nothing was changed. Check that WordPress can write to the uploads folder.', 'hardensense-security' ) );
		$base  = $this->storage->dir();
		if ( null === $base ) {
			return $error;
		}
		$id  = gmdate( 'Ymd-His' ) . '-' . strtolower( wp_generate_password( 8, false ) );
		$dir = $base . '/' . $id;
		if ( ! wp_mkdir_p( $dir ) ) {
			return $error;
		}
		$manifest = array(
			'plugin'   => HARDENSENSE_VERSION,
			'time'     => time(),
			'settings' => $settings,
			'files'    => array(),
		);
		foreach ( $this->rules->paths() as $target => $path ) {
			$content = $this->rules->read( $path );
			if ( is_wp_error( $content ) ) {
				return $content;
			}
			$manifest['files'][ $target ] = array(
				'path'   => $path,
				'exists' => null !== $content,
				'hash'   => null === $content ? '' : hash( 'sha256', $content ),
			);
			if ( null !== $content && ! $this->rules->write_atomic( $dir . '/' . $target . '.htaccess.txt', $content ) ) {
				return $error;
			}
		}
		if ( ! $this->rules->write_atomic( $dir . '/manifest.json', (string) wp_json_encode( $manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) ) ) {
			return $error;
		}
		$this->prune( $id );
		return $id;
	}

	/**
	 * Reads a snapshot and checks that it is intact.
	 *
	 * @param string $id Snapshot id.
	 * @return array|WP_Error Settings, and content by target.
	 */
	public function read( $id ) {
		$missing = new WP_Error( 'hardensense_snapshot_missing', __( 'This snapshot is missing or damaged.', 'hardensense-security' ), array( 'status' => 404 ) );
		$base    = $this->storage->dir();
		if ( null === $base || ! self::is_id( $id ) ) {
			return $missing;
		}
		$json     = $this->rules->read( $base . '/' . $id . '/manifest.json' );
		$manifest = is_string( $json ) ? json_decode( $json, true ) : null;
		if ( ! is_array( $manifest ) || ! isset( $manifest['settings'], $manifest['files'] ) ) {
			return $missing;
		}
		$files = array();
		foreach ( $manifest['files'] as $target => $file ) {
			$files[ $target ] = null;
			if ( $file['exists'] ) {
				$content = in_array( $target, array( Rules::ROOT, Rules::UPLOADS ), true ) ? $this->rules->read( $base . '/' . $id . '/' . $target . '.htaccess.txt' ) : null;
				if ( ! is_string( $content ) || ! hash_equals( $file['hash'], hash( 'sha256', $content ) ) ) {
					return $missing;
				}
				$files[ $target ] = $content;
			}
		}
		return array(
			'settings' => $manifest['settings'],
			'files'    => $files,
		);
	}

	/**
	 * Ids of the saved snapshots, newest first.
	 *
	 * @return string[]
	 */
	public function ids() {
		$base = $this->storage->dir();
		$ids  = null === $base ? array() : array_filter( (array) scandir( $base ), array( __CLASS__, 'is_id' ) );
		rsort( $ids );
		return array_values( $ids );
	}

	/**
	 * Whether a string is a snapshot id. Also keeps path tricks out.
	 *
	 * @param mixed $id Value.
	 * @return bool
	 */
	public static function is_id( $id ) {
		return is_string( $id ) && 1 === preg_match( '/\A\d{8}-\d{6}-[a-z0-9]{8}\z/', $id );
	}

	/**
	 * Deletes the oldest snapshots.
	 *
	 * @param string $current Snapshot that must stay.
	 */
	private function prune( $current ) {
		foreach ( array_slice( $this->ids(), self::KEEP ) as $id ) {
			if ( $id !== $current ) {
				$this->storage->delete_tree( $this->storage->dir() . '/' . $id );
			}
		}
	}
}
