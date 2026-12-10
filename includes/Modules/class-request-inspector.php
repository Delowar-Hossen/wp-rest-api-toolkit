<?php
/**
 * Request inspector (opt-in). Stores redacted request/response metadata for live
 * REST traffic. Bodies are only stored when "inspect_bodies" is also enabled, and are
 * redacted and truncated to the configured size.
 *
 * @package WPRAT
 */

namespace WPRAT\Modules;

use WP_REST_Request;
use WP_REST_Response;
use WPRAT\Admin\Ajax;
use WPRAT\Database;
use WPRAT\Helpers\Redactor;
use WPRAT\Security;

defined( 'ABSPATH' ) || exit;

/**
 * Request inspector.
 */
final class Request_Inspector {

	/**
	 * Register AJAX.
	 */
	public function register(): void {
		Ajax::add( 'inspect_list', array( $this, 'ajax_list' ) );
		Ajax::add( 'inspect_get', array( $this, 'ajax_get' ) );
		Ajax::add( 'inspect_delete', array( $this, 'ajax_delete' ) );
		Ajax::add( 'inspect_toggle', array( $this, 'ajax_toggle' ) );
	}

	/**
	 * Capture an inspection record.
	 *
	 * @param WP_REST_Request  $request  Request.
	 * @param WP_REST_Response $response Response.
	 * @param array            $entry    Log entry data.
	 * @param int              $log_id   Log id.
	 */
	public static function capture( WP_REST_Request $request, WP_REST_Response $response, array $entry, int $log_id ): int {
		global $wpdb;
		$max    = (int) Settings::get( 'max_body_bytes' );
		$bodies = (bool) Settings::get( 'inspect_bodies' );
		$ctype  = (string) $request->get_header( 'content_type' );
		$data   = $response->get_data();
		$error  = null;
		if ( $response->get_status() >= 400 && is_array( $data ) ) {
			$error = Redactor::redact(
				array(
					'code'    => $data['code'] ?? '',
					'message' => $data['message'] ?? '',
					'data'    => $data['data'] ?? null,
				)
			);
		}
		$resp_body = '';
		if ( $bodies && $max > 0 ) {
			$resp_body = Redactor::body( (string) wp_json_encode( $data ), $max, 'application/json' );
		}
		$ip = Security::client_ip();

		$ok = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			Database::table( 'inspections' ),
			array(
				'log_id'           => $log_id,
				'request_id'       => $entry['request_id'],
				'method'           => $entry['method'],
				'route'            => $entry['route'],
				'status_code'      => $entry['status_code'],
				'duration_ms'      => $entry['duration_ms'],
				'response_size'    => $entry['response_size'],
				'user_id'          => $entry['user_id'],
				'source_ip'        => Security::ip_display( $ip ),
				'user_agent'       => substr( Redactor::redact_string( (string) $request->get_header( 'user_agent' ) ), 0, 255 ),
				'request_headers'  => wp_json_encode( Redactor::headers( self::flatten_headers( $request->get_headers() ) ) ),
				'query_params'     => wp_json_encode( Redactor::redact( (array) $request->get_query_params() ) ),
				'request_body'     => $bodies ? Redactor::body( (string) $request->get_body(), $max, $ctype ) : '',
				'response_headers' => wp_json_encode( Redactor::headers( (array) $response->get_headers() ) ),
				'response_meta'    => wp_json_encode(
					array(
						'status'      => $response->get_status(),
						'matched'     => $response->get_matched_route(),
						'auth_method' => $entry['auth_method'],
						'body'        => $resp_body,
						'body_stored' => $bodies,
					)
				),
				'error_data'       => $error ? wp_json_encode( $error ) : null,
				'created_at'       => $entry['created_at'],
			)
		);
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * WP_REST_Request headers are name => [values].
	 *
	 * @param array $headers Headers.
	 */
	private static function flatten_headers( array $headers ): array {
		$out = array();
		foreach ( $headers as $k => $v ) {
			$out[ str_replace( '_', '-', (string) $k ) ] = is_array( $v ) ? implode( ', ', $v ) : (string) $v;
		}
		return $out;
	}

	/**
	 * AJAX: paginated list.
	 */
	public function ajax_list(): void {
		global $wpdb;
		$table  = Database::table( 'inspections' );
		$page   = max( 1, Ajax::int( 'page', 1 ) );
		$per    = min( 100, max( 10, Ajax::int( 'per_page', 25 ) ) );
		$search = Ajax::text( 'search' );
		$where  = '1=1';
		$params = array();
		if ( '' !== $search ) {
			$where   .= ' AND (route LIKE %s OR request_id = %s)';
			$params[] = '%' . $wpdb->esc_like( $search ) . '%';
			$params[] = $search;
		}
		$status = Ajax::text( 'status' );
		if ( in_array( $status, array( '2xx', '3xx', '4xx', '5xx' ), true ) ) {
			$where   .= ' AND status_code BETWEEN %d AND %d';
			$params[] = (int) $status[0] * 100;
			$params[] = (int) $status[0] * 100 + 99;
		}
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- WHERE clause is built only from fixed fragments with placeholders.
		$count_sql = "SELECT COUNT(*) FROM {$table} WHERE {$where}";
		$total     = (int) ( $params ? $wpdb->get_var( $wpdb->prepare( $count_sql, $params ) ) : $wpdb->get_var( $count_sql ) );
		$rows      = $wpdb->get_results( $wpdb->prepare( "SELECT id, request_id, method, route, status_code, duration_ms, response_size, user_id, source_ip, created_at FROM {$table} WHERE {$where} ORDER BY id DESC LIMIT %d OFFSET %d", array_merge( $params, array( $per, ( $page - 1 ) * $per ) ) ), ARRAY_A );
		// phpcs:enable
		wp_send_json_success(
			array(
				'items'    => $rows ? $rows : array(),
				'total'    => $total,
				'page'     => $page,
				'per_page' => $per,
				'enabled'  => (bool) Settings::get( 'inspection_enabled' ),
				'bodies'   => (bool) Settings::get( 'inspect_bodies' ),
			)
		);
	}

	/**
	 * AJAX: one record.
	 */
	public function ajax_get(): void {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Database::table( 'inspections' ) . ' WHERE id = %d', Ajax::int( 'id' ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
		if ( ! $row ) {
			wp_send_json_error( array( 'message' => __( 'Record not found.', 'wp-rest-api-toolkit' ) ), 404 );
		}
		foreach ( array( 'request_headers', 'query_params', 'response_headers', 'response_meta', 'error_data' ) as $k ) {
			$row[ $k ] = $row[ $k ] ? json_decode( $row[ $k ], true ) : null;
		}
		$user        = $row['user_id'] ? get_userdata( (int) $row['user_id'] ) : null;
		$row['user'] = $user ? $user->user_login : '';
		wp_send_json_success( $row );
	}

	/**
	 * AJAX: delete records (ids[] or all).
	 */
	public function ajax_delete(): void {
		global $wpdb;
		$table = Database::table( 'inspections' );
		if ( 'all' === Ajax::text( 'scope' ) ) {
			$wpdb->query( "TRUNCATE TABLE {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		} else {
			$ids = array_filter( array_map( 'absint', (array) Ajax::raw( 'ids' ) ) );
			if ( $ids ) {
				$ph = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
				$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE id IN ($ph)", $ids ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
			}
		}
		wp_send_json_success( array( 'message' => __( 'Inspection records deleted.', 'wp-rest-api-toolkit' ) ) );
	}

	/**
	 * AJAX: quick enable/disable from the inspector screen.
	 */
	public function ajax_toggle(): void {
		$settings                       = Settings::all();
		$settings['inspection_enabled'] = rest_sanitize_boolean( Ajax::text( 'enabled' ) );
		$settings['inspect_bodies']     = rest_sanitize_boolean( Ajax::text( 'bodies' ) );
		Settings::save( $settings );
		wp_send_json_success(
			array(
				'enabled' => (bool) Settings::get( 'inspection_enabled' ),
				'bodies'  => (bool) Settings::get( 'inspect_bodies' ),
				'message' => __( 'Inspection settings updated.', 'wp-rest-api-toolkit' ),
			)
		);
	}
}
