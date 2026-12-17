<?php
/**
 * Prop sanitizers, driven by element prop schemas.
 *
 * @package Midground
 */

namespace Midground\Model;

use Midground\Core\Css;
use Midground\Core\Ids;
use Midground\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Sanitizes prop values by schema type.
 */
final class Props {

	/**
	 * Tags allowed in HTML elements: post HTML plus embedded frames, video and audio.
	 */
	public static function html_tags(): array {
		$tags  = wp_kses_allowed_html( 'post' );
		$media = array(
			'src'         => true,
			'width'       => true,
			'height'      => true,
			'title'       => true,
			'class'       => true,
			'id'          => true,
			'style'       => true,
			'loading'     => true,
			'preload'     => true,
			'controls'    => true,
			'autoplay'    => true,
			'muted'       => true,
			'loop'        => true,
			'playsinline' => true,
			'poster'      => true,
		);
		$tags['iframe'] = $media + array(
			'allow'           => true,
			'allowfullscreen' => true,
			'frameborder'     => true,
			'referrerpolicy'  => true,
			'name'            => true,
		);
		$tags['video']  = $media;
		$tags['audio']  = $media;
		$tags['source'] = array(
			'src'    => true,
			'type'   => true,
			'media'  => true,
			'srcset' => true,
			'sizes'  => true,
		);
		$tags['track']  = array(
			'src'     => true,
			'kind'    => true,
			'srclang' => true,
			'label'   => true,
			'default' => true,
		);
		return $tags;
	}

	/**
	 * Allowed tags for inline-editable text (headings, button labels, captions).
	 */
	public static function inline_tags(): array {
		$attrs = array( 'class' => true );
		return array(
			'a'      => array(
				'href'   => true,
				'target' => true,
				'rel'    => true,
				'class'  => true,
			),
			'strong' => $attrs,
			'b'      => $attrs,
			'em'     => $attrs,
			'i'      => $attrs,
			'u'      => $attrs,
			's'      => $attrs,
			'del'    => $attrs,
			'mark'   => $attrs,
			'code'   => $attrs,
			'small'  => $attrs,
			'sub'    => $attrs,
			'sup'    => $attrs,
			// Colored words: kses runs the style value through safecss_filter_attr().
			'span'   => array(
				'class' => true,
				'style' => true,
			),
			'br'     => array(),
		);
	}

	/**
	 * Sanitize a value for a prop schema.
	 *
	 * @param mixed $value  Raw value.
	 * @param array $schema Prop schema.
	 * @param array $ctx    Context: unfiltered (bool), previous (mixed previous value).
	 * @return mixed|null Null means "drop this prop".
	 */
	public static function sanitize( $value, array $schema, array $ctx = array() ) {
		// Dynamic binding: {"dyn": "post.title", "args": {...}, "fallback": "..."}.
		if ( is_array( $value ) && isset( $value['dyn'] ) && ! empty( $schema['dynamic'] ) ) {
			return self::sanitize_dynamic( $value, $schema, $ctx );
		}
		if ( isset( $schema['sanitize'] ) && is_callable( $schema['sanitize'] ) ) {
			return call_user_func( $schema['sanitize'], $value, $schema, $ctx );
		}

		$type = $schema['type'] ?? 'text';
		switch ( $type ) {
			case 'text':
				if ( ! is_scalar( $value ) ) {
					return null;
				}
				return mb_substr( sanitize_text_field( (string) $value ), 0, (int) ( $schema['max'] ?? 500 ) );

			case 'textarea':
				if ( ! is_scalar( $value ) ) {
					return null;
				}
				return mb_substr( sanitize_textarea_field( (string) $value ), 0, (int) ( $schema['max'] ?? 5000 ) );

			case 'inline':
				if ( ! is_scalar( $value ) ) {
					return null;
				}
				return self::inline( (string) $value );

			case 'richtext':
				if ( ! is_scalar( $value ) ) {
					return null;
				}
				return wp_kses_post( (string) $value );

			case 'html':
				if ( ! is_scalar( $value ) ) {
					return null;
				}
				$value = (string) $value;
				// Content WordPress already holds (a stored document, a post's own content) and
				// values that did not change are kept as they are.
				if ( ! empty( $ctx['trusted'] ) || ( isset( $ctx['previous'] ) && $ctx['previous'] === $value ) ) {
					return $value;
				}
				/**
				 * HTML typed into an element, after cleaning: post HTML, embedded frames, video and
				 * audio, never scripts, style blocks or event attributes. Midground Pro keeps the
				 * HTML as written for users who may post unfiltered HTML.
				 *
				 * @param string $clean The cleaned HTML.
				 * @param string $value The HTML as written.
				 * @param array  $ctx   Context: unfiltered, previous.
				 */
				return (string) apply_filters( 'midground/html_prop', wp_kses( $value, self::html_tags() ), $value, $ctx );

			case 'url':
				return is_scalar( $value ) ? self::url( (string) $value ) : null;

			case 'link':
				if ( is_string( $value ) ) {
					$value = array( 'url' => $value );
				}
				if ( ! is_array( $value ) ) {
					return null;
				}
				$url = self::url( (string) ( $value['url'] ?? '' ) );
				$out = array( 'url' => $url ?? '' );
				if ( ! empty( $value['newTab'] ) ) {
					$out['newTab'] = true;
				}
				if ( ! empty( $value['nofollow'] ) ) {
					$out['nofollow'] = true;
				}
				if ( ! empty( $value['postId'] ) ) {
					$out['postId'] = absint( $value['postId'] );
				}
				return $out;

			case 'number':
			case 'range':
				$n = Css::number( $value, $schema );
				if ( null === $n ) {
					return null;
				}
				return ! empty( $schema['integer'] ) ? (int) round( $n ) : $n;

			case 'toggle':
				return (bool) $value;

			case 'select':
			case 'segmented':
				$options = array_map( 'strval', array_keys( (array) ( $schema['options'] ?? array() ) ) );
				$v       = is_scalar( $value ) ? (string) $value : '';
				return in_array( $v, $options, true ) ? $v : null;

			case 'color':
				return is_scalar( $value ) ? Css::color( (string) $value ) : null;

			case 'length':
				return is_scalar( $value ) ? Css::length( (string) $value ) : null;

			case 'icon':
				// An empty string is a chosen "no icon" (elements with a default icon keep it otherwise).
				if ( '' === $value ) {
					return '';
				}
				return ( is_string( $value ) && preg_match( '/^[a-z0-9-]{1,48}$/', $value ) ) ? $value : null;

			case 'media':
				return self::media( $value );

			case 'formref':
				if ( ! is_array( $value ) ) {
					return null;
				}
				$plugin = sanitize_key( (string) ( $value['plugin'] ?? '' ) );
				$id     = preg_replace( '/[^0-9]/', '', (string) ( $value['id'] ?? '' ) );
				return '' !== $plugin && '' !== $id ? array(
					'plugin' => $plugin,
					'id'     => $id,
				) : null;

			case 'place':
				if ( ! is_array( $value ) ) {
					return null;
				}
				$place = array( 'address' => mb_substr( sanitize_text_field( (string) ( $value['address'] ?? '' ) ), 0, 200 ) );
				$lat   = is_numeric( $value['lat'] ?? null ) ? (float) $value['lat'] : null;
				$lng   = is_numeric( $value['lng'] ?? null ) ? (float) $value['lng'] : null;
				if ( null !== $lat && null !== $lng && abs( $lat ) <= 90 && abs( $lng ) <= 180 ) {
					$place['lat'] = round( $lat, 6 );
					$place['lng'] = round( $lng, 6 );
				}
				return '' === $place['address'] && ! isset( $place['lat'] ) ? null : $place;

			case 'datetime':
				if ( ! is_scalar( $value ) || ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})$/', (string) $value, $m ) ) {
					return null;
				}
				return checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) && (int) $m[4] < 24 && (int) $m[5] < 60 ? (string) $value : null;

			case 'gallery':
				if ( ! is_array( $value ) ) {
					return null;
				}
				$items = array();
				foreach ( array_slice( $value, 0, 120 ) as $item ) {
					$m = self::media( $item );
					if ( $m ) {
						$items[] = $m;
					}
				}
				return $items;

			case 'post':
			case 'term':
			case 'menu':
				return absint( $value ) ?: null;

			case 'posts':
			case 'terms':
				if ( ! is_array( $value ) ) {
					return null;
				}
				return array_values( array_filter( array_map( 'absint', array_slice( $value, 0, 100 ) ) ) );

			case 'query':
				return self::query( $value );

			case 'repeater':
				return self::repeater( $value, $schema, $ctx );

			case 'key':
				return is_scalar( $value ) ? substr( sanitize_key( (string) $value ), 0, 64 ) : null;

			case 'object':
				// Free-form object used by specialised controls; each field sanitized by sub-schema.
				if ( ! is_array( $value ) ) {
					return null;
				}
				$out = array();
				foreach ( (array) ( $schema['fields'] ?? array() ) as $k => $sub ) {
					if ( array_key_exists( $k, $value ) ) {
						$v = self::sanitize( $value[ $k ], $sub, $ctx );
						if ( null !== $v ) {
							$out[ $k ] = $v;
						}
					}
				}
				return $out;
		}
		/**
		 * Sanitize a field type an add-on defines (null drops the value).
		 *
		 * @param mixed|null $clean  Sanitized value.
		 * @param mixed      $value  Raw value.
		 * @param array      $schema Field schema.
		 * @param array      $ctx    Context.
		 */
		return apply_filters( 'midground/sanitize_prop', null, $value, $schema, $ctx );
	}

	/**
	 * Inline HTML.
	 *
	 * @param string $value Raw.
	 */
	public static function inline( string $value ): string {
		$value = wp_kses( $value, self::inline_tags() );
		// Force safe rel on target=_blank links.
		return preg_replace_callback(
			'/<a\s[^>]*target=("|\')_blank\1[^>]*>/i',
			static function ( $m ) {
				if ( stripos( $m[0], 'rel=' ) !== false ) {
					return $m[0];
				}
				return substr( $m[0], 0, -1 ) . ' rel="noopener">';
			},
			$value
		);
	}

	/**
	 * URL: http(s), mailto, tel, relative paths and #anchors.
	 *
	 * @param string $url Raw URL.
	 */
	public static function url( string $url ): ?string {
		$url = trim( $url );
		if ( '' === $url ) {
			return '';
		}
		if ( preg_match( '/^#[A-Za-z][A-Za-z0-9_\-:.]{0,80}$/', $url ) ) {
			return $url;
		}
		$clean = esc_url_raw( $url, array( 'http', 'https', 'mailto', 'tel' ) );
		return '' === $clean ? null : $clean;
	}

	/**
	 * Media reference.
	 *
	 * @param mixed $value Raw.
	 */
	public static function media( $value ): ?array {
		if ( is_numeric( $value ) ) {
			$value = array( 'id' => (int) $value );
		}
		if ( ! is_array( $value ) ) {
			return null;
		}
		$out = array();
		if ( ! empty( $value['id'] ) ) {
			$out['id'] = absint( $value['id'] );
		}
		if ( ! empty( $value['url'] ) ) {
			$url = esc_url_raw( (string) $value['url'], array( 'http', 'https' ) );
			if ( '' !== $url ) {
				$out['url'] = $url;
			}
		}
		if ( empty( $out ) ) {
			return null;
		}
		if ( isset( $value['alt'] ) && is_scalar( $value['alt'] ) ) {
			$out['alt'] = mb_substr( sanitize_text_field( (string) $value['alt'] ), 0, 300 );
		}
		foreach ( array( 'width', 'height' ) as $dim ) {
			if ( ! empty( $value[ $dim ] ) ) {
				$out[ $dim ] = min( 20000, absint( $value[ $dim ] ) );
			}
		}
		return $out;
	}

	/**
	 * Post query.
	 *
	 * @param mixed $value Raw.
	 */
	public static function query( $value ): ?array {
		if ( ! is_array( $value ) ) {
			return null;
		}
		$sources = array( 'custom', 'current', 'related', 'manual' );
		$orders  = array( 'date', 'title', 'modified', 'menu_order', 'rand', 'comment_count', 'price', 'popularity', 'rating' );
		$source  = (string) ( $value['source'] ?? 'custom' );
		$orderby = (string) ( $value['orderBy'] ?? 'date' );
		$out     = array(
			'source'   => in_array( $source, $sources, true ) ? $source : 'custom',
			'postType' => sanitize_key( (string) ( $value['postType'] ?? 'post' ) ),
			'perPage'  => max( 1, min( 48, absint( $value['perPage'] ?? 6 ) ) ),
			'orderBy'  => in_array( $orderby, $orders, true ) ? $orderby : 'date',
			'order'    => 'ASC' === strtoupper( (string) ( $value['order'] ?? 'DESC' ) ) ? 'ASC' : 'DESC',
			'offset'   => min( 100, absint( $value['offset'] ?? 0 ) ),
		);
		if ( ! empty( $value['taxonomy'] ) ) {
			$out['taxonomy'] = sanitize_key( (string) $value['taxonomy'] );
		}
		if ( ! empty( $value['terms'] ) && is_array( $value['terms'] ) ) {
			$out['terms'] = array_values( array_filter( array_map( 'absint', array_slice( $value['terms'], 0, 50 ) ) ) );
		}
		if ( ! empty( $value['ids'] ) && is_array( $value['ids'] ) ) {
			$out['ids'] = array_values( array_filter( array_map( 'absint', array_slice( $value['ids'], 0, 48 ) ) ) );
		}
		foreach ( array( 'excludeCurrent', 'featured', 'onSale', 'inStock', 'stickyFirst' ) as $flag ) {
			if ( ! empty( $value[ $flag ] ) ) {
				$out[ $flag ] = true;
			}
		}
		return $out;
	}

	/**
	 * Repeater items; each item gets a stable `_id`.
	 *
	 * @param mixed $value  Raw.
	 * @param array $schema Schema with `fields`.
	 * @param array $ctx    Context.
	 */
	public static function repeater( $value, array $schema, array $ctx ): ?array {
		if ( ! is_array( $value ) ) {
			return null;
		}
		$fields = (array) ( $schema['fields'] ?? array() );
		$max    = (int) ( $schema['maxItems'] ?? 60 );
		$out    = array();
		$seen   = array();
		foreach ( array_slice( array_values( $value ), 0, $max ) as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$clean = array();
			$id    = isset( $item['_id'] ) && Ids::is_valid( $item['_id'] ) && ! isset( $seen[ $item['_id'] ] ) ? $item['_id'] : Ids::generate();
			$seen[ $id ]    = true;
			$clean['_id'] = $id;
			foreach ( $fields as $k => $sub ) {
				if ( array_key_exists( $k, $item ) ) {
					$v = self::sanitize( $item[ $k ], $sub, $ctx );
					if ( null !== $v ) {
						$clean[ $k ] = $v;
					}
				}
			}
			$out[] = $clean;
		}
		return $out;
	}

	/**
	 * Dynamic binding value.
	 *
	 * @param array $value  Raw binding.
	 * @param array $schema Schema.
	 * @param array $ctx    Context.
	 */
	private static function sanitize_dynamic( array $value, array $schema, array $ctx ): ?array {
		$key = (string) $value['dyn'];
		if ( ! preg_match( '/^[a-z][a-z0-9_]*(\.[a-z0-9_]+){1,3}$/', $key ) ) {
			return null;
		}
		$out  = array( 'dyn' => $key );
		$args = array();
		if ( isset( $value['args'] ) && is_array( $value['args'] ) ) {
			foreach ( $value['args'] as $k => $v ) {
				if ( is_string( $k ) && preg_match( '/^[a-z][a-zA-Z0-9]{0,30}$/', $k ) && is_scalar( $v ) ) {
					$args[ $k ] = mb_substr( sanitize_text_field( (string) $v ), 0, 120 );
				}
			}
		}
		if ( $args ) {
			$out['args'] = $args;
		}
		if ( isset( $value['fallback'] ) ) {
			$fallback_schema = $schema;
			unset( $fallback_schema['dynamic'] );
			$fb = self::sanitize( $value['fallback'], $fallback_schema, $ctx );
			if ( null !== $fb ) {
				$out['fallback'] = $fb;
			}
		}
		return $out;
	}

	/**
	 * Generic sanitizer for props of unknown element types (kept, never rendered raw).
	 *
	 * @param mixed $value Value.
	 * @param int   $depth Depth.
	 * @return mixed
	 */
	public static function generic( $value, int $depth = 0 ) {
		if ( $depth > 8 ) {
			return null;
		}
		if ( is_bool( $value ) || is_int( $value ) || is_float( $value ) || null === $value ) {
			return $value;
		}
		if ( is_string( $value ) ) {
			return wp_kses_post( $value );
		}
		if ( is_array( $value ) ) {
			$out = array();
			foreach ( array_slice( $value, 0, 200, true ) as $k => $v ) {
				$key         = is_int( $k ) ? $k : substr( preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $k ), 0, 64 );
				$out[ $key ] = self::generic( $v, $depth + 1 );
			}
			return $out;
		}
		return null;
	}
}
