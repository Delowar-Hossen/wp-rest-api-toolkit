<?php
/**
 * Outgoing webhooks screen.
 *
 * @package WPRAT
 */

defined( 'ABSPATH' ) || exit;
?>
<section class="wprat-card">
	<header class="wprat-card__head">
		<h3><?php esc_html_e( 'Outgoing webhooks', 'wp-rest-api-toolkit' ); ?></h3>
		<button type="button" class="wprat-btn wprat-btn--primary wprat-btn--sm" id="wprat-wh-new">+ <?php esc_html_e( 'New webhook', 'wp-rest-api-toolkit' ); ?></button>
	</header>
	<p class="wprat-help"><?php esc_html_e( 'Tell other apps (Zapier, Make, n8n, your own server) when something happens on this site. Deliveries are sent in the background, signed with a secret (X-WPRAT-Signature: sha256=…) and retried once on failure. Only public HTTPS addresses are allowed.', 'wp-rest-api-toolkit' ); ?></p>
	<div id="wprat-wh-list"></div>
</section>
