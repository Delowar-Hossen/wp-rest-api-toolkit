<?php
/**
 * Alerts screen.
 *
 * @package WPRAT
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wprat-grid wprat-grid--2">
	<section class="wprat-card">
		<header class="wprat-card__head"><h3><?php esc_html_e( 'Where to send alerts', 'wp-rest-api-toolkit' ); ?></h3></header>
		<div class="wprat-form-row"><label for="wprat-al-emails"><?php esc_html_e( 'Email addresses (comma separated)', 'wp-rest-api-toolkit' ); ?></label><input id="wprat-al-emails" class="wprat-input" type="text"></div>
		<div class="wprat-form-row"><label for="wprat-al-slack"><?php esc_html_e( 'Slack incoming webhook URL', 'wp-rest-api-toolkit' ); ?></label><input id="wprat-al-slack" class="wprat-input" type="url" placeholder="https://hooks.slack.com/services/…"></div>
		<div class="wprat-form-row"><label for="wprat-al-webhook"><?php esc_html_e( 'Other webhook URL (Discord, Teams, Zapier…)', 'wp-rest-api-toolkit' ); ?></label><input id="wprat-al-webhook" class="wprat-input" type="url" placeholder="https://"></div>
		<div class="wprat-form-row"><label for="wprat-al-cool"><?php esc_html_e( 'Wait between repeated alerts of the same kind (minutes)', 'wp-rest-api-toolkit' ); ?></label><input id="wprat-al-cool" class="wprat-input wprat-input--xs" type="number" min="5" max="1440"></div>
		<button type="button" class="wprat-btn wprat-btn--sm" id="wprat-al-test"><?php esc_html_e( 'Send a test alert', 'wp-rest-api-toolkit' ); ?></button>
	</section>
	<section class="wprat-card">
		<header class="wprat-card__head"><h3><?php esc_html_e( 'What to alert about', 'wp-rest-api-toolkit' ); ?></h3></header>
		<div id="wprat-al-rules"></div>
		<div class="wprat-setting wprat-mt">
			<label class="wprat-switch"><input type="checkbox" id="wprat-al-weekly"><span></span> <?php esc_html_e( 'Weekly API report by email', 'wp-rest-api-toolkit' ); ?></label>
			<button type="button" class="wprat-link-btn" id="wprat-al-preview"><?php esc_html_e( 'Preview this week\'s report', 'wp-rest-api-toolkit' ); ?></button>
		</div>
	</section>
</div>
<div class="wprat-savebar">
	<button type="button" class="wprat-btn wprat-btn--primary" id="wprat-al-save"><?php esc_html_e( 'Save alert settings', 'wp-rest-api-toolkit' ); ?></button>
</div>
