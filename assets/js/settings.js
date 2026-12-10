/**
 * Settings screen.
 */
/* global jQuery, WPRATApp */
( function ( $, App ) {
	'use strict';

	const $form = () => $( '#wprat-settings-form' );

	function values() {
		const out = {};
		$form().find( 'input[name], select[name], textarea[name]' ).each( function () {
			if ( this.type === 'checkbox' ) {
				out[ this.name ] = this.checked ? '1' : '0';
			} else {
				out[ this.name ] = this.value;
			}
		} );
		return out;
	}

	function fill( s ) {
		Object.keys( s ).forEach( ( k ) => {
			const $f = $form().find( '[name="' + k + '"]' );
			if ( $f.is( ':checkbox' ) ) {
				$f.prop( 'checked', !! s[ k ] );
			} else {
				$f.val( s[ k ] );
			}
		} );
		conditional();
	}

	function conditional() {
		$form().find( '[data-show-if]' ).each( function () {
			const [ name, val ] = $( this ).data( 'show-if' ).split( '=' );
			$( this ).prop( 'hidden', $form().find( '[name="' + name + '"]' ).val() !== val );
		} );
	}

	function done( r ) {
		fill( r.settings );
		App.toast( r.message, 'success' );
		( r.warnings || [] ).forEach( ( w ) => App.toast( w, 'warning' ) );
	}

	$( function () {
		conditional();
		$form().on( 'change', 'select', conditional );
		$form().on( 'submit', ( e ) => {
			e.preventDefault();
			const $b = $form().find( '[type=submit]' ).addClass( 'is-loading' );
			App.api( 'settings_save', { settings: values() } ).then( done ).catch( App.error ).finally( () => $b.removeClass( 'is-loading' ) );
		} );
		$( '#wprat-settings-reset' ).on( 'click', () => App.confirm( 'Reset all settings to their defaults?', { confirmLabel: 'Reset' } ).then( ( ok ) => ok && App.api( 'settings_reset' ).then( done ).catch( App.error ) ) );
		$( '#wprat-settings-export' ).on( 'click', () => App.api( 'settings_export' ).then( ( r ) => App.download( r.filename, JSON.stringify( r.content, null, 2 ), 'application/json' ) ).catch( App.error ) );
		$( '#wprat-settings-import' ).on( 'change', function () {
			const file = this.files[ 0 ];
			this.value = '';
			if ( ! file ) {
				return;
			}
			if ( file.size > 65536 ) {
				App.toast( 'That file is too large to be a settings export.', 'error' );
				return;
			}
			const reader = new FileReader();
			reader.onload = () => App.confirm( 'Import settings from ' + file.name + '? Current settings will be replaced.', { confirmLabel: 'Import' } ).then( ( ok ) => ok && App.api( 'settings_import', { json: reader.result } ).then( done ).catch( App.error ) );
			reader.readAsText( file );
		} );
		$( '[data-cleanup]' ).on( 'click', function () {
			const what = $( this ).data( 'cleanup' );
			const label = $( this ).text().trim();
			App.confirm( label + '?' + ( what === 'retention' ? '' : ' This cannot be undone.' ), { danger: what !== 'retention', confirmLabel: what === 'retention' ? 'Run' : 'Delete' } ).then( ( ok ) => ok && App.api( 'data_cleanup', { what: what } ).then( ( r ) => App.toast( r.message, 'success' ) ).catch( App.error ) );
		} );
	} );
}( jQuery, window.WPRATApp ) );
