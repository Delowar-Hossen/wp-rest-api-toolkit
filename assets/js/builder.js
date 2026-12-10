/**
 * No-code endpoint builder.
 */
/* global jQuery, WPRATApp */
( function ( $, App ) {
	'use strict';

	let data = null;
	const ACCESS = { public: 'Everyone', logged_in: 'Logged-in users', api_clients: 'API clients (key / app password / JWT)' };

	function list() {
		App.api( 'builder_list' ).then( ( d ) => {
			data = d;
			App.table( '#wprat-eb-list', [
				{ key: 'title', label: 'Endpoint', render: ( r ) => '<strong>' + App.esc( r.title ) + '</strong><br><a href="' + App.esc( r.url ) + '" target="_blank" rel="noopener noreferrer"><code>' + App.esc( r.url ) + '</code></a>' },
				{ key: 'post_type', label: 'Content', render: ( r ) => App.esc( d.post_types[ r.post_type ] || r.post_type ) },
				{ key: 'fields', label: 'Fields', render: ( r ) => App.esc( [].concat( r.fields.core || [], ( r.fields.meta || [] ).map( ( m ) => m.alias || m.key ), r.fields.acf || [] ).join( ', ' ) ) },
				{ key: 'access', label: 'Access', render: ( r ) => App.badge( ACCESS[ r.access ] || r.access, r.access === 'public' ? 'info' : 'success' ) },
				{ key: 'enabled', label: 'Status', render: ( r ) => ( Number( r.enabled ) ? App.badge( 'live', 'success' ) : App.badge( 'off', 'neutral' ) ) },
				{ key: 'id', label: '', render: () => '<button type="button" class="wprat-link-btn" data-act="test">Test</button> <button type="button" class="wprat-link-btn" data-act="edit">Edit</button> <button type="button" class="wprat-link-btn wprat-link-btn--danger" data-act="del">Delete</button>' },
			], d.items, { emptyText: 'No custom endpoints yet. Click "New endpoint" to create your first one.', emptyIcon: 'database-add' } );
			$( '#wprat-eb-list tbody tr' ).each( function ( i ) {
				const r = d.items[ i ];
				$( this ).find( '[data-act="edit"]' ).on( 'click', () => edit( r ) );
				$( this ).find( '[data-act="test"]' ).on( 'click', () => ( window.location.href = App.cfg.adminUrl + '?page=wprat-tester&url=' + encodeURIComponent( r.url ) ) );
				$( this ).find( '[data-act="del"]' ).on( 'click', () => App.confirm( 'Delete the endpoint "' + r.title + '"? Apps using ' + r.url + ' will get a 404.', { danger: true, confirmLabel: 'Delete' } ).then( ( ok ) => ok && App.api( 'builder_delete', { id: r.id } ).then( ( x ) => {
					App.toast( x.message, 'success' );
					list();
				} ).catch( App.error ) ) );
			} );
		} ).catch( App.error );
	}

	function edit( r ) {
		r = r || { id: 0, title: '', slug: '', post_type: 'post', fields: { core: [ 'id', 'title', 'link', 'date', 'excerpt', 'featured_image' ], meta: [], acf: [] }, filters: { category: '', tag: '', orderby: 'date', order: 'DESC' }, per_page: 10, access: 'public', enabled: 1 };
		const $b = $(
			'<div class="wprat-eb-form">' +
				'<div class="wprat-grid wprat-grid--2">' +
				'<div class="wprat-form-row"><label>Name</label><input class="wprat-input" data-f="title" placeholder="Latest news"></div>' +
				'<div class="wprat-form-row"><label>URL slug</label><div class="wprat-inline"><span class="wprat-muted">/wprat-custom/v1/</span><input class="wprat-input wprat-input--sm" data-f="slug" placeholder="latest-news"></div></div>' +
				'<div class="wprat-form-row"><label>Content</label><select class="wprat-select" data-f="post_type"></select></div>' +
				'<div class="wprat-form-row"><label>Who can use it</label><select class="wprat-select" data-f="access"></select></div>' +
				'</div>' +
				'<label>Fields to include</label><div class="wprat-chips" data-core></div>' +
				'<div class="wprat-form-row wprat-mt"><label>Custom field keys (comma separated, optional)</label><input class="wprat-input" data-meta placeholder="price, subtitle"></div>' +
				'<div class="wprat-form-row" data-acf-row hidden><label>ACF field names (comma separated, optional)</label><input class="wprat-input" data-acf></div>' +
				'<div class="wprat-grid wprat-grid--2">' +
				'<div class="wprat-form-row"><label>Only category (slug, optional)</label><input class="wprat-input" data-flt="category"></div>' +
				'<div class="wprat-form-row"><label>Only tag (slug, optional)</label><input class="wprat-input" data-flt="tag"></div>' +
				'<div class="wprat-form-row"><label>Order by</label><select class="wprat-select" data-flt="orderby"><option value="date">Date</option><option value="modified">Last modified</option><option value="title">Title</option><option value="menu_order">Menu order</option><option value="rand">Random</option></select></div>' +
				'<div class="wprat-form-row"><label>Order</label><select class="wprat-select" data-flt="order"><option value="DESC">Newest / Z→A first</option><option value="ASC">Oldest / A→Z first</option></select></div>' +
				'<div class="wprat-form-row"><label>Items per page</label><input type="number" min="1" max="100" class="wprat-input wprat-input--xs" data-f="per_page"></div>' +
				'<div class="wprat-form-row"><label class="wprat-switch"><input type="checkbox" data-f="enabled"><span></span> Live</label></div>' +
				'</div>' +
				'<p class="wprat-help">Apps can add <code>?page=2</code>, <code>?per_page=20</code> and <code>?search=word</code>. Responses include X-WP-Total and X-WP-TotalPages headers.</p>' +
			'</div>'
		);
		Object.keys( data.post_types ).forEach( ( k ) => $b.find( '[data-f="post_type"]' ).append( $( '<option></option>' ).val( k ).text( data.post_types[ k ] ) ) );
		Object.keys( ACCESS ).forEach( ( k ) => $b.find( '[data-f="access"]' ).append( $( '<option></option>' ).val( k ).text( ACCESS[ k ] ) ) );
		Object.keys( data.core_fields ).forEach( ( k ) => {
			const $c = $( '<label class="wprat-chip"><input type="checkbox"> <span></span></label>' );
			$c.find( 'input' ).val( k ).prop( 'checked', ( r.fields.core || [] ).indexOf( k ) !== -1 );
			$c.find( 'span' ).text( data.core_fields[ k ] );
			$b.find( '[data-core]' ).append( $c );
		} );
		[ 'title', 'slug', 'post_type', 'access', 'per_page' ].forEach( ( k ) => $b.find( '[data-f="' + k + '"]' ).val( r[ k ] ) );
		$b.find( '[data-f="enabled"]' ).prop( 'checked', Number( r.enabled ) === 1 );
		Object.keys( r.filters || {} ).forEach( ( k ) => $b.find( '[data-flt="' + k + '"]' ).val( r.filters[ k ] ) );
		$b.find( '[data-meta]' ).val( ( r.fields.meta || [] ).map( ( m ) => m.key ).join( ', ' ) );
		$b.find( '[data-acf-row]' ).prop( 'hidden', ! data.acf );
		$b.find( '[data-acf]' ).val( ( r.fields.acf || [] ).join( ', ' ) );
		$b.find( '[data-f="title"]' ).on( 'input', function () {
			if ( ! r.id ) {
				$b.find( '[data-f="slug"]' ).val( this.value.toLowerCase().replace( /[^a-z0-9]+/g, '-' ).replace( /^-|-$/g, '' ) );
			}
		} );
		const split = ( v ) => v.split( ',' ).map( ( x ) => x.trim() ).filter( Boolean );
		App.modal( {
			title: r.id ? 'Edit endpoint' : 'New endpoint',
			body: $b,
			wide: true,
			buttons: [
				{ label: 'Cancel', className: 'wprat-btn--ghost', onClick: ( c ) => c() },
				{
					label: 'Save endpoint',
					className: 'wprat-btn--primary',
					onClick: ( close, $btn ) => {
						const ep = {
							id: r.id,
							title: $b.find( '[data-f="title"]' ).val(),
							slug: $b.find( '[data-f="slug"]' ).val(),
							post_type: $b.find( '[data-f="post_type"]' ).val(),
							access: $b.find( '[data-f="access"]' ).val(),
							per_page: Number( $b.find( '[data-f="per_page"]' ).val() ),
							enabled: $b.find( '[data-f="enabled"]' ).is( ':checked' ) ? 1 : 0,
							fields: {
								core: $b.find( '[data-core] input:checked' ).map( ( _, x ) => x.value ).get(),
								meta: split( $b.find( '[data-meta]' ).val() ).map( ( k ) => ( { key: k, alias: '' } ) ),
								acf: split( $b.find( '[data-acf]' ).val() ),
							},
							filters: {},
						};
						$b.find( '[data-flt]' ).each( function () {
							ep.filters[ $( this ).data( 'flt' ) ] = this.value;
						} );
						$btn.addClass( 'is-loading' );
						App.api( 'builder_save', { endpoint: JSON.stringify( ep ) } ).then( ( x ) => {
							App.toast( x.message, 'success' );
							close();
							list();
						} ).catch( App.error ).finally( () => $btn.removeClass( 'is-loading' ) );
					},
				},
			],
		} );
	}

	$( function () {
		list();
		$( '#wprat-eb-new' ).on( 'click', () => ( data ? edit() : App.toast( 'Still loading…', 'info' ) ) );
	} );
}( jQuery, window.WPRATApp ) );
