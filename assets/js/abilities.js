/**
 * AI Abilities explorer.
 */
/* global jQuery, WPRATApp */
( function ( $, App ) {
	'use strict';

	let all = [];

	function paint() {
		const q = ( $( '#wprat-ab-search' ).val() || '' ).toLowerCase();
		const rows = all.filter( ( a ) => ! q || ( a.name + ' ' + a.label + ' ' + a.description + ' ' + a.category ).toLowerCase().indexOf( q ) !== -1 );
		App.table( '#wprat-ab-list', [
			{ key: 'name', label: 'Ability', render: ( r ) => '<strong>' + App.esc( r.label || r.name ) + '</strong><br><code>' + App.esc( r.name ) + '</code>' },
			{ key: 'description', label: 'What it does', render: ( r ) => App.esc( r.description ) },
			{ key: 'category', label: 'Category' },
			{ key: 'flags', label: 'Exposed to', render: ( r ) => ( r.show_in_rest ? App.badge( 'REST', 'info' ) + ' ' : '' ) + ( r.mcp_public ? App.badge( 'AI agents (MCP)', 'warning' ) + ' ' : '' ) + ( ! r.show_in_rest && ! r.mcp_public ? App.badge( 'PHP only', 'neutral' ) : '' ) },
			{ key: 'safety', label: 'Safety', render: ( r ) => ( r.destructive ? App.badge( 'destructive', 'danger' ) : r.readonly ? App.badge( 'read-only', 'success' ) : App.badge( 'may change data', 'warning' ) ) },
			{ key: 'run', label: '', render: () => '<button type="button" class="wprat-btn wprat-btn--sm">Try it</button>' },
		], rows, { emptyText: all.length ? 'No ability matches your filter.' : 'No abilities are registered on this site yet.', emptyIcon: 'superhero-alt' } );
		$( '#wprat-ab-list tbody tr' ).each( function ( i ) {
			$( this ).find( 'button' ).on( 'click', () => run( rows[ i ] ) );
		} );
	}

	function run( a ) {
		const example = {};
		const props = ( a.input_schema && a.input_schema.properties ) || {};
		Object.keys( props ).forEach( ( k ) => {
			const t = props[ k ].type;
			example[ k ] = props[ k ].default !== undefined ? props[ k ].default : t === 'integer' || t === 'number' ? 0 : t === 'boolean' ? false : t === 'array' ? [] : t === 'object' ? {} : '';
		} );
		const $b = $( '<div><p class="wprat-help"></p><label for="wprat-ab-input">Input (JSON)</label><textarea id="wprat-ab-input" class="wprat-input wprat-code-input" rows="8" spellcheck="false"></textarea><details class="wprat-mt"><summary>Input schema</summary><pre class="wprat-code"></pre></details><div class="wprat-mt" data-out></div></div>' );
		$b.find( '.wprat-help' ).text( 'Runs "' + a.name + '" as you (' + App.cfg.userLogin + '). The ability\'s own permission check applies.' + ( a.destructive ? ' Warning: this ability is marked destructive.' : '' ) );
		$b.find( 'textarea' ).val( Object.keys( props ).length ? JSON.stringify( example, null, 2 ) : '' );
		$b.find( 'pre' ).html( App.highlight( a.input_schema || {} ) );
		App.modal( {
			title: a.label || a.name,
			body: $b,
			wide: true,
			buttons: [
				{ label: 'Close', className: 'wprat-btn--ghost', onClick: ( c ) => c() },
				{
					label: 'Run ability',
					className: a.destructive ? 'wprat-btn--danger' : 'wprat-btn--primary',
					onClick: ( close, $btn ) => {
						const go = () => {
							$btn.addClass( 'is-loading' );
							App.api( 'ability_run', { name: a.name, input: $b.find( 'textarea' ).val() } ).then( ( r ) => {
								const $o = $b.find( '[data-out]' ).empty();
								$o.append( $( '<p></p>' ).html( ( r.ok ? App.badge( 'success', 'success' ) : App.badge( 'error', 'danger' ) ) + ' <span class="wprat-muted">' + App.esc( App.ms( r.duration_ms ) ) + '</span>' ) );
								$o.append( $( '<pre class="wprat-code wprat-code--tall"></pre>' ).html( App.highlight( r.ok ? r.output : r.error ) ) );
							} ).catch( App.error ).finally( () => $btn.removeClass( 'is-loading' ) );
						};
						if ( a.destructive ) {
							App.confirm( 'This ability is marked destructive and may delete or change data. Run it anyway?', { danger: true, confirmLabel: 'Run' } ).then( ( ok ) => ok && go() );
						} else {
							go();
						}
					},
				},
			],
		} );
	}

	$( function () {
		App.statSkeleton( '#wprat-ab-cards', 4 );
		App.api( 'abilities_list' ).then( ( d ) => {
			all = d.items;
			$( '#wprat-ab-cards' ).html(
				App.stat( 'Abilities API', d.available ? 'Available' : 'Not available', { variant: d.available ? 'success' : 'warning', hint: 'WordPress ' + d.wp_version + ( d.available ? '' : ' — needs 6.9+' ) } ) +
				App.stat( 'Registered abilities', App.num( d.items.length ) ) +
				App.stat( 'Reachable by AI agents', App.num( d.items.filter( ( a ) => a.mcp_public ).length ), { variant: d.items.some( ( a ) => a.mcp_public && a.destructive ) ? 'warning' : '' } ) +
				App.stat( 'MCP Adapter', d.mcp_adapter ? 'Active' : 'Not installed', { hint: d.mcp_routes.length + ' MCP route(s)' } )
			);
			paint();
			App.table( '#wprat-ab-mcp', [
				{ key: 'route', label: 'Route', render: ( r ) => '<span class="wprat-route">' + App.esc( r.route ) + '</span>' },
				{ key: 'url', label: 'URL for your AI client', render: ( r ) => '<code>' + App.esc( r.url ) + '</code>' },
			], d.mcp_routes, { emptyText: 'No MCP server endpoints found. Install the WordPress MCP Adapter plugin to let AI assistants such as Claude use this site\'s abilities.', emptyIcon: 'admin-plugins' } );
		} ).catch( App.error );
		$( '#wprat-ab-search' ).on( 'input', paint );
	} );
}( jQuery, window.WPRATApp ) );
