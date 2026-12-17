<?php
/**
 * One-time move of a site built with the product's earlier name (Kulisse 1.0)
 * to Midground: settings, design values, templates, page documents, colour and
 * font references, and the theme's settings. It never switches the active theme.
 *
 * Runs once, in the admin, after the old plugin has been deactivated.
 *
 * @package Midground
 */

namespace Midground\Core;

use Midground\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Legacy migration.
 */
final class Migrate_Legacy {

	/** The earlier product name, as used in identifiers. */
	private const OLD = 'kul' . 'isse';

	/** The earlier short prefix. */
	private const OLD_PREFIX = 'k' . 'ls';

	public const DONE = 'midground_migrated_legacy';

	/**
	 * Hooks.
	 */
	public function hooks(): void {
		add_action( 'admin_init', array( $this, 'maybe_run' ), 5 );
		add_action( 'admin_notices', array( $this, 'notice' ) );
	}

	/**
	 * Whether there is earlier data that has not been moved yet.
	 */
	public static function pending(): bool {
		return false !== get_option( self::OLD . '_version' ) && ! get_option( self::DONE );
	}

	/**
	 * Whether the old plugin is still active.
	 */
	private static function old_active(): bool {
		$active = (array) get_option( 'active_plugins', array() );
		return in_array( self::OLD . '-builder/' . self::OLD . '-builder.php', $active, true );
	}

	/**
	 * Run when an administrator opens the admin.
	 */
	public function maybe_run(): void {
		if ( wp_doing_ajax() || ! current_user_can( 'manage_options' ) || ! self::pending() || self::old_active() ) {
			return;
		}
		self::run();
	}

	/**
	 * Move the data.
	 */
	public static function run(): void {
		global $wpdb;
		$old = self::OLD;
		$op  = self::OLD_PREFIX;
		$fix = static fn( $value ) => self::rename_refs( $value );

		// Options.
		foreach ( array( 'settings', 'globals', 'keys', 'default_parts' ) as $name ) {
			$value = get_option( $old . '_' . $name, null );
			if ( null !== $value && false === get_option( 'midground_' . $name, false ) ) {
				update_option( 'midground_' . $name, $fix( $value ), 'globals' === $name || 'settings' === $name );
			}
		}

		// Templates.
		$wpdb->update( $wpdb->posts, array( 'post_type' => \Midground\Templates\Templates::POST_TYPE ), array( 'post_type' => $op . '_template' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		// Meta keys (_kls_… → _midground_…), then colour and font references inside documents.
		$like = $wpdb->esc_like( '_' . $op . '_' ) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->postmeta} SET meta_key = CONCAT('_midground_', SUBSTRING(meta_key, %d)) WHERE meta_key LIKE %s", strlen( '_' . $op . '_' ) + 1, $like ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->postmeta} SET meta_value = REPLACE(meta_value, %s, '--mg-') WHERE meta_key IN ('_midground_doc', '_midground_autosave', '_midground_original')", '--' . $op . '-' ) );
		// Compiled CSS is made again with the new names.
		$wpdb->delete( $wpdb->postmeta, array( 'meta_key' => '_midground_css' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery,WordPress.DB.DirectDatabaseQuery

		// The block that wraps each page's static copy.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->posts} SET post_content = REPLACE(post_content, %s, '<!-- wp:midground/document') WHERE post_content LIKE %s", '<!-- wp:' . $old . '/document', '%' . $wpdb->esc_like( 'wp:' . $old . '/document' ) . '%' ) );

		// The theme's settings (menus, logo, colours) are copied for the renamed theme. Switching
		// to it is left to the user.
		$mods = get_option( 'theme_mods_' . $old );
		if ( is_array( $mods ) && ! get_option( 'theme_mods_midground' ) ) {
			update_option( 'theme_mods_midground', $mods );
		}

		update_option( self::DONE, time(), false );
		wp_cache_flush();
		update_option( 'midground_css_generation', (int) get_option( 'midground_css_generation', 0 ) + 1, true );
		// Static copies are rendered again in the background.
		if ( ! wp_next_scheduled( 'midground_refresh_static', array( 0 ) ) ) {
			wp_schedule_single_event( time() + 10, 'midground_refresh_static', array( 0 ) );
		}
		set_transient( 'midground_legacy_notice', 1, DAY_IN_SECONDS );
	}

	/**
	 * Replace CSS variable prefixes in stored values (strings, arrays).
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 */
	private static function rename_refs( $value ) {
		if ( is_string( $value ) ) {
			return str_replace( '--' . self::OLD_PREFIX . '-', '--mg-', $value );
		}
		if ( is_array( $value ) ) {
			foreach ( $value as $k => $v ) {
				$value[ $k ] = self::rename_refs( $v );
			}
		}
		return $value;
	}

	/**
	 * Tell the administrator what happened, or what to do.
	 */
	public function notice(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( self::pending() && self::old_active() ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'Midground can take over the pages, templates and settings made with Kulisse. Deactivate the Kulisse Builder plugin, and they are moved over automatically.', 'midground-builder' ) . '</p></div>';
			return;
		}
		if ( get_transient( 'midground_legacy_notice' ) ) {
			delete_transient( 'midground_legacy_notice' );
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Your pages, templates and settings from Kulisse now use Midground. If you use the Kulisse theme, switch to the Midground theme under Appearance → Themes; its settings are already copied.', 'midground-builder' ) . '</p></div>';
		}
	}
}
