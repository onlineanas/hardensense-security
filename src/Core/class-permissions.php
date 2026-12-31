<?php
/**
 * Permissions.
 *
 * @package Hardensense
 */

namespace Hardensense\Core;

defined( 'ABSPATH' ) || exit;

/**
 * One place that decides who may manage the plugin.
 */
final class Permissions {

	/**
	 * Capability needed. Server files are shared by a whole network, so a site administrator is not enough there.
	 *
	 * @return string
	 */
	public static function capability() {
		return is_multisite() ? 'manage_network_options' : 'manage_options';
	}

	/**
	 * Whether the current user may manage the plugin.
	 *
	 * @return bool
	 */
	public static function can_manage() {
		return current_user_can( self::capability() );
	}
}
