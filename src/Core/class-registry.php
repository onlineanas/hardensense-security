<?php
/**
 * Control registry.
 *
 * @package Hardensense
 */

namespace Hardensense\Core;

use Hardensense\Modules\Module;

defined( 'ABSPATH' ) || exit;

/**
 * Knows every control, most serious first.
 */
final class Registry {

	/**
	 * Controls by id.
	 *
	 * @var Module[]
	 */
	private $modules = array();

	/**
	 * Adds a control.
	 *
	 * @param Module $module Control.
	 */
	public function add( Module $module ) {
		$this->modules[ $module->id() ] = $module;
		uasort(
			$this->modules,
			static function ( Module $a, Module $b ) {
				return $b->weight() <=> $a->weight();
			}
		);
	}

	/**
	 * All controls.
	 *
	 * @return Module[]
	 */
	public function all() {
		return $this->modules;
	}
}
