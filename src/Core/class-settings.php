<?php
/**
 * Settings.
 *
 * @package Hardensense
 */

namespace Hardensense\Core;

use Hardensense\Headers\Sources;

defined( 'ABSPATH' ) || exit;

/**
 * Validates and stores what the user switched on.
 */
final class Settings {

	const SCHEMA = 1;

	/**
	 * Control registry.
	 *
	 * @var Registry
	 */
	private $registry;

	/**
	 * Sets up the settings.
	 *
	 * @param Registry $registry Control registry.
	 */
	public function __construct( Registry $registry ) {
		$this->registry = $registry;
	}

	/**
	 * Current settings, complete and valid whatever is stored.
	 *
	 * @return array
	 */
	public function get() {
		return $this->sanitize( Store::get( Store::SETTINGS, array() ) );
	}

	/**
	 * Saves settings without testing them. Use Apply\Runner for changes a user makes.
	 *
	 * @param array $settings Settings.
	 */
	public function save( array $settings ) {
		Store::set( Store::SETTINGS, $this->sanitize( $settings ) );
	}

	/**
	 * Returns settings that only hold known keys with the right types.
	 *
	 * @param mixed $raw Untrusted settings.
	 * @return array
	 */
	public function sanitize( $raw ) {
		$raw     = is_array( $raw ) ? $raw : array();
		$modules = isset( $raw['modules'] ) && is_array( $raw['modules'] ) ? $raw['modules'] : array();
		$clean   = array(
			'schema'    => self::SCHEMA,
			'paused'    => ! empty( $raw['paused'] ),
			'keep_data' => ! empty( $raw['keep_data'] ),
			'modules'   => array(),
			'options'   => array(),
		);
		$options = isset( $raw['options'] ) && is_array( $raw['options'] ) ? $raw['options'] : array();
		foreach ( $this->registry->all() as $id => $module ) {
			$clean['modules'][ $id ] = isset( $modules[ $id ] ) && true === filter_var( $modules[ $id ], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE );
			foreach ( $module->options() as $key => $option ) {
				$value                           = isset( $options[ $id ][ $key ] ) ? $options[ $id ][ $key ] : null;
				$clean['options'][ $id ][ $key ] = self::clean_option( $option, $value );
			}
		}
		return $clean;
	}

	/**
	 * Returns a valid value for one option.
	 *
	 * @param array $option Option from Module::options().
	 * @param mixed $value  Untrusted value.
	 * @return string|string[]
	 */
	private static function clean_option( array $option, $value ) {
		switch ( $option['type'] ) {
			case 'select':
				return is_scalar( $value ) && isset( $option['choices'][ (string) $value ] ) ? (string) $value : $option['default'];
			case 'multi':
				return is_array( $value ) ? array_values( array_intersect( array_map( 'strval', array_keys( $option['choices'] ) ), array_filter( $value, 'is_string' ) ) ) : $option['default'];
			case 'list':
				if ( ! is_array( $value ) ) {
					return $option['default'];
				}
				$lines = array_map( 'trim', array_filter( $value, 'is_string' ) );
				return array_slice( array_values( array_unique( preg_grep( '#^/[A-Za-z0-9_.*/-]{1,100}$#', $lines ) ) ), 0, 50 );
			case 'sources':
				$lines = array();
				foreach ( is_array( $value ) ? array_slice( $value, 0, 200 ) : array() as $line ) {
					if ( is_string( $line ) && Sources::valid( trim( $line ), $option['directive'] ) ) {
						$lines[] = trim( $line );
					}
				}
				return array_slice( array_values( array_unique( $lines ) ), 0, 50 );
			default:
				$text = is_string( $value ) ? sanitize_text_field( $value ) : '';
				return '' === $text ? $option['default'] : ( function_exists( 'mb_substr' ) ? mb_substr( $text, 0, 200 ) : substr( $text, 0, 200 ) );
		}
	}

	/**
	 * Merges a partial change into the current settings.
	 *
	 * @param array $changes Any of paused, keep_data, modules and options.
	 * @return array
	 */
	public function merge( array $changes ) {
		$next = $this->get();
		foreach ( array( 'paused', 'keep_data' ) as $key ) {
			if ( isset( $changes[ $key ] ) ) {
				$next[ $key ] = (bool) $changes[ $key ];
			}
		}
		if ( isset( $changes['modules'] ) && is_array( $changes['modules'] ) ) {
			$next['modules'] = array_merge( $next['modules'], array_intersect_key( $changes['modules'], $next['modules'] ) );
		}
		if ( isset( $changes['options'] ) && is_array( $changes['options'] ) ) {
			foreach ( $changes['options'] as $id => $values ) {
				if ( isset( $next['options'][ $id ] ) && is_array( $values ) ) {
					$next['options'][ $id ] = array_merge( $next['options'][ $id ], $values );
				}
			}
		}
		return $this->sanitize( $next );
	}

	/**
	 * Controls that are in force for the given settings.
	 *
	 * @param array $settings Settings.
	 * @return \Hardensense\Modules\Module[]
	 */
	public function active_modules( array $settings ) {
		if ( ! empty( $settings['paused'] ) ) {
			return array();
		}
		$active = array();
		foreach ( $this->configured( $settings ) as $id => $module ) {
			if ( ! empty( $settings['modules'][ $id ] ) ) {
				$active[ $id ] = $module;
			}
		}
		return $active;
	}

	/**
	 * All controls with the options of the given settings.
	 *
	 * @param array $settings Settings.
	 * @return \Hardensense\Modules\Module[]
	 */
	public function configured( array $settings ) {
		$modules = array();
		foreach ( $this->registry->all() as $id => $module ) {
			$modules[ $id ] = $module->with( isset( $settings['options'][ $id ] ) ? $settings['options'][ $id ] : array() );
		}
		return $modules;
	}
}
