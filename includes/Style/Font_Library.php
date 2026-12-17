<?php
/**
 * Fonts: the whole Google Fonts catalog (as published by WordPress.org), copied
 * to the site's own server and kept in the WordPress Font Library, so visitors
 * never contact Google and the fonts also work in the block editor.
 *
 * Each face is also copied in Google's language subsets (latin, latin-ext,
 * cyrillic …), and the site's @font-face rules point at those with their
 * unicode-range: a page loads only the subsets its text uses – for an English
 * or Norwegian page about a quarter of the whole file. The whole file stays for
 * the block editor, and for the site when the subsets could not be fetched.
 *
 * @package Midground
 */

namespace Midground\Style;

use Midground\Core\Css;
use WP_Error;
use WP_REST_Request;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Font library service.
 */
final class Font_Library {

	/** Font files are only fetched from here. */
	public const HOST = 'https://fonts.gstatic.com/';

	/** Google's stylesheets, which list a face's subset files and their character ranges. */
	public const CSS_API = 'https://fonts.googleapis.com/css2';

	/** Face meta: the subset files, [{name, range, file}] (file relative to the fonts folder). */
	public const SUBSETS = '_midground_subsets';

	/** Faces with more subsets than this (CJK fonts come in 100+ slices) keep the whole file. */
	private const MAX_SUBSETS = 12;

	/** Largest font file accepted (bytes). */
	public const MAX_BYTES = 3 * 1024 * 1024;

	private const CSS_CACHE = 'midground_font_faces_css';

	/** Faces per family (for preloading), cached with the CSS. */
	private const INDEX_CACHE = 'midground_font_faces_index';

	/**
	 * Hooks.
	 */
	public function hooks(): void {
		add_action( 'midground/rest_routes', array( $this, 'routes' ) );
		foreach ( array( 'save_post_wp_font_face', 'save_post_wp_font_family', 'deleted_post' ) as $hook ) {
			add_action( $hook, array( self::class, 'flush' ) );
		}
		add_action( 'before_delete_post', array( self::class, 'delete_subsets' ) );
		// Fonts copied before 1.4.3 get their subsets once, in the background, after an update.
		add_action( 'midground_font_subsets', array( $this, 'subsets_batch' ) );
		add_action(
			'midground/upgraded',
			static function () {
				if ( ! wp_next_scheduled( 'midground_font_subsets' ) ) {
					wp_schedule_single_event( time() + 60, 'midground_font_subsets' );
				}
			}
		);
	}

	/**
	 * Whether this WordPress has the Font Library (6.5+).
	 */
	public static function available(): bool {
		return class_exists( 'WP_Font_Library' ) && function_exists( 'wp_get_font_dir' );
	}

	/**
	 * Drop the cached @font-face CSS.
	 */
	public static function flush(): void {
		delete_transient( self::CSS_CACHE );
		delete_transient( self::INDEX_CACHE );
	}

	/**
	 * The font file to preload for a family: its upright face closest to a weight.
	 *
	 * @param string $family Family name (as in the first place of a font stack).
	 * @param int    $weight Wanted weight.
	 * @return string URL, or '' when the family is not in the Font Library.
	 */
	public function preload_url( string $family, int $weight = 400 ): string {
		$index = get_transient( self::INDEX_CACHE );
		if ( ! is_array( $index ) ) {
			delete_transient( self::CSS_CACHE );
			$this->face_css();
			$index = (array) get_transient( self::INDEX_CACHE );
		}
		$best = '';
		$gap  = PHP_INT_MAX;
		foreach ( (array) ( $index[ strtolower( trim( $family ) ) ] ?? array() ) as $face ) {
			if ( 'normal' !== $face['style'] ) {
				continue;
			}
			// A variable face ("100 900") covers every weight in its range.
			$range = array_map( 'intval', explode( ' ', trim( preg_replace( '/ +/', ' ', $face['weight'] ) ) ) );
			$low   = (int) reset( $range );
			$high  = (int) end( $range );
			$d     = $weight >= $low && $weight <= $high ? 0 : min( abs( $low - $weight ), abs( $high - $weight ) );
			if ( $d < $gap ) {
				$gap  = $d;
				$best = $face['src'];
			}
		}
		return $best;
	}

	/**
	 * Families of the Google Fonts collection.
	 *
	 * @return array|WP_Error
	 */
	private function collection() {
		if ( ! self::available() ) {
			return new WP_Error( 'midground_fonts_unavailable', __( 'This WordPress version has no Font Library.', 'midground-builder' ), array( 'status' => 501 ) );
		}
		/**
		 * Font collection offered in "Add fonts" (a collection registered with
		 * wp_register_font_collection()).
		 *
		 * @param string $slug Collection slug.
		 */
		$collection = \WP_Font_Library::get_instance()->get_font_collection( (string) apply_filters( 'midground/font_collection', 'google-fonts' ) );
		if ( ! $collection ) {
			return new WP_Error( 'midground_fonts_no_collection', __( 'The Google Fonts collection is not available on this site.', 'midground-builder' ), array( 'status' => 501 ) );
		}
		$data = $collection->get_data();
		if ( is_wp_error( $data ) ) {
			return new WP_Error( 'midground_fonts_fetch', __( 'The font list could not be loaded from WordPress.org. Try again later.', 'midground-builder' ), array( 'status' => 502 ) );
		}
		return $data;
	}

	/**
	 * Search the catalog.
	 *
	 * @param string $search   Text in the family name.
	 * @param string $category Category slug (empty = all).
	 * @param int    $page     Page, from 1.
	 * @param int    $per      Items per page.
	 * @return array|WP_Error
	 */
	public function catalog( string $search = '', string $category = '', int $page = 1, int $per = 40 ) {
		$data = $this->collection();
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$installed = wp_list_pluck( $this->installed(), 'slug' );
		$search    = strtolower( trim( $search ) );
		$items     = array();
		foreach ( (array) ( $data['font_families'] ?? array() ) as $entry ) {
			$s = $entry['font_family_settings'] ?? array();
			if ( empty( $s['slug'] ) || empty( $s['name'] ) ) {
				continue;
			}
			$cats = (array) ( $entry['categories'] ?? array() );
			if ( '' !== $search && ! str_contains( strtolower( (string) $s['name'] ), $search ) ) {
				continue;
			}
			if ( '' !== $category && ! in_array( $category, $cats, true ) ) {
				continue;
			}
			$faces = array();
			foreach ( (array) ( $s['fontFace'] ?? array() ) as $face ) {
				$faces[] = array(
					'weight' => (string) ( $face['fontWeight'] ?? '400' ),
					'style'  => (string) ( $face['fontStyle'] ?? 'normal' ),
				);
			}
			$items[] = array(
				'slug'      => (string) $s['slug'],
				'name'      => (string) $s['name'],
				'category'  => (string) ( $cats[0] ?? '' ),
				'preview'   => (string) ( $s['preview'] ?? '' ),
				'faces'     => $faces,
				'installed' => in_array( $s['slug'], $installed, true ),
			);
		}
		$total = count( $items );
		$page  = max( 1, $page );
		return array(
			'items'      => array_slice( $items, ( $page - 1 ) * $per, $per ),
			'total'      => $total,
			'pages'      => (int) ceil( $total / max( 1, $per ) ),
			'categories' => (array) ( $data['categories'] ?? array() ),
		);
	}

	/**
	 * Families in the Font Library.
	 */
	public function installed(): array {
		if ( ! self::available() ) {
			return array();
		}
		$out = array();
		foreach (
			get_posts(
				array(
					'post_type'      => 'wp_font_family',
					'post_status'    => 'publish',
					'posts_per_page' => 100,
					'orderby'        => 'title',
					'order'          => 'ASC',
				)
			) as $family
		) {
			$settings = json_decode( (string) $family->post_content, true );
			if ( ! is_array( $settings ) || empty( $settings['fontFamily'] ) ) {
				continue;
			}
			$value = Css::font_family( (string) $settings['fontFamily'] );
			if ( ! $value ) {
				continue;
			}
			$out[] = array(
				'id'    => (int) $family->ID,
				'name'  => (string) ( $settings['name'] ?? $family->post_title ),
				'slug'  => (string) ( $settings['slug'] ?? $family->post_name ),
				'value' => $value,
			);
		}
		return $out;
	}

	/**
	 * Font families offered in pickers: bundled, system and the Font Library.
	 */
	public function choices(): array {
		$fonts = array(
			array(
				'label' => 'Schibsted Grotesk',
				'value' => '"Schibsted Grotesk", "Helvetica Neue", Arial, sans-serif',
			),
			array(
				'label' => 'Newsreader',
				'value' => '"Newsreader", Georgia, serif',
			),
			array(
				'label' => __( 'System sans-serif', 'midground-builder' ),
				'value' => 'system-ui, -apple-system, "Segoe UI", Roboto, sans-serif',
			),
			array(
				'label' => __( 'System serif', 'midground-builder' ),
				'value' => 'Georgia, "Times New Roman", serif',
			),
			array(
				'label' => __( 'Monospace', 'midground-builder' ),
				'value' => 'ui-monospace, "SFMono-Regular", Menlo, Consolas, monospace',
			),
		);
		foreach ( $this->installed() as $f ) {
			$fonts[] = array(
				'label'   => $f['name'],
				'value'   => $f['value'],
				'library' => $f['id'],
			);
		}
		return $fonts;
	}

	/**
	 * Faces to install when none are chosen: regular, italic, semibold, bold and bold italic.
	 *
	 * @param array $available [{weight, style}].
	 */
	public static function default_faces( array $available ): array {
		$want = array( '400:normal', '400:italic', '600:normal', '700:normal', '700:italic' );
		$have = array_map( static fn( $f ) => $f['weight'] . ':' . $f['style'], $available );
		$pick = array_values( array_intersect( $want, $have ) );
		if ( ! $pick && $have ) {
			// Display fonts often come in one weight only.
			$pick = array( $have[0] );
		}
		return array_map(
			static function ( $key ) {
				list( $weight, $style ) = explode( ':', $key );
				return array(
					'weight' => $weight,
					'style'  => $style,
				);
			},
			$pick
		);
	}

	/**
	 * Copy a Google font to this server and add it to the Font Library.
	 *
	 * @param string $slug  Family slug in the collection.
	 * @param array  $faces [{weight, style}] (empty = default_faces()).
	 * @return array|WP_Error Installed family.
	 */
	public function install( string $slug, array $faces = array() ) {
		$data = $this->collection();
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$settings = null;
		foreach ( (array) ( $data['font_families'] ?? array() ) as $entry ) {
			if ( ( $entry['font_family_settings']['slug'] ?? '' ) === $slug ) {
				$settings = $entry['font_family_settings'];
				break;
			}
		}
		if ( ! $settings ) {
			return new WP_Error( 'midground_font_unknown', __( 'That font is not in the catalog.', 'midground-builder' ), array( 'status' => 404 ) );
		}
		$by_key = array();
		foreach ( (array) ( $settings['fontFace'] ?? array() ) as $face ) {
			$by_key[ ( $face['fontWeight'] ?? '400' ) . ':' . ( $face['fontStyle'] ?? 'normal' ) ] = $face;
		}
		if ( ! $faces ) {
			$faces = self::default_faces(
				array_map(
					static fn( $k ) => array(
						'weight' => explode( ':', $k )[0],
						'style'  => explode( ':', $k )[1],
					),
					array_keys( $by_key )
				)
			);
		}
		$chosen = array();
		foreach ( array_slice( $faces, 0, 18 ) as $f ) {
			$key = (string) ( $f['weight'] ?? '' ) . ':' . (string) ( $f['style'] ?? '' );
			if ( isset( $by_key[ $key ] ) ) {
				$chosen[ $key ] = $by_key[ $key ];
			}
		}
		if ( ! $chosen ) {
			return new WP_Error( 'midground_font_faces', __( 'None of the chosen styles exist for this font.', 'midground-builder' ), array( 'status' => 400 ) );
		}

		$family_id = $this->family_post( $settings );
		if ( is_wp_error( $family_id ) ) {
			return $family_id;
		}
		$added = 0;
		foreach ( $chosen as $face ) {
			$result = $this->add_face( $family_id, $settings, $face );
			if ( is_wp_error( $result ) ) {
				// Keep what was added; report the first failure.
				if ( ! $added && ! $this->face_count( $family_id ) ) {
					wp_delete_post( $family_id, true );
				}
				self::flush();
				return $result;
			}
			$added += $result ? 1 : 0;
		}
		self::flush();
		foreach ( $this->installed() as $f ) {
			if ( $f['id'] === $family_id ) {
				return $f + array( 'faces' => $this->face_count( $family_id ) );
			}
		}
		return new WP_Error( 'midground_font_install', __( 'The font could not be added.', 'midground-builder' ), array( 'status' => 500 ) );
	}

	/**
	 * Find or create the wp_font_family post.
	 *
	 * @param array $settings Collection settings.
	 * @return int|WP_Error
	 */
	private function family_post( array $settings ) {
		$slug     = sanitize_title( (string) $settings['slug'] );
		$existing = get_posts(
			array(
				'post_type'      => 'wp_font_family',
				'name'           => $slug,
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'fields'         => 'ids',
			)
		);
		if ( $existing ) {
			return (int) $existing[0];
		}
		$content = array(
			'name'       => sanitize_text_field( (string) $settings['name'] ),
			'slug'       => $slug,
			'fontFamily' => \WP_Font_Utils::sanitize_font_family( (string) $settings['fontFamily'] ),
		);
		if ( ! empty( $settings['preview'] ) ) {
			$content['preview'] = esc_url_raw( (string) $settings['preview'] );
		}
		$id = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => 'wp_font_family',
					'post_status'  => 'publish',
					'post_title'   => $content['name'],
					'post_name'    => $slug,
					'post_content' => wp_json_encode( $content ),
				)
			),
			true
		);
		return is_wp_error( $id ) ? $id : (int) $id;
	}

	/**
	 * Number of faces of a family.
	 *
	 * @param int $family_id Family post.
	 */
	private function face_count( int $family_id ): int {
		return count(
			get_posts(
				array(
					'post_type'      => 'wp_font_face',
					'post_parent'    => $family_id,
					'post_status'    => 'publish',
					'posts_per_page' => 50,
					'fields'         => 'ids',
				)
			)
		);
	}

	/**
	 * Download one face and add it to a family. Returns false when it was already there.
	 *
	 * @param int   $family_id Family post.
	 * @param array $family    Family settings.
	 * @param array $face      Face from the collection.
	 * @return bool|WP_Error
	 */
	private function add_face( int $family_id, array $family, array $face ) {
		$src = (string) ( $face['src'] ?? '' );
		if ( is_array( $face['src'] ?? null ) ) {
			$src = (string) reset( $face['src'] );
		}
		if ( ! str_starts_with( $src, self::HOST ) || ! preg_match( '/\.(woff2|woff|ttf|otf)$/', (string) wp_parse_url( $src, PHP_URL_PATH ), $ext ) ) {
			return new WP_Error( 'midground_font_source', __( 'Font files are only copied from Google Fonts.', 'midground-builder' ), array( 'status' => 400 ) );
		}
		$weight   = preg_replace( '/[^0-9 ]/', '', (string) ( $face['fontWeight'] ?? '400' ) );
		$style    = 'italic' === ( $face['fontStyle'] ?? '' ) ? 'italic' : 'normal';
		$settings = array(
			'fontFamily' => sanitize_text_field( (string) $family['name'] ),
			'fontStyle'  => $style,
			'fontWeight' => '' !== $weight ? $weight : '400',
		);
		$title = \WP_Font_Utils::get_font_face_slug( $settings );
		$dupe  = get_posts(
			array(
				'post_type'      => 'wp_font_face',
				'post_parent'    => $family_id,
				'title'          => $title,
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'fields'         => 'ids',
			)
		);
		if ( $dupe ) {
			return false;
		}

		if ( ! function_exists( 'download_url' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$tmp = download_url( $src, 30 );
		if ( is_wp_error( $tmp ) ) {
			return new WP_Error( 'midground_font_download', __( 'The font file could not be downloaded. Check that the server can reach fonts.gstatic.com.', 'midground-builder' ), array( 'status' => 502 ) );
		}
		$size  = (int) filesize( $tmp );
		$magic = (string) file_get_contents( $tmp, false, null, 0, 4 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$valid = array( 'woff2' => 'wOF2', 'woff' => 'wOFF', 'otf' => 'OTTO' );
		$ok    = $size > 0 && $size <= self::MAX_BYTES && ( 'ttf' === $ext[1] ? in_array( $magic, array( "\x00\x01\x00\x00", 'true' ), true ) : ( $valid[ $ext[1] ] ?? '' ) === $magic );
		if ( ! $ok ) {
			wp_delete_file( $tmp );
			return new WP_Error( 'midground_font_file', __( 'The downloaded file is not a font.', 'midground-builder' ), array( 'status' => 502 ) );
		}
		$dir = wp_get_font_dir();
		if ( ! wp_mkdir_p( $dir['path'] ) ) {
			wp_delete_file( $tmp );
			return new WP_Error( 'midground_font_dir', __( 'The fonts folder could not be created in the uploads folder.', 'midground-builder' ), array( 'status' => 500 ) );
		}
		$name = wp_unique_filename( $dir['path'], sanitize_file_name( $family['slug'] . '-' . str_replace( ' ', '-', $settings['fontWeight'] ) . '-' . $style . '.' . $ext[1] ) );
		$dest = trailingslashit( $dir['path'] ) . $name;
		if ( ! @copy( $tmp, $dest ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			wp_delete_file( $tmp );
			return new WP_Error( 'midground_font_dir', __( 'The font file could not be saved in the uploads folder.', 'midground-builder' ), array( 'status' => 500 ) );
		}
		wp_delete_file( $tmp );
		$settings['src'] = trailingslashit( $dir['url'] ) . $name;
		$id              = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => 'wp_font_face',
					'post_status'  => 'publish',
					'post_parent'  => $family_id,
					'post_title'   => $title,
					'post_name'    => sanitize_title( $title ),
					'post_content' => wp_json_encode( $settings ),
				)
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			wp_delete_file( $dest );
			return $id;
		}
		$relative = ltrim( str_replace( $dir['basedir'], '', $dest ), '/' );
		add_post_meta( (int) $id, '_wp_font_face_file', $relative );
		$this->add_subsets( (int) $id );
		return true;
	}

	/**
	 * Copy a face in Google's subsets, next to its whole file. Nothing changes when Google
	 * cannot be reached or a file is not a font: the whole file is used, as before.
	 *
	 * @param int $face_id wp_font_face post.
	 * @return bool Whether the face now has subsets.
	 */
	public function add_subsets( int $face_id ): bool {
		$post = get_post( $face_id );
		$s    = $post ? json_decode( (string) $post->post_content, true ) : null;
		if ( ! is_array( $s ) || empty( $s['fontFamily'] ) || ! self::available() ) {
			return false;
		}
		$family = trim( str_replace( array( '"', "'" ), '', explode( ',', (string) $s['fontFamily'] )[0] ) );
		$weight = preg_replace( '/ +/', '..', trim( (string) ( $s['fontWeight'] ?? '400' ) ) );
		$italic = 'italic' === ( $s['fontStyle'] ?? '' ) ? 1 : 0;
		if ( '' === $family || ! preg_match( '/^\d{3}(\.\.\d{3})?$/', $weight ) ) {
			return false;
		}
		$url = add_query_arg(
			array(
				'family'  => rawurlencode( $family ) . ':ital,wght@' . $italic . ',' . $weight,
				'display' => 'swap',
			),
			self::CSS_API
		);
		// Google sends WOFF2 files only to browsers that can read them.
		$res = wp_remote_get(
			$url,
			array(
				'timeout'    => 15,
				'user-agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36',
			)
		);
		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			return false;
		}
		$subsets = self::parse_subsets( (string) wp_remote_retrieve_body( $res ) );
		if ( ! $subsets || count( $subsets ) > self::MAX_SUBSETS ) {
			return false;
		}
		if ( ! function_exists( 'download_url' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$dir  = wp_get_font_dir();
		$base = sanitize_file_name( sanitize_title( $family ) . '-' . str_replace( '..', '-', $weight ) . '-' . ( $italic ? 'italic' : 'normal' ) );
		$kept = array();
		foreach ( $subsets as $sub ) {
			$tmp  = download_url( $sub['src'], 30 );
			$ok   = ! is_wp_error( $tmp ) && filesize( $tmp ) > 0 && filesize( $tmp ) <= self::MAX_BYTES
				&& 'wOF2' === (string) file_get_contents( $tmp, false, null, 0, 4 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$name = $ok && wp_mkdir_p( $dir['path'] ) ? wp_unique_filename( $dir['path'], $base . '-' . $sub['name'] . '.woff2' ) : '';
			if ( '' !== $name && @copy( $tmp, trailingslashit( $dir['path'] ) . $name ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				$kept[] = array(
					'name'  => $sub['name'],
					'range' => $sub['range'],
					'file'  => ltrim( str_replace( $dir['basedir'], '', trailingslashit( $dir['path'] ) . $name ), '/' ),
				);
			} else {
				$ok = false;
			}
			if ( ! is_wp_error( $tmp ) ) {
				wp_delete_file( $tmp );
			}
			if ( ! $ok ) {
				// All or nothing: a face with a subset missing would lose characters.
				foreach ( $kept as $k ) {
					wp_delete_file( trailingslashit( $dir['basedir'] ) . $k['file'] );
				}
				return false;
			}
		}
		self::delete_subsets( $face_id );
		update_post_meta( $face_id, self::SUBSETS, $kept );
		self::flush();
		return true;
	}

	/**
	 * The subsets in a Google Fonts stylesheet: each "/* name *\/ @font-face { … }" with a
	 * WOFF2 file on fonts.gstatic.com and a unicode-range.
	 *
	 * @param string $css Stylesheet.
	 * @return array[] [{name, src, range}]
	 */
	public static function parse_subsets( string $css ): array {
		$out = array();
		preg_match_all( '~/\*\s*([^*]+?)\s*\*/\s*@font-face\s*\{([^}]*)\}~', $css, $blocks, PREG_SET_ORDER );
		foreach ( $blocks as $b ) {
			$name = trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( $b[1] ) ), '-' );
			if ( ! preg_match( '~url\((' . preg_quote( self::HOST, '~' ) . '[^)\s]+\.woff2)\)~', $b[2], $src )
				|| ! preg_match( '/unicode-range:\s*([^;]+);/', $b[2], $range ) ) {
				continue;
			}
			$range = trim( $range[1] );
			if ( '' === $name || ! preg_match( '/^U\+[0-9A-Fa-f?]+(-[0-9A-Fa-f]+)?(\s*,\s*U\+[0-9A-Fa-f?]+(-[0-9A-Fa-f]+)?)*$/', $range ) ) {
				continue;
			}
			$out[] = array(
				'name'  => $name,
				'src'   => esc_url_raw( $src[1] ),
				'range' => $range,
			);
		}
		return $out;
	}

	/**
	 * Remove a face's subset files (when the face is deleted, or its subsets replaced).
	 *
	 * @param int $post_id Post.
	 */
	public static function delete_subsets( $post_id ): void {
		if ( 'wp_font_face' !== get_post_type( (int) $post_id ) || ! function_exists( 'wp_get_font_dir' ) ) {
			return;
		}
		$base = trailingslashit( wp_get_font_dir()['basedir'] );
		foreach ( (array) get_post_meta( (int) $post_id, self::SUBSETS, true ) as $sub ) {
			$file = is_array( $sub ) ? (string) ( $sub['file'] ?? '' ) : '';
			if ( '' !== $file && ! str_contains( $file, '..' ) ) {
				wp_delete_file( $base . $file );
			}
		}
		delete_post_meta( (int) $post_id, self::SUBSETS );
	}

	/**
	 * Fonts copied before 1.4.3: add the subsets, six faces per run. A face is tried once;
	 * when Google cannot be reached, the whole file stays.
	 */
	public function subsets_batch(): void {
		if ( ! self::available() ) {
			return;
		}
		$faces = get_posts(
			array(
				'post_type'      => 'wp_font_face',
				'post_status'    => 'publish',
				'posts_per_page' => 6,
				'fields'         => 'ids',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- a few font faces.
				'meta_query'     => array(
					array(
						'key'     => self::SUBSETS,
						'compare' => 'NOT EXISTS',
					),
				),
			)
		);
		foreach ( $faces as $id ) {
			// Only faces copied from Google (with their file in the fonts folder).
			if ( ! get_post_meta( (int) $id, '_wp_font_face_file', true ) || ! $this->add_subsets( (int) $id ) ) {
				update_post_meta( (int) $id, self::SUBSETS, array() );
			}
		}
		if ( 6 === count( $faces ) ) {
			wp_schedule_single_event( time() + 30, 'midground_font_subsets' );
		}
	}

	/**
	 * A face's subsets with their addresses, when every file is there.
	 *
	 * @param int $face_id wp_font_face post.
	 * @return array[] [{name, range, url}]
	 */
	private static function subset_files( int $face_id ): array {
		$dir = wp_get_font_dir();
		$out = array();
		foreach ( (array) get_post_meta( $face_id, self::SUBSETS, true ) as $sub ) {
			$file = is_array( $sub ) ? (string) ( $sub['file'] ?? '' ) : '';
			if ( '' === $file || str_contains( $file, '..' ) || ! file_exists( trailingslashit( $dir['basedir'] ) . $file ) ) {
				return array();
			}
			$out[] = array(
				'name'  => (string) $sub['name'],
				'range' => preg_replace( '/[^0-9A-Fa-fU+?,\- ]/', '', (string) $sub['range'] ),
				'url'   => trailingslashit( $dir['baseurl'] ) . $file,
			);
		}
		return $out;
	}

	/**
	 * @font-face rules for the Font Library families (cached).
	 */
	public function face_css(): string {
		$css = get_transient( self::CSS_CACHE );
		if ( is_string( $css ) ) {
			return $css;
		}
		$css   = '';
		$index = array();
		if ( self::available() ) {
			$families = array();
			foreach ( $this->installed() as $f ) {
				$families[ $f['id'] ] = $f;
			}
			$faces = $families ? get_posts(
				array(
					'post_type'       => 'wp_font_face',
					'post_status'     => 'publish',
					'post_parent__in' => array_keys( $families ),
					'posts_per_page'  => 400,
				)
			) : array();
			foreach ( $faces as $face ) {
				$s   = json_decode( (string) $face->post_content, true );
				$src = is_array( $s['src'] ?? null ) ? reset( $s['src'] ) : ( $s['src'] ?? '' );
				if ( ! is_array( $s ) || ! is_string( $src ) || '' === $src || ! str_starts_with( $src, trailingslashit( wp_get_font_dir()['baseurl'] ) ) ) {
					continue;
				}
				$format = array(
					'woff2' => 'woff2',
					'woff'  => 'woff',
					'ttf'   => 'truetype',
					'otf'   => 'opentype',
				)[ strtolower( pathinfo( (string) wp_parse_url( $src, PHP_URL_PATH ), PATHINFO_EXTENSION ) ) ] ?? 'woff2';
				$name    = str_replace( array( '"', '\\', '<' ), '', (string) ( $s['fontFamily'] ?? $families[ $face->post_parent ]['name'] ) );
				$style   = 'italic' === ( $s['fontStyle'] ?? '' ) ? 'italic' : 'normal';
				$weight  = preg_replace( '/[^0-9 ]/', '', (string) ( $s['fontWeight'] ?? '400' ) );
				$rule    = '@font-face{font-family:"' . $name . '";font-style:' . $style . ';font-weight:' . $weight . ';font-display:swap;';
				$preload = $src;
				$subsets = self::subset_files( (int) $face->ID );
				if ( $subsets ) {
					foreach ( $subsets as $sub ) {
						$css .= $rule . 'src:url("' . esc_url( $sub['url'] ) . '") format("woff2");unicode-range:' . $sub['range'] . ';}';
					}
					// Latin is what most pages need first.
					$latin   = array_values( array_filter( $subsets, static fn( $sub ) => 'latin' === $sub['name'] ) );
					$preload = ( $latin ? $latin[0] : $subsets[0] )['url'];
				} else {
					$css .= $rule . 'src:url("' . esc_url( $src ) . '") format("' . $format . '");}';
				}
				$index[ strtolower( trim( $name ) ) ][] = array(
					'style'  => $style,
					'weight' => $weight,
					'src'    => esc_url_raw( $preload ),
				);
			}
		}
		set_transient( self::CSS_CACHE, $css, WEEK_IN_SECONDS );
		set_transient( self::INDEX_CACHE, $index, WEEK_IN_SECONDS );
		return $css;
	}

	/**
	 * REST routes.
	 */
	public function routes(): void {
		$can = static fn() => current_user_can( 'edit_theme_options' );
		register_rest_route(
			\Midground\Rest\Rest::NS,
			'/fonts/catalog',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => function ( WP_REST_Request $r ) {
					$result = $this->catalog( (string) $r['search'], (string) $r['category'], (int) $r['page'] );
					return is_wp_error( $result ) ? $result : rest_ensure_response( $result );
				},
				'permission_callback' => $can,
				'args'                => array(
					'search'   => array(
						'type'    => 'string',
						'default' => '',
					),
					'category' => array(
						'type'    => 'string',
						'default' => '',
					),
					'page'     => array(
						'type'    => 'integer',
						'default' => 1,
						'minimum' => 1,
					),
				),
			)
		);
		register_rest_route(
			\Midground\Rest\Rest::NS,
			'/fonts',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => function ( WP_REST_Request $r ) {
					$faces = array();
					foreach ( (array) $r['faces'] as $f ) {
						if ( is_array( $f ) ) {
							$faces[] = array(
								'weight' => (string) ( $f['weight'] ?? '' ),
								'style'  => (string) ( $f['style'] ?? '' ),
							);
						}
					}
					$result = $this->install( (string) $r['slug'], $faces );
					if ( is_wp_error( $result ) ) {
						return $result;
					}
					return rest_ensure_response(
						array(
							'family' => $result,
							'fonts'  => $this->choices(),
							'css'    => $this->face_css(),
						)
					);
				},
				'permission_callback' => $can,
				'args'                => array(
					'slug'  => array(
						'type'     => 'string',
						'required' => true,
					),
					'faces' => array(
						'type'    => 'array',
						'default' => array(),
					),
				),
			)
		);
		register_rest_route(
			\Midground\Rest\Rest::NS,
			'/fonts/(?P<id>\d+)',
			array(
				'methods'             => WP_REST_Server::DELETABLE,
				'callback'            => function ( WP_REST_Request $r ) {
					$id = (int) $r['id'];
					if ( get_post_type( $id ) !== 'wp_font_family' ) {
						return new WP_Error( 'midground_font_unknown', __( 'That font is not installed.', 'midground-builder' ), array( 'status' => 404 ) );
					}
					// WordPress removes the faces and their files with the family.
					wp_delete_post( $id, true );
					self::flush();
					return rest_ensure_response(
						array(
							'fonts' => $this->choices(),
							'css'   => $this->face_css(),
						)
					);
				},
				'permission_callback' => $can,
			)
		);
	}
}
