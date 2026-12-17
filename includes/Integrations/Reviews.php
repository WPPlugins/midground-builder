<?php
/**
 * Reviews from Google (Places API), fetched by the server with
 * the site owner's own keys, cached, and kept from the last good fetch when a
 * service is down. Photos of reviewers are not used (loading them would tell
 * the service who is visiting).
 *
 * @package Midground
 */

namespace Midground\Integrations;

use Midground\Admin\Keys;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Review sources.
 */
final class Reviews {

	public const CACHE_HOURS = 12;

	/**
	 * Reviews and summary for a source.
	 *
	 * @param string $source google.
	 * @param string $id     Google place id.
	 * @return array|WP_Error {rating, count, url, items: [{name, rating, text, date}]}
	 */
	public static function get( string $source, string $id ) {
		$id = trim( $id );
		if ( ! preg_match( '/^[A-Za-z0-9_\-]{6,200}$/', $id ) ) {
			return new WP_Error( 'midground_reviews_id', __( 'The Google place ID is missing or not valid.', 'midground-builder' ) );
		}
		$key = 'google' === $source ? Keys::get( 'google_places' ) : '';
		if ( '' === $key ) {
			return new WP_Error( 'midground_reviews_key', __( 'Add your own API key under Midground → Settings to show these reviews.', 'midground-builder' ) );
		}
		$cache = 'midground_rev_' . md5( $source . '|' . $id . '|' . get_locale() );
		$fresh = get_transient( $cache );
		if ( is_array( $fresh ) ) {
			return $fresh;
		}
		$data = self::fetch_google( $id, $key );
		$last = get_option( $cache . '_last' );
		if ( is_wp_error( $data ) ) {
			// Keep showing the last good reviews; try again in an hour.
			if ( is_array( $last ) ) {
				set_transient( $cache, $last, HOUR_IN_SECONDS );
				return $last;
			}
			return $data;
		}
		set_transient( $cache, $data, self::CACHE_HOURS * HOUR_IN_SECONDS );
		update_option( $cache . '_last', $data, false );
		return $data;
	}

	/**
	 * Google Places API (New): rating, count and up to five reviews.
	 *
	 * @param string $place Place id.
	 * @param string $key   API key.
	 * @return array|WP_Error
	 */
	private static function fetch_google( string $place, string $key ) {
		$res = wp_safe_remote_get(
			'https://places.googleapis.com/v1/places/' . rawurlencode( $place ) . '?languageCode=' . rawurlencode( substr( get_locale(), 0, 2 ) ),
			array(
				'timeout' => 10,
				'headers' => array(
					'X-Goog-Api-Key'   => $key,
					'X-Goog-FieldMask' => 'rating,userRatingCount,reviews,googleMapsUri',
				),
			)
		);
		$body = self::json( $res );
		if ( is_wp_error( $body ) ) {
			return $body;
		}
		$items = array();
		foreach ( (array) ( $body['reviews'] ?? array() ) as $r ) {
			$items[] = array(
				'name'   => sanitize_text_field( (string) ( $r['authorAttribution']['displayName'] ?? '' ) ),
				'rating' => max( 1, min( 5, (float) ( $r['rating'] ?? 5 ) ) ),
				'text'   => sanitize_textarea_field( (string) ( $r['text']['text'] ?? $r['originalText']['text'] ?? '' ) ),
				'date'   => sanitize_text_field( (string) ( $r['relativePublishTimeDescription'] ?? '' ) ),
				'source' => 'Google',
			);
		}
		return array(
			'rating' => max( 0, min( 5, (float) ( $body['rating'] ?? 0 ) ) ),
			'count'  => (int) ( $body['userRatingCount'] ?? count( $items ) ),
			'url'    => esc_url_raw( (string) ( $body['googleMapsUri'] ?? '' ) ),
			'items'  => $items,
			'credit' => 'google',
		);
	}


	/**
	 * Decode a JSON response.
	 *
	 * @param array|WP_Error $res Response.
	 * @return array|WP_Error
	 */
	private static function json( $res ) {
		if ( is_wp_error( $res ) ) {
			return new WP_Error( 'midground_reviews_fetch', __( 'The reviews could not be fetched right now.', 'midground-builder' ) );
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( 200 !== $code || ! is_array( $body ) ) {
			$msg = 403 === $code || 401 === $code ? __( 'The service did not accept the API key. Check the key and that the API is enabled for it.', 'midground-builder' ) : __( 'The reviews could not be fetched right now.', 'midground-builder' );
			return new WP_Error( 'midground_reviews_fetch', $msg );
		}
		return $body;
	}
}
