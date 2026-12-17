<?php
/**
 * Depth: turns a single "depth" value into physically consistent parallax.
 *
 * Model: the page scrolls past a camera. A layer at depth z behind the
 * focal plane (perspective P) appears to move with factor P / (P + z).
 * Relative to normal page flow it must be shifted by
 *     Δ · (1 − P / (P + z)) = Δ · z / (P + z)
 * where Δ is the distance of the group from the viewport centre. Over the
 * group's travel (Δ from +½ to −½ of viewport + height) that is a linear
 * shift of ±½ · z / (P + z) of the travel distance: channel `py`.
 *
 * Depth −100…100 maps to z = depth × 4 px. Negative depth (in front of the
 * focal plane) moves faster than the page, positive depth slower.
 *
 * @package Midground
 */

namespace Midground\Effects;

defined( 'ABSPATH' ) || exit;

/**
 * Depth helpers.
 */
final class Depth {

	public const PX_PER_STEP = 4;

	/**
	 * Parallax factor for a depth.
	 *
	 * @param float $depth       Depth −100…100.
	 * @param float $perspective Perspective in px.
	 */
	public static function factor( float $depth, float $perspective ): float {
		$z = max( -0.9 * $perspective, $depth * self::PX_PER_STEP );
		return $z / ( $perspective + $z );
	}

	/**
	 * How far an image in a layer must extend beyond the layer (as a fraction of
	 * viewport + layer height, used as CSS --mg-os) so its edges never show.
	 *
	 * @param float $depth Depth.
	 * @param array $group perspective, intensity.
	 */
	public static function overscan( float $depth, array $group ): float {
		$p         = max( 200.0, (float) ( $group['perspective'] ?? 1000 ) );
		$intensity = max( 0.0, min( 1.5, (float) ( $group['intensity'] ?? 100 ) / 100 ) );
		return round( abs( self::factor( $depth, $p ) * 0.5 * $intensity ) * 1.05, 4 );
	}

	/**
	 * Runtime effects for a layer at a depth.
	 *
	 * @param float $depth       Depth.
	 * @param array $group       perspective, intensity (0–150), pointer (bool).
	 * @param array $motion      Global motion settings.
	 */
	public static function effects( float $depth, array $group, array $motion ): array {
		$p         = max( 200.0, (float) ( $group['perspective'] ?? 1000 ) );
		$intensity = max( 0.0, min( 1.5, (float) ( $group['intensity'] ?? 100 ) / 100 ) );
		$f         = self::factor( $depth, $p ) * 0.5 * $intensity;
		if ( abs( $f ) < 0.0005 ) {
			return array();
		}
		$m    = array( 1, round( ( $motion['tabletScale'] ?? 85 ) / 100, 3 ), round( ( $motion['mobileScale'] ?? 60 ) / 100, 3 ) );
		$from = array( 'py' => round( -$f, 4 ) );
		$to   = array( 'py' => round( $f, 4 ) );
		$fx = array(
			array(
				't'  => 'view',
				's'  => 0,
				'e'  => 1,
				'ea' => 'linear',
				'm'  => $m,
				'k'  => array( array( 0, $from ), array( 1, $to ) ),
				'r'  => 'depth',
			),
		);
		if ( ! empty( $group['pointer'] ) ) {
			// Far layers drift against the pointer, near layers with it.
			$amp  = round( -28 * self::factor( $depth, $p ) * $intensity, 2 );
			$fx[] = array(
				't'  => 'pointer',
				'm'  => $m,
				'ax' => array( 'tx' => $amp ),
				'ay' => array( 'ty' => round( $amp * 0.7, 2 ) ),
			);
		}
		return $fx;
	}
}
