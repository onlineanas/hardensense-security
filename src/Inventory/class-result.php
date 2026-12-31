<?php
/**
 * Result of a look-up.
 *
 * @package Hardensense
 */

namespace Hardensense\Inventory;

defined( 'ABSPATH' ) || exit;

/**
 * Shapes findings and decides which versions they cover.
 */
final class Result {

	/**
	 * Result with every field.
	 *
	 * @param array $fields Known fields.
	 * @return array
	 */
	public static function make( array $fields = array() ) {
		return array_merge(
			array(
				'checked' => array(),
				'known'   => array(),
				'found'   => array(),
				'error'   => '',
				'retry'   => 0,
				'left'    => null,
			),
			$fields
		);
	}

	/**
	 * Whether a version is inside one of the ranges.
	 *
	 * @param string  $version Installed version.
	 * @param array[] $ranges  Each with from, from_in, to and to_in. A star or an empty text means no limit.
	 * @return bool
	 */
	public static function affects( $version, array $ranges ) {
		$version = self::plain( $version );
		foreach ( $ranges as $range ) {
			$from = self::plain( $range['from'] );
			$to   = self::plain( $range['to'] );
			if ( '' !== $from && ! version_compare( $version, $from, $range['from_in'] ? '>=' : '>' ) ) {
				continue;
			}
			if ( '' === $to || version_compare( $version, $to, $range['to_in'] ? '<=' : '<' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Version without a leading v. A star becomes an empty text.
	 *
	 * @param string $version Version.
	 * @return string
	 */
	private static function plain( $version ) {
		$version = trim( (string) $version );
		return '*' === $version ? '' : (string) preg_replace( '/^v(?=\d)/i', '', $version );
	}

	/**
	 * Lowest fixed version above the installed one.
	 *
	 * @param string   $version Installed version.
	 * @param string[] $fixes   Fixed versions.
	 * @return string Empty when there is none.
	 */
	public static function fix( $version, array $fixes ) {
		$best = '';
		foreach ( $fixes as $fix ) {
			$fix = self::plain( is_scalar( $fix ) ? $fix : '' );
			if ( '' !== $fix && version_compare( $fix, self::plain( $version ), '>' ) && ( '' === $best || version_compare( $fix, $best, '<' ) ) ) {
				$best = $fix;
			}
		}
		return $best;
	}

	/**
	 * Severity of a CVSS score.
	 *
	 * @param float|null $score Score.
	 * @return string critical, high, medium, low or unrated.
	 */
	public static function severity( $score ) {
		if ( ! is_numeric( $score ) || $score <= 0 ) {
			return 'unrated';
		}
		return $score >= 9 ? 'critical' : ( $score >= 7 ? 'high' : ( $score >= 4 ? 'medium' : 'low' ) );
	}

	/**
	 * Short plain text from a database that we do not control. Keeps signs such as <= in titles, which sanitize_text_field() would change.
	 * It is only ever shown as text, never as HTML.
	 *
	 * @param mixed $text Text.
	 * @param int   $max  Longest length.
	 * @return string
	 */
	public static function text( $text, $max = 300 ) {
		$text = is_scalar( $text ) ? wp_check_invalid_utf8( (string) $text, true ) : '';
		$text = trim( (string) preg_replace( array( '~</?[a-z!][^>]*>~i', '/[\x00-\x20\x7f]+/' ), array( '', ' ' ), $text ) );
		return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $max ) : substr( $text, 0, $max );
	}
}
