<?php
/**
 * Blocks the TRACE and TRACK methods.
 *
 * @package Hardensense
 */

namespace Hardensense\Modules;

use Hardensense\Apply\Health;
use Hardensense\Server\Detector;
use Hardensense\Server\Rules;

defined( 'ABSPATH' ) || exit;

/**
 * Blocks the TRACE and TRACK methods.
 */
final class Http_Methods extends Module {

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'http_methods';
	}

	/**
	 * {@inheritDoc}
	 */
	public function group() {
		return 'server';
	}

	/**
	 * {@inheritDoc}
	 */
	public function weight() {
		return 1;
	}

	/**
	 * {@inheritDoc}
	 */
	public function risk() {
		return self::SAFE;
	}

	/**
	 * {@inheritDoc}
	 */
	public function texts() {
		return array(
			'title'       => __( 'Block TRACE and TRACK requests', 'hardensense-security' ),
			'description' => __( 'These old test methods can echo back private headers.', 'hardensense-security' ),
			'does'        => __( 'Tests your server. If it is open, you get one line for your host to add, because Apache and Nginx only accept this in their main settings. Methods that WordPress needs, such as DELETE, stay open.', 'hardensense-security' ),
			'breaks'      => __( 'Nothing that WordPress or common plugins use.', 'hardensense-security' ),
			'undo'        => __( 'Take the line out of your server settings, and turn this off.', 'hardensense-security' ),
		);
	}

	/**
	 * Apache answers TRACE before it reads .htaccess, so a rule there would do nothing.
	 *
	 * @param string $server Server type from Server\Detector.
	 * @return string
	 */
	public function snippet( $server ) {
		$lines = array(
			Detector::APACHE => 'TraceEnable Off',
			Detector::NGINX  => 'if ($request_method ~ ^(TRACE|TRACK)$) { return 405; }',
		);
		return isset( $lines[ $server ] ) ? $lines[ $server ] : '';
	}

	/**
	 * Tests the live site.
	 *
	 * @param Rules $rules Server rules.
	 * @return string VERIFIED, INEFFECTIVE or UNKNOWN.
	 */
	public function verify( Rules $rules ) {
		unset( $rules );
		$response = Health::request( home_url( '/' ), array( 'method' => 'TRACE' ) );
		return self::result( $response, $response && $response['status'] >= 400 );
	}
}
