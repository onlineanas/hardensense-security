<?php
/**
 * WordPress.org.
 *
 * @package Hardensense
 */

namespace Hardensense\Inventory;

defined( 'ABSPATH' ) || exit;

/**
 * Asks the plugin directory whether plugins are closed or forgotten.
 */
final class Directory {

	const MAX = 150;

	/**
	 * State of each plugin.
	 *
	 * @param array $components From Components::all().
	 * @return array By component: state (ok, old, closed, absent or unknown), updated and reason.
	 */
	public static function look_up( array $components ) {
		$result = array();
		$failed = 0;
		foreach ( $components as $id => $item ) {
			if ( 'plugin' !== $item['type'] || '' === $item['slug'] || count( $result ) >= self::MAX || $failed > 3 ) {
				continue;
			}
			$answer = wp_remote_get(
				add_query_arg(
					array(
						'action'           => 'plugin_information',
						'slug'             => rawurlencode( $item['slug'] ),
						'fields[sections]' => 0,
					),
					'https://api.wordpress.org/plugins/info/1.2/'
				),
				array(
					'timeout'             => 10,
					'redirection'         => 0,
					'limit_response_size' => MB_IN_BYTES,
					'user-agent'          => 'Hardensense/' . HARDENSENSE_VERSION,
				)
			);
			$data   = json_decode( wp_remote_retrieve_body( $answer ), true );
			$entry  = array(
				'state'   => 'unknown',
				'updated' => '',
				'reason'  => '',
			);
			if ( ! is_array( $data ) ) {
				++$failed;
			} elseif ( ! empty( $data['closed'] ) ) {
				$entry['state']   = 'closed';
				$entry['updated'] = Result::text( isset( $data['closed_date'] ) ? $data['closed_date'] : '', 10 );
				$entry['reason']  = Result::text( isset( $data['reason_text'] ) ? $data['reason_text'] : '', 100 );
			} elseif ( isset( $data['error'] ) ) {
				$entry['state'] = 'Plugin not found.' === $data['error'] ? 'absent' : 'unknown';
			} elseif ( isset( $data['last_updated'] ) ) {
				$time             = strtotime( Result::text( $data['last_updated'], 40 ) );
				$entry['state']   = $time && $time < time() - 2 * YEAR_IN_SECONDS ? 'old' : 'ok';
				$entry['updated'] = $time ? gmdate( 'Y-m-d', $time ) : '';
			}
			$result[ $id ] = $entry;
		}
		return $result;
	}
}
