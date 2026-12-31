<?php
/**
 * Test my site.
 *
 * @package Hardensense
 */

namespace Hardensense\Scan;

use Hardensense\Apply\Health;
use Hardensense\Core\Plugin;
use Hardensense\Core\Store;

defined( 'ABSPATH' ) || exit;

/**
 * Runs every test and keeps the last two results, so that the screen can show before and after.
 */
final class Report {

	/**
	 * Tests the site.
	 *
	 * @param Plugin $plugin Plugin.
	 * @return array
	 */
	public static function run( Plugin $plugin ) {
		$last     = Store::get( Store::REPORT );
		$controls = wp_list_pluck( $plugin->runner->verify(), 'state' );
		$report   = array(
			'time'      => time(),
			'controls'  => $controls,
			'usernames' => Usernames::scan(),
			'tls'       => Tls::scan(),
			'advice'    => Advice::find(),
			'reachable' => Health::works( Health::page( home_url( '/' ) ) ),
			'before'    => is_array( $last ) ? array(
				'time'      => $last['time'],
				'controls'  => $last['controls'],
				'usernames' => $last['usernames'],
			) : null,
		);
		Store::set( Store::REPORT, $report );
		return $report;
	}
}
