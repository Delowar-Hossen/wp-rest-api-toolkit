<?php
/**
 * Activation routine (single site and multisite network activation).
 *
 * @package WPRAT
 */

namespace WPRAT;

defined( 'ABSPATH' ) || exit;

/**
 * Activator.
 */
final class Activator {

	/**
	 * Activation hook.
	 *
	 * @param bool $network_wide Network activation flag.
	 */
	public static function activate( $network_wide = false ): void {
		if ( is_multisite() && $network_wide ) {
			$site_ids = get_sites(
				array(
					'fields' => 'ids',
					'number' => 0,
				)
			);
			foreach ( $site_ids as $site_id ) {
				switch_to_blog( (int) $site_id );
				self::activate_site();
				restore_current_blog();
			}
			return;
		}
		self::activate_site();
	}

	/**
	 * Install for one site.
	 */
	public static function activate_site(): void {
		delete_transient( 'wprat_migrating' );
		Migration::upgrade( (string) get_option( Migration::OPTION, '0' ) );
		Capabilities::add();
		Cron::schedule();
		update_option( 'wprat_activated_at', time(), false );
	}

	/**
	 * Multisite: a new site was created while the plugin is network-active.
	 *
	 * @param \WP_Site $site New site.
	 */
	public static function on_new_site( $site ): void {
		if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( ! is_plugin_active_for_network( WPRAT_BASENAME ) ) {
			return;
		}
		switch_to_blog( (int) $site->blog_id );
		self::activate_site();
		restore_current_blog();
	}
}
