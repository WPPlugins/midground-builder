<?php
/**
 * The Midground document model: validation and normalization.
 *
 * Document (schema 2):
 * {
 *   "version": 2,
 *   "settings": { ... page level settings ... },
 *   "content": [ Node, ... ]
 * }
 *
 * Node:
 * {
 *   "id": "k3f9a2bx",            stable, unique within the document
 *   "type": "heading",
 *   "name": "Intro title",        optional label shown in the layers panel
 *   "props": { ... },             element props (schema from the element definition)
 *   "style": { "base": {}, "tablet": {}, "mobile": {} },
 *   "fx": [ Effect, ... ],        motion effects (see Effects\Recipes)
 *   "attrs": { "anchor": "", "classes": "", "ariaLabel": "" },
 *   "hideOn": [ "mobile" ],       responsive visibility
 *   "hidden": false,              disabled: kept in the document, not rendered
 *   "locked": false,              editor only: cannot be selected/moved
 *   "children": [ Node, ... ]
 * }
 *
 * @package Midground
 */

namespace Midground\Model;

use Midground\Core\Css;
use Midground\Core\Ids;
use Midground\Plugin;
use Midground\Style\Style_Compiler;

defined( 'ABSPATH' ) || exit;

/**
 * Document normalizer.
 */
final class Document {

	public const MAX_NODES = 4000;
	public const MAX_DEPTH = 24;
	public const DEVICES   = array( 'desktop', 'tablet', 'mobile' );

	/**
	 * Warnings collected during normalization.
	 *
	 * @var string[]
	 */
	private array $warnings = array();

	/**
	 * Ids already used.
	 *
	 * @var array<string, bool>
	 */
	private array $ids = array();

	/**
	 * Node count.
	 *
	 * @var int
	 */
	private int $count = 0;

	/**
	 * Options.
	 *
	 * @var array
	 */
	private array $opts;

	/**
	 * Previous document nodes by id (for preserving unfiltered HTML).
	 *
	 * @var array<string, array>
	 */
	private array $previous = array();

	/**
	 * Constructor.
	 *
	 * @param array $opts unfiltered (bool), previous (array doc).
	 */
	private function __construct( array $opts ) {
		$this->opts = $opts;
		if ( ! empty( $opts['previous']['content'] ) && is_array( $opts['previous']['content'] ) ) {
			self::walk(
				$opts['previous']['content'],
				function ( $node ) {
					if ( isset( $node['id'] ) ) {
						$this->previous[ $node['id'] ] = $node;
					}
				}
			);
		}
	}

	/**
	 * An empty document.
	 */
	public static function blank(): array {
		return array(
			'version'  => MIDGROUND_SCHEMA_VERSION,
			'settings' => array(),
			'content'  => array(),
		);
	}

	/**
	 * Normalize a raw document (array or JSON string).
	 *
	 * @param mixed $raw  Raw document.
	 * @param array $opts Options: unfiltered (bool, default current_user_can('unfiltered_html')), previous (array).
	 * @return array{doc: array, warnings: string[]}
	 */
	public static function normalize( $raw, array $opts = array() ): array {
		if ( is_string( $raw ) ) {
			$raw = json_decode( $raw, true );
		}
		if ( ! is_array( $raw ) ) {
			return array(
				'doc'      => self::blank(),
				'warnings' => array( 'invalid_document' ),
			);
		}
		if ( ! array_key_exists( 'unfiltered', $opts ) ) {
			$opts['unfiltered'] = current_user_can( 'unfiltered_html' );
		}

		$raw = Migrations::run( $raw );

		$self = new self( $opts );
		$doc  = array(
			'version'  => MIDGROUND_SCHEMA_VERSION,
			'settings' => $self->settings( $raw['settings'] ?? array() ),
			'content'  => $self->nodes( is_array( $raw['content'] ?? null ) ? $raw['content'] : array(), 'root', 0 ),
		);
		return array(
			'doc'      => $doc,
			'warnings' => array_values( array_unique( $self->warnings ) ),
		);
	}

	/**
	 * Page-level settings.
	 *
	 * @param mixed $raw Raw settings.
	 */
	private function settings( $raw ): array {
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$out     = array();
		$layouts = array( 'default', 'full', 'canvas' );
		if ( isset( $raw['layout'] ) && in_array( $raw['layout'], $layouts, true ) ) {
			$out['layout'] = $raw['layout'];
		}
		if ( isset( $raw['background'] ) ) {
			$c = Css::color( (string) $raw['background'] );
			if ( $c ) {
				$out['background'] = $c;
			}
		}
		if ( isset( $raw['textColor'] ) ) {
			$c = Css::color( (string) $raw['textColor'] );
			if ( $c ) {
				$out['textColor'] = $c;
			}
		}
		if ( isset( $raw['headerOverlay'] ) ) {
			$out['headerOverlay'] = (bool) $raw['headerOverlay'];
		}
		if ( isset( $raw['sticky'] ) ) {
			$out['sticky'] = (bool) $raw['sticky'];
		}
		if ( isset( $raw['bodyClass'] ) ) {
			$classes = array_filter( array_map( 'sanitize_html_class', preg_split( '/\s+/', (string) $raw['bodyClass'] ) ?: array() ) );
			if ( $classes ) {
				$out['bodyClass'] = implode( ' ', array_slice( $classes, 0, 8 ) );
			}
		}
		if ( isset( $raw['previewPost'] ) ) {
			$out['previewPost'] = absint( $raw['previewPost'] );
		}
		if ( isset( $raw['seo'] ) && is_array( $raw['seo'] ) ) {
			$seo = array();
			foreach ( array( 'title' => 120, 'description' => 320 ) as $k => $max ) {
				$v = trim( sanitize_text_field( (string) ( $raw['seo'][ $k ] ?? '' ) ) );
				if ( '' !== $v ) {
					$seo[ $k ] = mb_substr( $v, 0, $max );
				}
			}
			$image = Props::media( $raw['seo']['image'] ?? null );
			if ( $image ) {
				$seo['image'] = array_intersect_key( $image, array_flip( array( 'id', 'url' ) ) );
			}
			if ( ! empty( $raw['seo']['noindex'] ) ) {
				$seo['noindex'] = true;
			}
			if ( $seo ) {
				$out['seo'] = $seo;
			}
		}
		return $out;
	}

	/**
	 * Normalize a list of nodes.
	 *
	 * @param array  $nodes       Raw nodes.
	 * @param string $parent_type Parent type.
	 * @param int    $depth       Depth.
	 */
	private function nodes( array $nodes, string $parent_type, int $depth ): array {
		$out = array();
		if ( $depth > self::MAX_DEPTH ) {
			$this->warnings[] = 'max_depth';
			return $out;
		}
		foreach ( array_values( $nodes ) as $raw ) {
			if ( $this->count >= self::MAX_NODES ) {
				$this->warnings[] = 'max_nodes';
				break;
			}
			$node = $this->node( $raw, $parent_type, $depth );
			if ( $node ) {
				$out[] = $node;
			}
		}
		return $out;
	}

	/**
	 * Normalize one node.
	 *
	 * @param mixed  $raw         Raw node.
	 * @param string $parent_type Parent type.
	 * @param int    $depth       Depth.
	 */
	private function node( $raw, string $parent_type, int $depth ): ?array {
		if ( ! is_array( $raw ) || empty( $raw['type'] ) || ! is_string( $raw['type'] ) || ! preg_match( '/^[a-z][a-z0-9-]{1,40}$/', $raw['type'] ) ) {
			$this->warnings[] = 'invalid_node';
			return null;
		}
		++$this->count;

		$type = $raw['type'];
		$id   = $raw['id'] ?? '';
		if ( ! Ids::is_valid( $id ) || isset( $this->ids[ $id ] ) ) {
			$id               = $this->new_id();
			$this->warnings[] = 'id_regenerated';
		}
		$this->ids[ $id ] = true;

		$registry = Plugin::elements();
		$def      = $registry->get( $type );
		$node     = array(
			'id'   => $id,
			'type' => $type,
		);

		if ( isset( $raw['name'] ) && is_scalar( $raw['name'] ) && '' !== trim( (string) $raw['name'] ) ) {
			$node['name'] = mb_substr( sanitize_text_field( (string) $raw['name'] ), 0, 80 );
		}

		// Props.
		$raw_props = is_array( $raw['props'] ?? null ) ? $raw['props'] : array();
		if ( ! $def ) {
			// Unknown type (for example an extension that is not active): preserve data safely.
			$this->warnings[] = 'unknown_type:' . $type;
			$node['props']    = Props::generic( $raw_props );
		} else {
			$props    = array();
			$previous = $this->previous[ $id ]['props'] ?? array();
			foreach ( $def['props'] as $name => $schema ) {
				if ( ! array_key_exists( $name, $raw_props ) ) {
					continue;
				}
				$value = Props::sanitize(
					$raw_props[ $name ],
					$schema,
					array(
						'unfiltered' => ! empty( $this->opts['unfiltered'] ),
						'trusted'    => ! empty( $this->opts['trusted'] ),
						'previous'   => $previous[ $name ] ?? null,
					)
				);
				if ( null !== $value ) {
					$props[ $name ] = $value;
				}
			}
			$node['props'] = $props;
		}
		if ( empty( $node['props'] ) ) {
			$node['props'] = array();
		}

		// Style.
		$style = Style_Compiler::sanitize_style( $raw['style'] ?? array(), $def );
		if ( $style ) {
			$node['style'] = $style;
		}

		// Effects.
		if ( ! empty( $raw['fx'] ) && is_array( $raw['fx'] ) ) {
			$fx = Plugin::recipes()->sanitize_effects( $raw['fx'] );
			if ( $fx ) {
				$node['fx'] = $fx;
			}
		}

		// Attributes.
		$attrs = $this->attrs( $raw['attrs'] ?? array(), $def );
		if ( $attrs ) {
			$node['attrs'] = $attrs;
		}

		// Background video, for elements that have a background.
		if ( ! empty( $raw['bgVideo'] ) && ( ! $def || in_array( 'background', (array) ( $def['style'] ?? array() ), true ) ) ) {
			$video = \Midground\Media\Background_Video::sanitize( $raw['bgVideo'] );
			if ( $video ) {
				$node['bgVideo'] = $video;
			}
		}

		if ( ! empty( $raw['hideOn'] ) && is_array( $raw['hideOn'] ) ) {
			$hide = array_values( array_intersect( self::DEVICES, $raw['hideOn'] ) );
			if ( $hide ) {
				$node['hideOn'] = $hide;
			}
		}
		if ( ! empty( $raw['hidden'] ) ) {
			$node['hidden'] = true;
		}
		if ( ! empty( $raw['locked'] ) ) {
			$node['locked'] = true;
		}

		// Elements that show another document (an add-on's, marked "overrides" in their definition)
		// may carry overrides keyed by inner node id; an element whose add-on is off keeps them.
		if ( ( ! $def || ! empty( $def['overrides'] ) || ! empty( $def['unavailable'] ) ) && isset( $raw['overrides'] ) && is_array( $raw['overrides'] ) ) {
			$node['overrides'] = $this->overrides( $raw['overrides'] );
		}

		// Children.
		$accepts = $def ? ! empty( $def['children'] ) : isset( $raw['children'] );
		if ( $accepts ) {
			$children = is_array( $raw['children'] ?? null ) ? $raw['children'] : array();
			foreach ( $children as $child ) {
				if ( $def && is_array( $child ) && isset( $child['type'] ) && is_string( $child['type'] ) && ! $registry->accepts( $type, $child['type'] ) ) {
					$this->warnings[] = 'child_not_allowed:' . $type . '>' . $child['type'];
				}
			}
			$node['children'] = $this->nodes( $children, $type, $depth + 1 );
		} elseif ( ! empty( $raw['children'] ) ) {
			$this->warnings[] = 'children_dropped:' . $type;
		}

		return $node;
	}

	/**
	 * Node attributes.
	 *
	 * @param mixed      $raw Raw.
	 * @param array|null $def Definition.
	 */
	private function attrs( $raw, ?array $def ): array {
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$out = array();
		if ( ! empty( $raw['anchor'] ) && is_string( $raw['anchor'] ) ) {
			$anchor = preg_replace( '/[^A-Za-z0-9_\-]/', '', $raw['anchor'] );
			if ( $anchor && preg_match( '/^[A-Za-z]/', $anchor ) ) {
				$out['anchor'] = substr( $anchor, 0, 64 );
			}
		}
		if ( ! empty( $raw['classes'] ) && is_string( $raw['classes'] ) ) {
			$classes = array_filter( array_map( 'sanitize_html_class', preg_split( '/\s+/', $raw['classes'] ) ?: array() ) );
			if ( $classes ) {
				$out['classes'] = implode( ' ', array_slice( $classes, 0, 10 ) );
			}
		}
		if ( ! empty( $raw['ariaLabel'] ) && is_scalar( $raw['ariaLabel'] ) ) {
			$out['ariaLabel'] = mb_substr( sanitize_text_field( (string) $raw['ariaLabel'] ), 0, 200 );
		}
		if ( ! empty( $raw['tag'] ) && is_string( $raw['tag'] ) && $def && ! empty( $def['tags'] ) && in_array( $raw['tag'], (array) $def['tags'], true ) ) {
			$out['tag'] = $raw['tag'];
		}
		return $out;
	}

	/**
	 * Overrides for the inner nodes of another document: { innerId: { props: {...} } }.
	 *
	 * @param array $raw Raw overrides.
	 */
	private function overrides( array $raw ): array {
		$out = array();
		foreach ( array_slice( $raw, 0, 200, true ) as $inner_id => $ov ) {
			if ( ! Ids::is_valid( $inner_id ) || ! is_array( $ov ) ) {
				continue;
			}
			$clean = array();
			if ( isset( $ov['props'] ) && is_array( $ov['props'] ) ) {
				// Types are resolved at render time against the inner document; keep safe generic data.
				$clean['props'] = Props::generic( $ov['props'] );
			}
			if ( isset( $ov['style'] ) && is_array( $ov['style'] ) ) {
				$style = Style_Compiler::sanitize_style( $ov['style'], null );
				if ( $style ) {
					$clean['style'] = $style;
				}
			}
			if ( isset( $ov['hidden'] ) ) {
				$clean['hidden'] = (bool) $ov['hidden'];
			}
			if ( $clean ) {
				$out[ $inner_id ] = $clean;
			}
		}
		return $out;
	}

	/**
	 * Generate an unused id.
	 */
	private function new_id(): string {
		do {
			$id = Ids::generate();
		} while ( isset( $this->ids[ $id ] ) );
		return $id;
	}

	/**
	 * Shape a document for JSON output: empty maps become objects ({}), not arrays ([]).
	 *
	 * PHP cannot tell an empty map from an empty list, so this runs at every boundary
	 * where a document leaves PHP (stored JSON, REST responses).
	 *
	 * @param array $doc Document.
	 * @return array Document with stdClass for empty maps.
	 */
	public static function export( array $doc ): array {
		$doc['settings'] = empty( $doc['settings'] ) ? new \stdClass() : $doc['settings'];
		$doc['content']  = self::export_nodes( is_array( $doc['content'] ?? null ) ? $doc['content'] : array() );
		return $doc;
	}

	/**
	 * Encode a document as JSON with the output shape.
	 *
	 * @param array $doc Document.
	 */
	public static function json( array $doc ): string {
		return (string) wp_json_encode( self::export( $doc ) );
	}

	/**
	 * Shape nodes for output.
	 *
	 * @param array $nodes Nodes.
	 */
	private static function export_nodes( array $nodes ): array {
		foreach ( $nodes as $i => $node ) {
			if ( ! is_array( $node ) ) {
				continue;
			}
			$node['props'] = empty( $node['props'] ) ? new \stdClass() : $node['props'];
			if ( isset( $node['overrides'] ) && is_array( $node['overrides'] ) ) {
				foreach ( $node['overrides'] as $key => $ov ) {
					if ( is_array( $ov ) && isset( $ov['props'] ) && empty( $ov['props'] ) ) {
						$node['overrides'][ $key ]['props'] = new \stdClass();
					}
				}
				if ( empty( $node['overrides'] ) ) {
					$node['overrides'] = new \stdClass();
				}
			}
			if ( isset( $node['children'] ) && is_array( $node['children'] ) ) {
				$node['children'] = self::export_nodes( $node['children'] );
			}
			$nodes[ $i ] = $node;
		}
		return $nodes;
	}

	/**
	 * Walk all nodes depth-first.
	 *
	 * @param array    $nodes    Nodes.
	 * @param callable $callback Receives (node, parent_id, depth).
	 * @param string   $parent   Parent id.
	 * @param int      $depth    Depth.
	 */
	public static function walk( array $nodes, callable $callback, string $parent = 'root', int $depth = 0 ): void {
		foreach ( $nodes as $node ) {
			if ( ! is_array( $node ) ) {
				continue;
			}
			$callback( $node, $parent, $depth );
			if ( ! empty( $node['children'] ) && is_array( $node['children'] ) ) {
				self::walk( $node['children'], $callback, (string) ( $node['id'] ?? '' ), $depth + 1 );
			}
		}
	}

	/**
	 * Find a node by id.
	 *
	 * @param array  $nodes Nodes.
	 * @param string $id    Id.
	 */
	public static function find( array $nodes, string $id ): ?array {
		foreach ( $nodes as $node ) {
			if ( ( $node['id'] ?? '' ) === $id ) {
				return $node;
			}
			if ( ! empty( $node['children'] ) ) {
				$found = self::find( $node['children'], $id );
				if ( $found ) {
					return $found;
				}
			}
		}
		return null;
	}

	/**
	 * Element types used in a document.
	 *
	 * @param array $doc Document.
	 * @return string[]
	 */
	public static function types( array $doc ): array {
		$types = array();
		self::walk(
			$doc['content'] ?? array(),
			static function ( $node ) use ( &$types ) {
				$types[ $node['type'] ] = true;
			}
		);
		return array_keys( $types );
	}

	/**
	 * Whether any node has effects or motion elements.
	 *
	 * @param array $doc Document.
	 */
	public static function has_motion( array $doc ): bool {
		$found = false;
		self::walk(
			$doc['content'] ?? array(),
			static function ( $node ) use ( &$found ) {
				if ( ! empty( $node['fx'] ) || in_array( $node['type'], array( 'depth-group', 'parallax', 'scene', 'hscroll', 'model3d' ), true ) ) {
					$found = true;
				}
			}
		);
		return $found;
	}
}
