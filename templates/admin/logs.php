<?php
/**
 * Activity logs screen.
 *
 * @package WPRAT
 */

defined( 'ABSPATH' ) || exit;
?>
<form class="wprat-filters wprat-card" id="wprat-log-filters">
	<div class="wprat-search">
		<span class="dashicons dashicons-search" aria-hidden="true"></span>
		<label class="screen-reader-text" for="wprat-log-search"><?php esc_html_e( 'Search logs', 'wp-rest-api-toolkit' ); ?></label>
		<input type="search" name="search" id="wprat-log-search" class="wprat-input" placeholder="<?php esc_attr_e( 'Route, error or request ID…', 'wp-rest-api-toolkit' ); ?>">
	</div>
	<label><span class="screen-reader-text"><?php esc_html_e( 'Method', 'wp-rest-api-toolkit' ); ?></span>
		<select name="method" class="wprat-select"><option value=""><?php esc_html_e( 'Any method', 'wp-rest-api-toolkit' ); ?></option><option>GET</option><option>POST</option><option>PUT</option><option>PATCH</option><option>DELETE</option></select>
	</label>
	<label><span class="screen-reader-text"><?php esc_html_e( 'Status', 'wp-rest-api-toolkit' ); ?></span>
		<select name="status" class="wprat-select">
			<option value=""><?php esc_html_e( 'Any status', 'wp-rest-api-toolkit' ); ?></option>
			<option value="errors"><?php esc_html_e( 'Errors (4xx + 5xx)', 'wp-rest-api-toolkit' ); ?></option>
			<option value="2xx">2xx</option><option value="3xx">3xx</option><option value="4xx">4xx</option><option value="5xx">5xx</option>
			<option value="401">401</option><option value="403">403</option><option value="404">404</option><option value="500">500</option>
		</select>
	</label>
	<label><span class="screen-reader-text"><?php esc_html_e( 'Source', 'wp-rest-api-toolkit' ); ?></span>
		<select name="source" class="wprat-select"><option value=""><?php esc_html_e( 'Any source', 'wp-rest-api-toolkit' ); ?></option><option value="rest"><?php esc_html_e( 'Live traffic', 'wp-rest-api-toolkit' ); ?></option><option value="tester"><?php esc_html_e( 'Request tester', 'wp-rest-api-toolkit' ); ?></option></select>
	</label>
	<input type="text" name="route" class="wprat-input" placeholder="<?php esc_attr_e( 'Endpoint prefix, e.g. /wp/v2/posts', 'wp-rest-api-toolkit' ); ?>" aria-label="<?php esc_attr_e( 'Endpoint', 'wp-rest-api-toolkit' ); ?>">
	<input type="number" name="user_id" min="0" class="wprat-input wprat-input--xs" placeholder="<?php esc_attr_e( 'User ID', 'wp-rest-api-toolkit' ); ?>" aria-label="<?php esc_attr_e( 'User ID', 'wp-rest-api-toolkit' ); ?>">
	<label class="wprat-inline"><?php esc_html_e( 'From', 'wp-rest-api-toolkit' ); ?> <input type="date" name="from" class="wprat-input wprat-input--sm"></label>
	<label class="wprat-inline"><?php esc_html_e( 'To', 'wp-rest-api-toolkit' ); ?> <input type="date" name="to" class="wprat-input wprat-input--sm"></label>
	<label class="wprat-check"><input type="checkbox" name="slow" value="1"> <?php esc_html_e( 'Slow only', 'wp-rest-api-toolkit' ); ?></label>
	<button type="submit" class="wprat-btn wprat-btn--primary"><?php esc_html_e( 'Filter', 'wp-rest-api-toolkit' ); ?></button>
	<button type="reset" class="wprat-btn wprat-btn--ghost"><?php esc_html_e( 'Reset', 'wp-rest-api-toolkit' ); ?></button>
</form>

<div class="wprat-toolbar">
	<div class="wprat-bulk">
		<button type="button" class="wprat-btn wprat-btn--danger-ghost" id="wprat-log-bulk-delete" disabled><?php esc_html_e( 'Delete selected', 'wp-rest-api-toolkit' ); ?></button>
		<button type="button" class="wprat-btn wprat-btn--danger-ghost" id="wprat-log-delete-filtered"><?php esc_html_e( 'Delete all matching', 'wp-rest-api-toolkit' ); ?></button>
	</div>
	<div class="wprat-toolbar__end">
		<a class="wprat-btn" id="wprat-export-csv" href="#"><span class="dashicons dashicons-download" aria-hidden="true"></span> CSV</a>
		<a class="wprat-btn" id="wprat-export-json" href="#"><span class="dashicons dashicons-download" aria-hidden="true"></span> JSON</a>
	</div>
</div>
<section class="wprat-card"><div id="wprat-log-table" aria-busy="true"></div></section>
