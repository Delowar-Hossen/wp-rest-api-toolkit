<?php
/**
 * Security primitives: SSRF-safe URL validation, rate limiting, client IP handling.
 *
 * @package WPRAT
 */

namespace WPRAT;

use WP_Error;
use WPRAT\Modules\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Security.
 */
final class Security {

	/**
	 * Blocked IPv4 CIDR ranges (private, loopback, link-local incl. cloud metadata,
	 * CGNAT, benchmarking, multicast, reserved, documentation).
	 */
	public const BLOCKED_V4 = array(
		'0.0.0.0/8',
		'10.0.0.0/8',
		'100.64.0.0/10',
		'127.0.0.0/8',
		'169.254.0.0/16',
		'172.16.0.0/12',
		'192.0.0.0/24',
		'192.0.2.0/24',
		'192.88.99.0/24',
		'192.168.0.0/16',
		'198.18.0.0/15',
		'198.51.100.0/24',
		'203.0.113.0/24',
		'224.0.0.0/4',
		'240.0.0.0/4',
		'255.255.255.255/32',
	);

	/**
	 * Blocked IPv6 ranges.
	 */
	public const BLOCKED_V6 = array(
		'::/128',
		'::1/128',
		'::ffff:0:0/96',
		'64:ff9b::/96',
		'100::/64',
		'2001:db8::/32',
		'fc00::/7',
		'fe80::/10',
		'fec0::/10',
		'ff00::/8',
	);

	/**
	 * Hostnames that must never be contacted regardless of DNS.
	 */
	public const BLOCKED_HOSTS = array( 'localhost', 'metadata.google.internal', 'metadata', 'instance-data', 'instance-data.ec2.internal' );

	/**
	 * Is an IP address public (not in any blocked range)?
	 *
	 * @param string $ip IP.
	 */
	public static function is_public_ip( string $ip ): bool {
		if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
			foreach ( self::BLOCKED_V4 as $cidr ) {
				if ( self::ip_in_cidr( $ip, $cidr ) ) {
					return false;
				}
			}
			return true;
		}
		if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
			foreach ( self::BLOCKED_V6 as $cidr ) {
				if ( self::ip_in_cidr( $ip, $cidr ) ) {
					return false;
				}
			}
			return true;
		}
		return false;
	}

	/**
	 * CIDR match for IPv4 and IPv6.
	 *
	 * @param string $ip   IP.
	 * @param string $cidr CIDR.
	 */
	public static function ip_in_cidr( string $ip, string $cidr ): bool {
		list( $subnet, $bits ) = explode( '/', $cidr );
		$ip_bin                = @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		$net_bin               = @inet_pton( $subnet ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		if ( false === $ip_bin || false === $net_bin || strlen( $ip_bin ) !== strlen( $net_bin ) ) {
			return false;
		}
		$bits  = (int) $bits;
		$bytes = intdiv( $bits, 8 );
		$rem   = $bits % 8;
		if ( $bytes && substr( $ip_bin, 0, $bytes ) !== substr( $net_bin, 0, $bytes ) ) {
			return false;
		}
		if ( $rem ) {
			$mask = chr( ( 0xff << ( 8 - $rem ) ) & 0xff );
			return ( $ip_bin[ $bytes ] & $mask ) === ( $net_bin[ $bytes ] & $mask );
		}
		return true;
	}

	/**
	 * Resolve all A/AAAA records for a host.
	 *
	 * @param string $host Host.
	 * @return string[]
	 */
	public static function resolve( string $host ): array {
		if ( filter_var( $host, FILTER_VALIDATE_IP ) ) {
			return array( $host );
		}
		/**
		 * Filter DNS resolution (used by tests to avoid network access).
		 *
		 * @param string[]|null $ips  Pre-resolved IPs or null.
		 * @param string        $host Host.
		 */
		$pre = apply_filters( 'wprat_pre_resolve_host', null, $host );
		if ( is_array( $pre ) ) {
			return $pre;
		}
		$ips = array();
		$v4  = gethostbynamel( $host );
		if ( $v4 ) {
			$ips = array_merge( $ips, $v4 );
		}
		if ( function_exists( 'dns_get_record' ) ) {
			$v6 = @dns_get_record( $host, DNS_AAAA ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			foreach ( (array) $v6 as $rec ) {
				if ( ! empty( $rec['ipv6'] ) ) {
					$ips[] = $rec['ipv6'];
				}
			}
		}
		return array_values( array_unique( $ips ) );
	}

	/**
	 * Is the URL this site's own REST API?
	 *
	 * @param string $url URL.
	 */
	public static function is_own_rest_url( string $url ): bool {
		$target = wp_parse_url( $url );
		$rest   = wp_parse_url( rest_url() );
		$home   = wp_parse_url( home_url() );
		if ( empty( $target['host'] ) || empty( $rest['host'] ) ) {
			return false;
		}
		$same_host = strtolower( $target['host'] ) === strtolower( $rest['host'] ) || strtolower( $target['host'] ) === strtolower( (string) ( $home['host'] ?? '' ) );
		if ( ! $same_host ) {
			return false;
		}
		$path = (string) ( $target['path'] ?? '/' );
		// Pretty permalinks: /wp-json/... ; plain permalinks: /?rest_route=...
		$rest_path = rtrim( (string) ( $rest['path'] ?? '/wp-json/' ), '/' );
		if ( '' !== $rest_path && 0 === strpos( $path, $rest_path ) ) {
			return true;
		}
		return isset( $target['query'] ) && false !== strpos( $target['query'], 'rest_route=' );
	}

	/**
	 * Validate an outbound URL for the request tester.
	 *
	 * Rules:
	 *  - only http(s), no userinfo, standard or explicit ports only (80, 443, 8080, 8443),
	 *  - the site's own REST API is always allowed (even on loopback, e.g. *.local dev sites),
	 *  - anything else depends on the external policy and must resolve exclusively to public IPs.
	 *
	 * @param string $url URL.
	 * @return array{url:string,host:string,ips:string[],own:bool}|WP_Error
	 */
	public static function validate_outbound_url( string $url ) {
		$url   = trim( $url );
		$parts = wp_parse_url( $url );
		if ( ! $parts || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return new WP_Error( 'wprat_invalid_url', __( 'Enter a full URL including http:// or https://.', 'wp-rest-api-toolkit' ) );
		}
		$scheme = strtolower( $parts['scheme'] );
		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			return new WP_Error( 'wprat_invalid_scheme', __( 'Only http and https URLs are allowed.', 'wp-rest-api-toolkit' ) );
		}
		if ( isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return new WP_Error( 'wprat_userinfo', __( 'Credentials inside the URL are not allowed. Use the Authentication tab instead.', 'wp-rest-api-toolkit' ) );
		}
		$host = strtolower( rtrim( $parts['host'], '.' ) );
		$host = trim( $host, '[]' );

		if ( self::is_own_rest_url( $url ) ) {
			return array(
				'url'  => $url,
				'host' => $host,
				'ips'  => array(),
				'own'  => true,
			);
		}

		$policy = (string) Settings::get( 'external_policy' );
		if ( 'disabled' === $policy ) {
			return new WP_Error( 'wprat_external_disabled', __( 'External API testing is disabled. Only this site\'s REST API can be tested. An administrator can enable external testing in Settings.', 'wp-rest-api-toolkit' ) );
		}
		if ( 'http' === $scheme && ! Settings::get( 'allow_http_external' ) ) {
			return new WP_Error( 'wprat_https_required', __( 'External requests must use HTTPS. Plain HTTP can be allowed in Settings.', 'wp-rest-api-toolkit' ) );
		}
		$port = isset( $parts['port'] ) ? (int) $parts['port'] : ( 'https' === $scheme ? 443 : 80 );
		if ( ! in_array( $port, array( 80, 443, 8080, 8443 ), true ) ) {
			return new WP_Error( 'wprat_port', __( 'Only ports 80, 443, 8080 and 8443 are allowed for external requests.', 'wp-rest-api-toolkit' ) );
		}
		if ( in_array( $host, self::BLOCKED_HOSTS, true ) || preg_match( '/\.(local|localhost|internal|intranet|lan|home|corp)$/', $host ) ) {
			return new WP_Error( 'wprat_blocked_host', __( 'This host points to an internal network and is blocked.', 'wp-rest-api-toolkit' ) );
		}
		if ( 'allowlist' === $policy && ! self::host_allowed( $host ) ) {
			/* translators: %s: hostname. */
			return new WP_Error( 'wprat_not_allowlisted', sprintf( __( '%s is not in the external host allowlist.', 'wp-rest-api-toolkit' ), $host ) );
		}

		$ips = self::resolve( $host );
		if ( empty( $ips ) ) {
			return new WP_Error( 'wprat_dns', __( 'The hostname could not be resolved.', 'wp-rest-api-toolkit' ) );
		}
		foreach ( $ips as $ip ) {
			if ( ! self::is_public_ip( $ip ) ) {
				return new WP_Error( 'wprat_private_ip', __( 'The destination resolves to a private, loopback, link-local or reserved address and is blocked.', 'wp-rest-api-toolkit' ) );
			}
		}

		return array(
			'url'  => $url,
			'host' => $host,
			'ips'  => $ips,
			'own'  => false,
		);
	}

	/**
	 * Allowlist match with "*.example.com" wildcard support.
	 *
	 * @param string $host Host.
	 */
	public static function host_allowed( string $host ): bool {
		$list = array_filter( array_map( 'trim', explode( "\n", (string) Settings::get( 'external_allowlist' ) ) ) );
		foreach ( $list as $entry ) {
			if ( 0 === strpos( $entry, '*.' ) ) {
				$suffix = substr( $entry, 1 );
				if ( substr( $host, -strlen( $suffix ) ) === $suffix ) {
					return true;
				}
			} elseif ( $host === $entry ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Fixed-window rate limiter backed by transients (object-cache aware).
	 *
	 * @param string $bucket Bucket name.
	 * @param int    $limit  Max hits per window.
	 * @param int    $window Window seconds.
	 * @return bool True when allowed, false when the limit is exceeded.
	 */
	public static function rate_limit( string $bucket, int $limit, int $window = 60 ): bool {
		$key   = 'wprat_rl_' . md5( $bucket . '|' . (int) floor( time() / $window ) );
		$count = (int) get_transient( $key );
		if ( $count >= $limit ) {
			return false;
		}
		set_transient( $key, $count + 1, $window );
		return true;
	}

	/**
	 * Current rate counter (without incrementing).
	 *
	 * @param string $bucket Bucket.
	 * @param int    $window Window.
	 */
	public static function rate_count( string $bucket, int $window = 60 ): int {
		return (int) get_transient( 'wprat_rl_' . md5( $bucket . '|' . (int) floor( time() / $window ) ) );
	}

	/**
	 * Client IP from REMOTE_ADDR only (proxy headers are spoofable). Sites behind a
	 * trusted proxy can use the `wprat_client_ip` filter.
	 */
	public static function client_ip(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		/**
		 * Filter the detected client IP.
		 *
		 * @param string $ip IP.
		 */
		$ip = (string) apply_filters( 'wprat_client_ip', $ip );
		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}

	/**
	 * Keyed hash of an IP, for correlating repeated failures without storing the IP.
	 *
	 * @param string $ip IP.
	 */
	public static function ip_hash( string $ip ): string {
		return '' === $ip ? '' : hash_hmac( 'sha256', $ip, wp_salt( 'nonce' ) );
	}

	/**
	 * Anonymised IP for display (last octet / last 80 bits removed).
	 *
	 * @param string $ip IP.
	 */
	public static function ip_display( string $ip ): string {
		return '' === $ip ? '' : (string) wp_privacy_anonymize_ip( $ip );
	}

	/**
	 * Validate a URL that an administrator configured as a destination for outgoing
	 * notifications (webhooks, Slack, alert webhooks). Unlike the request tester it does
	 * not depend on the external testing policy, but private and internal addresses are
	 * always refused and HTTPS is required unless plain HTTP is allowed in Settings.
	 *
	 * @param string $url URL.
	 * @return array|WP_Error Same shape as validate_outbound_url().
	 */
	public static function validate_destination( string $url ) {
		$parts = wp_parse_url( trim( $url ) );
		if ( ! $parts || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return new WP_Error( 'wprat_invalid_url', __( 'Enter a full https:// URL.', 'wp-rest-api-toolkit' ) );
		}
		$scheme = strtolower( $parts['scheme'] );
		if ( 'https' !== $scheme && ! ( 'http' === $scheme && Settings::get( 'allow_http_external' ) ) ) {
			return new WP_Error( 'wprat_https_required', __( 'The destination must use HTTPS.', 'wp-rest-api-toolkit' ) );
		}
		if ( isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return new WP_Error( 'wprat_userinfo', __( 'Credentials inside the URL are not allowed.', 'wp-rest-api-toolkit' ) );
		}
		$host = strtolower( trim( rtrim( $parts['host'], '.' ), '[]' ) );
		if ( in_array( $host, self::BLOCKED_HOSTS, true ) || preg_match( '/\.(local|localhost|internal|intranet|lan|home|corp)$/', $host ) ) {
			return new WP_Error( 'wprat_blocked_host', __( 'This host points to an internal network and is blocked.', 'wp-rest-api-toolkit' ) );
		}
		$port = isset( $parts['port'] ) ? (int) $parts['port'] : ( 'https' === $scheme ? 443 : 80 );
		if ( ! in_array( $port, array( 80, 443, 8080, 8443 ), true ) ) {
			return new WP_Error( 'wprat_port', __( 'Only ports 80, 443, 8080 and 8443 are allowed.', 'wp-rest-api-toolkit' ) );
		}
		$ips = self::resolve( $host );
		if ( empty( $ips ) ) {
			return new WP_Error( 'wprat_dns', __( 'The hostname could not be resolved.', 'wp-rest-api-toolkit' ) );
		}
		foreach ( $ips as $ip ) {
			if ( ! self::is_public_ip( $ip ) ) {
				return new WP_Error( 'wprat_private_ip', __( 'The destination resolves to a private or reserved address and is blocked.', 'wp-rest-api-toolkit' ) );
			}
		}
		return array(
			'url'  => trim( $url ),
			'host' => $host,
			'ips'  => $ips,
			'own'  => false,
		);
	}

	/**
	 * Pin cURL to the validated IP (prevents DNS rebinding between check and use).
	 *
	 * @param array $validated Result of a validate_* call.
	 * @return callable|null Callback to pass to unpin_dns().
	 */
	public static function pin_dns( array $validated ): ?callable {
		if ( ! empty( $validated['own'] ) || empty( $validated['ips'] ) || ! defined( 'CURLOPT_RESOLVE' ) ) {
			return null;
		}
		$parts = wp_parse_url( $validated['url'] );
		$port  = $parts['port'] ?? ( 'https' === strtolower( (string) $parts['scheme'] ) ? 443 : 80 );
		$ip    = $validated['ips'][0];
		$entry = $validated['host'] . ':' . $port . ':' . ( false !== strpos( $ip, ':' ) ? '[' . $ip . ']' : $ip );
		$cb    = static function ( $handle ) use ( $entry ) {
			curl_setopt( $handle, CURLOPT_RESOLVE, array( $entry ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt
		};
		add_action( 'http_api_curl', $cb, 99 );
		return $cb;
	}

	/**
	 * Remove a DNS pin.
	 *
	 * @param callable|null $cb Callback from pin_dns().
	 */
	public static function unpin_dns( ?callable $cb ): void {
		if ( $cb ) {
			remove_action( 'http_api_curl', $cb, 99 );
		}
	}

	/**
	 * Send a JSON POST to an administrator-configured destination with SSRF protection,
	 * DNS pinning, no redirects, TLS verification and a short timeout.
	 *
	 * @param string $url     Destination.
	 * @param array  $payload Data to JSON-encode.
	 * @param array  $headers Extra headers.
	 * @return array{status:int,duration_ms:float,error:string,size:int}
	 */
	public static function post_json( string $url, array $payload, array $headers = array() ): array {
		$validated = self::validate_destination( $url );
		if ( is_wp_error( $validated ) ) {
			return array(
				'status'      => 0,
				'duration_ms' => 0.0,
				'error'       => $validated->get_error_message(),
				'size'        => 0,
			);
		}
		$body  = (string) wp_json_encode( $payload, JSON_UNESCAPED_SLASHES );
		$start = microtime( true );
		$pin   = self::pin_dns( $validated );
		$res   = wp_remote_post(
			$validated['url'],
			array(
				'headers'             => array_merge(
					array(
						'Content-Type' => 'application/json',
						'User-Agent'   => 'WP-REST-API-Toolkit/' . WPRAT_VERSION,
					),
					$headers
				),
				'body'                => $body,
				'timeout'             => 10,
				'redirection'         => 0,
				'sslverify'           => true,
				'limit_response_size' => 65536,
			)
		);
		self::unpin_dns( $pin );
		$ms = round( ( microtime( true ) - $start ) * 1000, 2 );
		if ( is_wp_error( $res ) ) {
			return array(
				'status'      => 0,
				'duration_ms' => $ms,
				'error'       => substr( $res->get_error_message(), 0, 255 ),
				'size'        => strlen( $body ),
			);
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		return array(
			'status'      => $code,
			'duration_ms' => $ms,
			'error'       => $code >= 400 ? 'HTTP ' . $code : '',
			'size'        => strlen( $body ),
		);
	}
}
