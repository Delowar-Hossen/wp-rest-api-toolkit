<?php
/**
 * Postman-style request tester.
 *
 * Two transports:
 *  - In-process: this site's REST API is dispatched with rest_do_request(), as the
 *    logged-in admin ("session") or as an anonymous visitor ("none"). No network, no SSRF surface.
 *  - HTTP: a real HTTP request through the WordPress HTTP API, used for this site with
 *    Application Passwords / toolkit keys, and — only if enabled in Settings — for external
 *    APIs. External destinations are validated, DNS-pinned, redirect-checked, size/time limited,
 *    and TLS verification is always on.
 *
 * @package WPRAT
 */

namespace WPRAT\Modules;

use WP_Error;
use WP_REST_Request;
use WPRAT\Admin\Ajax;
use WPRAT\Database;
use WPRAT\Helpers\Redactor;
use WPRAT\Helpers\Sanitizer;
use WPRAT\Helpers\Validator;
use WPRAT\Logger;
use WPRAT\Security;

defined( 'ABSPATH' ) || exit;

/**
 * Request tester.
 */
final class Request_Tester {

	public const AUTH_TYPES = array( 'session', 'none', 'app_password', 'toolkit_key', 'bearer', 'basic' );

	public const BODY_TYPES = array( 'none', 'json', 'form', 'multipart', 'raw' );

	public const MAX_REDIRECTS = 3;

	public const HISTORY_META = 'wprat_request_history';

	/**
	 * Register AJAX actions.
	 */
	public function register(): void {
		Ajax::add( 'tester_send', array( $this, 'ajax_send' ) );
		Ajax::add( 'saved_list', array( $this, 'ajax_saved_list' ) );
		Ajax::add( 'saved_get', array( $this, 'ajax_saved_get' ) );
		Ajax::add( 'saved_save', array( $this, 'ajax_saved_save' ) );
		Ajax::add( 'saved_delete', array( $this, 'ajax_saved_delete' ) );
		Ajax::add( 'history_list', array( $this, 'ajax_history_list' ) );
		Ajax::add( 'history_clear', array( $this, 'ajax_history_clear' ) );
	}

	/**
	 * Normalise a raw request spec from the UI. Secrets in `auth` are kept only in memory.
	 *
	 * @param array $raw        Raw spec.
	 * @param bool  $allow_vars Allow {{variables}} (saving templates; they are replaced in the browser before sending).
	 * @return array|WP_Error
	 */
	public static function normalise( array $raw, bool $allow_vars = false ) {
		$method = Validator::method( (string) ( $raw['method'] ?? 'GET' ) );
		if ( ! $method ) {
			return new WP_Error( 'wprat_method', __( 'Unsupported HTTP method.', 'wp-rest-api-toolkit' ) );
		}
		$url_raw  = trim( (string) ( $raw['url'] ?? '' ) );
		$has_vars = $allow_vars && false !== strpos( wp_json_encode( $raw ), '{{' );
		$url      = $has_vars && false !== strpos( $url_raw, '{{' ) ? sanitize_text_field( $url_raw ) : esc_url_raw( $url_raw, array( 'http', 'https' ) );
		if ( '' === $url ) {
			return new WP_Error( 'wprat_url', __( 'Enter a valid http(s) URL.', 'wp-rest-api-toolkit' ) );
		}
		$body_type = (string) ( $raw['body_type'] ?? 'none' );
		$body_type = in_array( $body_type, self::BODY_TYPES, true ) ? $body_type : 'none';
		$auth      = is_array( $raw['auth'] ?? null ) ? $raw['auth'] : array();
		$auth_type = (string) ( $auth['type'] ?? 'session' );
		$auth_type = in_array( $auth_type, self::AUTH_TYPES, true ) ? $auth_type : 'session';
		$body      = (string) ( $raw['body'] ?? '' );
		if ( strlen( $body ) > 1048576 ) {
			return new WP_Error( 'wprat_body', __( 'Request body is larger than 1 MB.', 'wp-rest-api-toolkit' ) );
		}
		if ( 'json' === $body_type && '' !== trim( $body ) && ! $has_vars ) {
			json_decode( $body );
			if ( JSON_ERROR_NONE !== json_last_error() ) {
				/* translators: %s: JSON error. */
				return new WP_Error( 'wprat_json', sprintf( __( 'The JSON body is invalid: %s', 'wp-rest-api-toolkit' ), json_last_error_msg() ) );
			}
		}
		$mode = (string) ( $raw['mode'] ?? 'auto' );
		$mode = in_array( $mode, array( 'auto', 'internal', 'http' ), true ) ? $mode : 'auto';

		return array(
			'method'           => $method,
			'url'              => $url,
			'mode'             => $mode,
			'headers'          => Sanitizer::pairs( $raw['headers'] ?? array(), true ),
			'query'            => Sanitizer::pairs( $raw['query'] ?? array() ),
			'form'             => Sanitizer::pairs( $raw['form'] ?? array() ),
			'body_type'        => $body_type,
			'body'             => $body,
			'follow_redirects' => ! isset( $raw['follow_redirects'] ) || rest_sanitize_boolean( $raw['follow_redirects'] ),
			'auth'             => array(
				'type'     => $auth_type,
				'username' => sanitize_user( (string) ( $auth['username'] ?? '' ) ),
				'password' => (string) ( $auth['password'] ?? '' ),
				'token'    => trim( (string) ( $auth['token'] ?? '' ) ),
			),
		);
	}

	/**
	 * Merge query rows into the URL.
	 *
	 * @param string $url   URL.
	 * @param array  $query Query pairs.
	 */
	public static function build_url( string $url, array $query ): string {
		return $query ? add_query_arg( array_map( 'rawurlencode', $query ), $url ) : $url;
	}

	/**
	 * Map an own-site REST URL to a route + query (pretty and plain permalinks).
	 *
	 * @param string $url URL.
	 * @return array{route:string,query:array}
	 */
	public static function route_from_url( string $url ): array {
		$parts = wp_parse_url( $url );
		$query = array();
		if ( ! empty( $parts['query'] ) ) {
			parse_str( $parts['query'], $query );
		}
		if ( isset( $query['rest_route'] ) ) {
			$route = '/' . ltrim( (string) $query['rest_route'], '/' );
			unset( $query['rest_route'] );
			return array(
				'route' => $route,
				'query' => $query,
			);
		}
		$rest_path = rtrim( (string) wp_parse_url( rest_url(), PHP_URL_PATH ), '/' );
		$path      = (string) ( $parts['path'] ?? '/' );
		$route     = '/' . ltrim( substr( $path, strlen( $rest_path ) ), '/' );
		return array(
			'route' => untrailingslashit( $route ) ? ( $route ) : '/',
			'query' => $query,
		);
	}

	/**
	 * Decide the transport.
	 *
	 * @param array $spec Normalised spec.
	 * @return string|WP_Error internal|http
	 */
	public static function transport( array $spec ) {
		$own = Security::is_own_rest_url( $spec['url'] );
		if ( 'internal' === $spec['mode'] ) {
			if ( ! $own ) {
				return new WP_Error( 'wprat_internal_only', __( 'In-process mode only works for this site\'s REST API.', 'wp-rest-api-toolkit' ) );
			}
			if ( ! in_array( $spec['auth']['type'], array( 'session', 'none' ), true ) ) {
				return new WP_Error( 'wprat_internal_auth', __( 'In-process mode supports "Current session" and "No auth" only. Use HTTP mode to test Application Passwords or API keys.', 'wp-rest-api-toolkit' ) );
			}
			return 'internal';
		}
		if ( 'http' === $spec['mode'] ) {
			if ( 'session' === $spec['auth']['type'] ) {
				return new WP_Error( 'wprat_session_http', __( 'Your login cookie is never forwarded over HTTP. Choose another authentication method or use in-process mode.', 'wp-rest-api-toolkit' ) );
			}
			return 'http';
		}
		// Auto.
		if ( $own && in_array( $spec['auth']['type'], array( 'session', 'none' ), true ) ) {
			return 'internal';
		}
		if ( 'session' === $spec['auth']['type'] ) {
			return new WP_Error( 'wprat_session_external', __( '"Current session" only works for this site. Choose another authentication method for external APIs.', 'wp-rest-api-toolkit' ) );
		}
		return 'http';
	}

	/**
	 * Execute a request spec. Service method used by AJAX, tests and WP-CLI.
	 *
	 * @param array $spec Normalised spec.
	 * @return array|WP_Error Result payload.
	 */
	public static function execute( array $spec ) {
		$transport = self::transport( $spec );
		if ( is_wp_error( $transport ) ) {
			return $transport;
		}
		$result = 'internal' === $transport ? self::dispatch_internal( $spec ) : self::dispatch_http( $spec );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$result['transport'] = $transport;
		return $result;
	}

	/**
	 * In-process dispatch through the REST server.
	 *
	 * @param array $spec Spec.
	 * @return array
	 */
	private static function dispatch_internal( array $spec ): array {
		$target = self::route_from_url( $spec['url'] );
		$query  = array_merge( $target['query'], $spec['query'] );

		$request = new WP_REST_Request( $spec['method'], $target['route'] );
		$request->set_query_params( $query );
		foreach ( $spec['headers'] as $name => $value ) {
			$request->set_header( $name, $value );
		}
		switch ( $spec['body_type'] ) {
			case 'json':
				$request->set_header( 'Content-Type', 'application/json' );
				$request->set_body( $spec['body'] );
				break;
			case 'form':
			case 'multipart':
				$request->set_header( 'Content-Type', 'application/x-www-form-urlencoded' );
				$request->set_body_params( $spec['form'] );
				break;
			case 'raw':
				$request->set_body( $spec['body'] );
				break;
		}

		$previous_user = get_current_user_id();
		if ( 'none' === $spec['auth']['type'] ) {
			wp_set_current_user( 0 );
		}

		$server = rest_get_server();
		$start  = microtime( true );
		try {
			$response = rest_do_request( $request );
		} finally {
			$duration = ( microtime( true ) - $start ) * 1000;
			if ( 'none' === $spec['auth']['type'] ) {
				wp_set_current_user( $previous_user );
			}
		}

		$data    = $server->response_to_data( $response, isset( $query['_embed'] ) );
		$body    = (string) wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		$headers = array_merge( array( 'Content-Type' => 'application/json; charset=' . get_option( 'blog_charset' ) ), $response->get_headers() );
		if ( 204 === $response->get_status() ) {
			$body = '';
		}

		// Record tester runs in the activity log (source = tester).
		if ( Settings::get( 'logging_enabled' ) ) {
			( new Logger() )->record( $request, $response, $duration, 'tester' );
		}

		return self::format_result( (int) $response->get_status(), $headers, $body, $duration, self::build_url( $spec['url'], $spec['query'] ), $spec['method'] );
	}

	/**
	 * Real HTTP dispatch with SSRF protections.
	 *
	 * @param array $spec Spec.
	 * @return array|WP_Error
	 */
	private static function dispatch_http( array $spec ) {
		$url       = self::build_url( $spec['url'], $spec['query'] );
		$validated = Security::validate_outbound_url( $url );
		if ( is_wp_error( $validated ) ) {
			return $validated;
		}

		$headers = $spec['headers'];
		$auth    = $spec['auth'];
		switch ( $auth['type'] ) {
			case 'app_password':
			case 'basic':
				if ( '' === $auth['username'] || '' === $auth['password'] ) {
					return new WP_Error( 'wprat_auth', __( 'Enter a username and password.', 'wp-rest-api-toolkit' ) );
				}
				$headers['Authorization'] = 'Basic ' . base64_encode( $auth['username'] . ':' . str_replace( ' ', '', $auth['password'] ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
				break;
			case 'toolkit_key':
				if ( ! Auth_Manager::parse_token( $auth['token'] ) ) {
					return new WP_Error( 'wprat_auth', __( 'Enter a valid toolkit API key (wprat_…).', 'wp-rest-api-toolkit' ) );
				}
				$headers['X-WPRAT-Key'] = $auth['token'];
				break;
			case 'bearer':
				if ( '' === $auth['token'] || ! Validator::header_value( $auth['token'] ) ) {
					return new WP_Error( 'wprat_auth', __( 'Enter a bearer token.', 'wp-rest-api-toolkit' ) );
				}
				$headers['Authorization'] = 'Bearer ' . $auth['token'];
				break;
		}

		$body = null;
		switch ( $spec['body_type'] ) {
			case 'json':
				$headers['Content-Type'] = $headers['Content-Type'] ?? 'application/json';
				$body                    = $spec['body'];
				break;
			case 'form':
				$headers['Content-Type'] = 'application/x-www-form-urlencoded';
				$body                    = http_build_query( $spec['form'] );
				break;
			case 'multipart':
				$boundary                = 'wprat' . wp_generate_password( 24, false );
				$headers['Content-Type'] = 'multipart/form-data; boundary=' . $boundary;
				$body                    = '';
				foreach ( $spec['form'] as $k => $v ) {
					$body .= "--{$boundary}\r\nContent-Disposition: form-data; name=\"" . str_replace( array( '"', "\r", "\n" ), '', $k ) . "\"\r\n\r\n{$v}\r\n";
				}
				$body .= "--{$boundary}--\r\n";
				break;
			case 'raw':
				$body = $spec['body'];
				break;
		}

		$args = array(
			'method'              => $spec['method'],
			'headers'             => $headers,
			'body'                => $body,
			'timeout'             => (int) Settings::get( 'request_timeout' ),
			'redirection'         => 0,
			'sslverify'           => true,
			'limit_response_size' => (int) Settings::get( 'max_response_bytes' ),
			'user-agent'          => 'WP-REST-API-Toolkit/' . WPRAT_VERSION . '; ' . home_url(),
			'reject_unsafe_urls'  => false, // Validation is done by Security::validate_outbound_url (own-site loopback is allowed).
		);

		$start     = microtime( true );
		$hops      = 0;
		$current   = $validated;
		$redirects = array();
		do {
			$pin      = Security::pin_dns( $current );
			$response = wp_remote_request( $current['url'], $args );
			Security::unpin_dns( $pin );

			if ( is_wp_error( $response ) ) {
				$msg = $response->get_error_message();
				if ( false !== stripos( $msg, 'SSL' ) || false !== stripos( $msg, 'certificate' ) ) {
					$msg .= ' ' . __( 'TLS certificate verification is always enabled. Local development sites with self-signed certificates should be tested in in-process mode or over http://.', 'wp-rest-api-toolkit' );
				}
				return new WP_Error( 'wprat_http', $msg );
			}

			$code     = (int) wp_remote_retrieve_response_code( $response );
			$location = (string) wp_remote_retrieve_header( $response, 'location' );
			if ( ! $spec['follow_redirects'] || $code < 300 || $code >= 400 || '' === $location || $hops >= self::MAX_REDIRECTS ) {
				break;
			}
			$next           = \WP_Http::make_absolute_url( $location, $current['url'] );
			$next_validated = Security::validate_outbound_url( $next );
			if ( is_wp_error( $next_validated ) ) {
				/* translators: %s: error. */
				return new WP_Error( 'wprat_redirect', sprintf( __( 'Blocked redirect: %s', 'wp-rest-api-toolkit' ), $next_validated->get_error_message() ) );
			}
			// Never carry credentials to a different host.
			if ( strtolower( (string) wp_parse_url( $next, PHP_URL_HOST ) ) !== strtolower( (string) wp_parse_url( $current['url'], PHP_URL_HOST ) ) ) {
				unset( $args['headers']['Authorization'], $args['headers']['X-WPRAT-Key'], $args['headers']['Cookie'] );
			}
			// 303 (and 301/302 for POST, like browsers) become GET without body.
			if ( 303 === $code || ( in_array( $code, array( 301, 302 ), true ) && 'POST' === $args['method'] ) ) {
				$args['method'] = 'GET';
				$args['body']   = null;
			}
			$redirects[] = Redactor::url( $next );
			$current     = $next_validated;
			++$hops;
		} while ( true );

		$duration = ( microtime( true ) - $start ) * 1000;
		$headers  = array();
		foreach ( wp_remote_retrieve_headers( $response ) as $name => $value ) {
			$headers[ $name ] = $value;
		}
		$result              = self::format_result( (int) wp_remote_retrieve_response_code( $response ), $headers, (string) wp_remote_retrieve_body( $response ), $duration, $current['url'], $args['method'] );
		$result['redirects'] = $redirects;
		$result['truncated'] = strlen( (string) wp_remote_retrieve_body( $response ) ) >= (int) Settings::get( 'max_response_bytes' );

		if ( Settings::get( 'logging_enabled' ) && ! $validated['own'] ) {
			Logger::insert_log(
				array(
					'request_id'    => wp_generate_uuid4(),
					'method'        => $spec['method'],
					'route'         => substr( Redactor::url( strtok( $current['url'], '?' ) ), 0, 255 ),
					'namespace'     => 'external:' . substr( $current['host'], 0, 80 ),
					'status_code'   => $result['status'],
					'duration_ms'   => round( $duration, 2 ),
					'response_size' => $result['size'],
					'user_id'       => get_current_user_id(),
					'source'        => 'tester',
					'auth_method'   => $auth['type'],
					'error_code'    => '',
					'error_message' => $result['status'] >= 400 ? substr( (string) wp_remote_retrieve_response_message( $response ), 0, 255 ) : '',
					'is_slow'       => $duration >= (int) Settings::get( 'slow_threshold_ms' ) ? 1 : 0,
					'created_at'    => Database::now(),
				)
			);
		}
		return $result;
	}

	/**
	 * Build the response payload for the UI.
	 *
	 * @param int    $status   Status.
	 * @param array  $headers  Headers.
	 * @param string $body     Body.
	 * @param float  $duration Duration ms.
	 * @param string $url      Final URL.
	 * @param string $method   Method.
	 */
	public static function format_result( int $status, array $headers, string $body, float $duration, string $url, string $method ): array {
		$content_type = '';
		foreach ( $headers as $k => $v ) {
			if ( 'content-type' === strtolower( (string) $k ) ) {
				$content_type = is_array( $v ) ? (string) reset( $v ) : (string) $v;
			}
		}
		$size   = strlen( $body );
		$binary = '' !== $body && ! mb_check_encoding( $body, 'UTF-8' );
		$json   = null;
		if ( ! $binary && '' !== trim( $body ) ) {
			$decoded = json_decode( $body, true );
			if ( JSON_ERROR_NONE === json_last_error() ) {
				$json = $decoded;
			}
		}
		return array(
			'status'       => $status,
			'status_text'  => get_status_header_desc( $status ),
			'duration_ms'  => round( $duration, 2 ),
			'size'         => $size,
			'headers'      => self::display_headers( $headers ),
			'content_type' => $content_type,
			'is_json'      => null !== $json,
			'is_binary'    => $binary,
			'body'         => $binary ? '' : $body,
			'url'          => Redactor::url( $url ),
			'method'       => $method,
		);
	}

	/**
	 * Headers for display: Set-Cookie values are masked.
	 *
	 * @param array $headers Headers.
	 */
	private static function display_headers( array $headers ): array {
		$out = array();
		foreach ( $headers as $k => $v ) {
			$v                  = is_array( $v ) ? implode( ', ', array_map( 'strval', $v ) ) : (string) $v;
			$out[ (string) $k ] = in_array( strtolower( (string) $k ), array( 'set-cookie', 'authorization' ), true ) ? Redactor::MASK : $v;
		}
		return $out;
	}

	/**
	 * Strip secrets from a spec before it is persisted.
	 *
	 * @param array $spec Spec.
	 */
	public static function storable( array $spec ): array {
		$spec['auth']    = array(
			'type'     => $spec['auth']['type'],
			'username' => $spec['auth']['username'],
		);
		$spec['headers'] = Redactor::headers( $spec['headers'] );
		return $spec;
	}

	/* ---------------------------------------------------------------------
	 * AJAX
	 * ------------------------------------------------------------------- */

	/**
	 * Send a request.
	 */
	public function ajax_send(): void {
		$user   = get_current_user_id();
		$runner = '1' === Ajax::text( 'runner' );
		$limit  = $runner ? max( 120, (int) Settings::get( 'tester_rate_limit' ) ) : (int) Settings::get( 'tester_rate_limit' );
		if ( ! Security::rate_limit( ( $runner ? 'runner|' : 'tester|' ) . $user, $limit, 60 ) ) {
			Security_Monitor::event( 'rate_limited', 'info', 'Request tester rate limit reached', array( 'status_code' => 429 ) );
			wp_send_json_error( array( 'message' => __( 'Rate limit reached for the request tester. Wait a minute and try again.', 'wp-rest-api-toolkit' ) ), 429 );
		}
		$raw  = Ajax::raw( 'request' );
		$raw  = is_string( $raw ) ? json_decode( $raw, true ) : $raw;
		$spec = is_array( $raw ) ? self::normalise( $raw ) : new WP_Error( 'wprat_bad', __( 'Invalid request.', 'wp-rest-api-toolkit' ) );
		if ( is_wp_error( $spec ) ) {
			wp_send_json_error( array( 'message' => $spec->get_error_message() ), 400 );
		}
		$result = self::execute( $spec );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error(
				array(
					'message' => $result->get_error_message(),
					'code'    => $result->get_error_code(),
				),
				400
			);
		}

		if ( $result['status'] < 400 ) {
			Onboarding::count_success();
		}
		self::push_history( $spec, $result );
		$saved_id = Ajax::int( 'saved_id' );
		if ( $saved_id ) {
			self::store_last_result( $saved_id, $result );
		}
		wp_send_json_success( $result );
	}

	/**
	 * Keep the last 25 runs in user meta (redacted, response capped at 16 KB).
	 *
	 * @param array $spec   Spec.
	 * @param array $result Result.
	 */
	private static function push_history( array $spec, array $result ): void {
		$user    = get_current_user_id();
		$history = get_user_meta( $user, self::HISTORY_META, true );
		$history = is_array( $history ) ? $history : array();
		array_unshift(
			$history,
			array(
				'id'       => wp_generate_uuid4(),
				'time'     => Database::now(),
				'request'  => self::storable( $spec ),
				'response' => array_merge( $result, array( 'body' => Sanitizer::truncate( $result['body'], 16384 ) ) ),
			)
		);
		update_user_meta( $user, self::HISTORY_META, array_slice( $history, 0, 25 ) );
	}

	/**
	 * History list.
	 */
	public function ajax_history_list(): void {
		$history = get_user_meta( get_current_user_id(), self::HISTORY_META, true );
		wp_send_json_success( array( 'items' => is_array( $history ) ? $history : array() ) );
	}

	/**
	 * Clear history.
	 */
	public function ajax_history_clear(): void {
		delete_user_meta( get_current_user_id(), self::HISTORY_META );
		wp_send_json_success( array( 'message' => __( 'History cleared.', 'wp-rest-api-toolkit' ) ) );
	}

	/**
	 * Save the last result to a saved request.
	 *
	 * @param int   $id     Saved id.
	 * @param array $result Result.
	 */
	private static function store_last_result( int $id, array $result ): void {
		global $wpdb;
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			Database::table( 'saved' ),
			array(
				'last_status'      => $result['status'],
				'last_duration_ms' => $result['duration_ms'],
				'last_response'    => wp_json_encode( array_merge( $result, array( 'body' => Sanitizer::truncate( $result['body'], 65536 ) ) ) ),
				'last_run_at'      => Database::now(),
			),
			array(
				'id'      => $id,
				'user_id' => get_current_user_id(),
			)
		);
	}

	/**
	 * Saved requests of the current user.
	 */
	public function ajax_saved_list(): void {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, name, collection, method, url, last_status, last_duration_ms, last_run_at, updated_at FROM ' . Database::table( 'saved' ) . ' WHERE user_id = %d ORDER BY collection ASC, sort_order ASC, updated_at DESC LIMIT 500', get_current_user_id() ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
		wp_send_json_success( array( 'items' => $rows ? $rows : array() ) );
	}

	/**
	 * Load one saved request.
	 */
	public function ajax_saved_get(): void {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Database::table( 'saved' ) . ' WHERE id = %d AND user_id = %d', Ajax::int( 'id' ), get_current_user_id() ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
		if ( ! $row ) {
			wp_send_json_error( array( 'message' => __( 'Saved request not found.', 'wp-rest-api-toolkit' ) ), 404 );
		}
		$extra = json_decode( (string) $row['body'], true );
		wp_send_json_success(
			array(
				'id'            => (int) $row['id'],
				'name'          => $row['name'],
				'request'       => array(
					'method'    => $row['method'],
					'url'       => $row['url'],
					'mode'      => $row['mode'],
					'headers'   => Sanitizer::rows( (array) json_decode( (string) $row['headers'], true ) ),
					'query'     => Sanitizer::rows( (array) json_decode( (string) $row['query_params'], true ) ),
					'form'      => Sanitizer::rows( (array) ( $extra['form'] ?? array() ) ),
					'body_type' => $row['body_type'],
					'body'      => (string) ( $extra['body'] ?? '' ),
					'auth'      => array(
						'type'     => $row['auth_type'],
						'username' => (string) ( $extra['username'] ?? '' ),
					),
				),
				'collection'    => (string) $row['collection'],
				'tests'         => $row['tests'] ? (array) json_decode( (string) $row['tests'], true ) : array(),
				'last_response' => $row['last_response'] ? json_decode( $row['last_response'], true ) : null,
				'last_run_at'   => $row['last_run_at'],
			)
		);
	}

	/**
	 * Create or update a saved request.
	 */
	public function ajax_saved_save(): void {
		global $wpdb;
		$raw  = Ajax::raw( 'request' );
		$raw  = is_string( $raw ) ? json_decode( $raw, true ) : $raw;
		$spec = is_array( $raw ) ? self::normalise( $raw, true ) : new WP_Error( 'wprat_bad', __( 'Invalid request.', 'wp-rest-api-toolkit' ) );
		$name = Ajax::text( 'name' );
		if ( is_wp_error( $spec ) ) {
			wp_send_json_error( array( 'message' => $spec->get_error_message() ), 400 );
		}
		if ( '' === $name ) {
			wp_send_json_error( array( 'message' => __( 'Enter a name for this request.', 'wp-rest-api-toolkit' ) ), 400 );
		}
		$spec = self::storable( $spec );
		$data = array(
			'user_id'      => get_current_user_id(),
			'name'         => substr( $name, 0, 190 ),
			'method'       => $spec['method'],
			'url'          => $spec['url'],
			'mode'         => $spec['mode'],
			'headers'      => wp_json_encode( $spec['headers'] ),
			'query_params' => wp_json_encode( $spec['query'] ),
			'body'         => wp_json_encode(
				array(
					'body'     => $spec['body'],
					'form'     => $spec['form'],
					'username' => $spec['auth']['username'],
				)
			),
			'body_type'    => $spec['body_type'],
			'auth_type'    => $spec['auth']['type'],
			'collection'   => substr( Ajax::text( 'collection' ), 0, 190 ),
			'tests'        => wp_json_encode( self::sanitize_tests( Ajax::raw( 'tests' ) ) ),
			'updated_at'   => Database::now(),
		);
		$id   = Ajax::int( 'id' );
		if ( $id ) {
			$wpdb->update(
				Database::table( 'saved' ),
				$data,
				array(
					'id'      => $id,
					'user_id' => get_current_user_id(),
				)
			); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		} else {
			$data['created_at'] = Database::now();
			$wpdb->insert( Database::table( 'saved' ), $data ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$id = (int) $wpdb->insert_id;
		}
		wp_send_json_success(
			array(
				'id'      => $id,
				'message' => __( 'Request saved.', 'wp-rest-api-toolkit' ),
			)
		);
	}

	/**
	 * Validate response tests: [{type, path?, value?}].
	 * Types: status, time_lt, body_contains, json_exists, json_eq, header_exists.
	 *
	 * @param mixed $raw Raw (array or JSON string).
	 */
	public static function sanitize_tests( $raw ): array {
		$raw = is_string( $raw ) ? json_decode( $raw, true ) : $raw;
		$out = array();
		foreach ( array_slice( is_array( $raw ) ? $raw : array(), 0, 30 ) as $t ) {
			if ( ! is_array( $t ) || ! in_array( $t['type'] ?? '', array( 'status', 'time_lt', 'body_contains', 'json_exists', 'json_eq', 'header_exists' ), true ) ) {
				continue;
			}
			$out[] = array(
				'type'  => $t['type'],
				'path'  => substr( sanitize_text_field( (string) ( $t['path'] ?? '' ) ), 0, 200 ),
				'value' => substr( sanitize_text_field( (string) ( $t['value'] ?? '' ) ), 0, 500 ),
			);
		}
		return $out;
	}

	/**
	 * Delete a saved request.
	 */
	public function ajax_saved_delete(): void {
		global $wpdb;
		$wpdb->delete(
			Database::table( 'saved' ),
			array(
				'id'      => Ajax::int( 'id' ),
				'user_id' => get_current_user_id(),
			),
			array( '%d', '%d' )
		); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		wp_send_json_success( array( 'message' => __( 'Saved request deleted.', 'wp-rest-api-toolkit' ) ) );
	}
}
