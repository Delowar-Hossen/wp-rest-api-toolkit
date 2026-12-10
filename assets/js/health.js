/**
 * API Health Score + setup wizard.
 */
/* global jQuery, WPRATApp */
( function ( $, App ) {
	'use strict';

	const COLORS = { A: '#16A34A', B: '#16A34A', C: '#F59E0B', D: '#F59E0B', F: '#DC2626' };

	function ring( score, grade ) {
		const r = 54;
		const c = 2 * Math.PI * r;
		const off = c - ( c * Math.max( 0, Math.min( 100, score ) ) ) / 100;
		return (
			'<svg viewBox="0 0 140 140" width="160" height="160" role="img" aria-label="Score ' + score + ' of 100, grade ' + grade + '">' +
			'<circle cx="70" cy="70" r="' + r + '" fill="none" stroke="#E2E8F0" stroke-width="12"/>' +
			'<circle cx="70" cy="70" r="' + r + '" fill="none" stroke="' + COLORS[ grade ] + '" stroke-width="12" stroke-linecap="round" stroke-dasharray="' + c.toFixed( 1 ) + '" stroke-dashoffset="' + off.toFixed( 1 ) + '" transform="rotate(-90 70 70)"/>' +
			'<text x="70" y="68" text-anchor="middle" font-size="34" font-weight="700" fill="#0F172A">' + score + '</text>' +
			'<text x="70" y="92" text-anchor="middle" font-size="14" fill="#64748B">grade ' + App.esc( grade ) + '</text></svg>'
		);
	}

	function render( d ) {
		$( '#wprat-health-score' ).html( ring( d.score, d.grade ) );
		$( '#wprat-health-when' ).text( 'Scanned ' + App.ago( d.scanned_at ) + '. ' + d.checks.filter( ( c ) => c.status !== 'pass' ).length + ' thing(s) to improve.' );
		const $l = $( '#wprat-health-checks' ).empty();
		const order = { fail: 0, warn: 1, pass: 2 };
		d.checks.slice().sort( ( a, b ) => order[ a.status ] - order[ b.status ] || b.points - a.points ).forEach( ( c ) => {
			const $li = $( '<li class="wprat-health-item"><span class="wprat-dot"></span><div class="wprat-health-item__text"><strong></strong><span class="wprat-muted"></span></div><span class="wprat-health-item__pts"></span><span class="wprat-health-item__fix"></span></li>' );
			$li.addClass( 'is-' + c.status );
			$li.find( '.wprat-dot' ).addClass( c.status === 'pass' ? 'wprat-dot--good' : c.status === 'warn' ? 'wprat-dot--warning' : 'wprat-dot--critical' );
			$li.find( 'strong' ).text( c.label );
			$li.find( '.wprat-muted' ).text( c.detail );
			$li.find( '.wprat-health-item__pts' ).text( c.earned + '/' + c.points );
			if ( c.fix && c.fix.action ) {
				$li.find( '.wprat-health-item__fix' ).append(
					$( '<button type="button" class="wprat-btn wprat-btn--sm wprat-btn--primary"></button>' ).text( c.fix.label ).on( 'click', function () {
						const $b = $( this ).addClass( 'is-loading' );
						App.api( 'health_fix', { fix: c.fix.action } ).then( ( r ) => {
							App.toast( r.message, 'success' );
							render( r );
						} ).catch( App.error ).finally( () => $b.removeClass( 'is-loading' ) );
					} )
				);
			} else if ( c.fix && c.fix.link ) {
				$li.find( '.wprat-health-item__fix' ).append( $( '<a class="wprat-btn wprat-btn--sm"></a>' ).attr( 'href', App.cfg.adminUrl + '?page=' + c.fix.link ).text( c.fix.label ) );
			}
			$l.append( $li );
		} );
	}

	function scan() {
		$( '#wprat-health-rescan' ).addClass( 'is-loading' );
		App.api( 'health_scan' ).then( render ).catch( App.error ).finally( () => $( '#wprat-health-rescan' ).removeClass( 'is-loading' ) );
	}

	const GOALS = {
		headless: { label: 'A headless / decoupled front end (React, Next.js, Vue…)', on: [ 'hide_users', 'jwt', 'cors', 'weekly' ] },
		mobile: { label: 'A mobile app', on: [ 'hide_users', 'jwt', 'weekly' ] },
		integrations: { label: 'Connecting other services (Zapier, a CRM, another site)', on: [ 'hide_users', 'weekly' ] },
		secure: { label: 'Just securing and watching my site\'s API', on: [ 'hide_users', 'weekly', 'access_preview' ] },
	};
	const CHOICES = {
		hide_users: 'Hide the user list from visitors (stops username harvesting)',
		jwt: 'Turn on JWT login for apps (token endpoint at /wp-json/wprat/v1/auth/token)',
		cors: 'Allow my front end to call the API from the browser (CORS)',
		weekly: 'Email me a weekly API report (' + ( App.cfg.adminEmail || 'site admin email' ) + ')',
		access_preview: 'Preview "login required for the whole API" — logs only, blocks nothing',
	};

	function wizard() {
		const $b = $( '<div class="wprat-wizard"><p><strong>What are you using the REST API for?</strong></p><div class="wprat-wizard__goals"></div><div class="wprat-wizard__choices" hidden><p><strong>Recommended for you</strong> — untick anything you do not want:</p><div class="wprat-wizard__list"></div><div class="wprat-form-row" data-origin hidden><label for="wprat-wz-origin">Front-end address</label><input id="wprat-wz-origin" class="wprat-input" placeholder="https://app.example.com"></div><p class="wprat-help">Logging and security monitoring are always turned on. Administrators are never blocked, and you can change everything later.</p></div></div>' );
		let goal = '';
		Object.keys( GOALS ).forEach( ( g ) => {
			$b.find( '.wprat-wizard__goals' ).append( $( '<button type="button" class="wprat-wizard__goal"></button>' ).text( GOALS[ g ].label ).on( 'click', function () {
				goal = g;
				$b.find( '.wprat-wizard__goal' ).removeClass( 'is-active' );
				$( this ).addClass( 'is-active' );
				const $list = $b.find( '.wprat-wizard__list' ).empty();
				Object.keys( CHOICES ).forEach( ( k ) => {
					const $c = $( '<label class="wprat-check wprat-wizard__choice"><input type="checkbox"> <span></span></label>' );
					$c.find( 'input' ).attr( 'data-choice', k ).prop( 'checked', GOALS[ g ].on.indexOf( k ) !== -1 );
					$c.find( 'span' ).text( CHOICES[ k ] );
					$list.append( $c );
				} );
				$b.find( '.wprat-wizard__choices' ).prop( 'hidden', false );
				const syncOrigin = () => $b.find( '[data-origin]' ).prop( 'hidden', ! $b.find( '[data-choice="cors"]' ).is( ':checked' ) );
				$list.on( 'change', syncOrigin );
				syncOrigin();
			} ) );
		} );
		App.modal( {
			title: 'Set up your REST API in one minute',
			body: $b,
			wide: true,
			buttons: [
				{ label: 'Skip', className: 'wprat-btn--ghost', onClick: ( c ) => c() },
				{
					label: 'Apply',
					className: 'wprat-btn--primary',
					onClick: ( close, $btn ) => {
						if ( ! goal ) {
							App.toast( 'Choose what you use the API for.', 'warning' );
							return;
						}
						const choices = {};
						$b.find( '[data-choice]' ).each( function () {
							choices[ $( this ).data( 'choice' ) ] = this.checked ? 1 : 0;
						} );
						$btn.addClass( 'is-loading' );
						App.api( 'wizard_apply', { goal: goal, choices: choices, origin: $b.find( '#wprat-wz-origin' ).val() } ).then( ( r ) => {
							close();
							render( r.health );
							const $done = $( '<ul class="wprat-checks"></ul>' );
							r.done.forEach( ( t ) => $done.append( $( '<li><span class="wprat-dot wprat-dot--good"></span><div></div></li>' ).find( 'div' ).text( t ).end() ) );
							App.modal( { title: 'All set', body: $done, buttons: [ { label: 'Open the Request Tester', onClick: () => ( window.location.href = App.cfg.adminUrl + '?page=wprat-tester' ) }, { label: 'Done', className: 'wprat-btn--primary', onClick: ( c ) => c() } ] } );
						} ).catch( App.error ).finally( () => $btn.removeClass( 'is-loading' ) );
					},
				},
			],
		} );
	}

	$( function () {
		scan();
		$( '#wprat-health-rescan' ).on( 'click', scan );
		$( '#wprat-health-wizard' ).on( 'click', wizard );
		if ( App.param( 'wizard' ) ) {
			wizard();
		}
	} );
}( jQuery, window.WPRATApp ) );
