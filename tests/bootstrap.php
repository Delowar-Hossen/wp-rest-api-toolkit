<?php
/**
 * PHPUnit bootstrap: loads the WordPress test framework (wp-phpunit) and the plugin.
 *
 * Environment:
 *  WP_PHPUNIT__DIR           Path to wp-phpunit (set automatically by its Composer package).
 *  WP_PHPUNIT__TESTS_CONFIG  Path to a wp-tests-config.php (DB credentials for a THROWAWAY database).
 *  WPRAT_VENDOR              Optional path to a vendor directory (defaults to ./vendor).
 *
 * @package WPRAT
 */

$wprat_vendor = getenv( 'WPRAT_VENDOR' ) ? getenv( 'WPRAT_VENDOR' ) : dirname( __DIR__ ) . '/vendor';
require_once $wprat_vendor . '/autoload.php';

$wprat_tests_dir = getenv( 'WP_PHPUNIT__DIR' ) ? getenv( 'WP_PHPUNIT__DIR' ) : $wprat_vendor . '/wp-phpunit/wp-phpunit';
if ( ! file_exists( $wprat_tests_dir . '/includes/functions.php' ) ) {
	echo "Could not find the WordPress test library in {$wprat_tests_dir}. Run composer install.\n"; // phpcs:ignore WordPress.Security.EscapeOutput
	exit( 1 );
}
define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', $wprat_vendor . '/yoast/phpunit-polyfills' );

require_once $wprat_tests_dir . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	static function () {
		require dirname( __DIR__ ) . '/wp-rest-api-toolkit.php';
	}
);

require $wprat_tests_dir . '/includes/bootstrap.php';

// Create real (non-temporary) tables once, before test transactions start.
\WPRAT\Activator::activate_site();

require_once __DIR__ . '/class-wprat-testcase.php';
