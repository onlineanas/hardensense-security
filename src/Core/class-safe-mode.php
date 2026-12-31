<?php
/**
 * Emergency off switch.
 *
 * @package Hardensense
 */

namespace Hardensense\Core;

use Hardensense\Server\Rules;

defined( 'ABSPATH' ) || exit;

/**
 * Turns everything off through define( 'HARDENSENSE_DISABLE', true ) or WP-CLI.
 */
final class Safe_Mode {

	/**
	 * Whether the wp-config.php switch is on.
	 *
	 * @return bool
	 */
	public static function is_on() {
		return defined( 'HARDENSENSE_DISABLE' ) && HARDENSENSE_DISABLE;
	}

	/**
	 * Pauses the plugin and removes its server rules at once, with no tests.
	 *
	 * @param Settings $settings Settings.
	 * @param Rules    $rules    Server rules.
	 * @return true|\WP_Error
	 */
	public static function turn_off( Settings $settings, Rules $rules ) {
		$current           = $settings->get();
		$current['paused'] = true;
		$settings->save( $current );
		Store::delete( Store::PENDING );
		return $rules->remove_all();
	}
}
