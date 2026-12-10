<?php
/**
 * Activity logs: search, filter, paginate, delete, export (CSV / JSON streaming).
 *
 * @package WPRAT
 */

namespace WPRAT\Modules;

use WPRAT\Admin\Ajax;
use WPRAT\Capabilities;
use WPRAT\Database;
use WPRAT\Helpers\Validator;

defined( 'ABSPATH' ) || exit;

/**
 * API logs.
 */
final class Api_Logs {

	public const EXPORT_COLUMNS = array( 'id', 'request_id', 'created_at', 'method', 'route', 'namespace', 'status_code', 'duration_ms', 'response_size', 'user_id', 'source', 'auth_method', 'error_code', 'error_message', 'is_slow' );

	/**
	 * Register AJAX + export endpoint.
	 */
	public function register(): void {
		Ajax::add( 'logs_list', array( $this, 'ajax_list' ) );
		Ajax::add( 'logs_get', array( $this, 'ajax_get' ) );
		Ajax::add( 'logs_delete', array( $this, 'ajax_delete' ) );
		add_action( 'admin_post_wprat_export_logs', array( $this, 'export' ) );
	}

	/**
	 * Build a WHERE clause from filters. Every value is passed as a placeholder.
	 *
	 * @param array $f Filters: search, method, status, route, user_id, source, from, to, slow.
	 * @return array{0:string,1:array}
	 */
	public static function where( array $f ): array {
		global $wpdb;
		$where  = array( '1=1' );
		$params = array();

		if ( ! empty( $f['search'] ) ) {
			$like     = '%' . $wpdb->esc_like( (string) $f['search'] ) . '%';
			$where[]  = '(route LIKE %s OR error_message LIKE %s OR error_code LIKE %s OR request_id = %s)';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = (string) $f['search'];
		}
		if ( ! empty( $f['method'] ) && Validator::method( (string) $f['method'] ) ) {
			$where[]  = 'method = %s';
			$params[] = Validator::method( (string) $f['method'] );
		}
		if ( ! empty( $f['status'] ) ) {
			$s = (string) $f['status'];
			if ( preg_match( '/^[1-5]xx$/', $s ) ) {
				$where[]  = 'status_code BETWEEN %d AND %d';
				$params[] = (int) $s[0] * 100;
				$params[] = (int) $s[0] * 100 + 99;
			} elseif ( ctype_digit( $s ) && Validator::status( (int) $s ) ) {
				$where[]  = 'status_code = %d';
				$params[] = (int) $s;
			} elseif ( 'errors' === $s ) {
				$where[] = 'status_code >= 400';
			}
		}
		if ( ! empty( $f['route'] ) ) {
			$where[]  = 'route LIKE %s';
			$params[] = $wpdb->esc_like( (string) $f['route'] ) . '%';
		}
		if ( isset( $f['user_id'] ) && '' !== (string) $f['user_id'] ) {
			$where[]  = 'user_id = %d';
			$params[] = (int) $f['user_id'];
		}
		if ( ! empty( $f['source'] ) && in_array( $f['source'], array( 'rest', 'tester', 'cli' ), true ) ) {
			$where[]  = 'source = %s';
			$params[] = (string) $f['source'];
		}
		if ( ! empty( $f['slow'] ) ) {
			$where[] = 'is_slow = 1';
		}
		if ( ! empty( $f['from'] ) && Validator::date( (string) $f['from'] ) ) {
			$where[]  = 'created_at >= %s';
			$params[] = $f['from'] . ' 00:00:00';
		}
		if ( ! empty( $f['to'] ) && Validator::date( (string) $f['to'] ) ) {
			$where[]  = 'created_at <= %s';
			$params[] = $f['to'] . ' 23:59:59';
		}
		return array( implode( ' AND ', $where ), $params );
	}

	/**
	 * Paginated query.
	 *
	 * @param array $f        Filters.
	 * @param int   $page     Page.
	 * @param int   $per_page Per page.
	 * @param string $orderby Sort column.
	 * @param string $order   ASC|DESC.
	 */
	public static function query( array $f, int $page = 1, int $per_page = 25, string $orderby = 'id', string $order = 'DESC' ): array {
		global $wpdb;
		$table             = Database::table( 'logs' );
		list( $where, $p ) = self::where( $f );
		$orderby           = in_array( $orderby, array( 'id', 'created_at', 'duration_ms', 'status_code', 'response_size', 'route', 'method' ), true ) ? $orderby : 'id';
		$order             = 'ASC' === strtoupper( $order ) ? 'ASC' : 'DESC';
		$per_page          = max( 1, min( 200, $per_page ) );
		$page              = max( 1, $page );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- WHERE clause is built only from fixed fragments with placeholders.
		$count = "SELECT COUNT(*) FROM {$table} WHERE {$where}";
		$total = (int) ( $p ? $wpdb->get_var( $wpdb->prepare( $count, $p ) ) : $wpdb->get_var( $count ) );
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE {$where} ORDER BY {$orderby} {$order} LIMIT %d OFFSET %d",
				array_merge( $p, array( $per_page, ( $page - 1 ) * $per_page ) )
			),
			ARRAY_A
		);
		// phpcs:enable
		$users = array();
		$rows  = is_array( $rows ) ? $rows : array();
		foreach ( $rows as &$r ) {
			$uid = (int) $r['user_id'];
			if ( $uid && ! isset( $users[ $uid ] ) ) {
				$u             = get_userdata( $uid );
				$users[ $uid ] = $u ? $u->user_login : '#' . $uid;
			}
			$r['user'] = $uid ? $users[ $uid ] : '';
		}
		return array(
			'items'    => $rows ? $rows : array(),
			'total'    => $total,
			'page'     => $page,
			'per_page' => $per_page,
			'pages'    => (int) ceil( $total / $per_page ),
		);
	}

	/**
	 * Filters from a request array.
	 *
	 * @param array $src Source ($_POST / $_GET), unslashed.
	 */
	public static function filters_from( array $src ): array {
		$f = array();
		foreach ( array( 'search', 'method', 'status', 'route', 'user_id', 'source', 'from', 'to', 'slow' ) as $k ) {
			if ( isset( $src[ $k ] ) && is_scalar( $src[ $k ] ) ) {
				$f[ $k ] = sanitize_text_field( (string) $src[ $k ] );
			}
		}
		return $f;
	}

	/**
	 * AJAX list.
	 */
	public function ajax_list(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in Ajax::add().
		$src = wp_unslash( $_POST );
		wp_send_json_success(
			self::query(
				self::filters_from( $src ),
				Ajax::int( 'page', 1 ),
				Ajax::int( 'per_page', 25 ),
				Ajax::text( 'orderby', 'id' ),
				Ajax::text( 'order', 'DESC' )
			)
		);
	}

	/**
	 * AJAX single log (with linked inspection id if any).
	 */
	public function ajax_get(): void {
		global $wpdb;
		$id  = Ajax::int( 'id' );
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Database::table( 'logs' ) . ' WHERE id = %d', $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
		if ( ! $row ) {
			wp_send_json_error( array( 'message' => __( 'Log entry not found.', 'wp-rest-api-toolkit' ) ), 404 );
		}
		$row['inspection_id'] = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . Database::table( 'inspections' ) . ' WHERE log_id = %d OR request_id = %s LIMIT 1', $id, $row['request_id'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
		$u                    = $row['user_id'] ? get_userdata( (int) $row['user_id'] ) : null;
		$row['user']          = $u ? $u->user_login : '';
		$row['status_text']   = get_status_header_desc( (int) $row['status_code'] );
		wp_send_json_success( $row );
	}

	/**
	 * AJAX delete: ids[] (bulk/individual), or scope=filtered / all.
	 */
	public function ajax_delete(): void {
		global $wpdb;
		$table = Database::table( 'logs' );
		$scope = Ajax::text( 'scope', 'ids' );

		if ( 'all' === $scope ) {
			$wpdb->query( "TRUNCATE TABLE {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
			wp_send_json_success(
				array(
					'deleted' => -1,
					'message' => __( 'All logs deleted.', 'wp-rest-api-toolkit' ),
				)
			);
		}
		if ( 'filtered' === $scope ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			list( $where, $p ) = self::where( self::filters_from( wp_unslash( $_POST ) ) );
			$sql               = "DELETE FROM {$table} WHERE {$where}";
			$n                 = (int) ( $p ? $wpdb->query( $wpdb->prepare( $sql, $p ) ) : $wpdb->query( $sql ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
			wp_send_json_success(
				array(
					'deleted' => $n,
					/* translators: %d: number of deleted log entries. */
					'message' => sprintf( _n( '%d log deleted.', '%d logs deleted.', $n, 'wp-rest-api-toolkit' ), $n ),
				)
			);
		}
		$ids = array_slice( array_filter( array_map( 'absint', (array) Ajax::raw( 'ids' ) ) ), 0, 1000 );
		if ( ! $ids ) {
			wp_send_json_error( array( 'message' => __( 'Nothing selected.', 'wp-rest-api-toolkit' ) ), 400 );
		}
		$ph = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$n  = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE id IN ($ph)", $ids ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		wp_send_json_success(
			array(
				'deleted'     => $n,
				/* translators: %d: number of deleted log entries. */
					'message' => sprintf( _n( '%d log deleted.', '%d logs deleted.', $n, 'wp-rest-api-toolkit' ), $n ),
			)
		);
	}

	/**
	 * Stream an export (admin-post.php?action=wprat_export_logs&format=csv|json&_wpnonce=…).
	 * Rows are read in chunks so exports of any size use constant memory.
	 */
	public function export(): void {
		if ( ! Capabilities::can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to export logs.', 'wp-rest-api-toolkit' ), 403 );
		}
		check_admin_referer( 'wprat_export_logs' );
		$format = isset( $_GET['format'] ) && 'json' === $_GET['format'] ? 'json' : 'csv';
		self::stream( $format, self::filters_from( wp_unslash( $_GET ) ) );
		exit;
	}

	/**
	 * Write an export to php://output (or a given stream).
	 *
	 * @param string   $format  csv|json.
	 * @param array    $filters Filters.
	 * @param resource $out     Stream (defaults to php://output with download headers).
	 */
	public static function stream( string $format, array $filters, $out = null ): void {
		global $wpdb;
		$table             = Database::table( 'logs' );
		list( $where, $p ) = self::where( $filters );
		$cols              = implode( ',', self::EXPORT_COLUMNS );

		if ( null === $out ) {
			nocache_headers();
			$name = 'wprat-logs-' . gmdate( 'Ymd-His' ) . '.' . $format;
			header( 'Content-Type: ' . ( 'json' === $format ? 'application/json' : 'text/csv' ) . '; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename="' . $name . '"' );
			header( 'X-Content-Type-Options: nosniff' );
			$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		}

		if ( 'csv' === $format ) {
			fputcsv( $out, self::EXPORT_COLUMNS, ',', '"', '\\' );
		} else {
			fwrite( $out, "[\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		}

		$last  = PHP_INT_MAX;
		$first = true;
		do {
			// Keyset pagination on the primary key (fast on large tables).
			$sql  = "SELECT {$cols} FROM {$table} WHERE {$where} AND id < %d ORDER BY id DESC LIMIT 1000";
			$rows = $wpdb->get_results( $wpdb->prepare( $sql, array_merge( $p, array( $last ) ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
			foreach ( (array) $rows as $row ) {
				$last = (int) $row['id'];
				if ( 'csv' === $format ) {
					// Neutralise spreadsheet formula injection.
					$row = array_map(
						static fn( $v ) => is_string( $v ) && '' !== $v && in_array( $v[0], array( '=', '+', '-', '@' ), true ) && ! is_numeric( $v ) ? "'" . $v : $v,
						$row
					);
					fputcsv( $out, $row, ',', '"', '\\' );
				} else {
					fwrite( $out, ( $first ? '' : ",\n" ) . wp_json_encode( $row, JSON_UNESCAPED_SLASHES ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
					$first = false;
				}
			}
			$fetched = is_array( $rows ) ? count( $rows ) : 0;
		} while ( 1000 === $fetched );

		if ( 'json' === $format ) {
			fwrite( $out, "\n]\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		}
	}

	/**
	 * Signed export URL for the UI.
	 *
	 * @param string $format Format.
	 */
	public static function export_url( string $format ): string {
		return wp_nonce_url( admin_url( 'admin-post.php?action=wprat_export_logs&format=' . $format ), 'wprat_export_logs' );
	}
}
