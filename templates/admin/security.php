<?php
/**
 * Security monitor screen.
 *
 * @package WPRAT
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wprat-toolbar">
	<?php require WPRAT_DIR . 'templates/components/range-filter.php'; ?>
</div>
<p class="wprat-help"><?php esc_html_e( 'The security monitor only observes and recommends. It never disables REST endpoints or blocks requests.', 'wp-rest-api-toolkit' ); ?></p>
<div class="wprat-stats" id="wprat-sec-cards" aria-busy="true"></div>
<div class="wprat-grid wprat-grid--2">
	<section class="wprat-card">
		<header class="wprat-card__head"><h3><?php esc_html_e( 'Recommendations', 'wp-rest-api-toolkit' ); ?></h3></header>
		<ul class="wprat-checks" id="wprat-sec-recs"></ul>
	</section>
	<section class="wprat-card">
		<header class="wprat-card__head"><h3><?php esc_html_e( 'REST API exposure', 'wp-rest-api-toolkit' ); ?></h3></header>
		<div id="wprat-sec-exposure"></div>
	</section>
</div>
<div class="wprat-grid wprat-grid--2">
	<section class="wprat-card">
		<header class="wprat-card__head"><h3><?php esc_html_e( 'Events by type', 'wp-rest-api-toolkit' ); ?></h3></header>
		<div class="wprat-chart" id="wprat-sec-types"></div>
	</section>
	<section class="wprat-card">
		<header class="wprat-card__head"><h3><?php esc_html_e( 'Clients with most failures', 'wp-rest-api-toolkit' ); ?></h3><span class="wprat-muted"><?php esc_html_e( 'IPs are anonymised', 'wp-rest-api-toolkit' ); ?></span></header>
		<div id="wprat-sec-clients"></div>
	</section>
</div>
<section class="wprat-card">
	<header class="wprat-card__head">
		<h3><?php esc_html_e( 'Security events', 'wp-rest-api-toolkit' ); ?></h3>
		<div class="wprat-inline">
			<label class="screen-reader-text" for="wprat-sec-type"><?php esc_html_e( 'Event type', 'wp-rest-api-toolkit' ); ?></label>
			<select id="wprat-sec-type" class="wprat-select wprat-select--sm"><option value=""><?php esc_html_e( 'All events', 'wp-rest-api-toolkit' ); ?></option></select>
			<label class="screen-reader-text" for="wprat-sec-sev"><?php esc_html_e( 'Severity', 'wp-rest-api-toolkit' ); ?></label>
			<select id="wprat-sec-sev" class="wprat-select wprat-select--sm">
				<option value=""><?php esc_html_e( 'Any severity', 'wp-rest-api-toolkit' ); ?></option>
				<option value="info"><?php esc_html_e( 'Info', 'wp-rest-api-toolkit' ); ?></option>
				<option value="warning"><?php esc_html_e( 'Warning', 'wp-rest-api-toolkit' ); ?></option>
				<option value="critical"><?php esc_html_e( 'Critical', 'wp-rest-api-toolkit' ); ?></option>
			</select>
		</div>
	</header>
	<div id="wprat-sec-events"></div>
</section>
