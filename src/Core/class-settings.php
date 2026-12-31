<?php
/**
 * Settings.
 *
 * @package Hardensense
 */

namespace Hardensense\Core;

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
		);
		foreach ( $this->registry->all() as $id => $module ) {
			$clean['modules'][ $id ] = isset( $modules[ $id ] ) && true === filter_var( $modules[ $id ], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE );
		}
		return $clean;
	}

	/**
	 * Merges a partial change into the current settings.
	 *
	 * @param array $changes Any of paused, keep_data and modules.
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
		return array_filter(
			$this->registry->all(),
			static function ( $module ) use ( $settings ) {
				return ! empty( $settings['modules'][ $module->id() ] );
			}
		);
	}
}
