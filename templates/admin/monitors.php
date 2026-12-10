<?php
/**
 * Uptime monitors screen.
 *
 * @package WPRAT
 */

defined( 'ABSPATH' ) || exit;
?>
<div id="wprat-mon-notices"></div>
<div class="wprat-stats" id="wprat-mon-cards" aria-busy="true"></div>
<section class="wprat-card">
	<header class="wprat-card__head">
		<h3><?php esc_html_e( 'Monitors', 'wp-rest-api-toolkit' ); ?></h3>
		<button type="button" class="wprat-btn wprat-btn--primary wprat-btn--sm" id="wprat-mon-new">+ <?php esc_html_e( 'New monitor', 'wp-rest-api-toolkit' ); ?></button>
	</header>
	<p class="wprat-help"><?php esc_html_e( 'Checks an endpoint every few minutes and alerts you when it goes down, gets slow or returns the wrong data. Works for this site and for external APIs allowed in Settings.', 'wp-rest-api-toolkit' ); ?></p>
	<div id="wprat-mon-list"></div>
</section>
