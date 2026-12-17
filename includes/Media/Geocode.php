<?php
/**
 * Address lookup for the Map element, through OpenStreetMap's Nominatim
 * service (free, no key). Only runs when an editor presses "Find" and results
 * are cached, as the service's usage policy asks.
 *
 * @package Midground
 */

namespace Midground\Media;

use WP_Error;
use WP_REST_Request;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Geocoding service.
 */
final class Geocode {

	public const ENDPOINT = 'https://nominatim.openstreetmap.org/search';

	/**
	 * Hooks.
	 */
	public function hooks(): void {
		add_action( 'midground/rest_routes', array( $this, 'routes' ) );
	}

	/**
	 * Find a place.
	 *
	 * @param string $query Address.
	 * @return array|WP_Error {lat, lng, label}
	 */
	public function find( string $query ) {
		$query = trim( preg_replace( '/\s+/', ' ', $query ) );
		if ( mb_strlen( $query ) < 3 || mb_strlen( $query ) > 200 ) {
			return new WP_Error( 'midground_geocode_query', __( 'Type an address, for example “Bryggen 1, Bergen”.', 'midground-builder' ), array( 'status' => 400 ) );
		}
		$key    = 'midground_geo_' . md5( strtolower( $query ) );
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$url      = add_query_arg(
			array(
				'format'          => 'jsonv2',
				'limit'           => 1,
				'q'               => $query,
				'accept-language' => substr( get_locale(), 0, 2 ),
			),
			self::ENDPOINT
		);
		$response = wp_safe_remote_get(
			$url,
			array(
				'timeout'    => 10,
				// The usage policy asks for an identifying user agent.
				'user-agent' => 'Midground/' . MIDGROUND_VERSION . ' (WordPress; ' . home_url( '/' ) . ')',
				'headers'    => array( 'Referer' => home_url( '/' ) ),
			)
		);
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return new WP_Error( 'midground_geocode_fetch', __( 'The address could not be looked up right now. Try again, or type the coordinates.', 'midground-builder' ), array( 'status' => 502 ) );
		}
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) || empty( $data[0]['lat'] ) || empty( $data[0]['lon'] ) ) {
			return new WP_Error( 'midground_geocode_none', __( 'No place was found for that address.', 'midground-builder' ), array( 'status' => 404 ) );
		}
		$out = array(
			'lat'   => round( (float) $data[0]['lat'], 6 ),
			'lng'   => round( (float) $data[0]['lon'], 6 ),
			'label' => sanitize_text_field( (string) ( $data[0]['display_name'] ?? $query ) ),
		);
		set_transient( $key, $out, 30 * DAY_IN_SECONDS );
		return $out;
	}

	/**
	 * REST route.
	 */
	public function routes(): void {
		register_rest_route(
			\Midground\Rest\Rest::NS,
			'/geocode',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => function ( WP_REST_Request $r ) {
					$result = $this->find( (string) $r['q'] );
					return is_wp_error( $result ) ? $result : rest_ensure_response( $result );
				},
				'permission_callback' => static fn() => current_user_can( 'edit_posts' ),
				'args'                => array(
					'q' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);
	}
}
