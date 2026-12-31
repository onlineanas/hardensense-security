<?php
/**
 * Wordfence Intelligence.
 *
 * @package Hardensense
 */

namespace Hardensense\Inventory;

defined( 'ABSPATH' ) || exit;

/**
 * Downloads the whole database and compares it here, so that Wordfence never learns what is installed.
 */
final class Wordfence implements Provider {

	const URL = 'https://www.wordfence.com/api/intelligence/v3/vulnerabilities/production';

	/**
	 * {@inheritDoc}
	 *
	 * @param array  $components From Components::all().
	 * @param string $key        API key.
	 */
	public function look_up( array $components, $key ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$file = wp_tempnam( 'hardensense-feed' );
		if ( ! $file ) {
			return Result::make( array( 'error' => 'no_space' ) );
		}
		$answer = wp_remote_get(
			self::URL,
			array(
				'timeout'     => 300,
				'redirection' => 0,
				'stream'      => true,
				'filename'    => $file,
				'headers'     => array( 'Authorization' => 'Bearer ' . $key ),
				'user-agent'  => 'Hardensense/' . HARDENSENSE_VERSION,
			)
		);
		$code   = is_wp_error( $answer ) ? 0 : (int) wp_remote_retrieve_response_code( $answer );
		if ( 200 === $code ) {
			$result = $this->compare( $file, $components );
		} else {
			$errors = array(
				0   => 'no_answer',
				401 => 'bad_key',
				403 => 'bad_key',
				429 => 'limit',
			);
			$wait   = 429 === $code ? (int) wp_remote_retrieve_header( $answer, 'retry-after' ) : 0;
			$result = Result::make(
				array(
					'error' => isset( $errors[ $code ] ) ? $errors[ $code ] : 'bad_answer',
					'retry' => 429 === $code ? min( DAY_IN_SECONDS, max( 1800, $wait ) ) : 0,
				)
			);
		}
		wp_delete_file( $file );
		return $result;
	}

	/**
	 * Compares the database with what is installed.
	 *
	 * @param string $file       Downloaded file.
	 * @param array  $components Components.
	 * @return array
	 */
	private function compare( $file, array $components ) {
		$by_slug = array();
		foreach ( $components as $id => $item ) {
			if ( '' !== $item['version'] && in_array( $item['type'], array( 'core', 'plugin', 'theme' ), true ) ) {
				$by_slug[ $item['type'] . ' ' . $item['slug'] ][] = $id;
			}
		}
		$records = new Records();
		$known   = array();
		$found   = array();
		$count   = 0;
		foreach ( $records->read( $file ) as $record ) {
			++$count;
			foreach ( isset( $record['software'] ) && is_array( $record['software'] ) ? $record['software'] : array() as $software ) {
				$name = isset( $software['type'], $software['slug'] ) && is_string( $software['type'] ) && is_string( $software['slug'] ) ? $software['type'] . ' ' . strtolower( $software['slug'] ) : '';
				foreach ( isset( $by_slug[ $name ] ) ? $by_slug[ $name ] : array() as $id ) {
					$known[ $id ] = true;
					$ranges       = self::ranges( $software );
					if ( Result::affects( $components[ $id ]['version'], $ranges ) ) {
						$found[] = $this->finding( $id, $components[ $id ]['version'], $record, $software, $ranges );
					}
				}
			}
		}
		// Part of a database is no basis for saying that something is fine.
		if ( ! $records->complete || ! $count ) {
			return Result::make( array( 'error' => 'incomplete' ) );
		}
		return Result::make(
			array(
				'checked' => $by_slug ? array_merge( ...array_values( $by_slug ) ) : array(),
				'known'   => array_keys( $known ),
				'found'   => $found,
				'retry'   => 1800, // One download in 30 minutes is what Wordfence allows.
			)
		);
	}

	/**
	 * Affected versions in our own shape.
	 *
	 * @param array $software Entry.
	 * @return array[]
	 */
	private static function ranges( array $software ) {
		$ranges = array();
		foreach ( isset( $software['affected_versions'] ) && is_array( $software['affected_versions'] ) ? $software['affected_versions'] : array() as $range ) {
			if ( is_array( $range ) && isset( $range['from_version'], $range['to_version'] ) ) {
				$ranges[] = array(
					'from'    => Result::text( $range['from_version'], 40 ),
					'from_in' => ! empty( $range['from_inclusive'] ),
					'to'      => Result::text( $range['to_version'], 40 ),
					'to_in'   => ! empty( $range['to_inclusive'] ),
				);
			}
		}
		return $ranges;
	}

	/**
	 * One finding.
	 *
	 * @param string  $id       Component.
	 * @param string  $version  Installed version.
	 * @param array   $record   Record.
	 * @param array   $software Entry of the record.
	 * @param array[] $ranges   Affected versions.
	 * @return array
	 */
	private function finding( $id, $version, array $record, array $software, array $ranges ) {
		$score = isset( $record['cvss']['score'] ) ? $record['cvss']['score'] : null;
		$uuid  = isset( $record['id'] ) ? preg_replace( '/[^a-z0-9-]/', '', strtolower( Result::text( $record['id'], 60 ) ) ) : '';
		// The licence of the data asks for these notices beside each entry.
		$notices = array();
		foreach ( isset( $record['copyrights'] ) && is_array( $record['copyrights'] ) ? $record['copyrights'] : array() as $entry ) {
			if ( is_array( $entry ) && isset( $entry['notice'] ) ) {
				$notices[] = Result::text( $entry['notice'], 200 );
			}
		}
		return array(
			'component' => $id,
			'id'        => $uuid,
			'title'     => Result::text( isset( $record['title'] ) ? $record['title'] : '' ),
			'severity'  => empty( $record['informational'] ) ? Result::severity( $score ) : 'low',
			'score'     => is_numeric( $score ) ? (float) $score : null,
			'cve'       => isset( $record['cve'] ) && preg_match( '/^CVE-\d{4}-\d{4,}$/D', (string) $record['cve'] ) ? $record['cve'] : '',
			'link'      => $uuid ? 'https://www.wordfence.com/threat-intel/vulnerabilities/id/' . $uuid : '',
			'fix'       => Result::fix( $version, isset( $software['patched_versions'] ) && is_array( $software['patched_versions'] ) ? $software['patched_versions'] : array() ),
			'ranges'    => $ranges,
			'notices'   => array_slice( $notices, 0, 4 ),
		);
	}
}
