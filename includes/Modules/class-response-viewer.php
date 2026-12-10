<?php
/**
 * Response viewer: shared status explanations used by the JS viewer component
 * in the tester, logs, inspector and history screens.
 *
 * @package WPRAT
 */

namespace WPRAT\Modules;

defined( 'ABSPATH' ) || exit;

/**
 * Response viewer.
 */
final class Response_Viewer {

	/**
	 * Meaningful explanations for common status codes.
	 */
	public static function messages(): array {
		return array(
			200 => __( 'OK — the request succeeded.', 'wp-rest-api-toolkit' ),
			201 => __( 'Created — a new resource was created.', 'wp-rest-api-toolkit' ),
			204 => __( 'No Content — success, and the server returned no body.', 'wp-rest-api-toolkit' ),
			301 => __( 'Moved Permanently — the resource has a new URL (see the Location header).', 'wp-rest-api-toolkit' ),
			302 => __( 'Found — temporary redirect (see the Location header).', 'wp-rest-api-toolkit' ),
			304 => __( 'Not Modified — the cached copy is still valid.', 'wp-rest-api-toolkit' ),
			400 => __( 'Bad Request — a parameter is missing or invalid. Check the error message and the route\'s arguments in the Endpoint Explorer.', 'wp-rest-api-toolkit' ),
			401 => __( 'Unauthorized — you are not authenticated. Check the credentials, or that the Authorization header reaches WordPress.', 'wp-rest-api-toolkit' ),
			403 => __( 'Forbidden — you are authenticated but not allowed to do this (missing capability, read-only key, or missing X-WP-Nonce for cookie auth).', 'wp-rest-api-toolkit' ),
			404 => __( 'Not Found — the route or the resource does not exist. "rest_no_route" means the URL/method combination is not registered.', 'wp-rest-api-toolkit' ),
			405 => __( 'Method Not Allowed — the route exists but not for this HTTP method.', 'wp-rest-api-toolkit' ),
			409 => __( 'Conflict — the request conflicts with the current state of the resource.', 'wp-rest-api-toolkit' ),
			413 => __( 'Payload Too Large — the server rejected the request body size.', 'wp-rest-api-toolkit' ),
			422 => __( 'Unprocessable Entity — the data is well-formed but failed validation.', 'wp-rest-api-toolkit' ),
			429 => __( 'Too Many Requests — a rate limit was hit. Wait before retrying (see Retry-After).', 'wp-rest-api-toolkit' ),
			500 => __( 'Internal Server Error — the server hit an error. Check the PHP error log (WP_DEBUG_LOG).', 'wp-rest-api-toolkit' ),
			502 => __( 'Bad Gateway — an upstream server returned an invalid response.', 'wp-rest-api-toolkit' ),
			503 => __( 'Service Unavailable — the server is overloaded or in maintenance mode.', 'wp-rest-api-toolkit' ),
			504 => __( 'Gateway Timeout — an upstream server did not respond in time.', 'wp-rest-api-toolkit' ),
		);
	}
}
