<?php
/**
 * Onboarding: setup wizard, a single activation notice on the Plugins screen,
 * and a one-time review prompt after a success moment.
 *
 * Follows WordPress UX guidance: no redirect on activation, at most one notice,
 * every prompt dismissible for good.
 *
 * @package WPRAT
 */

namespace WPRAT\Modules;

use WPRAT\Admin\Ajax;
use WPRAT\Admin\Menu;
use WPRAT\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Onboarding.
 */
final class Onboarding {

	public const DONE_OPTION = 'wprat_onboarded';

	public const SUCCESS_META = 'wprat_success_count';

	public const REVIEW_META = 'wprat_review_dismissed';

	public const NOTICE_META = 'wprat_notice_dismissed';

	public const REVIEW_AFTER = 10;

	public const REVIEW_URL = 'https://wordpress.org/support/plugin/wp-rest-api-toolkit/reviews/#new-post';

	/**
	 * Register.
	 */
	public function register(): void {
		add_action( 'admin_notices', array( $this, 'notices' ) );
	}

	/**
	 * AJAX.
	 */
	public function register_ajax(): void {
		Ajax::add( 'wizard_apply', array( $this, 'ajax_apply' ) );
		Ajax::add( 'notice_dismiss', array( $this, 'ajax_dismiss' ) );
	}

	/**
	 * Count a successful tester run (used for the review prompt).
	 */
	public static function count_success(): void {
		$uid = get_current_user_id();
		if ( $uid ) {
			update_user_meta( $uid, self::SUCCESS_META, (int) get_user_meta( $uid, self::SUCCESS_META, true ) + 1 );
		}
	}

	/**
	 * Should the review prompt show for the current user?
	 */
	public static function show_review(): bool {
		$uid = get_current_user_id();
		return $uid && ! get_user_meta( $uid, self::REVIEW_META, true ) && (int) get_user_meta( $uid, self::SUCCESS_META, true ) >= self::REVIEW_AFTER;
	}

	/**
	 * Admin notices: one activation notice (Plugins screen only) and the review prompt (toolkit screens only).
	 */
	public function notices(): void {
		if ( ! Capabilities::can_manage() ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$uid    = get_current_user_id();
		if ( $screen && 'plugins' === $screen->id && ! get_option( self::DONE_OPTION ) && ! get_user_meta( $uid, self::NOTICE_META, true ) ) {
			printf(
				'<div class="notice notice-info is-dismissible wprat-dismiss" data-wprat-notice="activation" data-nonce="%1$s"><p><strong>%2$s</strong> %3$s <a class="button button-primary" style="margin-left:8px" href="%4$s">%5$s</a></p></div>',
				esc_attr( wp_create_nonce( Ajax::NONCE ) ),
				esc_html__( 'WP REST API Toolkit is ready.', 'wp-rest-api-toolkit' ),
				esc_html__( 'Get your REST API Health Score in 60 seconds.', 'wp-rest-api-toolkit' ),
				esc_url( admin_url( 'admin.php?page=wprat-health&wizard=1' ) ),
				esc_html__( 'Run setup', 'wp-rest-api-toolkit' )
			);
			$this->dismiss_script();
		}
		if ( '' !== Menu::current() && self::show_review() ) {
			printf(
				'<div class="notice notice-success is-dismissible wprat-dismiss" data-wprat-notice="review" data-nonce="%1$s"><p>%2$s <a href="%3$s" target="_blank" rel="noopener noreferrer">%4$s</a></p></div>',
				esc_attr( wp_create_nonce( Ajax::NONCE ) ),
				esc_html__( 'You have run 10 successful API tests with WP REST API Toolkit. If it saves you time, a short review helps other developers find it.', 'wp-rest-api-toolkit' ),
				esc_url( self::REVIEW_URL ),
				esc_html__( 'Leave a review ↗', 'wp-rest-api-toolkit' )
			);
			$this->dismiss_script();
		}
	}

	/**
	 * Inline dismiss handler (tiny, only printed with a notice).
	 */
	private function dismiss_script(): void {
		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;
		?>
		<script>
		document.addEventListener( 'click', function ( e ) {
			var n = e.target.closest && e.target.closest( '.wprat-dismiss' );
			if ( ! n || ! ( e.target.classList.contains( 'notice-dismiss' ) || e.target.tagName === 'A' ) ) { return; }
			var d = new FormData(); d.append( 'action', 'wprat_notice_dismiss' ); d.append( 'nonce', n.dataset.nonce ); d.append( 'notice', n.dataset.wpratNotice );
			fetch( <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>, { method: 'POST', body: d, credentials: 'same-origin' } );
		} );
		</script>
		<?php
	}

	/**
	 * AJAX: dismiss a notice for good.
	 */
	public function ajax_dismiss(): void {
		$which = Ajax::text( 'notice' );
		update_user_meta( get_current_user_id(), 'review' === $which ? self::REVIEW_META : self::NOTICE_META, 1 );
		wp_send_json_success();
	}

	/**
	 * AJAX: apply the wizard's choices.
	 */
	public function ajax_apply(): void {
		$goal    = Ajax::text( 'goal' );
		$choices = (array) Ajax::raw( 'choices' );
		$on      = static fn( string $k ) => ! empty( $choices[ $k ] ) && rest_sanitize_boolean( $choices[ $k ] );
		$done    = array();

		$s                     = Settings::all();
		$s['logging_enabled']  = true;
		$s['security_enabled'] = true;
		Settings::save( $s );
		$done[] = __( 'Logging and security monitoring are on.', 'wp-rest-api-toolkit' );

		if ( $on( 'hide_users' ) ) {
			Health::fix( 'hide_users' );
			$done[] = __( 'User list hidden from visitors.', 'wp-rest-api-toolkit' );
		}
		if ( $on( 'jwt' ) ) {
			Jwt::save( array_merge( Jwt::config(), array( 'enabled' => true ) ) );
			$done[] = __( 'JWT authentication enabled.', 'wp-rest-api-toolkit' );
		}
		$origin = trim( (string) Ajax::text( 'origin' ) );
		if ( $on( 'cors' ) && '' !== $origin ) {
			$h                    = Headless::config();
			$h['cors']['enabled'] = true;
			$h['cors']['origins'] = trim( $h['cors']['origins'] . "\n" . $origin );
			Headless::save( $h );
			$done[] = __( 'CORS allowed for your front end.', 'wp-rest-api-toolkit' );
		}
		if ( $on( 'weekly' ) ) {
			$a           = Alerts::config();
			$a['weekly'] = true;
			if ( ! $a['emails'] ) {
				$a['emails'] = (string) get_option( 'admin_email' );
			}
			Alerts::save( $a );
			$done[] = __( 'Weekly email summary enabled.', 'wp-rest-api-toolkit' );
		}
		if ( $on( 'access_preview' ) ) {
			Access_Control::save(
				array_merge(
					Access_Control::config(),
					array(
						'enabled'      => true,
						'require_auth' => true,
						'mode'         => 'preview',
					)
				)
			);
			$done[] = __( 'Access Control preview started (nothing is blocked yet).', 'wp-rest-api-toolkit' );
		}
		update_option(
			self::DONE_OPTION,
			array(
				'goal' => sanitize_key( $goal ),
				'time' => time(),
			),
			false
		);
		wp_send_json_success(
			array(
				'done'   => $done,
				'health' => Health::scan(),
			)
		);
	}
}
