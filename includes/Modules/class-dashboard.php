<?php
/**
 * Dashboard analytics — every number comes from aggregate SQL over the logs table.
 *
 * @package WPRAT
 */

namespace WPRAT\Modules;

use WPRAT\Admin\Ajax;
use WPRAT\Database;
use WPRAT\Helpers\Validator;

defined( 'ABSPATH' ) || exit;

/**
 * Dashboard.
 */
final class Dashboard {

	/**
	 * Register AJAX.
	 */
	public function register(): void {
		Ajax::add( 'dashboard_stats', array( $this, 'ajax_stats' ) );
	}

	/**
	 * Resolve a date range (UTC). Custom ranges are limited to 366 days.
	 *
	 * @param string $range today|7d|30d|custom.
	 * @param string $from  Y-m-d (custom).
	 * @param string $to    Y-m-d (custom).
	 * @return array{from:string,to:string,range:string,bucket:string}
	 */
	public static function range( string $range, string $from = '', string $to = '' ): array {
		$now = time();
		switch ( $range ) {
			case 'today':
				$start = strtotime( gmdate( 'Y-m-d 00:00:00', $now ) . ' UTC' );
				$end   = $now;
				break;
			case '30d':
				$start = strtotime( gmdate( 'Y-m-d 00:00:00', $now - 29 * DAY_IN_SECONDS ) . ' UTC' );
				$end   = $now;
				break;
			case 'custom':
				$f = Validator::date( $from );
				$t = Validator::date( $to );
				if ( $f && $t && $f <= $t ) {
					$start = strtotime( $f . ' 00:00:00 UTC' );
					$end   = min( strtotime( $t . ' 23:59:59 UTC' ), $start + 366 * DAY_IN_SECONDS );
					break;
				}
				$range = '7d';
				// Fall through to the default.
			default:
				$range = '7d' === $range || 'custom' === $range ? $range : '7d';
				$start = strtotime( gmdate( 'Y-m-d 00:00:00', $now - 6 * DAY_IN_SECONDS ) . ' UTC' );
				$end   = $now;
		}
		return array(
			'from'   => gmdate( 'Y-m-d H:i:s', $start ),
			'to'     => gmdate( 'Y-m-d H:i:s', $end ),
			'range'  => $range,
			'bucket' => ( $end - $start ) <= 2 * DAY_IN_SECONDS ? 'hour' : 'day',
		);
	}

	/**
	 * Compute dashboard stats.
	 *
	 * @param array $r Range from range().
	 */
	public static function stats( array $r ): array {
		global $wpdb;
		$t = Database::table( 'logs' );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		$totals = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COUNT(*) AS total,
					SUM(status_code BETWEEN 200 AND 399) AS success,
					SUM(status_code >= 400) AS failed,
					AVG(NULLIF(duration_ms,0)) AS avg_ms,
					MAX(duration_ms) AS max_ms,
					SUM(is_slow) AS slow
				FROM {$t} WHERE created_at BETWEEN %s AND %s",
				$r['from'],
				$r['to']
			),
			ARRAY_A
		);

		$today = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE created_at >= %s", gmdate( 'Y-m-d 00:00:00' ) ) );
		$week  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE created_at >= %s", gmdate( 'Y-m-d 00:00:00', time() - 6 * DAY_IN_SECONDS ) ) );
		$all   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t}" );

		$fmt    = 'hour' === $r['bucket'] ? '%Y-%m-%d %H:00' : '%Y-%m-%d';
		$series = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT DATE_FORMAT(created_at, %s) AS b,
					COUNT(*) AS total,
					SUM(status_code < 400) AS success,
					SUM(status_code >= 400) AS failed,
					AVG(NULLIF(duration_ms,0)) AS avg_ms
				FROM {$t} WHERE created_at BETWEEN %s AND %s GROUP BY b ORDER BY b",
				$fmt,
				$r['from'],
				$r['to']
			),
			OBJECT_K
		);

		$status  = $wpdb->get_results(
			$wpdb->prepare( "SELECT status_code, COUNT(*) AS c FROM {$t} WHERE created_at BETWEEN %s AND %s GROUP BY status_code ORDER BY c DESC LIMIT 20", $r['from'], $r['to'] ),
			ARRAY_A
		);
		$classes = $wpdb->get_results(
			$wpdb->prepare( "SELECT FLOOR(status_code/100) AS cls, COUNT(*) AS c FROM {$t} WHERE created_at BETWEEN %s AND %s GROUP BY cls ORDER BY cls", $r['from'], $r['to'] ),
			ARRAY_A
		);
		$top     = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT route, method, COUNT(*) AS c, AVG(NULLIF(duration_ms,0)) AS avg_ms, SUM(status_code >= 400) AS errors
				FROM {$t} WHERE created_at BETWEEN %s AND %s GROUP BY route, method ORDER BY c DESC LIMIT 10",
				$r['from'],
				$r['to']
			),
			ARRAY_A
		);
		$errors  = $wpdb->get_results(
			$wpdb->prepare( "SELECT id, method, route, status_code, error_code, error_message, created_at FROM {$t} WHERE status_code >= 400 AND created_at BETWEEN %s AND %s ORDER BY id DESC LIMIT 8", $r['from'], $r['to'] ),
			ARRAY_A
		);
		$recent  = $wpdb->get_results( "SELECT id, method, route, status_code, duration_ms, source, created_at FROM {$t} ORDER BY id DESC LIMIT 10", ARRAY_A );
		// phpcs:enable

		// Fill empty buckets so charts show real gaps as zero.
		$buckets = array();
		$step    = 'hour' === $r['bucket'] ? HOUR_IN_SECONDS : DAY_IN_SECONDS;
		$cursor  = strtotime( $r['from'] . ' UTC' );
		$end     = strtotime( $r['to'] . ' UTC' );
		$n       = 0;
		while ( $cursor <= $end && $n < 400 ) {
			++$n;
			$key       = 'hour' === $r['bucket'] ? gmdate( 'Y-m-d H:00', $cursor ) : gmdate( 'Y-m-d', $cursor );
			$row       = $series[ $key ] ?? null;
			$buckets[] = array(
				'label'   => $key,
				'total'   => $row ? (int) $row->total : 0,
				'success' => $row ? (int) $row->success : 0,
				'failed'  => $row ? (int) $row->failed : 0,
				'avg_ms'  => $row && null !== $row->avg_ms ? round( (float) $row->avg_ms, 1 ) : null,
			);
			$cursor   += $step;
		}

		$total = (int) ( $totals['total'] ?? 0 );
		return array(
			'range'        => $r,
			'has_data'     => $all > 0,
			'cards'        => array(
				'total'        => $total,
				'success'      => (int) ( $totals['success'] ?? 0 ),
				'failed'       => (int) ( $totals['failed'] ?? 0 ),
				'success_rate' => $total ? round( ( (int) $totals['success'] / $total ) * 100, 1 ) : null,
				'avg_ms'       => null !== ( $totals['avg_ms'] ?? null ) ? round( (float) $totals['avg_ms'], 1 ) : null,
				'max_ms'       => null !== ( $totals['max_ms'] ?? null ) ? round( (float) $totals['max_ms'], 1 ) : null,
				'slow'         => (int) ( $totals['slow'] ?? 0 ),
				'today'        => $today,
				'week'         => $week,
				'all_time'     => $all,
			),
			'series'       => $buckets,
			'status'       => array_map(
				static fn( $s ) => array(
					'code'  => (int) $s['status_code'],
					'count' => (int) $s['c'],
				),
				$status ? $status : array()
			),
			'classes'      => array_map(
				static fn( $s ) => array(
					'class' => (int) $s['cls'] . 'xx',
					'count' => (int) $s['c'],
				),
				$classes ? $classes : array()
			),
			'top'          => array_map(
				static fn( $s ) => array(
					'route'  => $s['route'],
					'method' => $s['method'],
					'count'  => (int) $s['c'],
					'avg_ms' => null !== $s['avg_ms'] ? round( (float) $s['avg_ms'], 1 ) : null,
					'errors' => (int) $s['errors'],
				),
				$top ? $top : array()
			),
			'errors'       => $errors ? $errors : array(),
			'recent'       => $recent ? $recent : array(),
			'logging'      => (bool) Settings::get( 'logging_enabled' ),
			'generated_at' => gmdate( 'c' ),
		);
	}

	/**
	 * AJAX stats.
	 */
	public function ajax_stats(): void {
		$r = self::range( Ajax::text( 'range', (string) Settings::get( 'dashboard_range' ) ), Ajax::text( 'from' ), Ajax::text( 'to' ) );
		wp_send_json_success( self::stats( $r ) );
	}
}
