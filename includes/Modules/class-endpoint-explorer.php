<?php
/**
 * Endpoint explorer: reads route registration data from the REST server.
 * Permission callbacks are described, never executed.
 *
 * @package WPRAT
 */

namespace WPRAT\Modules;

use WPRAT\Admin\Ajax;
use WPRAT\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Endpoint explorer.
 */
final class Endpoint_Explorer {

	/**
	 * Register AJAX actions.
	 */
	public function register(): void {
		Ajax::add( 'endpoints_list', array( $this, 'ajax_list' ) );
		Ajax::add( 'endpoint_details', array( $this, 'ajax_details' ) );
	}

	/**
	 * Human-readable description of a callable, without calling it.
	 *
	 * @param mixed $cb Callback.
	 */
	public static function describe_callable( $cb ): string {
		if ( null === $cb ) {
			return 'none';
		}
		if ( is_string( $cb ) ) {
			return $cb;
		}
		if ( $cb instanceof \Closure ) {
			try {
				$ref  = new \ReflectionFunction( $cb );
				$file = (string) $ref->getFileName();
				$file = str_replace( wp_normalize_path( ABSPATH ), '', wp_normalize_path( $file ) );
				return 'Closure (' . $file . ':' . $ref->getStartLine() . ')';
			} catch ( \ReflectionException $e ) {
				return 'Closure';
			}
		}
		if ( is_array( $cb ) && 2 === count( $cb ) ) {
			$class = is_object( $cb[0] ) ? get_class( $cb[0] ) : (string) $cb[0];
			return $class . '::' . (string) $cb[1];
		}
		if ( is_object( $cb ) ) {
			return get_class( $cb ) . '::__invoke';
		}
		return 'unknown';
	}

	/**
	 * Classify authentication requirement from a permission callback.
	 *
	 * @param mixed $cb Callback.
	 * @return string public|none|check
	 */
	public static function auth_requirement( $cb ): string {
		if ( null === $cb ) {
			return 'none'; // No permission_callback registered: publicly reachable.
		}
		if ( '__return_true' === $cb ) {
			return 'public';
		}
		return 'check'; // A permission check runs; authentication may be required.
	}

	/**
	 * Build the endpoint inventory.
	 *
	 * @return array{items:array,namespaces:string[]}
	 */
	public static function inventory(): array {
		$server     = rest_get_server();
		$routes     = $server->get_routes();
		$namespaces = $server->get_namespaces();
		$observed   = self::observed_routes();
		$items      = array();

		foreach ( $routes as $route => $handlers ) {
			$options = $server->get_route_options( $route );
			$ns      = (string) ( $options['namespace'] ?? '' );
			$methods = array();
			$args    = array();
			$auth    = array();
			$perms   = array();
			foreach ( $handlers as $handler ) {
				$m       = array_keys( array_filter( (array) ( $handler['methods'] ?? array() ) ) );
				$methods = array_merge( $methods, $m );
				$cb      = $handler['permission_callback'] ?? null;
				// Core namespace index routes are intentionally public discovery routes.
				if ( null === $cb && ( '/' === $route || '/batch/v1' === $route || in_array( ltrim( $route, '/' ), $namespaces, true ) ) ) {
					$cb = '__return_true';
				}
				$auth[]  = self::auth_requirement( $cb );
				$perms[] = array(
					'methods'  => $m,
					'callback' => self::describe_callable( $cb ),
					'auth'     => self::auth_requirement( $cb ),
				);
				foreach ( (array) ( $handler['args'] ?? array() ) as $name => $arg ) {
					$args[] = array(
						'name'        => (string) $name,
						'methods'     => $m,
						'required'    => ! empty( $arg['required'] ),
						'type'        => isset( $arg['type'] ) ? ( is_array( $arg['type'] ) ? implode( '|', $arg['type'] ) : (string) $arg['type'] ) : '',
						'description' => isset( $arg['description'] ) ? wp_strip_all_tags( (string) $arg['description'] ) : '',
						'enum'        => isset( $arg['enum'] ) && is_array( $arg['enum'] ) ? array_slice( array_map( 'strval', $arg['enum'] ), 0, 30 ) : array(),
						'default'     => isset( $arg['default'] ) && is_scalar( $arg['default'] ) ? (string) $arg['default'] : '',
					);
				}
			}
			$methods = array_values( array_unique( $methods ) );
			$auth    = array_values( array_unique( $auth ) );
			$hit     = self::match_observed( $route, $observed );

			$items[] = array(
				'route'          => $route,
				'namespace'      => $ns,
				'methods'        => $methods,
				'url'            => rest_url( ltrim( $route, '/' ) ),
				'example_url'    => rest_url( ltrim( self::example_path( $route ), '/' ) ),
				'is_index'       => '/' . $ns === $route || '/' === $route,
				'has_params'     => false !== strpos( $route, '(?P<' ),
				'args'           => $args,
				'required'       => array_values( array_unique( array_column( array_filter( $args, static fn( $a ) => $a['required'] ), 'name' ) ) ),
				'auth'           => in_array( 'none', $auth, true ) ? 'none' : ( in_array( 'check', $auth, true ) ? ( in_array( 'public', $auth, true ) ? 'mixed' : 'check' ) : 'public' ),
				'permissions'    => $perms,
				'description'    => isset( $options['description'] ) ? wp_strip_all_tags( (string) $options['description'] ) : '',
				'observed_count' => $hit['count'],
				'last_seen'      => $hit['last'],
			);
		}

		usort( $items, static fn( $a, $b ) => strcmp( $a['route'], $b['route'] ) );
		return array(
			'items'      => $items,
			'namespaces' => array_values( $namespaces ),
		);
	}

	/**
	 * Replace regex params with readable placeholders: (?P<id>[\d]+) => {id}.
	 *
	 * @param string $route Route.
	 */
	public static function example_path( string $route ): string {
		return (string) preg_replace( '/\(\?P<([a-zA-Z0-9_]+)>[^)]*\)+/', '{$1}', $route );
	}

	/**
	 * Distinct routes that actually appear in the activity log (last 30 days).
	 *
	 * @return array<string,array{count:int,last:string}>
	 */
	private static function observed_routes(): array {
		global $wpdb;
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				'SELECT route, COUNT(*) AS c, MAX(created_at) AS last FROM ' . Database::table( 'logs' ) . ' WHERE created_at >= %s AND namespace NOT LIKE %s GROUP BY route ORDER BY c DESC LIMIT 3000', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS ),
				$wpdb->esc_like( 'external:' ) . '%'
			)
		);
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$out[ (string) $r->route ] = array(
				'count' => (int) $r->c,
				'last'  => (string) $r->last,
			);
		}
		return $out;
	}

	/**
	 * Match a route pattern against observed concrete routes.
	 *
	 * @param string $pattern  Route pattern.
	 * @param array  $observed Observed.
	 */
	private static function match_observed( string $pattern, array $observed ): array {
		$count = 0;
		$last  = '';
		if ( isset( $observed[ $pattern ] ) && false === strpos( $pattern, '(?P<' ) ) {
			return $observed[ $pattern ];
		}
		if ( false === strpos( $pattern, '(?P<' ) ) {
			return array(
				'count' => 0,
				'last'  => '',
			);
		}
		$regex = '@^' . $pattern . '$@i';
		foreach ( $observed as $route => $hit ) {
			if ( @preg_match( $regex, (string) $route ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
				$count += $hit['count'];
				$last   = max( $last, $hit['last'] );
			}
		}
		return array(
			'count' => $count,
			'last'  => $last,
		);
	}

	/**
	 * AJAX: list.
	 */
	public function ajax_list(): void {
		$inv = self::inventory();
		$tot = count( $inv['items'] );
		$obs = count( array_filter( $inv['items'], static fn( $i ) => $i['observed_count'] > 0 ) );
		wp_send_json_success(
			array_merge(
				$inv,
				array(
					'total'        => $tot,
					'observed'     => $obs,
					'generated_at' => gmdate( 'c' ),
				)
			)
		);
	}

	/**
	 * AJAX: route schema via an internal OPTIONS request (same data core exposes publicly).
	 */
	public function ajax_details(): void {
		$route  = Ajax::text( 'route' );
		$routes = rest_get_server()->get_routes();
		if ( ! isset( $routes[ $route ] ) ) {
			wp_send_json_error( array( 'message' => __( 'Unknown route.', 'wp-rest-api-toolkit' ) ), 404 );
		}
		$request  = new \WP_REST_Request( 'OPTIONS', $route );
		$response = rest_do_request( $request );
		$data     = rest_get_server()->response_to_data( $response, false );
		wp_send_json_success(
			array(
				'route'  => $route,
				'schema' => is_array( $data ) && isset( $data['schema'] ) ? $data['schema'] : null,
				'raw'    => $data,
			)
		);
	}
}
