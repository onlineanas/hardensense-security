<?php
/**
 * Username leak scan.
 *
 * @package Hardensense
 */

namespace Hardensense\Scan;

use Hardensense\Apply\Health;

defined( 'ABSPATH' ) || exit;

/**
 * Looks at this site the way a bot does when it collects usernames. The names that it finds are never stored.
 */
final class Usernames {

	const OPEN    = 'open';
	const CLOSED  = 'closed';
	const UNKNOWN = 'unknown';

	const CLOSED_BY_USER_ENUM = array( 'author_link', 'rest_users', 'sitemap', 'embed' );

	const TELLING_CODES = array( 'invalid_username', 'invalid_email', 'invalidcombo', 'incorrect_password' );

	/**
	 * Tests every known source.
	 *
	 * @return array State by source.
	 */
	public static function scan() {
		$authors = get_users(
			array(
				'number'              => 1,
				'has_published_posts' => array( 'post' ),
				'fields'              => array( 'ID', 'user_login', 'user_nicename', 'display_name' ),
				'orderby'             => 'ID',
			)
		);
		if ( ! $authors ) {
			$authors = get_users(
				array(
					'number' => 1,
					'fields' => array( 'ID', 'user_login', 'user_nicename', 'display_name' ),
				)
			);
		}
		if ( ! $authors ) {
			return array_fill_keys( array_merge( self::CLOSED_BY_USER_ENUM, array( 'login_message' ) ), self::UNKNOWN );
		}
		$author = $authors[0];
		$link   = Health::page( add_query_arg( 'author', $author->ID, home_url( '/' ) ) );
		$to     = Health::header( $link, 'location' );
		// A redirect to anywhere else, such as the home page, tells nothing.
		$told  = ( $to && false !== strpos( $to[0], $author->user_nicename ) ) || ( $link && 200 === $link['status'] );
		$users = Health::page( home_url( '/?rest_route=/wp/v2/users' ) );
		$map   = Health::page( home_url( get_option( 'permalink_structure' ) ? '/wp-sitemap-users-1.xml' : '/?sitemap=users&paged=1' ) );
		return array(
			'author_link'   => self::state( $link, $told ),
			'rest_users'    => self::state( $users, $users && 200 === $users['status'] && false !== strpos( $users['body'], '"slug"' ) ),
			'sitemap'       => self::state( $map, $map && 200 === $map['status'] && false !== strpos( $map['body'], $author->user_nicename ) && false !== strpos( $map['body'], '<urlset' ) ),
			'embed'         => self::embed(),
			'login_message' => self::login_message(),
			'display_name'  => $author->display_name === $author->user_login ? self::OPEN : self::CLOSED,
			'author_slug'   => sanitize_title( $author->user_login ) === $author->user_nicename ? self::OPEN : self::CLOSED,
		);
	}

	/**
	 * Whether the login page tells that a name does not exist.
	 *
	 * Asks WordPress directly with a made-up name. A real failed login could make other plugins lock this server out.
	 *
	 * @return string
	 */
	public static function login_message() {
		$error = apply_filters( 'authenticate', null, 'no-user-' . strtolower( wp_generate_password( 12, false ) ), wp_generate_password() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core filter.
		if ( ! is_wp_error( $error ) ) {
			return self::UNKNOWN;
		}
		return array_intersect( self::TELLING_CODES, $error->get_error_codes() ) ? self::OPEN : self::CLOSED;
	}

	/**
	 * Whether embeds name the author.
	 *
	 * @return string
	 */
	private static function embed() {
		$posts = get_posts(
			array(
				'numberposts' => 1,
				'fields'      => 'ids',
			)
		);
		if ( ! $posts ) {
			return self::UNKNOWN;
		}
		$response = Health::page( add_query_arg( 'url', rawurlencode( get_permalink( $posts[0] ) ), home_url( '/?rest_route=/oembed/1.0/embed' ) ) );
		return self::state( $response, $response && 200 === $response['status'] && false !== strpos( $response['body'], '"author_name"' ) );
	}

	/**
	 * State of one source.
	 *
	 * @param array|null $response Response.
	 * @param bool       $told     Whether it gave a name away.
	 * @return string
	 */
	private static function state( $response, $told ) {
		if ( null === $response || $response['status'] >= 500 ) {
			return self::UNKNOWN;
		}
		return $told ? self::OPEN : self::CLOSED;
	}
}
