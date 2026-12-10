/**
 * Alerts screen.
 */
/* global jQuery, WPRATApp */
( function ( $, App ) {
	'use strict';

	const HELP = {
		error_spike: 'Server errors (5xx) in the last hour are far above normal.',
		attack: 'Many failed logins or invalid keys from the same client.',
		monitor_down: 'An uptime monitor goes down — and when it recovers.',
		slow: 'Average response time in the last hour is above the slow threshold.',
		api_changed: 'An update removed routes, methods or parameters your apps may use.',
	};

	function collect() {
		const rules = {};
		$( '[data-rule]' ).each( function () {
			rules[ $( this ).data( 'rule' ) ] = this.checked ? 1 : 0;
		} );
		return {
			emails: $( '#wprat-al-emails' ).val(),
			slack_url: $( '#wprat-al-slack' ).val(),
			webhook_url: $( '#wprat-al-webhook' ).val(),
			cooldown_min: Number( $( '#wprat-al-cool' ).val() ),
			weekly: $( '#wprat-al-weekly' ).is( ':checked' ) ? 1 : 0,
			rules: rules,
		};
	}

	function fill( d ) {
		const c = d.config;
		$( '#wprat-al-emails' ).val( c.emails ).attr( 'placeholder', d.admin_email );
		$( '#wprat-al-slack' ).val( c.slack_url );
		$( '#wprat-al-webhook' ).val( c.webhook_url );
		$( '#wprat-al-cool' ).val( c.cooldown_min );
		$( '#wprat-al-weekly' ).prop( 'checked', !! c.weekly );
		const $r = $( '#wprat-al-rules' ).empty();
		Object.keys( d.types ).forEach( ( k ) => {
			const $s = $( '<div class="wprat-setting"><label class="wprat-switch"><input type="checkbox"><span></span> <b></b></label><p class="wprat-help"></p></div>' );
			$s.find( 'input' ).attr( 'data-rule', k ).prop( 'checked', !! c.rules[ k ] );
			$s.find( 'b' ).text( d.types[ k ] );
			$s.find( '.wprat-help' ).text( HELP[ k ] || '' );
			$r.append( $s );
		} );
	}

	$( function () {
		App.api( 'alerts_get' ).then( fill ).catch( App.error );
		$( '#wprat-al-save' ).on( 'click', function () {
			const $b = $( this ).addClass( 'is-loading' );
			App.api( 'alerts_save', { config: JSON.stringify( collect() ) } ).then( ( r ) => App.toast( r.message, 'success' ) ).catch( App.error ).finally( () => $b.removeClass( 'is-loading' ) );
		} );
		$( '#wprat-al-test' ).on( 'click', function () {
			const $b = $( this ).addClass( 'is-loading' );
			App.api( 'alerts_save', { config: JSON.stringify( collect() ) } )
				.then( () => App.api( 'alerts_test' ) )
				.then( ( r ) => {
					const sent = Object.keys( r.result ).filter( ( k ) => r.result[ k ] === true );
					App.toast( r.message + ( sent.length ? ' (' + sent.join( ', ' ) + ')' : '' ), 'success' );
				} )
				.catch( App.error )
				.finally( () => $b.removeClass( 'is-loading' ) );
		} );
		$( '#wprat-al-preview' ).on( 'click', () => {
			App.api( 'alerts_weekly_preview' ).then( ( d ) => App.modal( { title: 'Weekly API report — preview', body: $( '<pre class="wprat-code wprat-code--wrap"></pre>' ).text( d.text ), wide: true, buttons: [ { label: 'Close', className: 'wprat-btn--ghost', onClick: ( c ) => c() } ] } ) ).catch( App.error );
		} );
	} );
}( jQuery, window.WPRATApp ) );
