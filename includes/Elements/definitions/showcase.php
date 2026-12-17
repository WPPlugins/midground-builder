<?php
/**
 * Showcase elements: icon boxes (single and as a group), with pill, card,
 * simple and key-figure styles and numbers that count up.
 *
 * @package Midground
 */

use Midground\Media\Icons;
use Midground\Render\Context;
use Midground\Render\Renderer;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- loaded inside a method (the registry or the library), so these variables are local.

if ( ! function_exists( 'midground_iconbox_variants' ) ) :
	/**
	 * Icon box styles.
	 */
	function midground_iconbox_variants(): array {
		return array(
			'pill'   => __( 'Pill', 'midground-builder' ),
			'card'   => __( 'Card', 'midground-builder' ),
			'simple' => __( 'Simple', 'midground-builder' ),
			'stat'   => __( 'Key figure', 'midground-builder' ),
		);
	}

	/**
	 * A number as written in the site language (10 000 in Norwegian, 10,000 in English).
	 *
	 * @param string $raw Number as typed.
	 * @return array{0: string, 1: float|null, 2: int} Display text, value, decimals.
	 */
	function midground_iconbox_number( string $raw ): array {
		$clean = str_replace( array( ' ', "\u{00A0}", "\u{202F}" ), '', trim( $raw ) );
		// Accept 1,5 and 1.5 as decimals; 10.000 / 10,000 as thousands.
		if ( preg_match( '/^-?\d{1,3}([.,]\d{3})+$/', $clean ) ) {
			$clean = str_replace( array( '.', ',' ), '', $clean );
		}
		$clean = str_replace( ',', '.', $clean );
		if ( '' === $clean || ! is_numeric( $clean ) ) {
			return array( esc_html( $raw ), null, 0 );
		}
		$decimals = str_contains( $clean, '.' ) ? min( 3, strlen( substr( $clean, strpos( $clean, '.' ) + 1 ) ) ) : 0;
		$value    = (float) $clean;
		return array( esc_html( number_format_i18n( $value, $decimals ) ), $value, $decimals );
	}

	/**
	 * Five stars filled to a rating (fractions too). Decorative: the rating is
	 * also written out for screen readers next to it.
	 *
	 * @param float $rating 0–5.
	 */
	function midground_stars( float $rating ): string {
		$star = '<svg viewBox="0 0 24 24" width="1em" height="1em" focusable="false"><path d="M12 2.6l2.9 5.9 6.5.9-4.7 4.6 1.1 6.5L12 17.4l-5.8 3.1 1.1-6.5L2.6 9.4l6.5-.9z"/></svg>';
		$row  = str_repeat( $star, 5 );
		$pct  = max( 0, min( 100, round( $rating / 5 * 100, 1 ) ) );
		return '<span class="mg-stars" aria-hidden="true" style="--mg-stars:' . esc_attr( (string) $pct ) . '%"><span class="mg-stars__bg">' . $row . '</span><span class="mg-stars__fg">' . $row . '</span></span>';
	}
endif;

$iconbox_style = array( 'spacing', 'size', 'typography', 'background', 'border', 'position', 'appearance', 'hover' );

return array(
	array(
		'type'        => 'iconbox',
		'label'       => __( 'Icon box', 'midground-builder' ),
		'category'    => 'blocks',
		'icon'        => 'badge-check',
		'keywords'    => array( 'icon box', 'badge', 'pill', 'usp', 'stat', 'key figure', 'number', 'counter', 'ikonboks', 'nøkkeltall', 'merke' ),
		'description' => __( 'Icon with a short text: as a pill, a card, simple, or a key figure that counts up.', 'midground-builder' ),
		'inline'      => array( 'title', 'text' ),
		'style'       => $iconbox_style,
		'style_vars'  => array(
			'iconColor' => array(
				'group' => 'typography',
				'kind'  => 'color',
				'label' => __( 'Icon color', 'midground-builder' ),
				'var'   => '--mg-ib-icon',
			),
			'iconBg'    => array(
				'group' => 'background',
				'kind'  => 'color',
				'label' => __( 'Icon background', 'midground-builder' ),
				'var'   => '--mg-ib-icon-bg',
			),
			'iconSize'  => array(
				'group' => 'size',
				'kind'  => 'length',
				'label' => __( 'Icon size', 'midground-builder' ),
				'var'   => '--mg-ib-icon-size',
			),
			'numberColor' => array(
				'group' => 'typography',
				'kind'  => 'color',
				'label' => __( 'Number color', 'midground-builder' ),
				'var'   => '--mg-ib-number',
			),
		),
		'props'       => array(
			'title'   => array(
				'type'    => 'inline',
				'label'   => __( 'Text', 'midground-builder' ),
				'default' => __( 'Fast delivery', 'midground-builder' ),
			),
			'text'    => array(
				'type'  => 'inline',
				'label' => __( 'Small text (optional)', 'midground-builder' ),
			),
			'icon'    => array(
				'type'    => 'icon',
				'label'   => __( 'Icon', 'midground-builder' ),
				'default' => 'badge-check',
			),
			'shape'   => array(
				'type'    => 'segmented',
				'label'   => __( 'Behind the icon', 'midground-builder' ),
				'options' => array(
					'circle' => __( 'Circle', 'midground-builder' ),
					'square' => __( 'Square', 'midground-builder' ),
					'none'   => __( 'Nothing', 'midground-builder' ),
				),
				'default' => 'circle',
			),
			'number'  => array(
				'type'        => 'text',
				'label'       => __( 'Number (optional)', 'midground-builder' ),
				'placeholder' => '10000',
				'help'        => __( 'Counts up when it comes into view. Written the way your site language writes numbers.', 'midground-builder' ),
				'max'         => 20,
			),
			'prefix'  => array(
				'type'  => 'text',
				'label' => __( 'Before the number', 'midground-builder' ),
				'max'   => 12,
				'show'  => array( 'number' => true ),
			),
			'suffix'  => array(
				'type'  => 'text',
				'label' => __( 'After the number', 'midground-builder' ),
				'max'   => 12,
				'show'  => array( 'number' => true ),
			),
			'variant' => array(
				'type'    => 'select',
				'label'   => __( 'Style', 'midground-builder' ),
				'options' => array( '' => __( 'Same as the group (pill on its own)', 'midground-builder' ) ) + midground_iconbox_variants(),
				'default' => '',
			),
			'layout'  => array(
				'type'    => 'segmented',
				'label'   => __( 'Direction', 'midground-builder' ),
				'options' => array(
					''           => __( 'As group', 'midground-builder' ),
					'horizontal' => __( 'Beside', 'midground-builder' ),
					'vertical'   => __( 'Above', 'midground-builder' ),
				),
				'default' => '',
			),
			'link'    => array(
				'type'  => 'link',
				'label' => __( 'Link', 'midground-builder' ),
			),
		),
		'rerender'    => true,
		'render'      => static function ( array $node, array $props, Context $ctx, Renderer $r ): string {
			$classes = array();
			if ( isset( midground_iconbox_variants()[ $props['variant'] ?? '' ] ) ) {
				$classes[] = 'mg-iconbox--' . $props['variant'];
				$classes[] = 'has-variant';
			}
			if ( in_array( $props['layout'] ?? '', array( 'horizontal', 'vertical' ), true ) ) {
				$classes[] = 'mg-iconbox--' . $props['layout'];
				$classes[] = 'has-layout';
			}
			$shape = in_array( $props['shape'] ?? '', array( 'circle', 'square', 'none' ), true ) ? $props['shape'] : 'circle';
			$icon  = (string) ( $props['icon'] ?? '' );
			$html  = '' !== $icon ? '<span class="mg-iconbox__icon is-' . $shape . '" aria-hidden="true">' . Icons::svg( $icon ) . '</span>' : '';

			$number = '';
			$raw    = trim( (string) ( $props['number'] ?? '' ) );
			if ( '' !== $raw ) {
				list( $shown, $value, $decimals ) = midground_iconbox_number( $raw );
				$attrs = null === $value ? array() : array(
					'data-mg-count'    => (string) $value,
					'data-mg-decimals' => (string) $decimals,
				);
				if ( $attrs ) {
					$ctx->need( 'counter' );
				}
				$number = '<span class="mg-iconbox__number">' . esc_html( (string) ( $props['prefix'] ?? '' ) )
					. '<span class="mg-iconbox__count"' . Renderer::attrs( $attrs ) . '>' . $shown . '</span>'
					. esc_html( (string) ( $props['suffix'] ?? '' ) ) . '</span> ';
			}
			$title = '<span class="mg-iconbox__title"' . Renderer::attrs( $r->inline_attr( $ctx, 'title' ) ) . '>' . Renderer::inline( $props['title'] ?? '' ) . '</span>';
			$link  = Renderer::link_attrs( $props['link'] ?? null );
			$head  = $number . $title;
			if ( $link ) {
				$head      = '<a class="mg-iconbox__link"' . Renderer::attrs( $link ) . '>' . $head . '</a>';
				$classes[] = 'has-link';
			}
			$text  = trim( (string) ( $props['text'] ?? '' ) );
			$body  = '<span class="mg-iconbox__head">' . $head . '</span>';
			if ( '' !== $text || $ctx->is_editor() ) {
				$body .= '<span class="mg-iconbox__text' . ( '' === $text ? ' is-empty' : '' ) . '"' . Renderer::attrs( $r->inline_attr( $ctx, 'text' ) ) . '>' . Renderer::inline( $text ) . '</span>';
			}
			$html .= '<span class="mg-iconbox__body">' . $body . '</span>';
			return $r->wrap( $node, $ctx, $html, array( 'class' => implode( ' ', $classes ) ) );
		},
	),

	array(
		'type'        => 'iconboxes',
		'label'       => __( 'Icon boxes', 'midground-builder' ),
		'category'    => 'blocks',
		'icon'        => 'blocks',
		'keywords'    => array( 'icon boxes', 'badges', 'pills', 'usp', 'key figures', 'stats', 'ikonbokser', 'nøkkeltall' ),
		'description' => __( 'A row of icon boxes that share one style. Add, remove and reorder them like any element.', 'midground-builder' ),
		'children'    => true,
		'style'       => array( 'layout', 'spacing', 'size', 'typography', 'background', 'border', 'position', 'appearance' ),
		// Shared by every box in the group (a box can still set its own).
		'style_vars'  => array(
			'iconColor'   => array(
				'group' => 'typography',
				'kind'  => 'color',
				'label' => __( 'Icon color', 'midground-builder' ),
				'var'   => '--mg-ib-icon',
			),
			'numberColor' => array(
				'group' => 'typography',
				'kind'  => 'color',
				'label' => __( 'Number color', 'midground-builder' ),
				'var'   => '--mg-ib-number',
			),
		),
		'props'       => array(
			'variant'  => array(
				'type'    => 'segmented',
				'label'   => __( 'Style', 'midground-builder' ),
				'options' => midground_iconbox_variants(),
				'default' => 'pill',
			),
			'layout'   => array(
				'type'    => 'segmented',
				'label'   => __( 'Icon', 'midground-builder' ),
				'options' => array(
					'horizontal' => __( 'Beside the text', 'midground-builder' ),
					'vertical'   => __( 'Above the text', 'midground-builder' ),
				),
				'default' => 'horizontal',
			),
			'arrange'  => array(
				'type'    => 'segmented',
				'label'   => __( 'Arrange', 'midground-builder' ),
				'options' => array(
					'row'     => __( 'In a row', 'midground-builder' ),
					'grid'    => __( 'Even columns', 'midground-builder' ),
					'stacked' => __( 'Under each other', 'midground-builder' ),
				),
				'default' => 'row',
			),
		),
		'preset'      => array(
			'children' => array(
				array(
					'type'  => 'iconbox',
					'props' => array(
						'number' => '10000',
						'suffix' => '+',
						'title'  => __( 'products', 'midground-builder' ),
						'icon'   => 'package',
					),
				),
				array(
					'type'  => 'iconbox',
					'props' => array(
						'number' => '24',
						'title'  => __( 'years of experience', 'midground-builder' ),
						'icon'   => 'award',
					),
				),
				array(
					'type'  => 'iconbox',
					'props' => array(
						'title' => __( 'Expert advice available', 'midground-builder' ),
						'icon'  => 'message-circle',
					),
				),
			),
		),
		'render'      => static function ( array $node, array $props, Context $ctx, Renderer $r ): string {
			$variant = isset( midground_iconbox_variants()[ $props['variant'] ?? '' ] ) ? $props['variant'] : 'pill';
			$layout  = 'vertical' === ( $props['layout'] ?? '' ) ? 'vertical' : 'horizontal';
			$arrange = in_array( $props['arrange'] ?? '', array( 'row', 'grid', 'stacked' ), true ) ? $props['arrange'] : 'row';
			return $r->wrap(
				$node,
				$ctx,
				$r->children( $node, $ctx ),
				array( 'class' => 'mg-iconboxes--' . $variant . ' mg-iconboxes--' . $layout . ' mg-iconboxes--' . $arrange )
			);
		},
	),

	array(
		'type'        => 'reviews',
		'label'       => __( 'Reviews', 'midground-builder' ),
		'category'    => 'blocks',
		'icon'        => 'star',
		'keywords'    => array( 'reviews', 'rating', 'stars', 'testimonials', 'trust', 'anmeldelser', 'omtaler', 'stjerner' ),
		'description' => __( 'Star rating and what customers say: a compact summary, cards, a carousel or one featured review.', 'midground-builder' ),
		'style'       => array( 'layout', 'spacing', 'size', 'typography', 'background', 'border', 'position', 'appearance' ),
		'style_vars'  => array(
			'starColor' => array(
				'group' => 'typography',
				'kind'  => 'color',
				'label' => __( 'Star color', 'midground-builder' ),
				'var'   => '--mg-star',
			),
			'cardBg'    => array(
				'group' => 'background',
				'kind'  => 'color',
				'label' => __( 'Card background', 'midground-builder' ),
				'var'   => '--mg-review-bg',
			),
		),
		'props'       => array(
			'source'     => array(
				'type'    => 'segmented',
				'label'   => __( 'Reviews from', 'midground-builder' ),
				'options' => array(
					'manual'     => __( 'Typed in', 'midground-builder' ),
					'google'     => 'Google',
				),
				'default' => 'manual',
				'help'    => __( 'Google reviews need your own API key under Midground → Settings. They are fetched by your server and refreshed twice a day.', 'midground-builder' ),
			),
			'placeId'    => array(
				'type'        => 'text',
				'label'       => __( 'Google place ID', 'midground-builder' ),
				'placeholder' => 'ChIJ…',
				'help'        => __( 'Find it with Google’s Place ID Finder.', 'midground-builder' ),
				'max'         => 200,
				'show'        => array( 'source' => 'google' ),
			),
			'view'       => array(
				'type'    => 'select',
				'label'   => __( 'Show as', 'midground-builder' ),
				'options' => array(
					'summary'  => __( 'Summary: stars, rating and count', 'midground-builder' ),
					'cards'    => __( 'Review cards', 'midground-builder' ),
					'carousel' => __( 'Carousel', 'midground-builder' ),
					'featured' => __( 'One featured review', 'midground-builder' ),
				),
				'default' => 'summary',
			),
			'size'       => array(
				'type'    => 'segmented',
				'label'   => __( 'Size', 'midground-builder' ),
				'options' => array(
					's' => 'S',
					'm' => 'M',
					'l' => 'L',
				),
				'default' => 'm',
				'show'    => array( 'view' => 'summary' ),
			),
			'direction'  => array(
				'type'    => 'segmented',
				'label'   => __( 'Direction', 'midground-builder' ),
				'options' => array(
					'horizontal' => __( 'In a line', 'midground-builder' ),
					'vertical'   => __( 'Stacked', 'midground-builder' ),
				),
				'default' => 'horizontal',
				'show'    => array( 'view' => 'summary' ),
			),
			'arrange'    => array(
				'type'    => 'segmented',
				'label'   => __( 'Arrange', 'midground-builder' ),
				'options' => array(
					'grid' => __( 'Grid', 'midground-builder' ),
					'list' => __( 'List', 'midground-builder' ),
				),
				'default' => 'grid',
				'show'    => array( 'view' => 'cards' ),
			),
			'featured'   => array(
				'type'    => 'number',
				'label'   => __( 'Which review (number in the list)', 'midground-builder' ),
				'min'     => 1,
				'max'     => 60,
				'default' => 1,
				'integer' => true,
				'show'    => array( 'view' => 'featured' ),
			),
			'withSummary' => array(
				'type'    => 'toggle',
				'label'   => __( 'Summary above the reviews', 'midground-builder' ),
				'default' => true,
				'show'    => array( 'view' => array( 'cards', 'carousel', 'featured' ) ),
			),
			'rating'     => array(
				'type'        => 'text',
				'label'       => __( 'Overall rating', 'midground-builder' ),
				'placeholder' => __( 'Average of the reviews below', 'midground-builder' ),
				'help'        => __( 'For example 4.7 – from your Google page.', 'midground-builder' ),
				'max'         => 6,
			),
			'count'      => array(
				'type'        => 'text',
				'label'       => __( 'Number of reviews', 'midground-builder' ),
				'placeholder' => __( 'Number of reviews below', 'midground-builder' ),
				'help'        => __( 'For example “350+”.', 'midground-builder' ),
				'max'         => 12,
			),
			'countLabel' => array(
				'type'    => 'text',
				'label'   => __( 'Word after the number', 'midground-builder' ),
				'default' => __( 'reviews', 'midground-builder' ),
				'max'     => 40,
			),
			'link'       => array(
				'type'  => 'link',
				'label' => __( 'Link to all reviews', 'midground-builder' ),
			),
			'showDate'   => array(
				'type'    => 'toggle',
				'label'   => __( 'Show dates', 'midground-builder' ),
				'default' => true,
				'show'    => array( 'view' => array( 'cards', 'carousel', 'featured' ) ),
			),
			'items'      => array(
				'type'       => 'repeater',
				'label'      => __( 'Reviews', 'midground-builder' ),
				'titleField' => 'name',
				'addLabel'   => __( 'Add review', 'midground-builder' ),
				'show'       => array( 'source' => 'manual' ),
				'fields'     => array(
					'name'   => array(
						'type'  => 'text',
						'label' => __( 'Name', 'midground-builder' ),
						'max'   => 80,
					),
					'rating' => array(
						'type'    => 'range',
						'label'   => __( 'Stars', 'midground-builder' ),
						'min'     => 1,
						'max'     => 5,
						'step'    => 0.5,
						'default' => 5,
					),
					'text'   => array(
						'type'  => 'textarea',
						'label' => __( 'Review', 'midground-builder' ),
						'max'   => 2000,
					),
					'date'   => array(
						'type'  => 'text',
						'label' => __( 'Date', 'midground-builder' ),
						'max'   => 40,
					),
					'source' => array(
						'type'  => 'text',
						'label' => __( 'From (e.g. Google)', 'midground-builder' ),
						'max'   => 40,
					),
					'avatar' => array(
						'type'  => 'media',
						'label' => __( 'Photo (optional)', 'midground-builder' ),
					),
				),
				'default'    => array(
					array(
						'_id'    => 'rev1ab01',
						'name'   => 'Ingrid H.',
						'rating' => 5,
						'text'   => __( 'Friendly, quick and exactly what we needed. We will be back.', 'midground-builder' ),
						'date'   => __( 'March 2026', 'midground-builder' ),
						'source' => 'Google',
					),
					array(
						'_id'    => 'rev1ab02',
						'name'   => 'Jonas M.',
						'rating' => 5,
						'text'   => __( 'Great advice and a fair price. Everything arrived on time.', 'midground-builder' ),
						'date'   => __( 'February 2026', 'midground-builder' ),
						'source' => 'Google',
					),
					array(
						'_id'    => 'rev1ab03',
						'name'   => 'Sara L.',
						'rating' => 4,
						'text'   => __( 'Very happy with the result. A little wait at the start, then it went fast.', 'midground-builder' ),
						'date'   => __( 'January 2026', 'midground-builder' ),
						'source' => 'Google',
					),
				),
			),
		),
		'rerender'    => true,
		'render'      => static function ( array $node, array $props, Context $ctx, Renderer $r ): string {
			$items  = array_values( array_filter( is_array( $props['items'] ?? null ) ? $props['items'] : array(), 'is_array' ) );
			$view   = in_array( $props['view'] ?? '', array( 'summary', 'cards', 'carousel', 'featured' ), true ) ? $props['view'] : 'summary';
			$remote = null;
			// Reviews set to a service Midground no longer reads (Trustpilot, before 1.4.2) show the ones typed in.
			$source = 'google' === ( $props['source'] ?? '' ) ? 'google' : 'manual';
			if ( 'manual' !== $source ) {
				$remote = \Midground\Integrations\Reviews::get( $source, (string) ( $props['placeId'] ?? '' ) );
				if ( is_wp_error( $remote ) ) {
					return $ctx->is_editor() ? $r->wrap( $node, $ctx, '<p class="mg-placeholder"><span>' . esc_html( $remote->get_error_message() ) . '</span></p>' ) : '';
				}
				$items = $remote['items'];
			}

			// Overall rating: as typed, else from the service, else the average of the reviews.
			$typed  = str_replace( ',', '.', trim( (string) ( $props['rating'] ?? '' ) ) );
			$rating = is_numeric( $typed ) ? (float) $typed : ( $remote ? (float) $remote['rating'] : ( $items ? array_sum( array_map( static fn( $i ) => (float) ( $i['rating'] ?? 5 ), $items ) ) / count( $items ) : 0 ) );
			$rating = max( 0, min( 5, $rating ) );
			$count  = trim( (string) ( $props['count'] ?? '' ) );
			$count  = '' !== $count ? $count : number_format_i18n( $remote ? (int) $remote['count'] : count( $items ) );
			$label  = (string) ( $props['countLabel'] ?? '' );
			$shown  = number_format_i18n( $rating, 1 );

			$summary = '<div class="mg-reviews__summary">' . midground_stars( $rating )
				. '<span class="mg-reviews__score" aria-hidden="true">' . esc_html( $shown ) . '</span>'
				. '<span class="mg-reviews__count" aria-hidden="true">' . esc_html( trim( $count . ' ' . $label ) ) . '</span>'
				/* translators: 1: rating, 2: number of reviews and the word after it */
				. '<span class="screen-reader-text">' . esc_html( sprintf( __( 'Rated %1$s out of 5 from %2$s', 'midground-builder' ), $shown, trim( $count . ' ' . $label ) ) ) . '</span></div>';
			$link = Renderer::link_attrs( $props['link'] ?? null );
			if ( $link ) {
				$summary = '<a class="mg-reviews__summary-link"' . Renderer::attrs( $link ) . '>' . $summary . '</a>';
			}

			$card = static function ( array $it, string $tag = 'li' ) use ( $props ): string {
				$stars  = max( 0, min( 5, (float) ( $it['rating'] ?? 5 ) ) );
				$avatar = '';
				if ( ! empty( $it['avatar'] ) && is_array( $it['avatar'] ) ) {
					$src    = ! empty( $it['avatar']['id'] ) ? (string) wp_get_attachment_image_url( (int) $it['avatar']['id'], 'thumbnail' ) : (string) ( $it['avatar']['url'] ?? '' );
					$avatar = $src ? '<img class="mg-review__avatar" src="' . esc_url( $src ) . '" alt="" width="40" height="40" loading="lazy" decoding="async">' : '';
				}
				$meta = array();
				if ( ! empty( $props['showDate'] ) && ! empty( $it['date'] ) ) {
					$meta[] = esc_html( (string) $it['date'] );
				}
				if ( ! empty( $it['source'] ) ) {
					$meta[] = esc_html( (string) $it['source'] );
				}
				$shown = number_format_i18n( $stars, fmod( $stars, 1 ) ? 1 : 0 );
				return '<' . $tag . ' class="mg-review">'
					. midground_stars( $stars )
					/* translators: %s: rating */
					. '<span class="screen-reader-text">' . esc_html( sprintf( __( '%s out of 5 stars', 'midground-builder' ), $shown ) ) . '</span>'
					. '<blockquote class="mg-review__text"><p>' . nl2br( esc_html( (string) ( $it['text'] ?? '' ) ) ) . '</p></blockquote>'
					. '<footer class="mg-review__by">' . $avatar . '<span><cite class="mg-review__name">' . esc_html( (string) ( $it['name'] ?? '' ) ) . '</cite>'
					. ( $meta ? '<span class="mg-review__meta">' . implode( ' · ', $meta ) . '</span>' : '' ) . '</span></footer>'
					. '</' . $tag . '>';
			};

			$classes = array( 'mg-reviews--' . $view );
			$head    = ! empty( $props['withSummary'] ) && 'summary' !== $view ? $summary : '';
			switch ( $view ) {
				case 'summary':
					$classes[] = 'mg-reviews--' . ( in_array( $props['size'] ?? '', array( 's', 'm', 'l' ), true ) ? $props['size'] : 'm' );
					$classes[] = 'mg-reviews--' . ( 'vertical' === ( $props['direction'] ?? '' ) ? 'vertical' : 'horizontal' );
					$html      = $summary;
					break;
				case 'featured':
					$index = max( 1, (int) ( $props['featured'] ?? 1 ) ) - 1;
					$it    = $items[ $index ] ?? ( $items[0] ?? null );
					$html  = $head . ( $it ? $card( $it, 'figure' ) : '' );
					break;
				case 'carousel':
					$ctx->need( 'carousel' );
					$list = '';
					foreach ( $items as $it ) {
						$list .= $card( $it );
					}
					$html = $head . '<div class="mg-carousel" data-mg-carousel>'
						. '<ul class="mg-carousel__track mg-reviews__list" tabindex="0" aria-label="' . esc_attr__( 'Reviews', 'midground-builder' ) . '">' . $list . '</ul>'
						. '<div class="mg-carousel__nav">'
						. '<button type="button" class="mg-carousel__btn" data-mg-prev aria-label="' . esc_attr__( 'Previous reviews', 'midground-builder' ) . '">' . Icons::svg( 'chevron-left' ) . '</button>'
						. '<button type="button" class="mg-carousel__btn" data-mg-next aria-label="' . esc_attr__( 'Next reviews', 'midground-builder' ) . '">' . Icons::svg( 'chevron-right' ) . '</button>'
						. '</div></div>';
					break;
				default:
					$classes[] = 'mg-reviews--' . ( 'list' === ( $props['arrange'] ?? '' ) ? 'list' : 'grid' );
					$list      = '';
					foreach ( $items as $it ) {
						$list .= $card( $it );
					}
					$html = $head . '<ul class="mg-reviews__list" role="list">' . $list . '</ul>';
			}
			if ( $remote ) {
				// The services ask to be credited, with a link to where the reviews are.
				$credit = __( 'Reviews from Google', 'midground-builder' );
				$html  .= '<p class="mg-reviews__credit">' . ( ! empty( $remote['url'] ) ? '<a href="' . esc_url( $remote['url'] ) . '" target="_blank" rel="noopener">' . esc_html( $credit ) . '</a>' : esc_html( $credit ) ) . '</p>';
			}
			return $r->wrap( $node, $ctx, $html, array( 'class' => implode( ' ', $classes ) ) );
		},
	),
);
