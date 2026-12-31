<?php
/**
 * Reads a very large JSON file.
 *
 * @package Hardensense
 */

namespace Hardensense\Inventory;

defined( 'ABSPATH' ) || exit;

/**
 * Walks through one JSON object with many members and hands them out one by one, so that a file of 150 MB fits a small server.
 */
final class Records {

	const CHUNK      = 65536;
	const MAX_RECORD = 4194304;

	/**
	 * Whether the file ended where it should. A cut-off download never looks complete.
	 *
	 * @var bool
	 */
	public $complete = false;

	/**
	 * Members of the object.
	 *
	 * @param string $path File.
	 * @return \Generator Decoded members that are objects.
	 */
	public function read( $path ) {
		$this->complete = false;
		$file           = fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- WP_Filesystem can only read whole files.
		if ( ! $file ) {
			return;
		}
		$depth   = 0;
		$quoted  = false;
		$escaped = false;
		$ended   = false;
		$record  = '';
		$bad     = false;
		while ( ! $bad && ! feof( $file ) ) {
			$chunk  = (string) fread( $file, self::CHUNK ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- See above.
			$length = strlen( $chunk );
			$from   = 0;
			$at     = 0;
			if ( $ended ) {
				$bad = '' !== trim( $chunk );
				continue;
			}
			while ( $at < $length ) {
				if ( $escaped ) {
					$escaped = false;
					++$at;
					continue;
				}
				$at += strcspn( $chunk, $quoted ? '"\\' : '"{}[]', $at );
				if ( $at >= $length ) {
					break;
				}
				$sign = $chunk[ $at ];
				++$at;
				if ( $quoted ) {
					$escaped = '\\' === $sign;
					$quoted  = '"' !== $sign;
				} elseif ( '"' === $sign ) {
					$quoted = true;
				} elseif ( '{' === $sign || '[' === $sign ) {
					++$depth;
					if ( 1 === $depth ) {
						if ( '[' === $sign ) {
							$bad = true;
							break;
						}
						$from = $at;
					}
				} else {
					--$depth;
					if ( 1 === $depth ) {
						$member = json_decode( '{' . ltrim( $record . substr( $chunk, $from, $at - $from ), ", \r\n\t" ) . '}', true );
						if ( ! is_array( $member ) || 1 !== count( $member ) ) {
							$bad = true;
							break;
						}
						$record = '';
						$from   = $at;
						$member = reset( $member );
						if ( is_array( $member ) ) {
							yield $member;
						}
					} elseif ( 0 === $depth ) {
						$ended = true;
						$bad   = '' !== trim( substr( $chunk, $at ) ) || '' !== trim( $record . substr( $chunk, $from, $at - $from - 1 ) );
						break;
					}
				}
			}
			if ( ! $ended && $depth > 0 ) {
				$record .= substr( $chunk, $from );
				$bad     = $bad || strlen( $record ) > self::MAX_RECORD;
			}
		}
		fclose( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- See above.
		$this->complete = $ended && ! $bad;
	}
}
