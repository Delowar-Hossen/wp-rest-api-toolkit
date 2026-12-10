<?php
/**
 * Settings module: defaults, strict server-side validation, import/export.
 *
 * @package WPRAT
 */

namespace WPRAT\Modules;

use WPRAT\Admin\Ajax;
use WPRAT\Helpers\Redactor;

defined( 'ABSPATH' ) || exit;

/**
 * Settings.
 */
final class Settings {

	public const OPTION = 'wprat_settings';

	public const RETENTION_CHOICES = array( 7, 15, 30, 60, 90 );

	/**
	 * Cached settings.
	 *
	 * @var array|null
	 */
	private static ?array $cache = null;

	/**
	 * Default settings — conservative: metadata logging on, body capture off,
	 * inspection off, external testing off.
	 */
	public static function defaults(): array {
		return array(
			'logging_enabled'          => true,
			'log_sample_rate'          => 100,
			'excluded_routes'          => '',
			'inspection_enabled'       => false,
			'inspect_bodies'           => false,
			'max_body_bytes'           => 4096,
			'performance_enabled'      => true,
			'slow_threshold_ms'        => 1000,
			'security_enabled'         => true,
			'failed_auth_threshold'    => 10,
			'retention'                => '30',
			'retention_custom_days'    => 30,
			'redact_fields'            => implode( "\n", Redactor::DEFAULT_FIELDS ),
			'dashboard_range'          => '7d',
			'external_policy'          => 'disabled',
			'external_allowlist'       => '',
			'allow_http_external'      => false,
			'request_timeout'          => 15,
			'max_response_bytes'       => 1048576,
			'tester_rate_limit'        => 30,
			'credential_rate_limit'    => 20,
			'delete_data_on_uninstall' => false,
			'query_details'            => false,
			'public_docs'              => false,
		);
	}

	/**
	 * Get all settings merged with defaults.
	 */
	public static function all(): array {
		if ( null === self::$cache ) {
			$stored      = get_option( self::OPTION, array() );
			self::$cache = array_merge( self::defaults(), is_array( $stored ) ? $stored : array() );
		}
		return self::$cache;
	}

	/**
	 * Get one setting.
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	public static function get( string $key ) {
		$all = self::all();
		return $all[ $key ] ?? ( self::defaults()[ $key ] ?? null );
	}

	/**
	 * Flush the in-memory cache.
	 */
	public static function flush(): void {
		self::$cache = null;
	}

	/**
	 * Retention window in days.
	 */
	public static function retention_days(): int {
		$r = (string) self::get( 'retention' );
		if ( 'custom' === $r ) {
			return max( 1, min( 3650, (int) self::get( 'retention_custom_days' ) ) );
		}
		return in_array( (int) $r, self::RETENTION_CHOICES, true ) ? (int) $r : 30;
	}

	/**
	 * Validate and normalise raw input. Unknown keys are dropped.
	 *
	 * @param array $input Raw input.
	 * @return array{0:array,1:string[]} [clean settings, error messages]
	 */
	public static function sanitize( array $input ): array {
		$d      = self::defaults();
		$out    = array();
		$errors = array();

		$bools = array( 'logging_enabled', 'inspection_enabled', 'inspect_bodies', 'performance_enabled', 'security_enabled', 'allow_http_external', 'delete_data_on_uninstall', 'query_details', 'public_docs' );
		foreach ( $bools as $k ) {
			$out[ $k ] = isset( $input[ $k ] ) ? rest_sanitize_boolean( $input[ $k ] ) : false;
		}

		$ints = array(
			'log_sample_rate'       => array( 1, 100 ),
			'max_body_bytes'        => array( 0, 65536 ),
			'slow_threshold_ms'     => array( 50, 60000 ),
			'failed_auth_threshold' => array( 3, 1000 ),
			'retention_custom_days' => array( 1, 3650 ),
			'request_timeout'       => array( 1, 60 ),
			'max_response_bytes'    => array( 1024, 10485760 ),
			'tester_rate_limit'     => array( 1, 600 ),
			'credential_rate_limit' => array( 3, 1000 ),
		);
		foreach ( $ints as $k => list( $min, $max ) ) {
			$v = isset( $input[ $k ] ) ? (int) $input[ $k ] : $d[ $k ];
			if ( $v < $min || $v > $max ) {
				/* translators: 1: setting name, 2: min, 3: max. */
				$errors[] = sprintf( __( '%1$s must be between %2$d and %3$d.', 'wp-rest-api-toolkit' ), $k, $min, $max );
				$v        = max( $min, min( $max, $v ) );
			}
			$out[ $k ] = $v;
		}

		$retention        = isset( $input['retention'] ) ? sanitize_key( (string) $input['retention'] ) : $d['retention'];
		$allowed          = array_merge( array_map( 'strval', self::RETENTION_CHOICES ), array( 'custom' ) );
		$out['retention'] = in_array( $retention, $allowed, true ) ? $retention : $d['retention'];

		$range                  = isset( $input['dashboard_range'] ) ? sanitize_key( (string) $input['dashboard_range'] ) : $d['dashboard_range'];
		$out['dashboard_range'] = in_array( $range, array( 'today', '7d', '30d' ), true ) ? $range : '7d';

		$policy                 = isset( $input['external_policy'] ) ? sanitize_key( (string) $input['external_policy'] ) : $d['external_policy'];
		$out['external_policy'] = in_array( $policy, array( 'disabled', 'allowlist', 'public' ), true ) ? $policy : 'disabled';

		// Allowlist: one hostname per line, optional leading "*." wildcard.
		$hosts = array();
		foreach ( preg_split( '/[\r\n,]+/', (string) ( $input['external_allowlist'] ?? '' ) ) as $h ) {
			$h = strtolower( trim( sanitize_text_field( $h ) ) );
			if ( '' === $h ) {
				continue;
			}
			if ( preg_match( '/^(\*\.)?([a-z0-9-]+\.)*[a-z0-9-]+$/', $h ) ) {
				$hosts[] = $h;
			} else {
				/* translators: %s: hostname. */
				$errors[] = sprintf( __( 'Ignored invalid allowlist host: %s', 'wp-rest-api-toolkit' ), $h );
			}
		}
		$out['external_allowlist'] = implode( "\n", array_unique( $hosts ) );

		$routes = array();
		foreach ( preg_split( '/[\r\n]+/', (string) ( $input['excluded_routes'] ?? '' ) ) as $r ) {
			$r = trim( sanitize_text_field( $r ) );
			if ( '' !== $r ) {
				$routes[] = '/' . ltrim( $r, '/' );
			}
		}
		$out['excluded_routes'] = implode( "\n", array_unique( $routes ) );

		$fields = array();
		foreach ( preg_split( '/[\r\n,]+/', (string) ( $input['redact_fields'] ?? $d['redact_fields'] ) ) as $f ) {
			$f = strtolower( trim( sanitize_text_field( $f ) ) );
			if ( '' !== $f && preg_match( '/^[a-z0-9_\-\.]+$/', $f ) ) {
				$fields[] = $f;
			}
		}
		// The built-in list can be extended, never weakened.
		$out['redact_fields'] = implode( "\n", array_unique( array_merge( Redactor::DEFAULT_FIELDS, $fields ) ) );

		return array( $out, $errors );
	}

	/**
	 * Save settings.
	 *
	 * @param array $input Raw input.
	 * @return string[] Errors.
	 */
	public static function save( array $input ): array {
		list( $clean, $errors ) = self::sanitize( $input );
		update_option( self::OPTION, $clean, false );
		self::flush();
		return $errors;
	}

	/**
	 * Register AJAX actions.
	 */
	public function register(): void {
		Ajax::add( 'settings_save', array( $this, 'ajax_save' ) );
		Ajax::add( 'settings_reset', array( $this, 'ajax_reset' ) );
		Ajax::add( 'settings_export', array( $this, 'ajax_export' ) );
		Ajax::add( 'settings_import', array( $this, 'ajax_import' ) );
		Ajax::add( 'data_cleanup', array( $this, 'ajax_cleanup' ) );
	}

	/**
	 * Save handler.
	 */
	public function ajax_save(): void {
		$raw    = isset( $_POST['settings'] ) && is_array( $_POST['settings'] ) ? wp_unslash( $_POST['settings'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked in Ajax router; sanitized in self::sanitize().
		$errors = self::save( $raw );
		wp_send_json_success(
			array(
				'settings' => self::all(),
				'warnings' => $errors,
				'message'  => __( 'Settings saved.', 'wp-rest-api-toolkit' ),
			)
		);
	}

	/**
	 * Reset handler.
	 */
	public function ajax_reset(): void {
		update_option( self::OPTION, self::defaults(), false );
		self::flush();
		wp_send_json_success(
			array(
				'settings' => self::all(),
				'message'  => __( 'Settings reset to defaults.', 'wp-rest-api-toolkit' ),
			)
		);
	}

	/**
	 * Export handler.
	 */
	public function ajax_export(): void {
		wp_send_json_success(
			array(
				'filename' => 'wprat-settings-' . gmdate( 'Ymd-His' ) . '.json',
				'content'  => array(
					'plugin'   => 'wp-rest-api-toolkit',
					'version'  => WPRAT_VERSION,
					'exported' => gmdate( 'c' ),
					'settings' => self::all(),
				),
			)
		);
	}

	/**
	 * Import handler (JSON string). Every value passes through sanitize().
	 */
	public function ajax_import(): void {
		$json = isset( $_POST['json'] ) ? wp_unslash( (string) $_POST['json'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- decoded and validated below.
		if ( strlen( $json ) > 65536 ) {
			wp_send_json_error( array( 'message' => __( 'Import file is too large.', 'wp-rest-api-toolkit' ) ), 400 );
		}
		$data = json_decode( $json, true );
		if ( ! is_array( $data ) || ( $data['plugin'] ?? '' ) !== 'wp-rest-api-toolkit' || ! isset( $data['settings'] ) || ! is_array( $data['settings'] ) ) {
			wp_send_json_error( array( 'message' => __( 'This is not a valid WP REST API Toolkit settings file.', 'wp-rest-api-toolkit' ) ), 400 );
		}
		$errors = self::save( $data['settings'] );
		wp_send_json_success(
			array(
				'settings' => self::all(),
				'warnings' => $errors,
				'message'  => __( 'Settings imported.', 'wp-rest-api-toolkit' ),
			)
		);
	}

	/**
	 * Manual data cleanup: run retention now, or purge a dataset.
	 */
	public function ajax_cleanup(): void {
		global $wpdb;
		$what = isset( $_POST['what'] ) ? sanitize_key( wp_unslash( $_POST['what'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$map  = array(
			'logs'        => 'logs',
			'inspections' => 'inspections',
			'security'    => 'security',
			'saved'       => 'saved',
		);
		if ( 'retention' === $what ) {
			$res = \WPRAT\Cron::cleanup();
			wp_send_json_success(
				array(
					/* translators: %d: rows deleted. */
					'message' => sprintf( __( 'Retention cleanup removed %d records.', 'wp-rest-api-toolkit' ), array_sum( $res ) ),
				)
			);
		}
		if ( ! isset( $map[ $what ] ) ) {
			wp_send_json_error( array( 'message' => __( 'Unknown dataset.', 'wp-rest-api-toolkit' ) ), 400 );
		}
		$wpdb->query( 'TRUNCATE TABLE ' . \WPRAT\Database::table( $map[ $what ] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
		wp_send_json_success( array( 'message' => __( 'Data deleted.', 'wp-rest-api-toolkit' ) ) );
	}
}
