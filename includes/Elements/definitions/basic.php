<?php
/**
 * Basic elements: heading, text, image, gallery, video, icon, button, divider.
 *
 * @package Midground
 */

use Midground\Media\Icons;
use Midground\Render\Context;
use Midground\Render\Renderer;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- loaded inside a method (the registry or the library), so these variables are local.

$text_style = array( 'typography', 'spacing', 'size', 'background', 'border', 'position', 'appearance' );

return array(
	array(
		'type'        => 'heading',
		'label'       => __( 'Heading', 'midground-builder' ),
		'category'    => 'basic',
		'icon'        => 'heading',
		'keywords'    => array( 'title', 'h1', 'h2', 'overskrift' ),
		'description' => __( 'Title text with a heading level.', 'midground-builder' ),
		'inline'      => array( 'text' ),
		'style'       => $text_style,
		'props'       => array(
			'text'  => array(
				'type'    => 'inline',
				'label'   => __( 'Text', 'midground-builder' ),
				'default' => __( 'A clear, specific headline', 'midground-builder' ),
				'dynamic' => array( 'text' ),
			),
			'level' => array(
				'type'    => 'segmented',
				'label'   => __( 'Level', 'midground-builder' ),
				'options' => array(
					'h1' => 'H1',
					'h2' => 'H2',
					'h3' => 'H3',
					'h4' => 'H4',
					'h5' => 'H5',
					'h6' => 'H6',
					'p'  => 'P',
				),
				'default' => 'h2',
				'help'    => __( 'Choose the level for the document outline; change the look under Style.', 'midground-builder' ),
			),
			'link'  => array(
				'type'    => 'link',
				'label'   => __( 'Link', 'midground-builder' ),
				'dynamic' => array( 'url' ),
			),
		),
		'rerender'    => array( 'level', 'link' ),
		'render'      => static function ( array $node, array $props, Context $ctx, Renderer $r ): string {
			$text  = Renderer::inline( $props['text'] );
			$level = $props['level'] ?? 'h2';
			$link  = Renderer::link_attrs( $props['link'] ?? null );
			$wrap  = array(
				'tag'   => $level,
				'class' => 'mg-heading--' . $level,
			);
			if ( $link ) {
				$text = '<a' . Renderer::attrs( $link + $r->inline_attr( $ctx, 'text' ) ) . '>' . $text . '</a>';
			} else {
				$wrap['attrs'] = $r->inline_attr( $ctx, 'text' );
			}
			return $r->wrap( $node, $ctx, $text, $wrap );
		},
	),

	array(
		'type'        => 'text',
		'label'       => __( 'Text', 'midground-builder' ),
		'category'    => 'basic',
		'icon'        => 'text',
		'keywords'    => array( 'paragraph', 'rich text', 'body', 'brødtekst', 'list' ),
		'description' => __( 'Paragraphs, lists and links.', 'midground-builder' ),
		'inline'      => array( 'content' ),
		'style'       => $text_style,
		'props'       => array(
			'content' => array(
				'type'    => 'richtext',
				'label'   => __( 'Content', 'midground-builder' ),
				'default' => '<p>' . __( 'Write something your visitors need to know. Short paragraphs read well on phones.', 'midground-builder' ) . '</p>',
				'dynamic' => array( 'text', 'html' ),
			),
			'columns' => array(
				'type'    => 'segmented',
				'label'   => __( 'Text columns (desktop)', 'midground-builder' ),
				'options' => array(
					'1' => '1',
					'2' => '2',
					'3' => '3',
				),
				'default' => '1',
			),
		),
		'rerender'    => array( 'columns' ),
		'render'      => static function ( array $node, array $props, Context $ctx, Renderer $r ): string {
			$content = (string) ( $props['content'] ?? '' );
			if ( '' !== $content && ! preg_match( '/^\s*<(p|ul|ol|h[1-6]|blockquote|table|figure|div|pre|dl)[\s>]/i', $content ) ) {
				$content = wpautop( $content );
			}
			$class = '1' !== (string) $props['columns'] ? 'mg-text--cols-' . (int) $props['columns'] : '';
			return $r->wrap(
				$node,
				$ctx,
				wp_kses_post( $content ),
				array(
					'class' => $class,
					'attrs' => $r->inline_attr( $ctx, 'content' ),
				)
			);
		},
	),

	array(
		'type'          => 'image',
		'label'         => __( 'Image', 'midground-builder' ),
		'category'      => 'basic',
		'icon'          => 'image',
		'keywords'      => array( 'photo', 'picture', 'bilde', 'media' ),
		'description'   => __( 'Responsive image with caption and link.', 'midground-builder' ),
		'tag'           => 'figure',
		'inline'        => array( 'caption' ),
		'style'         => array( 'size', 'spacing', 'border', 'position', 'appearance', 'typography' ),
		'style_targets' => array(
			'radius'       => ' img',
			'borderWidth'  => ' img',
			'borderStyle'  => ' img',
			'borderColor'  => ' img',
			'aspectRatio'  => ' img',
			'objectFit'    => ' img',
			'objectPosition' => ' img',
			'height'       => ' img',
			'boxShadow'    => ' img',
			'@typography'  => ' figcaption',
		),
		'props'         => array(
			'image'   => array(
				'type'    => 'media',
				'label'   => __( 'Image', 'midground-builder' ),
				'dynamic' => array( 'media' ),
			),
			'alt'     => array(
				'type'  => 'text',
				'label' => __( 'Alternative text', 'midground-builder' ),
				'help'  => __( 'Describe the image for people who cannot see it. Leave empty to use the text from the media library.', 'midground-builder' ),
			),
			'decorative' => array(
				'type'  => 'toggle',
				'label' => __( 'Decorative (hide from screen readers)', 'midground-builder' ),
			),
			'caption' => array(
				'type'  => 'inline',
				'label' => __( 'Caption', 'midground-builder' ),
			),
			'link'    => array(
				'type'  => 'link',
				'label' => __( 'Link', 'midground-builder' ),
			),
			'size'    => array(
				'type'    => 'select',
				'label'   => __( 'File size', 'midground-builder' ),
				'options' => array(
					'medium'       => __( 'Medium', 'midground-builder' ),
					'medium_large' => __( 'Medium large', 'midground-builder' ),
					'large'        => __( 'Large', 'midground-builder' ),
					'full'         => __( 'Original', 'midground-builder' ),
				),
				'default' => 'large',
			),
			'priority' => array(
				'type'  => 'toggle',
				'label' => __( 'Load first (image near the top of the page)', 'midground-builder' ),
			),
		),
		'rerender'      => true,
		'render'        => static function ( array $node, array $props, Context $ctx, Renderer $r ): string {
			$media = is_array( $props['image'] ?? null ) ? $props['image'] : null;
			if ( ! $media ) {
				if ( $ctx->is_editor() ) {
					return $r->wrap( $node, $ctx, '<div class="mg-placeholder mg-placeholder--image"><span>' . esc_html__( 'Choose an image', 'midground-builder' ) . '</span></div>' );
				}
				return '';
			}
			$img = Renderer::image(
				$media,
				array(
					'size'          => $props['size'],
					'alt'           => '' !== (string) $props['alt'] ? $props['alt'] : null,
					'decorative'    => ! empty( $props['decorative'] ),
					'loading'       => ! empty( $props['priority'] ) ? 'eager' : null,
					'fetchpriority' => ! empty( $props['priority'] ) ? 'high' : null,
				)
			);
			$link = Renderer::link_attrs( $props['link'] ?? null );
			if ( $link ) {
				$img = '<a' . Renderer::attrs( $link ) . '>' . $img . '</a>';
			}
			$caption = trim( (string) ( $props['caption'] ?? '' ) );
			if ( '' !== $caption || $ctx->is_editor() ) {
				$img .= '<figcaption' . Renderer::attrs( $r->inline_attr( $ctx, 'caption' ) ) . ( '' === $caption ? ' class="mg-empty-caption"' : '' ) . '>' . Renderer::inline( $caption ) . '</figcaption>';
			}
			return $r->wrap( $node, $ctx, $img, array( 'tag' => 'figure' ) );
		},
	),

	array(
		'type'          => 'gallery',
		'label'         => __( 'Gallery', 'midground-builder' ),
		'category'      => 'basic',
		'icon'          => 'images',
		'keywords'      => array( 'photos', 'grid', 'lightbox', 'galleri' ),
		'description'   => __( 'Image grid with an optional accessible lightbox.', 'midground-builder' ),
		'style'         => array( 'layout', 'spacing', 'size', 'background', 'border', 'position', 'appearance' ),
		'style_targets' => array(
			'radius'      => ' img',
			'aspectRatio' => ' img',
			'objectFit'   => ' img',
			'gap'         => ' .mg-gallery__grid',
			'gridColumns' => ' .mg-gallery__grid',
		),
		'props'         => array(
			'images'   => array(
				'type'    => 'gallery',
				'label'   => __( 'Images', 'midground-builder' ),
				'dynamic' => array( 'gallery' ),
			),
			'lightbox' => array(
				'type'    => 'toggle',
				'label'   => __( 'Open larger on click', 'midground-builder' ),
				'default' => true,
			),
			'captions' => array(
				'type'    => 'toggle',
				'label'   => __( 'Show captions', 'midground-builder' ),
				'default' => false,
			),
		),
		'preset'        => array(
			'style' => array(
				'base'   => array(
					'gridColumns' => 3,
					'aspectRatio' => '4/3',
				),
				'mobile' => array( 'gridColumns' => 2 ),
			),
		),
		'rerender'      => true,
		'render'        => static function ( array $node, array $props, Context $ctx, Renderer $r ): string {
			$images = is_array( $props['images'] ?? null ) ? $props['images'] : array();
			if ( ! $images ) {
				return $ctx->is_editor() ? $r->wrap( $node, $ctx, '<div class="mg-placeholder mg-placeholder--image"><span>' . esc_html__( 'Add images to the gallery', 'midground-builder' ) . '</span></div>' ) : '';
			}
			$items = '';
			foreach ( $images as $i => $media ) {
				$img     = Renderer::image( $media, array( 'size' => 'medium_large' ) );
				$full    = ! empty( $media['id'] ) ? wp_get_attachment_image_url( (int) $media['id'], 'full' ) : ( $media['url'] ?? '' );
				$caption = ! empty( $media['id'] ) ? wp_get_attachment_caption( (int) $media['id'] ) : '';
				if ( ! empty( $props['lightbox'] ) && $full ) {
					/* translators: %d: image number */
					$label = sprintf( __( 'Open image %d', 'midground-builder' ), $i + 1 );
					$img   = '<a class="mg-gallery__open" href="' . esc_url( $full ) . '" data-mg-lightbox="' . esc_attr( $node['id'] ) . '" aria-label="' . esc_attr( $label ) . '">' . $img . '</a>';
				}
				if ( ! empty( $props['captions'] ) && $caption ) {
					$img .= '<figcaption>' . esc_html( $caption ) . '</figcaption>';
				}
				$items .= '<li class="mg-gallery__item"><figure>' . $img . '</figure></li>';
			}
			if ( ! empty( $props['lightbox'] ) ) {
				$ctx->need( 'lightbox' );
			}
			return $r->wrap( $node, $ctx, '<ul class="mg-gallery__grid" role="list">' . $items . '</ul>' );
		},
	),

	array(
		'type'          => 'video',
		'label'         => __( 'Video', 'midground-builder' ),
		'category'      => 'basic',
		'icon'          => 'play',
		'keywords'      => array( 'youtube', 'vimeo', 'mp4', 'film' ),
		'description'   => __( 'Video file or YouTube/Vimeo. External players load only after a click.', 'midground-builder' ),
		'tag'           => 'figure',
		'style'         => array( 'size', 'spacing', 'border', 'position', 'appearance' ),
		'style_targets' => array(
			'aspectRatio' => ' .mg-video__frame',
			'radius'      => ' .mg-video__frame',
		),
		'props'         => array(
			'source'   => array(
				'type'    => 'segmented',
				'label'   => __( 'Source', 'midground-builder' ),
				'options' => array(
					'file'    => __( 'File', 'midground-builder' ),
					'youtube' => 'YouTube',
					'vimeo'   => 'Vimeo',
				),
				'default' => 'file',
			),
			'file'     => array(
				'type'  => 'media',
				'label' => __( 'Video file', 'midground-builder' ),
				'media' => 'video',
				'show'  => array( 'source' => 'file' ),
			),
			'url'      => array(
				'type'  => 'url',
				'label' => __( 'Video address', 'midground-builder' ),
				'show'  => array( 'source' => array( 'youtube', 'vimeo' ) ),
			),
			'title'    => array(
				'type'    => 'text',
				'label'   => __( 'Title (for screen readers)', 'midground-builder' ),
				'default' => __( 'Video', 'midground-builder' ),
			),
			'poster'   => array(
				'type'  => 'media',
				'label' => __( 'Poster image', 'midground-builder' ),
			),
			'autoplay' => array(
				'type'  => 'toggle',
				'label' => __( 'Autoplay muted in a loop (file only)', 'midground-builder' ),
				'show'  => array( 'source' => 'file' ),
			),
			'controls' => array(
				'type'    => 'toggle',
				'label'   => __( 'Show controls', 'midground-builder' ),
				'default' => true,
			),
		),
		'preset'        => array(
			'style' => array( 'base' => array( 'aspectRatio' => '16/9' ) ),
		),
		'rerender'      => true,
		'render'        => static function ( array $node, array $props, Context $ctx, Renderer $r ): string {
			$poster     = is_array( $props['poster'] ?? null ) ? $props['poster'] : null;
			$poster_url = $poster ? ( ! empty( $poster['id'] ) ? (string) wp_get_attachment_image_url( (int) $poster['id'], 'large' ) : (string) ( $poster['url'] ?? '' ) ) : '';
			$title      = (string) $props['title'];
			$source     = $props['source'];

			if ( 'file' === $source ) {
				$file = is_array( $props['file'] ?? null ) ? $props['file'] : null;
				$src  = $file ? ( ! empty( $file['id'] ) ? wp_get_attachment_url( (int) $file['id'] ) : ( $file['url'] ?? '' ) ) : '';
				if ( ! $src ) {
					return $ctx->is_editor() ? $r->wrap( $node, $ctx, '<div class="mg-video__frame mg-placeholder"><span>' . esc_html__( 'Choose a video file', 'midground-builder' ) . '</span></div>' ) : '';
				}
				$attrs = array(
					'src'         => $src,
					'poster'      => $poster_url ?: null,
					'controls'    => ! empty( $props['controls'] ),
					'preload'     => 'metadata',
					'playsinline' => true,
					'title'       => $title,
				);
				if ( ! empty( $props['autoplay'] ) ) {
					$attrs['autoplay']        = true;
					$attrs['muted']           = true;
					$attrs['loop']            = true;
					$attrs['data-mg-motion'] = 'autoplay';
					$ctx->need( 'video' );
				}
				$video = '<video' . Renderer::attrs( $attrs ) . '></video>';
				return $r->wrap( $node, $ctx, '<div class="mg-video__frame">' . $video . '</div>' );
			}

			$url   = (string) ( $props['url'] ?? '' );
			$embed = '';
			$thumb = '';
			if ( 'youtube' === $source && preg_match( '~(?:youtu\.be/|youtube\.com/(?:watch\?v=|embed/|shorts/))([A-Za-z0-9_-]{6,20})~', $url, $m ) ) {
				$embed = 'https://www.youtube-nocookie.com/embed/' . $m[1] . '?autoplay=1&rel=0';
				if ( ! $poster_url ) {
					$thumb = 'https://i.ytimg.com/vi/' . $m[1] . '/hqdefault.jpg';
				}
			} elseif ( 'vimeo' === $source && preg_match( '~vimeo\.com/(?:video/)?(\d{5,12})~', $url, $m ) ) {
				$embed = 'https://player.vimeo.com/video/' . $m[1] . '?autoplay=1&dnt=1';
			}
			if ( ! $embed ) {
				return $ctx->is_editor() ? $r->wrap( $node, $ctx, '<div class="mg-video__frame mg-placeholder"><span>' . esc_html__( 'Paste a YouTube or Vimeo address', 'midground-builder' ) . '</span></div>' ) : '';
			}
			$ctx->need( 'video' );
			// Facade: nothing from the video host loads until the visitor asks for it.
			$facade = '<a class="mg-video__facade" href="' . esc_url( $url ) . '" data-mg-embed="' . esc_url( $embed ) . '" data-mg-title="' . esc_attr( $title ) . '">'
				. ( $poster_url ? '<img src="' . esc_url( $poster_url ) . '" alt="" loading="lazy" decoding="async">' : '' )
				. ( $thumb ? '<img data-mg-consent-src="' . esc_url( $thumb ) . '" alt="" loading="lazy" decoding="async">' : '' )
				. '<span class="mg-video__play" aria-hidden="true">' . Icons::svg( 'play' ) . '</span>'
				/* translators: %s: video title */
				. '<span class="screen-reader-text">' . esc_html( sprintf( __( 'Play video: %s', 'midground-builder' ), $title ) ) . '</span></a>';
			return $r->wrap( $node, $ctx, '<div class="mg-video__frame">' . $facade . '</div>' );
		},
	),

	array(
		'type'        => 'icon',
		'label'       => __( 'Icon', 'midground-builder' ),
		'category'    => 'basic',
		'icon'        => 'star',
		'keywords'    => array( 'symbol', 'svg', 'ikon' ),
		'description' => __( 'Line icon, optionally linked.', 'midground-builder' ),
		'style'       => array( 'spacing', 'background', 'border', 'position', 'appearance', 'hover' ),
		'style_vars'  => array(
			'iconSize'  => array(
				'group' => 'size',
				'kind'  => 'length',
				'label' => __( 'Icon size', 'midground-builder' ),
				'var'   => '--mg-icon-size',
			),
			'iconColor' => array(
				'group' => 'typography',
				'kind'  => 'color',
				'label' => __( 'Icon color', 'midground-builder' ),
				'var'   => 'color',
			),
			'stroke'    => array(
				'group' => 'appearance',
				'kind'  => 'number',
				'min'   => 0.5,
				'max'   => 3,
				'label' => __( 'Line weight', 'midground-builder' ),
				'var'   => '--mg-icon-stroke',
			),
		),
		'props'       => array(
			'icon'  => array(
				'type'    => 'icon',
				'label'   => __( 'Icon', 'midground-builder' ),
				'default' => 'sparkles',
			),
			'label' => array(
				'type'  => 'text',
				'label' => __( 'Accessible label', 'midground-builder' ),
				'help'  => __( 'Leave empty if the icon is decorative.', 'midground-builder' ),
			),
			'link'  => array(
				'type'  => 'link',
				'label' => __( 'Link', 'midground-builder' ),
			),
		),
		'rerender'    => true,
		'render'      => static function ( array $node, array $props, Context $ctx, Renderer $r ): string {
			$label = trim( (string) $props['label'] );
			$svg   = Icons::svg( (string) $props['icon'] );
			$link  = Renderer::link_attrs( $props['link'] ?? null );
			if ( $link ) {
				$inner = '<a' . Renderer::attrs( $link + ( $label ? array( 'aria-label' => $label ) : array() ) ) . '>' . $svg . '</a>';
			} elseif ( $label ) {
				$inner = '<span role="img" aria-label="' . esc_attr( $label ) . '">' . $svg . '</span>';
			} else {
				$inner = $svg;
			}
			return $r->wrap( $node, $ctx, $inner, array( 'tag' => 'span' ) );
		},
	),

	array(
		'type'        => 'button',
		'label'       => __( 'Button', 'midground-builder' ),
		'category'    => 'basic',
		'icon'        => 'mouse-pointer-click',
		'keywords'    => array( 'link', 'cta', 'knapp', 'call to action' ),
		'description' => __( 'Link styled as a button.', 'midground-builder' ),
		'inline'      => array( 'text' ),
		'style'       => array( 'typography', 'spacing', 'size', 'background', 'border', 'position', 'appearance', 'hover' ),
		'props'       => array(
			'text'     => array(
				'type'    => 'inline',
				'label'   => __( 'Label', 'midground-builder' ),
				'default' => __( 'Get in touch', 'midground-builder' ),
				'dynamic' => array( 'text' ),
			),
			'link'     => array(
				'type'    => 'link',
				'label'   => __( 'Link', 'midground-builder' ),
				'dynamic' => array( 'url' ),
			),
			'variant'  => array(
				'type'    => 'segmented',
				'label'   => __( 'Style', 'midground-builder' ),
				'options' => array(
					'solid'   => __( 'Solid', 'midground-builder' ),
					'outline' => __( 'Outline', 'midground-builder' ),
					'quiet'   => __( 'Text', 'midground-builder' ),
				),
				'default' => 'solid',
			),
			'size'     => array(
				'type'    => 'segmented',
				'label'   => __( 'Size', 'midground-builder' ),
				'options' => array(
					's' => 'S',
					'm' => 'M',
					'l' => 'L',
				),
				'default' => 'm',
			),
			'icon'     => array(
				'type'  => 'icon',
				'label' => __( 'Icon', 'midground-builder' ),
			),
			'iconEnd'  => array(
				'type'    => 'toggle',
				'label'   => __( 'Icon after label', 'midground-builder' ),
				'default' => true,
			),
		),
		'rerender'    => array( 'link', 'variant', 'size', 'icon', 'iconEnd' ),
		'render'      => static function ( array $node, array $props, Context $ctx, Renderer $r ): string {
			$icon  = ! empty( $props['icon'] ) ? '<span class="mg-button__icon" aria-hidden="true">' . Icons::svg( (string) $props['icon'] ) . '</span>' : '';
			$label = '<span class="mg-button__label"' . Renderer::attrs( $r->inline_attr( $ctx, 'text' ) ) . '>' . Renderer::inline( $props['text'] ) . '</span>';
			$inner = $props['iconEnd'] ? $label . $icon : $icon . $label;
			$link  = Renderer::link_attrs( $props['link'] ?? null );
			$class = 'mg-button--' . $props['variant'] . ' mg-button--' . $props['size'];
			if ( ! $link ) {
				return $r->wrap(
					$node,
					$ctx,
					$inner,
					array(
						'tag'   => 'span',
						'class' => $class . ' is-inert',
					)
				);
			}
			return $r->wrap(
				$node,
				$ctx,
				$inner,
				array(
					'tag'   => 'a',
					'class' => $class,
					'attrs' => $link,
				)
			);
		},
	),

	array(
		'type'        => 'divider',
		'label'       => __( 'Divider', 'midground-builder' ),
		'category'    => 'basic',
		'icon'        => 'minus',
		'keywords'    => array( 'line', 'hr', 'separator', 'skillelinje' ),
		'description' => __( 'Horizontal rule between content.', 'midground-builder' ),
		'tag'         => 'hr',
		'style'       => array( 'spacing', 'size', 'position', 'appearance' ),
		'style_vars'  => array(
			'lineColor'     => array(
				'group' => 'appearance',
				'kind'  => 'color',
				'label' => __( 'Line color', 'midground-builder' ),
				'var'   => '--mg-line-color',
			),
			'lineThickness' => array(
				'group'  => 'appearance',
				'kind'   => 'length',
				'noAuto' => true,
				'label'  => __( 'Thickness', 'midground-builder' ),
				'var'    => '--mg-line-width',
			),
		),
		'props'       => array(
			'look' => array(
				'type'    => 'segmented',
				'label'   => __( 'Line', 'midground-builder' ),
				'options' => array(
					'solid'  => __( 'Solid', 'midground-builder' ),
					'dashed' => __( 'Dashed', 'midground-builder' ),
					'dotted' => __( 'Dotted', 'midground-builder' ),
					'flats'  => __( 'Flats', 'midground-builder' ),
				),
				'default' => 'solid',
			),
		),
		'rerender'    => true,
		'render'      => static function ( array $node, array $props, Context $ctx, Renderer $r ): string {
			$tag   = 'hr';
			$attrs = $r->wrapper_attrs( $node, $ctx, array( 'class' => 'mg-divider--' . $props['look'] ) );
			return '<' . $tag . $attrs . '>';
		},
	),
);
