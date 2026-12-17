<?php
/**
 * Frontend output: the midground/document block, assets and the editor canvas mode.
 *
 * @package Midground
 */

namespace Midground\Frontend;

use Midground\Integrations\Themes;
use Midground\Model\Document;
use Midground\Model\Storage;
use Midground\Plugin;
use Midground\Render\Context;
use Midground\Render\Kses;

defined( 'ABSPATH' ) || exit;

/**
 * Frontend service.
 */
final class Frontend {

	/**
	 * Post ids whose CSS has been enqueued.
	 *
	 * @var array<int, bool>
	 */
	private array $css_done = array();

	/**
	 * Structured data for the end of the page.
	 *
	 * @var array<string, array>
	 */
	private array $schema = array();

	/**
	 * Whether runtime JS is enqueued.
	 *
	 * @var bool
	 */
	private bool $runtime = false;

	/**
	 * Canvas post id when the editor preview frame is being served.
	 *
	 * @var int
	 */
	private int $canvas = 0;

	/**
	 * Canvas template id (when editing a template in context).
	 *
	 * @var int
	 */
	private int $canvas_template = 0;

	/**
	 * Hooks.
	 */
	public function hooks(): void {
		add_action( 'init', array( $this, 'register_block' ) );
		add_action( 'init', array( $this, 'register_assets' ), 20 );
		add_action( 'template_redirect', array( $this, 'detect_canvas' ), 1 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ), 20 );
		add_filter( 'body_class', array( $this, 'body_class' ) );
		add_filter( 'excerpt_allowed_blocks', array( $this, 'excerpt_blocks' ) );
		add_filter( 'template_include', array( $this, 'template_include' ), 98 );
		add_filter( 'midground_page_layout', array( $this, 'page_layout' ), 10, 2 );
		add_action( 'wp_head', array( $this, 'print_font_faces' ), 5 );
		add_action( 'wp_head', array( $this, 'mark_scripted' ), 2 );
		add_filter( 'wp_preload_resources', array( $this, 'preload_fonts' ) );
		add_filter( 'the_content', array( $this, 'canvas_content' ), 1 );
	}

	/**
	 * A small script in the head, before the page is drawn. It marks the page as scripted, so
	 * menus that fold into a button on phones do not first show as a list and then jump (the
	 * runtime would set the mark later); if the runtime has not started when the page has
	 * loaded, the mark goes again. And it hides announcement bars the visitor has closed, so
	 * they do not show for a moment.
	 */
	public function mark_scripted(): void {
		if ( ! wp_script_is( 'midground-runtime', 'enqueued' ) ) {
			return;
		}
		$js = "(function(d){var r=d.documentElement;r.classList.add('mg-js');addEventListener('load',function(){if(!window.Midground){r.classList.remove('mg-js');}});";
		if ( ! $this->canvas ) {
			$js .= "try{var s=JSON.parse(localStorage.getItem('mg-dismissed')||'{}'),n=Date.now(),k=Object.keys(s).filter(function(x){return s[x]>n&&/^[A-Za-z0-9_-]+$/.test(x);});if(k.length){var t=d.createElement('style');t.textContent=k.map(function(x){return '[data-mg-announce=\"'+x+'\"]';}).join(',')+'{display:none!important}';d.head.appendChild(t);}}catch(e){}";
		}
		$js .= '})(document);';
		wp_register_script( 'midground-head', false, array(), MIDGROUND_VERSION, false );
		wp_add_inline_script( 'midground-head', $js );
		wp_enqueue_script( 'midground-head' );
	}

	/**
	 * Preload the files of the heading and body fonts, so text does not jump when they
	 * arrive (the bundled fonts, or fonts copied into the WordPress font library). WordPress
	 * prints the preload links (wp_preload_resources, after the styles are queued).
	 *
	 * @param array $resources Resources to preload.
	 */
	public function preload_fonts( $resources ): array {
		$resources = (array) $resources;
		if ( $this->canvas || ( ! current_theme_supports( 'midground-fonts' ) && ! wp_style_is( 'midground', 'enqueued' ) ) ) {
			return $resources;
		}
		$g       = Plugin::globals()->get();
		$bundled = array(
			'schibsted grotesk' => 'schibsted-grotesk-var.woff2',
			'newsreader'        => 'newsreader-var.woff2',
		);
		$base    = current_theme_supports( 'midground-fonts' ) ? get_template_directory_uri() . '/assets/fonts/' : MIDGROUND_URL . 'assets/fonts/';
		$urls    = array();
		foreach ( array( 'heading' => 'h1', 'body' => 'body' ) as $role => $preset ) {
			$first = strtolower( trim( explode( ',', (string) ( $g['fonts'][ $role ] ?? '' ) )[0], " \"'" ) );
			if ( isset( $bundled[ $first ] ) ) {
				$urls[] = $base . $bundled[ $first ];
			} elseif ( '' !== $first ) {
				$url = Plugin::get( 'fonts' )->preload_url( $first, (int) ( $g['type'][ $preset ]['weight'] ?? 400 ) );
				if ( '' !== $url ) {
					$urls[] = $url;
				}
			}
		}
		foreach ( array_unique( $urls ) as $url ) {
			$resources[] = array(
				'href'        => $url,
				'as'          => 'font',
				'type'        => 'font/woff2',
				'crossorigin' => 'anonymous',
			);
		}
		return $resources;
	}

	/**
	 * Asset URL helper.
	 *
	 * @param string $path Relative to assets/.
	 */
	public static function asset( string $path ): string {
		return MIDGROUND_URL . 'assets/' . ltrim( $path, '/' );
	}

	/**
	 * Asset version (file mtime in development, plugin version otherwise).
	 *
	 * @param string $path Relative to assets/.
	 */
	public static function ver( string $path ): string {
		$file = MIDGROUND_DIR . 'assets/' . ltrim( $path, '/' );
		if ( defined( 'WP_ENVIRONMENT_TYPE' ) && 'local' === WP_ENVIRONMENT_TYPE && file_exists( $file ) ) {
			return MIDGROUND_VERSION . '.' . filemtime( $file );
		}
		return MIDGROUND_VERSION;
	}

	/**
	 * Register the document block (server side). Its saved HTML is the snapshot.
	 */
	public function register_block(): void {
		register_block_type(
			'midground/document',
			array(
				'api_version'     => 3,
				'title'           => __( 'Midground document', 'midground-builder' ),
				'category'        => 'design',
				'attributes'      => array(
					'id'   => array( 'type' => 'number' ),
					'hash' => array( 'type' => 'string' ),
				),
				'supports'        => array(
					'html'     => false,
					'inserter' => false,
					'reusable' => false,
				),
				'render_callback' => array( $this, 'render_block' ),
			)
		);
	}

	/**
	 * Render callback: live render from the stored document, snapshot as fallback. Escaped
	 * with Midground's allowed HTML; shortcodes in it (forms, say) are run afterwards by
	 * WordPress, as for any block.
	 *
	 * @param array  $attributes Attributes.
	 * @param string $content    Saved snapshot.
	 */
	public function render_block( $attributes, $content ): string {
		$storage = Plugin::storage();
		$post_id = (int) get_the_ID();
		// Editor canvas: always an editable root, even before the first save.
		if ( $this->canvas && ( $post_id === $this->canvas || (int) ( $attributes['id'] ?? 0 ) === $this->canvas ) ) {
			$ctx  = new Context( 'editor', $this->canvas, $this->canvas );
			$doc  = $storage->get_doc( $this->canvas ) ?? \Midground\Model\Document::blank();
			$html = Plugin::renderer()->render_doc( $doc, $ctx );
			return wp_kses( '<div class="mg-canvas-root" data-mg-root="' . esc_attr( (string) $this->canvas ) . '">' . $html . '</div>', Kses::tags() );
		}
		if ( ! $post_id || ! $storage->is_enabled( $post_id ) ) {
			$post_id = (int) ( $attributes['id'] ?? 0 );
		}
		if ( ! $post_id || ! $storage->is_enabled( $post_id ) ) {
			return wp_kses( (string) $content, Kses::tags() );
		}
		// Excerpts only need text; the snapshot is enough.
		if ( doing_filter( 'get_the_excerpt' ) || doing_filter( 'the_excerpt' ) ) {
			return wp_kses( (string) $content, Kses::tags() );
		}
		$ctx  = new Context( 'frontend', $post_id, $post_id );
		$doc  = $this->preview_doc( $post_id );
		$html = $doc ? Plugin::renderer()->render_doc( $doc, $ctx ) : Plugin::renderer()->render_post( $post_id, $ctx );
		if ( '' === $html ) {
			return wp_kses( (string) $content, Kses::tags() );
		}
		if ( $doc ) {
			wp_add_inline_style( 'midground', wp_strip_all_tags( Plugin::renderer()->css_for_doc( $doc ) ) );
		} else {
			$this->enqueue_post_css( $post_id );
		}
		$this->after_render( $ctx );
		return wp_kses( $html, Kses::tags() );
	}

	/**
	 * Autosaved document for "Preview in a new tab" (only for users who can edit).
	 *
	 * @param int $post_id Post.
	 */
	private function preview_doc( int $post_id ): ?array {
		if ( empty( $_GET['midground_preview_autosave'] ) || ! is_preview() && ! is_singular() ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return null;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return null;
		}
		$autosave = Plugin::storage()->get_autosave( $post_id );
		return $autosave ? $autosave['doc'] : null;
	}

	/**
	 * In the editor canvas, the edited post always renders through the document block.
	 *
	 * @param string $content Content.
	 */
	public function canvas_content( $content ): string {
		if ( $this->canvas && (int) get_the_ID() === $this->canvas && in_the_loop() ) {
			return '<!-- wp:midground/document {"id":' . (int) $this->canvas . '} /-->';
		}
		return (string) $content;
	}

	/**
	 * Enqueue runtime when a late render used interactive features.
	 *
	 * @param Context $ctx Context.
	 */
	public function after_render( Context $ctx ): void {
		if ( $ctx->out->features ) {
			$this->enqueue_runtime();
		}
		foreach ( $ctx->out->css as $key => $css ) {
			if ( ! isset( $this->css_done[ $key ] ) ) {
				$this->css_done[ $key ] = true;
				wp_add_inline_style( 'midground', wp_strip_all_tags( $css ) );
			}
		}
	}

	/**
	 * Add structured data (JSON-LD) to the end of the page.
	 *
	 * @param array $data JSON-LD object.
	 */
	public function add_schema( array $data ): void {
		if ( ! $this->schema ) {
			add_action( 'wp_footer', array( $this, 'print_schema' ), 20 );
		}
		$this->schema[ md5( (string) wp_json_encode( $data ) ) ] = $data;
	}

	/**
	 * Print the structured data.
	 */
	public function print_schema(): void {
		foreach ( $this->schema as $data ) {
			wp_print_inline_script_tag( (string) wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG ), array( 'type' => 'application/ld+json' ) );
		}
		$this->schema = array();
	}

	/**
	 * Register styles and scripts.
	 */
	public function register_assets(): void {
		// The stylesheet, then extensions' stylesheets, then the CSS compiled for the page
		// (inline on "midground", so it comes last and the settings made per element win).
		wp_register_style( 'midground-base', self::asset( 'runtime/midground.css' ), array(), self::ver( 'runtime/midground.css' ) );
		/**
		 * Stylesheets that load after Midground's own and before the CSS compiled for the page
		 * (Midground Pro registers its elements' styles here, depending on "midground-base").
		 *
		 * @param string[] $deps Style handles.
		 */
		wp_register_style( 'midground', false, array_merge( array( 'midground-base' ), (array) apply_filters( 'midground/style_deps', array() ) ), self::ver( 'runtime/midground.css' ) );
		wp_register_script(
			'midground-runtime',
			self::asset( 'runtime/runtime.js' ),
			array(),
			self::ver( 'runtime/runtime.js' ),
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_add_inline_script(
			'midground-runtime',
			'window.MidgroundRuntimeConfig=' . wp_json_encode(
				array(
					'i18n' => array(
						'close'       => __( 'Close', 'midground-builder' ),
						'previous'    => __( 'Previous image', 'midground-builder' ),
						'next'        => __( 'Next image', 'midground-builder' ),
						'menu'        => __( 'Menu', 'midground-builder' ),
						'closeMenu'   => __( 'Close menu', 'midground-builder' ),
						'bgVideo'     => __( 'Background video', 'midground-builder' ),
						/* translators: %d: slide number */
						'goToSlide'   => __( 'Go to slide %d', 'midground-builder' ),
						'pauseSlides' => __( 'Pause the slides', 'midground-builder' ),
						'playSlides'  => __( 'Play the slides', 'midground-builder' ),
					),
				)
			) . ';',
			'before'
		);
	}

	/**
	 * Detect the editor canvas request (?midground_canvas=ID&_midground_nonce=...).
	 */
	public function detect_canvas(): void {
		if ( ! isset( $_GET['midground_canvas'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$post_id = absint( $_GET['midground_canvas'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$nonce   = isset( $_GET['_midground_nonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_midground_nonce'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) || ! wp_verify_nonce( $nonce, 'midground_canvas_' . $post_id ) ) {
			wp_die( esc_html__( 'You are not allowed to edit this content.', 'midground-builder' ), 403 );
		}
		$this->canvas = $post_id;
		if ( isset( $_GET['midground_template'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$this->canvas_template = absint( $_GET['midground_template'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
		show_admin_bar( false );
		add_filter( 'show_admin_bar', '__return_false' );
		nocache_headers();
		// Never let the canvas be embedded elsewhere.
		header( 'X-Frame-Options: SAMEORIGIN' );
	}

	/**
	 * Canvas post id (0 when not in canvas mode).
	 */
	public function canvas_id(): int {
		return $this->canvas;
	}

	/**
	 * Template being edited in context (0 when none).
	 */
	public function canvas_template(): int {
		return $this->canvas_template;
	}

	/**
	 * Midground documents shown in this request: the page (or the posts listed)
	 * and the active templates.
	 */
	public function request_docs(): array {
		$docs = array();
		if ( is_singular() ) {
			$id = (int) get_queried_object_id();
			if ( Plugin::storage()->is_enabled( $id ) ) {
				$docs[] = $id;
			}
		} elseif ( have_posts() ) {
			global $wp_query;
			foreach ( (array) $wp_query->posts as $p ) {
				if ( $p instanceof \WP_Post && Plugin::storage()->is_enabled( $p->ID ) ) {
					$docs[] = $p->ID;
				}
			}
		}
		foreach ( Plugin::templates()->active_template_ids() as $tid ) {
			$docs[] = $tid;
		}
		return array_values( array_unique( $docs ) );
	}

	/**
	 * Enqueue frontend assets for documents known before the head is printed.
	 */
	public function enqueue(): void {
		$docs = $this->request_docs();
		if ( $this->canvas ) {
			$docs[] = $this->canvas;
		}
		$docs = array_values( array_unique( array_filter( $docs ) ) );

		$always = (bool) apply_filters( 'midground/always_enqueue_styles', current_theme_supports( 'midground' ) );
		if ( ! $docs && ! $always ) {
			return;
		}

		wp_enqueue_style( 'midground' );
		// Fonts from the Font Library first, then the design values that use them.
		wp_add_inline_style( 'midground', wp_strip_all_tags( Plugin::get( 'fonts' )->face_css() . Plugin::globals()->css() . ( $this->canvas ? '' : Plugin::globals()->transition_css() ) ) );

		$needs_runtime = false;
		$page          = is_singular() ? (int) get_queried_object_id() : 0;
		foreach ( $docs as $id ) {
			if ( $this->canvas === $id ) {
				continue; // The editor injects live CSS into the canvas.
			}
			if ( $page === $id ) {
				$colors = self::page_colors_css( Plugin::storage()->get_doc( $id ) ?? array() );
				if ( '' !== $colors ) {
					wp_add_inline_style( 'midground', wp_strip_all_tags( $colors ) );
				}
			}
			$this->enqueue_post_css( $id );
			$doc = Plugin::storage()->get_doc( $id );
			if ( $doc && $this->doc_needs_runtime( $doc ) ) {
				$needs_runtime = true;
			}
			if ( $doc ) {
				/**
				 * A document is on the page: add-ons queue what it needs.
				 *
				 * @param array $doc Document.
				 */
				do_action( 'midground/enqueue_doc', $doc );
			}
		}
		if ( $needs_runtime || $this->canvas ) {
			$this->enqueue_runtime();
		}
		if ( $this->canvas ) {
			wp_enqueue_style( 'midground-canvas', self::asset( 'editor/canvas.css' ), array( 'midground' ), self::ver( 'editor/canvas.css' ) );
			/** The editor's canvas is loading: add-ons queue its extra styles. */
			do_action( 'midground/canvas_enqueue' );
		}
	}

	/**
	 * The page background and text colour from a page's settings (the editor shows them on its
	 * canvas the same way): on the body, and as --mg-page-bg/--mg-page-text for the page's own
	 * ground in the full and canvas layouts.
	 *
	 * @param array $doc Document (its colours were checked when it was saved).
	 */
	public static function page_colors_css( array $doc ): string {
		$css = '';
		$bg  = (string) ( $doc['settings']['background'] ?? '' );
		$fg  = (string) ( $doc['settings']['textColor'] ?? '' );
		if ( '' !== $bg ) {
			$css .= 'background-color:' . $bg . ';--mg-page-bg:' . $bg . ';';
		}
		if ( '' !== $fg ) {
			$css .= 'color:' . $fg . ';--mg-page-text:' . $fg . ';';
		}
		return '' !== $css ? 'body.mg-page{' . $css . '}' : '';
	}

	/**
	 * Whether a document needs the runtime script.
	 *
	 * @param array $doc Document.
	 */
	public function doc_needs_runtime( array $doc ): bool {
		// A sticky header turns solid when the page scrolls.
		if ( ! empty( $doc['settings']['sticky'] ) ) {
			return true;
		}
		$needs    = false;
		$registry = Plugin::elements();
		Document::walk(
			$doc['content'] ?? array(),
			static function ( $node ) use ( &$needs, $registry ) {
				if ( $needs || ! empty( $node['hidden'] ) ) {
					return;
				}
				if ( ! empty( $node['fx'] ) ) {
					$needs = true;
					return;
				}
				$def = $registry->get( $node['type'] );
				if ( $def && ! empty( $def['script'] ) ) {
					$needs = true;
				}
				if ( 'gallery' === $node['type'] && ( $node['props']['lightbox'] ?? true ) ) {
					$needs = true;
				}
				if ( 'video' === $node['type'] || ! empty( $node['bgVideo'] ) || ( 'iconbox' === $node['type'] && '' !== trim( (string) ( $node['props']['number'] ?? '' ) ) ) || ( 'reviews' === $node['type'] && 'carousel' === ( $node['props']['view'] ?? '' ) ) ) {
					$needs = true;
				}
			}
		);
		return $needs;
	}

	/**
	 * Enqueue the CSS of one document.
	 *
	 * @param int $post_id Post.
	 */
	public function enqueue_post_css( int $post_id ): void {
		if ( isset( $this->css_done[ $post_id ] ) ) {
			return;
		}
		$this->css_done[ $post_id ] = true;
		if ( ! wp_style_is( 'midground', 'enqueued' ) ) {
			wp_enqueue_style( 'midground' );
			wp_add_inline_style( 'midground', wp_strip_all_tags( Plugin::globals()->css() ) );
		}
		$css = Plugin::storage()->css( $post_id );
		if ( '' !== $css ) {
			wp_add_inline_style( 'midground', wp_strip_all_tags( $css ) );
		}
	}

	/**
	 * Enqueue runtime JS.
	 */
	public function enqueue_runtime(): void {
		if ( $this->runtime ) {
			return;
		}
		$this->runtime = true;
		wp_enqueue_script( 'midground-runtime' );
		wp_add_inline_script( 'midground-runtime', 'window.MidgroundRuntimeConfig.consent=' . wp_json_encode( Consent::runtime_config( (bool) $this->canvas ) ) . ';', 'before' );
		/**
		 * Fires when the runtime is added to the page (Midground Pro adds its own after it).
		 */
		do_action( 'midground/enqueue_runtime' );
	}

	/**
	 * Body classes.
	 *
	 * @param array $classes Classes.
	 */
	public function body_class( $classes ): array {
		$classes = (array) $classes;
		if ( is_singular() ) {
			$id = (int) get_queried_object_id();
			if ( Plugin::storage()->is_enabled( $id ) ) {
				$classes[] = 'mg-page';
				$doc       = Plugin::storage()->get_doc( $id );
				$layout    = $doc['settings']['layout'] ?? 'default';
				$classes[] = 'mg-layout-' . sanitize_html_class( $layout );
				if ( ! empty( $doc['settings']['bodyClass'] ) ) {
					$classes = array_merge( $classes, explode( ' ', $doc['settings']['bodyClass'] ) );
				}
				if ( ! empty( $doc['settings']['headerOverlay'] ) ) {
					$classes[] = 'mg-header-overlay';
				}
			}
		}
		if ( $this->canvas ) {
			$classes[] = 'mg-canvas';
		}
		return $classes;
	}

	/**
	 * Page layout for themes that ask (default | full | canvas).
	 *
	 * @param string   $layout Layout.
	 * @param \WP_Post $post   Post.
	 */
	public function page_layout( $layout, $post = null ): string {
		$post = get_post( $post );
		if ( $post && ( Plugin::storage()->is_enabled( $post->ID ) || $this->canvas === $post->ID ) ) {
			$doc = Plugin::storage()->get_doc( $post->ID );
			return (string) ( $doc['settings']['layout'] ?? 'full' );
		}
		return (string) $layout;
	}

	/**
	 * Blank canvas layout (no header and footer) for builder pages that ask for it, and in
	 * themes that do not support Midground, the full layout: their header and footer with the
	 * page edge to edge between them.
	 *
	 * @param string $template Template path.
	 */
	public function template_include( $template ): string {
		if ( is_singular() ) {
			if ( 'canvas' === Themes::layout( (int) get_queried_object_id() ) ) {
				return MIDGROUND_DIR . 'templates/blank.php';
			}
			if ( Themes::full_page() ) {
				return MIDGROUND_DIR . 'templates/full.php';
			}
		}
		return (string) $template;
	}

	/**
	 * Allow our block in generated excerpts (it renders the snapshot).
	 *
	 * @param array $blocks Blocks.
	 */
	public function excerpt_blocks( $blocks ): array {
		$blocks   = (array) $blocks;
		$blocks[] = 'midground/document';
		return $blocks;
	}

	/**
	 * Font faces for the bundled fonts, unless the theme provides them (with Midground's
	 * styles, which are printed later in the head).
	 */
	public function print_font_faces(): void {
		if ( current_theme_supports( 'midground-fonts' ) || ! wp_style_is( 'midground', 'enqueued' ) ) {
			return;
		}
		wp_add_inline_style( 'midground', wp_strip_all_tags( self::font_face_css( MIDGROUND_URL . 'assets/fonts/' ) ) );
	}

	/**
	 * @font-face rules for the bundled variable fonts.
	 *
	 * @param string $base Base URL of the fonts folder.
	 */
	public static function font_face_css( string $base ): string {
		$base  = esc_url( $base );
		$faces = array(
			array( 'Schibsted Grotesk', 'schibsted-grotesk-var.woff2', 'normal', '400 900' ),
			array( 'Schibsted Grotesk', 'schibsted-grotesk-italic-var.woff2', 'italic', '400 900' ),
			array( 'Newsreader', 'newsreader-var.woff2', 'normal', '300 800' ),
			array( 'Newsreader', 'newsreader-italic-var.woff2', 'italic', '300 800' ),
		);
		$css   = '';
		foreach ( $faces as $f ) {
			$css .= '@font-face{font-family:"' . $f[0] . '";src:url("' . $base . $f[1] . '") format("woff2");font-style:' . $f[2] . ';font-weight:' . $f[3] . ';font-display:swap}';
		}
		return $css;
	}
}
