<?php
/**
 * AJAX security and handlers.
 *
 * @package WPRAT
 * @group ajax
 */

/**
 * AJAX tests.
 */
class Test_Ajax extends WP_Ajax_UnitTestCase {

	/**
	 * Register handlers for each test (hooks are reset between tests).
	 */
	public function set_up() {
		parent::set_up();
		get_role( 'administrator' )->add_cap( 'wprat_manage' );
		( new \WPRAT\Modules\Dashboard() )->register();
		( new \WPRAT\Modules\Auth_Manager() )->register_ajax();
		( new \WPRAT\Modules\Api_Logs() )->register();
		( new \WPRAT\Modules\Settings() )->register();
		( new \WPRAT\Modules\Request_Tester() )->register();
		( new \WPRAT\Modules\Endpoint_Explorer() )->register();
		( new \WPRAT\Modules\Performance() )->register();
		delete_option( 'wprat_settings' );
		\WPRAT\Modules\Settings::flush();
		global $wpdb;
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%wprat_rl_%'" );
	}

	private function call( string $action, array $post = array(), bool $nonce = true ) {
		$_POST = $post;
		if ( $nonce ) {
			$_POST['nonce'] = wp_create_nonce( \WPRAT\Admin\Ajax::NONCE );
		}
		try {
			$this->_handleAjax( 'wprat_' . $action );
		} catch ( WPAjaxDieContinueException $e ) {
			unset( $e );
		} catch ( WPAjaxDieStopException $e ) {
			unset( $e );
		}
		$response          = json_decode( $this->_last_response, true );
		$this->_last_response = '';
		return $response;
	}

	public function test_missing_nonce_is_rejected() {
		$this->_setRole( 'administrator' );
		$r = $this->call( 'dashboard_stats', array(), false );
		$this->assertFalse( $r['success'] );
	}

	public function test_wrong_nonce_is_rejected() {
		$this->_setRole( 'administrator' );
		$r = $this->call( 'settings_reset', array( 'nonce' => 'bad' ), false );
		$this->assertFalse( $r['success'] );
	}

	public function test_subscriber_is_rejected_everywhere() {
		$this->_setRole( 'subscriber' );
		foreach ( array( 'dashboard_stats', 'logs_list', 'cred_create', 'settings_save', 'tester_send', 'endpoints_list', 'performance_stats' ) as $action ) {
			$r = $this->call( $action, array( 'name' => 'x' ) );
			$this->assertFalse( $r['success'], $action );
		}
		global $wpdb;
		$this->assertSame( '0', $wpdb->get_var( 'SELECT COUNT(*) FROM ' . \WPRAT\Database::table( 'credentials' ) ) );
	}

	public function test_no_nopriv_handlers_registered() {
		foreach ( array( 'dashboard_stats', 'tester_send', 'cred_create', 'logs_list' ) as $a ) {
			$this->assertFalse( has_action( 'wp_ajax_nopriv_wprat_' . $a ) );
		}
	}

	public function test_admin_can_fetch_dashboard_stats() {
		$this->_setRole( 'administrator' );
		$r = $this->call( 'dashboard_stats', array( 'range' => '30d' ) );
		$this->assertTrue( $r['success'] );
		$this->assertArrayHasKey( 'cards', $r['data'] );
		$this->assertSame( '30d', $r['data']['range']['range'] );
	}

	public function test_create_and_revoke_credential_via_ajax() {
		$this->_setRole( 'administrator' );
		$r = $this->call( 'cred_create', array( 'name' => 'Ajax key', 'scope' => 'read', 'user_id' => get_current_user_id() ) );
		$this->assertTrue( $r['success'] );
		$this->assertStringStartsWith( 'wprat_', $r['data']['token'] );
		$id = $r['data']['items'][0]['id'];
		$r  = $this->call( 'cred_revoke', array( 'id' => $id ) );
		$this->assertTrue( $r['success'] );
		$this->assertSame( 'revoked', $r['data']['items'][0]['status'] );
	}

	public function test_settings_are_validated_server_side() {
		$this->_setRole( 'administrator' );
		$r = $this->call(
			'settings_save',
			array(
				'settings' => array(
					'slow_threshold_ms'  => '-5',
					'retention'          => 'forever',
					'external_policy'    => 'yolo',
					'external_allowlist' => "good.example.com\nbad host!",
					'unknown_key'        => 'x',
					'log_sample_rate'    => '50',
					'logging_enabled'    => '1',
				),
			)
		);
		$this->assertTrue( $r['success'] );
		$s = $r['data']['settings'];
		$this->assertSame( 50, $s['slow_threshold_ms'] );
		$this->assertSame( '30', $s['retention'] );
		$this->assertSame( 'disabled', $s['external_policy'] );
		$this->assertSame( 'good.example.com', $s['external_allowlist'] );
		$this->assertArrayNotHasKey( 'unknown_key', get_option( 'wprat_settings' ) );
		$this->assertNotEmpty( $r['data']['warnings'] );
	}

	public function test_settings_export_import_roundtrip() {
		$this->_setRole( 'administrator' );
		\WPRAT\Modules\Settings::save( array_merge( \WPRAT\Modules\Settings::all(), array( 'slow_threshold_ms' => 777 ) ) );
		$export = $this->call( 'settings_export' );
		$json   = wp_json_encode( $export['data']['content'] );
		$this->call( 'settings_reset' );
		$this->assertSame( 1000, \WPRAT\Modules\Settings::get( 'slow_threshold_ms' ) );
		$r = $this->call( 'settings_import', array( 'json' => $json ) );
		$this->assertTrue( $r['success'] );
		$this->assertSame( 777, \WPRAT\Modules\Settings::get( 'slow_threshold_ms' ) );
		$bad = $this->call( 'settings_import', array( 'json' => '{"plugin":"other"}' ) );
		$this->assertFalse( $bad['success'] );
	}

	public function test_tester_rate_limit() {
		$this->_setRole( 'administrator' );
		\WPRAT\Modules\Settings::save( array_merge( \WPRAT\Modules\Settings::all(), array( 'tester_rate_limit' => 2 ) ) );
		$req = wp_json_encode( array( 'method' => 'GET', 'url' => rest_url( 'wp/v2/types' ) ) );
		$this->assertTrue( $this->call( 'tester_send', array( 'request' => $req ) )['success'] );
		$this->assertTrue( $this->call( 'tester_send', array( 'request' => $req ) )['success'] );
		$third = $this->call( 'tester_send', array( 'request' => $req ) );
		$this->assertFalse( $third['success'] );
		$this->assertStringContainsString( 'Rate limit', $third['data']['message'] );
	}

	public function test_saved_requests_are_per_user() {
		$this->_setRole( 'administrator' );
		$req = wp_json_encode( array( 'method' => 'GET', 'url' => rest_url( 'wp/v2/types' ), 'auth' => array( 'type' => 'app_password', 'username' => 'u', 'password' => 'topsecret' ) ) );
		$r   = $this->call( 'saved_save', array( 'name' => 'Types', 'request' => $req ) );
		$this->assertTrue( $r['success'] );
		$id = $r['data']['id'];
		global $wpdb;
		$this->assertStringNotContainsString( 'topsecret', wp_json_encode( $wpdb->get_row( 'SELECT * FROM ' . \WPRAT\Database::table( 'saved' ) ) ) );
		$this->assertCount( 1, $this->call( 'saved_list' )['data']['items'] );

		$other = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $other );
		$this->assertCount( 0, $this->call( 'saved_list' )['data']['items'] );
		$this->assertFalse( $this->call( 'saved_get', array( 'id' => $id ) )['success'] );
	}

	public function test_logs_list_and_delete() {
		$this->_setRole( 'administrator' );
		for ( $i = 0; $i < 3; $i++ ) {
			\WPRAT\Logger::insert_log( array( 'request_id' => wp_generate_uuid4(), 'method' => 'GET', 'route' => '/r' . $i, 'namespace' => '', 'status_code' => 200, 'duration_ms' => 1, 'response_size' => 1, 'user_id' => 0, 'source' => 'rest', 'auth_method' => 'none', 'error_code' => '', 'error_message' => '', 'is_slow' => 0, 'created_at' => \WPRAT\Database::now() ) );
		}
		$r = $this->call( 'logs_list', array( 'per_page' => 10 ) );
		$this->assertSame( 3, $r['data']['total'] );
		$ids = wp_list_pluck( $r['data']['items'], 'id' );
		$this->assertTrue( $this->call( 'logs_delete', array( 'scope' => 'ids', 'ids' => array( $ids[0], $ids[1] ) ) )['success'] );
		$this->assertSame( 1, $this->call( 'logs_list' )['data']['total'] );
		$this->call( 'logs_delete', array( 'scope' => 'filtered', 'route' => '/r' ) );
		$this->assertSame( 0, $this->call( 'logs_list' )['data']['total'] );
	}
}
