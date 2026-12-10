<?php
/**
 * Access Control & rate limits screen.
 *
 * @package WPRAT
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wprat-notice wprat-notice--info">
	<?php esc_html_e( 'Decide who may use which REST endpoints. Start in Preview mode: nothing is blocked, the toolkit only records what would have been blocked. Administrators are never blocked.', 'wp-rest-api-toolkit' ); ?>
</div>
<div class="wprat-grid wprat-grid--2">
	<section class="wprat-card">
		<header class="wprat-card__head"><h3><?php esc_html_e( 'Access control', 'wp-rest-api-toolkit' ); ?></h3><span id="wprat-ac-state"></span></header>
		<div class="wprat-setting">
			<label class="wprat-switch"><input type="checkbox" id="wprat-ac-enabled"><span></span> <?php esc_html_e( 'Enable access rules', 'wp-rest-api-toolkit' ); ?></label>
		</div>
		<div class="wprat-setting">
			<span class="wprat-label"><?php esc_html_e( 'Mode', 'wp-rest-api-toolkit' ); ?></span>
			<div class="wprat-segmented" role="radiogroup" aria-label="<?php esc_attr_e( 'Mode', 'wp-rest-api-toolkit' ); ?>">
				<button type="button" data-ac-mode="preview"><?php esc_html_e( 'Preview (log only)', 'wp-rest-api-toolkit' ); ?></button>
				<button type="button" data-ac-mode="enforce"><?php esc_html_e( 'Enforce (block)', 'wp-rest-api-toolkit' ); ?></button>
			</div>
		</div>
		<div class="wprat-setting">
			<label class="wprat-switch"><input type="checkbox" id="wprat-ac-hide-users"><span></span> <?php esc_html_e( 'Hide the user list from visitors (/wp/v2/users)', 'wp-rest-api-toolkit' ); ?></label>
		</div>
		<div class="wprat-setting">
			<label class="wprat-switch"><input type="checkbox" id="wprat-ac-require"><span></span> <?php esc_html_e( 'Require login for the whole REST API (except the allowlist)', 'wp-rest-api-toolkit' ); ?></label>
			<label for="wprat-ac-allow"><?php esc_html_e( 'Always public — route prefixes, one per line', 'wp-rest-api-toolkit' ); ?></label>
			<textarea id="wprat-ac-allow" class="wprat-input" rows="5" spellcheck="false"></textarea>
			<p class="wprat-help"><?php esc_html_e( 'Keep routes that forms, shops, embeds and login need in this list.', 'wp-rest-api-toolkit' ); ?></p>
		</div>
	</section>
	<section class="wprat-card">
		<header class="wprat-card__head"><h3><?php esc_html_e( 'Impact preview', 'wp-rest-api-toolkit' ); ?></h3><span class="wprat-muted"><?php esc_html_e( 'Visitor traffic, last 30 days', 'wp-rest-api-toolkit' ); ?></span></header>
		<div id="wprat-ac-impact"></div>
	</section>
</div>
<section class="wprat-card">
	<header class="wprat-card__head">
		<h3><?php esc_html_e( 'Endpoint rules', 'wp-rest-api-toolkit' ); ?></h3>
		<button type="button" class="wprat-btn wprat-btn--sm" id="wprat-ac-add">+ <?php esc_html_e( 'Add rule', 'wp-rest-api-toolkit' ); ?></button>
	</header>
	<p class="wprat-help"><?php esc_html_e( 'The most specific matching rule wins. Use a full route, a prefix ending in * (e.g. /wc/v3/*) or a route pattern copied from the Endpoint Explorer.', 'wp-rest-api-toolkit' ); ?></p>
	<div id="wprat-ac-rules"></div>
</section>
<section class="wprat-card">
	<header class="wprat-card__head">
		<h3><?php esc_html_e( 'Rate limits', 'wp-rest-api-toolkit' ); ?></h3>
		<button type="button" class="wprat-btn wprat-btn--sm" id="wprat-rl-add">+ <?php esc_html_e( 'Add limit', 'wp-rest-api-toolkit' ); ?></button>
	</header>
	<p class="wprat-help"><?php esc_html_e( 'Clients over the limit get HTTP 429 with a Retry-After header. Limits apply per IP address, per API key or per user. Administrators are not limited.', 'wp-rest-api-toolkit' ); ?></p>
	<div id="wprat-rl-rules"></div>
</section>
<div class="wprat-savebar">
	<button type="button" class="wprat-btn wprat-btn--primary" id="wprat-ac-save"><?php esc_html_e( 'Save access settings', 'wp-rest-api-toolkit' ); ?></button>
</div>
<section class="wprat-card">
	<header class="wprat-card__head"><h3><?php esc_html_e( 'Recent preview & block events', 'wp-rest-api-toolkit' ); ?></h3></header>
	<div id="wprat-ac-events"></div>
</section>
