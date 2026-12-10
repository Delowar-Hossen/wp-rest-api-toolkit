/**
 * Headless & CORS screen.
 */
/* global jQuery, WPRATApp */
( function ( $, App ) {
	'use strict';

	let cfg = null;
	let types = [];
	let taxes = [];
	let metaType = 'post';

	function typeTable( el, list, key ) {
		const $t = $( '<div class="wprat-table-wrap"><table class="wprat-table"><thead><tr><th>Name</th><th>In REST API</th><th>Expose</th><th>URL</th></tr></thead><tbody></tbody></table></div>' );
		list.forEach( ( t ) => {
			const own = ( cfg[ key ] || {} )[ t.slug ] || {};
			const $tr = $( '<tr><td><strong></strong> <code></code></td><td></td><td><input type="checkbox" aria-label="Expose in REST"></td><td><span class="wprat-muted"></span><input class="wprat-input wprat-input--sm" placeholder="url-slug"></td></tr>' );
			$tr.find( 'strong' ).text( t.label );
			$tr.find( 'code' ).text( t.slug );
			$tr.find( 'td' ).eq( 1 ).html( t.in_rest ? App.badge( 'yes', 'success' ) : App.badge( 'hidden', 'neutral' ) );
			$tr.find( '[type=checkbox]' ).prop( 'checked', !! own.enabled ).prop( 'disabled', t.in_rest && ! own.enabled ).attr( 'title', t.in_rest && ! own.enabled ? 'Already in the REST API' : '' ).on( 'change', function () {
				cfg[ key ][ t.slug ] = Object.assign( {}, cfg[ key ][ t.slug ] || {}, { enabled: this.checked } );
			} );
			$tr.find( '.wprat-muted' ).text( '/wp/v2/' );
			$tr.find( 'input.wprat-input' ).val( own.rest_base || '' ).attr( 'placeholder', t.rest_base ).on( 'input', function () {
				cfg[ key ][ t.slug ] = Object.assign( {}, cfg[ key ][ t.slug ] || {}, { rest_base: this.value } );
			} );
			$t.find( 'tbody' ).append( $tr );
		} );
		$( el ).append( $t );
	}

	function paintTypes() {
		const $w = $( '#wprat-hl-types' ).empty();
		$w.append( '<h4>Post types</h4>' );
		typeTable( $w, types, 'post_types' );
		$w.append( '<h4 class="wprat-mt">Taxonomies</h4>' );
		typeTable( $w, taxes, 'taxonomies' );
	}

	function paintMeta() {
		const $w = $( '#wprat-hl-meta' ).empty();
		const $bar = $( '<div class="wprat-inline"><label>Content type <select class="wprat-select wprat-select--sm" data-type></select></label><select class="wprat-select wprat-select--sm" data-keys><option value="">Pick a field used by this type…</option></select><button type="button" class="wprat-btn wprat-btn--sm" data-add>+ Add field</button></div>' );
		types.forEach( ( t ) => $bar.find( '[data-type]' ).append( $( '<option></option>' ).val( t.slug ).text( t.label ) ) );
		$bar.find( '[data-type]' ).val( metaType ).on( 'change', function () {
			metaType = this.value;
			paintMeta();
		} );
		App.api( 'headless_meta_keys', { post_type: metaType } ).then( ( d ) => {
			d.keys.forEach( ( k ) => $bar.find( '[data-keys]' ).append( $( '<option></option>' ).val( k ).text( k ) ) );
		} ).catch( () => {} );
		$bar.find( '[data-add]' ).on( 'click', () => {
			const k = $bar.find( '[data-keys]' ).val();
			if ( ! k ) {
				App.toast( 'Pick a field first.', 'warning' );
				return;
			}
			cfg.meta[ metaType ] = ( cfg.meta[ metaType ] || [] ).concat( [ { key: k, alias: k.replace( /[^a-z0-9_]/gi, '_' ).toLowerCase() } ] );
			paintMeta();
		} );
		$w.append( $bar );
		const fields = cfg.meta[ metaType ] || [];
		if ( ! fields.length ) {
			$w.append( $( '<p class="wprat-muted wprat-mt"></p>' ).text( 'No custom fields added for this content type.' ) );
		} else {
			const $t = $( '<div class="wprat-table-wrap wprat-mt"><table class="wprat-table"><thead><tr><th>Meta key</th><th>Name in the response</th><th></th></tr></thead><tbody></tbody></table></div>' );
			fields.forEach( ( f, i ) => {
				const $tr = $( '<tr><td><code></code></td><td><input class="wprat-input wprat-input--sm"></td><td><button type="button" class="wprat-icon-btn" aria-label="Remove">×</button></td></tr>' );
				$tr.find( 'code' ).text( f.key );
				$tr.find( 'input' ).val( f.alias ).on( 'input', function () {
					f.alias = this.value;
				} );
				$tr.find( 'button' ).on( 'click', () => {
					fields.splice( i, 1 );
					paintMeta();
				} );
				$t.find( 'tbody' ).append( $tr );
			} );
			$w.append( $t );
		}
	}

	function load() {
		App.api( 'headless_get' ).then( ( d ) => {
			cfg = d.config;
			cfg.post_types = Array.isArray( cfg.post_types ) ? {} : cfg.post_types || {};
			cfg.taxonomies = Array.isArray( cfg.taxonomies ) ? {} : cfg.taxonomies || {};
			cfg.meta = Array.isArray( cfg.meta ) ? {} : cfg.meta || {};
			types = d.post_types;
			taxes = d.taxonomies;
			const c = cfg.cors;
			$( '#wprat-cors-enabled' ).prop( 'checked', !! c.enabled );
			$( '#wprat-cors-origins' ).val( c.origins );
			$( '#wprat-cors-methods' ).val( c.methods );
			$( '#wprat-cors-headers' ).val( c.headers );
			$( '#wprat-cors-creds' ).prop( 'checked', !! c.credentials );
			$( '#wprat-cors-maxage' ).val( c.max_age );
			const $acf = $( '#wprat-hl-acf' ).empty();
			if ( d.acf ) {
				const $l = $( '<span class="wprat-inline"><span class="wprat-muted">ACF fields as <code>acf_fields</code>:</span></span>' );
				types.forEach( ( t ) => {
					const $c = $( '<label class="wprat-chip"><input type="checkbox"> <span></span></label>' );
					$c.find( 'span' ).text( t.label );
					$c.find( 'input' ).prop( 'checked', ( cfg.acf || [] ).indexOf( t.slug ) !== -1 ).on( 'change', function () {
						cfg.acf = ( cfg.acf || [] ).filter( ( x ) => x !== t.slug ).concat( this.checked ? [ t.slug ] : [] );
					} );
					$l.append( $c );
				} );
				$acf.append( $l );
			}
			paintTypes();
			paintMeta();
		} ).catch( App.error );
	}

	function save() {
		cfg.cors = {
			enabled: $( '#wprat-cors-enabled' ).is( ':checked' ) ? 1 : 0,
			origins: $( '#wprat-cors-origins' ).val(),
			methods: $( '#wprat-cors-methods' ).val(),
			headers: $( '#wprat-cors-headers' ).val(),
			credentials: $( '#wprat-cors-creds' ).is( ':checked' ) ? 1 : 0,
			max_age: Number( $( '#wprat-cors-maxage' ).val() ),
		};
		if ( cfg.cors.credentials && /(^|\n)\s*\*\s*($|\n)/.test( cfg.cors.origins ) ) {
			App.toast( '"*" cannot be combined with credentials. List your exact origins instead.', 'error' );
			return;
		}
		const $b = $( '#wprat-hl-save' ).addClass( 'is-loading' );
		App.api( 'headless_save', { config: JSON.stringify( cfg ) } ).then( ( r ) => {
			App.toast( r.message, 'success' );
			load();
		} ).catch( App.error ).finally( () => $b.removeClass( 'is-loading' ) );
	}

	function check() {
		const origin = $( '#wprat-cc-origin' ).val().trim();
		if ( ! /^https?:\/\//.test( origin ) ) {
			App.toast( 'Enter your app\'s origin, e.g. https://app.example.com', 'warning' );
			return;
		}
		App.api( 'cors_check', { origin: origin, method: $( '#wprat-cc-method' ).val(), headers: $( '#wprat-cc-headers' ).val(), credentials: $( '#wprat-cc-creds' ).is( ':checked' ) ? 1 : 0 } ).then( ( d ) => {
			const $r = $( '#wprat-cc-result' ).empty();
			$r.append( $( '<div class="wprat-notice"></div>' ).addClass( d.ok ? 'wprat-notice--success' : 'wprat-notice--danger' ).text( d.summary ) );
			if ( d.issues.length ) {
				const $u = $( '<ul class="wprat-checks"></ul>' );
				d.issues.forEach( ( i ) => $u.append( $( '<li><span class="wprat-dot wprat-dot--critical"></span><div></div></li>' ).find( 'div' ).text( i ).end() ) );
				$r.append( $u );
			}
			if ( Object.keys( d.headers || {} ).length ) {
				$r.append( '<p class="wprat-help">Headers the browser would receive:</p>' ).append( $( '<pre class="wprat-code"></pre>' ).text( Object.keys( d.headers ).map( ( k ) => k + ': ' + d.headers[ k ] ).join( '\n' ) ) );
			}
		} ).catch( App.error );
	}

	$( function () {
		load();
		$( '#wprat-hl-save' ).on( 'click', save );
		$( '#wprat-cc-run' ).on( 'click', check );
	} );
}( jQuery, window.WPRATApp ) );
