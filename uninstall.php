<?php
/**
 * Removes the plugin's data, unless the user chose to keep it.
 *
 * @package Hardensense
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

if ( version_compare( PHP_VERSION, '7.4', '<' ) ) {
	return;
}

if ( ! defined( 'HARDENSENSE_DIR' ) ) {
	define( 'HARDENSENSE_VERSION', '0' );
	define( 'HARDENSENSE_DIR', __DIR__ );
}
require_once __DIR__ . '/src/autoload.php';

( static function () {
	// Server rules never stay behind, whatever the user chose about data.
	( new Hardensense\Server\Rules( new Hardensense\Server\Detector() ) )->remove_all();

	Hardensense\Inventory\Scanner::stop();
	$settings = Hardensense\Core\Store::get( Hardensense\Core\Store::SETTINGS, array() );
	if ( ! empty( $settings['keep_data'] ) ) {
		return;
	}
	( new Hardensense\Apply\Storage() )->destroy();
	foreach ( Hardensense\Core\Store::keys() as $key ) {
		Hardensense\Core\Store::delete( $key );
	}
	delete_site_transient( Hardensense\Core\Store::SCAN );
	Hardensense\Core\Store::delete( Hardensense\Server\Detector::OPTION );
} )();
