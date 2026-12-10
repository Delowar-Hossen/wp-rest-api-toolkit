<?php
/**
 * Shared helpers for toolkit tests.
 *
 * @package WPRAT
 */

/**
 * Base test case.
 */
abstract class WPRAT_TestCase extends WP_UnitTestCase {

	/**
	 * Admin user id.
	 *
	 * @var int
	 */
	protected static $admin;

	/**
	 * Subscriber user id.
	 *
	 * @var int
	 */
	protected static $subscriber;

	/**
	 * Create fixtures.
	 *
	 * @param WP_UnitTest_Factory $factory Factory.
	 */
	public static function wpSetUpBeforeClass( $factory ) {
		self::$admin      = $factory->user->create( array( 'role' => 'administrator' ) );
		self::$subscriber = $factory->user->create( array( 'role' => 'subscriber' ) );
		if ( is_multisite() ) {
			grant_super_admin( self::$admin );
		}
		get_role( 'administrator' )->add_cap( 'wprat_manage' );
	}

	/**
	 * Reset state.
	 */
	public function set_up() {
		parent::set_up();
		global $wpdb;
		foreach ( \WPRAT\Database::TABLES as $key => $suffix ) {
			$wpdb->query( 'DELETE FROM ' . \WPRAT\Database::table( $key ) ); // phpcs:ignore
		}
		delete_option( \WPRAT\Modules\Settings::OPTION );
		\WPRAT\Modules\Settings::flush();
		\WPRAT\Modules\Auth_Manager::reset_runtime();
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%wprat_rl_%'" );
		unset( $_SERVER['HTTP_X_WPRAT_KEY'], $_SERVER['HTTP_AUTHORIZATION'], $GLOBALS['wp_rest_application_password_uuid'] );
		$_SERVER['REMOTE_ADDR'] = '203.0.113.50';
	}

	/**
	 * Update settings.
	 *
	 * @param array $changes Changes.
	 */
	protected function settings( array $changes ): void {
		\WPRAT\Modules\Settings::save( array_merge( \WPRAT\Modules\Settings::all(), $changes ) );
	}

	/**
	 * Count rows in a table.
	 *
	 * @param string $key Table key.
	 */
	protected function count_rows( string $key ): int {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . \WPRAT\Database::table( $key ) ); // phpcs:ignore
	}

	/**
	 * Serve a REST request exactly like a real HTTP request would (rest_post_dispatch runs).
	 *
	 * @param string $method Method.
	 * @param string $route  Route.
	 * @param array  $params Params.
	 * @return WP_REST_Response
	 */
	protected function serve( string $method, string $route, array $params = array() ) {
		$request = new WP_REST_Request( $method, $route );
		foreach ( $params as $k => $v ) {
			$request->set_param( $k, $v );
		}
		$server   = rest_get_server();
		$response = $server->dispatch( $request ); // Applies rest_pre_dispatch internally.
		return apply_filters( 'rest_post_dispatch', rest_ensure_response( $response ), $server, $request );
	}
}
