<?php
/**
 * Sanitisation helpers for structured request-builder input.
 *
 * @package WPRAT
 */

namespace WPRAT\Helpers;

defined( 'ABSPATH' ) || exit;

/**
 * Sanitizer.
 */
final class Sanitizer {

	/**
	 * Sanitize a list of [{key, value, enabled}] rows into key => value.
	 *
	 * @param mixed $rows     Rows.
	 * @param bool  $headers  Apply header-name/value validation.
	 * @param int   $max_rows Row limit.
	 * @return array<string,string>
	 */
	public static function pairs( $rows, bool $headers = false, int $max_rows = 50 ): array {
		$out = array();
		if ( ! is_array( $rows ) ) {
			return $out;
		}
		foreach ( array_slice( $rows, 0, $max_rows ) as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			if ( isset( $row['enabled'] ) && ! rest_sanitize_boolean( $row['enabled'] ) ) {
				continue;
			}
			$key   = trim( (string) ( $row['key'] ?? '' ) );
			$value = (string) ( $row['value'] ?? '' );
			if ( '' === $key ) {
				continue;
			}
			if ( $headers ) {
				if ( ! Validator::header_name( $key ) || ! Validator::header_value( $value ) ) {
					continue;
				}
				$out[ $key ] = trim( $value );
			} else {
				$out[ sanitize_text_field( $key ) ] = sanitize_text_field( $value );
			}
		}
		return $out;
	}

	/**
	 * Convert key => value back to UI rows.
	 *
	 * @param array $pairs Pairs.
	 */
	public static function rows( array $pairs ): array {
		$rows = array();
		foreach ( $pairs as $k => $v ) {
			$rows[] = array(
				'key'     => (string) $k,
				'value'   => is_scalar( $v ) ? (string) $v : (string) wp_json_encode( $v ),
				'enabled' => true,
			);
		}
		return $rows;
	}

	/**
	 * Strip a body string to a maximum length without breaking UTF-8.
	 *
	 * @param string $text Text.
	 * @param int    $max  Max bytes.
	 */
	public static function truncate( string $text, int $max ): string {
		if ( strlen( $text ) <= $max ) {
			return $text;
		}
		return mb_strcut( $text, 0, $max, 'UTF-8' );
	}
}
