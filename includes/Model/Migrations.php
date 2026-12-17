<?php
/**
 * Document schema migrations.
 *
 * Each migration upgrades a raw document from version N to N+1. They run on
 * read (before normalization), so stored documents are upgraded lazily and
 * rewritten in the new format on the next save. Migrations must be pure and
 * idempotent for their input version.
 *
 * History:
 *  1 → 2  Pre-1.0 development format: `style` was a flat object (desktop only)
 *         and motion was a single `motion` object. Schema 2 introduces
 *         breakpoint buckets (`style.base|tablet|mobile`) and an effect list
 *         (`fx`) so several effects can be combined on one element.
 *
 * @package Midground
 */

namespace Midground\Model;

defined( 'ABSPATH' ) || exit;

/**
 * Migration runner.
 */
final class Migrations {

	/**
	 * Migrations keyed by source version.
	 *
	 * @return array<int, callable>
	 */
	public static function all(): array {
		$migrations = array(
			1 => array( self::class, 'v1_to_v2' ),
		);
		/**
		 * Filter migrations. Keys are the version a migration upgrades from.
		 *
		 * @param array<int, callable> $migrations Migrations.
		 */
		return apply_filters( 'midground/migrations', $migrations );
	}

	/**
	 * Upgrade a raw document to the current schema version.
	 *
	 * @param array $doc Raw document.
	 */
	public static function run( array $doc ): array {
		$version = isset( $doc['version'] ) ? (int) $doc['version'] : 1;
		if ( $version > MIDGROUND_SCHEMA_VERSION ) {
			// Written by a newer plugin version; keep as-is and let normalization drop unknowns.
			return $doc;
		}
		$migrations = self::all();
		while ( $version < MIDGROUND_SCHEMA_VERSION ) {
			if ( ! isset( $migrations[ $version ] ) || ! is_callable( $migrations[ $version ] ) ) {
				break;
			}
			$doc            = call_user_func( $migrations[ $version ], $doc );
			++$version;
			$doc['version'] = $version;
		}
		return $doc;
	}

	/**
	 * 1 → 2.
	 *
	 * @param array $doc Document in schema 1.
	 */
	public static function v1_to_v2( array $doc ): array {
		$convert = static function ( array $nodes ) use ( &$convert ): array {
			$out = array();
			foreach ( $nodes as $node ) {
				if ( ! is_array( $node ) ) {
					continue;
				}
				if ( isset( $node['style'] ) && is_array( $node['style'] ) && ! isset( $node['style']['base'] ) && ! isset( $node['style']['tablet'] ) && ! isset( $node['style']['mobile'] ) ) {
					$node['style'] = array( 'base' => $node['style'] );
				}
				if ( isset( $node['motion'] ) && is_array( $node['motion'] ) ) {
					$fx           = $node['motion'];
					$node['fx']   = array_merge( $node['fx'] ?? array(), array( $fx ) );
					unset( $node['motion'] );
				}
				if ( ! empty( $node['children'] ) && is_array( $node['children'] ) ) {
					$node['children'] = $convert( $node['children'] );
				}
				$out[] = $node;
			}
			return $out;
		};
		$doc['content'] = $convert( is_array( $doc['content'] ?? null ) ? $doc['content'] : array() );
		return $doc;
	}
}
