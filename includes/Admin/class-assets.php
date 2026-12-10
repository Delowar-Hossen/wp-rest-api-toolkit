<?php
/**
 * Enqueue CSS/JS on toolkit pages only.
 *
 * @package WPRAT
 */

namespace WPRAT\Admin;

use WPRAT\Modules\Api_Logs;
use WPRAT\Modules\Response_Viewer;
use WPRAT\Modules\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Assets.
 */
final class Assets {

	/**
	 * Page slug => page script handle suffix.
	 */
	private const SCRIPTS = array(
		'wprat-dashboard'   => 'dashboard',
		'wprat-tester'      => 'request-tester',
		'wprat-endpoints'   => 'endpoint-explorer',
		'wprat-auth'        => 'authentication',
		'wprat-inspector'   => 'inspector',
		'wprat-logs'        => 'logs',
		'wprat-performance' => 'performance',
		'wprat-security'    => 'security',
		'wprat-docs'        => 'docs',
		'wprat-settings'    => 'settings',
		'wprat-health'      => 'health',
		'wprat-access'      => 'access',
		'wprat-headless'    => 'headless',
		'wprat-builder'     => 'builder',
		'wprat-abilities'   => 'abilities',
		'wprat-monitors'    => 'monitors',
		'wprat-changes'     => 'changes',
		'wprat-alerts'      => 'alerts',
		'wprat-webhooks'    => 'webhooks',
	);

	/**
	 * Additional scripts per page.
	 */
	private const EXTRA = array(
		'wprat-auth'        => array( 'jwt' ),
		'wprat-performance' => array( 'cache' ),
	);

	/**
	 * Register.
	 */
	public function register(): void {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Asset version: file mtime in development, plugin version otherwise.
	 *
	 * @param string $rel Relative path.
	 */
	private static function ver( string $rel ): string {
		$file = WPRAT_DIR . $rel;
		return ( defined( 'WP_DEBUG' ) && WP_DEBUG && file_exists( $file ) ) ? WPRAT_VERSION . '.' . filemtime( $file ) : WPRAT_VERSION;
	}

	/**
	 * Enqueue.
	 */
	public function enqueue(): void {
		$page = Menu::current();
		if ( '' === $page ) {
			return;
		}
		wp_enqueue_style( 'wprat-components', WPRAT_URL . 'assets/css/components.css', array(), self::ver( 'assets/css/components.css' ) );
		wp_enqueue_style( 'wprat-admin', WPRAT_URL . 'assets/css/admin.css', array( 'wprat-components' ), self::ver( 'assets/css/admin.css' ) );
		if ( in_array( $page, array( 'wprat-dashboard', 'wprat-performance', 'wprat-security', 'wprat-health', 'wprat-monitors', 'wprat-abilities' ), true ) ) {
			wp_enqueue_style( 'wprat-dashboard', WPRAT_URL . 'assets/css/dashboard.css', array( 'wprat-admin' ), self::ver( 'assets/css/dashboard.css' ) );
		}

		wp_enqueue_script( 'wprat-admin', WPRAT_URL . 'assets/js/admin.js', array( 'jquery' ), self::ver( 'assets/js/admin.js' ), true );
		wp_enqueue_script( 'wprat-charts', WPRAT_URL . 'assets/js/charts.js', array( 'wprat-admin' ), self::ver( 'assets/js/charts.js' ), true );
		$handle = self::SCRIPTS[ $page ];
		wp_enqueue_script( 'wprat-' . $handle, WPRAT_URL . 'assets/js/' . $handle . '.js', array( 'wprat-admin', 'wprat-charts' ), self::ver( 'assets/js/' . $handle . '.js' ), true );
		foreach ( self::EXTRA[ $page ] ?? array() as $extra ) {
			wp_enqueue_script( 'wprat-' . $extra, WPRAT_URL . 'assets/js/' . $extra . '.js', array( 'wprat-admin', 'wprat-charts' ), self::ver( 'assets/js/' . $extra . '.js' ), true );
		}

		wp_localize_script(
			'wprat-admin',
			'WPRAT',
			array(
				'ajaxUrl'        => admin_url( 'admin-ajax.php' ),
				'nonce'          => wp_create_nonce( Ajax::NONCE ),
				'restUrl'        => esc_url_raw( rest_url() ),
				'siteUrl'        => home_url(),
				'page'           => $page,
				'adminUrl'       => admin_url( 'admin.php' ),
				'userLogin'      => wp_get_current_user()->user_login,
				'userId'         => get_current_user_id(),
				'homeUrl'        => home_url( '/' ),
				'adminEmail'     => (string) get_option( 'admin_email' ),
				'publicDocs'     => (bool) Settings::get( 'public_docs' ),
				'statusMessages' => Response_Viewer::messages(),
				'exportCsv'      => Api_Logs::export_url( 'csv' ),
				'exportJson'     => Api_Logs::export_url( 'json' ),
				'dashboardRange' => Settings::get( 'dashboard_range' ),
				'externalPolicy' => Settings::get( 'external_policy' ),
				'slowMs'         => (int) Settings::get( 'slow_threshold_ms' ),
				'i18n'           => array(
					'confirm'     => __( 'Confirm', 'wp-rest-api-toolkit' ),
					'cancel'      => __( 'Cancel', 'wp-rest-api-toolkit' ),
					'delete'      => __( 'Delete', 'wp-rest-api-toolkit' ),
					'copied'      => __( 'Copied to clipboard', 'wp-rest-api-toolkit' ),
					'copyFailed'  => __( 'Copy failed — select the text and copy manually.', 'wp-rest-api-toolkit' ),
					'error'       => __( 'Something went wrong.', 'wp-rest-api-toolkit' ),
					'network'     => __( 'Network error — check your connection and try again.', 'wp-rest-api-toolkit' ),
					'loading'     => __( 'Loading…', 'wp-rest-api-toolkit' ),
					'noData'      => __( 'No data yet', 'wp-rest-api-toolkit' ),
					'prev'        => __( 'Previous', 'wp-rest-api-toolkit' ),
					'next'        => __( 'Next', 'wp-rest-api-toolkit' ),
					'page'        => __( 'Page', 'wp-rest-api-toolkit' ),
					'of'          => __( 'of', 'wp-rest-api-toolkit' ),
					'close'       => __( 'Close', 'wp-rest-api-toolkit' ),
					'emptyBody'   => __( 'Empty response body', 'wp-rest-api-toolkit' ),
					'invalidJson' => __( 'Response is not valid JSON — showing raw text.', 'wp-rest-api-toolkit' ),
					'binary'      => __( 'Binary response — not displayed.', 'wp-rest-api-toolkit' ),
				),
			)
		);
	}
}
