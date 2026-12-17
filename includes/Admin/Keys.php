<?php
/**
 * The site owner's own API keys for other services (Midground → Settings).
 *
 * Midground ships with no keys of its own. Features that need one (Google Maps
 * today; reviews from Google, and the AI assistant, use the same
 * place) stay off until the owner adds theirs. Keys are never sent to the
 * editor; the editor only learns whether a key is set.
 *
 * @package Midground
 */

namespace Midground\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Keys storage.
 */
final class Keys {

	public const OPTION = 'midground_keys';

	/**
	 * Known keys: name => label and help.
	 */
	public static function fields(): array {
		/**
		 * Keys for other services (Midground Pro adds the AI assistant's).
		 *
		 * @param array $fields name => label and help.
		 */
		return apply_filters( 'midground/key_fields', array(
			'google_maps' => array(
				'label' => __( 'Google Maps (Maps Embed API)', 'midground-builder' ),
				'help'  => __( 'Used by the Map element when Google Maps is chosen. The key is visible in the page, as with every Google map: restrict it to your domain and to the Maps Embed API in the Google Cloud console.', 'midground-builder' ),
			),
			'google_places' => array(
				'label' => __( 'Google reviews (Places API)', 'midground-builder' ),
				'help'  => __( 'Used by the Reviews element to show your rating and latest reviews from Google. Used only by your server; restrict the key to the Places API (New). Google gives up to five reviews.', 'midground-builder' ),
			),
		) );
	}

	/**
	 * A key, or '' when not set.
	 *
	 * @param string $name Key name.
	 */
	public static function get( string $name ): string {
		$all = get_option( self::OPTION, array() );
		return is_array( $all ) && isset( $all[ $name ] ) ? (string) $all[ $name ] : '';
	}

	/**
	 * Which keys are set (for the editor).
	 */
	public static function status(): array {
		$out = array();
		foreach ( array_keys( self::fields() ) as $name ) {
			$out[ $name ] = '' !== self::get( $name );
		}
		return $out;
	}

	/**
	 * Save from the settings form: an empty field keeps the stored key; the
	 * "remove" box deletes it.
	 *
	 * @param mixed $in Posted values.
	 */
	public static function sanitize( $in ): array {
		$in  = is_array( $in ) ? $in : array();
		$old = get_option( self::OPTION, array() );
		$old = is_array( $old ) ? $old : array();
		$out = array();
		foreach ( array_keys( self::fields() ) as $name ) {
			$value = isset( $in[ $name ] ) ? trim( (string) $in[ $name ] ) : '';
			if ( ! empty( $in[ $name . '_remove' ] ) ) {
				continue;
			}
			if ( '' === $value ) {
				if ( isset( $old[ $name ] ) ) {
					$out[ $name ] = $old[ $name ];
				}
				continue;
			}
			// Keys are short tokens of letters, digits and a few signs.
			if ( preg_match( '/^[A-Za-z0-9_\-.:]{8,200}$/', $value ) ) {
				$out[ $name ] = $value;
			} elseif ( isset( $old[ $name ] ) ) {
				$out[ $name ] = $old[ $name ];
				add_settings_error( self::OPTION, 'midground_key_' . $name, __( 'That does not look like an API key; the previous key was kept.', 'midground-builder' ) );
			}
		}
		return $out;
	}

	/**
	 * Register the option (the Midground settings screen saves it).
	 */
	public static function register(): void {
		register_setting(
			'midground_settings',
			self::OPTION,
			array(
				'type'              => 'object',
				'sanitize_callback' => array( self::class, 'sanitize' ),
				'default'           => array(),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Rows for the settings form.
	 */
	public static function render_rows(): void {
		foreach ( self::fields() as $name => $field ) {
			$set = '' !== self::get( $name );
			?>
			<tr>
				<th scope="row"><label for="mg-key-<?php echo esc_attr( $name ); ?>"><?php echo esc_html( $field['label'] ); ?></label></th>
				<td>
					<input id="mg-key-<?php echo esc_attr( $name ); ?>" type="password" autocomplete="off" class="regular-text code" name="<?php echo esc_attr( self::OPTION . '[' . $name . ']' ); ?>" value="" placeholder="<?php echo esc_attr( $set ? __( 'Saved – type a new key to replace it', 'midground-builder' ) : __( 'Not set', 'midground-builder' ) ); ?>">
					<?php if ( $set ) : ?>
						<label><input type="checkbox" name="<?php echo esc_attr( self::OPTION . '[' . $name . '_remove]' ); ?>" value="1"> <?php esc_html_e( 'Remove', 'midground-builder' ); ?></label>
					<?php endif; ?>
					<p class="description"><?php echo esc_html( $field['help'] ); ?></p>
				</td>
			</tr>
			<?php
		}
	}
}
