<?php
/**
 * Turns off XML-RPC.
 *
 * @package Hardensense
 */

namespace Hardensense\Modules;

use Hardensense\Apply\Health;
use Hardensense\Server\Rules;

defined( 'ABSPATH' ) || exit;

/**
 * Turns off XML-RPC.
 */
final class Xmlrpc extends Module {

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'xmlrpc';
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
		return self::TEST_FIRST;
	}

	/**
	 * {@inheritDoc}
	 */
	public function texts() {
		return array(
			'title'       => __( 'Turn off XML-RPC', 'hardensense-security' ),
			'description' => __( 'Closes an old remote login that lets bots try many passwords at once.', 'hardensense-security' ),
			'does'        => __( 'Refuses every request to xmlrpc.php and removes the link that points to it.', 'hardensense-security' ),
			'breaks'      => __( 'Jetpack, the WordPress mobile app with a username and password, and older publishing tools.', 'hardensense-security' ),
			'undo'        => __( 'Turn this off. XML-RPC answers again at once.', 'hardensense-security' ),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function register() {
		remove_action( 'wp_head', 'rsd_link' );
		if ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) {
			status_header( 403 );
			header( 'Content-Type: text/plain; charset=utf-8' );
			exit( 'XML-RPC is turned off on this site.' );
		}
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
		return self::result( $response, $response && in_array( $response['status'], array( 401, 403, 404, 405, 410 ), true ) );
	}
}
