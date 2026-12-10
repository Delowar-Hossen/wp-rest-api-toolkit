<?php
/**
 * Plugin Name:       WP REST API Toolkit
 * Plugin URI:        https://github.com/wp-rest-api-toolkit/wp-rest-api-toolkit
 * Description:       Explore, test, authenticate, inspect, log and monitor the WordPress REST API from inside wp-admin.
 * Version:           1.1.0
 * Requires at least: 6.2
 * Requires PHP:      8.1
 * Author:            WP REST API Toolkit Contributors
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       wp-rest-api-toolkit
 * Domain Path:       /languages
 * Network:           false
 *
 * @package WPRAT
 */

defined( 'ABSPATH' ) || exit;

if ( defined( 'WPRAT_VERSION' ) ) {
	return; // Another copy is already loaded.
}

define( 'WPRAT_VERSION', '1.1.0' );
define( 'WPRAT_DB_VERSION', '1.1.0' );
define( 'WPRAT_FILE', __FILE__ );
define( 'WPRAT_DIR', plugin_dir_path( __FILE__ ) );
define( 'WPRAT_URL', plugin_dir_url( __FILE__ ) );
define( 'WPRAT_BASENAME', plugin_basename( __FILE__ ) );
define( 'WPRAT_MIN_PHP', '8.1' );

if ( version_compare( PHP_VERSION, WPRAT_MIN_PHP, '<' ) ) {
	add_action(
		'admin_notices',
		static function () {
			echo '<div class="notice notice-error"><p>' . esc_html(
				sprintf(
					/* translators: 1: required PHP version, 2: current PHP version. */
					__( 'WP REST API Toolkit requires PHP %1$s or newer. You are running %2$s.', 'wp-rest-api-toolkit' ),
					WPRAT_MIN_PHP,
					PHP_VERSION
				)
			) . '</p></div>';
		}
	);
	return;
}

require_once WPRAT_DIR . 'includes/class-autoloader.php';
\WPRAT\Autoloader::register();

register_activation_hook( __FILE__, array( '\WPRAT\Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( '\WPRAT\Deactivator', 'deactivate' ) );

add_action( 'plugins_loaded', array( '\WPRAT\Plugin', 'instance' ) );
