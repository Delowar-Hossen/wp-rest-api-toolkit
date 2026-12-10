<?php
/**
 * SSRF protection, redaction, rate limiting, security events.
 *
 * @package WPRAT
 */

use WPRAT\Security;
use WPRAT\Helpers\Redactor;

/**
 * Security tests.
 */
class Test_Security extends WPRAT_TestCase {

	public function set_up() {
		parent::set_up();
		// No real DNS in tests: map hostnames explicitly.
		add_filter(
			'wprat_pre_resolve_host',
			static function ( $pre, $host ) {
				$map = array(
					'api.example.com'     => array( '93.184.216.34' ),
					'evil-rebind.test'    => array( '127.0.0.1' ),
					'mixed.test'          => array( '93.184.216.34', '10.0.0.5' ),
					'metadata-alias.test' => array( '169.254.169.254' ),
					'v6-local.test'       => array( 'fd00::1' ),
					'other.example.org'   => array( '93.184.216.35' ),
				);
				return $map[ $host ] ?? array();
			},
			10,
			2
		);
	}

	/**
	 * @dataProvider private_ips
	 */
	public function test_private_ranges_are_blocked( $ip ) {
		$this->assertFalse( Security::is_public_ip( $ip ), $ip );
	}

	public function private_ips() {
		return array( array( '127.0.0.1' ), array( '10.1.2.3' ), array( '172.16.5.5' ), array( '172.31.255.255' ), array( '192.168.1.1' ), array( '169.254.169.254' ), array( '100.64.0.1' ), array( '0.0.0.0' ), array( '::1' ), array( 'fe80::1' ), array( 'fd00:ec2::254' ), array( '::ffff:127.0.0.1' ), array( '224.0.0.1' ), array( 'not-an-ip' ) );
	}

	public function test_public_ips_pass() {
		$this->assertTrue( Security::is_public_ip( '93.184.216.34' ) );
		$this->assertTrue( Security::is_public_ip( '2606:4700::6810:84e5' ) );
		$this->assertTrue( Security::is_public_ip( '172.32.0.1' ) );
	}

	public function test_own_rest_api_is_always_allowed() {
		$r = Security::validate_outbound_url( rest_url( 'wp/v2/posts' ) );
		$this->assertIsArray( $r );
		$this->assertTrue( $r['own'] );
	}

	public function test_own_host_non_rest_path_is_not_whitelisted() {
		$r = Security::validate_outbound_url( home_url( '/wp-admin/' ) );
		$this->assertWPError( $r );
	}

	public function test_external_disabled_by_default() {
		$r = Security::validate_outbound_url( 'https://api.example.com/v1' );
		$this->assertWPError( $r );
		$this->assertSame( 'wprat_external_disabled', $r->get_error_code() );
	}

	public function test_ssrf_matrix_with_public_policy() {
		$this->settings( array( 'external_policy' => 'public' ) );
		$this->assertIsArray( Security::validate_outbound_url( 'https://api.example.com/v1' ) );
		$blocked = array(
			'https://127.0.0.1/'                 => 'wprat_private_ip',
			'https://169.254.169.254/latest/'    => 'wprat_private_ip',
			'https://[::1]/'                     => 'wprat_private_ip',
			'https://evil-rebind.test/'          => 'wprat_private_ip',
			'https://mixed.test/'                => 'wprat_private_ip',
			'https://metadata-alias.test/'       => 'wprat_private_ip',
			'https://v6-local.test/'             => 'wprat_private_ip',
			'https://localhost/'                 => 'wprat_blocked_host',
			'https://metadata.google.internal/'  => 'wprat_blocked_host',
			'https://printer.local/'             => 'wprat_blocked_host',
			'http://api.example.com/'            => 'wprat_https_required',
			'https://api.example.com:22/'        => 'wprat_port',
			'ftp://api.example.com/'             => 'wprat_invalid_scheme',
			'file:///etc/passwd'                 => 'wprat_invalid_url',
			'gopher://127.0.0.1:6379/'           => 'wprat_invalid_scheme',
			'https://user:pass@api.example.com/' => 'wprat_userinfo',
			'https://unresolvable.test/'         => 'wprat_dns',
		);
		foreach ( $blocked as $url => $code ) {
			$r = Security::validate_outbound_url( $url );
			$this->assertWPError( $r, $url );
			$this->assertSame( $code, $r->get_error_code(), $url );
		}
	}

	public function test_allowlist_policy() {
		$this->settings( array( 'external_policy' => 'allowlist', 'external_allowlist' => "*.example.com\nother.example.org" ) );
		$this->assertIsArray( Security::validate_outbound_url( 'https://api.example.com/' ) );
		$this->assertIsArray( Security::validate_outbound_url( 'https://other.example.org/' ) );
		$this->assertSame( 'wprat_not_allowlisted', Security::validate_outbound_url( 'https://mixed.test/' )->get_error_code() );
		// Allowlisting never bypasses the private-IP check.
		$this->settings( array( 'external_allowlist' => 'evil-rebind.test' ) );
		$this->assertSame( 'wprat_private_ip', Security::validate_outbound_url( 'https://evil-rebind.test/' )->get_error_code() );
	}

	public function test_redaction_of_nested_data() {
		$in  = array(
			'username'     => 'bob',
			'password'     => 'hunter2',
			'X-Api-Key'    => 'abc',
			'nested'       => array( 'access_token' => 't', 'client_secret' => 's', 'ok' => 1, 'user_email' => 'x@y.z' ),
			'Authorization' => 'Bearer zzz',
			'note'         => 'my key is wprat_AAAAAAAAAAAAAAAA_' . str_repeat( 'b', 40 ),
		);
		$out = Redactor::redact( $in );
		$this->assertSame( 'bob', $out['username'] );
		$this->assertSame( Redactor::MASK, $out['password'] );
		$this->assertSame( Redactor::MASK, $out['X-Api-Key'] );
		$this->assertSame( Redactor::MASK, $out['nested']['access_token'] );
		$this->assertSame( Redactor::MASK, $out['nested']['client_secret'] );
		$this->assertSame( Redactor::MASK, $out['nested']['user_email'] );
		$this->assertSame( 1, $out['nested']['ok'] );
		$this->assertSame( Redactor::MASK, $out['Authorization'] );
		$this->assertStringNotContainsString( 'bbbbbbbbbb', $out['note'] );
	}

	public function test_redaction_of_strings_and_bodies() {
		$this->assertStringNotContainsString( 'abc.def.ghi', Redactor::redact_string( 'token eyJabc.def.ghi' ) );
		$this->assertSame( 'Bearer ' . Redactor::MASK, Redactor::redact_string( 'Bearer xyz123' ) );
		$this->assertStringNotContainsString( 'pw', Redactor::url( 'https://u:pw@x.com/a?token=1&page=2' ) );
		$this->assertStringContainsString( 'page=2', Redactor::url( 'https://x.com/a?token=1&page=2' ) );
		$body = Redactor::body( '{"password":"p","title":"t"}', 1000, 'application/json' );
		$this->assertStringContainsString( '"title": "t"', $body );
		$this->assertStringNotContainsString( '"p"', $body );
		$this->assertSame( 'pass=%5BREDACTED%5D&a=1', Redactor::body( 'pass=x&a=1', 1000, 'application/x-www-form-urlencoded' ) );
		$this->assertStringContainsString( 'truncated', Redactor::body( str_repeat( 'a', 100 ), 10 ) );
		$this->assertSame( '', Redactor::body( 'anything', 0 ) );
	}

	public function test_custom_redaction_fields_extend_but_never_weaken() {
		$this->settings( array( 'redact_fields' => 'license_code' ) );
		$this->assertTrue( Redactor::is_sensitive( 'license_code' ) );
		$this->assertTrue( Redactor::is_sensitive( 'password' ) );
	}

	public function test_rate_limiter() {
		$this->assertTrue( Security::rate_limit( 'bucket', 2, 60 ) );
		$this->assertTrue( Security::rate_limit( 'bucket', 2, 60 ) );
		$this->assertFalse( Security::rate_limit( 'bucket', 2, 60 ) );
		$this->assertTrue( Security::rate_limit( 'other', 2, 60 ) );
	}

	public function test_ip_privacy_helpers() {
		$this->assertSame( '203.0.113.0', Security::ip_display( '203.0.113.50' ) );
		$this->assertSame( 64, strlen( Security::ip_hash( '203.0.113.50' ) ) );
		$this->assertNotSame( Security::ip_hash( '1.1.1.1' ), Security::ip_hash( '1.1.1.2' ) );
	}

	public function test_security_events_from_traffic() {
		wp_set_current_user( 0 );
		$this->serve( 'GET', '/wp/v2/settings' ); // 401.
		global $wpdb;
		$types = $wpdb->get_col( 'SELECT event_type FROM ' . \WPRAT\Database::table( 'security' ) );
		$this->assertContains( 'auth_failure', $types );
		$ip = $wpdb->get_row( 'SELECT ip_display, ip_hash FROM ' . \WPRAT\Database::table( 'security' ) );
		$this->assertSame( '203.0.113.0', $ip->ip_display );
		$this->assertStringNotContainsString( '203.0.113.50', wp_json_encode( $wpdb->get_results( 'SELECT * FROM ' . \WPRAT\Database::table( 'security' ) ) ) );
	}

	public function test_repeated_failures_alert_fires_once() {
		$this->settings( array( 'failed_auth_threshold' => 3 ) );
		wp_set_current_user( 0 );
		for ( $i = 0; $i < 6; $i++ ) {
			$this->serve( 'GET', '/wp/v2/settings' );
		}
		global $wpdb;
		$this->assertSame( '1', $wpdb->get_var( 'SELECT COUNT(*) FROM ' . \WPRAT\Database::table( 'security' ) . " WHERE event_type = 'repeated_failures'" ) );
	}

	public function test_monitor_never_blocks_requests() {
		$this->settings( array( 'failed_auth_threshold' => 3 ) );
		wp_set_current_user( 0 );
		for ( $i = 0; $i < 6; $i++ ) {
			$this->serve( 'GET', '/wp/v2/settings' );
		}
		$this->assertSame( 200, $this->serve( 'GET', '/wp/v2/posts' )->get_status() );
	}

	public function test_overview_and_exposure() {
		wp_set_current_user( self::$admin );
		$o = \WPRAT\Modules\Security_Monitor::overview( \WPRAT\Modules\Dashboard::range( '7d' ) );
		$this->assertTrue( $o['exposure']['index_public'] );
		$this->assertGreaterThan( 10, $o['exposure']['route_count'] );
		$this->assertNotEmpty( $o['recommendations'] );
		$this->assertSame( self::$admin, get_current_user_id(), 'Exposure check must restore the current user.' );
	}

	public function test_core_index_routes_are_not_flagged() {
		wp_set_current_user( self::$admin );
		$x = \WPRAT\Modules\Security_Monitor::exposure();
		foreach ( array( '/', '/wp/v2', '/batch/v1' ) as $route ) {
			$this->assertNotContains( $route, $x['no_permission_cb'] );
		}
	}

	public function test_event_list_rows_have_labels() {
		\WPRAT\Modules\Security_Monitor::event( 'auth_failure', 'info', 'x' );
		global $wpdb;
		$this->assertSame( 1, (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . \WPRAT\Database::table( 'security' ) ) );
	}
}
