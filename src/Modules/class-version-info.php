<?php
/**
 * Removes version details from pages.
 *
 * @package Hardensense
 */

namespace Hardensense\Modules;

use Hardensense\Apply\Health;
use Hardensense\Server\Rules;

defined( 'ABSPATH' ) || exit;

/**
 * Removes version details from pages.
 */
final class Version_Info extends Module {

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'version_info';
	}

	/**
	 * {@inheritDoc}
	 */
	public function group() {
		return 'info';
	}

	/**
	 * {@inheritDoc}
	 */
	public function weight() {
		return 1;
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
			'title'       => __( 'Hide version details', 'hardensense-security' ),
			'description' => __( 'A small measure: fewer hints for bots. It does not replace updates.', 'hardensense-security' ),
			'does'        => __( 'Removes the WordPress version, old discovery links and the PHP version header from your pages. File addresses keep a code that changes with each update, so browsers still load new files.', 'hardensense-security' ),
			'breaks'      => __( 'Old desktop publishing tools that look for the discovery links.', 'hardensense-security' ),
			'undo'        => __( 'Turn this off. The details come back at once.', 'hardensense-security' ),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function register() {
		header_remove( 'X-Powered-By' );
		foreach ( array( 'wp_generator', 'rsd_link', 'wlwmanifest_link', 'wp_shortlink_wp_head' ) as $callback ) {
			remove_action( 'wp_head', $callback );
			remove_action( 'wp_head', $callback, 10 );
		}
		remove_action( 'template_redirect', 'wp_shortlink_header', 11 );
		add_filter( 'the_generator', '__return_empty_string', 99 );
		foreach ( array( 'script_loader_src', 'style_loader_src', 'script_module_loader_src' ) as $filter ) {
			add_filter( $filter, array( $this, 'hide_version' ), 99 );
		}
	}

	/**
	 * Replaces the WordPress version in a file address. Versions of plugins and themes stay.
	 *
	 * @param string $src Address.
	 * @return string
	 */
	public function hide_version( $src ) {
		$version = get_bloginfo( 'version' );
		if ( is_admin() || ! is_string( $src ) || ! preg_match( '/[?&]ver=' . preg_quote( $version, '/' ) . '(&|$)/', $src ) ) {
			return $src;
		}
		return add_query_arg( 'ver', substr( wp_hash( $version ), 0, 8 ), $src );
	}

	/**
	 * Tests the live site.
	 *
	 * @param Rules $rules Server rules.
	 * @return string VERIFIED, INEFFECTIVE or UNKNOWN.
	 */
	public function verify( Rules $rules ) {
		unset( $rules );
		$response = Health::page( home_url( '/' ) );
		if ( ! $response ) {
			return self::UNKNOWN;
		}
		$leak = '/<meta name="generator" content="WordPress|rel="EditURI"|[?&;]ver=' . preg_quote( get_bloginfo( 'version' ), '/' ) . '["\'&]/i';
		return self::result( $response, ! preg_match( $leak, $response['body'] ) && ! Health::header( $response, 'x-powered-by' ) );
	}
}
