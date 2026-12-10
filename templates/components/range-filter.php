<?php
/**
 * Date range filter (Today / 7 days / 30 days / Custom).
 *
 * @package WPRAT
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wprat-range" data-range-filter>
	<div class="wprat-segmented" role="group" aria-label="<?php esc_attr_e( 'Date range', 'wp-rest-api-toolkit' ); ?>">
		<button type="button" data-range="today"><?php esc_html_e( 'Today', 'wp-rest-api-toolkit' ); ?></button>
		<button type="button" data-range="7d"><?php esc_html_e( '7 days', 'wp-rest-api-toolkit' ); ?></button>
		<button type="button" data-range="30d"><?php esc_html_e( '30 days', 'wp-rest-api-toolkit' ); ?></button>
		<button type="button" data-range="custom"><?php esc_html_e( 'Custom', 'wp-rest-api-toolkit' ); ?></button>
	</div>
	<div class="wprat-range__custom" hidden>
		<label class="screen-reader-text" for="wprat-range-from"><?php esc_html_e( 'From', 'wp-rest-api-toolkit' ); ?></label>
		<input type="date" id="wprat-range-from" class="wprat-input wprat-input--sm" data-range-from>
		<span aria-hidden="true">–</span>
		<label class="screen-reader-text" for="wprat-range-to"><?php esc_html_e( 'To', 'wp-rest-api-toolkit' ); ?></label>
		<input type="date" id="wprat-range-to" class="wprat-input wprat-input--sm" data-range-to>
		<button type="button" class="wprat-btn wprat-btn--sm" data-range-apply><?php esc_html_e( 'Apply', 'wp-rest-api-toolkit' ); ?></button>
	</div>
	<span class="wprat-muted wprat-range__note"><?php esc_html_e( 'Times in UTC', 'wp-rest-api-toolkit' ); ?></span>
</div>
