<?php
/**
 * Shared layout: closing markup, toast region and modal root.
 *
 * @package WPRAT
 */

defined( 'ABSPATH' ) || exit;
?>
		</main>
	</div>
	<div class="wprat-toasts" id="wprat-toasts" role="status" aria-live="polite"></div>
	<div class="wprat-modal" id="wprat-modal" hidden>
		<div class="wprat-modal__backdrop" data-close></div>
		<div class="wprat-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="wprat-modal-title">
			<header class="wprat-modal__head">
				<h3 id="wprat-modal-title"></h3>
				<button type="button" class="wprat-icon-btn" data-close aria-label="<?php esc_attr_e( 'Close', 'wp-rest-api-toolkit' ); ?>">×</button>
			</header>
			<div class="wprat-modal__body"></div>
			<footer class="wprat-modal__foot"></footer>
		</div>
	</div>
</div>
