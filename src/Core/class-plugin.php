<?php
/**
 * Start-up.
 *
 * @package Hardensense
 */

namespace Hardensense\Core;

use Hardensense\Admin\Screen;
use Hardensense\Admin\Site_Health;
use Hardensense\Apply\History;
use Hardensense\Apply\Health;
use Hardensense\Apply\Runner;
use Hardensense\Apply\Snapshots;
use Hardensense\Apply\Storage;
use Hardensense\Cli\Command;
use Hardensense\Inventory\Scanner;
use Hardensense\Modules;
use Hardensense\Modules\Module;
use Hardensense\Rest\Controller;
use Hardensense\Server\Detector;
use Hardensense\Server\Rules;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the services and hooks them into WordPress.
 */
final class Plugin {

	/**
	 * Single instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance;

	/**
	 * Control registry.
	 *
	 * @var Registry
	 */
	public $registry;

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	public $settings;

	/**
	 * Server rules.
	 *
	 * @var Rules
	 */
	public $rules;

	/**
	 * Applies and undoes changes.
	 *
	 * @var Runner
	 */
	public $runner;

	/**
	 * Snapshots.
	 *
	 * @var Snapshots
	 */
	public $snapshots;

	/**
	 * Change history.
	 *
	 * @var History
	 */
	public $history;

	/**
	 * Returns the single instance.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Builds the services.
	 */
	private function __construct() {
		$this->registry = new Registry();
		foreach ( array( 'Rest_Batch', 'Uploads_Php', 'Sensitive_Files', 'Https_Redirect', 'User_Enum', 'Login_Errors', 'Xmlrpc', 'Pingbacks', 'Cookies', 'Directory_Listing', 'File_Editor', 'Error_Pages', 'Version_Info', 'Http_Methods', 'Rest_Visitors' ) as $name ) {
			$class = 'Hardensense\\Modules\\' . $name;
			$this->registry->add( new $class() );
		}
		foreach ( Modules\Security_Header::NAMES as $id => $name ) {
			$this->registry->add( new Modules\Security_Header( $id ) );
		}

		$this->registry->add( new Modules\Csp( 'front' ) );
		$this->registry->add( new Modules\Csp( 'admin' ) );

		$this->settings  = new Settings( $this->registry );
		$this->rules     = new Rules( new Detector() );
		$this->history   = new History();
		$this->snapshots = new Snapshots( new Storage(), $this->rules );
		$this->runner    = new Runner( $this->settings, $this->rules, $this->snapshots, $this->history, new Health() );
	}

	/**
	 * Hooks the plugin into WordPress.
	 */
	public function boot() {
		if ( Safe_Mode::is_on() ) {
			add_action( 'init', array( $this, 'enforce_off_switch' ), 1 );
		} else {
			// Runs before other init callbacks. Any earlier and translations are not ready.
			add_action( 'init', array( $this, 'register_modules' ), -10 );
			add_action( 'init', array( $this->runner, 'recover_abandoned' ), 1 );
		}

		Scanner::register();
		add_filter( 'site_status_tests', array( new Site_Health( $this ), 'add' ) );
		add_action( 'rest_api_init', array( new Controller( $this ), 'register_routes' ) );
		if ( is_admin() ) {
			( new Screen( $this ) )->register();
		}
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'hardensense', new Command( $this ) );
		}
	}

	/**
	 * Hooks in the controls that are on.
	 */
	public function register_modules() {
		foreach ( $this->settings->active_modules( $this->settings->get() ) as $module ) {
			$module->register();
		}
	}

	/**
	 * Controls that count as a gap and are still open.
	 *
	 * @return int
	 */
	public function open_gaps() {
		$active = Safe_Mode::is_on() ? array() : $this->settings->active_modules( $this->settings->get() );
		$checks = (array) Store::get( Store::CHECKS, array() );
		$gaps   = 0;
		foreach ( $this->registry->all() as $id => $module ) {
			$state = isset( $checks[ $id ]['state'] ) ? $checks[ $id ]['state'] : Module::UNKNOWN;
			$open  = isset( $active[ $id ] ) ? Module::INEFFECTIVE === $state : Module::VERIFIED !== $state;
			$gaps += $module->counts() && $open ? 1 : 0;
		}
		return $gaps;
	}

	/**
	 * Removes server rules once when the off switch is found on.
	 */
	public function enforce_off_switch() {
		if ( ! $this->settings->get()['paused'] ) {
			Safe_Mode::turn_off( $this->settings, $this->rules );
			$this->history->add( 'off_switch', array() );
		}
	}

	/**
	 * Runs on activation. Changes nothing on the site.
	 */
	public static function activate() {
		if ( false === Store::get( Store::SETTINGS, false ) ) {
			self::instance()->settings->save( array() );
		}
		Scanner::start();
	}

	/**
	 * Runs on deactivation. Settings stay, paused, so that reactivating never writes server rules by itself.
	 */
	public static function deactivate() {
		Scanner::stop();
		$plugin  = self::instance();
		$current = $plugin->settings->get();
		if ( array_filter( $current['modules'] ) ) {
			Safe_Mode::turn_off( $plugin->settings, $plugin->rules );
		}
	}
}
