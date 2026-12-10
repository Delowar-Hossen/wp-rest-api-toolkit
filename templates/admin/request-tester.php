<?php
/**
 * Request tester screen.
 *
 * @package WPRAT
 */

defined( 'ABSPATH' ) || exit;
$wprat_policy = \WPRAT\Modules\Settings::get( 'external_policy' );
?>
<div class="wprat-tester">
	<aside class="wprat-tester__side wprat-card">
		<div class="wprat-tabs" role="tablist">
			<button type="button" role="tab" class="is-active" data-side-tab="saved" aria-selected="true"><?php esc_html_e( 'Saved', 'wp-rest-api-toolkit' ); ?></button>
			<button type="button" role="tab" data-side-tab="history" aria-selected="false"><?php esc_html_e( 'History', 'wp-rest-api-toolkit' ); ?></button>
		</div>
		<div data-side-panel="saved">
			<div class="wprat-side-actions">
				<button type="button" class="wprat-btn wprat-btn--sm" id="wprat-import"><span class="dashicons dashicons-upload" aria-hidden="true"></span> <?php esc_html_e( 'Import', 'wp-rest-api-toolkit' ); ?></button>
				<input type="file" id="wprat-import-file" accept=".json,application/json" hidden>
			</div>
			<div id="wprat-saved-list" class="wprat-list"></div>
		</div>
		<div data-side-panel="history" hidden>
			<p class="wprat-help"><?php esc_html_e( 'Tick two entries to compare their responses.', 'wp-rest-api-toolkit' ); ?></p>
			<div id="wprat-history-list" class="wprat-list"></div>
			<div class="wprat-side-actions wprat-mt">
				<button type="button" class="wprat-btn wprat-btn--sm" id="wprat-history-compare" disabled><?php esc_html_e( 'Compare', 'wp-rest-api-toolkit' ); ?></button>
				<button type="button" class="wprat-btn wprat-btn--ghost wprat-btn--sm" id="wprat-history-clear"><?php esc_html_e( 'Clear history', 'wp-rest-api-toolkit' ); ?></button>
			</div>
		</div>
	</aside>

	<div class="wprat-tester__main">
		<form class="wprat-card wprat-request" id="wprat-request-form" novalidate>
			<div class="wprat-urlbar">
				<label class="screen-reader-text" for="wprat-method"><?php esc_html_e( 'HTTP method', 'wp-rest-api-toolkit' ); ?></label>
				<select id="wprat-method" class="wprat-select wprat-method-select">
					<option>GET</option><option>POST</option><option>PUT</option><option>PATCH</option><option>DELETE</option>
				</select>
				<label class="screen-reader-text" for="wprat-url"><?php esc_html_e( 'Request URL', 'wp-rest-api-toolkit' ); ?></label>
				<input type="url" id="wprat-url" class="wprat-input wprat-urlbar__input" spellcheck="false" autocomplete="off" value="<?php echo esc_attr( rest_url( 'wp/v2/posts' ) ); ?>">
				<button type="submit" class="wprat-btn wprat-btn--primary" id="wprat-send"><span class="dashicons dashicons-controls-play" aria-hidden="true"></span> <?php esc_html_e( 'Send', 'wp-rest-api-toolkit' ); ?></button>
				<button type="button" class="wprat-btn" id="wprat-save"><?php esc_html_e( 'Save', 'wp-rest-api-toolkit' ); ?></button>
			</div>
			<div class="wprat-request__meta">
				<label><?php esc_html_e( 'Transport', 'wp-rest-api-toolkit' ); ?>
					<select id="wprat-mode" class="wprat-select wprat-select--sm">
						<option value="auto"><?php esc_html_e( 'Automatic', 'wp-rest-api-toolkit' ); ?></option>
						<option value="internal"><?php esc_html_e( 'In-process (this site)', 'wp-rest-api-toolkit' ); ?></option>
						<option value="http"><?php esc_html_e( 'Real HTTP request', 'wp-rest-api-toolkit' ); ?></option>
					</select>
				</label>
				<label class="wprat-check"><input type="checkbox" id="wprat-follow" checked> <?php esc_html_e( 'Follow redirects', 'wp-rest-api-toolkit' ); ?></label>
				<span class="wprat-badge wprat-badge--<?php echo 'disabled' === $wprat_policy ? 'neutral' : 'warning'; ?>">
					<?php
					echo esc_html(
						array(
							'disabled'  => __( 'External APIs: off', 'wp-rest-api-toolkit' ),
							'allowlist' => __( 'External APIs: allowlist', 'wp-rest-api-toolkit' ),
							'public'    => __( 'External APIs: any public host', 'wp-rest-api-toolkit' ),
						)[ $wprat_policy ] ?? ''
					);
					?>
				</span>
				<label><?php esc_html_e( 'Environment', 'wp-rest-api-toolkit' ); ?>
					<select id="wprat-env" class="wprat-select wprat-select--sm"></select>
				</label>
				<button type="button" class="wprat-link-btn" id="wprat-env-manage"><?php esc_html_e( 'Manage', 'wp-rest-api-toolkit' ); ?></button>
				<span class="wprat-muted" id="wprat-loaded-name"></span>
			</div>

			<div class="wprat-tabs" role="tablist">
				<button type="button" role="tab" class="is-active" data-tab="params" aria-selected="true"><?php esc_html_e( 'Params', 'wp-rest-api-toolkit' ); ?> <span class="wprat-count" data-count="query"></span></button>
				<button type="button" role="tab" data-tab="auth" aria-selected="false"><?php esc_html_e( 'Authorization', 'wp-rest-api-toolkit' ); ?></button>
				<button type="button" role="tab" data-tab="headers" aria-selected="false"><?php esc_html_e( 'Headers', 'wp-rest-api-toolkit' ); ?> <span class="wprat-count" data-count="headers"></span></button>
				<button type="button" role="tab" data-tab="body" aria-selected="false"><?php esc_html_e( 'Body', 'wp-rest-api-toolkit' ); ?></button>
				<button type="button" role="tab" data-tab="tests" aria-selected="false"><?php esc_html_e( 'Tests', 'wp-rest-api-toolkit' ); ?> <span class="wprat-count" data-count="tests"></span></button>
				<button type="button" role="tab" data-tab="code" aria-selected="false"><?php esc_html_e( 'Code', 'wp-rest-api-toolkit' ); ?></button>
			</div>

			<div class="wprat-tabpanel" data-panel="params"><div class="wprat-kv" id="wprat-kv-query"></div></div>

			<div class="wprat-tabpanel" data-panel="auth" hidden>
				<div class="wprat-form-row">
					<label for="wprat-auth-type"><?php esc_html_e( 'Type', 'wp-rest-api-toolkit' ); ?></label>
					<select id="wprat-auth-type" class="wprat-select">
						<option value="session"><?php esc_html_e( 'Current session (your login, in-process)', 'wp-rest-api-toolkit' ); ?></option>
						<option value="none"><?php esc_html_e( 'No auth (anonymous visitor)', 'wp-rest-api-toolkit' ); ?></option>
						<option value="app_password"><?php esc_html_e( 'WordPress Application Password', 'wp-rest-api-toolkit' ); ?></option>
						<option value="toolkit_key"><?php esc_html_e( 'Toolkit API key', 'wp-rest-api-toolkit' ); ?></option>
						<option value="bearer"><?php esc_html_e( 'Bearer token', 'wp-rest-api-toolkit' ); ?></option>
						<option value="basic"><?php esc_html_e( 'Basic auth', 'wp-rest-api-toolkit' ); ?></option>
					</select>
				</div>
				<div data-auth="app_password basic" hidden>
					<div class="wprat-form-row"><label for="wprat-auth-user"><?php esc_html_e( 'Username', 'wp-rest-api-toolkit' ); ?></label><input id="wprat-auth-user" class="wprat-input" autocomplete="off"></div>
					<div class="wprat-form-row"><label for="wprat-auth-pass"><?php esc_html_e( 'Password', 'wp-rest-api-toolkit' ); ?></label><input id="wprat-auth-pass" type="password" class="wprat-input" autocomplete="new-password"></div>
				</div>
				<div data-auth="toolkit_key bearer" hidden>
					<div class="wprat-form-row"><label for="wprat-auth-token"><?php esc_html_e( 'Token', 'wp-rest-api-toolkit' ); ?></label><input id="wprat-auth-token" type="password" class="wprat-input" autocomplete="off" spellcheck="false"></div>
				</div>
				<p class="wprat-help" id="wprat-auth-help"></p>
				<p class="wprat-help"><?php esc_html_e( 'Passwords and tokens are only used for this request. They are never saved, logged or added to history.', 'wp-rest-api-toolkit' ); ?></p>
			</div>

			<div class="wprat-tabpanel" data-panel="headers" hidden><div class="wprat-kv" id="wprat-kv-headers"></div></div>

			<div class="wprat-tabpanel" data-panel="body" hidden>
				<div class="wprat-segmented wprat-segmented--sm" role="radiogroup" aria-label="<?php esc_attr_e( 'Body type', 'wp-rest-api-toolkit' ); ?>">
					<button type="button" data-body-type="none" class="is-active"><?php esc_html_e( 'None', 'wp-rest-api-toolkit' ); ?></button>
					<button type="button" data-body-type="json">JSON</button>
					<button type="button" data-body-type="form">x-www-form-urlencoded</button>
					<button type="button" data-body-type="multipart">multipart/form-data</button>
					<button type="button" data-body-type="raw"><?php esc_html_e( 'Raw', 'wp-rest-api-toolkit' ); ?></button>
				</div>
				<div data-body-panel="json raw" hidden>
					<label class="screen-reader-text" for="wprat-body"><?php esc_html_e( 'Request body', 'wp-rest-api-toolkit' ); ?></label>
					<textarea id="wprat-body" class="wprat-input wprat-code-input" rows="10" spellcheck="false" placeholder='{ "title": "Hello" }'></textarea>
					<button type="button" class="wprat-btn wprat-btn--sm wprat-btn--ghost" id="wprat-body-format"><?php esc_html_e( 'Format JSON', 'wp-rest-api-toolkit' ); ?></button>
				</div>
				<div data-body-panel="form multipart" hidden><div class="wprat-kv" id="wprat-kv-form"></div></div>
			</div>

			<div class="wprat-tabpanel" data-panel="tests" hidden>
				<p class="wprat-help"><?php esc_html_e( 'Checks that run automatically after each response. Saved with the request and used by the collection runner.', 'wp-rest-api-toolkit' ); ?></p>
				<div id="wprat-tests"></div>
				<button type="button" class="wprat-btn wprat-btn--sm" id="wprat-test-add">+ <?php esc_html_e( 'Add check', 'wp-rest-api-toolkit' ); ?></button>
			</div>

			<div class="wprat-tabpanel" data-panel="code" hidden>
				<div class="wprat-segmented wprat-segmented--sm" role="radiogroup" aria-label="<?php esc_attr_e( 'Language', 'wp-rest-api-toolkit' ); ?>">
					<button type="button" data-lang="curl" class="is-active">cURL</button>
					<button type="button" data-lang="fetch">JavaScript fetch</button>
					<button type="button" data-lang="node">Node.js (axios)</button>
					<button type="button" data-lang="php">PHP (WordPress)</button>
					<button type="button" data-lang="python">Python</button>
				</div>
				<pre class="wprat-code wprat-code--wrap" id="wprat-code-out"></pre>
				<div class="wprat-inline">
					<button type="button" class="wprat-btn wprat-btn--sm" id="wprat-code-copy"><?php esc_html_e( 'Copy code', 'wp-rest-api-toolkit' ); ?></button>
					<span class="wprat-muted"><?php esc_html_e( 'Passwords and tokens are shown as placeholders — paste your own.', 'wp-rest-api-toolkit' ); ?></span>
				</div>
			</div>
		</form>

		<div id="wprat-test-results" aria-live="polite"></div>
		<section class="wprat-card wprat-response" id="wprat-response" aria-live="polite">
			<div class="wprat-empty wprat-empty--compact">
				<span class="wprat-empty__icon dashicons dashicons-arrow-up-alt" aria-hidden="true"></span>
				<p><?php esc_html_e( 'Send a request to see the response here.', 'wp-rest-api-toolkit' ); ?></p>
			</div>
		</section>
	</div>
</div>
