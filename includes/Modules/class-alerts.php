<?php
/**
 * Alerts (email, Slack, webhook) and the weekly summary email.
 *
 * Checks run hourly via WP-Cron; each alert type has a cooldown so a problem
 * produces one message, not a flood. Nothing is sent until a channel is configured.
 *
 * @package WPRAT
 */

namespace WPRAT\Modules;

use WPRAT\Admin\Ajax;
use WPRAT\Database;
use WPRAT\Security;

defined( 'ABSPATH' ) || exit;

/**
 * Alerts.
 */
final class Alerts {

	public const OPTION = 'wprat_alerts';

	public const HOURLY = 'wprat_alerts_check';

	public const WEEKLY = 'wprat_weekly_summary';

	public const TYPES = array(
		'error_spike'  => 'Error spike',
		'attack'       => 'Repeated failed authentication',
		'monitor_down' => 'Monitor down / recovered',
		'slow'         => 'API getting slow',
		'api_changed'  => 'Routes removed after an update',
	);

	/**
	 * Defaults.
	 */
	public static function defaults(): array {
		return array(
			'emails'       => '',
			'slack_url'    => '',
			'webhook_url'  => '',
			'rules'        => array(
				'error_spike'  => true,
				'attack'       => true,
				'monitor_down' => true,
				'slow'         => false,
				'api_changed'  => true,
			),
			'weekly'       => false,
			'cooldown_min' => 60,
		);
	}

	/**
	 * Config.
	 */
	public static function config(): array {
		$c          = get_option( self::OPTION, array() );
		$c          = array_merge( self::defaults(), is_array( $c ) ? $c : array() );
		$c['rules'] = array_merge( self::defaults()['rules'], is_array( $c['rules'] ) ? $c['rules'] : array() );
		return $c;
	}

	/**
	 * Save.
	 *
	 * @param array $in Input.
	 * @return array|\WP_Error
	 */
	public static function save( array $in ) {
		$emails = array();
		foreach ( preg_split( '/[\s,;]+/', (string) ( $in['emails'] ?? '' ) ) as $e ) {
			$e = sanitize_email( $e );
			if ( is_email( $e ) ) {
				$emails[] = $e;
			}
		}
		$slack = esc_url_raw( trim( (string) ( $in['slack_url'] ?? '' ) ), array( 'https' ) );
		if ( '' !== $slack && ! preg_match( '#^https://hooks\.slack\.com/#', $slack ) ) {
			return new \WP_Error( 'wprat_slack', __( 'The Slack URL must be an incoming webhook (https://hooks.slack.com/…).', 'wp-rest-api-toolkit' ) );
		}
		$hook = esc_url_raw( trim( (string) ( $in['webhook_url'] ?? '' ) ), array( 'https', 'http' ) );
		if ( '' !== $hook ) {
			$v = Security::validate_destination( $hook );
			if ( is_wp_error( $v ) ) {
				return $v;
			}
		}
		$rules = array();
		foreach ( array_keys( self::TYPES ) as $t ) {
			$rules[ $t ] = ! empty( $in['rules'][ $t ] ) && rest_sanitize_boolean( $in['rules'][ $t ] );
		}
		$out = array(
			'emails'       => implode( ', ', array_unique( $emails ) ),
			'slack_url'    => $slack,
			'webhook_url'  => $hook,
			'rules'        => $rules,
			'weekly'       => ! empty( $in['weekly'] ) && rest_sanitize_boolean( $in['weekly'] ),
			'cooldown_min' => max( 5, min( 1440, (int) ( $in['cooldown_min'] ?? 60 ) ) ),
		);
		update_option( self::OPTION, $out, false );
		self::schedule();
		return $out;
	}

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( self::HOURLY, array( __CLASS__, 'run_checks' ) );
		add_action( self::WEEKLY, array( __CLASS__, 'weekly_summary' ) );
	}

	/**
	 * AJAX.
	 */
	public function register_ajax(): void {
		Ajax::add( 'alerts_get', array( $this, 'ajax_get' ) );
		Ajax::add( 'alerts_save', array( $this, 'ajax_save' ) );
		Ajax::add( 'alerts_test', array( $this, 'ajax_test' ) );
		Ajax::add( 'alerts_weekly_preview', array( $this, 'ajax_weekly_preview' ) );
	}

	/**
	 * Schedule cron events.
	 */
	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::HOURLY ) ) {
			wp_schedule_event( time() + 300, 'hourly', self::HOURLY );
		}
		if ( ! wp_next_scheduled( self::WEEKLY ) ) {
			wp_schedule_event( strtotime( 'next monday 08:00 UTC' ), 'weekly', self::WEEKLY );
		}
	}

	/**
	 * Unschedule.
	 */
	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::HOURLY );
		wp_clear_scheduled_hook( self::WEEKLY );
	}

	/**
	 * Is any channel configured?
	 */
	public static function has_channel(): bool {
		$c = self::config();
		return '' !== $c['emails'] || '' !== $c['slack_url'] || '' !== $c['webhook_url'];
	}

	/**
	 * Send an alert through every channel (respecting the rule switch and cooldown).
	 *
	 * @param string   $type     Alert type.
	 * @param string   $title    Title.
	 * @param string[] $lines    Detail lines.
	 * @param string   $severity info|warning|critical.
	 * @param bool     $force    Skip rule and cooldown checks (tests).
	 * @return array Results per channel.
	 */
	public static function send( string $type, string $title, array $lines, string $severity = 'warning', bool $force = false ): array {
		$c = self::config();
		if ( ! $force ) {
			if ( empty( $c['rules'][ $type ] ) || ! self::has_channel() ) {
				return array();
			}
			$key = 'wprat_alert_cd_' . md5( $type . $title );
			if ( get_transient( $key ) ) {
				return array( 'skipped' => 'cooldown' );
			}
			set_transient( $key, 1, (int) $c['cooldown_min'] * MINUTE_IN_SECONDS );
		}
		$site    = wp_parse_url( home_url(), PHP_URL_HOST );
		$subject = sprintf( '[%s] %s', $site, $title );
		$link    = admin_url( 'admin.php?page=wprat-dashboard' );
		$result  = array();

		if ( '' !== $c['emails'] ) {
			$body            = $title . "\n\n" . implode( "\n", $lines ) . "\n\n" . $link . "\n\n— WP REST API Toolkit";
			$result['email'] = wp_mail( array_map( 'trim', explode( ',', $c['emails'] ) ), $subject, $body );
		}
		if ( '' !== $c['slack_url'] ) {
			$emoji           = 'critical' === $severity ? ':red_circle:' : ( 'warning' === $severity ? ':warning:' : ':information_source:' );
			$result['slack'] = Security::post_json( $c['slack_url'], array( 'text' => $emoji . ' *' . $subject . "*\n" . implode( "\n", $lines ) . "\n<" . $link . '|Open dashboard>' ) );
		}
		if ( '' !== $c['webhook_url'] ) {
			$result['webhook'] = Security::post_json(
				$c['webhook_url'],
				array(
					'event'    => 'wprat.alert',
					'type'     => $type,
					'severity' => $severity,
					'title'    => $title,
					'lines'    => $lines,
					'site'     => home_url(),
					'time'     => gmdate( 'c' ),
				)
			);
		}
		Security_Monitor::event( 'alert_sent', 'info', 'Alert sent: ' . $title );
		return $result;
	}

	/**
	 * Hourly checks.
	 */
	public static function run_checks(): void {
		global $wpdb;
		if ( ! self::has_channel() ) {
			return;
		}
		$l    = Database::table( 'logs' );
		$s    = Database::table( 'security' );
		$hour = gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		$errors   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$l} WHERE status_code >= 500 AND created_at >= %s", $hour ) );
		$baseline = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$l} WHERE status_code >= 500 AND created_at >= %s AND created_at < %s", gmdate( 'Y-m-d H:i:s', time() - 25 * HOUR_IN_SECONDS ), $hour ) ) / 24;
		$attacks  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$s} WHERE event_type IN ('repeated_failures','rate_limited') AND created_at >= %s", $hour ) );
		$slow     = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS n, SUM(is_slow) AS slow FROM {$l} WHERE created_at >= %s AND source = 'rest'", $hour ), ARRAY_A );
		// phpcs:enable
		if ( $errors >= 10 && $errors > max( 3 * $baseline, 5 ) ) {
			self::send( 'error_spike', __( 'REST API error spike', 'wp-rest-api-toolkit' ), array( sprintf( '%d server errors (5xx) in the last hour; usual is about %s per hour.', $errors, number_format_i18n( $baseline, 1 ) ) ), 'critical' );
		}
		if ( $attacks > 0 ) {
			self::send( 'attack', __( 'Repeated failed authentication on the REST API', 'wp-rest-api-toolkit' ), array( sprintf( '%d lockout / rate-limit events in the last hour. Check Security for the clients involved.', $attacks ) ), 'warning' );
		}
		$n = (int) ( $slow['n'] ?? 0 );
		if ( $n >= 20 && (int) $slow['slow'] / $n > 0.2 ) {
			self::send( 'slow', __( 'REST API is getting slow', 'wp-rest-api-toolkit' ), array( sprintf( '%d%% of %d requests in the last hour were slower than %d ms.', round( (int) $slow['slow'] / $n * 100 ), $n, (int) Settings::get( 'slow_threshold_ms' ) ) ), 'warning' );
		}
	}

	/**
	 * Build the weekly summary text.
	 */
	public static function weekly_text(): string {
		$s     = Dashboard::stats( Dashboard::range( '7d' ) );
		$c     = $s['cards'];
		$h     = Health::scan();
		$lines = array(
			sprintf( 'Requests: %s (%s%% successful)', number_format_i18n( $c['total'] ), null === $c['success_rate'] ? '–' : $c['success_rate'] ),
			sprintf( 'Failed: %s · Slow: %s · Avg response: %s ms', number_format_i18n( $c['failed'] ), number_format_i18n( $c['slow'] ), null === $c['avg_ms'] ? '–' : $c['avg_ms'] ),
			sprintf( 'REST API Health Score: %d/100 (%s)', $h['score'], $h['grade'] ),
			'',
			'Top endpoints:',
		);
		foreach ( array_slice( $s['top'], 0, 5 ) as $t ) {
			$lines[] = sprintf( '  %s %s — %s requests', $t['method'], $t['route'], number_format_i18n( $t['count'] ) );
		}
		$todo = array_filter( $h['checks'], static fn( $x ) => 'pass' !== $x['status'] );
		if ( $todo ) {
			$lines[] = '';
			$lines[] = 'To improve your score:';
			foreach ( array_slice( $todo, 0, 5 ) as $x ) {
				$lines[] = '  • ' . $x['label'] . ' — ' . $x['detail'];
			}
		}
		return implode( "\n", $lines );
	}

	/**
	 * Weekly summary email.
	 */
	public static function weekly_summary(): void {
		$c = self::config();
		if ( empty( $c['weekly'] ) || '' === $c['emails'] ) {
			return;
		}
		$site = wp_parse_url( home_url(), PHP_URL_HOST );
		wp_mail(
			array_map( 'trim', explode( ',', $c['emails'] ) ),
			sprintf( '[%s] Your weekly REST API report', $site ),
			self::weekly_text() . "\n\n" . admin_url( 'admin.php?page=wprat-dashboard' ) . "\n\n— WP REST API Toolkit"
		);
	}

	/**
	 * AJAX: get.
	 */
	public function ajax_get(): void {
		wp_send_json_success(
			array(
				'config'      => self::config(),
				'types'       => self::TYPES,
				'admin_email' => get_option( 'admin_email' ),
			)
		);
	}

	/**
	 * AJAX: save.
	 */
	public function ajax_save(): void {
		$raw = Ajax::raw( 'config' );
		$raw = is_string( $raw ) ? json_decode( $raw, true ) : $raw;
		$r   = self::save( is_array( $raw ) ? $raw : array() );
		if ( is_wp_error( $r ) ) {
			wp_send_json_error( array( 'message' => $r->get_error_message() ), 400 );
		}
		wp_send_json_success(
			array(
				'config'  => $r,
				'message' => __( 'Alert settings saved.', 'wp-rest-api-toolkit' ),
			)
		);
	}

	/**
	 * AJAX: send a test alert.
	 */
	public function ajax_test(): void {
		if ( ! self::has_channel() ) {
			wp_send_json_error( array( 'message' => __( 'Add an email, Slack URL or webhook first, then save.', 'wp-rest-api-toolkit' ) ), 400 );
		}
		if ( ! Security::rate_limit( 'alerttest|' . get_current_user_id(), 5, HOUR_IN_SECONDS ) ) {
			wp_send_json_error( array( 'message' => __( 'Too many test alerts. Try again later.', 'wp-rest-api-toolkit' ) ), 429 );
		}
		$r = self::send( 'test', __( 'Test alert from WP REST API Toolkit', 'wp-rest-api-toolkit' ), array( __( 'If you can read this, alerts are working.', 'wp-rest-api-toolkit' ) ), 'info', true );
		wp_send_json_success(
			array(
				'result'  => $r,
				'message' => __( 'Test alert sent.', 'wp-rest-api-toolkit' ),
			)
		);
	}

	/**
	 * AJAX: preview weekly summary.
	 */
	public function ajax_weekly_preview(): void {
		wp_send_json_success( array( 'text' => self::weekly_text() ) );
	}
}
