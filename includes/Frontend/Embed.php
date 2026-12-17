<?php
/**
 * A page or section built with Midground inside any other content, with its
 * motion and 3D: the [midground id="…"] shortcode (the classic editor, Elementor's Shortcode
 * widget, other page builders, theme hooks) and the "Midground section" block.
 *
 * The styles go in the page's head when the section is in the page's own content (blocks,
 * shortcodes, Elementor's data); when it turns up later – in a widget, say – they are printed
 * just before it, so it never shows unstyled.
 *
 * @package Midground
 */

namespace Midground\Frontend;

use Midground\Plugin;
use Midground\Render\Context;
use Midground\Render\Kses;
use Midground\Render\Renderer;

defined( 'ABSPATH' ) || exit;

/**
 * Embedded sections.
 */
final class Embed {

	/**
	 * Sections being rendered (a section that shows itself, or two that show each other).
	 *
	 * @var int[]
	 */
	private array $stack = array();

	/**
	 * Sections whose styles were queued for the head.
	 *
	 * @var array<int, bool>
	 */
	private array $early = array();

	/**
	 * Hooks.
	 */
	public function hooks(): void {
		add_shortcode( 'midground', array( $this, 'shortcode' ) );
		add_action( 'init', array( $this, 'register_block' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ), 21 );
	}

	/**
	 * The block (server side; the editor part is in src/editor/block-editor.js).
	 */
	public function register_block(): void {
		register_block_type(
			'midground/embed',
			array(
				'api_version'     => 3,
				'title'           => __( 'Midground section', 'midground-builder' ),
				'description'     => __( 'A page or section built with Midground, with its motion and 3D.', 'midground-builder' ),
				'category'        => 'design',
				'attributes'      => array(
					'id'    => array(
						'type'    => 'number',
						'default' => 0,
					),
					'align' => array( 'type' => 'string' ),
				),
				'supports'        => array(
					'html'  => false,
					'align' => array( 'wide', 'full' ),
				),
				'render_callback' => function ( $attributes ): string {
					return wp_kses( $this->render( (int) ( $attributes['id'] ?? 0 ), (string) ( $attributes['align'] ?? '' ) ), Kses::tags() );
				},
			)
		);
	}

	/**
	 * [midground id="123"]
	 *
	 * @param array|string $atts Attributes.
	 */
	public function shortcode( $atts ): string {
		$atts = shortcode_atts( array( 'id' => 0 ), (array) $atts, 'midground' );
		// Shortcodes in the section (forms, say) are run by render(): WordPress does not run them
		// in a shortcode's output.
		return wp_kses( $this->render( absint( $atts['id'] ), '', true ), Kses::tags() );
	}

	/**
	 * Whether a section may be shown in other content: a published, public page or post built
	 * with Midground. Drafts, private and password-protected content never are.
	 *
	 * @param int $id Post.
	 */
	public static function can_show( int $id ): bool {
		$post = $id ? get_post( $id ) : null;
		if ( ! $post || 'publish' !== $post->post_status || post_password_required( $post ) || ! Plugin::storage()->is_enabled( $id ) ) {
			return false;
		}
		$type = get_post_type_object( $post->post_type );
		/**
		 * Filter whether a published post built with Midground may be shown in other content.
		 *
		 * @param bool     $show Whether it may.
		 * @param \WP_Post $post Post.
		 */
		return (bool) apply_filters( 'midground/can_embed', $type && $type->public && 'attachment' !== $post->post_type, $post );
	}

	/**
	 * Ids of the sections in a text: blocks, and shortcodes – also as Elementor stores them,
	 * with escaped quotes.
	 *
	 * @param string $text Post content or page-builder data.
	 */
	public static function ids_in( string $text ): array {
		$ids = array();
		if ( false === strpos( $text, 'midground' ) ) {
			return $ids;
		}
		if ( preg_match_all( '/\[midground\s[^\]]*?\bid=\\\\?["\']?(\d+)/', $text, $m ) ) {
			$ids = array_merge( $ids, $m[1] );
		}
		if ( preg_match_all( '/<!--\s+wp:midground\/embed\s+\{[^}]*"id":(\d+)/', $text, $m ) ) {
			$ids = array_merge( $ids, $m[1] );
		}
		return array_values( array_unique( array_map( 'intval', $ids ) ) );
	}

	/**
	 * Styles and scripts in the head for the sections in the page's own content.
	 */
	public function enqueue(): void {
		if ( ! is_singular() ) {
			return;
		}
		$post = get_queried_object();
		if ( ! $post instanceof \WP_Post ) {
			return;
		}
		$text = $post->post_content . (string) get_post_meta( $post->ID, '_elementor_data', true );
		foreach ( self::ids_in( $text ) as $id ) {
			if ( self::can_show( $id ) ) {
				$this->assets( $id );
			}
		}
	}

	/**
	 * Enqueue what a section needs (before the head is printed).
	 *
	 * @param int $id Post.
	 */
	private function assets( int $id ): void {
		$this->early[ $id ] = true;
		$frontend           = Plugin::get( 'frontend' );
		$first    = ! wp_style_is( 'midground', 'enqueued' );
		$frontend->enqueue_post_css( $id );
		if ( $first ) {
			// The fonts from the Font Library, as on a page built with Midground.
			wp_add_inline_style( 'midground', wp_strip_all_tags( Plugin::get( 'fonts' )->face_css() ) );
		}
		$doc = Plugin::storage()->get_doc( $id );
		if ( $doc ) {
			do_action( 'midground/enqueue_doc', $doc );
			if ( $frontend->doc_needs_runtime( $doc ) ) {
				$frontend->enqueue_runtime();
			}
		}
	}

	/**
	 * A section, ready for the page.
	 *
	 * @param int    $id         Post.
	 * @param string $align      '', wide or full (the block's alignment).
	 * @param bool   $shortcodes Run the shortcodes in it (outside post content).
	 */
	public function render( int $id, string $align = '', bool $shortcodes = false ): string {
		if ( ! self::can_show( $id ) || in_array( $id, $this->stack, true ) || count( $this->stack ) > 3 ) {
			return '';
		}
		$doc = Plugin::storage()->get_doc( $id );
		if ( ! $doc ) {
			return '';
		}
		// After the head – or in an answer to a request from an editor (Elementor's preview) –
		// the styles go in front of the section.
		$late = ( did_action( 'wp_head' ) > 0 && ! doing_action( 'wp_head' ) ) || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST );
		if ( ! $late ) {
			$this->assets( $id );
		}
		$this->stack[] = $id;
		$ctx           = new Context( 'frontend', $id, $id );
		$html          = Plugin::renderer()->render_doc( $doc, $ctx );
		if ( $shortcodes ) {
			$html = Renderer::finish( $html );
		}
		array_pop( $this->stack );

		$frontend = Plugin::get( 'frontend' );
		if ( $late ) {
			$this->late_styles( $id, $doc, $ctx );
			if ( $frontend->doc_needs_runtime( $doc ) || $ctx->out->features ) {
				$frontend->enqueue_runtime();
			}
		} else {
			$frontend->after_render( $ctx );
		}
		$class = 'mg-embed' . ( in_array( $align, array( 'wide', 'full' ), true ) ? ' align' . $align : '' );
		return '<div class="' . esc_attr( $class ) . '" data-mg-embed="' . esc_attr( (string) $id ) . '">' . $html . '</div>';
	}

	/**
	 * The styles of a section found after the head was printed: queued for the end of the page
	 * (WordPress prints styles queued late there): the base stylesheet, the fonts and the design
	 * values (once), the section's own CSS and that of what it shows inside.
	 *
	 * @param int     $id  Post.
	 * @param array   $doc Document.
	 * @param Context $ctx Render context.
	 */
	private function late_styles( int $id, array $doc, Context $ctx ): void {
		static $printed = array();
		static $base    = false;
		$handle         = 'midground';
		if ( wp_style_is( 'midground', 'done' ) ) {
			// The stylesheet is on the page already: the section's CSS comes on its own.
			$handle = 'midground-embed-' . $id;
			wp_register_style( $handle, false, array(), MIDGROUND_VERSION );
		} elseif ( ! $base ) {
			$base = true;
			wp_add_inline_style( 'midground', wp_strip_all_tags( Frontend::font_face_css( MIDGROUND_URL . 'assets/fonts/' ) . Plugin::get( 'fonts' )->face_css() . Plugin::globals()->css() ) );
		}
		$css = '';
		/**
		 * Filter the other posts a document shows inside itself (their styles are printed too).
		 *
		 * @param int[] $refs Post ids.
		 * @param array $doc  Document.
		 */
		$refs = (array) apply_filters( 'midground/doc_refs', array(), $doc );
		foreach ( array_merge( array( $id ), $refs, array_keys( $ctx->out->components ) ) as $ref ) {
			if ( ! isset( $printed[ $ref ] ) && empty( $this->early[ $ref ] ) ) {
				$printed[ $ref ] = true;
				$css            .= Plugin::storage()->css( (int) $ref );
			}
		}
		foreach ( $ctx->out->css as $key => $extra ) {
			if ( ! isset( $printed[ $key ] ) ) {
				$printed[ $key ] = true;
				$css            .= $extra;
			}
		}
		if ( '' !== $css ) {
			wp_add_inline_style( $handle, wp_strip_all_tags( $css ) );
		}
		wp_enqueue_style( $handle );
	}
}
