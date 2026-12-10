<?php
/**
 * PSR-4 style autoloader that follows WordPress file naming (class-*.php).
 *
 * WPRAT\Modules\Request_Tester => includes/Modules/class-request-tester.php
 *
 * @package WPRAT
 */

namespace WPRAT;

defined( 'ABSPATH' ) || exit;

/**
 * Autoloader.
 */
final class Autoloader {

	/**
	 * Register the autoloader.
	 */
	public static function register(): void {
		spl_autoload_register( array( __CLASS__, 'load' ) );
	}

	/**
	 * Load a class file.
	 *
	 * @param string $class_name Fully-qualified class name.
	 */
	public static function load( string $class_name ): void {
		if ( 0 !== strpos( $class_name, __NAMESPACE__ . '\\' ) ) {
			return;
		}
		$relative = substr( $class_name, strlen( __NAMESPACE__ ) + 1 );
		$parts    = explode( '\\', $relative );
		$class    = array_pop( $parts );
		$file     = 'class-' . strtolower( str_replace( '_', '-', $class ) ) . '.php';
		$path     = WPRAT_DIR . 'includes/' . ( $parts ? implode( '/', $parts ) . '/' : '' ) . $file;

		if ( is_readable( $path ) ) {
			require_once $path;
		}
	}
}
