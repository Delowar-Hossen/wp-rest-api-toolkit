<?php
/**
 * Collections: group saved requests, import Postman v2.1 / OpenAPI 3 files,
 * export a collection as Postman v2.1. Environments and the collection runner live
 * in the browser (variables can hold tokens, so they never reach the server).
 *
 * @package WPRAT
 */

namespace WPRAT\Modules;

use WPRAT\Admin\Ajax;
use WPRAT\Database;
use WPRAT\Helpers\Redactor;
use WPRAT\Helpers\Validator;

defined( 'ABSPATH' ) || exit;

/**
 * Collections.
 */
final class Collections {

	public const MAX_IMPORT = 300;

	/**
	 * AJAX.
	 */
	public function register_ajax(): void {
		Ajax::add( 'collection_import', array( $this, 'ajax_import' ) );
		Ajax::add( 'collection_export', array( $this, 'ajax_export' ) );
		Ajax::add( 'collection_rename', array( $this, 'ajax_rename' ) );
		Ajax::add( 'collection_delete', array( $this, 'ajax_delete' ) );
		Ajax::add( 'collection_requests', array( $this, 'ajax_requests' ) );
	}

	/**
	 * Insert a saved request row for the current user.
	 *
	 * @param string $collection Collection.
	 * @param array  $r          [name, method, url, headers(k=>v), query(k=>v), body_type, body, form].
	 */
	private static function insert( string $collection, array $r ): void {
		global $wpdb;
		$method = Validator::method( (string) ( $r['method'] ?? 'GET' ) ) ?? 'GET';
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			Database::table( 'saved' ),
			array(
				'user_id'      => get_current_user_id(),
				'name'         => substr( sanitize_text_field( (string) ( $r['name'] ?? $method ) ), 0, 190 ),
				'collection'   => substr( sanitize_text_field( $collection ), 0, 190 ),
				'sort_order'   => (int) ( $r['order'] ?? 0 ),
				'method'       => $method,
				'url'          => substr( trim( (string) ( $r['url'] ?? '' ) ), 0, 2000 ),
				'mode'         => 'auto',
				'headers'      => wp_json_encode( Redactor::headers( (array) ( $r['headers'] ?? array() ) ) ),
				'query_params' => wp_json_encode( array_map( 'sanitize_text_field', (array) ( $r['query'] ?? array() ) ) ),
				'body'         => wp_json_encode(
					array(
						'body'     => substr( (string) ( $r['body'] ?? '' ), 0, 65536 ),
						'form'     => array_map( 'sanitize_text_field', (array) ( $r['form'] ?? array() ) ),
						'username' => '',
					)
				),
				'body_type'    => in_array( $r['body_type'] ?? 'none', Request_Tester::BODY_TYPES, true ) ? $r['body_type'] : 'none',
				'auth_type'    => in_array( $r['auth_type'] ?? 'session', Request_Tester::AUTH_TYPES, true ) ? $r['auth_type'] : 'session',
				'tests'        => wp_json_encode( array() ),
				'created_at'   => Database::now(),
				'updated_at'   => Database::now(),
			)
		);
	}

	/**
	 * Flatten Postman v2.1 items (folders become "Collection / Folder").
	 *
	 * @param array  $items  Items.
	 * @param string $prefix Folder path.
	 * @param array  $out    Accumulator.
	 */
	private static function postman_items( array $items, string $prefix, array &$out ): void {
		foreach ( $items as $item ) {
			if ( count( $out ) >= self::MAX_IMPORT || ! is_array( $item ) ) {
				return;
			}
			if ( isset( $item['item'] ) && is_array( $item['item'] ) ) {
				self::postman_items( $item['item'], trim( $prefix . ' / ' . (string) ( $item['name'] ?? 'Folder' ), ' /' ), $out );
				continue;
			}
			$req = $item['request'] ?? null;
			if ( is_string( $req ) ) {
				$req = array(
					'url'    => $req,
					'method' => 'GET',
				);
			}
			if ( ! is_array( $req ) ) {
				continue;
			}
			$url     = is_array( $req['url'] ?? null ) ? (string) ( $req['url']['raw'] ?? '' ) : (string) ( $req['url'] ?? '' );
			$headers = array();
			foreach ( (array) ( $req['header'] ?? array() ) as $h ) {
				if ( is_array( $h ) && empty( $h['disabled'] ) && Validator::header_name( (string) ( $h['key'] ?? '' ) ) ) {
					$headers[ $h['key'] ] = (string) ( $h['value'] ?? '' );
				}
			}
			$body      = '';
			$body_type = 'none';
			$form      = array();
			$b         = is_array( $req['body'] ?? null ) ? $req['body'] : array();
			switch ( $b['mode'] ?? '' ) {
				case 'raw':
					$body      = (string) ( $b['raw'] ?? '' );
					$body_type = null !== json_decode( $body ) ? 'json' : 'raw';
					break;
				case 'urlencoded':
				case 'formdata':
					$body_type = 'urlencoded' === $b['mode'] ? 'form' : 'multipart';
					foreach ( (array) ( $b[ $b['mode'] ] ?? array() ) as $f ) {
						if ( is_array( $f ) && ( $f['type'] ?? 'text' ) === 'text' && empty( $f['disabled'] ) ) {
							$form[ (string) ( $f['key'] ?? '' ) ] = (string) ( $f['value'] ?? '' );
						}
					}
					break;
			}
			$auth  = (string) ( $req['auth']['type'] ?? '' );
			$out[] = array(
				'folder'    => $prefix,
				'name'      => (string) ( $item['name'] ?? $url ),
				'method'    => (string) ( $req['method'] ?? 'GET' ),
				'url'       => $url,
				'headers'   => Redactor::headers( $headers ),
				'body_type' => $body_type,
				'body'      => $body,
				'form'      => $form,
				'auth_type' => 'bearer' === $auth ? 'bearer' : ( 'basic' === $auth ? 'basic' : 'none' ),
			);
		}
	}

	/**
	 * Parse an import file.
	 *
	 * @param array $data Decoded JSON.
	 * @return array{name:string,requests:array}|\WP_Error
	 */
	public static function parse( array $data ) {
		// Postman v2.x collection.
		if ( isset( $data['info'] ) && isset( $data['item'] ) && is_array( $data['item'] ) ) {
			$reqs = array();
			self::postman_items( $data['item'], '', $reqs );
			return array(
				'name'     => (string) ( $data['info']['name'] ?? 'Imported collection' ),
				'requests' => $reqs,
			);
		}
		// OpenAPI 3.x.
		if ( isset( $data['openapi'] ) && isset( $data['paths'] ) && is_array( $data['paths'] ) ) {
			$base = (string) ( $data['servers'][0]['url'] ?? '{{base_url}}' );
			$reqs = array();
			foreach ( $data['paths'] as $path => $ops ) {
				foreach ( (array) $ops as $method => $op ) {
					if ( count( $reqs ) >= self::MAX_IMPORT || ! in_array( strtoupper( $method ), Validator::METHODS, true ) || ! is_array( $op ) ) {
						continue;
					}
					$query = array();
					foreach ( (array) ( $op['parameters'] ?? array() ) as $p ) {
						if ( is_array( $p ) && 'query' === ( $p['in'] ?? '' ) && ! empty( $p['required'] ) ) {
							$query[ (string) $p['name'] ] = '';
						}
					}
					$body  = '';
					$props = $op['requestBody']['content']['application/json']['schema']['properties'] ?? null;
					if ( is_array( $props ) ) {
						$example = array();
						foreach ( $props as $k => $schema ) {
							$example[ $k ] = $schema['default'] ?? ( ( $schema['type'] ?? '' ) === 'integer' ? 0 : '' );
						}
						$body = (string) wp_json_encode( $example, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
					}
					$reqs[] = array(
						'folder'    => (string) ( $op['tags'][0] ?? '' ),
						'name'      => (string) ( $op['summary'] ?? ( strtoupper( $method ) . ' ' . $path ) ),
						'method'    => strtoupper( $method ),
						'url'       => rtrim( $base, '/' ) . preg_replace( '/\{([A-Za-z0-9_]+)\}/', '{{$1}}', (string) $path ),
						'headers'   => array(),
						'query'     => $query,
						'body_type' => '' !== $body ? 'json' : 'none',
						'body'      => $body,
						'form'      => array(),
						'auth_type' => 'session',
					);
				}
			}
			return array(
				'name'     => (string) ( $data['info']['title'] ?? 'OpenAPI import' ),
				'requests' => $reqs,
			);
		}
		return new \WP_Error( 'wprat_import_format', __( 'Unsupported file. Import a Postman v2.1 collection or an OpenAPI 3 JSON file.', 'wp-rest-api-toolkit' ) );
	}

	/**
	 * AJAX: import.
	 */
	public function ajax_import(): void {
		$json = (string) Ajax::raw( 'json' );
		if ( strlen( $json ) > 5 * MB_IN_BYTES ) {
			wp_send_json_error( array( 'message' => __( 'The file is larger than 5 MB.', 'wp-rest-api-toolkit' ) ), 400 );
		}
		$data = json_decode( $json, true );
		if ( ! is_array( $data ) ) {
			wp_send_json_error( array( 'message' => __( 'The file is not valid JSON.', 'wp-rest-api-toolkit' ) ), 400 );
		}
		$parsed = self::parse( $data );
		if ( is_wp_error( $parsed ) ) {
			wp_send_json_error( array( 'message' => $parsed->get_error_message() ), 400 );
		}
		$name = '' !== Ajax::text( 'collection' ) ? Ajax::text( 'collection' ) : $parsed['name'];
		foreach ( $parsed['requests'] as $i => $r ) {
			$r['order'] = $i;
			self::insert( trim( $name . ( $r['folder'] ? ' / ' . $r['folder'] : '' ) ), $r );
		}
		wp_send_json_success(
			array(
				'count'   => count( $parsed['requests'] ),
				/* translators: 1: count, 2: name. */
				'message' => sprintf( __( 'Imported %1$d requests into "%2$s". Secrets in headers were not imported.', 'wp-rest-api-toolkit' ), count( $parsed['requests'] ), $name ),
			)
		);
	}

	/**
	 * Requests of a collection (for the runner and export).
	 *
	 * @param string $collection Collection name.
	 */
	public static function requests( string $collection ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . Database::table( 'saved' ) . ' WHERE user_id = %d AND (collection = %s OR collection LIKE %s) ORDER BY collection, sort_order, id', get_current_user_id(), $collection, $wpdb->esc_like( $collection . ' / ' ) . '%' ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$extra = json_decode( (string) $row['body'], true );
			$out[] = array(
				'id'         => (int) $row['id'],
				'name'       => $row['name'],
				'collection' => $row['collection'],
				'request'    => array(
					'method'    => $row['method'],
					'url'       => $row['url'],
					'mode'      => $row['mode'],
					'headers'   => \WPRAT\Helpers\Sanitizer::rows( (array) json_decode( (string) $row['headers'], true ) ),
					'query'     => \WPRAT\Helpers\Sanitizer::rows( (array) json_decode( (string) $row['query_params'], true ) ),
					'form'      => \WPRAT\Helpers\Sanitizer::rows( (array) ( $extra['form'] ?? array() ) ),
					'body_type' => $row['body_type'],
					'body'      => (string) ( $extra['body'] ?? '' ),
					'auth'      => array( 'type' => $row['auth_type'] ),
				),
				'tests'      => $row['tests'] ? (array) json_decode( (string) $row['tests'], true ) : array(),
			);
		}
		return $out;
	}

	/**
	 * AJAX: requests for the runner.
	 */
	public function ajax_requests(): void {
		wp_send_json_success( array( 'items' => self::requests( Ajax::text( 'collection' ) ) ) );
	}

	/**
	 * AJAX: export as Postman v2.1.
	 */
	public function ajax_export(): void {
		$name  = Ajax::text( 'collection' );
		$items = array();
		foreach ( self::requests( $name ) as $r ) {
			$req  = $r['request'];
			$body = null;
			if ( in_array( $req['body_type'], array( 'json', 'raw' ), true ) ) {
				$body = array(
					'mode' => 'raw',
					'raw'  => $req['body'],
				);
			} elseif ( in_array( $req['body_type'], array( 'form', 'multipart' ), true ) ) {
				$mode = 'form' === $req['body_type'] ? 'urlencoded' : 'formdata';
				$body = array(
					'mode' => $mode,
					$mode  => array_map(
						static fn( $f ) => array(
							'key'   => $f['key'],
							'value' => $f['value'],
							'type'  => 'text',
						),
						$req['form']
					),
				);
			}
			$entry = array(
				'name'    => $r['name'],
				'request' => array(
					'method' => $req['method'],
					'header' => array_map(
						static fn( $h ) => array(
							'key'   => $h['key'],
							'value' => $h['value'],
						),
						$req['headers']
					),
					'url'    => array( 'raw' => add_query_arg( array_column( $req['query'], 'value', 'key' ), $req['url'] ) ),
				),
			);
			if ( $body ) {
				$entry['request']['body'] = $body;
			}
			$items[] = $entry;
		}
		wp_send_json_success(
			array(
				'filename' => sanitize_file_name( ( $name ? $name : 'collection' ) . '.postman_collection.json' ),
				'content'  => wp_json_encode(
					array(
						'info' => array(
							'name'   => $name,
							'schema' => 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json',
						),
						'item' => $items,
					),
					JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
				),
			)
		);
	}

	/**
	 * AJAX: rename a collection (and its sub-folders).
	 */
	public function ajax_rename(): void {
		global $wpdb;
		$from = Ajax::text( 'from' );
		$to   = substr( Ajax::text( 'to' ), 0, 190 );
		if ( '' === $to ) {
			wp_send_json_error( array( 'message' => __( 'Enter a name.', 'wp-rest-api-toolkit' ) ), 400 );
		}
		$t = Database::table( 'saved' );
		$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET collection = %s WHERE user_id = %d AND collection = %s", $to, get_current_user_id(), $from ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET collection = CONCAT(%s, SUBSTRING(collection, %d)) WHERE user_id = %d AND collection LIKE %s", $to, strlen( $from ) + 1, get_current_user_id(), $wpdb->esc_like( $from . ' / ' ) . '%' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		wp_send_json_success( array( 'message' => __( 'Collection renamed.', 'wp-rest-api-toolkit' ) ) );
	}

	/**
	 * AJAX: delete a collection and its requests.
	 */
	public function ajax_delete(): void {
		global $wpdb;
		$name = Ajax::text( 'collection' );
		$t    = Database::table( 'saved' );
		$n    = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$t} WHERE user_id = %d AND (collection = %s OR collection LIKE %s)", get_current_user_id(), $name, $wpdb->esc_like( $name . ' / ' ) . '%' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		/* translators: %d: count. */
		wp_send_json_success( array( 'message' => sprintf( __( 'Deleted %d requests.', 'wp-rest-api-toolkit' ), $n ) ) );
	}
}
