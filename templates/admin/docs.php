<?php
/**
 * API documentation generator screen.
 *
 * @package WPRAT
 */

defined( 'ABSPATH' ) || exit;
?>
<section class="wprat-card">
	<header class="wprat-card__head">
		<div>
			<h3><?php esc_html_e( 'Browse & try', 'wp-rest-api-toolkit' ); ?></h3>
			<p class="wprat-help"><?php esc_html_e( 'Interactive reference of this site\'s API. Click an endpoint to see its parameters, then "Try it" to open it in the Request Tester.', 'wp-rest-api-toolkit' ); ?></p>
		</div>
		<input type="search" id="wprat-docs-search" class="wprat-input wprat-input--sm" placeholder="<?php esc_attr_e( 'Search endpoints…', 'wp-rest-api-toolkit' ); ?>" aria-label="<?php esc_attr_e( 'Search endpoints', 'wp-rest-api-toolkit' ); ?>">
	</header>
	<div id="wprat-docs-browse" class="wprat-docs-browse"></div>
</section>
<section class="wprat-card">
	<header class="wprat-card__head"><h3><?php esc_html_e( 'Share your API docs', 'wp-rest-api-toolkit' ); ?></h3></header>
	<label class="wprat-switch"><input type="checkbox" id="wprat-docs-public"><span></span> <?php esc_html_e( 'Publish the OpenAPI spec for developers', 'wp-rest-api-toolkit' ); ?></label>
	<p class="wprat-help">
		<?php
		/* translators: %s: URL. */
		printf( esc_html__( 'When on, anyone can download the spec at %s (it lists routes and parameters — the same information the public REST index already shows — never data or secrets). Off: only toolkit managers can.', 'wp-rest-api-toolkit' ), '<code>' . esc_html( rest_url( 'wprat/v1/openapi' ) ) . '</code>' );
		?>
	</p>
</section>
<section class="wprat-card">
	<header class="wprat-card__head">
		<div>
			<h3><?php esc_html_e( 'Generate API documentation', 'wp-rest-api-toolkit' ); ?></h3>
			<p class="wprat-help"><?php esc_html_e( 'Builds an OpenAPI 3.0 specification (import into Postman, Insomnia, Swagger UI) or a Markdown reference from the routes registered on this site.', 'wp-rest-api-toolkit' ); ?></p>
		</div>
	</header>
	<fieldset class="wprat-fieldset">
		<legend><?php esc_html_e( 'Namespaces', 'wp-rest-api-toolkit' ); ?></legend>
		<div class="wprat-chips" id="wprat-docs-ns" aria-busy="true"></div>
		<p class="wprat-help"><?php esc_html_e( 'Leave all unchecked to include every namespace.', 'wp-rest-api-toolkit' ); ?></p>
	</fieldset>
	<div class="wprat-actions">
		<button type="button" class="wprat-btn wprat-btn--primary" data-docs="openapi"><?php esc_html_e( 'Generate OpenAPI (JSON)', 'wp-rest-api-toolkit' ); ?></button>
		<button type="button" class="wprat-btn" data-docs="markdown"><?php esc_html_e( 'Generate Markdown', 'wp-rest-api-toolkit' ); ?></button>
	</div>
</section>
<section class="wprat-card" id="wprat-docs-output" hidden>
	<header class="wprat-card__head">
		<h3 id="wprat-docs-filename"></h3>
		<div class="wprat-inline">
			<button type="button" class="wprat-btn wprat-btn--sm" id="wprat-docs-copy"><?php esc_html_e( 'Copy', 'wp-rest-api-toolkit' ); ?></button>
			<button type="button" class="wprat-btn wprat-btn--sm wprat-btn--primary" id="wprat-docs-download"><?php esc_html_e( 'Download', 'wp-rest-api-toolkit' ); ?></button>
		</div>
	</header>
	<pre class="wprat-code wprat-code--tall"><code id="wprat-docs-preview"></code></pre>
</section>
