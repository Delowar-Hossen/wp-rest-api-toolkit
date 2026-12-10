<?php
/**
 * Admin bootstrap: menu, assets, notices and every module's AJAX handlers.
 *
 * @package WPRAT
 */

namespace WPRAT\Admin;

use WPRAT\Modules;

defined( 'ABSPATH' ) || exit;

/**
 * Admin.
 */
final class Admin {

	/**
	 * Register.
	 */
	public function register(): void {
		( new Menu() )->register();
		( new Assets() )->register();
		( new Notices() )->register();

		// AJAX handlers only need to exist on admin-ajax.php / admin-post.php requests.
		if ( wp_doing_ajax() || ( isset( $GLOBALS['pagenow'] ) && 'admin-post.php' === $GLOBALS['pagenow'] ) ) {
			( new Modules\Dashboard() )->register();
			( new Modules\Auth_Manager() )->register_ajax();
			( new Modules\Endpoint_Explorer() )->register();
			( new Modules\Request_Tester() )->register();
			( new Modules\Request_Inspector() )->register();
			( new Modules\Api_Logs() )->register();
			( new Modules\Performance() )->register();
			( new Modules\Security_Monitor() )->register();
			( new Modules\Settings() )->register();
			( new Modules\Docs_Generator() )->register();
			( new Modules\Access_Control() )->register_ajax();
			( new Modules\Headless() )->register_ajax();
			( new Modules\Jwt() )->register_ajax();
			( new Modules\Health() )->register_ajax();
			( new Modules\Onboarding() )->register_ajax();
			( new Modules\Alerts() )->register_ajax();
			( new Modules\Collections() )->register_ajax();
			( new Modules\Monitors() )->register_ajax();
			( new Modules\Cache() )->register_ajax();
			( new Modules\Abilities() )->register_ajax();
			( new Modules\Change_Detector() )->register_ajax();
			( new Modules\Webhooks() )->register_ajax();
			( new Modules\Endpoint_Builder() )->register_ajax();
		}
	}
}
