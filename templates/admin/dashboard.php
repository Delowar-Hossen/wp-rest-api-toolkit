<?php
/**
 * Dashboard screen.
 *
 * @package WPRAT
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wprat-toolbar">
	<?php require WPRAT_DIR . 'templates/components/range-filter.php'; ?>
	<button type="button" class="wprat-btn wprat-btn--ghost" id="wprat-dash-refresh"><span class="dashicons dashicons-update" aria-hidden="true"></span> <?php esc_html_e( 'Refresh', 'wp-rest-api-toolkit' ); ?></button>
</div>

<div id="wprat-dash-empty" class="wprat-empty" hidden>
	<span class="wprat-empty__icon dashicons dashicons-chart-area" aria-hidden="true"></span>
	<h3><?php esc_html_e( 'No API traffic recorded yet', 'wp-rest-api-toolkit' ); ?></h3>
	<p><?php esc_html_e( 'Statistics appear as soon as REST API requests hit this site. Send your first request from the Request Tester.', 'wp-rest-api-toolkit' ); ?></p>
	<a class="wprat-btn wprat-btn--primary" href="<?php echo esc_url( admin_url( 'admin.php?page=wprat-tester' ) ); ?>"><?php esc_html_e( 'Open Request Tester', 'wp-rest-api-toolkit' ); ?></a>
</div>

<div id="wprat-dash-content">
	<div class="wprat-stats" id="wprat-dash-cards" aria-busy="true"></div>

	<div class="wprat-grid wprat-grid--2-1">
		<section class="wprat-card">
			<header class="wprat-card__head"><h3><?php esc_html_e( 'Request activity', 'wp-rest-api-toolkit' ); ?></h3><div class="wprat-legend" id="wprat-activity-legend"></div></header>
			<div class="wprat-chart" id="wprat-chart-activity"></div>
		</section>
		<section class="wprat-card">
			<header class="wprat-card__head"><h3><?php esc_html_e( 'Success vs failure', 'wp-rest-api-toolkit' ); ?></h3></header>
			<div class="wprat-chart wprat-chart--donut" id="wprat-chart-success"></div>
		</section>
	</div>

	<div class="wprat-grid wprat-grid--2">
		<section class="wprat-card">
			<header class="wprat-card__head"><h3><?php esc_html_e( 'Response time trend', 'wp-rest-api-toolkit' ); ?></h3><span class="wprat-muted"><?php esc_html_e( 'average ms', 'wp-rest-api-toolkit' ); ?></span></header>
			<div class="wprat-chart" id="wprat-chart-latency"></div>
		</section>
		<section class="wprat-card">
			<header class="wprat-card__head"><h3><?php esc_html_e( 'HTTP status distribution', 'wp-rest-api-toolkit' ); ?></h3></header>
			<div class="wprat-chart" id="wprat-chart-status"></div>
		</section>
	</div>

	<div class="wprat-grid wprat-grid--2">
		<section class="wprat-card">
			<header class="wprat-card__head"><h3><?php esc_html_e( 'Most used endpoints', 'wp-rest-api-toolkit' ); ?></h3></header>
			<div id="wprat-top-endpoints"></div>
		</section>
		<section class="wprat-card">
			<header class="wprat-card__head"><h3><?php esc_html_e( 'Recent errors', 'wp-rest-api-toolkit' ); ?></h3><a href="<?php echo esc_url( admin_url( 'admin.php?page=wprat-logs&status=errors' ) ); ?>"><?php esc_html_e( 'View all', 'wp-rest-api-toolkit' ); ?></a></header>
			<div id="wprat-recent-errors"></div>
		</section>
	</div>

	<section class="wprat-card">
		<header class="wprat-card__head"><h3><?php esc_html_e( 'Recent activity', 'wp-rest-api-toolkit' ); ?></h3><a href="<?php echo esc_url( admin_url( 'admin.php?page=wprat-logs' ) ); ?>"><?php esc_html_e( 'Open logs', 'wp-rest-api-toolkit' ); ?></a></header>
		<div id="wprat-recent-activity"></div>
	</section>
</div>
