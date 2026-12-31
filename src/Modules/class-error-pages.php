<?php
/**
 * Shows clean error pages.
 *
 * @package Hardensense
 */

namespace Hardensense\Modules;

use Hardensense\Apply\Health;
use Hardensense\Server\Detector;
use Hardensense\Server\Rules;

defined( 'ABSPATH' ) || exit;

/**
 * Shows clean error pages.
 */
final class Error_Pages extends Module {

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'error_pages';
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
			'title'       => __( 'Show clean error pages', 'hardensense-security' ),
			'description' => __( 'Visitors never see file paths, versions or PHP errors.', 'hardensense-security' ),
			'does'        => __( 'Replaces your server’s own blocked and server error pages, and the WordPress critical error text, with your message. Hides PHP errors from visitors. Your theme’s “not found” page stays as it is.', 'hardensense-security' ),
			'breaks'      => __( 'Nothing on a working site. You can still read errors in your log.', 'hardensense-security' ),
			'undo'        => __( 'Turn this off, or restore an earlier snapshot.', 'hardensense-security' ),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function options() {
		return array(
			'title'   => array(
				'type'    => 'text',
				'label'   => __( 'Title', 'hardensense-security' ),
				'default' => __( 'This page is not available', 'hardensense-security' ),
			),
			'message' => array(
				'type'    => 'text',
				'label'   => __( 'Message', 'hardensense-security' ),
				'default' => __( 'Please go back, or try again later.', 'hardensense-security' ),
			),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function register() {
		if ( ! defined( 'WP_CLI' ) ) {
			$old = ini_set( 'display_errors', '0' ); // phpcs:ignore WordPress.PHP.IniSet.display_errors_Disallowed -- Hiding errors from visitors is what this control is for.
			add_action(
				'init',
				static function () use ( $old ) {
					if ( false !== $old && current_user_can( 'manage_options' ) ) {
						ini_set( 'display_errors', $old ); // phpcs:ignore WordPress.PHP.IniSet.display_errors_Disallowed -- Administrators keep their own setting.
					}
				}
			);
		}
		add_filter( 'wp_php_error_message', array( $this, 'message' ), 99 );
	}

	/**
	 * Text for a page that stopped with a PHP error.
	 *
	 * @return string
	 */
	public function message() {
		return '<h1>' . esc_html( $this->option( 'title' ) ) . '</h1><p>' . esc_html( $this->option( 'message' ) ) . '</p>';
	}

	/**
	 * Rules to write, by rule file.
	 *
	 * @param string $server Server name, see Detector.
	 * @return array<string,string[]>
	 */
	public function server_rules( $server ) {
		if ( ! Detector::reads_htaccess( $server ) ) {
			return array();
		}
		$page = '<!doctype html><html><head><meta charset=utf-8><meta name=viewport content=width=device-width><meta name=robots content=noindex><title>' . esc_html( $this->option( 'title' ) ) . '</title><style>body{font:16px/1.6 system-ui,sans-serif;max-width:32em;margin:15vh auto;padding:0 24px;color:#1d2327}</style></head><body>' . $this->message() . '</body></html>';
		// Quotes, backslashes and percent signs have a meaning in Apache's own syntax.
		$page = str_replace( array( '\\', '"', '%', "\r", "\n" ), array( '&#92;', '&quot;', '&#37;', ' ', ' ' ), $page );
		return array(
			Rules::ROOT => array(
				'ErrorDocument 403 "' . $page . '"',
				'ErrorDocument 500 "' . $page . '"',
				'ErrorDocument 503 "' . $page . '"',
			),
		);
	}

	/**
	 * Tests the live site.
	 *
	 * @param Rules $rules Server rules.
	 * @return string VERIFIED, INEFFECTIVE or UNKNOWN.
	 */
	public function verify( Rules $rules ) {
		if ( ! Detector::reads_htaccess( $rules->server() ) ) {
			return self::UNKNOWN;
		}
		// Apache always refuses names that start with .ht, so this shows the "blocked" page.
		$response = Health::page( home_url( '/.htaccess' ) );
		$status   = $response ? $response['status'] : 0;
		if ( 403 !== $status ) {
			return self::UNKNOWN;
		}
		return self::result( $response, ! preg_match( '/apache|forbidden/i', $response['body'] ) );
	}
}
