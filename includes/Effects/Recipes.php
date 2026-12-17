<?php
/**
 * Motion recipes and effect resolution.
 *
 * An effect stored on a node references a recipe and a few user settings
 * (intensity, trigger, range, easing, per-device strength). At render time the
 * server resolves it into explicit keyframes that the small client runtime
 * interprets. Recipes are plain data, so extensions can add their own with
 * midground_register_recipe() and no JavaScript.
 *
 * Channels and how several effects on one element combine:
 *   tx, ty, tz  translate in px            additive
 *   px, py      translate in "travel"      additive (fraction of viewport + element size)
 *   rx, ry, rz  rotate in deg              additive
 *   s           uniform scale              multiplicative
 *   o           opacity 0..1               multiplicative
 *   cx, cy      clip inset right/bottom %  max
 * The runtime composes: translate3d → rotateX → rotateY → rotateZ → scale.
 *
 * @package Midground
 */

namespace Midground\Effects;

use Midground\Core\Css;
use Midground\Core\Ids;

defined( 'ABSPATH' ) || exit;

/**
 * Recipe registry.
 */
final class Recipes {

	public const TRIGGERS = array( 'view', 'page', 'pin', 'pointer', 'appear', 'hover', 'reveal' );
	public const REVEALS  = array( 'rise', 'fade', 'blur' );
	public const EASES    = array( 'linear', 'in', 'out', 'in-out', 'smooth', 'back' );
	public const ORIGINS  = array( 'center', 'top', 'bottom', 'left', 'right' );

	/**
	 * Channel limits and rest values.
	 */
	public const CHANNELS = array(
		'tx' => array( -3000, 3000, 0 ),
		'ty' => array( -3000, 3000, 0 ),
		'tz' => array( -3000, 3000, 0 ),
		'px' => array( -2, 2, 0 ),
		'py' => array( -2, 2, 0 ),
		'rx' => array( -1080, 1080, 0 ),
		'ry' => array( -1080, 1080, 0 ),
		'rz' => array( -1080, 1080, 0 ),
		's'  => array( 0, 6, 1 ),
		'o'  => array( 0, 1, 1 ),
		'cx' => array( 0, 100, 0 ),
		'cy' => array( 0, 100, 0 ),
	);

	/**
	 * Registered recipes.
	 *
	 * @var array<string, array>
	 */
	private array $recipes = array();

	/**
	 * Whether loaded.
	 *
	 * @var bool
	 */
	private bool $loaded = false;

	/**
	 * Recipe groups for the picker.
	 */
	public static function groups(): array {
		return array(
			'enter'    => __( 'Enter', 'midground-builder' ),
			'through'  => __( 'While scrolling', 'midground-builder' ),
			'exit'     => __( 'Exit', 'midground-builder' ),
			'appear'   => __( 'Appear once', 'midground-builder' ),
			'pointer'  => __( 'Follow pointer', 'midground-builder' ),
			'hover'    => __( 'On hover', 'midground-builder' ),
			'text'     => __( 'Text reveal', 'midground-builder' ),
		);
	}

	/**
	 * Load built-in recipes.
	 */
	private function ensure_loaded(): void {
		if ( $this->loaded ) {
			return;
		}
		$this->loaded = true;
		foreach ( self::builtin() as $name => $def ) {
			$this->register( $name, $def );
		}
		/**
		 * Register additional recipes with midground_register_recipe().
		 *
		 * @param Recipes $recipes Registry.
		 */
		do_action( 'midground/register_recipes', $this );
	}

	/**
	 * Built-in recipes. Keyframe values are at 100 % intensity.
	 */
	private static function builtin(): array {
		return array(
			// Enter: scrubbed while the element scrolls into view.
			'rise'         => array(
				'label' => __( 'Rise in', 'midground-builder' ),
				'group' => 'enter',
				'end'   => 45,
				'ease'  => 'out',
				'keys'  => array( array( 0, array( 'ty' => 90, 'o' => 0 ) ), array( 1, array( 'ty' => 0, 'o' => 1 ) ) ),
			),
			'fade'         => array(
				'label' => __( 'Fade in', 'midground-builder' ),
				'group' => 'enter',
				'end'   => 40,
				'ease'  => 'linear',
				'keys'  => array( array( 0, array( 'o' => 0 ) ), array( 1, array( 'o' => 1 ) ) ),
			),
			'slide-left'   => array(
				'label' => __( 'Slide from left', 'midground-builder' ),
				'group' => 'enter',
				'end'   => 45,
				'ease'  => 'out',
				'keys'  => array( array( 0, array( 'tx' => -140, 'o' => 0 ) ), array( 1, array( 'tx' => 0, 'o' => 1 ) ) ),
			),
			'slide-right'  => array(
				'label' => __( 'Slide from right', 'midground-builder' ),
				'group' => 'enter',
				'end'   => 45,
				'ease'  => 'out',
				'keys'  => array( array( 0, array( 'tx' => 140, 'o' => 0 ) ), array( 1, array( 'tx' => 0, 'o' => 1 ) ) ),
			),
			'zoom-in'      => array(
				'label' => __( 'Zoom in', 'midground-builder' ),
				'group' => 'enter',
				'end'   => 50,
				'ease'  => 'out',
				'keys'  => array( array( 0, array( 's' => 0.78, 'o' => 0 ) ), array( 1, array( 's' => 1, 'o' => 1 ) ) ),
			),
			// Through: continuous while the element crosses the viewport.
			'parallax'     => array(
				'label' => __( 'Parallax drift', 'midground-builder' ),
				'group' => 'through',
				'ease'  => 'linear',
				'keys'  => array( array( 0, array( 'py' => -0.18 ) ), array( 1, array( 'py' => 0.18 ) ) ),
			),
			// Exit.
			// Appear: time-based, plays once when the element enters.
			'appear-rise'  => array(
				'label'    => __( 'Appear: rise', 'midground-builder' ),
				'group'    => 'appear',
				'trigger'  => 'appear',
				'duration' => 700,
				'ease'     => 'out',
				'keys'     => array( array( 0, array( 'ty' => 36, 'o' => 0 ) ), array( 1, array( 'ty' => 0, 'o' => 1 ) ) ),
			),
			'appear-fade'  => array(
				'label'    => __( 'Appear: fade', 'midground-builder' ),
				'group'    => 'appear',
				'trigger'  => 'appear',
				'duration' => 600,
				'ease'     => 'out',
				'keys'     => array( array( 0, array( 'o' => 0 ) ), array( 1, array( 'o' => 1 ) ) ),
			),
			'appear-zoom'  => array(
				'label'    => __( 'Appear: zoom', 'midground-builder' ),
				'group'    => 'appear',
				'trigger'  => 'appear',
				'duration' => 650,
				'ease'     => 'back',
				'keys'     => array( array( 0, array( 's' => 0.86, 'o' => 0 ) ), array( 1, array( 's' => 1, 'o' => 1 ) ) ),
			),

			// Text reveal: words or letters appear one after another when the text comes into view.
			'reveal-fade'    => array(
				'label'    => __( 'Text: words fade in', 'midground-builder' ),
				'group'    => 'text',
				'trigger'  => 'reveal',
				'reveal'   => 'fade',
				'split'    => 'words',
				'stagger'  => 70,
				'duration' => 700,
			),
			// Hover: only while the pointer is over the element, easing back when it leaves.
			'hover-lift'     => array(
				'label'   => __( 'Hover: lift', 'midground-builder' ),
				'group'   => 'hover',
				'trigger' => 'hover',
				'ease'    => 'out',
				'keys'    => array( array( 0, array( 'ty' => 0 ) ), array( 1, array( 'ty' => -8 ) ) ),
			),
			'hover-zoom'     => array(
				'label'   => __( 'Hover: zoom', 'midground-builder' ),
				'group'   => 'hover',
				'trigger' => 'hover',
				'ease'    => 'out',
				'keys'    => array( array( 0, array( 's' => 1 ) ), array( 1, array( 's' => 1.05 ) ) ),
			),
			// Pointer.
		);
	}

	/**
	 * Register a recipe.
	 *
	 * @param string $name Slug.
	 * @param array  $def  label, group, keys|axes, trigger, start, end, ease, origin, perspective, duration, touch.
	 */
	public function register( string $name, array $def ): bool {
		if ( ! preg_match( '/^[a-z][a-z0-9-]{1,40}$/', $name ) || empty( $def['label'] ) ) {
			return false;
		}
		$trigger = $def['trigger'] ?? 'view';
		if ( ! in_array( $trigger, self::TRIGGERS, true ) ) {
			return false;
		}
		if ( 'pointer' === $trigger ) {
			if ( empty( $def['axes'] ) || ! is_array( $def['axes'] ) ) {
				return false;
			}
		} elseif ( 'reveal' === $trigger ) {
			if ( ! in_array( $def['reveal'] ?? '', self::REVEALS, true ) ) {
				return false;
			}
			$def['split'] = 'letters' === ( $def['split'] ?? '' ) ? 'letters' : 'words';
		} else {
			$keys = self::sanitize_keys( $def['keys'] ?? array() );
			if ( count( $keys ) < 2 ) {
				return false;
			}
			$def['keys'] = $keys;
		}
		$def['trigger']         = $trigger;
		$def['group']           = $def['group'] ?? 'through';
		$this->recipes[ $name ] = $def;
		return true;
	}

	/**
	 * All recipes.
	 */
	public function all(): array {
		$this->ensure_loaded();
		return $this->recipes;
	}

	/**
	 * One recipe.
	 *
	 * @param string $name Name.
	 */
	public function get( string $name ): ?array {
		$this->ensure_loaded();
		return $this->recipes[ $name ] ?? null;
	}

	/**
	 * Recipes for the editor.
	 */
	public function export_for_editor(): array {
		$out = array();
		foreach ( $this->all() as $name => $def ) {
			$out[ $name ] = array(
				'name'        => $name,
				'label'       => $def['label'],
				'group'       => $def['group'],
				'trigger'     => $def['trigger'],
				'start'       => (int) ( $def['start'] ?? 0 ),
				'end'         => (int) ( $def['end'] ?? 100 ),
				'ease'        => $def['ease'] ?? 'linear',
				'origin'      => $def['origin'] ?? 'center',
				'perspective' => (int) ( $def['perspective'] ?? 0 ),
				'duration'    => (int) ( $def['duration'] ?? 0 ),
				'keys'        => $def['keys'] ?? null,
				'axes'        => $def['axes'] ?? null,
				'touch'       => $def['touch'] ?? null,
				'reveal'      => $def['reveal'] ?? null,
				'split'       => $def['split'] ?? null,
				'stagger'     => (int) ( $def['stagger'] ?? 0 ),
			);
		}
		return $out;
	}

	/**
	 * Sanitize keyframes: [[at, {channel: value}], ...] sorted by `at`.
	 *
	 * @param mixed $keys Raw keys.
	 */
	public static function sanitize_keys( $keys ): array {
		if ( ! is_array( $keys ) ) {
			return array();
		}
		$out = array();
		foreach ( array_slice( $keys, 0, 16 ) as $key ) {
			if ( ! is_array( $key ) || ! isset( $key[0], $key[1] ) || ! is_array( $key[1] ) ) {
				continue;
			}
			$at = Css::number( $key[0], array( 'min' => 0, 'max' => 1 ) );
			if ( null === $at ) {
				continue;
			}
			$channels = self::sanitize_channels( $key[1] );
			if ( $channels ) {
				$out[] = array( round( $at, 4 ), $channels );
			}
		}
		usort(
			$out,
			static function ( $a, $b ) {
				return $a[0] <=> $b[0];
			}
		);
		return $out;
	}

	/**
	 * Channel map with clamped values.
	 *
	 * @param array $raw Channels.
	 */
	public static function sanitize_channels( array $raw ): array {
		$out = array();
		foreach ( self::CHANNELS as $ch => $limits ) {
			if ( isset( $raw[ $ch ] ) ) {
				$n = Css::number( $raw[ $ch ], array( 'min' => $limits[0], 'max' => $limits[1] ) );
				if ( null !== $n ) {
					$out[ $ch ] = round( $n, 4 );
				}
			}
		}
		return $out;
	}

	/**
	 * Sanitize the fx list stored on a node.
	 *
	 * @param array $list Raw effects.
	 */
	public function sanitize_effects( array $list ): array {
		$out  = array();
		$seen = array();
		foreach ( array_slice( $list, 0, 8 ) as $fx ) {
			if ( ! is_array( $fx ) ) {
				continue;
			}
			$recipe_name = is_string( $fx['recipe'] ?? null ) ? $fx['recipe'] : 'custom';
			$recipe      = 'custom' === $recipe_name ? null : $this->get( $recipe_name );
			$clean       = array(
				'id'     => ( isset( $fx['id'] ) && Ids::is_valid( $fx['id'] ) && ! isset( $seen[ $fx['id'] ] ) ) ? $fx['id'] : Ids::generate(),
				'recipe' => $recipe || 'custom' === $recipe_name ? $recipe_name : ( preg_match( '/^[a-z][a-z0-9-]{1,40}$/', $recipe_name ) ? $recipe_name : 'custom' ),
			);
			$seen[ $clean['id'] ] = true;

			$clean['intensity'] = (int) ( Css::number( $fx['intensity'] ?? 100, array( 'min' => 0, 'max' => 200 ) ) ?? 100 );
			$trigger            = $fx['trigger'] ?? ( $recipe['trigger'] ?? 'view' );
			$clean['trigger']   = in_array( $trigger, self::TRIGGERS, true ) ? $trigger : 'view';
			if ( isset( $fx['start'] ) ) {
				$clean['start'] = (int) ( Css::number( $fx['start'], array( 'min' => 0, 'max' => 100 ) ) ?? 0 );
			}
			if ( isset( $fx['end'] ) ) {
				$clean['end'] = (int) ( Css::number( $fx['end'], array( 'min' => 0, 'max' => 100 ) ) ?? 100 );
			}
			if ( isset( $clean['start'], $clean['end'] ) && $clean['end'] <= $clean['start'] ) {
				$clean['end'] = min( 100, $clean['start'] + 1 );
			}
			if ( isset( $fx['ease'] ) && in_array( $fx['ease'], self::EASES, true ) ) {
				$clean['ease'] = $fx['ease'];
			}
			if ( isset( $fx['origin'] ) && in_array( $fx['origin'], self::ORIGINS, true ) ) {
				$clean['origin'] = $fx['origin'];
			}
			if ( isset( $fx['split'] ) && in_array( $fx['split'], array( 'words', 'letters' ), true ) ) {
				$clean['split'] = $fx['split'];
			}
			foreach ( array( 'duration' => array( 100, 5000 ), 'delay' => array( 0, 3000 ), 'stagger' => array( 0, 400 ) ) as $k => $lim ) {
				if ( isset( $fx[ $k ] ) ) {
					$clean[ $k ] = (int) ( Css::number( $fx[ $k ], array( 'min' => $lim[0], 'max' => $lim[1] ) ) ?? $lim[0] );
				}
			}
			if ( isset( $fx['devices'] ) && is_array( $fx['devices'] ) ) {
				$devices = array();
				foreach ( array( 'desktop', 'tablet', 'mobile' ) as $d ) {
					if ( isset( $fx['devices'][ $d ] ) ) {
						$devices[ $d ] = (int) ( Css::number( $fx['devices'][ $d ], array( 'min' => 0, 'max' => 150 ) ) ?? 100 );
					}
				}
				if ( $devices ) {
					$clean['devices'] = $devices;
				}
			}
			if ( isset( $fx['keys'] ) ) {
				$keys = self::sanitize_keys( $fx['keys'] );
				if ( count( $keys ) >= 2 ) {
					$clean['keys'] = $keys;
				}
			}
			if ( 'custom' === $clean['recipe'] && empty( $clean['keys'] ) ) {
				continue;
			}
			if ( isset( $fx['enabled'] ) && ! $fx['enabled'] ) {
				$clean['enabled'] = false;
			}
			$out[] = $clean;
		}
		return $out;
	}

	/**
	 * Scale a channel map by intensity relative to the channel rest value.
	 *
	 * @param array $channels Channels.
	 * @param float $factor   0..2.
	 */
	public static function scale( array $channels, float $factor ): array {
		$out = array();
		foreach ( $channels as $ch => $v ) {
			$rest       = self::CHANNELS[ $ch ][2] ?? 0;
			$out[ $ch ] = round( $rest + ( $v - $rest ) * $factor, 4 );
			if ( 'o' === $ch ) {
				$out[ $ch ] = max( 0, min( 1, $out[ $ch ] ) );
			}
			if ( 's' === $ch ) {
				$out[ $ch ] = max( 0, $out[ $ch ] );
			}
		}
		return $out;
	}

	/**
	 * Resolve one stored effect into runtime data.
	 *
	 * @param array $fx     Stored effect.
	 * @param array $motion Global motion settings (mobileScale, tabletScale).
	 */
	public function resolve( array $fx, array $motion ): ?array {
		if ( isset( $fx['enabled'] ) && ! $fx['enabled'] ) {
			return null;
		}
		$recipe = 'custom' === ( $fx['recipe'] ?? '' ) ? null : $this->get( (string) ( $fx['recipe'] ?? '' ) );
		if ( ! $recipe && empty( $fx['keys'] ) ) {
			return null;
		}
		$factor  = ( $fx['intensity'] ?? 100 ) / 100;
		$trigger = $fx['trigger'] ?? ( $recipe['trigger'] ?? 'view' );
		$devices = $fx['devices'] ?? array();
		$out     = array(
			't'  => $trigger,
			'm'  => array(
				round( ( $devices['desktop'] ?? 100 ) / 100, 3 ),
				round( ( $devices['tablet'] ?? ( $motion['tabletScale'] ?? 85 ) ) / 100, 3 ),
				round( ( $devices['mobile'] ?? ( $motion['mobileScale'] ?? 60 ) ) / 100, 3 ),
			),
			'ea' => $fx['ease'] ?? ( $recipe['ease'] ?? 'linear' ),
		);
		$origin = $fx['origin'] ?? ( $recipe['origin'] ?? 'center' );
		if ( 'center' !== $origin ) {
			$out['og'] = $origin;
		}
		if ( ! empty( $recipe['perspective'] ) ) {
			$out['p'] = (int) $recipe['perspective'];
		}

		if ( 'pointer' === $trigger && $recipe && ! empty( $recipe['axes'] ) ) {
			$out['ax'] = self::scale( self::sanitize_channels( (array) ( $recipe['axes']['x'] ?? array() ) ), $factor );
			$out['ay'] = self::scale( self::sanitize_channels( (array) ( $recipe['axes']['y'] ?? array() ) ), $factor );
			if ( ! empty( $recipe['touch'] ) ) {
				$touch = $this->get( (string) $recipe['touch'] );
				if ( $touch && ! empty( $touch['keys'] ) ) {
					$out['fb'] = array(
						't'  => 'view',
						's'  => ( $touch['start'] ?? 0 ) / 100,
						'e'  => ( $touch['end'] ?? 100 ) / 100,
						'ea' => $touch['ease'] ?? 'linear',
						'k'  => $this->scaled_keys( $touch['keys'], $factor * 0.6 ),
					);
				}
			}
			return $out;
		}

		if ( 'reveal' === $trigger ) {
			$out['v']  = in_array( $recipe['reveal'] ?? '', self::REVEALS, true ) ? $recipe['reveal'] : 'rise';
			$out['sp'] = $fx['split'] ?? ( $recipe['split'] ?? 'words' );
			$out['st'] = (int) ( $fx['stagger'] ?? ( $recipe['stagger'] ?? 60 ) );
			$out['d']  = (int) ( $fx['duration'] ?? ( $recipe['duration'] ?? 650 ) );
			$out['dl'] = (int) ( $fx['delay'] ?? 0 );
			return $out;
		}
		if ( 'hover' === $trigger ) {
			$keys     = ! empty( $fx['keys'] ) ? $fx['keys'] : ( $recipe['keys'] ?? array() );
			$out['k'] = $this->scaled_keys( $keys, $factor );
			if ( $recipe && ! empty( $recipe['axes'] ) ) {
				$out['ax'] = self::scale( self::sanitize_channels( (array) ( $recipe['axes']['x'] ?? array() ) ), $factor );
				$out['ay'] = self::scale( self::sanitize_channels( (array) ( $recipe['axes']['y'] ?? array() ) ), $factor );
			}
			return $out;
		}

		$keys     = ! empty( $fx['keys'] ) ? $fx['keys'] : ( $recipe['keys'] ?? array() );
		$out['s'] = ( $fx['start'] ?? ( $recipe['start'] ?? 0 ) ) / 100;
		$out['e'] = ( $fx['end'] ?? ( $recipe['end'] ?? 100 ) ) / 100;
		$out['k'] = $this->scaled_keys( $keys, $factor );
		if ( 'appear' === $trigger ) {
			$out['d']  = (int) ( $fx['duration'] ?? ( $recipe['duration'] ?? 700 ) );
			$out['dl'] = (int) ( $fx['delay'] ?? 0 );
		}
		return $out;
	}

	/**
	 * Scale keyframes.
	 *
	 * @param array $keys   Keyframes.
	 * @param float $factor Factor.
	 */
	private function scaled_keys( array $keys, float $factor ): array {
		$out = array();
		foreach ( $keys as $key ) {
			$out[] = array( $key[0], self::scale( $key[1], $factor ) );
		}
		return $out;
	}

	/**
	 * Resolve all effects of a node.
	 *
	 * @param array $fx_list Effects.
	 * @param array $motion  Global motion settings.
	 */
	public function resolve_all( array $fx_list, array $motion ): array {
		$out = array();
		foreach ( $fx_list as $fx ) {
			$r = $this->resolve( $fx, $motion );
			if ( $r ) {
				$out[] = $r;
			}
		}
		return $out;
	}
}
