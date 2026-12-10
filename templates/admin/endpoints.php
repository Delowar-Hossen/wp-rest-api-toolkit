<?php
/**
 * Endpoint explorer screen.
 *
 * @package WPRAT
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wprat-toolbar">
	<div class="wprat-search">
		<span class="dashicons dashicons-search" aria-hidden="true"></span>
		<label class="screen-reader-text" for="wprat-ep-search"><?php esc_html_e( 'Search endpoints', 'wp-rest-api-toolkit' ); ?></label>
		<input type="search" id="wprat-ep-search" class="wprat-input" placeholder="<?php esc_attr_e( 'Search routes, arguments…', 'wp-rest-api-toolkit' ); ?>">
	</div>
	<label class="screen-reader-text" for="wprat-ep-ns"><?php esc_html_e( 'Namespace', 'wp-rest-api-toolkit' ); ?></label>
	<select id="wprat-ep-ns" class="wprat-select"><option value=""><?php esc_html_e( 'All namespaces', 'wp-rest-api-toolkit' ); ?></option></select>
	<label class="screen-reader-text" for="wprat-ep-method"><?php esc_html_e( 'Method', 'wp-rest-api-toolkit' ); ?></label>
	<select id="wprat-ep-method" class="wprat-select">
		<option value=""><?php esc_html_e( 'All methods', 'wp-rest-api-toolkit' ); ?></option>
		<option>GET</option><option>POST</option><option>PUT</option><option>PATCH</option><option>DELETE</option>
	</select>
	<label class="screen-reader-text" for="wprat-ep-tested"><?php esc_html_e( 'Observed', 'wp-rest-api-toolkit' ); ?></label>
	<select id="wprat-ep-tested" class="wprat-select">
		<option value=""><?php esc_html_e( 'Registered + observed', 'wp-rest-api-toolkit' ); ?></option>
		<option value="observed"><?php esc_html_e( 'Observed in logs', 'wp-rest-api-toolkit' ); ?></option>
		<option value="never"><?php esc_html_e( 'Never observed', 'wp-rest-api-toolkit' ); ?></option>
	</select>
	<button type="button" class="wprat-btn wprat-btn--ghost" id="wprat-ep-refresh"><span class="dashicons dashicons-update" aria-hidden="true"></span> <?php esc_html_e( 'Refresh', 'wp-rest-api-toolkit' ); ?></button>
</div>
<p class="wprat-help">
	<?php esc_html_e( '"Registered" routes come from WordPress route registration. "Observed" means the route appears in the activity log (last 30 days). Authentication is described from the permission callback, which is never executed here.', 'wp-rest-api-toolkit' ); ?>
</p>
<div class="wprat-summary" id="wprat-ep-summary"></div>
<div class="wprat-split">
	<section class="wprat-card wprat-split__list"><div id="wprat-ep-list" class="wprat-endpoint-list" aria-busy="true"></div></section>
	<section class="wprat-card wprat-split__detail" id="wprat-ep-detail">
		<div class="wprat-empty wprat-empty--compact"><p><?php esc_html_e( 'Select a route to see its methods, arguments and permission details.', 'wp-rest-api-toolkit' ); ?></p></div>
	</section>
</div>
