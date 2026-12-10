<?php
/**
 * Redacts secrets and personal data before anything is stored or displayed.
 *
 * @package WPRAT
 */

namespace WPRAT\Helpers;

use WPRAT\Modules\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Redactor.
 */
final class Redactor {

	public const MASK = '[REDACTED]';

	/**
	 * Field names that are always redacted (matched case-insensitively as substrings
	 * after removing "-" and "_", so "X-Api-Key", "api_key" and "apikey" all match).
	 */
	public const DEFAULT_FIELDS = array(
		'authorization',
		'cookie',
		'set-cookie',
		'password',
		'pass',
		'pwd',
		'secret',
		'token',
		'api_key',
		'apikey',
		'x-wp-nonce',
		'_wpnonce',
		'nonce',
		'private_key',
		'client_secret',
		'access_token',
		'refresh_token',
		'session',
		'credit_card',
		'card_number',
		'cvv',
		'ssn',
		'x-wprat-key',
	);

	/**
	 * Keys that indicate personal data; redacted by default.
	 */
	public const PERSONAL_FIELDS = array( 'email', 'phone', 'user_email', 'billing', 'shipping', 'address', 'first_name', 'last_name', 'birth' );

	/**
	 * Normalised list of sensitive needles.
	 *
	 * @return string[]
	 */
	public static function needles(): array {
		$configured = preg_split( '/[\r\n,]+/', (string) Settings::get( 'redact_fields' ) );
		$configured = is_array( $configured ) ? $configured : array();
		$all        = array_merge( self::DEFAULT_FIELDS, self::PERSONAL_FIELDS, $configured );
		$all        = array_map( array( __CLASS__, 'normalise' ), $all );
		return array_values( array_unique( array_filter( $all ) ) );
	}

	/**
	 * Normalise a key for matching.
	 *
	 * @param string $key Key.
	 */
	public static function normalise( string $key ): string {
		return str_replace( array( '-', '_', ' ', '.' ), '', strtolower( trim( $key ) ) );
	}

	/**
	 * Is this key sensitive?
	 *
	 * @param string|int $key Key.
	 */
	public static function is_sensitive( $key ): bool {
		$k = self::normalise( (string) $key );
		if ( '' === $k ) {
			return false;
		}
		foreach ( self::needles() as $needle ) {
			if ( '' !== $needle && false !== strpos( $k, $needle ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Recursively redact an array.
	 *
	 * @param mixed $data  Data.
	 * @param int   $depth Recursion depth.
	 * @return mixed
	 */
	public static function redact( $data, int $depth = 0 ) {
		if ( $depth > 20 ) {
			return '[DEPTH LIMIT]';
		}
		if ( is_object( $data ) ) {
			$data = json_decode( (string) wp_json_encode( $data ), true );
		}
		if ( ! is_array( $data ) ) {
			return is_string( $data ) ? self::redact_string( $data ) : $data;
		}
		$out = array();
		foreach ( $data as $key => $value ) {
			if ( self::is_sensitive( $key ) ) {
				$out[ $key ] = self::MASK;
			} else {
				$out[ $key ] = self::redact( $value, $depth + 1 );
			}
		}
		return $out;
	}

	/**
	 * Redact well-known secret patterns inside free text (bearer tokens, toolkit keys,
	 * basic auth credentials in URLs, JWTs).
	 *
	 * @param string $text Text.
	 */
	public static function redact_string( string $text ): string {
		$patterns = array(
			'/(Bearer|Basic)\s+[A-Za-z0-9\-\._~\+\/=]+/i' => '$1 ' . self::MASK,
			'/wprat_[A-Za-z0-9]{16}_[A-Za-z0-9]{20,}/'    => self::MASK,
			'/eyJ[A-Za-z0-9_\-]+\.[A-Za-z0-9_\-]+\.[A-Za-z0-9_\-]+/' => self::MASK,
			'#(https?://)[^/\s:@]+:[^/\s@]+@#i'           => '$1' . self::MASK . '@',
		);
		return (string) preg_replace( array_keys( $patterns ), array_values( $patterns ), $text );
	}

	/**
	 * Redact headers (array of name => value|value[]).
	 *
	 * @param array $headers Headers.
	 */
	public static function headers( array $headers ): array {
		$out = array();
		foreach ( $headers as $name => $value ) {
			$value                 = is_array( $value ) ? implode( ', ', array_map( 'strval', $value ) ) : (string) $value;
			$out[ (string) $name ] = self::is_sensitive( $name ) ? self::MASK : self::redact_string( $value );
		}
		return $out;
	}

	/**
	 * Redact a URL's query string values and userinfo.
	 *
	 * @param string $url URL.
	 */
	public static function url( string $url ): string {
		$parts = wp_parse_url( $url );
		if ( ! $parts ) {
			return self::redact_string( $url );
		}
		if ( ! empty( $parts['query'] ) ) {
			parse_str( $parts['query'], $q );
			$q   = self::redact( $q );
			$url = strtok( $url, '?' ) . '?' . http_build_query( $q );
		}
		return self::redact_string( $url );
	}

	/**
	 * Redact and truncate a raw body string. JSON and form bodies are parsed so field
	 * names can be matched; anything else is pattern-redacted.
	 *
	 * @param string $body     Body.
	 * @param int    $max      Max bytes kept.
	 * @param string $type     Content type hint.
	 */
	public static function body( string $body, int $max, string $type = '' ): string {
		if ( '' === $body || $max <= 0 ) {
			return '';
		}
		$decoded = json_decode( $body, true );
		if ( is_array( $decoded ) ) {
			$body = (string) wp_json_encode( self::redact( $decoded ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
		} elseif ( false !== stripos( $type, 'x-www-form-urlencoded' ) ) {
			parse_str( $body, $form );
			$body = http_build_query( self::redact( $form ) );
		} elseif ( false !== stripos( $type, 'multipart' ) ) {
			$body = '[multipart body not stored]';
		} else {
			$body = self::redact_string( $body );
		}
		if ( strlen( $body ) > $max ) {
			$body = substr( $body, 0, $max ) . "\n…[truncated]";
		}
		return $body;
	}
}
