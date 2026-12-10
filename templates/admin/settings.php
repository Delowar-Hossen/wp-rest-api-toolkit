<?php
/**
 * Settings screen.
 *
 * @package WPRAT
 */

defined( 'ABSPATH' ) || exit;

use WPRAT\Modules\Settings;

$wprat_s = Settings::all();
?>
<form id="wprat-settings-form" class="wprat-settings" novalidate>
	<section class="wprat-card">
		<header class="wprat-card__head"><h3><?php esc_html_e( 'Monitoring', 'wp-rest-api-toolkit' ); ?></h3></header>
		<div class="wprat-setting">
			<label class="wprat-switch"><input type="checkbox" name="logging_enabled" value="1" <?php checked( $wprat_s['logging_enabled'] ); ?>><span></span> <?php esc_html_e( 'API activity logging', 'wp-rest-api-toolkit' ); ?></label>
			<p class="wprat-help"><?php esc_html_e( 'Stores method, route, status, duration, size, user ID and error message for each REST request. No bodies, headers or credentials.', 'wp-rest-api-toolkit' ); ?></p>
		</div>
		<div class="wprat-setting">
			<label for="wprat-sample"><?php esc_html_e( 'Sample rate for successful requests (%)', 'wp-rest-api-toolkit' ); ?></label>
			<input id="wprat-sample" type="number" name="log_sample_rate" min="1" max="100" class="wprat-input wprat-input--xs" value="<?php echo esc_attr( $wprat_s['log_sample_rate'] ); ?>">
			<p class="wprat-help"><?php esc_html_e( 'Lower this on busy sites to reduce database writes. Errors (4xx/5xx) are always logged.', 'wp-rest-api-toolkit' ); ?></p>
		</div>
		<div class="wprat-setting">
			<label for="wprat-excluded"><?php esc_html_e( 'Excluded route prefixes (one per line)', 'wp-rest-api-toolkit' ); ?></label>
			<textarea id="wprat-excluded" name="excluded_routes" rows="3" class="wprat-input" placeholder="/wp/v2/block-renderer"><?php echo esc_textarea( $wprat_s['excluded_routes'] ); ?></textarea>
		</div>
		<div class="wprat-setting">
			<label class="wprat-switch"><input type="checkbox" name="inspection_enabled" value="1" <?php checked( $wprat_s['inspection_enabled'] ); ?>><span></span> <?php esc_html_e( 'Request inspection (redacted headers & parameters)', 'wp-rest-api-toolkit' ); ?></label>
		</div>
		<div class="wprat-setting">
			<label class="wprat-switch"><input type="checkbox" name="inspect_bodies" value="1" <?php checked( $wprat_s['inspect_bodies'] ); ?>><span></span> <?php esc_html_e( 'Capture request/response bodies during inspection', 'wp-rest-api-toolkit' ); ?></label>
			<label for="wprat-maxbody"><?php esc_html_e( 'Maximum stored body size (bytes)', 'wp-rest-api-toolkit' ); ?></label>
			<input id="wprat-maxbody" type="number" name="max_body_bytes" min="0" max="65536" class="wprat-input wprat-input--sm" value="<?php echo esc_attr( $wprat_s['max_body_bytes'] ); ?>">
		</div>
		<div class="wprat-setting">
			<label class="wprat-switch"><input type="checkbox" name="performance_enabled" value="1" <?php checked( $wprat_s['performance_enabled'] ); ?>><span></span> <?php esc_html_e( 'Performance monitoring (timings and payload size)', 'wp-rest-api-toolkit' ); ?></label>
			<label for="wprat-slow"><?php esc_html_e( 'Slow request threshold (ms)', 'wp-rest-api-toolkit' ); ?></label>
			<input id="wprat-slow" type="number" name="slow_threshold_ms" min="50" max="60000" class="wprat-input wprat-input--sm" value="<?php echo esc_attr( $wprat_s['slow_threshold_ms'] ); ?>">
		</div>
		<div class="wprat-setting">
			<label class="wprat-switch"><input type="checkbox" name="query_details" value="1" <?php checked( $wprat_s['query_details'] ); ?>><span></span> <?php esc_html_e( 'Query details (database queries and memory per request)', 'wp-rest-api-toolkit' ); ?></label>
			<p class="wprat-help"><?php esc_html_e( 'Helps find endpoints that run too many database queries. Adds a tiny overhead; turn it off when you are done investigating.', 'wp-rest-api-toolkit' ); ?></p>
		</div>
		<div class="wprat-setting">
			<label class="wprat-switch"><input type="checkbox" name="public_docs" value="1" <?php checked( $wprat_s['public_docs'] ); ?>><span></span> <?php esc_html_e( 'Publish the OpenAPI spec at /wp-json/wprat/v1/openapi', 'wp-rest-api-toolkit' ); ?></label>
		</div>
		<div class="wprat-setting">
			<label class="wprat-switch"><input type="checkbox" name="security_enabled" value="1" <?php checked( $wprat_s['security_enabled'] ); ?>><span></span> <?php esc_html_e( 'Security monitoring', 'wp-rest-api-toolkit' ); ?></label>
			<label for="wprat-failthr"><?php esc_html_e( 'Failed requests from one client before a "repeated failures" alert (per 15 minutes)', 'wp-rest-api-toolkit' ); ?></label>
			<input id="wprat-failthr" type="number" name="failed_auth_threshold" min="3" max="1000" class="wprat-input wprat-input--xs" value="<?php echo esc_attr( $wprat_s['failed_auth_threshold'] ); ?>">
		</div>
		<div class="wprat-setting">
			<label for="wprat-range-default"><?php esc_html_e( 'Default dashboard range', 'wp-rest-api-toolkit' ); ?></label>
			<select id="wprat-range-default" name="dashboard_range" class="wprat-select">
				<option value="today" <?php selected( $wprat_s['dashboard_range'], 'today' ); ?>><?php esc_html_e( 'Today', 'wp-rest-api-toolkit' ); ?></option>
				<option value="7d" <?php selected( $wprat_s['dashboard_range'], '7d' ); ?>><?php esc_html_e( 'Last 7 days', 'wp-rest-api-toolkit' ); ?></option>
				<option value="30d" <?php selected( $wprat_s['dashboard_range'], '30d' ); ?>><?php esc_html_e( 'Last 30 days', 'wp-rest-api-toolkit' ); ?></option>
			</select>
		</div>
	</section>

	<section class="wprat-card">
		<header class="wprat-card__head"><h3><?php esc_html_e( 'Retention & privacy', 'wp-rest-api-toolkit' ); ?></h3></header>
		<div class="wprat-setting">
			<label for="wprat-retention"><?php esc_html_e( 'Keep logs, inspections and security events for', 'wp-rest-api-toolkit' ); ?></label>
			<select id="wprat-retention" name="retention" class="wprat-select">
				<?php foreach ( array( '7', '15', '30', '60', '90' ) as $wprat_d ) : ?>
					<?php /* translators: %s: days. */ ?>
					<option value="<?php echo esc_attr( $wprat_d ); ?>" <?php selected( (string) $wprat_s['retention'], $wprat_d ); ?>><?php echo esc_html( sprintf( __( '%s days', 'wp-rest-api-toolkit' ), $wprat_d ) ); ?></option>
				<?php endforeach; ?>
				<option value="custom" <?php selected( $wprat_s['retention'], 'custom' ); ?>><?php esc_html_e( 'Custom', 'wp-rest-api-toolkit' ); ?></option>
			</select>
			<input type="number" name="retention_custom_days" min="1" max="3650" class="wprat-input wprat-input--xs" value="<?php echo esc_attr( $wprat_s['retention_custom_days'] ); ?>" aria-label="<?php esc_attr_e( 'Custom retention days', 'wp-rest-api-toolkit' ); ?>" data-show-if="retention=custom">
			<p class="wprat-help"><?php esc_html_e( 'Old records are deleted daily by WP-Cron.', 'wp-rest-api-toolkit' ); ?></p>
		</div>
		<div class="wprat-setting">
			<label for="wprat-redact"><?php esc_html_e( 'Redacted field names (one per line)', 'wp-rest-api-toolkit' ); ?></label>
			<textarea id="wprat-redact" name="redact_fields" rows="6" class="wprat-input wprat-code-input"><?php echo esc_textarea( $wprat_s['redact_fields'] ); ?></textarea>
			<p class="wprat-help"><?php esc_html_e( 'Any header, parameter or JSON key containing one of these words is masked. The built-in list can be extended but not reduced. Personal fields (email, phone, address, names) are always masked as well.', 'wp-rest-api-toolkit' ); ?></p>
		</div>
		<div class="wprat-setting">
			<label class="wprat-switch"><input type="checkbox" name="delete_data_on_uninstall" value="1" <?php checked( $wprat_s['delete_data_on_uninstall'] ); ?>><span></span> <?php esc_html_e( 'Delete all toolkit data when the plugin is uninstalled', 'wp-rest-api-toolkit' ); ?></label>
			<p class="wprat-help"><?php esc_html_e( 'Off by default. Deactivating never deletes data.', 'wp-rest-api-toolkit' ); ?></p>
		</div>
	</section>

	<section class="wprat-card">
		<header class="wprat-card__head"><h3><?php esc_html_e( 'Request tester & external APIs', 'wp-rest-api-toolkit' ); ?></h3></header>
		<div class="wprat-setting">
			<label for="wprat-policy"><?php esc_html_e( 'External API testing policy', 'wp-rest-api-toolkit' ); ?></label>
			<select id="wprat-policy" name="external_policy" class="wprat-select">
				<option value="disabled" <?php selected( $wprat_s['external_policy'], 'disabled' ); ?>><?php esc_html_e( 'Disabled — only this site (recommended)', 'wp-rest-api-toolkit' ); ?></option>
				<option value="allowlist" <?php selected( $wprat_s['external_policy'], 'allowlist' ); ?>><?php esc_html_e( 'Allowlisted hosts only', 'wp-rest-api-toolkit' ); ?></option>
				<option value="public" <?php selected( $wprat_s['external_policy'], 'public' ); ?>><?php esc_html_e( 'Any public host', 'wp-rest-api-toolkit' ); ?></option>
			</select>
			<p class="wprat-help"><?php esc_html_e( 'Private, loopback, link-local, CGNAT, reserved and cloud metadata addresses are always blocked, every redirect is re-validated, DNS is pinned and TLS certificates are always verified.', 'wp-rest-api-toolkit' ); ?></p>
		</div>
		<div class="wprat-setting" data-show-if="external_policy=allowlist">
			<label for="wprat-allow"><?php esc_html_e( 'Allowed hosts (one per line, *.example.com allowed)', 'wp-rest-api-toolkit' ); ?></label>
			<textarea id="wprat-allow" name="external_allowlist" rows="4" class="wprat-input wprat-code-input" placeholder="api.example.com"><?php echo esc_textarea( $wprat_s['external_allowlist'] ); ?></textarea>
		</div>
		<div class="wprat-setting">
			<label class="wprat-switch"><input type="checkbox" name="allow_http_external" value="1" <?php checked( $wprat_s['allow_http_external'] ); ?>><span></span> <?php esc_html_e( 'Allow plain HTTP for external hosts', 'wp-rest-api-toolkit' ); ?></label>
		</div>
		<div class="wprat-setting wprat-setting--inline">
			<label><?php esc_html_e( 'Timeout (s)', 'wp-rest-api-toolkit' ); ?> <input type="number" name="request_timeout" min="1" max="60" class="wprat-input wprat-input--xs" value="<?php echo esc_attr( $wprat_s['request_timeout'] ); ?>"></label>
			<label><?php esc_html_e( 'Max response (bytes)', 'wp-rest-api-toolkit' ); ?> <input type="number" name="max_response_bytes" min="1024" max="10485760" class="wprat-input wprat-input--sm" value="<?php echo esc_attr( $wprat_s['max_response_bytes'] ); ?>"></label>
			<label><?php esc_html_e( 'Tester requests / minute', 'wp-rest-api-toolkit' ); ?> <input type="number" name="tester_rate_limit" min="1" max="600" class="wprat-input wprat-input--xs" value="<?php echo esc_attr( $wprat_s['tester_rate_limit'] ); ?>"></label>
			<label><?php esc_html_e( 'Failed API key attempts / 15 min / IP', 'wp-rest-api-toolkit' ); ?> <input type="number" name="credential_rate_limit" min="3" max="1000" class="wprat-input wprat-input--xs" value="<?php echo esc_attr( $wprat_s['credential_rate_limit'] ); ?>"></label>
		</div>
	</section>

	<div class="wprat-sticky-actions">
		<button type="submit" class="wprat-btn wprat-btn--primary"><?php esc_html_e( 'Save settings', 'wp-rest-api-toolkit' ); ?></button>
		<button type="button" class="wprat-btn" id="wprat-settings-export"><?php esc_html_e( 'Export', 'wp-rest-api-toolkit' ); ?></button>
		<label class="wprat-btn" for="wprat-settings-import"><?php esc_html_e( 'Import', 'wp-rest-api-toolkit' ); ?></label>
		<input type="file" id="wprat-settings-import" accept="application/json,.json" class="screen-reader-text">
		<button type="button" class="wprat-btn wprat-btn--ghost" id="wprat-settings-reset"><?php esc_html_e( 'Reset to defaults', 'wp-rest-api-toolkit' ); ?></button>
	</div>
</form>

<section class="wprat-card">
	<header class="wprat-card__head"><h3><?php esc_html_e( 'Data cleanup', 'wp-rest-api-toolkit' ); ?></h3></header>
	<div class="wprat-actions">
		<button type="button" class="wprat-btn" data-cleanup="retention"><?php esc_html_e( 'Run retention cleanup now', 'wp-rest-api-toolkit' ); ?></button>
		<button type="button" class="wprat-btn wprat-btn--danger-ghost" data-cleanup="logs"><?php esc_html_e( 'Delete all logs', 'wp-rest-api-toolkit' ); ?></button>
		<button type="button" class="wprat-btn wprat-btn--danger-ghost" data-cleanup="inspections"><?php esc_html_e( 'Delete all inspections', 'wp-rest-api-toolkit' ); ?></button>
		<button type="button" class="wprat-btn wprat-btn--danger-ghost" data-cleanup="security"><?php esc_html_e( 'Delete security events', 'wp-rest-api-toolkit' ); ?></button>
		<button type="button" class="wprat-btn wprat-btn--danger-ghost" data-cleanup="saved"><?php esc_html_e( 'Delete all saved requests', 'wp-rest-api-toolkit' ); ?></button>
	</div>
	<?php $wprat_last = get_option( 'wprat_last_cleanup' ); ?>
	<?php if ( is_array( $wprat_last ) ) : ?>
		<?php /* translators: %s: date. */ ?>
		<p class="wprat-help"><?php echo esc_html( sprintf( __( 'Last automatic cleanup: %s', 'wp-rest-api-toolkit' ), wp_date( 'Y-m-d H:i', (int) $wprat_last['time'] ) ) ); ?></p>
	<?php endif; ?>
</section>
