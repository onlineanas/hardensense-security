<?php
/**
 * Site Health.
 *
 * @package Hardensense
 */

namespace Hardensense\Admin;

use Hardensense\Core\Permissions;
use Hardensense\Core\Plugin;
use Hardensense\Inventory\Scanner;

defined( 'ABSPATH' ) || exit;

/**
 * Shows open gaps and vulnerable components under Tools, Site Health.
 */
final class Site_Health {

	/**
	 * Plugin.
	 *
	 * @var Plugin
	 */
	private $plugin;

	/**
	 * Sets up the tests.
	 *
	 * @param Plugin $plugin Plugin.
	 */
	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Adds the tests, only for people who may open our screen.
	 *
	 * @param array $tests Tests.
	 * @return array
	 */
	public function add( $tests ) {
		if ( Permissions::can_manage() ) {
			$tests['direct']['hardensense_gaps']  = array(
				'label' => __( 'Security gaps', 'hardensense-security' ),
				'test'  => array( $this, 'gaps' ),
			);
			$tests['direct']['hardensense_vulns'] = array(
				'label' => __( 'Known vulnerabilities', 'hardensense-security' ),
				'test'  => array( $this, 'vulnerabilities' ),
			);
		}
		return $tests;
	}

	/**
	 * Open gaps.
	 *
	 * @return array
	 */
	public function gaps() {
		$open = $this->plugin->open_gaps();
		return $this->answer(
			'hardensense_gaps',
			$open ? 'recommended' : 'good',
			/* translators: %d: number of gaps. */
			$open ? sprintf( _n( '%d security gap is open', '%d security gaps are open', $open, 'hardensense-security' ), $open ) : __( 'Every gap that Hardensense covers is closed', 'hardensense-security' ),
			__( 'Hardensense tests common gaps on your live site and can close them one by one.', 'hardensense-security' ),
			'hardening'
		);
	}

	/**
	 * Vulnerable components.
	 *
	 * @return array
	 */
	public function vulnerabilities() {
		$list      = Scanner::overview();
		$found     = count( wp_list_filter( $list, array( 'status' => 'vulnerable' ) ) );
		$unchecked = count( wp_list_filter( $list, array( 'status' => 'unchecked' ) ) );
		if ( $found ) {
			/* translators: %d: number of plugins, themes or WordPress itself. */
			$title = sprintf( _n( '%d part of your site has a known vulnerability', '%d parts of your site have a known vulnerability', $found, 'hardensense-security' ), $found );
		} else {
			$title = $unchecked ? __( 'Not everything was checked for known vulnerabilities', 'hardensense-security' ) : __( 'No known vulnerabilities in the last check', 'hardensense-security' );
		}
		return $this->answer( 'hardensense_vulns', $found ? 'critical' : ( $unchecked ? 'recommended' : 'good' ), $title, __( 'Attackers look for sites with outdated plugins and themes. Update, replace or delete what is listed.', 'hardensense-security' ), 'inventory' );
	}

	/**
	 * Answer in the shape that Site Health wants.
	 *
	 * @param string $id     Test.
	 * @param string $status good, recommended or critical.
	 * @param string $title  Title.
	 * @param string $text   Text.
	 * @param string $screen Our screen.
	 * @return array
	 */
	private function answer( $id, $status, $title, $text, $screen ) {
		return array(
			'label'       => $title,
			'status'      => $status,
			'badge'       => array(
				'label' => __( 'Security', 'hardensense-security' ),
				'color' => 'blue',
			),
			'description' => '<p>' . esc_html( $text ) . '</p>',
			'actions'     => '<p><a href="' . esc_url( network_admin_url( 'admin.php?page=hardensense#/' . $screen ) ) . '">' . esc_html__( 'Open Hardensense', 'hardensense-security' ) . '</a></p>',
			'test'        => $id,
		);
	}
}
