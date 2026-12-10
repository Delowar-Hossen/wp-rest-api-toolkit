<?php
/**
 * Admin menu and page rendering.
 *
 * @package WPRAT
 */

namespace WPRAT\Admin;

use WPRAT\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Menu.
 */
final class Menu {

	/**
	 * Page registry: slug => [label, template, icon, group].
	 */
	public static function pages(): array {
		return array(
			'wprat-dashboard'   => array( __( 'Dashboard', 'wp-rest-api-toolkit' ), 'dashboard', 'dashboard', '' ),
			'wprat-health'      => array( __( 'Health Score', 'wp-rest-api-toolkit' ), 'health', 'heart', '' ),
			'wprat-tester'      => array( __( 'Request Tester', 'wp-rest-api-toolkit' ), 'request-tester', 'controls-play', 'build' ),
			'wprat-endpoints'   => array( __( 'Endpoint Explorer', 'wp-rest-api-toolkit' ), 'endpoints', 'list-view', 'build' ),
			'wprat-docs'        => array( __( 'API Docs', 'wp-rest-api-toolkit' ), 'docs', 'book', 'build' ),
			'wprat-builder'     => array( __( 'Endpoint Builder', 'wp-rest-api-toolkit' ), 'builder', 'database-add', 'build' ),
			'wprat-headless'    => array( __( 'Headless & CORS', 'wp-rest-api-toolkit' ), 'headless', 'admin-site-alt3', 'build' ),
			'wprat-abilities'   => array( __( 'AI Abilities', 'wp-rest-api-toolkit' ), 'abilities', 'superhero-alt', 'build' ),
			'wprat-auth'        => array( __( 'Authentication', 'wp-rest-api-toolkit' ), 'authentication', 'admin-network', 'secure' ),
			'wprat-access'      => array( __( 'Access Control', 'wp-rest-api-toolkit' ), 'access', 'lock', 'secure' ),
			'wprat-security'    => array( __( 'Security', 'wp-rest-api-toolkit' ), 'security', 'shield', 'secure' ),
			'wprat-logs'        => array( __( 'Activity Logs', 'wp-rest-api-toolkit' ), 'logs', 'media-text', 'monitor' ),
			'wprat-inspector'   => array( __( 'Request Inspector', 'wp-rest-api-toolkit' ), 'inspector', 'search', 'monitor' ),
			'wprat-performance' => array( __( 'Performance', 'wp-rest-api-toolkit' ), 'performance', 'performance', 'monitor' ),
			'wprat-monitors'    => array( __( 'Uptime Monitors', 'wp-rest-api-toolkit' ), 'monitors', 'visibility', 'monitor' ),
			'wprat-changes'     => array( __( 'API Changes', 'wp-rest-api-toolkit' ), 'changes', 'backup', 'monitor' ),
			'wprat-alerts'      => array( __( 'Alerts', 'wp-rest-api-toolkit' ), 'alerts', 'bell', 'automate' ),
			'wprat-webhooks'    => array( __( 'Webhooks', 'wp-rest-api-toolkit' ), 'webhooks', 'randomize', 'automate' ),
			'wprat-settings'    => array( __( 'Settings', 'wp-rest-api-toolkit' ), 'settings', 'admin-generic', 'automate' ),
		);
	}

	/**
	 * Navigation group headings.
	 */
	public static function groups(): array {
		return array(
			''         => '',
			'build'    => __( 'Build & test', 'wp-rest-api-toolkit' ),
			'secure'   => __( 'Secure', 'wp-rest-api-toolkit' ),
			'monitor'  => __( 'Monitor', 'wp-rest-api-toolkit' ),
			'automate' => __( 'Automate', 'wp-rest-api-toolkit' ),
		);
	}

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ) );
	}

	/**
	 * Add menu pages.
	 */
	public function menu(): void {
		add_menu_page(
			__( 'REST API Toolkit', 'wp-rest-api-toolkit' ),
			__( 'REST API Toolkit', 'wp-rest-api-toolkit' ),
			Capabilities::CAP,
			'wprat-dashboard',
			array( $this, 'render' ),
			'dashicons-rest-api',
			80
		);
		foreach ( self::pages() as $slug => $page ) {
			add_submenu_page( 'wprat-dashboard', $page[0], $page[0], Capabilities::CAP, $slug, array( $this, 'render' ) );
		}
	}

	/**
	 * Current plugin page slug or ''.
	 */
	public static function current(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		return isset( self::pages()[ $page ] ) ? $page : '';
	}

	/**
	 * Render a page inside the shared layout.
	 */
	public function render(): void {
		if ( ! Capabilities::can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'wp-rest-api-toolkit' ) );
		}
		$slug  = '' !== self::current() ? self::current() : 'wprat-dashboard';
		$pages = self::pages();
		$page  = $pages[ $slug ];
		include WPRAT_DIR . 'templates/components/layout-start.php';
		include WPRAT_DIR . 'templates/admin/' . $page[1] . '.php';
		include WPRAT_DIR . 'templates/components/layout-end.php';
	}
}
