<?php
/**
 * Base class for controls.
 *
 * @package Hardensense
 */

namespace Hardensense\Modules;

use Hardensense\Server\Rules;

defined( 'ABSPATH' ) || exit;

/**
 * One hardening control: what the user reads about it, and what it does.
 */
abstract class Module {

	const SAFE       = 'safe';
	const TEST_FIRST = 'test_first';
	const ADVANCED   = 'advanced';

	const VERIFIED    = 'verified';
	const INEFFECTIVE = 'ineffective';
	const UNKNOWN     = 'unknown';

	/**
	 * Unique id.
	 *
	 * @return string
	 */
	abstract public function id();

	/**
	 * Points in the security score: 10 high, 5 medium, 1 low.
	 *
	 * @return int
	 */
	abstract public function weight();

	/**
	 * Risk of breaking something: SAFE, TEST_FIRST or ADVANCED.
	 *
	 * @return string
	 */
	abstract public function risk();

	/**
	 * Texts for the user: title, description, does, breaks, undo.
	 *
	 * @return array
	 */
	abstract public function texts();

	/**
	 * Adds the WordPress hooks. Runs only while the control is on.
	 */
	public function register() {}

	/**
	 * Server rules this control needs.
	 *
	 * @param string $server Server type from Server\Detector.
	 * @return array Lines by target, Rules::ROOT or Rules::UPLOADS.
	 */
	public function server_rules( $server ) {
		unset( $server );
		return array();
	}

	/**
	 * Tests on the live site whether the control works.
	 *
	 * @param Rules $rules Server rules.
	 * @return string VERIFIED, INEFFECTIVE or UNKNOWN.
	 */
	public function verify( Rules $rules ) {
		unset( $rules );
		return self::UNKNOWN;
	}
}
