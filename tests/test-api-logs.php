<?php
/**
 * Logging, filtering, exports, dashboard stats, inspection.
 *
 * @package WPRAT
 */

use WPRAT\Modules\Api_Logs;

/**
 * Logging tests.
 */
class Test_Api_Logs extends WPRAT_TestCase {

	public function test_rest_requests_are_logged() {
		wp_set_current_user( self::$admin );
		$this->serve( 'GET', '/wp/v2/posts' );
		$this->serve( 'GET', '/wp/v2/nope-route' );
		$q = Api_Logs::query( array() );
		$this->assertSame( 2, $q['total'] );
		$routes = wp_list_pluck( $q['items'], 'route' );
		$this->assertContains( '/wp/v2/posts', $routes );
		$errors = Api_Logs::query( array( 'status' => 'errors' ) );
		$this->assertSame( 1, $errors['total'] );
		$this->assertSame( 'rest_no_route', $errors['items'][0]['error_code'] );
		$this->assertSame( (string) self::$admin, (string) $q['items'][0]['user_id'] );
		$this->assertSame( 'wp/v2', $q['items'][0]['namespace'] );
		$this->assertSame( get_userdata( self::$admin )->user_login, $q['items'][0]['user'], 'User login must be attached to each row.' );
	}

	public function test_logging_does_not_change_responses() {
		$plain = rest_get_server()->dispatch( new WP_REST_Request( 'GET', '/wp/v2/types' ) )->get_data();
		$this->assertSame( $plain, $this->serve( 'GET', '/wp/v2/types' )->get_data() );
	}

	public function test_logging_can_be_disabled() {
		$this->settings( array( 'logging_enabled' => false, 'security_enabled' => false ) );
		$this->serve( 'GET', '/wp/v2/posts' );
		$this->assertSame( 0, $this->count_rows( 'logs' ) );
	}

	public function test_excluded_routes_are_skipped() {
		$this->settings( array( 'excluded_routes' => '/wp/v2/types' ) );
		$this->serve( 'GET', '/wp/v2/types' );
		$this->serve( 'GET', '/wp/v2/posts' );
		$this->assertSame( 1, $this->count_rows( 'logs' ) );
	}

	public function test_sampling_always_keeps_errors() {
		$this->settings( array( 'log_sample_rate' => 1 ) );
		add_filter( 'wp_rand', '__return_zero' );
		for ( $i = 0; $i < 5; $i++ ) {
			$this->serve( 'GET', '/wp/v2/does-not-exist' );
		}
		$this->assertSame( 5, Api_Logs::query( array( 'status' => '404' ) )['total'] );
	}

	public function test_filters() {
		$this->seed();
		$this->assertSame( 2, Api_Logs::query( array( 'method' => 'POST' ) )['total'] );
		$this->assertSame( 1, Api_Logs::query( array( 'status' => '500' ) )['total'] );
		$this->assertSame( 2, Api_Logs::query( array( 'status' => '4xx' ) )['total'] );
		$this->assertSame( 3, Api_Logs::query( array( 'route' => '/wp/v2/posts' ) )['total'] );
		$this->assertSame( 1, Api_Logs::query( array( 'user_id' => '7' ) )['total'] );
		$this->assertSame( 1, Api_Logs::query( array( 'search' => 'boom' ) )['total'] );
		$this->assertSame( 1, Api_Logs::query( array( 'slow' => '1' ) )['total'] );
		$this->assertSame( 1, Api_Logs::query( array( 'from' => '2020-01-01', 'to' => '2020-01-31' ) )['total'] );
		// Hostile input is treated as data.
		$this->assertSame( 0, Api_Logs::query( array( 'search' => "' OR 1=1 -- " ) )['total'] );
		$this->assertSame( 6, Api_Logs::query( array( 'method' => 'GET; DROP TABLE x' ) )['total'] );
	}

	public function test_pagination_and_sorting() {
		$this->seed();
		$p = Api_Logs::query( array(), 2, 4, 'duration_ms', 'ASC' );
		$this->assertSame( 6, $p['total'] );
		$this->assertCount( 2, $p['items'] );
		$this->assertSame( 2, $p['pages'] );
		$p = Api_Logs::query( array(), 1, 1, 'duration_ms; DROP', 'DESC' );
		$this->assertCount( 1, $p['items'] );
	}

	public function test_csv_export() {
		$this->seed();
		$out = fopen( 'php://memory', 'w+' );
		Api_Logs::stream( 'csv', array( 'method' => 'POST' ), $out );
		rewind( $out );
		$rows = array();
		while ( ( $r = fgetcsv( $out, 0, ',', '"', '\\' ) ) !== false ) {
			$rows[] = $r;
		}
		$this->assertSame( Api_Logs::EXPORT_COLUMNS, $rows[0] );
		$this->assertCount( 3, $rows );
		// Formula injection is neutralised.
		$joined = implode( '|', array_merge( ...$rows ) );
		$this->assertStringContainsString( "'=cmd", $joined );
	}

	public function test_json_export() {
		$this->seed();
		$out = fopen( 'php://memory', 'w+' );
		Api_Logs::stream( 'json', array(), $out );
		rewind( $out );
		$data = json_decode( stream_get_contents( $out ), true );
		$this->assertCount( 6, $data );
		$this->assertArrayHasKey( 'request_id', $data[0] );
	}

	public function test_dashboard_stats_use_real_data() {
		$this->assertFalse( \WPRAT\Modules\Dashboard::stats( \WPRAT\Modules\Dashboard::range( '7d' ) )['has_data'] );
		$this->serve( 'GET', '/wp/v2/posts' );
		$this->serve( 'GET', '/wp/v2/missing' );
		$s = \WPRAT\Modules\Dashboard::stats( \WPRAT\Modules\Dashboard::range( 'today' ) );
		$this->assertSame( 2, $s['cards']['total'] );
		$this->assertSame( 1, $s['cards']['success'] );
		$this->assertSame( 1, $s['cards']['failed'] );
		$this->assertSame( 'hour', $s['range']['bucket'] );
		$this->assertSame( 2, array_sum( wp_list_pluck( $s['series'], 'total' ) ) );
	}

	public function test_custom_range_validation() {
		$r = \WPRAT\Modules\Dashboard::range( 'custom', '2026-01-01', '2026-01-10' );
		$this->assertSame( '2026-01-01 00:00:00', $r['from'] );
		$bad = \WPRAT\Modules\Dashboard::range( 'custom', 'nope', '2026-01-10' );
		$this->assertSame( '7d', $bad['range'] );
	}

	public function test_inspection_is_opt_in_and_redacted() {
		$this->serve( 'GET', '/wp/v2/posts' );
		$this->assertSame( 0, $this->count_rows( 'inspections' ) );

		$this->settings( array( 'inspection_enabled' => true ) );
		$req = new WP_REST_Request( 'GET', '/wp/v2/posts' );
		$req->set_header( 'Authorization', 'Basic c2VjcmV0OnNlY3JldA==' );
		$req->set_header( 'Cookie', 'wordpress_logged_in=abc' );
		$req->set_header( 'X-Custom', 'visible' );
		$req->set_query_params( array( 'api_key' => 'k-123', 'per_page' => '5', 'email' => 'a@b.c' ) );
		apply_filters( 'rest_post_dispatch', rest_get_server()->dispatch( $req ), rest_get_server(), $req );

		global $wpdb;
		$row = $wpdb->get_row( 'SELECT * FROM ' . \WPRAT\Database::table( 'inspections' ), ARRAY_A );
		$this->assertNotEmpty( $row );
		$h = json_decode( $row['request_headers'], true );
		$q = json_decode( $row['query_params'], true );
		$this->assertSame( '[REDACTED]', $h['authorization'] );
		$this->assertSame( '[REDACTED]', $h['cookie'] );
		$this->assertSame( 'visible', $h['x-custom'] );
		$this->assertSame( '[REDACTED]', $q['api_key'] );
		$this->assertSame( '[REDACTED]', $q['email'] );
		$this->assertEquals( 5, $q['per_page'] );
		$this->assertSame( '', $row['request_body'] );
		$this->assertStringNotContainsString( 'c2VjcmV0', implode( '', $row ) );
	}

	/**
	 * Seed six known log rows.
	 */
	private function seed(): void {
		$base = array( 'namespace' => 'wp/v2', 'response_size' => 10, 'source' => 'rest', 'auth_method' => 'none', 'error_code' => '', 'error_message' => '', 'is_slow' => 0, 'user_id' => 0, 'created_at' => \WPRAT\Database::now() );
		$rows = array(
			array( 'method' => 'GET', 'route' => '/wp/v2/posts', 'status_code' => 200, 'duration_ms' => 5 ),
			array( 'method' => 'POST', 'route' => '/wp/v2/posts', 'status_code' => 201, 'duration_ms' => 9, 'user_id' => 7 ),
			array( 'method' => 'POST', 'route' => '/wp/v2/posts/1', 'status_code' => 400, 'duration_ms' => 3, 'error_message' => '=cmd|boom' ),
			array( 'method' => 'GET', 'route' => '/wp/v2/users', 'status_code' => 401, 'duration_ms' => 2 ),
			array( 'method' => 'DELETE', 'route' => '/wp/v2/pages/2', 'status_code' => 500, 'duration_ms' => 3000, 'is_slow' => 1 ),
			array( 'method' => 'GET', 'route' => '/wc/v3/orders', 'status_code' => 200, 'duration_ms' => 15, 'created_at' => '2020-01-15 10:00:00' ),
		);
		foreach ( $rows as $r ) {
			\WPRAT\Logger::insert_log( array_merge( $base, array( 'request_id' => wp_generate_uuid4() ), $r ) );
		}
	}
}
