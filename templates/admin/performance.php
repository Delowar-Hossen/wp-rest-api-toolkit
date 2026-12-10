<?php
/**
 * Performance screen.
 *
 * @package WPRAT
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wprat-toolbar">
	<?php require WPRAT_DIR . 'templates/components/range-filter.php'; ?>
</div>
<p class="wprat-help"><?php esc_html_e( 'Durations measure REST dispatch time inside WordPress (routing, permission check and callback) and the JSON payload size. Turn on "Query details" in Settings to also record database queries and memory per request.', 'wp-rest-api-toolkit' ); ?></p>
<div id="wprat-perf-disabled" class="wprat-notice wprat-notice--warning" hidden><?php esc_html_e( 'Performance monitoring is disabled in Settings, so new requests are logged without timings.', 'wp-rest-api-toolkit' ); ?></div>
<div class="wprat-stats" id="wprat-perf-cards" aria-busy="true"></div>
<section class="wprat-card">
	<header class="wprat-card__head"><h3><?php esc_html_e( 'Response time trend', 'wp-rest-api-toolkit' ); ?></h3><div class="wprat-legend" id="wprat-perf-legend"></div></header>
	<div class="wprat-chart" id="wprat-perf-trend"></div>
</section>
<div class="wprat-grid wprat-grid--2">
	<section class="wprat-card">
		<header class="wprat-card__head"><h3><?php esc_html_e( 'Slowest requests', 'wp-rest-api-toolkit' ); ?></h3><span class="wprat-muted" id="wprat-perf-threshold"></span></header>
		<div id="wprat-perf-slowest"></div>
	</section>
	<section class="wprat-card">
		<header class="wprat-card__head"><h3><?php esc_html_e( 'Frequently failing endpoints', 'wp-rest-api-toolkit' ); ?></h3></header>
		<div id="wprat-perf-failing"></div>
	</section>
</div>
<section class="wprat-card">
	<header class="wprat-card__head"><h3><?php esc_html_e( 'Endpoint performance', 'wp-rest-api-toolkit' ); ?></h3></header>
	<div id="wprat-perf-endpoints"></div>
</section>
<section class="wprat-card" id="wprat-cache">
	<header class="wprat-card__head">
		<div>
			<h3><?php esc_html_e( 'Response cache', 'wp-rest-api-toolkit' ); ?></h3>
			<p class="wprat-help"><?php esc_html_e( 'Serve repeated public GET requests from cache to make your API faster. Only anonymous requests without credentials are cached, so private data is never stored. The cache clears automatically when content changes.', 'wp-rest-api-toolkit' ); ?></p>
		</div>
		<span id="wprat-cache-state"></span>
	</header>
	<div class="wprat-stats" id="wprat-cache-stats"></div>
	<div class="wprat-grid wprat-grid--2">
		<div>
			<div class="wprat-setting"><label class="wprat-switch"><input type="checkbox" id="wprat-cache-enabled"><span></span> <?php esc_html_e( 'Enable response cache', 'wp-rest-api-toolkit' ); ?></label></div>
			<div class="wprat-form-row"><label for="wprat-cache-ttl"><?php esc_html_e( 'Default cache time (seconds)', 'wp-rest-api-toolkit' ); ?></label><input type="number" id="wprat-cache-ttl" class="wprat-input wprat-input--sm" min="10" max="604800"></div>
			<div class="wprat-form-row"><label for="wprat-cache-exclude"><?php esc_html_e( 'Never cache these route prefixes', 'wp-rest-api-toolkit' ); ?></label><textarea id="wprat-cache-exclude" class="wprat-input" rows="5" spellcheck="false"></textarea></div>
		</div>
		<div>
			<label><?php esc_html_e( 'Per-route cache time (0 = do not cache)', 'wp-rest-api-toolkit' ); ?></label>
			<div id="wprat-cache-rules"></div>
			<button type="button" class="wprat-btn wprat-btn--sm" id="wprat-cache-add">+ <?php esc_html_e( 'Add route', 'wp-rest-api-toolkit' ); ?></button>
		</div>
	</div>
	<div class="wprat-actions wprat-mt">
		<button type="button" class="wprat-btn wprat-btn--primary" id="wprat-cache-save"><?php esc_html_e( 'Save cache settings', 'wp-rest-api-toolkit' ); ?></button>
		<button type="button" class="wprat-btn" id="wprat-cache-flush"><?php esc_html_e( 'Clear cache now', 'wp-rest-api-toolkit' ); ?></button>
	</div>
</section>
