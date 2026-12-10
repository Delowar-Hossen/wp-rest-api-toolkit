<?php
/**
 * JWT authentication (HS256): short-lived access tokens + rotating refresh tokens.
 *
 * Endpoints (namespace wprat/v1, all disabled until JWT is turned on):
 *   POST /auth/token     {username, password, device?} → {access_token, refresh_token, expires_in}
 *   POST /auth/refresh   {refresh_token}                → new pair (old refresh token is revoked)
 *   POST /auth/revoke    {refresh_token} or authenticated (revokes all of the user's tokens)
 *   GET  /auth/validate  (Bearer access token)          → token details
 *
 * Signing key = HMAC of a random per-site secret (rotatable) with wp_salt('auth'), so a
 * database leak alone cannot forge tokens. Refresh tokens are stored hashed only.
 *
 * @package WPRAT
 */

namespace WPRAT\Modules;

use WP_Error;
use WP_REST_Request;
use WP_REST_Server;
use WPRAT\Admin\Ajax;
use WPRAT\Database;
use WPRAT\Security;

defined( 'ABSPATH' ) || exit;

/**
 * JWT.
 */
final class Jwt {

	public const OPTION = 'wprat_jwt';

	public const SECRET_OPTION = 'wprat_jwt_secret';

	public const VERSION_META = 'wprat_jwt_version';

	/**
	 * User id authenticated by a JWT in this request.
	 *
	 * @var int
	 */
	private static int $user_id = 0;

	/**
	 * Authentication error.
	 *
	 * @var WP_Error|null
	 */
	private static ?WP_Error $error = null;

	/**
	 * Token already checked in this request.
	 *
	 * @var string|null
	 */
	private static ?string $checked = null;

	/**
	 * Defaults.
	 */
	public static function defaults(): array {
		return array(
			'enabled'     => false,
			'access_ttl'  => HOUR_IN_SECONDS,
			'refresh_ttl' => 30 * DAY_IN_SECONDS,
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
	 * Save config.
	 *
	 * @param array $in Input.
	 */
	public static function save( array $in ): array {
		$out = array(
			'enabled'     => ! empty( $in['enabled'] ) && rest_sanitize_boolean( $in['enabled'] ),
			'access_ttl'  => max( 300, min( DAY_IN_SECONDS, (int) ( $in['access_ttl'] ?? HOUR_IN_SECONDS ) ) ),
			'refresh_ttl' => max( HOUR_IN_SECONDS, min( 365 * DAY_IN_SECONDS, (int) ( $in['refresh_ttl'] ?? 30 * DAY_IN_SECONDS ) ) ),
		);
		update_option( self::OPTION, $out, false );
		return $out;
	}

	/**
	 * User id authenticated via JWT in this request (0 if none).
	 */
	public static function current_user_id(): int {
		return self::$user_id;
	}

	/**
	 * Reset runtime state (tests).
	 */
	public static function reset_runtime(): void {
		self::$user_id = 0;
		self::$error   = null;
		self::$checked = null;
	}

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
		if ( self::config()['enabled'] ) {
			add_filter( 'determine_current_user', array( $this, 'authenticate' ), 26 );
			add_filter( 'rest_authentication_errors', array( $this, 'errors' ), 91 );
		}
	}

	/**
	 * AJAX.
	 */
	public function register_ajax(): void {
		Ajax::add( 'jwt_get', array( $this, 'ajax_get' ) );
		Ajax::add( 'jwt_save', array( $this, 'ajax_save' ) );
		Ajax::add( 'jwt_rotate', array( $this, 'ajax_rotate' ) );
		Ajax::add( 'jwt_revoke', array( $this, 'ajax_revoke' ) );
	}

	/* ------------------------------------------------------------------ crypto */

	/**
	 * Signing key.
	 */
	private static function key(): string {
		$secret = (string) get_option( self::SECRET_OPTION, '' );
		if ( strlen( $secret ) < 32 ) {
			$secret = bin2hex( random_bytes( 32 ) );
			update_option( self::SECRET_OPTION, $secret, false );
		}
		return hash_hmac( 'sha256', $secret, wp_salt( 'auth' ), true );
	}

	/**
	 * Base64url encode.
	 *
	 * @param string $data Data.
	 */
	public static function b64( string $data ): string {
		return rtrim( strtr( base64_encode( $data ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/**
	 * Base64url decode.
	 *
	 * @param string $data Data.
	 */
	public static function unb64( string $data ): string {
		$pad = strlen( $data ) % 4;
		return (string) base64_decode( strtr( $data . ( $pad ? str_repeat( '=', 4 - $pad ) : '' ), '-_', '+/' ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
	}

	/**
	 * Encode a token.
	 *
	 * @param array $claims Claims.
	 */
	public static function encode( array $claims ): string {
		$head = self::b64(
			(string) wp_json_encode(
				array(
					'alg' => 'HS256',
					'typ' => 'JWT',
				)
			)
		);
		$body = self::b64( (string) wp_json_encode( $claims ) );
		$sig  = self::b64( hash_hmac( 'sha256', $head . '.' . $body, self::key(), true ) );
		return $head . '.' . $body . '.' . $sig;
	}

	/**
	 * Decode + verify a token.
	 *
	 * @param string $jwt Token.
	 * @return array|WP_Error Claims.
	 */
	public static function decode( string $jwt ) {
		$parts = explode( '.', $jwt );
		if ( 3 !== count( $parts ) ) {
			return new WP_Error( 'wprat_jwt_malformed', __( 'Malformed token.', 'wp-rest-api-toolkit' ), array( 'status' => 401 ) );
		}
		$head = json_decode( self::unb64( $parts[0] ), true );
		if ( ! is_array( $head ) || ( $head['alg'] ?? '' ) !== 'HS256' ) {
			return new WP_Error( 'wprat_jwt_alg', __( 'Unsupported token algorithm.', 'wp-rest-api-toolkit' ), array( 'status' => 401 ) );
		}
		$expected = self::b64( hash_hmac( 'sha256', $parts[0] . '.' . $parts[1], self::key(), true ) );
		if ( ! hash_equals( $expected, $parts[2] ) ) {
			return new WP_Error( 'wprat_jwt_signature', __( 'Invalid token signature.', 'wp-rest-api-toolkit' ), array( 'status' => 401 ) );
		}
		$claims = json_decode( self::unb64( $parts[1] ), true );
		if ( ! is_array( $claims ) ) {
			return new WP_Error( 'wprat_jwt_malformed', __( 'Malformed token.', 'wp-rest-api-toolkit' ), array( 'status' => 401 ) );
		}
		$now = time();
		if ( ( $claims['iss'] ?? '' ) !== home_url() ) {
			return new WP_Error( 'wprat_jwt_issuer', __( 'Token was issued by another site.', 'wp-rest-api-toolkit' ), array( 'status' => 401 ) );
		}
		if ( (int) ( $claims['exp'] ?? 0 ) < $now ) {
			return new WP_Error( 'wprat_jwt_expired', __( 'Token has expired. Use your refresh token to get a new one.', 'wp-rest-api-toolkit' ), array( 'status' => 401 ) );
		}
		if ( (int) ( $claims['nbf'] ?? 0 ) > $now + 60 ) {
			return new WP_Error( 'wprat_jwt_nbf', __( 'Token is not valid yet.', 'wp-rest-api-toolkit' ), array( 'status' => 401 ) );
		}
		$user_id = (int) ( $claims['sub'] ?? 0 );
		if ( ! get_userdata( $user_id ) ) {
			return new WP_Error( 'wprat_jwt_user', __( 'Token user no longer exists.', 'wp-rest-api-toolkit' ), array( 'status' => 401 ) );
		}
		if ( (int) get_user_meta( $user_id, self::VERSION_META, true ) !== (int) ( $claims['ver'] ?? 0 ) ) {
			return new WP_Error( 'wprat_jwt_revoked', __( 'Token has been revoked.', 'wp-rest-api-toolkit' ), array( 'status' => 401 ) );
		}
		return $claims;
	}

	/**
	 * Issue an access + refresh token pair.
	 *
	 * @param int    $user_id User.
	 * @param string $device  Device label.
	 */
	public static function issue( int $user_id, string $device = '' ): array {
		global $wpdb;
		$c       = self::config();
		$now     = time();
		$access  = self::encode(
			array(
				'iss' => home_url(),
				'iat' => $now,
				'nbf' => $now,
				'exp' => $now + (int) $c['access_ttl'],
				'sub' => $user_id,
				'jti' => wp_generate_uuid4(),
				'ver' => (int) get_user_meta( $user_id, self::VERSION_META, true ),
			)
		);
		$refresh = Auth_Manager::random_string( 64 );
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			Database::table( 'jwt' ),
			array(
				'user_id'    => $user_id,
				'token_hash' => hash_hmac( 'sha256', $refresh, wp_salt( 'auth' ) ),
				'device'     => substr( sanitize_text_field( $device ), 0, 190 ),
				'expires_at' => gmdate( 'Y-m-d H:i:s', $now + (int) $c['refresh_ttl'] ),
				'created_at' => Database::now(),
			)
		);
		return array(
			'token_type'         => 'Bearer',
			'access_token'       => $access,
			'expires_in'         => (int) $c['access_ttl'],
			'refresh_token'      => $refresh,
			'refresh_expires_in' => (int) $c['refresh_ttl'],
			'user_id'            => $user_id,
		);
	}

	/**
	 * Find an active refresh token row.
	 *
	 * @param string $refresh Token.
	 */
	private static function find_refresh( string $refresh ): ?object {
		global $wpdb;
		if ( ! preg_match( '/^[A-Za-z0-9]{64}$/', $refresh ) ) {
			return null;
		}
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Database::table( 'jwt' ) . ' WHERE token_hash = %s', hash_hmac( 'sha256', $refresh, wp_salt( 'auth' ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
		if ( ! $row || $row->revoked_at || strtotime( $row->expires_at . ' UTC' ) < time() ) {
			return null;
		}
		return $row;
	}

	/**
	 * Revoke every token of a user (bumps the version; access tokens stop working at once).
	 *
	 * @param int $user_id User.
	 */
	public static function revoke_all( int $user_id ): void {
		global $wpdb;
		update_user_meta( $user_id, self::VERSION_META, (int) get_user_meta( $user_id, self::VERSION_META, true ) + 1 );
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . Database::table( 'jwt' ) . ' SET revoked_at = %s WHERE user_id = %d AND revoked_at IS NULL', Database::now(), $user_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
	}

	/* --------------------------------------------------------------- runtime */

	/**
	 * Bearer JWT from the request.
	 */
	private static function bearer(): string {
		foreach ( array( 'HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION' ) as $k ) {
			if ( ! empty( $_SERVER[ $k ] ) ) {
				$v = trim( sanitize_text_field( wp_unslash( $_SERVER[ $k ] ) ) );
				if ( 0 === stripos( $v, 'Bearer ' ) ) {
					$t = trim( substr( $v, 7 ) );
					if ( 0 === strpos( $t, 'eyJ' ) && 2 === substr_count( $t, '.' ) ) {
						return $t;
					}
				}
			}
		}
		return '';
	}

	/**
	 * determine_current_user.
	 *
	 * @param int|false $user_id User.
	 * @return int|false
	 */
	public function authenticate( $user_id ) {
		if ( ! empty( $user_id ) ) {
			return $user_id;
		}
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) && ! isset( $_GET['rest_route'] ) && false === strpos( $uri, '/' . rest_get_url_prefix() . '/' ) ) {
			return $user_id;
		}
		$token = self::bearer();
		if ( '' === $token ) {
			return $user_id;
		}
		if ( self::$checked === $token ) {
			return self::$user_id ? self::$user_id : $user_id;
		}
		self::$checked = $token;
		$claims        = self::decode( $token );
		if ( is_wp_error( $claims ) ) {
			self::$error = $claims;
			return $user_id;
		}
		self::$user_id = (int) $claims['sub'];
		return self::$user_id;
	}

	/**
	 * rest_authentication_errors.
	 *
	 * @param mixed $result Result.
	 * @return mixed
	 */
	public function errors( $result ) {
		return ! empty( $result ) ? $result : ( self::$error ?? $result );
	}

	/* ---------------------------------------------------------------- routes */

	/**
	 * Routes.
	 */
	public function routes(): void {
		$enabled = static fn() => self::config()['enabled'] ? true : new WP_Error( 'wprat_jwt_disabled', __( 'JWT authentication is not enabled on this site.', 'wp-rest-api-toolkit' ), array( 'status' => 404 ) );
		register_rest_route(
			'wprat/v1',
			'/auth/token',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'route_token' ),
				'permission_callback' => $enabled,
				'args'                => array(
					'username' => array(
						'type'     => 'string',
						'required' => true,
					),
					'password' => array(
						'type'     => 'string',
						'required' => true,
					),
					'device'   => array( 'type' => 'string' ),
				),
			)
		);
		register_rest_route(
			'wprat/v1',
			'/auth/refresh',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'route_refresh' ),
				'permission_callback' => $enabled,
				'args'                => array(
					'refresh_token' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);
		register_rest_route(
			'wprat/v1',
			'/auth/revoke',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'route_revoke' ),
				'permission_callback' => $enabled,
				'args'                => array( 'refresh_token' => array( 'type' => 'string' ) ),
			)
		);
		register_rest_route(
			'wprat/v1',
			'/auth/validate',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'route_validate' ),
				'permission_callback' => $enabled,
			)
		);
	}

	/**
	 * POST /auth/token.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function route_token( WP_REST_Request $request ) {
		$bucket = 'jwtfail|' . Security::ip_hash( Security::client_ip() );
		if ( Security::rate_count( $bucket, 15 * MINUTE_IN_SECONDS ) >= (int) Settings::get( 'credential_rate_limit' ) ) {
			return new WP_Error( 'wprat_rate_limited', __( 'Too many failed login attempts. Try again later.', 'wp-rest-api-toolkit' ), array( 'status' => 429 ) );
		}
		$user = wp_authenticate( (string) $request['username'], (string) $request['password'] );
		if ( is_wp_error( $user ) ) {
			Security::rate_limit( $bucket, PHP_INT_MAX, 15 * MINUTE_IN_SECONDS );
			Security_Monitor::event(
				'jwt_login_failed',
				'warning',
				'JWT login failed',
				array(
					'route'       => '/wprat/v1/auth/token',
					'method'      => 'POST',
					'status_code' => 401,
				)
			);
			return new WP_Error( 'wprat_jwt_credentials', __( 'Invalid username or password.', 'wp-rest-api-toolkit' ), array( 'status' => 401 ) );
		}
		Security_Monitor::event( 'jwt_issued', 'info', 'JWT issued for ' . $user->user_login );
		return rest_ensure_response( self::issue( (int) $user->ID, (string) $request['device'] ) );
	}

	/**
	 * POST /auth/refresh.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function route_refresh( WP_REST_Request $request ) {
		global $wpdb;
		$row = self::find_refresh( (string) $request['refresh_token'] );
		if ( ! $row ) {
			return new WP_Error( 'wprat_jwt_refresh', __( 'Invalid or expired refresh token.', 'wp-rest-api-toolkit' ), array( 'status' => 401 ) );
		}
		// Rotation: the used refresh token is revoked.
		$wpdb->update(
			Database::table( 'jwt' ),
			array(
				'revoked_at'   => Database::now(),
				'last_used_at' => Database::now(),
			),
			array( 'id' => $row->id )
		); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return rest_ensure_response( self::issue( (int) $row->user_id, (string) $row->device ) );
	}

	/**
	 * POST /auth/revoke.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function route_revoke( WP_REST_Request $request ) {
		global $wpdb;
		if ( $request['refresh_token'] ) {
			$row = self::find_refresh( (string) $request['refresh_token'] );
			if ( $row ) {
				$wpdb->update( Database::table( 'jwt' ), array( 'revoked_at' => Database::now() ), array( 'id' => $row->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			}
			return rest_ensure_response( array( 'revoked' => (bool) $row ) );
		}
		if ( ! is_user_logged_in() ) {
			return new WP_Error( 'rest_forbidden', __( 'Send a refresh_token or authenticate to revoke all tokens.', 'wp-rest-api-toolkit' ), array( 'status' => 401 ) );
		}
		self::revoke_all( get_current_user_id() );
		return rest_ensure_response(
			array(
				'revoked' => true,
				'all'     => true,
			)
		);
	}

	/**
	 * GET /auth/validate.
	 */
	public function route_validate() {
		if ( ! self::$user_id ) {
			return new WP_Error( 'wprat_jwt_missing', __( 'Send a valid access token as "Authorization: Bearer <token>".', 'wp-rest-api-toolkit' ), array( 'status' => 401 ) );
		}
		$claims = self::decode( self::bearer() );
		return rest_ensure_response(
			array(
				'valid'      => true,
				'user_id'    => self::$user_id,
				'user_login' => get_userdata( self::$user_id )->user_login,
				'expires_at' => gmdate( 'c', (int) ( is_array( $claims ) ? $claims['exp'] : 0 ) ),
			)
		);
	}

	/* ------------------------------------------------------------------ AJAX */

	/**
	 * Sessions (refresh tokens) of users the admin can edit.
	 */
	private static function sessions(): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, user_id, device, expires_at, last_used_at, created_at FROM ' . Database::table( 'jwt' ) . ' WHERE revoked_at IS NULL AND expires_at > %s ORDER BY id DESC LIMIT 200', Database::now() ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
		$out  = array();
		foreach ( (array) $rows as $r ) {
			if ( get_current_user_id() !== (int) $r['user_id'] && ! current_user_can( 'edit_user', (int) $r['user_id'] ) ) {
				continue;
			}
			$u         = get_userdata( (int) $r['user_id'] );
			$r['user'] = $u ? $u->user_login : '#' . $r['user_id'];
			$out[]     = $r;
		}
		return $out;
	}

	/**
	 * AJAX: get.
	 */
	public function ajax_get(): void {
		wp_send_json_success(
			array(
				'config'   => self::config(),
				'sessions' => self::sessions(),
				'urls'     => array(
					'token'    => rest_url( 'wprat/v1/auth/token' ),
					'refresh'  => rest_url( 'wprat/v1/auth/refresh' ),
					'revoke'   => rest_url( 'wprat/v1/auth/revoke' ),
					'validate' => rest_url( 'wprat/v1/auth/validate' ),
				),
			)
		);
	}

	/**
	 * AJAX: save.
	 */
	public function ajax_save(): void {
		$c = self::save(
			array(
				'enabled'     => Ajax::text( 'enabled' ),
				'access_ttl'  => Ajax::int( 'access_ttl', HOUR_IN_SECONDS ),
				'refresh_ttl' => Ajax::int( 'refresh_ttl', 30 * DAY_IN_SECONDS ),
			)
		);
		wp_send_json_success(
			array(
				'config'  => $c,
				'message' => __( 'JWT settings saved.', 'wp-rest-api-toolkit' ),
			)
		);
	}

	/**
	 * AJAX: rotate the signing secret (every issued token stops working).
	 */
	public function ajax_rotate(): void {
		global $wpdb;
		update_option( self::SECRET_OPTION, bin2hex( random_bytes( 32 ) ), false );
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . Database::table( 'jwt' ) . ' SET revoked_at = %s WHERE revoked_at IS NULL', Database::now() ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
		Security_Monitor::event( 'jwt_secret_rotated', 'info', 'JWT signing secret rotated' );
		wp_send_json_success( array( 'message' => __( 'Signing secret rotated. All JWTs were revoked.', 'wp-rest-api-toolkit' ) ) );
	}

	/**
	 * AJAX: revoke one session.
	 */
	public function ajax_revoke(): void {
		global $wpdb;
		$id  = Ajax::int( 'id' );
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Database::table( 'jwt' ) . ' WHERE id = %d', $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
		if ( ! $row || ( get_current_user_id() !== (int) $row->user_id && ! current_user_can( 'edit_user', (int) $row->user_id ) ) ) {
			wp_send_json_error( array( 'message' => __( 'Session not found.', 'wp-rest-api-toolkit' ) ), 404 );
		}
		$wpdb->update( Database::table( 'jwt' ), array( 'revoked_at' => Database::now() ), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		wp_send_json_success(
			array(
				'sessions' => self::sessions(),
				'message'  => __( 'Session revoked.', 'wp-rest-api-toolkit' ),
			)
		);
	}
}
