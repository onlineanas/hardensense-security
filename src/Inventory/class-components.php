<?php
/**
 * What is installed.
 *
 * @package Hardensense
 */

namespace Hardensense\Inventory;

defined( 'ABSPATH' ) || exit;

/**
 * Lists WordPress, PHP, the database, plugins and themes from what this site already knows. Asks nobody else.
 */
final class Components {

	/**
	 * Last day of security updates by PHP version, from php.net/supported-versions.php and php.net/eol.php.
	 */
	const PHP_UNTIL = array(
		'7.4' => '2022-11-28',
		'8.0' => '2023-11-26',
		'8.1' => '2025-12-31',
		'8.2' => '2026-12-31',
		'8.3' => '2027-12-31',
		'8.4' => '2028-12-31',
		'8.5' => '2029-12-31',
		'8.6' => '2030-12-31',
	);

	/**
	 * Everything that is installed.
	 *
	 * @return array[] By key, such as plugin:akismet/akismet.php.
	 */
	public static function all() {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/update.php';
		$list = array( 'core' => self::core() );
		foreach ( self::plugins() as $item ) {
			$list[ $item['key'] ] = $item;
		}
		foreach ( self::themes() as $item ) {
			$list[ $item['key'] ] = $item;
		}
		return $list;
	}

	/**
	 * One entry with every field.
	 *
	 * @param array $fields Known fields.
	 * @return array
	 */
	private static function item( array $fields ) {
		return array_merge(
			array(
				'key'       => '',
				'type'      => '',
				'slug'      => '',
				'name'      => '',
				'version'   => '',
				'active'    => true,
				'update'    => '',
				'directory' => false,
			),
			$fields
		);
	}

	/**
	 * WordPress.
	 *
	 * @return array
	 */
	private static function core() {
		$version = self::core_version();
		$update  = '';
		$offers  = get_site_transient( 'update_core' );
		foreach ( isset( $offers->updates ) && is_array( $offers->updates ) ? $offers->updates : array() as $offer ) {
			$new = isset( $offer->version ) ? (string) $offer->version : '';
			if ( isset( $offer->response ) && 'latest' !== $offer->response && version_compare( $new, $version, '>' ) && version_compare( $new, $update ? $update : '0', '>' ) ) {
				$update = $new;
			}
		}
		return self::item(
			array(
				'key'       => 'core',
				'type'      => 'core',
				'slug'      => 'wordpress',
				'name'      => 'WordPress',
				'version'   => $version,
				'update'    => $update,
				'directory' => true,
			)
		);
	}

	/**
	 * Version of WordPress, also when another plugin hides it.
	 *
	 * @return string
	 */
	private static function core_version() {
		$wp_version = '';
		include ABSPATH . WPINC . '/version.php';
		return $wp_version;
	}

	/**
	 * Plugins, must-use plugins and drop-ins.
	 *
	 * @return array[]
	 */
	private static function plugins() {
		$known  = get_site_transient( 'update_plugins' );
		$active = self::active_plugins();
		$list   = array();
		foreach ( get_plugins() as $file => $data ) {
			$update = isset( $known->response[ $file ] ) ? (object) $known->response[ $file ] : null;
			$entry  = $update ? $update : ( isset( $known->no_update[ $file ] ) ? (object) $known->no_update[ $file ] : null );
			$slug   = isset( $entry->slug ) && is_string( $entry->slug ) ? $entry->slug : ( false === strpos( $file, '/' ) ? basename( $file, '.php' ) : dirname( $file ) );
			$list[] = self::item(
				array(
					'key'       => 'plugin:' . $file,
					'type'      => 'plugin',
					'slug'      => sanitize_key( $slug ),
					'name'      => wp_strip_all_tags( $data['Name'] ),
					'version'   => $data['Version'],
					'active'    => in_array( $file, $active, true ),
					'update'    => isset( $update->new_version ) ? (string) $update->new_version : '',
					'directory' => isset( $entry->id ) && 0 === strpos( (string) $entry->id, 'w.org/plugins/' ),
				)
			);
		}
		foreach ( get_mu_plugins() as $file => $data ) {
			$list[] = self::item(
				array(
					'key'     => 'mu:' . $file,
					'type'    => 'mu',
					'slug'    => sanitize_key( basename( $file, '.php' ) ),
					'name'    => wp_strip_all_tags( $data['Name'] ),
					'version' => $data['Version'],
				)
			);
		}
		foreach ( get_dropins() as $file => $data ) {
			$list[] = self::item(
				array(
					'key'     => 'dropin:' . $file,
					'type'    => 'dropin',
					'slug'    => sanitize_key( basename( $file, '.php' ) ),
					'name'    => '' !== $data['Name'] ? wp_strip_all_tags( $data['Name'] ) : $file,
					'version' => $data['Version'],
				)
			);
		}
		return $list;
	}

	/**
	 * Plugins that are active on this site, or on any of the first 200 sites of a network.
	 *
	 * @return string[]
	 */
	private static function active_plugins() {
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
			foreach ( get_sites( array( 'number' => 200, 'fields' => 'ids' ) ) as $site ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short.
				$active = array_merge( $active, (array) get_blog_option( $site, 'active_plugins', array() ) );
			}
		}
		return $active;
	}

	/**
	 * Themes. A parent of the active theme is active too.
	 *
	 * @return array[]
	 */
	private static function themes() {
		$known  = get_site_transient( 'update_themes' );
		$active = array( get_stylesheet(), get_template() );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'allowedthemes', array() ) ) );
		}
		$list = array();
		foreach ( wp_get_themes( array( 'errors' => null ) ) as $slug => $theme ) {
			$update = isset( $known->response[ $slug ] ) ? (array) $known->response[ $slug ] : array();
			$entry  = $update ? $update : ( isset( $known->no_update[ $slug ] ) ? (array) $known->no_update[ $slug ] : array() );
			$list[] = self::item(
				array(
					'key'       => 'theme:' . $slug,
					'type'      => 'theme',
					'slug'      => sanitize_key( $slug ),
					'name'      => wp_strip_all_tags( $theme->get( 'Name' ) ),
					'version'   => (string) $theme->get( 'Version' ),
					'active'    => in_array( (string) $slug, $active, true ),
					'update'    => isset( $update['new_version'] ) ? (string) $update['new_version'] : '',
					'directory' => isset( $entry['url'] ) && 0 === strpos( (string) $entry['url'], 'https://wordpress.org/themes/' ),
				)
			);
		}
		return $list;
	}

	/**
	 * PHP, the database and the web server.
	 *
	 * @return array
	 */
	public static function server() {
		global $wpdb;
		$branch = PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION;
		$until  = isset( self::PHP_UNTIL[ $branch ] ) ? self::PHP_UNTIL[ $branch ] : '';
		$left   = $until ? ( strtotime( $until . ' 23:59:59 UTC' ) - time() ) / DAY_IN_SECONDS : null;
		$db     = (string) $wpdb->db_server_info();
		return array(
			'php'      => PHP_VERSION,
			'until'    => $until,
			'support'  => null === $left ? 'unknown' : ( $left < 0 ? 'ended' : ( $left < 180 ? 'ends_soon' : 'ok' ) ),
			'database' => ( false !== stripos( $db, 'maria' ) ? 'MariaDB ' : 'MySQL ' ) . $wpdb->db_version(),
			'server'   => isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : '',
		);
	}
}
