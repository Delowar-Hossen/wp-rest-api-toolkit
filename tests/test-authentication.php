<?php
/**
 * Toolkit API keys, scope enforcement, application password integration.
 *
 * @package WPRAT
 */

use WPRAT\Modules\Auth_Manager;

/**
 * Authentication tests.
 */
class Test_Authentication extends WPRAT_TestCase {

	/**
	 * Simulate an incoming REST request carrying a key and determine the user.
	 *
	 * @param string $token Token.
	 * @param string $header Header style.
	 */
	private function auth_with( string $token, string $header = 'x' ) {
		Auth_Manager::reset_runtime();
		$_SERVER['REQUEST_URI'] = '/wp-json/wp/v2/posts';
		if ( 'bearer' === $header ) {
			$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $token;
		} else {
			$_SERVER['HTTP_X_WPRAT_KEY'] = $token;
		}
		return ( new Auth_Manager() )->authenticate( false );
	}

	private function make( array $args = array() ): array {
		wp_set_current_user( self::$admin );
		$r = Auth_Manager::create( array_merge( array( 'name' => 'Test key', 'user_id' => self::$admin ), $args ) );
		$this->assertIsArray( $r );
		return $r;
	}

	public function test_create_returns_token_once_and_stores_only_hash() {
		global $wpdb;
		$r = $this->make();
		$this->assertMatchesRegularExpression( '/^wprat_[A-Za-z0-9]{16}_[A-Za-z0-9]{40}$/', $r['token'] );
		list( , $secret ) = Auth_Manager::parse_token( $r['token'] );
		$row = $wpdb->get_row( 'SELECT * FROM ' . \WPRAT\Database::table( 'credentials' ), ARRAY_A );
		$this->assertSame( 64, strlen( $row['secret_hash'] ) );
		$this->assertStringNotContainsString( $secret, implode( '|', $row ) );
		$this->assertSame( hash_hmac( 'sha256', $secret, wp_salt( 'auth' ) ), $row['secret_hash'] );
		foreach ( Auth_Manager::all() as $listed ) {
			$this->assertArrayNotHasKey( 'secret_hash', $listed );
			$this->assertStringNotContainsString( $secret, wp_json_encode( $listed ) );
		}
	}

	public function test_tokens_are_unique_and_random() {
		$a = $this->make()['token'];
		$b = $this->make()['token'];
		$this->assertNotSame( $a, $b );
	}

	public function test_valid_key_authenticates_as_owner_with_both_header_styles() {
		$r = $this->make();
		$this->assertSame( self::$admin, $this->auth_with( $r['token'] ) );
		$this->assertSame( self::$admin, $this->auth_with( $r['token'], 'bearer' ) );
		$this->assertSame( $r['id'], Auth_Manager::current_credential_id() );
	}

	public function test_wrong_secret_is_rejected_and_audited() {
		$r   = $this->make();
		$bad = substr( $r['token'], 0, -4 ) . 'zzzz';
		$this->assertFalse( $this->auth_with( $bad ) );
		$err = ( new Auth_Manager() )->authentication_errors( null );
		$this->assertWPError( $err );
		$this->assertSame( 401, $err->get_error_data()['status'] );
		$this->assertGreaterThan( 0, $this->count_rows( 'security' ) );
	}

	public function test_does_not_override_existing_authentication() {
		$r = $this->make();
		Auth_Manager::reset_runtime();
		$_SERVER['REQUEST_URI']      = '/wp-json/wp/v2/posts';
		$_SERVER['HTTP_X_WPRAT_KEY'] = $r['token'];
		$this->assertSame( 42, ( new Auth_Manager() )->authenticate( 42 ) );
	}

	public function test_ignored_outside_rest_requests() {
		$r = $this->make();
		Auth_Manager::reset_runtime();
		$_SERVER['REQUEST_URI']      = '/some-page/';
		$_SERVER['HTTP_X_WPRAT_KEY'] = $r['token'];
		$this->assertFalse( ( new Auth_Manager() )->authenticate( false ) );
	}

	public function test_revoked_key_fails() {
		$r = $this->make();
		$this->assertTrue( Auth_Manager::revoke( $r['id'] ) );
		$this->assertFalse( $this->auth_with( $r['token'] ) );
	}

	public function test_regenerate_invalidates_old_token() {
		$r   = $this->make();
		$new = Auth_Manager::regenerate( $r['id'] );
		$this->assertFalse( $this->auth_with( $r['token'] ) );
		$this->assertSame( self::$admin, $this->auth_with( $new['token'] ) );
	}

	public function test_expired_key_fails() {
		global $wpdb;
		$r = $this->make();
		$wpdb->update( \WPRAT\Database::table( 'credentials' ), array( 'expires_at' => '2001-01-01 00:00:00' ), array( 'id' => $r['id'] ) );
		$this->assertFalse( $this->auth_with( $r['token'] ) );
	}

	public function test_past_expiry_rejected_on_create() {
		wp_set_current_user( self::$admin );
		$this->assertWPError( Auth_Manager::create( array( 'name' => 'x', 'user_id' => self::$admin, 'expires_at' => '2001-01-01' ) ) );
		$this->assertWPError( Auth_Manager::create( array( 'name' => 'x', 'user_id' => self::$admin, 'expires_at' => 'garbage' ) ) );
		$this->assertWPError( Auth_Manager::create( array( 'name' => '', 'user_id' => self::$admin ) ) );
	}

	public function test_read_only_scope_blocks_writes() {
		$r = $this->make( array( 'scope' => 'read' ) );
		wp_set_current_user( $this->auth_with( $r['token'] ) );
		$this->assertSame( 200, $this->serve( 'GET', '/wp/v2/posts' )->get_status() );
		$res = $this->serve( 'POST', '/wp/v2/posts', array( 'title' => 'x' ) );
		$this->assertSame( 403, $res->get_status() );
		$this->assertSame( 'wprat_scope', $res->get_data()['code'] );
	}

	public function test_read_write_scope_allows_writes() {
		$r = $this->make( array( 'scope' => 'read_write' ) );
		wp_set_current_user( $this->auth_with( $r['token'] ) );
		$res = $this->serve( 'POST', '/wp/v2/posts', array( 'title' => 'Via key', 'status' => 'draft' ) );
		$this->assertSame( 201, $res->get_status() );
	}

	public function test_namespace_restriction() {
		$r = $this->make( array( 'allowed_namespaces' => "wprat/v1" ) );
		wp_set_current_user( $this->auth_with( $r['token'] ) );
		$this->assertSame( 403, $this->serve( 'GET', '/wp/v2/posts' )->get_status() );
		$this->assertSame( 200, $this->serve( 'GET', '/wprat/v1/whoami' )->get_status() );
	}

	public function test_cannot_issue_keys_for_more_privileged_user() {
		$editor = self::factory()->user->create( array( 'role' => 'editor' ) );
		get_role( 'editor' )->add_cap( 'wprat_manage' );
		wp_set_current_user( $editor );
		$res = Auth_Manager::create( array( 'name' => 'escalate', 'user_id' => self::$admin ) );
		$this->assertWPError( $res );
		$this->assertSame( 'wprat_forbidden', $res->get_error_code() );
		$this->assertIsArray( Auth_Manager::create( array( 'name' => 'own', 'user_id' => $editor ) ) );
		get_role( 'editor' )->remove_cap( 'wprat_manage' );
	}

	public function test_failed_attempts_are_rate_limited() {
		$this->settings( array( 'credential_rate_limit' => 3 ) );
		$bad = 'wprat_AAAAAAAAAAAAAAAA_' . str_repeat( 'B', 40 );
		for ( $i = 0; $i < 3; $i++ ) {
			$this->auth_with( $bad );
			$this->assertSame( 401, ( new Auth_Manager() )->authentication_errors( null )->get_error_data()['status'] );
		}
		$this->auth_with( $bad );
		$this->assertSame( 429, ( new Auth_Manager() )->authentication_errors( null )->get_error_data()['status'] );
		// Even a valid key is refused while the client is locked out.
		$r = $this->make();
		$this->assertFalse( $this->auth_with( $r['token'] ) );
	}

	public function test_failure_counted_once_per_request() {
		$this->settings( array( 'credential_rate_limit' => 3 ) );
		$bad = 'wprat_AAAAAAAAAAAAAAAA_' . str_repeat( 'B', 40 );
		$this->auth_with( $bad );
		( new Auth_Manager() )->authenticate( false ); // Same request: determine_current_user runs again.
		( new Auth_Manager() )->authenticate( false );
		$this->assertSame( 1, \WPRAT\Security::rate_count( 'authfail|' . \WPRAT\Security::ip_hash( '203.0.113.50' ), 15 * MINUTE_IN_SECONDS ) );
	}

	public function test_whoami_endpoint_reports_key() {
		$r = $this->make();
		wp_set_current_user( $this->auth_with( $r['token'] ) );
		$data = $this->serve( 'GET', '/wprat/v1/whoami' )->get_data();
		$this->assertSame( 'toolkit_key', $data['auth_method'] );
		$this->assertSame( $r['id'], $data['credential']['id'] );
	}

	public function test_whoami_requires_authentication() {
		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->serve( 'GET', '/wprat/v1/whoami' )->get_status() );
	}

	public function test_stats_endpoint_requires_capability() {
		wp_set_current_user( self::$subscriber );
		$this->assertSame( 403, $this->serve( 'GET', '/wprat/v1/stats' )->get_status() );
		wp_set_current_user( self::$admin );
		$this->assertSame( 200, $this->serve( 'GET', '/wprat/v1/stats' )->get_status() );
	}

	public function test_application_password_uses_core_api() {
		add_filter( 'wp_is_application_passwords_available', '__return_true' );
		list( $password ) = WP_Application_Passwords::create_new_application_password( self::$admin, array( 'name' => 'test' ) );
		$user = wp_authenticate_application_password( null, get_userdata( self::$admin )->user_login, $password );
		// Core only accepts application passwords during API requests.
		add_filter( 'application_password_is_api_request', '__return_true' );
		$user = wp_authenticate_application_password( null, get_userdata( self::$admin )->user_login, $password );
		$this->assertInstanceOf( WP_User::class, $user );
		$this->assertSame( self::$admin, $user->ID );
	}
}
