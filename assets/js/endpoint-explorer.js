/**
 * Endpoint explorer screen.
 */
/* global jQuery, WPRATApp */
( function ( $, App ) {
	'use strict';

	let data = { items: [], namespaces: [] };
	let active = null;

	const AUTH = {
		public: [ 'Public', 'success', 'permission_callback is __return_true.' ],
		none: [ 'No permission callback', 'danger', 'Registered without permission_callback — publicly reachable.' ],
		check: [ 'Permission check', 'info', 'A permission callback decides access at runtime; authentication may be required.' ],
		mixed: [ 'Depends on method', 'warning', 'Some methods are public, others run a permission check.' ],
	};

	function load() {
		App.loading( '#wprat-ep-list' );
		App.api( 'endpoints_list' ).then( ( d ) => {
			data = d;
			const $ns = $( '#wprat-ep-ns' );
			const cur = $ns.val();
			$ns.find( 'option:not(:first)' ).remove();
			d.namespaces.sort().forEach( ( n ) => $ns.append( $( '<option></option>' ).val( n ).text( n ) ) );
			$ns.val( cur );
			$( '#wprat-ep-summary' ).html(
				'<span><strong>' + App.num( d.total ) + '</strong> registered routes</span>' +
				'<span><strong>' + App.num( d.namespaces.length ) + '</strong> namespaces</span>' +
				'<span><strong>' + App.num( d.observed ) + '</strong> observed in logs (30 days)</span>'
			);
			render();
		} ).catch( App.error );
	}

	function filtered() {
		const q = $( '#wprat-ep-search' ).val().toLowerCase().trim();
		const ns = $( '#wprat-ep-ns' ).val();
		const m = $( '#wprat-ep-method' ).val();
		const tested = $( '#wprat-ep-tested' ).val();
		return data.items.filter( ( i ) => {
			if ( ns && i.namespace !== ns ) {
				return false;
			}
			if ( m && i.methods.indexOf( m ) === -1 ) {
				return false;
			}
			if ( tested === 'observed' && ! i.observed_count ) {
				return false;
			}
			if ( tested === 'never' && i.observed_count ) {
				return false;
			}
			if ( q && i.route.toLowerCase().indexOf( q ) === -1 && ! i.args.some( ( a ) => a.name.toLowerCase().indexOf( q ) !== -1 ) ) {
				return false;
			}
			return true;
		} );
	}

	function render() {
		const items = filtered();
		const $l = $( '#wprat-ep-list' ).attr( 'aria-busy', 'false' ).empty();
		if ( ! items.length ) {
			App.empty( $l, 'No routes match these filters.', 'search' );
			return;
		}
		const groups = {};
		items.forEach( ( i ) => ( groups[ i.namespace || '(root)' ] = groups[ i.namespace || '(root)' ] || [] ).push( i ) );
		Object.keys( groups ).sort().forEach( ( ns ) => {
			const $g = $( '<div class="wprat-endpoint-group"></div>' ).append( $( '<div class="wprat-endpoint-group__head"></div>' ).text( ns + ' (' + groups[ ns ].length + ')' ) );
			groups[ ns ].forEach( ( i ) => {
				const $b = $( '<button type="button" class="wprat-endpoint"></button>' ).toggleClass( 'is-active', active === i.route );
				$b.html(
					'<span class="wprat-endpoint__route"></span><span class="wprat-endpoint__methods">' + i.methods.map( App.method ).join( '' ) + '</span>' +
					( i.observed_count ? '<span class="wprat-dot wprat-dot--success" title="Observed in logs"></span>' : '' )
				);
				$b.find( '.wprat-endpoint__route' ).text( i.route ).attr( 'title', i.route );
				$b.on( 'click', () => {
					active = i.route;
					$l.find( '.wprat-endpoint' ).removeClass( 'is-active' );
					$b.addClass( 'is-active' );
					detail( i );
				} );
				$g.append( $b );
			} );
			$l.append( $g );
		} );
	}

	function detail( i ) {
		const a = AUTH[ i.auth ] || [ i.auth, 'neutral', '' ];
		const $d = $( '#wprat-ep-detail' ).empty();
		const $head = $( '<div class="wprat-card__head"><div><h3 class="wprat-route"></h3><p class="wprat-help"></p></div><div class="wprat-inline"></div></div>' );
		$head.find( 'h3' ).text( i.route );
		$head.find( '.wprat-help' ).text( i.description || 'Namespace: ' + ( i.namespace || '(root)' ) );
		const $copy = $( '<button type="button" class="wprat-btn wprat-btn--sm">Copy URL</button>' ).on( 'click', () => App.copy( i.example_url ) );
		$head.find( '.wprat-inline' ).append( $copy );
		i.methods.filter( ( m ) => [ 'GET', 'POST', 'PUT', 'PATCH', 'DELETE' ].indexOf( m ) !== -1 ).slice( 0, 1 ).forEach( ( m ) => {
			$head.find( '.wprat-inline' ).append(
				$( '<a class="wprat-btn wprat-btn--sm wprat-btn--primary"></a>' ).text( 'Try it' ).attr( 'href', App.cfg.adminUrl + '?page=wprat-tester&method=' + m + '&url=' + encodeURIComponent( i.example_url ) )
			);
		} );
		$d.append( $head );

		const $dl = $( '<dl class="wprat-dl"></dl>' );
		const row = ( k, v ) => $dl.append( $( '<dt></dt>' ).text( k ), $( '<dd></dd>' ).html( v ) );
		row( 'URL', '<code>' + App.esc( i.example_url ) + '</code>' );
		row( 'Methods', i.methods.map( App.method ).join( ' ' ) );
		row( 'Namespace', App.esc( i.namespace || '(root)' ) );
		row( 'Authentication', App.badge( a[ 0 ], a[ 1 ] ) + ' <span class="wprat-muted">' + App.esc( a[ 2 ] ) + '</span>' );
		row( 'Required params', i.required.length ? i.required.map( ( r ) => '<code>' + App.esc( r ) + '</code>' ).join( ' ' ) : '<span class="wprat-muted">none</span>' );
		row( 'Status', i.observed_count ? App.badge( 'Observed ' + App.num( i.observed_count ) + '×', 'success' ) + ' <span class="wprat-muted">last ' + App.esc( App.ago( i.last_seen ) ) + '</span>' : App.badge( 'Registered — not observed in logs', 'neutral' ) );
		$d.append( $dl );

		const $perm = $( '<div class="wprat-detail-section"><h4>Permission callbacks</h4><div></div></div>' );
		App.table( $perm.find( 'div' ), [
			{ key: 'methods', label: 'Methods', render: ( r ) => r.methods.map( App.method ).join( ' ' ) },
			{ key: 'callback', label: 'Callback', render: ( r ) => '<code>' + App.esc( r.callback ) + '</code>' },
			{ key: 'auth', label: 'Access', render: ( r ) => App.badge( ( AUTH[ r.auth ] || [ r.auth ] )[ 0 ], ( AUTH[ r.auth ] || [ 0, 'neutral' ] )[ 1 ] ) },
		], i.permissions );
		$d.append( $perm );

		const $args = $( '<div class="wprat-detail-section"><h4>Arguments</h4><div></div></div>' );
		App.table( $args.find( 'div' ), [
			{ key: 'name', label: 'Name', render: ( r ) => '<code>' + App.esc( r.name ) + '</code>' + ( r.required ? ' <span class="wprat-badge wprat-badge--danger">required</span>' : '' ) },
			{ key: 'methods', label: 'Methods', render: ( r ) => r.methods.map( App.method ).join( ' ' ) },
			{ key: 'type', label: 'Type', render: ( r ) => App.esc( r.type || '–' ) + ( r.enum.length ? '<br><span class="wprat-muted">' + App.esc( r.enum.join( ', ' ) ) + '</span>' : '' ) },
			{ key: 'description', label: 'Description', render: ( r ) => App.esc( r.description ) + ( r.default !== '' ? ' <span class="wprat-muted">(default: ' + App.esc( r.default ) + ')</span>' : '' ) },
		], i.args, { emptyText: 'This route declares no arguments.' } );
		$d.append( $args );

		const $schema = $( '<div class="wprat-detail-section"><h4>Schema</h4><button type="button" class="wprat-btn wprat-btn--sm">Load schema (OPTIONS request)</button><div></div></div>' );
		$schema.find( 'button' ).on( 'click', function () {
			const $b = $( this ).addClass( 'is-loading' );
			App.api( 'endpoint_details', { route: i.route } ).then( ( r ) => {
				$b.remove();
				if ( ! r.schema ) {
					App.empty( $schema.find( 'div' ), 'This route does not publish a schema.' );
					return;
				}
				$schema.find( 'div' ).html( '<pre class="wprat-code"><code>' + App.highlight( r.schema ) + '</code></pre>' );
			} ).catch( ( e ) => {
				$b.removeClass( 'is-loading' );
				App.error( e );
			} );
		} );
		$d.append( $schema );
	}

	$( function () {
		let t;
		$( '#wprat-ep-search' ).on( 'input', () => {
			clearTimeout( t );
			t = setTimeout( render, 150 );
		} );
		$( '#wprat-ep-ns, #wprat-ep-method, #wprat-ep-tested' ).on( 'change', render );
		$( '#wprat-ep-refresh' ).on( 'click', load );
		load();
	} );
}( jQuery, window.WPRATApp ) );
