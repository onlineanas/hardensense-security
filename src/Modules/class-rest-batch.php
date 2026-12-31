<?php
/**
 * Blocks anonymous REST batch requests.
 *
 * @package Hardensense
 */

namespace Hardensense\Modules;

use Hardensense\Apply\Health;
use Hardensense\Server\Rules;

defined( 'ABSPATH' ) || exit;

/**
 * Refuses the core route /batch/v1 for logged-out visitors. Other batch routes, such as the shop cart's, are left alone.
 */
final class Rest_Batch extends Module {

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'rest_batch';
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
		return 10;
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
			'title'       => __( 'Block anonymous REST batch requests', 'hardensense-security' ),
			'description' => __( 'Closes the route used by the July 2026 attack on WordPress core.', 'hardensense-security' ),
			'does'        => __( 'Refuses the WordPress batch route for visitors who are not logged in. It does not replace updating WordPress.', 'hardensense-security' ),
			'breaks'      => __( 'Custom front ends that send batch requests without logging in.', 'hardensense-security' ),
			'undo'        => __( 'Turn this off. The route opens again at once.', 'hardensense-security' ),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function register() {
		add_filter( 'rest_pre_dispatch', array( $this, 'refuse' ), 1, 3 );
	}

	/**
	 * Refuses the request before any part of the batch runs.
	 *
	 * @param mixed            $result  Earlier result.
	 * @param \WP_REST_Server  $server  Server.
	 * @param \WP_REST_Request $request Request.
	 * @return mixed
	 */
	public function refuse( $result, $server, $request ) {
		if ( is_user_logged_in() || 0 !== strcasecmp( '/batch/v1', untrailingslashit( $request->get_route() ) ) ) {
			return $result;
		}
		return new \WP_Error( 'hardensense_batch_refused', __( 'Log in to send batch requests.', 'hardensense-security' ), array( 'status' => 401 ) );
	}

	/**
	 * Tests the live site.
	 *
	 * @param \Hardensense\Server\Rules $rules Server rules.
	 * @return string VERIFIED, INEFFECTIVE or UNKNOWN.
	 */
	public function verify( Rules $rules ) {
		$response = Health::request( home_url( '/?rest_route=/batch/v1' ), array( 'method' => 'POST' ) );
		if ( null === $response ) {
			return self::UNKNOWN;
		}
		return in_array( $response['status'], array( 401, 403, 404 ), true ) ? self::VERIFIED : self::INEFFECTIVE;
	}
}
