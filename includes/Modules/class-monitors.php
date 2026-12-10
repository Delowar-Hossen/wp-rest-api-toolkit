<?php
/**
 * Endpoint monitors: uptime checks for REST endpoints (this site's or allowed external
 * APIs) every 5–60 minutes via WP-Cron. Requests go through the request tester's
 * transport, so the same SSRF protections apply.
 *
 * @package WPRAT
 */

namespace WPRAT\Modules;

use WPRAT\Admin\Ajax;
use WPRAT\Database;
use WPRAT\Helpers\Sanitizer;
use WPRAT\Helpers\Validator;

defined( 'ABSPATH' ) || exit;

/**
 * Monitors.
 */
final class Monitors {

	public const HOOK = 'wprat_run_monitors';

	public const SCHEDULE = 'wprat_five_minutes';

	/**
	 * Register.
	 */
	public function register(): void {
		add_filter( 'cron_schedules', array( __CLASS__, 'schedules' ) ); // phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval -- uptime checks need 5-minute resolution; each run is capped at 10 checks.
		add_action( self::HOOK, array( __CLASS__, 'run_due' ) );
	}

	/**
	 * AJAX.
	 */
	public function register_ajax(): void {
		Ajax::add( 'monitors_list', array( $this, 'ajax_list' ) );
		Ajax::add( 'monitor_save', array( $this, 'ajax_save' ) );
		Ajax::add( 'monitor_delete', array( $this, 'ajax_delete' ) );
		Ajax::add( 'monitor_check', array( $this, 'ajax_check' ) );
		Ajax::add( 'monitor_history', array( $this, 'ajax_history' ) );
	}

	/**
	 * Five-minute schedule.
	 *
	 * @param array $s Schedules.
	 */
	public static function schedules( $s ) {
		$s[ self::SCHEDULE ] = array(
			'interval' => 5 * MINUTE_IN_SECONDS, // phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval -- uptime checks need 5-minute resolution; each run is capped at 10 checks.
			'display'  => __( 'Every 5 minutes (WP REST API Toolkit)', 'wp-rest-api-toolkit' ),
		);
		return $s;
	}

	/**
	 * Ensure the cron event exists when at least one monitor is enabled.
	 */
	public static function sync_schedule(): void {
		global $wpdb;
		$any = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Database::table( 'monitors' ) . ' WHERE enabled = 1' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
		if ( $any && ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + 60, self::SCHEDULE, self::HOOK );
		} elseif ( ! $any ) {
			wp_clear_scheduled_hook( self::HOOK );
		}
	}

	/**
	 * Run every monitor that is due (at most 10 per run).
	 */
	public static function run_due(): void {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . Database::table( 'monitors' ) . ' WHERE enabled = 1 AND (next_check_at IS NULL OR next_check_at <= %s) ORDER BY next_check_at ASC LIMIT 10', Database::now() ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
		foreach ( (array) $rows as $m ) {
			self::check( $m );
		}
	}

	/**
	 * Run one monitor now.
	 *
	 * @param object $m Monitor row.
	 * @return array Check result.
	 */
	public static function check( object $m ): array {
		global $wpdb;
		$spec   = Request_Tester::normalise(
			array(
				'method'           => $m->method,
				'url'              => $m->url,
				'mode'             => 'http',
				'headers'          => Sanitizer::rows( (array) json_decode( (string) $m->headers, true ) ),
				'follow_redirects' => true,
				'auth'             => array( 'type' => 'none' ),
			)
		);
		$ok     = false;
		$status = 0;
		$ms     = 0.0;
		$error  = '';
		if ( is_wp_error( $spec ) ) {
			$error = $spec->get_error_message();
		} else {
			$res = Request_Tester::execute( $spec );
			if ( is_wp_error( $res ) ) {
				$error = $res->get_error_message();
			} else {
				$status = (int) $res['status'];
				$ms     = (float) $res['duration_ms'];
				$ok     = $status === (int) $m->expected_status;
				if ( ! $ok ) {
					/* translators: 1: got, 2: expected. */
					$error = sprintf( __( 'Status %1$d (expected %2$d)', 'wp-rest-api-toolkit' ), $status, $m->expected_status );
				} elseif ( $ms > (int) $m->max_ms ) {
					$ok = false;
					/* translators: 1: ms, 2: limit. */
					$error = sprintf( __( 'Slow: %1$d ms (limit %2$d ms)', 'wp-rest-api-toolkit' ), $ms, $m->max_ms );
				} elseif ( '' !== $m->contains_text && false === strpos( (string) $res['body'], $m->contains_text ) ) {
					$ok = false;
					/* translators: %s: text. */
					$error = sprintf( __( 'Response does not contain "%s"', 'wp-rest-api-toolkit' ), $m->contains_text );
				}
			}
		}
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			Database::table( 'checks' ),
			array(
				'monitor_id'  => (int) $m->id,
				'ok'          => $ok ? 1 : 0,
				'status_code' => $status,
				'duration_ms' => round( $ms, 2 ),
				'error'       => substr( $error, 0, 255 ),
				'created_at'  => Database::now(),
			)
		);
		$fails     = $ok ? 0 : (int) $m->fail_count + 1;
		$old_state = (string) $m->state;
		// Two failures in a row = down (avoids alerts for a single blip).
		$state = $ok ? 'up' : ( $fails >= 2 ? 'down' : ( 'down' === $old_state ? 'down' : 'degraded' ) );
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			Database::table( 'monitors' ),
			array(
				'state'           => $state,
				'last_status'     => $status,
				'last_ms'         => round( $ms, 2 ),
				'last_error'      => substr( $error, 0, 255 ),
				'last_checked_at' => Database::now(),
				'next_check_at'   => gmdate( 'Y-m-d H:i:s', time() + (int) $m->interval_min * MINUTE_IN_SECONDS ),
				'fail_count'      => $fails,
			),
			array( 'id' => (int) $m->id )
		);
		if ( 'down' === $state && 'down' !== $old_state ) {
			/* translators: %s: monitor name. */
			Alerts::send( 'monitor_down', sprintf( __( 'Monitor down: %s', 'wp-rest-api-toolkit' ), $m->name ), array( $m->method . ' ' . $m->url, $error ), 'critical' );
		} elseif ( 'up' === $state && 'down' === $old_state ) {
			/* translators: %s: monitor name. */
			Alerts::send( 'monitor_down', sprintf( __( 'Monitor recovered: %s', 'wp-rest-api-toolkit' ), $m->name ), array( $m->method . ' ' . $m->url, sprintf( '%d in %d ms', $status, $ms ) ), 'info' );
		}
		return array(
			'ok'     => $ok,
			'status' => $status,
			'ms'     => round( $ms, 2 ),
			'error'  => $error,
			'state'  => $state,
		);
	}

	/**
	 * Monitors with uptime stats.
	 */
	public static function all(): array {
		global $wpdb;
		$m = Database::table( 'monitors' );
		$c = Database::table( 'checks' );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results( "SELECT * FROM {$m} ORDER BY id DESC LIMIT 200", ARRAY_A );
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$day             = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) n, SUM(ok) up, AVG(duration_ms) avg_ms FROM {$c} WHERE monitor_id = %d AND created_at >= %s", $r['id'], gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) ), ARRAY_A );
			$week            = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) n, SUM(ok) up FROM {$c} WHERE monitor_id = %d AND created_at >= %s", $r['id'], gmdate( 'Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS ) ), ARRAY_A );
			$spark           = $wpdb->get_col( $wpdb->prepare( "SELECT duration_ms FROM {$c} WHERE monitor_id = %d ORDER BY id DESC LIMIT 40", $r['id'] ) );
			$r['headers']    = Sanitizer::rows( (array) json_decode( (string) $r['headers'], true ) );
			$r['uptime_24h'] = (int) $day['n'] ? round( (int) $day['up'] / (int) $day['n'] * 100, 2 ) : null;
			$r['uptime_7d']  = (int) $week['n'] ? round( (int) $week['up'] / (int) $week['n'] * 100, 2 ) : null;
			$r['avg_ms']     = null !== $day['avg_ms'] ? round( (float) $day['avg_ms'], 1 ) : null;
			$r['spark']      = array_reverse( array_map( 'floatval', (array) $spark ) );
			$out[]           = $r;
		}
		// phpcs:enable
		return $out;
	}

	/**
	 * AJAX: list.
	 */
	public function ajax_list(): void {
		wp_send_json_success(
			array(
				'items'     => self::all(),
				'cron'      => (bool) wp_next_scheduled( self::HOOK ),
				'wp_cron'   => ! ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ),
				'alerts_on' => Alerts::has_channel(),
			)
		);
	}

	/**
	 * AJAX: create/update.
	 */
	public function ajax_save(): void {
		global $wpdb;
		$name   = Ajax::text( 'name' );
		$method = Validator::method( Ajax::text( 'method', 'GET' ) );
		$url    = esc_url_raw( trim( (string) Ajax::raw( 'url' ) ), array( 'http', 'https' ) );
		if ( '' === $name || ! $method || '' === $url ) {
			wp_send_json_error( array( 'message' => __( 'Enter a name, method and a full URL.', 'wp-rest-api-toolkit' ) ), 400 );
		}
		$valid = \WPRAT\Security::validate_outbound_url( $url );
		if ( is_wp_error( $valid ) ) {
			wp_send_json_error( array( 'message' => $valid->get_error_message() ), 400 );
		}
		$data = array(
			'name'            => substr( $name, 0, 190 ),
			'method'          => $method,
			'url'             => $url,
			'headers'         => wp_json_encode( Sanitizer::pairs( Ajax::raw( 'headers' ), true ) ),
			'interval_min'    => in_array( Ajax::int( 'interval_min', 15 ), array( 5, 10, 15, 30, 60 ), true ) ? Ajax::int( 'interval_min', 15 ) : 15,
			'expected_status' => Validator::status( Ajax::int( 'expected_status', 200 ) ) ? Ajax::int( 'expected_status', 200 ) : 200,
			'max_ms'          => max( 100, min( 60000, Ajax::int( 'max_ms', 3000 ) ) ),
			'contains_text'   => substr( Ajax::text( 'contains_text' ), 0, 255 ),
			'enabled'         => rest_sanitize_boolean( Ajax::text( 'enabled', '1' ) ) ? 1 : 0,
		);
		$id   = Ajax::int( 'id' );
		if ( $id ) {
			$wpdb->update( Database::table( 'monitors' ), $data, array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		} else {
			$data['created_by'] = get_current_user_id();
			$data['created_at'] = Database::now();
			$data['state']      = 'pending';
			$wpdb->insert( Database::table( 'monitors' ), $data ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$id = (int) $wpdb->insert_id;
		}
		self::sync_schedule();
		wp_send_json_success(
			array(
				'id'      => $id,
				'items'   => self::all(),
				'message' => __( 'Monitor saved.', 'wp-rest-api-toolkit' ),
			)
		);
	}

	/**
	 * AJAX: delete.
	 */
	public function ajax_delete(): void {
		global $wpdb;
		$id = Ajax::int( 'id' );
		$wpdb->delete( Database::table( 'monitors' ), array( 'id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete( Database::table( 'checks' ), array( 'monitor_id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		self::sync_schedule();
		wp_send_json_success(
			array(
				'items'   => self::all(),
				'message' => __( 'Monitor deleted.', 'wp-rest-api-toolkit' ),
			)
		);
	}

	/**
	 * AJAX: check now.
	 */
	public function ajax_check(): void {
		global $wpdb;
		$m = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Database::table( 'monitors' ) . ' WHERE id = %d', Ajax::int( 'id' ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
		if ( ! $m ) {
			wp_send_json_error( array( 'message' => __( 'Monitor not found.', 'wp-rest-api-toolkit' ) ), 404 );
		}
		$r = self::check( $m );
		wp_send_json_success(
			array(
				'result' => $r,
				'items'  => self::all(),
			)
		);
	}

	/**
	 * AJAX: recent checks of one monitor.
	 */
	public function ajax_history(): void {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT ok, status_code, duration_ms, error, created_at FROM ' . Database::table( 'checks' ) . ' WHERE monitor_id = %d ORDER BY id DESC LIMIT 100', Ajax::int( 'id' ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
		wp_send_json_success( array( 'items' => is_array( $rows ) ? $rows : array() ) );
	}
}
