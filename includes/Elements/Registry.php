<?php
/**
 * Element type registry.
 *
 * An element is one PHP definition array: schema for its props, which style
 * groups it supports, what children it accepts and a render callback. The
 * editor builds its settings panels from the same schema, so adding an element
 * never requires touching the editor, the storage or the style compiler.
 *
 * @package Midground
 */

namespace Midground\Elements;

defined( 'ABSPATH' ) || exit;

/**
 * Registry of element definitions.
 */
final class Registry {

	/**
	 * Registered definitions keyed by type.
	 *
	 * @var array<string, array>
	 */
	private array $types = array();

	/**
	 * Whether core + extension elements were loaded.
	 *
	 * @var bool
	 */
	private bool $loaded = false;

	/**
	 * Categories in palette order.
	 *
	 * @return array<string, string>
	 */
	public static function categories(): array {
		return array(
			'layout'   => __( 'Layout', 'midground-builder' ),
			'basic'    => __( 'Basic', 'midground-builder' ),
			'blocks'   => __( 'Blocks', 'midground-builder' ),
			'motion'   => __( 'Depth, motion & 3D', 'midground-builder' ),
			'navigate' => __( 'Navigation & interaction', 'midground-builder' ),
			'dynamic'  => __( 'Posts & dynamic data', 'midground-builder' ),
			'commerce' => __( 'Shop', 'midground-builder' ),
			'utility'  => __( 'Utility', 'midground-builder' ),
		);
	}

	/**
	 * Load definitions lazily (after init so translations are loaded).
	 */
	public function ensure_loaded(): void {
		if ( $this->loaded ) {
			return;
		}
		$this->loaded = true;
		foreach ( glob( MIDGROUND_DIR . 'includes/Elements/definitions/*.php' ) ?: array() as $file ) {
			$defs = require $file;
			if ( isset( $defs['type'] ) ) {
				$defs = array( $defs );
			}
			foreach ( (array) $defs as $def ) {
				if ( is_array( $def ) ) {
					$this->register( $def );
				}
			}
		}
		/**
		 * Register additional elements with midground_register_element().
		 *
		 * @param Registry $registry The registry.
		 */
		do_action( 'midground/register_elements', $this );
	}

	/**
	 * Register an element.
	 *
	 * Required keys: type, label, render (callable).
	 * Optional: category, icon, keywords, props (schema), style (groups),
	 * style_targets (key|group => selector suffix), style_vars (extra
	 * responsive keys compiled to custom properties), defaults (style
	 * defaults per breakpoint), children (bool|array allowed types), parent
	 * (allowed parent types), inline (prop names editable inline),
	 * requires (callable returning bool), preset (children created on insert),
	 * dynamic (true for elements that depend on context), tag (default wrapper tag).
	 *
	 * @param array $def Definition.
	 */
	public function register( array $def ): bool {
		$type = isset( $def['type'] ) ? (string) $def['type'] : '';
		if ( ! preg_match( '/^[a-z][a-z0-9-]{1,40}$/', $type ) || ! isset( $def['render'] ) || ! is_callable( $def['render'] ) ) {
			_doing_it_wrong( __METHOD__, esc_html( 'Invalid Midground element definition: ' . $type ), '1.0.0' );
			return false;
		}
		if ( isset( $def['requires'] ) && is_callable( $def['requires'] ) && ! call_user_func( $def['requires'] ) ) {
			// Keep a stub so documents containing this type are preserved and flagged.
			$this->types[ $type ] = array(
				'type'        => $type,
				'label'       => (string) ( $def['label'] ?? $type ),
				'unavailable' => (string) ( $def['unavailable'] ?? __( 'This element needs a plugin that is not active.', 'midground-builder' ) ),
				'children'    => $def['children'] ?? false,
				'props'       => array(),
				'style'       => array(),
				'render'      => '__return_empty_string',
				'category'    => (string) ( $def['category'] ?? 'utility' ),
				'hidden'      => true,
			);
			return true;
		}
		// Requirements are met: the "unavailable" message is not needed.
		unset( $def['unavailable'] );
		$def = wp_parse_args(
			$def,
			array(
				'category'      => 'basic',
				'icon'          => 'square',
				'keywords'      => array(),
				'description'   => '',
				'props'         => array(),
				'style'         => array( 'spacing', 'size', 'background', 'border', 'position', 'appearance' ),
				'style_targets' => array(),
				'style_vars'    => array(),
				'defaults'      => array(),
				'children'      => false,
				'parent'        => null,
				'inline'        => array(),
				'preset'        => null,
				'dynamic'       => false,
				'hidden'        => false,
				'tag'           => 'div',
			)
		);
		$this->types[ $type ] = $def;
		return true;
	}

	/**
	 * Get a definition.
	 *
	 * @param string $type Type.
	 */
	public function get( string $type ): ?array {
		$this->ensure_loaded();
		return $this->types[ $type ] ?? null;
	}

	/**
	 * All definitions.
	 *
	 * @return array<string, array>
	 */
	public function all(): array {
		$this->ensure_loaded();
		return $this->types;
	}

	/**
	 * Whether a type accepts children, and optionally a given child type.
	 *
	 * @param string      $type       Parent type ('root' for document root).
	 * @param string|null $child_type Child type.
	 */
	public function accepts( string $type, ?string $child_type = null ): bool {
		if ( 'root' === $type ) {
			$child = $child_type ? $this->get( $child_type ) : null;
			return ! $child || empty( $child['parent'] );
		}
		$def = $this->get( $type );
		if ( ! $def || empty( $def['children'] ) ) {
			return false;
		}
		if ( null === $child_type ) {
			return true;
		}
		$child = $this->get( $child_type );
		if ( $child && ! empty( $child['parent'] ) && ! in_array( $type, (array) $child['parent'], true ) ) {
			return false;
		}
		if ( is_array( $def['children'] ) ) {
			return in_array( $child_type, $def['children'], true );
		}
		return true;
	}

	/**
	 * Definitions exported to the editor (no callbacks).
	 */
	public function export_for_editor(): array {
		$out = array();
		foreach ( $this->all() as $type => $def ) {
			$props = array();
			foreach ( $def['props'] as $name => $schema ) {
				$props[ $name ] = self::export_prop_schema( $schema );
			}
			$out[ $type ] = array(
				'type'         => $type,
				'label'        => $def['label'],
				'category'     => $def['category'],
				'icon'         => $def['icon'] ?? 'square',
				'keywords'     => array_values( (array) ( $def['keywords'] ?? array() ) ),
				'description'  => (string) ( $def['description'] ?? '' ),
				'props'        => $props,
				'style'        => array_values( (array) ( $def['style'] ?? array() ) ),
				'styleTargets' => (object) ( $def['style_targets'] ?? array() ),
				'styleVars'    => (object) ( $def['style_vars'] ?? array() ),
				'defaults'     => (object) ( $def['defaults'] ?? array() ),
				'children'     => $def['children'] ?? false,
				'parent'       => $def['parent'] ?? null,
				'inline'       => array_values( (array) ( $def['inline'] ?? array() ) ),
				'preset'       => $def['preset'] ?? null,
				'dynamic'      => (bool) ( $def['dynamic'] ?? false ),
				'hidden'       => (bool) ( $def['hidden'] ?? false ),
				'unavailable'  => $def['unavailable'] ?? null,
				'rerender'     => $def['rerender'] ?? null,
				'fxServer'     => ! empty( $def['fx_server'] ),
			);
		}
		return $out;
	}

	/**
	 * Strip callbacks from a prop schema for JSON export.
	 *
	 * @param array $schema Prop schema.
	 */
	private static function export_prop_schema( array $schema ): array {
		unset( $schema['sanitize'], $schema['options_callback'] );
		if ( isset( $schema['fields'] ) && is_array( $schema['fields'] ) ) {
			foreach ( $schema['fields'] as $k => $sub ) {
				$schema['fields'][ $k ] = self::export_prop_schema( $sub );
			}
		}
		if ( isset( $schema['options'] ) && is_array( $schema['options'] ) ) {
			// Keep option order in JSON (objects with numeric keys would be reordered).
			$opts = array();
			foreach ( $schema['options'] as $value => $label ) {
				$opts[] = array(
					'value' => (string) $value,
					'label' => (string) $label,
				);
			}
			$schema['options'] = $opts;
		}
		return $schema;
	}
}
