<?php
/**
 * AI Abilities screen (WordPress Abilities API + MCP).
 *
 * @package WPRAT
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wprat-stats" id="wprat-ab-cards" aria-busy="true"></div>
<section class="wprat-card">
	<header class="wprat-card__head">
		<h3><?php esc_html_e( 'Registered abilities', 'wp-rest-api-toolkit' ); ?></h3>
		<input type="search" id="wprat-ab-search" class="wprat-input wprat-input--sm" placeholder="<?php esc_attr_e( 'Filter abilities…', 'wp-rest-api-toolkit' ); ?>" aria-label="<?php esc_attr_e( 'Filter abilities', 'wp-rest-api-toolkit' ); ?>">
	</header>
	<p class="wprat-help"><?php esc_html_e( 'Abilities are actions that plugins make available to AI assistants and automation tools (WordPress 6.9+). See which ones exist, which AI agents can reach through MCP, and try them yourself.', 'wp-rest-api-toolkit' ); ?></p>
	<div id="wprat-ab-list"></div>
</section>
<section class="wprat-card">
	<header class="wprat-card__head"><h3><?php esc_html_e( 'MCP server endpoints', 'wp-rest-api-toolkit' ); ?></h3></header>
	<div id="wprat-ab-mcp"></div>
</section>
