<?php
/**
 * Basic search and sharing settings per page: title, description, sharing
 * image and "hide from search engines". Steps aside when an SEO plugin is
 * active (they read the page's static copy, which holds the full text).
 *
 * @package Midground
 */

namespace Midground\Frontend;

use Midground\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * SEO service.
 */
final class Seo {

	public const META_NOINDEX = '_midground_noindex';

	/**
	 * Hooks.
	 */
	public function hooks(): void {
		add_action( 'midground/document_saved', array( $this, 'remember_noindex' ), 10, 2 );
		if ( is_admin() ) {
			return;
		}
		add_filter( 'pre_get_document_title', array( $this, 'title' ), 20 );
		add_action( 'wp_head', array( $this, 'head' ), 2 );
		add_filter( 'wp_robots', array( $this, 'robots' ) );
		add_filter( 'wp_sitemaps_posts_query_args', array( $this, 'sitemap' ) );
	}

	/**
	 * An active SEO plugin, by name (null when none).
	 */
	public static function plugin(): ?string {
		$known = array(
			'WPSEO_VERSION'              => 'Yoast SEO',
			'RANK_MATH_VERSION'          => 'Rank Math',
			'SEOPRESS_VERSION'           => 'SEOPress',
			'AIOSEO_VERSION'             => 'All in One SEO',
			'THE_SEO_FRAMEWORK_VERSION'  => 'The SEO Framework',
		);
		foreach ( $known as $constant => $name ) {
			if ( defined( $constant ) ) {
				return $name;
			}
		}
		/**
		 * Name of an SEO plugin that handles titles and descriptions (Midground then outputs none).
		 *
		 * @param string|null $name Plugin name.
		 */
		return apply_filters( 'midground/seo_plugin', null );
	}

	/**
	 * SEO settings of a Midground page.
	 *
	 * @param int $post_id Post.
	 */
	public static function settings( int $post_id ): array {
		if ( ! $post_id || ! Plugin::storage()->is_enabled( $post_id ) ) {
			return array();
		}
		$doc = Plugin::storage()->get_doc( $post_id );
		return is_array( $doc['settings']['seo'] ?? null ) ? $doc['settings']['seo'] : array();
	}

	/**
	 * A description from the page itself: its first sentences, about 155 characters.
	 *
	 * @param int $post_id Post.
	 */
	public static function auto_description( int $post_id ): string {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return '';
		}
		if ( has_excerpt( $post ) ) {
			return wp_strip_all_tags( get_the_excerpt( $post ) );
		}
		$text = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( strip_shortcodes( (string) $post->post_content ) ) ) );
		// Drop the page title if the text starts with it.
		if ( '' !== $post->post_title && str_starts_with( $text, $post->post_title ) ) {
			$text = ltrim( mb_substr( $text, mb_strlen( $post->post_title ) ) );
		}
		if ( mb_strlen( $text ) <= 155 ) {
			return $text;
		}
		$cut = mb_substr( $text, 0, 155 );
		$end = max( (int) mb_strrpos( $cut, '. ' ), 0 );
		return $end > 80 ? mb_substr( $cut, 0, $end + 1 ) : rtrim( mb_substr( $cut, 0, (int) mb_strrpos( $cut, ' ' ) ), ' ,;:' ) . '…';
	}

	/**
	 * Sharing image URL: chosen, else the featured image, else the first image on the page.
	 *
	 * @param int   $post_id Post.
	 * @param array $seo     Settings.
	 */
	public static function image( int $post_id, array $seo ): string {
		if ( ! empty( $seo['image'] ) ) {
			$img = $seo['image'];
			return ! empty( $img['id'] ) ? (string) wp_get_attachment_image_url( (int) $img['id'], 'large' ) : (string) ( $img['url'] ?? '' );
		}
		$thumb = get_the_post_thumbnail_url( $post_id, 'large' );
		if ( $thumb ) {
			return (string) $thumb;
		}
		if ( preg_match( '/<img[^>]+src="([^"]+)"/i', (string) get_post_field( 'post_content', $post_id ), $m ) ) {
			return html_entity_decode( $m[1] );
		}
		return '';
	}

	/**
	 * The page being shown, when it is a Midground page and no SEO plugin is active.
	 */
	private function current(): int {
		if ( ! is_singular() || self::plugin() ) {
			return 0;
		}
		$id = (int) get_queried_object_id();
		return Plugin::storage()->is_enabled( $id ) ? $id : 0;
	}

	/**
	 * Document title.
	 *
	 * @param string $title Title.
	 */
	public function title( $title ) {
		$id  = $this->current();
		$seo = $id ? self::settings( $id ) : array();
		return ! empty( $seo['title'] ) ? esc_html( $seo['title'] ) : $title;
	}

	/**
	 * Description and sharing tags.
	 */
	public function head(): void {
		$id = $this->current();
		if ( ! $id ) {
			return;
		}
		$seo   = self::settings( $id );
		$desc  = ! empty( $seo['description'] ) ? $seo['description'] : self::auto_description( $id );
		$title = ! empty( $seo['title'] ) ? $seo['title'] : get_the_title( $id );
		$image = self::image( $id, $seo );
		$tags  = array(
			array( 'name', 'description', $desc ),
			array( 'property', 'og:type', is_front_page() ? 'website' : 'article' ),
			array( 'property', 'og:title', $title ),
			array( 'property', 'og:description', $desc ),
			array( 'property', 'og:url', (string) get_permalink( $id ) ),
			array( 'property', 'og:site_name', get_bloginfo( 'name' ) ),
			array( 'property', 'og:locale', get_locale() ),
			array( 'property', 'og:image', $image ),
			array( 'name', 'twitter:card', $image ? 'summary_large_image' : 'summary' ),
		);
		echo "\n<!-- Midground SEO -->\n";
		foreach ( $tags as list( $attr, $key, $value ) ) {
			if ( '' === (string) $value ) {
				continue;
			}
			printf( '<meta %s="%s" content="%s">' . "\n", esc_attr( $attr ), esc_attr( $key ), esc_attr( wp_strip_all_tags( (string) $value ) ) );
		}
	}

	/**
	 * Hide from search engines.
	 *
	 * @param array $robots Robots directives.
	 */
	public function robots( $robots ): array {
		$robots = (array) $robots;
		$id     = $this->current();
		if ( $id && ! empty( self::settings( $id )['noindex'] ) ) {
			$robots['noindex'] = true;
			$robots['follow']  = true;
			unset( $robots['max-image-preview'] );
		}
		return $robots;
	}

	/**
	 * Keep hidden pages out of the WordPress sitemap.
	 *
	 * @param array $args Query args.
	 */
	public function sitemap( $args ): array {
		$args               = (array) $args;
		$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			array(
				'key'     => self::META_NOINDEX,
				'compare' => 'NOT EXISTS',
			),
		);
		return $args;
	}

	/**
	 * Keep a searchable flag for hidden pages (the setting lives in the document).
	 *
	 * @param int   $post_id Post.
	 * @param array $doc     Saved document.
	 */
	public function remember_noindex( $post_id, $doc ): void {
		if ( ! empty( $doc['settings']['seo']['noindex'] ) ) {
			update_post_meta( (int) $post_id, self::META_NOINDEX, '1' );
		} else {
			delete_post_meta( (int) $post_id, self::META_NOINDEX );
		}
	}
}
