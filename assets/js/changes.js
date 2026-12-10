/**
 * API change detector.
 */
/* global jQuery, WPRATApp */
( function ( $, App ) {
	'use strict';

	function routeList( title, routes, cls ) {
		if ( ! routes.length ) {
			return '';
		}
		return '<div class="wprat-change wprat-change--' + cls + '"><strong>' + App.esc( title ) + ' (' + routes.length + ')</strong><ul>' + routes.slice( 0, 200 ).map( ( r ) => '<li><span class="wprat-route">' + App.esc( r ) + '</span></li>' ).join( '' ) + ( routes.length > 200 ? '<li class="wprat-muted">…</li>' : '' ) + '</ul></div>';
	}

	function changed( list ) {
		if ( ! list.length ) {
			return '';
		}
		const parts = list.slice( 0, 200 ).map( ( c ) => {
			const bits = [];
			if ( c.methods_added.length ) {
				bits.push( '+ methods ' + c.methods_added.join( ', ' ) );
			}
			if ( c.methods_removed.length ) {
				bits.push( '− methods ' + c.methods_removed.join( ', ' ) );
			}
			if ( c.args_added.length ) {
				bits.push( '+ params ' + c.args_added.join( ', ' ) );
			}
			if ( c.args_removed.length ) {
				bits.push( '− params ' + c.args_removed.join( ', ' ) );
			}
			return '<li><span class="wprat-route">' + App.esc( c.route ) + '</span> <span class="wprat-muted">' + App.esc( bits.join( ' · ' ) ) + '</span></li>';
		} );
		return '<div class="wprat-change wprat-change--changed"><strong>Changed (' + list.length + ')</strong><ul>' + parts.join( '' ) + '</ul></div>';
	}

	function load() {
		App.loading( '#wprat-ch-list' );
		App.api( 'changes_list' ).then( ( d ) => {
			const $l = $( '#wprat-ch-list' ).empty();
			if ( ! d.items.length ) {
				App.empty( $l, 'No snapshot yet. Click "Check now" to take the first one.', 'backup' );
				return;
			}
			d.items.forEach( ( s, i ) => {
				const first = i === d.items.length - 1 && ! s.added.length && ! s.removed.length && ! s.changed.length;
				const breaking = s.removed.length || s.changed.some( ( c ) => c.methods_removed.length || c.args_removed.length );
				const $e = $( '<article class="wprat-change-entry"><header><span class="wprat-change-entry__when"></span><strong></strong> <span class="wprat-muted"></span> <span data-badge></span></header><div class="wprat-change-entry__body"></div></article>' );
				$e.find( '.wprat-change-entry__when' ).text( App.date( s.created_at ) );
				$e.find( 'strong' ).text( s.reason );
				$e.find( '.wprat-muted' ).text( s.route_count + ' routes' );
				$e.find( '[data-badge]' ).html( first ? App.badge( 'baseline', 'neutral' ) : breaking ? App.badge( 'breaking change', 'danger' ) : App.badge( 'additions', 'success' ) );
				$e.find( '.wprat-change-entry__body' ).html( first ? '<p class="wprat-muted">First snapshot — future changes are compared with this one.</p>' : routeList( 'Removed', s.removed, 'removed' ) + changed( s.changed ) + routeList( 'Added', s.added, 'added' ) );
				$l.append( $e );
			} );
		} ).catch( App.error );
	}

	$( function () {
		load();
		$( '#wprat-ch-snap' ).on( 'click', function () {
			const $b = $( this ).addClass( 'is-loading' );
			App.api( 'changes_snapshot' ).then( ( r ) => {
				App.toast( r.message, r.changed ? 'success' : 'info' );
				load();
			} ).catch( App.error ).finally( () => $b.removeClass( 'is-loading' ) );
		} );
	} );
}( jQuery, window.WPRATApp ) );
