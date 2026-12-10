<?php
/**
 * AI Abilities explorer: lists abilities registered with the WordPress Abilities API
 * (WordPress 6.9+), shows which ones are exposed to the REST API and to AI agents through
 * the MCP Adapter, and lets an administrator run an ability as themselves.
 *
 * @package WPRAT
 */

namespace WPRAT\Modules;

use WPRAT\Admin\Ajax;

defined( 'ABSPATH' ) || exit;

/**
 * Abilities.
 */
final class Abilities {

	/**
	 * AJAX.
	 */
	public function register_ajax(): void {
		Ajax::add( 'abilities_list', array( $this, 'ajax_list' ) );
		Ajax::add( 'ability_run', array( $this, 'ajax_run' ) );
	}

	/**
	 * Is the Abilities API available?
	 */
	public static function available(): bool {
		return function_exists( 'wp_get_abilities' );
	}

	/**
	 * Call a getter if it exists.
	 *
	 * @param object $obj    Object.
	 * @param string $method Method.
	 * @param mixed  $fallback Default.
	 * @return mixed
	 */
	private static function get( $obj, string $method, $fallback = null ) {
		return method_exists( $obj, $method ) ? $obj->$method() : $fallback;
	}

	/**
	 * Inventory.
	 */
	public static function inventory(): array {
		$items = array();
		if ( self::available() ) {
			foreach ( (array) wp_get_abilities() as $ability ) {
				if ( ! is_object( $ability ) ) {
					continue;
				}
				$meta    = (array) self::get( $ability, 'get_meta', array() );
				$annot   = (array) ( $meta['annotations'] ?? array() );
				$items[] = array(
					'name'          => (string) self::get( $ability, 'get_name', '' ),
					'label'         => (string) self::get( $ability, 'get_label', '' ),
					'description'   => wp_strip_all_tags( (string) self::get( $ability, 'get_description', '' ) ),
					'category'      => (string) self::get( $ability, 'get_category', '' ),
					'input_schema'  => self::get( $ability, 'get_input_schema', array() ),
					'output_schema' => self::get( $ability, 'get_output_schema', array() ),
					'show_in_rest'  => ! empty( $meta['show_in_rest'] ),
					'mcp_public'    => ! empty( $meta['mcp']['public'] ),
					'readonly'      => ! empty( $annot['readonly'] ),
					'destructive'   => ! empty( $annot['destructive'] ),
					'meta'          => $meta,
				);
			}
		}
		usort( $items, static fn( $a, $b ) => strcmp( $a['name'], $b['name'] ) );

		$server = rest_get_server();
		$ns     = $server->get_namespaces();
		$mcp    = array();
		foreach ( array_keys( $server->get_routes() ) as $route ) {
			if ( preg_match( '#^/mcp(/|$)#', $route ) || false !== strpos( $route, '/mcp-adapter' ) ) {
				$mcp[] = $route;
			}
		}
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		return array(
			'available'      => self::available(),
			'wp_version'     => get_bloginfo( 'version' ),
			'rest_namespace' => in_array( 'wp-abilities/v1', $ns, true ),
			'rest_url'       => rest_url( 'wp-abilities/v1/abilities' ),
			'mcp_adapter'    => is_plugin_active( 'mcp-adapter/mcp-adapter.php' ) || class_exists( '\WP\MCP\Core\McpAdapter' ),
			'mcp_routes'     => array_map(
				static fn( $r ) => array(
					'route' => $r,
					'url'   => rest_url( ltrim( $r, '/' ) ),
				),
				$mcp
			),
			'items'          => $items,
		);
	}

	/**
	 * Run an ability as the current user (the ability's own permission check applies).
	 *
	 * @param string $name  Ability name.
	 * @param mixed  $input Input.
	 * @return array|\WP_Error
	 */
	public static function run( string $name, $input ) {
		if ( ! self::available() || ! function_exists( 'wp_get_ability' ) ) {
			return new \WP_Error( 'wprat_abilities', __( 'The Abilities API needs WordPress 6.9 or newer.', 'wp-rest-api-toolkit' ) );
		}
		$ability = wp_get_ability( $name );
		if ( ! $ability ) {
			return new \WP_Error( 'wprat_ability', __( 'Ability not found.', 'wp-rest-api-toolkit' ) );
		}
		$start  = microtime( true );
		$result = method_exists( $ability, 'execute' ) ? $ability->execute( $input ) : new \WP_Error( 'wprat_ability', __( 'This ability cannot be executed.', 'wp-rest-api-toolkit' ) );
		$ms     = round( ( microtime( true ) - $start ) * 1000, 2 );
		if ( is_wp_error( $result ) ) {
			return array(
				'ok'          => false,
				'duration_ms' => $ms,
				'error'       => array(
					'code'    => $result->get_error_code(),
					'message' => $result->get_error_message(),
				),
			);
		}
		return array(
			'ok'          => true,
			'duration_ms' => $ms,
			'output'      => \WPRAT\Helpers\Redactor::redact( $result ),
		);
	}

	/**
	 * AJAX: list.
	 */
	public function ajax_list(): void {
		wp_send_json_success( self::inventory() );
	}

	/**
	 * AJAX: run.
	 */
	public function ajax_run(): void {
		if ( ! \WPRAT\Security::rate_limit( 'ability|' . get_current_user_id(), 30, 60 ) ) {
			wp_send_json_error( array( 'message' => __( 'Rate limit reached. Wait a minute.', 'wp-rest-api-toolkit' ) ), 429 );
		}
		$raw   = (string) Ajax::raw( 'input' );
		$input = '' === trim( $raw ) ? null : json_decode( $raw, true );
		if ( '' !== trim( $raw ) && null === $input && 'null' !== trim( $raw ) ) {
			wp_send_json_error( array( 'message' => __( 'Input must be valid JSON.', 'wp-rest-api-toolkit' ) ), 400 );
		}
		$r = self::run( Ajax::text( 'name' ), $input );
		if ( is_wp_error( $r ) ) {
			wp_send_json_error( array( 'message' => $r->get_error_message() ), 400 );
		}
		wp_send_json_success( $r );
	}
}
