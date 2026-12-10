<?php
/**
 * Input validation helpers.
 *
 * @package WPRAT
 */

namespace WPRAT\Helpers;

defined( 'ABSPATH' ) || exit;

/**
 * Validator.
 */
final class Validator {

	public const METHODS = array( 'GET', 'POST', 'PUT', 'PATCH', 'DELETE' );

	/**
	 * Normalise and validate an HTTP method.
	 *
	 * @param string $method Method.
	 */
	public static function method( string $method ): ?string {
		$m = strtoupper( trim( $method ) );
		return in_array( $m, self::METHODS, true ) ? $m : null;
	}

	/**
	 * Validate a Y-m-d date.
	 *
	 * @param string $date Date.
	 */
	public static function date( string $date ): ?string {
		$d = \DateTime::createFromFormat( '!Y-m-d', $date, new \DateTimeZone( 'UTC' ) );
		return ( $d && $d->format( 'Y-m-d' ) === $date ) ? $date : null;
	}

	/**
	 * Validate an RFC 7230 header name.
	 *
	 * @param string $name Header name.
	 */
	public static function header_name( string $name ): bool {
		return (bool) preg_match( "/^[!#$%&'*+\-.^_`|~0-9A-Za-z]{1,100}$/", $name );
	}

	/**
	 * Header values must not contain CR/LF (header injection).
	 *
	 * @param string $value Value.
	 */
	public static function header_value( string $value ): bool {
		return ! preg_match( '/[\r\n\0]/', $value ) && strlen( $value ) <= 8192;
	}

	/**
	 * Is this a valid HTTP status code?
	 *
	 * @param int $code Code.
	 */
	public static function status( int $code ): bool {
		return $code >= 100 && $code <= 599;
	}
}
