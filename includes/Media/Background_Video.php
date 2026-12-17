<?php
/**
 * Background video behind a section or box: a video file from the media
 * library, a link to an MP4/WebM file, or YouTube/Vimeo.
 *
 * Nothing plays until the runtime decides it may: not with reduced motion, not
 * on phones when the section says so, and YouTube/Vimeo only after consent.
 * Without JavaScript the poster image (or the background color) is shown.
 *
 * @package Midground
 */

namespace Midground\Media;

use Midground\Model\Props;
use Midground\Render\Context;
use Midground\Render\Renderer;

defined( 'ABSPATH' ) || exit;

/**
 * Background video.
 */
final class Background_Video {

	public const SOURCES = array( 'file', 'url', 'youtube', 'vimeo' );
	public const MOBILE  = array( 'video', 'poster', 'none' );

	/**
	 * Sanitize the node field.
	 *
	 * @param mixed $raw Raw value.
	 * @return array|null Null when there is no usable video.
	 */
	public static function sanitize( $raw ): ?array {
		if ( ! is_array( $raw ) ) {
			return null;
		}
		$source = in_array( $raw['source'] ?? '', self::SOURCES, true ) ? $raw['source'] : null;
		if ( ! $source ) {
			return null;
		}
		$out = array( 'source' => $source );
		if ( 'file' === $source ) {
			$file = Props::media( $raw['file'] ?? null );
			if ( ! $file ) {
				return null;
			}
			$out['file'] = array_intersect_key( $file, array_flip( array( 'id', 'url' ) ) );
		} else {
			$url = esc_url_raw( trim( (string) ( $raw['url'] ?? '' ) ), array( 'https', 'http' ) );
			if ( '' === $url ) {
				return null;
			}
			$out['url'] = mb_substr( $url, 0, 500 );
		}
		$poster = Props::media( $raw['poster'] ?? null );
		if ( $poster ) {
			$out['poster'] = array_intersect_key( $poster, array_flip( array( 'id', 'url' ) ) );
		}
		$out['mobile'] = in_array( $raw['mobile'] ?? '', self::MOBILE, true ) ? $raw['mobile'] : 'poster';
		if ( ! empty( $raw['start'] ) && in_array( $source, array( 'youtube', 'vimeo' ), true ) ) {
			$out['start'] = min( 36000, absint( $raw['start'] ) );
		}
		return $out;
	}

	/**
	 * YouTube or Vimeo video id from an address.
	 *
	 * @param string $source youtube|vimeo.
	 * @param string $url    Address.
	 */
	public static function embed_id( string $source, string $url ): ?string {
		if ( 'youtube' === $source && preg_match( '~(?:youtu\.be/|youtube(?:-nocookie)?\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|live/))([A-Za-z0-9_-]{6,20})~', $url, $m ) ) {
			return $m[1];
		}
		if ( 'vimeo' === $source && preg_match( '~vimeo\.com/(?:video/|channels/[^/]+/)?(\d{5,12})~', $url, $m ) ) {
			return $m[1];
		}
		return null;
	}

	/**
	 * Markup placed first inside the element.
	 *
	 * @param array   $bg  Sanitized field.
	 * @param Context $ctx Render context.
	 */
	public static function markup( array $bg, Context $ctx ): string {
		$poster = '';
		if ( ! empty( $bg['poster'] ) ) {
			$poster = ! empty( $bg['poster']['id'] ) ? (string) wp_get_attachment_image_url( (int) $bg['poster']['id'], 'full' ) : (string) ( $bg['poster']['url'] ?? '' );
		}
		$data = array(
			'source' => $bg['source'],
			'mobile' => $bg['mobile'] ?? 'poster',
		);
		$inner = '';
		if ( 'file' === $bg['source'] || 'url' === $bg['source'] ) {
			$src = 'file' === $bg['source']
				? ( ! empty( $bg['file']['id'] ) ? (string) wp_get_attachment_url( (int) $bg['file']['id'] ) : (string) ( $bg['file']['url'] ?? '' ) )
				: (string) $bg['url'];
			if ( '' === $src ) {
				return '';
			}
			// No src until the runtime allows playing: nothing is downloaded on phones set to "poster".
			$inner = '<video' . Renderer::attrs(
				array(
					'class'       => 'mg-bgvideo__media',
					'data-src'    => esc_url( $src ),
					'poster'      => $poster ? esc_url( $poster ) : null,
					'muted'       => true,
					'loop'        => true,
					'playsinline' => true,
					'preload'     => 'none',
					'tabindex'    => '-1',
				)
			) . '></video>';
		} else {
			$id = self::embed_id( $bg['source'], (string) ( $bg['url'] ?? '' ) );
			if ( ! $id ) {
				return $ctx->is_editor() ? '<div class="mg-bgvideo mg-bgvideo--empty" aria-hidden="true"></div>' : '';
			}
			$data['id']    = $id;
			$data['start'] = (int) ( $bg['start'] ?? 0 );
			if ( $poster ) {
				$inner = '<img class="mg-bgvideo__poster" src="' . esc_url( $poster ) . '" alt="" decoding="async">';
			}
			$ctx->need( 'consent' );
		}
		$ctx->need( 'bgvideo' );
		return '<div class="mg-bgvideo" aria-hidden="true" data-mg-bgvideo="' . esc_attr( (string) wp_json_encode( $data ) ) . '">' . $inner . '</div>';
	}
}
