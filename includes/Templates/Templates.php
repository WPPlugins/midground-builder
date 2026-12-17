<?php
/**
 * Theme templates built with Midground: header, footer, single, page, archive,
 * search, 404, product and product archive.
 *
 * @package Midground
 */

namespace Midground\Templates;

use Midground\Plugin;
use Midground\Render\Context;
use WP_REST_Request;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Templates service.
 */
final class Templates {

	public const POST_TYPE       = 'midground_template';
	public const META_TYPE       = '_midground_template_type';
	public const META_CONDITIONS = '_midground_conditions';
	public const META_PRIORITY   = '_midground_priority';
	public const META_DEFAULT    = '_midground_default_part';
	public const OPTION_DEFAULTS = 'midground_default_parts';

	/**
	 * Resolved template per location for this request.
	 *
	 * @var array<string, int|null>
	 */
	private array $resolved = array();

	/**
	 * Hooks.
	 */
	public function hooks(): void {
		add_action( 'init', array( self::class, 'register_post_type' ) );
		add_filter( 'midground_render_location', array( $this, 'filter_render_location' ), 10, 2 );
		add_action( 'midground/rest_routes', array( $this, 'routes' ) );
		add_filter( 'manage_' . self::POST_TYPE . '_posts_columns', array( $this, 'columns' ) );
		add_action( 'manage_' . self::POST_TYPE . '_posts_custom_column', array( $this, 'column' ), 10, 2 );
		add_action( 'admin_notices', array( $this, 'list_header' ) );
		add_filter( 'get_edit_post_link', array( $this, 'edit_link' ), 10, 2 );
		add_action( 'wp_body_open', array( $this, 'generic_header' ), 1 );
		add_action( 'admin_init', array( $this, 'maybe_create_default_parts' ), 20 );
		add_action( 'midground/site_part_replaced', array( $this, 'retire_default_part' ) );
		add_action( 'admin_bar_menu', array( $this, 'admin_bar' ), 82 );
	}

	/**
	 * Site parts: the header and footer shown around every page.
	 */
	public static function part_types(): array {
		return array(
			'header' => __( 'Header', 'midground-builder' ),
			'footer' => __( 'Footer', 'midground-builder' ),
		);
	}

	/**
	 * Whether the active theme shows Midground headers and footers.
	 */
	public static function parts_supported(): bool {
		return current_theme_supports( 'midground' );
	}

	/**
	 * The template used for a site part across the site: the published one with a
	 * site-wide rule and the highest priority (then the newest), otherwise the
	 * newest unpublished one of that type.
	 *
	 * @param string $type header|footer.
	 */
	public function site_part( string $type ): ?int {
		$best = null;
		foreach ( $this->candidates( $type ) as $c ) {
			$site = false;
			foreach ( $c['rules'] as $rule ) {
				if ( 'include' === $rule['mode'] && 'site' === $rule['rule'] ) {
					$site = true;
				}
			}
			$score = array( $site ? 1 : 0, (int) $c['priority'], (int) $c['modified'], (int) $c['id'] );
			if ( null === $best || $score > $best[0] ) {
				$best = array( $score, (int) $c['id'] );
			}
		}
		if ( $best ) {
			return $best[1];
		}
		$drafts = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => array( 'draft', 'pending', 'private', 'future' ),
				'posts_per_page' => 1,
				'orderby'        => 'modified',
				'fields'         => 'ids',
				'meta_key'       => self::META_TYPE, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'     => $type, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
		return $drafts ? (int) $drafts[0] : null;
	}

	/**
	 * Nodes of a library item (library format, without ids).
	 *
	 * @param string $id Library item id.
	 */
	private function library_nodes( string $id ): array {
		foreach ( Plugin::get( 'library' )->all() as $kind ) {
			foreach ( $kind as $item ) {
				if ( $item['id'] === $id ) {
					return $item['nodes'];
				}
			}
		}
		return array();
	}

	/**
	 * Point the default footer's menu at a menu, or remove it when there is none.
	 *
	 * @param array $nodes   Nodes.
	 * @param int   $menu_id Menu term id (0 = none).
	 */
	private function footer_menu( array $nodes, int $menu_id ): array {
		$out = array();
		foreach ( $nodes as $node ) {
			if ( 'footer-menu' === ( $node['name'] ?? '' ) ) {
				if ( ! $menu_id ) {
					continue;
				}
				unset( $node['name'] );
				$node['props']['menu'] = $menu_id;
			}
			if ( ! empty( $node['children'] ) ) {
				$node['children'] = $this->footer_menu( $node['children'], $menu_id );
			}
			$out[] = $node;
		}
		return $out;
	}

	/**
	 * Hash of a template's stored document (to tell an untouched default part).
	 *
	 * @param int $id Template.
	 */
	private function doc_hash( int $id ): string {
		return md5( (string) get_post_meta( $id, \Midground\Model\Storage::META_DOC, true ) );
	}

	/**
	 * Drop cached template lists.
	 */
	public function flush_cache(): void {
		foreach ( array_keys( self::types() ) as $t ) {
			wp_cache_delete( 'midground_tpl_' . $t, 'midground' );
		}
		$this->resolved = array();
	}

	/**
	 * Create a header or footer from the library design, shown on the whole site.
	 *
	 * @param string $type header|footer.
	 * @return int|\WP_Error Template id.
	 */
	public function create_part( string $type ) {
		if ( ! isset( self::part_types()[ $type ] ) ) {
			return new \WP_Error( 'midground_part_type', __( 'Unknown site part.', 'midground-builder' ), array( 'status' => 400 ) );
		}
		$nodes = $this->library_nodes( 'header' === $type ? 'header-bar' : 'footer-simple' );
		if ( 'footer' === $type ) {
			// The footer menu shows the menu in the theme's footer location, or is left out.
			$locations = get_nav_menu_locations();
			$nodes     = $this->footer_menu( $nodes, (int) ( $locations['footer'] ?? 0 ) );
		}
		$id    = wp_insert_post(
			wp_slash(
				array(
					'post_type'   => self::POST_TYPE,
					'post_status' => 'draft',
					'post_title'  => self::part_types()[ $type ],
					'meta_input'  => array(
						self::META_TYPE       => $type,
						self::META_CONDITIONS => wp_json_encode(
							array(
								array(
									'mode'  => 'include',
									'rule'  => 'site',
									'value' => 0,
								),
							)
						),
					),
				)
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$settings = 'header' === $type ? array( 'sticky' => (bool) get_theme_mod( 'midground_sticky_header', true ) ) : array();
		$result   = Plugin::storage()->save(
			(int) $id,
			array(
				'version'  => MIDGROUND_SCHEMA_VERSION,
				'settings' => $settings,
				'content'  => $nodes,
			),
			array( 'status' => 'publish' )
		);
		if ( is_wp_error( $result ) ) {
			wp_delete_post( (int) $id, true );
			return $result;
		}
		update_post_meta( (int) $id, self::META_DEFAULT, $this->doc_hash( (int) $id ) );
		$this->flush_cache();
		return (int) $id;
	}

	/**
	 * The first time the plugin runs with a theme that shows Midground headers and
	 * footers, create a header and a footer so they are there to edit.
	 */
	public function maybe_create_default_parts(): void {
		if ( wp_doing_ajax() || get_option( self::OPTION_DEFAULTS ) || ! self::parts_supported() || ! current_user_can( 'edit_theme_options' ) ) {
			return;
		}
		/**
		 * Whether to create a default header and footer the first time.
		 *
		 * @param bool $create Default true.
		 */
		if ( ! apply_filters( 'midground/create_default_parts', true ) ) {
			return;
		}
		update_option( self::OPTION_DEFAULTS, MIDGROUND_VERSION, false );
		foreach ( array_keys( self::part_types() ) as $type ) {
			$exists = get_posts(
				array(
					'post_type'      => self::POST_TYPE,
					'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
					'posts_per_page' => 1,
					'fields'         => 'ids',
					'meta_key'       => self::META_TYPE, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
					'meta_value'     => $type, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				)
			);
			if ( ! $exists ) {
				$this->create_part( $type );
			}
		}
	}

	/**
	 * Another header or footer takes over (demo or starter site import): move the
	 * automatically created one to the trash if nobody has changed it.
	 *
	 * @param string $type header|footer.
	 */
	public function retire_default_part( $type ): void {
		$ids = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'posts_per_page' => 20,
				'fields'         => 'ids',
				'meta_key'       => self::META_DEFAULT, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			)
		);
		foreach ( $ids as $id ) {
			if ( $this->type_of( (int) $id ) === $type && get_post_meta( (int) $id, self::META_DEFAULT, true ) === $this->doc_hash( (int) $id ) ) {
				wp_trash_post( (int) $id );
			}
		}
		$this->flush_cache();
	}

	/**
	 * Site information for the editor: header, footer and templates.
	 */
	public function site_info(): array {
		$parts = array();
		foreach ( self::part_types() as $type => $label ) {
			$id             = $this->site_part( $type );
			$parts[ $type ] = $id ? array(
				'id'     => $id,
				'title'  => get_the_title( $id ),
				'status' => get_post_status( $id ),
				'url'    => \Midground\Admin\Admin::editor_url( $id ),
			) : null;
		}
		$templates = array();
		foreach (
			get_posts(
				array(
					'post_type'      => self::POST_TYPE,
					'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
					'posts_per_page' => 100,
					'orderby'        => 'title',
					'order'          => 'ASC',
				)
			) as $p
		) {
			$type        = $this->type_of( $p->ID );
			$templates[] = array(
				'id'        => $p->ID,
				'title'     => $p->post_title ? $p->post_title : __( '(no title)', 'midground-builder' ),
				'type'      => $type,
				'typeLabel' => self::types()[ $type ] ?? $type,
				'status'    => $p->post_status,
				'url'       => \Midground\Admin\Admin::editor_url( $p->ID ),
			);
		}
		return array(
			'supported'    => self::parts_supported(),
			'parts'        => $parts,
			'templates'    => $templates,
			'types'        => self::types(),
			'templatesUrl' => admin_url( 'edit.php?post_type=' . self::POST_TYPE ),
			'menusUrl'     => admin_url( 'nav-menus.php' ),
			'identityUrl'  => admin_url( 'customize.php?autofocus[section]=title_tagline' ),
			'newUrl'       => add_query_arg(
				array(
					'action'    => 'midground_new',
					'post_type' => self::POST_TYPE,
					'_wpnonce'  => wp_create_nonce( 'midground_new' ),
				),
				admin_url( 'admin-post.php' )
			),
		);
	}

	/**
	 * "Edit header" and "Edit footer" in the toolbar on the site.
	 *
	 * @param \WP_Admin_Bar $bar Toolbar.
	 */
	public function admin_bar( $bar ): void {
		if ( is_admin() || ! is_admin_bar_showing() || ! self::parts_supported() || ! current_user_can( 'edit_theme_options' ) ) {
			return;
		}
		$labels = array(
			'header' => __( 'Edit header', 'midground-builder' ),
			'footer' => __( 'Edit footer', 'midground-builder' ),
		);
		$parent = $bar->get_node( 'midground-edit' ) ? 'midground-edit' : false;
		if ( ! $parent ) {
			$bar->add_node(
				array(
					'id'    => 'midground-site',
					'title' => __( 'Header & footer', 'midground-builder' ),
					'href'  => admin_url( 'admin.php?page=midground-header' ),
				)
			);
			$parent = 'midground-site';
		}
		foreach ( $labels as $type => $label ) {
			$id = $this->resolve( $type );
			$bar->add_node(
				array(
					'parent' => $parent,
					'id'     => 'midground-edit-' . $type,
					'title'  => $label,
					'href'   => $id ? \Midground\Admin\Admin::editor_url( $id ) : admin_url( 'admin.php?page=midground-' . $type ),
				)
			);
		}
	}

	/**
	 * Template types that can be created: the header and footer (Midground Pro adds the rest).
	 */
	public static function types(): array {
		/**
		 * Template types offered for new templates.
		 *
		 * @param array $types type => label.
		 */
		return (array) apply_filters(
			'midground/template_types',
			array(
				'header' => __( 'Header', 'midground-builder' ),
				'footer' => __( 'Footer', 'midground-builder' ),
			)
		);
	}

	/**
	 * Register the post type. All capabilities map to edit_theme_options.
	 */
	public static function register_post_type(): void {
		if ( post_type_exists( self::POST_TYPE ) ) {
			return;
		}
		$cap = 'edit_theme_options';
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => array(
					'name'          => __( 'Templates', 'midground-builder' ),
					'singular_name' => __( 'Template', 'midground-builder' ),
					'add_new_item'  => __( 'New template', 'midground-builder' ),
					'edit_item'     => __( 'Edit template', 'midground-builder' ),
					'not_found'     => __( 'No templates yet.', 'midground-builder' ),
					'menu_name'     => __( 'Templates', 'midground-builder' ),
				),
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => true,
				'show_in_menu'        => false,
				'show_in_rest'        => false,
				'supports'            => array( 'title', 'revisions', 'author' ),
				'rewrite'             => false,
				'map_meta_cap'        => false,
				'capabilities'        => array(
					'edit_post'              => $cap,
					'read_post'              => $cap,
					'delete_post'            => $cap,
					'edit_posts'             => $cap,
					'edit_others_posts'      => $cap,
					'delete_posts'           => $cap,
					'publish_posts'          => $cap,
					'read_private_posts'     => $cap,
					'create_posts'           => $cap,
					'delete_published_posts' => $cap,
					'delete_others_posts'    => $cap,
					'edit_published_posts'   => $cap,
				),
			)
		);
	}

	/**
	 * Type of a template.
	 *
	 * @param int $id Template id.
	 */
	public function type_of( int $id ): string {
		$type = sanitize_key( (string) get_post_meta( $id, self::META_TYPE, true ) );
		return '' === $type ? 'header' : $type;
	}

	/**
	 * Conditions of a template.
	 *
	 * @param int $id Template id.
	 */
	public function conditions_of( int $id ): array {
		$raw = get_post_meta( $id, self::META_CONDITIONS, true );
		return Conditions::sanitize( is_string( $raw ) ? json_decode( $raw, true ) : array() );
	}

	/**
	 * Published templates of a type as candidates.
	 *
	 * @param string $type Type.
	 */
	public function candidates( string $type ): array {
		$cache_key = 'midground_tpl_' . $type;
		$found     = wp_cache_get( $cache_key, 'midground' );
		if ( false !== $found ) {
			return $found;
		}
		$posts = get_posts(
			array(
				'post_type'        => self::POST_TYPE,
				'post_status'      => 'publish',
				'posts_per_page'   => 100,
				'meta_key'         => self::META_TYPE, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'       => $type, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'suppress_filters' => false,
			)
		);
		$out   = array();
		foreach ( $posts as $p ) {
			$out[] = array(
				'id'       => $p->ID,
				'rules'    => $this->conditions_of( $p->ID ),
				'priority' => (int) get_post_meta( $p->ID, self::META_PRIORITY, true ),
				'modified' => (int) get_post_modified_time( 'U', true, $p ),
				'title'    => $p->post_title,
			);
		}
		wp_cache_set( $cache_key, $out, 'midground' );
		return $out;
	}

	/**
	 * Template id for a location in the current request (null = none).
	 *
	 * @param string $location header|footer|content.
	 */
	public function resolve( string $location ): ?int {
		if ( array_key_exists( $location, $this->resolved ) ) {
			return $this->resolved[ $location ];
		}
		$frontend = Plugin::get( 'frontend' );
		$forced   = $frontend->canvas_template();
		/**
		 * The content template type for the current request (Midground Pro: single, page,
		 * archive …). The free builder has header and footer templates only.
		 *
		 * @param string|null $type Type.
		 */
		$type     = 'content' === $location ? apply_filters( 'midground/content_template_type', null ) : $location;
		$result   = null;

		if ( $forced && $type && get_post_type( $forced ) === self::POST_TYPE && $this->type_of( $forced ) === $type ) {
			$result = $forced;
		} elseif ( $type ) {
			$resolved = Conditions::resolve( $this->candidates( $type ), Conditions::current_request() );
			$result   = $resolved['winner'];
		}
		/**
		 * Filter the template chosen for a location.
		 *
		 * @param int|null $result   Template id.
		 * @param string   $location Location.
		 * @param string   $type     Template type.
		 */
		$result                        = apply_filters( 'midground/template_for_location', $result, $location, $type );
		$this->resolved[ $location ] = $result ? (int) $result : null;
		return $this->resolved[ $location ];
	}

	/**
	 * Ids of templates active in this request (for asset pre-loading).
	 */
	public function active_template_ids(): array {
		if ( is_admin() ) {
			return array();
		}
		return array_values( array_filter( array( $this->resolve( 'header' ), $this->resolve( 'footer' ), $this->resolve( 'content' ) ) ) );
	}

	/**
	 * Render a template document for the current request.
	 *
	 * @param int $template_id Template.
	 */
	public function render_template( int $template_id ): string {
		$frontend = Plugin::get( 'frontend' );
		$editing  = $frontend->canvas_id() === $template_id;
		$post_id  = is_singular() ? (int) get_queried_object_id() : 0;
		$ctx      = new Context( $editing ? 'editor' : 'frontend', $post_id, $template_id );
		$html     = \Midground\Render\Renderer::finish( Plugin::renderer()->render_post( $template_id, $ctx ) );
		if ( ! $editing ) {
			$frontend->enqueue_post_css( $template_id );
			$frontend->after_render( $ctx );
		} else {
			$html = '<div class="mg-canvas-root" data-mg-root="' . esc_attr( (string) $template_id ) . '">' . $html . '</div>';
		}
		return $html;
	}

	/**
	 * Location rendering for themes (`midground_render_location` filter).
	 *
	 * @param bool   $done     Already rendered.
	 * @param string $location Location.
	 */
	public function filter_render_location( $done, $location ): bool {
		if ( $done ) {
			return true;
		}
		return $this->render_location( (string) $location );
	}

	/**
	 * Echo a location template. Returns true when rendered.
	 *
	 * @param string $location header|footer.
	 */
	public function render_location( string $location ): bool {
		$id = $this->resolve( $location );
		if ( ! $id ) {
			return false;
		}
		$doc    = Plugin::storage()->get_doc( $id );
		$tag    = 'footer' === $location ? 'footer' : 'header';
		$class  = 'mg-location mg-location-' . $location;
		// In the editor preview, say which template this is so it can be opened with a click.
		$canvas = Plugin::get( 'frontend' )->canvas_id() && Plugin::get( 'frontend' )->canvas_id() !== $id ? ' data-mg-template="' . (int) $id . '"' : '';
		$sticky = ! empty( $doc['settings']['sticky'] );
		if ( 'header' === $location && $sticky ) {
			$class .= ' is-sticky';
		}
		// The document's own sections decide the landmarks inside.
		$html = '<' . $tag . ' class="' . esc_attr( $class ) . '" data-mg-location="' . esc_attr( $location ) . '" id="' . ( 'header' === $location ? 'masthead' : 'colophon' ) . '"' . $canvas . '>'
			. $this->render_template( $id )
			. '</' . $tag . '>';
		echo wp_kses( $html, \Midground\Render\Kses::tags() );
		return true;
	}

	/**
	 * Header for themes that do not call the Midground location filter
	 * (only when the active theme has not declared support).
	 */
	public function generic_header(): void {
		if ( current_theme_supports( 'midground' ) || ! apply_filters( 'midground/inject_header_in_other_themes', false ) ) {
			return;
		}
		$this->render_location( 'header' );
	}

	/**
	 * Preview URL for a template or component in the editor canvas.
	 *
	 * @param \WP_Post $post Template/component.
	 * @param array    $args Canvas args.
	 */
	public function canvas_url( \WP_Post $post, array $args ): string {
		/**
		 * Canvas address for something other than a template (Midground Pro: components).
		 *
		 * @param string|null $url  Address.
		 * @param \WP_Post    $post Post.
		 * @param array       $args Query arguments.
		 */
		$url = apply_filters( 'midground/canvas_url', null, $post, $args );
		if ( is_string( $url ) && '' !== $url ) {
			return $url;
		}
		$args['midground_template'] = $post->ID;
		return add_query_arg( $args, $this->preview_url( $post ) );
	}

	/**
	 * URL of real content to preview a template with.
	 *
	 * @param \WP_Post $post Template.
	 */
	public function preview_url( \WP_Post $post ): string {
		$type    = $this->type_of( $post->ID );
		$doc     = Plugin::storage()->get_doc( $post->ID );
		$preview = (int) ( $doc['settings']['previewPost'] ?? 0 );
		/**
		 * Preview address for a template type other than header and footer (Midground Pro).
		 *
		 * @param string|null $url     Address.
		 * @param \WP_Post    $post    Template.
		 * @param string      $type    Template type.
		 * @param int         $preview Chosen preview post or term.
		 */
		$url = apply_filters( 'midground/template_preview_url', null, $post, $type, $preview );
		if ( is_string( $url ) && '' !== $url ) {
			return $url;
		}
		if ( $preview && get_post_status( $preview ) ) {
			return get_permalink( $preview );
		}
		return home_url( '/' );
	}

	/**
	 * The post a single/page/product template is previewed with (0 = none).
	 *
	 * @param \WP_Post $post Template.
	 */
	public function preview_post( \WP_Post $post ): int {
		/**
		 * The post a content template is previewed with (Midground Pro).
		 *
		 * @param int      $post_id Post (0 = none).
		 * @param \WP_Post $post    Template.
		 */
		return (int) apply_filters( 'midground/template_preview_post', 0, $post );
	}

	/**
	 * Template info for the editor.
	 *
	 * @param \WP_Post $post Template.
	 */
	public function editor_info( \WP_Post $post ): array {
		$type = $this->type_of( $post->ID );
		return array(
			'type'       => $type,
			'types'      => self::types(),
			'conditions' => $this->conditions_of( $post->ID ),
			'priority'   => (int) get_post_meta( $post->ID, self::META_PRIORITY, true ),
			'catalog'    => Conditions::catalog( $type ),
			'conflicts'  => $this->conflicts_for( $post->ID ),
			'preview'    => $this->preview_candidates( $type ),
			'contextPost' => $this->preview_post( $post ),
		);
	}

	/**
	 * Content that can be used to preview a template.
	 *
	 * @param string $type Template type.
	 */
	public function preview_candidates( string $type ): array {
		$out = array();
		if ( in_array( $type, array( 'header', 'footer' ), true ) ) {
			foreach ( get_posts(
				array(
					'post_type'      => array( 'page', 'post' ),
					'post_status'    => 'publish',
					'posts_per_page' => 30,
				)
			) as $p ) {
				$out[] = array(
					'id'    => $p->ID,
					'label' => get_the_title( $p ),
				);
			}
		}
		/**
		 * Content to preview other template types with (Midground Pro).
		 *
		 * @param array  $out  List of {id, label}.
		 * @param string $type Template type.
		 */
		return (array) apply_filters( 'midground/template_preview_candidates', $out, $type );
	}

	/**
	 * Other templates of the same type that tie with this one somewhere.
	 * Two templates conflict when they share a rule with equal specificity
	 * and equal priority.
	 *
	 * @param int $id Template.
	 */
	public function conflicts_for( int $id ): array {
		$type  = $this->type_of( $id );
		$mine  = $this->conditions_of( $id );
		$prio  = (int) get_post_meta( $id, self::META_PRIORITY, true );
		$out   = array();
		foreach ( $this->candidates( $type ) as $c ) {
			if ( (int) $c['id'] === $id || (int) $c['priority'] !== $prio ) {
				continue;
			}
			foreach ( $mine as $a ) {
				if ( 'include' !== $a['mode'] ) {
					continue;
				}
				foreach ( $c['rules'] as $b ) {
					if ( 'include' === $b['mode'] && $a['rule'] === $b['rule'] && (int) $a['value'] === (int) $b['value'] ) {
						$out[ $c['id'] ] = array(
							'id'    => (int) $c['id'],
							'title' => $c['title'],
							'rule'  => $a['rule'],
						);
					}
				}
			}
		}
		return array_values( $out );
	}

	/**
	 * REST routes for template settings.
	 */
	public function routes(): void {
		register_rest_route(
			\Midground\Rest\Rest::NS,
			'/site-parts/(?P<type>header|footer)',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => function ( WP_REST_Request $r ) {
					$type = (string) $r['type'];
					$id   = $this->site_part( $type );
					if ( ! $id ) {
						$id = $this->create_part( $type );
						if ( is_wp_error( $id ) ) {
							return $id;
						}
					}
					return rest_ensure_response(
						array(
							'id'   => $id,
							'url'  => \Midground\Admin\Admin::editor_url( $id ),
							'site' => $this->site_info(),
						)
					);
				},
				'permission_callback' => static fn() => current_user_can( 'edit_theme_options' ),
			)
		);
		register_rest_route(
			\Midground\Rest\Rest::NS,
			'/templates/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => function ( WP_REST_Request $r ) {
						return rest_ensure_response( $this->editor_info( get_post( (int) $r['id'] ) ) );
					},
					'permission_callback' => array( $this, 'can_edit_template' ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'save_settings' ),
					'permission_callback' => array( $this, 'can_edit_template' ),
					'args'                => array(
						'type'       => array(
							'type' => 'string',
							'enum' => array_keys( self::types() ),
						),
						'conditions' => array( 'type' => 'array' ),
						'priority'   => array(
							'type'    => 'integer',
							'minimum' => 0,
							'maximum' => 99,
						),
					),
				),
			)
		);
	}

	/**
	 * Permission for template routes.
	 *
	 * @param WP_REST_Request $r Request.
	 */
	public function can_edit_template( WP_REST_Request $r ): bool {
		$id = (int) $r['id'];
		return get_post_type( $id ) === self::POST_TYPE && current_user_can( 'edit_theme_options' );
	}

	/**
	 * Save template settings.
	 *
	 * @param WP_REST_Request $r Request.
	 */
	public function save_settings( WP_REST_Request $r ): \WP_REST_Response {
		$id = (int) $r['id'];
		if ( null !== $r['type'] ) {
			update_post_meta( $id, self::META_TYPE, sanitize_key( $r['type'] ) );
		}
		if ( null !== $r['conditions'] ) {
			update_post_meta( $id, self::META_CONDITIONS, wp_slash( wp_json_encode( Conditions::sanitize( $r['conditions'] ) ) ) );
		}
		if ( null !== $r['priority'] ) {
			update_post_meta( $id, self::META_PRIORITY, max( 0, min( 99, (int) $r['priority'] ) ) );
		}
		$this->flush_cache();
		return rest_ensure_response( $this->editor_info( get_post( $id ) ) );
	}

	/**
	 * List columns.
	 *
	 * @param array $cols Columns.
	 */
	public function columns( $cols ): array {
		$cols = (array) $cols;
		$new  = array();
		foreach ( $cols as $k => $v ) {
			$new[ $k ] = $v;
			if ( 'title' === $k ) {
				$new['midground_type']       = __( 'Type', 'midground-builder' );
				$new['midground_conditions'] = __( 'Shown on', 'midground-builder' );
			}
		}
		return $new;
	}

	/**
	 * Column content.
	 *
	 * @param string $col Column.
	 * @param int    $id  Post.
	 */
	public function column( $col, $id ): void {
		if ( 'midground_type' === $col ) {
			$type = $this->type_of( (int) $id );
			echo esc_html( self::types()[ $type ] ?? $type );
		}
		if ( 'midground_conditions' === $col ) {
			$labels  = array();
			$catalog = array();
			foreach ( Conditions::catalog( $this->type_of( (int) $id ) ) as $c ) {
				$catalog[ $c['rule'] ] = $c['label'];
			}
			foreach ( $this->conditions_of( (int) $id ) as $rule ) {
				$label = $catalog[ $rule['rule'] ] ?? $rule['rule'];
				if ( $rule['value'] ) {
					$label .= ': #' . $rule['value'];
				}
				/**
				 * Label for a rule in the template list (Midground Pro names posts and terms).
				 *
				 * @param string $label Label.
				 * @param array  $rule  Rule.
				 */
				$label = (string) apply_filters( 'midground/condition_label', $label, $rule );
				$labels[] = ( 'exclude' === $rule['mode'] ? '− ' : '' ) . $label;
			}
			echo esc_html( $labels ? implode( ', ', $labels ) : __( 'Not shown anywhere yet', 'midground-builder' ) );
			$conflicts = $this->conflicts_for( (int) $id );
			if ( $conflicts && 'publish' === get_post_status( (int) $id ) ) {
				echo '<br><span class="mg-conflict">' . esc_html(
					sprintf(
						/* translators: %s: template titles */
						__( 'Same rule and priority as: %s. The most recently changed template wins.', 'midground-builder' ),
						implode( ', ', wp_list_pluck( $conflicts, 'title' ) )
					)
				) . '</span>';
			}
		}
	}

	/**
	 * "New template" buttons above the list.
	 */
	public function list_header(): void {
		$screen = get_current_screen();
		if ( ! $screen || 'edit-' . self::POST_TYPE !== $screen->id ) {
			return;
		}
		echo '<div class="mg-template-new"><strong>' . esc_html__( 'New template:', 'midground-builder' ) . '</strong> ';
		foreach ( self::types() as $type => $label ) {
			$url = wp_nonce_url( admin_url( 'admin-post.php?action=midground_new&post_type=' . self::POST_TYPE . '&template_type=' . $type ), 'midground_new' );
			echo '<a class="button" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a> ';
		}
		echo '</div>';
	}

	/**
	 * Template edit links open the Midground editor.
	 *
	 * @param string $link Link.
	 * @param int    $id   Post.
	 */
	public function edit_link( $link, $id ): string {
		$type = get_post_type( (int) $id );
		if ( in_array( $type, \Midground\Admin\Admin::internal_types(), true ) ) {
			return \Midground\Admin\Admin::editor_url( (int) $id );
		}
		return (string) $link;
	}
}
