/**
 * Performance screen.
 */
/* global jQuery, WPRATApp */
( function ( $, App ) {
	'use strict';

	const C = App.charts.COLORS;
	let state = { range: '7d' };
	let last = null;
	const route = ( r ) => App.method( r.method ) + ' <span class="wprat-route">' + App.esc( r.route ) + '</span>';

	function load() {
		App.statSkeleton( '#wprat-perf-cards', 6 );
		App.api( 'performance_stats', state ).then( ( d ) => {
			last = d;
			$( '#wprat-perf-disabled' ).prop( 'hidden', d.enabled );
			$( '#wprat-perf-threshold' ).text( '≥ ' + App.ms( d.threshold ) );
			const s = d.summary;
			$( '#wprat-perf-cards' ).html(
				App.stat( 'Timed requests', App.num( s.requests ) ) +
				App.stat( 'Average', App.esc( App.ms( s.avg_ms ) ) ) +
				App.stat( 'Median (p50)', App.esc( App.ms( s.p50_ms ) ) ) +
				App.stat( '95th percentile', App.esc( App.ms( s.p95_ms ) ), { variant: s.p95_ms !== null && s.p95_ms >= d.threshold ? 'warning' : '' } ) +
				App.stat( 'Slowest', App.esc( App.ms( s.max_ms ) ) ) +
				App.stat( 'Slow requests', App.num( s.slow ), { variant: s.slow ? 'warning' : '', hint: 'over ' + App.ms( d.threshold ) } ) +
				App.stat( 'Errors', App.num( s.errors ), { variant: s.errors ? 'danger' : '' } ) +
				App.stat( 'Avg payload', App.esc( App.bytes( s.avg_size ) ) )
			);
			draw();
			App.table( '#wprat-perf-slowest', [
				{ key: 'route', label: 'Request', render: route },
				{ key: 'status_code', label: 'Status', render: ( r ) => App.status( r.status_code ) },
				{ key: 'duration_ms', label: 'Duration', num: true, render: ( r ) => '<strong>' + App.esc( App.ms( r.duration_ms ) ) + '</strong>' },
				{ key: 'created_at', label: 'When', render: ( r ) => App.esc( App.ago( r.created_at ) ) },
			], d.slowest, { emptyText: 'No slow requests in this range.', onRow: ( r ) => ( window.location = App.cfg.adminUrl + '?page=wprat-logs&log=' + r.id ) } );
			App.table( '#wprat-perf-failing', [
				{ key: 'route', label: 'Endpoint', render: route },
				{ key: 'errors', label: 'Errors', num: true, render: ( r ) => App.num( r.errors ) + ' / ' + App.num( r.c ) },
				{ key: 'rate', label: 'Error rate', num: true, render: ( r ) => App.badge( r.rate + '%', r.rate >= 50 ? 'danger' : 'warning' ) },
			], d.failing, { emptyText: 'No failing endpoints in this range.' } );
			App.table( '#wprat-perf-endpoints', [
				{ key: 'route', label: 'Endpoint', render: route },
				{ key: 'c', label: 'Requests', num: true, render: ( r ) => App.num( r.c ) },
				{ key: 'avg_ms', label: 'Avg', num: true, render: ( r ) => App.esc( App.ms( r.avg_ms ) ) },
				{ key: 'max_ms', label: 'Max', num: true, render: ( r ) => App.esc( App.ms( r.max_ms ) ) },
				{ key: 'slow', label: 'Slow', num: true, render: ( r ) => App.num( r.slow ) },
				{ key: 'errors', label: 'Errors', num: true, render: ( r ) => App.num( r.errors ) },
				{ key: 'avg_size', label: 'Avg size', num: true, render: ( r ) => App.esc( App.bytes( Math.round( r.avg_size ) ) ) },
			], d.endpoints, { emptyText: 'No timed requests in this range.' } );
		} ).catch( App.error );
	}

	function draw() {
		if ( ! last ) {
			return;
		}
		const series = [
			{ name: 'Average', color: C.primary, values: last.trend.map( ( t ) => t.avg_ms ), area: true },
			{ name: 'Max', color: C.warning, values: last.trend.map( ( t ) => t.max_ms ) },
		];
		App.charts.line( '#wprat-perf-trend', { labels: last.trend.map( ( t ) => t.label ), series: series, format: ( v ) => App.ms( v ), label: 'Response time trend' } );
		App.charts.legend( '#wprat-perf-legend', series );
	}

	$( function () {
		App.rangeFilter( ( s ) => {
			state = { range: s.range, from: s.from, to: s.to };
			load();
		}, '7d' );
		$( document ).on( 'wprat:resize', draw );
		load();
	} );
}( jQuery, window.WPRATApp ) );
