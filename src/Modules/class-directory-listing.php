<?php
/**
 * Turns off directory listing.
 *
 * @package Hardensense
 */

namespace Hardensense\Modules;

use Hardensense\Apply\Health;
use Hardensense\Server\Detector;
use Hardensense\Server\Rules;

defined( 'ABSPATH' ) || exit;

/**
 * Stops the server from listing files in folders that have no index file.
 */
final class Directory_Listing extends Module {

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'directory_listing';
	}

	/**
	 * {@inheritDoc}
	 */
	public function group() {
		return 'server';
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
		return self::SAFE;
	}

	/**
	 * {@inheritDoc}
	 */
	public function texts() {
		return array(
			'title'       => __( 'Turn off directory listing', 'hardensense-security' ),
			'description' => __( 'Stops visitors from browsing the files in your folders.', 'hardensense-security' ),
			'does'        => __( 'Adds a server rule that hides file lists. Files that people link to still open.', 'hardensense-security' ),
			'breaks'      => __( 'Folders that you share on purpose as a file list.', 'hardensense-security' ),
			'undo'        => __( 'Turn this off, or restore an earlier snapshot.', 'hardensense-security' ),
		);
	}

	/**
	 * Rules to write, by rule file.
	 *
	 * @param string $server Server name, see Detector.
	 * @return array<string,string[]>
	 */
	public function server_rules( $server ) {
		if ( Detector::NGINX === $server ) {
			return array( Rules::ROOT => array( 'autoindex off;' ) );
		}
		if ( Detector::IIS === $server ) {
			return array( Rules::ROOT => array( '<configuration><system.webServer><directoryBrowse enabled="false" /></system.webServer></configuration>' ) );
		}
		return array( Rules::ROOT => array( 'Options -Indexes' ) );
	}

	/**
	 * Makes a folder with one file in it, opens the folder and deletes both.
	 *
	 * @param \Hardensense\Server\Rules $rules Server rules.
	 * @return string VERIFIED, INEFFECTIVE or UNKNOWN.
	 */
	public function verify( Rules $rules ) {
		$uploads = wp_upload_dir( null, false );
		$token   = 'hardensense-test-' . strtolower( wp_generate_password( 20, false ) );
		$dir     = trailingslashit( $uploads['basedir'] ) . $token;
		$file    = $dir . '/listed.txt';
		if ( ! wp_mkdir_p( $dir ) || false === $rules->write_atomic( $file, 'test' ) ) {
			return self::UNKNOWN;
		}
		$response = Health::request( trailingslashit( $uploads['baseurl'] ) . $token . '/' );
		wp_delete_file( $file );
		rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Our own empty folder.
		if ( null === $response || $response['status'] >= 500 ) {
			return self::UNKNOWN;
		}
		return false === strpos( $response['body'], 'listed.txt' ) ? self::VERIFIED : self::INEFFECTIVE;
	}
}
