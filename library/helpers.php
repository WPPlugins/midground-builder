<?php
/**
 * Small builders for library items (ids are added when inserted).
 *
 * @package Midground
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'midground_lib' ) ) :

	/**
	 * Generic node.
	 *
	 * @param string $type     Type.
	 * @param array  $props    Props.
	 * @param array  $children Children.
	 * @param array  $style    Style (base) or buckets.
	 * @param array  $extra    fx, name.
	 */
	function midground_lib( string $type, array $props = array(), ?array $children = null, array $style = array(), array $extra = array() ): array {
		// Containers without explicit children get the same starting content as from the palette.
		$def = \Midground\Plugin::elements()->get( $type );
		if ( null === $children && $def && ! empty( $def['children'] ) && ! empty( $def['preset']['children'] ) ) {
			$children = $def['preset']['children'];
			if ( ! $style && ! empty( $def['preset']['style'] ) ) {
				$style = $def['preset']['style'];
			}
		}
		$node = array(
			'type'  => $type,
			'props' => $props,
		);
		if ( null !== $children ) {
			$node['children'] = $children;
		}
		if ( $style ) {
			$node['style'] = isset( $style['base'] ) || isset( $style['mobile'] ) || isset( $style['tablet'] ) ? $style : array( 'base' => $style );
		}
		return array_merge( $node, $extra );
	}

	/**
	 * Heading.
	 *
	 * @param string $text  Text.
	 * @param string $level Level.
	 * @param array  $style Style.
	 * @param array  $extra Extra.
	 */
	function midground_lib_h( string $text, string $level = 'h2', array $style = array(), array $extra = array() ): array {
		return midground_lib( 'heading', array( 'text' => $text, 'level' => $level ), null, $style, $extra );
	}

	/**
	 * Text.
	 *
	 * @param string $html  HTML.
	 * @param array  $style Style.
	 * @param array  $extra Extra.
	 */
	function midground_lib_t( string $html, array $style = array(), array $extra = array() ): array {
		return midground_lib( 'text', array( 'content' => $html ), null, $style, $extra );
	}

	/**
	 * Button.
	 *
	 * @param string $text    Text.
	 * @param string $url     URL.
	 * @param string $variant Variant.
	 * @param array  $style   Style.
	 */
	function midground_lib_b( string $text, string $url = '#', string $variant = 'solid', array $style = array() ): array {
		return midground_lib( 'button', array( 'text' => $text, 'link' => array( 'url' => $url ), 'variant' => $variant ), null, $style );
	}

	/**
	 * Eyebrow label (small uppercase text).
	 *
	 * @param string $text Text.
	 */
	function midground_lib_eyebrow( string $text ): array {
		return midground_lib_h( $text, 'p', array( 'typo' => 'eyebrow', 'color' => 'var(--mg-c-depth)' ) );
	}

	/**
	 * Section.
	 *
	 * @param array  $children Children.
	 * @param array  $style    Style.
	 * @param string $width    Width.
	 * @param string $name     Layer name.
	 */
	function midground_lib_section( array $children, array $style = array(), string $width = 'contained', string $name = '' ): array {
		$base = array_merge(
			array(
				'paddingTop'    => 'var(--mg-s-8)',
				'paddingBottom' => 'var(--mg-s-8)',
			),
			$style
		);
		return midground_lib( 'section', array( 'width' => $width ), $children, $base, $name ? array( 'name' => $name ) : array() );
	}

	/**
	 * Appear effect.
	 *
	 * @param string $recipe Recipe.
	 * @param int    $delay  Delay (ms).
	 */
	function midground_lib_appear( string $recipe = 'appear-rise', int $delay = 0 ): array {
		return array(
			'fx' => array(
				array(
					'recipe'  => $recipe,
					'trigger' => 'appear',
					'delay'   => $delay,
				),
			),
		);
	}

	/**
	 * URL of a bundled library illustration.
	 *
	 * @param string $file File name.
	 */
	function midground_lib_img( string $file ): array {
		return array( 'url' => MIDGROUND_URL . 'assets/library/' . $file );
	}

endif;
