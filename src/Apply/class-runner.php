<?php
/**
 * Applies changes.
 *
 * @package Hardensense
 */

namespace Hardensense\Apply;

use Hardensense\Core\Settings;
use Hardensense\Core\Store;
use Hardensense\Modules\Module;
use Hardensense\Server\Rules;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * The only way a user's change reaches the site: snapshot, trial, write, test, then keep or undo.
 *
 * A bad server rule can stop every new request, so the request that made the change stays open and undoes it itself.
 */
final class Runner {

	/**
	 * Seconds the browser has to confirm that the site works.
	 */
	const BROWSER_WAIT = 25;

	/**
	 * Seconds after which an unfinished change counts as abandoned.
	 */
	const ABANDONED = 150;

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Server rules.
	 *
	 * @var Rules
	 */
	private $rules;

	/**
	 * Snapshots.
	 *
	 * @var Snapshots
	 */
	private $snapshots;

	/**
	 * Change history.
	 *
	 * @var History
	 */
	private $history;

	/**
	 * Live site checks.
	 *
	 * @var Health
	 */
	private $health;

	/**
	 * State to go back to while a change is unconfirmed.
	 *
	 * @var array|null
	 */
	private $undo;

	/**
	 * Sets up the runner.
	 *
	 * @param Settings  $settings  Settings.
	 * @param Rules     $rules     Server rules.
	 * @param Snapshots $snapshots Snapshots.
	 * @param History   $history   Change history.
	 * @param Health    $health    Live site checks.
	 */
	public function __construct( Settings $settings, Rules $rules, Snapshots $snapshots, History $history, Health $health ) {
		$this->settings  = $settings;
		$this->rules     = $rules;
		$this->snapshots = $snapshots;
		$this->history   = $history;
		$this->health    = $health;
	}

	/**
	 * Applies new settings, and undoes them when the site breaks.
	 *
	 * @param array       $next      Complete new settings.
	 * @param string|null $change_id Id the browser uses to confirm, or null when no browser takes part.
	 * @return array|WP_Error Result, or the reason that nothing changed.
	 */
	public function apply( array $next, $change_id = null ) {
		if ( ! $this->lock() ) {
			return new WP_Error( 'hardensense_busy', __( 'Another change is being applied. Try again in a minute.', 'hardensense-security' ), array( 'status' => 409 ) );
		}
		try {
			$this->restore_abandoned();
			return $this->run( $this->settings->sanitize( $next ), $change_id );
		} finally {
			$this->unlock();
		}
	}

	/**
	 * Runs the steps.
	 *
	 * @param array       $next      New settings.
	 * @param string|null $change_id Browser confirmation id.
	 * @return array|WP_Error
	 */
	private function run( array $next, $change_id ) {
		ignore_user_abort( true );
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( self::ABANDONED ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- The tests must finish, or the change is undone.
		}

		$current = $this->settings->get();
		$plan    = $this->rules->plan( $this->rules->compile( $this->settings->active_modules( $next ) ) );
		if ( is_wp_error( $plan ) ) {
			return $plan;
		}
		if ( $next === $current && ! $plan ) {
			return array(
				'result' => 'unchanged',
				'broken' => array(),
			);
		}

		$before    = $this->health->probe();
		$reachable = (bool) array_filter( $before, array( Health::class, 'works' ) );
		if ( ! $reachable && null === $change_id ) {
			return new WP_Error( 'hardensense_no_loopback', __( 'The site could not open its own pages, so a change could not be tested. Nothing was changed. Make this change from the admin screen, where your browser can test it.', 'hardensense-security' ) );
		}

		$snapshot = $this->snapshots->create( $current );
		if ( is_wp_error( $snapshot ) ) {
			return $snapshot;
		}

		foreach ( $plan as $content ) {
			$trial = $this->trial( $content );
			if ( is_wp_error( $trial ) ) {
				return $trial;
			}
		}

		$old = array();
		foreach ( array_keys( $plan ) as $target ) {
			$old[ $target ] = $this->rules->read( $this->rules->paths()[ $target ] );
		}
		$this->undo = array(
			'settings' => $current,
			'files'    => $old,
			'written'  => $plan,
			// Worked out now, because the database may be gone when the change is undone.
			'paths'    => $this->rules->paths(),
		);
		Store::delete( Store::CONFIRM );
		Store::set(
			Store::PENDING,
			array(
				'id'       => $change_id,
				'snapshot' => $snapshot,
				'until'    => time() + self::ABANDONED,
				'phase'    => 'writing',
			)
		);
		// Covers a PHP error or a time limit in this request.
		register_shutdown_function( array( $this, 'undo_unconfirmed' ) );

		$reason = '';
		$broken = array();
		$this->settings->save( $next );
		foreach ( $plan as $target => $content ) {
			if ( ! $this->rules->put( $target, '' === $content ? null : $content ) ) {
				$reason = 'write_failed';
				break;
			}
		}
		if ( ! $reason && $reachable ) {
			$broken = $this->health->regressions( $before );
			$reason = $broken ? 'site_check' : '';
		}
		if ( ! $reason && null !== $change_id ) {
			$reason = $this->wait_for_browser( $change_id );
		}

		$details            = array(
			'snapshot' => $snapshot,
			'on'       => array_keys( array_diff_assoc( array_filter( $next['modules'] ), array_filter( $current['modules'] ) ) ),
			'off'      => array_keys( array_diff_assoc( array_filter( $current['modules'] ), array_filter( $next['modules'] ) ) ),
			'broken'   => $broken,
			'reason'   => $reason,
		);
		$details['options'] = array_keys(
			array_filter(
				$next['options'],
				static function ( $values, $id ) use ( $current ) {
					return ! isset( $current['options'][ $id ] ) || $values !== $current['options'][ $id ];
				},
				ARRAY_FILTER_USE_BOTH
			)
		);
		if ( $next['paused'] !== $current['paused'] ) {
			$details['paused'] = $next['paused'];
		}
		if ( $reason ) {
			$details['restored'] = $this->undo_unconfirmed();
			$this->history->add( 'rolled_back', $details );
			return array_merge( array( 'result' => 'rolled_back' ), $details );
		}

		$this->undo = null;
		Store::delete( Store::PENDING );
		Store::delete( Store::CONFIRM );
		$this->history->add( 'applied', $details );
		$details['ineffective'] = array_keys( array_intersect_key( wp_list_filter( $this->verify( $current ), array( 'state' => Module::INEFFECTIVE ) ), $this->settings->active_modules( $next ) ) );
		return array_merge( array( 'result' => 'applied' ), $details );
	}

	/**
	 * Tries new rules in an empty folder first. A rule the server rejects then breaks only that folder.
	 *
	 * @param string $content Complete new rules file.
	 * @return true|WP_Error
	 */
	private function trial( $content ) {
		$lines = '';
		if ( preg_match( '/^' . preg_quote( Rules::BEGIN, '/' ) . '.*?' . preg_quote( Rules::END, '/' ) . '/ms', $content, $match ) ) {
			$lines = $match[0];
		}
		$uploads = wp_upload_dir( null, false );
		$name    = 'hardensense-trial-' . strtolower( wp_generate_password( 20, false ) );
		$dir     = trailingslashit( $uploads['basedir'] ) . $name;
		$url     = trailingslashit( $uploads['baseurl'] ) . $name . '/trial.txt';
		if ( '' === $lines || ! wp_mkdir_p( $dir ) ) {
			return true; // Only removing rules, or no place to try them. The live test still follows.
		}
		$this->rules->write_atomic( $dir . '/trial.txt', $name );
		$without = Health::request( $url );
		$this->rules->write_atomic( $dir . '/.htaccess', $lines );
		$with = Health::request( $url );
		foreach ( array( '/.htaccess', '/trial.txt' ) as $file ) {
			wp_delete_file( $dir . $file );
		}
		rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Own empty folder.
		if ( $without && 200 === $without['status'] && $with && $with['status'] >= 500 ) {
			return new WP_Error( 'hardensense_trial_failed', __( 'Your web server does not accept this rule. It was tried in an empty test folder, so your site was not affected and nothing was changed.', 'hardensense-security' ) );
		}
		return true;
	}

	/**
	 * Waits until the browser says that the site works.
	 *
	 * @param string $change_id Change id.
	 * @return string Empty when confirmed, else the reason to undo.
	 */
	private function wait_for_browser( $change_id ) {
		$pending          = Store::get( Store::PENDING );
		$pending['phase'] = 'verifying';
		Store::set( Store::PENDING, $pending );
		$until = microtime( true ) + self::BROWSER_WAIT;
		while ( microtime( true ) < $until ) {
			$answer = Store::fresh( Store::CONFIRM );
			if ( is_array( $answer ) && isset( $answer['id'], $answer['ok'] ) && hash_equals( $change_id, (string) $answer['id'] ) ) {
				return $answer['ok'] ? '' : 'browser_check';
			}
			usleep( 400000 );
		}
		return 'no_answer';
	}

	/**
	 * Goes back to the state before an unconfirmed change. Also runs at shutdown.
	 *
	 * @return bool Whether everything was put back.
	 */
	public function undo_unconfirmed() {
		if ( null === $this->undo ) {
			return true;
		}
		$undo       = $this->undo;
		$this->undo = null;
		$ok         = $this->put_back( $undo['files'], $undo['written'], $undo['paths'] );
		$this->settings->save( $undo['settings'] );
		if ( $ok ) {
			Store::delete( Store::PENDING );
			Store::delete( Store::CONFIRM );
		}
		return $ok;
	}

	/**
	 * Puts rules files back.
	 *
	 * @param array      $files   Earlier content by target, null for a file that did not exist.
	 * @param array|null $written What we wrote. A file that someone else changed since then only loses our block.
	 * @param string[]   $paths   Paths by target.
	 * @return bool
	 */
	private function put_back( array $files, $written, array $paths ) {
		$ok = true;
		foreach ( $files as $target => $content ) {
			if ( ! isset( $paths[ $target ] ) ) {
				$ok = false;
				continue;
			}
			$now = $this->rules->read( $paths[ $target ] );
			if ( $now === $content ) {
				continue;
			}
			if ( is_string( $now ) && ( null === $written || $now !== $written[ $target ] ) ) {
				$lines = array();
				if ( is_string( $content ) && preg_match( '/^' . preg_quote( Rules::BEGIN, '/' ) . '\R(.*?)\R' . preg_quote( Rules::END, '/' ) . '/ms', $content, $match ) ) {
					$lines = preg_split( '/\R/', $match[1] );
				}
				$merged = $this->rules->merge( $now, $lines );
				if ( ! is_wp_error( $merged ) ) {
					$content = '' === $merged ? null : $merged;
				}
			}
			$ok = $this->rules->put( $target, $content, $paths ) && $ok;
		}
		return $ok;
	}

	/**
	 * Undoes a change whose request was killed before it could finish. Runs on normal page loads.
	 */
	public function recover_abandoned() {
		$pending = Store::get( Store::PENDING );
		if ( ! is_array( $pending ) || time() < $pending['until'] || ! $this->lock() ) {
			return;
		}
		$this->restore_abandoned();
		$this->unlock();
	}

	/**
	 * Restores the snapshot of an unfinished change. The caller holds the lock, so its request is gone.
	 */
	private function restore_abandoned() {
		$pending = Store::fresh( Store::PENDING );
		if ( ! is_array( $pending ) ) {
			return;
		}
		$snapshot = $this->snapshots->read( $pending['snapshot'] );
		if ( ! is_wp_error( $snapshot ) ) {
			$this->put_back( $snapshot['files'], null, $this->rules->paths() );
			$this->settings->save( $snapshot['settings'] );
		} else {
			$this->rules->remove_all();
		}
		Store::delete( Store::PENDING );
		Store::delete( Store::CONFIRM );
		$this->history->add(
			'rolled_back',
			array(
				'snapshot' => $pending['snapshot'],
				'reason'   => 'interrupted',
			)
		);
	}

	/**
	 * Tests the controls on the live site.
	 *
	 * @param array|null $previous Settings this request started with, to test only what is on after a change. Null tests every control, also those that are off.
	 * @return array Result by control.
	 */
	public function verify( $previous = null ) {
		Health::forget();
		$settings = $this->settings->get();
		$now      = $this->settings->active_modules( $settings );
		$loaded   = null === $previous ? $now : $this->settings->active_modules( $previous );
		$results  = null === $previous ? array() : (array) Store::get( Store::CHECKS, array() );
		foreach ( array_diff_key( $loaded, $now ) as $id => $module ) {
			// We closed this gap ourselves, so it is open again.
			$results[ $id ] = array(
				'state' => Module::INEFFECTIVE,
				'time'  => time(),
			);
		}
		foreach ( null === $previous ? $this->settings->configured( $settings ) : $now as $id => $module ) {
			if ( isset( $now[ $id ] ) && ! isset( $loaded[ $id ] ) ) {
				$module->register();
			}
			$results[ $id ] = array(
				'state' => $module->unavailable() ? Module::UNKNOWN : $module->verify( $this->rules ),
				'time'  => time(),
			);
		}
		Store::set( Store::CHECKS, $results );
		return $results;
	}

	/**
	 * Takes the lock. The database frees it by itself when the request dies.
	 *
	 * @return bool
	 */
	private function lock() {
		global $wpdb;
		$got = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, 0 )', $this->lock_name() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A lock can't be cached.
		return '1' === (string) $got;
	}

	/**
	 * Frees the lock.
	 */
	private function unlock() {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', $this->lock_name() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A lock can't be cached.
	}

	/**
	 * Lock name, unique to this site on a shared database server.
	 *
	 * @return string
	 */
	private function lock_name() {
		global $wpdb;
		return 'hardensense_' . substr( md5( DB_NAME . $wpdb->base_prefix ), 0, 16 );
	}
}
