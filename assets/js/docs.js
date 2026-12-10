/**
 * API documentation generator screen.
 */
/* global jQuery, WPRATApp */
( function ( $, App ) {
	'use strict';

	let output = null;

	let routes = [];
	const AUTH = { public: [ 'public', 'info' ], check: [ 'auth checked', 'success' ], mixed: [ 'mixed', 'warning' ], none: [ 'no permission check', 'danger' ] };

	function browse() {
		const q = ( $( '#wprat-docs-search' ).val() || '' ).toLowerCase();
		const $w = $( '#wprat-docs-browse' ).empty();
		const groups = {};
		routes.filter( ( r ) => ! r.is_index && ( ! q || ( r.route + ' ' + r.description ).toLowerCase().indexOf( q ) !== -1 ) ).forEach( ( r ) => {
			( groups[ r.namespace || '(none)' ] = groups[ r.namespace || '(none)' ] || [] ).push( r );
		} );
		const names = Object.keys( groups ).sort();
		if ( ! names.length ) {
			App.empty( $w, 'No endpoint matches your search.', 'search' );
			return;
		}
		names.forEach( ( ns ) => {
			const $g = $( '<details class="wprat-docs-ns"><summary><strong></strong> <span class="wprat-muted"></span></summary></details>' );
			$g.find( 'strong' ).text( ns );
			$g.find( '.wprat-muted' ).text( groups[ ns ].length + ' endpoints' );
			if ( q || names.length === 1 ) {
				$g.attr( 'open', true );
			}
			groups[ ns ].forEach( ( r ) => {
				const $e = $( '<details class="wprat-docs-ep"><summary></summary><div class="wprat-docs-ep__body"></div></details>' );
				$e.find( 'summary' ).html( r.methods.map( App.method ).join( ' ' ) + ' <span class="wprat-route">' + App.esc( r.route ) + '</span> ' + App.badge( ( AUTH[ r.auth ] || AUTH.check )[ 0 ], ( AUTH[ r.auth ] || AUTH.check )[ 1 ] ) );
				$e.one( 'toggle', () => {
					const $b = $e.find( '.wprat-docs-ep__body' );
					if ( r.description ) {
						$b.append( $( '<p></p>' ).text( r.description ) );
					}
					if ( r.args.length ) {
						App.table( $( '<div></div>' ).appendTo( $b ), [
							{ key: 'name', label: 'Parameter', render: ( a ) => '<code>' + App.esc( a.name ) + '</code>' + ( a.required ? ' ' + App.badge( 'required', 'warning' ) : '' ) },
							{ key: 'methods', label: 'For', render: ( a ) => a.methods.map( App.method ).join( ' ' ) },
							{ key: 'type', label: 'Type', render: ( a ) => App.esc( a.type || '–' ) + ( a.enum.length ? '<br><span class="wprat-muted">' + App.esc( a.enum.join( ' | ' ) ) + '</span>' : '' ) },
							{ key: 'description', label: 'Description', render: ( a ) => App.esc( a.description ) + ( a.default !== '' ? ' <span class="wprat-muted">(default ' + App.esc( a.default ) + ')</span>' : '' ) },
						], r.args );
					} else {
						$b.append( '<p class="wprat-muted">No parameters.</p>' );
					}
					const $a = $( '<div class="wprat-actions wprat-mt"></div>' );
					r.methods.forEach( ( m ) => {
						$a.append( $( '<a class="wprat-btn wprat-btn--sm"></a>' ).attr( 'href', App.cfg.adminUrl + '?page=wprat-tester&method=' + m + '&url=' + encodeURIComponent( r.example_url ) ).html( 'Try ' + App.esc( m ) ) );
					} );
					$b.append( $a );
				} );
				$g.append( $e );
			} );
			$w.append( $g );
		} );
	}

	$( function () {
		App.api( 'endpoints_list' ).then( ( d ) => {
			routes = d.items;
			browse();
			const $c = $( '#wprat-docs-ns' ).attr( 'aria-busy', 'false' ).empty();
			const counts = {};
			d.items.forEach( ( i ) => ( counts[ i.namespace ] = ( counts[ i.namespace ] || 0 ) + 1 ) );
			d.namespaces.sort().forEach( ( n ) => {
				const $l = $( '<label class="wprat-chip"><input type="checkbox"> <span></span></label>' );
				$l.find( 'input' ).val( n );
				$l.find( 'span' ).text( n + ' (' + ( counts[ n ] || 0 ) + ')' );
				$c.append( $l );
			} );
		} ).catch( App.error );

		$( '[data-docs]' ).on( 'click', function () {
			const $b = $( this ).addClass( 'is-loading' );
			const ns = $( '#wprat-docs-ns input:checked' ).map( ( _, i ) => i.value ).get();
			App.api( 'docs_generate', { format: $b.data( 'docs' ), namespaces: ns } ).then( ( r ) => {
				output = r;
				$( '#wprat-docs-output' ).prop( 'hidden', false );
				$( '#wprat-docs-filename' ).text( r.filename + ' — ' + App.bytes( r.content.length ) );
				const preview = r.content.length > 200000 ? r.content.slice( 0, 200000 ) + '\n… (preview truncated — download for the full file)' : r.content;
				$( '#wprat-docs-preview' ).text( preview );
				$( '#wprat-docs-output' )[ 0 ].scrollIntoView( { behavior: 'smooth', block: 'start' } );
			} ).catch( App.error ).finally( () => $b.removeClass( 'is-loading' ) );
		} );
		$( '#wprat-docs-search' ).on( 'input', browse );
		$( '#wprat-docs-public' ).prop( 'checked', !! App.cfg.publicDocs ).on( 'change', function () {
			App.api( 'docs_public', { enabled: this.checked ? 1 : 0 } ).then( ( r ) => App.toast( r.message, 'success' ) ).catch( App.error );
		} );
		$( '#wprat-docs-copy' ).on( 'click', () => output && App.copy( output.content ) );
		$( '#wprat-docs-download' ).on( 'click', () => output && App.download( output.filename, output.content, output.mime ) );
	} );
}( jQuery, window.WPRATApp ) );
