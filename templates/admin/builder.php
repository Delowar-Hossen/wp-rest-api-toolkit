<?php
/**
 * No-code endpoint builder screen.
 *
 * @package WPRAT
 */

defined( 'ABSPATH' ) || exit;
?>
<section class="wprat-card">
	<header class="wprat-card__head">
		<h3><?php esc_html_e( 'Custom endpoints', 'wp-rest-api-toolkit' ); ?></h3>
		<button type="button" class="wprat-btn wprat-btn--primary wprat-btn--sm" id="wprat-eb-new">+ <?php esc_html_e( 'New endpoint', 'wp-rest-api-toolkit' ); ?></button>
	</header>
	<p class="wprat-help">
		<?php
		/* translators: %s: URL prefix. */
		printf( esc_html__( 'Create clean, read-only JSON endpoints without code at %s. Pick the content and exactly the fields you need — perfect for apps, widgets and other sites. Only published, non-password-protected content is returned.', 'wp-rest-api-toolkit' ), '<code>' . esc_html( rest_url( 'wprat-custom/v1/' ) ) . '…</code>' );
		?>
	</p>
	<div id="wprat-eb-list"></div>
</section>
