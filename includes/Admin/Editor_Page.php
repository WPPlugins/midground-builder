<?php
/**
 * The full-screen editor page (admin.php?page=midground-editor&post=ID).
 *
 * @package Midground
 */

namespace Midground\Admin;

use Midground\Effects\Recipes;
use Midground\Elements\Registry;
use Midground\Frontend\Frontend;
use Midground\Plugin;
use Midground\Style\Style_Compiler;

defined( 'ABSPATH' ) || exit;

/**
 * Editor page.
 */
final class Editor_Page {

	/** User meta: this person has seen the guided tour. */
	public const TOUR_META = 'midground_tour_done';

	/**
	 * Hooks.
	 */
	public function hooks(): void {
		add_action( 'midground/rest_routes', array( $this, 'routes' ) );
	}

	/**
	 * REST: remember that the tour was seen.
	 */
	public function routes(): void {
		register_rest_route(
			\Midground\Rest\Rest::NS,
			'/tour',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => static function () {
					update_user_meta( get_current_user_id(), self::TOUR_META, 1 );
					return rest_ensure_response( array( 'done' => true ) );
				},
				'permission_callback' => static fn() => current_user_can( 'edit_posts' ),
			)
		);
	}

	/**
	 * Address of the user guide: the copy that ships with the plugin (in the
	 * site's language when there is one), unless a filter points elsewhere.
	 */
	public static function guide_url(): string {
		$url  = '';
		$lang = strtolower( substr( determine_locale(), 0, 2 ) );
		foreach ( array( 'nb' === $lang ? 'docs/nb/' : '', 'docs/' ) as $dir ) {
			if ( '' !== $dir && is_readable( MIDGROUND_DIR . $dir . 'index.html' ) ) {
				$url = MIDGROUND_URL . $dir;
				break;
			}
		}
		/**
		 * Filters the address the editor's Help menu opens for the user guide ('' hides the link).
		 *
		 * @param string $url Address.
		 */
		return (string) apply_filters( 'midground/guide_url', $url );
	}

	/**
	 * Load: validate, enqueue and print the editor document, then exit.
	 */
	public function load(): void {
		$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$post    = $post_id ? get_post( $post_id ) : null;
		if ( ! $post ) {
			wp_die( esc_html__( 'Choose a page to edit first.', 'midground-builder' ), '', array( 'back_link' => true ) );
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			wp_die( esc_html__( 'You are not allowed to edit this content.', 'midground-builder' ), 403 );
		}
		if ( ! Plugin::get( 'admin' )->is_supported_type( $post->post_type ) ) {
			wp_die( esc_html__( 'Midground is not enabled for this content type. You can enable it under Midground → Settings.', 'midground-builder' ), '', array( 'back_link' => true ) );
		}
		if ( 'trash' === $post->post_status ) {
			wp_die( esc_html__( 'This content is in the trash.', 'midground-builder' ), '', array( 'back_link' => true ) );
		}

		// The editor prints its own document; emoji scripts and styles are not needed there.
		remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
		remove_action( 'wp_print_styles', 'print_emoji_styles' );
		remove_action( 'admin_print_styles', 'print_emoji_styles' );
		remove_action( 'wp_enqueue_scripts', 'wp_enqueue_emoji_styles' );
		remove_action( 'admin_enqueue_scripts', 'wp_enqueue_emoji_styles' );

		$this->enqueue( $post );
		$this->print_page( $post );
		exit;
	}

	/**
	 * Canvas URL for the editor iframe.
	 *
	 * @param \WP_Post $post Post.
	 */
	public static function canvas_url( \WP_Post $post ): string {
		$args = array(
			'midground_canvas' => $post->ID,
			'_midground_nonce'  => wp_create_nonce( 'midground_canvas_' . $post->ID ),
		);
		if ( in_array( $post->post_type, Admin::internal_types(), true ) ) {
			return Plugin::templates()->canvas_url( $post, $args );
		}
		$url = get_permalink( $post );
		if ( 'publish' !== $post->post_status ) {
			$args['preview'] = 'true';
		}
		return add_query_arg( $args, $url );
	}

	/**
	 * Enqueue editor assets.
	 *
	 * @param \WP_Post $post Post.
	 */
	private function enqueue( \WP_Post $post ): void {
		wp_enqueue_media( array( 'post' => $post->ID ) );
		wp_enqueue_style( 'midground-editor', Frontend::asset( 'editor/editor.css' ), array( 'media-views' ), Frontend::ver( 'editor/editor.css' ) );
		wp_add_inline_style( 'midground-editor', wp_strip_all_tags( Frontend::font_face_css( MIDGROUND_URL . 'assets/fonts/' ) ) );
		wp_enqueue_script(
			'midground-editor',
			Frontend::asset( 'editor/editor.js' ),
			array( 'wp-element', 'wp-i18n', 'wp-api-fetch', 'wp-url', 'media-editor', 'media-views' ),
			Frontend::ver( 'editor/editor.js' ),
			true
		);
		wp_set_script_translations( 'midground-editor', 'midground-builder' );
		wp_add_inline_script( 'midground-editor', 'window.MidgroundEditorConfig=' . wp_json_encode( $this->config( $post ) ) . ';', 'before' );
		/**
		 * The editor's scripts are queued: add-ons queue theirs (they register on the
		 * `midground:editor-ready` event).
		 *
		 * @param \WP_Post $post Post being edited.
		 */
		do_action( 'midground/editor_enqueue', $post );
	}

	/**
	 * Editor configuration.
	 *
	 * @param \WP_Post $post Post.
	 */
	public function config( \WP_Post $post ): array {
		$storage   = Plugin::storage();
		$templates = Plugin::templates();
		$type_obj  = get_post_type_object( $post->post_type );
		$list_url  = in_array( $post->post_type, Admin::internal_types(), true )
			? admin_url( 'edit.php?post_type=' . $post->post_type )
			: admin_url( 'edit.php' . ( 'post' === $post->post_type ? '' : '?post_type=' . $post->post_type ) );

		$config = array(
			'version'        => MIDGROUND_VERSION,
			'schema'         => MIDGROUND_SCHEMA_VERSION,
			'post'           => \Midground\Rest\Rest::post_info( $post ),
			'restNamespace'  => \Midground\Rest\Rest::NS,
			'canvasUrl'      => self::canvas_url( $post ),
			'listUrl'        => $list_url,
			'adminUrl'       => admin_url(),
			'editClassicUrl' => get_edit_post_link( $post->ID, 'url' ),
			// Raw URL for script use (wp_nonce_url() returns an HTML-escaped one).
			// Without Pro, its elements and effects are listed by name, marked Pro.
			'proCatalog'     => Plugin::pro() ? null : array(
				'elements' => array_values( array_filter( \Midground\Elements\Pro_Catalog::elements(), static fn( $e ) => ! $e['hidden'] ) ),
				'effects'  => \Midground\Elements\Pro_Catalog::effects(),
				'url'      => 'https://midgroundwp.com/pricing/',
			),
			'restoreUrl'     => add_query_arg(
				array(
					'action'   => 'midground_restore',
					'post'     => $post->ID,
					'_wpnonce' => wp_create_nonce( 'midground_restore_' . $post->ID ),
				),
				admin_url( 'admin-post.php' )
			),
			'assetsUrl'      => MIDGROUND_URL . 'assets/',
			'iconsUrl'       => Frontend::asset( 'icons/icons.json' ) . '?ver=' . Frontend::ver( 'icons/icons.json' ),
			'elements'       => Plugin::elements()->export_for_editor(),
			'categories'     => Registry::categories(),
			'recipes'        => Plugin::recipes()->export_for_editor(),
			'recipeGroups'   => Recipes::groups(),
			'channels'       => Recipes::CHANNELS,
			'styleSpec'      => Style_Compiler::spec(),
			'globals'        => Plugin::globals()->get(),
			'dynamic'        => Plugin::dynamic()->export_for_editor(),
			'devices'        => array(
				'desktop' => array(
					'label' => __( 'Desktop', 'midground-builder' ),
					'width' => 1440,
				),
				'tablet'  => array(
					'label' => __( 'Tablet', 'midground-builder' ),
					'width' => 834,
				),
				'mobile'  => array(
					'label' => __( 'Phone', 'midground-builder' ),
					'width' => 390,
				),
			),
			// Narrowest width that gets desktop styles (see the breakpoints in style-keys.json).
			'desktopMin'     => 1200,
			'template'       => 'midground_template' === $post->post_type ? $templates->editor_info( $post ) : null,
			'site'           => current_user_can( 'edit_theme_options' ) ? $templates->site_info() : null,
			'consent'        => array( 'mode' => \Midground\Frontend\Consent::mode() ),
			'keys'           => Keys::status(),
			// Only content may change (texts, images, links); an add-on can set this per user.
			'contentOnly'    => false,
			// The document is placed inside other content rather than being a page.
			'partial'        => false,
			'seo'            => array(
				'plugin'      => \Midground\Frontend\Seo::plugin(),
				'description' => \Midground\Frontend\Seo::auto_description( $post->ID ),
				'url'         => (string) get_permalink( $post ),
				'site'        => get_bloginfo( 'name' ),
			),
			'fontLibrary'    => \Midground\Style\Font_Library::available() && current_user_can( 'edit_theme_options' ),
			'help'           => array(
				// The guided tour starts by itself until this person has seen it once.
				'tour'  => ! get_user_meta( get_current_user_id(), self::TOUR_META, true ),
				'guide'    => self::guide_url(),
				// Beta testers: where to send feedback.
				'feedback' => '',
			),
			'caps'           => array(
				/** Whether HTML elements keep scripts for this user (Midground Pro: users who may post unfiltered HTML). */
				'unfilteredHtml' => (bool) apply_filters( 'midground/editor_unfiltered_html', false ),
				'designGlobals'  => current_user_can( 'edit_theme_options' ),
				'upload'         => current_user_can( 'upload_files' ),
				'publish'        => $type_obj ? current_user_can( $type_obj->cap->publish_posts ) : false,
				'templates'      => current_user_can( 'edit_theme_options' ),
			),
			'woo'            => class_exists( 'WooCommerce' ),
			'fonts'          => Plugin::get( 'fonts' )->choices(),
			'menus'          => array_map(
				static fn( $m ) => array(
					'id'   => (int) $m->term_id,
					'name' => $m->name,
				),
				wp_get_nav_menus()
			),
			'locale'         => get_user_locale(),
			'userId'         => get_current_user_id(),
		);
		/**
		 * Filter the editor configuration.
		 *
		 * @param array    $config Config.
		 * @param \WP_Post $post   Post.
		 */
		return apply_filters( 'midground/editor_config', $config, $post );
	}

	/**
	 * Print the editor HTML document.
	 *
	 * @param \WP_Post $post Post.
	 */
	private function print_page( \WP_Post $post ): void {
		$title = sprintf(
			/* translators: %s: post title */
			__( 'Editing “%s” – Midground', 'midground-builder' ),
			get_the_title( $post ) ? get_the_title( $post ) : __( '(no title)', 'midground-builder' )
		);
		header( 'Content-Type: text/html; charset=' . get_option( 'blog_charset' ) );
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?> class="mg-editor-html">
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title><?php echo esc_html( $title ); ?></title>
		<?php
		wp_print_styles();
		print_head_scripts();
		?>
</head>
<body class="mg-editor-body wp-core-ui">
<div id="midground-editor" class="mg-editor-root">
	<div class="mg-boot" role="status"><span class="mg-boot__mark" aria-hidden="true"><i></i><i></i><i></i></span><span><?php esc_html_e( 'Opening the editor…', 'midground-builder' ); ?></span></div>
</div>
<noscript><p class="mg-noscript"><?php esc_html_e( 'The Midground editor needs JavaScript.', 'midground-builder' ); ?></p></noscript>
		<?php
		wp_print_media_templates();
		print_footer_scripts();
		?>
</body>
</html>
		<?php
	}
}
