<?php
/**
 * API change detector screen.
 *
 * @package WPRAT
 */

defined( 'ABSPATH' ) || exit;
?>
<section class="wprat-card">
	<header class="wprat-card__head">
		<h3><?php esc_html_e( 'API changelog', 'wp-rest-api-toolkit' ); ?></h3>
		<button type="button" class="wprat-btn wprat-btn--sm" id="wprat-ch-snap"><?php esc_html_e( 'Check now', 'wp-rest-api-toolkit' ); ?></button>
	</header>
	<p class="wprat-help"><?php esc_html_e( 'The toolkit takes a snapshot of every REST route after plugin, theme and core updates and once a day. When routes, methods or parameters are added or removed you see it here — and get an alert if something your apps use disappears.', 'wp-rest-api-toolkit' ); ?></p>
	<div id="wprat-ch-list"></div>
</section>
