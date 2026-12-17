<?php
/**
 * Elements that show other plugins: forms.
 *
 * The static copy of a page (used if Midground is switched off) keeps the
 * plugin's shortcode, so forms and booking keep working and never carry stale
 * security tokens.
 *
 * @package Midground
 */

use Midground\Integrations\Plugins;
use Midground\Media\Icons;
use Midground\Render\Context;
use Midground\Render\Renderer;

defined( 'ABSPATH' ) || exit;

return array(
	array(
		'type'        => 'form',
		'label'       => __( 'Form', 'midground-builder' ),
		'category'    => 'utility',
		'icon'        => 'file-input',
		'keywords'    => array( 'form', 'contact', 'gravity forms', 'contact form 7', 'wpforms', 'fluent forms', 'ninja forms', 'skjema', 'kontaktskjema' ),
		'description' => __( 'A form from Gravity Forms, Contact Form 7, WPForms, Fluent Forms or Ninja Forms, styled to match the site.', 'midground-builder' ),
		'style'       => array( 'spacing', 'size', 'typography', 'background', 'border', 'position', 'appearance' ),
		'style_vars'  => array(
			'fieldBg'      => array(
				'group' => 'background',
				'kind'  => 'color',
				'label' => __( 'Field background', 'midground-builder' ),
				'var'   => '--mg-f-bg',
			),
			'fieldBorder'  => array(
				'group' => 'border',
				'kind'  => 'color',
				'label' => __( 'Field border', 'midground-builder' ),
				'var'   => '--mg-f-border',
			),
			'fieldRadius'  => array(
				'group' => 'border',
				'kind'  => 'length',
				'label' => __( 'Field corners', 'midground-builder' ),
				'var'   => '--mg-f-radius',
			),
			'buttonBg'     => array(
				'group' => 'background',
				'kind'  => 'color',
				'label' => __( 'Button background', 'midground-builder' ),
				'var'   => '--mg-f-button',
			),
			'buttonColor'  => array(
				'group' => 'typography',
				'kind'  => 'color',
				'label' => __( 'Button text', 'midground-builder' ),
				'var'   => '--mg-f-button-text',
			),
		),
		'props'       => array(
			'form'   => array(
				'type'  => 'formref',
				'label' => __( 'Form', 'midground-builder' ),
			),
			'styled' => array(
				'type'    => 'toggle',
				'label'   => __( 'Style the form like the site', 'midground-builder' ),
				'default' => true,
				'help'    => __( 'Fields, buttons and messages use your design values. Turn off to keep the form plugin’s own look.', 'midground-builder' ),
			),
		),
		'rerender'    => true,
		'render'      => static function ( array $node, array $props, Context $ctx, Renderer $r ): string {
			$ref  = is_array( $props['form'] ?? null ) ? $props['form'] : array();
			$code = Plugins::form_shortcode( (string) ( $ref['plugin'] ?? '' ), (string) ( $ref['id'] ?? '' ) );
			if ( '' === $code ) {
				if ( ! $ctx->is_editor() ) {
					return '';
				}
				$msg = Plugins::forms() ? __( 'Choose a form under Content.', 'midground-builder' ) : __( 'Install a form plugin (for example Contact Form 7, WPForms or Gravity Forms) to add forms.', 'midground-builder' );
				return $r->wrap( $node, $ctx, '<p class="mg-placeholder"><span>' . esc_html( $msg ) . '</span></p>' );
			}
			// The shortcode runs after the document is rendered (by WordPress in post content, by
			// Renderer::finish() elsewhere).
			return $r->wrap( $node, $ctx, "\n" . $code . "\n", array( 'class' => 'mg-form--' . sanitize_html_class( (string) $ref['plugin'] ) . ( ! empty( $props['styled'] ) ? ' is-styled' : '' ) ) );
		},
	),

);
