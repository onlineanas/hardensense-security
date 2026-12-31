<?php
/**
 * WP-CLI commands.
 *
 * @package Hardensense
 */

namespace Hardensense\Cli;

use Hardensense\Core\Plugin;
use Hardensense\Core\Safe_Mode;
use Hardensense\Inventory\Scanner;
use WP_CLI;

defined( 'ABSPATH' ) || exit;

/**
 * Manages Hardensense, also when the admin is out of reach.
 */
final class Command {

	/**
	 * Plugin.
	 *
	 * @var Plugin
	 */
	private $plugin;

	/**
	 * Sets up the commands.
	 *
	 * @param Plugin $plugin Plugin.
	 */
	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Shows every control and whether it is on.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : table, json or csv.
	 *
	 * @param array $args  Arguments.
	 * @param array $assoc Options.
	 */
	public function status( $args, $assoc ) {
		$settings = $this->plugin->settings->get();
		$rows     = array();
		foreach ( $this->plugin->registry->all() as $id => $module ) {
			$rows[] = array(
				'control' => $id,
				'on'      => $settings['modules'][ $id ] ? 'yes' : 'no',
				'title'   => $module->texts()['title'],
			);
		}
		WP_CLI\Utils\format_items( isset( $assoc['format'] ) ? $assoc['format'] : 'table', $rows, array( 'control', 'on', 'title' ) );
		if ( $settings['paused'] ) {
			WP_CLI::warning( 'Protection is paused. No control is active.' );
		}
	}

	/**
	 * Emergency off switch: pauses everything and removes the server rules at once, with no tests.
	 */
	public function off() {
		$result = Safe_Mode::turn_off( $this->plugin->settings, $this->plugin->rules );
		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result );
		}
		$this->plugin->history->add( 'off_switch', array() );
		WP_CLI::success( 'Hardensense is off and its server rules are removed. Your choices are kept.' );
	}

	/**
	 * Ends a pause. The change is tested, and undone if the site breaks.
	 */
	public function resume() {
		$this->run( $this->plugin->settings->merge( array( 'paused' => false ) ) );
	}

	/**
	 * Turns a control on. The change is tested, and undone if the site breaks.
	 *
	 * ## OPTIONS
	 *
	 * <control>...
	 * : One or more ids from "wp hardensense status".
	 *
	 * @param array $args Arguments.
	 */
	public function enable( $args ) {
		$this->switch_controls( $args, true );
	}

	/**
	 * Turns a control off.
	 *
	 * ## OPTIONS
	 *
	 * <control>...
	 * : One or more ids from "wp hardensense status".
	 *
	 * @param array $args Arguments.
	 */
	public function disable( $args ) {
		$this->switch_controls( $args, false );
	}

	/**
	 * Looks for known vulnerabilities with the source chosen in the admin.
	 *
	 * ## OPTIONS
	 *
	 * [--cached]
	 * : Shows the last result and asks nobody.
	 *
	 * [--format=<format>]
	 * : table, json or csv.
	 *
	 * @param array $args  Arguments.
	 * @param array $assoc Options.
	 */
	public function scan( $args, $assoc ) {
		$error = isset( $assoc['cached'] ) ? '' : Scanner::run();
		$rows  = array();
		foreach ( Scanner::overview() as $item ) {
			$rows[] = array(
				'component' => $item['key'],
				'version'   => $item['version'],
				'status'    => $item['status'],
				'severity'  => $item['worst'],
				'found'     => count( $item['found'] ),
				'advice'    => $item['advice'],
				'update'    => $item['update_to'],
			);
		}
		WP_CLI\Utils\format_items( isset( $assoc['format'] ) ? $assoc['format'] : 'table', $rows, array( 'component', 'version', 'status', 'severity', 'found', 'advice', 'update' ) );
		if ( $error ) {
			WP_CLI::error( 'The scan did not finish: ' . $error . '. What is listed as unchecked was not checked.' );
		}
		if ( ! Scanner::settings()['source'] ) {
			WP_CLI::warning( 'No vulnerability source is set up. Choose one in the admin, under Inventory.' );
		}
	}

	/**
	 * Lists the saved snapshots, newest first.
	 */
	public function snapshots() {
		foreach ( $this->plugin->snapshots->ids() as $id ) {
			WP_CLI::line( $id );
		}
	}

	/**
	 * Goes back to the settings of a snapshot.
	 *
	 * ## OPTIONS
	 *
	 * <snapshot>
	 * : An id from "wp hardensense snapshots".
	 *
	 * @param array $args Arguments.
	 */
	public function restore( $args ) {
		$snapshot = $this->plugin->snapshots->read( $args[0] );
		if ( is_wp_error( $snapshot ) ) {
			WP_CLI::error( $snapshot );
		}
		$this->run( $snapshot['settings'] );
	}

	/**
	 * Switches controls.
	 *
	 * @param string[] $ids Control ids.
	 * @param bool     $on  New state.
	 */
	private function switch_controls( array $ids, $on ) {
		$unknown = array_diff( $ids, array_keys( $this->plugin->registry->all() ) );
		if ( $unknown ) {
			WP_CLI::error( 'Unknown control: ' . implode( ', ', $unknown ) );
		}
		$this->run( $this->plugin->settings->merge( array( 'modules' => array_fill_keys( $ids, $on ) ) ) );
	}

	/**
	 * Applies settings and reports the result.
	 *
	 * @param array $settings New settings.
	 */
	private function run( array $settings ) {
		if ( Safe_Mode::is_on() ) {
			WP_CLI::error( 'The emergency off switch is on. Remove HARDENSENSE_DISABLE from wp-config.php first.' );
		}
		$result = $this->plugin->runner->apply( $settings );
		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result );
		}
		if ( 'rolled_back' === $result['result'] ) {
			WP_CLI::error( 'The change was undone. Reason: ' . $result['reason'] . ( $result['broken'] ? ' (' . implode( ', ', $result['broken'] ) . ')' : '' ) );
		}
		if ( ! empty( $result['ineffective'] ) ) {
			WP_CLI::warning( 'On, but not working: ' . implode( ', ', $result['ineffective'] ) . '. Your web server needs a rule that Hardensense could not write. The admin screen shows it.' );
		}
		WP_CLI::success( 'unchanged' === $result['result'] ? 'Nothing to change.' : 'Applied, and the site still works.' );
	}
}
