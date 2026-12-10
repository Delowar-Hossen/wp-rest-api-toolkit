<?php
/**
 * Uninstall routine. Data is only deleted when the administrator enabled
 * "Delete all toolkit data when the plugin is uninstalled" in Settings.
 *
 * @package WPRAT
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
defined( 'ABSPATH' ) || exit;

/**
 * Remove data for the current site if the site opted in.
 */
function wprat_uninstall_site() {
	global $wpdb;
	$settings = get_option( 'wprat_settings', array() );
	foreach ( array( 'wprat_daily_cleanup', 'wprat_alerts_check', 'wprat_weekly_summary', 'wprat_run_monitors', 'wprat_take_snapshot', 'wprat_deliver_webhook' ) as $hook ) {
		wp_unschedule_hook( $hook );
	}
	if ( empty( $settings['delete_data_on_uninstall'] ) ) {
		return;
	}
	foreach ( array( 'wprat_api_logs', 'wprat_credentials', 'wprat_saved_requests', 'wprat_inspections', 'wprat_security_events', 'wprat_jwt_tokens', 'wprat_monitors', 'wprat_monitor_checks', 'wprat_route_snapshots', 'wprat_webhooks', 'wprat_webhook_deliveries', 'wprat_custom_endpoints' ) as $table ) {
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}{$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange
	}
	foreach ( array( 'wprat_settings', 'wprat_db_version', 'wprat_activated_at', 'wprat_last_cleanup', 'wprat_access', 'wprat_rate_limits', 'wprat_headless', 'wprat_jwt', 'wprat_jwt_secret', 'wprat_alerts', 'wprat_health_last', 'wprat_onboarded', 'wprat_cache', 'wprat_cache_version', 'wprat_webhooks_active' ) as $option ) {
		delete_option( $option );
	}
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_wprat\\_%' OR option_name LIKE '\\_transient\\_timeout\\_wprat\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	foreach ( array( 'wprat_request_history', 'wprat_jwt_version', 'wprat_success_count', 'wprat_review_dismissed', 'wprat_notice_dismissed' ) as $meta_key ) {
		delete_metadata( 'user', 0, $meta_key, '', true );
	}
	foreach ( wp_roles()->role_objects as $role ) {
		$role->remove_cap( 'wprat_manage' );
	}
}

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $wprat_site_id ) {
		switch_to_blog( (int) $wprat_site_id );
		wprat_uninstall_site();
		restore_current_blog();
	}
} else {
	wprat_uninstall_site();
}
