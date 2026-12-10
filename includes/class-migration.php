<?php
/**
 * Schema version management and incremental migrations.
 *
 * @package WPRAT
 */

namespace WPRAT;

defined( 'ABSPATH' ) || exit;

/**
 * Migration manager.
 *
 * Each migration lives in database/migrations/{version with dashes}.php (1-2-0.php = 1.2.0)
 * and returns a callable.
 * dbDelta() always runs first so new columns/indexes are added non-destructively.
 */
final class Migration {

	public const OPTION = 'wprat_db_version';

	/**
	 * Run upgrades if the stored schema version is behind.
	 */
	public static function maybe_upgrade(): void {
		$installed = (string) get_option( self::OPTION, '0' );
		if ( version_compare( $installed, WPRAT_DB_VERSION, '>=' ) ) {
			return;
		}
		self::upgrade( $installed );
	}

	/**
	 * Perform the upgrade.
	 *
	 * @param string $from Installed version.
	 */
	public static function upgrade( string $from ): void {
		// Simple lock so concurrent requests don't run migrations twice.
		if ( get_transient( 'wprat_migrating' ) ) {
			return;
		}
		set_transient( 'wprat_migrating', 1, MINUTE_IN_SECONDS );

		Database::install();

		foreach ( self::pending( $from ) as $version => $file ) {
			$callback = include $file;
			if ( is_callable( $callback ) ) {
				$callback();
			}
			update_option( self::OPTION, $version, false );
		}

		update_option( self::OPTION, WPRAT_DB_VERSION, false );
		delete_transient( 'wprat_migrating' );

		/**
		 * Fires after the plugin schema has been upgraded.
		 *
		 * @param string $from Previous version.
		 * @param string $to   New version.
		 */
		do_action( 'wprat_schema_upgraded', $from, WPRAT_DB_VERSION );
	}

	/**
	 * Migration files newer than $from, sorted by version.
	 *
	 * @param string $from Installed version.
	 * @return array<string,string> version => file
	 */
	public static function pending( string $from ): array {
		$files = glob( WPRAT_DIR . 'database/migrations/*.php' );
		$files = is_array( $files ) ? $files : array();
		$out   = array();
		foreach ( $files as $file ) {
			$version = str_replace( '-', '.', basename( $file, '.php' ) );
			if ( version_compare( $version, $from, '>' ) && version_compare( $version, WPRAT_DB_VERSION, '<=' ) ) {
				$out[ $version ] = $file;
			}
		}
		uksort( $out, 'version_compare' );
		return $out;
	}
}
