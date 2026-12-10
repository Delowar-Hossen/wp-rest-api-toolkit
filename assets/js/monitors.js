/**
 * Uptime monitors.
 */
/* global jQuery, WPRATApp */
( function ( $, App ) {
	'use strict';

	const STATE = { up: [ 'up', 'success' ], down: [ 'down', 'danger' ], degraded: [ 'failing', 'warning' ], pending: [ 'not checked yet', 'neutral' ] };

	function spark( values ) {
		if ( ! values || values.length < 2 ) {
			return '';
		}
		const max = Math.max.apply( null, values ) || 1;
		const pts = values.map( ( v, i ) => ( ( i / ( values.length - 1 ) ) * 100 ).toFixed( 1 ) + ',' + ( 22 - ( v / max ) * 20 ).toFixed( 1 ) ).join( ' ' );
		return '<svg class="wprat-spark" viewBox="0 0 100 24" preserveAspectRatio="none" aria-hidden="true"><polyline fill="none" stroke="#2563EB" stroke-width="1.5" points="' + pts + '"/></svg>';
	}

	function render( d ) {
		const items = d.items;
		const $n = $( '#wprat-mon-notices' ).empty();
		if ( ! d.wp_cron ) {
			$n.append( '<div class="wprat-notice wprat-notice--warning">WP-Cron is disabled on this site (DISABLE_WP_CRON). Monitors only run if your host calls wp-cron.php on a schedule.</div>' );
		}
		if ( items.length && ! d.alerts_on ) {
			$n.append( $( '<div class="wprat-notice wprat-notice--info"></div>' ).html( 'Want to be told when a monitor goes down? <a href="' + App.esc( App.cfg.adminUrl + '?page=wprat-alerts' ) + '">Set up alerts</a>.' ) );
		}
		const up = items.filter( ( m ) => m.state === 'up' ).length;
		const down = items.filter( ( m ) => m.state === 'down' ).length;
		const withUp = items.filter( ( m ) => m.uptime_24h !== null );
		const avgUp = withUp.length ? withUp.reduce( ( a, m ) => a + Number( m.uptime_24h ), 0 ) / withUp.length : null;
		$( '#wprat-mon-cards' ).html(
			App.stat( 'Monitors', App.num( items.length ), { hint: items.filter( ( m ) => Number( m.enabled ) ).length + ' active' } ) +
			App.stat( 'Up', App.num( up ), { variant: up ? 'success' : '' } ) +
			App.stat( 'Down', App.num( down ), { variant: down ? 'danger' : '' } ) +
			App.stat( 'Average uptime (24 h)', avgUp === null ? '–' : avgUp.toFixed( 2 ) + '%' )
		);
		App.table( '#wprat-mon-list', [
			{ key: 'state', label: 'Status', render: ( r ) => ( Number( r.enabled ) ? App.badge( ( STATE[ r.state ] || STATE.pending )[ 0 ], ( STATE[ r.state ] || STATE.pending )[ 1 ] ) : App.badge( 'paused', 'neutral' ) ) },
			{ key: 'name', label: 'Monitor', render: ( r ) => '<strong>' + App.esc( r.name ) + '</strong><br>' + App.method( r.method ) + ' <span class="wprat-route">' + App.esc( r.url.replace( App.cfg.restUrl, '/' ) ) + '</span>' },
			{ key: 'last', label: 'Last check', render: ( r ) => ( r.last_checked_at ? App.status( r.last_status ) + ' ' + App.esc( App.ms( r.last_ms ) ) + '<br><span class="wprat-muted">' + App.esc( App.ago( r.last_checked_at ) ) + ( r.last_error ? ' — ' + App.esc( r.last_error ) : '' ) + '</span>' : '<span class="wprat-muted">–</span>' ) },
			{ key: 'spark', label: 'Response time', render: ( r ) => spark( r.spark ) + ( r.avg_ms !== null ? '<span class="wprat-muted">avg ' + App.esc( App.ms( r.avg_ms ) ) + '</span>' : '' ) },
			{ key: 'uptime', label: 'Uptime 24 h / 7 d', render: ( r ) => App.esc( ( r.uptime_24h === null ? '–' : r.uptime_24h + '%' ) + ' / ' + ( r.uptime_7d === null ? '–' : r.uptime_7d + '%' ) ) },
			{ key: 'interval_min', label: 'Every', render: ( r ) => App.esc( r.interval_min + ' min' ) },
			{ key: 'act', label: '', render: () => '<button type="button" class="wprat-link-btn" data-act="check">Check now</button> <button type="button" class="wprat-link-btn" data-act="hist">History</button> <button type="button" class="wprat-link-btn" data-act="edit">Edit</button> <button type="button" class="wprat-link-btn wprat-link-btn--danger" data-act="del">Delete</button>' },
		], items, { emptyText: 'No monitors yet. Add one for the endpoints your apps depend on.', emptyIcon: 'visibility' } );
		$( '#wprat-mon-list tbody tr' ).each( function ( i ) {
			const m = items[ i ];
			$( this ).find( '[data-act="edit"]' ).on( 'click', () => edit( m ) );
			$( this ).find( '[data-act="check"]' ).on( 'click', function () {
				const $b = $( this ).text( 'Checking…' );
				App.api( 'monitor_check', { id: m.id } ).then( ( r ) => {
					App.toast( r.result.ok ? 'OK — ' + r.result.status + ' in ' + App.ms( r.result.ms ) : 'Failed: ' + r.result.error, r.result.ok ? 'success' : 'error' );
					render( Object.assign( d, { items: r.items } ) );
				} ).catch( App.error ).finally( () => $b.text( 'Check now' ) );
			} );
			$( this ).find( '[data-act="hist"]' ).on( 'click', () => history( m ) );
			$( this ).find( '[data-act="del"]' ).on( 'click', () => App.confirm( 'Delete the monitor "' + m.name + '" and its history?', { danger: true, confirmLabel: 'Delete' } ).then( ( ok ) => ok && App.api( 'monitor_delete', { id: m.id } ).then( ( r ) => {
				App.toast( r.message, 'success' );
				load();
			} ).catch( App.error ) ) );
		} );
	}

	function history( m ) {
		const $b = $( '<div></div>' );
		App.modal( { title: 'History — ' + m.name, body: $b, wide: true, buttons: [ { label: 'Close', className: 'wprat-btn--ghost', onClick: ( c ) => c() } ] } );
		App.loading( $b );
		App.api( 'monitor_history', { id: m.id } ).then( ( d ) => App.table( $b, [
			{ key: 'created_at', label: 'Time', render: ( r ) => App.esc( App.date( r.created_at ) ) },
			{ key: 'ok', label: 'Result', render: ( r ) => ( Number( r.ok ) ? App.badge( 'ok', 'success' ) : App.badge( 'failed', 'danger' ) ) },
			{ key: 'status_code', label: 'Status', render: ( r ) => ( Number( r.status_code ) ? App.status( r.status_code ) : '–' ) },
			{ key: 'duration_ms', label: 'Time', num: true, render: ( r ) => App.esc( App.ms( r.duration_ms ) ) },
			{ key: 'error', label: 'Problem' },
		], d.items, { emptyText: 'No checks yet.' } ) ).catch( App.error );
	}

	function edit( m ) {
		m = m || { id: 0, name: '', method: 'GET', url: App.cfg.restUrl + 'wp/v2/posts', headers: [], interval_min: 15, expected_status: 200, max_ms: 3000, contains_text: '', enabled: 1 };
		const $b = $(
			'<div>' +
			'<div class="wprat-form-row"><label>Name</label><input class="wprat-input" data-f="name" placeholder="Posts API"></div>' +
			'<div class="wprat-inline"><select class="wprat-select" data-f="method"><option>GET</option><option>POST</option></select><input class="wprat-input" data-f="url" type="url" style="flex:1"></div>' +
			'<div class="wprat-grid wprat-grid--2 wprat-mt">' +
			'<div class="wprat-form-row"><label>Check every</label><select class="wprat-select" data-f="interval_min"><option value="5">5 minutes</option><option value="10">10 minutes</option><option value="15">15 minutes</option><option value="30">30 minutes</option><option value="60">hour</option></select></div>' +
			'<div class="wprat-form-row"><label>Expected status code</label><input type="number" class="wprat-input wprat-input--xs" data-f="expected_status" min="100" max="599"></div>' +
			'<div class="wprat-form-row"><label>Slow if slower than (ms)</label><input type="number" class="wprat-input wprat-input--sm" data-f="max_ms" min="100" max="60000"></div>' +
			'<div class="wprat-form-row"><label>Response must contain (optional)</label><input class="wprat-input" data-f="contains_text"></div>' +
			'</div>' +
			'<label>Headers (optional — e.g. X-WPRAT-Key for a protected endpoint)</label><div class="wprat-kv" data-headers></div>' +
			'<label class="wprat-switch wprat-mt"><input type="checkbox" data-f="enabled"><span></span> Active</label>' +
			'<p class="wprat-help">Checks are anonymous real HTTP requests. A monitor is marked down after two failed checks in a row.</p>' +
			'</div>'
		);
		[ 'name', 'method', 'url', 'expected_status', 'max_ms', 'contains_text' ].forEach( ( k ) => $b.find( '[data-f="' + k + '"]' ).val( m[ k ] ) );
		$b.find( '[data-f="interval_min"]' ).val( String( m.interval_min ) );
		$b.find( '[data-f="enabled"]' ).prop( 'checked', Number( m.enabled ) === 1 );
		const kv = App.kvEditor( $b.find( '[data-headers]' ), m.headers || [] );
		App.modal( {
			title: m.id ? 'Edit monitor' : 'New monitor',
			body: $b,
			wide: true,
			buttons: [
				{ label: 'Cancel', className: 'wprat-btn--ghost', onClick: ( c ) => c() },
				{
					label: 'Save monitor',
					className: 'wprat-btn--primary',
					onClick: ( close, $btn ) => {
						const p = { id: m.id, headers: kv.get() };
						$b.find( '[data-f]' ).each( function () {
							p[ $( this ).data( 'f' ) ] = this.type === 'checkbox' ? ( this.checked ? 1 : 0 ) : this.value;
						} );
						$btn.addClass( 'is-loading' );
						App.api( 'monitor_save', p ).then( ( r ) => {
							App.toast( r.message, 'success' );
							close();
							load();
						} ).catch( App.error ).finally( () => $btn.removeClass( 'is-loading' ) );
					},
				},
			],
		} );
	}

	function load() {
		App.api( 'monitors_list' ).then( render ).catch( App.error );
	}

	$( function () {
		App.statSkeleton( '#wprat-mon-cards', 4 );
		load();
		$( '#wprat-mon-new' ).on( 'click', () => edit() );
	} );
}( jQuery, window.WPRATApp ) );
