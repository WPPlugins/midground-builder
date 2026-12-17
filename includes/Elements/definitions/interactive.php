<?php
/**
 * Interactive elements: popup and announcement bar.
 *
 * @package Midground
 */

use Midground\Media\Icons;
use Midground\Render\Context;
use Midground\Render\Renderer;

defined( 'ABSPATH' ) || exit;

return array(
	array(
		'type'        => 'map',
		'label'       => __( 'Map', 'midground-builder' ),
		'category'    => 'navigate',
		'icon'        => 'map-pin',
		'keywords'    => array( 'map', 'location', 'address', 'directions', 'google maps', 'openstreetmap', 'kart', 'adresse', 'veibeskrivelse' ),
		'description' => __( 'A map of your address from OpenStreetMap, or Google Maps with your own key. Loads after the visitor allows it.', 'midground-builder' ),
		'script'      => true,
		'style'       => array( 'spacing', 'size', 'border', 'position', 'appearance' ),
		'props'       => array(
			'place'    => array(
				'type'  => 'place',
				'label' => __( 'Address', 'midground-builder' ),
			),
			'provider' => array(
				'type'    => 'segmented',
				'label'   => __( 'Map from', 'midground-builder' ),
				'options' => array(
					'osm'    => 'OpenStreetMap',
					'google' => 'Google Maps',
				),
				'default' => 'osm',
				'help'    => __( 'Google Maps needs your own key under Midground → Settings.', 'midground-builder' ),
			),
			'zoom'     => array(
				'type'    => 'range',
				'label'   => __( 'Zoom', 'midground-builder' ),
				'min'     => 3,
				'max'     => 19,
				'default' => 15,
			),
		),
		'preset'      => array(
			'style' => array( 'base' => array( 'height' => '380px', 'radius' => 'var(--mg-r-l)' ) ),
		),
		'rerender'    => true,
		'render'      => static function ( array $node, array $props, Context $ctx, Renderer $r ): string {
			$place   = is_array( $props['place'] ?? null ) ? $props['place'] : array();
			$address = (string) ( $place['address'] ?? '' );
			$has_pos = isset( $place['lat'], $place['lng'] );
			$zoom    = max( 3, min( 19, (int) $props['zoom'] ) );
			$google  = 'google' === ( $props['provider'] ?? '' ) && '' !== \Midground\Admin\Keys::get( 'google_maps' );
			if ( ! $has_pos && ! ( $google && '' !== $address ) ) {
				return $ctx->is_editor() ? $r->wrap( $node, $ctx, '<p class="mg-placeholder"><span>' . esc_html__( 'Type the address under Content and press Find.', 'midground-builder' ) . '</span></p>' ) : '';
			}
			if ( $google ) {
				$q     = '' !== $address ? $address : $place['lat'] . ',' . $place['lng'];
				$embed = add_query_arg(
					array(
						'key'  => \Midground\Admin\Keys::get( 'google_maps' ),
						'q'    => rawurlencode( $q ),
						'zoom' => $zoom,
					),
					'https://www.google.com/maps/embed/v1/place'
				);
				$open  = 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode( $q );
				$name  = 'Google Maps';
			} else {
				$lat   = (float) $place['lat'];
				$lng   = (float) $place['lng'];
				// The embed wants a box around the place; half its width in degrees at this zoom.
				$dx    = 0.0125 * pow( 2, 15 - $zoom );
				$dy    = $dx * 0.55;
				$embed = 'https://www.openstreetmap.org/export/embed.html?bbox=' . rawurlencode( sprintf( '%.6f,%.6f,%.6f,%.6f', $lng - $dx, $lat - $dy, $lng + $dx, $lat + $dy ) ) . '&layer=mapnik&marker=' . rawurlencode( sprintf( '%.6f,%.6f', $lat, $lng ) );
				$open  = sprintf( 'https://www.openstreetmap.org/?mlat=%1$.6f&mlon=%2$.6f#map=%3$d/%1$.6f/%2$.6f', $lat, $lng, $zoom );
				$name  = 'OpenStreetMap';
			}
			$ctx->need( 'consent' );
			/* translators: %s: address */
			$title = '' !== $address ? sprintf( __( 'Map: %s', 'midground-builder' ), $address ) : __( 'Map', 'midground-builder' );
			$html  = '<div class="mg-map__placeholder">'
				. '<span class="mg-map__pin" aria-hidden="true">' . Icons::svg( 'map-pin' ) . '</span>'
				. ( '' !== $address ? '<address class="mg-map__address">' . esc_html( $address ) . '</address>' : '' )
				. '<button type="button" class="mg-map__load" data-mg-map-load>'
				/* translators: %s: OpenStreetMap or Google Maps */
				. esc_html( sprintf( __( 'Show map from %s', 'midground-builder' ), $name ) ) . '</button>'
				. '<a class="mg-map__open" href="' . esc_url( $open ) . '" target="_blank" rel="noopener">'
				/* translators: %s: OpenStreetMap or Google Maps */
				. esc_html( sprintf( __( 'Open in %s', 'midground-builder' ), $name ) ) . '</a>'
				. '</div>';
			return $r->wrap(
				$node,
				$ctx,
				$html,
				array(
					'attrs' => array(
						'data-mg-map'   => esc_url( $embed ),
						'data-mg-title' => $title,
						'data-mg-provider' => $google ? 'google-maps' : 'openstreetmap',
					),
				)
			);
		},
	),

	array(
		'type'        => 'announcement',
		'label'       => __( 'Announcement bar', 'midground-builder' ),
		'category'    => 'navigate',
		'icon'        => 'megaphone',
		'keywords'    => array( 'announcement', 'banner', 'notice', 'top bar', 'promo', 'kunngjøring', 'varsel' ),
		'description' => __( 'A slim bar with a short message and a link, for example at the top of the header. Visitors can close it.', 'midground-builder' ),
		'inline'      => array( 'text' ),
		'script'      => true,
		'style'       => array( 'spacing', 'typography', 'background', 'border', 'position', 'appearance' ),
		'props'       => array(
			'text'     => array(
				'type'    => 'inline',
				'label'   => __( 'Message', 'midground-builder' ),
				'default' => __( 'Free delivery on orders over 1000 kr', 'midground-builder' ),
			),
			'link'     => array(
				'type'  => 'link',
				'label' => __( 'Link', 'midground-builder' ),
			),
			'linkText' => array(
				'type'    => 'text',
				'label'   => __( 'Link text', 'midground-builder' ),
				'default' => __( 'Read more', 'midground-builder' ),
				'show'    => array( 'link' => true ),
			),
			'icon'     => array(
				'type'  => 'icon',
				'label' => __( 'Icon', 'midground-builder' ),
			),
			'close'    => array(
				'type'    => 'toggle',
				'label'   => __( 'Visitors can close it', 'midground-builder' ),
				'default' => true,
			),
			'days'     => array(
				'type'    => 'range',
				'label'   => __( 'Stays closed for (days)', 'midground-builder' ),
				'min'     => 1,
				'max'     => 365,
				'default' => 30,
				'help'    => __( 'A changed message shows again right away.', 'midground-builder' ),
				'show'    => array( 'close' => true ),
			),
		),
		'preset'      => array(
			'style' => array(
				'base' => array(
					'bgColor'   => 'var(--mg-c-ink)',
					'color'     => 'var(--mg-c-white)',
					'textAlign' => 'center',
				),
			),
		),
		'rerender'    => true,
		'render'      => static function ( array $node, array $props, Context $ctx, Renderer $r ): string {
			$text  = Renderer::inline( $props['text'] ?? '' );
			$link  = Renderer::link_attrs( $props['link'] ?? null );
			$icon  = ! empty( $props['icon'] ) ? '<span class="mg-announcement__icon" aria-hidden="true">' . Icons::svg( (string) $props['icon'] ) . '</span>' : '';
			$html  = '<p class="mg-announcement__text">' . $icon . '<span' . Renderer::attrs( $r->inline_attr( $ctx, 'text' ) ) . '>' . $text . '</span>';
			$html .= $link ? ' <a class="mg-announcement__link"' . Renderer::attrs( $link ) . '>' . esc_html( (string) ( $props['linkText'] ?? '' ) ) . '</a>' : '';
			$html .= '</p>';
			$attrs = array(
				'role'       => 'region',
				'aria-label' => __( 'Announcement', 'midground-builder' ),
			);
			if ( ! empty( $props['close'] ) ) {
				// A new message gets a new key, so it shows again even if the old one was closed.
				$key                          = $node['id'] . '-' . substr( md5( (string) ( $props['text'] ?? '' ) . wp_json_encode( $props['link'] ?? '' ) ), 0, 8 );
				$attrs['data-mg-announce']   = $key;
				$attrs['data-mg-days']       = (string) max( 1, (int) $props['days'] );
				$html                        .= '<button type="button" class="mg-announcement__close" aria-label="' . esc_attr__( 'Close the announcement', 'midground-builder' ) . '">' . Icons::svg( 'x' ) . '</button>';
				// A closed bar is hidden before it is painted by the head script (Frontend::mark_scripted).
				$ctx->need( 'announcement' );
			}
			return $r->wrap( $node, $ctx, $html, array( 'attrs' => $attrs ) );
		},
	),
);
