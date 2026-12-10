<?php
/**
 * Records real REST API traffic: activity log, optional inspection, security events.
 *
 * Hooks only into REST requests (rest_pre_dispatch / rest_post_dispatch), never into
 * normal page loads, and never changes the response.
 *
 * @package WPRAT
 */

namespace WPRAT;

use WP_REST_Request;
use WP_REST_Response;
use WPRAT\Helpers\Redactor;
use WPRAT\Modules\Auth_Manager;
use WPRAT\Modules\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Logger.
 */
final class Logger {

	/**
	 * Start times keyed by request object id.
	 *
	 * @var array<int,float>
	 */
	private array $starts = array();

	/**
	 * Query count and memory at dispatch start (query details, opt-in).
	 *
	 * @var array<int,array{0:int,1:int}>
	 */
	private array $usage = array();

	/**
	 * Register hooks if any monitoring feature is enabled.
	 */
	public function register(): void {
		if ( ! self::any_enabled() ) {
			return;
		}
		add_filter( 'rest_pre_dispatch', array( $this, 'start' ), 0, 3 );
		add_filter( 'rest_post_dispatch', array( $this, 'finish' ), PHP_INT_MAX, 3 );
	}

	/**
	 * Is any monitoring enabled?
	 */
	public static function any_enabled(): bool {
		return Settings::get( 'logging_enabled' ) || Settings::get( 'inspection_enabled' ) || Settings::get( 'security_enabled' );
	}

	/**
	 * Record the dispatch start time. Must return $result unchanged.
	 *
	 * @param mixed           $result  Pre-dispatch result.
	 * @param mixed           $server  Server.
	 * @param WP_REST_Request $request Request.
	 * @return mixed
	 */
	public function start( $result, $server, $request ) {
		if ( $request instanceof WP_REST_Request ) {
			$this->starts[ spl_object_id( $request ) ] = microtime( true );
			if ( Settings::get( 'query_details' ) ) {
				global $wpdb;
				$this->usage[ spl_object_id( $request ) ] = array( (int) $wpdb->num_queries, memory_get_usage() );
			}
		}
		return $result;
	}

	/**
	 * Record the finished request. Must return $response unchanged.
	 *
	 * @param mixed           $response Response.
	 * @param mixed           $server   Server.
	 * @param WP_REST_Request $request  Request.
	 * @return mixed
	 */
	public function finish( $response, $server, $request ) {
		try {
			if ( $request instanceof WP_REST_Request ) {
				$id    = spl_object_id( $request );
				$start = $this->starts[ $id ] ?? ( isset( $_SERVER['REQUEST_TIME_FLOAT'] ) ? (float) $_SERVER['REQUEST_TIME_FLOAT'] : microtime( true ) );
				unset( $this->starts[ $id ] );
				$extra = array();
				if ( isset( $this->usage[ $id ] ) ) {
					global $wpdb;
					$extra = array(
						'db_queries' => max( 0, min( 65535, (int) $wpdb->num_queries - $this->usage[ $id ][0] ) ),
						'memory_kb'  => (int) round( max( 0, memory_get_peak_usage() - $this->usage[ $id ][1] ) / 1024 ),
					);
					unset( $this->usage[ $id ] );
				}
				$this->record( $request, rest_ensure_response( $response ), ( microtime( true ) - $start ) * 1000, 'rest', $extra );
			}
		} catch ( \Throwable $e ) {
			// Monitoring must never break the API.
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				error_log( 'WP REST API Toolkit logger: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
			}
		}
		return $response;
	}

	/**
	 * Is a route excluded from logging?
	 *
	 * @param string $route Route.
	 */
	public static function is_excluded( string $route ): bool {
		$list = array_filter( array_map( 'trim', explode( "\n", (string) Settings::get( 'excluded_routes' ) ) ) );
		foreach ( $list as $prefix ) {
			if ( 0 === strpos( $route, $prefix ) ) {
				return true;
			}
		}
		/**
		 * Filter whether a route is excluded from toolkit logging.
		 *
		 * @param bool   $excluded Excluded.
		 * @param string $route    Route.
		 */
		return (bool) apply_filters( 'wprat_exclude_route', false, $route );
	}

	/**
	 * Detect how the current request authenticated.
	 */
	public static function auth_method(): string {
		if ( Auth_Manager::current_credential_id() ) {
			return 'toolkit_key';
		}
		if ( Modules\Jwt::current_user_id() ) {
			return 'jwt';
		}
		if ( ! empty( $GLOBALS['wp_rest_application_password_uuid'] ) ) {
			return 'application_password';
		}
		if ( is_user_logged_in() ) {
			return 'cookie';
		}
		return 'none';
	}

	/**
	 * Record one request.
	 *
	 * @param WP_REST_Request  $request     Request.
	 * @param WP_REST_Response $response    Response.
	 * @param float            $duration_ms Duration in ms.
	 * @param string           $source      rest|tester|cli.
	 * @param array            $extra       Extra columns (db_queries, memory_kb).
	 * @return int Log ID (0 when not logged).
	 */
	public function record( WP_REST_Request $request, WP_REST_Response $response, float $duration_ms, string $source, array $extra = array() ): int {
		$route = (string) $request->get_route();
		if ( self::is_excluded( $route ) ) {
			return 0;
		}

		$status   = (int) $response->get_status();
		$data     = $response->get_data();
		$is_error = $status >= 400;
		$perf     = (bool) Settings::get( 'performance_enabled' );
		$size     = $perf ? strlen( (string) wp_json_encode( $data ) ) : 0;
		$duration = $perf ? round( $duration_ms, 2 ) : 0.0;
		$err_code = $is_error && is_array( $data ) ? (string) ( $data['code'] ?? '' ) : '';
		$err_msg  = $is_error && is_array( $data ) ? (string) ( $data['message'] ?? '' ) : '';

		$entry = array(
			'request_id'    => wp_generate_uuid4(),
			'method'        => strtoupper( (string) $request->get_method() ),
			'route'         => substr( $route, 0, 255 ),
			'namespace'     => self::namespace_of( $route ),
			'status_code'   => $status,
			'duration_ms'   => $duration,
			'response_size' => $size,
			'user_id'       => get_current_user_id(),
			'source'        => $source,
			'auth_method'   => self::auth_method(),
			'error_code'    => substr( sanitize_key( $err_code ), 0, 100 ),
			'error_message' => substr( Redactor::redact_string( wp_strip_all_tags( $err_msg ) ), 0, 255 ),
			'is_slow'       => ( $perf && $duration >= (int) Settings::get( 'slow_threshold_ms' ) ) ? 1 : 0,
			'db_queries'    => (int) ( $extra['db_queries'] ?? 0 ),
			'memory_kb'     => (int) ( $extra['memory_kb'] ?? 0 ),
			'cache_hit'     => 'HIT' === ( $response->get_headers()['X-WPRAT-Cache'] ?? '' ) ? 1 : 0,
			'created_at'    => Database::now(),
		);

		$log_id = 0;
		// Errors are always logged; successful requests respect the sample rate.
		$sampled = $is_error || (int) Settings::get( 'log_sample_rate' ) >= 100 || wp_rand( 1, 100 ) <= (int) Settings::get( 'log_sample_rate' );
		if ( Settings::get( 'logging_enabled' ) && $sampled ) {
			$log_id = self::insert_log( $entry );
		}

		if ( Settings::get( 'inspection_enabled' ) && 'rest' === $source ) {
			Modules\Request_Inspector::capture( $request, $response, $entry, $log_id );
		}

		if ( Settings::get( 'security_enabled' ) && 'rest' === $source ) {
			Modules\Security_Monitor::observe( $request, $entry );
		}

		return $log_id;
	}

	/**
	 * Insert a log row.
	 *
	 * @param array $entry Entry.
	 */
	public static function insert_log( array $entry ): int {
		global $wpdb;
		$formats = array(
			'request_id'    => '%s',
			'method'        => '%s',
			'route'         => '%s',
			'namespace'     => '%s',
			'status_code'   => '%d',
			'duration_ms'   => '%f',
			'response_size' => '%d',
			'user_id'       => '%d',
			'source'        => '%s',
			'auth_method'   => '%s',
			'error_code'    => '%s',
			'error_message' => '%s',
			'is_slow'       => '%d',
			'db_queries'    => '%d',
			'memory_kb'     => '%d',
			'cache_hit'     => '%d',
			'created_at'    => '%s',
		);
		// Only known columns, formats matched by key (not by position).
		$row = array_intersect_key( $entry, $formats );
		$ok  = $wpdb->insert( Database::table( 'logs' ), $row, array_values( array_intersect_key( array_replace( $row, $formats ), $row ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Namespace of a route ("/wp/v2/posts" => "wp/v2").
	 *
	 * @param string $route Route.
	 */
	public static function namespace_of( string $route ): string {
		$parts = explode( '/', trim( $route, '/' ) );
		if ( count( $parts ) >= 2 && preg_match( '/^v?\d/', $parts[1] ) ) {
			return $parts[0] . '/' . $parts[1];
		}
		return $parts[0] ?? '';
	}
}
