<?php
/**
 * Turns off the file editors.
 *
 * @package Hardensense
 */

namespace Hardensense\Modules;

use Hardensense\Server\Rules;

defined( 'ABSPATH' ) || exit;

/**
 * Removes the capability to edit theme and plugin files in the admin, without touching wp-config.php.
 */
final class File_Editor extends Module {

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'file_editor';
	}

	/**
	 * {@inheritDoc}
	 */
	public function group() {
		return 'users';
	}

	/**
	 * {@inheritDoc}
	 */
	public function weight() {
		return 5;
	}

	/**
	 * {@inheritDoc}
	 */
	public function risk() {
		return self::SAFE;
	}

	/**
	 * {@inheritDoc}
	 */
	public function texts() {
		return array(
			'title'       => __( 'Turn off the theme and plugin file editors', 'hardensense-security' ),
			'description' => __( 'Someone who takes over an admin account can no longer edit code from the dashboard.', 'hardensense-security' ),
			'does'        => __( 'Removes the built-in file editors for everyone. Your files stay as they are.', 'hardensense-security' ),
			'breaks'      => __( 'You can no longer edit theme or plugin code from the admin. Use your host or SFTP.', 'hardensense-security' ),
			'undo'        => __( 'Turn this off. The editors come back at once.', 'hardensense-security' ),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function register() {
		add_filter( 'map_meta_cap', array( $this, 'deny' ), 10, 2 );
	}

	/**
	 * Denies the file editing capabilities.
	 *
	 * @param string[] $caps Capabilities needed.
	 * @param string   $cap  Capability checked.
	 * @return string[]
	 */
	public function deny( $caps, $cap ) {
		return in_array( $cap, array( 'edit_themes', 'edit_plugins', 'edit_files' ), true ) ? array( 'do_not_allow' ) : $caps;
	}

	/**
	 * Tests the live site.
	 *
	 * @param \Hardensense\Server\Rules $rules Server rules.
	 * @return string VERIFIED, INEFFECTIVE or UNKNOWN.
	 */
	public function verify( Rules $rules ) {
		return in_array( 'do_not_allow', map_meta_cap( 'edit_plugins', get_current_user_id() ), true ) ? self::VERIFIED : self::INEFFECTIVE;
	}
}
