<?php
/**
 * Compiles node styles to CSS.
 *
 * The editor runs a JavaScript twin (src/shared/style-compiler.js) for instant
 * feedback. Both read style-keys.json and are checked against the same fixtures
 * (tests/fixtures/style-compiler.json) so the published CSS matches the editor.
 *
 * @package Midground
 */

namespace Midground\Style;

use Midground\Core\Css;
use Midground\Model\Document;
use Midground\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Style compiler.
 */
final class Style_Compiler {

	public const BUCKETS = array( 'base', 'tablet', 'mobile' );

	/**
	 * Parsed style-keys.json.
	 *
	 * @var array|null
	 */
	private static ?array $spec = null;

	/**
	 * Spec (keys, groups, breakpoints).
	 */
	public static function spec(): array {
		if ( null === self::$spec ) {
			$json       = file_get_contents( MIDGROUND_DIR . 'includes/Style/style-keys.json' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			self::$spec = json_decode( (string) $json, true );
			unset( self::$spec['$comment'] );
		}
		return self::$spec;
	}

	/**
	 * Key spec lookup including element style vars.
	 *
	 * @param string     $key Key.
	 * @param array|null $def Element definition.
	 */
	public static function key_spec( string $key, ?array $def ): ?array {
		$spec = self::spec();
		if ( isset( $spec['keys'][ $key ] ) ) {
			return $spec['keys'][ $key ];
		}
		if ( $def && isset( $def['style_vars'][ $key ] ) ) {
			return $def['style_vars'][ $key ];
		}
		return null;
	}

	/**
	 * Sanitize a node style object.
	 *
	 * @param mixed      $raw Raw style.
	 * @param array|null $def Element definition (null = allow all global keys only).
	 */
	public static function sanitize_style( $raw, ?array $def ): array {
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$out = array();
		foreach ( self::BUCKETS as $bucket ) {
			if ( empty( $raw[ $bucket ] ) || ! is_array( $raw[ $bucket ] ) ) {
				continue;
			}
			$clean = array();
			foreach ( $raw[ $bucket ] as $key => $value ) {
				if ( ! is_string( $key ) ) {
					continue;
				}
				$spec = self::key_spec( $key, $def );
				if ( ! $spec ) {
					continue;
				}
				$v = self::validate( $value, $spec );
				if ( null !== $v ) {
					$clean[ $key ] = $v;
				}
			}
			if ( $clean ) {
				$out[ $bucket ] = $clean;
			}
		}
		return $out;
	}

	/**
	 * Validate one style value.
	 *
	 * @param mixed $value Value.
	 * @param array $spec  Key spec.
	 * @return mixed|null
	 */
	public static function validate( $value, array $spec ) {
		$kind = $spec['kind'];
		switch ( $kind ) {
			case 'preset':
				return ( is_string( $value ) && in_array( $value, Globals::TYPE_PRESETS, true ) ) ? $value : null;
			case 'image':
				$m = \Midground\Model\Props::media( $value );
				if ( ! $m ) {
					return null;
				}
				return array_intersect_key( $m, array_flip( array( 'id', 'url' ) ) );
			case 'gradient':
				if ( ! is_array( $value ) ) {
					return null;
				}
				$from = Css::color( (string) ( $value['from'] ?? '' ) );
				$to   = Css::color( (string) ( $value['to'] ?? '' ) );
				if ( ! $from || ! $to ) {
					return null;
				}
				return array(
					'angle' => (int) ( Css::number( $value['angle'] ?? 180, array( 'min' => 0, 'max' => 360 ) ) ?? 180 ),
					'from'  => $from,
					'to'    => $to,
				);
			case 'bool':
				return (bool) $value;
			case 'length':
				if ( ! is_scalar( $value ) || is_bool( $value ) ) {
					return null;
				}
				return Css::length(
					(string) $value,
					array(
						'allow_auto' => empty( $spec['noAuto'] ),
						'unitless'   => ! empty( $spec['unitless'] ),
					)
				);
			default:
				return Css::validate( $value, $kind, $spec );
		}
	}

	/**
	 * Format a scalar the same way the JS compiler does.
	 *
	 * @param mixed $v Value.
	 */
	public static function fmt( $v ): string {
		if ( is_float( $v ) ) {
			if ( floor( $v ) === $v && abs( $v ) < 1e15 ) {
				return (string) (int) $v;
			}
			// Truncate (not round) to 4 decimals: identical in PHP and JS for IEEE doubles.
			$t = ( (int) ( $v * 10000 ) ) / 10000;
			return rtrim( rtrim( number_format( $t, 4, '.', '' ), '0' ), '.' );
		}
		return (string) $v;
	}

	/**
	 * CSS declarations for one key/value.
	 *
	 * @param string $key   Key.
	 * @param mixed  $value Validated value.
	 * @param array  $spec  Spec.
	 * @return string[] Declarations.
	 */
	private static function declarations( string $key, $value, array $spec ): array {
		if ( 'preset' === $spec['kind'] ) {
			$p = $value;
			return array(
				'font-family:var(--mg-t-' . $p . '-family)',
				'font-size:var(--mg-t-' . $p . '-size)',
				'font-weight:var(--mg-t-' . $p . '-weight)',
				'line-height:var(--mg-t-' . $p . '-lh)',
				'letter-spacing:var(--mg-t-' . $p . '-ls)',
			);
		}
		$v = self::fmt( $value );
		if ( isset( $spec['format'] ) ) {
			$v = str_replace( '{v}', $v, $spec['format'] );
		}
		$prop = $spec['var'] ?? $spec['prop'];
		return array( $prop . ':' . $v );
	}

	/**
	 * Resolve a background image URL.
	 *
	 * @param array $media Media value.
	 */
	public static function image_url( array $media ): string {
		if ( ! empty( $media['id'] ) ) {
			$url = wp_get_attachment_image_url( (int) $media['id'], 'full' );
			if ( $url ) {
				return $url;
			}
		}
		return (string) ( $media['url'] ?? '' );
	}

	/**
	 * Compile a node's CSS (not its children).
	 *
	 * @param array      $node Node.
	 * @param array|null $def  Definition.
	 * @param string     $scope Selector scope prefix (for component instances), default none.
	 */
	public static function compile_node( array $node, ?array $def, string $scope = '' ): string {
		$spec   = self::spec();
		$style  = $node['style'] ?? array();
		$base   = $scope . '.mg-' . $node['id'];
		$css    = '';
		$merged = array();

		foreach ( self::BUCKETS as $bucket ) {
			$values        = $style[ $bucket ] ?? array();
			$merged        = array_merge( $merged, $values );
			$rules         = array();
			$bg_changed    = false;

			// Global keys in spec order, then element vars in definition order.
			$ordered = array();
			foreach ( $spec['keys'] as $key => $key_spec ) {
				if ( array_key_exists( $key, $values ) ) {
					$ordered[ $key ] = $key_spec;
				}
			}
			foreach ( (array) ( $def['style_vars'] ?? array() ) as $key => $key_spec ) {
				if ( array_key_exists( $key, $values ) ) {
					$ordered[ $key ] = $key_spec;
				}
			}

			foreach ( $ordered as $key => $key_spec ) {
				if ( in_array( $key, array( 'bgImage', 'bgGradient', 'bgOverlay', 'bgOverlayOpacity' ), true ) ) {
					$bg_changed = true;
					continue;
				}
				// "sel": a descendant selector (for example links inside the element).
				$suffix   = self::target( $key, $key_spec, $def ) . (string) ( $key_spec['sel'] ?? '' );
				$selector = $base . $suffix;
				if ( ( $key_spec['state'] ?? '' ) === 'hover' ) {
					$selector = $base . $suffix . ':hover,' . $base . $suffix . ':focus-visible';
				}
				foreach ( self::declarations( $key, $values[ $key ], $key_spec ) as $decl ) {
					$rules[ $selector ][] = $decl;
				}
			}

			if ( $bg_changed ) {
				$layers  = array();
				$overlay = null;
				if ( ! empty( $merged['bgOverlay'] ) ) {
					// Overlay opacity mixes the colour with transparency (the colour may be a design token).
					$op       = $merged['bgOverlayOpacity'] ?? null;
					$overlay  = ( null !== $op && $op < 100 ) ? 'color-mix(in srgb,' . $merged['bgOverlay'] . ' ' . self::fmt( $op ) . '%,transparent)' : $merged['bgOverlay'];
					$layers[] = 'linear-gradient(' . $overlay . ',' . $overlay . ')';
				}
				if ( ! empty( $merged['bgGradient'] ) ) {
					$g        = $merged['bgGradient'];
					$layers[] = 'linear-gradient(' . (int) $g['angle'] . 'deg,' . $g['from'] . ',' . $g['to'] . ')';
				}
				if ( ! empty( $merged['bgImage'] ) ) {
					$url = Css::url( self::image_url( $merged['bgImage'] ) );
					if ( $url ) {
						$layers[] = $url;
					}
				}
				$selector             = $base . self::target( 'bgImage', $spec['keys']['bgImage'], $def );
				$rules[ $selector ][] = 'background-image:' . ( $layers ? implode( ',', $layers ) : 'none' );
				if ( null !== $overlay ) {
					// Background videos draw the overlay on top of the video with this.
					$rules[ $selector ][] = '--mg-overlay:' . $overlay;
				}
			}

			if ( ! $rules ) {
				continue;
			}
			$block = '';
			foreach ( $rules as $selector => $decls ) {
				$block .= $selector . '{' . implode( ';', $decls ) . '}';
			}
			if ( 'base' === $bucket ) {
				$css .= $block;
			} else {
				$css .= '@media ' . $spec['breakpoints'][ $bucket ] . '{' . $block . '}';
			}
		}

		if ( ! empty( $node['hideOn'] ) ) {
			foreach ( $node['hideOn'] as $device ) {
				if ( isset( $spec['visibility'][ $device ] ) ) {
					$css .= '@media ' . $spec['visibility'][ $device ] . '{' . $base . '{display:none!important}}';
				}
			}
		}
		return $css;
	}

	/**
	 * Selector suffix for a key.
	 *
	 * @param string     $key      Key.
	 * @param array      $key_spec Spec.
	 * @param array|null $def      Definition.
	 */
	private static function target( string $key, array $key_spec, ?array $def ): string {
		$targets = (array) ( $def['style_targets'] ?? array() );
		if ( isset( $targets[ $key ] ) ) {
			return (string) $targets[ $key ];
		}
		$group = $key_spec['group'] ?? '';
		if ( isset( $targets[ '@' . $group ] ) ) {
			return (string) $targets[ '@' . $group ];
		}
		return '';
	}

	/**
	 * Compile CSS for a whole list of nodes.
	 *
	 * @param array  $nodes Nodes.
	 * @param string $scope Selector scope.
	 */
	public static function compile_nodes( array $nodes, string $scope = '' ): string {
		$css      = '';
		$registry = Plugin::elements();
		foreach ( $nodes as $node ) {
			if ( ! is_array( $node ) || ! empty( $node['hidden'] ) ) {
				continue;
			}
			$css .= self::compile_node( $node, $registry->get( $node['type'] ), $scope );
			// Overrides for another document's inner nodes, scoped to the element showing it.
			if ( ! empty( $node['overrides'] ) && is_array( $node['overrides'] ) ) {
				foreach ( $node['overrides'] as $inner_id => $ov ) {
					if ( ! empty( $ov['style'] ) ) {
						$css .= self::compile_node(
							array(
								'id'    => $inner_id,
								'style' => $ov['style'],
							),
							null,
							'.mg-' . $node['id'] . ' '
						);
					}
				}
			}
			if ( ! empty( $node['children'] ) ) {
				$css .= self::compile_nodes( $node['children'], $scope );
			}
		}
		return $css;
	}
}
