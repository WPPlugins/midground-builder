<?php
/**
 * Posts and dynamic data: post list / query, post title, content, featured
 * image, meta, comments and archive header.
 *
 * @package Midground
 */

use Midground\Media\Icons;
use Midground\Render\Context;
use Midground\Render\Renderer;

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'midground_query_args' ) ) :
/**
 * Build WP_Query args from a sanitized query prop.
 *
 * @param array   $q    Query.
 * @param Context $ctx  Context.
 * @param int     $page Page number.
 */
function midground_query_args( array $q, Context $ctx, int $page = 1 ): array {
	$args = array(
		'post_type'           => $q['postType'] ?? 'post',
		'posts_per_page'      => (int) ( $q['perPage'] ?? 6 ),
		'orderby'             => $q['orderBy'] ?? 'date',
		'order'               => $q['order'] ?? 'DESC',
		'post_status'         => 'publish',
		'ignore_sticky_posts' => empty( $q['stickyFirst'] ),
		'no_found_rows'       => false,
		'paged'               => max( 1, $page ),
	);
	if ( ! empty( $q['offset'] ) ) {
		$args['offset'] = (int) $q['offset'] + ( max( 1, $page ) - 1 ) * (int) $args['posts_per_page'];
	}
	if ( in_array( $args['orderby'], array( 'price', 'popularity', 'rating' ), true ) ) {
		$map = array(
			'price'      => '_price',
			'popularity' => 'total_sales',
			'rating'     => '_wc_average_rating',
		);
		$args['meta_key'] = $map[ $args['orderby'] ]; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		$args['orderby']  = 'meta_value_num';
	}
	if ( ! empty( $q['taxonomy'] ) && ! empty( $q['terms'] ) ) {
		$args['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
			array(
				'taxonomy' => $q['taxonomy'],
				'terms'    => $q['terms'],
			),
		);
	}
	if ( ! empty( $q['ids'] ) ) {
		$args['post__in'] = $q['ids'];
		$args['orderby']  = 'post__in';
	}
	if ( ! empty( $q['excludeCurrent'] ) && $ctx->post_id ) {
		$args['post__not_in'] = array( $ctx->post_id );
	}
	// Posts made in the same second (imports) must come in the same order every time,
	// so the live page and its static copy match.
	if ( is_string( $args['orderby'] ) && ! in_array( $args['orderby'], array( 'rand', 'post__in', 'none', 'ID' ), true ) ) {
		$args['orderby'] = array(
			$args['orderby'] => $args['order'],
			'ID'             => $args['order'],
		);
	}
	if ( 'related' === ( $q['source'] ?? '' ) && $ctx->post_id ) {
		$tax   = 'product' === $args['post_type'] ? 'product_cat' : 'category';
		$terms = wp_get_post_terms( $ctx->post_id, $tax, array( 'fields' => 'ids' ) );
		if ( $terms && ! is_wp_error( $terms ) ) {
			$args['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
				array(
					'taxonomy' => $tax,
					'terms'    => $terms,
				),
			);
		}
		$args['post__not_in'] = array( $ctx->post_id );
	}
	return apply_filters( 'midground/query_args', $args, $q, $ctx );
}
endif;

return array(
	array(
		'type'          => 'posts',
		'label'         => __( 'Post list', 'midground-builder' ),
		'category'      => 'dynamic',
		'icon'          => 'newspaper',
		'keywords'      => array( 'blog', 'news', 'query', 'archive', 'loop', 'innlegg', 'arkiv' ),
		'description'   => __( 'Latest posts, a chosen selection, or the posts of the archive being viewed.', 'midground-builder' ),
		'dynamic'       => true,
		'style'         => array( 'layout', 'spacing', 'size', 'typography', 'background', 'border', 'position', 'appearance' ),
		'style_targets' => array(
			'gap'         => ' .mg-posts__list',
			'gridColumns' => ' .mg-posts__list',
			'aspectRatio' => ' .mg-posts__media img',
			'radius'      => ' .mg-posts__item',
		),
		'props'         => array(
			'query'      => array(
				'type'    => 'query',
				'label'   => __( 'Which posts', 'midground-builder' ),
				'default' => array(
					'source'   => 'custom',
					'postType' => 'post',
					'perPage'  => 3,
					'orderBy'  => 'date',
					'order'    => 'DESC',
				),
			),
			'layout'     => array(
				'type'    => 'segmented',
				'label'   => __( 'Layout', 'midground-builder' ),
				'options' => array(
					'grid'    => __( 'Grid', 'midground-builder' ),
					'list'    => __( 'List', 'midground-builder' ),
					'compact' => __( 'Compact', 'midground-builder' ),
				),
				'default' => 'grid',
			),
			'image'      => array(
				'type'    => 'toggle',
				'label'   => __( 'Image', 'midground-builder' ),
				'default' => true,
			),
			'date'       => array(
				'type'    => 'toggle',
				'label'   => __( 'Date', 'midground-builder' ),
				'default' => true,
			),
			'category'   => array(
				'type'    => 'toggle',
				'label'   => __( 'Category', 'midground-builder' ),
				'default' => true,
			),
			'excerpt'    => array(
				'type'    => 'toggle',
				'label'   => __( 'Excerpt', 'midground-builder' ),
				'default' => true,
			),
			'author'     => array(
				'type'    => 'toggle',
				'label'   => __( 'Author', 'midground-builder' ),
				'default' => false,
			),
			'titleLevel' => array(
				'type'    => 'segmented',
				'label'   => __( 'Title level', 'midground-builder' ),
				'options' => array(
					'h2' => 'H2',
					'h3' => 'H3',
					'h4' => 'H4',
				),
				'default' => 'h3',
			),
			'pagination' => array(
				'type'    => 'toggle',
				'label'   => __( 'Pagination', 'midground-builder' ),
				'default' => false,
			),
			'empty'      => array(
				'type'    => 'text',
				'label'   => __( 'Message when nothing is found', 'midground-builder' ),
				'default' => __( 'Nothing here yet.', 'midground-builder' ),
			),
		),
		'preset'        => array(
			'style' => array(
				'base'   => array( 'gridColumns' => 3, 'aspectRatio' => '3/2' ),
				'tablet' => array( 'gridColumns' => 2 ),
				'mobile' => array( 'gridColumns' => 1 ),
			),
		),
		'render'        => static function ( array $node, array $props, Context $ctx, Renderer $r ): string {
			$q         = is_array( $props['query'] ?? null ) ? $props['query'] : array();
			$param     = 'mg-p-' . $node['id'];
			$is_main   = 'current' === ( $q['source'] ?? '' );
			$page      = $is_main ? max( 1, (int) get_query_var( 'paged' ) ) : max( 1, isset( $_GET[ $param ] ) ? absint( $_GET[ $param ] ) : 1 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( $is_main && ! wp_is_json_request() && did_action( 'wp' ) && ( is_archive() || is_home() || is_search() ) ) {
				global $wp_query;
				$query = $wp_query;
			} else {
				if ( $is_main ) {
					// Editor preview of an archive template: show recent posts of the type.
					$q['source'] = 'custom';
				}
				$query = new \WP_Query( midground_query_args( $q, $ctx, $page ) );
			}
			if ( ! $query->have_posts() ) {
				return $r->wrap( $node, $ctx, '<p class="mg-posts__empty">' . esc_html( (string) $props['empty'] ) . '</p>' );
			}
			$tag   = in_array( $props['titleLevel'], array( 'h2', 'h3', 'h4' ), true ) ? $props['titleLevel'] : 'h3';
			$items = '';
			foreach ( $query->posts as $p ) {
				$url   = get_permalink( $p );
				$title = get_the_title( $p );
				$item  = '<li class="mg-posts__item"><article class="mg-posts__card">';
				if ( ! empty( $props['image'] ) && 'compact' !== $props['layout'] && has_post_thumbnail( $p ) ) {
					$item .= '<div class="mg-posts__media">' . get_the_post_thumbnail( $p, 'midground-card', array( 'alt' => '', 'sizes' => '(max-width: 767px) 100vw, 33vw' ) ) . '</div>';
				}
				$item .= '<div class="mg-posts__body">';
				$meta  = array();
				if ( ! empty( $props['category'] ) ) {
					$tax   = 'product' === $p->post_type ? 'product_cat' : 'category';
					$terms = get_the_terms( $p, $tax );
					if ( $terms && ! is_wp_error( $terms ) ) {
						$meta[] = '<span class="mg-posts__cat">' . esc_html( $terms[0]->name ) . '</span>';
					}
				}
				if ( ! empty( $props['date'] ) ) {
					$meta[] = '<time datetime="' . esc_attr( get_the_date( DATE_W3C, $p ) ) . '">' . esc_html( get_the_date( '', $p ) ) . '</time>';
				}
				if ( ! empty( $props['author'] ) ) {
					$meta[] = '<span>' . esc_html( get_the_author_meta( 'display_name', (int) $p->post_author ) ) . '</span>';
				}
				if ( $meta ) {
					$item .= '<p class="mg-posts__meta">' . implode( '<span aria-hidden="true"> · </span>', $meta ) . '</p>';
				}
				$item .= '<' . $tag . ' class="mg-posts__title"><a href="' . esc_url( $url ) . '">' . esc_html( $title ) . '</a></' . $tag . '>';
				if ( ! empty( $props['excerpt'] ) && 'compact' !== $props['layout'] ) {
					$excerpt = has_excerpt( $p ) ? get_the_excerpt( $p ) : wp_trim_words( wp_strip_all_tags( strip_shortcodes( excerpt_remove_blocks( $p->post_content ) ) ), 24 );
					$item   .= '<p class="mg-posts__excerpt">' . esc_html( $excerpt ) . '</p>';
				}
				$item  .= '</div></article></li>';
				$items .= $item;
			}
			$html = '<ul class="mg-posts__list" role="list">' . $items . '</ul>';
			if ( ! empty( $props['pagination'] ) && $query->max_num_pages > 1 ) {
				$links = paginate_links(
					array(
						'base'      => $is_main ? str_replace( 999999999, '%#%', esc_url( get_pagenum_link( 999999999 ) ) ) : esc_url( add_query_arg( $param, '%#%' ) ),
						'format'    => '',
						'current'   => $page,
						'total'     => (int) $query->max_num_pages,
						'type'      => 'list',
						'prev_text' => __( 'Previous', 'midground-builder' ),
						'next_text' => __( 'Next', 'midground-builder' ),
					)
				);
				$html .= '<nav class="mg-posts__pages" aria-label="' . esc_attr__( 'Pages', 'midground-builder' ) . '">' . $links . '</nav>';
			}
			return $r->wrap( $node, $ctx, $html, array( 'class' => 'mg-posts--' . $props['layout'] ) );
		},
	),

	array(
		'type'        => 'post-title',
		'label'       => __( 'Post title', 'midground-builder' ),
		'category'    => 'dynamic',
		'icon'        => 'heading',
		'keywords'    => array( 'title', 'headline', 'template', 'tittel' ),
		'description' => __( 'The title of the post or page being shown (for templates).', 'midground-builder' ),
		'dynamic'     => true,
		'style'       => array( 'typography', 'spacing', 'size', 'background', 'border', 'position', 'appearance' ),
		'props'       => array(
			'level' => array(
				'type'    => 'segmented',
				'label'   => __( 'Level', 'midground-builder' ),
				'options' => array(
					'h1' => 'H1',
					'h2' => 'H2',
					'h3' => 'H3',
					'p'  => 'P',
				),
				'default' => 'h1',
			),
			'link'  => array(
				'type'    => 'toggle',
				'label'   => __( 'Link to the post', 'midground-builder' ),
				'default' => false,
			),
		),
		'render'      => static function ( array $node, array $props, Context $ctx, Renderer $r ): string {
			$title = $ctx->post_id ? get_the_title( $ctx->post_id ) : '';
			if ( is_archive() && ! $ctx->post_id ) {
				$title = wp_strip_all_tags( get_the_archive_title() );
			}
			if ( '' === $title && ! $ctx->is_editor() ) {
				return '';
			}
			$text = esc_html( '' !== $title ? $title : __( 'Post title', 'midground-builder' ) );
			if ( ! empty( $props['link'] ) && $ctx->post_id ) {
				$text = '<a href="' . esc_url( get_permalink( $ctx->post_id ) ) . '">' . $text . '</a>';
			}
			return $r->wrap( $node, $ctx, $text, array( 'tag' => $props['level'], 'class' => 'mg-heading mg-heading--' . $props['level'] ) );
		},
	),

	array(
		'type'        => 'post-content',
		'label'       => __( 'Post content', 'midground-builder' ),
		'category'    => 'dynamic',
		'icon'        => 'file-text',
		'keywords'    => array( 'body', 'article', 'template', 'innhold' ),
		'description' => __( 'The content of the post or page being shown (for templates).', 'midground-builder' ),
		'dynamic'     => true,
		'style'       => array( 'typography', 'spacing', 'size', 'background', 'border', 'position', 'appearance' ),
		'props'       => array(
			'width' => array(
				'type'    => 'segmented',
				'label'   => __( 'Width', 'midground-builder' ),
				'options' => array(
					'narrow' => __( 'Reading width', 'midground-builder' ),
					'full'   => __( 'Full', 'midground-builder' ),
				),
				'default' => 'narrow',
			),
		),
		'render'      => static function ( array $node, array $props, Context $ctx, Renderer $r ): string {
			$post = $ctx->post_id ? get_post( $ctx->post_id ) : null;
			if ( ! $post || $ctx->doc_id === $ctx->post_id ) {
				return $ctx->is_editor() ? $r->editor_notice( $node, __( 'Post content appears here when this template is used. Use it in single post and page templates.', 'midground-builder' ) ) : '';
			}
			static $depth = 0;
			if ( $depth > 1 ) {
				return '';
			}
			++$depth;
			$GLOBALS['post'] = $post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			setup_postdata( $post );
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core filter.
			$content = apply_filters( 'the_content', get_the_content( null, false, $post ) );
			$content = str_replace( ']]>', ']]&gt;', $content );
			--$depth;
			$links = wp_link_pages(
				array(
					'before' => '<nav class="mg-page-links" aria-label="' . esc_attr__( 'Page', 'midground-builder' ) . '">',
					'after'  => '</nav>',
					'echo'   => 0,
				)
			);
			return $r->wrap( $node, $ctx, $content . $links, array( 'class' => 'mg-post-content--' . $props['width'] . ' entry-content' ) );
		},
	),

	array(
		'type'          => 'featured-image',
		'label'         => __( 'Featured image', 'midground-builder' ),
		'category'      => 'dynamic',
		'icon'          => 'image',
		'keywords'      => array( 'thumbnail', 'post image', 'template' ),
		'description'   => __( 'The featured image of the post being shown.', 'midground-builder' ),
		'dynamic'       => true,
		'tag'           => 'figure',
		'style'         => array( 'size', 'spacing', 'border', 'position', 'appearance' ),
		'style_targets' => array(
			'radius'      => ' img',
			'aspectRatio' => ' img',
			'objectFit'   => ' img',
		),
		'props'         => array(
			'fallback' => array(
				'type'  => 'media',
				'label' => __( 'Image when the post has none', 'midground-builder' ),
			),
			'caption'  => array(
				'type'    => 'toggle',
				'label'   => __( 'Show caption', 'midground-builder' ),
				'default' => false,
			),
			'priority' => array(
				'type'    => 'toggle',
				'label'   => __( 'Load first (top of page)', 'midground-builder' ),
				'default' => true,
			),
		),
		'render'        => static function ( array $node, array $props, Context $ctx, Renderer $r ): string {
			$id    = $ctx->post_id ? (int) get_post_thumbnail_id( $ctx->post_id ) : 0;
			$media = $id ? \Midground\Render\Dynamic::media_from_attachment( $id ) : ( is_array( $props['fallback'] ?? null ) ? $props['fallback'] : null );
			if ( ! $media ) {
				return $ctx->is_editor() ? $r->wrap( $node, $ctx, '<div class="mg-placeholder"><span>' . esc_html__( 'Featured image', 'midground-builder' ) . '</span></div>' ) : '';
			}
			$img = Renderer::image(
				$media,
				array(
					'size'          => 'midground-wide',
					'loading'       => ! empty( $props['priority'] ) ? 'eager' : null,
					'fetchpriority' => ! empty( $props['priority'] ) ? 'high' : null,
					'sizes'         => '(max-width: 1240px) 100vw, 1240px',
				)
			);
			if ( ! empty( $props['caption'] ) && $id ) {
				$cap = wp_get_attachment_caption( $id );
				if ( $cap ) {
					$img .= '<figcaption>' . esc_html( $cap ) . '</figcaption>';
				}
			}
			return $r->wrap( $node, $ctx, $img, array( 'tag' => 'figure', 'class' => 'mg-image' ) );
		},
	),

	array(
		'type'        => 'post-meta',
		'label'       => __( 'Post info', 'midground-builder' ),
		'category'    => 'dynamic',
		'icon'        => 'info',
		'keywords'    => array( 'date', 'author', 'categories', 'tags', 'meta', 'reading time' ),
		'description' => __( 'Date, author, categories and more for the post being shown.', 'midground-builder' ),
		'dynamic'     => true,
		'style'       => array( 'typography', 'spacing', 'size', 'background', 'border', 'position', 'appearance' ),
		'props'       => array(
			'items'     => array(
				'type'       => 'repeater',
				'label'      => __( 'Show', 'midground-builder' ),
				'titleField' => 'field',
				'fields'     => array(
					'field'  => array(
						'type'    => 'select',
						'label'   => __( 'Field', 'midground-builder' ),
						'options' => array(
							'date'     => __( 'Published', 'midground-builder' ),
							'modified' => __( 'Updated', 'midground-builder' ),
							'author'   => __( 'Author', 'midground-builder' ),
							'terms'    => __( 'Categories / terms', 'midground-builder' ),
							'tags'     => __( 'Tags', 'midground-builder' ),
							'comments' => __( 'Comment count', 'midground-builder' ),
							'reading'  => __( 'Reading time', 'midground-builder' ),
						),
						'default' => 'date',
					),
					'prefix' => array(
						'type'  => 'text',
						'label' => __( 'Text before', 'midground-builder' ),
					),
					'icon'   => array(
						'type'  => 'icon',
						'label' => __( 'Icon', 'midground-builder' ),
					),
				),
				'default'    => array(
					array(
						'_id'   => 'pmet0001',
						'field' => 'date',
					),
					array(
						'_id'   => 'pmet0002',
						'field' => 'reading',
					),
					array(
						'_id'   => 'pmet0003',
						'field' => 'terms',
					),
				),
			),
			'separator' => array(
				'type'    => 'text',
				'label'   => __( 'Separator', 'midground-builder' ),
				'default' => '·',
			),
		),
		'render'      => static function ( array $node, array $props, Context $ctx, Renderer $r ): string {
			$p = $ctx->post_id ? get_post( $ctx->post_id ) : null;
			if ( ! $p ) {
				return $ctx->is_editor() ? $r->editor_notice( $node, __( 'Post info appears here when this template is used.', 'midground-builder' ) ) : '';
			}
			$dyn   = \Midground\Plugin::dynamic();
			$parts = array();
			foreach ( (array) $props['items'] as $it ) {
				$field = $it['field'] ?? 'date';
				switch ( $field ) {
					case 'date':
						$v = '<time datetime="' . esc_attr( get_the_date( DATE_W3C, $p ) ) . '">' . esc_html( get_the_date( '', $p ) ) . '</time>';
						break;
					case 'modified':
						$v = '<time datetime="' . esc_attr( get_the_modified_date( DATE_W3C, $p ) ) . '">' . esc_html( get_the_modified_date( '', $p ) ) . '</time>';
						break;
					case 'author':
						$v = '<a href="' . esc_url( get_author_posts_url( (int) $p->post_author ) ) . '">' . esc_html( get_the_author_meta( 'display_name', (int) $p->post_author ) ) . '</a>';
						break;
					case 'terms':
						$v = (string) $dyn->resolve( array( 'dyn' => 'post.terms' ), $ctx );
						$v = wp_kses_post( $v );
						break;
					case 'tags':
						$list = get_the_term_list( $p, 'product' === $p->post_type ? 'product_tag' : 'post_tag', '', ', ' );
						$v    = is_wp_error( $list ) ? '' : wp_kses_post( (string) $list );
						break;
					case 'comments':
						$v = esc_html( (string) $dyn->resolve( array( 'dyn' => 'post.comments' ), $ctx ) );
						break;
					case 'reading':
						$v = esc_html( (string) $dyn->resolve( array( 'dyn' => 'post.reading_time' ), $ctx ) );
						break;
					default:
						$v = '';
				}
				if ( '' === trim( wp_strip_all_tags( $v ) ) ) {
					continue;
				}
				$icon    = ! empty( $it['icon'] ) ? Icons::svg( (string) $it['icon'] ) : '';
				$prefix  = ! empty( $it['prefix'] ) ? '<span class="mg-meta__prefix">' . esc_html( $it['prefix'] ) . '</span> ' : '';
				$parts[] = '<span class="mg-meta__item">' . $icon . $prefix . $v . '</span>';
			}
			$sep = '<span class="mg-meta__sep" aria-hidden="true">' . esc_html( (string) $props['separator'] ) . '</span>';
			return $r->wrap( $node, $ctx, implode( $sep, $parts ), array( 'tag' => 'p' ) );
		},
	),

	array(
		'type'        => 'comments',
		'label'       => __( 'Comments', 'midground-builder' ),
		'category'    => 'dynamic',
		'icon'        => 'message-square',
		'keywords'    => array( 'discussion', 'replies', 'kommentarer' ),
		'description' => __( 'Comments and the comment form of the post being shown.', 'midground-builder' ),
		'dynamic'     => true,
		'style'       => array( 'typography', 'spacing', 'size', 'background', 'border', 'position', 'appearance' ),
		'props'       => array(),
		'render'      => static function ( array $node, array $props, Context $ctx, Renderer $r ): string {
			$p = $ctx->post_id ? get_post( $ctx->post_id ) : null;
			if ( ! $p ) {
				return $ctx->is_editor() ? $r->editor_notice( $node, __( 'Comments appear here when this template is used.', 'midground-builder' ) ) : '';
			}
			if ( ! comments_open( $p ) && ! get_comments_number( $p ) ) {
				return $ctx->is_editor() ? $r->editor_notice( $node, __( 'Comments are closed for this post.', 'midground-builder' ), 'empty' ) : '';
			}
			if ( $ctx->is_editor() || ! is_singular() ) {
				$list = wp_list_comments(
					array(
						'echo'        => false,
						'style'       => 'ol',
						'avatar_size' => 40,
					),
					get_comments(
						array(
							'post_id' => $p->ID,
							'status'  => 'approve',
							'number'  => 5,
						)
					)
				);
				/* translators: %d: number of comments */
				$title = '<h2 class="comments-title">' . esc_html( sprintf( _n( '%d response', '%d responses', (int) get_comments_number( $p ), 'midground-builder' ), (int) get_comments_number( $p ) ) ) . '</h2>';
				return $r->wrap( $node, $ctx, $title . '<ol class="comment-list">' . $list . '</ol><p class="mg-editor-hint">' . esc_html__( 'The comment form is shown on the published page.', 'midground-builder' ) . '</p>' );
			}
			ob_start();
			comments_template();
			return $r->wrap( $node, $ctx, (string) ob_get_clean() );
		},
	),

);
