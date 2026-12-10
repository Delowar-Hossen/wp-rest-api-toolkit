<?php
/**
 * Main plugin orchestrator.
 *
 * @package WPRAT
 */

namespace WPRAT;

use WPRAT\Modules\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Boots every component once.
 */
final class Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static ?Plugin $instance = null;

	/**
	 * Get the instance.
	 */
	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->boot();
		}
		return self::$instance;
	}

	/**
	 * Wire up hooks.
	 */
	private function boot(): void {
		load_plugin_textdomain( 'wp-rest-api-toolkit', false, dirname( WPRAT_BASENAME ) . '/languages' );

		// Run pending schema migrations (cheap option check on every load).
		Migration::maybe_upgrade();

		// Multisite: install tables for newly created sites when network active.
		add_action( 'wp_initialize_site', array( Activator::class, 'on_new_site' ), 20 );
		add_filter( 'wpmu_drop_tables', array( Database::class, 'drop_tables_for_site' ) );

		// Runtime components (front + REST).
		( new Logger() )->register();
		( new Modules\Auth_Manager() )->register();
		( new Rest_Api() )->register();
		( new Cron() )->register();
		( new Modules\Access_Control() )->register();
		( new Modules\Headless() )->register();
		( new Modules\Jwt() )->register();
		( new Modules\Health() )->register();
		( new Modules\Onboarding() )->register();
		( new Modules\Alerts() )->register();
		( new Modules\Monitors() )->register();
		( new Modules\Cache() )->register();
		( new Modules\Change_Detector() )->register();
		( new Modules\Webhooks() )->register();
		( new Modules\Endpoint_Builder() )->register();

		if ( is_admin() ) {
			( new Admin\Admin() )->register();
		}

		if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( '\WP_CLI' ) ) {
			CLI\Commands::register();
		}

		add_filter( 'plugin_action_links_' . WPRAT_BASENAME, array( $this, 'action_links' ) );
	}

	/**
	 * Add a Settings link on the plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public function action_links( array $links ): array {
		if ( current_user_can( Capabilities::CAP ) ) {
			array_unshift(
				$links,
				sprintf(
					'<a href="%s">%s</a>',
					esc_url( admin_url( 'admin.php?page=wprat-dashboard' ) ),
					esc_html__( 'Dashboard', 'wp-rest-api-toolkit' )
				)
			);
		}
		return $links;
	}

	/**
	 * Convenience accessor for settings.
	 *
	 * @param string $key Setting key.
	 * @return mixed
	 */
	public static function setting( string $key ) {
		return Settings::get( $key );
	}
}
