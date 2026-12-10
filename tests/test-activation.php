<?php
/**
 * Activation, deactivation, upgrades, uninstall.
 *
 * @package WPRAT
 */

/**
 * Activation tests.
 */
class Test_Activation extends WPRAT_TestCase {

	public function test_plugin_constants_and_classes_loaded() {
		$this->assertSame( '1.1.0', WPRAT_VERSION );
		$this->assertTrue( class_exists( '\WPRAT\Plugin' ) );
	}

	public function test_activation_creates_all_tables_and_options() {
		\WPRAT\Activator::activate_site();
		foreach ( \WPRAT\Database::status() as $table => $exists ) {
			$this->assertTrue( $exists, "$table should exist" );
		}
		$this->assertSame( WPRAT_DB_VERSION, get_option( 'wprat_db_version' ) );
		$this->assertTrue( get_role( 'administrator' )->has_cap( 'wprat_manage' ) );
		$this->assertNotFalse( wp_next_scheduled( \WPRAT\Cron::HOOK ) );
	}

	public function test_activation_is_idempotent() {
		\WPRAT\Activator::activate_site();
		\WPRAT\Activator::activate_site();
		$this->assertSame( WPRAT_DB_VERSION, get_option( 'wprat_db_version' ) );
	}

	public function test_deactivation_keeps_data_and_unschedules_cron() {
		\WPRAT\Logger::insert_log( $this->entry() );
		\WPRAT\Deactivator::deactivate();
		$this->assertFalse( wp_next_scheduled( \WPRAT\Cron::HOOK ) );
		$this->assertSame( 1, $this->count_rows( 'logs' ) );
		\WPRAT\Cron::schedule();
	}

	public function test_upgrade_from_older_schema_version() {
		update_option( 'wprat_db_version', '0' );
		delete_transient( 'wprat_migrating' );
		\WPRAT\Migration::maybe_upgrade();
		$this->assertSame( WPRAT_DB_VERSION, get_option( 'wprat_db_version' ) );
		$this->assertIsArray( get_option( 'wprat_settings' ) );
	}

	public function test_pending_migrations_are_version_sorted() {
		$pending = \WPRAT\Migration::pending( '0' );
		$this->assertArrayHasKey( '1.1.0', $pending );
		$this->assertSame( array(), \WPRAT\Migration::pending( WPRAT_DB_VERSION ) );
	}

	public function test_admin_menu_requires_capability() {
		wp_set_current_user( self::$subscriber );
		$this->assertFalse( \WPRAT\Capabilities::can_manage() );
		wp_set_current_user( self::$admin );
		$this->assertTrue( \WPRAT\Capabilities::can_manage() );
	}

	public function test_multisite_new_site_gets_tables_when_network_active() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		update_site_option( 'active_sitewide_plugins', array( WPRAT_BASENAME => time() ) );
		$blog_id = self::factory()->blog->create();
		global $wpdb;
		switch_to_blog( $blog_id );
		$prefix = $wpdb->prefix;
		$found  = array();
		$wpdb->suppress_errors( true );
		foreach ( array_keys( \WPRAT\Database::TABLES ) as $key ) {
			// The WP test suite creates TEMPORARY tables, which SHOW TABLES cannot see, so query directly.
			$found[ \WPRAT\Database::table( $key ) ] = false !== $wpdb->query( 'SELECT 1 FROM ' . \WPRAT\Database::table( $key ) . ' LIMIT 1' );
		}
		$wpdb->suppress_errors( false );
		$version = get_option( 'wprat_db_version' );
		restore_current_blog();
		$this->assertStringContainsString( '_' . $blog_id . '_', $prefix );
		$this->assertSame( WPRAT_DB_VERSION, $version );
		foreach ( $found as $table => $exists ) {
			$this->assertTrue( $exists, $table );
		}
		update_site_option( 'active_sitewide_plugins', array() );
	}

	/**
	 * Log entry fixture.
	 */
	private function entry(): array {
		return array(
			'request_id'    => wp_generate_uuid4(),
			'method'        => 'GET',
			'route'         => '/wp/v2/posts',
			'namespace'     => 'wp/v2',
			'status_code'   => 200,
			'duration_ms'   => 12.5,
			'response_size' => 100,
			'user_id'       => 0,
			'source'        => 'rest',
			'auth_method'   => 'none',
			'error_code'    => '',
			'error_message' => '',
			'is_slow'       => 0,
			'created_at'    => \WPRAT\Database::now(),
		);
	}
}
