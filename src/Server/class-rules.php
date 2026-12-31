<?php
/**
 * Server rules files.
 *
 * @package Hardensense
 */

namespace Hardensense\Server;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Writes rules only inside our marked block, and only in the two files listed by paths().
 */
final class Rules {

	const ROOT    = 'root';
	const UPLOADS = 'uploads';

	const BEGIN = '# BEGIN Hardensense';
	const END   = '# END Hardensense';

	/**
	 * Server detector.
	 *
	 * @var Detector
	 */
	private $detector;

	/**
	 * Sets up the rules.
	 *
	 * @param Detector $detector Server detector.
	 */
	public function __construct( Detector $detector ) {
		$this->detector = $detector;
	}

	/**
	 * Server type.
	 *
	 * @return string
	 */
	public function server() {
		return $this->detector->detect();
	}

	/**
	 * Files the plugin may write, by target. Nothing outside this list is ever written.
	 *
	 * @return string[]
	 */
	public function paths() {
		$paths = array();
		$home  = $this->home_path();
		if ( null !== $home ) {
			$paths[ self::ROOT ] = $home . '.htaccess';
		}
		$uploads = wp_upload_dir( null, false );
		if ( empty( $uploads['error'] ) && ! empty( $uploads['basedir'] ) ) {
			$paths[ self::UPLOADS ] = trailingslashit( $uploads['basedir'] ) . '.htaccess';
		}
		return $paths;
	}

	/**
	 * Folder that serves the home page.
	 *
	 * Core's get_home_path() relies on the running script, which is wrong during REST requests when WordPress has its own folder.
	 *
	 * @return string|null Null when it can't be worked out.
	 */
	public function home_path() {
		$home = untrailingslashit( set_url_scheme( get_option( 'home' ), 'http' ) );
		$site = untrailingslashit( set_url_scheme( get_option( 'siteurl' ), 'http' ) );
		$root = untrailingslashit( wp_normalize_path( ABSPATH ) );
		if ( 0 !== strcasecmp( $home, $site ) ) {
			if ( 0 !== stripos( $site, $home . '/' ) ) {
				return null;
			}
			$folder = substr( $site, strlen( $home ) );
			if ( substr( $root, -strlen( $folder ) ) !== $folder ) {
				return null;
			}
			$root = substr( $root, 0, -strlen( $folder ) );
		}
		return trailingslashit( $root );
	}

	/**
	 * Collects the rules of the given controls.
	 *
	 * @param \Hardensense\Modules\Module[] $modules Controls that are on.
	 * @return array Lines by target.
	 */
	public function compile( array $modules ) {
		$rules  = array();
		$server = $this->server();
		foreach ( $modules as $module ) {
			foreach ( $module->server_rules( $server ) as $target => $lines ) {
				$rules[ $target ] = array_merge( isset( $rules[ $target ] ) ? $rules[ $target ] : array(), $lines );
			}
		}
		return $rules;
	}

	/**
	 * Works out the new content of each rules file. Files that would not change are left out.
	 *
	 * @param array $rules Lines by target.
	 * @return array|WP_Error Content by target.
	 */
	public function plan( array $rules ) {
		$plan = array();
		if ( ! Detector::reads_htaccess( $this->server() ) ) {
			// A block written earlier, before a move to another server, can still be removed.
			$rules = array();
		}
		$paths = $this->paths();
		foreach ( array_keys( $rules ) as $target ) {
			if ( ! isset( $paths[ $target ] ) ) {
				return new WP_Error( 'hardensense_no_path', __( 'Hardensense could not work out where your server rules file is. Nothing was changed.', 'hardensense-security' ) );
			}
		}
		foreach ( $paths as $target => $path ) {
			$old = $this->read( $path );
			if ( is_wp_error( $old ) ) {
				return $old;
			}
			$new = $this->merge( (string) $old, isset( $rules[ $target ] ) ? $rules[ $target ] : array() );
			if ( is_wp_error( $new ) ) {
				return $new;
			}
			if ( (string) $old === $new ) {
				continue;
			}
			if ( ! $this->is_writable( $path ) ) {
				/* translators: %s: file path. */
				return new WP_Error( 'hardensense_not_writable', sprintf( __( 'WordPress may not write to %s. Nothing was changed.', 'hardensense-security' ), $path ) );
			}
			$plan[ $target ] = $new;
		}
		return $plan;
	}

	/**
	 * Replaces our block in a file's content and leaves every other byte alone.
	 *
	 * @param string   $content Current content.
	 * @param string[] $lines   New lines. Empty removes the block.
	 * @return string|WP_Error
	 */
	public function merge( $content, array $lines ) {
		$begins = substr_count( $content, self::BEGIN );
		$ends   = substr_count( $content, self::END );
		if ( $begins > 1 || $begins !== $ends || ( $begins && strpos( $content, self::BEGIN ) > strpos( $content, self::END ) ) ) {
			return new WP_Error( 'hardensense_bad_markers', __( 'The Hardensense block in your server rules file was edited by hand and is incomplete. Remove its BEGIN and END lines, then try again. Nothing was changed.', 'hardensense-security' ) );
		}
		$rest = preg_replace( '/^' . preg_quote( self::BEGIN, '/' ) . '.*?' . preg_quote( self::END, '/' ) . '[^\n]*(?:\n\n?|\z)/ms', '', $content );
		if ( null === $rest ) {
			return new WP_Error( 'hardensense_bad_file', __( 'Your server rules file could not be read. Nothing was changed.', 'hardensense-security' ) );
		}
		if ( ! $lines ) {
			return $rest;
		}
		$block = self::BEGIN . "\n" . implode( "\n", $lines ) . "\n" . self::END . "\n";
		return '' === $rest ? $block : $block . "\n" . $rest;
	}

	/**
	 * Reads a file.
	 *
	 * @param string $path Path from paths().
	 * @return string|null|WP_Error Null when the file does not exist.
	 */
	public function read( $path ) {
		clearstatcache( true, $path );
		if ( ! file_exists( $path ) ) {
			return null;
		}
		$content = is_readable( $path ) ? file_get_contents( $path ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.
		if ( false === $content ) {
			/* translators: %s: file path. */
			return new WP_Error( 'hardensense_not_readable', sprintf( __( 'WordPress may not read %s. Nothing was changed.', 'hardensense-security' ), $path ) );
		}
		return $content;
	}

	/**
	 * Whether a rules file can be written, or created.
	 *
	 * @param string $path Path.
	 * @return bool
	 */
	private function is_writable( $path ) {
		return ! is_link( $path ) && wp_is_writable( dirname( $path ) ) && ( ! file_exists( $path ) || wp_is_writable( $path ) );
	}

	/**
	 * Writes or deletes a rules file.
	 *
	 * @param string        $target  Target.
	 * @param string|null   $content Content. Null, or empty for a file we created, deletes it.
	 * @param string[]|null $paths Earlier result of paths(), for when the database is gone.
	 * @return bool
	 */
	public function put( $target, $content, $paths = null ) {
		$paths = null === $paths ? $this->paths() : $paths;
		if ( ! isset( $paths[ $target ] ) ) {
			return false;
		}
		if ( null === $content ) {
			wp_delete_file( $paths[ $target ] );
			return ! file_exists( $paths[ $target ] );
		}
		return $this->write_atomic( $paths[ $target ], $content );
	}

	/**
	 * Writes a file so that the web server sees the old or the new content, never half of it.
	 *
	 * WP_Filesystem can't do this: it empties the file first, and it may need credentials that a rollback can't ask for.
	 *
	 * @param string $path    Path.
	 * @param string $content Content.
	 * @return bool
	 */
	public function write_atomic( $path, $content ) {
		// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors.Discouraged -- See above. Failures are returned.
		$temp = dirname( $path ) . '/.hardensense-' . strtolower( wp_generate_password( 12, false ) ) . '.tmp';
		$mode = file_exists( $path ) ? fileperms( $path ) & 0777 : 0644;
		if ( strlen( $content ) !== @file_put_contents( $temp, $content, LOCK_EX ) ) {
			@unlink( $temp );
			return false;
		}
		@chmod( $temp, $mode );
		if ( ! @rename( $temp, $path ) ) {
			@unlink( $temp );
			return false;
		}
		// phpcs:enable
		clearstatcache( true, $path );
		return true;
	}

	/**
	 * Removes our block from every rules file.
	 *
	 * @return true|WP_Error
	 */
	public function remove_all() {
		foreach ( $this->paths() as $target => $path ) {
			$old = $this->read( $path );
			if ( is_wp_error( $old ) ) {
				return $old;
			}
			if ( null === $old || false === strpos( $old, self::BEGIN ) ) {
				continue;
			}
			$new = $this->merge( $old, array() );
			if ( is_wp_error( $new ) ) {
				return $new;
			}
			if ( ! $this->put( $target, '' === $new ? null : $new ) ) {
				/* translators: %s: file path. */
				return new WP_Error( 'hardensense_not_writable', sprintf( __( 'Remove the Hardensense block from %s by hand. WordPress may not write to it.', 'hardensense-security' ), $path ) );
			}
		}
		return true;
	}
}
