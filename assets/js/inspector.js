/**
 * Request inspector screen.
 */
/* global jQuery, WPRATApp */
( function ( $, App ) {
	'use strict';

	let page = 1;

	function kvTable( obj ) {
		const rows = Object.keys( obj || {} ).map( ( k ) => ( { k: k, v: typeof obj[ k ] === 'object' ? JSON.stringify( obj[ k ] ) : obj[ k ] } ) );
		const $d = $( '<div></div>' );
		App.table( $d, [
			{ key: 'k', label: 'Name', render: ( r ) => '<code>' + App.esc( r.k ) + '</code>' },
			{ key: 'v', label: 'Value', render: ( r ) => ( r.v === '[REDACTED]' ? App.badge( 'REDACTED', 'warning' ) : App.esc( r.v ) ) },
		], rows, { emptyText: 'None' } );
		return $d;
	}

	function load() {
		App.loading( '#wprat-insp-table' );
		App.api( 'inspect_list', { page: page, search: $( '#wprat-insp-search' ).val(), status: $( '#wprat-insp-status' ).val() } ).then( ( d ) => {
			$( '#wprat-insp-enabled' ).prop( 'checked', d.enabled );
			$( '#wprat-insp-bodies' ).prop( 'checked', d.bodies ).prop( 'disabled', ! d.enabled );
			const $t = $( '#wprat-insp-table' );
			App.table( $t, [
				{ key: 'created_at', label: 'Time', render: ( r ) => App.esc( App.date( r.created_at ) ) },
				{ key: 'route', label: 'Request', render: ( r ) => App.method( r.method ) + ' <span class="wprat-route">' + App.esc( r.route ) + '</span>' },
				{ key: 'status_code', label: 'Status', render: ( r ) => App.status( r.status_code ) },
				{ key: 'duration_ms', label: 'Duration', num: true, render: ( r ) => App.esc( App.ms( r.duration_ms ) ) },
				{ key: 'response_size', label: 'Size', num: true, render: ( r ) => App.esc( App.bytes( r.response_size ) ) },
				{ key: 'source_ip', label: 'Client', render: ( r ) => App.esc( r.source_ip || '–' ) },
			], d.items, {
				onRow: ( r ) => show( r.id ),
				emptyText: d.enabled ? 'No requests inspected yet. New REST requests will appear here.' : 'Inspection is off. Turn it on above to start recording redacted request details.',
				emptyIcon: 'search',
			} );
			if ( d.total > d.per_page ) {
				App.pagination( $t, d.page, d.per_page, d.total, ( p ) => {
					page = p;
					load();
				} );
			}
		} ).catch( App.error );
	}

	function show( id ) {
		App.api( 'inspect_get', { id: id } ).then( ( r ) => {
			const meta = r.response_meta || {};
			const $b = $( '<div></div>' );
			const $dl = $( '<dl class="wprat-dl"></dl>' );
			const row = ( k, v ) => $dl.append( $( '<dt></dt>' ).text( k ), $( '<dd></dd>' ).html( v ) );
			row( 'Request', App.method( r.method ) + ' <code>' + App.esc( r.route ) + '</code>' );
			row( 'Matched route', '<code>' + App.esc( meta.matched || '–' ) + '</code>' );
			row( 'Status', App.status( r.status_code ) + ' <span class="wprat-muted">' + App.esc( ( App.cfg.statusMessages || {} )[ r.status_code ] || '' ) + '</span>' );
			row( 'Duration / size', App.esc( App.ms( r.duration_ms ) + ' • ' + App.bytes( r.response_size ) ) );
			row( 'User', App.esc( r.user ? r.user + ' (#' + r.user_id + ')' : 'anonymous' ) + ' • ' + App.esc( meta.auth_method || '' ) );
			row( 'Client', App.esc( ( r.source_ip || '–' ) + ' • ' + ( r.user_agent || '' ) ) );
			row( 'Request ID', '<code>' + App.esc( r.request_id ) + '</code>' );
			row( 'Time', App.esc( App.date( r.created_at ) ) );
			$b.append( $dl );
			if ( r.error_data ) {
				$b.append( '<div class="wprat-detail-section"><h4>Error</h4><pre class="wprat-code">' + App.highlight( r.error_data ) + '</pre></div>' );
			}
			const section = ( title, $content ) => $( '<div class="wprat-detail-section"></div>' ).append( $( '<h4></h4>' ).text( title ), $content );
			$b.append( section( 'Request headers (sanitized)', kvTable( r.request_headers ) ) );
			$b.append( section( 'Query parameters (sanitized)', kvTable( r.query_params ) ) );
			const body = ( text ) => {
				if ( ! meta.body_stored ) {
					return $( '<p class="wprat-help">Body capture was off for this request.</p>' );
				}
				if ( ! text ) {
					return $( '<p class="wprat-help">Empty body.</p>' );
				}
				let pretty = null;
				try {
					pretty = JSON.parse( text );
				} catch ( e ) {}
				return $( '<pre class="wprat-code wprat-code--wrap"></pre>' ).html( pretty !== null ? App.highlight( pretty ) : App.esc( text ) );
			};
			$b.append( section( 'Request body (sanitized)', body( r.request_body ) ) );
			$b.append( section( 'Response headers', kvTable( r.response_headers ) ) );
			$b.append( section( 'Response body (sanitized)', body( meta.body ) ) );
			App.modal( {
				title: 'Inspection #' + r.id,
				body: $b,
				wide: true,
				buttons: [
					{
						label: 'Delete',
						className: 'wprat-btn--danger-ghost',
						onClick: ( close ) => App.api( 'inspect_delete', { ids: [ r.id ] } ).then( () => {
							close();
							load();
						} ).catch( App.error ),
					},
					{ label: 'Close', className: 'wprat-btn--primary', onClick: ( c ) => c() },
				],
			} );
		} ).catch( App.error );
	}

	function toggle() {
		App.api( 'inspect_toggle', { enabled: $( '#wprat-insp-enabled' ).is( ':checked' ) ? '1' : '0', bodies: $( '#wprat-insp-bodies' ).is( ':checked' ) ? '1' : '0' } ).then( ( r ) => {
			$( '#wprat-insp-bodies' ).prop( 'disabled', ! r.enabled ).prop( 'checked', r.bodies );
			App.toast( r.message, 'success' );
		} ).catch( App.error );
	}

	$( function () {
		$( '#wprat-insp-enabled, #wprat-insp-bodies' ).on( 'change', toggle );
		$( '#wprat-insp-refresh' ).on( 'click', load );
		$( '#wprat-insp-status' ).on( 'change', () => {
			page = 1;
			load();
		} );
		let t;
		$( '#wprat-insp-search' ).on( 'input', () => {
			clearTimeout( t );
			t = setTimeout( () => {
				page = 1;
				load();
			}, 300 );
		} );
		$( '#wprat-insp-clear' ).on( 'click', () => App.confirm( 'Delete all inspection records?', { danger: true, confirmLabel: 'Delete all' } ).then( ( ok ) => ok && App.api( 'inspect_delete', { scope: 'all' } ).then( ( r ) => {
			App.toast( r.message, 'success' );
			load();
		} ).catch( App.error ) ) );
		load();
		if ( App.param( 'id' ) ) {
			show( App.param( 'id' ) );
		}
	} );
}( jQuery, window.WPRATApp ) );
