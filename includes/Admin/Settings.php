<?php
/**
 * Plugin settings (Midground → Settings).
 *
 * @package Midground
 */

namespace Midground\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Settings storage and screen.
 */
final class Settings {

	public const OPTION = 'midground_settings';

	/**
	 * Defaults.
	 */
	public static function defaults(): array {
		/**
		 * Filter the default settings (an add-on adds its own).
		 *
		 * @param array $defaults Settings.
		 */
		return (array) apply_filters(
			'midground/settings_defaults',
			array(
				'post_types'          => array( 'page', 'post' ),
				'delete_on_uninstall' => false,
				'consent_mode'        => 'builtin',
				'consent_asked'       => false,
			)
		);
	}

	/**
	 * Current settings.
	 */
	public static function get(): array {
		$stored = get_option( self::OPTION, array() );
		return self::sanitize( is_array( $stored ) ? $stored : array() );
	}

	/**
	 * Sanitize settings.
	 *
	 * @param mixed $in Raw.
	 */
	public static function sanitize( $in ): array {
		$d   = self::defaults();
		$in  = is_array( $in ) ? $in : array();
		$out = $d;
		if ( isset( $in['post_types'] ) && is_array( $in['post_types'] ) ) {
			$out['post_types'] = array_values(
				array_filter(
					array_map( 'sanitize_key', $in['post_types'] ),
					static function ( $pt ) {
						$obj = get_post_type_object( $pt );
						return $obj && $obj->show_ui && ! in_array( $pt, array_merge( array( 'attachment', 'wp_block', 'wp_navigation' ), Admin::internal_types() ), true );
					}
				)
			);
		}
		$out['delete_on_uninstall'] = ! empty( $in['delete_on_uninstall'] );
		if ( isset( $in['consent_mode'] ) && in_array( $in['consent_mode'], \Midground\Frontend\Consent::MODES, true ) ) {
			$out['consent_mode'] = $in['consent_mode'];
		}
		$out['consent_asked'] = ! empty( $in['consent_asked'] ) || ( isset( $in['consent_mode'] ) && 'builtin' !== $in['consent_mode'] );
		/**
		 * Filter the sanitized settings (an add-on sanitizes its own).
		 *
		 * @param array $out Sanitized settings.
		 * @param array $in  Raw input.
		 */
		return (array) apply_filters( 'midground/sanitize_settings', $out, $in );
	}

	/**
	 * Register the setting.
	 */
	public static function register(): void {
		register_setting(
			'midground_settings',
			self::OPTION,
			array(
				'type'              => 'object',
				'sanitize_callback' => array( self::class, 'sanitize' ),
				'default'           => self::defaults(),
			)
		);
	}

	/**
	 * Render the settings screen.
	 */
	public static function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s     = self::get();
		$types = get_post_types( array( 'show_ui' => true ), 'objects' );
		?>
		<div class="wrap mg-admin">
			<h1><?php esc_html_e( 'Midground settings', 'midground-builder' ); ?></h1>
			<form method="post" action="options.php">
				<?php settings_fields( 'midground_settings' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Build these with Midground', 'midground-builder' ); ?></th>
						<td>
							<fieldset>
								<legend class="screen-reader-text"><?php esc_html_e( 'Content types', 'midground-builder' ); ?></legend>
								<?php
								foreach ( $types as $type ) :
									if ( in_array( $type->name, array_merge( array( 'attachment', 'wp_block', 'wp_navigation' ), Admin::internal_types() ), true ) ) {
										continue;
									}
									?>
									<label><input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[post_types][]" value="<?php echo esc_attr( $type->name ); ?>" <?php checked( in_array( $type->name, $s['post_types'], true ) ); ?>> <?php echo esc_html( $type->labels->name ); ?></label><br>
								<?php endforeach; ?>
							</fieldset>
							<p class="description"><?php esc_html_e( 'Templates can always be built with Midground.', 'midground-builder' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Videos from YouTube and Vimeo', 'midground-builder' ); ?></th>
						<td>
							<fieldset>
								<legend class="screen-reader-text"><?php esc_html_e( 'Consent for videos from other services', 'midground-builder' ); ?></legend>
								<?php
								$found   = \Midground\Frontend\Consent::detected();
								$choices = array(
									'builtin' => __( 'Ask with Midground’s own small notice before they load (recommended without a cookie plugin)', 'midground-builder' ),
									/* translators: %s: cookie plugin name(s) */
									'cmp'     => $found ? sprintf( __( 'Let %s ask for consent (marketing category)', 'midground-builder' ), implode( ', ', $found ) ) : __( 'Let a cookie plugin ask for consent (none found)', 'midground-builder' ),
									'off'     => __( 'Load without asking (only if your site handles consent another way)', 'midground-builder' ),
								);
								foreach ( $choices as $value => $label ) :
									?>
									<label><input type="radio" name="<?php echo esc_attr( self::OPTION ); ?>[consent_mode]" value="<?php echo esc_attr( $value ); ?>" <?php checked( $s['consent_mode'], $value ); ?> <?php disabled( 'cmp' === $value && ! $found ); ?>> <?php echo esc_html( $label ); ?></label><br>
								<?php endforeach; ?>
								<input type="hidden" name="<?php echo esc_attr( self::OPTION ); ?>[consent_asked]" value="1">
							</fieldset>
							<p class="description"><?php esc_html_e( 'Videos from your media library, and links to video files, need no consent. A link to #mg-consent (for example in your privacy policy) lets visitors change their answer.', 'midground-builder' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row" colspan="2"><h2 class="mg-settings-h"><?php esc_html_e( 'Your own API keys', 'midground-builder' ); ?></h2>
							<p class="description"><?php esc_html_e( 'Some features use services that need a key from your own account. Midground has no keys of its own and sends nothing anywhere until you add yours.', 'midground-builder' ); ?></p></th>
					</tr>
					<?php Keys::render_rows(); ?>
					<?php
					/**
					 * More rows in Midground's settings table (Midground Pro adds its own).
					 *
					 * @param array $s Current settings.
					 */
					do_action( 'midground/settings_rows', $s );
					?>
					<tr>
						<th scope="row"><?php esc_html_e( 'When the plugin is deleted', 'midground-builder' ); ?></th>
						<td>
							<label><input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[delete_on_uninstall]" value="1" <?php checked( $s['delete_on_uninstall'] ); ?>> <?php esc_html_e( 'Also delete Midground settings and templates', 'midground-builder' ); ?></label>
							<p class="description"><?php esc_html_e( 'Pages and posts are never deleted. Their content stays as normal HTML. Deactivating the plugin never deletes anything.', 'midground-builder' ); ?></p>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
			<?php
			/**
			 * Below Midground's settings (Midground Pro shows its licence here).
			 */
			do_action( 'midground/settings_after' );
			?>
		</div>
		<?php
	}
}
