<?php
/**
 * PSR-4 style autoloader for the Midground namespace.
 *
 * Midground\Model\Document => includes/Model/Document.php
 *
 * @package Midground
 */

defined( 'ABSPATH' ) || exit;

spl_autoload_register(
	static function ( $class_name ) {
		if ( ! str_starts_with( $class_name, 'Midground\\' ) ) {
			return;
		}
		$relative = substr( $class_name, strlen( 'Midground\\' ) );
		$path     = MIDGROUND_DIR . 'includes/' . str_replace( '\\', '/', $relative ) . '.php';
		if ( is_readable( $path ) ) {
			require_once $path;
		}
	}
);
