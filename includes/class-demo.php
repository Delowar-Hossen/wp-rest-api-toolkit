<?php
/**
 * Demo data for the WordPress Playground live preview and screenshots: realistic API
 * activity, a few saved requests, a monitor and a custom endpoint. Only ever runs when
 * explicitly called (Playground blueprint or `wp rest-toolkit demo`).
 *
 * @package WPRAT
 */

namespace WPRAT;

use WPRAT\Modules\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Demo seeder.
 */
final class Demo {

	/**
	 * Seed demo data.
	 *
	 * @param int $days Days of history.
	 * @return array<string,int> Rows created.
	 */
	public static function seed( int $days = 7 ): array {
		global $wpdb;
		$days                  = max( 1, min( 30, $days ) );
		$s                     = Settings::all();
		$s['logging_enabled']  = true;
		$s['security_enabled'] = true;
		Settings::save( $s );

		$routes = array(
			array( 'GET', '/wp/v2/posts', 'wp/v2', 70, 85 ),
			array( 'GET', '/wp/v2/posts/(?P<id>[\d]+)', 'wp/v2', 40, 60 ),
			array( 'GET', '/wp/v2/pages', 'wp/v2', 20, 70 ),
			array( 'GET', '/wp/v2/categories', 'wp/v2', 15, 30 ),
			array( 'GET', '/wp/v2/media', 'wp/v2', 12, 120 ),
			array( 'POST', '/wp/v2/posts', 'wp/v2', 6, 240 ),
			array( 'GET', '/wp/v2/users', 'wp/v2', 5, 45 ),
			array( 'GET', '/wc/v3/products', 'wc/v3', 25, 380 ),
			array( 'GET', '/wc/v3/orders', 'wc/v3', 10, 520 ),
			array( 'POST', '/contact-form-7/v1/contact-forms/(?P<id>\d+)/feedback', 'contact-form-7/v1', 8, 180 ),
			array( 'GET', '/wprat/v1/whoami', 'wprat/v1', 4, 25 ),
		);
		$auths  = array( 'none', 'none', 'none', 'cookie', 'application_password', 'toolkit_key', 'jwt' );
		$slow   = (int) Settings::get( 'slow_threshold_ms' );
		$rows   = 0;
		$now    = time();
		for ( $d = $days - 1; $d >= 0; $d-- ) {
			foreach ( $routes as $r ) {
				$n = (int) round( $r[3] * ( 0.6 + wp_rand( 0, 80 ) / 100 ) );
				for ( $i = 0; $i < $n; $i++ ) {
					$roll   = wp_rand( 1, 100 );
					$status = 'POST' === $r[0] ? 201 : 200;
					if ( $roll > 97 ) {
						$status = 500;
					} elseif ( $roll > 92 ) {
						$status = 'GET' === $r[0] && false !== strpos( $r[1], '(?P<id>' ) ? 404 : 401;
					} elseif ( $roll > 89 ) {
						$status = 403;
					}
					$ms   = max( 3, $r[4] * ( 0.5 + wp_rand( 0, 100 ) / 100 ) + ( wp_rand( 1, 100 ) > 96 ? wp_rand( 600, 2200 ) : 0 ) );
					$auth = $status >= 400 && wp_rand( 0, 1 ) ? 'none' : $auths[ array_rand( $auths ) ];
					$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
						Database::table( 'logs' ),
						array(
							'request_id'    => wp_generate_uuid4(),
							'method'        => $r[0],
							'route'         => $r[1],
							'namespace'     => $r[2],
							'status_code'   => $status,
							'duration_ms'   => round( $ms, 2 ),
							'response_size' => wp_rand( 300, 48000 ),
							'user_id'       => 'none' === $auth ? 0 : 1,
							'source'        => 'rest',
							'auth_method'   => $auth,
							'error_code'    => $status >= 400 ? ( 500 === $status ? 'internal_server_error' : ( 404 === $status ? 'rest_post_invalid_id' : 'rest_forbidden' ) ) : '',
							'error_message' => $status >= 400 ? ( 500 === $status ? 'Internal server error' : ( 404 === $status ? 'Invalid post ID.' : 'Sorry, you are not allowed to do that.' ) ) : '',
							'is_slow'       => $ms >= $slow ? 1 : 0,
							'db_queries'    => wp_rand( 8, 'wc/v3' === $r[2] ? 140 : 40 ),
							'memory_kb'     => wp_rand( 300, 6000 ),
							'created_at'    => gmdate( 'Y-m-d H:i:s', $now - $d * DAY_IN_SECONDS - wp_rand( 0, DAY_IN_SECONDS - 1 ) ),
						)
					);
					++$rows;
				}
			}
		}

		$events = 0;
		$ips    = array( '203.0.113.0', '198.51.100.0', '192.0.2.0' );
		foreach ( array( array( 'invalid_api_key', 'warning', 'Invalid API key' ), array( 'auth_failure', 'info', 'Authentication / permission failure' ), array( 'user_enumeration', 'warning', 'Anonymous user listing' ), array( 'repeated_failures', 'critical', 'Repeated failed requests' ) ) as $i => $e ) {
			for ( $k = 0; $k < 3 + $i * 2; $k++ ) {
				$ip = $ips[ $k % 3 ];
				$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					Database::table( 'security' ),
					array(
						'event_type'  => $e[0],
						'severity'    => $e[1],
						'route'       => 'user_enumeration' === $e[0] ? '/wp/v2/users' : '/wp/v2/posts',
						'method'      => 'GET',
						'status_code' => 'user_enumeration' === $e[0] ? 200 : 401,
						'ip_hash'     => Security::ip_hash( $ip ),
						'ip_display'  => $ip,
						'message'     => $e[2],
						'created_at'  => gmdate( 'Y-m-d H:i:s', $now - wp_rand( 0, $days * DAY_IN_SECONDS ) ),
					)
				);
				++$events;
			}
		}

		$user  = get_current_user_id() ? get_current_user_id() : 1;
		$base  = rest_url();
		$saved = 0;
		foreach ( array(
			array( 'Store API', 'List products', 'GET', $base . 'wc/store/v1/products' ),
			array( 'Store API', 'Product categories', 'GET', $base . 'wc/store/v1/products/categories' ),
			array( 'Blog', 'Latest posts', 'GET', '{{base_url}}/wp/v2/posts?per_page=5' ),
			array( 'Blog', 'Create draft', 'POST', '{{base_url}}/wp/v2/posts' ),
			array( '', 'Who am I', 'GET', $base . 'wprat/v1/whoami' ),
		) as $i => $r ) {
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				Database::table( 'saved' ),
				array(
					'user_id'      => $user,
					'name'         => $r[1],
					'collection'   => $r[0],
					'sort_order'   => $i,
					'method'       => $r[2],
					'url'          => $r[3],
					'mode'         => 'auto',
					'headers'      => '{}',
					'query_params' => '{}',
					'body'         => wp_json_encode(
						array(
							'body'     => 'POST' === $r[2] ? "{\n  \"title\": \"Hello from the API\",\n  \"status\": \"draft\"\n}" : '',
							'form'     => array(),
							'username' => '',
						)
					),
					'body_type'    => 'POST' === $r[2] ? 'json' : 'none',
					'auth_type'    => 'session',
					'tests'        => wp_json_encode(
						array(
							array(
								'type'  => 'status',
								'path'  => '',
								'value' => 'POST' === $r[2] ? '201' : '200',
							),
							array(
								'type'  => 'time_lt',
								'path'  => '',
								'value' => '800',
							),
						)
					),
					'created_at'   => Database::now(),
					'updated_at'   => Database::now(),
				)
			);
			++$saved;
		}

		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			Database::table( 'endpoints' ),
			array(
				'slug'       => 'latest-posts',
				'title'      => 'Latest posts',
				'post_type'  => 'post',
				'fields'     => wp_json_encode(
					array(
						'core' => array( 'id', 'title', 'link', 'date', 'excerpt', 'featured_image' ),
						'meta' => array(),
						'acf'  => array(),
					)
				),
				'filters'    => wp_json_encode(
					array(
						'category' => '',
						'tag'      => '',
						'orderby'  => 'date',
						'order'    => 'DESC',
					)
				),
				'per_page'   => 5,
				'access'     => 'public',
				'enabled'    => 1,
				'created_at' => Database::now(),
			)
		);

		update_option(
			Modules\Onboarding::DONE_OPTION,
			array(
				'goal' => 'demo',
				'time' => time(),
			),
			false
		);
		Modules\Change_Detector::snapshot( 'Demo baseline', true );
		return array(
			'logs'      => $rows,
			'security'  => $events,
			'saved'     => $saved,
			'endpoints' => 1,
		);
	}
}
