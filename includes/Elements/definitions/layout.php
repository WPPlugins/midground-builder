<?php
/**
 * Layout elements: section, container, grid, columns, column, stack, spacer.
 *
 * @package Midground
 */

use Midground\Render\Context;
use Midground\Render\Renderer;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- loaded inside a method (the registry or the library), so these variables are local.

$container_style = array( 'layout', 'spacing', 'size', 'background', 'border', 'position', 'appearance' );
$no_layout_parts = array( 'column', 'tab-panel', 'accordion-item', 'layer', 'slide' );

return array(
	array(
		'type'          => 'section',
		'label'         => __( 'Section', 'midground-builder' ),
		'category'      => 'layout',
		'icon'          => 'rows-3',
		'keywords'      => array( 'row', 'band', 'wrapper', 'seksjon' ),
		'description'   => __( 'Full-width band with a centered content area.', 'midground-builder' ),
		'tag'           => 'section',
		'tags'          => array( 'section', 'div', 'header', 'footer', 'article', 'aside', 'main' ),
		'children'      => true,
		'style'         => $container_style,
		'style_targets' => array(
			'@layout' => ' > .mg-section__inner',
		),
		'props'         => array(
			'width' => array(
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
			'style' => array(
				'base' => array(
					'paddingTop'    => 'var(--mg-s-8)',
					'paddingBottom' => 'var(--mg-s-8)',
				),
			),
		),
		'render'        => static function ( array $node, array $props, Context $ctx, Renderer $r ): string {
			$inner = '<div class="mg-section__inner mg-w-' . esc_attr( $props['width'] ) . '"' . Renderer::attrs( $r->slot_attr( $ctx, $node ) ) . '>' . $r->children( $node, $ctx ) . '</div>';
			return $r->wrap( $node, $ctx, $inner, array( 'slot' => false ) );
		},
	),

	array(
		'type'        => 'container',
		'label'       => __( 'Container', 'midground-builder' ),
		'category'    => 'layout',
		'icon'        => 'square-dashed',
		'keywords'    => array( 'box', 'div', 'group', 'flex', 'wrapper' ),
		'description' => __( 'Flexible box that groups elements.', 'midground-builder' ),
		'tags'        => array( 'div', 'article', 'aside', 'header', 'footer', 'nav', 'figure' ),
		'children'    => true,
		'style'       => $container_style,
		'props'       => array(
			'link' => array(
				'type'  => 'link',
				'label' => __( 'Make the whole box a link', 'midground-builder' ),
				'help'  => __( 'Use only when the box has no other links or buttons inside.', 'midground-builder' ),
			),
		),
		'render'      => static function ( array $node, array $props, Context $ctx, Renderer $r ): string {
			$link = Renderer::link_attrs( $props['link'] ?? null );
			if ( $link && ! $ctx->is_editor() ) {
				// Stretched link: keeps the box a normal block while the whole area is clickable.
				$label = '<a class="mg-stretched-link"' . Renderer::attrs( $link ) . '><span class="screen-reader-text">' . esc_html__( 'Open', 'midground-builder' ) . '</span></a>';
				return $r->wrap( $node, $ctx, $r->children( $node, $ctx ) . $label, array( 'class' => 'has-stretched-link' ) );
			}
			return $r->wrap( $node, $ctx, $r->children( $node, $ctx ) );
		},
	),

	array(
		'type'        => 'grid',
		'label'       => __( 'Grid', 'midground-builder' ),
		'category'    => 'layout',
		'icon'        => 'layout-grid',
		'keywords'    => array( 'cards', 'tiles', 'rutenett' ),
		'description' => __( 'Equal columns that wrap into rows.', 'midground-builder' ),
		'tags'        => array( 'div', 'ul' ),
		'children'    => true,
		'style'       => $container_style,
		'props'       => array(),
		'preset'      => array(
			'style'    => array(
				'base'   => array( 'gridColumns' => 3 ),
				'tablet' => array( 'gridColumns' => 2 ),
				'mobile' => array( 'gridColumns' => 1 ),
			),
			'children' => array(
				array( 'type' => 'card' ),
				array( 'type' => 'card' ),
				array( 'type' => 'card' ),
			),
		),
		'render'      => static function ( array $node, array $props, Context $ctx, Renderer $r ): string {
			return $r->wrap( $node, $ctx, $r->children( $node, $ctx ) );
		},
	),

	array(
		'type'        => 'columns',
		'label'       => __( 'Columns', 'midground-builder' ),
		'category'    => 'layout',
		'icon'        => 'columns-3',
		'keywords'    => array( 'row', 'split', 'kolonner' ),
		'description' => __( 'Side-by-side columns with set proportions. Stacks on phones.', 'midground-builder' ),
		'children'    => array( 'column' ),
		'style'       => $container_style,
		'style_vars'  => array(
			'columnsLayout' => array(
				'group'   => 'layout',
				'kind'    => 'keyword',
				'label'   => __( 'Proportions', 'midground-builder' ),
				'var'     => 'grid-template-columns',
				'options' => array( '1fr', '1fr 1fr', '2fr 1fr', '1fr 2fr', '3fr 2fr', '2fr 3fr', '1fr 1fr 1fr', '1fr 2fr 1fr', '2fr 1fr 1fr', '1fr 1fr 1fr 1fr', 'repeat(5, minmax(0, 1fr))', 'repeat(6, minmax(0, 1fr))' ),
			),
		),
		'props'       => array(),
		'preset'      => array(
			'style'    => array(
				'base'   => array( 'columnsLayout' => '1fr 1fr' ),
				'mobile' => array( 'columnsLayout' => '1fr' ),
			),
			'children' => array(
				array( 'type' => 'column' ),
				array( 'type' => 'column' ),
			),
		),
		'render'      => static function ( array $node, array $props, Context $ctx, Renderer $r ): string {
			return $r->wrap( $node, $ctx, $r->children( $node, $ctx ) );
		},
	),

	array(
		'type'     => 'column',
		'label'    => __( 'Column', 'midground-builder' ),
		'category' => 'layout',
		'icon'     => 'panel-left',
		'parent'   => array( 'columns' ),
		'hidden'   => true,
		'children' => true,
		'style'    => $container_style,
		'props'    => array(),
		'render'   => static function ( array $node, array $props, Context $ctx, Renderer $r ): string {
			return $r->wrap( $node, $ctx, $r->children( $node, $ctx ) );
		},
	),

	array(
		'type'        => 'stack',
		'label'       => __( 'Stack', 'midground-builder' ),
		'category'    => 'layout',
		'icon'        => 'stretch-horizontal',
		'keywords'    => array( 'row', 'inline', 'buttons', 'flex' ),
		'description' => __( 'Items in a row or column with even spacing.', 'midground-builder' ),
		'tags'        => array( 'div', 'ul', 'nav' ),
		'children'    => true,
		'style'       => $container_style,
		'props'       => array(
			'direction' => array(
				'type'    => 'segmented',
				'label'   => __( 'Direction', 'midground-builder' ),
				'options' => array(
					'horizontal' => __( 'Row', 'midground-builder' ),
					'vertical'   => __( 'Column', 'midground-builder' ),
				),
				'default' => 'horizontal',
			),
			'wrap'      => array(
				'type'    => 'toggle',
				'label'   => __( 'Wrap onto new lines', 'midground-builder' ),
				'default' => true,
			),
		),
		'render'      => static function ( array $node, array $props, Context $ctx, Renderer $r ): string {
			$class = 'mg-stack--' . ( 'vertical' === $props['direction'] ? 'v' : 'h' ) . ( $props['wrap'] ? ' mg-stack--wrap' : '' );
			return $r->wrap( $node, $ctx, $r->children( $node, $ctx ), array( 'class' => $class ) );
		},
	),

	array(
		'type'        => 'spacer',
		'label'       => __( 'Spacer', 'midground-builder' ),
		'category'    => 'layout',
		'icon'        => 'move-vertical',
		'keywords'    => array( 'gap', 'space', 'avstand' ),
		'description' => __( 'Empty vertical space.', 'midground-builder' ),
		'style'       => array( 'size', 'spacing', 'position' ),
		'props'       => array(),
		'preset'      => array(
			'style' => array(
				'base'   => array( 'height' => '64px' ),
				'mobile' => array( 'height' => '40px' ),
			),
		),
		'render'      => static function ( array $node, array $props, Context $ctx, Renderer $r ): string {
			return $r->wrap( $node, $ctx, '', array( 'attrs' => array( 'aria-hidden' => 'true' ) ) );
		},
	),
);
