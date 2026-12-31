<?php
/**
 * Base class for controls.
 *
 * @package Hardensense
 */

namespace Hardensense\Modules;

use Hardensense\Server\Detector;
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
	 * Chosen options.
	 *
	 * @var array
	 */
	protected $options = array();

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
	 * Where the control is shown: users, server, info, rest, https or headers.
	 *
	 * @return string
	 */
	abstract public function group();

	/**
	 * Choices the user has, by key. Each has a type (select, multi, list or text), a label, a default and, for select and multi, choices.
	 *
	 * @return array
	 */
	public function options() {
		return array();
	}

	/**
	 * Why the control can't work on this site, or an empty string.
	 *
	 * @return string
	 */
	public function unavailable() {
		return '';
	}

	/**
	 * Whether an open control counts as a gap. Advanced ones are a choice, not a gap.
	 *
	 * @return bool
	 */
	public function counts() {
		return self::ADVANCED !== $this->risk() && '' === $this->unavailable();
	}

	/**
	 * Whether the control only reports with the chosen options, and closes nothing.
	 *
	 * @return bool
	 */
	public function only_watches() {
		return false;
	}

	/**
	 * Copy of the control with the user's options.
	 *
	 * @param array $options Valid options.
	 * @return static
	 */
	public function with( array $options ) {
		$copy          = clone $this;
		$copy->options = $options;
		return $copy;
	}

	/**
	 * One option, or its default.
	 *
	 * @param string $key Option.
	 * @return mixed
	 */
	protected function option( $key ) {
		return isset( $this->options[ $key ] ) ? $this->options[ $key ] : $this->options()[ $key ]['default'];
	}

	/**
	 * Whether the site's own address uses HTTPS.
	 *
	 * @return bool
	 */
	protected static function has_https() {
		return 'https' === wp_parse_url( home_url(), PHP_URL_SCHEME );
	}

	/**
	 * Text for controls that need HTTPS.
	 *
	 * @return string Empty on an HTTPS site.
	 */
	protected static function needs_https() {
		return self::has_https() ? '' : __( 'Your site address starts with http://. Get a free certificate from your host, then change the address under Settings, General.', 'hardensense-security' );
	}

	/**
	 * Turns a yes or no from a live test into a result.
	 *
	 * @param array|null $response Response, or null when the site could not reach itself.
	 * @param bool       $closed   Whether the gap is closed.
	 * @return string
	 */
	protected static function result( $response, $closed ) {
		return null === $response || $response['status'] >= 500 ? self::UNKNOWN : ( $closed ? self::VERIFIED : self::INEFFECTIVE );
	}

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
	 * Lines that the host must add, for what the plugin can't write itself.
	 *
	 * @param string $server Server type from Server\Detector.
	 * @return string Empty when there is nothing to add.
	 */
	public function snippet( $server ) {
		$rules = Detector::reads_htaccess( $server ) ? array() : $this->server_rules( $server );
		return $rules ? implode( "\n", array_merge( ...array_values( $rules ) ) ) : '';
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
