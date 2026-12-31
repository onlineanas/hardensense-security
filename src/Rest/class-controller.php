<?php
/**
 * Admin REST routes.
 *
 * @package Hardensense
 */

namespace Hardensense\Rest;

use Hardensense\Apply\Snapshots;
use Hardensense\Core\Keys;
use Hardensense\Core\Permissions;
use Hardensense\Core\Plugin;
use Hardensense\Core\Safe_Mode;
use Hardensense\Core\Store;
use Hardensense\Headers\Csp_Reports;
use Hardensense\Headers\Sources;
use Hardensense\Inventory\Checksums;
use Hardensense\Inventory\Components;
use Hardensense\Inventory\Quarantine;
use Hardensense\Inventory\Scanner;
use Hardensense\Modules\Csp;
use Hardensense\Modules\Module;
use Hardensense\Scan\Report;
use WP_Error;
use WP_REST_Request;

defined( 'ABSPATH' ) || exit;

/**
 * Routes for the admin screen. Core checks the nonce of cookie logins, and every route checks the capability.
 */
final class Controller {

	const NS = 'hardensense/v1';

	/**
	 * Plugin.
	 *
	 * @var Plugin
	 */
	private $plugin;

	/**
	 * Sets up the routes.
	 *
	 * @param Plugin $plugin Plugin.
	 */
	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Registers the routes.
	 */
	public function register_routes() {
		$change_id = array(
			'type'     => 'string',
			'required' => true,
			'pattern'  => '^[a-z0-9]{16,40}$',
		);
		$snapshot  = array(
			'type'              => 'string',
			'required'          => true,
			'validate_callback' => static function ( $value ) {
				return Snapshots::is_id( $value );
			},
		);
		$object    = array(
			'type'     => 'object',
			'required' => true,
		);

		$this->route( '/state', 'GET', 'state' );
		$this->route( '/verify', 'POST', 'verify' );
		$this->route( '/csp-clear', 'POST', 'csp_clear' );
		register_rest_route(
			self::NS,
			'/csp-report',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'csp_report' ),
				'permission_callback' => '__return_true', // Browsers send these without a login. See Csp_Reports for the limits.
				'args'                => array(
					'policy' => array(
						'type'     => 'string',
						'required' => true,
						'enum'     => array( 'front', 'admin' ),
					),
				),
			)
		);
		$this->route( '/export', 'GET', 'export' );
		$text   = array(
			'type'     => 'string',
			'required' => true,
		);
		$switch = array( 'type' => 'boolean' );
		$this->route( '/scan', 'POST', 'scan' );
		$this->route(
			'/scanner',
			'POST',
			'scanner',
			array(
				'source'    => array(
					'type' => 'string',
					'enum' => array( '', 'wordfence', 'wpscan' ),
				),
				'key'       => array( 'type' => 'string' ),
				'directory' => $switch,
				'daily'     => $switch,
				'email'     => $switch,
			)
		);
		$this->route( '/files', 'POST', 'files', array( 'component' => $text ) );
		$this->route( '/quarantine', 'POST', 'quarantine', array( 'name' => $text ) );
		$this->route( '/unquarantine', 'POST', 'unquarantine', array( 'id' => $text ) );
		$this->route( '/pulse', 'GET', 'pulse', array( 'change_id' => $change_id ) );
		$this->route(
			'/confirm',
			'POST',
			'confirm',
			array(
				'change_id' => $change_id,
				'ok'        => array(
					'type'     => 'boolean',
					'required' => true,
				),
			)
		);
		$this->route(
			'/apply',
			'POST',
			'apply',
			array(
				'change_id' => $change_id,
				'changes'   => $object,
			)
		);
		$this->route(
			'/import',
			'POST',
			'import',
			array(
				'change_id' => $change_id,
				'data'      => $object,
			)
		);
		$this->route(
			'/restore',
			'POST',
			'restore',
			array(
				'change_id' => $change_id,
				'snapshot'  => $snapshot,
			)
		);
	}

	/**
	 * Registers one route.
	 *
	 * @param string $path     Path.
	 * @param string $verb     HTTP method.
	 * @param string $callback Method of this class.
	 * @param array  $args     Arguments.
	 */
	private function route( $path, $verb, $callback, array $args = array() ) {
		register_rest_route(
			self::NS,
			$path,
			array(
				'methods'             => $verb,
				'callback'            => array( $this, $callback ),
				'permission_callback' => array( Permissions::class, 'can_manage' ),
				'args'                => $args,
			)
		);
	}

	/**
	 * Everything the admin screen shows.
	 *
	 * @return array
	 */
	public function state() {
		$settings  = $this->plugin->settings->get();
		$server    = $this->plugin->rules->server();
		$checks    = Store::get( Store::CHECKS, array() );
		$snapshots = array_flip( $this->plugin->snapshots->ids() );
		$active    = Safe_Mode::is_on() ? array() : $this->plugin->settings->active_modules( $settings );
		$controls  = array();
		foreach ( $this->plugin->settings->configured( $settings ) as $id => $module ) {
			$known  = isset( $checks[ $id ]['state'] ) ? $checks[ $id ]['state'] : '';
			$status = Module::VERIFIED === $known ? 'elsewhere' : ( Module::INEFFECTIVE === $known ? 'open' : 'unchecked' );
			if ( isset( $active[ $id ] ) ) {
				$status = Module::VERIFIED === $known ? ( $module->only_watches() ? 'watching' : 'closed' ) : ( Module::INEFFECTIVE === $known ? 'ineffective' : 'untested' );
			}
			$controls[] = array(
				'id'          => $id,
				'group'       => $module->group(),
				'risk'        => $module->risk(),
				'weight'      => $module->weight(),
				'counts'      => $module->counts(),
				'unavailable' => $module->unavailable(),
				'text'        => $module->texts(),
				'on'          => $settings['modules'][ $id ],
				'status'      => $status,
				'options'     => self::listed( $module->options() ),
				'values'      => isset( $settings['options'][ $id ] ) ? $settings['options'][ $id ] : new \stdClass(),
				'snippet'     => $module->snippet( $server ),
				'policy'      => $module instanceof Csp ? $module->policy( '…' ) : '',
				'reports'     => $module instanceof Csp ? $this->open_reports( $module ) : array(),
			);
		}
		$history = array();
		foreach ( $this->plugin->history->all() as $entry ) {
			$user                 = empty( $entry['user'] ) ? false : get_userdata( $entry['user'] );
			$entry['user']        = $user ? $user->display_name : '';
			$entry['can_restore'] = isset( $entry['snapshot'], $snapshots[ $entry['snapshot'] ] );
			$history[]            = $entry;
		}
		return array(
			'controls'   => $controls,
			'paused'     => $settings['paused'],
			'keep_data'  => $settings['keep_data'],
			'off_switch' => Safe_Mode::is_on(),
			'server'     => $server,
			'report'     => Store::get( Store::REPORT ),
			'history'    => $history,
			'scanner'    => Scanner::state(),
		);
	}

	/**
	 * What browsers reported and the policy still does not allow, newest first.
	 *
	 * @param Csp $module Policy.
	 * @return array
	 */
	private function open_reports( Csp $module ) {
		$open = array();
		foreach ( Csp_Reports::all() as $report ) {
			if ( 'csp_' . $report['policy'] === $module->id() && ! $module->allows( $report['directive'], $report['source'] ) ) {
				$report['addable'] = in_array( $report['directive'], Sources::DIRECTIVES, true ) && Sources::valid( $report['source'], $report['directive'] );
				$open[]            = $report;
			}
		}
		return array_reverse( $open );
	}

	/**
	 * Takes in a report from a browser. The answer is always the same, so that it tells a sender nothing.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function csp_report( WP_REST_Request $request ) {
		$id       = 'csp_' . $request['policy'];
		$settings = $this->plugin->settings->get();
		if ( ! Safe_Mode::is_on() && ! $settings['paused'] && $settings['modules'][ $id ] ) {
			Csp_Reports::take( $request['policy'], $request->get_body() );
		}
		return new \WP_REST_Response( null, 204 );
	}

	/**
	 * Empties the list of reports.
	 *
	 * @return array
	 */
	public function csp_clear() {
		Store::delete( Store::CSP );
		return $this->state();
	}

	/**
	 * Saves how to look for vulnerabilities. A key goes in, and never comes out.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array|WP_Error
	 */
	public function scanner( WP_REST_Request $request ) {
		$changes = array_filter(
			array(
				'source'    => $request['source'],
				'directory' => $request['directory'],
				'daily'     => $request['daily'],
				'email'     => $request['email'],
			),
			static function ( $value ) {
				return null !== $value;
			}
		);
		$source  = isset( $changes['source'] ) ? $changes['source'] : Scanner::settings()['source'];
		if ( null !== $request['key'] && $source && ! Keys::set( $source, $request['key'] ) ) {
			return new WP_Error( 'hardensense_bad_key', __( 'This does not look like an API key. Copy it again, without spaces. Nothing was saved.', 'hardensense-security' ), array( 'status' => 400 ) );
		}
		Scanner::save( $changes );
		return $this->state();
	}

	/**
	 * Looks for vulnerabilities now. The state says how it went.
	 *
	 * @return array
	 */
	public function scan() {
		Scanner::run();
		return $this->state();
	}

	/**
	 * Checks the files of one plugin or of WordPress.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array|WP_Error
	 */
	public function files( WP_REST_Request $request ) {
		$all = Components::all();
		if ( ! isset( $all[ $request['component'] ] ) || ! in_array( $all[ $request['component'] ]['type'], array( 'core', 'plugin' ), true ) ) {
			return new WP_Error( 'hardensense_not_listed', __( 'This plugin is not installed any more.', 'hardensense-security' ), array( 'status' => 404 ) );
		}
		if ( ! Scanner::settings()['directory'] ) {
			return new WP_Error( 'hardensense_not_allowed', __( 'Allow questions to WordPress.org first.', 'hardensense-security' ), array( 'status' => 409 ) );
		}
		Checksums::check( $all[ $request['component'] ] );
		return $this->state();
	}

	/**
	 * Moves a file out of the public folder.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array|WP_Error
	 */
	public function quarantine( WP_REST_Request $request ) {
		$done = Quarantine::add( $request['name'] );
		return is_wp_error( $done ) ? $done : $this->state();
	}

	/**
	 * Puts a file back.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array|WP_Error
	 */
	public function unquarantine( WP_REST_Request $request ) {
		$done = Quarantine::restore( $request['id'] );
		return is_wp_error( $done ) ? $done : $this->state();
	}

	/**
	 * Turns choices into lists. JavaScript would sort keys that look like numbers.
	 *
	 * @param array $options Options from Module::options().
	 * @return array
	 */
	private static function listed( array $options ) {
		$list = array();
		foreach ( $options as $key => $option ) {
			$choices = array();
			foreach ( isset( $option['choices'] ) ? $option['choices'] : array() as $value => $label ) {
				$choices[] = array(
					'value' => (string) $value,
					'label' => $label,
				);
			}
			$list[] = array_merge(
				$option,
				array(
					'key'     => $key,
					'choices' => $choices,
				)
			);
		}
		return $list;
	}

	/**
	 * Applies changes from the screen.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array|WP_Error
	 */
	public function apply( WP_REST_Request $request ) {
		return $this->run( $this->plugin->settings->merge( $request['changes'] ), $request['change_id'] );
	}

	/**
	 * Goes back to the settings of a snapshot. Only our own rules change, so later edits by other plugins stay.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array|WP_Error
	 */
	public function restore( WP_REST_Request $request ) {
		$snapshot = $this->plugin->snapshots->read( $request['snapshot'] );
		return is_wp_error( $snapshot ) ? $snapshot : $this->run( $snapshot['settings'], $request['change_id'] );
	}

	/**
	 * Applies an exported file.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array|WP_Error
	 */
	public function import( WP_REST_Request $request ) {
		$data = $request['data'];
		if ( ! isset( $data['plugin'], $data['settings']['modules'] ) || 'hardensense-security' !== $data['plugin'] || ! is_array( $data['settings']['modules'] ) ) {
			return new WP_Error( 'hardensense_bad_import', __( 'This is not a Hardensense settings file. Nothing was changed.', 'hardensense-security' ), array( 'status' => 400 ) );
		}
		return $this->run( $this->plugin->settings->merge( $data['settings'] ), $request['change_id'] );
	}

	/**
	 * Runs a change and returns the new state with it.
	 *
	 * @param array  $settings  New settings.
	 * @param string $change_id Change id.
	 * @return array|WP_Error
	 */
	private function run( array $settings, $change_id ) {
		if ( Safe_Mode::is_on() ) {
			return new WP_Error( 'hardensense_off_switch', __( 'The emergency off switch is on. Remove HARDENSENSE_DISABLE from wp-config.php first.', 'hardensense-security' ), array( 'status' => 409 ) );
		}
		$result = $this->plugin->runner->apply( $settings, $change_id );
		if ( is_wp_error( $result ) ) {
			if ( ! $result->get_error_data() ) {
				$result->add_data( array( 'status' => 500 ) );
			}
			return $result;
		}
		return array(
			'change' => $result,
			'state'  => $this->state(),
		);
	}

	/**
	 * Tests the whole site.
	 *
	 * @return array
	 */
	public function verify() {
		if ( ! Safe_Mode::is_on() ) {
			Report::run( $this->plugin );
		}
		return $this->state();
	}

	/**
	 * Tells the browser whether it is time to test the site.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array
	 */
	public function pulse( WP_REST_Request $request ) {
		$pending = Store::fresh( Store::PENDING );
		$ours    = is_array( $pending ) && (string) $pending['id'] === $request['change_id'];
		return array( 'phase' => $ours ? $pending['phase'] : 'none' );
	}

	/**
	 * Receives the browser's answer.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array|WP_Error
	 */
	public function confirm( WP_REST_Request $request ) {
		if ( 'verifying' !== $this->pulse( $request )['phase'] ) {
			return new WP_Error( 'hardensense_no_change', __( 'No change is waiting for this answer.', 'hardensense-security' ), array( 'status' => 409 ) );
		}
		Store::set(
			Store::CONFIRM,
			array(
				'id' => $request['change_id'],
				'ok' => $request['ok'],
			)
		);
		return array( 'received' => true );
	}

	/**
	 * Settings for another site. They hold no secrets.
	 *
	 * @return array
	 */
	public function export() {
		$settings = $this->plugin->settings->get();
		unset( $settings['paused'] );
		return array(
			'plugin'   => 'hardensense-security',
			'version'  => HARDENSENSE_VERSION,
			'settings' => $settings,
		);
	}
}
