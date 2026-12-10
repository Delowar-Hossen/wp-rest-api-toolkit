/**
 * JWT settings + sessions (Authentication screen).
 */
/* global jQuery, WPRATApp */
( function ( $, App ) {
	'use strict';

	function sessions( list ) {
		App.table( '#wprat-jwt-sessions', [
			{ key: 'user', label: 'User' },
			{ key: 'device', label: 'Device / app', render: ( r ) => App.esc( r.device || '–' ) },
			{ key: 'created_at', label: 'Signed in', render: ( r ) => App.esc( App.date( r.created_at ) ) },
			{ key: 'last_used_at', label: 'Last refresh', render: ( r ) => App.esc( r.last_used_at ? App.ago( r.last_used_at ) : 'never' ) },
			{ key: 'expires_at', label: 'Expires', render: ( r ) => App.esc( App.date( r.expires_at ) ) },
			{ key: 'id', label: '', render: () => '<button type="button" class="wprat-link-btn wprat-link-btn--danger">Revoke</button>' },
		], list, { emptyText: 'No active app sessions.', emptyIcon: 'smartphone' } );
		$( '#wprat-jwt-sessions tbody tr' ).each( function ( i ) {
			$( this ).find( 'button' ).on( 'click', () => App.api( 'jwt_revoke', { id: list[ i ].id } ).then( ( r ) => {
				App.toast( r.message, 'success' );
				sessions( r.sessions );
			} ).catch( App.error ) );
		} );
	}

	function usage( d ) {
		const u = d.urls;
		const $u = $( '#wprat-jwt-usage' ).empty();
		$u.append( '<p><strong>How apps use it</strong></p>' );
		$u.append( $( '<pre class="wprat-code wprat-code--wrap"></pre>' ).text(
			'# 1. Log in\nPOST ' + u.token + '\n{ "username": "…", "password": "…", "device": "My iPhone" }\n\n' +
			'# 2. Call the API\nAuthorization: Bearer <access_token>\n\n' +
			'# 3. When the access token expires\nPOST ' + u.refresh + '\n{ "refresh_token": "…" }\n\n' +
			'# Log out\nPOST ' + u.revoke + '\n{ "refresh_token": "…" }'
		) );
	}

	function load() {
		App.api( 'jwt_get' ).then( ( d ) => {
			$( '#wprat-jwt-enabled' ).prop( 'checked', !! d.config.enabled );
			$( '#wprat-jwt-access' ).val( String( d.config.access_ttl ) );
			$( '#wprat-jwt-refresh' ).val( String( d.config.refresh_ttl ) );
			$( '#wprat-jwt-state' ).html( d.config.enabled ? App.badge( 'on', 'success' ) : App.badge( 'off', 'neutral' ) );
			usage( d );
			sessions( d.sessions );
		} ).catch( App.error );
	}

	$( function () {
		if ( ! $( '#wprat-jwt' ).length ) {
			return;
		}
		load();
		$( '#wprat-jwt-save' ).on( 'click', function () {
			const $b = $( this ).addClass( 'is-loading' );
			App.api( 'jwt_save', { enabled: $( '#wprat-jwt-enabled' ).is( ':checked' ) ? 1 : 0, access_ttl: $( '#wprat-jwt-access' ).val(), refresh_ttl: $( '#wprat-jwt-refresh' ).val() } ).then( ( r ) => {
				App.toast( r.message, 'success' );
				load();
			} ).catch( App.error ).finally( () => $b.removeClass( 'is-loading' ) );
		} );
		$( '#wprat-jwt-rotate' ).on( 'click', () => App.confirm( 'Rotate the signing secret? Every app signed in with JWT is logged out and must log in again.', { danger: true, confirmLabel: 'Rotate secret' } ).then( ( ok ) => ok && App.api( 'jwt_rotate' ).then( ( r ) => {
			App.toast( r.message, 'success' );
			load();
		} ).catch( App.error ) ) );
	} );
}( jQuery, window.WPRATApp ) );
