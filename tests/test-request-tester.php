<?php
/**
 * Request tester: normalisation, transports, GET/POST, JSON handling, saving.
 *
 * @package WPRAT
 */

use WPRAT\Modules\Request_Tester;

/**
 * Request tester tests.
 */
class Test_Request_Tester extends WPRAT_TestCase {

	private function spec( array $over = array() ) {
		$s = Request_Tester::normalise( array_merge( array( 'method' => 'GET', 'url' => rest_url( 'wp/v2/posts' ) ), $over ) );
		$this->assertIsArray( $s );
		return $s;
	}

	public function test_normalise_rejects_bad_input() {
		$this->assertWPError( Request_Tester::normalise( array( 'method' => 'TRACE', 'url' => rest_url() ) ) );
		$this->assertWPError( Request_Tester::normalise( array( 'method' => 'GET', 'url' => 'javascript:alert(1)' ) ) );
		$this->assertWPError( Request_Tester::normalise( array( 'method' => 'POST', 'url' => rest_url(), 'body_type' => 'json', 'body' => '{bad json' ) ) );
	}

	public function test_header_injection_is_dropped() {
		$s = $this->spec( array( 'headers' => array( array( 'key' => 'X-Ok', 'value' => 'fine' ), array( 'key' => 'X-Bad', 'value' => "a\r\nSet-Cookie: x" ), array( 'key' => 'Bad Name', 'value' => 'v' ) ) ) );
		$this->assertSame( array( 'X-Ok' => 'fine' ), $s['headers'] );
	}

	public function test_get_request_in_process() {
		wp_set_current_user( self::$admin );
		self::factory()->post->create( array( 'post_title' => 'Hello tester' ) );
		$r = Request_Tester::execute( $this->spec( array( 'query' => array( array( 'key' => 'per_page', 'value' => '1' ) ) ) ) );
		$this->assertSame( 'internal', $r['transport'] );
		$this->assertSame( 200, $r['status'] );
		$this->assertTrue( $r['is_json'] );
		$data = json_decode( $r['body'], true );
		$this->assertCount( 1, $data );
		$this->assertSame( 'Hello tester', $data[0]['title']['rendered'] );
		$this->assertGreaterThan( 0, $r['size'] );
		$this->assertArrayHasKey( 'X-WP-Total', $r['headers'] );
	}

	public function test_post_json_request_creates_post() {
		wp_set_current_user( self::$admin );
		$r = Request_Tester::execute( $this->spec( array( 'method' => 'POST', 'body_type' => 'json', 'body' => '{"title":"From tester","status":"draft"}' ) ) );
		$this->assertSame( 201, $r['status'] );
		$this->assertSame( 'From tester', json_decode( $r['body'], true )['title']['raw'] );
	}

	public function test_post_form_request() {
		wp_set_current_user( self::$admin );
		$r = Request_Tester::execute( $this->spec( array( 'method' => 'POST', 'body_type' => 'form', 'form' => array( array( 'key' => 'title', 'value' => 'Form post' ) ) ) ) );
		$this->assertSame( 201, $r['status'] );
	}

	public function test_anonymous_mode_restores_user() {
		wp_set_current_user( self::$admin );
		$r = Request_Tester::execute( $this->spec( array( 'url' => rest_url( 'wp/v2/settings' ), 'auth' => array( 'type' => 'none' ) ) ) );
		$this->assertSame( 401, $r['status'] );
		$this->assertSame( self::$admin, get_current_user_id() );
	}

	public function test_error_response_handling() {
		wp_set_current_user( self::$admin );
		$r = Request_Tester::execute( $this->spec( array( 'url' => rest_url( 'wp/v2/nothing-here' ) ) ) );
		$this->assertSame( 404, $r['status'] );
		$this->assertSame( 'rest_no_route', json_decode( $r['body'], true )['code'] );
	}

	public function test_plain_permalink_rest_route_urls() {
		wp_set_current_user( self::$admin );
		$parsed = Request_Tester::route_from_url( home_url( '/?rest_route=/wp/v2/types&context=view' ) );
		$this->assertSame( '/wp/v2/types', $parsed['route'] );
		$this->assertSame( 'view', $parsed['query']['context'] );
	}

	public function test_format_result_handles_non_json_and_empty() {
		$r = Request_Tester::format_result( 200, array( 'Content-Type' => 'text/html' ), '<p>hi</p>', 5, 'https://x', 'GET' );
		$this->assertFalse( $r['is_json'] );
		$r = Request_Tester::format_result( 204, array(), '', 5, 'https://x', 'DELETE' );
		$this->assertFalse( $r['is_json'] );
		$this->assertSame( 0, $r['size'] );
		$r = Request_Tester::format_result( 200, array(), "\xff\xfe\x00binary", 5, 'https://x', 'GET' );
		$this->assertTrue( $r['is_binary'] );
		$this->assertSame( '', $r['body'] );
		$r = Request_Tester::format_result( 200, array( 'Set-Cookie' => 'session=abc' ), '{}', 5, 'https://x', 'GET' );
		$this->assertSame( '[REDACTED]', $r['headers']['Set-Cookie'] );
	}

	public function test_transport_rules() {
		$this->assertSame( 'internal', Request_Tester::transport( $this->spec() ) );
		$this->assertSame( 'http', Request_Tester::transport( $this->spec( array( 'auth' => array( 'type' => 'app_password' ) ) ) ) );
		$this->assertWPError( Request_Tester::transport( $this->spec( array( 'mode' => 'http' ) ) ), 'Session cookies are never sent over HTTP' );
		$this->assertWPError( Request_Tester::transport( $this->spec( array( 'url' => 'https://api.example.com/', 'mode' => 'internal' ) ) ) );
		$this->assertWPError( Request_Tester::transport( $this->spec( array( 'url' => 'https://api.example.com/' ) ) ) );
	}

	public function test_external_request_blocked_by_default_policy() {
		$r = Request_Tester::execute( $this->spec( array( 'url' => 'https://api.example.com/', 'auth' => array( 'type' => 'bearer', 'token' => 't' ) ) ) );
		$this->assertWPError( $r );
		$this->assertSame( 'wprat_external_disabled', $r->get_error_code() );
	}

	public function test_ssrf_blocked_even_when_external_enabled() {
		$this->settings( array( 'external_policy' => 'public' ) );
		$sent = false;
		add_filter( 'pre_http_request', function () use ( &$sent ) {
			$sent = true;
			return new WP_Error( 'x', 'should not happen' );
		} );
		$r = Request_Tester::execute( $this->spec( array( 'url' => 'https://169.254.169.254/latest/meta-data/', 'auth' => array( 'type' => 'none' ), 'mode' => 'http' ) ) );
		$this->assertWPError( $r );
		$this->assertFalse( $sent, 'No HTTP request may be sent to a blocked address.' );
	}

	public function test_external_http_with_mocked_transport_and_redirect_validation() {
		$this->settings( array( 'external_policy' => 'public' ) );
		add_filter( 'wprat_pre_resolve_host', static fn( $p, $h ) => 'api.example.com' === $h ? array( '93.184.216.34' ) : array( '127.0.0.1' ), 10, 2 );
		$calls = array();
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) use ( &$calls ) {
				$calls[] = array( $url, $args );
				if ( false !== strpos( $url, '/start' ) ) {
					return array( 'headers' => array( 'location' => 'https://internal.test/admin' ), 'body' => '', 'response' => array( 'code' => 302, 'message' => 'Found' ), 'cookies' => array() );
				}
				return array( 'headers' => array( 'content-type' => 'application/json' ), 'body' => '{"ok":true}', 'response' => array( 'code' => 200, 'message' => 'OK' ), 'cookies' => array() );
			},
			10,
			3
		);
		$r = Request_Tester::execute( $this->spec( array( 'url' => 'https://api.example.com/data', 'auth' => array( 'type' => 'bearer', 'token' => 'tok' ) ) ) );
		$this->assertSame( 200, $r['status'] );
		$this->assertTrue( $r['is_json'] );
		$this->assertTrue( $calls[0][1]['sslverify'] );
		$this->assertSame( 0, $calls[0][1]['redirection'] );
		$this->assertSame( 'Bearer tok', $calls[0][1]['headers']['Authorization'] );

		// Redirect to an internal address is refused.
		$r = Request_Tester::execute( $this->spec( array( 'url' => 'https://api.example.com/start', 'auth' => array( 'type' => 'bearer', 'token' => 'tok' ) ) ) );
		$this->assertWPError( $r );
		$this->assertSame( 'wprat_redirect', $r->get_error_code() );
	}

	public function test_secrets_are_not_persisted() {
		$s = $this->spec( array( 'auth' => array( 'type' => 'app_password', 'username' => 'admin', 'password' => 'abcd efgh' ), 'headers' => array( array( 'key' => 'Authorization', 'value' => 'Bearer sekret' ) ) ) );
		$stored = wp_json_encode( Request_Tester::storable( $s ) );
		$this->assertStringNotContainsString( 'abcd efgh', $stored );
		$this->assertStringNotContainsString( 'sekret', $stored );
		$this->assertStringContainsString( 'admin', $stored );
	}

	public function test_tester_runs_are_logged_with_source() {
		wp_set_current_user( self::$admin );
		Request_Tester::execute( $this->spec() );
		$q = \WPRAT\Modules\Api_Logs::query( array( 'source' => 'tester' ) );
		$this->assertSame( 1, $q['total'] );
	}

	public function test_endpoint_discovery() {
		$inv = \WPRAT\Modules\Endpoint_Explorer::inventory();
		$routes = wp_list_pluck( $inv['items'], 'route' );
		$this->assertContains( '/wp/v2/posts', $routes );
		$this->assertContains( '/wprat/v1/whoami', $routes );
		$this->assertContains( 'wp/v2', $inv['namespaces'] );
		$posts = $inv['items'][ array_search( '/wp/v2/posts', $routes, true ) ];
		$this->assertContains( 'GET', $posts['methods'] );
		$this->assertContains( 'POST', $posts['methods'] );
		$this->assertNotEmpty( $posts['args'] );
		$this->assertSame( 'check', $posts['auth'] );
		$this->assertSame( 0, $posts['observed_count'] );
	}

	public function test_explorer_never_executes_permission_callbacks() {
		$called = false;
		add_action(
			'rest_api_init',
			function () use ( &$called ) {
				register_rest_route( 'probe/v1', '/x', array( 'methods' => 'GET', 'callback' => '__return_null', 'permission_callback' => function () use ( &$called ) {
					$called = true;
					return true;
				} ) );
			}
		);
		$GLOBALS['wp_rest_server'] = null;
		$inv = \WPRAT\Modules\Endpoint_Explorer::inventory();
		$this->assertContains( '/probe/v1/x', wp_list_pluck( $inv['items'], 'route' ) );
		$this->assertFalse( $called );
	}

	public function test_explorer_distinguishes_observed_routes() {
		wp_set_current_user( self::$admin );
		$post = self::factory()->post->create();
		$this->serve( 'GET', '/wp/v2/posts/' . $post );
		$inv  = \WPRAT\Modules\Endpoint_Explorer::inventory();
		$item = wp_list_filter( $inv['items'], array( 'route' => '/wp/v2/posts/(?P<id>[\d]+)' ) );
		$this->assertSame( 1, reset( $item )['observed_count'] );
	}

	public function test_openapi_and_markdown_generation() {
		$doc = \WPRAT\Modules\Docs_Generator::openapi( array( 'wp/v2' ) );
		$this->assertSame( '3.0.3', $doc['openapi'] );
		$paths = (array) $doc['paths'];
		$this->assertArrayHasKey( '/wp/v2/posts/{id}', $paths );
		$this->assertArrayHasKey( 'get', $paths['/wp/v2/posts'] );
		$this->assertArrayHasKey( 'requestBody', $paths['/wp/v2/posts']['post'] );
		$this->assertNotFalse( wp_json_encode( $doc ) );
		$md = \WPRAT\Modules\Docs_Generator::markdown( array( 'wprat/v1' ) );
		$this->assertStringContainsString( '/wprat/v1/whoami', $md );
		$this->assertStringNotContainsString( '/wp/v2/posts', $md );
	}
}
