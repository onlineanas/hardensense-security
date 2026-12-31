<?php
/**
 * Limits the REST API for visitors.
 *
 * @package Hardensense
 */

namespace Hardensense\Modules;

use Hardensense\Apply\Health;
use Hardensense\Server\Rules;

defined( 'ABSPATH' ) || exit;

/**
 * Limits the REST API for visitors.
 */
final class Rest_Visitors extends Module {

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'rest_visitors';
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
		return 1;
	}

	/**
	 * {@inheritDoc}
	 */
	public function risk() {
		return self::ADVANCED;
	}

	/**
	 * {@inheritDoc}
	 */
	public function texts() {
		return array(
			'title'       => __( 'Limit the REST API for visitors', 'hardensense-security' ),
			'description' => __( 'Visitors can only use the parts you allow. Logged-in people keep full access.', 'hardensense-security' ),
			'does'        => __( 'Refuses REST requests from visitors, apart from your list. The editor, the admin and all logged-in users are never blocked.', 'hardensense-security' ),
			'breaks'      => __( 'Forms, shops, search and apps whose routes are not on the list.', 'hardensense-security' ),
			'undo'        => __( 'Turn this off. The API opens again at once.', 'hardensense-security' ),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function options() {
		return array(
			'mode'  => array(
				'type'    => 'select',
				'label'   => __( 'Visitors may use', 'hardensense-security' ),
				'default' => 'allow',
				'choices' => array(
					'allow' => __( 'Only the routes on this list', 'hardensense-security' ),
					'block' => __( 'Everything except the routes on this list', 'hardensense-security' ),
				),
			),
			'allow' => array(
				'type'    => 'list',
				'label'   => __( 'Allowed routes', 'hardensense-security' ),
				'help'    => __( 'One route on each line. Use * for anything, such as /contact-form-7/*.', 'hardensense-security' ),
				'when'    => array( 'mode' => 'allow' ),
				'default' => array( '/oembed/*', '/contact-form-7/*', '/wc/store/*', '/jetpack/*' ),
			),
			'block' => array(
				'type'    => 'list',
				'label'   => __( 'Blocked routes', 'hardensense-security' ),
				'help'    => __( 'One route on each line. Use * for anything, such as /wp/v2/comments*.', 'hardensense-security' ),
				'when'    => array( 'mode' => 'block' ),
				'default' => array( '/wp/v2/users*' ),
			),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function register() {
		add_filter( 'rest_pre_dispatch', array( $this, 'refuse' ), 2, 3 );
	}

	/**
	 * Refuses routes that visitors may not use. Requests that WordPress makes to itself are left alone.
	 *
	 * @param mixed            $result  Earlier result.
	 * @param \WP_REST_Server  $server  Server.
	 * @param \WP_REST_Request $request Request.
	 * @return mixed
	 */
	public function refuse( $result, $server, $request ) {
		if ( is_user_logged_in() || ! defined( 'REST_REQUEST' ) || '/hardensense/v1/csp-report' === $request->get_route() || $this->allows( $request->get_route() ) ) {
			return $result;
		}
		return new \WP_Error( 'hardensense_rest_refused', __( 'Log in to use this part of the site.', 'hardensense-security' ), array( 'status' => 401 ) );
	}

	/**
	 * Whether a visitor may use a route.
	 *
	 * @param string $route Route.
	 * @return bool
	 */
	public function allows( $route ) {
		$mode   = $this->option( 'mode' );
		$listed = false;
		foreach ( $this->option( $mode ) as $pattern ) {
			$regex  = '#^' . str_replace( '\*', '.*', preg_quote( untrailingslashit( $pattern ), '#' ) ) . '$#i';
			$listed = $listed || preg_match( $regex, untrailingslashit( $route ) );
		}
		return 'allow' === $mode ? $listed : ! $listed;
	}

	/**
	 * Tests the live site.
	 *
	 * @param Rules $rules Server rules.
	 * @return string VERIFIED, INEFFECTIVE or UNKNOWN.
	 */
	public function verify( Rules $rules ) {
		unset( $rules );
		$route = '/wp/v2/types';
		if ( $this->allows( $route ) ) {
			return self::UNKNOWN;
		}
		$response = Health::request( home_url( '/?rest_route=' . $route ) );
		return self::result( $response, $response && in_array( $response['status'], array( 401, 403, 404 ), true ) );
	}
}
