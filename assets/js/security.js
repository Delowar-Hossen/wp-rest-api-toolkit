/**
 * Security monitor screen.
 */
/* global jQuery, WPRATApp */
( function ( $, App ) {
	'use strict';

	const C = App.charts.COLORS;
	let state = { range: '7d' };
	let evPage = 1;
	let last = null;
	const SEV = { info: 'info', warning: 'warning', critical: 'danger' };

	function load() {
		App.statSkeleton( '#wprat-sec-cards', 5 );
		App.api( 'security_overview', state ).then( ( d ) => {
			last = d;
			const x = d.exposure;
			const total = d.by_type.reduce( ( a, t ) => a + t.count, 0 );
			$( '#wprat-sec-cards' ).html(
				App.stat( 'Security events', App.num( total ), { hint: d.enabled ? 'in selected range' : 'monitoring disabled' } ) +
				App.stat( '401 / 403 responses', App.num( d.auth_failures ), { variant: d.auth_failures ? 'warning' : '' } ) +
				App.stat( 'Errors last hour', App.num( d.errors_last_hour ), { variant: d.spike ? 'danger' : '', hint: 'baseline ' + d.errors_hourly_baseline + '/h' + ( d.spike ? ' — spike!' : '' ) } ) +
				App.stat( 'Registered routes', App.num( x.route_count ), { hint: x.namespace_count + ' namespaces' } ) +
				App.stat( 'Routes without permission_callback', App.num( x.no_permission_cb.length ), { variant: x.no_permission_cb.length ? 'warning' : 'success' } )
			);
			const $r = $( '#wprat-sec-recs' ).empty();
			d.recommendations.forEach( ( rec ) => {
				const $li = $( '<li><span class="wprat-dot"></span><div></div></li>' );
				$li.find( '.wprat-dot' ).addClass( 'wprat-dot--' + rec.level );
				$li.find( 'div' ).text( rec.text );
				$r.append( $li );
			} );
			const $x = $( '#wprat-sec-exposure' ).empty();
			const $dl = $( '<dl class="wprat-dl"></dl>' );
			const row = ( k, v ) => $dl.append( $( '<dt></dt>' ).text( k ), $( '<dd></dd>' ).html( v ) );
			row( 'REST index (anonymous)', x.index_public ? App.badge( 'reachable', 'info' ) + ' <span class="wprat-muted">normal for WordPress</span>' : App.badge( 'restricted', 'neutral' ) );
			row( '/wp/v2/users (anonymous)', x.users_public ? App.badge( x.users_count + ( x.users_count === 1 ? ' user listed' : ' users listed' ), 'warning' ) : App.badge( 'not listing users', 'success' ) );
			row( 'Public write routes', x.public_write.length ? x.public_write.map( ( r ) => '<code>' + App.esc( r ) + '</code>' ).join( '<br>' ) : '<span class="wprat-muted">none</span>' );
			row( 'Missing permission_callback', x.no_permission_cb.length ? x.no_permission_cb.map( ( r ) => '<code>' + App.esc( r ) + '</code>' ).join( '<br>' ) : '<span class="wprat-muted">none</span>' );
			$x.append( $dl );
			App.table( '#wprat-sec-clients', [
				{ key: 'ip_display', label: 'Client (anonymised)', render: ( r ) => '<code>' + App.esc( r.ip_display ) + '</code>' },
				{ key: 'c', label: 'Events', num: true, render: ( r ) => App.num( r.c ) },
				{ key: 'last', label: 'Last seen', render: ( r ) => App.esc( App.ago( r.last ) ) },
			], d.top_clients, { emptyText: 'No failing clients in this range.' } );
			draw();
		} ).catch( App.error );
	}

	function draw() {
		if ( last ) {
			App.charts.hbar( '#wprat-sec-types', { items: last.by_type.map( ( t ) => ( { label: t.label, value: t.count, color: /fail|invalid|probe|repeated|denied/.test( t.type ) ? C.warning : C.secondary } ) ), emptyText: 'No security events in this range.' } );
		}
	}

	function loadEvents() {
		App.loading( '#wprat-sec-events' );
		App.api( 'security_events', { page: evPage, type: $( '#wprat-sec-type' ).val(), severity: $( '#wprat-sec-sev' ).val() } ).then( ( d ) => {
			const $s = $( '#wprat-sec-type' );
			if ( $s.find( 'option' ).length === 1 ) {
				Object.keys( d.types ).forEach( ( k ) => $s.append( $( '<option></option>' ).val( k ).text( d.types[ k ] ) ) );
			}
			const $t = $( '#wprat-sec-events' );
			App.table( $t, [
				{ key: 'created_at', label: 'Time', render: ( r ) => App.esc( App.date( r.created_at ) ) },
				{ key: 'severity', label: 'Severity', render: ( r ) => App.badge( r.severity, SEV[ r.severity ] ) },
				{ key: 'label', label: 'Event' },
				{ key: 'route', label: 'Request', render: ( r ) => ( r.route ? App.method( r.method ) + ' <span class="wprat-route">' + App.esc( r.route ) + '</span>' : '–' ) },
				{ key: 'message', label: 'Detail' },
				{ key: 'ip_display', label: 'Client', render: ( r ) => App.esc( r.ip_display || '–' ) },
			], d.items, { emptyText: 'No security events recorded.', emptyIcon: 'shield' } );
			if ( d.total > d.per_page ) {
				App.pagination( $t, d.page, d.per_page, d.total, ( p ) => {
					evPage = p;
					loadEvents();
				} );
			}
		} ).catch( App.error );
	}

	$( function () {
		App.rangeFilter( ( s ) => {
			state = { range: s.range, from: s.from, to: s.to };
			load();
		}, '7d' );
		$( '#wprat-sec-type, #wprat-sec-sev' ).on( 'change', () => {
			evPage = 1;
			loadEvents();
		} );
		$( document ).on( 'wprat:resize', draw );
		load();
		loadEvents();
	} );
}( jQuery, window.WPRATApp ) );
