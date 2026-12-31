<?php
/**
 * Turns off pingbacks and trackbacks.
 *
 * @package Hardensense
 */

namespace Hardensense\Modules;

use Hardensense\Apply\Health;
use Hardensense\Server\Rules;

defined( 'ABSPATH' ) || exit;

/**
 * Turns off pingbacks and trackbacks.
 */
final class Pingbacks extends Module {

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'pingbacks';
	}

	/**
	 * {@inheritDoc}
	 */
	public function group() {
		return 'rest';
	}

	/**
	 * {@inheritDoc}
	 */
	public function weight() {
		return 5;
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
			'title'       => __( 'Turn off pingbacks and trackbacks', 'hardensense-security' ),
			'description' => __( 'Stops others from using your site to attack other sites.', 'hardensense-security' ),
			'does'        => __( 'Removes the pingback methods and closes pings on every post. The setting stored in your posts is not changed.', 'hardensense-security' ),
			'breaks'      => __( 'You no longer get a notice when another blog links to you.', 'hardensense-security' ),
			'undo'        => __( 'Turn this off. Pings work again as each post says.', 'hardensense-security' ),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function register() {
		add_filter( 'xmlrpc_methods', array( $this, 'drop_methods' ), 99 );
		add_filter( 'wp_headers', array( $this, 'drop_header' ), 99 );
		add_filter( 'pings_open', '__return_false', 99 );
	}

	/**
	 * Removes the pingback methods.
	 *
	 * @param array $methods Methods.
	 * @return array
	 */
	public function drop_methods( $methods ) {
		unset( $methods['pingback.ping'], $methods['pingback.extensions.getPingbacks'] );
		return $methods;
	}

	/**
	 * Removes the header that announces pingbacks.
	 *
	 * @param array $headers Headers.
	 * @return array
	 */
	public function drop_header( $headers ) {
		unset( $headers['X-Pingback'] );
		return $headers;
	}

	/**
	 * Tests the live site.
	 *
	 * @param Rules $rules Server rules.
	 * @return string VERIFIED, INEFFECTIVE or UNKNOWN.
	 */
	public function verify( Rules $rules ) {
		unset( $rules );
		$response = Health::request(
			site_url( 'xmlrpc.php' ),
			array(
				'method' => 'POST',
				'body'   => '<?xml version="1.0"?><methodCall><methodName>system.listMethods</methodName></methodCall>',
			)
		);
		return self::result( $response, $response && false === strpos( $response['body'], 'pingback.ping' ) );
	}
}
