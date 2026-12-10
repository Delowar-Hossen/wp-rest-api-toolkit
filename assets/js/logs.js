/**
 * Activity logs screen.
 */
/* global jQuery, WPRATApp */
( function ( $, App ) {
	'use strict';

	let page = 1;
	let sort = { by: 'id', order: 'DESC' };
	let selected = [];

	function filters() {
		const f = {};
		$( '#wprat-log-filters' ).serializeArray().forEach( ( p ) => {
			if ( p.value !== '' ) {
				f[ p.name ] = p.value;
			}
		} );
		return f;
	}

	function exportLinks() {
		const qs = $.param( filters() );
		$( '#wprat-export-csv' ).attr( 'href', App.cfg.exportCsv + ( qs ? '&' + qs : '' ) );
		$( '#wprat-export-json' ).attr( 'href', App.cfg.exportJson + ( qs ? '&' + qs : '' ) );
	}

	function load() {
		App.loading( '#wprat-log-table' );
		exportLinks();
		selected = [];
		$( '#wprat-log-bulk-delete' ).prop( 'disabled', true );
		App.api( 'logs_list', Object.assign( { page: page, per_page: 25, orderby: sort.by, order: sort.order }, filters() ) ).then( ( d ) => {
			const $t = $( '#wprat-log-table' ).attr( 'aria-busy', 'false' );
			App.table( $t, [
				{ key: 'created_at', label: 'Time', sortable: true, render: ( r ) => App.esc( App.date( r.created_at ) ) },
				{ key: 'method', label: 'Method', render: ( r ) => App.method( r.method ) },
				{ key: 'route', label: 'Endpoint', sortable: true, render: ( r ) => '<span class="wprat-route">' + App.esc( r.route ) + '</span>' + ( r.source === 'tester' ? ' ' + App.badge( 'tester', 'info' ) : '' ) },
				{ key: 'status_code', label: 'Status', sortable: true, render: ( r ) => App.status( r.status_code ) },
				{ key: 'duration_ms', label: 'Time', num: true, sortable: true, render: ( r ) => ( Number( r.is_slow ) ? '<span class="wprat-badge wprat-badge--warning">' + App.esc( App.ms( r.duration_ms ) ) + '</span>' : App.esc( App.ms( r.duration_ms ) ) ) },
				{ key: 'response_size', label: 'Size', num: true, sortable: true, render: ( r ) => App.esc( App.bytes( r.response_size ) ) },
				{ key: 'user', label: 'User', render: ( r ) => App.esc( r.user || '–' ) },
				{ key: 'error_message', label: 'Error', render: ( r ) => '<span class="wprat-muted">' + App.esc( r.error_code || '' ) + '</span>' },
			], d.items, {
				selectable: true,
				sort: sort,
				onSort: ( by, order ) => {
					sort = { by: by, order: order };
					load();
				},
				onSelect: ( ids ) => {
					selected = ids;
					$( '#wprat-log-bulk-delete' ).prop( 'disabled', ! ids.length ).text( ids.length ? 'Delete selected (' + ids.length + ')' : 'Delete selected' );
				},
				onRow: ( r ) => show( r.id ),
				emptyText: Object.keys( filters() ).length ? 'No log entries match these filters.' : 'No API requests have been logged yet.',
				emptyIcon: 'media-text',
			} );
			if ( d.total > d.per_page ) {
				App.pagination( $t, d.page, d.per_page, d.total, ( p ) => {
					page = p;
					load();
				} );
			} else if ( d.total ) {
				$t.append( $( '<div class="wprat-pagination"></div>' ).text( App.num( d.total ) + ' entries' ) );
			}
		} ).catch( App.error );
	}

	function show( id ) {
		App.api( 'logs_get', { id: id } ).then( ( r ) => {
			const $b = $( '<div></div>' );
			const $dl = $( '<dl class="wprat-dl"></dl>' );
			const row = ( k, v ) => $dl.append( $( '<dt></dt>' ).text( k ), $( '<dd></dd>' ).html( v ) );
			row( 'Log ID', App.esc( r.id ) );
			row( 'Request ID', '<code>' + App.esc( r.request_id ) + '</code>' );
			row( 'Time', App.esc( App.date( r.created_at ) ) + ' <span class="wprat-muted">(' + App.esc( r.created_at ) + ' UTC)</span>' );
			row( 'Request', App.method( r.method ) + ' <code>' + App.esc( r.route ) + '</code>' );
			row( 'Namespace', App.esc( r.namespace ) );
			row( 'Status', App.status( r.status_code ) + ' ' + App.esc( r.status_text ) );
			row( 'Meaning', App.esc( ( App.cfg.statusMessages || {} )[ r.status_code ] || '–' ) );
			row( 'Duration', App.esc( App.ms( r.duration_ms ) ) + ( Number( r.is_slow ) ? ' ' + App.badge( 'slow', 'warning' ) : '' ) );
			row( 'Response size', App.esc( App.bytes( r.response_size ) ) );
			if ( Number( r.db_queries ) || Number( r.memory_kb ) ) {
				row( 'Database queries', App.esc( App.num( r.db_queries ) ) + ( Number( r.db_queries ) > 50 ? ' ' + App.badge( 'many', 'warning' ) : '' ) );
				row( 'Memory added', App.esc( App.bytes( Number( r.memory_kb ) * 1024 ) ) );
			}
			if ( Number( r.cache_hit ) ) {
				row( 'Cache', App.badge( 'served from cache', 'success' ) );
			}
			row( 'User', App.esc( r.user ? r.user + ' (#' + r.user_id + ')' : 'anonymous' ) );
			row( 'Authentication', App.esc( r.auth_method || '–' ) );
			row( 'Source', App.esc( r.source ) );
			if ( r.error_code || r.error_message ) {
				row( 'Error', '<div class="wprat-resp-error"><strong>' + App.esc( r.error_code ) + '</strong> ' + App.esc( r.error_message ) + '</div>' );
			}
			$b.append( $dl );
			const buttons = [
				{ label: 'Delete', className: 'wprat-btn--danger-ghost', onClick: ( close ) => del( [ r.id ] ).then( close ) },
				{ label: 'Copy as JSON', onClick: () => App.copy( JSON.stringify( r, null, 2 ) ) },
			];
			if ( r.inspection_id ) {
				buttons.push( { label: 'Open inspection', onClick: () => ( window.location = App.cfg.adminUrl + '?page=wprat-inspector&id=' + r.inspection_id ) } );
			}
			if ( r.namespace.indexOf( 'external:' ) !== 0 ) {
				buttons.push( { label: 'Replay in tester', className: 'wprat-btn--primary', onClick: () => ( window.location = App.cfg.adminUrl + '?page=wprat-tester&method=' + r.method + '&url=' + encodeURIComponent( App.cfg.restUrl.replace( /\/$/, '' ) + r.route ) ) } );
			}
			App.modal( { title: 'Log entry #' + r.id, body: $b, wide: true, buttons: buttons } );
		} ).catch( App.error );
	}

	function del( ids ) {
		return App.confirm( 'Delete ' + ids.length + ' log entr' + ( ids.length === 1 ? 'y' : 'ies' ) + '?', { danger: true, confirmLabel: 'Delete' } ).then( ( ok ) => {
			if ( ! ok ) {
				return;
			}
			return App.api( 'logs_delete', { scope: 'ids', ids: ids } ).then( ( r ) => {
				App.toast( r.message, 'success' );
				load();
			} ).catch( App.error );
		} );
	}

	$( function () {
		// Prefill from URL (?status=errors, ?log=ID).
		[ 'status', 'route', 'method' ].forEach( ( k ) => App.param( k ) && $( '#wprat-log-filters [name="' + k + '"]' ).val( App.param( k ) ) );
		$( '#wprat-log-filters' ).on( 'submit', ( e ) => {
			e.preventDefault();
			page = 1;
			load();
		} ).on( 'reset', () => setTimeout( () => {
			page = 1;
			load();
		} ) );
		$( '#wprat-log-bulk-delete' ).on( 'click', () => selected.length && del( selected ) );
		$( '#wprat-log-delete-filtered' ).on( 'click', () => {
			const f = filters();
			const all = ! Object.keys( f ).length;
			App.confirm( all ? 'Delete ALL log entries? This cannot be undone.' : 'Delete every log entry matching the current filters?', { danger: true, confirmLabel: 'Delete' } ).then( ( ok ) => {
				if ( ! ok ) {
					return;
				}
				App.api( 'logs_delete', Object.assign( { scope: all ? 'all' : 'filtered' }, f ) ).then( ( r ) => {
					App.toast( r.message, 'success' );
					page = 1;
					load();
				} ).catch( App.error );
			} );
		} );
		load();
		if ( App.param( 'log' ) ) {
			show( App.param( 'log' ) );
		}
	} );
}( jQuery, window.WPRATApp ) );
