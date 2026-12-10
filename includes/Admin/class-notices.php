<?php
/**
 * Admin notices.
 *
 * @package WPRAT
 */

namespace WPRAT\Admin;

use WPRAT\Capabilities;
use WPRAT\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Notices.
 */
final class Notices {

	/**
	 * Register.
	 */
	public function register(): void {
		add_action( 'admin_notices', array( $this, 'render' ) );
	}

	/**
	 * Show a notice when tables are missing (e.g. after a failed migration).
	 */
	public function render(): void {
		if ( '' === Menu::current() || ! Capabilities::can_manage() ) {
			return;
		}
		$missing = array_keys( array_filter( Database::status(), static fn( $exists ) => ! $exists ) );
		if ( $missing ) {
			echo '<div class="notice notice-error"><p>' . esc_html(
				sprintf(
					/* translators: %s: table names. */
					__( 'WP REST API Toolkit: some database tables are missing (%s). Deactivate and reactivate the plugin to re-run the installer.', 'wp-rest-api-toolkit' ),
					implode( ', ', $missing )
				)
			) . '</p></div>';
		}
	}
}
