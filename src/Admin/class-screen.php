<?php
/**
 * Admin screen.
 *
 * @package Hardensense
 */

namespace Hardensense\Admin;

use Hardensense\Core\Permissions;
use Hardensense\Core\Plugin;
use Hardensense\Core\Safe_Mode;
use Hardensense\Inventory\Scanner;

defined( 'ABSPATH' ) || exit;

/**
 * Adds the menu page and loads the interface on that page only.
 */
final class Screen {

	const SLUG = 'hardensense';

	/**
	 * Plugin.
	 *
	 * @var Plugin
	 */
	private $plugin;

	/**
	 * Page hook.
	 *
	 * @var string|false
	 */
	private $hook = false;

	/**
	 * Sets up the screen.
	 *
	 * @param Plugin $plugin Plugin.
	 */
	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Adds the hooks.
	 */
	public function register() {
		add_action( is_multisite() ? 'network_admin_menu' : 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( is_multisite() ? 'network_admin_notices' : 'admin_notices', array( $this, 'notice' ) );
	}

	/**
	 * Adds the menu entry with the number of open gaps.
	 */
	public function menu() {
		$gaps  = $this->plugin->open_gaps();
		$title = esc_html__( 'Hardensense', 'hardensense-security' );
		if ( $gaps ) {
			/* translators: %d: number of open security gaps. */
			$label  = sprintf( _n( '%d open gap', '%d open gaps', $gaps, 'hardensense-security' ), $gaps );
			$title .= ' <span class="awaiting-mod"><span aria-hidden="true">' . number_format_i18n( $gaps ) . '</span><span class="screen-reader-text">' . esc_html( $label ) . '</span></span>';
		}
		$this->hook = add_menu_page( __( 'Hardensense', 'hardensense-security' ), $title, Permissions::capability(), self::SLUG, array( $this, 'render' ), 'dashicons-shield-alt', 76 );
	}

	/**
	 * Prints the page.
	 */
	public function render() {
		echo '<div class="wrap"><div id="hardensense-app"><p>' . esc_html__( 'Loading Hardensense…', 'hardensense-security' ) . '</p></div><noscript><p>' . esc_html__( 'This screen needs JavaScript. You can also use the "wp hardensense" commands.', 'hardensense-security' ) . '</p></noscript></div>';
	}

	/**
	 * Loads the interface.
	 *
	 * @param string $hook Current page hook.
	 */
	public function assets( $hook ) {
		if ( ! $this->hook || $hook !== $this->hook ) {
			return;
		}
		$asset = require HARDENSENSE_DIR . '/build/index.asset.php';
		wp_enqueue_script( 'hardensense-app', plugins_url( 'build/index.js', HARDENSENSE_FILE ), $asset['dependencies'], $asset['version'], true );
		wp_set_script_translations( 'hardensense-app', 'hardensense-security' );
		wp_enqueue_style( 'hardensense-app', plugins_url( 'build/index.css', HARDENSENSE_FILE ), array( 'wp-components' ), $asset['version'] );
		wp_add_inline_script(
			'hardensense-app',
			'window.hardensenseConfig = ' . wp_json_encode(
				array(
					'home'  => home_url( '/' ),
					'login' => wp_login_url(),
					'admin' => self_admin_url(),
				)
			) . ';',
			'before'
		);
	}

	/**
	 * Says when protection is off or something serious was found. Only on the plugins and updates pages, where people can act on it.
	 */
	public function notice() {
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->base, array( 'plugins', 'plugins-network', 'update-core', 'update-core-network' ), true ) || ! Permissions::can_manage() ) {
			return;
		}
		$serious = array();
		foreach ( Scanner::overview() as $item ) {
			if ( in_array( $item['worst'], array( 'critical', 'high' ), true ) ) {
				$serious[] = $item['name'];
			}
		}
		if ( $serious ) {
			/* translators: %s: names of plugins or themes. */
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( sprintf( __( 'Serious known vulnerabilities in: %s.', 'hardensense-security' ), implode( ', ', array_slice( $serious, 0, 5 ) ) ) ) . ' <a href="' . esc_url( self_admin_url( 'admin.php?page=' . self::SLUG . '#/inventory' ) ) . '">' . esc_html__( 'See what to do', 'hardensense-security' ) . '</a></p></div>';
		}
		$settings = $this->plugin->settings->get();
		if ( $settings['paused'] && array_filter( $settings['modules'] ) ) {
			echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__( 'Hardensense is paused, so none of its protection is active.', 'hardensense-security' ) . ' <a href="' . esc_url( self_admin_url( 'admin.php?page=' . self::SLUG ) ) . '">' . esc_html__( 'Open Hardensense to resume', 'hardensense-security' ) . '</a></p></div>';
		}
	}
}
