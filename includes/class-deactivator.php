<?php
/**
 * Deactivation: stop scheduled jobs. Never deletes user data.
 *
 * @package WPRAT
 */

namespace WPRAT;

defined( 'ABSPATH' ) || exit;

/**
 * Deactivator.
 */
final class Deactivator {

	/**
	 * Deactivation hook.
	 *
	 * @param bool $network_wide Network flag.
	 */
	public static function deactivate( $network_wide = false ): void {
		if ( is_multisite() && $network_wide ) {
			foreach ( get_sites(
				array(
					'fields' => 'ids',
					'number' => 0,
				)
			) as $site_id ) {
				switch_to_blog( (int) $site_id );
				self::unschedule_all();
				restore_current_blog();
			}
			return;
		}
		self::unschedule_all();
	}

	/**
	 * Clear every scheduled event of the toolkit (data is kept).
	 */
	private static function unschedule_all(): void {
		Cron::unschedule();
		Modules\Alerts::unschedule();
		foreach ( array( Modules\Monitors::HOOK, Modules\Change_Detector::HOOK, Modules\Webhooks::HOOK ) as $hook ) {
			wp_unschedule_hook( $hook );
		}
	}
}
