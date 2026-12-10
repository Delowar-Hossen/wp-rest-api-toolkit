<?php
/**
 * Authentication manager screen.
 *
 * @package WPRAT
 */

defined( 'ABSPATH' ) || exit;
?>
<section class="wprat-card">
	<header class="wprat-card__head"><h3><?php esc_html_e( 'Authentication status', 'wp-rest-api-toolkit' ); ?></h3></header>
	<ul class="wprat-checks" id="wprat-auth-status" aria-busy="true"></ul>
</section>

<section class="wprat-card">
	<header class="wprat-card__head">
		<div>
			<h3><?php esc_html_e( 'Toolkit API keys', 'wp-rest-api-toolkit' ); ?></h3>
			<p class="wprat-help"><?php esc_html_e( 'Keys act as the selected WordPress user, limited by scope and namespaces. Send as "Authorization: Bearer <key>" or "X-WPRAT-Key: <key>". Only a keyed hash is stored; the key is shown once.', 'wp-rest-api-toolkit' ); ?></p>
		</div>
		<button type="button" class="wprat-btn wprat-btn--primary" id="wprat-cred-new"><?php esc_html_e( 'New API key', 'wp-rest-api-toolkit' ); ?></button>
	</header>
	<div id="wprat-cred-table"></div>
</section>

<section class="wprat-card">
	<header class="wprat-card__head">
		<div>
			<h3><?php esc_html_e( 'Your Application Passwords', 'wp-rest-api-toolkit' ); ?></h3>
			<p class="wprat-help"><?php esc_html_e( 'Managed by WordPress core (the same list as on your profile page). Use HTTP Basic auth with your username and the application password.', 'wp-rest-api-toolkit' ); ?></p>
		</div>
		<button type="button" class="wprat-btn" id="wprat-apppw-new"><?php esc_html_e( 'New application password', 'wp-rest-api-toolkit' ); ?></button>
	</header>
	<div id="wprat-apppw"></div>
</section>

<section class="wprat-card" id="wprat-jwt">
	<header class="wprat-card__head">
		<div>
			<h3><?php esc_html_e( 'JWT authentication (for mobile and headless apps)', 'wp-rest-api-toolkit' ); ?></h3>
			<p class="wprat-help"><?php esc_html_e( 'Apps log in once with a username and password and receive a short-lived access token plus a refresh token. Tokens are signed with a secret stored on this site; refresh tokens are stored only as a hash and rotate on every use.', 'wp-rest-api-toolkit' ); ?></p>
		</div>
		<span id="wprat-jwt-state"></span>
	</header>
	<div class="wprat-grid wprat-grid--2">
		<div>
			<div class="wprat-setting"><label class="wprat-switch"><input type="checkbox" id="wprat-jwt-enabled"><span></span> <?php esc_html_e( 'Enable JWT endpoints', 'wp-rest-api-toolkit' ); ?></label></div>
			<div class="wprat-inline">
				<label><?php esc_html_e( 'Access token lifetime', 'wp-rest-api-toolkit' ); ?>
					<select id="wprat-jwt-access" class="wprat-select wprat-select--sm"><option value="900">15 min</option><option value="3600">1 hour</option><option value="14400">4 hours</option><option value="86400">1 day</option></select></label>
				<label><?php esc_html_e( 'Refresh token lifetime', 'wp-rest-api-toolkit' ); ?>
					<select id="wprat-jwt-refresh" class="wprat-select wprat-select--sm"><option value="86400">1 day</option><option value="604800">7 days</option><option value="2592000">30 days</option><option value="7776000">90 days</option></select></label>
			</div>
			<div class="wprat-actions wprat-mt">
				<button type="button" class="wprat-btn wprat-btn--primary" id="wprat-jwt-save"><?php esc_html_e( 'Save JWT settings', 'wp-rest-api-toolkit' ); ?></button>
				<button type="button" class="wprat-btn wprat-btn--danger-ghost" id="wprat-jwt-rotate"><?php esc_html_e( 'Rotate secret (log out all apps)', 'wp-rest-api-toolkit' ); ?></button>
			</div>
		</div>
		<div id="wprat-jwt-usage"></div>
	</div>
	<h4 class="wprat-mt"><?php esc_html_e( 'Active app sessions', 'wp-rest-api-toolkit' ); ?></h4>
	<div id="wprat-jwt-sessions"></div>
</section>

<section class="wprat-card">
	<header class="wprat-card__head"><h3><?php esc_html_e( 'Cookie authentication', 'wp-rest-api-toolkit' ); ?></h3></header>
	<p><?php esc_html_e( 'JavaScript running in wp-admin or on the front end can call the REST API as the logged-in user by sending the REST nonce:', 'wp-rest-api-toolkit' ); ?></p>
	<pre class="wprat-code"><code>fetch( wpApiSettings.root + 'wp/v2/posts', {
	headers: { 'X-WP-Nonce': wpApiSettings.nonce }
} );</code></pre>
	<p class="wprat-help"><?php esc_html_e( 'Enqueue the "wp-api" script (or create a nonce with wp_create_nonce( \'wp_rest\' )) to get these values. Without the nonce, WordPress treats cookie requests as anonymous to prevent CSRF.', 'wp-rest-api-toolkit' ); ?></p>
</section>
