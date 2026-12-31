<?php
/**
 * Source of known vulnerabilities.
 *
 * @package Hardensense
 */

namespace Hardensense\Inventory;

defined( 'ABSPATH' ) || exit;

/**
 * Looks up installed components in one vulnerability database.
 */
interface Provider {

	/**
	 * Looks up components.
	 *
	 * The result holds: checked (keys that were really looked up), found (findings), known (keys that the database has heard of), error (code or empty), retry (seconds to wait, or 0) and left (requests left today, or null).
	 *
	 * @param array  $components From Components::all().
	 * @param string $key        API key of the owner.
	 * @return array
	 */
	public function look_up( array $components, $key );
}
