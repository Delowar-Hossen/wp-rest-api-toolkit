/**
 * WP REST API Toolkit — tiny dependency-free SVG charts (line, bars, donut, horizontal bars).
 * All labels are escaped. Colors follow the plugin palette.
 */
/* global jQuery, WPRATApp */
( function ( $, App ) {
	'use strict';

	const esc = App.esc;
	const NS = 'http://www.w3.org/2000/svg';
	const COLORS = { primary: '#2563EB', secondary: '#0EA5E9', accent: '#06B6D4', success: '#16A34A', warning: '#F59E0B', danger: '#DC2626', muted: '#94A3B8' };

	function niceMax( v ) {
		if ( v <= 0 ) {
			return 1;
		}
		const p = Math.pow( 10, Math.floor( Math.log10( v ) ) );
		const n = v / p;
		return ( n <= 1 ? 1 : n <= 2 ? 2 : n <= 5 ? 5 : 10 ) * p;
	}

	function shortLabel( l ) {
		// "2026-12-10 14:00" → "14:00", "2026-12-10" → "Dec 10".
		if ( /^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/.test( l ) ) {
			return l.slice( 11 );
		}
		if ( /^\d{4}-\d{2}-\d{2}$/.test( l ) ) {
			const d = new Date( l + 'T00:00:00Z' );
			return d.toLocaleDateString( undefined, { month: 'short', day: 'numeric', timeZone: 'UTC' } );
		}
		return l;
	}

	function tooltip( $el ) {
		let $t = $el.find( '.wprat-chart-tip' );
		if ( ! $t.length ) {
			$t = $( '<div class="wprat-chart-tip" hidden></div>' ).appendTo( $el );
		}
		return $t;
	}

	function empty( el, text ) {
		$( el ).html( '<div class="wprat-chart-empty">' + esc( text || ( window.WPRAT && window.WPRAT.i18n.noData ) || 'No data' ) + '</div>' );
	}

	/**
	 * Line / area chart.
	 * opts: { labels: [], series: [{name, color, values: [], area}], format: fn }
	 */
	function line( el, opts ) {
		const $el = $( el );
		const labels = opts.labels || [];
		const series = ( opts.series || [] ).filter( ( s ) => s.values && s.values.length );
		const all = [].concat( ...series.map( ( s ) => s.values.filter( ( v ) => v !== null ) ) );
		if ( ! labels.length || ! all.length || all.every( ( v ) => ! v ) ) {
			empty( el, opts.emptyText );
			return;
		}
		const W = Math.max( $el.width() || 600, 280 );
		const H = opts.height || 220;
		const pad = { t: 10, r: 10, b: 26, l: 44 };
		const iw = W - pad.l - pad.r;
		const ih = H - pad.t - pad.b;
		const max = niceMax( Math.max( ...all ) );
		const fmt = opts.format || ( ( v ) => App.num( Math.round( v ) ) );
		const x = ( i ) => pad.l + ( labels.length === 1 ? iw / 2 : ( i * iw ) / ( labels.length - 1 ) );
		const y = ( v ) => pad.t + ih - ( v / max ) * ih;

		let svg = '<svg viewBox="0 0 ' + W + ' ' + H + '" role="img" aria-label="' + esc( opts.label || 'Chart' ) + '">';
		svg += '<g class="wprat-axis">';
		for ( let i = 0; i <= 4; i++ ) {
			const v = ( max / 4 ) * i;
			svg += '<line class="wprat-grid-line" x1="' + pad.l + '" x2="' + ( W - pad.r ) + '" y1="' + y( v ) + '" y2="' + y( v ) + '"/>';
			svg += '<text x="' + ( pad.l - 6 ) + '" y="' + ( y( v ) + 3 ) + '" text-anchor="end">' + esc( fmt( v ) ) + '</text>';
		}
		const step = Math.ceil( labels.length / Math.max( 1, Math.floor( iw / 70 ) ) );
		labels.forEach( ( l, i ) => {
			if ( i % step === 0 || i === labels.length - 1 ) {
				svg += '<text x="' + x( i ) + '" y="' + ( H - 6 ) + '" text-anchor="middle">' + esc( shortLabel( l ) ) + '</text>';
			}
		} );
		svg += '</g>';
		series.forEach( ( s ) => {
			const color = s.color || COLORS.primary;
			let d = '';
			let started = false;
			s.values.forEach( ( v, i ) => {
				if ( v === null ) {
					started = false;
					return;
				}
				d += ( started ? 'L' : 'M' ) + x( i ).toFixed( 1 ) + ',' + y( v ).toFixed( 1 );
				started = true;
			} );
			if ( s.area && s.values.every( ( v ) => v !== null ) ) {
				svg += '<path d="' + d + 'L' + x( labels.length - 1 ) + ',' + y( 0 ) + 'L' + x( 0 ) + ',' + y( 0 ) + 'Z" fill="' + color + '" fill-opacity=".08"/>';
			}
			svg += '<path d="' + d + '" fill="none" stroke="' + color + '" stroke-width="2" stroke-linejoin="round" stroke-linecap="round"/>';
			// Isolated points (no neighbour on either side) are invisible as lines — draw them as dots.
			s.values.forEach( ( v, i ) => {
				const prev = i > 0 ? s.values[ i - 1 ] : null;
				const next = i < s.values.length - 1 ? s.values[ i + 1 ] : null;
				if ( v !== null && prev === null && next === null ) {
					svg += '<circle cx="' + x( i ) + '" cy="' + y( v ) + '" r="3.5" fill="' + color + '"/>';
				}
			} );
		} );
		// Hover columns.
		const cw = labels.length > 1 ? iw / ( labels.length - 1 ) : iw;
		labels.forEach( ( l, i ) => {
			svg += '<g class="wprat-col" data-i="' + i + '"><rect class="wprat-col-bg" x="' + ( x( i ) - cw / 2 ) + '" y="' + pad.t + '" width="' + cw + '" height="' + ih + '"/>';
			series.forEach( ( s ) => {
				if ( s.values[ i ] !== null ) {
					svg += '<circle class="wprat-hover-dot" cx="' + x( i ) + '" cy="' + y( s.values[ i ] ) + '" r="3.5" fill="' + ( s.color || COLORS.primary ) + '"/>';
				}
			} );
			svg += '</g>';
		} );
		svg += '</svg>';
		$el.html( svg );
		const $tip = tooltip( $el );
		$el.find( '.wprat-col' ).on( 'mouseenter', function () {
			const i = $( this ).data( 'i' );
			const rows = series.map( ( s ) => esc( s.name ) + ': <strong>' + esc( s.values[ i ] === null ? '–' : fmt( s.values[ i ] ) ) + '</strong>' );
			$tip.html( esc( labels[ i ] ) + '<br>' + rows.join( '<br>' ) ).css( { left: ( x( i ) / W ) * 100 + '%', top: pad.t + 10 } ).removeAttr( 'hidden' );
		} ).on( 'mouseleave', () => $tip.attr( 'hidden', true ) );
	}

	/**
	 * Vertical bar chart. opts: { items: [{label, value, color}], format }
	 */
	function bars( el, opts ) {
		const $el = $( el );
		const items = opts.items || [];
		if ( ! items.length ) {
			empty( el, opts.emptyText );
			return;
		}
		const W = Math.max( $el.width() || 500, 260 );
		const H = opts.height || 220;
		const pad = { t: 16, r: 8, b: 26, l: 40 };
		const iw = W - pad.l - pad.r;
		const ih = H - pad.t - pad.b;
		const max = niceMax( Math.max( ...items.map( ( i ) => i.value ) ) );
		const bw = Math.min( 48, ( iw / items.length ) * 0.65 );
		const gap = iw / items.length;
		let svg = '<svg viewBox="0 0 ' + W + ' ' + H + '" role="img" aria-label="' + esc( opts.label || 'Bar chart' ) + '"><g class="wprat-axis">';
		for ( let i = 0; i <= 4; i++ ) {
			const v = ( max / 4 ) * i;
			const yy = pad.t + ih - ( v / max ) * ih;
			svg += '<line class="wprat-grid-line" x1="' + pad.l + '" x2="' + ( W - pad.r ) + '" y1="' + yy + '" y2="' + yy + '"/><text x="' + ( pad.l - 6 ) + '" y="' + ( yy + 3 ) + '" text-anchor="end">' + esc( App.num( Math.round( v ) ) ) + '</text>';
		}
		items.forEach( ( it, i ) => {
			const cx = pad.l + gap * i + gap / 2;
			svg += '<text x="' + cx + '" y="' + ( H - 6 ) + '" text-anchor="middle">' + esc( it.label ) + '</text>';
		} );
		svg += '</g>';
		items.forEach( ( it, i ) => {
			const h = ( it.value / max ) * ih;
			const cx = pad.l + gap * i + gap / 2;
			svg += '<rect class="wprat-bar" x="' + ( cx - bw / 2 ) + '" y="' + ( pad.t + ih - h ) + '" width="' + bw + '" height="' + Math.max( h, 1 ) + '" rx="4" fill="' + ( it.color || COLORS.primary ) + '"><title>' + esc( it.label + ': ' + App.num( it.value ) ) + '</title></rect>';
			svg += '<text x="' + cx + '" y="' + ( pad.t + ih - h - 4 ) + '" text-anchor="middle" font-size="10.5" fill="#0F172A">' + esc( App.num( it.value ) ) + '</text>';
		} );
		$el.html( svg + '</svg>' );
	}

	/**
	 * Donut. opts: { segments: [{label, value, color}], center, sub }
	 */
	function donut( el, opts ) {
		const segs = ( opts.segments || [] ).filter( ( s ) => s.value > 0 );
		const total = segs.reduce( ( a, s ) => a + s.value, 0 );
		if ( ! total ) {
			empty( el, opts.emptyText );
			return;
		}
		const R = 70;
		const r = 48;
		let a0 = -Math.PI / 2;
		let svg = '<svg viewBox="0 0 180 180" width="180" height="180" role="img" aria-label="' + esc( opts.label || 'Donut chart' ) + '">';
		segs.forEach( ( s ) => {
			const frac = s.value / total;
			const a1 = a0 + frac * Math.PI * 2 - ( segs.length > 1 ? 0.0001 : 0 );
			if ( frac >= 0.9999 ) {
				svg += '<circle cx="90" cy="90" r="' + ( ( R + r ) / 2 ) + '" fill="none" stroke="' + s.color + '" stroke-width="' + ( R - r ) + '"><title>' + esc( s.label + ': ' + App.num( s.value ) ) + '</title></circle>';
			} else {
				const large = a1 - a0 > Math.PI ? 1 : 0;
				const p = ( ang, rad ) => ( 90 + rad * Math.cos( ang ) ).toFixed( 2 ) + ',' + ( 90 + rad * Math.sin( ang ) ).toFixed( 2 );
				svg += '<path d="M' + p( a0, R ) + 'A' + R + ',' + R + ' 0 ' + large + ' 1 ' + p( a1, R ) + 'L' + p( a1, r ) + 'A' + r + ',' + r + ' 0 ' + large + ' 0 ' + p( a0, r ) + 'Z" fill="' + s.color + '"><title>' + esc( s.label + ': ' + App.num( s.value ) ) + '</title></path>';
			}
			a0 = a1;
		} );
		svg += '<text class="wprat-donut-center" x="90" y="92" text-anchor="middle">' + esc( opts.center || '' ) + '</text>';
		svg += '<text class="wprat-donut-sub" x="90" y="110" text-anchor="middle">' + esc( opts.sub || '' ) + '</text></svg>';
		let legend = '<div class="wprat-legend" style="flex-direction:column">';
		segs.forEach( ( s ) => {
			legend += '<span><i style="background:' + s.color + '"></i>' + esc( s.label ) + ' — <strong>' + esc( App.num( s.value ) ) + '</strong> (' + Math.round( ( s.value / total ) * 100 ) + '%)</span>';
		} );
		$( el ).html( '<div class="wprat-donut-wrap">' + svg + legend + '</div></div>' );
	}

	/**
	 * Horizontal bars. opts: { items: [{label, value, color, html}], format }
	 */
	function hbar( el, opts ) {
		const items = opts.items || [];
		if ( ! items.length ) {
			empty( el, opts.emptyText );
			return;
		}
		const max = Math.max( ...items.map( ( i ) => i.value ) ) || 1;
		const fmt = opts.format || App.num;
		let h = '<div class="wprat-hbar">';
		items.forEach( ( it ) => {
			h += '<div>' + ( it.html || esc( it.label ) ) + '</div><div class="wprat-hbar__track"><div class="wprat-hbar__fill" style="width:' + ( ( it.value / max ) * 100 ).toFixed( 1 ) + '%;background:' + ( it.color || COLORS.primary ) + '"></div></div><div class="is-num"><strong>' + esc( fmt( it.value ) ) + '</strong></div>';
		} );
		$( el ).html( h + '</div>' );
	}

	function legend( el, series ) {
		$( el ).html( series.map( ( s ) => '<span><i style="background:' + s.color + '"></i>' + esc( s.name ) + '</span>' ).join( '' ) );
	}

	App.charts = { line, bars, donut, hbar, legend, COLORS };

	// Re-render charts on resize (debounced) — pages register their own redraw.
	let t;
	$( window ).on( 'resize', () => {
		clearTimeout( t );
		t = setTimeout( () => $( document ).trigger( 'wprat:resize' ), 200 );
	} );
}( jQuery, window.WPRATApp ) );
