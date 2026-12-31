<?php
/**
 * Reports that browsers send about a Content Security Policy.
 *
 * @package Hardensense
 */

namespace Hardensense\Headers;

use Hardensense\Core\Store;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps which kind of content came from which site, and nothing about the visitor or the page.
 *
 * Anyone can send a report, so the list has a fixed size, grows slowly, and never changes a policy by itself.
 */
final class Csp_Reports {

	const MAX_BYTES      = 8192;
	const MAX_ENTRIES    = 100;
	const MAX_PER_MINUTE = 20;

	/**
	 * Names for things that have no address.
	 */
	const KEYWORDS = array( 'inline', 'eval', 'wasm-eval', 'data', 'blob' );

	/**
	 * Takes in one report.
	 *
	 * @param string $policy front or admin.
	 * @param string $body   Request body.
	 */
	public static function take( $policy, $body ) {
		if ( strlen( $body ) > self::MAX_BYTES ) {
			return;
		}
		$data  = json_decode( $body, true, 8 );
		$entry = isset( $data['csp-report'] ) && is_array( $data['csp-report'] ) ? self::read( $data['csp-report'] ) : null;
		if ( ! $entry ) {
			return;
		}
		if ( ! self::merge( self::all(), $policy, $entry ) ) {
			return;
		}
		// One page often sends several reports at once. Without a lock they would overwrite each other.
		global $wpdb;
		$lock = 'hardensense_csp_' . md5( DB_NAME . $wpdb->base_prefix );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- A lock can't come from a cache.
		if ( ! $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 2)', $lock ) ) ) {
			return;
		}
		$saved = Store::fresh( Store::CSP );
		$saved = self::merge( is_array( $saved ) ? $saved : array(), $policy, $entry );
		if ( $saved ) {
			Store::set( Store::CSP, $saved );
		}
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		// phpcs:enable
	}

	/**
	 * Adds a report to the list.
	 *
	 * @param array    $saved  List.
	 * @param string   $policy front or admin.
	 * @param string[] $entry  Directive and source.
	 * @return array|null Null when there is nothing to save.
	 */
	private static function merge( array $saved, $policy, array $entry ) {
		$key = $policy . ' ' . $entry[0] . ' ' . $entry[1];
		$now = time();
		if ( isset( $saved[ $key ] ) ) {
			// One write per hour is enough to know that it still happens.
			if ( $saved[ $key ]['last'] > $now - HOUR_IN_SECONDS ) {
				return null;
			}
			$saved[ $key ]['last'] = $now;
			return $saved;
		}
		$recent = 0;
		foreach ( $saved as $old ) {
			$recent += $old['first'] > $now - MINUTE_IN_SECONDS ? 1 : 0;
		}
		if ( count( $saved ) >= self::MAX_ENTRIES || $recent >= self::MAX_PER_MINUTE ) {
			return null;
		}
		$saved[ $key ] = array(
			'policy'    => $policy,
			'directive' => $entry[0],
			'source'    => $entry[1],
			'first'     => $now,
			'last'      => $now,
		);
		return $saved;
	}

	/**
	 * Directive and source of a report, without paths, queries or anything else.
	 *
	 * @param array $report Untrusted report.
	 * @return string[]|null Null when it is not about this site or not useful.
	 */
	private static function read( array $report ) {
		foreach ( array( 'document-uri', 'blocked-uri', 'effective-directive', 'violated-directive', 'source-file' ) as $field ) {
			$report[ $field ] = isset( $report[ $field ] ) && is_string( $report[ $field ] ) ? $report[ $field ] : '';
		}
		$page = wp_parse_url( $report['document-uri'], PHP_URL_HOST );
		if ( ! $page || ! in_array( strtolower( $page ), array( strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ), strtolower( (string) wp_parse_url( site_url(), PHP_URL_HOST ) ) ), true ) ) {
			return null;
		}
		// Browser extensions add things of their own to pages.
		if ( preg_match( '#^[a-z-]*extension#i', $report['blocked-uri'] . ' ' ) || preg_match( '#^[a-z-]*extension#i', $report['source-file'] ) ) {
			return null;
		}
		$named     = strtok( '' !== $report['effective-directive'] ? $report['effective-directive'] : $report['violated-directive'] . ' ', ' ' );
		$directive = preg_replace( '/-(elem|attr)$/', '', strtolower( (string) $named ) );
		if ( ! in_array( $directive, array_merge( Sources::DIRECTIVES, array( 'object-src', 'base-uri', 'worker-src' ) ), true ) ) {
			$directive = 'default-src';
		}
		$blocked = strtolower( $report['blocked-uri'] );
		if ( in_array( $blocked, self::KEYWORDS, true ) ) {
			return array( $directive, in_array( $blocked, array( 'data', 'blob' ), true ) ? $blocked . ':' : $blocked );
		}
		if ( preg_match( '/^(data|blob):/', $blocked, $scheme ) ) {
			return array( $directive, $scheme[0] );
		}
		$at = wp_parse_url( $blocked );
		if ( empty( $at['host'] ) || empty( $at['scheme'] ) || ! in_array( $at['scheme'], array( 'http', 'https', 'ws', 'wss' ), true ) ) {
			return null;
		}
		$origin = $at['scheme'] . '://' . $at['host'] . ( isset( $at['port'] ) ? ':' . $at['port'] : '' );
		return Sources::valid( $origin, $directive ) ? array( $directive, $origin ) : null;
	}

	/**
	 * All reports.
	 *
	 * @return array
	 */
	public static function all() {
		$saved = Store::get( Store::CSP, array() );
		return is_array( $saved ) ? $saved : array();
	}
}
