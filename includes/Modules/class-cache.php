<?php
/**
 * REST response cache (opt-in). Only anonymous GET requests without credentials are
 * cached, so private data is never stored or served to the wrong person. Any content
 * change bumps a version number, which invalidates every cached response at once.
 *
 * @package WPRAT
 */

namespace WPRAT\Modules;

use WP_REST_Request;
use WP_REST_Response;
use WPRAT\Admin\Ajax;
use WPRAT\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Cache.
 */
final class Cache {

	public const OPTION = 'wprat_cache';

	public const VERSION_OPTION = 'wprat_cache_version';

	/**
	 * Key of the response being stored in this request.
	 *
	 * @var array<int,array{key:string,ttl:int}>
	 */
	private array $pending = array();

	/**
	 * Defaults.
	 */
	public static function defaults(): array {
		return array(
			'enabled' => false,
			'ttl'     => 300,
			'rules'   => array(), // [ [route, ttl (0 = never cache)] ].
			'exclude' => "/wprat/v1/\n/wp/v2/users\n/wp/v2/settings\n/wc/store/v1/cart\n/wc/store/v1/checkout",
		);
	}

	/**
	 * Config.
	 */
	public static function config(): array {
		$c = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $c ) ? $c : array() );
	}

	/**
	 * Save.
	 *
	 * @param array $in Input.
	 */
	public static function save( array $in ): array {
		$rules = array();
		foreach ( array_slice( (array) ( $in['rules'] ?? array() ), 0, 50 ) as $r ) {
			if ( is_array( $r ) && ! empty( $r['route'] ) ) {
				$rules[] = array(
					'route' => substr( '/' . ltrim( sanitize_text_field( (string) $r['route'] ), '/' ), 0, 255 ),
					'ttl'   => max( 0, min( WEEK_IN_SECONDS, (int) ( $r['ttl'] ?? 300 ) ) ),
				);
			}
		}
		$ex = array();
		foreach ( preg_split( '/[\r\n]+/', (string) ( $in['exclude'] ?? self::defaults()['exclude'] ) ) as $line ) {
			$line = trim( sanitize_text_field( $line ) );
			if ( '' !== $line ) {
				$ex[] = '/' . ltrim( $line, '/' );
			}
		}
		$out = array(
			'enabled' => ! empty( $in['enabled'] ) && rest_sanitize_boolean( $in['enabled'] ),
			'ttl'     => max( 10, min( WEEK_IN_SECONDS, (int) ( $in['ttl'] ?? 300 ) ) ),
			'rules'   => $rules,
			'exclude' => implode( "\n", array_unique( $ex ) ),
		);
		update_option( self::OPTION, $out, false );
		self::flush();
		return $out;
	}

	/**
	 * Invalidate everything.
	 */
	public static function flush(): void {
		update_option( self::VERSION_OPTION, (int) get_option( self::VERSION_OPTION, 1 ) + 1, true );
	}

	/**
	 * Register.
	 */
	public function register(): void {
		foreach ( array( 'save_post', 'deleted_post', 'trashed_post', 'edited_term', 'created_term', 'delete_term', 'comment_post', 'edit_comment', 'wp_set_comment_status', 'profile_update', 'user_register', 'deleted_user', 'wp_update_nav_menu', 'switch_theme', 'activated_plugin', 'deactivated_plugin', 'woocommerce_update_product' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'flush' ) );
		}
		if ( ! self::config()['enabled'] ) {
			return;
		}
		add_filter( 'rest_pre_dispatch', array( $this, 'serve' ), 20, 3 );
		add_filter( 'rest_post_dispatch', array( $this, 'store' ), 50, 3 );
	}

	/**
	 * AJAX.
	 */
	public function register_ajax(): void {
		Ajax::add( 'cache_get', array( $this, 'ajax_get' ) );
		Ajax::add( 'cache_save', array( $this, 'ajax_save' ) );
		Ajax::add( 'cache_flush', array( $this, 'ajax_flush' ) );
	}

	/**
	 * TTL for a route (0 = do not cache).
	 *
	 * @param string $route Route.
	 */
	public static function ttl_for( string $route ): int {
		$c = self::config();
		foreach ( array_filter( explode( "\n", (string) $c['exclude'] ) ) as $prefix ) {
			if ( 0 === strpos( $route, trim( $prefix ) ) ) {
				return 0;
			}
		}
		$rules = $c['rules'];
		usort( $rules, static fn( $a, $b ) => strlen( $b['route'] ) <=> strlen( $a['route'] ) );
		foreach ( $rules as $r ) {
			if ( Access_Control::route_matches( $r['route'], $route ) ) {
				return (int) $r['ttl'];
			}
		}
		return (int) $c['ttl'];
	}

	/**
	 * Is this request cacheable?
	 *
	 * @param WP_REST_Request $request Request.
	 */
	private static function cacheable( WP_REST_Request $request ): bool {
		if ( 'GET' !== $request->get_method() || is_user_logged_in() ) {
			return false;
		}
		if ( $request->get_header( 'authorization' ) || $request->get_header( 'x_wprat_key' ) || $request->get_header( 'x_wp_nonce' ) || $request->get_header( 'cookie' ) ) {
			return false;
		}
		$q = $request->get_query_params();
		return ! isset( $q['context'] ) || 'view' === $q['context'];
	}

	/**
	 * Cache key.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	private static function key( WP_REST_Request $request ): string {
		$q = $request->get_query_params();
		ksort( $q );
		return 'wprat_rc_' . md5( (int) get_option( self::VERSION_OPTION, 1 ) . '|' . $request->get_route() . '|' . wp_json_encode( $q ) );
	}

	/**
	 * Serve a cached response.
	 *
	 * @param mixed           $result  Result.
	 * @param mixed           $server  Server.
	 * @param WP_REST_Request $request Request.
	 * @return mixed
	 */
	public function serve( $result, $server, $request ) {
		if ( null !== $result || ! $request instanceof WP_REST_Request || ! self::cacheable( $request ) ) {
			return $result;
		}
		$ttl = self::ttl_for( (string) $request->get_route() );
		if ( $ttl <= 0 ) {
			return $result;
		}
		$key    = self::key( $request );
		$cached = get_transient( $key );
		if ( is_array( $cached ) && isset( $cached['data'] ) ) {
			$response = new WP_REST_Response( $cached['data'], (int) $cached['status'], (array) $cached['headers'] );
			foreach ( (array) $cached['links'] as $rel => $links ) {
				foreach ( $links as $link ) {
					$response->add_link( $rel, $link['href'], $link['attributes'] ?? array() );
				}
			}
			$response->header( 'X-WPRAT-Cache', 'HIT' );
			return $response;
		}
		$this->pending[ spl_object_id( $request ) ] = array(
			'key' => $key,
			'ttl' => $ttl,
		);
		return $result;
	}

	/**
	 * Store a fresh 200 response.
	 *
	 * @param mixed           $response Response.
	 * @param mixed           $server   Server.
	 * @param WP_REST_Request $request  Request.
	 * @return mixed
	 */
	public function store( $response, $server, $request ) {
		$id = $request instanceof WP_REST_Request ? spl_object_id( $request ) : 0;
		if ( ! isset( $this->pending[ $id ] ) || ! $response instanceof WP_REST_Response ) {
			return $response;
		}
		$p = $this->pending[ $id ];
		unset( $this->pending[ $id ] );
		if ( 200 !== $response->get_status() ) {
			return $response;
		}
		$headers = $response->get_headers();
		unset( $headers['Set-Cookie'] );
		set_transient(
			$p['key'],
			array(
				'data'    => $response->get_data(),
				'status'  => 200,
				'headers' => $headers,
				'links'   => $response->get_links(),
			),
			$p['ttl']
		);
		$response->header( 'X-WPRAT-Cache', 'MISS' );
		return $response;
	}

	/**
	 * Hit-rate stats from the activity log (last 24 hours).
	 */
	public static function stats(): array {
		global $wpdb;
		$r = $wpdb->get_row( $wpdb->prepare( 'SELECT COUNT(*) n, SUM(cache_hit) hits, AVG(CASE WHEN cache_hit = 1 THEN duration_ms END) hit_ms, AVG(CASE WHEN cache_hit = 0 THEN duration_ms END) miss_ms FROM ' . Database::table( 'logs' ) . " WHERE created_at >= %s AND method = 'GET' AND user_id = 0 AND source = 'rest'", gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
		$n = (int) ( $r['n'] ?? 0 );
		return array(
			'requests' => $n,
			'hits'     => (int) ( $r['hits'] ?? 0 ),
			'hit_rate' => $n ? round( (int) $r['hits'] / $n * 100, 1 ) : null,
			'hit_ms'   => null !== ( $r['hit_ms'] ?? null ) ? round( (float) $r['hit_ms'], 1 ) : null,
			'miss_ms'  => null !== ( $r['miss_ms'] ?? null ) ? round( (float) $r['miss_ms'], 1 ) : null,
		);
	}

	/**
	 * AJAX: get.
	 */
	public function ajax_get(): void {
		wp_send_json_success(
			array(
				'config' => self::config(),
				'stats'  => self::stats(),
			)
		);
	}

	/**
	 * AJAX: save.
	 */
	public function ajax_save(): void {
		$raw = Ajax::raw( 'config' );
		$raw = is_string( $raw ) ? json_decode( $raw, true ) : $raw;
		wp_send_json_success(
			array(
				'config'  => self::save( is_array( $raw ) ? $raw : array() ),
				'message' => __( 'Cache settings saved.', 'wp-rest-api-toolkit' ),
			)
		);
	}

	/**
	 * AJAX: flush.
	 */
	public function ajax_flush(): void {
		self::flush();
		wp_send_json_success( array( 'message' => __( 'Cache cleared.', 'wp-rest-api-toolkit' ) ) );
	}
}
