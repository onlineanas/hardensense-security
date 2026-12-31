<?php
/**
 * Gives the same answer to every failed login.
 *
 * @package Hardensense
 */

namespace Hardensense\Modules;

use Hardensense\Scan\Usernames;
use Hardensense\Server\Rules;

defined( 'ABSPATH' ) || exit;

/**
 * Gives the same answer to every failed login.
 */
final class Login_Errors extends Module {

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'login_errors';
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
			'title'       => __( 'Use one message for failed logins', 'hardensense-security' ),
			'description' => __( 'The login page no longer confirms which usernames exist.', 'hardensense-security' ),
			'does'        => __( 'Shows the same message for a wrong username and a wrong password. The lost password form answers the same way for every name.', 'hardensense-security' ),
			'breaks'      => __( 'People who mistype their username get a less exact hint.', 'hardensense-security' ),
			'undo'        => __( 'Turn this off. The standard messages come back at once.', 'hardensense-security' ),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function register() {
		add_filter( 'authenticate', array( $this, 'one_message' ), 100 );
		add_filter( 'lostpassword_errors', array( $this, 'one_answer' ), 100, 2 );
		add_filter( 'shake_error_codes', array( $this, 'shake' ) );
	}

	/**
	 * Replaces the messages that tell a username exists. Messages from other plugins stay.
	 *
	 * @param mixed $user User, error or null.
	 * @return mixed
	 */
	public function one_message( $user ) {
		if ( is_wp_error( $user ) && array_intersect( Usernames::TELLING_CODES, $user->get_error_codes() ) ) {
			return new \WP_Error( 'hardensense_login', __( '<strong>Error:</strong> The username or password is wrong.', 'hardensense-security' ) );
		}
		return $user;
	}

	/**
	 * Sends unknown names to the same page as known ones.
	 *
	 * @param \WP_Error      $errors Errors.
	 * @param \WP_User|false $user   User, or false when there is none.
	 * @return \WP_Error
	 */
	public function one_answer( $errors, $user ) {
		$wrong = array_diff( $errors->get_error_codes(), array( 'empty_username' ) );
		if ( isset( $GLOBALS['pagenow'] ) && 'wp-login.php' === $GLOBALS['pagenow'] && ( array_intersect( $wrong, array( 'invalid_email', 'invalidcombo' ) ) || ( ! $user && ! $errors->has_errors() ) ) ) {
			wp_safe_redirect( add_query_arg( 'checkemail', 'confirm', wp_login_url() ) );
			exit;
		}
		return $errors;
	}

	/**
	 * Keeps the login form's shake.
	 *
	 * @param string[] $codes Error codes.
	 * @return string[]
	 */
	public function shake( $codes ) {
		$codes[] = 'hardensense_login';
		return $codes;
	}

	/**
	 * Tests the live site.
	 *
	 * @param Rules $rules Server rules.
	 * @return string VERIFIED, INEFFECTIVE or UNKNOWN.
	 */
	public function verify( Rules $rules ) {
		unset( $rules );
		return Usernames::OPEN === Usernames::login_message() ? self::INEFFECTIVE : self::VERIFIED;
	}
}
