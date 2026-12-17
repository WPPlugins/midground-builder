<?php
/**
 * Converts existing content into a Midground document, without touching the
 * original: the conversion is returned as a preview, the editor shows it,
 * and the original post_content is stored (Storage::store_original) on the
 * first save so it can be restored later.
 *
 * Fully converted: paragraphs, headings, lists, quotes, pull quotes, images,
 * galleries, buttons, columns, groups/rows/stacks, cover, media & text,
 * separators, spacers, video files, YouTube/Vimeo embeds, tables, code,
 * preformatted text, details, search and shortcodes; and the same content
 * written in the classic editor. Everything else (other blocks, third-party
 * blocks, reusable blocks, custom HTML for users without that capability)
 * is kept as a "Kept content" element that WordPress renders exactly as
 * before.
 *
 * @package Midground
 */

namespace Midground\Import;

use Midground\Core\Ids;
use Midground\Model\Document;
use Midground\Plugin;
use WP_REST_Request;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Importer.
 */
final class Importer {

	/**
	 * Report counters.
	 *
	 * @var array
	 */
	private array $converted = array();

	/**
	 * Kept blocks by name.
	 *
	 * @var array
	 */
	private array $kept = array();

	/**
	 * Warnings.
	 *
	 * @var string[]
	 */
	private array $warnings = array();

	/**
	 * Hooks.
	 */
	public function hooks(): void {
		add_action( 'midground/rest_routes', array( $this, 'routes' ) );
	}

	/**
	 * REST routes.
	 */
	public function routes(): void {
		$perm = static function ( WP_REST_Request $r ) {
			$id = (int) $r['id'];
			return $id && get_post( $id ) && current_user_can( 'edit_post', $id );
		};
		register_rest_route(
			\Midground\Rest\Rest::NS,
			'/import/(?P<id>\d+)/preview',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'rest_preview' ),
				'permission_callback' => $perm,
				'args'                => array(
					'mode' => array(
						'type'    => 'string',
						'enum'    => array( 'convert', 'keep' ),
						'default' => 'convert',
					),
				),
			)
		);
		register_rest_route(
			\Midground\Rest\Rest::NS,
			'/import/(?P<id>\d+)/restore',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'rest_restore' ),
				'permission_callback' => $perm,
			)
		);
	}

	/**
	 * Content to import: the original (if stored) or the current content when it is not a Midground snapshot.
	 *
	 * @param int $post_id Post.
	 */
	public function source_content( int $post_id ): string {
		$content = (string) get_post_field( 'post_content', $post_id );
		if ( str_contains( $content, '<!-- wp:midground/document' ) ) {
			// Edited outside Midground after a save: import what is around/replacing the snapshot.
			$blocks = array_filter(
				parse_blocks( $content ),
				static fn( $b ) => 'midground/document' !== $b['blockName'] && ( $b['blockName'] || '' !== trim( $b['innerHTML'] ) )
			);
			if ( $blocks ) {
				return serialize_blocks( array_values( $blocks ) );
			}
			$original = Plugin::storage()->get_original( $post_id );
			return $original ? (string) $original['content'] : '';
		}
		return $content;
	}

	/**
	 * REST: conversion preview.
	 *
	 * @param WP_REST_Request $r Request.
	 */
	public function rest_preview( WP_REST_Request $r ): \WP_REST_Response {
		$id      = (int) $r['id'];
		$content = $this->source_content( $id );
		$result  = 'keep' === $r['mode'] ? $this->keep_all( $content ) : $this->convert( $content );
		$result['doc'] = Document::export( $result['doc'] );
		return rest_ensure_response( $result );
	}

	/**
	 * REST: restore the original content.
	 *
	 * @param WP_REST_Request $r Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function rest_restore( WP_REST_Request $r ) {
		$result = Plugin::storage()->restore_original( (int) $r['id'] );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return rest_ensure_response( array( 'restored' => true ) );
	}

	/**
	 * Keep everything as one compatibility element.
	 *
	 * @param string $content Content.
	 */
	public function keep_all( string $content ): array {
		$node = $this->compat( $content, has_blocks( $content ) ? 'blocks' : 'classic', __( 'Original content', 'midground-builder' ) );
		$doc  = Document::normalize(
			array( 'content' => array( $this->section( array( $node ), 'narrow' ) ) ),
			array(
				'unfiltered' => true,
				'trusted'    => true,
			)
		)['doc'];
		return array(
			'doc'    => $doc,
			'report' => array(
				'source'    => has_blocks( $content ) ? 'blocks' : 'classic',
				'converted' => array(),
				'kept'      => array(
					array(
						'label' => __( 'All original content', 'midground-builder' ),
						'count' => 1,
					),
				),
				'warnings'  => array(),
			),
		);
	}

	/**
	 * Convert content to a document with a report.
	 *
	 * @param string $content Post content.
	 */
	public function convert( string $content ): array {
		$this->converted = array();
		$this->kept      = array();
		$this->warnings  = array();
		$is_blocks       = has_blocks( $content );

		$nodes = $is_blocks ? $this->blocks( parse_blocks( $content ) ) : $this->classic( $content );
		$nodes = $this->arrange( $nodes );

		$doc = Document::normalize(
			array( 'content' => $nodes ),
			array( 'unfiltered' => current_user_can( 'unfiltered_html' ) )
		)['doc'];

		$labels    = self::labels();
		$converted = array();
		foreach ( $this->converted as $type => $count ) {
			$converted[] = array(
				'label' => $labels[ $type ] ?? $type,
				'count' => $count,
			);
		}
		$kept = array();
		foreach ( $this->kept as $name => $count ) {
			$kept[] = array(
				'label' => $name,
				'count' => $count,
			);
		}
		return array(
			'doc'    => $doc,
			'report' => array(
				'source'    => $is_blocks ? 'blocks' : 'classic',
				'converted' => $converted,
				'kept'      => $kept,
				'warnings'  => array_values( array_unique( $this->warnings ) ),
			),
		);
	}

	/**
	 * Labels for the report.
	 */
	private static function labels(): array {
		return array(
			'heading'   => __( 'Headings', 'midground-builder' ),
			'text'      => __( 'Text blocks (paragraphs, lists, tables)', 'midground-builder' ),
			'image'     => __( 'Images', 'midground-builder' ),
			'gallery'   => __( 'Galleries', 'midground-builder' ),
			'button'    => __( 'Buttons', 'midground-builder' ),
			'quote'     => __( 'Quotes', 'midground-builder' ),
			'columns'   => __( 'Column layouts', 'midground-builder' ),
			'container' => __( 'Groups', 'midground-builder' ),
			'stack'     => __( 'Rows and stacks', 'midground-builder' ),
			'hero'      => __( 'Cover blocks', 'midground-builder' ),
			'divider'   => __( 'Separators', 'midground-builder' ),
			'spacer'    => __( 'Spacers', 'midground-builder' ),
			'video'     => __( 'Videos', 'midground-builder' ),
			'accordion' => __( 'Details blocks', 'midground-builder' ),
			'search'    => __( 'Search forms', 'midground-builder' ),
			'shortcode' => __( 'Shortcodes', 'midground-builder' ),
			'html'      => __( 'Custom HTML blocks', 'midground-builder' ),
		);
	}

	/**
	 * Count a converted element.
	 *
	 * @param string $type Type.
	 */
	private function count( string $type ): void {
		$this->converted[ $type ] = ( $this->converted[ $type ] ?? 0 ) + 1;
	}

	/**
	 * A node with a fresh id.
	 *
	 * @param string $type     Type.
	 * @param array  $props    Props.
	 * @param array  $children Children (null = none).
	 * @param array  $style    Style.
	 */
	private function node( string $type, array $props = array(), ?array $children = null, array $style = array() ): array {
		$node = array(
			'id'    => Ids::generate(),
			'type'  => $type,
			'props' => $props,
		);
		if ( null !== $children ) {
			$node['children'] = $children;
		}
		if ( $style ) {
			$node['style'] = array( 'base' => $style );
		}
		return $node;
	}

	/**
	 * Compatibility element.
	 *
	 * @param string $markup Markup.
	 * @param string $source blocks|classic|shortcode.
	 * @param string $label  Label.
	 */
	private function compat( string $markup, string $source, string $label ): array {
		$this->kept[ $label ] = ( $this->kept[ $label ] ?? 0 ) + 1;
		return $this->node(
			'compat',
			array(
				'markup' => $markup,
				'source' => $source,
				'label'  => $label,
			)
		);
	}

	/**
	 * Section wrapper.
	 *
	 * @param array  $children Children.
	 * @param string $width    narrow|contained|full.
	 */
	private function section( array $children, string $width = 'narrow' ): array {
		return $this->node(
			'section',
			array( 'width' => $width ),
			$children,
			array(
				'paddingTop'    => 'var(--mg-s-7)',
				'paddingBottom' => 'var(--mg-s-7)',
			)
		);
	}

	/**
	 * Top level: content runs go into reading-width sections; full-width parts stand alone.
	 *
	 * @param array $nodes Nodes.
	 */
	private function arrange( array $nodes ): array {
		$out = array();
		$run = array();
		$flush = function () use ( &$run, &$out ) {
			if ( $run ) {
				$out[] = $this->section( $run, 'narrow' );
				$run   = array();
			}
		};
		foreach ( $nodes as $n ) {
			if ( in_array( $n['type'], array( 'hero', 'section' ), true ) || ! empty( $n['_wide'] ) ) {
				$flush();
				unset( $n['_wide'] );
				$out[] = in_array( $n['type'], array( 'hero', 'section' ), true ) ? $n : $this->section( array( $n ), 'contained' );
				continue;
			}
			$run[] = $n;
		}
		$flush();
		return $out;
	}

	/**
	 * Inner HTML of the first element matching a tag in markup.
	 *
	 * @param string $html HTML.
	 * @param string $tag  Tag regex.
	 */
	private static function inner( string $html, string $tag ): string {
		if ( preg_match( '#<(' . $tag . ')\b[^>]*>(.*?)</\1>#is', $html, $m ) ) {
			return trim( $m[2] );
		}
		return trim( $html );
	}

	/**
	 * Keep only inline formatting.
	 *
	 * @param string $html HTML.
	 */
	private static function inline( string $html ): string {
		return trim( \Midground\Model\Props::inline( $html ) );
	}

	/**
	 * Text alignment attribute to style.
	 *
	 * @param array $attrs Block attrs.
	 */
	private static function align_style( array $attrs ): array {
		$align = $attrs['textAlign'] ?? ( $attrs['align'] ?? null );
		return in_array( $align, array( 'left', 'center', 'right' ), true ) ? array( 'textAlign' => $align ) : array();
	}

	/**
	 * Convert a list of parsed blocks.
	 *
	 * @param array $blocks Parsed blocks.
	 */
	private function blocks( array $blocks ): array {
		$nodes = array();
		$flow  = array();
		$flush = function () use ( &$flow, &$nodes ) {
			if ( $flow ) {
				$nodes[] = $this->node( 'text', array( 'content' => implode( "\n", $flow ) ) );
				$this->count( 'text' );
				$flow = array();
			}
		};
		foreach ( $blocks as $block ) {
			$name = $block['blockName'];
			if ( null === $name ) {
				// Whitespace between blocks, or stray HTML.
				if ( '' !== trim( wp_strip_all_tags( $block['innerHTML'] ) ) ) {
					$flush();
					$nodes = array_merge( $nodes, $this->classic( $block['innerHTML'] ) );
				}
				continue;
			}
			// Paragraphs and lists become one flowing text element.
			if ( in_array( $name, array( 'core/paragraph', 'core/list' ), true ) && empty( $block['attrs']['className'] ) ) {
				$html = trim( render_block( $block ) );
				if ( '' !== $html ) {
					$flow[] = $html;
				}
				continue;
			}
			$flush();
			$converted = $this->block( $block );
			foreach ( $converted as $n ) {
				$nodes[] = $n;
			}
		}
		$flush();
		return $nodes;
	}

	/**
	 * Convert one block to zero or more nodes.
	 *
	 * @param array $block Parsed block.
	 */
	private function block( array $block ): array {
		$name  = (string) $block['blockName'];
		$attrs = (array) $block['attrs'];
		$html  = (string) $block['innerHTML'];

		switch ( $name ) {
			case 'core/paragraph':
			case 'core/list':
			case 'core/table':
			case 'core/code':
			case 'core/preformatted':
			case 'core/verse':
				$this->count( 'text' );
				return array( $this->node( 'text', array( 'content' => trim( render_block( $block ) ) ), null, self::align_style( $attrs ) ) );

			case 'core/heading':
				$this->count( 'heading' );
				$level = 'h' . max( 1, min( 6, (int) ( $attrs['level'] ?? 2 ) ) );
				return array( $this->node( 'heading', array( 'text' => self::inline( self::inner( $html, 'h[1-6]' ) ), 'level' => $level ), null, self::align_style( $attrs ) ) );

			case 'core/quote':
			case 'core/pullquote':
				$cite = '';
				if ( preg_match( '#<cite[^>]*>(.*?)</cite>#is', $html, $m ) ) {
					$cite = wp_strip_all_tags( $m[1] );
				}
				$paras = array();
				if ( ! empty( $block['innerBlocks'] ) ) {
					foreach ( $block['innerBlocks'] as $inner ) {
						$paras[] = self::inline( self::inner( (string) $inner['innerHTML'], 'p' ) );
					}
				} elseif ( preg_match_all( '#<p[^>]*>(.*?)</p>#is', $html, $mm ) ) {
					$paras = array_map( array( self::class, 'inline' ), $mm[1] );
				}
				$paras = array_filter( $paras );
				if ( count( $paras ) > 1 ) {
					// Long quotes keep their paragraphs as rich text.
					$this->count( 'text' );
					return array( $this->node( 'text', array( 'content' => '<blockquote>' . implode( '', array_map( fn( $p ) => '<p>' . $p . '</p>', $paras ) ) . ( $cite ? '<cite>' . esc_html( $cite ) . '</cite>' : '' ) . '</blockquote>' ) ) );
				}
				$this->count( 'quote' );
				return array(
					$this->node(
						'quote',
						array(
							'quote' => $paras ? reset( $paras ) : '',
							'name'  => $cite,
							'role'  => '',
							'look'  => 'core/pullquote' === $name ? 'large' : 'rule',
						)
					),
				);

			case 'core/image':
				$this->count( 'image' );
				return array( $this->image_from_html( $html, $attrs ) );

			case 'core/gallery':
				$images = array();
				foreach ( (array) $block['innerBlocks'] as $inner ) {
					if ( 'core/image' === $inner['blockName'] ) {
						$img = $this->image_from_html( (string) $inner['innerHTML'], (array) $inner['attrs'] );
						if ( ! empty( $img['props']['image'] ) ) {
							$images[] = $img['props']['image'];
						}
					}
				}
				if ( ! $images && ! empty( $attrs['ids'] ) ) {
					foreach ( (array) $attrs['ids'] as $aid ) {
						$media = \Midground\Render\Dynamic::media_from_attachment( (int) $aid );
						if ( $media ) {
							$images[] = $media;
						}
					}
				}
				$this->count( 'gallery' );
				$cols = (int) ( $attrs['columns'] ?? 3 );
				return array(
					array_merge(
						$this->node( 'gallery', array( 'images' => $images, 'lightbox' => true ) ),
						array( 'style' => array( 'base' => array( 'gridColumns' => max( 1, min( 8, $cols ) ) ), 'mobile' => array( 'gridColumns' => 2 ) ) )
					),
				);

			case 'core/buttons':
				$buttons = array();
				foreach ( (array) $block['innerBlocks'] as $inner ) {
					$buttons = array_merge( $buttons, $this->block( $inner ) );
				}
				$this->count( 'stack' );
				return array( $this->node( 'stack', array( 'direction' => 'horizontal', 'wrap' => true ), $buttons ) );

			case 'core/button':
				$this->count( 'button' );
				$url = '';
				if ( preg_match( '#href="([^"]*)"#i', $html, $m ) ) {
					$url = html_entity_decode( $m[1] );
				}
				$new_tab = (bool) preg_match( '#target="_blank"#i', $html );
				$outline = str_contains( (string) ( $attrs['className'] ?? '' ), 'is-style-outline' );
				return array(
					$this->node(
						'button',
						array(
							'text'    => self::inline( wp_strip_all_tags( self::inner( $html, 'a|button' ), '<strong><em><b><i>' ) ),
							'link'    => array_filter(
								array(
									'url'    => $url,
									'newTab' => $new_tab ?: null,
								)
							),
							'variant' => $outline ? 'outline' : 'solid',
						)
					),
				);

			case 'core/columns':
				$cols   = array();
				$widths = array();
				foreach ( (array) $block['innerBlocks'] as $inner ) {
					if ( 'core/column' !== $inner['blockName'] ) {
						continue;
					}
					$widths[] = isset( $inner['attrs']['width'] ) ? (float) $inner['attrs']['width'] : 0;
					$cols[]   = $this->node( 'column', array(), $this->blocks( (array) $inner['innerBlocks'] ) );
				}
				$this->count( 'columns' );
				$node          = $this->node( 'columns', array(), $cols );
				$node['style'] = array(
					'base'   => array( 'columnsLayout' => self::columns_layout( $widths ) ),
					'mobile' => array( 'columnsLayout' => '1fr' ),
				);
				$node['_wide'] = in_array( $attrs['align'] ?? '', array( 'wide', 'full' ), true );
				return array( $node );

			case 'core/group':
				$children = $this->blocks( (array) $block['innerBlocks'] );
				$layout   = (array) ( $attrs['layout'] ?? array() );
				$style    = array();
				if ( ! empty( $attrs['style']['color']['background'] ) ) {
					$c = \Midground\Core\Css::color( (string) $attrs['style']['color']['background'] );
					if ( $c ) {
						$style['bgColor'] = $c;
					}
				}
				if ( 'flex' === ( $layout['type'] ?? '' ) ) {
					$this->count( 'stack' );
					$node = $this->node( 'stack', array( 'direction' => ( 'vertical' === ( $layout['orientation'] ?? '' ) ) ? 'vertical' : 'horizontal', 'wrap' => 'nowrap' !== ( $layout['flexWrap'] ?? '' ) ), $children, $style );
				} elseif ( 'grid' === ( $layout['type'] ?? '' ) ) {
					$this->count( 'container' );
					$node          = $this->node( 'grid', array(), $children, $style );
					$node['style'] = array(
						'base'   => array_merge( $style, array( 'gridColumns' => max( 1, min( 12, (int) ( $layout['columnCount'] ?? 3 ) ) ) ) ),
						'mobile' => array( 'gridColumns' => 1 ),
					);
				} else {
					$this->count( 'container' );
					$node = $this->node( 'container', array(), $children, $style );
				}
				if ( 'full' === ( $attrs['align'] ?? '' ) ) {
					$this->count( 'container' );
					return array( $this->node( 'section', array( 'width' => 'contained' ), array( $node ), array_merge( $style, array( 'paddingTop' => 'var(--mg-s-7)', 'paddingBottom' => 'var(--mg-s-7)' ) ) ) );
				}
				$node['_wide'] = 'wide' === ( $attrs['align'] ?? '' );
				return array( $node );

			case 'core/cover':
				$this->count( 'hero' );
				$media = null;
				if ( ! empty( $attrs['id'] ) ) {
					$media = \Midground\Render\Dynamic::media_from_attachment( (int) $attrs['id'] );
				} elseif ( ! empty( $attrs['url'] ) ) {
					$media = array( 'url' => (string) $attrs['url'] );
				}
				$hero = $this->node(
					'hero',
					array(
						'height'  => ! empty( $attrs['minHeight'] ) && (int) $attrs['minHeight'] >= 600 ? 'tall' : 'auto',
						'align'   => 'center',
						'valign'  => 'center',
						'media'   => $media,
						'overlay' => max( 0, min( 90, (int) ( $attrs['dimRatio'] ?? 50 ) ) ),
						'depth'   => 0,
					),
					$this->blocks( (array) $block['innerBlocks'] ),
					array(
						'paddingTop'    => 'var(--mg-s-8)',
						'paddingBottom' => 'var(--mg-s-8)',
					)
				);
				return array( $hero );

			case 'core/media-text':
				$this->count( 'columns' );
				$image = null;
				if ( ! empty( $attrs['mediaId'] ) ) {
					$image = \Midground\Render\Dynamic::media_from_attachment( (int) $attrs['mediaId'] );
				}
				$img_col  = $this->node( 'column', array(), $image ? array( $this->node( 'image', array( 'image' => $image ) ) ) : array() );
				$text_col = $this->node( 'column', array(), $this->blocks( (array) $block['innerBlocks'] ) );
				$right    = 'right' === ( $attrs['mediaPosition'] ?? 'left' );
				$node     = $this->node( 'columns', array(), $right ? array( $text_col, $img_col ) : array( $img_col, $text_col ) );
				$node['style'] = array(
					'base'   => array(
						'columnsLayout' => '1fr 1fr',
						'alignItems'    => 'center',
					),
					'mobile' => array( 'columnsLayout' => '1fr' ),
				);
				return array( $node );

			case 'core/separator':
				$this->count( 'divider' );
				return array( $this->node( 'divider', array( 'look' => 'solid' ) ) );

			case 'core/spacer':
				$this->count( 'spacer' );
				$height = (string) ( $attrs['height'] ?? '48px' );
				$node   = $this->node( 'spacer' );
				$len    = \Midground\Core\Css::length( is_numeric( $height ) ? $height . 'px' : $height );
				if ( $len ) {
					$node['style'] = array( 'base' => array( 'height' => $len ) );
				}
				return array( $node );

			case 'core/video':
				$this->count( 'video' );
				$file = null;
				if ( ! empty( $attrs['id'] ) ) {
					$file = array(
						'id'  => (int) $attrs['id'],
						'url' => (string) wp_get_attachment_url( (int) $attrs['id'] ),
					);
				} elseif ( preg_match( '#src="([^"]+)"#i', $html, $m ) ) {
					$file = array( 'url' => $m[1] );
				}
				return array( $this->node( 'video', array( 'source' => 'file', 'file' => $file, 'controls' => true ) ) );

			case 'core/embed':
				$url      = (string) ( $attrs['url'] ?? '' );
				$provider = (string) ( $attrs['providerNameSlug'] ?? '' );
				if ( in_array( $provider, array( 'youtube', 'vimeo' ), true ) || preg_match( '~youtu(\.be|be\.com)|vimeo\.com~', $url ) ) {
					$this->count( 'video' );
					$source = str_contains( $url, 'vimeo' ) ? 'vimeo' : 'youtube';
					return array( $this->node( 'video', array( 'source' => $source, 'url' => $url, 'title' => __( 'Video', 'midground-builder' ) ) ) );
				}
				return array( $this->compat( serialize_block( $block ), 'blocks', sprintf( /* translators: %s: provider */ __( 'Embed (%s)', 'midground-builder' ), $provider ? $provider : 'embed' ) ) );

			case 'core/details':
				$this->count( 'accordion' );
				$summary = '';
				if ( preg_match( '#<summary[^>]*>(.*?)</summary>#is', $html, $m ) ) {
					$summary = wp_strip_all_tags( $m[1] );
				}
				$item = $this->node( 'accordion-item', array( 'title' => $summary, 'open' => ! empty( $attrs['showContent'] ) ), $this->blocks( (array) $block['innerBlocks'] ) );
				return array( $this->node( 'accordion', array(), array( $item ) ) );

			case 'core/search':
				$this->count( 'search' );
				return array(
					$this->node(
						'search',
						array(
							'placeholder' => (string) ( $attrs['placeholder'] ?? __( 'Search…', 'midground-builder' ) ),
							'button'      => (string) ( $attrs['buttonText'] ?? __( 'Search', 'midground-builder' ) ),
						)
					),
				);

			case 'core/shortcode':
				$this->count( 'shortcode' );
				return array( $this->node( 'shortcode', array( 'shortcode' => trim( $html ) ) ) );

			case 'core/html':
				if ( current_user_can( 'unfiltered_html' ) ) {
					$this->count( 'html' );
					return array( $this->node( 'html', array( 'html' => trim( $html ) ) ) );
				}
				return array( $this->compat( serialize_block( $block ), 'blocks', __( 'Custom HTML', 'midground-builder' ) ) );

			case 'core/freeform':
				return $this->classic( $html );

			default:
				$type = \WP_Block_Type_Registry::get_instance()->get_registered( $name );
				$title = $type && ! empty( $type->title ) ? $type->title : $name;
				if ( ! $type ) {
					$this->warnings[] = sprintf(
						/* translators: %s: block name */
						__( 'The block “%s” is not available on this site. It is kept, and shows as it does today.', 'midground-builder' ),
						$name
					);
				}
				/* translators: %s: block title */
				return array( $this->compat( serialize_block( $block ), 'blocks', sprintf( __( 'Block: %s', 'midground-builder' ), $title ) ) );
		}
	}

	/**
	 * Map core/column widths to a columns layout.
	 *
	 * @param float[] $widths Percent widths (0 = auto).
	 */
	private static function columns_layout( array $widths ): string {
		$n = count( $widths );
		if ( $n <= 1 ) {
			return '1fr';
		}
		if ( array_sum( $widths ) <= 0 ) {
			return $n <= 4 ? implode( ' ', array_fill( 0, $n, '1fr' ) ) : 'repeat(' . min( 6, $n ) . ', minmax(0, 1fr))';
		}
		$known = array_filter( $widths );
		$rest  = max( 1, 100 - array_sum( $known ) ) / max( 1, $n - count( $known ) );
		$fr    = array_map( static fn( $w ) => $w > 0 ? $w : $rest, $widths );
		$min   = min( $fr );
		$parts = array_map( static fn( $w ) => (string) max( 1, (int) round( $w / $min ) ) . 'fr', $fr );
		$layout = implode( ' ', $parts );
		$allowed = array( '1fr', '1fr 1fr', '2fr 1fr', '1fr 2fr', '3fr 2fr', '2fr 3fr', '1fr 1fr 1fr', '1fr 2fr 1fr', '2fr 1fr 1fr', '1fr 1fr 1fr 1fr' );
		return in_array( $layout, $allowed, true ) ? $layout : ( 2 === $n ? '1fr 1fr' : implode( ' ', array_fill( 0, min( 4, $n ), '1fr' ) ) );
	}

	/**
	 * Image node from block/classic HTML.
	 *
	 * @param string $html  HTML.
	 * @param array  $attrs Block attrs.
	 */
	private function image_from_html( string $html, array $attrs = array() ): array {
		$id  = (int) ( $attrs['id'] ?? 0 );
		$src = '';
		$alt = '';
		if ( preg_match( '#<img[^>]*>#i', $html, $m ) ) {
			$img = $m[0];
			if ( preg_match( '#src="([^"]+)"#i', $img, $s ) ) {
				$src = html_entity_decode( $s[1] );
			}
			if ( preg_match( '#alt="([^"]*)"#i', $img, $a ) ) {
				$alt = html_entity_decode( $a[1] );
			}
			if ( ! $id && preg_match( '#wp-image-(\d+)#', $img, $c ) ) {
				$id = (int) $c[1];
			}
		}
		$caption = '';
		if ( preg_match( '#<figcaption[^>]*>(.*?)</figcaption>#is', $html, $f ) ) {
			$caption = self::inline( $f[1] );
		}
		$link = null;
		if ( preg_match( '#<a[^>]+href="([^"]+)"[^>]*>\s*<img#i', $html, $l ) ) {
			$link = array( 'url' => html_entity_decode( $l[1] ) );
		}
		$media = $id ? \Midground\Render\Dynamic::media_from_attachment( $id ) : null;
		if ( ! $media && $src ) {
			$media = array( 'url' => $src );
		}
		$size = in_array( $attrs['sizeSlug'] ?? '', array( 'medium', 'medium_large', 'large', 'full' ), true ) ? $attrs['sizeSlug'] : 'large';
		$node = $this->node(
			'image',
			array_filter(
				array(
					'image'   => $media,
					'alt'     => $alt,
					'caption' => $caption,
					'link'    => $link,
					'size'    => $size,
				),
				static fn( $v ) => null !== $v && '' !== $v
			)
		);
		if ( ! empty( $attrs['align'] ) && in_array( $attrs['align'], array( 'wide', 'full' ), true ) ) {
			$node['_wide'] = true;
		}
		return $node;
	}

	/**
	 * Convert classic (HTML) content.
	 *
	 * @param string $html HTML.
	 */
	private function classic( string $html ): array {
		$html = trim( $html );
		if ( '' === $html ) {
			return array();
		}
		$nodes = array();
		$flow  = array();
		$flush = function () use ( &$flow, &$nodes ) {
			if ( $flow ) {
				$nodes[] = $this->node( 'text', array( 'content' => implode( "\n", $flow ) ) );
				$this->count( 'text' );
				$flow = array();
			}
		};

		// Shortcodes on their own line become shortcode elements (caption and gallery are converted).
		$pattern = get_shortcode_regex();
		$parts   = preg_split( '/(' . $pattern . ')/s', $html, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY );
		$chunks  = array();
		$buffer  = '';
		$offset  = 0;
		if ( preg_match_all( '/' . $pattern . '/s', $html, $all, PREG_OFFSET_CAPTURE ) ) {
			foreach ( $all[0] as $i => $match ) {
				$chunks[] = array( 'html', substr( $html, $offset, $match[1] - $offset ) );
				$chunks[] = array( 'code', $match[0], $all[2][ $i ][0], $all[3][ $i ][0], $all[5][ $i ][0] );
				$offset   = $match[1] + strlen( $match[0] );
			}
		}
		$chunks[] = array( 'html', substr( $html, $offset ) );
		unset( $parts, $buffer );

		foreach ( $chunks as $chunk ) {
			if ( 'code' === $chunk[0] ) {
				$tag   = $chunk[2];
				$atts  = shortcode_parse_atts( $chunk[3] );
				$inner = $chunk[4];
				if ( 'caption' === $tag ) {
					$flush();
					$node = $this->image_from_html( $inner );
					if ( preg_match( '#</a>\s*(.+)$|/>\s*(.+)$#s', $inner, $cm ) ) {
						$cap = trim( $cm[1] ?? '' ) ? $cm[1] : ( $cm[2] ?? '' );
						if ( '' !== trim( $cap ) ) {
							$node['props']['caption'] = self::inline( $cap );
						}
					}
					$nodes[] = $node;
					$this->count( 'image' );
					continue;
				}
				if ( 'gallery' === $tag && ! empty( $atts['ids'] ) ) {
					$flush();
					$images = array_values( array_filter( array_map( array( \Midground\Render\Dynamic::class, 'media_from_attachment' ), array_map( 'intval', explode( ',', (string) $atts['ids'] ) ) ) ) );
					$nodes[] = $this->node( 'gallery', array( 'images' => $images, 'lightbox' => true ) );
					$this->count( 'gallery' );
					continue;
				}
				if ( 'embed' === $tag && preg_match( '~youtu(\.be|be\.com)|vimeo\.com~', $inner ) ) {
					$flush();
					$nodes[] = $this->node( 'video', array( 'source' => str_contains( $inner, 'vimeo' ) ? 'vimeo' : 'youtube', 'url' => trim( $inner ) ) );
					$this->count( 'video' );
					continue;
				}
				$flush();
				$nodes[] = $this->node( 'shortcode', array( 'shortcode' => $chunk[1] ) );
				$this->count( 'shortcode' );
				continue;
			}

			$fragment = trim( wpautop( $chunk[1] ) );
			if ( '' === $fragment ) {
				continue;
			}
			$doc = new \DOMDocument();
			libxml_use_internal_errors( true );
			$doc->loadHTML( '<?xml encoding="utf-8"?><div id="mg-root">' . $fragment . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD );
			libxml_clear_errors();
			$root = $doc->getElementById( 'mg-root' );
			if ( ! $root ) {
				continue;
			}
			foreach ( iterator_to_array( $root->childNodes ) as $el ) {
				if ( XML_TEXT_NODE === $el->nodeType ) {
					if ( '' !== trim( $el->textContent ) ) {
						$flow[] = '<p>' . esc_html( trim( $el->textContent ) ) . '</p>';
					}
					continue;
				}
				if ( XML_ELEMENT_NODE !== $el->nodeType ) {
					continue;
				}
				$tag   = strtolower( $el->nodeName );
				$outer = $doc->saveHTML( $el );
				if ( preg_match( '/^h([1-6])$/', $tag, $hm ) ) {
					$flush();
					$inner = '';
					foreach ( $el->childNodes as $c ) {
						$inner .= $doc->saveHTML( $c );
					}
					$nodes[] = $this->node( 'heading', array( 'text' => self::inline( $inner ), 'level' => 'h' . $hm[1] ) );
					$this->count( 'heading' );
				} elseif ( 'p' === $tag && preg_match( '#^\s*(<a[^>]*>)?\s*<img[^>]*>\s*(</a>)?\s*$#i', $this->inner_html( $doc, $el ) ) ) {
					$flush();
					$nodes[] = $this->image_from_html( $outer );
					$this->count( 'image' );
				} elseif ( in_array( $tag, array( 'img', 'figure' ), true ) ) {
					$flush();
					$nodes[] = $this->image_from_html( $outer );
					$this->count( 'image' );
				} elseif ( 'hr' === $tag ) {
					$flush();
					$nodes[] = $this->node( 'divider', array( 'look' => 'solid' ) );
					$this->count( 'divider' );
				} elseif ( 'iframe' === $tag && preg_match( '~(youtube|vimeo)~', (string) $el->getAttribute( 'src' ) ) ) {
					$flush();
					$src     = (string) $el->getAttribute( 'src' );
					$nodes[] = $this->node( 'video', array( 'source' => str_contains( $src, 'vimeo' ) ? 'vimeo' : 'youtube', 'url' => $src ) );
					$this->count( 'video' );
				} elseif ( in_array( $tag, array( 'p', 'ul', 'ol', 'blockquote', 'table', 'pre', 'dl', 'address' ), true ) ) {
					$flow[] = wp_kses_post( $outer );
				} else {
					$flush();
					$nodes[] = $this->compat( $outer, 'classic', sprintf( /* translators: %s: HTML tag */ __( 'HTML <%s>', 'midground-builder' ), $tag ) );
				}
			}
		}
		$flush();
		return $nodes;
	}

	/**
	 * Inner HTML of a DOM element.
	 *
	 * @param \DOMDocument $doc Document.
	 * @param \DOMNode     $el  Element.
	 */
	private function inner_html( \DOMDocument $doc, \DOMNode $el ): string {
		$html = '';
		foreach ( $el->childNodes as $c ) {
			$html .= $doc->saveHTML( $c );
		}
		return $html;
	}
}
