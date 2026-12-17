<?php
/**
 * Depth, motion and 3D: depth group and layers, parallax section, scroll
 * motion, pinned scene, horizontal sequence and 3D model viewer.
 *
 * @package Midground
 */

use Midground\Effects\Depth;
use Midground\Media\Models;
use Midground\Render\Context;
use Midground\Render\Renderer;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- loaded inside a method (the registry or the library), so these variables are local.

$box = array( 'layout', 'spacing', 'size', 'typography', 'background', 'border', 'position', 'appearance' );

$motion_off = static function ( Context $ctx ): bool {
	return $ctx->is_static() || 'off' === ( $ctx->motion['mode'] ?? 'full' );
};

return array(
	array(
		'type'          => 'parallax',
		'label'         => __( 'Parallax section', 'midground-builder' ),
		'category'      => 'motion',
		'icon'          => 'mountain',
		'keywords'      => array( 'background', 'depth', 'image', 'parallakse' ),
		'description'   => __( 'Section with a background image placed at depth behind the content.', 'midground-builder' ),
		'tag'           => 'section',
		'tags'          => array( 'section', 'div', 'header', 'aside' ),
		'children'      => true,
		'script'        => true,
		'style'         => $box,
		'style_targets' => array( '@layout' => ' > .mg-parallax__content' ),
		'props'         => array(
			'media'   => array(
				'type'    => 'media',
				'label'   => __( 'Background image', 'midground-builder' ),
				'dynamic' => array( 'media' ),
			),
			'depth'   => array(
				'type'    => 'range',
				'label'   => __( 'Background depth', 'midground-builder' ),
				'min'     => 0,
				'max'     => 100,
				'default' => 60,
			),
			'overlay' => array(
				'type'    => 'range',
				'label'   => __( 'Darken image', 'midground-builder' ),
				'min'     => 0,
				'max'     => 90,
				'unit'    => '%',
				'default' => 30,
			),
			'width'   => array(
				'type'    => 'segmented',
				'label'   => __( 'Content width', 'midground-builder' ),
				'options' => array(
					'narrow'    => __( 'Narrow', 'midground-builder' ),
					'contained' => __( 'Contained', 'midground-builder' ),
					'full'      => __( 'Full', 'midground-builder' ),
				),
				'default' => 'contained',
			),
		),
		'preset'        => array(
			'style'    => array(
				'base'   => array(
					'minHeight'     => '70vh',
					'paddingTop'    => 'var(--mg-s-8)',
					'paddingBottom' => 'var(--mg-s-8)',
					'color'         => 'var(--mg-c-white)',
					'bgColor'       => 'var(--mg-c-night)',
					'justifyContent' => 'center',
				),
				'mobile' => array( 'minHeight' => '60vh' ),
			),
			'children' => array(
				array(
					'type'  => 'heading',
					'props' => array(
						'text'  => __( 'A view with depth', 'midground-builder' ),
						'level' => 'h2',
					),
					'style' => array( 'base' => array( 'typo' => 'display' ) ),
				),
			),
		),
		'render'        => static function ( array $node, array $props, Context $ctx, Renderer $r ) use ( $motion_off ): string {
			$media = is_array( $props['media'] ?? null ) ? $props['media'] : null;
			$bg    = '';
			if ( $media ) {
				$attrs = array(
					'class'       => 'mg-parallax__media',
					'aria-hidden' => 'true',
				);
				if ( ! $motion_off( $ctx ) && (int) $props['depth'] > 0 ) {
					$fx = Depth::effects( (float) $props['depth'], array( 'perspective' => 1000 ), $ctx->motion );
					if ( $fx ) {
						$attrs['data-mg-fx'] = wp_json_encode( $fx );
						$attrs['class']      .= ' mg-fx';
						$attrs['style']       = '--mg-os:' . Depth::overscan( (float) $props['depth'], array( 'perspective' => 1000 ) );
						$ctx->need( 'motion' );
					}
				}
				$overlay = max( 0, min( 90, (int) $props['overlay'] ) );
				$bg      = '<div' . Renderer::attrs( $attrs ) . '>' . Renderer::image( $media, array( 'size' => 'midground-wide', 'decorative' => true, 'sizes' => '100vw' ) ) . '</div>'
					. ( $overlay ? '<div class="mg-parallax__shade" style="--mg-shade:' . esc_attr( (string) ( $overlay / 100 ) ) . '" aria-hidden="true"></div>' : '' );
			}
			$content = '<div class="mg-parallax__content mg-w-' . esc_attr( $props['width'] ) . '"' . Renderer::attrs( $r->slot_attr( $ctx, $node ) ) . '>' . $r->children( $node, $ctx ) . '</div>';
			return $r->wrap(
				$node,
				$ctx,
				$bg . $content,
				array(
					'slot'  => false,
					'attrs' => array( 'data-mg-depth' => '1' ),
				)
			);
		},
	),

);
