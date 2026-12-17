<?php
/**
 * Public API functions. See docs/developer.md.
 *
 * @package Midground
 */

defined( 'ABSPATH' ) || exit;

use Midground\Plugin;

/**
 * Register an element type. Call from the `midground/register_elements` action.
 *
 * @param array $definition Element definition (see Midground\Elements\Registry::register()).
 * @return bool True when registered.
 */
function midground_register_element( array $definition ): bool {
	return Plugin::elements()->register( $definition );
}

/**
 * Register a motion recipe. Call from the `midground/register_recipes` action.
 *
 * @param string $name       Recipe slug.
 * @param array  $definition Recipe definition (see Midground\Effects\Recipes::register()).
 * @return bool
 */
function midground_register_recipe( string $name, array $definition ): bool {
	return Plugin::recipes()->register( $name, $definition );
}

/**
 * Register a dynamic data source. Call from the `midground/register_dynamic_sources` action.
 *
 * @param string $key        Source key, e.g. "post.title".
 * @param array  $definition Definition with label, group, type and a `resolve` callback.
 * @return bool
 */
function midground_register_dynamic_source( string $key, array $definition ): bool {
	return Plugin::dynamic()->register( $key, $definition );
}

/**
 * Whether a post is managed by Midground.
 *
 * @param int|WP_Post|null $post Post.
 * @return bool
 */
function midground_is_builder_post( $post = null ): bool {
	$post = get_post( $post );
	return $post ? Plugin::storage()->is_enabled( $post->ID ) : false;
}

/**
 * Render the Midground document of a post as HTML.
 *
 * @param int|WP_Post|null $post Post.
 * @return string
 */
function midground_render_post( $post = null ): string {
	$post = get_post( $post );
	if ( ! $post ) {
		return '';
	}
	return \Midground\Render\Renderer::finish( Plugin::renderer()->render_post( $post->ID ) );
}

/**
 * Render a template location (header, footer, ...). Used by themes:
 *
 *     if ( ! midground_location( 'header' ) ) { ...default header... }
 *
 * The Midground theme calls the filter `midground_render_location` instead so it
 * works without this plugin.
 *
 * @param string $location Location name.
 * @return bool True when a template was rendered.
 */
function midground_location( string $location ): bool {
	return Plugin::templates()->render_location( $location );
}
