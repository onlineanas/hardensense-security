<?php
/**
 * Snapshot folder.
 *
 * @package Hardensense
 */

namespace Hardensense\Apply;

use Hardensense\Core\Store;

defined( 'ABSPATH' ) || exit;

/**
 * Finds or makes a folder that visitors can't open.
 */
class Storage {

	/**
	 * The folder, created on first use.
	 *
	 * @return string|null Null when no place is writable.
	 */
	public function dir() {
		$saved = Store::get( Store::STORAGE );
		if ( is_string( $saved ) && $this->is_ours( $saved ) && is_dir( $saved ) && wp_is_writable( $saved ) ) {
			return $saved;
		}
		$name = 'hardensense-' . strtolower( wp_generate_password( 24, false ) );
		foreach ( $this->parents() as $parent ) {
			$dir = $parent . '/' . $name;
			if ( ! $this->allowed( $parent ) || ! wp_is_writable( $parent ) || ! wp_mkdir_p( $dir ) ) {
				continue;
			}
			chmod( $dir, 0700 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Keeps other accounts on a shared server out.
			// For the case that the folder is inside the web root.
			file_put_contents( $dir . '/.htaccess', "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Own folder.
			file_put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Own folder.
			Store::set( Store::STORAGE, $dir );
			return $dir;
		}
		return null;
	}

	/**
	 * Whether the folder is outside the web root.
	 *
	 * @param string $dir Folder.
	 * @return bool
	 */
	public function is_private( $dir ) {
		$root = $this->web_root();
		return null !== $root && 0 !== strpos( trailingslashit( wp_normalize_path( $dir ) ), trailingslashit( $root ) );
	}

	/**
	 * Deletes the folder and everything in it.
	 */
	public function destroy() {
		$dir = Store::get( Store::STORAGE );
		if ( is_string( $dir ) && $this->is_ours( $dir ) && is_dir( $dir ) ) {
			$this->delete_tree( $dir );
		}
		Store::delete( Store::STORAGE );
	}

	/**
	 * Deletes a folder inside, or equal to, the snapshot folder.
	 *
	 * @param string $dir Folder.
	 */
	public function delete_tree( $dir ) {
		$items = is_link( $dir ) ? array() : (array) scandir( $dir );
		foreach ( array_diff( $items, array( '.', '..' ) ) as $item ) {
			$path = $dir . '/' . $item;
			if ( is_dir( $path ) && ! is_link( $path ) ) {
				$this->delete_tree( $path );
			} else {
				wp_delete_file( $path );
			}
		}
		rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Own folder.
	}

	/**
	 * Places to try, most private first.
	 *
	 * @return string[]
	 */
	private function parents() {
		$parents = array();
		$root    = $this->web_root();
		if ( null !== $root && dirname( $root ) !== $root ) {
			$parents[] = dirname( $root );
		}
		$uploads   = wp_upload_dir( null, false );
		$parents[] = untrailingslashit( wp_normalize_path( $uploads['basedir'] ) );
		return $parents;
	}

	/**
	 * The web root, when known.
	 *
	 * @return string|null
	 */
	private function web_root() {
		$root = isset( $_SERVER['DOCUMENT_ROOT'] ) ? realpath( sanitize_text_field( wp_unslash( $_SERVER['DOCUMENT_ROOT'] ) ) ) : false;
		$root = $root ? wp_normalize_path( $root ) : '';
		$site = wp_normalize_path( (string) realpath( ABSPATH ) );
		// Only trust it when WordPress is inside it.
		return '' !== $root && '/' !== $root && 0 === strpos( trailingslashit( $site ), trailingslashit( $root ) ) ? untrailingslashit( $root ) : null;
	}

	/**
	 * Whether open_basedir allows a folder. Asking first avoids a PHP warning.
	 *
	 * @param string $dir Folder.
	 * @return bool
	 */
	private function allowed( $dir ) {
		$limits = array_filter( explode( PATH_SEPARATOR, (string) ini_get( 'open_basedir' ) ) );
		foreach ( $limits as $limit ) {
			if ( 0 === strpos( trailingslashit( $dir ), trailingslashit( wp_normalize_path( $limit ) ) ) ) {
				return true;
			}
		}
		return ! $limits;
	}

	/**
	 * Whether a path has the shape of a folder that dir() makes.
	 *
	 * @param string $dir Folder.
	 * @return bool
	 */
	private function is_ours( $dir ) {
		return 1 === preg_match( '~/hardensense-[a-z0-9]{24}$~', $dir ) && false === strpos( $dir, '..' ) && $this->allowed( $dir );
	}
}
