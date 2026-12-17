<?php
/**
 * Ready-made sections and page layouts.
 *
 * Each item lives in library/{sections|layouts}/*.php and returns an array
 * with id, title, category, keywords and nodes (ids are assigned on insert).
 * Extensions add folders with the `midground/library_dirs` filter, or items with
 * the `midground/library` filter.
 *
 * @package Midground
 */

namespace Midground\Library;

use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Library service.
 */
final class Library {

	/**
	 * Hooks.
	 */
	public function hooks(): void {
		add_action( 'midground/rest_routes', array( $this, 'routes' ) );
	}

	/**
	 * Load items of a kind.
	 *
	 * @param string $kind sections|layouts.
	 */
	public function items( string $kind ): array {
		require_once MIDGROUND_DIR . 'library/helpers.php';
		$items = array();
		$files = array();
		/**
		 * Folders with library/{sections|layouts}/*.php files (Midground Pro adds its own).
		 *
		 * @param string[] $dirs Folders, each ending in a slash.
		 */
		foreach ( (array) apply_filters( 'midground/library_dirs', array( MIDGROUND_DIR . 'library/' ) ) as $dir ) {
			$files = array_merge( $files, glob( trailingslashit( (string) $dir ) . $kind . '/*.php' ) ?: array() );
		}
		foreach ( $files as $file ) {
			$loaded = require $file;
			// A file returns one item or a list of items.
			$list = isset( $loaded['id'] ) ? array( $loaded ) : (array) $loaded;
			foreach ( $list as $item ) {
				if ( ! is_array( $item ) || empty( $item['id'] ) || empty( $item['nodes'] ) ) {
					continue;
				}
				if ( ! empty( $item['requires'] ) && 'woocommerce' === $item['requires'] && ! class_exists( 'WooCommerce' ) ) {
					continue;
				}
				$item['keywords'] = array_values( (array) ( $item['keywords'] ?? array() ) );
				$items[]          = $item;
			}
		}
		usort(
			$items,
			static function ( $a, $b ) {
				return array( $a['order'] ?? 50, $a['title'] ) <=> array( $b['order'] ?? 50, $b['title'] );
			}
		);
		return $items;
	}

	/**
	 * Full library.
	 */
	public function all(): array {
		/**
		 * Filter the library of sections and page layouts.
		 *
		 * @param array $library { sections: array, layouts: array }.
		 */
		return apply_filters(
			'midground/library',
			array(
				'sections' => $this->items( 'sections' ),
				'layouts'  => $this->items( 'layouts' ),
			)
		);
	}

	/**
	 * REST route.
	 */
	public function routes(): void {
		register_rest_route(
			\Midground\Rest\Rest::NS,
			'/library',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => fn() => rest_ensure_response( $this->all() ),
				'permission_callback' => fn() => current_user_can( 'edit_posts' ),
			)
		);
	}
}
