<?php
/**
 * One-time move of stored names from the short "mg" prefix (before 1.4.0) to "midground":
 * the template post type, post meta keys and the cached reviews. Runs once after an update.
 *
 * @package Midground
 */

namespace Midground\Core;

use Midground\Templates\Templates;

defined( 'ABSPATH' ) || exit;

/**
 * Prefix migration.
 */
final class Migrate_Prefix {

	/** Option set when the move has run. */
	public const DONE = 'midground_prefix_migrated';

	/**
	 * Hooks.
	 */
	public function hooks(): void {
		add_action( 'midground/upgraded', array( self::class, 'maybe_run' ) );
	}

	/**
	 * Run after an update from a version before 1.4.0.
	 *
	 * @param string|false $installed Version installed before the update.
	 */
	public static function maybe_run( $installed ): void {
		if ( ! $installed || get_option( self::DONE ) || version_compare( (string) $installed, '1.4.0', '>=' ) ) {
			return;
		}
		self::run();
	}

	/**
	 * Move the names.
	 */
	public static function run(): void {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared
		$wpdb->update( $wpdb->posts, array( 'post_type' => Templates::POST_TYPE ), array( 'post_type' => 'mg' . '_template' ) );
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->postmeta} SET meta_key = CONCAT('_midground_', SUBSTRING(meta_key, 5)) WHERE meta_key LIKE %s",
				$wpdb->esc_like( '_mg_' ) . '%'
			)
		);
		// Reviews kept as the last good answer from Google.
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->options} SET option_name = CONCAT('midground_', SUBSTRING(option_name, 4)) WHERE option_name LIKE %s",
				$wpdb->esc_like( 'mg_rev_' ) . '%'
			)
		);
		// Cached lookups are simply made again.
		foreach ( array( '_transient_mg_', '_transient_timeout_mg_' ) as $prefix ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $prefix ) . '%' ) );
		}
		// phpcs:enable
		update_option( self::DONE, MIDGROUND_VERSION, false );
		wp_cache_flush();
	}
}
