<?php
/**
 * Composite blocks: hero, card, banner, quote, price list, call to action, feature.
 * They are containers with a purpose-made structure, so everything inside
 * remains editable as normal elements.
 *
 * @package Midground
 */

use Midground\Media\Icons;
use Midground\Render\Context;
use Midground\Render\Renderer;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- loaded inside a method (the registry or the library), so these variables are local.

$box_style = array( 'layout', 'spacing', 'size', 'typography', 'background', 'border', 'position', 'appearance', 'hover' );

return array(
	array(
		'type'          => 'hero',
		'label'         => __( 'Hero', 'midground-builder' ),
		'category'      => 'blocks',
		'icon'          => 'panel-top',
		'keywords'      => array( 'header', 'intro', 'banner', 'above the fold', 'topp' ),
		'description'   => __( 'Large opening section with background, headline and actions.', 'midground-builder' ),
		'tag'           => 'section',
		'tags'          => array( 'section', 'header', 'div' ),
		'children'      => true,
		'style'         => $box_style,
		'style_targets' => array( '@layout' => ' > .mg-hero__content' ),
		'props'         => array(
			'height'  => array(
				'type'    => 'segmented',
				'label'   => __( 'Height', 'midground-builder' ),
				'options' => array(
					'auto'   => __( 'Content', 'midground-builder' ),
					'tall'   => __( 'Tall', 'midground-builder' ),
					'screen' => __( 'Full screen', 'midground-builder' ),
				),
				'default' => 'tall',
			),
			'align'   => array(
				'type'    => 'segmented',
				'label'   => __( 'Content position', 'midground-builder' ),
				'options' => array(
					'start'  => __( 'Left', 'midground-builder' ),
					'center' => __( 'Center', 'midground-builder' ),
					'end'    => __( 'Right', 'midground-builder' ),
				),
				'default' => 'start',
			),
			'valign'  => array(
				'type'    => 'segmented',
				'label'   => __( 'Vertical position', 'midground-builder' ),
				'options' => array(
					'start'  => __( 'Top', 'midground-builder' ),
					'center' => __( 'Middle', 'midground-builder' ),
					'end'    => __( 'Bottom', 'midground-builder' ),
				),
				'default' => 'end',
			),
			'media'   => array(
				'type'    => 'media',
				'label'   => __( 'Background image', 'midground-builder' ),
				'dynamic' => array( 'media' ),
				'help'    => __( 'Loaded with high priority because it is usually the largest image on the page.', 'midground-builder' ),
			),
			'overlay' => array(
				'type'    => 'range',
				'label'   => __( 'Darken image', 'midground-builder' ),
				'min'     => 0,
				'max'     => 90,
				'unit'    => '%',
				'default' => 35,
			),
			'depth'   => array(
				'type'    => 'range',
				'label'   => __( 'Image depth (parallax)', 'midground-builder' ),
				'min'     => 0,
				'max'     => 100,
				'default' => 30,
				'help'    => __( '0 keeps the image still. Higher values place it further back, so it moves slower than the text.', 'midground-builder' ),
			),
		),
		'preset'        => array(
			'style'    => array(
				'base'   => array(
					'paddingTop'    => 'var(--mg-s-9)',
					'paddingBottom' => 'var(--mg-s-8)',
					'color'         => 'var(--mg-c-white)',
					'bgColor'       => 'var(--mg-c-night)',
				),
				'mobile' => array( 'paddingTop' => 'var(--mg-s-8)' ),
			),
			'children' => array(
				array(
					'type'  => 'heading',
					'props' => array(
						'text'  => __( 'The stage is set', 'midground-builder' ),
						'level' => 'h1',
					),
					'style' => array( 'base' => array( 'typo' => 'display', 'maxWidth' => '14ch' ) ),
				),
				array(
					'type'  => 'text',
					'props' => array( 'content' => '<p>' . __( 'Say in one or two sentences what you offer and who it is for.', 'midground-builder' ) . '</p>' ),
					'style' => array( 'base' => array( 'typo' => 'lead', 'maxWidth' => '46ch' ) ),
				),
				array(
					'type'     => 'stack',
					'children' => array(
						array(
							'type'  => 'button',
							'props' => array(
								'text'    => __( 'Get started', 'midground-builder' ),
								'variant' => 'solid',
							),
							'style' => array(
								'base' => array(
									'bgColor'     => 'var(--mg-c-white)',
									'color'       => 'var(--mg-c-ink)',
									'borderColor' => 'var(--mg-c-white)',
								),
							),
						),
						array(
							'type'  => 'button',
							'props' => array(
								'text'    => __( 'See our work', 'midground-builder' ),
								'variant' => 'quiet',
							),
							'style' => array( 'base' => array( 'color' => 'var(--mg-c-white)' ) ),
						),
					),
				),
			),
		),
		'script'        => true,
		'render'        => static function ( array $node, array $props, Context $ctx, Renderer $r ): string {
			$bg    = '';
			$media = is_array( $props['media'] ?? null ) ? $props['media'] : null;
			$depth = (int) ( $props['depth'] ?? 0 );
			if ( $media ) {
				$img   = Renderer::image(
					$media,
					array(
						'size'          => 'midground-wide',
						'decorative'    => true,
						'loading'       => 'eager',
						'fetchpriority' => 'high',
						'sizes'         => '100vw',
						'class'         => 'mg-hero__img',
					)
				);
				$attrs = array( 'class' => 'mg-hero__media' );
				if ( $depth > 0 && ! $ctx->is_static() && 'off' !== ( $ctx->motion['mode'] ?? 'full' ) ) {
					// Background further back than the text: slower drift, derived from depth.
					$fx = \Midground\Effects\Depth::effects( (float) $depth, array( 'perspective' => 1000 ), $ctx->motion );
					if ( $fx ) {
						$attrs['data-mg-fx'] = wp_json_encode( $fx );
						$attrs['class']      .= ' mg-fx';
						$attrs['style']       = '--mg-os:' . \Midground\Effects\Depth::overscan( (float) $depth, array( 'perspective' => 1000 ) );
						$ctx->need( 'motion' );
					}
				}
				$overlay = max( 0, min( 90, (int) ( $props['overlay'] ?? 0 ) ) );
				$bg      = '<div' . Renderer::attrs( $attrs ) . ' aria-hidden="true">' . $img . '</div>' . ( $overlay ? '<div class="mg-hero__shade" style="--mg-shade:' . esc_attr( (string) ( $overlay / 100 ) ) . '" aria-hidden="true"></div>' : '' );
			}
			$class   = 'mg-hero--' . $props['height'] . ' mg-hero--x-' . $props['align'] . ' mg-hero--y-' . $props['valign'];
			$content = '<div class="mg-hero__content"' . Renderer::attrs( $r->slot_attr( $ctx, $node ) ) . '>' . $r->children( $node, $ctx ) . '</div>';
			return $r->wrap(
				$node,
				$ctx,
				$bg . $content,
				array(
					'class' => $class,
					'slot'  => false,
					'attrs' => array( 'data-mg-depth' => '1' ),
				)
			);
		},
	),

	array(
		'type'          => 'card',
		'label'         => __( 'Card', 'midground-builder' ),
		'category'      => 'blocks',
		'icon'          => 'rectangle-horizontal',
		'keywords'      => array( 'box', 'teaser', 'tile', 'kort' ),
		'description'   => __( 'Image with text and a link, for grids and lists.', 'midground-builder' ),
		'tag'           => 'article',
		'tags'          => array( 'article', 'div', 'li' ),
		'children'      => true,
		'style'         => $box_style,
		'style_targets' => array(
			'@layout'     => ' > .mg-card__body',
			'aspectRatio' => ' .mg-card__media img',
		),
		'props'         => array(
			'media' => array(
				'type'    => 'media',
				'label'   => __( 'Image', 'midground-builder' ),
				'dynamic' => array( 'media' ),
			),
			'link'  => array(
				'type'    => 'link',
				'label'   => __( 'Card link', 'midground-builder' ),
				'dynamic' => array( 'url' ),
				'help'    => __( 'The first heading becomes the link and the whole card is clickable.', 'midground-builder' ),
			),
			'style' => array(
				'type'    => 'segmented',
				'label'   => __( 'Look', 'midground-builder' ),
				'options' => array(
					'plain'   => __( 'Plain', 'midground-builder' ),
					'framed'  => __( 'Framed', 'midground-builder' ),
					'raised'  => __( 'Raised', 'midground-builder' ),
				),
				'default' => 'framed',
			),
		),
		'preset'        => array(
			'style'    => array( 'base' => array( 'aspectRatio' => '3/2' ) ),
			'children' => array(
				array(
					'type'  => 'heading',
					'props' => array(
						'text'  => __( 'Card title', 'midground-builder' ),
						'level' => 'h3',
					),
				),
				array(
					'type'  => 'text',
					'props' => array( 'content' => '<p>' . __( 'A short description that helps people decide to read on.', 'midground-builder' ) . '</p>' ),
				),
			),
		),
		'render'        => static function ( array $node, array $props, Context $ctx, Renderer $r ): string {
			$media = is_array( $props['media'] ?? null ) ? $props['media'] : null;
			$img   = $media ? '<div class="mg-card__media">' . Renderer::image( $media, array( 'size' => 'midground-card', 'decorative' => true, 'sizes' => '(max-width: 767px) 100vw, 33vw' ) ) . '</div>' : '';
			$body  = '<div class="mg-card__body"' . Renderer::attrs( $r->slot_attr( $ctx, $node ) ) . '>' . $r->children( $node, $ctx ) . '</div>';
			$link  = Renderer::link_attrs( $props['link'] ?? null );
			$extra = '';
			if ( $link && ! $ctx->is_editor() ) {
				// Stretched link named after the card's first heading, so the whole card is clickable
				// and screen readers hear one clear link.
				$label = '';
				\Midground\Model\Document::walk(
					$node['children'] ?? array(),
					static function ( $n ) use ( &$label ) {
						if ( '' === $label && 'heading' === $n['type'] && is_string( $n['props']['text'] ?? null ) ) {
							$label = wp_strip_all_tags( $n['props']['text'] );
						}
					}
				);
				$extra = '<a class="mg-stretched-link"' . Renderer::attrs( $link ) . '><span class="screen-reader-text">' . esc_html( '' !== $label ? $label : __( 'Open', 'midground-builder' ) ) . '</span></a>';
			}
			return $r->wrap(
				$node,
				$ctx,
				$img . $body . $extra,
				array(
					'class' => 'mg-card--' . $props['style'] . ( $link ? ' has-stretched-link' : '' ),
					'slot'  => false,
				)
			);
		},
	),

	array(
		'type'          => 'banner',
		'label'         => __( 'Banner', 'midground-builder' ),
		'category'      => 'blocks',
		'icon'          => 'gallery-horizontal',
		'keywords'      => array( 'image', 'overlay', 'promo', 'kampanje' ),
		'description'   => __( 'Image with a text panel on top.', 'midground-builder' ),
		'children'      => true,
		'style'         => $box_style,
		'style_targets' => array( '@layout' => ' > .mg-banner__panel' ),
		'props'         => array(
			'media'    => array(
				'type'    => 'media',
				'label'   => __( 'Image', 'midground-builder' ),
				'dynamic' => array( 'media' ),
			),
			'position' => array(
				'type'    => 'select',
				'label'   => __( 'Text panel position', 'midground-builder' ),
				'options' => array(
					'start-end'    => __( 'Bottom left', 'midground-builder' ),
					'center-center' => __( 'Center', 'midground-builder' ),
					'end-end'      => __( 'Bottom right', 'midground-builder' ),
					'start-start'  => __( 'Top left', 'midground-builder' ),
				),
				'default' => 'start-end',
			),
			'panel'    => array(
				'type'    => 'segmented',
				'label'   => __( 'Panel', 'midground-builder' ),
				'options' => array(
					'solid' => __( 'Solid', 'midground-builder' ),
					'none'  => __( 'Text only', 'midground-builder' ),
				),
				'default' => 'solid',
			),
		),
		'preset'        => array(
			'style'    => array(
				'base'   => array( 'minHeight' => '440px' ),
				'mobile' => array( 'minHeight' => '360px' ),
			),
			'children' => array(
				array(
					'type'  => 'heading',
					'props' => array(
						'text'  => __( 'New this season', 'midground-builder' ),
						'level' => 'h2',
					),
				),
				array(
					'type'  => 'button',
					'props' => array(
						'text'    => __( 'Discover', 'midground-builder' ),
						'variant' => 'outline',
					),
				),
			),
		),
		'render'        => static function ( array $node, array $props, Context $ctx, Renderer $r ): string {
			$media = is_array( $props['media'] ?? null ) ? $props['media'] : null;
			$img   = $media ? '<div class="mg-banner__media" aria-hidden="true">' . Renderer::image( $media, array( 'size' => 'midground-wide', 'decorative' => true, 'sizes' => '100vw' ) ) . '</div>' : '';
			list( $x, $y ) = array_pad( explode( '-', (string) $props['position'] ), 2, 'end' );
			$panel         = '<div class="mg-banner__panel is-' . esc_attr( $props['panel'] ) . '"' . Renderer::attrs( $r->slot_attr( $ctx, $node ) ) . '>' . $r->children( $node, $ctx ) . '</div>';
			return $r->wrap(
				$node,
				$ctx,
				$img . $panel,
				array(
					'class' => 'mg-banner--x-' . sanitize_html_class( $x ) . ' mg-banner--y-' . sanitize_html_class( $y ),
					'slot'  => false,
				)
			);
		},
	),

	array(
		'type'        => 'quote',
		'label'       => __( 'Quote', 'midground-builder' ),
		'category'    => 'blocks',
		'icon'        => 'quote',
		'keywords'    => array( 'testimonial', 'review', 'citation', 'sitat' ),
		'description' => __( 'Quotation or testimonial with the person’s name.', 'midground-builder' ),
		'tag'         => 'figure',
		'inline'      => array( 'quote', 'name', 'role' ),
		'style'       => array( 'spacing', 'size', 'typography', 'background', 'border', 'position', 'appearance' ),
		'props'       => array(
			'quote'  => array(
				'type'    => 'inline',
				'label'   => __( 'Quote', 'midground-builder' ),
				'default' => __( 'They understood what we wanted before we could say it ourselves.', 'midground-builder' ),
			),
			'name'   => array(
				'type'    => 'inline',
				'label'   => __( 'Name', 'midground-builder' ),
				'default' => __( 'Ingrid Solheim', 'midground-builder' ),
			),
			'role'   => array(
				'type'    => 'inline',
				'label'   => __( 'Role or company', 'midground-builder' ),
				'default' => __( 'Director, Fjordhus', 'midground-builder' ),
			),
			'avatar' => array(
				'type'  => 'media',
				'label' => __( 'Portrait', 'midground-builder' ),
			),
			'look'   => array(
				'type'    => 'segmented',
				'label'   => __( 'Look', 'midground-builder' ),
				'options' => array(
					'plain' => __( 'Plain', 'midground-builder' ),
					'rule'  => __( 'Side rule', 'midground-builder' ),
					'large' => __( 'Large', 'midground-builder' ),
				),
				'default' => 'rule',
			),
		),
		'render'      => static function ( array $node, array $props, Context $ctx, Renderer $r ): string {
			$avatar = is_array( $props['avatar'] ?? null ) ? Renderer::image( $props['avatar'], array( 'size' => 'thumbnail', 'decorative' => true, 'class' => 'mg-quote__avatar' ) ) : '';
			$html   = '<blockquote class="mg-quote__text"><p' . Renderer::attrs( $r->inline_attr( $ctx, 'quote' ) ) . '>' . Renderer::inline( $props['quote'] ) . '</p></blockquote>';
			$name   = trim( (string) $props['name'] );
			$role   = trim( (string) $props['role'] );
			if ( '' !== $name || '' !== $role || $avatar || $ctx->is_editor() ) {
				$html .= '<figcaption class="mg-quote__by">' . $avatar . '<span><cite' . Renderer::attrs( $r->inline_attr( $ctx, 'name' ) ) . '>' . Renderer::inline( $name ) . '</cite><span class="mg-quote__role"' . Renderer::attrs( $r->inline_attr( $ctx, 'role' ) ) . '>' . Renderer::inline( $role ) . '</span></span></figcaption>';
			}
			return $r->wrap( $node, $ctx, $html, array( 'tag' => 'figure', 'class' => 'mg-quote--' . $props['look'] ) );
		},
	),

	array(
		'type'        => 'pricelist',
		'label'       => __( 'Price list', 'midground-builder' ),
		'category'    => 'blocks',
		'icon'        => 'badge-dollar-sign',
		'keywords'    => array( 'prices', 'menu', 'plans', 'services', 'prisliste', 'pricing' ),
		'description' => __( 'Services or plans with prices, as a list or as plan cards.', 'midground-builder' ),
		'style'       => array( 'layout', 'spacing', 'size', 'typography', 'background', 'border', 'position', 'appearance' ),
		'style_vars'  => array(
			'planColumns' => array(
				'group' => 'layout',
				'kind'  => 'integer',
				'min'   => 1,
				'max'   => 4,
				'label' => __( 'Plans per row', 'midground-builder' ),
				'var'   => '--mg-plan-cols',
			),
		),
		'props'       => array(
			'layout'   => array(
				'type'    => 'segmented',
				'label'   => __( 'Layout', 'midground-builder' ),
				'options' => array(
					'list'  => __( 'List', 'midground-builder' ),
					'plans' => __( 'Plan cards', 'midground-builder' ),
				),
				'default' => 'list',
			),
			'currency' => array(
				'type'    => 'text',
				'label'   => __( 'Price prefix or suffix', 'midground-builder' ),
				'default' => '',
				'help'    => __( 'Shown with every price, e.g. “kr” or “/month”. Leave empty if prices include it.', 'midground-builder' ),
			),
			'items'    => array(
				'type'       => 'repeater',
				'label'      => __( 'Items', 'midground-builder' ),
				'titleField' => 'name',
				'addLabel'   => __( 'Add item', 'midground-builder' ),
				'fields'     => array(
					'name'        => array(
						'type'  => 'text',
						'label' => __( 'Name', 'midground-builder' ),
					),
					'price'       => array(
						'type'  => 'text',
						'label' => __( 'Price', 'midground-builder' ),
					),
					'description' => array(
						'type'  => 'textarea',
						'label' => __( 'Description', 'midground-builder' ),
					),
					'features'    => array(
						'type'  => 'textarea',
						'label' => __( 'Features (one per line, plan cards)', 'midground-builder' ),
					),
					'badge'       => array(
						'type'  => 'text',
						'label' => __( 'Badge', 'midground-builder' ),
					),
					'highlight'   => array(
						'type'  => 'toggle',
						'label' => __( 'Highlight', 'midground-builder' ),
					),
					'link'        => array(
						'type'  => 'link',
						'label' => __( 'Button link (plan cards)', 'midground-builder' ),
					),
					'button'      => array(
						'type'  => 'text',
						'label' => __( 'Button text', 'midground-builder' ),
					),
				),
				'default'    => array(
					array(
						'_id'         => 'pla1bc01',
						'name'        => __( 'Consultation', 'midground-builder' ),
						'price'       => '950',
						'description' => __( 'One hour, on site or online.', 'midground-builder' ),
					),
					array(
						'_id'         => 'pla1bc02',
						'name'        => __( 'Concept', 'midground-builder' ),
						'price'       => '12 500',
						'description' => __( 'Mood board, plan drawing and material list.', 'midground-builder' ),
						'badge'       => __( 'Popular', 'midground-builder' ),
					),
					array(
						'_id'         => 'pla1bc03',
						'name'        => __( 'Full project', 'midground-builder' ),
						'price'       => __( 'From 48 000', 'midground-builder' ),
						'description' => __( 'From first sketch to finished room.', 'midground-builder' ),
					),
				),
			),
		),
		'render'      => static function ( array $node, array $props, Context $ctx, Renderer $r ): string {
			$items = is_array( $props['items'] ?? null ) ? $props['items'] : array();
			$unit  = trim( (string) $props['currency'] );
			$fmt   = static function ( $price ) use ( $unit ) {
				$price = trim( (string) $price );
				if ( '' === $price || '' === $unit ) {
					return esc_html( $price );
				}
				return esc_html( $price ) . ' <span class="mg-price__unit">' . esc_html( $unit ) . '</span>';
			};
			if ( 'plans' === $props['layout'] ) {
				$html = '<ul class="mg-plans" role="list">';
				foreach ( $items as $it ) {
					$features = array_filter( array_map( 'trim', explode( "\n", (string) ( $it['features'] ?? '' ) ) ) );
					$html    .= '<li class="mg-plan' . ( ! empty( $it['highlight'] ) ? ' is-highlight' : '' ) . '">';
					$html    .= ! empty( $it['badge'] ) ? '<span class="mg-plan__badge">' . esc_html( $it['badge'] ) . '</span>' : '';
					$html    .= '<h3 class="mg-plan__name">' . esc_html( $it['name'] ?? '' ) . '</h3>';
					$html    .= '<p class="mg-plan__price">' . $fmt( $it['price'] ?? '' ) . '</p>';
					$html    .= ! empty( $it['description'] ) ? '<p class="mg-plan__desc">' . esc_html( $it['description'] ) . '</p>' : '';
					if ( $features ) {
						$html .= '<ul class="mg-plan__features">';
						foreach ( $features as $f ) {
							$html .= '<li>' . Icons::svg( 'check' ) . '<span>' . esc_html( $f ) . '</span></li>';
						}
						$html .= '</ul>';
					}
					$link = Renderer::link_attrs( $it['link'] ?? null );
					if ( $link ) {
						$html .= '<a class="mg-button mg-button--' . ( ! empty( $it['highlight'] ) ? 'solid' : 'outline' ) . ' mg-button--m"' . Renderer::attrs( $link ) . '>' . esc_html( ! empty( $it['button'] ) ? $it['button'] : __( 'Choose', 'midground-builder' ) ) . '</a>';
					}
					$html .= '</li>';
				}
				$html .= '</ul>';
			} else {
				$html = '<dl class="mg-pricelist__list">';
				foreach ( $items as $it ) {
					$html .= '<div class="mg-pricelist__row' . ( ! empty( $it['highlight'] ) ? ' is-highlight' : '' ) . '">';
					$html .= '<dt><span class="mg-pricelist__name">' . esc_html( $it['name'] ?? '' ) . '</span>' . ( ! empty( $it['badge'] ) ? ' <span class="mg-plan__badge">' . esc_html( $it['badge'] ) . '</span>' : '' ) . '</dt>';
					$html .= '<dd class="mg-pricelist__price">' . $fmt( $it['price'] ?? '' ) . '</dd>';
					if ( ! empty( $it['description'] ) ) {
						$html .= '<dd class="mg-pricelist__desc">' . esc_html( $it['description'] ) . '</dd>';
					}
					$html .= '</div>';
				}
				$html .= '</dl>';
			}
			return $r->wrap( $node, $ctx, $html, array( 'class' => 'mg-pricelist--' . $props['layout'] ) );
		},
	),

	array(
		'type'          => 'cta',
		'label'         => __( 'Call to action', 'midground-builder' ),
		'category'      => 'blocks',
		'icon'          => 'megaphone',
		'keywords'      => array( 'action', 'contact', 'signup', 'handling' ),
		'description'   => __( 'Focused block that asks for one action.', 'midground-builder' ),
		'tag'           => 'section',
		'tags'          => array( 'section', 'aside', 'div' ),
		'children'      => true,
		'style'         => $box_style,
		'props'         => array(
			'layout' => array(
				'type'    => 'segmented',
				'label'   => __( 'Layout', 'midground-builder' ),
				'options' => array(
					'stacked' => __( 'Stacked', 'midground-builder' ),
					'split'   => __( 'Text left, action right', 'midground-builder' ),
				),
				'default' => 'split',
			),
		),
		'preset'        => array(
			'style'    => array(
				'base' => array(
					'paddingTop'    => 'var(--mg-s-7)',
					'paddingBottom' => 'var(--mg-s-7)',
					'paddingLeft'   => 'var(--mg-s-7)',
					'paddingRight'  => 'var(--mg-s-7)',
					'bgColor'       => 'var(--mg-c-depth)',
					'color'         => 'var(--mg-c-white)',
					'radius'        => 'var(--mg-r-l)',
				),
			),
			'children' => array(
				array(
					'type'  => 'heading',
					'props' => array(
						'text'  => __( 'Ready when you are', 'midground-builder' ),
						'level' => 'h2',
					),
				),
				array(
					'type'  => 'button',
					'props' => array(
						'text'    => __( 'Book a meeting', 'midground-builder' ),
						'variant' => 'solid',
						'icon'    => 'arrow-right',
					),
					'style' => array(
						'base' => array(
							'bgColor'     => 'var(--mg-c-white)',
							'color'       => 'var(--mg-c-ink)',
							'borderColor' => 'var(--mg-c-white)',
						),
					),
				),
			),
		),
		'render'        => static function ( array $node, array $props, Context $ctx, Renderer $r ): string {
			return $r->wrap( $node, $ctx, $r->children( $node, $ctx ), array( 'class' => 'mg-cta--' . $props['layout'] ) );
		},
	),

	array(
		'type'        => 'feature',
		'label'       => __( 'Feature', 'midground-builder' ),
		'category'    => 'blocks',
		'icon'        => 'sparkles',
		'keywords'    => array( 'icon box', 'benefit', 'service', 'usp', 'fordel' ),
		'description' => __( 'Icon with a short title and text.', 'midground-builder' ),
		'inline'      => array( 'title', 'text' ),
		'style'       => array( 'spacing', 'size', 'typography', 'background', 'border', 'position', 'appearance', 'hover' ),
		'style_vars'  => array(
			'iconColor' => array(
				'group' => 'typography',
				'kind'  => 'color',
				'label' => __( 'Icon color', 'midground-builder' ),
				'var'   => '--mg-feature-icon',
			),
		),
		'props'       => array(
			'icon'   => array(
				'type'    => 'icon',
				'label'   => __( 'Icon', 'midground-builder' ),
				'default' => 'layers',
			),
			'title'  => array(
				'type'    => 'inline',
				'label'   => __( 'Title', 'midground-builder' ),
				'default' => __( 'Built in layers', 'midground-builder' ),
			),
			'text'   => array(
				'type'    => 'inline',
				'label'   => __( 'Text', 'midground-builder' ),
				'default' => __( 'Explain the benefit in a sentence or two.', 'midground-builder' ),
			),
			'level'  => array(
				'type'    => 'segmented',
				'label'   => __( 'Title level', 'midground-builder' ),
				'options' => array(
					'h2' => 'H2',
					'h3' => 'H3',
					'h4' => 'H4',
					'p'  => 'P',
				),
				'default' => 'h3',
			),
			'layout' => array(
				'type'    => 'segmented',
				'label'   => __( 'Icon position', 'midground-builder' ),
				'options' => array(
					'top'  => __( 'Above', 'midground-builder' ),
					'side' => __( 'Beside', 'midground-builder' ),
				),
				'default' => 'top',
			),
			'link'   => array(
				'type'  => 'link',
				'label' => __( 'Link', 'midground-builder' ),
			),
		),
		'render'      => static function ( array $node, array $props, Context $ctx, Renderer $r ): string {
			$tag   = in_array( $props['level'], array( 'h2', 'h3', 'h4', 'p' ), true ) ? $props['level'] : 'h3';
			$title = Renderer::inline( $props['title'] );
			$link  = Renderer::link_attrs( $props['link'] ?? null );
			if ( $link ) {
				$title = '<a' . Renderer::attrs( $link ) . '>' . $title . '</a>';
			}
			$html = ( '' !== (string) ( $props['icon'] ?? '' ) ? '<span class="mg-feature__icon" aria-hidden="true">' . Icons::svg( (string) $props['icon'] ) . '</span>' : '' )
				. '<div class="mg-feature__body"><' . $tag . ' class="mg-feature__title"' . Renderer::attrs( $link ? array() : $r->inline_attr( $ctx, 'title' ) ) . '>' . $title . '</' . $tag . '>'
				. '<p class="mg-feature__text"' . Renderer::attrs( $r->inline_attr( $ctx, 'text' ) ) . '>' . Renderer::inline( $props['text'] ) . '</p></div>';
			return $r->wrap( $node, $ctx, $html, array( 'class' => 'mg-feature--' . $props['layout'] . ( $link ? ' has-link' : '' ) ) );
		},
	),
);
