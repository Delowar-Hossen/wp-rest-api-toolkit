<?php
/**
 * API change detector: snapshots every registered route (methods + argument names)
 * after plugin/theme/core updates and daily, and records what was added, removed or
 * changed — an "API changelog" so integrations don't break by surprise.
 *
 * @package WPRAT
 */

namespace WPRAT\Modules;

use WPRAT\Admin\Ajax;
use WPRAT\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Change detector.
 */
final class Change_Detector {

	public const HOOK = 'wprat_take_snapshot';

	/**
	 * Register.
	 */
	public function register(): void {
		add_action( self::HOOK, array( __CLASS__, 'snapshot' ) );
		add_action( 'upgrader_process_complete', static fn() => self::schedule( 'After an update' ), 20 );
		add_action( 'activated_plugin', static fn( $p ) => self::schedule( 'Plugin activated: ' . dirname( (string) $p ) ) );
		add_action( 'deactivated_plugin', static fn( $p ) => self::schedule( 'Plugin deactivated: ' . dirname( (string) $p ) ) );
		add_action( 'switch_theme', static fn( $n ) => self::schedule( 'Theme switched: ' . $n ) );
		add_action( \WPRAT\Cron::HOOK, static fn() => self::snapshot( 'Daily check' ) );
	}

	/**
	 * AJAX.
	 */
	public function register_ajax(): void {
		Ajax::add( 'changes_list', array( $this, 'ajax_list' ) );
		Ajax::add( 'changes_snapshot', array( $this, 'ajax_snapshot' ) );
	}

	/**
	 * Schedule a snapshot in a fresh request (routes are only complete after rest_api_init).
	 *
	 * @param string $reason Reason.
	 */
	public static function schedule( string $reason ): void {
		if ( ! wp_next_scheduled( self::HOOK, array( $reason ) ) ) {
			wp_schedule_single_event( time() + 60, self::HOOK, array( $reason ) );
		}
	}

	/**
	 * Current route signature map: route => "METHODS|arg1,arg2".
	 */
	public static function current(): array {
		$out = array();
		foreach ( rest_get_server()->get_routes() as $route => $handlers ) {
			$methods = array();
			$args    = array();
			foreach ( $handlers as $h ) {
				$methods = array_merge( $methods, array_keys( array_filter( (array) ( $h['methods'] ?? array() ) ) ) );
				$args    = array_merge( $args, array_keys( (array) ( $h['args'] ?? array() ) ) );
			}
			$methods = array_unique( $methods );
			$args    = array_unique( $args );
			sort( $methods );
			sort( $args );
			$out[ $route ] = implode( ',', $methods ) . '|' . implode( ',', $args );
		}
		ksort( $out );
		return $out;
	}

	/**
	 * Take a snapshot; stores a row only when something changed (or when forced).
	 *
	 * @param string $reason Reason.
	 * @param bool   $force  Store even when unchanged.
	 * @return array|null The stored diff, or null when nothing changed.
	 */
	public static function snapshot( $reason = 'Manual', bool $force = false ): ?array {
		global $wpdb;
		$t    = Database::table( 'snapshots' );
		$now  = self::current();
		$hash = md5( (string) wp_json_encode( $now ) );
		$last = $wpdb->get_row( "SELECT routes, routes_hash FROM {$t} ORDER BY id DESC LIMIT 1" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		if ( $last && $last->routes_hash === $hash && ! $force ) {
			return null;
		}
		$prev    = $last ? (array) json_decode( (string) $last->routes, true ) : array();
		$added   = $last ? array_values( array_diff( array_keys( $now ), array_keys( $prev ) ) ) : array();
		$removed = $last ? array_values( array_diff( array_keys( $prev ), array_keys( $now ) ) ) : array();
		$changed = array();
		foreach ( array_intersect_key( $now, $prev ) as $route => $sig ) {
			if ( $prev[ $route ] !== $sig ) {
				list( $pm, $pa ) = array_pad( explode( '|', (string) $prev[ $route ] ), 2, '' );
				list( $nm, $na ) = array_pad( explode( '|', $sig ), 2, '' );
				$changed[]       = array(
					'route'           => $route,
					'methods_added'   => array_values( array_diff( array_filter( explode( ',', $nm ) ), array_filter( explode( ',', $pm ) ) ) ),
					'methods_removed' => array_values( array_diff( array_filter( explode( ',', $pm ) ), array_filter( explode( ',', $nm ) ) ) ),
					'args_added'      => array_values( array_diff( array_filter( explode( ',', $na ) ), array_filter( explode( ',', $pa ) ) ) ),
					'args_removed'    => array_values( array_diff( array_filter( explode( ',', $pa ) ), array_filter( explode( ',', $na ) ) ) ),
				);
			}
		}
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$t,
			array(
				'reason'      => substr( sanitize_text_field( (string) $reason ), 0, 190 ),
				'routes_hash' => $hash,
				'route_count' => count( $now ),
				'routes'      => wp_json_encode( $now ),
				'added'       => wp_json_encode( $added ),
				'removed'     => wp_json_encode( $removed ),
				'changed'     => wp_json_encode( $changed ),
				'created_at'  => Database::now(),
			)
		);
		// Keep the last 100 snapshots.
		$wpdb->query( "DELETE FROM {$t} WHERE id NOT IN (SELECT id FROM (SELECT id FROM {$t} ORDER BY id DESC LIMIT 100) keep)" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery

		$breaking = array_merge( $removed, array_column( array_filter( $changed, static fn( $c ) => $c['methods_removed'] || $c['args_removed'] ), 'route' ) );
		if ( $breaking ) {
			Alerts::send( 'api_changed', __( 'REST API routes removed or changed', 'wp-rest-api-toolkit' ), array_merge( array( (string) $reason ), array_slice( $breaking, 0, 20 ) ), 'warning' );
		}
		return array(
			'added'   => $added,
			'removed' => $removed,
			'changed' => $changed,
		);
	}

	/**
	 * AJAX: list snapshots (newest first).
	 */
	public function ajax_list(): void {
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT id, reason, route_count, added, removed, changed, created_at FROM ' . Database::table( 'snapshots' ) . ' ORDER BY id DESC LIMIT 50', ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
		$rows = is_array( $rows ) ? $rows : array();
		foreach ( $rows as &$r ) {
			foreach ( array( 'added', 'removed', 'changed' ) as $k ) {
				$r[ $k ] = (array) json_decode( (string) $r[ $k ], true );
			}
		}
		wp_send_json_success( array( 'items' => $rows ) );
	}

	/**
	 * AJAX: take a snapshot now.
	 */
	public function ajax_snapshot(): void {
		$d = self::snapshot( __( 'Manual snapshot', 'wp-rest-api-toolkit' ) );
		wp_send_json_success(
			array(
				'changed' => null !== $d,
				'message' => null === $d ? __( 'No changes since the last snapshot.', 'wp-rest-api-toolkit' ) : __( 'Snapshot saved.', 'wp-rest-api-toolkit' ),
			)
		);
	}
}
