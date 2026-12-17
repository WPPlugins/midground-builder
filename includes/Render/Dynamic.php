<?php
/**
 * Dynamic data sources for bindings like {"dyn":"post.title"}.
 *
 * @package Midground
 */

namespace Midground\Render;

defined( 'ABSPATH' ) || exit;

/**
 * Registry and resolver of dynamic sources.
 */
final class Dynamic {

	/**
	 * Sources.
	 *
	 * @var array<string, array>
	 */
	private array $sources = array();

	/**
	 * Loaded flag.
	 *
	 * @var bool
	 */
	private bool $loaded = false;

	/**
	 * Register a source.
	 *
	 * @param string $key Key.
	 * @param array  $def label, group, type (text|html|media|url|number|gallery), resolve(callable(args, Context)), args (schema).
	 */
	public function register( string $key, array $def ): bool {
		if ( ! preg_match( '/^[a-z][a-z0-9_]*(\.[a-z0-9_]+){1,3}$/', $key ) || empty( $def['resolve'] ) || ! is_callable( $def['resolve'] ) ) {
			return false;
		}
		$this->sources[ $key ] = wp_parse_args(
			$def,
			array(
				'label' => $key,
				'group' => 'post',
				'type'  => 'text',
				'args'  => array(),
			)
		);
		return true;
	}

	/**
	 * Load built-ins.
	 */
	private function ensure_loaded(): void {
		if ( $this->loaded ) {
			return;
		}
		$this->loaded = true;
		$this->register_builtin();
		/**
		 * Register additional sources with midground_register_dynamic_source().
		 *
		 * @param Dynamic $dynamic Registry.
		 */
		do_action( 'midground/register_dynamic_sources', $this );
	}

	/**
	 * All sources.
	 */
	public function all(): array {
		$this->ensure_loaded();
		return $this->sources;
	}

	/**
	 * Editor export.
	 */
	public function export_for_editor(): array {
		$out = array();
		foreach ( $this->all() as $key => $def ) {
			$out[] = array(
				'key'   => $key,
				'label' => $def['label'],
				'group' => $def['group'],
				'type'  => $def['type'],
				'args'  => $def['args'],
			);
		}
		return $out;
	}

	/**
	 * Resolve a binding.
	 *
	 * @param array   $binding Binding {dyn, args, fallback}.
	 * @param Context $ctx     Context.
	 * @return mixed Value, or fallback when empty.
	 */
	public function resolve( array $binding, Context $ctx ) {
		$this->ensure_loaded();
		$key      = (string) ( $binding['dyn'] ?? '' );
		$fallback = $binding['fallback'] ?? null;
		if ( ! isset( $this->sources[ $key ] ) ) {
			return $fallback;
		}
		$value = call_user_func( $this->sources[ $key ]['resolve'], (array) ( $binding['args'] ?? array() ), $ctx );
		if ( null === $value || '' === $value || array() === $value || false === $value ) {
			return $fallback;
		}
		return $value;
	}

	/**
	 * Type of a source.
	 *
	 * @param string $key Key.
	 */
	public function type( string $key ): string {
		$this->ensure_loaded();
		return $this->sources[ $key ]['type'] ?? 'text';
	}

	/**
	 * Media value for an attachment.
	 *
	 * @param int $id Attachment id.
	 */
	public static function media_from_attachment( int $id ): ?array {
		if ( ! $id ) {
			return null;
		}
		$src = wp_get_attachment_image_src( $id, 'full' );
		if ( ! $src ) {
			return null;
		}
		return array(
			'id'     => $id,
			'url'    => $src[0],
			'width'  => (int) $src[1],
			'height' => (int) $src[2],
			'alt'    => (string) get_post_meta( $id, '_wp_attachment_image_alt', true ),
		);
	}

	/**
	 * Built-in sources.
	 */
	private function register_builtin(): void {
		$post = static function ( Context $ctx ): ?\WP_Post {
			return $ctx->post_id ? get_post( $ctx->post_id ) : null;
		};

		$this->register(
			'post.title',
			array(
				'label'   => __( 'Post title', 'midground-builder' ),
				'resolve' => static function ( $args, $ctx ) use ( $post ) {
					$p = $post( $ctx );
					return $p ? get_the_title( $p ) : null;
				},
			)
		);
		$this->register(
			'post.excerpt',
			array(
				'label'   => __( 'Post excerpt', 'midground-builder' ),
				'resolve' => static function ( $args, $ctx ) use ( $post ) {
					$p = $post( $ctx );
					if ( ! $p ) {
						return null;
					}
					if ( has_excerpt( $p ) ) {
						return wp_strip_all_tags( get_the_excerpt( $p ) );
					}
					$text = wp_strip_all_tags( strip_shortcodes( excerpt_remove_blocks( $p->post_content ) ) );
					return wp_trim_words( $text, (int) ( $args['words'] ?? 28 ) );
				},
				'args'    => array(
					'words' => array(
						'type'  => 'number',
						'label' => __( 'Words', 'midground-builder' ),
					),
				),
			)
		);
		$this->register(
			'post.date',
			array(
				'label'   => __( 'Publish date', 'midground-builder' ),
				'resolve' => static function ( $args, $ctx ) use ( $post ) {
					$p = $post( $ctx );
					return $p ? get_the_date( (string) ( $args['format'] ?? '' ), $p ) : null;
				},
				'args'    => array(
					'format' => array(
						'type'  => 'text',
						'label' => __( 'Date format (PHP)', 'midground-builder' ),
					),
				),
			)
		);
		$this->register(
			'post.modified',
			array(
				'label'   => __( 'Last updated', 'midground-builder' ),
				'resolve' => static function ( $args, $ctx ) use ( $post ) {
					$p = $post( $ctx );
					return $p ? get_the_modified_date( (string) ( $args['format'] ?? '' ), $p ) : null;
				},
			)
		);
		$this->register(
			'post.author',
			array(
				'label'   => __( 'Author name', 'midground-builder' ),
				'resolve' => static function ( $args, $ctx ) use ( $post ) {
					$p = $post( $ctx );
					return $p ? get_the_author_meta( 'display_name', (int) $p->post_author ) : null;
				},
			)
		);
		$this->register(
			'post.permalink',
			array(
				'label'   => __( 'Post link', 'midground-builder' ),
				'type'    => 'url',
				'resolve' => static function ( $args, $ctx ) use ( $post ) {
					$p = $post( $ctx );
					return $p ? get_permalink( $p ) : null;
				},
			)
		);
		$this->register(
			'post.featured_image',
			array(
				'label'   => __( 'Featured image', 'midground-builder' ),
				'type'    => 'media',
				'resolve' => static function ( $args, $ctx ) use ( $post ) {
					$p = $post( $ctx );
					return $p ? self::media_from_attachment( (int) get_post_thumbnail_id( $p ) ) : null;
				},
			)
		);
		$this->register(
			'post.terms',
			array(
				'label'   => __( 'Categories / terms', 'midground-builder' ),
				'type'    => 'html',
				'resolve' => static function ( $args, $ctx ) use ( $post ) {
					$p = $post( $ctx );
					if ( ! $p ) {
						return null;
					}
					$taxonomy = sanitize_key( (string) ( $args['taxonomy'] ?? ( 'product' === $p->post_type ? 'product_cat' : 'category' ) ) );
					$list     = get_the_term_list( $p, $taxonomy, '', esc_html( (string) ( $args['separator'] ?? ', ' ) ) );
					return is_wp_error( $list ) || ! $list ? null : $list;
				},
				'args'    => array(
					'taxonomy'  => array(
						'type'  => 'text',
						'label' => __( 'Taxonomy', 'midground-builder' ),
					),
					'separator' => array(
						'type'  => 'text',
						'label' => __( 'Separator', 'midground-builder' ),
					),
				),
			)
		);
		$this->register(
			'post.meta',
			array(
				'label'   => __( 'Custom field', 'midground-builder' ),
				'resolve' => static function ( $args, $ctx ) use ( $post ) {
					$p   = $post( $ctx );
					$key = (string) ( $args['key'] ?? '' );
					// Only public meta; protected keys (leading underscore) are never exposed.
					if ( ! $p || '' === $key || is_protected_meta( $key, 'post' ) ) {
						return null;
					}
					$v = get_post_meta( $p->ID, $key, true );
					return is_scalar( $v ) ? (string) $v : null;
				},
				'args'    => array(
					'key' => array(
						'type'  => 'text',
						'label' => __( 'Field key', 'midground-builder' ),
					),
				),
			)
		);
		$this->register(
			'post.comments',
			array(
				'label'   => __( 'Comment count', 'midground-builder' ),
				'resolve' => static function ( $args, $ctx ) use ( $post ) {
					$p = $post( $ctx );
					if ( ! $p ) {
						return null;
					}
					$n = (int) get_comments_number( $p );
					/* translators: %s: number of comments */
					return sprintf( _n( '%s comment', '%s comments', $n, 'midground-builder' ), number_format_i18n( $n ) );
				},
			)
		);
		$this->register(
			'post.reading_time',
			array(
				'label'   => __( 'Reading time', 'midground-builder' ),
				'resolve' => static function ( $args, $ctx ) use ( $post ) {
					$p = $post( $ctx );
					if ( ! $p ) {
						return null;
					}
					$words = str_word_count( wp_strip_all_tags( $p->post_content ) );
					$min   = max( 1, (int) round( $words / 220 ) );
					/* translators: %d: minutes */
					return sprintf( _n( '%d min read', '%d min read', $min, 'midground-builder' ), $min );
				},
			)
		);

		// Site.
		$this->register(
			'site.title',
			array(
				'label'   => __( 'Site title', 'midground-builder' ),
				'group'   => 'site',
				'resolve' => static fn() => get_bloginfo( 'name' ),
			)
		);
		$this->register(
			'site.tagline',
			array(
				'label'   => __( 'Tagline', 'midground-builder' ),
				'group'   => 'site',
				'resolve' => static fn() => get_bloginfo( 'description' ),
			)
		);
		$this->register(
			'site.url',
			array(
				'label'   => __( 'Home link', 'midground-builder' ),
				'group'   => 'site',
				'type'    => 'url',
				'resolve' => static fn() => home_url( '/' ),
			)
		);
		$this->register(
			'site.logo',
			array(
				'label'   => __( 'Site logo', 'midground-builder' ),
				'group'   => 'site',
				'type'    => 'media',
				'resolve' => static fn() => self::media_from_attachment( (int) get_theme_mod( 'custom_logo' ) ),
			)
		);
		$this->register(
			'site.year',
			array(
				'label'   => __( 'Current year', 'midground-builder' ),
				'group'   => 'site',
				'resolve' => static fn() => wp_date( 'Y' ),
			)
		);

		$this->register(
			'site.copyright',
			array(
				'label'   => __( 'Copyright line', 'midground-builder' ),
				'group'   => 'site',
				'resolve' => static fn() => '© ' . wp_date( 'Y' ) . ' ' . get_bloginfo( 'name' ),
			)
		);

		// Archive.
		$this->register(
			'archive.title',
			array(
				'label'   => __( 'Archive title', 'midground-builder' ),
				'group'   => 'archive',
				'resolve' => static function () {
					if ( is_search() ) {
						/* translators: %s: search query */
						return sprintf( __( 'Search results for “%s”', 'midground-builder' ), get_search_query() );
					}
					if ( is_home() && ! is_front_page() ) {
						return get_the_title( (int) get_option( 'page_for_posts' ) );
					}
					if ( function_exists( 'is_shop' ) && is_shop() ) {
						return woocommerce_page_title( false );
					}
					if ( is_archive() ) {
						return wp_strip_all_tags( get_the_archive_title() );
					}
					if ( is_404() ) {
						return __( 'Page not found', 'midground-builder' );
					}
					return null;
				},
			)
		);
		$this->register(
			'archive.description',
			array(
				'label'   => __( 'Archive description', 'midground-builder' ),
				'group'   => 'archive',
				'type'    => 'html',
				'resolve' => static fn() => is_archive() ? get_the_archive_description() : null,
			)
		);
		$this->register(
			'search.query',
			array(
				'label'   => __( 'Search query', 'midground-builder' ),
				'group'   => 'archive',
				'resolve' => static fn() => get_search_query(),
			)
		);
	}
}
