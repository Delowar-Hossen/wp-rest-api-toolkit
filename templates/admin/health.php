<?php
/**
 * API Health Score screen.
 *
 * @package WPRAT
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wprat-grid wprat-grid--health">
	<section class="wprat-card wprat-score-card">
		<div class="wprat-score" id="wprat-health-score" aria-live="polite"><span class="wprat-spinner"></span></div>
		<p class="wprat-help" id="wprat-health-when"></p>
		<div class="wprat-actions">
			<button type="button" class="wprat-btn wprat-btn--primary" id="wprat-health-rescan"><?php esc_html_e( 'Scan again', 'wp-rest-api-toolkit' ); ?></button>
			<button type="button" class="wprat-btn" id="wprat-health-wizard"><?php esc_html_e( 'Setup wizard', 'wp-rest-api-toolkit' ); ?></button>
		</div>
	</section>
	<section class="wprat-card">
		<header class="wprat-card__head">
			<h3><?php esc_html_e( 'Checks', 'wp-rest-api-toolkit' ); ?></h3>
			<span class="wprat-muted"><?php esc_html_e( 'One-click fixes never block administrators.', 'wp-rest-api-toolkit' ); ?></span>
		</header>
		<ul class="wprat-health-list" id="wprat-health-checks"></ul>
	</section>
</div>
