<?php
/**
 * Change history.
 *
 * @package Hardensense
 */

namespace Hardensense\Apply;

use Hardensense\Core\Store;

defined( 'ABSPATH' ) || exit;

/**
 * Remembers the last changes and how they ended.
 */
final class History {

	const KEEP = 50;

	/**
	 * Adds an entry.
	 *
	 * @param string $result  applied, rolled_back or off_switch.
	 * @param array  $details Optional: snapshot, on, off, broken, reason.
	 */
	public function add( $result, array $details ) {
		$entries = $this->all();
		array_unshift(
			$entries,
			array_merge(
				$details,
				array(
					'result' => $result,
					'time'   => time(),
					'user'   => get_current_user_id(),
				)
			)
		);
		Store::set( Store::HISTORY, array_slice( $entries, 0, self::KEEP ) );
	}

	/**
	 * Entries, newest first.
	 *
	 * @return array
	 */
	public function all() {
		$entries = Store::get( Store::HISTORY, array() );
		return is_array( $entries ) ? $entries : array();
	}
}
