<?php
/**
 * Midground pages in themes made without Midground in mind (Twenty Twenty-Five, Astra,
 * Kadence, GeneratePress, Hello Elementor …): a page set to the full layout gets the theme's
 * own header and footer and is edge to edge between them – no theme title, sidebar or
 * content column. The Midground theme does this itself, so none of this runs there.
 *
 * @package Midground
 */

namespace Midground\Integrations;

use Midground\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Other themes.
 */
final class Themes {

	/**
	 * Hooks.
	 */
	public function hooks(): void {
		add_filter( 'body_class', array( $this, 'body_class' ), 20 );
		// Astra: the stretched "page builder" layout, without a sidebar.
		add_filter( 'astra_get_content_layout', array( $this, 'astra_layout' ), 99 );
		add_filter( 'astra_page_layout', array( $this, 'no_sidebar' ), 99 );
		// GeneratePress: no sidebar (its full-width class comes with the body classes).
		add_filter( 'generate_sidebar_layout', array( $this, 'no_sidebar' ), 99 );
	}

	/**
	 * The page layout of a post built with Midground (or open in the editor), or '' when it is
	 * not one: default (the theme's own page), full (edge to edge) or canvas (no theme header
	 * or footer).
	 *
	 * @param int $post_id Post.
	 */
	public static function layout( int $post_id ): string {
		if ( ! $post_id ) {
			return '';
		}
		$editing = Plugin::get( 'frontend' )->canvas_id() === $post_id;
		if ( ! $editing && ! Plugin::storage()->is_enabled( $post_id ) ) {
			return '';
		}
		$doc = Plugin::storage()->get_doc( $post_id );
		return (string) ( $doc['settings']['layout'] ?? 'full' );
	}

	/**
	 * Whether this request shows a full-layout Midground page in another theme, which
	 * Midground then shows with its own template (templates/full.php).
	 */
	public static function full_page(): bool {
		if ( current_theme_supports( 'midground' ) || ! is_singular() ) {
			return false;
		}
		$id = (int) get_queried_object_id();
		/**
		 * Whether Midground shows full-layout pages with its own template in themes that do not
		 * support Midground (theme header and footer, the page edge to edge between them).
		 *
		 * @param bool $full    Default true.
		 * @param int  $post_id Page.
		 */
		return 'full' === self::layout( $id ) && (bool) apply_filters( 'midground/full_width_template', true, $id );
	}

	/**
	 * The element around the page: a <main> landmark, unless the theme's header has opened one
	 * already (Kadence and Twenty Twenty-One do).
	 *
	 * @param string $header What the theme's header printed.
	 */
	public static function main_tag( string $header = '' ): string {
		$tag = preg_match( '/<main[\s>]/i', $header ) ? 'div' : 'main';
		/**
		 * The element Midground's full-width template puts around the page in other themes.
		 *
		 * @param string $tag main or div.
		 */
		$tag = (string) apply_filters( 'midground/full_width_tag', $tag );
		return 'div' === $tag ? 'div' : 'main';
	}

	/**
	 * The id of the element around the page: the target of the theme's "skip to content" link
	 * when the theme's own page template would have made it (Kadence: #main, Hello: #content),
	 * so the link still lands on the page.
	 *
	 * @param string $header What the theme's header printed.
	 */
	public static function main_id( string $header ): string {
		if ( preg_match_all( '/<a\s[^>]*>/i', $header, $links ) ) {
			foreach ( $links[0] as $a ) {
				if ( false === stripos( $a, 'skip-link' ) || ! preg_match( '/href=["\']#([A-Za-z][\w-]*)["\']/', $a, $href ) ) {
					continue;
				}
				if ( ! preg_match( '/\sid=["\']' . preg_quote( $href[1], '/' ) . '["\']/', $header ) ) {
					return $href[1];
				}
			}
		}
		return 'mg-main';
	}

	/**
	 * Body classes for the full-width template – and the classes the theme itself uses for an
	 * edge-to-edge page.
	 *
	 * @param array $classes Classes.
	 */
	public function body_class( $classes ): array {
		$classes = (array) $classes;
		if ( self::full_page() ) {
			$classes[] = 'mg-full-template';
			if ( 'generatepress' === get_template() ) {
				$classes[] = 'full-width-content';
			}
		}
		return $classes;
	}

	/**
	 * Astra's content layout.
	 *
	 * @param string $layout Layout.
	 */
	public function astra_layout( $layout ) {
		return self::full_page() ? 'page-builder' : $layout;
	}

	/**
	 * No sidebar on full-layout pages.
	 *
	 * @param string $layout Sidebar layout.
	 */
	public function no_sidebar( $layout ) {
		return self::full_page() ? 'no-sidebar' : $layout;
	}
}
