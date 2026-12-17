<?php
/**
 * Breadcrumb trail for the current request or the context post.
 *
 * @package Midground
 */

namespace Midground\Render;

defined( 'ABSPATH' ) || exit;

/**
 * Breadcrumbs builder.
 */
final class Breadcrumbs {

	/**
	 * Trail items: [{label, url}] from home to the current page.
	 *
	 * @param Context $ctx  Context.
	 * @param string  $home Home label.
	 */
	public static function trail( Context $ctx, string $home ): array {
		$trail = array(
			array(
				'label' => $home,
				'url'   => home_url( '/' ),
			),
		);

		$in_request = did_action( 'wp' ) && ! wp_is_json_request();
		if ( ! $in_request || is_singular() ) {
			$post = $ctx->post_id ? get_post( $ctx->post_id ) : ( is_singular() ? get_queried_object() : null );
			if ( $post instanceof \WP_Post ) {
				return array_merge( $trail, self::for_post( $post ) );
			}
			return $trail;
		}

		if ( is_home() && ! is_front_page() ) {
			$trail[] = array( 'label' => get_the_title( (int) get_option( 'page_for_posts' ) ) );
		} elseif ( function_exists( 'is_shop' ) && is_shop() ) {
			$trail[] = array( 'label' => get_the_title( wc_get_page_id( 'shop' ) ) );
		} elseif ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();
			if ( $term instanceof \WP_Term ) {
				if ( in_array( $term->taxonomy, array( 'product_cat', 'product_tag' ), true ) && function_exists( 'wc_get_page_id' ) ) {
					$trail[] = array(
						'label' => get_the_title( wc_get_page_id( 'shop' ) ),
						'url'   => get_permalink( wc_get_page_id( 'shop' ) ),
					);
				}
				foreach ( array_reverse( get_ancestors( $term->term_id, $term->taxonomy, 'taxonomy' ) ) as $anc ) {
					$t       = get_term( $anc, $term->taxonomy );
					$trail[] = array(
						'label' => $t->name,
						'url'   => get_term_link( $t ),
					);
				}
				$trail[] = array( 'label' => $term->name );
			}
		} elseif ( is_post_type_archive() ) {
			$trail[] = array( 'label' => post_type_archive_title( '', false ) );
		} elseif ( is_author() ) {
			$trail[] = array( 'label' => get_the_author_meta( 'display_name', (int) get_query_var( 'author' ) ) );
		} elseif ( is_date() ) {
			$trail[] = array( 'label' => wp_strip_all_tags( get_the_archive_title() ) );
		} elseif ( is_search() ) {
			/* translators: %s: search query */
			$trail[] = array( 'label' => sprintf( __( 'Search: %s', 'midground-builder' ), get_search_query() ) );
		} elseif ( is_404() ) {
			$trail[] = array( 'label' => __( 'Page not found', 'midground-builder' ) );
		}
		return $trail;
	}

	/**
	 * Items for a single post.
	 *
	 * @param \WP_Post $post Post.
	 */
	private static function for_post( \WP_Post $post ): array {
		$items = array();
		if ( 'page' === $post->post_type ) {
			foreach ( array_reverse( get_post_ancestors( $post ) ) as $anc ) {
				$items[] = array(
					'label' => get_the_title( $anc ),
					'url'   => get_permalink( $anc ),
				);
			}
		} elseif ( 'post' === $post->post_type ) {
			$posts_page = (int) get_option( 'page_for_posts' );
			if ( $posts_page ) {
				$items[] = array(
					'label' => get_the_title( $posts_page ),
					'url'   => get_permalink( $posts_page ),
				);
			}
			$cats = get_the_category( $post->ID );
			if ( $cats ) {
				$cat = $cats[0];
				foreach ( array_reverse( get_ancestors( $cat->term_id, 'category', 'taxonomy' ) ) as $anc ) {
					$t       = get_term( $anc, 'category' );
					$items[] = array(
						'label' => $t->name,
						'url'   => get_term_link( $t ),
					);
				}
				$items[] = array(
					'label' => $cat->name,
					'url'   => get_term_link( $cat ),
				);
			}
		} elseif ( 'product' === $post->post_type && function_exists( 'wc_get_page_id' ) ) {
			$shop = wc_get_page_id( 'shop' );
			if ( $shop > 0 ) {
				$items[] = array(
					'label' => get_the_title( $shop ),
					'url'   => get_permalink( $shop ),
				);
			}
			$terms = wc_get_product_terms( $post->ID, 'product_cat', array( 'orderby' => 'parent', 'order' => 'DESC' ) );
			if ( $terms ) {
				$items[] = array(
					'label' => $terms[0]->name,
					'url'   => get_term_link( $terms[0] ),
				);
			}
		} else {
			$type = get_post_type_object( $post->post_type );
			if ( $type && $type->has_archive ) {
				$items[] = array(
					'label' => $type->labels->name,
					'url'   => get_post_type_archive_link( $post->post_type ),
				);
			}
		}
		$items[] = array( 'label' => get_the_title( $post ) );
		return $items;
	}
}
