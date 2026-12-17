<?php
/**
 * Bundled line icons (Lucide, ISC license; see assets/icons/LICENSE).
 *
 * @package Midground
 */

namespace Midground\Media;

defined( 'ABSPATH' ) || exit;

/**
 * Icon set.
 */
final class Icons {

	/**
	 * Icon inner SVG markup by name.
	 *
	 * @var array<string, string>|null
	 */
	private static ?array $icons = null;

	/**
	 * All icons.
	 */
	public static function all(): array {
		if ( null === self::$icons ) {
			$file        = MIDGROUND_DIR . 'assets/icons/icons.json';
			$data        = is_readable( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			self::$icons = is_array( $data ) ? $data : array();
		}
		return self::$icons;
	}

	/**
	 * Inline SVG for an icon (decorative: aria-hidden). Unknown names render nothing.
	 *
	 * @param string $name  Icon name.
	 * @param string $class Extra class.
	 */
	public static function svg( string $name, string $class = '' ): string {
		$icons = self::all();
		if ( ! isset( $icons[ $name ] ) ) {
			return '';
		}
		// Icon markup comes from the bundled, build-time generated file only.
		return '<svg class="mg-svg ' . esc_attr( $class ) . '" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $icons[ $name ] . '</svg>';
	}
}
