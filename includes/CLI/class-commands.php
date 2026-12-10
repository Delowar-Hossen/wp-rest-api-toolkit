<?php
/**
 * WP-CLI commands: wp rest-toolkit <command>.
 *
 * @package WPRAT
 */

namespace WPRAT\CLI;

use WP_CLI;
use WPRAT\Cron;
use WPRAT\Database;
use WPRAT\Migration;
use WPRAT\Modules\Api_Logs;
use WPRAT\Modules\Auth_Manager;
use WPRAT\Modules\Dashboard;
use WPRAT\Modules\Docs_Generator;
use WPRAT\Modules\Endpoint_Explorer;

defined( 'ABSPATH' ) || exit;

/**
 * Manage the WP REST API Toolkit from the command line.
 */
final class Commands {

	/**
	 * Register.
	 */
	public static function register(): void {
		WP_CLI::add_command( 'rest-toolkit', self::class );
	}

	/**
	 * List registered REST routes.
	 *
	 * ## OPTIONS
	 *
	 * [--namespace=<namespace>]
	 * : Only routes in this namespace.
	 *
	 * [--format=<format>]
	 * : table, json, csv, yaml, count. Default: table.
	 *
	 * @param array $args  Args.
	 * @param array $assoc Assoc args.
	 */
	public function routes( $args, $assoc ): void {
		$inv  = Endpoint_Explorer::inventory();
		$rows = array();
		$ns   = $assoc['namespace'] ?? '';
		foreach ( $inv['items'] as $i ) {
			if ( $ns && $i['namespace'] !== $ns ) {
				continue;
			}
			$rows[] = array(
				'route'     => $i['route'],
				'namespace' => $i['namespace'],
				'methods'   => implode( ',', $i['methods'] ),
				'auth'      => $i['auth'],
				'observed'  => $i['observed_count'],
			);
		}
		WP_CLI\Utils\format_items( $assoc['format'] ?? 'table', $rows, array( 'route', 'namespace', 'methods', 'auth', 'observed' ) );
	}

	/**
	 * Show request statistics.
	 *
	 * ## OPTIONS
	 *
	 * [--range=<range>]
	 * : today, 7d or 30d. Default: 7d.
	 *
	 * @param array $args  Args.
	 * @param array $assoc Assoc args.
	 */
	public function stats( $args, $assoc ): void {
		$s    = Dashboard::stats( Dashboard::range( $assoc['range'] ?? '7d' ) );
		$rows = array();
		foreach ( $s['cards'] as $k => $v ) {
			$rows[] = array(
				'metric' => $k,
				'value'  => null === $v ? '-' : $v,
			);
		}
		WP_CLI\Utils\format_items( 'table', $rows, array( 'metric', 'value' ) );
	}

	/**
	 * Manage activity logs.
	 *
	 * ## OPTIONS
	 *
	 * <action>
	 * : list, export or purge.
	 *
	 * [--status=<status>]
	 * : Filter, e.g. 404, 4xx, errors.
	 *
	 * [--method=<method>]
	 * : Filter by HTTP method.
	 *
	 * [--limit=<n>]
	 * : Rows for list. Default 20.
	 *
	 * [--format=<format>]
	 * : list: table|json|csv. export: csv|json.
	 *
	 * [--older-than=<days>]
	 * : purge: delete entries older than N days (default: retention setting).
	 *
	 * [--yes]
	 * : Skip confirmation for purge.
	 *
	 * @param array $args  Args.
	 * @param array $assoc Assoc args.
	 */
	public function logs( $args, $assoc ): void {
		$action  = $args[0] ?? 'list';
		$filters = array_intersect_key( $assoc, array_flip( array( 'status', 'method', 'route', 'from', 'to' ) ) );
		if ( 'list' === $action ) {
			$q = Api_Logs::query( $filters, 1, (int) ( $assoc['limit'] ?? 20 ) );
			WP_CLI\Utils\format_items( $assoc['format'] ?? 'table', $q['items'], array( 'id', 'created_at', 'method', 'route', 'status_code', 'duration_ms', 'user' ) );
			WP_CLI::log( sprintf( '%d matching entries.', $q['total'] ) );
		} elseif ( 'export' === $action ) {
			$format = ( $assoc['format'] ?? 'csv' ) === 'json' ? 'json' : 'csv';
			Api_Logs::stream( $format, $filters, STDOUT );
		} elseif ( 'purge' === $action ) {
			WP_CLI::confirm( 'Delete old log, inspection and security records?', $assoc );
			$res = Cron::cleanup( isset( $assoc['older-than'] ) ? (int) $assoc['older-than'] : null );
			WP_CLI::success( sprintf( 'Deleted %d records.', array_sum( $res ) ) );
		} else {
			WP_CLI::error( 'Unknown action. Use list, export or purge.' );
		}
	}

	/**
	 * Manage toolkit API keys.
	 *
	 * ## OPTIONS
	 *
	 * <action>
	 * : list, create, revoke, regenerate.
	 *
	 * [<id>]
	 * : Credential id (revoke/regenerate).
	 *
	 * [--name=<name>]
	 * : Name (create).
	 *
	 * [--user=<user>]
	 * : User id or login the key acts as (create).
	 *
	 * [--scope=<scope>]
	 * : read or read_write. Default read.
	 *
	 * [--namespaces=<list>]
	 * : Comma-separated namespaces the key may access.
	 *
	 * [--expires=<Y-m-d>]
	 * : Expiration date.
	 *
	 * @param array $args  Args.
	 * @param array $assoc Assoc args.
	 */
	public function credentials( $args, $assoc ): void {
		$action = $args[0] ?? 'list';
		switch ( $action ) {
			case 'list':
				WP_CLI\Utils\format_items( 'table', Auth_Manager::all(), array( 'id', 'name', 'key_prefix', 'user', 'scope', 'status', 'expires_at', 'last_used_at' ) );
				return;
			case 'create':
				$user = get_user_by( is_numeric( $assoc['user'] ?? '' ) ? 'id' : 'login', $assoc['user'] ?? '' );
				if ( ! $user ) {
					WP_CLI::error( 'Pass --user=<id|login>.' );
				}
				$r = Auth_Manager::create(
					array(
						'name'               => $assoc['name'] ?? '',
						'user_id'            => $user->ID,
						'scope'              => $assoc['scope'] ?? 'read',
						'allowed_namespaces' => $assoc['namespaces'] ?? '',
						'expires_at'         => $assoc['expires'] ?? '',
					)
				);
				if ( is_wp_error( $r ) ) {
					WP_CLI::error( $r->get_error_message() );
				}
				WP_CLI::success( 'Created credential #' . $r['id'] . '. Store this key now; it cannot be shown again:' );
				WP_CLI::line( $r['token'] );
				return;
			case 'revoke':
				$r = Auth_Manager::revoke( (int) ( $args[1] ?? 0 ) );
				is_wp_error( $r ) ? WP_CLI::error( $r->get_error_message() ) : WP_CLI::success( 'Revoked.' );
				return;
			case 'regenerate':
				$r = Auth_Manager::regenerate( (int) ( $args[1] ?? 0 ) );
				if ( is_wp_error( $r ) ) {
					WP_CLI::error( $r->get_error_message() );
				}
				WP_CLI::success( 'Regenerated. New key:' );
				WP_CLI::line( $r['token'] );
				return;
		}
		WP_CLI::error( 'Unknown action.' );
	}

	/**
	 * Generate API documentation.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : openapi or markdown. Default openapi.
	 *
	 * [--namespace=<list>]
	 * : Comma-separated namespaces.
	 *
	 * @param array $args  Args.
	 * @param array $assoc Assoc args.
	 */
	public function docs( $args, $assoc ): void {
		$ns = array_filter( array_map( 'trim', explode( ',', (string) ( $assoc['namespace'] ?? '' ) ) ) );
		if ( 'markdown' === ( $assoc['format'] ?? 'openapi' ) ) {
			WP_CLI::line( Docs_Generator::markdown( $ns ) );
			return;
		}
		WP_CLI::line( (string) wp_json_encode( Docs_Generator::openapi( $ns ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
	}

	/**
	 * Show database/table status, or re-run migrations.
	 *
	 * ## OPTIONS
	 *
	 * [--migrate]
	 * : Re-run the installer (safe, non-destructive).
	 *
	 * @param array $args  Args.
	 * @param array $assoc Assoc args.
	 */
	public function db( $args, $assoc ): void {
		if ( isset( $assoc['migrate'] ) ) {
			Migration::upgrade( (string) get_option( Migration::OPTION, '0' ) );
			WP_CLI::success( 'Migrations complete.' );
		}
		$rows = array();
		foreach ( Database::status() as $table => $exists ) {
			$rows[] = array(
				'table'  => $table,
				'exists' => $exists ? 'yes' : 'NO',
			);
		}
		WP_CLI::log( 'Schema version: ' . get_option( Migration::OPTION, 'none' ) );
		WP_CLI\Utils\format_items( 'table', $rows, array( 'table', 'exists' ) );
	}

	/**
	 * Fill the toolkit with realistic demo data (for testing, screenshots and live previews).
	 *
	 * ## OPTIONS
	 *
	 * [--days=<days>]
	 * : Days of history to create (1-30).
	 * ---
	 * default: 7
	 * ---
	 *
	 * [--yes]
	 * : Skip the confirmation.
	 *
	 * ## EXAMPLES
	 *
	 *     wp rest-toolkit demo --days=14 --yes
	 *
	 * @param array $args  Args.
	 * @param array $assoc Assoc args.
	 */
	public function demo( $args, $assoc ): void {
		WP_CLI::confirm( 'This adds demo log entries, security events, saved requests and a custom endpoint to this site. Continue?', $assoc );
		$r = \WPRAT\Demo::seed( (int) ( $assoc['days'] ?? 7 ) );
		WP_CLI::success( sprintf( 'Created %d log entries, %d security events, %d saved requests and %d custom endpoint.', $r['logs'], $r['security'], $r['saved'], $r['endpoints'] ) );
	}
}
