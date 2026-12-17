<?php
/**
 * Document storage on posts.
 *
 * - `_midground_doc`       JSON document (revisioned with the post).
 * - `_midground_enabled`   "1" when the post is managed by Midground.
 * - `_midground_autosave`  JSON {doc, time, user} of unsaved editor work.
 * - `_midground_css`       Generated CSS cache, `_midground_css_gen` its generation.
 * - `_midground_original`  JSON {content, time, user} of the post content before
 *                    Midground took over (restorable).
 * - `_midground_hash`      Hash of the post_content Midground last wrote, to detect
 *                    edits made outside the builder.
 *
 * post_content always holds a readable HTML snapshot wrapped in the
 * `midground/document` block, so the content survives theme switches and plugin
 * deactivation, and search, excerpts and SEO plugins keep working.
 *
 * @package Midground
 */

namespace Midground\Model;

use Midground\Plugin;
use Midground\Render\Context;

defined( 'ABSPATH' ) || exit;

/**
 * Storage service.
 */
final class Storage {

	public const META_DOC      = '_midground_doc';
	public const META_ENABLED  = '_midground_enabled';
	public const META_AUTOSAVE = '_midground_autosave';
	public const META_CSS      = '_midground_css';
	public const META_CSS_GEN  = '_midground_css_gen';
	public const META_ORIGINAL = '_midground_original';
	public const META_HASH     = '_midground_hash';

	/**
	 * Request cache of decoded documents.
	 *
	 * @var array<int, array|null>
	 */
	private array $docs = array();

	/**
	 * Hooks.
	 */
	public function hooks(): void {
		add_filter( 'wp_post_revision_meta_keys', array( $this, 'revision_meta_keys' ) );
		add_action( 'wp_restore_post_revision', array( $this, 'after_restore_revision' ), 20, 2 );
		add_action( 'init', array( $this, 'register_meta' ) );
	}

	/**
	 * Register meta so core APIs know about it. Protected keys: never exposed publicly.
	 */
	public function register_meta(): void {
		$auth = static function ( $allowed, $meta_key, $post_id ) {
			return current_user_can( 'edit_post', $post_id );
		};
		foreach ( array( self::META_DOC, self::META_ENABLED ) as $key ) {
			register_post_meta(
				'',
				$key,
				array(
					'type'          => 'string',
					'single'        => true,
					'show_in_rest'  => false,
					'auth_callback' => $auth,
				)
			);
		}
	}

	/**
	 * Revision meta keys.
	 *
	 * @param array $keys Keys.
	 */
	public function revision_meta_keys( $keys ): array {
		$keys   = is_array( $keys ) ? $keys : array();
		$keys[] = self::META_DOC;
		$keys[] = self::META_ENABLED;
		return array_values( array_unique( $keys ) );
	}

	/**
	 * After a revision was restored, drop caches.
	 *
	 * @param int $post_id     Post.
	 * @param int $revision_id Revision.
	 */
	public function after_restore_revision( $post_id, $revision_id ): void {
		unset( $this->docs[ (int) $post_id ] );
		delete_post_meta( (int) $post_id, self::META_CSS );
		update_post_meta( (int) $post_id, self::META_HASH, $this->hash( (string) get_post_field( 'post_content', (int) $post_id ) ) );
	}

	/**
	 * Whether a post is managed by Midground.
	 *
	 * @param int $post_id Post.
	 */
	public function is_enabled( int $post_id ): bool {
		return '1' === get_post_meta( $post_id, self::META_ENABLED, true );
	}

	/**
	 * Load and (if needed) migrate a document. Returns null when none is stored.
	 *
	 * @param int $post_id Post.
	 */
	public function get_doc( int $post_id ): ?array {
		if ( array_key_exists( $post_id, $this->docs ) ) {
			return $this->docs[ $post_id ];
		}
		$raw = get_post_meta( $post_id, self::META_DOC, true );
		$doc = $this->decode( is_string( $raw ) ? $raw : '' );
		$this->docs[ $post_id ] = $doc;
		return $doc;
	}

	/**
	 * Decode a stored JSON document, migrating older schemas.
	 *
	 * @param string $json JSON.
	 */
	public function decode( string $json ): ?array {
		if ( '' === $json ) {
			return null;
		}
		$doc = json_decode( $json, true );
		if ( ! is_array( $doc ) ) {
			return null;
		}
		if ( (int) ( $doc['version'] ?? 1 ) !== MIDGROUND_SCHEMA_VERSION ) {
			// Stored data was sanitized when saved; migrate and re-validate structure.
			$doc = Document::normalize(
				$doc,
				array(
					'unfiltered' => true,
					'trusted'    => true,
				)
			)['doc'];
		}
		$doc['content']  = is_array( $doc['content'] ?? null ) ? $doc['content'] : array();
		$doc['settings'] = is_array( $doc['settings'] ?? null ) ? $doc['settings'] : array();
		return $doc;
	}

	/**
	 * Save a document to a post.
	 *
	 * @param int   $post_id Post.
	 * @param mixed $raw     Raw document.
	 * @param array $args    status (draft|publish|pending|private|future|keep), title.
	 * @return array{doc: array, warnings: string[], post: \WP_Post}|\WP_Error
	 */
	public function save( int $post_id, $raw, array $args = array() ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return new \WP_Error( 'midground_no_post', __( 'The post no longer exists.', 'midground-builder' ), array( 'status' => 404 ) );
		}

		$previous = $this->get_doc( $post_id );
		$result   = Document::normalize(
			$raw,
			array(
				'unfiltered' => current_user_can( 'unfiltered_html' ),
				'previous'   => $previous ?? array(),
			)
		);
		$doc      = $result['doc'];

		// Keep the pre-Midground content once, so it can be restored.
		if ( ! $this->is_enabled( $post_id ) && '' === (string) get_post_meta( $post_id, self::META_ORIGINAL, true ) && '' !== trim( $post->post_content ) && ! str_contains( $post->post_content, '<!-- wp:midground/document' ) ) {
			$this->store_original( $post );
		}

		// Meta first: WordPress copies revisioned meta when the revision is created in wp_update_post().
		update_post_meta( $post_id, self::META_DOC, wp_slash( Document::json( $doc ) ) );
		update_post_meta( $post_id, self::META_ENABLED, '1' );
		unset( $this->docs[ $post_id ] );

		$content = $this->snapshot( $post_id, $doc );
		$update  = array(
			'ID'           => $post_id,
			'post_content' => $content,
		);
		if ( isset( $args['title'] ) && is_string( $args['title'] ) ) {
			$update['post_title'] = sanitize_text_field( $args['title'] );
		}
		$status = $args['status'] ?? 'keep';
		if ( 'keep' !== $status ) {
			$update['post_status'] = $status;
		} elseif ( 'auto-draft' === $post->post_status ) {
			$update['post_status'] = 'draft';
		}

		// The snapshot is generated from sanitized data by our renderer; do not let kses rewrite it.
		$had_kses = false !== has_filter( 'content_save_pre', 'wp_filter_post_kses' );
		if ( $had_kses ) {
			kses_remove_filters();
		}
		$updated = wp_update_post( wp_slash( $update ), true );
		if ( $had_kses ) {
			kses_init_filters();
		}
		if ( is_wp_error( $updated ) ) {
			return $updated;
		}

		clean_post_cache( $post_id );
		update_post_meta( $post_id, self::META_HASH, $this->hash( (string) get_post_field( 'post_content', $post_id ) ) );
		$this->write_css( $post_id, $doc );
		delete_post_meta( $post_id, self::META_AUTOSAVE );

		/**
		 * Fires after a Midground document was saved.
		 *
		 * @param int   $post_id Post id.
		 * @param array $doc     Normalized document.
		 */
		do_action( 'midground/document_saved', $post_id, $doc );

		return array(
			'doc'      => $doc,
			'warnings' => $result['warnings'],
			'post'     => get_post( $post_id ),
		);
	}

	/**
	 * Save unsaved editor work without publishing it.
	 *
	 * @param int   $post_id Post.
	 * @param mixed $raw     Raw doc.
	 */
	public function autosave( int $post_id, $raw ): array {
		$result = Document::normalize( $raw, array( 'previous' => $this->get_doc( $post_id ) ?? array() ) );
		$data   = array(
			'doc'  => $result['doc'],
			'time' => time(),
			'user' => get_current_user_id(),
		);
		update_post_meta( $post_id, self::META_AUTOSAVE, wp_slash( wp_json_encode( $data ) ) );
		return array(
			'time'     => $data['time'],
			'warnings' => $result['warnings'],
		);
	}

	/**
	 * Get autosave data.
	 *
	 * @param int $post_id Post.
	 */
	public function get_autosave( int $post_id ): ?array {
		$raw  = get_post_meta( $post_id, self::META_AUTOSAVE, true );
		$data = is_string( $raw ) && '' !== $raw ? json_decode( $raw, true ) : null;
		if ( ! is_array( $data ) || ! isset( $data['doc'] ) ) {
			return null;
		}
		$data['doc'] = $this->decode( wp_json_encode( $data['doc'] ) );
		return $data['doc'] ? $data : null;
	}

	/**
	 * Discard autosave.
	 *
	 * @param int $post_id Post.
	 */
	public function delete_autosave( int $post_id ): void {
		delete_post_meta( $post_id, self::META_AUTOSAVE );
	}

	/**
	 * Ids of posts managed by Midground (any status), in id order.
	 *
	 * @param int $after Only ids greater than this.
	 * @param int $limit Maximum (0 = all).
	 * @return int[]
	 */
	public function enabled_ids( int $after = 0, int $limit = 0 ): array {
		global $wpdb;
		$sql = "SELECT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s WHERE p.ID > %d AND p.post_type <> 'revision' ORDER BY p.ID ASC";
		if ( $limit > 0 ) {
			$sql .= ' LIMIT ' . (int) $limit;
		}
		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( $sql, self::META_DOC, $after ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Re-render the static copy and CSS of a post from its stored document.
	 * Maintenance only: no revision, no change of the modified date, no save hooks.
	 *
	 * @param int $post_id Post.
	 * @return bool Whether the static copy changed.
	 */
	public function refresh( int $post_id ): bool {
		$doc = $this->get_doc( $post_id );
		if ( ! $doc || ! $this->is_enabled( $post_id ) ) {
			return false;
		}
		// Content changed in another editor since the last Midground save: leave it alone.
		if ( $this->changed_outside( $post_id ) ) {
			return false;
		}
		global $wpdb;
		$content = $this->snapshot( $post_id, $doc );
		$changed = (string) get_post_field( 'post_content', $post_id, 'raw' ) !== $content;
		if ( $changed ) {
			$wpdb->update( $wpdb->posts, array( 'post_content' => $content ), array( 'ID' => $post_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			clean_post_cache( $post_id );
			update_post_meta( $post_id, self::META_HASH, $this->hash( $content ) );
		}
		$this->write_css( $post_id, $doc );
		return $changed;
	}

	/**
	 * Static HTML snapshot for post_content.
	 *
	 * @param int   $post_id Post.
	 * @param array $doc     Document.
	 */
	public function snapshot( int $post_id, array $doc ): string {
		$ctx  = new Context( 'static', $post_id, $post_id );
		$html = Plugin::renderer()->render_doc( $doc, $ctx );
		// Block delimiters must not appear inside the snapshot; drop HTML comments.
		$html  = (string) preg_replace( '/<!--.*?-->/s', '', $html );
		$attrs = array(
			'id'     => $post_id,
			'hash'   => substr( md5( wp_json_encode( $doc ) ), 0, 12 ),
			// Lets a theme lay the copy out the same way while the plugin is inactive.
			'layout' => (string) ( $doc['settings']['layout'] ?? 'full' ),
		);
		return '<!-- wp:midground/document ' . wp_json_encode( $attrs ) . " -->\n" . $html . "\n<!-- /wp:midground/document -->";
	}

	/**
	 * Hash of post content.
	 *
	 * @param string $content Content.
	 */
	public function hash( string $content ): string {
		return md5( str_replace( "\r\n", "\n", $content ) );
	}

	/**
	 * Whether post_content was changed outside Midground since the last save.
	 *
	 * @param int $post_id Post.
	 */
	public function changed_outside( int $post_id ): bool {
		$stored = (string) get_post_meta( $post_id, self::META_HASH, true );
		if ( '' === $stored ) {
			return false;
		}
		return $stored !== $this->hash( (string) get_post_field( 'post_content', $post_id ) );
	}

	/**
	 * Current CSS generation (bumped by plugin updates and global design changes).
	 */
	public static function css_generation(): int {
		return (int) get_option( 'midground_css_generation', 0 );
	}

	/**
	 * Write the CSS cache.
	 *
	 * @param int   $post_id Post.
	 * @param array $doc     Document.
	 */
	public function write_css( int $post_id, array $doc ): string {
		$css = Plugin::renderer()->css_for_doc( $doc );
		update_post_meta( $post_id, self::META_CSS, wp_slash( $css ) );
		update_post_meta( $post_id, self::META_CSS_GEN, self::css_generation() );
		return $css;
	}

	/**
	 * CSS for a post (from cache, rebuilt when stale).
	 *
	 * @param int $post_id Post.
	 */
	public function css( int $post_id ): string {
		$gen = (int) get_post_meta( $post_id, self::META_CSS_GEN, true );
		$css = get_post_meta( $post_id, self::META_CSS, true );
		if ( is_string( $css ) && '' !== $css && self::css_generation() === $gen ) {
			return $css;
		}
		$doc = $this->get_doc( $post_id );
		return $doc ? $this->write_css( $post_id, $doc ) : '';
	}

	/**
	 * Keep the pre-Midground content.
	 *
	 * @param \WP_Post $post Post.
	 */
	public function store_original( \WP_Post $post ): void {
		$data = array(
			'content' => $post->post_content,
			'time'    => time(),
			'user'    => get_current_user_id(),
			'blocks'  => has_blocks( $post->post_content ),
		);
		update_post_meta( $post->ID, self::META_ORIGINAL, wp_slash( wp_json_encode( $data ) ) );
	}

	/**
	 * Original content data.
	 *
	 * @param int $post_id Post.
	 */
	public function get_original( int $post_id ): ?array {
		$raw  = get_post_meta( $post_id, self::META_ORIGINAL, true );
		$data = is_string( $raw ) && '' !== $raw ? json_decode( $raw, true ) : null;
		return is_array( $data ) && isset( $data['content'] ) ? $data : null;
	}

	/**
	 * Restore the pre-Midground content and hand the post back to the default editor.
	 * The Midground document is kept so the user can switch back.
	 *
	 * @param int $post_id Post.
	 * @return true|\WP_Error
	 */
	public function restore_original( int $post_id ) {
		$original = $this->get_original( $post_id );
		if ( ! $original ) {
			return new \WP_Error( 'midground_no_original', __( 'There is no original content stored for this post.', 'midground-builder' ), array( 'status' => 404 ) );
		}
		delete_post_meta( $post_id, self::META_ENABLED );
		$had_kses = false !== has_filter( 'content_save_pre', 'wp_filter_post_kses' );
		if ( $had_kses && current_user_can( 'unfiltered_html' ) ) {
			kses_remove_filters();
		}
		$result = wp_update_post(
			wp_slash(
				array(
					'ID'           => $post_id,
					'post_content' => $original['content'],
				)
			),
			true
		);
		if ( $had_kses ) {
			kses_init_filters();
		}
		if ( is_wp_error( $result ) ) {
			update_post_meta( $post_id, self::META_ENABLED, '1' );
			return $result;
		}
		delete_post_meta( $post_id, self::META_HASH );
		unset( $this->docs[ $post_id ] );
		return true;
	}

	/**
	 * Turn Midground off for a post without changing its content (the snapshot stays as normal HTML).
	 *
	 * @param int $post_id Post.
	 */
	public function disable( int $post_id ): void {
		delete_post_meta( $post_id, self::META_ENABLED );
	}
}
