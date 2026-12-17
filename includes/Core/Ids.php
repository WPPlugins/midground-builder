<?php
/**
 * Stable element ids.
 *
 * @package Midground
 */

namespace Midground\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Element ids are short, lowercase and start with a letter so they are valid
 * in CSS class names (`.mg-{id}`) and HTML ids.
 */
final class Ids {

	public const PATTERN = '/^[a-z][a-z0-9]{5,15}$/';

	/**
	 * Generate a new id.
	 */
	public static function generate(): string {
		$alphabet = 'abcdefghijklmnopqrstuvwxyz0123456789';
		$id       = $alphabet[ random_int( 0, 25 ) ];
		for ( $i = 0; $i < 7; $i++ ) {
			$id .= $alphabet[ random_int( 0, 35 ) ];
		}
		return $id;
	}

	/**
	 * Whether an id is well formed.
	 *
	 * @param mixed $id Candidate.
	 */
	public static function is_valid( $id ): bool {
		return is_string( $id ) && 1 === preg_match( self::PATTERN, $id );
	}
}
