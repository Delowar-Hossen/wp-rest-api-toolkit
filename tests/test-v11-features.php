<?php
/**
 * Tests for the 1.1 features: access control, rate limits, JWT, headless/CORS, health score,
 * cache, change detector, webhooks, endpoint builder, collections import, alerts.
 *
 * @package WPRAT
 */

use WPRAT\Modules\Access_Control;
use WPRAT\Modules\Alerts;
use WPRAT\Modules\Cache;
use WPRAT\Modules\Change_Detector;
use WPRAT\Modules\Collections;
use WPRAT\Modules\Endpoint_Builder;
use WPRAT\Modules\Headless;
use WPRAT\Modules\Health;
use WPRAT\Modules\Jwt;
use WPRAT\Modules\Webhooks;

/**
 * 1.1 feature tests.
 */
class Test_V11_Features extends WPRAT_TestCase {

	public function set_up() {
		parent::set_up();
		foreach ( array( 'wprat_access', 'wprat_rate_limits', 'wprat_headless', 'wprat_jwt', 'wprat_jwt_secret', 'wprat_alerts', 'wprat_cache', 'wprat_webhooks_active' ) as $o ) {
			delete_option( $o );
		}
		Jwt::reset_runtime();
		wp_set_current_user( 0 );
	}

	public function tear_down() {
		unset( $_SERVER['HTTP_AUTHORIZATION'] );
		remove_all_filters( 'pre_http_request' );
		parent::tear_down();
	}

	/* ---------------------------------------------------------- access control */

	public function test_access_control_is_off_by_default_and_blocks_nothing() {
		$this->assertFalse( Access_Control::config()['enabled'] );
		$r = $this->serve( 'GET', '/wp/v2/users' );
		$this->assertSame( 200, $r->get_status() );
	}

	public function test_route_matching() {
		$this->assertTrue( Access_Control::route_matches( '/wp/v2/*', '/wp/v2/posts' ) );
		$this->assertTrue( Access_Control::route_matches( '/wp/v2/posts/(?P<id>[\d]+)', '/wp/v2/posts/12' ) );
		$this->assertFalse( Access_Control::route_matches( '/wp/v2/posts/(?P<id>[\d]+)', '/wp/v2/posts/abc' ) );
		$this->assertTrue( Access_Control::route_matches( '/wp/v2/users/', '/wp/v2/users' ) );
		$this->assertFalse( Access_Control::route_matches( '/wp/v2/users', '/wp/v2/posts' ) );
	}

	public function test_preview_mode_logs_but_does_not_block() {
		$this->settings( array( 'security_enabled' => true ) );
		Access_Control::save( array( 'enabled' => true, 'mode' => 'preview', 'hide_users' => true ) );
		$r = $this->serve( 'GET', '/wp/v2/users' );
		$this->assertSame( 200, $r->get_status() );
		global $wpdb;
		$this->assertSame( 1, (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . \WPRAT\Database::table( 'security' ) . " WHERE event_type = 'access_preview'" ) ); // phpcs:ignore
	}

	public function test_enforce_hide_users_blocks_anonymous_only() {
		Access_Control::save( array( 'enabled' => true, 'mode' => 'enforce', 'hide_users' => true ) );
		$this->assertSame( 401, $this->serve( 'GET', '/wp/v2/users' )->get_status() );
		$this->assertSame( 200, $this->serve( 'GET', '/wp/v2/posts' )->get_status() );
		wp_set_current_user( self::$subscriber );
		$this->assertSame( 200, $this->serve( 'GET', '/wp/v2/users/me' )->get_status() );
	}

	public function test_admins_are_never_blocked() {
		Access_Control::save(
			array(
				'enabled' => true,
				'mode'    => 'enforce',
				'rules'   => array( array( 'route' => '/wp/v2/*', 'access' => 'api_clients' ) ),
			)
		);
		wp_set_current_user( self::$admin );
		$this->assertSame( 200, $this->serve( 'GET', '/wp/v2/posts' )->get_status() );
		wp_set_current_user( self::$subscriber );
		$this->assertSame( 403, $this->serve( 'GET', '/wp/v2/posts' )->get_status() );
	}

	public function test_require_auth_respects_allowlist_and_specific_rules() {
		Access_Control::save(
			array(
				'enabled'      => true,
				'mode'         => 'enforce',
				'require_auth' => true,
				'allowlist'    => "/oembed/1.0/\n/wp/v2/categories",
				'rules'        => array( array( 'route' => '/wp/v2/posts', 'methods' => array( 'GET' ), 'access' => 'public' ) ),
			)
		);
		$this->assertSame( 401, $this->serve( 'GET', '/wp/v2/pages' )->get_status() );
		$this->assertSame( 200, $this->serve( 'GET', '/wp/v2/categories' )->get_status() );
		$this->assertSame( 200, $this->serve( 'GET', '/wp/v2/posts' )->get_status() );
	}

	public function test_invalid_rule_values_are_sanitized() {
		$c = Access_Control::save(
			array(
				'enabled' => 'yes',
				'mode'    => 'evil',
				'rules'   => array(
					array( 'route' => 'wp/v2/posts', 'access' => 'nope', 'methods' => array( 'get', 'HACK' ), 'roles' => array( 'administrator', 'ghost' ) ),
					array( 'route' => '' ),
				),
			)
		);
		$this->assertSame( 'preview', $c['mode'] );
		$this->assertCount( 1, $c['rules'] );
		$this->assertSame( '/wp/v2/posts', $c['rules'][0]['route'] );
		$this->assertSame( 'logged_in', $c['rules'][0]['access'] );
		$this->assertSame( array( 'GET' ), $c['rules'][0]['methods'] );
		$this->assertSame( array( 'administrator' ), $c['rules'][0]['roles'] );
	}

	public function test_rate_limit_rule_returns_429_with_headers() {
		Access_Control::save_rate_rules( array( array( 'scope' => 'ip', 'route' => '/wp/v2/posts', 'limit' => 2, 'window' => 60 ) ) );
		$this->assertSame( 200, $this->serve( 'GET', '/wp/v2/posts' )->get_status() );
		$second = $this->serve( 'GET', '/wp/v2/posts' );
		$this->assertSame( 200, $second->get_status() );
		$this->assertArrayHasKey( 'X-RateLimit-Limit', $second->get_headers() );
		$third = $this->serve( 'GET', '/wp/v2/posts' );
		$this->assertSame( 429, $third->get_status() );
		$this->assertSame( 200, $this->serve( 'GET', '/wp/v2/pages' )->get_status() );
	}

	public function test_rate_rules_reject_bad_values() {
		$out = Access_Control::save_rate_rules(
			array(
				array( 'limit' => 0, 'window' => 60 ),
				array( 'limit' => 5, 'window' => 7 ),
				array( 'limit' => 5, 'window' => 3600, 'scope' => 'weird' ),
			)
		);
		$this->assertCount( 1, $out );
		$this->assertSame( 'ip', $out[0]['scope'] );
	}

	/* --------------------------------------------------------------------- JWT */

	public function test_jwt_encode_decode_and_tampering() {
		$token  = Jwt::encode( array( 'iss' => home_url(), 'sub' => self::$subscriber, 'exp' => time() + 60, 'nbf' => time() - 1, 'ver' => 0 ) );
		$claims = Jwt::decode( $token );
		$this->assertIsArray( $claims );
		$this->assertSame( self::$subscriber, (int) $claims['sub'] );
		$parts    = explode( '.', $token );
		$payload  = json_decode( Jwt::unb64( $parts[1] ), true );
		$payload['sub'] = self::$admin;
		$forged   = $parts[0] . '.' . Jwt::b64( wp_json_encode( $payload ) ) . '.' . $parts[2];
		$this->assertWPError( Jwt::decode( $forged ) );
		$expired = Jwt::encode( array( 'iss' => home_url(), 'sub' => 1, 'exp' => time() - 5, 'ver' => 0 ) );
		$this->assertWPError( Jwt::decode( $expired ) );
		$none = Jwt::b64( '{"alg":"none","typ":"JWT"}' ) . '.' . $parts[1] . '.';
		$this->assertWPError( Jwt::decode( $none ) );
	}

	public function test_jwt_issue_stores_only_hash_and_authenticates() {
		Jwt::save( array( 'enabled' => true ) );
		$t = Jwt::issue( self::$subscriber, 'phone' );
		global $wpdb;
		$stored = $wpdb->get_var( 'SELECT token_hash FROM ' . \WPRAT\Database::table( 'jwt' ) ); // phpcs:ignore
		$this->assertNotSame( $t['refresh_token'], $stored );
		$this->assertStringNotContainsString( $t['refresh_token'], (string) wp_json_encode( $wpdb->get_results( 'SELECT * FROM ' . \WPRAT\Database::table( 'jwt' ) ) ) ); // phpcs:ignore

		$_SERVER['REQUEST_URI']        = '/wp-json/wp/v2/posts';
		$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $t['access_token'];
		$this->assertSame( self::$subscriber, ( new Jwt() )->authenticate( false ) );
	}

	public function test_jwt_revoke_all_invalidates_access_tokens() {
		Jwt::save( array( 'enabled' => true ) );
		$t = Jwt::issue( self::$subscriber );
		Jwt::revoke_all( self::$subscriber );
		Jwt::reset_runtime();
		$_SERVER['REQUEST_URI']        = '/wp-json/wp/v2/posts';
		$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $t['access_token'];
		$this->assertFalse( ( new Jwt() )->authenticate( false ) );
	}

	public function test_jwt_refresh_rotates_token() {
		Jwt::save( array( 'enabled' => true ) );
		$jwt = new Jwt();
		$t   = Jwt::issue( self::$subscriber );
		$req = new WP_REST_Request( 'POST', '/wprat/v1/auth/refresh' );
		$req->set_param( 'refresh_token', $t['refresh_token'] );
		$new = $jwt->route_refresh( $req );
		$this->assertNotWPError( $new );
		$this->assertNotSame( $t['refresh_token'], $new->get_data()['refresh_token'] );
		// Old refresh token cannot be reused.
		$this->assertWPError( $jwt->route_refresh( $req ) );
	}

	public function test_jwt_login_failure_is_rate_limited() {
		$this->settings( array( 'credential_rate_limit' => 3 ) );
		Jwt::save( array( 'enabled' => true ) );
		$jwt = new Jwt();
		$req = new WP_REST_Request( 'POST', '/wprat/v1/auth/token' );
		$req->set_param( 'username', 'nobody' );
		$req->set_param( 'password', 'wrong' );
		for ( $i = 0; $i < 3; $i++ ) {
			$this->assertSame( 401, $jwt->route_token( $req )->get_error_data()['status'] );
		}
		$this->assertSame( 429, $jwt->route_token( $req )->get_error_data()['status'] );
	}

	/* ---------------------------------------------------------------- headless */

	public function test_cors_only_allows_listed_origins() {
		Headless::save( array( 'cors' => array( 'enabled' => true, 'origins' => "https://app.example.com\nnot a url\nhttp://localhost:3000" ) ) );
		$c = Headless::config();
		$this->assertSame( "https://app.example.com\nhttp://localhost:3000", $c['cors']['origins'] );
		$this->assertArrayHasKey( 'Access-Control-Allow-Origin', Headless::cors_headers( 'https://app.example.com' ) );
		$this->assertSame( array(), Headless::cors_headers( 'https://evil.example.org' ) );
		$check = Headless::cors_check( 'https://evil.example.org', 'GET', array(), false );
		$this->assertFalse( $check['ok'] );
	}

	public function test_sensitive_meta_keys_cannot_be_exposed() {
		$c = Headless::save(
			array(
				'meta' => array(
					'post' => array(
						array( 'key' => 'subtitle', 'alias' => 'subtitle' ),
						array( 'key' => 'api_secret', 'alias' => 'x' ),
						array( 'key' => '_edit_lock', 'alias' => 'y' ),
					),
				),
			)
		);
		$keys = wp_list_pluck( $c['meta']['post'], 'key' );
		$this->assertSame( array( 'subtitle' ), $keys );
	}

	/* ------------------------------------------------------------------ health */

	public function test_health_scan_score_and_fix() {
		$scan = Health::scan();
		$this->assertArrayHasKey( 'score', $scan );
		$this->assertGreaterThanOrEqual( 0, $scan['score'] );
		$this->assertLessThanOrEqual( 100, $scan['score'] );
		$this->assertContains( $scan['grade'], array( 'A', 'B', 'C', 'D', 'F' ) );
		$this->assertTrue( Health::fix( 'hide_users' ) );
		$c = Access_Control::config();
		$this->assertTrue( $c['enabled'] && $c['hide_users'] );
		$this->assertFalse( Health::fix( 'drop_database' ) );
	}

	/* ------------------------------------------------------------------- cache */

	public function test_cache_serves_anonymous_get_and_skips_logged_in() {
		Cache::save( array( 'enabled' => true, 'ttl' => 300 ) );
		$cache = new Cache();
		add_filter( 'rest_pre_dispatch', array( $cache, 'serve' ), 20, 3 );
		add_filter( 'rest_post_dispatch', array( $cache, 'store' ), 50, 3 );
		self::factory()->post->create( array( 'post_title' => 'Cached post' ) );

		$first = $this->serve( 'GET', '/wp/v2/posts' );
		$this->assertSame( 'MISS', $first->get_headers()['X-WPRAT-Cache'] );
		$second = $this->serve( 'GET', '/wp/v2/posts' );
		$this->assertSame( 'HIT', $second->get_headers()['X-WPRAT-Cache'] );
		$this->assertSame( $first->get_data()[0]['id'], $second->get_data()[0]['id'] );

		// Content change invalidates.
		self::factory()->post->create( array( 'post_title' => 'New post' ) );
		$this->assertSame( 'MISS', $this->serve( 'GET', '/wp/v2/posts' )->get_headers()['X-WPRAT-Cache'] );

		// Logged-in users are never cached or served from cache.
		wp_set_current_user( self::$subscriber );
		$this->assertArrayNotHasKey( 'X-WPRAT-Cache', $this->serve( 'GET', '/wp/v2/posts' )->get_headers() );
		// Excluded routes are never cached.
		wp_set_current_user( 0 );
		$this->assertSame( 0, Cache::ttl_for( '/wp/v2/users' ) );
	}

	/* --------------------------------------------------------- change detector */

	public function test_change_detector_records_added_and_removed_routes() {
		$this->assertNotNull( Change_Detector::snapshot( 'first', true ) );
		$this->assertNull( Change_Detector::snapshot( 'same' ) );
		$this->setExpectedIncorrectUsage( 'register_rest_route' );
		register_rest_route( 'demo/v1', '/thing', array( 'methods' => 'GET', 'callback' => '__return_true', 'permission_callback' => '__return_true' ) );
		$d = Change_Detector::snapshot( 'added' );
		$this->assertContains( '/demo/v1/thing', $d['added'] );
		$this->assertSame( 2, $this->count_rows( 'snapshots' ) );
	}

	/* ---------------------------------------------------------------- webhooks */

	public function test_webhook_delivery_is_signed() {
		global $wpdb;
		$wpdb->insert( \WPRAT\Database::table( 'webhooks' ), array( 'name' => 'Test', 'event' => 'post_published', 'url' => 'https://hooks.example.com/in', 'secret' => 'whsec_test', 'enabled' => 1, 'created_at' => \WPRAT\Database::now() ) ); // phpcs:ignore
		$id   = (int) $wpdb->insert_id;
		$seen = array();
		add_filter( 'wprat_pre_resolve_host', static fn() => array( '93.184.216.34' ) );
		add_filter(
			'pre_http_request',
			static function ( $pre, $args, $url ) use ( &$seen ) {
				$seen = array( 'url' => $url, 'args' => $args );
				return array( 'response' => array( 'code' => 200, 'message' => 'OK' ), 'body' => 'ok', 'headers' => array(), 'cookies' => array() );
			},
			10,
			3
		);
		$body = array( 'event' => 'post_published', 'data' => array( 'id' => 5 ) );
		$r    = Webhooks::deliver( $id, $body );
		$this->assertSame( 200, $r['status'] );
		$this->assertSame( Webhooks::signature( (string) wp_json_encode( $body ), 'whsec_test' ), $seen['args']['headers']['X-WPRAT-Signature'] );
		$this->assertTrue( $seen['args']['sslverify'] );
		$this->assertSame( 1, $this->count_rows( 'deliveries' ) );
		remove_all_filters( 'wprat_pre_resolve_host' );
	}

	public function test_webhook_destination_must_be_public_https() {
		$this->assertWPError( \WPRAT\Security::validate_destination( 'http://127.0.0.1/hook' ) );
		$this->assertWPError( \WPRAT\Security::validate_destination( 'https://localhost/hook' ) );
		$this->assertWPError( \WPRAT\Security::validate_destination( 'http://example.com/hook' ) );
	}

	/* -------------------------------------------------------- endpoint builder */

	public function test_endpoint_builder_returns_only_published_selected_fields() {
		self::factory()->post->create( array( 'post_title' => 'Public one', 'post_status' => 'publish' ) );
		self::factory()->post->create( array( 'post_title' => 'Draft one', 'post_status' => 'draft' ) );
		self::factory()->post->create( array( 'post_title' => 'Locked', 'post_status' => 'publish', 'post_password' => 'x' ) );
		$id = Endpoint_Builder::save(
			array(
				'slug'      => 'latest',
				'post_type' => 'post',
				'fields'    => array( 'core' => array( 'id', 'title', 'nope' ), 'meta' => array( array( 'key' => 'secret_token' ) ) ),
				'access'    => 'public',
				'enabled'   => 1,
			)
		);
		$this->assertIsInt( $id );
		$rows = Endpoint_Builder::all();
		$res  = Endpoint_Builder::respond( array_merge( $rows[0], array( 'fields' => wp_json_encode( $rows[0]['fields'] ), 'filters' => wp_json_encode( $rows[0]['filters'] ) ) ), new WP_REST_Request( 'GET', '/wprat-custom/v1/latest' ) );
		$data = $res->get_data();
		$this->assertCount( 1, $data );
		$this->assertSame( array( 'id', 'title' ), array_keys( $data[0] ) );
		$this->assertSame( 'Public one', $data[0]['title'] );
		$this->assertWPError( Endpoint_Builder::save( array( 'slug' => 'latest', 'post_type' => 'post', 'fields' => array( 'core' => array( 'id' ) ) ) ) );
		$this->assertWPError( Endpoint_Builder::allowed( 'logged_in' ) );
	}

	/* ------------------------------------------------------------- collections */

	public function test_postman_import_redacts_secrets_and_keeps_folders() {
		$parsed = Collections::parse(
			array(
				'info' => array( 'name' => 'Shop' ),
				'item' => array(
					array(
						'name' => 'Products',
						'item' => array(
							array(
								'name'    => 'List',
								'request' => array(
									'method' => 'GET',
									'url'    => array( 'raw' => '{{base}}/wp-json/wc/v3/products' ),
									'header' => array( array( 'key' => 'Authorization', 'value' => 'Bearer real-secret-123' ) ),
								),
							),
						),
					),
				),
			)
		);
		$this->assertSame( 'Shop', $parsed['name'] );
		$this->assertCount( 1, $parsed['requests'] );
		$this->assertSame( 'Products', $parsed['requests'][0]['folder'] );
		$this->assertStringNotContainsString( 'real-secret-123', wp_json_encode( $parsed ) );
	}

	public function test_openapi_import_converts_path_params() {
		$parsed = Collections::parse(
			array(
				'openapi' => '3.0.3',
				'info'    => array( 'title' => 'API' ),
				'servers' => array( array( 'url' => 'https://api.example.com' ) ),
				'paths'   => array( '/items/{id}' => array( 'get' => array( 'summary' => 'Get item' ) ) ),
			)
		);
		$this->assertSame( 'https://api.example.com/items/{{id}}', $parsed['requests'][0]['url'] );
		$this->assertWPError( Collections::parse( array( 'foo' => 'bar' ) ) );
	}

	/* ------------------------------------------------------------------ alerts */

	public function test_alerts_validate_channels_and_cooldown() {
		$bad = Alerts::save( array( 'slack_url' => 'https://evil.example.com/hook' ) );
		$this->assertWPError( $bad );
		Alerts::save( array( 'emails' => 'ops@example.com, not-an-email', 'rules' => array( 'attack' => true ) ) );
		$this->assertSame( 'ops@example.com', Alerts::config()['emails'] );
		reset_phpmailer_instance();
		$first  = Alerts::send( 'attack', 'Test alert', array( 'line' ) );
		$second = Alerts::send( 'attack', 'Test alert', array( 'line' ) );
		$this->assertTrue( $first['email'] );
		$this->assertTrue( ! empty( $second['skipped'] ) );
	}

	/* ------------------------------------------------------------ public docs */

	public function test_openapi_route_is_private_until_published() {
		$this->assertSame( 401, $this->serve( 'GET', '/wprat/v1/openapi' )->get_status() );
		$this->settings( array( 'public_docs' => true ) );
		$r = $this->serve( 'GET', '/wprat/v1/openapi' );
		$this->assertSame( 200, $r->get_status() );
		$this->assertSame( '3.0.3', $r->get_data()['openapi'] );
	}

	/* -------------------------------------------------------------------- demo */

	public function test_demo_seed_creates_data() {
		$r = \WPRAT\Demo::seed( 2 );
		$this->assertGreaterThan( 100, $r['logs'] );
		$this->assertSame( $r['logs'], $this->count_rows( 'logs' ) );
		$this->assertSame( 5, $this->count_rows( 'saved' ) );
		$this->assertSame( 1, $this->count_rows( 'endpoints' ) );
	}
}
