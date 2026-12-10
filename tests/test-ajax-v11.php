<?php
/**
 * AJAX handlers added in 1.1.
 *
 * @package WPRAT
 * @group ajax
 */

/**
 * 1.1 AJAX tests.
 */
class Test_Ajax_V11 extends WP_Ajax_UnitTestCase {

	public function set_up() {
		parent::set_up();
		get_role( 'administrator' )->add_cap( 'wprat_manage' );
		foreach ( array( 'Request_Tester', 'Settings' ) as $m ) {
			$c = '\\WPRAT\\Modules\\' . $m;
			( new $c() )->register();
		}
		foreach ( array( 'Access_Control', 'Headless', 'Jwt', 'Health', 'Onboarding', 'Alerts', 'Collections', 'Monitors', 'Cache', 'Abilities', 'Change_Detector', 'Webhooks', 'Endpoint_Builder' ) as $m ) {
			$c = '\\WPRAT\\Modules\\' . $m;
			( new $c() )->register_ajax();
		}
		( new \WPRAT\Modules\Docs_Generator() )->register();
		global $wpdb;
		foreach ( \WPRAT\Database::TABLES as $key => $suffix ) {
			$wpdb->query( 'DELETE FROM ' . \WPRAT\Database::table( $key ) ); // phpcs:ignore
		}
		foreach ( array( 'wprat_settings', 'wprat_access', 'wprat_alerts', 'wprat_cache', 'wprat_onboarded' ) as $o ) {
			delete_option( $o );
		}
		\WPRAT\Modules\Settings::flush();
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%wprat_rl_%'" );
	}

	private function call( string $action, array $post = array() ) {
		$_POST          = $post;
		$_POST['nonce'] = wp_create_nonce( \WPRAT\Admin\Ajax::NONCE );
		try {
			$this->_handleAjax( 'wprat_' . $action );
		} catch ( WPAjaxDieContinueException $e ) {
			unset( $e );
		} catch ( WPAjaxDieStopException $e ) {
			unset( $e );
		}
		$response             = json_decode( $this->_last_response, true );
		$this->_last_response = '';
		return $response;
	}

	public function test_new_actions_are_denied_for_subscribers() {
		$this->_setRole( 'subscriber' );
		foreach ( array( 'access_get', 'access_save', 'health_scan', 'health_fix', 'jwt_get', 'jwt_rotate', 'headless_save', 'alerts_save', 'monitors_list', 'monitor_save', 'cache_flush', 'abilities_list', 'ability_run', 'webhooks_list', 'webhook_save', 'builder_save', 'collection_import', 'wizard_apply', 'changes_snapshot', 'docs_public' ) as $action ) {
			$r = $this->call( $action );
			$this->assertFalse( $r['success'], $action . ' should be denied' );
		}
	}

	public function test_admin_screens_load() {
		$this->_setRole( 'administrator' );
		foreach ( array( 'access_get', 'health_scan', 'jwt_get', 'headless_get', 'alerts_get', 'monitors_list', 'cache_get', 'abilities_list', 'webhooks_list', 'builder_list', 'changes_list' ) as $action ) {
			$r = $this->call( $action );
			$this->assertTrue( $r['success'], $action . ' failed: ' . wp_json_encode( $r ) );
		}
	}

	public function test_wizard_applies_choices() {
		$this->_setRole( 'administrator' );
		$r = $this->call(
			'wizard_apply',
			array(
				'goal'    => 'headless',
				'choices' => array( 'hide_users' => 1, 'jwt' => 1, 'cors' => 1, 'weekly' => 0 ),
				'origin'  => 'https://app.example.com',
			)
		);
		$this->assertTrue( $r['success'] );
		$this->assertTrue( \WPRAT\Modules\Jwt::config()['enabled'] );
		$this->assertStringContainsString( 'https://app.example.com', \WPRAT\Modules\Headless::config()['cors']['origins'] );
		$this->assertTrue( \WPRAT\Modules\Access_Control::config()['hide_users'] );
		$this->assertFalse( \WPRAT\Modules\Alerts::config()['weekly'] );
		$this->assertTrue( (bool) \WPRAT\Modules\Settings::get( 'logging_enabled' ) );
		$this->assertArrayHasKey( 'score', $r['data']['health'] );
	}

	public function test_webhook_secret_is_returned_once() {
		$this->_setRole( 'administrator' );
		add_filter( 'wprat_pre_resolve_host', static fn() => array( '93.184.216.34' ) );
		$r = $this->call( 'webhook_save', array( 'name' => 'Zap', 'event' => 'post_published', 'url' => 'https://hooks.example.com/x', 'enabled' => 1 ) );
		$this->assertTrue( $r['success'], wp_json_encode( $r ) );
		$this->assertStringStartsWith( 'whsec_', $r['data']['secret'] );
		$list = $this->call( 'webhooks_list' );
		$this->assertStringNotContainsString( $r['data']['secret'], wp_json_encode( $list ) );
		$bad = $this->call( 'webhook_save', array( 'name' => 'Local', 'event' => 'post_published', 'url' => 'http://127.0.0.1/x' ) );
		$this->assertFalse( $bad['success'] );
		remove_all_filters( 'wprat_pre_resolve_host' );
	}

	public function test_saved_request_keeps_collection_tests_and_variables() {
		$this->_setRole( 'administrator' );
		$r = $this->call(
			'saved_save',
			array(
				'name'       => 'Posts',
				'collection' => 'Blog / Read',
				'tests'      => wp_json_encode( array( array( 'type' => 'status', 'value' => '200' ), array( 'type' => 'evil', 'value' => 'x' ) ) ),
				'request'    => wp_json_encode( array( 'method' => 'GET', 'url' => '{{base_url}}/wp/v2/posts', 'auth' => array( 'type' => 'session' ) ) ),
			)
		);
		$this->assertTrue( $r['success'], wp_json_encode( $r ) );
		$g = $this->call( 'saved_get', array( 'id' => $r['data']['id'] ) );
		$this->assertSame( 'Blog / Read', $g['data']['collection'] );
		$this->assertSame( '{{base_url}}/wp/v2/posts', $g['data']['request']['url'] );
		$this->assertCount( 1, $g['data']['tests'] );
		// Sending an unresolved variable is rejected (variables are replaced in the browser).
		$s = $this->call( 'tester_send', array( 'request' => wp_json_encode( array( 'method' => 'GET', 'url' => '{{base_url}}/wp/v2/posts' ) ) ) );
		$this->assertFalse( $s['success'] );
	}

	public function test_collection_import_and_delete() {
		$this->_setRole( 'administrator' );
		$json = wp_json_encode(
			array(
				'info' => array( 'name' => 'Imported' ),
				'item' => array(
					array( 'name' => 'One', 'request' => array( 'method' => 'GET', 'url' => 'https://api.example.com/a' ) ),
					array( 'name' => 'Two', 'request' => array( 'method' => 'POST', 'url' => 'https://api.example.com/b' ) ),
				),
			)
		);
		$r = $this->call( 'collection_import', array( 'json' => $json ) );
		$this->assertTrue( $r['success'] );
		$this->assertSame( 2, $r['data']['count'] );
		$e = $this->call( 'collection_export', array( 'collection' => 'Imported' ) );
		$this->assertStringContainsString( 'api.example.com/b', $e['data']['content'] );
		$d = $this->call( 'collection_delete', array( 'collection' => 'Imported' ) );
		$this->assertTrue( $d['success'] );
		$this->assertCount( 0, $this->call( 'collection_requests', array( 'collection' => 'Imported' ) )['data']['items'] );
	}

	public function test_docs_public_toggle() {
		$this->_setRole( 'administrator' );
		$this->call( 'docs_public', array( 'enabled' => 1 ) );
		$this->assertTrue( (bool) \WPRAT\Modules\Settings::get( 'public_docs' ) );
		$this->call( 'docs_public', array( 'enabled' => 0 ) );
		$this->assertFalse( (bool) \WPRAT\Modules\Settings::get( 'public_docs' ) );
	}
}
