<?php
/**
 * Central AJAX registration with nonce + capability enforcement.
 *
 * @package WPRAT
 */

namespace WPRAT\Admin;

use WPRAT\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Every admin AJAX action is registered through Ajax::add(), so no handler can
 * forget the nonce or capability check.
 */
final class Ajax {

	public const NONCE = 'wprat_admin';

	/**
	 * Register an authenticated AJAX action (wp_ajax_wprat_{$action}).
	 * No nopriv variant is ever registered.
	 *
	 * @param string   $action   Action suffix.
	 * @param callable $callback Handler.
	 */
	public static function add( string $action, callable $callback ): void {
		add_action(
			'wp_ajax_wprat_' . $action,
			static function () use ( $callback ) {
				if ( ! check_ajax_referer( self::NONCE, 'nonce', false ) ) {
					wp_send_json_error( array( 'message' => __( 'Your session has expired. Please reload the page.', 'wp-rest-api-toolkit' ) ), 403 );
				}
				if ( ! Capabilities::can_manage() ) {
					wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'wp-rest-api-toolkit' ) ), 403 );
				}
				try {
					call_user_func( $callback );
				} catch ( \Throwable $e ) {
					// Let wp_die() control-flow exceptions (used by test suites) pass through.
					if ( false !== strpos( get_class( $e ), 'WPDie' ) || false !== strpos( get_class( $e ), 'WPAjaxDie' ) ) {
						throw $e;
					}
					if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
						error_log( 'WP REST API Toolkit: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
					}
					wp_send_json_error( array( 'message' => __( 'Unexpected error. Check the PHP error log for details.', 'wp-rest-api-toolkit' ) ), 500 );
				}
			}
		);
	}

	/**
	 * Read a sanitized text POST field.
	 *
	 * @param string $key     Key.
	 * @param string $fallback Default.
	 */
	public static function text( string $key, string $fallback = '' ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in add().
		return isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( (string) $_POST[ $key ] ) ) : $fallback;
	}

	/**
	 * Read an integer POST field.
	 *
	 * @param string $key     Key.
	 * @param int    $fallback Default.
	 */
	public static function int( string $key, int $fallback = 0 ): int {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in add().
		return isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ? (int) $_POST[ $key ] : $fallback;
	}

	/**
	 * Read raw (unslashed) POST field for structured data that is validated by the caller.
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	public static function raw( string $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- verified in add(); caller validates.
		return isset( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : null;
	}
}
