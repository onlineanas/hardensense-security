<?php
/**
 * Hides usernames from visitors.
 *
 * @package Hardensense
 */

namespace Hardensense\Modules;

use Hardensense\Scan\Usernames;
use Hardensense\Server\Rules;

defined( 'ABSPATH' ) || exit;

/**
 * Hides usernames from visitors.
 */
final class User_Enum extends Module {

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'user_enum';
	}

	/**
	 * {@inheritDoc}
	 */
	public function group() {
		return 'users';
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
			'title'       => __( 'Stop username scans', 'hardensense-security' ),
			'description' => __( 'Bots collect usernames first, then guess passwords.', 'hardensense-security' ),
			'does'        => __( 'Closes the usual sources for visitors: ?author= links, the REST user list, the user sitemap and author details in embeds. Author pages that your theme links to stay open.', 'hardensense-security' ),
			'breaks'      => __( 'Headless sites or apps that read authors from the REST API without logging in.', 'hardensense-security' ),
			'undo'        => __( 'Turn this off. The sources open again at once.', 'hardensense-security' ),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function register() {
		add_action( 'parse_request', array( $this, 'refuse_author_links' ), 1 );
		add_filter( 'rest_pre_dispatch', array( $this, 'refuse_rest' ), 2, 3 );
		add_filter( 'wp_sitemaps_add_provider', array( $this, 'drop_sitemap' ), 10, 2 );
		add_filter( 'oembed_response_data', array( $this, 'drop_embed_author' ), 99 );
	}

	/**
	 * Answers ?author=1 with the theme's own "not found" page.
	 *
	 * @param \WP $wp Request.
	 */
	public function refuse_author_links( $wp ) {
		if ( ! empty( $wp->query_vars['author'] ) && ! is_admin() && ! is_user_logged_in() ) {
			$wp->query_vars = array( 'error' => '404' );
		}
	}

	/**
	 * Refuses the user list to people who don't write on the site.
	 *
	 * @param mixed            $result  Earlier result.
	 * @param \WP_REST_Server  $server  Server.
	 * @param \WP_REST_Request $request Request.
	 * @return mixed
	 */
	public function refuse_rest( $result, $server, $request ) {
		if ( ! defined( 'REST_REQUEST' ) || ! preg_match( '#^/wp/v2/users(/|$)#i', $request->get_route() ) ) {
			return $result;
		}
		if ( current_user_can( 'edit_posts' ) || current_user_can( 'list_users' ) || ( is_user_logged_in() && preg_match( '#^/wp/v2/users/me(/|$)#i', $request->get_route() ) ) ) {
			return $result;
		}
		return new \WP_Error( 'hardensense_users_refused', __( 'You may not see the users of this site.', 'hardensense-security' ), array( 'status' => rest_authorization_required_code() ) );
	}

	/**
	 * Leaves users out of the sitemap.
	 *
	 * @param mixed  $provider Sitemap provider.
	 * @param string $name     Name.
	 * @return mixed
	 */
	public function drop_sitemap( $provider, $name ) {
		return 'users' === $name ? false : $provider;
	}

	/**
	 * Leaves the author out of embeds on other sites.
	 *
	 * @param array $data Embed data.
	 * @return array
	 */
	public function drop_embed_author( $data ) {
		unset( $data['author_name'], $data['author_url'] );
		return $data;
	}

	/**
	 * Tests the live site.
	 *
	 * @param Rules $rules Server rules.
	 * @return string VERIFIED, INEFFECTIVE or UNKNOWN.
	 */
	public function verify( Rules $rules ) {
		unset( $rules );
		$states = array_intersect_key( Usernames::scan(), array_flip( Usernames::CLOSED_BY_USER_ENUM ) );
		if ( in_array( Usernames::OPEN, $states, true ) ) {
			return self::INEFFECTIVE;
		}
		return in_array( Usernames::UNKNOWN, $states, true ) ? self::UNKNOWN : self::VERIFIED;
	}
}
