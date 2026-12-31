<?php
/**
 * Start-up.
 *
 * @package Hardensense
 */

namespace Hardensense\Core;

use Hardensense\Admin\Screen;
use Hardensense\Apply\History;
use Hardensense\Apply\Health;
use Hardensense\Apply\Runner;
use Hardensense\Apply\Snapshots;
use Hardensense\Apply\Storage;
use Hardensense\Cli\Command;
use Hardensense\Modules;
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
		$this->registry->add( new Modules\Rest_Batch() );
		$this->registry->add( new Modules\Uploads_Php() );
		$this->registry->add( new Modules\Directory_Listing() );
		$this->registry->add( new Modules\File_Editor() );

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
			foreach ( $this->settings->active_modules( $this->settings->get() ) as $module ) {
				$module->register();
			}
			add_action( 'init', array( $this->runner, 'recover_abandoned' ), 1 );
		}

		add_action( 'rest_api_init', array( new Controller( $this ), 'register_routes' ) );
		if ( is_admin() ) {
			( new Screen( $this ) )->register();
		}
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'hardensense', new Command( $this ) );
		}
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
	}

	/**
	 * Runs on deactivation. Settings stay, paused, so that reactivating never writes server rules by itself.
	 */
	public static function deactivate() {
		$plugin  = self::instance();
		$current = $plugin->settings->get();
		if ( array_filter( $current['modules'] ) ) {
			Safe_Mode::turn_off( $plugin->settings, $plugin->rules );
		}
	}
}
