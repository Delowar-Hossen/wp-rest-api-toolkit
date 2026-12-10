/**
 * Authentication manager screen.
 */
/* global jQuery, WPRATApp */
( function ( $, App ) {
	'use strict';

	let users = [];
	const STATUS = { active: 'success', revoked: 'danger', expired: 'warning' };

	function loadStatus() {
		App.api( 'auth_status' ).then( ( d ) => {
			const $l = $( '#wprat-auth-status' ).attr( 'aria-busy', 'false' ).empty();
			d.checks.forEach( ( c ) => {
				$l.append( $( '<li></li>' ).html( '<span class="wprat-dot wprat-dot--' + App.esc( c.status ) + '"></span><div><strong></strong><div class="wprat-help"></div></div>' ) )
					.find( 'li' ).last().find( 'strong' ).text( c.label ).end().find( '.wprat-help' ).text( c.detail );
			} );
		} ).catch( App.error );
	}

	function renderCreds( items ) {
		App.table( '#wprat-cred-table', [
			{ key: 'name', label: 'Name', render: ( r ) => '<strong>' + App.esc( r.name ) + '</strong><br><code>' + App.esc( r.key_prefix ) + '</code>' },
			{ key: 'user', label: 'Acts as' },
			{ key: 'scope', label: 'Scope', render: ( r ) => App.badge( r.scope === 'read' ? 'Read only' : 'Read & write', r.scope === 'read' ? 'info' : 'warning' ) + ( r.allowed_namespaces.length ? '<br><span class="wprat-muted">' + App.esc( r.allowed_namespaces.join( ', ' ) ) + '</span>' : '' ) },
			{ key: 'status', label: 'Status', render: ( r ) => App.badge( r.status, STATUS[ r.status ] || 'neutral' ) },
			{ key: 'expires_at', label: 'Expires', render: ( r ) => ( r.expires_at ? App.esc( r.expires_at.slice( 0, 10 ) ) : '<span class="wprat-muted">never</span>' ) },
			{ key: 'last_used_at', label: 'Last used', render: ( r ) => ( r.last_used_at ? App.esc( App.ago( r.last_used_at ) ) + '<br><span class="wprat-muted">' + App.num( r.use_count ) + ' uses</span>' : '<span class="wprat-muted">never</span>' ) },
			{
				key: 'actions',
				label: '',
				render: ( r ) => ( r.can_manage
					? '<div class="wprat-inline">' +
						'<button type="button" class="wprat-link-btn" data-act="regenerate" data-id="' + r.id + '">Regenerate</button>' +
						( r.status === 'active' ? '<button type="button" class="wprat-link-btn wprat-link-btn--danger" data-act="revoke" data-id="' + r.id + '">Revoke</button>' : '' ) +
						'<button type="button" class="wprat-link-btn wprat-link-btn--danger" data-act="delete" data-id="' + r.id + '">Delete</button></div>'
					: '' ),
			},
		], items, { emptyText: 'No API keys yet. Create one for each integration that needs access.', emptyIcon: 'admin-network' } );
	}

	function loadCreds() {
		App.loading( '#wprat-cred-table' );
		App.api( 'cred_list' ).then( ( d ) => {
			users = d.users;
			renderCreds( d.items );
		} ).catch( App.error );
	}

	function newCred() {
		const $b = $(
			'<form>' +
			'<div class="wprat-form-row"><label for="c-name">Name</label><input id="c-name" class="wprat-input" maxlength="190" placeholder="e.g. Mobile app, Zapier"></div>' +
			'<div class="wprat-form-row"><label for="c-user">Acts as user</label><select id="c-user" class="wprat-select"></select></div>' +
			'<div class="wprat-form-row"><label for="c-scope">Scope</label><select id="c-scope" class="wprat-select"><option value="read">Read only (GET)</option><option value="read_write">Read & write</option></select></div>' +
			'<div class="wprat-form-row"><label for="c-ns">Namespaces</label><input id="c-ns" class="wprat-input" placeholder="wp/v2, wc/v3 (empty = all)"></div>' +
			'<div class="wprat-form-row"><label for="c-exp">Expires</label><input id="c-exp" type="date" class="wprat-input"></div>' +
			'<p class="wprat-help">The key gets exactly the capabilities of the selected user, further limited by scope and namespaces.</p>' +
			'</form>'
		);
		users.forEach( ( u ) => $b.find( '#c-user' ).append( $( '<option></option>' ).val( u.id ).text( u.login ) ) );
		$b.find( '#c-user' ).val( users.find( ( u ) => u.login === App.cfg.userLogin ) ? users.find( ( u ) => u.login === App.cfg.userLogin ).id : '' );
		const d = new Date( Date.now() + 90 * 864e5 );
		$b.find( '#c-exp' ).val( d.toISOString().slice( 0, 10 ) ).attr( 'min', new Date().toISOString().slice( 0, 10 ) );
		App.modal( {
			title: 'New API key',
			body: $b,
			buttons: [
				{ label: 'Cancel', className: 'wprat-btn--ghost', onClick: ( c ) => c() },
				{
					label: 'Create key',
					className: 'wprat-btn--primary',
					onClick: ( close, $btn ) => {
						$btn.addClass( 'is-loading' );
						App.api( 'cred_create', {
							name: $b.find( '#c-name' ).val(),
							user_id: $b.find( '#c-user' ).val(),
							scope: $b.find( '#c-scope' ).val(),
							allowed_namespaces: $b.find( '#c-ns' ).val(),
							expires_at: $b.find( '#c-exp' ).val(),
						} ).then( ( r ) => {
							close();
							renderCreds( r.items );
							showKey( r.message, r.token );
							loadStatus();
						} ).catch( App.error ).finally( () => $btn.removeClass( 'is-loading' ) );
					},
				},
			],
		} );
	}

	function showKey( message, token ) {
		const $extra = $( '<div><p class="wprat-help">Example:</p><pre class="wprat-code wprat-code--wrap"><code></code></pre></div>' );
		$extra.find( 'code' ).text( 'curl -H "Authorization: Bearer ' + token + '" ' + App.cfg.restUrl + 'wprat/v1/whoami' );
		App.showSecret( 'Copy your API key', message, token, $extra );
	}

	function credAction( act, id ) {
		const msgs = {
			revoke: [ 'Revoke this key? Integrations using it will stop working immediately.', 'Revoke' ],
			regenerate: [ 'Generate a new secret? The current key stops working immediately.', 'Regenerate' ],
			delete: [ 'Delete this key permanently?', 'Delete' ],
		};
		App.confirm( msgs[ act ][ 0 ], { danger: true, confirmLabel: msgs[ act ][ 1 ] } ).then( ( ok ) => {
			if ( ! ok ) {
				return;
			}
			App.api( 'cred_' + act, { id: id } ).then( ( r ) => {
				renderCreds( r.items );
				if ( r.token ) {
					showKey( r.message, r.token );
				} else {
					App.toast( r.message, 'success' );
				}
			} ).catch( App.error );
		} );
	}

	function loadAppPw() {
		App.loading( '#wprat-apppw' );
		App.api( 'apppw_list' ).then( ( d ) => {
			$( '#wprat-apppw-new' ).prop( 'disabled', ! d.available );
			if ( ! d.available ) {
				$( '#wprat-apppw' ).html( '<div class="wprat-notice wprat-notice--info"></div>' ).find( '.wprat-notice' ).text( d.reason );
				return;
			}
			App.table( '#wprat-apppw', [
				{ key: 'name', label: 'Name', render: ( r ) => '<strong>' + App.esc( r.name ) + '</strong>' },
				{ key: 'created', label: 'Created', render: ( r ) => App.esc( App.date( r.created ) ) },
				{ key: 'last_used', label: 'Last used', render: ( r ) => ( r.last_used ? App.esc( App.ago( r.last_used ) ) : '<span class="wprat-muted">never</span>' ) },
				{ key: 'last_ip', label: 'Last IP', render: ( r ) => App.esc( r.last_ip || '–' ) },
				{ key: 'uuid', label: '', render: ( r ) => '<button type="button" class="wprat-link-btn wprat-link-btn--danger" data-revoke-app="' + App.esc( r.uuid ) + '">Revoke</button>' },
			], d.items, { emptyText: 'You have no application passwords.' } );
		} ).catch( App.error );
	}

	function newAppPw() {
		const $b = $( '<div class="wprat-form-row"><label for="a-name">Name</label><input id="a-name" class="wprat-input" placeholder="e.g. Staging sync"></div>' );
		App.modal( {
			title: 'New application password',
			body: $b,
			buttons: [
				{ label: 'Cancel', className: 'wprat-btn--ghost', onClick: ( c ) => c() },
				{
					label: 'Create',
					className: 'wprat-btn--primary',
					onClick: ( close, $btn ) => {
						$btn.addClass( 'is-loading' );
						App.api( 'apppw_create', { name: $b.find( 'input' ).val() } ).then( ( r ) => {
							close();
							loadAppPw();
							const $extra = $( '<div><p class="wprat-help">Use with HTTP Basic auth:</p><pre class="wprat-code wprat-code--wrap"><code></code></pre></div>' );
							$extra.find( 'code' ).text( 'curl -u "' + r.username + ':' + r.password + '" ' + App.cfg.restUrl + 'wp/v2/users/me' );
							App.showSecret( 'Copy your application password', r.message, r.password, $extra );
						} ).catch( App.error ).finally( () => $btn.removeClass( 'is-loading' ) );
					},
				},
			],
		} );
	}

	$( function () {
		$( '#wprat-cred-new' ).on( 'click', newCred );
		$( '#wprat-cred-table' ).on( 'click', '[data-act]', function () {
			credAction( $( this ).data( 'act' ), $( this ).data( 'id' ) );
		} );
		$( '#wprat-apppw-new' ).on( 'click', newAppPw );
		$( '#wprat-apppw' ).on( 'click', '[data-revoke-app]', function () {
			const uuid = $( this ).data( 'revoke-app' );
			App.confirm( 'Revoke this application password?', { danger: true, confirmLabel: 'Revoke' } ).then( ( ok ) => ok && App.api( 'apppw_revoke', { uuid: uuid } ).then( ( r ) => {
				App.toast( r.message, 'success' );
				loadAppPw();
			} ).catch( App.error ) );
		} );
		loadStatus();
		loadCreds();
		loadAppPw();
	} );
}( jQuery, window.WPRATApp ) );
