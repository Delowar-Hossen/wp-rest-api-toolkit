/**
 * Access Control & rate limits.
 */
/* global jQuery, WPRATApp */
( function ( $, App ) {
	'use strict';

	let cfg = null;
	let rules = [];
	let rates = [];
	let roles = {};
	const LEVELS = { public: 'Everyone', logged_in: 'Logged-in users', roles: 'Specific roles', api_clients: 'API clients only (key / app password / JWT)', admins: 'Administrators only' };
	const METHODS = [ 'GET', 'POST', 'PUT', 'PATCH', 'DELETE' ];

	function paintMode() {
		$( '[data-ac-mode]' ).removeClass( 'is-active' ).attr( 'aria-checked', 'false' ).filter( '[data-ac-mode="' + cfg.mode + '"]' ).addClass( 'is-active' ).attr( 'aria-checked', 'true' );
		$( '#wprat-ac-state' ).html( ! cfg.enabled ? App.badge( 'off', 'neutral' ) : cfg.mode === 'enforce' ? App.badge( 'enforcing', 'success' ) : App.badge( 'preview — nothing blocked', 'info' ) );
	}

	function paintRules() {
		const $w = $( '#wprat-ac-rules' ).empty();
		if ( ! rules.length ) {
			App.empty( $w, 'No endpoint rules. Add one to protect or open a specific route.', 'lock' );
			return;
		}
		const $t = $( '<div class="wprat-table-wrap"><table class="wprat-table"><thead><tr><th>Route</th><th>Methods</th><th>Who may use it</th><th></th></tr></thead><tbody></tbody></table></div>' );
		rules.forEach( ( r, i ) => {
			const $tr = $( '<tr><td><input class="wprat-input wprat-input--sm" data-k="route" spellcheck="false" placeholder="/wp/v2/comments"></td><td class="wprat-methods"></td><td><select class="wprat-select wprat-select--sm" data-k="access"></select><div class="wprat-roles"></div></td><td><button type="button" class="wprat-icon-btn" aria-label="Remove rule">×</button></td></tr>' );
			$tr.find( '[data-k="route"]' ).val( r.route ).on( 'input', function () {
				r.route = this.value;
			} );
			METHODS.forEach( ( m ) => {
				const $c = $( '<label class="wprat-chip"><input type="checkbox"> ' + m + '</label>' );
				$c.find( 'input' ).prop( 'checked', ( r.methods || [] ).indexOf( m ) !== -1 ).on( 'change', function () {
					r.methods = ( r.methods || [] ).filter( ( x ) => x !== m ).concat( this.checked ? [ m ] : [] );
				} );
				$tr.find( '.wprat-methods' ).append( $c );
			} );
			$tr.find( '.wprat-methods' ).append( '<span class="wprat-muted">none ticked = all</span>' );
			Object.keys( LEVELS ).forEach( ( l ) => $tr.find( '[data-k="access"]' ).append( $( '<option></option>' ).val( l ).text( LEVELS[ l ] ) ) );
			$tr.find( '[data-k="access"]' ).val( r.access ).on( 'change', function () {
				r.access = this.value;
				paintRules();
			} );
			if ( r.access === 'roles' ) {
				Object.keys( roles ).forEach( ( k ) => {
					const $c = $( '<label class="wprat-chip"><input type="checkbox"> <span></span></label>' );
					$c.find( 'span' ).text( roles[ k ] );
					$c.find( 'input' ).prop( 'checked', ( r.roles || [] ).indexOf( k ) !== -1 ).on( 'change', function () {
						r.roles = ( r.roles || [] ).filter( ( x ) => x !== k ).concat( this.checked ? [ k ] : [] );
					} );
					$tr.find( '.wprat-roles' ).append( $c );
				} );
			}
			$tr.find( '.wprat-icon-btn' ).on( 'click', () => {
				rules.splice( i, 1 );
				paintRules();
			} );
			$t.find( 'tbody' ).append( $tr );
		} );
		$w.append( $t );
	}

	function paintRates() {
		const $w = $( '#wprat-rl-rules' ).empty();
		if ( ! rates.length ) {
			App.empty( $w, 'No custom rate limits.', 'clock' );
			return;
		}
		const $t = $( '<div class="wprat-table-wrap"><table class="wprat-table"><thead><tr><th>On</th><th>Route</th><th>Per</th><th>Max requests</th><th>Window</th><th></th></tr></thead><tbody></tbody></table></div>' );
		rates.forEach( ( r, i ) => {
			const $tr = $( '<tr><td><input type="checkbox" data-k="enabled" aria-label="Enabled"></td><td><input class="wprat-input wprat-input--sm" data-k="route" placeholder="/wp/v2/*"></td><td><select class="wprat-select wprat-select--sm" data-k="scope"><option value="ip">IP address</option><option value="key">API key / token</option><option value="user">User</option></select></td><td><input type="number" min="1" class="wprat-input wprat-input--xs" data-k="limit"></td><td><select class="wprat-select wprat-select--sm" data-k="window"><option value="60">per minute</option><option value="3600">per hour</option><option value="86400">per day</option></select></td><td><button type="button" class="wprat-icon-btn" aria-label="Remove limit">×</button></td></tr>' );
			$tr.find( '[data-k="enabled"]' ).prop( 'checked', r.enabled !== false );
			[ 'route', 'scope', 'limit', 'window' ].forEach( ( k ) => $tr.find( '[data-k="' + k + '"]' ).val( String( r[ k ] ) ) );
			$tr.on( 'change input', '[data-k]', function () {
				const k = $( this ).data( 'k' );
				r[ k ] = k === 'enabled' ? this.checked : k === 'limit' || k === 'window' ? Number( this.value ) : this.value;
			} );
			$tr.find( '.wprat-icon-btn' ).on( 'click', () => {
				rates.splice( i, 1 );
				paintRates();
			} );
			$t.find( 'tbody' ).append( $tr );
		} );
		$w.append( $t );
	}

	function paintImpact( impact ) {
		const $w = $( '#wprat-ac-impact' );
		if ( ! impact.length ) {
			App.empty( $w, 'With these settings, no route that visitors used in the last 30 days would be blocked.', 'yes-alt' );
			return;
		}
		$w.empty().append( $( '<p class="wprat-help"></p>' ).text( 'These routes were used by visitors (not logged in) and would be blocked. Add them to the allowlist or a "Everyone" rule if they should stay public:' ) );
		App.table( $( '<div></div>' ).appendTo( $w ), [
			{ key: 'route', label: 'Route', render: ( r ) => '<span class="wprat-route">' + App.esc( r.route ) + '</span>' },
			{ key: 'count', label: 'Visitor requests', num: true, render: ( r ) => App.num( r.count ) },
			{ key: 'reason', label: 'Because of' },
		], impact );
	}

	function paintEvents( ev ) {
		App.table( '#wprat-ac-events', [
			{ key: 'created_at', label: 'Time', render: ( r ) => App.esc( App.date( r.created_at ) ) },
			{ key: 'event_type', label: 'Result', render: ( r ) => ( r.event_type === 'access_blocked' ? App.badge( 'blocked', 'danger' ) : App.badge( 'would block', 'info' ) ) },
			{ key: 'route', label: 'Request', render: ( r ) => App.method( r.method ) + ' <span class="wprat-route">' + App.esc( r.route ) + '</span>' },
			{ key: 'message', label: 'Rule' },
		], ev, { emptyText: 'Nothing blocked or previewed yet.' } );
	}

	function load() {
		App.api( 'access_get' ).then( ( d ) => {
			cfg = d.config;
			rules = cfg.rules || [];
			rates = d.rates || [];
			roles = d.roles || {};
			$( '#wprat-ac-enabled' ).prop( 'checked', !! cfg.enabled );
			$( '#wprat-ac-hide-users' ).prop( 'checked', !! cfg.hide_users );
			$( '#wprat-ac-require' ).prop( 'checked', !! cfg.require_auth );
			$( '#wprat-ac-allow' ).val( cfg.allowlist );
			paintMode();
			paintRules();
			paintRates();
			paintImpact( d.impact );
			paintEvents( d.events );
		} ).catch( App.error );
	}

	function save() {
		const cfgOut = {
			enabled: $( '#wprat-ac-enabled' ).is( ':checked' ) ? 1 : 0,
			mode: cfg.mode,
			hide_users: $( '#wprat-ac-hide-users' ).is( ':checked' ) ? 1 : 0,
			require_auth: $( '#wprat-ac-require' ).is( ':checked' ) ? 1 : 0,
			allowlist: $( '#wprat-ac-allow' ).val(),
			rules: rules.filter( ( r ) => r.route && r.route.trim() ),
		};
		const go = () => {
			const $b = $( '#wprat-ac-save' ).addClass( 'is-loading' );
			Promise.all( [
				App.api( 'access_save', { config: JSON.stringify( cfgOut ) } ),
				App.api( 'rate_save', { rules: JSON.stringify( rates ) } ),
			] ).then( ( [ a ] ) => {
				App.toast( a.message, 'success' );
				load();
			} ).catch( App.error ).finally( () => $b.removeClass( 'is-loading' ) );
		};
		if ( cfgOut.enabled && cfgOut.mode === 'enforce' && ( cfgOut.require_auth || cfgOut.rules.some( ( r ) => r.access !== 'public' ) ) ) {
			App.confirm( 'Enforce mode blocks matching requests from visitors and apps right away (administrators are never blocked). Have you checked the impact preview?', { confirmLabel: 'Save and enforce' } ).then( ( ok ) => ok && go() );
			return;
		}
		go();
	}

	$( function () {
		load();
		$( '[data-ac-mode]' ).on( 'click', function () {
			cfg.mode = $( this ).data( 'ac-mode' );
			paintMode();
		} );
		$( '#wprat-ac-add' ).on( 'click', () => {
			rules.push( { route: '', methods: [], access: 'logged_in', roles: [] } );
			paintRules();
			$( '#wprat-ac-rules tbody tr' ).last().find( 'input' ).first().trigger( 'focus' );
		} );
		$( '#wprat-rl-add' ).on( 'click', () => {
			rates.push( { enabled: true, scope: 'ip', route: '/wp/v2/*', limit: 60, window: 60 } );
			paintRates();
		} );
		$( '#wprat-ac-save' ).on( 'click', save );
	} );
}( jQuery, window.WPRATApp ) );
