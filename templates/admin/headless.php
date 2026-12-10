<?php
/**
 * Headless & CORS screen.
 *
 * @package WPRAT
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wprat-grid wprat-grid--2">
	<section class="wprat-card">
		<header class="wprat-card__head"><h3><?php esc_html_e( 'CORS', 'wp-rest-api-toolkit' ); ?></h3></header>
		<p class="wprat-help"><?php esc_html_e( 'Allow your React, Next.js, Vue or mobile web app on another domain to call this site\'s REST API from the browser.', 'wp-rest-api-toolkit' ); ?></p>
		<div class="wprat-setting"><label class="wprat-switch"><input type="checkbox" id="wprat-cors-enabled"><span></span> <?php esc_html_e( 'Manage CORS headers', 'wp-rest-api-toolkit' ); ?></label></div>
		<div class="wprat-form-row">
			<label for="wprat-cors-origins"><?php esc_html_e( 'Allowed origins, one per line', 'wp-rest-api-toolkit' ); ?></label>
			<textarea id="wprat-cors-origins" class="wprat-input" rows="4" spellcheck="false" placeholder="https://app.example.com&#10;http://localhost:3000"></textarea>
		</div>
		<div class="wprat-form-row"><label for="wprat-cors-methods"><?php esc_html_e( 'Allowed methods', 'wp-rest-api-toolkit' ); ?></label><input id="wprat-cors-methods" class="wprat-input"></div>
		<div class="wprat-form-row"><label for="wprat-cors-headers"><?php esc_html_e( 'Allowed request headers', 'wp-rest-api-toolkit' ); ?></label><input id="wprat-cors-headers" class="wprat-input"></div>
		<div class="wprat-inline">
			<label class="wprat-check"><input type="checkbox" id="wprat-cors-creds"> <?php esc_html_e( 'Allow credentials (cookies)', 'wp-rest-api-toolkit' ); ?></label>
			<label><?php esc_html_e( 'Preflight cache (s)', 'wp-rest-api-toolkit' ); ?> <input type="number" id="wprat-cors-maxage" class="wprat-input wprat-input--xs" min="0" max="86400"></label>
		</div>
	</section>
	<section class="wprat-card">
		<header class="wprat-card__head"><h3><?php esc_html_e( 'CORS checker', 'wp-rest-api-toolkit' ); ?></h3></header>
		<p class="wprat-help"><?php esc_html_e( 'Explains whether a browser request from your app would be allowed — and exactly what to change if not.', 'wp-rest-api-toolkit' ); ?></p>
		<div class="wprat-form-row"><label for="wprat-cc-origin"><?php esc_html_e( 'Your app origin', 'wp-rest-api-toolkit' ); ?></label><input id="wprat-cc-origin" class="wprat-input" placeholder="https://app.example.com"></div>
		<div class="wprat-inline">
			<select id="wprat-cc-method" class="wprat-select"><option>GET</option><option>POST</option><option>PUT</option><option>PATCH</option><option>DELETE</option></select>
			<input id="wprat-cc-headers" class="wprat-input" placeholder="Authorization, Content-Type">
			<label class="wprat-check"><input type="checkbox" id="wprat-cc-creds"> <?php esc_html_e( 'with cookies', 'wp-rest-api-toolkit' ); ?></label>
			<button type="button" class="wprat-btn" id="wprat-cc-run"><?php esc_html_e( 'Check', 'wp-rest-api-toolkit' ); ?></button>
		</div>
		<div id="wprat-cc-result" class="wprat-mt"></div>
	</section>
</div>
<section class="wprat-card">
	<header class="wprat-card__head"><h3><?php esc_html_e( 'Content types in the REST API', 'wp-rest-api-toolkit' ); ?></h3></header>
	<p class="wprat-help"><?php esc_html_e( 'Expose custom post types and taxonomies that their plugin hides from the REST API, and choose their URL. Only published content is ever visible to visitors.', 'wp-rest-api-toolkit' ); ?></p>
	<div id="wprat-hl-types"></div>
</section>
<section class="wprat-card">
	<header class="wprat-card__head">
		<h3><?php esc_html_e( 'Custom fields in responses', 'wp-rest-api-toolkit' ); ?></h3>
		<span id="wprat-hl-acf"></span>
	</header>
	<p class="wprat-help"><?php esc_html_e( 'Add post meta fields to REST responses (read-only). Protected fields and anything that looks like a password, key or token can never be added.', 'wp-rest-api-toolkit' ); ?></p>
	<div id="wprat-hl-meta"></div>
</section>
<div class="wprat-savebar">
	<button type="button" class="wprat-btn wprat-btn--primary" id="wprat-hl-save"><?php esc_html_e( 'Save headless settings', 'wp-rest-api-toolkit' ); ?></button>
</div>
