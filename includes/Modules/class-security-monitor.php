<?php
/**
 * Security monitor: records authentication failures and suspicious patterns,
 * and reports on REST API exposure. It never blocks or disables endpoints.
 *
 * @package WPRAT
 */

namespace WPRAT\Modules;

use WP_REST_Request;
use WPRAT\Admin\Ajax;
use WPRAT\Database;
use WPRAT\Security;

defined( 'ABSPATH' ) || exit;

/**
 * Security monitor.
 */
final class Security_Monitor {

	public const EVENT_LABELS = array(
		'auth_failure'           => 'Authentication / permission failure',
		'invalid_api_key'        => 'Invalid API key',
		'rate_limited'           => 'Rate limit triggered',
		'repeated_failures'      => 'Repeated failed requests',
		'user_enumeration'       => 'Anonymous user listing',
		'route_probe'            => 'Unknown route probing',
		'scope_denied'           => 'API key scope denied',
		'credential_created'     => 'API key created',
		'credential_revoked'     => 'API key revoked',
		'credential_regenerated' => 'API key regenerated',
		'credential_deleted'     => 'API key deleted',
		'app_password_created'   => 'Application password created',
		'app_password_revoked'   => 'Application password revoked',
		'access_preview'         => 'Access rule would block (preview)',
		'access_blocked'         => 'Blocked by access rule',
		'jwt_login_failed'       => 'JWT login failed',
		'jwt_issued'             => 'JWT token issued',
		'jwt_secret_rotated'     => 'JWT signing secret rotated',
		'alert_sent'             => 'Alert sent',
	);

	/**
	 * Register AJAX.
	 */
	public function register(): void {
		Ajax::add( 'security_overview', array( $this, 'ajax_overview' ) );
		Ajax::add( 'security_events', array( $this, 'ajax_events' ) );
	}

	/**
	 * Record a security event (no-op when security monitoring is disabled, except
	 * credential audit events which are always kept).
	 *
	 * @param string $type     Event type.
	 * @param string $severity info|warning|critical.
	 * @param string $message  Message (never contains secrets).
	 * @param array  $ctx      route, method, status_code, credential_id, context.
	 */
	public static function event( string $type, string $severity, string $message, array $ctx = array() ): void {
		global $wpdb;
		$audit = 0 === strpos( $type, 'credential_' ) || 0 === strpos( $type, 'app_password_' );
		if ( ! $audit && ! Settings::get( 'security_enabled' ) ) {
			return;
		}
		$ip = Security::client_ip();
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			Database::table( 'security' ),
			array(
				'event_type'    => substr( sanitize_key( $type ), 0, 50 ),
				'severity'      => in_array( $severity, array( 'info', 'warning', 'critical' ), true ) ? $severity : 'info',
				'route'         => substr( (string) ( $ctx['route'] ?? '' ), 0, 255 ),
				'method'        => substr( (string) ( $ctx['method'] ?? '' ), 0, 10 ),
				'status_code'   => (int) ( $ctx['status_code'] ?? 0 ),
				'user_id'       => Auth_Manager::is_authenticating() ? 0 : get_current_user_id(),
				'credential_id' => (int) ( $ctx['credential_id'] ?? 0 ),
				'ip_hash'       => Security::ip_hash( $ip ),
				'ip_display'    => Security::ip_display( $ip ),
				'message'       => substr( \WPRAT\Helpers\Redactor::redact_string( $message ), 0, 255 ),
				'context'       => isset( $ctx['context'] ) ? wp_json_encode( \WPRAT\Helpers\Redactor::redact( $ctx['context'] ) ) : null,
				'created_at'    => Database::now(),
			)
		);
	}

	/**
	 * Observe a finished REST request.
	 *
	 * @param WP_REST_Request $request Request.
	 * @param array           $entry   Log entry.
	 */
	public static function observe( WP_REST_Request $request, array $entry ): void {
		$status = (int) $entry['status_code'];
		$ctx    = array(
			'route'       => $entry['route'],
			'method'      => $entry['method'],
			'status_code' => $status,
		);

		if ( in_array( $status, array( 401, 403 ), true ) && 'wprat_invalid_key' !== $entry['error_code'] ) {
			self::event( 'auth_failure', 'info', $entry['error_code'] ? $entry['error_code'] : 'HTTP ' . $status, $ctx );
		}
		if ( 429 === $status ) {
			self::event( 'rate_limited', 'warning', 'HTTP 429 returned', $ctx );
		}
		if ( 404 === $status && 'rest_no_route' === $entry['error_code'] ) {
			$bucket = 'probe|' . Security::ip_hash( Security::client_ip() );
			Security::rate_limit( $bucket, PHP_INT_MAX, 10 * MINUTE_IN_SECONDS );
			if ( 20 === Security::rate_count( $bucket, 10 * MINUTE_IN_SECONDS ) ) {
				self::event( 'route_probe', 'warning', '20+ requests to unknown REST routes within 10 minutes', $ctx );
			}
		}
		if ( 0 === get_current_user_id() && 'GET' === $entry['method'] && preg_match( '#^/wp/v2/users(/|$)#', $entry['route'] ) && $status < 400 ) {
			self::event( 'user_enumeration', 'info', 'Anonymous request listed users', $ctx );
		}
		if ( $status >= 400 && $status < 500 ) {
			$bucket = 'fail|' . Security::ip_hash( Security::client_ip() );
			Security::rate_limit( $bucket, PHP_INT_MAX, 15 * MINUTE_IN_SECONDS );
			// Fire exactly once per window when the threshold is crossed.
			if ( Security::rate_count( $bucket, 15 * MINUTE_IN_SECONDS ) === (int) Settings::get( 'failed_auth_threshold' ) ) {
				self::event( 'repeated_failures', 'critical', 'Failed-request threshold reached from one client within 15 minutes', $ctx );
			}
		}
	}

	/**
	 * Check REST API exposure by dispatching in-process as an anonymous visitor.
	 */
	public static function exposure(): array {
		$prev = get_current_user_id();
		wp_set_current_user( 0 );
		try {
			$index = rest_do_request( new WP_REST_Request( 'GET', '/' ) );
			$users = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/users' ) );
		} finally {
			wp_set_current_user( $prev );
		}
		$routes       = rest_get_server()->get_routes();
		$no_perm      = array();
		$public_write = array();
		// Namespace index routes and the batch endpoint are registered by core without a
		// permission_callback on purpose (they are public discovery / self-checking routes).
		$core_public = array_merge( array( '/', '/batch/v1' ), array_map( static fn( $ns ) => '/' . $ns, rest_get_server()->get_namespaces() ) );
		foreach ( $routes as $route => $handlers ) {
			if ( in_array( $route, $core_public, true ) ) {
				continue;
			}
			foreach ( $handlers as $h ) {
				$methods = array_keys( array_filter( (array) ( $h['methods'] ?? array() ) ) );
				$cb      = $h['permission_callback'] ?? null;
				if ( null === $cb ) {
					$no_perm[] = $route;
				}
				if ( '__return_true' === $cb && array_intersect( $methods, array( 'POST', 'PUT', 'PATCH', 'DELETE' ) ) ) {
					$public_write[] = implode( ',', $methods ) . ' ' . $route;
				}
			}
		}
		$users_data = $users->get_data();
		return array(
			'index_public'     => 200 === $index->get_status(),
			'users_public'     => 200 === $users->get_status() && is_array( $users_data ) && count( $users_data ) > 0,
			'users_count'      => 200 === $users->get_status() && is_array( $users_data ) ? count( $users_data ) : 0,
			'route_count'      => count( $routes ),
			'namespace_count'  => count( rest_get_server()->get_namespaces() ),
			'no_permission_cb' => array_values( array_unique( $no_perm ) ),
			'public_write'     => array_values( array_unique( $public_write ) ),
		);
	}

	/**
	 * Overview data + recommendations.
	 *
	 * @param array $r Range.
	 */
	public static function overview( array $r ): array {
		global $wpdb;
		$s = Database::table( 'security' );
		$l = Database::table( 'logs' );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		$by_type   = $wpdb->get_results( $wpdb->prepare( "SELECT event_type, COUNT(*) AS c FROM {$s} WHERE created_at BETWEEN %s AND %s GROUP BY event_type ORDER BY c DESC", $r['from'], $r['to'] ), ARRAY_A );
		$top_ips   = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ip_display, COUNT(*) AS c, MAX(created_at) AS last FROM {$s}
				WHERE created_at BETWEEN %s AND %s AND event_type IN ('auth_failure','invalid_api_key','repeated_failures','route_probe','rate_limited') AND ip_hash <> ''
				GROUP BY ip_hash, ip_display ORDER BY c DESC LIMIT 10",
				$r['from'],
				$r['to']
			),
			ARRAY_A
		);
		$auth_fail = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$l} WHERE status_code IN (401,403) AND created_at BETWEEN %s AND %s", $r['from'], $r['to'] ) );
		$last_hour = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$l} WHERE status_code >= 400 AND created_at >= %s", gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS ) ) );
		$prev_24h  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$l} WHERE status_code >= 400 AND created_at >= %s AND created_at < %s", gmdate( 'Y-m-d H:i:s', time() - 25 * HOUR_IN_SECONDS ), gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS ) ) );
		// phpcs:enable
		$baseline = $prev_24h / 24;
		$spike    = $last_hour >= 10 && $last_hour > max( 3 * $baseline, 5 );

		$exposure = self::exposure();
		$recs     = array();
		if ( ! wp_is_using_https() && 'local' !== wp_get_environment_type() ) {
			$recs[] = array(
				'level' => 'critical',
				'text'  => __( 'Serve the site over HTTPS so API credentials are never sent in clear text.', 'wp-rest-api-toolkit' ),
			);
		}
		if ( $exposure['users_public'] ) {
			$recs[] = array(
				'level' => 'warning',
				'text'  => __( 'Anonymous visitors can list user accounts via /wp/v2/users (it lists users with published posts). If usernames should stay private, restrict this endpoint with a filter or a security plugin. The toolkit does not change this for you.', 'wp-rest-api-toolkit' ),
			);
		}
		if ( $exposure['no_permission_cb'] ) {
			$recs[] = array(
				'level' => 'warning',
				/* translators: %d: count. */
				'text'  => sprintf( __( '%d route(s) were registered without a permission_callback and are publicly reachable. Ask the responsible plugin author to add one.', 'wp-rest-api-toolkit' ), count( $exposure['no_permission_cb'] ) ),
			);
		}
		if ( $exposure['public_write'] ) {
			$recs[] = array(
				'level' => 'info',
				/* translators: %d: count. */
				'text'  => sprintf( __( '%d write route(s) are explicitly public (__return_true). Review them to make sure that is intended.', 'wp-rest-api-toolkit' ), count( $exposure['public_write'] ) ),
			);
		}
		if ( $spike ) {
			$recs[] = array(
				'level' => 'warning',
				'text'  => __( 'Error responses in the last hour are well above the 24-hour average. Check the logs for the affected endpoints.', 'wp-rest-api-toolkit' ),
			);
		}
		if ( ! Settings::get( 'security_enabled' ) ) {
			$recs[] = array(
				'level' => 'info',
				'text'  => __( 'Security monitoring is disabled, so new events are not recorded.', 'wp-rest-api-toolkit' ),
			);
		}
		if ( 'public' === Settings::get( 'external_policy' ) ) {
			$recs[] = array(
				'level' => 'info',
				'text'  => __( 'The request tester may call any public host. Prefer an allowlist of the APIs you actually test.', 'wp-rest-api-toolkit' ),
			);
		}
		$recs[] = array(
			'level' => 'info',
			'text'  => __( 'Give each integration its own Application Password or toolkit key, set expiry dates, and revoke unused credentials.', 'wp-rest-api-toolkit' ),
		);

		$types = array();
		foreach ( (array) $by_type as $t ) {
			$types[] = array(
				'type'  => $t['event_type'],
				'label' => self::EVENT_LABELS[ $t['event_type'] ] ?? $t['event_type'],
				'count' => (int) $t['c'],
			);
		}
		return array(
			'range'                  => $r,
			'enabled'                => (bool) Settings::get( 'security_enabled' ),
			'auth_failures'          => $auth_fail,
			'errors_last_hour'       => $last_hour,
			'errors_hourly_baseline' => round( $baseline, 1 ),
			'spike'                  => $spike,
			'by_type'                => $types,
			'top_clients'            => $top_ips ? $top_ips : array(),
			'exposure'               => $exposure,
			'recommendations'        => $recs,
		);
	}

	/**
	 * AJAX: overview.
	 */
	public function ajax_overview(): void {
		$r = Dashboard::range( Ajax::text( 'range', '7d' ), Ajax::text( 'from' ), Ajax::text( 'to' ) );
		wp_send_json_success( self::overview( $r ) );
	}

	/**
	 * AJAX: paginated event list.
	 */
	public function ajax_events(): void {
		global $wpdb;
		$t      = Database::table( 'security' );
		$page   = max( 1, Ajax::int( 'page', 1 ) );
		$per    = 25;
		$type   = Ajax::text( 'type' );
		$where  = '1=1';
		$params = array();
		if ( '' !== $type && isset( self::EVENT_LABELS[ $type ] ) ) {
			$where   .= ' AND event_type = %s';
			$params[] = $type;
		}
		$sev = Ajax::text( 'severity' );
		if ( in_array( $sev, array( 'info', 'warning', 'critical' ), true ) ) {
			$where   .= ' AND severity = %s';
			$params[] = $sev;
		}
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- WHERE clause is built only from fixed fragments with placeholders.
		$count = "SELECT COUNT(*) FROM {$t} WHERE {$where}";
		$total = (int) ( $params ? $wpdb->get_var( $wpdb->prepare( $count, $params ) ) : $wpdb->get_var( $count ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT id, event_type, severity, route, method, status_code, user_id, credential_id, ip_display, message, created_at FROM {$t} WHERE {$where} ORDER BY id DESC LIMIT %d OFFSET %d", array_merge( $params, array( $per, ( $page - 1 ) * $per ) ) ), ARRAY_A );
		// phpcs:enable
		$rows = is_array( $rows ) ? $rows : array();
		foreach ( $rows as &$row ) {
			$row['label'] = self::EVENT_LABELS[ $row['event_type'] ] ?? $row['event_type'];
		}
		wp_send_json_success(
			array(
				'items'    => $rows ? $rows : array(),
				'total'    => $total,
				'page'     => $page,
				'per_page' => $per,
				'types'    => self::EVENT_LABELS,
			)
		);
	}
}
