<?php
/**
 * Strict validators for CSS values stored in documents.
 *
 * Every value that ends up in generated CSS passes through one of these. They
 * accept a narrow grammar, so user data can never close a declaration, open a
 * comment, load a remote resource or inject markup.
 *
 * The JavaScript twin lives in src/shared/css-values.js and is covered by the
 * same fixtures (tests/fixtures/css-values.json).
 *
 * @package Midground
 */

namespace Midground\Core;

defined( 'ABSPATH' ) || exit;

/**
 * CSS value validation.
 */
final class Css {

	private const UNITS    = 'px|rem|em|%|vh|vw|vmin|vmax|svh|lvh|dvh|svw|dvw|ch|ex|fr';
	private const TOKEN    = '/^var\(--mg-[a-z0-9-]{1,40}\)$/';
	private const MATH     = '/^(calc|clamp|min|max)\([0-9a-z%.+\-*\/(), ]{1,120}\)$/';
	private const MATH_BAD = '/\/\*|\*\/|url|expression|var\((?!--mg-)/i';

	/**
	 * Validate a value by kind. Returns the normalized value or null.
	 *
	 * @param mixed  $value Raw value.
	 * @param string $kind  length|size|color|number|integer|ratio|keyword|shadow|angle|time.
	 * @param array  $opts  Options: min, max, options (for keyword).
	 * @return string|int|float|null
	 */
	public static function validate( $value, string $kind, array $opts = array() ) {
		if ( is_bool( $value ) || null === $value || is_array( $value ) ) {
			return null;
		}
		if ( ! is_string( $value ) && ! is_int( $value ) && ! is_float( $value ) ) {
			return null;
		}
		switch ( $kind ) {
			case 'length':
				return self::length( (string) $value, $opts );
			case 'color':
				return self::color( (string) $value );
			case 'number':
				return self::number( $value, $opts );
			case 'integer':
				$n = self::number( $value, $opts );
				return null === $n ? null : (int) round( $n );
			case 'ratio':
				return self::ratio( (string) $value );
			case 'keyword':
				$v = (string) $value;
				return in_array( $v, $opts['options'] ?? array(), true ) ? $v : null;
			case 'shadow':
				return self::shadow( (string) $value );
			case 'font':
				return self::font_family( (string) $value );
			default:
				return null;
		}
	}

	/**
	 * Whether the value is a Midground design token reference.
	 *
	 * @param string $value Value.
	 */
	public static function is_token( string $value ): bool {
		return 1 === preg_match( self::TOKEN, $value );
	}

	/**
	 * Length: 12px, 1.5rem, -4px, 50%, auto, 0, var(--mg-*), calc()/clamp()/min()/max().
	 *
	 * @param string $value Value.
	 * @param array  $opts  Options: allow_auto (default true), unitless (default false).
	 */
	public static function length( string $value, array $opts = array() ): ?string {
		$value = strtolower( trim( $value ) );
		if ( '' === $value || strlen( $value ) > 140 ) {
			return null;
		}
		if ( 'auto' === $value || 'none' === $value ) {
			return ( $opts['allow_auto'] ?? true ) ? $value : null;
		}
		if ( self::is_token( $value ) ) {
			return $value;
		}
		if ( preg_match( '/^-?(\d+(\.\d+)?|\.\d+)(' . self::UNITS . ')$/', $value ) ) {
			return $value;
		}
		if ( preg_match( '/^-?(\d+(\.\d+)?|\.\d+)$/', $value ) ) {
			// Unitless: only 0 is a valid length, unless unitless numbers are allowed (line-height).
			if ( ! empty( $opts['unitless'] ) ) {
				return $value;
			}
			return 0.0 === (float) $value ? '0' : $value . 'px';
		}
		if ( preg_match( self::MATH, $value ) && ! preg_match( self::MATH_BAD, $value ) && self::balanced( $value ) ) {
			return $value;
		}
		return null;
	}

	/**
	 * Color: #hex, rgb()/rgba()/hsl()/hsla()/oklch()/oklab(), transparent, currentcolor, var(--mg-*).
	 *
	 * @param string $value Value.
	 */
	public static function color( string $value ): ?string {
		$v = strtolower( trim( $value ) );
		if ( '' === $v || strlen( $v ) > 80 ) {
			return null;
		}
		if ( in_array( $v, array( 'transparent', 'currentcolor', 'inherit' ), true ) ) {
			return $v;
		}
		if ( preg_match( '/^#([0-9a-f]{3}|[0-9a-f]{4}|[0-9a-f]{6}|[0-9a-f]{8})$/', $v ) ) {
			return $v;
		}
		if ( self::is_token( $v ) ) {
			return $v;
		}
		if ( preg_match( '/^(rgb|rgba|hsl|hsla|oklch|oklab)\([0-9.%, \/+\-deg]{3,60}\)$/', $v ) ) {
			return $v;
		}
		if ( preg_match( '/^color-mix\(in (srgb|oklch|oklab), (var\(--mg-[a-z0-9-]{1,40}\)|#[0-9a-f]{3,8}|transparent)( \d{1,3}%)?, (var\(--mg-[a-z0-9-]{1,40}\)|#[0-9a-f]{3,8}|transparent)( \d{1,3}%)?\)$/', $v ) ) {
			return $v;
		}
		return null;
	}

	/**
	 * Number with optional bounds.
	 *
	 * @param mixed $value Value.
	 * @param array $opts  min/max.
	 */
	public static function number( $value, array $opts = array() ): ?float {
		if ( is_string( $value ) ) {
			$value = trim( $value );
			if ( ! preg_match( '/^-?(\d+(\.\d+)?|\.\d+)$/', $value ) ) {
				return null;
			}
		}
		if ( ! is_numeric( $value ) ) {
			return null;
		}
		$n = (float) $value;
		if ( ! is_finite( $n ) ) {
			return null;
		}
		if ( isset( $opts['min'] ) ) {
			$n = max( (float) $opts['min'], $n );
		}
		if ( isset( $opts['max'] ) ) {
			$n = min( (float) $opts['max'], $n );
		}
		return $n;
	}

	/**
	 * Aspect ratio: "16/9", "1", "auto", "4 / 3".
	 *
	 * @param string $value Value.
	 */
	public static function ratio( string $value ): ?string {
		$v = strtolower( trim( $value ) );
		if ( 'auto' === $v ) {
			return $v;
		}
		if ( preg_match( '/^(\d{1,4}(\.\d{1,3})?)\s*(\/\s*(\d{1,4}(\.\d{1,3})?))?$/', $v, $m ) ) {
			if ( 0.0 === (float) $m[1] || ( isset( $m[4] ) && 0.0 === (float) $m[4] ) ) {
				return null;
			}
			return isset( $m[4] ) ? $m[1] . '/' . $m[4] : $m[1];
		}
		return null;
	}

	/**
	 * Box shadow: token or "x y blur spread color" (single layer).
	 *
	 * @param string $value Value.
	 */
	public static function shadow( string $value ): ?string {
		$v = strtolower( trim( $value ) );
		if ( 'none' === $v || self::is_token( $v ) ) {
			return $v;
		}
		$parts = preg_split( '/\s+(?![^(]*\))/', $v );
		if ( ! $parts || count( $parts ) < 3 || count( $parts ) > 6 ) {
			return null;
		}
		$inset = false;
		if ( 'inset' === $parts[0] ) {
			$inset = true;
			array_shift( $parts );
		}
		$color = array_pop( $parts );
		if ( null === self::color( $color ) ) {
			return null;
		}
		if ( count( $parts ) < 2 || count( $parts ) > 4 ) {
			return null;
		}
		foreach ( $parts as $p ) {
			if ( ! preg_match( '/^-?(\d+(\.\d+)?|\.\d+)(px|rem|em)?$/', $p ) ) {
				return null;
			}
		}
		return ( $inset ? 'inset ' : '' ) . implode( ' ', $parts ) . ' ' . self::color( $color );
	}

	/**
	 * Font family: a Midground font token or a registered family list.
	 *
	 * @param string $value Value.
	 */
	public static function font_family( string $value ): ?string {
		$v = trim( $value );
		if ( self::is_token( strtolower( $v ) ) ) {
			return strtolower( $v );
		}
		if ( preg_match( '/^[a-zA-Z0-9 ,\-"]{1,120}$/', $v ) && substr_count( $v, '"' ) % 2 === 0 ) {
			return $v;
		}
		return null;
	}

	/**
	 * Whether parentheses are balanced.
	 *
	 * @param string $value Value.
	 */
	private static function balanced( string $value ): bool {
		$depth = 0;
		$len   = strlen( $value );
		for ( $i = 0; $i < $len; $i++ ) {
			if ( '(' === $value[ $i ] ) {
				++$depth;
			} elseif ( ')' === $value[ $i ] ) {
				--$depth;
				if ( $depth < 0 ) {
					return false;
				}
			}
		}
		return 0 === $depth;
	}

	/**
	 * Build a safe CSS url() from a URL.
	 *
	 * @param string $url URL.
	 */
	public static function url( string $url ): ?string {
		$clean = esc_url_raw( $url, array( 'http', 'https' ) );
		if ( '' === $clean ) {
			return null;
		}
		return 'url("' . str_replace( array( '"', '\\', "\n", "\r" ), '', $clean ) . '")';
	}
}
