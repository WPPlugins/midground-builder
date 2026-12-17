<?php
/**
 * Plugin Name:       Midground Builder
 * Description:       Visual page builder with parallax, scroll-driven motion and a header and footer for the whole site. Content stays yours: it is stored as a versioned document and a readable HTML snapshot.
 * Version:           1.4.3
 * Requires at least: 6.6
 * Requires PHP:      8.1
 * Author:            Midground
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       midground-builder
 *
 * @package Midground
 */

defined( 'ABSPATH' ) || exit;

define( 'MIDGROUND_VERSION', '1.4.3' );
define( 'MIDGROUND_SCHEMA_VERSION', 2 );
define( 'MIDGROUND_FILE', __FILE__ );
define( 'MIDGROUND_DIR', plugin_dir_path( __FILE__ ) );
define( 'MIDGROUND_URL', plugin_dir_url( __FILE__ ) );

if ( version_compare( PHP_VERSION, '8.1', '<' ) ) {
	add_action(
		'admin_notices',
		static function () {
			echo '<div class="notice notice-error"><p>';
			echo esc_html__( 'Midground Builder requires PHP 8.1 or newer. The plugin is not running.', 'midground-builder' );
			echo '</p></div>';
		}
	);
	return;
}

require_once MIDGROUND_DIR . 'includes/autoload.php';
require_once MIDGROUND_DIR . 'includes/functions.php';

register_activation_hook( __FILE__, array( \Midground\Plugin::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \Midground\Plugin::class, 'deactivate' ) );

add_action( 'plugins_loaded', array( \Midground\Plugin::class, 'boot' ), 5 );
