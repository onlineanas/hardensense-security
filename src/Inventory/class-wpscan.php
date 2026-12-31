<?php
/**
 * WPScan.
 *
 * @package Hardensense
 */

namespace Hardensense\Inventory;

defined( 'ABSPATH' ) || exit;

/**
 * Asks about each component. The free plan has 25 requests a day, so the most important ones come first.
 */
final class Wpscan implements Provider {

	const URL = 'https://wpscan.com/api/v4/';

	/**
	 * {@inheritDoc}
	 *
	 * @param array  $components From Components::all().
	 * @param string $key        API token.
	 */
	public function look_up( array $components, $key ) {
		$status = $this->ask( 'status', $key );
		if ( 200 !== $status['code'] || ! isset( $status['data']['requests_remaining'] ) ) {
			return Result::make( array( 'error' => self::error( $status['code'] ) ) );
		}
		$left  = is_numeric( $status['data']['requests_remaining'] ) ? (int) $status['data']['requests_remaining'] : 0;
		$left  = -1 === $left ? PHP_INT_MAX : $left;
		$queue = array_filter(
			$components,
			static function ( $item ) {
				return '' !== $item['version'] && preg_match( '/^[a-z0-9_-]+$/D', $item['slug'] ) && 'latest' !== $item['slug'] && in_array( $item['type'], array( 'core', 'plugin', 'theme' ), true );
			}
		);
		$rank  = static function ( $item ) {
			return 'core' === $item['type'] ? 0 : ( $item['active'] ? 1 : 2 );
		};
		uasort(
			$queue,
			static function ( $a, $b ) use ( $rank ) {
				return $rank( $a ) - $rank( $b );
			}
		);
		$result = Result::make();
		foreach ( $queue as $id => $item ) {
			if ( $left < 1 ) {
				$result['error'] = 'limit';
				break;
			}
			$name   = 'core' === $item['type'] ? $item['version'] : $item['slug'];
			$path   = 'core' === $item['type'] ? 'wordpresses/' . preg_replace( '/[^0-9]/', '', $item['version'] ) : $item['type'] . 's/' . $item['slug'];
			$answer = $this->ask( $path, $key );
			$left   = PHP_INT_MAX === $left ? $left : $left - 1;
			if ( 404 === $answer['code'] ) {
				$result['checked'][] = $id;
				continue;
			}
			if ( 200 !== $answer['code'] || ! isset( $answer['data'][ $name ]['vulnerabilities'] ) || ! is_array( $answer['data'][ $name ]['vulnerabilities'] ) ) {
				$result['error'] = self::error( $answer['code'] );
				if ( in_array( $result['error'], array( 'limit', 'bad_key', 'no_answer' ), true ) ) {
					break;
				}
				continue;
			}
			$result['checked'][] = $id;
			$result['known'][]   = $id;
			foreach ( $answer['data'][ $name ]['vulnerabilities'] as $record ) {
				$ranges = is_array( $record ) ? self::ranges( $record ) : array();
				if ( $ranges && Result::affects( $item['version'], $ranges ) ) {
					$result['found'][] = self::finding( $id, $item['version'], $record, $ranges );
				}
			}
		}
		$result['left'] = PHP_INT_MAX === $left ? null : max( 0, $left );
		return $result;
	}

	/**
	 * Sends one request.
	 *
	 * @param string $path Path.
	 * @param string $key  Token.
	 * @return array code and data.
	 */
	private function ask( $path, $key ) {
		$answer = wp_remote_get(
			self::URL . $path,
			array(
				'timeout'             => 15,
				'redirection'         => 0,
				'limit_response_size' => 2 * MB_IN_BYTES,
				'headers'             => array( 'Authorization' => 'Token token=' . $key ),
				'user-agent'          => 'Hardensense/' . HARDENSENSE_VERSION,
			)
		);
		$data   = json_decode( wp_remote_retrieve_body( $answer ), true );
		return array(
			'code' => is_wp_error( $answer ) ? 0 : (int) wp_remote_retrieve_response_code( $answer ),
			'data' => is_array( $data ) ? $data : array(),
		);
	}

	/**
	 * Error code for the screen.
	 *
	 * @param int $code HTTP status.
	 * @return string
	 */
	private static function error( $code ) {
		$errors = array(
			0   => 'no_answer',
			401 => 'bad_key',
			403 => 'bad_key',
			429 => 'limit',
		);
		return isset( $errors[ $code ] ) ? $errors[ $code ] : 'bad_answer';
	}

	/**
	 * Affected versions in our own shape. Older entries only name the fixed version.
	 *
	 * @param array $record Record.
	 * @return array[]
	 */
	private static function ranges( array $record ) {
		$entries = isset( $record['affected_versions'] ) && is_array( $record['affected_versions'] ) && $record['affected_versions'] ? $record['affected_versions'] : array( $record );
		$ranges  = array();
		foreach ( $entries as $entry ) {
			$ranges[] = array(
				'from'    => Result::text( isset( $entry['introduced_in'] ) ? $entry['introduced_in'] : '', 40 ),
				'from_in' => true,
				'to'      => Result::text( isset( $entry['fixed_in'] ) ? $entry['fixed_in'] : '', 40 ),
				'to_in'   => false,
			);
		}
		return $ranges;
	}

	/**
	 * One finding.
	 *
	 * @param string  $id      Component.
	 * @param string  $version Installed version.
	 * @param array   $record  Record.
	 * @param array[] $ranges  Affected versions.
	 * @return array
	 */
	private static function finding( $id, $version, array $record, array $ranges ) {
		$score = isset( $record['cvss']['score'] ) ? $record['cvss']['score'] : null;
		$uuid  = isset( $record['id'] ) ? preg_replace( '/[^a-z0-9-]/', '', strtolower( Result::text( $record['id'], 60 ) ) ) : '';
		$cve   = isset( $record['references']['cve'] ) ? (array) $record['references']['cve'] : array();
		$cve   = $cve ? preg_replace( '/^(?!CVE-)/', 'CVE-', Result::text( reset( $cve ), 20 ) ) : '';
		return array(
			'component' => $id,
			'id'        => $uuid,
			'title'     => Result::text( isset( $record['title'] ) ? $record['title'] : '' ),
			'severity'  => Result::severity( $score ),
			'score'     => is_numeric( $score ) ? (float) $score : null,
			'cve'       => preg_match( '/^CVE-\d{4}-\d{4,}$/D', $cve ) ? $cve : '',
			'link'      => $uuid ? 'https://wpscan.com/vulnerability/' . $uuid . '/' : '',
			'fix'       => Result::fix( $version, wp_list_pluck( $ranges, 'to' ) ),
			'ranges'    => $ranges,
			'notices'   => array(),
		);
	}
}
