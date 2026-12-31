<?php
/**
 * Vulnerability scan.
 *
 * @package Hardensense
 */

namespace Hardensense\Inventory;

use Hardensense\Core\Keys;
use Hardensense\Core\Safe_Mode;
use Hardensense\Core\Store;
use Hardensense\Scan\Advice;

defined( 'ABSPATH' ) || exit;

/**
 * Runs a scan, keeps the result and turns it into advice. Does nothing until the owner chooses a source.
 */
final class Scanner {

	const EVENT = 'hardensense_daily_scan';

	/**
	 * After this time a result says too little about today.
	 */
	const FRESH = 3 * DAY_IN_SECONDS;

	/**
	 * A scan that takes longer has died.
	 */
	const LONGEST = 10 * MINUTE_IN_SECONDS;

	/**
	 * Hooks in the daily scan.
	 */
	public static function register() {
		add_action( self::EVENT, array( __CLASS__, 'daily' ) );
	}

	/**
	 * What the owner chose.
	 *
	 * @return array
	 */
	public static function settings() {
		$saved = (array) Store::get( Store::SCANNER, array() );
		return array(
			'source'    => isset( $saved['source'] ) && in_array( $saved['source'], array( 'wordfence', 'wpscan' ), true ) ? $saved['source'] : '',
			'directory' => ! empty( $saved['directory'] ),
			'daily'     => ! empty( $saved['daily'] ),
			'email'     => ! empty( $saved['email'] ),
		);
	}

	/**
	 * Saves the choices and plans the daily scan.
	 *
	 * @param array $changes Some of the settings.
	 */
	public static function save( array $changes ) {
		$old = self::settings();
		Store::set( Store::SCANNER, array_merge( $old, array_intersect_key( $changes, $old ) ) );
		$now = self::settings();
		if ( $old['source'] !== $now['source'] ) {
			self::forget();
		}
		wp_clear_scheduled_hook( self::EVENT );
		if ( $now['daily'] && ( $now['source'] || $now['directory'] ) ) {
			// A random moment, so that not every site asks at the same time.
			wp_schedule_event( time() + wp_rand( HOUR_IN_SECONDS, DAY_IN_SECONDS ), 'daily', self::EVENT );
		}
	}

	/**
	 * Runs the planned scan.
	 */
	public static function daily() {
		if ( ! Safe_Mode::is_on() && ( self::settings()['source'] || self::settings()['directory'] ) ) {
			self::run();
		}
	}

	/**
	 * Runs a scan now.
	 *
	 * @return string Error code, or an empty text.
	 */
	public static function run() {
		$last = (array) Store::get( Store::SCAN_RUN, array() );
		if ( self::is_running() ) {
			return 'running';
		}
		if ( ! empty( $last['retry_at'] ) && $last['retry_at'] > time() ) {
			return 'limit';
		}
		$settings = self::settings();
		$key      = $settings['source'] ? Keys::get( $settings['source'] ) : '';
		$told     = isset( $last['told'] ) ? (array) $last['told'] : array();
		Store::set(
			Store::SCAN_RUN,
			array(
				'started' => time(),
				'told'    => $told,
			)
		);
		// The download goes on when the browser or a proxy gives up waiting.
		ignore_user_abort( true );
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( self::LONGEST ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- A big download on a slow server.
		}
		$components = Components::all();
		if ( ! $settings['source'] ) {
			$result = Result::make();
		} elseif ( '' === $key ) {
			$result = Result::make( array( 'error' => 'no_key' ) );
		} else {
			$provider = 'wpscan' === $settings['source'] ? new Wpscan() : new Wordfence();
			$result   = $provider->look_up( $components, $key );
		}
		if ( $settings['directory'] ) {
			Store::set( Store::DIRECTORY, Directory::look_up( $components ) );
		}
		if ( $result['checked'] ) {
			self::keep( $settings['source'], $result, $components );
			if ( $settings['email'] ) {
				$told = self::tell( $told );
			}
		}
		Store::set(
			Store::SCAN_RUN,
			array(
				'ended'    => time(),
				'error'    => $result['error'],
				'retry_at' => $result['retry'] ? time() + $result['retry'] : 0,
				'left'     => $result['left'],
				'told'     => $told,
			)
		);
		return $result['error'];
	}

	/**
	 * Whether a scan runs now.
	 *
	 * @return bool
	 */
	public static function is_running() {
		$last = (array) Store::fresh( Store::SCAN_RUN );
		return ! empty( $last['started'] ) && $last['started'] > time() - self::LONGEST;
	}

	/**
	 * Keeps a result. WPScan does not allow keeping its data for good, so that expires by itself.
	 *
	 * @param string $source     Source.
	 * @param array  $result     Result.
	 * @param array  $components Components.
	 */
	private static function keep( $source, array $result, array $components ) {
		$scan = array(
			'time'    => time(),
			'source'  => $source,
			'checked' => array_intersect_key( wp_list_pluck( $components, 'version' ), array_flip( $result['checked'] ) ),
			'known'   => $result['known'],
			'found'   => $result['found'],
		);
		$old  = self::result();
		if ( $result['error'] && $old ) {
			// A scan that stopped half way must not hide what the one before it found. The older time then counts for all.
			$rest = array_diff_key( $old['checked'], $scan['checked'] );
			if ( $rest ) {
				$scan['time']    = $old['time'];
				$scan['checked'] = $scan['checked'] + $rest;
				$scan['known']   = array_merge( $scan['known'], array_intersect( $old['known'], array_keys( $rest ) ) );
				foreach ( $old['found'] as $finding ) {
					if ( isset( $rest[ $finding['component'] ] ) ) {
						$scan['found'][] = $finding;
					}
				}
			}
		}
		if ( 'wpscan' === $source ) {
			set_site_transient( Store::SCAN, $scan, max( 1, $scan['time'] + DAY_IN_SECONDS - time() ) );
		} else {
			Store::set( Store::SCAN, $scan );
		}
	}

	/**
	 * Last result that is still worth something.
	 *
	 * @return array|null
	 */
	public static function result() {
		$source = self::settings()['source'];
		$scan   = 'wpscan' === $source ? get_site_transient( Store::SCAN ) : Store::get( Store::SCAN );
		return $source && is_array( $scan ) && $scan['source'] === $source ? $scan : null;
	}

	/**
	 * Deletes the results.
	 */
	private static function forget() {
		Store::delete( Store::SCAN );
		Store::delete( Store::SCAN_RUN );
		delete_site_transient( Store::SCAN );
	}

	/**
	 * Removes what deactivation should not leave behind.
	 */
	public static function stop() {
		wp_clear_scheduled_hook( self::EVENT );
	}

	/**
	 * Plans the daily scan again after the plugin was off.
	 */
	public static function start() {
		self::save( array() );
	}

	/**
	 * Every component with its state, findings and advice, the worst first.
	 *
	 * @return array[]
	 */
	public static function overview() {
		$scan      = self::result();
		$directory = self::settings()['directory'] ? (array) Store::get( Store::DIRECTORY, array() ) : array();
		$list      = array();
		foreach ( Components::all() as $id => $item ) {
			$found = array();
			foreach ( $scan ? $scan['found'] : array() as $finding ) {
				// An update since the scan may have fixed it.
				if ( $finding['component'] === $id && Result::affects( $item['version'], $finding['ranges'] ) ) {
					unset( $finding['ranges'], $finding['component'] );
					$found[] = $finding;
				}
			}
			usort( $found, array( __CLASS__, 'by_severity' ) );
			$item['found']     = $found;
			$item['status']    = self::status( $item, $scan );
			$item['in_wporg']  = isset( $directory[ $id ] ) ? $directory[ $id ] : null;
			$item['worst']     = $found ? $found[0]['severity'] : '';
			$item['advice']    = self::advice( $item );
			$item['update_to'] = $item['update'];
			unset( $item['update'] );
			$list[] = $item;
		}
		usort(
			$list,
			static function ( $a, $b ) {
				return self::rank( $a ) - self::rank( $b );
			}
		);
		return $list;
	}

	/**
	 * State of a component. "No known issue" needs a complete, recent look-up of this very version.
	 *
	 * @param array      $item Component with its findings.
	 * @param array|null $scan Result.
	 * @return string vulnerable, clear, unknown or unchecked.
	 */
	private static function status( array $item, $scan ) {
		if ( $item['found'] ) {
			return 'vulnerable';
		}
		if ( in_array( $item['type'], array( 'mu', 'dropin' ), true ) ) {
			return 'unknown'; // No database lists these.
		}
		if ( ! $scan || $scan['time'] < time() - self::FRESH || ! isset( $scan['checked'][ $item['key'] ] ) || $scan['checked'][ $item['key'] ] !== $item['version'] ) {
			return 'unchecked';
		}
		return $item['directory'] || in_array( $item['key'], $scan['known'], true ) ? 'clear' : 'unknown';
	}

	/**
	 * What to do.
	 *
	 * @param array $item Component.
	 * @return string Code for the screen, or an empty text.
	 */
	private static function advice( array $item ) {
		$gone = isset( $item['in_wporg']['state'] ) ? $item['in_wporg']['state'] : '';
		if ( ! $item['found'] ) {
			return 'closed' === $gone ? 'replace' : ( '' !== $item['update'] ? 'update' : ( 'old' === $gone ? 'watch' : '' ) );
		}
		$fixes = wp_list_pluck( $item['found'], 'fix' );
		$fixed = ! in_array( '', $fixes, true );
		if ( 'core' === $item['type'] ) {
			return '' !== $item['update'] ? 'update' : 'wait';
		}
		if ( ! $item['active'] ) {
			return 'delete';
		}
		if ( $fixed && '' !== $item['update'] ) {
			$enough = true;
			foreach ( $fixes as $fix ) {
				$enough = $enough && version_compare( $item['update'], $fix, '>=' );
			}
			return $enough ? 'update' : 'vendor';
		}
		return $fixed ? 'vendor' : 'replace';
	}

	/**
	 * Place in the list.
	 *
	 * @param array $item Component.
	 * @return int
	 */
	private static function rank( array $item ) {
		$severity = array_search( $item['worst'], self::LEVELS, true );
		if ( false !== $severity ) {
			return $severity;
		}
		$gone = isset( $item['in_wporg']['state'] ) ? $item['in_wporg']['state'] : '';
		return 'closed' === $gone ? 10 : ( '' !== $item['update_to'] ? 11 : ( 'old' === $gone ? 12 : ( 'clear' === $item['status'] ? 14 : 13 ) ) );
	}

	const LEVELS = array( 'critical', 'high', 'medium', 'unrated', 'low' );

	/**
	 * Sorts findings.
	 *
	 * @param array $a Finding.
	 * @param array $b Finding.
	 * @return int
	 */
	private static function by_severity( array $a, array $b ) {
		return array_search( $a['severity'], self::LEVELS, true ) - array_search( $b['severity'], self::LEVELS, true );
	}

	/**
	 * Everything the screen needs. Says whether there is a key, never which.
	 *
	 * @return array
	 */
	public static function state() {
		$scan = self::result();
		$run  = (array) Store::fresh( Store::SCAN_RUN );
		$keys = array();
		foreach ( array_keys( Keys::CONSTANTS ) as $name ) {
			$keys[ $name ] = Keys::is_fixed( $name ) ? 'fixed' : ( '' !== Keys::get( $name ) ? 'saved' : '' );
		}
		$running = self::is_running();
		return array(
			'settings'   => self::settings(),
			'keys'       => $keys,
			'running'    => $running,
			'ended'      => isset( $run['ended'] ) ? $run['ended'] : 0,
			'error'      => isset( $run['error'] ) ? $run['error'] : ( ! empty( $run['started'] ) && ! $running ? 'died' : '' ),
			'retry_at'   => isset( $run['retry_at'] ) ? $run['retry_at'] : 0,
			'left'       => isset( $run['left'] ) ? $run['left'] : null,
			'time'       => $scan ? $scan['time'] : 0,
			'stale'      => $scan && $scan['time'] < time() - self::FRESH,
			'server'     => Components::server(),
			'components' => self::overview(),
			'files'      => (object) Checksums::all(),
			'phpinfo'    => Advice::risky_files()['phpinfo'],
			'quarantine' => (object) Quarantine::all(),
		);
	}

	/**
	 * Sends an email about findings that nobody was told about yet.
	 *
	 * @param string[] $told Marks of findings in earlier emails.
	 * @return string[] Marks of all findings of today.
	 */
	private static function tell( array $told ) {
		$lines = array();
		$marks = array();
		foreach ( self::overview() as $item ) {
			foreach ( $item['found'] as $finding ) {
				$mark    = md5( $item['key'] . '|' . $finding['id'] );
				$marks[] = $mark;
				if ( ! in_array( $mark, $told, true ) ) {
					$lines[] = '- ' . $item['name'] . ' ' . $item['version'] . ': ' . $finding['title'];
				}
			}
		}
		if ( ! $lines ) {
			return $marks;
		}
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		wp_mail(
			get_site_option( 'admin_email' ),
			/* translators: %s: site name. */
			sprintf( __( '[%s] New known vulnerabilities on your site', 'hardensense-security' ), $site ),
			__( 'Hardensense found something new with a known vulnerability:', 'hardensense-security' ) . "\n\n" . implode( "\n", $lines ) . "\n\n" . __( 'See what to do:', 'hardensense-security' ) . "\n" . network_admin_url( 'admin.php?page=hardensense#/inventory' ) . "\n"
		);
		return $marks;
	}
}
