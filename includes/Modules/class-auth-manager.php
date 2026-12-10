<?php
/**
 * Authentication manager: toolkit API keys + WordPress Application Passwords
 * + cookie/nonce status inspection.
 *
 * Toolkit keys look like:  wprat_{16-char key id}_{40-char secret}
 * Only HMAC-SHA256(secret, wp_salt('auth')) is stored. Secrets are 238 bits of CSPRNG
 * entropy, so a keyed fast hash is appropriate (slow password hashes are for
 * low-entropy human passwords). Verification uses hash_equals().
 *
 * WordPress Application Passwords and Cookie authentication are NOT re-implemented:
 * this module only manages/inspects them through core APIs.
 *
 * @package WPRAT
 */

namespace WPRAT\Modules;

use WP_Error;
use WP_REST_Request;
use WPRAT\Admin\Ajax;
use WPRAT\Database;
use WPRAT\Logger;
use WPRAT\Security;

defined( 'ABSPATH' ) || exit;

/**
 * Auth manager.
 */
final class Auth_Manager {

	public const PREFIX = 'wprat_';

	/**
	 * Credential row used by the current request, if any.
	 *
	 * @var object|null
	 */
	private static ?object $credential = null;

	/**
	 * Authentication error to surface through rest_authentication_errors.
	 *
	 * @var WP_Error|null
	 */
	private static ?WP_Error $error = null;

	/**
	 * True while determine_current_user is running our check. Anything called during
	 * that window must not call get_current_user_id() (it would recurse).
	 *
	 * @var bool
	 */
	private static bool $authenticating = false;

	/**
	 * Token already verified during this request (determine_current_user can run
	 * more than once per request; failures must only be counted once).
	 *
	 * @var string|null
	 */
	private static ?string $checked_token = null;

	/**
	 * Is authentication in progress?
	 */
	public static function is_authenticating(): bool {
		return self::$authenticating;
	}

	/**
	 * Register runtime hooks (front-end/REST) — always active so keys work.
	 */
	public function register(): void {
		add_filter( 'determine_current_user', array( $this, 'authenticate' ), 25 );
		add_filter( 'rest_authentication_errors', array( $this, 'authentication_errors' ), 90 );
		add_filter( 'rest_pre_dispatch', array( $this, 'enforce_scope' ), 5, 3 );
	}

	/**
	 * Register admin AJAX handlers.
	 */
	public function register_ajax(): void {
		Ajax::add( 'cred_list', array( $this, 'ajax_list' ) );
		Ajax::add( 'cred_create', array( $this, 'ajax_create' ) );
		Ajax::add( 'cred_revoke', array( $this, 'ajax_revoke' ) );
		Ajax::add( 'cred_regenerate', array( $this, 'ajax_regenerate' ) );
		Ajax::add( 'cred_delete', array( $this, 'ajax_delete' ) );
		Ajax::add( 'apppw_list', array( $this, 'ajax_apppw_list' ) );
		Ajax::add( 'apppw_create', array( $this, 'ajax_apppw_create' ) );
		Ajax::add( 'apppw_revoke', array( $this, 'ajax_apppw_revoke' ) );
		Ajax::add( 'auth_status', array( $this, 'ajax_status' ) );
	}

	/* ---------------------------------------------------------------------
	 * Runtime authentication
	 * ------------------------------------------------------------------- */

	/**
	 * Current credential id (0 if the request is not key-authenticated).
	 */
	public static function current_credential_id(): int {
		return self::$credential ? (int) self::$credential->id : 0;
	}

	/**
	 * Reset runtime state (tests).
	 */
	public static function reset_runtime(): void {
		self::$credential    = null;
		self::$error         = null;
		self::$checked_token = null;
	}

	/**
	 * Is this an API (REST) request? Same idea core uses for application passwords.
	 */
	private static function is_rest_request(): bool {
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return true;
		}
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return isset( $_GET['rest_route'] ) || false !== strpos( $uri, '/' . rest_get_url_prefix() . '/' );
	}

	/**
	 * Extract a toolkit key from the request headers.
	 */
	public static function token_from_request(): string {
		$candidates = array();
		foreach ( array( 'HTTP_X_WPRAT_KEY', 'HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION' ) as $k ) {
			if ( ! empty( $_SERVER[ $k ] ) ) {
				$candidates[] = trim( sanitize_text_field( wp_unslash( $_SERVER[ $k ] ) ) );
			}
		}
		foreach ( $candidates as $value ) {
			if ( 0 === stripos( $value, 'Bearer ' ) ) {
				$value = trim( substr( $value, 7 ) );
			}
			if ( 0 === strpos( $value, self::PREFIX ) ) {
				return $value;
			}
		}
		return '';
	}

	/**
	 * Parse "wprat_{id}_{secret}".
	 *
	 * @param string $token Token.
	 * @return array{0:string,1:string}|null
	 */
	public static function parse_token( string $token ): ?array {
		if ( ! preg_match( '/^wprat_([A-Za-z0-9]{16})_([A-Za-z0-9]{40})$/', $token, $m ) ) {
			return null;
		}
		return array( $m[1], $m[2] );
	}

	/**
	 * Hash a secret.
	 *
	 * @param string $secret Secret.
	 */
	public static function hash_secret( string $secret ): string {
		return hash_hmac( 'sha256', $secret, wp_salt( 'auth' ) );
	}

	/**
	 * Cryptographically secure alphanumeric string.
	 *
	 * @param int $length Length.
	 */
	public static function random_string( int $length ): string {
		$alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';
		$max      = strlen( $alphabet ) - 1;
		$out      = '';
		for ( $i = 0; $i < $length; $i++ ) {
			$out .= $alphabet[ random_int( 0, $max ) ];
		}
		return $out;
	}

	/**
	 * determine_current_user filter.
	 *
	 * @param int|false $user_id User id determined so far.
	 * @return int|false
	 */
	public function authenticate( $user_id ) {
		if ( ! empty( $user_id ) || ! self::is_rest_request() ) {
			return $user_id;
		}
		$token = self::token_from_request();
		if ( '' === $token ) {
			return $user_id;
		}
		if ( self::$checked_token === $token ) {
			return self::$credential ? (int) self::$credential->user_id : $user_id;
		}
		self::$checked_token  = $token;
		self::$authenticating = true;
		try {
			$result = self::verify_token( $token );
		} finally {
			self::$authenticating = false;
		}
		if ( is_wp_error( $result ) ) {
			self::$error = $result;
			return $user_id;
		}
		self::$credential = $result;
		return (int) $result->user_id;
	}

	/**
	 * Verify a token, with rate limiting of failures per client IP.
	 *
	 * @param string $token Token.
	 * @return object|WP_Error Credential row.
	 */
	public static function verify_token( string $token ) {
		global $wpdb;
		$ip     = Security::client_ip();
		$bucket = 'authfail|' . Security::ip_hash( $ip );
		$limit  = (int) Settings::get( 'credential_rate_limit' );

		if ( Security::rate_count( $bucket, 15 * MINUTE_IN_SECONDS ) >= $limit ) {
			Security_Monitor::event( 'rate_limited', 'warning', __( 'Too many failed API key attempts from one client.', 'wp-rest-api-toolkit' ), array( 'status_code' => 429 ) );
			return new WP_Error( 'wprat_rate_limited', __( 'Too many failed authentication attempts. Try again later.', 'wp-rest-api-toolkit' ), array( 'status' => 429 ) );
		}

		$fail = static function ( string $reason, int $credential_id = 0 ) use ( $bucket ) {
			Security::rate_limit( $bucket, PHP_INT_MAX, 15 * MINUTE_IN_SECONDS );
			Security_Monitor::event(
				'invalid_api_key',
				'warning',
				$reason,
				array(
					'status_code'   => 401,
					'credential_id' => $credential_id,
				)
			);
			return new WP_Error( 'wprat_invalid_key', __( 'Invalid or inactive API key.', 'wp-rest-api-toolkit' ), array( 'status' => 401 ) );
		};

		$parts = self::parse_token( $token );
		if ( ! $parts ) {
			return $fail( 'Malformed API key.' );
		}
		list( $key_id, $secret ) = $parts;

		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Database::table( 'credentials' ) . ' WHERE key_id = %s', $key_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
		// Compare against a dummy hash when the key id is unknown to keep timing uniform.
		$expected = $row ? (string) $row->secret_hash : str_repeat( '0', 64 );
		$valid    = hash_equals( $expected, self::hash_secret( $secret ) );

		if ( ! $row || ! $valid ) {
			return $fail( 'Unknown key id or wrong secret.', $row ? (int) $row->id : 0 );
		}
		if ( 'active' !== $row->status ) {
			return $fail( 'Key is ' . $row->status . '.', (int) $row->id );
		}
		if ( $row->expires_at && strtotime( $row->expires_at . ' UTC' ) < time() ) {
			$wpdb->update(
				Database::table( 'credentials' ),
				array(
					'status'     => 'expired',
					'updated_at' => Database::now(),
				),
				array( 'id' => $row->id )
			); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return $fail( 'Key expired.', (int) $row->id );
		}
		if ( ! get_userdata( (int) $row->user_id ) ) {
			return $fail( 'Key owner no longer exists.', (int) $row->id );
		}

		// Throttle last-used writes to once a minute per key.
		if ( ! $row->last_used_at || strtotime( $row->last_used_at . ' UTC' ) < time() - 60 ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE ' . Database::table( 'credentials' ) . ' SET last_used_at = %s, use_count = use_count + 1 WHERE id = %d', Database::now(), $row->id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
		}
		return $row;
	}

	/**
	 * Surface key errors to the REST API.
	 *
	 * @param mixed $result Existing result.
	 * @return mixed
	 */
	public function authentication_errors( $result ) {
		if ( ! empty( $result ) ) {
			return $result;
		}
		return self::$error ?? $result;
	}

	/**
	 * Enforce a key's scope and namespace restrictions.
	 *
	 * @param mixed           $result  Pre-dispatch result.
	 * @param mixed           $server  Server.
	 * @param WP_REST_Request $request Request.
	 * @return mixed
	 */
	public function enforce_scope( $result, $server, $request ) {
		if ( null !== $result || ! self::$credential || ! $request instanceof WP_REST_Request ) {
			return $result;
		}
		$method = strtoupper( $request->get_method() );
		if ( 'read' === self::$credential->scope && ! in_array( $method, array( 'GET', 'HEAD', 'OPTIONS' ), true ) ) {
			Security_Monitor::event(
				'scope_denied',
				'warning',
				'Read-only key attempted ' . $method,
				array(
					'credential_id' => (int) self::$credential->id,
					'route'         => $request->get_route(),
					'method'        => $method,
					'status_code'   => 403,
				)
			);
			return new WP_Error( 'wprat_scope', __( 'This API key is read-only.', 'wp-rest-api-toolkit' ), array( 'status' => 403 ) );
		}
		$allowed = array_filter( array_map( 'trim', explode( "\n", (string) self::$credential->allowed_namespaces ) ) );
		if ( $allowed ) {
			$ns = Logger::namespace_of( $request->get_route() );
			if ( '' !== $ns && ! in_array( $ns, $allowed, true ) ) {
				Security_Monitor::event(
					'scope_denied',
					'warning',
					'Namespace not allowed for key',
					array(
						'credential_id' => (int) self::$credential->id,
						'route'         => $request->get_route(),
						'method'        => $method,
						'status_code'   => 403,
					)
				);
				return new WP_Error( 'wprat_namespace', __( 'This API key is not allowed to access this namespace.', 'wp-rest-api-toolkit' ), array( 'status' => 403 ) );
			}
		}
		return $result;
	}

	/* ---------------------------------------------------------------------
	 * Credential management (service layer — used by AJAX and WP-CLI)
	 * ------------------------------------------------------------------- */

	/**
	 * Create a credential. Returns the row id and plaintext token (shown once).
	 *
	 * @param array $args name, user_id, scope, allowed_namespaces, expires_at (Y-m-d or '').
	 * @return array{id:int,token:string}|WP_Error
	 */
	public static function create( array $args ) {
		global $wpdb;
		$name    = sanitize_text_field( (string) ( $args['name'] ?? '' ) );
		$user_id = (int) ( $args['user_id'] ?? get_current_user_id() );
		$scope   = (string) ( $args['scope'] ?? 'read' );
		$scope   = in_array( $scope, array( 'read', 'read_write' ), true ) ? $scope : 'read';
		$expires = (string) ( $args['expires_at'] ?? '' );

		if ( '' === $name || strlen( $name ) > 190 ) {
			return new WP_Error( 'wprat_name', __( 'Enter a name (up to 190 characters).', 'wp-rest-api-toolkit' ) );
		}
		if ( ! get_userdata( $user_id ) ) {
			return new WP_Error( 'wprat_user', __( 'The selected user does not exist.', 'wp-rest-api-toolkit' ) );
		}
		// Privilege escalation guard: you may only issue keys for yourself or users you can edit.
		if ( ! ( defined( 'WP_CLI' ) && WP_CLI ) && get_current_user_id() !== $user_id && ! current_user_can( 'edit_user', $user_id ) ) {
			return new WP_Error( 'wprat_forbidden', __( 'You can only create keys for yourself or for users you are allowed to edit.', 'wp-rest-api-toolkit' ) );
		}
		$expires_at = null;
		if ( '' !== $expires ) {
			$date = \WPRAT\Helpers\Validator::date( $expires );
			if ( ! $date || strtotime( $date . ' 23:59:59 UTC' ) < time() ) {
				return new WP_Error( 'wprat_expiry', __( 'Expiration must be a valid future date.', 'wp-rest-api-toolkit' ) );
			}
			$expires_at = $date . ' 23:59:59';
		}
		$namespaces = array();
		foreach ( preg_split( '/[\r\n,]+/', (string) ( $args['allowed_namespaces'] ?? '' ) ) as $ns ) {
			$ns = trim( sanitize_text_field( $ns ), " /\t" );
			if ( '' !== $ns && preg_match( '#^[a-z0-9\-_.]+(/[a-z0-9\-_.]+)?$#i', $ns ) ) {
				$namespaces[] = $ns;
			}
		}

		$key_id = self::random_string( 16 );
		$secret = self::random_string( 40 );
		$now    = Database::now();
		$ok     = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			Database::table( 'credentials' ),
			array(
				'name'               => $name,
				'key_id'             => $key_id,
				'secret_hash'        => self::hash_secret( $secret ),
				'user_id'            => $user_id,
				'scope'              => $scope,
				'allowed_namespaces' => implode( "\n", array_unique( $namespaces ) ),
				'status'             => 'active',
				'expires_at'         => $expires_at,
				'created_by'         => get_current_user_id(),
				'created_at'         => $now,
				'updated_at'         => $now,
			)
		);
		if ( ! $ok ) {
			return new WP_Error( 'wprat_db', __( 'Could not save the credential.', 'wp-rest-api-toolkit' ) );
		}
		$id = (int) $wpdb->insert_id;
		Security_Monitor::event( 'credential_created', 'info', 'API key created: ' . $name, array( 'credential_id' => $id ) );
		return array(
			'id'    => $id,
			'token' => self::PREFIX . $key_id . '_' . $secret,
		);
	}

	/**
	 * Fetch a credential row.
	 *
	 * @param int $id Id.
	 */
	public static function get( int $id ): ?object {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Database::table( 'credentials' ) . ' WHERE id = %d', $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
		return $row ? $row : null;
	}

	/**
	 * Can the current user manage this credential?
	 *
	 * @param object $row Row.
	 */
	private static function can_touch( object $row ): bool {
		return ( defined( 'WP_CLI' ) && WP_CLI ) || get_current_user_id() === (int) $row->user_id || current_user_can( 'edit_user', (int) $row->user_id );
	}

	/**
	 * Revoke a credential.
	 *
	 * @param int $id Id.
	 * @return true|WP_Error
	 */
	public static function revoke( int $id ) {
		global $wpdb;
		$row = self::get( $id );
		if ( ! $row || ! self::can_touch( $row ) ) {
			return new WP_Error( 'wprat_not_found', __( 'Credential not found.', 'wp-rest-api-toolkit' ) );
		}
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			Database::table( 'credentials' ),
			array(
				'status'     => 'revoked',
				'revoked_at' => Database::now(),
				'updated_at' => Database::now(),
			),
			array( 'id' => $id )
		);
		Security_Monitor::event( 'credential_revoked', 'info', 'API key revoked: ' . $row->name, array( 'credential_id' => $id ) );
		return true;
	}

	/**
	 * Regenerate: new key id + secret, old token stops working immediately.
	 *
	 * @param int $id Id.
	 * @return array{id:int,token:string}|WP_Error
	 */
	public static function regenerate( int $id ) {
		global $wpdb;
		$row = self::get( $id );
		if ( ! $row || ! self::can_touch( $row ) ) {
			return new WP_Error( 'wprat_not_found', __( 'Credential not found.', 'wp-rest-api-toolkit' ) );
		}
		$key_id = self::random_string( 16 );
		$secret = self::random_string( 40 );
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			Database::table( 'credentials' ),
			array(
				'key_id'      => $key_id,
				'secret_hash' => self::hash_secret( $secret ),
				'status'      => 'active',
				'revoked_at'  => null,
				'updated_at'  => Database::now(),
			),
			array( 'id' => $id )
		);
		Security_Monitor::event( 'credential_regenerated', 'info', 'API key regenerated: ' . $row->name, array( 'credential_id' => $id ) );
		return array(
			'id'    => $id,
			'token' => self::PREFIX . $key_id . '_' . $secret,
		);
	}

	/**
	 * Delete permanently.
	 *
	 * @param int $id Id.
	 * @return true|WP_Error
	 */
	public static function delete( int $id ) {
		global $wpdb;
		$row = self::get( $id );
		if ( ! $row || ! self::can_touch( $row ) ) {
			return new WP_Error( 'wprat_not_found', __( 'Credential not found.', 'wp-rest-api-toolkit' ) );
		}
		$wpdb->delete( Database::table( 'credentials' ), array( 'id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		Security_Monitor::event( 'credential_deleted', 'info', 'API key deleted: ' . $row->name, array( 'credential_id' => $id ) );
		return true;
	}

	/**
	 * List credentials (never includes hashes).
	 */
	public static function all(): array {
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT id, name, key_id, user_id, scope, allowed_namespaces, status, expires_at, last_used_at, use_count, created_by, created_at, revoked_at FROM ' . Database::table( 'credentials' ) . ' ORDER BY created_at DESC LIMIT 500' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$status = $r->status;
			if ( 'active' === $status && $r->expires_at && strtotime( $r->expires_at . ' UTC' ) < time() ) {
				$status = 'expired';
			}
			$user  = get_userdata( (int) $r->user_id );
			$out[] = array(
				'id'                 => (int) $r->id,
				'name'               => $r->name,
				'key_prefix'         => self::PREFIX . $r->key_id . '_••••',
				'user'               => $user ? $user->user_login : '#' . $r->user_id,
				'user_id'            => (int) $r->user_id,
				'scope'              => $r->scope,
				'allowed_namespaces' => array_values( array_filter( explode( "\n", (string) $r->allowed_namespaces ) ) ),
				'status'             => $status,
				'expires_at'         => $r->expires_at,
				'last_used_at'       => $r->last_used_at,
				'use_count'          => (int) $r->use_count,
				'created_at'         => $r->created_at,
				'can_manage'         => self::can_touch( $r ),
			);
		}
		return $out;
	}

	/* ---------------------------------------------------------------------
	 * AJAX
	 * ------------------------------------------------------------------- */

	/**
	 * List.
	 */
	public function ajax_list(): void {
		$users = array();
		if ( current_user_can( 'list_users' ) ) {
			foreach ( get_users(
				array(
					'number' => 200,
					'fields' => array( 'ID', 'user_login' ),
				)
			) as $u ) {
				if ( get_current_user_id() === (int) $u->ID || current_user_can( 'edit_user', (int) $u->ID ) ) {
					$users[] = array(
						'id'    => (int) $u->ID,
						'login' => $u->user_login,
					);
				}
			}
		} else {
			$users[] = array(
				'id'    => get_current_user_id(),
				'login' => wp_get_current_user()->user_login,
			);
		}
		wp_send_json_success(
			array(
				'items' => self::all(),
				'users' => $users,
			)
		);
	}

	/**
	 * Create.
	 */
	public function ajax_create(): void {
		if ( ! Security::rate_limit( 'credcreate|' . get_current_user_id(), 20, HOUR_IN_SECONDS ) ) {
			wp_send_json_error( array( 'message' => __( 'Too many keys created in the last hour.', 'wp-rest-api-toolkit' ) ), 429 );
		}
		$result = self::create(
			array(
				'name'               => Ajax::text( 'name' ),
				'user_id'            => Ajax::int( 'user_id', get_current_user_id() ),
				'scope'              => Ajax::text( 'scope', 'read' ),
				'allowed_namespaces' => sanitize_textarea_field( (string) Ajax::raw( 'allowed_namespaces' ) ),
				'expires_at'         => Ajax::text( 'expires_at' ),
			)
		);
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}
		wp_send_json_success(
			array(
				'token'   => $result['token'],
				'items'   => self::all(),
				'message' => __( 'API key created. Copy it now — it will not be shown again.', 'wp-rest-api-toolkit' ),
			)
		);
	}

	/**
	 * Revoke.
	 */
	public function ajax_revoke(): void {
		$r = self::revoke( Ajax::int( 'id' ) );
		if ( is_wp_error( $r ) ) {
			wp_send_json_error( array( 'message' => $r->get_error_message() ), 404 );
		}
		wp_send_json_success(
			array(
				'items'   => self::all(),
				'message' => __( 'API key revoked.', 'wp-rest-api-toolkit' ),
			)
		);
	}

	/**
	 * Regenerate.
	 */
	public function ajax_regenerate(): void {
		$r = self::regenerate( Ajax::int( 'id' ) );
		if ( is_wp_error( $r ) ) {
			wp_send_json_error( array( 'message' => $r->get_error_message() ), 404 );
		}
		wp_send_json_success(
			array(
				'token'   => $r['token'],
				'items'   => self::all(),
				'message' => __( 'API key regenerated. The old key no longer works.', 'wp-rest-api-toolkit' ),
			)
		);
	}

	/**
	 * Delete.
	 */
	public function ajax_delete(): void {
		$r = self::delete( Ajax::int( 'id' ) );
		if ( is_wp_error( $r ) ) {
			wp_send_json_error( array( 'message' => $r->get_error_message() ), 404 );
		}
		wp_send_json_success(
			array(
				'items'   => self::all(),
				'message' => __( 'API key deleted.', 'wp-rest-api-toolkit' ),
			)
		);
	}

	/**
	 * Application passwords for the current user (via core API).
	 */
	public function ajax_apppw_list(): void {
		$user      = wp_get_current_user();
		$available = function_exists( 'wp_is_application_passwords_available_for_user' ) && wp_is_application_passwords_available_for_user( $user );
		$items     = array();
		if ( $available && class_exists( '\WP_Application_Passwords' ) ) {
			foreach ( \WP_Application_Passwords::get_user_application_passwords( $user->ID ) as $item ) {
				$items[] = array(
					'uuid'      => $item['uuid'],
					'name'      => $item['name'],
					'created'   => $item['created'] ? gmdate( 'Y-m-d H:i:s', (int) $item['created'] ) : null,
					'last_used' => $item['last_used'] ? gmdate( 'Y-m-d H:i:s', (int) $item['last_used'] ) : null,
					'last_ip'   => $item['last_ip'] ? Security::ip_display( (string) $item['last_ip'] ) : null,
				);
			}
		}
		wp_send_json_success(
			array(
				'available' => $available,
				'reason'    => $available ? '' : self::apppw_unavailable_reason(),
				'username'  => $user->user_login,
				'items'     => $items,
				'profile'   => admin_url( 'profile.php#application-passwords-section' ),
			)
		);
	}

	/**
	 * Why application passwords are unavailable.
	 */
	public static function apppw_unavailable_reason(): string {
		if ( ! function_exists( 'wp_is_application_passwords_supported' ) ) {
			return __( 'This WordPress version does not support Application Passwords.', 'wp-rest-api-toolkit' );
		}
		if ( ! wp_is_application_passwords_supported() ) {
			return __( 'Application Passwords require HTTPS (or a "local" environment type).', 'wp-rest-api-toolkit' );
		}
		if ( ! wp_is_application_passwords_available() ) {
			return __( 'Application Passwords are disabled by a plugin or theme (wp_is_application_passwords_available filter).', 'wp-rest-api-toolkit' );
		}
		return __( 'Application Passwords are not available for your account.', 'wp-rest-api-toolkit' );
	}

	/**
	 * Create an application password for the current user.
	 */
	public function ajax_apppw_create(): void {
		$user = wp_get_current_user();
		if ( ! wp_is_application_passwords_available_for_user( $user ) || ! current_user_can( 'edit_user', $user->ID ) ) {
			wp_send_json_error( array( 'message' => self::apppw_unavailable_reason() ), 400 );
		}
		$name = Ajax::text( 'name' );
		if ( '' === $name ) {
			wp_send_json_error( array( 'message' => __( 'Enter a name.', 'wp-rest-api-toolkit' ) ), 400 );
		}
		$created = \WP_Application_Passwords::create_new_application_password( $user->ID, array( 'name' => $name ) );
		if ( is_wp_error( $created ) ) {
			wp_send_json_error( array( 'message' => $created->get_error_message() ), 400 );
		}
		Security_Monitor::event( 'app_password_created', 'info', 'Application password created: ' . $name );
		wp_send_json_success(
			array(
				'password' => \WP_Application_Passwords::chunk_password( $created[0] ),
				'username' => $user->user_login,
				'message'  => __( 'Application password created. Copy it now — WordPress will not show it again.', 'wp-rest-api-toolkit' ),
			)
		);
	}

	/**
	 * Revoke an application password of the current user.
	 */
	public function ajax_apppw_revoke(): void {
		$user = wp_get_current_user();
		$uuid = Ajax::text( 'uuid' );
		if ( ! wp_is_uuid( $uuid ) || ! current_user_can( 'edit_user', $user->ID ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid request.', 'wp-rest-api-toolkit' ) ), 400 );
		}
		$r = \WP_Application_Passwords::delete_application_password( $user->ID, $uuid );
		if ( is_wp_error( $r ) ) {
			wp_send_json_error( array( 'message' => $r->get_error_message() ), 400 );
		}
		Security_Monitor::event( 'app_password_revoked', 'info', 'Application password revoked' );
		wp_send_json_success( array( 'message' => __( 'Application password revoked.', 'wp-rest-api-toolkit' ) ) );
	}

	/**
	 * Authentication status inspection.
	 */
	public function ajax_status(): void {
		wp_send_json_success( array( 'checks' => self::status_checks() ) );
	}

	/**
	 * Build the list of auth status checks.
	 */
	public static function status_checks(): array {
		global $wpdb;
		$checks = array();
		$https  = wp_is_using_https();

		$checks[] = array(
			'label'  => __( 'Site uses HTTPS', 'wp-rest-api-toolkit' ),
			'status' => $https ? 'good' : ( 'local' === wp_get_environment_type() ? 'info' : 'warning' ),
			'detail' => $https ? __( 'Credentials are encrypted in transit.', 'wp-rest-api-toolkit' ) : __( 'Credentials sent over plain HTTP can be intercepted. Use HTTPS in production.', 'wp-rest-api-toolkit' ),
		);
		$app      = function_exists( 'wp_is_application_passwords_available' ) && wp_is_application_passwords_available();
		$checks[] = array(
			'label'  => __( 'Application Passwords', 'wp-rest-api-toolkit' ),
			'status' => $app ? 'good' : 'info',
			'detail' => $app ? __( 'Available. Send them with HTTP Basic auth: username + application password.', 'wp-rest-api-toolkit' ) : self::apppw_unavailable_reason(),
		);
		$checks[] = array(
			'label'  => __( 'Cookie authentication (REST nonce)', 'wp-rest-api-toolkit' ),
			'status' => 'good',
			'detail' => __( 'Logged-in browser requests must send the X-WP-Nonce header (action "wp_rest"). Without it WordPress treats the request as anonymous.', 'wp-rest-api-toolkit' ),
		);
		$active   = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Database::table( 'credentials' ) . " WHERE status = 'active'" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
		$no_exp   = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Database::table( 'credentials' ) . " WHERE status = 'active' AND expires_at IS NULL" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
		$checks[] = array(
			'label'  => __( 'Toolkit API keys', 'wp-rest-api-toolkit' ),
			'status' => $no_exp > 0 ? 'warning' : 'good',
			/* translators: 1: active keys, 2: keys without expiry. */
			'detail' => sprintf( __( '%1$d active key(s), %2$d without an expiration date.', 'wp-rest-api-toolkit' ), $active, $no_exp ),
		);
		$checks[] = array(
			'label'  => __( 'Authorization header pass-through', 'wp-rest-api-toolkit' ),
			'status' => 'info',
			'detail' => __( 'Some Apache/CGI setups strip the Authorization header. If Basic or Bearer auth fails, send toolkit keys with the X-WPRAT-Key header instead, or add a rewrite rule that passes HTTP_AUTHORIZATION.', 'wp-rest-api-toolkit' ),
		);
		return $checks;
	}
}
