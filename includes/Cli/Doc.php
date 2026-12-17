<?php
/**
 * WP-CLI: Midground documents as JSON – `wp midground doc export|import|apply|catalog`.
 * Goes through Agents\Service, so it checks the same rights and cleans the same way as the
 * editor; run it as a user (--user=<login>).
 *
 * @package Midground
 */

namespace Midground\Cli;

use Midground\Agents\Service;
use Midground\Model\Document;
use WP_CLI;

defined( 'ABSPATH' ) || exit;

/**
 * Export, import and apply Midground documents; print the catalog.
 *
 * ## EXAMPLES
 *
 *     wp midground doc export 42 --user=admin > page.json
 *     wp midground doc import page.json --title="Launch" --user=admin
 *     wp midground doc apply 42 page.json --status=publish --user=admin
 *     wp midground doc catalog --part=effects --user=admin
 */
final class Doc {

	/**
	 * Print a page's document as JSON.
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : The page, post or component.
	 *
	 * [--format=<format>]
	 * : full (the document) or outline (element ids, types and texts).
	 * ---
	 * default: full
	 * options:
	 *   - full
	 *   - outline
	 * ---
	 *
	 * [--file=<file>]
	 * : Write to a .json file of this name in wp-content/uploads/midground-exports/ instead
	 * (to write anywhere else, redirect the output).
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public function export( $args, $assoc_args ): void {
		self::need_user();
		$result = Service::document( (int) $args[0], (string) ( $assoc_args['format'] ?? 'full' ) );
		self::check( $result );
		$json = 'outline' === ( $assoc_args['format'] ?? 'full' ) ? $result['outline'] : $result['doc'];
		self::out( (string) wp_json_encode( $json, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ), $assoc_args['file'] ?? '' );
	}

	/**
	 * Make a new page from a document (JSON from export, or written by hand).
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : The JSON file, or - to read it from standard input.
	 *
	 * [--title=<title>]
	 * : The page's title.
	 * ---
	 * default: Imported page
	 * ---
	 *
	 * [--status=<status>]
	 * : draft or publish.
	 * ---
	 * default: draft
	 * options:
	 *   - draft
	 *   - publish
	 * ---
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public function import( $args, $assoc_args ): void {
		self::need_user();
		$doc    = self::read( $args[0] );
		$result = Service::create_page(
			array(
				'title'    => (string) ( $assoc_args['title'] ?? 'Imported page' ),
				'settings' => (array) ( $doc['settings'] ?? array() ),
				'content'  => (array) $doc['content'],
				'status'   => (string) ( $assoc_args['status'] ?? 'draft' ),
			)
		);
		self::check( $result );
		self::report( $result, 'Imported' );
	}

	/**
	 * Replace a page's document with one from a file.
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : The page, post or component.
	 *
	 * <file>
	 * : The JSON file, or - to read it from standard input.
	 *
	 * [--status=<status>]
	 * : keep (as it is), draft or publish.
	 * ---
	 * default: keep
	 * options:
	 *   - keep
	 *   - draft
	 *   - publish
	 * ---
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public function apply( $args, $assoc_args ): void {
		self::need_user();
		$result = Service::replace( (int) $args[0], self::read( $args[1] ), (string) ( $assoc_args['status'] ?? 'keep' ) );
		self::check( $result );
		self::report( $result, 'Applied' );
	}

	/**
	 * Print what Midground can build: elements, effects, library sections, style keys.
	 *
	 * ## OPTIONS
	 *
	 * [--part=<part>]
	 * : elements, effects, library or styles (without it: a short overview).
	 *
	 * [--element=<type>]
	 * : One element type in full.
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public function catalog( $args, $assoc_args ): void {
		self::need_user();
		$result = Service::catalog( (string) ( $assoc_args['part'] ?? '' ), (string) ( $assoc_args['element'] ?? '' ) );
		self::check( $result );
		self::out( (string) wp_json_encode( $result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ), '' );
	}

	/**
	 * The commands check the user's rights, as the editor does.
	 */
	private static function need_user(): void {
		if ( ! get_current_user_id() ) {
			WP_CLI::error( 'Run it as a user who may edit pages: add --user=<login>.' );
		}
	}

	/**
	 * A document from a file or standard input.
	 *
	 * @param string $file Path or -.
	 */
	private static function read( string $file ): array {
		$raw = '-' === $file ? (string) file_get_contents( 'php://stdin' ) : ( is_readable( $file ) ? (string) file_get_contents( $file ) : '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( '' === $raw ) {
			WP_CLI::error( "Could not read $file." );
		}
		$doc = json_decode( $raw, true );
		if ( ! is_array( $doc ) || ! isset( $doc['content'] ) || ! is_array( $doc['content'] ) ) {
			WP_CLI::error( 'Not a Midground document: expected { "settings": {…}, "content": [ … ] } (wp midground doc export makes one).' );
		}
		return $doc;
	}

	/**
	 * Stop on an error.
	 *
	 * @param mixed $result Result.
	 */
	private static function check( $result ): void {
		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result->get_error_message() );
		}
	}

	/**
	 * Print, or write to a file in the uploads folder (wp-content/uploads/midground-exports/).
	 * Only the file name of --file is used, and only a .json file is written; anywhere else,
	 * redirect the printed output.
	 *
	 * @param string $text Text.
	 * @param string $file File name ('' prints).
	 */
	private static function out( string $text, string $file ): void {
		if ( '' === $file ) {
			WP_CLI::line( $text );
			return;
		}
		$name = sanitize_file_name( wp_basename( $file ) );
		if ( '' === $name || 'json' !== strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ) ) {
			WP_CLI::error( 'Give --file a file name ending in .json. It is written to the uploads folder (midground-exports); to write anywhere else, leave out --file and redirect the output.' );
		}
		$uploads = wp_upload_dir( null, false );
		if ( ! empty( $uploads['error'] ) ) {
			WP_CLI::error( (string) $uploads['error'] );
		}
		$dir = trailingslashit( $uploads['basedir'] ) . 'midground-exports';
		if ( ! wp_mkdir_p( $dir ) ) {
			WP_CLI::error( "Could not create $dir." );
		}
		global $wp_filesystem;
		if ( ! $wp_filesystem ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			WP_Filesystem();
		}
		$path = trailingslashit( $dir ) . $name;
		if ( ! $wp_filesystem || ! $wp_filesystem->put_contents( $path, $text . "\n", FS_CHMOD_FILE ) ) {
			WP_CLI::error( "Could not write $path." );
		}
		WP_CLI::success( "Written to $path." );
	}

	/**
	 * What was saved.
	 *
	 * @param array  $result Result.
	 * @param string $verb   Imported or Applied.
	 */
	private static function report( array $result, string $verb ): void {
		foreach ( (array) ( $result['warnings'] ?? array() ) as $warning ) {
			WP_CLI::warning( 'Cleaned: ' . $warning );
		}
		WP_CLI::success( sprintf( '%1$s: %2$s (id %3$d, %4$s) %5$s', $verb, $result['title'], $result['id'], $result['status'], $result['link'] ?: $result['editor'] ) );
	}
}
