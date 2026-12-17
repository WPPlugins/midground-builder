<?php
/**
 * WP-CLI commands: `wp midground status` and `wp midground refresh`.
 *
 * @package Midground
 */

namespace Midground\Cli;

use Midground\Model\Storage;
use Midground\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Maintain Midground content.
 */
final class Command {

	/**
	 * Show what Midground manages on this site.
	 *
	 * ## EXAMPLES
	 *
	 *     wp midground status
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public function status( $args, $assoc_args ): void {
		$storage = Plugin::storage();
		$ids     = $storage->enabled_ids();
		$types   = array();
		$outside = 0;
		foreach ( $ids as $id ) {
			$type           = (string) get_post_type( $id );
			$types[ $type ] = ( $types[ $type ] ?? 0 ) + 1;
			if ( $storage->changed_outside( $id ) ) {
				++$outside;
			}
		}
		\WP_CLI::log( sprintf( 'Midground Builder %s (schema %d, CSS generation %d)', MIDGROUND_VERSION, MIDGROUND_SCHEMA_VERSION, Storage::css_generation() ) );
		foreach ( $types as $type => $count ) {
			\WP_CLI::log( sprintf( '  %-16s %d', $type, $count ) );
		}
		\WP_CLI::log( sprintf( '  %-16s %d', 'total', count( $ids ) ) );
		if ( $outside ) {
			\WP_CLI::warning( sprintf( '%d item(s) were changed in another editor after the last Midground save.', $outside ) );
		}
	}

	/**
	 * Re-render the static copies (post content) and CSS from the stored documents.
	 *
	 * Useful after an update or a migration. Creates no revisions and does not
	 * touch content that was changed in another editor since the last Midground save.
	 *
	 * ## OPTIONS
	 *
	 * [<id>...]
	 * : Only these posts. Default: all Midground content.
	 *
	 * ## EXAMPLES
	 *
	 *     wp midground refresh
	 *     wp midground refresh 12 34
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public function refresh( $args, $assoc_args ): void {
		$storage = Plugin::storage();
		$ids     = $args ? array_map( 'absint', $args ) : $storage->enabled_ids();
		$changed = 0;
		$skipped = 0;
		foreach ( $ids as $id ) {
			if ( ! $storage->is_enabled( $id ) || $storage->changed_outside( $id ) ) {
				++$skipped;
				continue;
			}
			if ( $storage->refresh( $id ) ) {
				++$changed;
			}
		}
		\WP_CLI::success( sprintf( '%d checked, %d static copies updated, %d skipped.', count( $ids ), $changed, $skipped ) );
	}
}
