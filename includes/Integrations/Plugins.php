<?php
/**
 * Form plugins Midground works with: which are active, their forms, and the
 * shortcode that shows one.
 *
 * @package Midground
 */

namespace Midground\Integrations;

use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Integrations with other plugins.
 */
final class Plugins {

	/**
	 * Hooks.
	 */
	public function hooks(): void {
		add_action( 'midground/rest_routes', array( $this, 'routes' ) );
	}

	/**
	 * Form plugins: slug => [name, active?, list of forms, shortcode].
	 */
	public static function form_plugins(): array {
		$plugins = array(
			'gravityforms' => array(
				'name'      => 'Gravity Forms',
				'active'    => static fn() => class_exists( 'GFAPI' ),
				'forms'     => static function () {
					$out = array();
					foreach ( (array) \GFAPI::get_forms() as $f ) {
						$out[] = array(
							'id'    => (string) $f['id'],
							'title' => (string) $f['title'],
						);
					}
					return $out;
				},
				'shortcode' => static fn( string $id ) => '[gravityform id="' . absint( $id ) . '" title="false" description="false" ajax="true"]',
			),
			'cf7'          => array(
				'name'      => 'Contact Form 7',
				'active'    => static fn() => defined( 'WPCF7_VERSION' ) || post_type_exists( 'wpcf7_contact_form' ),
				'forms'     => static fn() => self::posts( 'wpcf7_contact_form' ),
				'shortcode' => static fn( string $id ) => '[contact-form-7 id="' . absint( $id ) . '"]',
			),
			'wpforms'      => array(
				'name'      => 'WPForms',
				'active'    => static fn() => function_exists( 'wpforms' ) || post_type_exists( 'wpforms' ),
				'forms'     => static fn() => self::posts( 'wpforms' ),
				'shortcode' => static fn( string $id ) => '[wpforms id="' . absint( $id ) . '"]',
			),
			'fluentform'   => array(
				'name'      => 'Fluent Forms',
				'active'    => static fn() => defined( 'FLUENTFORM' ) || function_exists( 'wpFluentForm' ),
				'forms'     => static function () {
					global $wpdb;
					$rows = $wpdb->get_results( "SELECT id, title FROM {$wpdb->prefix}fluentform_forms ORDER BY title", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					return array_map(
						static fn( $r ) => array(
							'id'    => (string) $r['id'],
							'title' => (string) $r['title'],
						),
						(array) $rows
					);
				},
				'shortcode' => static fn( string $id ) => '[fluentform id="' . absint( $id ) . '"]',
			),
			'ninjaforms'   => array(
				'name'      => 'Ninja Forms',
				'active'    => static fn() => function_exists( 'Ninja_Forms' ),
				'forms'     => static function () {
					$out = array();
					foreach ( (array) \Ninja_Forms()->form()->get_forms() as $f ) {
						$out[] = array(
							'id'    => (string) $f->get_id(),
							'title' => (string) $f->get_setting( 'title' ),
						);
					}
					return $out;
				},
				'shortcode' => static fn( string $id ) => '[ninja_form id=' . absint( $id ) . ']',
			),
		);
		/**
		 * Filter the form plugins the Form element can show.
		 *
		 * @param array $plugins slug => name, active (callable), forms (callable), shortcode (callable).
		 */
		return (array) apply_filters( 'midground/form_plugins', $plugins );
	}

	/**
	 * Published posts of a type as [id, title].
	 *
	 * @param string $type Post type.
	 */
	private static function posts( string $type ): array {
		if ( ! post_type_exists( $type ) ) {
			return array();
		}
		return array_map(
			static fn( $p ) => array(
				'id'    => (string) $p->ID,
				'title' => (string) $p->post_title,
			),
			get_posts(
				array(
					'post_type'      => $type,
					'post_status'    => 'publish',
					'posts_per_page' => 200,
					'orderby'        => 'title',
					'order'          => 'ASC',
				)
			)
		);
	}

	/**
	 * Active form plugins with their forms.
	 */
	public static function forms(): array {
		$out = array();
		foreach ( self::form_plugins() as $slug => $p ) {
			if ( ! is_callable( $p['active'] ?? null ) || ! call_user_func( $p['active'] ) ) {
				continue;
			}
			$forms = array();
			try {
				$forms = (array) call_user_func( $p['forms'] );
			} catch ( \Throwable $e ) {
				$forms = array();
			}
			$out[] = array(
				'slug'  => $slug,
				'name'  => (string) $p['name'],
				'forms' => $forms,
			);
		}
		return $out;
	}

	/**
	 * Shortcode for a form, or '' when the plugin is not active.
	 *
	 * @param string $plugin Plugin slug.
	 * @param string $id     Form id.
	 */
	public static function form_shortcode( string $plugin, string $id ): string {
		$p = self::form_plugins()[ $plugin ] ?? null;
		if ( ! $p || '' === $id || ! call_user_func( $p['active'] ) ) {
			return '';
		}
		return (string) call_user_func( $p['shortcode'], $id );
	}

	/**
	 * REST: what the editor can offer.
	 */
	public function routes(): void {
		register_rest_route(
			\Midground\Rest\Rest::NS,
			'/integrations',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => static fn() => rest_ensure_response(
					/**
					 * Filter what the editor learns about other plugins (an add-on adds its own).
					 *
					 * @param array $data Integrations.
					 */
					apply_filters( 'midground/integrations', array( 'forms' => self::forms() ) )
				),
				'permission_callback' => static fn() => current_user_can( 'edit_posts' ),
			)
		);
	}
}
