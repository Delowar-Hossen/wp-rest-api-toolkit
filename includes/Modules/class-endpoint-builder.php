<?php
/**
 * No-code endpoint builder: create read-only JSON endpoints at /wp-json/wprat-custom/v1/{slug}
 * that return only the fields you pick from published content. Never exposes drafts,
 * private posts, password-protected content or sensitive meta keys.
 *
 * @package WPRAT
 */

namespace WPRAT\Modules;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WPRAT\Admin\Ajax;
use WPRAT\Database;
use WPRAT\Helpers\Redactor;

defined( 'ABSPATH' ) || exit;

/**
 * Endpoint builder.
 */
final class Endpoint_Builder {

	public const NS = 'wprat-custom/v1';

	/**
	 * Core fields available.
	 */
	public static function core_fields(): array {
		return array(
			'id'             => __( 'ID', 'wp-rest-api-toolkit' ),
			'title'          => __( 'Title', 'wp-rest-api-toolkit' ),
			'slug'           => __( 'Slug', 'wp-rest-api-toolkit' ),
			'link'           => __( 'Link', 'wp-rest-api-toolkit' ),
			'date'           => __( 'Date', 'wp-rest-api-toolkit' ),
			'modified'       => __( 'Modified date', 'wp-rest-api-toolkit' ),
			'excerpt'        => __( 'Excerpt', 'wp-rest-api-toolkit' ),
			'content'        => __( 'Content (HTML)', 'wp-rest-api-toolkit' ),
			'author_name'    => __( 'Author name', 'wp-rest-api-toolkit' ),
			'featured_image' => __( 'Featured image URL', 'wp-rest-api-toolkit' ),
			'categories'     => __( 'Categories', 'wp-rest-api-toolkit' ),
			'tags'           => __( 'Tags', 'wp-rest-api-toolkit' ),
		);
	}

	/**
	 * Register.
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	/**
	 * AJAX.
	 */
	public function register_ajax(): void {
		Ajax::add( 'builder_list', array( $this, 'ajax_list' ) );
		Ajax::add( 'builder_save', array( $this, 'ajax_save' ) );
		Ajax::add( 'builder_delete', array( $this, 'ajax_delete' ) );
	}

	/**
	 * Enabled endpoints (cached per request).
	 */
	public static function enabled(): array {
		static $cache = null;
		if ( null === $cache ) {
			global $wpdb;
			$table = Database::table( 'endpoints' );
			// Table may not exist yet during the very first upgrade request.
			$cache = (array) $wpdb->get_results( "SELECT * FROM {$table} WHERE enabled = 1", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		}
		return $cache;
	}

	/**
	 * Register one route per endpoint.
	 */
	public function routes(): void {
		foreach ( self::enabled() as $ep ) {
			register_rest_route(
				self::NS,
				'/' . $ep['slug'],
				array(
					'methods'             => 'GET',
					'callback'            => static fn( WP_REST_Request $r ) => self::respond( $ep, $r ),
					'permission_callback' => static fn() => self::allowed( (string) $ep['access'] ),
					'args'                => array(
						'page'     => array(
							'type'    => 'integer',
							'minimum' => 1,
							'default' => 1,
						),
						'per_page' => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 100,
						),
						'search'   => array( 'type' => 'string' ),
					),
				)
			);
		}
	}

	/**
	 * Access check.
	 *
	 * @param string $access Access level.
	 * @return bool|WP_Error
	 */
	public static function allowed( string $access ) {
		if ( 'public' === $access ) {
			return true;
		}
		if ( 'api_clients' === $access ) {
			if ( Auth_Manager::current_credential_id() || Jwt::current_user_id() || current_user_can( 'manage_options' ) ) {
				return true;
			}
			return new WP_Error( 'wprat_auth_required', __( 'An API key or token is required.', 'wp-rest-api-toolkit' ), array( 'status' => 401 ) );
		}
		return is_user_logged_in() ? true : new WP_Error( 'rest_forbidden', __( 'Log in to use this endpoint.', 'wp-rest-api-toolkit' ), array( 'status' => 401 ) );
	}

	/**
	 * Build the response.
	 *
	 * @param array           $ep      Endpoint row.
	 * @param WP_REST_Request $request Request.
	 */
	public static function respond( array $ep, WP_REST_Request $request ): WP_REST_Response {
		$fields  = (array) json_decode( (string) $ep['fields'], true );
		$filters = (array) json_decode( (string) $ep['filters'], true );
		$per     = (int) ( $request['per_page'] ?? 0 ) > 0 ? (int) $request['per_page'] : (int) $ep['per_page'];
		$args    = array(
			'post_type'           => $ep['post_type'],
			'post_status'         => 'publish',
			'has_password'        => false,
			'posts_per_page'      => max( 1, min( 100, $per ) ),
			'paged'               => max( 1, (int) $request['page'] ),
			'orderby'             => in_array( $filters['orderby'] ?? '', array( 'date', 'modified', 'title', 'menu_order', 'rand' ), true ) ? $filters['orderby'] : 'date',
			'order'               => 'ASC' === ( $filters['order'] ?? '' ) ? 'ASC' : 'DESC',
			'ignore_sticky_posts' => true,
			'suppress_filters'    => false,
		);
		if ( ! empty( $filters['category'] ) ) {
			$args['category_name'] = sanitize_title( (string) $filters['category'] );
		}
		if ( ! empty( $filters['tag'] ) ) {
			$args['tag'] = sanitize_title( (string) $filters['tag'] );
		}
		if ( '' !== (string) ( $request['search'] ?? '' ) ) {
			$args['s'] = sanitize_text_field( (string) $request['search'] );
		}
		$q     = new \WP_Query( $args );
		$items = array();
		foreach ( $q->posts as $post ) {
			$items[] = self::shape( $post, $fields );
		}
		$res = new WP_REST_Response( $items, 200 );
		$res->header( 'X-WP-Total', (string) (int) $q->found_posts );
		$res->header( 'X-WP-TotalPages', (string) (int) $q->max_num_pages );
		return $res;
	}

	/**
	 * Shape one post.
	 *
	 * @param \WP_Post $post   Post.
	 * @param array    $fields Selected fields {core:[], meta:[{key,alias}], acf:[]}.
	 */
	public static function shape( \WP_Post $post, array $fields ): array {
		$out = array();
		foreach ( (array) ( $fields['core'] ?? array() ) as $f ) {
			switch ( $f ) {
				case 'id':
					$out['id'] = $post->ID;
					break;
				case 'title':
					$out['title'] = html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' );
					break;
				case 'slug':
					$out['slug'] = $post->post_name;
					break;
				case 'link':
					$out['link'] = get_permalink( $post );
					break;
				case 'date':
					$out['date'] = mysql_to_rfc3339( $post->post_date_gmt );
					break;
				case 'modified':
					$out['modified'] = mysql_to_rfc3339( $post->post_modified_gmt );
					break;
				case 'excerpt':
					$out['excerpt'] = wp_strip_all_tags( get_the_excerpt( $post ) );
					break;
				case 'content':
					$out['content'] = apply_filters( 'the_content', $post->post_content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
					break;
				case 'author_name':
					$out['author_name'] = get_the_author_meta( 'display_name', (int) $post->post_author );
					break;
				case 'featured_image':
					$thumb                 = get_the_post_thumbnail_url( $post, 'large' );
					$out['featured_image'] = $thumb ? $thumb : null;
					break;
				case 'categories':
					$out['categories'] = wp_list_pluck( (array) get_the_category( $post->ID ), 'name' );
					break;
				case 'tags':
					$out['tags'] = wp_list_pluck( (array) get_the_tags( $post->ID ), 'name' );
					break;
			}
		}
		foreach ( (array) ( $fields['meta'] ?? array() ) as $m ) {
			$key = (string) ( $m['key'] ?? '' );
			if ( '' === $key || '_' === $key[0] || Redactor::is_sensitive( $key ) ) {
				continue;
			}
			$alias                                = (string) ( $m['alias'] ?? '' );
			$out[ '' !== $alias ? $alias : $key ] = get_post_meta( $post->ID, $key, true );
		}
		if ( ! empty( $fields['acf'] ) && function_exists( 'get_field' ) ) {
			foreach ( (array) $fields['acf'] as $name ) {
				if ( ! Redactor::is_sensitive( (string) $name ) ) {
					$out[ (string) $name ] = get_field( (string) $name, $post->ID );
				}
			}
		}
		return $out;
	}

	/**
	 * Sanitize and save.
	 *
	 * @param array $in Input.
	 * @return int|WP_Error ID.
	 */
	public static function save( array $in ) {
		global $wpdb;
		$slug = sanitize_title( (string) ( $in['slug'] ?? '' ) );
		$type = sanitize_key( (string) ( $in['post_type'] ?? 'post' ) );
		$obj  = get_post_type_object( $type );
		if ( '' === $slug ) {
			return new WP_Error( 'wprat_slug', __( 'Enter a URL slug.', 'wp-rest-api-toolkit' ) );
		}
		if ( ! $obj || ! $obj->public ) {
			return new WP_Error( 'wprat_type', __( 'Choose a public content type.', 'wp-rest-api-toolkit' ) );
		}
		$core = array_values( array_intersect( (array) ( $in['fields']['core'] ?? array() ), array_keys( self::core_fields() ) ) );
		$meta = array();
		foreach ( array_slice( (array) ( $in['fields']['meta'] ?? array() ), 0, 30 ) as $m ) {
			$key = sanitize_text_field( (string) ( $m['key'] ?? '' ) );
			if ( '' !== $key && '_' !== $key[0] && ! Redactor::is_sensitive( $key ) ) {
				$meta[] = array(
					'key'   => $key,
					'alias' => sanitize_key( (string) ( $m['alias'] ?? '' ) ),
				);
			}
		}
		$acf = array();
		foreach ( array_slice( (array) ( $in['fields']['acf'] ?? array() ), 0, 30 ) as $a ) {
			$a = sanitize_key( (string) $a );
			if ( '' !== $a && ! Redactor::is_sensitive( $a ) ) {
				$acf[] = $a;
			}
		}
		if ( ! $core && ! $meta && ! $acf ) {
			return new WP_Error( 'wprat_fields', __( 'Pick at least one field.', 'wp-rest-api-toolkit' ) );
		}
		$f    = (array) ( $in['filters'] ?? array() );
		$data = array(
			'slug'      => substr( $slug, 0, 100 ),
			'title'     => substr( sanitize_text_field( (string) ( $in['title'] ?? $slug ) ), 0, 190 ),
			'post_type' => $type,
			'fields'    => wp_json_encode(
				array(
					'core' => $core,
					'meta' => $meta,
					'acf'  => $acf,
				)
			),
			'filters'   => wp_json_encode(
				array(
					'category' => sanitize_title( (string) ( $f['category'] ?? '' ) ),
					'tag'      => sanitize_title( (string) ( $f['tag'] ?? '' ) ),
					'orderby'  => sanitize_key( (string) ( $f['orderby'] ?? 'date' ) ),
					'order'    => 'ASC' === ( $f['order'] ?? '' ) ? 'ASC' : 'DESC',
				)
			),
			'per_page'  => max( 1, min( 100, (int) ( $in['per_page'] ?? 10 ) ) ),
			'access'    => in_array( $in['access'] ?? '', array( 'public', 'logged_in', 'api_clients' ), true ) ? $in['access'] : 'public',
			'enabled'   => empty( $in['enabled'] ) ? 0 : 1,
		);
		$t    = Database::table( 'endpoints' );
		$id   = (int) ( $in['id'] ?? 0 );
		$dupe = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t} WHERE slug = %s AND id <> %d", $data['slug'], $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		if ( $dupe ) {
			return new WP_Error( 'wprat_slug', __( 'Another endpoint already uses this slug.', 'wp-rest-api-toolkit' ) );
		}
		if ( $id ) {
			$wpdb->update( $t, $data, array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		} else {
			$data['created_at'] = Database::now();
			$wpdb->insert( $t, $data ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$id = (int) $wpdb->insert_id;
		}
		return $id;
	}

	/**
	 * All endpoints for the admin UI.
	 */
	public static function all(): array {
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT * FROM ' . Database::table( 'endpoints' ) . ' ORDER BY id DESC', ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
		$rows = is_array( $rows ) ? $rows : array();
		foreach ( $rows as &$r ) {
			$r['fields']  = json_decode( (string) $r['fields'], true );
			$r['filters'] = json_decode( (string) $r['filters'], true );
			$r['url']     = rest_url( self::NS . '/' . $r['slug'] );
		}
		return $rows;
	}

	/**
	 * AJAX: list + choices.
	 */
	public function ajax_list(): void {
		$types = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $t ) {
			if ( 'attachment' !== $t->name ) {
				$types[ $t->name ] = $t->labels->name;
			}
		}
		wp_send_json_success(
			array(
				'items'       => self::all(),
				'post_types'  => $types,
				'core_fields' => self::core_fields(),
				'acf'         => function_exists( 'get_field' ),
			)
		);
	}

	/**
	 * AJAX: save.
	 */
	public function ajax_save(): void {
		$raw = Ajax::raw( 'endpoint' );
		$raw = is_string( $raw ) ? json_decode( $raw, true ) : $raw;
		$id  = self::save( is_array( $raw ) ? $raw : array() );
		if ( is_wp_error( $id ) ) {
			wp_send_json_error( array( 'message' => $id->get_error_message() ), 400 );
		}
		wp_send_json_success(
			array(
				'id'      => $id,
				'items'   => self::all(),
				'message' => __( 'Endpoint saved.', 'wp-rest-api-toolkit' ),
			)
		);
	}

	/**
	 * AJAX: delete.
	 */
	public function ajax_delete(): void {
		global $wpdb;
		$wpdb->delete( Database::table( 'endpoints' ), array( 'id' => Ajax::int( 'id' ) ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		wp_send_json_success(
			array(
				'items'   => self::all(),
				'message' => __( 'Endpoint deleted.', 'wp-rest-api-toolkit' ),
			)
		);
	}
}
