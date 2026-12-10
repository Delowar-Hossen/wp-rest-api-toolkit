<?php
/**
 * Schema and retention.
 *
 * @package WPRAT
 */

/**
 * Database tests.
 */
class Test_Database extends WPRAT_TestCase {

	public function test_tables_use_site_prefix_and_utf8mb4() {
		global $wpdb;
		$this->assertSame( $wpdb->prefix . 'wprat_api_logs', \WPRAT\Database::table( 'logs' ) );
		$create = $wpdb->get_row( 'SHOW CREATE TABLE ' . \WPRAT\Database::table( 'logs' ), ARRAY_N );
		$this->assertStringContainsString( 'utf8mb4', $create[1] );
	}

	public function test_indexes_exist() {
		global $wpdb;
		$keys = wp_list_pluck( $wpdb->get_results( 'SHOW INDEX FROM ' . \WPRAT\Database::table( 'logs' ) ), 'Key_name' );
		foreach ( array( 'PRIMARY', 'created_at', 'route_created', 'status_created', 'method', 'user_id' ) as $k ) {
			$this->assertContains( $k, $keys );
		}
		$ckeys = wp_list_pluck( $wpdb->get_results( 'SHOW INDEX FROM ' . \WPRAT\Database::table( 'credentials' ) ), 'Key_name' );
		$this->assertContains( 'key_id', $ckeys );
	}

	public function test_schema_sql_file_matches_tables() {
		$sql = file_get_contents( WPRAT_DIR . 'database/schema.sql' );
		foreach ( \WPRAT\Database::TABLES as $suffix ) {
			$this->assertStringContainsString( 'wp_' . $suffix, $sql );
		}
	}

	public function test_retention_cleanup_removes_only_old_rows() {
		global $wpdb;
		$t = \WPRAT\Database::table( 'logs' );
		$wpdb->insert( $t, array( 'route' => '/old', 'created_at' => gmdate( 'Y-m-d H:i:s', time() - 40 * DAY_IN_SECONDS ) ) );
		$wpdb->insert( $t, array( 'route' => '/new', 'created_at' => gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) ) );
		$wpdb->insert( \WPRAT\Database::table( 'security' ), array( 'event_type' => 'x', 'created_at' => gmdate( 'Y-m-d H:i:s', time() - 40 * DAY_IN_SECONDS ) ) );
		$this->settings( array( 'retention' => '30' ) );
		$res = \WPRAT\Cron::cleanup();
		$this->assertSame( 1, $res['logs'] );
		$this->assertSame( 1, $res['security'] );
		$this->assertSame( array( '/new' ), $wpdb->get_col( "SELECT route FROM $t" ) );
	}

	public function test_custom_retention_days() {
		$this->settings( array( 'retention' => 'custom', 'retention_custom_days' => 3 ) );
		$this->assertSame( 3, \WPRAT\Modules\Settings::retention_days() );
		$this->settings( array( 'retention' => '90' ) );
		$this->assertSame( 90, \WPRAT\Modules\Settings::retention_days() );
	}

	public function test_cleanup_expires_credentials() {
		global $wpdb;
		$wpdb->insert(
			\WPRAT\Database::table( 'credentials' ),
			array( 'name' => 'x', 'key_id' => 'AAAAAAAAAAAAAAAA', 'status' => 'active', 'expires_at' => '2001-01-01 00:00:00', 'created_at' => \WPRAT\Database::now(), 'updated_at' => \WPRAT\Database::now() )
		);
		\WPRAT\Cron::cleanup();
		$this->assertSame( 'expired', $wpdb->get_var( 'SELECT status FROM ' . \WPRAT\Database::table( 'credentials' ) ) );
	}
}
