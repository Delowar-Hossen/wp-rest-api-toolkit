<?php
/**
 * Headless Toolkit: CORS manager, expose post types / taxonomies, post meta and ACF
 * fields in the REST API — without touching functions.php. Everything is opt-in.
 *
 * @package WPRAT
 */

namespace WPRAT\Modules;

use WPRAT\Admin\Ajax;
use WPRAT\Helpers\Redactor;

defined( 'ABSPATH' ) || exit;

/**
 * Headless.
 */
final class Headless {

	public const OPTION = 'wprat_headless';

	/**
	 * Defaults.
	 */
	public static function defaults(): array {
		return array(
			'cors'       => array(
				'enabled'     => false,
				'origins'     => '',
				'methods'     => 'GET, POST, PUT, PATCH, DELETE, OPTIONS',
				'headers'     => 'Authorization, Content-Type, X-WP-Nonce, X-WPRAT-Key',
				'credentials' => false,
				'max_age'     => 600,
			),
			'post_types' => array(), // slug => [enabled, rest_base].
			'taxonomies' => array(), // slug => [enabled, rest_base].
			'meta'       => array(), // post type => [ [key, alias] ].
			'acf'        => array(), // post types with an "acf" field.
		);
	}

	/**
	 * Config.
	 */
	public static function config(): array {
		$c         = get_option( self::OPTION, array() );
		$c         = is_array( $c ) ? $c : array();
		$d         = self::defaults();
		$c         = array_merge( $d, $c );
		$c['cors'] = array_merge( $d['cors'], is_array( $c['cors'] ) ? $c['cors'] : array() );
		return $c;
	}

	/**
	 * Parse the origin list into normalised origins ("*" allowed).
	 *
	 * @param string $text Text.
	 * @return string[]
	 */
	public static function parse_origins( string $text ): array {
		$out = array();
		foreach ( preg_split( '/[\s,]+/', $text ) as $o ) {
			$o = strtolower( trim( $o ) );
			if ( '*' === $o ) {
				$out[] = '*';
				continue;
			}
			if ( preg_match( '#^https?://[a-z0-9.\-]+(:\d{1,5})?$#', rtrim( $o, '/' ) ) ) {
				$out[] = rtrim( $o, '/' );
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Validate + save.
	 *
	 * @param array $in Raw.
	 */
	public static function save( array $in ): array {
		$d     = self::defaults();
		$cors  = is_array( $in['cors'] ?? null ) ? $in['cors'] : array();
		$out   = array(
			'cors'       => array(
				'enabled'     => ! empty( $cors['enabled'] ) && rest_sanitize_boolean( $cors['enabled'] ),
				'origins'     => implode( "\n", self::parse_origins( (string) ( $cors['origins'] ?? '' ) ) ),
				'methods'     => implode( ', ', array_intersect( array_map( 'trim', array_map( 'strtoupper', explode( ',', (string) ( $cors['methods'] ?? $d['cors']['methods'] ) ) ) ), array( 'GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS', 'HEAD' ) ) ),
				'headers'     => implode( ', ', array_filter( array_map( static fn( $h ) => preg_match( '/^[A-Za-z0-9\-]{1,64}$/', trim( $h ) ) ? trim( $h ) : '', explode( ',', (string) ( $cors['headers'] ?? $d['cors']['headers'] ) ) ) ) ),
				'credentials' => ! empty( $cors['credentials'] ) && rest_sanitize_boolean( $cors['credentials'] ),
				'max_age'     => max( 0, min( 86400, (int) ( $cors['max_age'] ?? 600 ) ) ),
			),
			'post_types' => array(),
			'taxonomies' => array(),
			'meta'       => array(),
			'acf'        => array(),
		);
		$types = get_post_types( array( 'public' => true ) ) + get_post_types( array( 'show_ui' => true ) );
		foreach ( (array) ( $in['post_types'] ?? array() ) as $slug => $cfg ) {
			$slug = sanitize_key( $slug );
			if ( isset( $types[ $slug ] ) && is_array( $cfg ) ) {
				$out['post_types'][ $slug ] = array(
					'enabled'   => ! empty( $cfg['enabled'] ) && rest_sanitize_boolean( $cfg['enabled'] ),
					'rest_base' => sanitize_title( (string) ( $cfg['rest_base'] ?? '' ) ),
				);
			}
		}
		$taxes = get_taxonomies( array( 'show_ui' => true ) );
		foreach ( (array) ( $in['taxonomies'] ?? array() ) as $slug => $cfg ) {
			$slug = sanitize_key( $slug );
			if ( isset( $taxes[ $slug ] ) && is_array( $cfg ) ) {
				$out['taxonomies'][ $slug ] = array(
					'enabled'   => ! empty( $cfg['enabled'] ) && rest_sanitize_boolean( $cfg['enabled'] ),
					'rest_base' => sanitize_title( (string) ( $cfg['rest_base'] ?? '' ) ),
				);
			}
		}
		foreach ( (array) ( $in['meta'] ?? array() ) as $type => $fields ) {
			$type = sanitize_key( $type );
			if ( ! isset( $types[ $type ] ) || ! is_array( $fields ) ) {
				continue;
			}
			foreach ( array_slice( $fields, 0, 50 ) as $f ) {
				$key   = isset( $f['key'] ) ? (string) $f['key'] : '';
				$alias = sanitize_key( (string) ( $f['alias'] ?? $key ) );
				// Protected meta (starting with "_") and secret-looking keys are never exposed.
				if ( ! preg_match( '/^[A-Za-z0-9][A-Za-z0-9_\-]{0,190}$/', $key ) || '' === $alias || Redactor::is_sensitive( $key ) ) {
					continue;
				}
				$out['meta'][ $type ][] = array(
					'key'   => $key,
					'alias' => $alias,
				);
			}
		}
		foreach ( (array) ( $in['acf'] ?? array() ) as $type ) {
			$type = sanitize_key( (string) $type );
			if ( isset( $types[ $type ] ) ) {
				$out['acf'][] = $type;
			}
		}
		update_option( self::OPTION, $out, false );
		return $out;
	}

	/**
	 * Register runtime hooks.
	 */
	public function register(): void {
		add_filter( 'register_post_type_args', array( $this, 'post_type_args' ), 20, 2 );
		add_filter( 'register_taxonomy_args', array( $this, 'taxonomy_args' ), 20, 2 );
		add_action( 'rest_api_init', array( $this, 'register_fields' ), 20 );
		add_action( 'rest_api_init', array( $this, 'setup_cors' ), 15 );
		// Let toolkit keys work from browsers even without the CORS manager.
		add_filter( 'rest_allowed_cors_headers', static fn( $h ) => array_values( array_unique( array_merge( (array) $h, array( 'X-WPRAT-Key' ) ) ) ) );
	}

	/**
	 * AJAX.
	 */
	public function register_ajax(): void {
		Ajax::add( 'headless_get', array( $this, 'ajax_get' ) );
		Ajax::add( 'headless_save', array( $this, 'ajax_save' ) );
		Ajax::add( 'headless_meta_keys', array( $this, 'ajax_meta_keys' ) );
		Ajax::add( 'cors_check', array( $this, 'ajax_cors_check' ) );
	}

	/**
	 * Expose post types.
	 *
	 * @param array  $args Args.
	 * @param string $type Type.
	 */
	public function post_type_args( $args, $type ) {
		$cfg = self::config()['post_types'][ $type ] ?? null;
		if ( $cfg && ! empty( $cfg['enabled'] ) ) {
			$args['show_in_rest'] = true;
			if ( ! empty( $cfg['rest_base'] ) ) {
				$args['rest_base'] = $cfg['rest_base'];
			}
		}
		return $args;
	}

	/**
	 * Expose taxonomies.
	 *
	 * @param array  $args Args.
	 * @param string $tax  Taxonomy.
	 */
	public function taxonomy_args( $args, $tax ) {
		$cfg = self::config()['taxonomies'][ $tax ] ?? null;
		if ( $cfg && ! empty( $cfg['enabled'] ) ) {
			$args['show_in_rest'] = true;
			if ( ! empty( $cfg['rest_base'] ) ) {
				$args['rest_base'] = $cfg['rest_base'];
			}
		}
		return $args;
	}

	/**
	 * Register meta + ACF fields (read-only).
	 */
	public function register_fields(): void {
		$c = self::config();
		foreach ( $c['meta'] as $type => $fields ) {
			foreach ( $fields as $f ) {
				$key = $f['key'];
				register_rest_field(
					$type,
					$f['alias'],
					array(
						'get_callback' => static function ( $obj ) use ( $key ) {
							$v = get_post_meta( (int) ( $obj['id'] ?? 0 ), $key, true );
							return is_numeric( $v ) && (string) (float) $v === (string) $v ? 0 + $v : $v;
						},
						'schema'       => array(
							'description' => sprintf( 'Post meta "%s" (exposed by WP REST API Toolkit).', $key ),
							'context'     => array( 'view', 'edit' ),
							'readonly'    => true,
						),
					)
				);
			}
		}
		if ( function_exists( 'get_fields' ) ) {
			foreach ( $c['acf'] as $type ) {
				register_rest_field(
					$type,
					'acf_fields',
					array(
						'get_callback' => static function ( $obj ) {
							$fields = get_fields( (int) ( $obj['id'] ?? 0 ) );
							return $fields ? $fields : new \stdClass();
						},
						'schema'       => array(
							'description' => 'Advanced Custom Fields values (exposed by WP REST API Toolkit).',
							'type'        => 'object',
							'context'     => array( 'view', 'edit' ),
							'readonly'    => true,
						),
					)
				);
			}
		}
	}

	/**
	 * Replace core's permissive CORS headers with the configured allowlist.
	 */
	public function setup_cors(): void {
		$cors = self::config()['cors'];
		if ( empty( $cors['enabled'] ) ) {
			return;
		}
		remove_filter( 'rest_pre_serve_request', 'rest_send_cors_headers' );
		add_filter(
			'rest_pre_serve_request',
			static function ( $served ) {
				$origin = get_http_origin();
				if ( $origin ) {
					foreach ( self::cors_headers( $origin ) as $name => $value ) {
						header( $name . ': ' . $value );
					}
				}
				return $served;
			}
		);
	}

	/**
	 * Headers that would be sent for an origin (empty = origin not allowed).
	 *
	 * @param string $origin Origin.
	 * @return array<string,string>
	 */
	public static function cors_headers( string $origin ): array {
		$cors    = self::config()['cors'];
		$allowed = self::parse_origins( (string) $cors['origins'] );
		$origin  = rtrim( strtolower( $origin ), '/' );
		$match   = in_array( $origin, $allowed, true );
		$any     = in_array( '*', $allowed, true );
		if ( ! $match && ! $any ) {
			return array();
		}
		$h = array(
			// "*" with credentials is invalid in browsers, so echo the origin and add Vary.
			'Access-Control-Allow-Origin'   => ( $any && ! $match && ! $cors['credentials'] ) ? '*' : esc_url_raw( $origin ),
			'Access-Control-Allow-Methods'  => $cors['methods'],
			'Access-Control-Allow-Headers'  => $cors['headers'],
			'Access-Control-Expose-Headers' => 'X-WP-Total, X-WP-TotalPages, Link, X-RateLimit-Limit, X-RateLimit-Remaining',
			'Access-Control-Max-Age'        => (string) $cors['max_age'],
			'Vary'                          => 'Origin',
		);
		if ( $cors['credentials'] ) {
			$h['Access-Control-Allow-Credentials'] = 'true';
		}
		return $h;
	}

	/**
	 * Explain whether a browser request from $origin with $method/$headers would pass CORS.
	 *
	 * @param string   $origin  Origin.
	 * @param string   $method  Method.
	 * @param string[] $headers Request headers the app sends.
	 * @param bool     $creds   Sends cookies/credentials.
	 */
	public static function cors_check( string $origin, string $method, array $headers, bool $creds ): array {
		$cors   = self::config()['cors'];
		$issues = array();
		if ( empty( $cors['enabled'] ) ) {
			$allowed_headers = array_map(
				'strtolower',
				(array) apply_filters(
					'rest_allowed_cors_headers', // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core hook.
					array( 'Authorization', 'X-WP-Nonce', 'Content-Disposition', 'Content-MD5', 'Content-Type' ),
					new \WP_REST_Request()
				)
			);
			foreach ( $headers as $h ) {
				if ( ! in_array( strtolower( $h ), $allowed_headers, true ) ) {
					/* translators: %s: header name. */
					$issues[] = sprintf( __( 'Header "%s" is not in WordPress\'s allowed CORS headers. Enable the CORS manager and add it.', 'wp-rest-api-toolkit' ), $h );
				}
			}
			return array(
				'ok'      => ! $issues,
				'mode'    => 'core',
				'summary' => __( 'The CORS manager is off. WordPress core allows any origin for the REST API and echoes it back.', 'wp-rest-api-toolkit' ),
				'issues'  => $issues,
				'headers' => array(),
			);
		}
		$h = self::cors_headers( $origin );
		if ( ! $h ) {
			/* translators: %s: origin. */
			$issues[] = sprintf( __( 'Origin %s is not in the allowed origins list.', 'wp-rest-api-toolkit' ), $origin );
		} else {
			if ( ! in_array( strtoupper( $method ), array_map( 'trim', explode( ',', $cors['methods'] ) ), true ) ) {
				/* translators: %s: method. */
				$issues[] = sprintf( __( 'Method %s is not allowed.', 'wp-rest-api-toolkit' ), strtoupper( $method ) );
			}
			$allowed = array_map( 'strtolower', array_map( 'trim', explode( ',', $cors['headers'] ) ) );
			foreach ( $headers as $hh ) {
				if ( '' !== trim( $hh ) && ! in_array( strtolower( trim( $hh ) ), $allowed, true ) ) {
					/* translators: %s: header. */
					$issues[] = sprintf( __( 'Request header "%s" is not in the allowed headers.', 'wp-rest-api-toolkit' ), $hh );
				}
			}
			if ( $creds && empty( $cors['credentials'] ) ) {
				$issues[] = __( 'The app sends cookies/credentials, but "Allow credentials" is off.', 'wp-rest-api-toolkit' );
			}
		}
		return array(
			'ok'      => ! $issues,
			'mode'    => 'manager',
			'summary' => $issues ? __( 'The browser would block this request.', 'wp-rest-api-toolkit' ) : __( 'The browser would allow this request.', 'wp-rest-api-toolkit' ),
			'issues'  => $issues,
			'headers' => $h,
		);
	}

	/**
	 * Distinct meta keys used by a post type (for the field picker).
	 *
	 * @param string $type Post type.
	 */
	public static function meta_keys( string $type ): array {
		global $wpdb;
		$keys = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT pm.meta_key FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.post_type = %s ORDER BY pm.meta_key LIMIT 300", $type ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return array_values( array_filter( (array) $keys, static fn( $k ) => ! Redactor::is_sensitive( $k ) && 0 !== strpos( $k, '_edit_' ) && '_wp_old_slug' !== $k ) );
	}

	/**
	 * AJAX: get.
	 */
	public function ajax_get(): void {
		$types = array();
		foreach ( get_post_types( array( 'show_ui' => true ), 'objects' ) as $pt ) {
			$types[] = array(
				'slug'      => $pt->name,
				'label'     => $pt->label,
				'in_rest'   => (bool) $pt->show_in_rest,
				'rest_base' => $pt->rest_base ? $pt->rest_base : $pt->name,
			);
		}
		$taxes = array();
		foreach ( get_taxonomies( array( 'show_ui' => true ), 'objects' ) as $tx ) {
			$taxes[] = array(
				'slug'      => $tx->name,
				'label'     => $tx->label,
				'in_rest'   => (bool) $tx->show_in_rest,
				'rest_base' => $tx->rest_base ? $tx->rest_base : $tx->name,
			);
		}
		wp_send_json_success(
			array(
				'config'     => self::config(),
				'post_types' => $types,
				'taxonomies' => $taxes,
				'acf'        => function_exists( 'get_fields' ),
				'site'       => home_url(),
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
				'message' => __( 'Headless settings saved. New fields and endpoints appear in the Endpoint Explorer.', 'wp-rest-api-toolkit' ),
			)
		);
	}

	/**
	 * AJAX: meta keys for a post type.
	 */
	public function ajax_meta_keys(): void {
		wp_send_json_success( array( 'keys' => self::meta_keys( sanitize_key( Ajax::text( 'post_type' ) ) ) ) );
	}

	/**
	 * AJAX: CORS checker.
	 */
	public function ajax_cors_check(): void {
		$headers = array_filter( array_map( 'trim', explode( ',', Ajax::text( 'headers' ) ) ) );
		wp_send_json_success( self::cors_check( Ajax::text( 'origin' ), Ajax::text( 'method', 'GET' ), $headers, rest_sanitize_boolean( Ajax::text( 'credentials' ) ) ) );
	}
}
