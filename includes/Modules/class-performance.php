<?php
/**
 * Performance monitoring: request duration statistics derived from the logs table.
 * Measures REST dispatch time and response payload size only — not CPU, memory or DB time.
 *
 * @package WPRAT
 */

namespace WPRAT\Modules;

use WPRAT\Admin\Ajax;
use WPRAT\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Performance.
 */
final class Performance {

	/**
	 * Register AJAX.
	 */
	public function register(): void {
		Ajax::add( 'performance_stats', array( $this, 'ajax_stats' ) );
	}

	/**
	 * Compute performance metrics.
	 *
	 * @param array $r Range.
	 */
	public static function stats( array $r ): array {
		global $wpdb;
		$t         = Database::table( 'logs' );
		$threshold = (int) Settings::get( 'slow_threshold_ms' );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		$summary = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COUNT(*) AS n, AVG(duration_ms) AS avg_ms, MIN(duration_ms) AS min_ms, MAX(duration_ms) AS max_ms,
					SUM(duration_ms >= %d) AS slow, SUM(status_code >= 400) AS errors, AVG(response_size) AS avg_size
				FROM {$t} WHERE created_at BETWEEN %s AND %s AND duration_ms > 0",
				$threshold,
				$r['from'],
				$r['to']
			),
			ARRAY_A
		);
		$n       = (int) ( $summary['n'] ?? 0 );
		$p50     = null;
		$p95     = null;
		if ( $n > 0 && $n <= 200000 ) {
			$pct = static function ( float $q ) use ( $wpdb, $t, $r, $n ) {
				$offset = max( 0, (int) floor( $q * ( $n - 1 ) ) );
				return (float) $wpdb->get_var( $wpdb->prepare( "SELECT duration_ms FROM {$t} WHERE created_at BETWEEN %s AND %s AND duration_ms > 0 ORDER BY duration_ms LIMIT 1 OFFSET %d", $r['from'], $r['to'], $offset ) );
			};
			$p50 = round( $pct( 0.50 ), 1 );
			$p95 = round( $pct( 0.95 ), 1 );
		}
		$endpoints = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT route, method, COUNT(*) AS c, AVG(duration_ms) AS avg_ms, MAX(duration_ms) AS max_ms,
					SUM(duration_ms >= %d) AS slow, SUM(status_code >= 400) AS errors, AVG(response_size) AS avg_size
				FROM {$t} WHERE created_at BETWEEN %s AND %s GROUP BY route, method ORDER BY avg_ms DESC LIMIT 50",
				$threshold,
				$r['from'],
				$r['to']
			),
			ARRAY_A
		);
		$failing   = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT route, method, COUNT(*) AS c, SUM(status_code >= 400) AS errors, ROUND(100 * SUM(status_code >= 400) / COUNT(*), 1) AS rate
				FROM {$t} WHERE created_at BETWEEN %s AND %s GROUP BY route, method HAVING errors > 0 ORDER BY errors DESC, rate DESC LIMIT 15",
				$r['from'],
				$r['to']
			),
			ARRAY_A
		);
		$slowest   = $wpdb->get_results(
			$wpdb->prepare( "SELECT id, method, route, status_code, duration_ms, response_size, created_at FROM {$t} WHERE created_at BETWEEN %s AND %s AND duration_ms >= %d ORDER BY duration_ms DESC LIMIT 20", $r['from'], $r['to'], $threshold ),
			ARRAY_A
		);
		$fmt       = 'hour' === $r['bucket'] ? '%Y-%m-%d %H:00' : '%Y-%m-%d';
		$trend     = $wpdb->get_results(
			$wpdb->prepare( "SELECT DATE_FORMAT(created_at, %s) AS label, AVG(duration_ms) AS avg_ms, MAX(duration_ms) AS max_ms, COUNT(*) AS n, SUM(status_code >= 400) AS errors FROM {$t} WHERE created_at BETWEEN %s AND %s AND duration_ms > 0 GROUP BY label ORDER BY label", $fmt, $r['from'], $r['to'] ),
			ARRAY_A
		);
		// phpcs:enable

		$round = static function ( array $rows ): array {
			foreach ( $rows as &$row ) {
				foreach ( $row as $k => $v ) {
					if ( is_numeric( $v ) && ! in_array( $k, array( 'route', 'method', 'label', 'created_at' ), true ) ) {
						$row[ $k ] = round( (float) $v, 1 );
					}
				}
			}
			return $rows;
		};

		return array(
			'range'     => $r,
			'enabled'   => (bool) Settings::get( 'performance_enabled' ),
			'threshold' => $threshold,
			'summary'   => array(
				'requests' => $n,
				'avg_ms'   => $n ? round( (float) $summary['avg_ms'], 1 ) : null,
				'min_ms'   => $n ? round( (float) $summary['min_ms'], 1 ) : null,
				'max_ms'   => $n ? round( (float) $summary['max_ms'], 1 ) : null,
				'p50_ms'   => $p50,
				'p95_ms'   => $p95,
				'slow'     => (int) ( $summary['slow'] ?? 0 ),
				'errors'   => (int) ( $summary['errors'] ?? 0 ),
				'avg_size' => $n ? (int) $summary['avg_size'] : null,
			),
			'endpoints' => $round( $endpoints ? $endpoints : array() ),
			'failing'   => $round( $failing ? $failing : array() ),
			'slowest'   => $slowest ? $slowest : array(),
			'trend'     => $round( $trend ? $trend : array() ),
		);
	}

	/**
	 * AJAX.
	 */
	public function ajax_stats(): void {
		$r = Dashboard::range( Ajax::text( 'range', '7d' ), Ajax::text( 'from' ), Ajax::text( 'to' ) );
		wp_send_json_success( self::stats( $r ) );
	}
}
