<?php
/**
 * Table names and schema definitions.
 *
 * @package WPRAT
 */

namespace WPRAT;

defined( 'ABSPATH' ) || exit;

/**
 * Database schema helper.
 */
final class Database {

	/**
	 * Logical table keys => suffix.
	 */
	public const TABLES = array(
		'logs'        => 'wprat_api_logs',
		'credentials' => 'wprat_credentials',
		'saved'       => 'wprat_saved_requests',
		'inspections' => 'wprat_inspections',
		'security'    => 'wprat_security_events',
		'jwt'         => 'wprat_jwt_tokens',
		'monitors'    => 'wprat_monitors',
		'checks'      => 'wprat_monitor_checks',
		'snapshots'   => 'wprat_route_snapshots',
		'webhooks'    => 'wprat_webhooks',
		'deliveries'  => 'wprat_webhook_deliveries',
		'endpoints'   => 'wprat_custom_endpoints',
	);

	/**
	 * Full table name for the current site.
	 *
	 * @param string $key Logical key.
	 */
	public static function table( string $key ): string {
		global $wpdb;
		return $wpdb->prefix . self::TABLES[ $key ];
	}

	/**
	 * CREATE TABLE statements for dbDelta(). Formatting follows dbDelta's strict rules
	 * (two spaces after PRIMARY KEY, one field per line, KEY instead of INDEX).
	 *
	 * @return string[]
	 */
	public static function schema(): array {
		global $wpdb;
		$c = $wpdb->get_charset_collate();

		$logs        = self::table( 'logs' );
		$credentials = self::table( 'credentials' );
		$saved       = self::table( 'saved' );
		$inspections = self::table( 'inspections' );
		$security    = self::table( 'security' );
		$jwt         = self::table( 'jwt' );
		$monitors    = self::table( 'monitors' );
		$checks      = self::table( 'checks' );
		$snapshots   = self::table( 'snapshots' );
		$webhooks    = self::table( 'webhooks' );
		$deliveries  = self::table( 'deliveries' );
		$endpoints   = self::table( 'endpoints' );

		return array(
			"CREATE TABLE {$logs} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  request_id char(36) NOT NULL DEFAULT '',
  method varchar(10) NOT NULL DEFAULT '',
  route varchar(255) NOT NULL DEFAULT '',
  namespace varchar(100) NOT NULL DEFAULT '',
  status_code smallint(5) unsigned NOT NULL DEFAULT 0,
  duration_ms decimal(10,2) unsigned NOT NULL DEFAULT 0.00,
  response_size int(10) unsigned NOT NULL DEFAULT 0,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  source varchar(20) NOT NULL DEFAULT 'rest',
  auth_method varchar(30) NOT NULL DEFAULT '',
  error_code varchar(100) NOT NULL DEFAULT '',
  error_message varchar(255) NOT NULL DEFAULT '',
  is_slow tinyint(1) unsigned NOT NULL DEFAULT 0,
  db_queries smallint(5) unsigned NOT NULL DEFAULT 0,
  memory_kb int(10) unsigned NOT NULL DEFAULT 0,
  cache_hit tinyint(1) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  PRIMARY KEY  (id),
  KEY request_id (request_id),
  KEY created_at (created_at),
  KEY route_created (route(150),created_at),
  KEY status_created (status_code,created_at),
  KEY method (method),
  KEY user_id (user_id),
  KEY namespace (namespace)
) {$c};",
			"CREATE TABLE {$credentials} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(190) NOT NULL DEFAULT '',
  key_id char(16) NOT NULL DEFAULT '',
  secret_hash char(64) NOT NULL DEFAULT '',
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  scope varchar(20) NOT NULL DEFAULT 'read',
  allowed_namespaces text NULL,
  status varchar(20) NOT NULL DEFAULT 'active',
  expires_at datetime NULL DEFAULT NULL,
  last_used_at datetime NULL DEFAULT NULL,
  use_count bigint(20) unsigned NOT NULL DEFAULT 0,
  created_by bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  revoked_at datetime NULL DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY key_id (key_id),
  KEY status (status),
  KEY user_id (user_id)
) {$c};",
			"CREATE TABLE {$saved} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  name varchar(190) NOT NULL DEFAULT '',
  collection varchar(190) NOT NULL DEFAULT '',
  sort_order int(11) NOT NULL DEFAULT 0,
  method varchar(10) NOT NULL DEFAULT 'GET',
  url text NOT NULL,
  mode varchar(20) NOT NULL DEFAULT 'internal',
  headers longtext NULL,
  query_params longtext NULL,
  body longtext NULL,
  body_type varchar(30) NOT NULL DEFAULT 'none',
  auth_type varchar(30) NOT NULL DEFAULT 'session',
  last_status smallint(5) unsigned NOT NULL DEFAULT 0,
  last_duration_ms decimal(10,2) unsigned NOT NULL DEFAULT 0.00,
  last_response longtext NULL,
  tests longtext NULL,
  last_run_at datetime NULL DEFAULT NULL,
  created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  PRIMARY KEY  (id),
  KEY user_id (user_id),
  KEY collection (user_id,collection),
  KEY updated_at (updated_at)
) {$c};",
			"CREATE TABLE {$inspections} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  log_id bigint(20) unsigned NOT NULL DEFAULT 0,
  request_id char(36) NOT NULL DEFAULT '',
  method varchar(10) NOT NULL DEFAULT '',
  route varchar(255) NOT NULL DEFAULT '',
  status_code smallint(5) unsigned NOT NULL DEFAULT 0,
  duration_ms decimal(10,2) unsigned NOT NULL DEFAULT 0.00,
  response_size int(10) unsigned NOT NULL DEFAULT 0,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  source_ip varchar(45) NOT NULL DEFAULT '',
  user_agent varchar(255) NOT NULL DEFAULT '',
  request_headers longtext NULL,
  query_params longtext NULL,
  request_body longtext NULL,
  response_headers longtext NULL,
  response_meta longtext NULL,
  error_data longtext NULL,
  created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  PRIMARY KEY  (id),
  KEY log_id (log_id),
  KEY request_id (request_id),
  KEY created_at (created_at),
  KEY status_code (status_code)
) {$c};",
			"CREATE TABLE {$security} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  event_type varchar(50) NOT NULL DEFAULT '',
  severity varchar(10) NOT NULL DEFAULT 'info',
  route varchar(255) NOT NULL DEFAULT '',
  method varchar(10) NOT NULL DEFAULT '',
  status_code smallint(5) unsigned NOT NULL DEFAULT 0,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  credential_id bigint(20) unsigned NOT NULL DEFAULT 0,
  ip_hash char(64) NOT NULL DEFAULT '',
  ip_display varchar(45) NOT NULL DEFAULT '',
  message varchar(255) NOT NULL DEFAULT '',
  context longtext NULL,
  created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  PRIMARY KEY  (id),
  KEY event_created (event_type,created_at),
  KEY created_at (created_at),
  KEY ip_hash (ip_hash),
  KEY severity (severity)
) {$c};",
			"CREATE TABLE {$jwt} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  token_hash char(64) NOT NULL DEFAULT '',
  device varchar(190) NOT NULL DEFAULT '',
  expires_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  last_used_at datetime NULL DEFAULT NULL,
  revoked_at datetime NULL DEFAULT NULL,
  created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  PRIMARY KEY  (id),
  UNIQUE KEY token_hash (token_hash),
  KEY user_id (user_id),
  KEY expires_at (expires_at)
) {$c};",
			"CREATE TABLE {$monitors} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(190) NOT NULL DEFAULT '',
  method varchar(10) NOT NULL DEFAULT 'GET',
  url text NOT NULL,
  headers longtext NULL,
  interval_min smallint(5) unsigned NOT NULL DEFAULT 15,
  expected_status smallint(5) unsigned NOT NULL DEFAULT 200,
  max_ms int(10) unsigned NOT NULL DEFAULT 3000,
  contains_text varchar(255) NOT NULL DEFAULT '',
  enabled tinyint(1) unsigned NOT NULL DEFAULT 1,
  state varchar(10) NOT NULL DEFAULT 'pending',
  last_status smallint(5) unsigned NOT NULL DEFAULT 0,
  last_ms decimal(10,2) unsigned NOT NULL DEFAULT 0.00,
  last_error varchar(255) NOT NULL DEFAULT '',
  last_checked_at datetime NULL DEFAULT NULL,
  next_check_at datetime NULL DEFAULT NULL,
  fail_count int(10) unsigned NOT NULL DEFAULT 0,
  created_by bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  PRIMARY KEY  (id),
  KEY next_check (enabled,next_check_at)
) {$c};",
			"CREATE TABLE {$checks} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  monitor_id bigint(20) unsigned NOT NULL DEFAULT 0,
  ok tinyint(1) unsigned NOT NULL DEFAULT 0,
  status_code smallint(5) unsigned NOT NULL DEFAULT 0,
  duration_ms decimal(10,2) unsigned NOT NULL DEFAULT 0.00,
  error varchar(255) NOT NULL DEFAULT '',
  created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  PRIMARY KEY  (id),
  KEY monitor_created (monitor_id,created_at)
) {$c};",
			"CREATE TABLE {$snapshots} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  reason varchar(190) NOT NULL DEFAULT '',
  routes_hash char(32) NOT NULL DEFAULT '',
  route_count int(10) unsigned NOT NULL DEFAULT 0,
  routes longtext NULL,
  added longtext NULL,
  removed longtext NULL,
  changed longtext NULL,
  created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  PRIMARY KEY  (id),
  KEY created_at (created_at)
) {$c};",
			"CREATE TABLE {$webhooks} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(190) NOT NULL DEFAULT '',
  event varchar(60) NOT NULL DEFAULT '',
  url text NOT NULL,
  secret varchar(64) NOT NULL DEFAULT '',
  enabled tinyint(1) unsigned NOT NULL DEFAULT 1,
  last_status smallint(5) unsigned NOT NULL DEFAULT 0,
  last_sent_at datetime NULL DEFAULT NULL,
  created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  PRIMARY KEY  (id),
  KEY event (event,enabled)
) {$c};",
			"CREATE TABLE {$deliveries} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  webhook_id bigint(20) unsigned NOT NULL DEFAULT 0,
  event varchar(60) NOT NULL DEFAULT '',
  status_code smallint(5) unsigned NOT NULL DEFAULT 0,
  duration_ms decimal(10,2) unsigned NOT NULL DEFAULT 0.00,
  error varchar(255) NOT NULL DEFAULT '',
  payload_size int(10) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  PRIMARY KEY  (id),
  KEY webhook_created (webhook_id,created_at)
) {$c};",
			"CREATE TABLE {$endpoints} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  slug varchar(100) NOT NULL DEFAULT '',
  title varchar(190) NOT NULL DEFAULT '',
  post_type varchar(40) NOT NULL DEFAULT 'post',
  fields longtext NULL,
  filters longtext NULL,
  per_page smallint(5) unsigned NOT NULL DEFAULT 10,
  access varchar(20) NOT NULL DEFAULT 'public',
  enabled tinyint(1) unsigned NOT NULL DEFAULT 1,
  created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  PRIMARY KEY  (id),
  UNIQUE KEY slug (slug)
) {$c};",
		);
	}

	/**
	 * Create or update all tables.
	 */
	public static function install(): void {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		foreach ( self::schema() as $sql ) {
			dbDelta( $sql );
		}
	}

	/**
	 * Check which tables exist.
	 *
	 * @return array<string,bool>
	 */
	public static function status(): array {
		global $wpdb;
		$out = array();
		foreach ( array_keys( self::TABLES ) as $key ) {
			$name         = self::table( $key );
			$out[ $name ] = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $name ) ) ) === $name ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		return $out;
	}

	/**
	 * Drop all plugin tables for the current site.
	 */
	public static function drop_tables(): void {
		global $wpdb;
		foreach ( array_keys( self::TABLES ) as $key ) {
			$wpdb->query( 'DROP TABLE IF EXISTS ' . self::table( $key ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
		}
	}

	/**
	 * Multisite: drop tables when a site is deleted.
	 *
	 * @param string[] $tables Tables to drop.
	 * @return string[]
	 */
	public static function drop_tables_for_site( array $tables ): array {
		foreach ( array_keys( self::TABLES ) as $key ) {
			$tables[] = self::table( $key );
		}
		return $tables;
	}

	/**
	 * Current UTC time in MySQL format.
	 */
	public static function now(): string {
		return gmdate( 'Y-m-d H:i:s' );
	}
}
