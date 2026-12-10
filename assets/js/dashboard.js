/**
 * Dashboard screen.
 */
/* global jQuery, WPRATApp */
( function ( $, App ) {
	'use strict';

	const C = App.charts.COLORS;
	let state = { range: App.cfg.dashboardRange || '7d' };
	let last = null;

	function load() {
		App.statSkeleton( '#wprat-dash-cards', 6 );
		App.api( 'dashboard_stats', state ).then( render ).catch( App.error );
	}

	function render( d ) {
		last = d;
		$( '#wprat-dash-empty' ).prop( 'hidden', d.has_data );
		$( '#wprat-dash-content' ).prop( 'hidden', ! d.has_data );
		if ( ! d.has_data ) {
			if ( ! d.logging ) {
				$( '#wprat-dash-empty p' ).text( 'API logging is disabled in Settings, so no statistics are being recorded.' );
			}
			return;
		}
		const c = d.cards;
		$( '#wprat-dash-cards' ).html(
			App.stat( 'Total requests', App.num( c.total ), { hint: 'in selected range' } ) +
			App.stat( 'Successful', App.num( c.success ), { variant: 'success', hint: c.success_rate === null ? '' : c.success_rate + '% success rate' } ) +
			App.stat( 'Failed', App.num( c.failed ), { variant: c.failed ? 'danger' : '', hint: '4xx and 5xx' } ) +
			App.stat( 'Avg response time', App.esc( App.ms( c.avg_ms ) ), { hint: c.slow ? c.slow + ' slow requests' : 'no slow requests' } ) +
			App.stat( 'Requests today', App.num( c.today ), { hint: 'since 00:00 UTC' } ) +
			App.stat( 'Requests this week', App.num( c.week ), { hint: 'last 7 days' } )
		);
		draw();
		renderTables( d );
	}

	function draw() {
		if ( ! last || ! last.has_data ) {
			return;
		}
		const d = last;
		const labels = d.series.map( ( s ) => s.label );
		const act = [
			{ name: 'Successful', color: C.success, values: d.series.map( ( s ) => s.success ), area: true },
			{ name: 'Failed', color: C.danger, values: d.series.map( ( s ) => s.failed ) },
		];
		App.charts.line( '#wprat-chart-activity', { labels, series: act, label: 'Request activity' } );
		App.charts.legend( '#wprat-activity-legend', act );
		App.charts.donut( '#wprat-chart-success', {
			segments: [
				{ label: 'Successful', value: d.cards.success, color: C.success },
				{ label: 'Failed', value: d.cards.failed, color: C.danger },
			],
			center: d.cards.success_rate === null ? '–' : d.cards.success_rate + '%',
			sub: 'success',
			label: 'Success vs failure',
		} );
		App.charts.line( '#wprat-chart-latency', {
			labels,
			series: [ { name: 'Avg', color: C.secondary, values: d.series.map( ( s ) => s.avg_ms ), area: false } ],
			format: ( v ) => App.ms( v ),
			label: 'Response time trend',
			emptyText: 'No timing data in this range',
		} );
		const clsColor = { '1xx': C.muted, '2xx': C.success, '3xx': C.secondary, '4xx': C.warning, '5xx': C.danger };
		App.charts.bars( '#wprat-chart-status', {
			items: d.status.slice( 0, 10 ).map( ( s ) => ( { label: String( s.code ), value: s.count, color: clsColor[ Math.floor( s.code / 100 ) + 'xx' ] || C.muted } ) ),
			label: 'HTTP status distribution',
		} );
	}

	function renderTables( d ) {
		App.charts.hbar( '#wprat-top-endpoints', {
			items: d.top.map( ( t ) => ( {
				value: t.count,
				color: t.errors ? C.warning : C.primary,
				html: App.method( t.method ) + ' <code title="' + App.esc( t.route ) + '">' + App.esc( t.route.length > 42 ? t.route.slice( 0, 40 ) + '…' : t.route ) + '</code>',
			} ) ),
			emptyText: 'No endpoint usage in this range',
		} );
		App.table( '#wprat-recent-errors', [
			{ key: 'status_code', label: 'Status', render: ( r ) => App.status( r.status_code ) },
			{ key: 'route', label: 'Endpoint', render: ( r ) => App.method( r.method ) + ' <span class="wprat-route">' + App.esc( r.route ) + '</span>' },
			{ key: 'error_message', label: 'Error', render: ( r ) => App.esc( r.error_code || r.error_message || '' ) },
			{ key: 'created_at', label: 'When', render: ( r ) => App.esc( App.ago( r.created_at ) ) },
		], d.errors, { emptyText: 'No errors in this range 🎉', onRow: ( r ) => ( window.location = App.cfg.adminUrl + '?page=wprat-logs&log=' + r.id ) } );
		App.table( '#wprat-recent-activity', [
			{ key: 'created_at', label: 'Time', render: ( r ) => App.esc( App.date( r.created_at ) ) },
			{ key: 'route', label: 'Endpoint', render: ( r ) => App.method( r.method ) + ' <span class="wprat-route">' + App.esc( r.route ) + '</span>' },
			{ key: 'status_code', label: 'Status', render: ( r ) => App.status( r.status_code ) },
			{ key: 'duration_ms', label: 'Duration', num: true, render: ( r ) => App.esc( App.ms( r.duration_ms ) ) },
			{ key: 'source', label: 'Source', render: ( r ) => App.badge( r.source === 'tester' ? 'tester' : 'live', r.source === 'tester' ? 'info' : 'neutral' ) },
		], d.recent, { onRow: ( r ) => ( window.location = App.cfg.adminUrl + '?page=wprat-logs&log=' + r.id ) } );
	}

	$( function () {
		App.rangeFilter( ( s ) => {
			state = { range: s.range, from: s.from, to: s.to };
			load();
		}, state.range );
		$( '#wprat-dash-refresh' ).on( 'click', load );
		$( document ).on( 'wprat:resize', draw );
		load();
	} );
}( jQuery, window.WPRATApp ) );
