<?php
/**
 * Migration 1.1.0 (file 1-1-0.php): new tables and columns are added by dbDelta() in
 * Migration::upgrade(). This step seeds defaults for the new features and takes the
 * first route snapshot for the API change detector.
 *
 * @package WPRAT
 */

defined( 'ABSPATH' ) || exit;

return static function (): void {
	// Existing settings keep their values; new keys get defaults through Settings::all().
	\WPRAT\Modules\Settings::flush();
	// Schedule the first route snapshot (needs a request where routes are registered).
	if ( ! wp_next_scheduled( 'wprat_take_snapshot' ) ) {
		wp_schedule_single_event( time() + 30, 'wprat_take_snapshot', array( 'Initial snapshot' ) );
	}
};
