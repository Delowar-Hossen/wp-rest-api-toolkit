/**
 * Outgoing webhooks.
 */
/* global jQuery, WPRATApp */
( function ( $, App ) {
	'use strict';

	let events = {};

	function render( items ) {
		App.table( '#wprat-wh-list', [
			{ key: 'name', label: 'Webhook', render: ( r ) => '<strong>' + App.esc( r.name ) + '</strong><br><code>' + App.esc( r.url ) + '</code>' },
			{ key: 'event', label: 'When', render: ( r ) => App.esc( events[ r.event ] || r.event ) },
			{ key: 'enabled', label: 'Status', render: ( r ) => ( Number( r.enabled ) ? App.badge( 'active', 'success' ) : App.badge( 'paused', 'neutral' ) ) },
			{ key: 'last', label: 'Last delivery', render: ( r ) => ( r.last_sent_at ? ( Number( r.last_status ) ? App.status( r.last_status ) : App.badge( 'failed', 'danger' ) ) + ' <span class="wprat-muted">' + App.esc( App.ago( r.last_sent_at ) ) + '</span>' : '<span class="wprat-muted">never</span>' ) },
			{ key: 'act', label: '', render: () => '<button type="button" class="wprat-link-btn" data-act="test">Send test</button> <button type="button" class="wprat-link-btn" data-act="log">Deliveries</button> <button type="button" class="wprat-link-btn" data-act="edit">Edit</button> <button type="button" class="wprat-link-btn wprat-link-btn--danger" data-act="del">Delete</button>' },
		], items, { emptyText: 'No webhooks yet.', emptyIcon: 'randomize' } );
		$( '#wprat-wh-list tbody tr' ).each( function ( i ) {
			const w = items[ i ];
			$( this ).find( '[data-act="edit"]' ).on( 'click', () => edit( w ) );
			$( this ).find( '[data-act="test"]' ).on( 'click', function () {
				const $b = $( this ).text( 'Sending…' );
				App.api( 'webhook_test', { id: w.id } ).then( ( r ) => {
					const ok = r.result.status >= 200 && r.result.status < 300;
					App.toast( ok ? 'Delivered: HTTP ' + r.result.status + ' in ' + App.ms( r.result.duration_ms ) : 'Delivery failed: ' + ( r.result.error || 'HTTP ' + r.result.status ), ok ? 'success' : 'error' );
					render( r.items );
				} ).catch( App.error ).finally( () => $b.text( 'Send test' ) );
			} );
			$( this ).find( '[data-act="log"]' ).on( 'click', () => {
				const $b = $( '<div></div>' );
				App.table( $b, [
					{ key: 'created_at', label: 'Time', render: ( r ) => App.esc( App.date( r.created_at ) ) },
					{ key: 'event', label: 'Event' },
					{ key: 'status_code', label: 'Result', render: ( r ) => ( Number( r.status_code ) ? App.status( r.status_code ) : App.badge( 'failed', 'danger' ) ) },
					{ key: 'duration_ms', label: 'Time', num: true, render: ( r ) => App.esc( App.ms( r.duration_ms ) ) },
					{ key: 'error', label: 'Problem' },
				], w.recent, { emptyText: 'No deliveries yet.' } );
				App.modal( { title: 'Recent deliveries — ' + w.name, body: $b, wide: true, buttons: [ { label: 'Close', className: 'wprat-btn--ghost', onClick: ( c ) => c() } ] } );
			} );
			$( this ).find( '[data-act="del"]' ).on( 'click', () => App.confirm( 'Delete the webhook "' + w.name + '"?', { danger: true, confirmLabel: 'Delete' } ).then( ( ok ) => ok && App.api( 'webhook_delete', { id: w.id } ).then( ( r ) => {
				App.toast( r.message, 'success' );
				render( r.items );
			} ).catch( App.error ) ) );
		} );
	}

	function edit( w ) {
		w = w || { id: 0, name: '', event: Object.keys( events )[ 0 ], url: '', enabled: 1 };
		const $b = $( '<div><div class="wprat-form-row"><label>Name</label><input class="wprat-input" data-f="name" placeholder="Notify Zapier"></div><div class="wprat-form-row"><label>When</label><select class="wprat-select" data-f="event"></select></div><div class="wprat-form-row"><label>Send to (HTTPS URL)</label><input class="wprat-input" type="url" data-f="url" placeholder="https://hooks.zapier.com/…"></div><label class="wprat-switch"><input type="checkbox" data-f="enabled"><span></span> Active</label><p class="wprat-help">Payloads contain public data only (e.g. post title, link, excerpt — never email addresses or passwords).</p></div>' );
		Object.keys( events ).forEach( ( k ) => $b.find( '[data-f="event"]' ).append( $( '<option></option>' ).val( k ).text( events[ k ] ) ) );
		[ 'name', 'event', 'url' ].forEach( ( k ) => $b.find( '[data-f="' + k + '"]' ).val( w[ k ] ) );
		$b.find( '[data-f="enabled"]' ).prop( 'checked', Number( w.enabled ) === 1 );
		App.modal( {
			title: w.id ? 'Edit webhook' : 'New webhook',
			body: $b,
			buttons: [
				{ label: 'Cancel', className: 'wprat-btn--ghost', onClick: ( c ) => c() },
				{
					label: 'Save webhook',
					className: 'wprat-btn--primary',
					onClick: ( close, $btn ) => {
						$btn.addClass( 'is-loading' );
						App.api( 'webhook_save', { id: w.id, name: $b.find( '[data-f="name"]' ).val(), event: $b.find( '[data-f="event"]' ).val(), url: $b.find( '[data-f="url"]' ).val(), enabled: $b.find( '[data-f="enabled"]' ).is( ':checked' ) ? 1 : 0 } ).then( ( r ) => {
							close();
							render( r.items );
							if ( r.secret ) {
								App.showSecret( 'Signing secret', 'Use this secret to verify the X-WPRAT-Signature header (HMAC-SHA256 of the raw body). It is shown only once.', r.secret );
							} else {
								App.toast( r.message, 'success' );
							}
						} ).catch( App.error ).finally( () => $btn.removeClass( 'is-loading' ) );
					},
				},
			],
		} );
	}

	$( function () {
		App.api( 'webhooks_list' ).then( ( d ) => {
			events = d.events;
			render( d.items );
		} ).catch( App.error );
		$( '#wprat-wh-new' ).on( 'click', () => edit() );
	} );
}( jQuery, window.WPRATApp ) );
