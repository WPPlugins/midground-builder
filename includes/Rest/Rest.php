<?php
/**
 * REST API: /midground/v1/...
 *
 * Every route has a permission callback tied to a capability on the affected
 * object, and every input is validated before it reaches storage. Requests
 * from the editor carry the standard wp_rest nonce (X-WP-Nonce).
 *
 * @package Midground
 */

namespace Midground\Rest;

use Midground\Model\Document;
use Midground\Plugin;
use Midground\Render\Context;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Route registration and handlers.
 */
final class Rest {

	public const NS = 'midground/v1';

	/**
	 * Maximum accepted request body for documents (bytes).
	 */
	public const MAX_BODY = 4 * 1024 * 1024;

	/**
	 * Hooks.
	 */
	public function hooks(): void {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	/**
	 * Register routes.
	 */
	public function routes(): void {
		$id_arg = array(
			'id' => array(
				'type'              => 'integer',
				'required'          => true,
				'sanitize_callback' => 'absint',
			),
		);

		register_rest_route(
			self::NS,
			'/documents/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_document' ),
					'permission_callback' => array( $this, 'can_edit_post' ),
					'args'                => $id_arg,
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'save_document' ),
					'permission_callback' => array( $this, 'can_edit_post' ),
					'args'                => $id_arg + array(
						'doc'    => array(
							'type'     => 'object',
							'required' => true,
						),
						'status' => array(
							'type' => 'string',
							'enum' => array( 'keep', 'draft', 'publish', 'pending', 'private' ),
						),
						'title'  => array( 'type' => 'string' ),
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/documents/(?P<id>\d+)/autosave',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'autosave' ),
					'permission_callback' => array( $this, 'can_edit_post' ),
					'args'                => $id_arg + array(
						'doc' => array(
							'type'     => 'object',
							'required' => true,
						),
					),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_autosave' ),
					'permission_callback' => array( $this, 'can_edit_post' ),
					'args'                => $id_arg,
				),
			)
		);

		register_rest_route(
			self::NS,
			'/documents/(?P<id>\d+)/revisions',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'revisions' ),
				'permission_callback' => array( $this, 'can_edit_post' ),
				'args'                => $id_arg,
			)
		);

		register_rest_route(
			self::NS,
			'/documents/(?P<id>\d+)/revisions/(?P<revision>\d+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'revision' ),
				'permission_callback' => array( $this, 'can_edit_post' ),
				'args'                => $id_arg + array(
					'revision' => array(
						'type'              => 'integer',
						'sanitize_callback' => 'absint',
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/documents/(?P<id>\d+)/lock',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'take_lock' ),
				'permission_callback' => array( $this, 'can_edit_post' ),
				'args'                => $id_arg,
			)
		);

		register_rest_route(
			self::NS,
			'/render',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'render' ),
				'permission_callback' => array( $this, 'can_render' ),
				'args'                => array(
					'post'    => array(
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
					'context' => array(
						'type'              => 'integer',
						'sanitize_callback' => 'absint',
					),
					'nodes'   => array(
						'type'     => 'array',
						'required' => true,
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/globals',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => fn() => rest_ensure_response( Plugin::globals()->get() ),
					'permission_callback' => fn() => current_user_can( 'edit_posts' ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'save_globals' ),
					'permission_callback' => fn() => current_user_can( 'edit_theme_options' ),
					'args'                => array(
						'globals' => array(
							'type'     => 'object',
							'required' => true,
						),
					),
				),
			)
		);

		/**
		 * Fires after Midground core routes are registered, so services can add theirs.
		 *
		 * @param Rest $rest This instance.
		 */
		do_action( 'midground/rest_routes', $this );
	}

	/**
	 * Permission: edit the post in the route.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool|WP_Error
	 */
	public function can_edit_post( WP_REST_Request $request ) {
		$id   = (int) $request['id'];
		$post = get_post( $id );
		if ( ! $post ) {
			return new WP_Error( 'rest_post_invalid_id', __( 'Invalid post ID.', 'midground-builder' ), array( 'status' => 404 ) );
		}
		if ( ! Plugin::get( 'admin' )->is_supported_type( $post->post_type ) ) {
			return new WP_Error( 'midground_unsupported_type', __( 'Midground is not enabled for this content type.', 'midground-builder' ), array( 'status' => 400 ) );
		}
		return current_user_can( 'edit_post', $id );
	}

	/**
	 * Permission for render: edit the owning post.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function can_render( WP_REST_Request $request ): bool {
		$id = (int) $request['post'];
		return $id > 0 && current_user_can( 'edit_post', $id );
	}

	/**
	 * Reject oversized bodies.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	private function too_large( WP_REST_Request $request ): bool {
		return strlen( (string) $request->get_body() ) > self::MAX_BODY;
	}

	/**
	 * GET document.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function get_document( WP_REST_Request $request ): WP_REST_Response {
		$id       = (int) $request['id'];
		$storage  = Plugin::storage();
		$post     = get_post( $id );
		$doc      = $storage->get_doc( $id );
		$autosave = $storage->get_autosave( $id );

		require_once ABSPATH . 'wp-admin/includes/post.php';
		$lock_user = wp_check_post_lock( $id );
		if ( ! $lock_user ) {
			wp_set_post_lock( $id );
		}

		$original = $storage->get_original( $id );
		return rest_ensure_response(
			array(
				'doc'             => Document::export( $doc ?? Document::blank() ),
				'enabled'         => $storage->is_enabled( $id ),
				'hasDoc'          => null !== $doc,
				'autosave'        => ( $autosave && ( ! $doc || (int) $autosave['time'] > (int) get_post_modified_time( 'U', true, $post ) ) ) ? array_merge( $autosave, array( 'doc' => Document::export( $autosave['doc'] ) ) ) : null,
				'changedOutside'  => $storage->is_enabled( $id ) && $storage->changed_outside( $id ),
				'hasContent'      => '' !== trim( wp_strip_all_tags( (string) $post->post_content ) ) || has_blocks( $post->post_content ),
				'original'        => $original ? array(
					'time'   => (int) $original['time'],
					'blocks' => ! empty( $original['blocks'] ),
				) : null,
				'lock'            => $lock_user ? array(
					'user' => (int) $lock_user,
					'name' => get_the_author_meta( 'display_name', (int) $lock_user ),
				) : null,
				'post'            => self::post_info( $post ),
			)
		);
	}

	/**
	 * Post info for the editor.
	 *
	 * @param \WP_Post $post Post.
	 */
	public static function post_info( \WP_Post $post ): array {
		$type = get_post_type_object( $post->post_type );
		return array(
			'id'         => $post->ID,
			'title'      => $post->post_title,
			'status'     => $post->post_status,
			'type'       => $post->post_type,
			'typeLabel'  => $type ? $type->labels->singular_name : $post->post_type,
			'link'       => get_permalink( $post ),
			'previewUrl' => get_preview_post_link( $post ),
			'modified'   => get_post_modified_time( 'U', true, $post ),
			'canPublish' => $type ? current_user_can( $type->cap->publish_posts ) : false,
		);
	}

	/**
	 * PUT document.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function save_document( WP_REST_Request $request ) {
		if ( $this->too_large( $request ) ) {
			return new WP_Error( 'midground_too_large', __( 'The document is too large to save.', 'midground-builder' ), array( 'status' => 413 ) );
		}
		$id     = (int) $request['id'];
		$post   = get_post( $id );
		$status = (string) ( $request['status'] ?? 'keep' );
		$type   = get_post_type_object( $post->post_type );

		if ( in_array( $status, array( 'publish', 'private' ), true ) && ! current_user_can( $type->cap->publish_posts ) ) {
			$status = 'pending';
		}

		require_once ABSPATH . 'wp-admin/includes/post.php';
		$lock_user = wp_check_post_lock( $id );
		if ( $lock_user ) {
			return new WP_Error(
				'midground_locked',
				/* translators: %s: user name */
				sprintf( __( '%s is editing this content right now.', 'midground-builder' ), get_the_author_meta( 'display_name', (int) $lock_user ) ),
				array( 'status' => 423 )
			);
		}
		wp_set_post_lock( $id );

		/**
		 * Filter a document before it is saved from the editor (Midground Pro's client mode keeps
		 * the layout of people who may change content only).
		 *
		 * @param array $doc Document from the editor.
		 * @param int   $id  Post id.
		 */
		$doc = apply_filters( 'midground/incoming_doc', $request['doc'], $id );
		$result = Plugin::storage()->save(
			$id,
			$doc,
			array(
				'status' => $status,
				'title'  => $request['title'] ?? null,
			)
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return rest_ensure_response(
			array(
				'doc'      => Document::export( $result['doc'] ),
				'warnings' => $result['warnings'],
				'post'     => self::post_info( $result['post'] ),
			)
		);
	}

	/**
	 * POST autosave.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function autosave( WP_REST_Request $request ) {
		if ( $this->too_large( $request ) ) {
			return new WP_Error( 'midground_too_large', __( 'The document is too large to save.', 'midground-builder' ), array( 'status' => 413 ) );
		}
		$id = (int) $request['id'];
		require_once ABSPATH . 'wp-admin/includes/post.php';
		$lock_user = wp_check_post_lock( $id );
		if ( $lock_user ) {
			return new WP_Error( 'midground_locked', __( 'Someone else is editing this content right now.', 'midground-builder' ), array( 'status' => 423 ) );
		}
		wp_set_post_lock( $id );
		return rest_ensure_response( Plugin::storage()->autosave( $id, $request['doc'] ) );
	}

	/**
	 * DELETE autosave.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function delete_autosave( WP_REST_Request $request ): WP_REST_Response {
		Plugin::storage()->delete_autosave( (int) $request['id'] );
		return rest_ensure_response( array( 'deleted' => true ) );
	}

	/**
	 * POST lock: take over editing.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function take_lock( WP_REST_Request $request ): WP_REST_Response {
		require_once ABSPATH . 'wp-admin/includes/post.php';
		wp_set_post_lock( (int) $request['id'] );
		return rest_ensure_response( array( 'locked' => true ) );
	}

	/**
	 * GET revisions.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function revisions( WP_REST_Request $request ): WP_REST_Response {
		$id   = (int) $request['id'];
		$list = array();
		foreach ( wp_get_post_revisions( $id, array( 'posts_per_page' => 50 ) ) as $rev ) {
			$has_doc = '' !== (string) get_metadata( 'post', $rev->ID, '_midground_doc', true );
			$list[]  = array(
				'id'      => $rev->ID,
				'date'    => get_post_modified_time( 'U', true, $rev ),
				'author'  => get_the_author_meta( 'display_name', (int) $rev->post_author ),
				'hasDoc'  => $has_doc,
				'autosave' => wp_is_post_autosave( $rev ) ? true : false,
			);
		}
		return rest_ensure_response( $list );
	}

	/**
	 * GET one revision's document.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function revision( WP_REST_Request $request ) {
		$rev_id = (int) $request['revision'];
		$rev    = wp_get_post_revision( $rev_id );
		if ( ! $rev || (int) $rev->post_parent !== (int) $request['id'] ) {
			return new WP_Error( 'midground_no_revision', __( 'Revision not found.', 'midground-builder' ), array( 'status' => 404 ) );
		}
		$raw = get_metadata( 'post', $rev->ID, '_midground_doc', true );
		$doc = Plugin::storage()->decode( is_string( $raw ) ? $raw : '' );
		if ( ! $doc ) {
			return new WP_Error( 'midground_revision_without_doc', __( 'This revision was not made with Midground.', 'midground-builder' ), array( 'status' => 404 ) );
		}
		return rest_ensure_response( array( 'doc' => Document::export( $doc ) ) );
	}

	/**
	 * POST render: render nodes in editor mode.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function render( WP_REST_Request $request ) {
		if ( $this->too_large( $request ) ) {
			return new WP_Error( 'midground_too_large', __( 'Too much content to render at once.', 'midground-builder' ), array( 'status' => 413 ) );
		}
		$owner   = (int) $request['post'];
		$context = (int) ( $request['context'] ?? 0 );
		if ( $context && ! current_user_can( 'read_post', $context ) ) {
			$context = 0;
		}
		$context = $context ? $context : $owner;
		$nodes   = (array) $request['nodes'];
		$out     = array();

		// Set up the global post so template tags behave as on the frontend.
		$this->setup_context_post( $context );

		$renderer = Plugin::renderer();
		foreach ( array_slice( $nodes, 0, 200 ) as $item ) {
			if ( ! is_array( $item ) || empty( $item['node'] ) ) {
				continue;
			}
			$norm = Document::normalize( array( 'content' => array( $item['node'] ) ) );
			$node = $norm['doc']['content'][0] ?? null;
			if ( ! $node ) {
				continue;
			}
			$ctx = new Context( 'editor', $context, $owner );
			$ctx->motion    = Plugin::globals()->get()['motion'];
			$ctx->ancestors = array_values( array_filter( array_map( 'sanitize_key', (array) ( $item['ancestors'] ?? array() ) ) ) );
			$ctx->in_scene  = in_array( 'scene', $ctx->ancestors, true );
			if ( ! empty( $item['depth'] ) && is_array( $item['depth'] ) ) {
				$ctx->depth = array_map( 'floatval', array_intersect_key( $item['depth'], array_flip( array( 'perspective', 'intensity', 'pointer' ) ) ) );
			}
			$html                   = $renderer::finish( $renderer->render_node( $node, $ctx ) );
			$out[ $node['id'] ] = array(
				'html'     => $html,
				'features' => array_keys( $ctx->out->features ),
				'css'      => implode( '', $ctx->out->css ),
			);
			// Ids may be regenerated by normalization; report the mapping.
			if ( isset( $item['node']['id'] ) && $item['node']['id'] !== $node['id'] ) {
				$out[ $node['id'] ]['requestedId'] = (string) $item['node']['id'];
			}
		}
		wp_reset_postdata();
		return rest_ensure_response( array( 'nodes' => $out ) );
	}

	/**
	 * Point the global post/query at the context post for rendering.
	 *
	 * @param int $post_id Post.
	 */
	private function setup_context_post( int $post_id ): void {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return;
		}
		$GLOBALS['post'] = $post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		setup_postdata( $post );
		/**
		 * Fires when the editor renders nodes for a context post (e.g. to set up product globals).
		 *
		 * @param \WP_Post $post Post.
		 */
		do_action( 'midground/render_context', $post );
	}

	/**
	 * PUT globals.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function save_globals( WP_REST_Request $request ): WP_REST_Response {
		return rest_ensure_response( Plugin::globals()->save( (array) $request['globals'] ) );
	}
}
