<?php
/**
 * The toolkit's own REST routes (namespace wprat/v1). Nothing private is public.
 *
 * @package WPRAT
 */

namespace WPRAT;

use WP_REST_Request;
use WP_REST_Server;
use WPRAT\Modules\Auth_Manager;
use WPRAT\Modules\Dashboard;

defined( 'ABSPATH' ) || exit;

/**
 * REST API.
 */
final class Rest_Api {

	public const NS = 'wprat/v1';

	/**
	 * Register.
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	/**
	 * Routes.
	 */
	public function routes(): void {
		// Who am I? Lets integrations verify which credential and user they are using.
		register_rest_route(
			self::NS,
			'/whoami',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'whoami' ),
				'permission_callback' => static fn() => is_user_logged_in(),
			)
		);
		// Summary stats for external monitoring (requires the toolkit capability).
		register_rest_route(
			self::NS,
			'/stats',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'stats' ),
				'permission_callback' => array( Capabilities::class, 'can_manage' ),
				'args'                => array(
					'range' => array(
						'type'    => 'string',
						'enum'    => array( 'today', '7d', '30d' ),
						'default' => '7d',
					),
				),
			)
		);
		// OpenAPI spec of this site's API. Public only when "Public API docs" is turned on.
		register_rest_route(
			self::NS,
			'/openapi',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'openapi' ),
				'permission_callback' => static fn() => (bool) Modules\Settings::get( 'public_docs' ) || Capabilities::can_manage(),
			)
		);
	}

	/**
	 * GET /wprat/v1/openapi (cached for an hour).
	 */
	public function openapi(): \WP_REST_Response {
		$spec = get_transient( 'wprat_openapi_cache' );
		if ( ! is_array( $spec ) ) {
			$spec = Modules\Docs_Generator::openapi();
			set_transient( 'wprat_openapi_cache', $spec, HOUR_IN_SECONDS );
		}
		return new \WP_REST_Response( $spec, 200 );
	}

	/**
	 * GET /wprat/v1/whoami.
	 */
	public function whoami(): array {
		$user = wp_get_current_user();
		$out  = array(
			'user_id'     => $user->ID,
			'user_login'  => $user->user_login,
			'auth_method' => Logger::auth_method(),
		);
		$cid  = Auth_Manager::current_credential_id();
		if ( $cid ) {
			$row               = Auth_Manager::get( $cid );
			$out['credential'] = array(
				'id'         => $cid,
				'name'       => $row ? $row->name : '',
				'scope'      => $row ? $row->scope : '',
				'expires_at' => $row ? $row->expires_at : null,
			);
		}
		return $out;
	}

	/**
	 * GET /wprat/v1/stats.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function stats( WP_REST_Request $request ): array {
		$s = Dashboard::stats( Dashboard::range( (string) $request['range'] ) );
		return array(
			'range'  => $s['range'],
			'cards'  => $s['cards'],
			'top'    => $s['top'],
			'status' => $s['status'],
		);
	}
}
