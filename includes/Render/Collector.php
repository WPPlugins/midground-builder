<?php
/**
 * Output collected during a render pass.
 *
 * @package Midground
 */

namespace Midground\Render;

defined( 'ABSPATH' ) || exit;

/**
 * Shared between a context and its clones.
 */
final class Collector {

	/**
	 * Features used (motion, model3d, tabs, woo, ...).
	 *
	 * @var array<string, bool>
	 */
	public array $features = array();

	/**
	 * Extra CSS (component overrides, component base CSS).
	 *
	 * @var array<string, string>
	 */
	public array $css = array();

	/**
	 * Component post ids rendered.
	 *
	 * @var array<int, bool>
	 */
	public array $components = array();
}
