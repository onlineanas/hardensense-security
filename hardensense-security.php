<?php
/**
 * Plugin Name:       Hardensense Security
 * Description:       Reversible security hardening. Every change is explained, tested on your live site and undone automatically if it breaks something.
 * Version:           0.4.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Hardensense contributors
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       hardensense-security
 * Network:           true
 *
 * @package Hardensense
 */

// This file must stay readable by old PHP versions, so that they get a message and not a fatal error.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'HARDENSENSE_VERSION', '0.4.0' );
define( 'HARDENSENSE_FILE', __FILE__ );
define( 'HARDENSENSE_DIR', __DIR__ );

if ( version_compare( PHP_VERSION, '7.4', '<' ) || version_compare( $GLOBALS['wp_version'], '6.2', '<' ) ) {
	/**
	 * Explains why the plugin does nothing on this site.
	 */
	function hardensense_requirements_notice() {
		if ( current_user_can( 'activate_plugins' ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Hardensense is not running. It needs WordPress 6.2 and PHP 7.4 or newer.', 'hardensense-security' ) . '</p></div>';
		}
	}
	add_action( 'admin_notices', 'hardensense_requirements_notice' );
	add_action( 'network_admin_notices', 'hardensense_requirements_notice' );
	return;
}

require_once HARDENSENSE_DIR . '/src/autoload.php';

register_activation_hook( __FILE__, array( 'Hardensense\\Core\\Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Hardensense\\Core\\Plugin', 'deactivate' ) );

Hardensense\Core\Plugin::instance()->boot();
