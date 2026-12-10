<?php
/**
 * REST API Access Control and rate limits.
 *
 * Everything here is OFF until an administrator turns it on. Access Control starts in
 * "preview" mode, which only records what would have been blocked. Users who can manage
 * the toolkit (administrators) are never blocked or rate limited, so nobody can lock
 * themselves out of wp-admin.
 *
 * @package WPRAT
 */

namespace WPRAT\Modules;

use WP_Error;
use WP_REST_Request;
use WPRAT\Admin\Ajax;
use WPRAT\Capabilities;
use WPRAT\Database;
use WPRAT\Logger;
use WPRAT\Security;

defined( 'ABSPATH' ) || exit;

/**
 * Access control.
 */
final class Access_Control {

	public const OPTION = 'wprat_access';

	public const RATE_OPTION = 'wprat_rate_limits';

	public const LEVELS = array( 'public', 'logged_in', 'roles', 'api_clients', 'admins' );

	/**
	 * Routes that must stay reachable for visitors when "require login" is on.
	 */
	public const DEFAULT_ALLOWLIST = array( '/oembed/1.0/', '/wprat/v1/auth/', '/contact-form-7/', '/wc/store/', '/jwt-auth/', '/wprat-custom/v1/' );

	/**
	 * Rate-limit rule that applied to this request (for response headers).
	 *
	 * @var array|null
	 */
	private static ?array $applied_limit = null;

	/**
	 * Defaults.
	 */
	public static function defaults(): array {
		return array(
			'enabled'      => false,
			'mode'         => 'preview',
			'hide_users'   => false,
			'require_auth' => false,
			'allowlist'    => implode( "\n", self::DEFAULT_ALLOWLIST ),
			'rules'        => array(),
		);
	}

	/**
	 * Current config.
	 */
	public static function config(): array {
		$c = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $c ) ? $c : array() );
	}

	/**
	 * Validate and save config.
	 *
	 * @param array $in Raw input.
	 */
	public static function save( array $in ): array {
		$out   = array(
			'enabled'      => ! empty( $in['enabled'] ) && rest_sanitize_boolean( $in['enabled'] ),
			'mode'         => ( $in['mode'] ?? 'preview' ) === 'enforce' ? 'enforce' : 'preview',
			'hide_users'   => ! empty( $in['hide_users'] ) && rest_sanitize_boolean( $in['hide_users'] ),
			'require_auth' => ! empty( $in['require_auth'] ) && rest_sanitize_boolean( $in['require_auth'] ),
			'allowlist'    => '',
			'rules'        => array(),
		);
		$allow = array();
		foreach ( preg_split( '/[\r\n]+/', (string) ( $in['allowlist'] ?? '' ) ) as $line ) {
			$line = trim( sanitize_text_field( $line ) );
			if ( '' !== $line ) {
				$allow[] = '/' . ltrim( $line, '/' );
			}
		}
		$out['allowlist'] = implode( "\n", array_unique( $allow ) );
		$roles            = array_keys( wp_roles()->get_names() );
		foreach ( array_slice( (array) ( $in['rules'] ?? array() ), 0, 200 ) as $rule ) {
			if ( ! is_array( $rule ) || empty( $rule['route'] ) ) {
				continue;
			}
			$level          = in_array( $rule['access'] ?? '', self::LEVELS, true ) ? $rule['access'] : 'logged_in';
			$out['rules'][] = array(
				'route'   => substr( '/' . ltrim( sanitize_text_field( wp_unslash( (string) $rule['route'] ) ), '/' ), 0, 255 ),
				'methods' => array_values( array_intersect( array_map( 'strtoupper', (array) ( $rule['methods'] ?? array() ) ), array( 'GET', 'POST', 'PUT', 'PATCH', 'DELETE' ) ) ),
				'access'  => $level,
				'roles'   => array_values( array_intersect( (array) ( $rule['roles'] ?? array() ), $roles ) ),
			);
		}
		update_option( self::OPTION, $out, false );
		return $out;
	}

	/**
	 * Rate-limit rules.
	 */
	public static function rate_rules(): array {
		$r = get_option( self::RATE_OPTION, array() );
		return is_array( $r ) ? $r : array();
	}

	/**
	 * Save rate-limit rules.
	 *
	 * @param array $rules Raw rules.
	 */
	public static function save_rate_rules( array $rules ): array {
		$out = array();
		foreach ( array_slice( $rules, 0, 50 ) as $r ) {
			if ( ! is_array( $r ) ) {
				continue;
			}
			$limit  = (int) ( $r['limit'] ?? 0 );
			$window = (int) ( $r['window'] ?? 60 );
			if ( $limit < 1 || $limit > 1000000 || ! in_array( $window, array( 60, 3600, 86400 ), true ) ) {
				continue;
			}
			$out[] = array(
				'enabled' => ! isset( $r['enabled'] ) || rest_sanitize_boolean( $r['enabled'] ),
				'scope'   => in_array( $r['scope'] ?? 'ip', array( 'ip', 'key', 'user' ), true ) ? $r['scope'] : 'ip',
				'route'   => substr( '/' . ltrim( sanitize_text_field( (string) ( $r['route'] ?? '/' ) ), '/' ), 0, 255 ),
				'limit'   => $limit,
				'window'  => $window,
			);
		}
		update_option( self::RATE_OPTION, $out, false );
		return $out;
	}

	/**
	 * Register runtime hooks + AJAX.
	 */
	public function register(): void {
		add_filter( 'rest_pre_dispatch', array( $this, 'enforce' ), 6, 3 );
		add_filter( 'rest_pre_dispatch', array( $this, 'rate_limit' ), 7, 3 );
		add_filter( 'rest_post_dispatch', array( $this, 'rate_headers' ), 10, 3 );
	}

	/**
	 * AJAX handlers.
	 */
	public function register_ajax(): void {
		Ajax::add( 'access_get', array( $this, 'ajax_get' ) );
		Ajax::add( 'access_save', array( $this, 'ajax_save' ) );
		Ajax::add( 'access_preset', array( $this, 'ajax_preset' ) );
		Ajax::add( 'rate_save', array( $this, 'ajax_rate_save' ) );
	}

	/**
	 * Does a rule route match a concrete route? Rule routes are either a registered route
	 * pattern (with (?P<…>) groups) or a prefix ending in "*".
	 *
	 * @param string $rule  Rule route.
	 * @param string $route Concrete route.
	 */
	public static function route_matches( string $rule, string $route ): bool {
		if ( '/*' === $rule || '*' === $rule ) {
			return true;
		}
		if ( '*' === substr( $rule, -1 ) ) {
			return 0 === strpos( $route, substr( $rule, 0, -1 ) );
		}
		if ( false !== strpos( $rule, '(?P<' ) ) {
			return (bool) @preg_match( '@^' . $rule . '$@i', $route ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
		return untrailingslashit( $rule ) === untrailingslashit( $route );
	}

	/**
	 * Is the request authenticated by an API client method (not a browser cookie)?
	 */
	private static function is_api_client(): bool {
		return in_array( Logger::auth_method(), array( 'toolkit_key', 'application_password', 'jwt' ), true );
	}

	/**
	 * Decide the access level required for a request. Returns [level, roles, reason] or null.
	 *
	 * @param string $route  Route.
	 * @param string $method Method.
	 * @param array  $c      Config.
	 */
	public static function required_level( string $route, string $method, array $c ): ?array {
		// Explicit rules win; the longest (most specific) rule route first.
		$rules = $c['rules'];
		usort( $rules, static fn( $a, $b ) => strlen( $b['route'] ) <=> strlen( $a['route'] ) );
		foreach ( $rules as $rule ) {
			if ( self::route_matches( $rule['route'], $route ) && ( empty( $rule['methods'] ) || in_array( $method, $rule['methods'], true ) ) ) {
				return array( $rule['access'], $rule['roles'], 'rule ' . $rule['route'] );
			}
		}
		if ( $c['hide_users'] && preg_match( '#^/wp/v2/users(/|$)#', $route ) ) {
			return array( 'logged_in', array(), 'preset hide_users' );
		}
		if ( $c['require_auth'] ) {
			foreach ( array_filter( explode( "\n", (string) $c['allowlist'] ) ) as $prefix ) {
				if ( 0 === strpos( $route, trim( $prefix ) ) ) {
					return null;
				}
			}
			return array( 'logged_in', array(), 'preset require_auth' );
		}
		return null;
	}

	/**
	 * Does the current user satisfy a level?
	 *
	 * @param string $level Level.
	 * @param array  $roles Roles.
	 */
	public static function satisfies( string $level, array $roles ): bool {
		switch ( $level ) {
			case 'public':
				return true;
			case 'logged_in':
				return is_user_logged_in();
			case 'api_clients':
				return self::is_api_client();
			case 'roles':
				$user = wp_get_current_user();
				return $user->exists() && (bool) array_intersect( $roles, (array) $user->roles );
			case 'admins':
				return current_user_can( 'manage_options' );
		}
		return false;
	}

	/**
	 * rest_pre_dispatch: enforce access rules.
	 *
	 * @param mixed           $result  Result.
	 * @param mixed           $server  Server.
	 * @param WP_REST_Request $request Request.
	 * @return mixed
	 */
	public function enforce( $result, $server, $request ) {
		if ( null !== $result || ! $request instanceof WP_REST_Request ) {
			return $result;
		}
		$c = self::config();
		if ( ! $c['enabled'] || Capabilities::can_manage() || current_user_can( 'manage_options' ) ) {
			return $result;
		}
		$route  = (string) $request->get_route();
		$method = strtoupper( $request->get_method() );
		if ( 'OPTIONS' === $method ) {
			return $result; // CORS preflight and discovery.
		}
		$need = self::required_level( $route, $method, $c );
		if ( ! $need || self::satisfies( $need[0], $need[1] ) ) {
			return $result;
		}
		if ( 'preview' === $c['mode'] ) {
			$key = 'wprat_acp_' . md5( $route . $method );
			if ( ! get_transient( $key ) ) {
				set_transient( $key, 1, HOUR_IN_SECONDS );
				Security_Monitor::event(
					'access_preview',
					'info',
					'Would block (' . $need[2] . ')',
					array(
						'route'       => $route,
						'method'      => $method,
						'status_code' => is_user_logged_in() ? 403 : 401,
					)
				);
			}
			return $result;
		}
		Security_Monitor::event(
			'access_blocked',
			'info',
			'Blocked by ' . $need[2],
			array(
				'route'       => $route,
				'method'      => $method,
				'status_code' => is_user_logged_in() ? 403 : 401,
			)
		);
		return new WP_Error(
			'wprat_access_denied',
			is_user_logged_in() ? __( 'You are not allowed to access this endpoint.', 'wp-rest-api-toolkit' ) : __( 'Authentication is required to access this endpoint.', 'wp-rest-api-toolkit' ),
			array( 'status' => is_user_logged_in() ? 403 : 401 )
		);
	}

	/**
	 * rest_pre_dispatch: rate limits.
	 *
	 * @param mixed           $result  Result.
	 * @param mixed           $server  Server.
	 * @param WP_REST_Request $request Request.
	 * @return mixed
	 */
	public function rate_limit( $result, $server, $request ) {
		self::$applied_limit = null;
		if ( null !== $result || ! $request instanceof WP_REST_Request || Capabilities::can_manage() ) {
			return $result;
		}
		$rules = array_filter( self::rate_rules(), static fn( $r ) => ! empty( $r['enabled'] ) );
		if ( ! $rules ) {
			return $result;
		}
		$route = (string) $request->get_route();
		foreach ( array_values( $rules ) as $i => $rule ) {
			if ( ! self::route_matches( $rule['route'], $route ) ) {
				continue;
			}
			switch ( $rule['scope'] ) {
				case 'key':
					$who = Auth_Manager::current_credential_id() ? 'k' . Auth_Manager::current_credential_id() : '';
					break;
				case 'user':
					$who = get_current_user_id() ? 'u' . get_current_user_id() : '';
					break;
				default:
					$who = 'i' . Security::ip_hash( Security::client_ip() );
			}
			if ( '' === $who || 'i' === $who ) {
				continue;
			}
			$bucket              = 'rate|' . $i . '|' . $rule['route'] . '|' . $who;
			$allowed             = Security::rate_limit( $bucket, (int) $rule['limit'], (int) $rule['window'] );
			$used                = Security::rate_count( $bucket, (int) $rule['window'] );
			$reset               = (int) ( ( floor( time() / $rule['window'] ) + 1 ) * $rule['window'] ) - time();
			self::$applied_limit = array(
				'limit'     => (int) $rule['limit'],
				'remaining' => max( 0, (int) $rule['limit'] - $used ),
				'reset'     => $reset,
			);
			if ( ! $allowed ) {
				$key = 'wprat_rle_' . md5( $bucket );
				if ( ! get_transient( $key ) ) {
					set_transient( $key, 1, (int) $rule['window'] );
					Security_Monitor::event(
						'rate_limited',
						'warning',
						sprintf( 'Rate limit %d per %ds reached (%s)', $rule['limit'], $rule['window'], $rule['scope'] ),
						array(
							'route'       => $route,
							'method'      => $request->get_method(),
							'status_code' => 429,
						)
					);
				}
				return new WP_Error( 'wprat_rate_limited', __( 'Rate limit exceeded. Try again later.', 'wp-rest-api-toolkit' ), array( 'status' => 429 ) );
			}
			break; // The first matching rule applies.
		}
		return $result;
	}

	/**
	 * Add X-RateLimit-* and Retry-After headers.
	 *
	 * @param mixed $response Response.
	 * @return mixed
	 */
	public function rate_headers( $response ) {
		if ( self::$applied_limit && $response instanceof \WP_REST_Response ) {
			$response->header( 'X-RateLimit-Limit', (string) self::$applied_limit['limit'] );
			$response->header( 'X-RateLimit-Remaining', (string) self::$applied_limit['remaining'] );
			$response->header( 'X-RateLimit-Reset', (string) self::$applied_limit['reset'] );
			if ( 429 === $response->get_status() ) {
				$response->header( 'Retry-After', (string) self::$applied_limit['reset'] );
			}
		}
		return $response;
	}

	/**
	 * Visitor (anonymous) usage per route over 30 days, so admins see what blocking would break.
	 */
	public static function anonymous_usage(): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT route, COUNT(*) AS c FROM ' . Database::table( 'logs' ) . " WHERE user_id = 0 AND source = 'rest' AND status_code < 400 AND created_at >= %s GROUP BY route ORDER BY c DESC LIMIT 2000", gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$out[ $r['route'] ] = (int) $r['c'];
		}
		return $out;
	}

	/**
	 * What the current settings would block among routes visitors actually used.
	 *
	 * @param array $c Config.
	 */
	public static function impact( array $c ): array {
		$hits = array();
		foreach ( self::anonymous_usage() as $route => $count ) {
			foreach ( array( 'GET', 'POST' ) as $m ) {
				$need = self::required_level( $route, $m, $c );
				if ( $need && 'public' !== $need[0] ) {
					$hits[] = array(
						'route'  => $route,
						'count'  => $count,
						'reason' => $need[2],
					);
					break;
				}
			}
		}
		return array_slice( $hits, 0, 50 );
	}

	/**
	 * Recent preview/blocked events.
	 */
	public static function recent_events(): array {
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT event_type, route, method, status_code, message, created_at FROM ' . Database::table( 'security' ) . " WHERE event_type IN ('access_preview','access_blocked') ORDER BY id DESC LIMIT 50", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * AJAX: get.
	 */
	public function ajax_get(): void {
		$c = self::config();
		wp_send_json_success(
			array(
				'config' => $c,
				'rates'  => self::rate_rules(),
				'roles'  => wp_roles()->get_names(),
				'usage'  => self::anonymous_usage(),
				'impact' => self::impact( array_merge( $c, array( 'enabled' => true ) ) ),
				'events' => self::recent_events(),
			)
		);
	}

	/**
	 * AJAX: save.
	 */
	public function ajax_save(): void {
		$raw = Ajax::raw( 'config' );
		$raw = is_string( $raw ) ? json_decode( $raw, true ) : $raw;
		$c   = self::save( is_array( $raw ) ? $raw : array() );
		wp_send_json_success(
			array(
				'config'  => $c,
				'impact'  => self::impact( array_merge( $c, array( 'enabled' => true ) ) ),
				'message' => $c['enabled'] && 'enforce' === $c['mode'] ? __( 'Access rules saved and enforced.', 'wp-rest-api-toolkit' ) : __( 'Access rules saved.', 'wp-rest-api-toolkit' ),
			)
		);
	}

	/**
	 * AJAX: one-click preset (used by Health Score "Fix it" and the setup wizard).
	 */
	public function ajax_preset(): void {
		$c      = self::config();
		$preset = Ajax::text( 'preset' );
		if ( 'hide_users' === $preset ) {
			$c['hide_users'] = true;
			$c['enabled']    = true;
			$c['mode']       = 'enforce';
		} elseif ( 'require_auth_preview' === $preset ) {
			$c['require_auth'] = true;
			$c['enabled']      = true;
		} else {
			wp_send_json_error( array( 'message' => __( 'Unknown preset.', 'wp-rest-api-toolkit' ) ), 400 );
		}
		self::save( $c );
		wp_send_json_success( array( 'message' => __( 'Preset applied.', 'wp-rest-api-toolkit' ) ) );
	}

	/**
	 * AJAX: save rate rules.
	 */
	public function ajax_rate_save(): void {
		$raw   = Ajax::raw( 'rules' );
		$raw   = is_string( $raw ) ? json_decode( $raw, true ) : $raw;
		$rules = self::save_rate_rules( is_array( $raw ) ? $raw : array() );
		wp_send_json_success(
			array(
				'rules'   => $rules,
				'message' => __( 'Rate limits saved.', 'wp-rest-api-toolkit' ),
			)
		);
	}
}
