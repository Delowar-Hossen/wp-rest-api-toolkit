/**
 * Response cache card (Performance screen).
 */
/* global jQuery, WPRATApp */
( function ( $, App ) {
	'use strict';

	let rules = [];

	function paintRules() {
		const $w = $( '#wprat-cache-rules' ).empty();
		rules.forEach( ( r, i ) => {
			const $row = $( '<div class="wprat-kv-row"><input class="wprat-input" placeholder="/wp/v2/posts"><input type="number" min="0" class="wprat-input wprat-input--sm" aria-label="Seconds"><button type="button" class="wprat-icon-btn" aria-label="Remove">×</button></div>' );
			$row.find( 'input' ).eq( 0 ).val( r.route ).on( 'input', function () {
				r.route = this.value;
			} );
			$row.find( 'input' ).eq( 1 ).val( r.ttl ).on( 'input', function () {
				r.ttl = Number( this.value );
			} );
			$row.find( 'button' ).on( 'click', () => {
				rules.splice( i, 1 );
				paintRules();
			} );
			$w.append( $row );
		} );
		if ( ! rules.length ) {
			$w.append( '<p class="wprat-muted">No per-route rules — the default time applies.</p>' );
		}
	}

	function load() {
		App.api( 'cache_get' ).then( ( d ) => {
			const c = d.config;
			const s = d.stats;
			rules = c.rules || [];
			$( '#wprat-cache-enabled' ).prop( 'checked', !! c.enabled );
			$( '#wprat-cache-ttl' ).val( c.ttl );
			$( '#wprat-cache-exclude' ).val( c.exclude );
			$( '#wprat-cache-state' ).html( c.enabled ? App.badge( 'on', 'success' ) : App.badge( 'off', 'neutral' ) );
			$( '#wprat-cache-stats' ).html(
				App.stat( 'Cache hit rate (24 h)', s.hit_rate === null ? '–' : s.hit_rate + '%', { hint: App.num( s.hits ) + ' of ' + App.num( s.requests ) + ' visitor GET requests' } ) +
				App.stat( 'Avg. time from cache', s.hit_ms === null ? '–' : App.ms( s.hit_ms ), { variant: s.hit_ms !== null ? 'success' : '' } ) +
				App.stat( 'Avg. time without cache', s.miss_ms === null ? '–' : App.ms( s.miss_ms ) )
			);
			paintRules();
		} ).catch( App.error );
	}

	$( function () {
		if ( ! $( '#wprat-cache' ).length ) {
			return;
		}
		load();
		$( '#wprat-cache-add' ).on( 'click', () => {
			rules.push( { route: '', ttl: 300 } );
			paintRules();
		} );
		$( '#wprat-cache-save' ).on( 'click', function () {
			const $b = $( this ).addClass( 'is-loading' );
			const cfg = { enabled: $( '#wprat-cache-enabled' ).is( ':checked' ) ? 1 : 0, ttl: Number( $( '#wprat-cache-ttl' ).val() ), exclude: $( '#wprat-cache-exclude' ).val(), rules: rules.filter( ( r ) => r.route ) };
			App.api( 'cache_save', { config: JSON.stringify( cfg ) } ).then( ( r ) => {
				App.toast( r.message, 'success' );
				load();
			} ).catch( App.error ).finally( () => $b.removeClass( 'is-loading' ) );
		} );
		$( '#wprat-cache-flush' ).on( 'click', () => App.api( 'cache_flush' ).then( ( r ) => App.toast( r.message, 'success' ) ).catch( App.error ) );
	} );
}( jQuery, window.WPRATApp ) );
