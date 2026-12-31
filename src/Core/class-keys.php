<?php
/**
 * API keys.
 *
 * @package Hardensense
 */

namespace Hardensense\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps the owner's own API keys apart from the settings, so that they never reach an export, a snapshot or the screen.
 *
 * A saved key is encrypted with the login keys of wp-config.php. That protects a copied database, not a server that is taken over.
 */
final class Keys {

	const CONSTANTS = array(
		'wordfence' => 'HARDENSENSE_WORDFENCE_KEY',
		'wpscan'    => 'HARDENSENSE_WPSCAN_TOKEN',
	);

	/**
	 * A key, or an empty string.
	 *
	 * @param string $name Key of CONSTANTS.
	 * @return string
	 */
	public static function get( $name ) {
		if ( self::is_fixed( $name ) ) {
			return trim( (string) constant( self::CONSTANTS[ $name ] ) );
		}
		$saved  = Store::get( Store::KEYS, array() );
		$secret = self::secret();
		$raw    = isset( $saved[ $name ] ) ? base64_decode( (string) $saved[ $name ], true ) : false; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Binary data in the database.
		if ( ! $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES ) {
			return '';
		}
		$nonce = substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$key   = sodium_crypto_secretbox_open( substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), $nonce, $secret );
		return false === $key ? '' : $key;
	}

	/**
	 * Saves or, with an empty value, deletes a key.
	 *
	 * @param string $name  Key of CONSTANTS.
	 * @param string $value Key.
	 * @return bool False when it does not look like a key.
	 */
	public static function set( $name, $value ) {
		$saved  = (array) Store::get( Store::KEYS, array() );
		$value  = trim( $value );
		$secret = self::secret();
		if ( '' === $value ) {
			unset( $saved[ $name ] );
		} elseif ( preg_match( '/^[A-Za-z0-9_.\-]{16,256}$/D', $value ) ) {
			$nonce          = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			$saved[ $name ] = base64_encode( $nonce . sodium_crypto_secretbox( $value, $nonce, $secret ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Binary data in the database.
		} else {
			return false;
		}
		if ( $saved ) {
			Store::set( Store::KEYS, $saved );
		} else {
			Store::delete( Store::KEYS );
		}
		return true;
	}

	/**
	 * Whether wp-config.php holds the key.
	 *
	 * @param string $name Key of CONSTANTS.
	 * @return bool
	 */
	public static function is_fixed( $name ) {
		return defined( self::CONSTANTS[ $name ] ) && '' !== trim( (string) constant( self::CONSTANTS[ $name ] ) );
	}

	/**
	 * Encryption key.
	 *
	 * @return string
	 */
	private static function secret() {
		// PHP can be built without sodium. WordPress brings its own copy.
		if ( ! function_exists( 'sodium_crypto_secretbox' ) ) {
			require_once ABSPATH . WPINC . '/sodium_compat/autoload.php';
		}
		return hash( 'sha256', 'hardensense|' . wp_salt( 'secure_auth' ), true );
	}
}
