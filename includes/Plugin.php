<?php
/**
 * Plugin service container and bootstrap.
 *
 * @package Midground
 */

namespace Midground;

defined( 'ABSPATH' ) || exit;

/**
 * Holds the shared services. Everything else is wired through WordPress hooks.
 */
final class Plugin {

	/**
	 * Service instances, keyed by id.
	 *
	 * @var array<string, object>
	 */
	private static array $services = array();

	/**
	 * Whether boot() has run.
	 *
	 * @var bool
	 */
	private static bool $booted = false;

	/**
	 * Boot the plugin (plugins_loaded).
	 */
	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		self::$services['elements']   = new Elements\Registry();
		self::$services['recipes']    = new Effects\Recipes();
		self::$services['globals']    = new Style\Globals();
		self::$services['fonts']      = new Style\Font_Library();
		self::$services['dynamic']    = new Render\Dynamic();
		self::$services['storage']    = new Model\Storage();
		self::$services['renderer']   = new Render\Renderer();
		self::$services['templates']  = new Templates\Templates();
		self::$services['frontend']   = new Frontend\Frontend();
		self::$services['embed']      = new Frontend\Embed();
		self::$services['consent']    = new Frontend\Consent();
		self::$services['seo']        = new Frontend\Seo();
		self::$services['rest']       = new Rest\Rest();
		self::$services['admin']      = new Admin\Admin();
		self::$services['editor']     = new Admin\Editor_Page();
		self::$services['importer']   = new Import\Importer();
		self::$services['legacy']     = new Core\Migrate_Legacy();
		self::$services['prefix']     = new Core\Migrate_Prefix();
		self::$services['geocode']    = new Media\Geocode();
		self::$services['integrations'] = new Integrations\Plugins();
		self::$services['themes']       = new Integrations\Themes();
		self::$services['library']    = new Library\Library();

		foreach ( self::$services as $service ) {
			if ( method_exists( $service, 'hooks' ) ) {
				$service->hooks();
			}
		}

		add_action( 'init', array( self::class, 'maybe_upgrade' ), 1 );
		add_action( 'midground_refresh_static', array( self::class, 'refresh_static_batch' ) );

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'midground', Cli\Command::class );
			\WP_CLI::add_command( 'midground doc', Cli\Doc::class );
		}

		/**
		 * Fires when Midground has booted. Extensions register elements, recipes
		 * and dynamic sources on the `midground/register_*` actions that follow.
		 */
		do_action( 'midground/booted' );
	}

	/**
	 * Get a service.
	 *
	 * @param string $id Service id.
	 * @return object
	 */
	public static function get( string $id ): object {
		if ( ! isset( self::$services[ $id ] ) ) {
			throw new \InvalidArgumentException( 'Unknown Midground service: ' . esc_html( $id ) );
		}
		return self::$services[ $id ];
	}

	/**
	 * Add a service after boot (Midground Pro adds its own on `midground/booted`).
	 *
	 * @param string $id      Service id.
	 * @param object $service Service; its hooks() runs at once.
	 */
	public static function add( string $id, object $service ): void {
		self::$services[ $id ] = $service;
		if ( method_exists( $service, 'hooks' ) ) {
			$service->hooks();
		}
	}

	/**
	 * Whether a service exists (some come with Midground Pro).
	 *
	 * @param string $id Service id.
	 */
	public static function has( string $id ): bool {
		return isset( self::$services[ $id ] );
	}

	/**
	 * Whether Midground Pro is active.
	 */
	public static function pro(): bool {
		return defined( 'MIDGROUND_PRO_VERSION' );
	}

	/**
	 * Element registry.
	 */
	public static function elements(): Elements\Registry {
		return self::get( 'elements' );
	}

	/**
	 * Effect recipes.
	 */
	public static function recipes(): Effects\Recipes {
		return self::get( 'recipes' );
	}

	/**
	 * Global design values.
	 */
	public static function globals(): Style\Globals {
		return self::get( 'globals' );
	}

	/**
	 * Document storage.
	 */
	public static function storage(): Model\Storage {
		return self::get( 'storage' );
	}

	/**
	 * Renderer.
	 */
	public static function renderer(): Render\Renderer {
		return self::get( 'renderer' );
	}

	/**
	 * Dynamic data sources.
	 */
	public static function dynamic(): Render\Dynamic {
		return self::get( 'dynamic' );
	}

	/**
	 * Templates.
	 */
	public static function templates(): Templates\Templates {
		return self::get( 'templates' );
	}

	/**
	 * Run version upgrades once per version change.
	 */
	public static function maybe_upgrade(): void {
		$installed = get_option( 'midground_version' );
		if ( MIDGROUND_VERSION === $installed ) {
			return;
		}
		// Generated CSS depends on the plugin version; mark caches stale.
		update_option( 'midground_css_generation', (int) get_option( 'midground_css_generation', 0 ) + 1, true );
		update_option( 'midground_version', MIDGROUND_VERSION, true );
		// Static copies in post content follow the renderer of this version (refreshed in the background).
		if ( $installed && ! wp_next_scheduled( 'midground_refresh_static', array( 0 ) ) ) {
			wp_schedule_single_event( time() + 30, 'midground_refresh_static', array( 0 ) );
		}
		/**
		 * Fires after the plugin has been updated to a new version.
		 *
		 * @param string|false $installed Previously installed version.
		 */
		do_action( 'midground/upgraded', $installed );
	}

	/**
	 * Refresh the static copies of Midground content, 20 posts per cron run.
	 *
	 * @param int $after Continue after this post id.
	 */
	public static function refresh_static_batch( $after = 0 ): void {
		$ids = self::storage()->enabled_ids( (int) $after, 20 );
		foreach ( $ids as $id ) {
			self::storage()->refresh( $id );
		}
		if ( count( $ids ) === 20 ) {
			wp_schedule_single_event( time() + 5, 'midground_refresh_static', array( (int) end( $ids ) ) );
		}
	}

	/**
	 * Activation: register post types so rewrite rules include them. No content is created.
	 */
	public static function activate(): void {
		self::boot();
		Templates\Templates::register_post_type();
		flush_rewrite_rules( false );
		if ( false === get_option( 'midground_settings' ) ) {
			add_option( 'midground_settings', Admin\Settings::defaults() );
		}
	}

	/**
	 * Deactivation: never removes content. Only flushes rewrite rules.
	 */
	public static function deactivate(): void {
		flush_rewrite_rules( false );
	}
}
