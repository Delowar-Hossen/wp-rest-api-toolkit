<?php
/**
 * Outgoing webhooks: notify another app (Zapier, Make, n8n, a headless frontend...) when
 * something happens in WordPress. Deliveries are sent in the background via WP-Cron,
 * signed with HMAC-SHA256 and only to safe public HTTPS destinations.
 *
 * @package WPRAT
 */

namespace WPRAT\Modules;

use WPRAT\Admin\Ajax;
use WPRAT\Database;
use WPRAT\Security;

defined( 'ABSPATH' ) || exit;

/**
 * Webhooks.
 */
final class Webhooks {

	public const HOOK = 'wprat_deliver_webhook';

	/**
	 * Events available.
	 */
	public static function events(): array {
		$e = array(
			'post_published'  => __( 'Post published', 'wp-rest-api-toolkit' ),
			'post_updated'    => __( 'Published post updated', 'wp-rest-api-toolkit' ),
			'post_deleted'    => __( 'Post moved to trash', 'wp-rest-api-toolkit' ),
			'user_registered' => __( 'User registered', 'wp-rest-api-toolkit' ),
			'comment_posted'  => __( 'Comment approved', 'wp-rest-api-toolkit' ),
		);
		if ( class_exists( 'WooCommerce' ) ) {
			$e['order_status'] = __( 'WooCommerce order status changed', 'wp-rest-api-toolkit' );
		}
		return $e;
	}

	/**
	 * Register.
	 */
	public function register(): void {
		add_action( self::HOOK, array( __CLASS__, 'deliver' ), 10, 3 );
		if ( ! self::has_enabled() ) {
			return;
		}
		add_action( 'transition_post_status', array( __CLASS__, 'on_post_status' ), 10, 3 );
		add_action( 'user_register', static fn( $id ) => self::dispatch( 'user_registered', self::user_payload( (int) $id ) ) );
		add_action( 'comment_post', array( __CLASS__, 'on_comment' ), 10, 2 );
		add_action( 'transition_comment_status', array( __CLASS__, 'on_comment_status' ), 10, 3 );
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'on_order' ), 10, 3 );
	}

	/**
	 * AJAX.
	 */
	public function register_ajax(): void {
		Ajax::add( 'webhooks_list', array( $this, 'ajax_list' ) );
		Ajax::add( 'webhook_save', array( $this, 'ajax_save' ) );
		Ajax::add( 'webhook_delete', array( $this, 'ajax_delete' ) );
		Ajax::add( 'webhook_test', array( $this, 'ajax_test' ) );
	}

	/**
	 * Any enabled webhook? Cached in an autoloaded option to avoid a query on every load.
	 */
	public static function has_enabled(): bool {
		return (bool) get_option( 'wprat_webhooks_active', false );
	}

	/**
	 * Refresh the "active" flag.
	 */
	private static function sync_flag(): void {
		global $wpdb;
		$n = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Database::table( 'webhooks' ) . ' WHERE enabled = 1' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
		update_option( 'wprat_webhooks_active', $n > 0 ? 1 : 0, true );
	}

	/**
	 * Post status transitions.
	 *
	 * @param string   $new_status New.
	 * @param string   $old_status Old.
	 * @param \WP_Post $post       Post.
	 */
	public static function on_post_status( $new_status, $old_status, $post ): void {
		if ( ! $post instanceof \WP_Post || wp_is_post_revision( $post ) || wp_is_post_autosave( $post ) ) {
			return;
		}
		$type = get_post_type_object( $post->post_type );
		if ( ! $type || ! $type->public ) {
			return;
		}
		if ( 'publish' === $new_status && 'publish' !== $old_status ) {
			self::dispatch( 'post_published', self::post_payload( $post ) );
		} elseif ( 'publish' === $new_status && 'publish' === $old_status ) {
			// Avoid duplicates within one request (save_post fires the transition more than once with blocks).
			static $sent = array();
			if ( isset( $sent[ $post->ID ] ) ) {
				return;
			}
			$sent[ $post->ID ] = true;
			self::dispatch( 'post_updated', self::post_payload( $post ) );
		} elseif ( 'trash' === $new_status && 'publish' === $old_status ) {
			self::dispatch( 'post_deleted', self::post_payload( $post ) );
		}
	}

	/**
	 * New approved comment.
	 *
	 * @param int        $id       Comment ID.
	 * @param int|string $approved Approved flag.
	 */
	public static function on_comment( $id, $approved ): void {
		if ( 1 === (int) $approved ) {
			self::dispatch( 'comment_posted', self::comment_payload( (int) $id ) );
		}
	}

	/**
	 * Comment approved later.
	 *
	 * @param string      $new_status New.
	 * @param string      $old_status Old.
	 * @param \WP_Comment $comment    Comment.
	 */
	public static function on_comment_status( $new_status, $old_status, $comment ): void {
		if ( 'approved' === $new_status && 'approved' !== $old_status && $comment instanceof \WP_Comment ) {
			self::dispatch( 'comment_posted', self::comment_payload( (int) $comment->comment_ID ) );
		}
	}

	/**
	 * Woo order status.
	 *
	 * @param int    $id   Order ID.
	 * @param string $from From.
	 * @param string $to   To.
	 */
	public static function on_order( $id, $from, $to ): void {
		$order = function_exists( 'wc_get_order' ) ? wc_get_order( $id ) : null;
		self::dispatch(
			'order_status',
			array(
				'id'       => (int) $id,
				'from'     => (string) $from,
				'to'       => (string) $to,
				'total'    => $order ? (string) $order->get_total() : '',
				'currency' => $order ? (string) $order->get_currency() : '',
				'items'    => $order ? count( $order->get_items() ) : 0,
			)
		);
	}

	/**
	 * Post payload (public fields only).
	 *
	 * @param \WP_Post $post Post.
	 */
	public static function post_payload( \WP_Post $post ): array {
		return array(
			'id'       => $post->ID,
			'type'     => $post->post_type,
			'status'   => $post->post_status,
			'title'    => get_the_title( $post ),
			'slug'     => $post->post_name,
			'link'     => get_permalink( $post ),
			'excerpt'  => wp_strip_all_tags( get_the_excerpt( $post ) ),
			'author'   => (int) $post->post_author,
			'date_gmt' => $post->post_date_gmt,
			'modified' => $post->post_modified_gmt,
			'rest_url' => rest_url( rest_get_route_for_post( $post ) ),
		);
	}

	/**
	 * User payload (no e-mail address or other personal data beyond the display name).
	 *
	 * @param int $id User ID.
	 */
	public static function user_payload( int $id ): array {
		$u = get_userdata( $id );
		return array(
			'id'           => $id,
			'display_name' => $u ? $u->display_name : '',
			'roles'        => $u ? array_values( $u->roles ) : array(),
			'registered'   => $u ? $u->user_registered : '',
		);
	}

	/**
	 * Comment payload.
	 *
	 * @param int $id Comment ID.
	 */
	public static function comment_payload( int $id ): array {
		$c = get_comment( $id );
		return array(
			'id'      => $id,
			'post_id' => $c ? (int) $c->comment_post_ID : 0,
			'author'  => $c ? $c->comment_author : '',
			'excerpt' => $c ? wp_trim_words( wp_strip_all_tags( $c->comment_content ), 30 ) : '',
			'link'    => $c ? get_comment_link( $c ) : '',
		);
	}

	/**
	 * Queue deliveries for every enabled webhook listening to an event.
	 *
	 * @param string $event   Event.
	 * @param array  $payload Data.
	 * @return int Number queued.
	 */
	public static function dispatch( string $event, array $payload ): int {
		global $wpdb;
		$hooks = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . Database::table( 'webhooks' ) . ' WHERE enabled = 1 AND event = %s', $event ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
		$body  = array(
			'event'     => $event,
			'site'      => home_url( '/' ),
			'timestamp' => time(),
			'data'      => $payload,
		);
		foreach ( (array) $hooks as $id ) {
			wp_schedule_single_event( time(), self::HOOK, array( (int) $id, $body, 0 ) );
		}
		if ( $hooks && ! wp_doing_cron() && function_exists( 'spawn_cron' ) ) {
			spawn_cron();
		}
		return count( (array) $hooks );
	}

	/**
	 * Signature header value.
	 *
	 * @param string $json   Body.
	 * @param string $secret Secret.
	 */
	public static function signature( string $json, string $secret ): string {
		return 'sha256=' . hash_hmac( 'sha256', $json, $secret );
	}

	/**
	 * Deliver one webhook (cron callback). Retries once after 5 minutes on failure.
	 *
	 * @param int   $id      Webhook ID.
	 * @param array $body    Payload.
	 * @param int   $attempt Attempt number.
	 * @return array Result.
	 */
	public static function deliver( $id, $body, $attempt = 0 ): array {
		global $wpdb;
		$hook = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Database::table( 'webhooks' ) . ' WHERE id = %d', (int) $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
		if ( ! $hook ) {
			return array( 'error' => 'missing' );
		}
		$json = (string) wp_json_encode( $body );
		$r    = Security::post_json(
			$hook->url,
			(array) $body,
			array(
				'X-WPRAT-Event'     => (string) ( $body['event'] ?? '' ),
				'X-WPRAT-Signature' => self::signature( $json, (string) $hook->secret ),
				'X-WPRAT-Delivery'  => wp_generate_uuid4(),
			)
		);
		$ok   = $r['status'] >= 200 && $r['status'] < 300;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			Database::table( 'deliveries' ),
			array(
				'webhook_id'   => (int) $id,
				'event'        => substr( (string) ( $body['event'] ?? '' ), 0, 60 ),
				'status_code'  => (int) $r['status'],
				'duration_ms'  => (float) $r['duration_ms'],
				'error'        => substr( (string) $r['error'], 0, 255 ),
				'payload_size' => strlen( $json ),
				'created_at'   => Database::now(),
			)
		);
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			Database::table( 'webhooks' ),
			array(
				'last_status'  => (int) $r['status'],
				'last_sent_at' => Database::now(),
			),
			array( 'id' => (int) $id )
		);
		if ( ! $ok && (int) $attempt < 1 && 'test' !== ( $body['event'] ?? '' ) ) {
			wp_schedule_single_event( time() + 5 * MINUTE_IN_SECONDS, self::HOOK, array( (int) $id, $body, (int) $attempt + 1 ) );
		}
		return $r;
	}

	/**
	 * List hooks with stats (secrets are never sent back to the browser).
	 */
	public static function all(): array {
		global $wpdb;
		$d    = Database::table( 'deliveries' );
		$rows = $wpdb->get_results( 'SELECT id, name, event, url, enabled, last_status, last_sent_at, created_at FROM ' . Database::table( 'webhooks' ) . ' ORDER BY id DESC', ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
		$rows = is_array( $rows ) ? $rows : array();
		foreach ( $rows as &$r ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
			$r['recent'] = $wpdb->get_results( $wpdb->prepare( "SELECT event, status_code, duration_ms, error, created_at FROM {$d} WHERE webhook_id = %d ORDER BY id DESC LIMIT 10", $r['id'] ), ARRAY_A );
		}
		return $rows;
	}

	/**
	 * AJAX: list.
	 */
	public function ajax_list(): void {
		wp_send_json_success(
			array(
				'items'  => self::all(),
				'events' => self::events(),
			)
		);
	}

	/**
	 * AJAX: save. A signing secret is generated on create and shown once.
	 */
	public function ajax_save(): void {
		global $wpdb;
		$name  = Ajax::text( 'name' );
		$event = Ajax::text( 'event' );
		$url   = esc_url_raw( trim( (string) Ajax::raw( 'url' ) ), array( 'https', 'http' ) );
		if ( '' === $name || ! isset( self::events()[ $event ] ) || '' === $url ) {
			wp_send_json_error( array( 'message' => __( 'Enter a name, event and destination URL.', 'wp-rest-api-toolkit' ) ), 400 );
		}
		$valid = Security::validate_destination( $url );
		if ( is_wp_error( $valid ) ) {
			wp_send_json_error( array( 'message' => $valid->get_error_message() ), 400 );
		}
		$data   = array(
			'name'    => substr( $name, 0, 190 ),
			'event'   => $event,
			'url'     => $url,
			'enabled' => rest_sanitize_boolean( Ajax::text( 'enabled', '1' ) ) ? 1 : 0,
		);
		$id     = Ajax::int( 'id' );
		$secret = null;
		if ( $id ) {
			$wpdb->update( Database::table( 'webhooks' ), $data, array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		} else {
			$secret             = 'whsec_' . wp_generate_password( 40, false, false );
			$data['secret']     = $secret;
			$data['created_at'] = Database::now();
			$wpdb->insert( Database::table( 'webhooks' ), $data ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$id = (int) $wpdb->insert_id;
		}
		self::sync_flag();
		wp_send_json_success(
			array(
				'id'      => $id,
				'secret'  => $secret,
				'items'   => self::all(),
				'message' => __( 'Webhook saved.', 'wp-rest-api-toolkit' ),
			)
		);
	}

	/**
	 * AJAX: delete.
	 */
	public function ajax_delete(): void {
		global $wpdb;
		$id = Ajax::int( 'id' );
		$wpdb->delete( Database::table( 'webhooks' ), array( 'id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete( Database::table( 'deliveries' ), array( 'webhook_id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		self::sync_flag();
		wp_send_json_success(
			array(
				'items'   => self::all(),
				'message' => __( 'Webhook deleted.', 'wp-rest-api-toolkit' ),
			)
		);
	}

	/**
	 * AJAX: send a test delivery now.
	 */
	public function ajax_test(): void {
		if ( ! Security::rate_limit( 'whtest|' . get_current_user_id(), 10, HOUR_IN_SECONDS ) ) {
			wp_send_json_error( array( 'message' => __( 'Too many test deliveries. Try again later.', 'wp-rest-api-toolkit' ) ), 429 );
		}
		$r = self::deliver(
			Ajax::int( 'id' ),
			array(
				'event'     => 'test',
				'site'      => home_url( '/' ),
				'timestamp' => time(),
				'data'      => array( 'message' => 'Test delivery from WP REST API Toolkit' ),
			)
		);
		wp_send_json_success(
			array(
				'result' => $r,
				'items'  => self::all(),
			)
		);
	}
}
