<?php
/**
 * Global design values (colors, fonts, type scale, spacing, radius, shadows,
 * layout and motion defaults). Output as CSS custom properties that both the
 * builder output and the Midground theme consume.
 *
 * @package Midground
 */

namespace Midground\Style;

use Midground\Core\Css;

defined( 'ABSPATH' ) || exit;

/**
 * Global design tokens.
 */
final class Globals {

	public const OPTION = 'midground_globals';

	public const TYPE_PRESETS = array( 'display', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'lead', 'body', 'small', 'eyebrow' );

	/**
	 * Cached value.
	 *
	 * @var array|null
	 */
	private ?array $cache = null;

	/**
	 * Hooks.
	 */
	public function hooks(): void {
		add_action( 'update_option_' . self::OPTION, array( $this, 'flush' ) );
	}

	/**
	 * Clear cache and bump generation so post CSS is rebuilt when needed.
	 */
	public function flush(): void {
		$this->cache = null;
	}

	/**
	 * Default design values. Mobile-first fluid type (min at 360px, max at 1280px).
	 */
	public static function defaults(): array {
		return array(
			'colors'  => array(
				array( 'slug' => 'ink', 'name' => __( 'Ink', 'midground-builder' ), 'value' => '#17171a' ),
				array( 'slug' => 'paper', 'name' => __( 'Paper', 'midground-builder' ), 'value' => '#f5f2ec' ),
				array( 'slug' => 'white', 'name' => __( 'White', 'midground-builder' ), 'value' => '#ffffff' ),
				array( 'slug' => 'stone', 'name' => __( 'Stone', 'midground-builder' ), 'value' => '#5e5b55' ),
				array( 'slug' => 'line', 'name' => __( 'Line', 'midground-builder' ), 'value' => '#d9d4ca' ),
				array( 'slug' => 'accent', 'name' => __( 'Vermilion', 'midground-builder' ), 'value' => '#c2401f' ),
				array( 'slug' => 'depth', 'name' => __( 'Fjord', 'midground-builder' ), 'value' => '#1f6f66' ),
				array( 'slug' => 'night', 'name' => __( 'Night', 'midground-builder' ), 'value' => '#0e1413' ),
			),
			'fonts'   => array(
				'heading' => '"Schibsted Grotesk", "Helvetica Neue", Arial, sans-serif',
				'body'    => '"Newsreader", Georgia, "Times New Roman", serif',
				'ui'      => '"Schibsted Grotesk", "Helvetica Neue", Arial, sans-serif',
				'mono'    => 'ui-monospace, "SFMono-Regular", Menlo, Consolas, monospace',
			),
			'type'    => array(
				'display' => array( 'family' => 'heading', 'min' => 2.75, 'max' => 6.5, 'weight' => '700', 'lh' => '0.95', 'ls' => '-0.035em' ),
				'h1'      => array( 'family' => 'heading', 'min' => 2.25, 'max' => 4.25, 'weight' => '700', 'lh' => '1.02', 'ls' => '-0.025em' ),
				'h2'      => array( 'family' => 'heading', 'min' => 1.75, 'max' => 3, 'weight' => '700', 'lh' => '1.08', 'ls' => '-0.02em' ),
				'h3'      => array( 'family' => 'heading', 'min' => 1.375, 'max' => 2, 'weight' => '650', 'lh' => '1.15', 'ls' => '-0.012em' ),
				'h4'      => array( 'family' => 'heading', 'min' => 1.2, 'max' => 1.5, 'weight' => '650', 'lh' => '1.2', 'ls' => '-0.005em' ),
				'h5'      => array( 'family' => 'heading', 'min' => 1.05, 'max' => 1.2, 'weight' => '650', 'lh' => '1.3', 'ls' => '0em' ),
				'h6'      => array( 'family' => 'heading', 'min' => 0.95, 'max' => 1, 'weight' => '700', 'lh' => '1.35', 'ls' => '0.01em' ),
				'lead'    => array( 'family' => 'body', 'min' => 1.2, 'max' => 1.5, 'weight' => '400', 'lh' => '1.45', 'ls' => '0em' ),
				'body'    => array( 'family' => 'body', 'min' => 1.0625, 'max' => 1.1875, 'weight' => '400', 'lh' => '1.6', 'ls' => '0em' ),
				'small'   => array( 'family' => 'ui', 'min' => 0.875, 'max' => 0.9375, 'weight' => '400', 'lh' => '1.5', 'ls' => '0.005em' ),
				'eyebrow' => array( 'family' => 'ui', 'min' => 0.75, 'max' => 0.8125, 'weight' => '700', 'lh' => '1.3', 'ls' => '0.14em' ),
			),
			'space'   => array(
				'1' => '0.25rem',
				'2' => '0.5rem',
				'3' => '0.75rem',
				'4' => '1rem',
				'5' => '1.5rem',
				'6' => 'clamp(1.5rem, 1.1rem + 1.8vw, 2.5rem)',
				'7' => 'clamp(2rem, 1.2rem + 3.5vw, 4rem)',
				'8' => 'clamp(3rem, 1.6rem + 6vw, 6.5rem)',
				'9' => 'clamp(4rem, 2rem + 9vw, 10rem)',
			),
			'radius'  => array(
				's'    => '3px',
				'm'    => '8px',
				'l'    => '18px',
				'pill' => '999px',
			),
			'shadows' => array(
				's' => '0 1px 2px rgb(23 23 26 / 0.08)',
				'm' => '0 6px 18px -6px rgb(23 23 26 / 0.18)',
				'l' => '0 24px 48px -16px rgb(23 23 26 / 0.28)',
			),
			'layout'  => array(
				'container' => '1240px',
				'narrow'    => '760px',
				'gutter'    => 'clamp(16px, 4vw, 48px)',
			),
			'motion'  => array(
				'mode'        => 'full',
				'mobileScale' => 60,
				'tabletScale' => 85,
				'pages'       => 'none',
			),
		);
	}

	/**
	 * Current values merged over defaults.
	 */
	public function get(): array {
		if ( null !== $this->cache ) {
			return $this->cache;
		}
		$stored      = get_option( self::OPTION, array() );
		$this->cache = self::sanitize( is_array( $stored ) ? $stored : array() );
		return $this->cache;
	}

	/**
	 * Save values (capability checked by caller).
	 *
	 * @param array $values Raw values.
	 */
	public function save( array $values ): array {
		$clean = self::sanitize( $values );
		update_option( self::OPTION, $clean, true );
		update_option( 'midground_css_generation', (int) get_option( 'midground_css_generation', 0 ) + 1, true );
		$this->cache = $clean;
		return $clean;
	}

	/**
	 * Sanitize a globals array. Unknown keys are dropped, invalid values fall back to defaults.
	 *
	 * @param array $in Raw.
	 */
	public static function sanitize( array $in ): array {
		$d   = self::defaults();
		$out = $d;

		if ( isset( $in['colors'] ) && is_array( $in['colors'] ) ) {
			$colors = array();
			$seen   = array();
			foreach ( $in['colors'] as $c ) {
				if ( ! is_array( $c ) ) {
					continue;
				}
				$slug  = sanitize_key( (string) ( $c['slug'] ?? '' ) );
				$value = Css::color( (string) ( $c['value'] ?? '' ) );
				if ( '' === $slug || null === $value || isset( $seen[ $slug ] ) || str_starts_with( $value, 'var(' ) ) {
					continue;
				}
				$seen[ $slug ] = true;
				$colors[]      = array(
					'slug'  => substr( $slug, 0, 32 ),
					'name'  => sanitize_text_field( (string) ( $c['name'] ?? $slug ) ),
					'value' => $value,
				);
				if ( count( $colors ) >= 40 ) {
					break;
				}
			}
			$out['colors'] = $colors;
		}

		if ( isset( $in['fonts'] ) && is_array( $in['fonts'] ) ) {
			foreach ( $d['fonts'] as $k => $default ) {
				if ( isset( $in['fonts'][ $k ] ) ) {
					$v                   = Css::font_family( (string) $in['fonts'][ $k ] );
					$out['fonts'][ $k ] = ( null === $v || str_starts_with( $v, 'var(' ) ) ? $default : $v;
				}
			}
		}

		if ( isset( $in['type'] ) && is_array( $in['type'] ) ) {
			foreach ( self::TYPE_PRESETS as $preset ) {
				$src = $in['type'][ $preset ] ?? null;
				if ( ! is_array( $src ) ) {
					continue;
				}
				$def                     = $d['type'][ $preset ];
				$family                  = (string) ( $src['family'] ?? $def['family'] );
				$out['type'][ $preset ] = array(
					'family' => array_key_exists( $family, $d['fonts'] ) ? $family : $def['family'],
					'min'    => Css::number( $src['min'] ?? $def['min'], array( 'min' => 0.5, 'max' => 12 ) ) ?? $def['min'],
					'max'    => Css::number( $src['max'] ?? $def['max'], array( 'min' => 0.5, 'max' => 14 ) ) ?? $def['max'],
					'weight' => in_array( (string) ( $src['weight'] ?? '' ), array( '300', '400', '500', '600', '650', '700', '800', '900' ), true ) ? (string) $src['weight'] : $def['weight'],
					'lh'     => Css::length( (string) ( $src['lh'] ?? $def['lh'] ), array( 'unitless' => true ) ) ?? $def['lh'],
					'ls'     => Css::length( (string) ( $src['ls'] ?? $def['ls'] ) ) ?? $def['ls'],
				);
			}
		}

		foreach ( array( 'space', 'radius', 'layout' ) as $group ) {
			if ( isset( $in[ $group ] ) && is_array( $in[ $group ] ) ) {
				foreach ( $d[ $group ] as $k => $default ) {
					if ( isset( $in[ $group ][ $k ] ) ) {
						$v                     = Css::length( (string) $in[ $group ][ $k ], array( 'allow_auto' => false ) );
						$out[ $group ][ $k ] = ( null === $v || str_starts_with( $v, 'var(' ) ) ? $default : $v;
					}
				}
			}
		}

		if ( isset( $in['shadows'] ) && is_array( $in['shadows'] ) ) {
			foreach ( $d['shadows'] as $k => $default ) {
				if ( isset( $in['shadows'][ $k ] ) ) {
					$v                    = Css::shadow( (string) $in['shadows'][ $k ] );
					$out['shadows'][ $k ] = null === $v ? $default : $v;
				}
			}
		}

		if ( isset( $in['motion'] ) && is_array( $in['motion'] ) ) {
			$mode                          = (string) ( $in['motion']['mode'] ?? 'full' );
			$out['motion']['mode']        = in_array( $mode, array( 'full', 'reduced', 'off' ), true ) ? $mode : 'full';
			$out['motion']['mobileScale'] = (int) ( Css::number( $in['motion']['mobileScale'] ?? 60, array( 'min' => 0, 'max' => 100 ) ) ?? 60 );
			$out['motion']['tabletScale'] = (int) ( Css::number( $in['motion']['tabletScale'] ?? 85, array( 'min' => 0, 'max' => 100 ) ) ?? 85 );
			$pages                         = (string) ( $in['motion']['pages'] ?? 'none' );
			$out['motion']['pages']       = in_array( $pages, array( 'none', 'fade', 'slide' ), true ) ? $pages : 'none';
		}

		return $out;
	}

	/**
	 * Page transitions between pages of the site (View Transitions; browsers
	 * without support just change page). Never with reduced motion.
	 */
	public function transition_css(): string {
		$g     = $this->get();
		$pages = $g['motion']['pages'] ?? 'none';
		if ( 'none' === $pages || 'off' === ( $g['motion']['mode'] ?? 'full' ) ) {
			return '';
		}
		$out = 'fade' === $pages ? 'to{opacity:0}' : 'to{opacity:0;transform:translateY(-12px)}';
		$in  = 'fade' === $pages ? 'from{opacity:0}' : 'from{opacity:0;transform:translateY(18px)}';
		return '@media (prefers-reduced-motion:no-preference){@view-transition{navigation:auto}'
			. '::view-transition-old(root){animation:.22s cubic-bezier(.4,0,1,1) both mg-page-out}'
			. '::view-transition-new(root){animation:.38s cubic-bezier(0,0,.2,1) both mg-page-in}'
			. '@keyframes mg-page-out{' . $out . '}@keyframes mg-page-in{' . $in . '}}';
	}

	/**
	 * Fluid clamp() for a rem range between 360px and 1280px viewports.
	 *
	 * @param float $min Min rem.
	 * @param float $max Max rem.
	 */
	public static function fluid( float $min, float $max ): string {
		if ( abs( $max - $min ) < 0.001 ) {
			return self::num( $min ) . 'rem';
		}
		$lo = min( $min, $max );
		$hi = max( $min, $max );
		return sprintf(
			'clamp(%1$srem, calc(%2$srem + %3$s * ((100vw - 22.5rem) / 57.5)), %4$srem)',
			self::num( $lo ),
			self::num( $min ),
			self::num( $max - $min ),
			self::num( $hi )
		);
	}

	/**
	 * Format a float compactly.
	 *
	 * @param float $n Number.
	 */
	private static function num( float $n ): string {
		return rtrim( rtrim( number_format( $n, 4, '.', '' ), '0' ), '.' );
	}

	/**
	 * CSS custom properties for :root.
	 */
	public function css(): string {
		$g     = $this->get();
		$lines = array();
		foreach ( $g['colors'] as $c ) {
			$lines[] = '--mg-c-' . $c['slug'] . ':' . $c['value'];
		}
		foreach ( $g['fonts'] as $k => $v ) {
			$lines[] = '--mg-font-' . $k . ':' . $v;
		}
		foreach ( $g['type'] as $k => $t ) {
			$lines[] = '--mg-t-' . $k . '-family:var(--mg-font-' . $t['family'] . ')';
			$lines[] = '--mg-t-' . $k . '-size:' . self::fluid( (float) $t['min'], (float) $t['max'] );
			$lines[] = '--mg-t-' . $k . '-weight:' . $t['weight'];
			$lines[] = '--mg-t-' . $k . '-lh:' . $t['lh'];
			$lines[] = '--mg-t-' . $k . '-ls:' . $t['ls'];
		}
		foreach ( $g['space'] as $k => $v ) {
			$lines[] = '--mg-s-' . $k . ':' . $v;
		}
		foreach ( $g['radius'] as $k => $v ) {
			$lines[] = '--mg-r-' . $k . ':' . $v;
		}
		foreach ( $g['shadows'] as $k => $v ) {
			$lines[] = '--mg-shadow-' . $k . ':' . $v;
		}
		foreach ( $g['layout'] as $k => $v ) {
			$lines[] = '--mg-' . $k . ':' . $v;
		}
		return ':root{' . implode( ';', $lines ) . '}';
	}
}
