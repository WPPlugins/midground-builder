<?php
/**
 * Utility elements: component instance, compatibility block, custom HTML, shortcode.
 *
 * @package Midground
 */

use Midground\Plugin;
use Midground\Render\Context;
use Midground\Render\Renderer;

defined( 'ABSPATH' ) || exit;

return array(
	array(
		'type'        => 'compat',
		'label'       => __( 'Kept content', 'midground-builder' ),
		'category'    => 'utility',
		'icon'        => 'archive',
		'keywords'    => array( 'legacy', 'blocks', 'gutenberg', 'classic', 'original' ),
		'description' => __( 'Content kept exactly as it was (blocks, shortcodes or HTML that Midground cannot edit directly).', 'midground-builder' ),
		'style'       => array( 'spacing', 'size', 'background', 'border', 'position', 'appearance', 'typography' ),
		'props'       => array(
			'markup' => array(
				'type'  => 'html',
				'label' => __( 'Original markup', 'midground-builder' ),
				'help'  => __( 'Rendered by WordPress exactly as before. Edit it in the block editor or convert it where possible.', 'midground-builder' ),
			),
			'source' => array(
				'type'    => 'select',
				'label'   => __( 'Kind', 'midground-builder' ),
				'options' => array(
					'blocks'    => __( 'Blocks', 'midground-builder' ),
					'classic'   => __( 'Classic content', 'midground-builder' ),
					'shortcode' => __( 'Shortcode', 'midground-builder' ),
				),
				'default' => 'blocks',
			),
			'label'  => array(
				'type'  => 'text',
				'label' => __( 'Description', 'midground-builder' ),
			),
		),
		'render'      => static function ( array $node, array $props, Context $ctx, Renderer $r ): string {
			$markup = (string) ( $props['markup'] ?? '' );
			if ( '' === trim( $markup ) ) {
				return '';
			}
			// Shortcodes are left in: they run after the document is rendered (by WordPress in post
			// content, by Renderer::finish() elsewhere).
			switch ( $props['source'] ) {
				case 'classic':
					$html = wpautop( wptexturize( $markup ) );
					break;
				case 'shortcode':
					$html = "\n" . $markup . "\n";
					break;
				default:
					$html = do_blocks( $markup );
			}
			if ( $ctx->is_editor() && ! empty( $props['label'] ) ) {
				$html = '<span class="mg-compat__label" aria-hidden="true">' . esc_html( $props['label'] ) . '</span>' . $html;
			}
			return $r->wrap( $node, $ctx, $html );
		},
	),

	array(
		'type'        => 'html',
		'label'       => __( 'Custom HTML', 'midground-builder' ),
		'category'    => 'utility',
		'icon'        => 'code',
		'keywords'    => array( 'embed', 'code', 'iframe' ),
		'description' => __( 'Your own HTML: text, links, images, embedded frames, video and audio.', 'midground-builder' ),
		'style'       => array( 'spacing', 'size', 'background', 'border', 'position', 'appearance' ),
		'props'       => array(
			'html' => array(
				'type'  => 'html',
				'label' => __( 'HTML', 'midground-builder' ),
				'rows'  => 10,
			),
		),
		'render'      => static function ( array $node, array $props, Context $ctx, Renderer $r ): string {
			$html = (string) ( $props['html'] ?? '' );
			if ( '' === trim( $html ) ) {
				return '';
			}
			if ( $ctx->is_editor() && preg_match( '/<script\b/i', $html ) ) {
				// Scripts do not run inside the editor canvas.
				return $r->wrap( $node, $ctx, '<div class="mg-editor-note"><span>' . esc_html__( 'Custom HTML with scripts runs on the published page only.', 'midground-builder' ) . '</span></div>' );
			}
			return $r->wrap( $node, $ctx, $html );
		},
	),

	array(
		'type'        => 'shortcode',
		'label'       => __( 'Shortcode', 'midground-builder' ),
		'category'    => 'utility',
		'icon'        => 'brackets',
		'keywords'    => array( 'plugin', 'form', 'embed' ),
		'description' => __( 'Output of a plugin shortcode, for example a contact form.', 'midground-builder' ),
		'style'       => array( 'spacing', 'size', 'background', 'border', 'position', 'appearance', 'typography' ),
		'props'       => array(
			'shortcode' => array(
				'type'  => 'text',
				'label' => __( 'Shortcode', 'midground-builder' ),
				'max'   => 2000,
			),
		),
		'render'      => static function ( array $node, array $props, Context $ctx, Renderer $r ): string {
			$code = trim( (string) ( $props['shortcode'] ?? '' ) );
			if ( '' === $code ) {
				return '';
			}
			// The shortcode runs after the document is rendered (by WordPress in post content, by
			// Renderer::finish() elsewhere); the static copy keeps it too, so it still works if
			// Midground is switched off.
			return $r->wrap( $node, $ctx, "\n" . $code . "\n" );
		},
	),
);
