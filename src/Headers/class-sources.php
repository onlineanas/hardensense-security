<?php
/**
 * Sources of a Content Security Policy.
 *
 * @package Hardensense
 */

namespace Hardensense\Headers;

defined( 'ABSPATH' ) || exit;

/**
 * Knows which sources are valid, which services need which sources, and whether a list covers an address.
 */
final class Sources {

	/**
	 * Directives that the user can add addresses to.
	 */
	const DIRECTIVES = array( 'script-src', 'style-src', 'img-src', 'font-src', 'connect-src', 'frame-src', 'media-src', 'form-action', 'frame-ancestors', 'default-src' );

	/**
	 * One address: https://example.com, *.example.com, with an optional port and path. JavaScript uses the same pattern.
	 */
	const HOST = '^(https?://|wss?://)?(\*\.)?[A-Za-z0-9]([A-Za-z0-9-]*[A-Za-z0-9])?(\.[A-Za-z0-9]([A-Za-z0-9-]*[A-Za-z0-9])?)+(:[0-9]{1,5})?(/[A-Za-z0-9._~/%-]*)?$';

	/**
	 * Schemes that allow every address of a kind. Never for scripts or as the fallback, because that would undo the protection.
	 */
	const SCHEME = '^(data|blob|https|wss):$';

	/**
	 * What common services ask for in their own documentation, or load on their own.
	 */
	// phpcs:disable PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Names for the header only. The plugin loads nothing from these addresses.
	const SERVICES = array(
		'google_fonts'     => array(
			'style-src' => 'https://fonts.googleapis.com',
			'font-src'  => 'https://fonts.gstatic.com',
		),
		'google_analytics' => array(
			'script-src'  => 'https://www.googletagmanager.com',
			'img-src'     => 'https://www.googletagmanager.com https://*.google-analytics.com',
			'connect-src' => 'https://www.googletagmanager.com https://*.google-analytics.com https://*.google.com',
			'frame-src'   => 'https://www.googletagmanager.com',
		),
		'google_maps'      => array(
			'script-src'  => 'https://*.googleapis.com https://*.gstatic.com',
			'style-src'   => 'https://fonts.googleapis.com',
			'font-src'    => 'https://fonts.gstatic.com',
			'img-src'     => 'https://*.googleapis.com https://*.gstatic.com https://*.google.com https://*.googleusercontent.com https://*.ggpht.com',
			'connect-src' => 'https://*.googleapis.com https://*.gstatic.com https://*.google.com',
			'frame-src'   => 'https://www.google.com https://maps.google.com',
		),
		'recaptcha'        => array(
			'script-src'  => 'https://www.google.com/recaptcha/ https://www.gstatic.com/recaptcha/',
			'connect-src' => 'https://www.google.com/recaptcha/',
			'frame-src'   => 'https://www.google.com/recaptcha/ https://recaptcha.google.com/recaptcha/',
		),
		'hcaptcha'         => array(
			'script-src'  => 'https://hcaptcha.com https://*.hcaptcha.com',
			'style-src'   => 'https://hcaptcha.com https://*.hcaptcha.com',
			'connect-src' => 'https://hcaptcha.com https://*.hcaptcha.com',
			'frame-src'   => 'https://hcaptcha.com https://*.hcaptcha.com',
		),
		'turnstile'        => array(
			'script-src' => 'https://challenges.cloudflare.com',
			'frame-src'  => 'https://challenges.cloudflare.com',
		),
		'youtube'          => array(
			'script-src' => 'https://www.youtube.com',
			'img-src'    => 'https://i.ytimg.com',
			'frame-src'  => 'https://www.youtube.com https://www.youtube-nocookie.com',
		),
		'vimeo'            => array(
			'script-src' => 'https://player.vimeo.com',
			'img-src'    => 'https://i.vimeocdn.com',
			'frame-src'  => 'https://player.vimeo.com',
		),
		'stripe'           => array(
			'script-src'  => 'https://js.stripe.com https://*.js.stripe.com https://checkout.stripe.com',
			'img-src'     => 'https://*.stripe.com https://*.link.com',
			'connect-src' => 'https://api.stripe.com https://checkout.stripe.com https://link.com https://*.link.com',
			'frame-src'   => 'https://js.stripe.com https://*.js.stripe.com https://hooks.stripe.com https://checkout.stripe.com https://link.com https://*.link.com',
		),
		'paypal'           => array(
			'script-src'  => 'https://*.paypal.com https://*.paypalobjects.com https://*.venmo.com',
			'style-src'   => 'https://*.paypal.com https://*.paypalobjects.com https://*.venmo.com',
			'img-src'     => 'https://*.paypal.com https://*.paypalobjects.com https://*.venmo.com',
			'connect-src' => 'https://*.paypal.com https://*.paypalobjects.com https://*.venmo.com',
			'frame-src'   => 'https://*.paypal.com https://*.paypalobjects.com https://*.venmo.com',
			'form-action' => 'https://*.paypal.com',
		),
		'jetpack_stats'    => array(
			'script-src' => 'https://stats.wp.com',
			'img-src'    => 'https://pixel.wp.com',
		),
	);
	// phpcs:enable

	/**
	 * Whether the user may add this source to a directive.
	 *
	 * @param string $source    Source.
	 * @param string $directive Directive.
	 * @return bool
	 */
	public static function valid( $source, $directive ) {
		return strlen( $source ) <= 200 && (bool) preg_match( '#' . self::pattern( $directive ) . '#D', $source );
	}

	/**
	 * Pattern of the sources a directive takes.
	 *
	 * @param string $directive Directive.
	 * @return string
	 */
	public static function pattern( $directive ) {
		return self::takes_schemes( $directive ) ? self::HOST . '|' . self::SCHEME : self::HOST;
	}

	/**
	 * Whether a directive takes a whole scheme.
	 *
	 * @param string $directive Directive.
	 * @return bool
	 */
	private static function takes_schemes( $directive ) {
		return in_array( $directive, array( 'img-src', 'font-src', 'media-src', 'connect-src' ), true );
	}

	/**
	 * Sources that a service needs for one directive.
	 *
	 * @param string[] $services  Keys of SERVICES.
	 * @param string   $directive Directive.
	 * @return string[]
	 */
	public static function of_services( array $services, $directive ) {
		$sources = array();
		foreach ( $services as $service ) {
			if ( isset( self::SERVICES[ $service ][ $directive ] ) ) {
				$sources = array_merge( $sources, explode( ' ', self::SERVICES[ $service ][ $directive ] ) );
			}
		}
		return $sources;
	}

	/**
	 * Whether a list covers an origin that a browser reported. A source with a path only covers part of an origin, so it does not count.
	 *
	 * @param string[] $sources Sources.
	 * @param string   $origin  Such as https://cdn.example.com, or data:.
	 * @return bool
	 */
	public static function cover( array $sources, $origin ) {
		if ( in_array( $origin, $sources, true ) ) {
			return true;
		}
		$at = wp_parse_url( $origin );
		if ( empty( $at['host'] ) ) {
			return false;
		}
		foreach ( $sources as $source ) {
			if ( $source === $at['scheme'] . ':' ) {
				return true;
			}
			if ( ! preg_match( '#^(?:([a-z]+)://)?(\*\.)?([^/:]+)(?::(\d+))?(/.*)?$#i', $source, $part ) || ( ! empty( $part[5] ) && '/' !== $part[5] ) ) {
				continue;
			}
			$host  = strtolower( $part[3] );
			$match = empty( $part[2] ) ? $host === $at['host'] : substr( $at['host'], -strlen( $host ) - 1 ) === '.' . $host;
			$port  = isset( $at['port'] ) ? (string) $at['port'] : '';
			if ( $match && ( empty( $part[1] ) || $part[1] === $at['scheme'] ) && ( isset( $part[4] ) ? $part[4] : '' ) === $port ) {
				return true;
			}
		}
		return false;
	}
}
