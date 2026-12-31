<?php
/**
 * Quarantine.
 *
 * @package Hardensense
 */

namespace Hardensense\Inventory;

use Hardensense\Apply\Storage;
use Hardensense\Core\Store;
use Hardensense\Scan\Advice;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Moves files that show server details out of the public folder, and back.
 */
final class Quarantine {

	/**
	 * Moves a file away. Only takes files that our own search has just found, so a request can't name another one.
	 *
	 * @param string $name File name in the main folder.
	 * @return true|WP_Error
	 */
	public static function add( $name ) {
		if ( ! in_array( $name, Advice::risky_files()['phpinfo'], true ) || is_link( ABSPATH . $name ) ) {
			return new WP_Error( 'hardensense_not_listed', __( 'This file is not on the list any more. Nothing was moved.', 'hardensense-security' ), array( 'status' => 409 ) );
		}
		$dir = ( new Storage() )->dir();
		if ( null === $dir || ! wp_mkdir_p( $dir . '/quarantine' ) ) {
			return self::failed();
		}
		$id = strtolower( wp_generate_password( 20, false ) );
		if ( ! wp_is_writable( ABSPATH . $name ) || ! rename( ABSPATH . $name, self::path( $dir, $id ) ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Keeps the file as it is, also without FTP details.
			return self::failed();
		}
		$saved        = self::all();
		$saved[ $id ] = array(
			'name' => $name,
			'time' => time(),
		);
		Store::set( Store::QUARANTINE, $saved );
		return true;
	}

	/**
	 * Puts a file back. Never writes over another file.
	 *
	 * @param string $id Id.
	 * @return true|WP_Error
	 */
	public static function restore( $id ) {
		$saved = self::all();
		$dir   = ( new Storage() )->dir();
		if ( null === $dir || ! isset( $saved[ $id ] ) || ! is_file( self::path( $dir, $id ) ) ) {
			return self::failed();
		}
		$name = $saved[ $id ]['name'];
		if ( basename( $name ) !== $name || file_exists( ABSPATH . $name ) ) {
			return new WP_Error( 'hardensense_file_exists', __( 'There is a new file with this name. Nothing was moved.', 'hardensense-security' ), array( 'status' => 409 ) );
		}
		if ( ! wp_is_writable( ABSPATH ) || ! rename( self::path( $dir, $id ), ABSPATH . $name ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- See above.
			return self::failed();
		}
		unset( $saved[ $id ] );
		Store::set( Store::QUARANTINE, $saved );
		return true;
	}

	/**
	 * Files in quarantine.
	 *
	 * @return array name and time by id.
	 */
	public static function all() {
		$saved = Store::get( Store::QUARANTINE, array() );
		return is_array( $saved ) ? $saved : array();
	}

	/**
	 * Place of a file. It gets a name that no server runs.
	 *
	 * @param string $dir Storage folder.
	 * @param string $id  Id.
	 * @return string
	 */
	private static function path( $dir, $id ) {
		return $dir . '/quarantine/' . $id . '.txt';
	}

	/**
	 * Error when a file can't be moved.
	 *
	 * @return WP_Error
	 */
	private static function failed() {
		return new WP_Error( 'hardensense_not_moved', __( 'The file could not be moved. Your server does not let WordPress write there. Use SFTP or your host’s file manager.', 'hardensense-security' ), array( 'status' => 500 ) );
	}
}
