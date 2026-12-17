<?php
/**
 * Render context.
 *
 * @package Midground
 */

namespace Midground\Render;

defined( 'ABSPATH' ) || exit;

/**
 * State passed through a render pass.
 */
final class Context {

	/**
	 * Mode: frontend | editor | static (HTML snapshot without effects).
	 *
	 * @var string
	 */
	public string $mode = 'frontend';

	/**
	 * Post whose data dynamic fields read (current post in a loop, preview post in templates).
	 *
	 * @var int
	 */
	public int $post_id = 0;

	/**
	 * Post that owns the document being rendered.
	 *
	 * @var int
	 */
	public int $doc_id = 0;

	/**
	 * Ancestor types, innermost last.
	 *
	 * @var string[]
	 */
	public array $ancestors = array();

	/**
	 * Depth group settings when rendering inside a depth group.
	 *
	 * @var array|null
	 */
	public ?array $depth = null;

	/**
	 * Whether rendering inside a pinned scene.
	 *
	 * @var bool
	 */
	public bool $in_scene = false;

	/**
	 * Component ids currently being rendered (recursion guard).
	 *
	 * @var int[]
	 */
	public array $components = array();

	/**
	 * Active component instance (id + overrides).
	 *
	 * @var array|null
	 */
	public ?array $instance = null;

	/**
	 * Shared output collector (features used, extra CSS). Shared by clones.
	 *
	 * @var Collector
	 */
	public Collector $out;

	/**
	 * Motion settings from globals.
	 *
	 * @var array
	 */
	public array $motion = array();

	/**
	 * Constructor.
	 *
	 * @param string $mode    Mode.
	 * @param int    $post_id Context post.
	 * @param int    $doc_id  Document owner.
	 */
	public function __construct( string $mode = 'frontend', int $post_id = 0, int $doc_id = 0 ) {
		$this->mode    = $mode;
		$this->post_id = $post_id;
		$this->doc_id  = $doc_id ? $doc_id : $post_id;
		$this->out     = new Collector();
	}

	/**
	 * Editor mode?
	 */
	public function is_editor(): bool {
		return 'editor' === $this->mode;
	}

	/**
	 * Static snapshot mode?
	 */
	public function is_static(): bool {
		return 'static' === $this->mode;
	}

	/**
	 * Mark a feature as used.
	 *
	 * @param string $feature Feature.
	 */
	public function need( string $feature ): void {
		$this->out->features[ $feature ] = true;
	}

	/**
	 * Clone with a different context post (for loops).
	 *
	 * @param int $post_id Post id.
	 */
	public function with_post( int $post_id ): self {
		$clone          = clone $this;
		$clone->post_id = $post_id;
		return $clone;
	}

	/**
	 * Parent type (innermost ancestor).
	 */
	public function parent_type(): string {
		return $this->ancestors ? (string) end( $this->ancestors ) : 'root';
	}
}
