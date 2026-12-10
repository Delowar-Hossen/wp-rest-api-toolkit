<?php
/**
 * Request inspector screen.
 *
 * @package WPRAT
 */

defined( 'ABSPATH' ) || exit;
?>
<section class="wprat-card wprat-callout">
	<div class="wprat-callout__body">
		<h3><?php esc_html_e( 'Request inspection is opt-in', 'wp-rest-api-toolkit' ); ?></h3>
		<p><?php esc_html_e( 'When enabled, each REST request stores: method, route, status, duration, response size, user ID, anonymised IP, user agent, request headers, query parameters, response headers and error details. Authorization headers, cookies, passwords, tokens, keys, nonces and common personal fields (email, phone, address, names) are replaced with [REDACTED].', 'wp-rest-api-toolkit' ); ?></p>
		<p><?php esc_html_e( 'Request and response bodies are only stored if you also enable body capture — they are redacted and truncated to the size set in Settings.', 'wp-rest-api-toolkit' ); ?></p>
	</div>
	<div class="wprat-callout__controls">
		<label class="wprat-switch"><input type="checkbox" id="wprat-insp-enabled"><span></span> <?php esc_html_e( 'Inspect REST requests', 'wp-rest-api-toolkit' ); ?></label>
		<label class="wprat-switch"><input type="checkbox" id="wprat-insp-bodies"><span></span> <?php esc_html_e( 'Also capture bodies', 'wp-rest-api-toolkit' ); ?></label>
	</div>
</section>

<div class="wprat-toolbar">
	<div class="wprat-search">
		<span class="dashicons dashicons-search" aria-hidden="true"></span>
		<label class="screen-reader-text" for="wprat-insp-search"><?php esc_html_e( 'Search', 'wp-rest-api-toolkit' ); ?></label>
		<input type="search" id="wprat-insp-search" class="wprat-input" placeholder="<?php esc_attr_e( 'Route or request ID…', 'wp-rest-api-toolkit' ); ?>">
	</div>
	<label class="screen-reader-text" for="wprat-insp-status"><?php esc_html_e( 'Status', 'wp-rest-api-toolkit' ); ?></label>
	<select id="wprat-insp-status" class="wprat-select">
		<option value=""><?php esc_html_e( 'Any status', 'wp-rest-api-toolkit' ); ?></option>
		<option value="2xx">2xx</option><option value="3xx">3xx</option><option value="4xx">4xx</option><option value="5xx">5xx</option>
	</select>
	<button type="button" class="wprat-btn wprat-btn--ghost" id="wprat-insp-refresh"><span class="dashicons dashicons-update" aria-hidden="true"></span> <?php esc_html_e( 'Refresh', 'wp-rest-api-toolkit' ); ?></button>
	<button type="button" class="wprat-btn wprat-btn--danger-ghost" id="wprat-insp-clear"><?php esc_html_e( 'Delete all', 'wp-rest-api-toolkit' ); ?></button>
</div>
<section class="wprat-card"><div id="wprat-insp-table"></div></section>
