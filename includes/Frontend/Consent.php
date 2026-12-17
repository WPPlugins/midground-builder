<?php
/**
 * Consent for media from other services (YouTube and Vimeo videos).
 *
 * By default Midground shows its own small notice before such media loads. When
 * a cookie plugin is active, the administrator is offered to let that plugin
 * decide instead (through the WP Consent API or the plugin's own script API).
 *
 * @package Midground
 */

namespace Midground\Frontend;

use Midground\Admin\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Consent service.
 */
final class Consent {

	/** Midground's own notice | the site's cookie plugin decides | load without asking. */
	public const MODES = array( 'builtin', 'cmp', 'off' );

	/**
	 * Hooks.
	 */
	public function hooks(): void {
		// Midground follows the WP Consent API when a cookie plugin provides it.
		add_filter( 'wp_consent_api_registered_' . plugin_basename( MIDGROUND_FILE ), '__return_true' );
		add_action( 'admin_notices', array( $this, 'cooperation_notice' ) );
		add_action( 'admin_post_midground_consent_mode', array( $this, 'handle_choice' ) );
	}

	/**
	 * Cookie plugins Midground can work with, when active.
	 *
	 * @return array<string, string> slug => name.
	 */
	public static function detected(): array {
		$found = array();
		if ( defined( 'cmplz_version' ) || class_exists( 'COMPLIANZ' ) ) {
			$found['complianz'] = 'Complianz';
		}
		if ( defined( 'CKY_APP_VERSION' ) || defined( 'CLI_VERSION' ) || class_exists( 'Cookie_Law_Info' ) ) {
			$found['cookieyes'] = 'CookieYes';
		}
		if ( defined( 'COOKIEBOT_PLUGIN_VERSION' ) || class_exists( 'cybot\\cookiebot\\Cookiebot_WP' ) || class_exists( 'Cookiebot_WP' ) ) {
			$found['cookiebot'] = 'Cookiebot';
		}
		if ( defined( 'BORLABS_COOKIE_VERSION' ) ) {
			$found['borlabs'] = 'Borlabs Cookie';
		}
		if ( defined( 'RCB_VERSION' ) ) {
			$found['real-cookie-banner'] = 'Real Cookie Banner';
		}
		if ( ! $found && ( function_exists( 'wp_has_consent' ) || class_exists( 'WP_CONSENT_API' ) ) ) {
			$found['wp-consent-api'] = __( 'a cookie plugin (WP Consent API)', 'midground-builder' );
		}
		/**
		 * Filter the cookie plugins Midground offers to work with.
		 *
		 * @param array<string, string> $found slug => name.
		 */
		return (array) apply_filters( 'midground/consent_plugins', $found );
	}

	/**
	 * Current mode.
	 */
	public static function mode(): string {
		$mode = Settings::get()['consent_mode'];
		// The chosen cookie plugin was removed: fall back to Midground's own notice.
		if ( 'cmp' === $mode && ! self::detected() ) {
			return 'builtin';
		}
		return $mode;
	}

	/**
	 * Settings for the runtime script.
	 *
	 * @param bool $canvas In the editor preview (media always loads there).
	 */
	public static function runtime_config( bool $canvas = false ): array {
		return array(
			'mode'     => $canvas ? 'off' : self::mode(),
			'category' => 'marketing',
			'privacy'  => (string) get_privacy_policy_url(),
			'text'     => array(
				'label'   => __( 'Videos from other services', 'midground-builder' ),
				/* translators: %s: service names, e.g. "YouTube, Vimeo" */
				'message' => __( 'This page shows videos from %s. They load only if you allow it, because the service may set cookies and sees your IP address.', 'midground-builder' ),
				'allow'   => __( 'Allow videos', 'midground-builder' ),
				'deny'    => __( 'Not now', 'midground-builder' ),
				'privacy' => __( 'Privacy policy', 'midground-builder' ),
			),
		);
	}

	/**
	 * Offer to let the site's cookie plugin decide (once, until answered).
	 */
	public function cooperation_notice(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$found = self::detected();
		$s     = Settings::get();
		if ( ! $found || 'builtin' !== $s['consent_mode'] || ! empty( $s['consent_asked'] ) ) {
			return;
		}
		$name = reset( $found );
		$url  = static fn( string $mode ) => wp_nonce_url( admin_url( 'admin-post.php?action=midground_consent_mode&mode=' . $mode ), 'midground_consent_mode' );
		?>
		<div class="notice notice-info mg-consent-notice">
			<p>
				<strong><?php esc_html_e( 'Midground and your cookie plugin', 'midground-builder' ); ?></strong><br>
				<?php
				echo esc_html(
					sprintf(
						/* translators: %s: cookie plugin name */
						__( 'Midground found %s. YouTube and Vimeo videos can wait for consent given there, instead of Midground showing its own small notice. Visitors then answer only once.', 'midground-builder' ),
						$name
					)
				);
				?>
			</p>
			<p>
				<a class="button button-primary" href="<?php echo esc_url( $url( 'cmp' ) ); ?>">
					<?php
					/* translators: %s: cookie plugin name */
					echo esc_html( sprintf( __( 'Let %s ask for consent', 'midground-builder' ), $name ) );
					?>
				</a>
				<a class="button" href="<?php echo esc_url( $url( 'builtin' ) ); ?>"><?php esc_html_e( 'Keep Midground’s own notice', 'midground-builder' ); ?></a>
			</p>
		</div>
		<?php
	}

	/**
	 * Store the answer from the notice.
	 */
	public function handle_choice(): void {
		check_admin_referer( 'midground_consent_mode' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to change these settings.', 'midground-builder' ), 403 );
		}
		$mode                  = isset( $_GET['mode'] ) && 'cmp' === $_GET['mode'] ? 'cmp' : 'builtin';
		$s                     = Settings::get();
		$s['consent_mode']     = $mode;
		$s['consent_asked']    = true;
		update_option( Settings::OPTION, $s );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}
}
