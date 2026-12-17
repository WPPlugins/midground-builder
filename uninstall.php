<?php
/**
 * Runs when the plugin is deleted from the Plugins screen (not on deactivation).
 *
 * Always: scheduled tasks and generated CSS caches are removed (they are rebuilt
 * on demand). Pages and posts are never deleted, and their Midground documents are
 * kept, so reinstalling the plugin makes them editable again; without the plugin
 * they show their static HTML copy.
 *
 * Only when "Also delete Midground settings, templates and components" is checked
 * under Midground → Settings: settings, design values, templates, components and
 * unsaved autosaves are deleted as well.
 *
 * @package Midground
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Clean up one site.
 */
function midground_uninstall_site(): void {
	global $wpdb;

	wp_unschedule_hook( 'midground_refresh_static' );
	delete_post_meta_by_key( '_midground_css' );
	delete_post_meta_by_key( '_midground_css_gen' );
	delete_option( 'midground_css_generation' );

	$settings = get_option( 'midground_settings', array() );
	if ( ! is_array( $settings ) || empty( $settings['delete_on_uninstall'] ) ) {
		return;
	}

	// Templates only exist for Midground; their posts go, with their revisions and meta.
	$ids = $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'midground_template'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	foreach ( $ids as $id ) {
		wp_delete_post( (int) $id, true );
	}
	delete_post_meta_by_key( '_midground_autosave' );
	foreach ( array( 'midground_settings', 'midground_globals', 'midground_version', 'midground_default_parts', 'midground_keys', 'midground_migrated_legacy', 'midground_prefix_migrated' ) as $option ) {
		delete_option( $option );
	}
	// Who has seen the editor tour.
	delete_metadata( 'user', 0, 'midground_tour_done', '', true );
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $midground_site ) {
		switch_to_blog( (int) $midground_site );
		midground_uninstall_site();
		restore_current_blog();
	}
} else {
	midground_uninstall_site();
}
