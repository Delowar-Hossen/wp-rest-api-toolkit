<?php
/**
 * Scheduled log retention cleanup.
 *
 * @package WPRAT
 */

namespace WPRAT;

use WPRAT\Modules\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Cron.
 */
final class Cron {

	public const HOOK = 'wprat_daily_cleanup';

	/**
	 * Register hook.
	 */
	public function register(): void {
		add_action( self::HOOK, array( __CLASS__, 'cleanup' ) );
		// Self-heal if the event went missing (e.g. after a migration).
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			self::schedule();
		}
	}

	/**
	 * Schedule the daily event.
	 */
	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::HOOK );
		}
	}

	/**
	 * Remove scheduled events.
	 */
	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::HOOK );
	}

	/**
	 * Delete records older than the retention window. Deletes in batches to avoid
	 * long table locks on large sites.
	 *
	 * @param int|null $days Override retention days.
	 * @return array<string,int> Rows deleted per table.
	 */
	public static function cleanup( $days = null ): array {
		global $wpdb;
		$days   = $days ? (int) $days : Settings::retention_days();
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) );
		$result = array();

		foreach ( array( 'logs', 'inspections', 'security', 'checks', 'deliveries' ) as $key ) {
			$table = Database::table( $key );
			$total = 0;
			do {
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
				$deleted = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created_at < %s LIMIT 5000", $cutoff ) );
				$total  += $deleted;
			} while ( 5000 === $deleted );
			$result[ $key ] = $total;
		}

		// Expire credentials whose expiry has passed.
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				'UPDATE ' . Database::table( 'credentials' ) . " SET status = 'expired', updated_at = %s WHERE status = 'active' AND expires_at IS NOT NULL AND expires_at < %s", // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				Database::now(),
				Database::now()
			)
		);

		// Remove JWT refresh tokens that expired or were revoked more than a day ago.
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				'DELETE FROM ' . Database::table( 'jwt' ) . ' WHERE expires_at < %s OR (revoked_at IS NOT NULL AND revoked_at < %s)', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				Database::now(),
				gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS )
			)
		);

		update_option(
			'wprat_last_cleanup',
			array(
				'time'    => time(),
				'deleted' => $result,
			),
			false
		);
		return $result;
	}
}
