<?php
/**
 * Server-side renderer. The only renderer: the editor asks it for HTML too,
 * so what is published is what was edited.
 *
 * @package Midground
 */

namespace Midground\Render;

use Midground\Media\Background_Video;
use Midground\Model\Document;
use Midground\Plugin;
use Midground\Style\Style_Compiler;

defined( 'ABSPATH' ) || exit;

/**
 * Renders documents and nodes.
 */
final class Renderer {

	/**
	 * Render the document stored on a post (frontend).
	 *
	 * @param int          $post_id Post id.
	 * @param Context|null $ctx     Context.
	 */
	public function render_post( int $post_id, ?Context $ctx = null ): string {
		$doc = Plugin::storage()->get_doc( $post_id );
		if ( ! $doc ) {
			return '';
		}
		$ctx = $ctx ?? new Context( 'frontend', $post_id, $post_id );
		return $this->render_doc( $doc, $ctx );
	}

	/**
	 * Render a document with its wrapper.
	 *
	 * @param array   $doc Document.
	 * @param Context $ctx Context.
	 */
	public function render_doc( array $doc, Context $ctx ): string {
		$ctx->motion = Plugin::globals()->get()['motion'];
		$inner       = $this->render_nodes( $doc['content'] ?? array(), $ctx );
		$attrs       = array(
			'class'        => 'mg-doc mg-doc-' . $ctx->doc_id,
			'data-mg-doc' => (string) $ctx->doc_id,
		);
		if ( 'full' !== $ctx->motion['mode'] ) {
			$attrs['data-mg-motion'] = $ctx->motion['mode'];
		}
		if ( $ctx->is_editor() ) {
			$attrs['data-mg-slot'] = 'root';
		}
		return '<div' . self::attrs( $attrs ) . '>' . $inner . '</div>';
	}

	/**
	 * Render a list of nodes.
	 *
	 * @param array   $nodes Nodes.
	 * @param Context $ctx   Context.
	 */
	public function render_nodes( array $nodes, Context $ctx ): string {
		$html = '';
		foreach ( $nodes as $node ) {
			if ( is_array( $node ) ) {
				$html .= $this->render_node( $node, $ctx );
			}
		}
		return $html;
	}

	/**
	 * Render one node including its children.
	 *
	 * @param array   $node Node.
	 * @param Context $ctx  Context.
	 */
	public function render_node( array $node, Context $ctx ): string {
		// Component instance overrides for inner nodes.
		if ( $ctx->instance && isset( $ctx->instance['overrides'][ $node['id'] ] ) ) {
			$node = self::apply_override( $node, $ctx->instance['overrides'][ $node['id'] ] );
		}

		if ( ! empty( $node['hidden'] ) ) {
			if ( $ctx->is_editor() ) {
				return '<div class="mg-disabled-node" data-mg-id="' . esc_attr( $node['id'] ) . '" hidden></div>';
			}
			return '';
		}

		$def = Plugin::elements()->get( $node['type'] );
		if ( ! $def ) {
			return $this->render_missing( $node, $ctx );
		}
		if ( ! empty( $def['unavailable'] ) ) {
			return $ctx->is_editor() ? $this->editor_notice( $node, $def['unavailable'] ) : '';
		}

		$props = $this->resolve_props( $node, $def, $ctx );

		try {
			$html = (string) call_user_func( $def['render'], $node, $props, $ctx, $this );
		} catch ( \Throwable $e ) {
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				error_log( 'Midground render error in ' . $node['type'] . ': ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			}
			$html = $ctx->is_editor() ? $this->editor_notice( $node, __( 'This element could not be rendered.', 'midground-builder' ) ) : '';
		}

		if ( '' === $html && $ctx->is_editor() ) {
			$html = $this->editor_notice( $node, $def['empty'] ?? __( 'Nothing to show here yet.', 'midground-builder' ), 'empty' );
		}
		return $html;
	}

	/**
	 * Run the shortcodes a rendered document leaves in (forms and other plugins' output), for
	 * output that does not pass through the_content (where WordPress runs them).
	 *
	 * @param string $html Rendered document.
	 */
	public static function finish( string $html ): string {
		return false === strpos( $html, '[' ) ? $html : do_shortcode( $html );
	}

	/**
	 * Structured data (schema.org) for the page: printed as JSON-LD at the end of the page, not
	 * in the element's markup. Not in the editor or the static copy.
	 *
	 * @param Context $ctx  Context.
	 * @param array   $data JSON-LD object.
	 */
	public function schema( Context $ctx, array $data ): void {
		if ( ! $ctx->is_editor() && ! $ctx->is_static() ) {
			Plugin::get( 'frontend' )->add_schema( $data );
		}
	}

	/**
	 * Apply an override to an inner node of another document.
	 *
	 * @param array $node     Node.
	 * @param array $override Override.
	 */
	public static function apply_override( array $node, array $override ): array {
		if ( ! empty( $override['props'] ) ) {
			$def = Plugin::elements()->get( $node['type'] );
			foreach ( $override['props'] as $k => $v ) {
				if ( $def && isset( $def['props'][ $k ] ) ) {
					$clean = \Midground\Model\Props::sanitize( $v, $def['props'][ $k ], array( 'unfiltered' => false ) );
					if ( null !== $clean ) {
						$node['props'][ $k ] = $clean;
					}
				}
			}
		}
		if ( isset( $override['hidden'] ) ) {
			$node['hidden'] = (bool) $override['hidden'];
		}
		return $node;
	}

	/**
	 * Props merged over defaults with dynamic bindings resolved.
	 *
	 * @param array   $node Node.
	 * @param array   $def  Definition.
	 * @param Context $ctx  Context.
	 */
	public function resolve_props( array $node, array $def, Context $ctx ): array {
		$props = array();
		foreach ( $def['props'] as $name => $schema ) {
			$value = array_key_exists( $name, $node['props'] ?? array() ) ? $node['props'][ $name ] : ( $schema['default'] ?? null );
			if ( is_array( $value ) && isset( $value['dyn'] ) ) {
				$value = Plugin::dynamic()->resolve( $value, $ctx );
				if ( null === $value ) {
					$value = $schema['default'] ?? null;
				}
			}
			$props[ $name ] = $value;
		}
		return $props;
	}

	/**
	 * Render the children of a node.
	 *
	 * @param array   $node Node.
	 * @param Context $ctx  Context.
	 */
	public function children( array $node, Context $ctx ): string {
		if ( empty( $node['children'] ) ) {
			return '';
		}
		$ctx->ancestors[] = $node['type'];
		$html             = $this->render_nodes( $node['children'], $ctx );
		array_pop( $ctx->ancestors );
		return $html;
	}

	/**
	 * Standard wrapper around element markup.
	 *
	 * @param array   $node  Node.
	 * @param Context $ctx   Context.
	 * @param string  $inner Inner HTML.
	 * @param array   $opts  tag, class (extra classes), attrs (extra attributes).
	 */
	public function wrap( array $node, Context $ctx, string $inner, array $opts = array() ): string {
		$tag = $opts['tag'] ?? ( $node['attrs']['tag'] ?? ( Plugin::elements()->get( $node['type'] )['tag'] ?? 'div' ) );
		$tag = self::safe_tag( $tag );
		// Background video: first inside the element, unless the element places it itself.
		if ( ! empty( $node['bgVideo'] ) && ( $opts['bgvideo'] ?? true ) ) {
			$video = Background_Video::markup( $node['bgVideo'], $ctx );
			if ( '' !== $video ) {
				$inner         = $video . $inner;
				$opts['class'] = trim( ( $opts['class'] ?? '' ) . ' mg-has-bgvideo' );
			}
		}
		return '<' . $tag . $this->wrapper_attrs( $node, $ctx, $opts ) . '>' . $inner . '</' . $tag . '>';
	}

	/**
	 * Wrapper attribute string (with leading space).
	 *
	 * @param array   $node Node.
	 * @param Context $ctx  Context.
	 * @param array   $opts class, attrs.
	 */
	public function wrapper_attrs( array $node, Context $ctx, array $opts = array() ): string {
		$classes = array( 'mg', 'mg-' . $node['type'], 'mg-' . $node['id'] );
		if ( ! empty( $opts['class'] ) ) {
			$classes[] = $opts['class'];
		}
		if ( ! empty( $node['attrs']['classes'] ) ) {
			$classes[] = $node['attrs']['classes'];
		}
		$attrs = array();
		if ( ! empty( $node['attrs']['anchor'] ) ) {
			$anchor = $node['attrs']['anchor'];
			if ( $ctx->instance ) {
				$anchor .= '-' . $ctx->instance['id'];
			}
			$attrs['id'] = $anchor;
		}
		if ( ! empty( $node['attrs']['ariaLabel'] ) ) {
			$attrs['aria-label'] = $node['attrs']['ariaLabel'];
		}

		$fx = $this->effects_for( $node, $ctx );
		if ( $fx ) {
			$classes[]           = 'mg-fx';
			$attrs['data-mg-fx'] = wp_json_encode( $fx );
			$ctx->need( 'motion' );
		}
		if ( $ctx->is_editor() ) {
			if ( $ctx->instance ) {
				// Inside a component instance: identify the inner node without making it a page node.
				$attrs['data-mg-inner']    = $node['id'];
				$attrs['data-mg-instance'] = $ctx->instance['id'];
			} else {
				$attrs['data-mg-id']   = $node['id'];
				$attrs['data-mg-type'] = $node['type'];
				if ( ! empty( $node['locked'] ) ) {
					$attrs['data-mg-locked'] = '1';
				}
				$def = Plugin::elements()->get( $node['type'] );
				if ( $def && ! empty( $def['children'] ) && ( $opts['slot'] ?? true ) ) {
					$attrs['data-mg-slot'] = $node['id'];
				}
			}
		}
		$attrs['class'] = implode( ' ', $classes );
		$attrs          = array_merge( $attrs, $opts['attrs'] ?? array() );
		if ( isset( $opts['attrs']['class'] ) ) {
			$attrs['class'] = implode( ' ', $classes ) . ' ' . $opts['attrs']['class'];
		}
		return self::attrs( $attrs );
	}

	/**
	 * Attribute marking the element that directly holds a container's children (editor only).
	 * Use together with 'slot' => false on the wrapper when children sit in an inner element.
	 *
	 * @param Context $ctx  Context.
	 * @param array   $node Node.
	 * @return array
	 */
	public function slot_attr( Context $ctx, array $node ): array {
		return ( $ctx->is_editor() && ! $ctx->instance ) ? array( 'data-mg-slot' => $node['id'] ) : array();
	}

	/**
	 * Attribute marking the element that holds an inline-editable prop (editor only).
	 *
	 * @param Context $ctx  Context.
	 * @param string  $prop Prop name.
	 * @return array
	 */
	public function inline_attr( Context $ctx, string $prop ): array {
		return ( $ctx->is_editor() && ! $ctx->instance ) ? array( 'data-mg-inline' => $prop ) : array();
	}

	/**
	 * Resolved runtime effects for a node, including depth-derived parallax.
	 *
	 * @param array   $node Node.
	 * @param Context $ctx  Context.
	 */
	public function effects_for( array $node, Context $ctx ): array {
		if ( $ctx->is_static() || 'off' === ( $ctx->motion['mode'] ?? 'full' ) ) {
			return array();
		}
		$fx = Plugin::recipes()->resolve_all( $node['fx'] ?? array(), $ctx->motion );
		if ( $ctx->in_scene ) {
			foreach ( $fx as &$effect ) {
				if ( 'view' === $effect['t'] ) {
					$effect['t'] = 'pin';
				}
			}
			unset( $effect );
		}
		return $fx;
	}

	/**
	 * An element whose type is not registered (Midground Pro is off, or a plugin is gone).
	 *
	 * @param array   $node Node.
	 * @param Context $ctx  Context.
	 */
	public function render_missing( array $node, Context $ctx ): string {
		$pro   = \Midground\Elements\Pro_Catalog::elements()[ $node['type'] ] ?? null;
		$inner = '';
		// Content inside a depth group, scene, slider … still shows without Midground Pro, as a
		// plain stack; only the depth, motion or slides go.
		if ( $pro && in_array( $node['type'], \Midground\Elements\Pro_Catalog::OPEN_CONTAINERS, true ) && ! empty( $node['children'] ) && is_array( $node['children'] ) ) {
			$inner = $this->render_nodes( $node['children'], $ctx );
		}
		if ( ! $ctx->is_editor() ) {
			return '' === $inner ? '' : '<div class="mg-missing">' . $inner . '</div>';
		}
		$message = $pro
			? sprintf(
				/* translators: %s: element name */
				'' !== $inner ? __( '“%s” comes with Midground Pro. Its content is shown without the effect, and everything is kept.', 'midground-builder' ) : __( '“%s” comes with Midground Pro. It is not shown on the site, and everything is kept.', 'midground-builder' ),
				$pro['label']
			)
			/* translators: %s: element type */
			: sprintf( __( 'Missing element type “%s”. Its data is kept.', 'midground-builder' ), $node['type'] );
		$note = $this->editor_notice( $node, $message );
		return '' === $inner ? $note : substr( $note, 0, -6 ) . '<div class="mg-missing">' . $inner . '</div></div>';
	}

	/**
	 * Editor placeholder for elements that output nothing.
	 *
	 * @param array  $node    Node.
	 * @param string $message Message.
	 * @param string $kind    notice|empty.
	 */
	public function editor_notice( array $node, string $message, string $kind = 'notice' ): string {
		return '<div class="mg mg-' . esc_attr( $node['type'] ) . ' mg-' . esc_attr( $node['id'] ) . ' mg-editor-note mg-editor-note--' . esc_attr( $kind ) . '" data-mg-id="' . esc_attr( $node['id'] ) . '" data-mg-type="' . esc_attr( $node['type'] ) . '"><span>' . esc_html( $message ) . '</span></div>';
	}

	/**
	 * Build an attribute string. Values are escaped; null/false skipped, true => boolean attribute.
	 *
	 * @param array $attrs Attributes.
	 */
	public static function attrs( array $attrs ): string {
		$out = '';
		foreach ( $attrs as $name => $value ) {
			if ( null === $value || false === $value || ! preg_match( '/^[a-zA-Z_:][a-zA-Z0-9_:.\-]*$/', (string) $name ) ) {
				continue;
			}
			if ( true === $value ) {
				$out .= ' ' . $name;
				continue;
			}
			$value = (string) $value;
			if ( in_array( $name, array( 'href', 'src', 'action' ), true ) ) {
				$value = esc_url( $value );
			} else {
				$value = esc_attr( $value );
			}
			$out .= ' ' . $name . '="' . $value . '"';
		}
		return $out;
	}

	/**
	 * Allowed wrapper tags.
	 *
	 * @param string $tag Tag.
	 */
	public static function safe_tag( string $tag ): string {
		$allowed = array( 'div', 'section', 'article', 'aside', 'header', 'footer', 'main', 'nav', 'figure', 'span', 'ul', 'ol', 'li', 'p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'a', 'blockquote', 'address', 'details', 'hr', 'dialog' );
		return in_array( $tag, $allowed, true ) ? $tag : 'div';
	}

	/**
	 * Image markup from a media value (uses WordPress responsive images when possible).
	 *
	 * @param array|null $media Media.
	 * @param array      $opts  size, class, alt, loading, fetchpriority, sizes.
	 */
	public static function image( ?array $media, array $opts = array() ): string {
		if ( ! $media ) {
			return '';
		}
		$size  = $opts['size'] ?? 'large';
		$attrs = array( 'class' => $opts['class'] ?? '' );
		$alt   = $opts['alt'] ?? ( $media['alt'] ?? null );
		if ( ! empty( $opts['loading'] ) ) {
			$attrs['loading'] = $opts['loading'];
		}
		if ( ! empty( $opts['fetchpriority'] ) ) {
			$attrs['fetchpriority'] = $opts['fetchpriority'];
		}
		if ( ! empty( $opts['sizes'] ) ) {
			$attrs['sizes'] = $opts['sizes'];
		}
		if ( ! empty( $media['id'] ) && wp_attachment_is_image( (int) $media['id'] ) ) {
			$img_attrs = array_filter( $attrs, static fn( $v ) => null !== $v && '' !== $v );
			if ( null !== $alt && '' !== $alt ) {
				$img_attrs['alt'] = $alt;
			}
			if ( ! empty( $opts['decorative'] ) ) {
				$img_attrs['alt'] = '';
			}
			return wp_get_attachment_image( (int) $media['id'], $size, false, $img_attrs );
		}
		if ( empty( $media['url'] ) ) {
			return '';
		}
		$html = '<img src="' . esc_url( $media['url'] ) . '" alt="' . esc_attr( ! empty( $opts['decorative'] ) ? '' : (string) $alt ) . '"';
		if ( ! empty( $media['width'] ) && ! empty( $media['height'] ) ) {
			$html .= ' width="' . (int) $media['width'] . '" height="' . (int) $media['height'] . '"';
		}
		$html .= ' loading="' . esc_attr( $opts['loading'] ?? 'lazy' ) . '" decoding="async"';
		if ( ! empty( $attrs['class'] ) ) {
			$html .= ' class="' . esc_attr( $attrs['class'] ) . '"';
		}
		return $html . '>';
	}

	/**
	 * Link attributes from a link value.
	 *
	 * @param array|string|null $link Link.
	 */
	public static function link_attrs( $link ): array {
		if ( is_string( $link ) ) {
			$link = array( 'url' => $link );
		}
		if ( ! is_array( $link ) ) {
			return array();
		}
		$url = (string) ( $link['url'] ?? '' );
		if ( ! empty( $link['postId'] ) ) {
			$permalink = get_permalink( (int) $link['postId'] );
			if ( $permalink ) {
				$url = $permalink;
			}
		}
		if ( '' === $url ) {
			return array();
		}
		$attrs = array( 'href' => $url );
		$rel   = array();
		if ( ! empty( $link['newTab'] ) ) {
			$attrs['target'] = '_blank';
			$rel[]           = 'noopener';
		}
		if ( ! empty( $link['nofollow'] ) ) {
			$rel[] = 'nofollow';
		}
		if ( $rel ) {
			$attrs['rel'] = implode( ' ', $rel );
		}
		return $attrs;
	}

	/**
	 * Inline text output (already sanitized on save; sanitized again on output).
	 *
	 * @param mixed $text Text.
	 */
	public static function inline( $text ): string {
		if ( ! is_scalar( $text ) ) {
			return '';
		}
		return wp_kses( (string) $text, \Midground\Model\Props::inline_tags() );
	}

	/**
	 * CSS for a document (cached per post by Storage).
	 *
	 * @param array $doc Document.
	 */
	public function css_for_doc( array $doc ): string {
		return Style_Compiler::compile_nodes( $doc['content'] ?? array() );
	}
}
