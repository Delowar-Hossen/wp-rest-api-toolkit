<?php
/**
 * REST API Health Score: weighted checks → 0–100 + letter grade, with one-click fixes.
 * Also registers a WordPress Site Health test.
 *
 * @package WPRAT
 */

namespace WPRAT\Modules;

use WPRAT\Admin\Ajax;
use WPRAT\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Health.
 */
final class Health {

	public const LAST_OPTION = 'wprat_health_last';

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_filter( 'site_status_tests', array( $this, 'site_health_test' ) );
	}

	/**
	 * AJAX.
	 */
	public function register_ajax(): void {
		Ajax::add( 'health_scan', array( $this, 'ajax_scan' ) );
		Ajax::add( 'health_fix', array( $this, 'ajax_fix' ) );
	}

	/**
	 * Letter grade.
	 *
	 * @param int $score Score.
	 */
	public static function grade( int $score ): string {
		if ( $score >= 90 ) {
			return 'A';
		}
		if ( $score >= 80 ) {
			return 'B';
		}
		if ( $score >= 70 ) {
			return 'C';
		}
		if ( $score >= 60 ) {
			return 'D';
		}
		return 'F';
	}

	/**
	 * Run every check.
	 *
	 * @return array{score:int,grade:string,checks:array,scanned_at:string}
	 */
	public static function scan(): array {
		global $wpdb;
		$checks = array();
		$add    = static function ( string $id, string $label, int $points, bool $pass, string $detail, ?array $fix = null, bool $partial = false ) use ( &$checks ) {
			$checks[] = array(
				'id'     => $id,
				'label'  => $label,
				'points' => $points,
				'earned' => $pass ? $points : ( $partial ? (int) floor( $points / 2 ) : 0 ),
				'status' => $pass ? 'pass' : ( $partial ? 'warn' : 'fail' ),
				'detail' => $detail,
				'fix'    => $pass ? null : $fix,
			);
		};

		$local = 'local' === wp_get_environment_type();
		$https = wp_is_using_https();
		$add( 'https', __( 'HTTPS is used', 'wp-rest-api-toolkit' ), 15, $https || $local, $https ? __( 'Credentials are encrypted in transit.', 'wp-rest-api-toolkit' ) : ( $local ? __( 'Local development site: HTTPS not required.', 'wp-rest-api-toolkit' ) : __( 'Credentials sent over HTTP can be intercepted. Enable HTTPS with your host.', 'wp-rest-api-toolkit' ) ) );

		$exposure = Security_Monitor::exposure();
		$add(
			'user_listing',
			__( 'User accounts are not listed to visitors', 'wp-rest-api-toolkit' ),
			15,
			! $exposure['users_public'],
			$exposure['users_public'] ? __( 'Anonymous visitors can list usernames via /wp/v2/users.', 'wp-rest-api-toolkit' ) : __( 'Visitors cannot list user accounts.', 'wp-rest-api-toolkit' ),
			array(
				'action' => 'hide_users',
				'label'  => __( 'Hide user list', 'wp-rest-api-toolkit' ),
			)
		);

		$nocb = count( $exposure['no_permission_cb'] );
		$add(
			'permission_callbacks',
			__( 'Every route has a permission check', 'wp-rest-api-toolkit' ),
			10,
			0 === $nocb,
			0 === $nocb ? __( 'All plugin routes declare a permission_callback.', 'wp-rest-api-toolkit' ) : sprintf( /* translators: %d: count */ __( '%d route(s) have no permission_callback.', 'wp-rest-api-toolkit' ), $nocb ),
			array(
				'link'  => 'wprat-security',
				'label' => __( 'Review routes', 'wp-rest-api-toolkit' ),
			)
		);

		$cred   = Database::table( 'credentials' );
		$no_exp = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$cred} WHERE status = 'active' AND expires_at IS NULL" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		$stale  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$cred} WHERE status = 'active' AND COALESCE(last_used_at, created_at) < %s", gmdate( 'Y-m-d H:i:s', time() - 90 * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		$add(
			'key_expiry',
			__( 'API keys expire', 'wp-rest-api-toolkit' ),
			5,
			0 === $no_exp,
			0 === $no_exp ? __( 'Every active key has an expiry date.', 'wp-rest-api-toolkit' ) : sprintf( /* translators: %d: count */ __( '%d active key(s) never expire.', 'wp-rest-api-toolkit' ), $no_exp ),
			array(
				'link'  => 'wprat-auth',
				'label' => __( 'Review keys', 'wp-rest-api-toolkit' ),
			)
		);
		$add(
			'stale_keys',
			__( 'No unused API keys', 'wp-rest-api-toolkit' ),
			5,
			0 === $stale,
			0 === $stale ? __( 'No active key has been unused for 90 days.', 'wp-rest-api-toolkit' ) : sprintf( /* translators: %d: count */ __( '%d active key(s) unused for 90+ days. Revoke what is no longer needed.', 'wp-rest-api-toolkit' ), $stale ),
			array(
				'link'  => 'wprat-auth',
				'label' => __( 'Review keys', 'wp-rest-api-toolkit' ),
			)
		);

		$logs   = Database::table( 'logs' );
		$since  = gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS );
		$totals = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS n, SUM(status_code >= 500) AS e5, SUM(is_slow) AS slow FROM {$logs} WHERE created_at >= %s AND source = 'rest'", $since ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		$n      = (int) ( $totals['n'] ?? 0 );
		$e5     = $n ? ( (int) $totals['e5'] / $n ) * 100 : 0;
		$slow   = $n ? ( (int) $totals['slow'] / $n ) * 100 : 0;
		$add(
			'server_errors',
			__( 'Few server errors (5xx)', 'wp-rest-api-toolkit' ),
			10,
			$e5 < 1,
			$n ? sprintf( /* translators: %s: percent */ __( '%s%% of requests in the last 24 hours returned 5xx.', 'wp-rest-api-toolkit' ), number_format_i18n( $e5, 1 ) ) : __( 'No traffic in the last 24 hours.', 'wp-rest-api-toolkit' ),
			array(
				'link'  => 'wprat-logs',
				'label' => __( 'Open errors', 'wp-rest-api-toolkit' ),
			),
			$e5 < 5
		);
		$add(
			'speed',
			__( 'Responses are fast', 'wp-rest-api-toolkit' ),
			10,
			$slow < 5,
			$n ? sprintf( /* translators: %s: percent */ __( '%s%% of requests were slower than the slow threshold.', 'wp-rest-api-toolkit' ), number_format_i18n( $slow, 1 ) ) : __( 'No traffic in the last 24 hours.', 'wp-rest-api-toolkit' ),
			array(
				'link'  => 'wprat-performance',
				'label' => __( 'Open performance', 'wp-rest-api-toolkit' ),
			),
			$slow < 15
		);

		$add(
			'logging',
			__( 'API activity is logged', 'wp-rest-api-toolkit' ),
			5,
			(bool) Settings::get( 'logging_enabled' ),
			Settings::get( 'logging_enabled' ) ? __( 'Logging is on.', 'wp-rest-api-toolkit' ) : __( 'Without logs you cannot investigate problems.', 'wp-rest-api-toolkit' ),
			array(
				'action' => 'enable_logging',
				'label'  => __( 'Turn on logging', 'wp-rest-api-toolkit' ),
			)
		);
		$add(
			'security_monitoring',
			__( 'Security monitoring is on', 'wp-rest-api-toolkit' ),
			5,
			(bool) Settings::get( 'security_enabled' ),
			Settings::get( 'security_enabled' ) ? __( 'Failures and suspicious patterns are recorded.', 'wp-rest-api-toolkit' ) : __( 'Attacks would go unnoticed.', 'wp-rest-api-toolkit' ),
			array(
				'action' => 'enable_security',
				'label'  => __( 'Turn on', 'wp-rest-api-toolkit' ),
			)
		);
		$add(
			'retention',
			__( 'Logs are not kept forever', 'wp-rest-api-toolkit' ),
			5,
			Settings::retention_days() <= 90,
			sprintf( /* translators: %d: days */ __( 'Records are kept for %d days.', 'wp-rest-api-toolkit' ), Settings::retention_days() ),
			array(
				'action' => 'retention_30',
				'label'  => __( 'Keep 30 days', 'wp-rest-api-toolkit' ),
			)
		);
		$add(
			'tester_policy',
			__( 'Request tester cannot reach any host', 'wp-rest-api-toolkit' ),
			5,
			'public' !== Settings::get( 'external_policy' ),
			'public' === Settings::get( 'external_policy' ) ? __( 'External testing allows any public host. An allowlist is safer.', 'wp-rest-api-toolkit' ) : __( 'External testing is off or limited to an allowlist.', 'wp-rest-api-toolkit' ),
			array(
				'link'  => 'wprat-settings',
				'label' => __( 'Open settings', 'wp-rest-api-toolkit' ),
			)
		);

		$cors    = Headless::config()['cors'];
		$cors_ok = empty( $cors['enabled'] ) || ! ( in_array( '*', Headless::parse_origins( (string) $cors['origins'] ), true ) && ! empty( $cors['credentials'] ) );
		$add(
			'cors',
			__( 'CORS is not wide open with credentials', 'wp-rest-api-toolkit' ),
			5,
			$cors_ok,
			$cors_ok ? __( 'CORS configuration is safe.', 'wp-rest-api-toolkit' ) : __( 'Any website may send credentialed requests. List your front-end origins instead of "*".', 'wp-rest-api-toolkit' ),
			array(
				'link'  => 'wprat-headless',
				'label' => __( 'Open CORS', 'wp-rest-api-toolkit' ),
			)
		);

		$debug = defined( 'WP_DEBUG' ) && WP_DEBUG && ( ! defined( 'WP_DEBUG_DISPLAY' ) || WP_DEBUG_DISPLAY );
		$add( 'debug_display', __( 'PHP errors are not shown in API responses', 'wp-rest-api-toolkit' ), 5, ! $debug || $local, $debug && ! $local ? __( 'WP_DEBUG_DISPLAY is on: PHP notices can leak into JSON and break clients.', 'wp-rest-api-toolkit' ) : __( 'Errors are not displayed.', 'wp-rest-api-toolkit' ) );

		$score = 0;
		$max   = 0;
		foreach ( $checks as $c ) {
			$score += $c['earned'];
			$max   += $c['points'];
		}
		$score  = (int) round( $max ? ( $score / $max ) * 100 : 0 );
		$result = array(
			'score'      => $score,
			'grade'      => self::grade( $score ),
			'checks'     => $checks,
			'scanned_at' => gmdate( 'Y-m-d H:i:s' ),
		);
		update_option(
			self::LAST_OPTION,
			array(
				'score' => $score,
				'grade' => $result['grade'],
				'time'  => time(),
			),
			false
		);
		return $result;
	}

	/**
	 * Apply a one-click fix.
	 *
	 * @param string $action Action id.
	 * @return bool
	 */
	public static function fix( string $action ): bool {
		$s = Settings::all();
		switch ( $action ) {
			case 'hide_users':
				$c               = Access_Control::config();
				$c['enabled']    = true;
				$c['mode']       = 'enforce';
				$c['hide_users'] = true;
				Access_Control::save( $c );
				return true;
			case 'enable_logging':
				$s['logging_enabled'] = true;
				break;
			case 'enable_security':
				$s['security_enabled'] = true;
				break;
			case 'retention_30':
				$s['retention'] = '30';
				break;
			default:
				return false;
		}
		Settings::save( $s );
		return true;
	}

	/**
	 * Site Health test registration.
	 *
	 * @param array $tests Tests.
	 */
	public function site_health_test( $tests ) {
		$tests['direct']['wprat_rest_api_health'] = array(
			'label' => __( 'REST API Health Score', 'wp-rest-api-toolkit' ),
			'test'  => array( $this, 'site_health_result' ),
		);
		return $tests;
	}

	/**
	 * Site Health test result.
	 */
	public function site_health_result(): array {
		$r      = self::scan();
		$failed = array_filter( $r['checks'], static fn( $c ) => 'pass' !== $c['status'] );
		$items  = '';
		foreach ( $failed as $c ) {
			$items .= '<li>' . esc_html( $c['label'] . ': ' . $c['detail'] ) . '</li>';
		}
		return array(
			/* translators: 1: score, 2: grade. */
			'label'       => sprintf( __( 'REST API Health Score: %1$d/100 (%2$s)', 'wp-rest-api-toolkit' ), $r['score'], $r['grade'] ),
			'status'      => $r['score'] >= 80 ? 'good' : ( $r['score'] >= 60 ? 'recommended' : 'critical' ),
			'badge'       => array(
				'label' => __( 'Security', 'wp-rest-api-toolkit' ),
				'color' => 'blue',
			),
			'description' => '<p>' . esc_html__( 'Checks by WP REST API Toolkit.', 'wp-rest-api-toolkit' ) . '</p>' . ( $items ? '<ul>' . $items . '</ul>' : '' ),
			'actions'     => '<a href="' . esc_url( admin_url( 'admin.php?page=wprat-health' ) ) . '">' . esc_html__( 'Open REST API Health', 'wp-rest-api-toolkit' ) . '</a>',
			'test'        => 'wprat_rest_api_health',
		);
	}

	/**
	 * AJAX: scan.
	 */
	public function ajax_scan(): void {
		wp_send_json_success( self::scan() );
	}

	/**
	 * AJAX: fix.
	 */
	public function ajax_fix(): void {
		if ( ! self::fix( Ajax::text( 'fix' ) ) ) {
			wp_send_json_error( array( 'message' => __( 'Unknown fix.', 'wp-rest-api-toolkit' ) ), 400 );
		}
		wp_send_json_success( array_merge( self::scan(), array( 'message' => __( 'Fixed.', 'wp-rest-api-toolkit' ) ) ) );
	}
}
