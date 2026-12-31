<?php
/**
 * Saved state.
 *
 * @package Hardensense
 */

namespace Hardensense\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes the plugin's options, network-wide on multisite.
 */
final class Store {

	const SETTINGS   = 'hardensense_settings';
	const HISTORY    = 'hardensense_history';
	const PENDING    = 'hardensense_pending';
	const CONFIRM    = 'hardensense_confirm';
	const CHECKS     = 'hardensense_checks';
	const STORAGE    = 'hardensense_storage';
	const REPORT     = 'hardensense_report';
	const CSP        = 'hardensense_csp_reports';
	const KEYS       = 'hardensense_keys';
	const SCANNER    = 'hardensense_scanner';
	const SCAN       = 'hardensense_scan';
	const SCAN_RUN   = 'hardensense_scan_run';
	const DIRECTORY  = 'hardensense_directory';
	const FILES      = 'hardensense_files';
	const QUARANTINE = 'hardensense_quarantine';

	/**
	 * Every option the plugin creates.
	 *
	 * @return string[]
	 */
	public static function keys() {
		return array( self::SETTINGS, self::HISTORY, self::PENDING, self::CONFIRM, self::CHECKS, self::STORAGE, self::REPORT, self::CSP, self::KEYS, self::SCANNER, self::SCAN, self::SCAN_RUN, self::DIRECTORY, self::FILES, self::QUARANTINE );
	}

	/**
	 * Reads an option.
	 *
	 * @param string $key           Option name.
	 * @param mixed  $default_value Value when the option is missing.
	 * @return mixed
	 */
	public static function get( $key, $default_value = null ) {
		return get_site_option( $key, $default_value );
	}

	/**
	 * Writes an option.
	 *
	 * @param string $key   Option name.
	 * @param mixed  $value New value.
	 */
	public static function set( $key, $value ) {
		update_site_option( $key, $value );
	}

	/**
	 * Deletes an option.
	 *
	 * @param string $key Option name.
	 */
	public static function delete( $key ) {
		delete_site_option( $key );
	}

	/**
	 * Reads an option straight from the database.
	 *
	 * The request that applies a change waits for a value written by another request, so it can't trust its own cache.
	 *
	 * @param string $key Option name.
	 * @return mixed Null when missing.
	 */
	public static function fresh( $key ) {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The cache is what this method avoids.
		if ( is_multisite() ) {
			$value = $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->sitemeta} WHERE meta_key = %s AND site_id = %d", $key, get_current_network_id() ) );
		} else {
			$value = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $key ) );
		}
		// phpcs:enable
		return null === $value ? null : maybe_unserialize( $value );
	}
}
