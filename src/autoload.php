<?php
/**
 * Class loader. Hardensense\Core\Safe_Mode is in src/Core/class-safe-mode.php.
 *
 * @package Hardensense
 */

defined( 'ABSPATH' ) || exit;

spl_autoload_register(
	static function ( $class_name ) {
		if ( 0 !== strpos( $class_name, 'Hardensense\\' ) ) {
			return;
		}
		$parts = explode( '\\', substr( $class_name, 12 ) );
		$file  = 'class-' . strtolower( str_replace( '_', '-', array_pop( $parts ) ) ) . '.php';
		$path  = __DIR__ . '/' . ( $parts ? implode( '/', $parts ) . '/' : '' ) . $file;
		if ( ! is_readable( $path ) ) {
			$path = str_replace( '/class-', '/interface-', $path );
		}
		if ( is_readable( $path ) ) {
			require_once $path;
		}
	}
);
