/**
 * Request tester screen (Postman-style): environments, collections, tests, code snippets,
 * collection runner and response compare.
 *
 * Environment variables live only in this browser (localStorage) and are substituted
 * before a request leaves the page, so tokens stored in variables never reach the server.
 */
/* global jQuery, WPRATApp */
( function ( $, App ) {
	'use strict';

	let kvQuery;
	let kvHeaders;
	let kvForm;
	let bodyType = 'none';
	let savedId = 0;
	let savedName = '';
	let savedCollection = '';
	let tests = [];
	let lang = 'curl';
	let historyItems = [];
	const collapsed = {};

	const AUTH_HELP = {
		session: 'Runs in-process as you (' + App.cfg.userLogin + '), like a logged-in browser request with a valid REST nonce. Your cookie is never sent over the network.',
		none: 'Runs as an anonymous visitor — useful for checking what is public.',
		app_password: 'Sends a real HTTP request with Basic auth. Create one in the Authentication screen.',
		toolkit_key: 'Sends a real HTTP request with the X-WPRAT-Key header.',
		bearer: 'Sends "Authorization: Bearer <token>" — for JWT tokens or external APIs.',
		basic: 'Sends HTTP Basic credentials.',
	};

	const TEST_TYPES = {
		status: { label: 'Status code is', path: false, ph: '200' },
		time_lt: { label: 'Response time below (ms)', path: false, ph: '500' },
		body_contains: { label: 'Body contains text', path: false, ph: 'Hello' },
		json_exists: { label: 'JSON field exists', path: true, ph: '' },
		json_eq: { label: 'JSON field equals', path: true, ph: 'value' },
		header_exists: { label: 'Header exists', path: true, ph: '' },
	};

	/* ------------------------------------------------------------ environments */

	const ENV_KEY = 'wprat_envs_' + App.cfg.userId;

	function defaultEnvs() {
		return {
			active: 0,
			list: [ { name: 'This site', vars: [ { key: 'base_url', value: App.cfg.restUrl.replace( /\/$/, '' ), enabled: true } ] } ],
		};
	}

	function loadEnvs() {
		try {
			const v = JSON.parse( window.localStorage.getItem( ENV_KEY ) || 'null' );
			return v && Array.isArray( v.list ) && v.list.length ? v : defaultEnvs();
		} catch ( e ) {
			return defaultEnvs();
		}
	}

	function saveEnvs( v ) {
		try {
			window.localStorage.setItem( ENV_KEY, JSON.stringify( v ) );
		} catch ( e ) {
			App.toast( 'Your browser blocked local storage; environments last until you leave the page.', 'warning' );
		}
	}

	let envs = loadEnvs();

	function paintEnvSelect() {
		const $s = $( '#wprat-env' ).empty().append( $( '<option value="-1"></option>' ).text( 'No environment' ) );
		envs.list.forEach( ( e, i ) => $s.append( $( '<option></option>' ).val( i ).text( e.name ) ) );
		$s.val( String( envs.active ) );
	}

	function vars() {
		const env = envs.list[ envs.active ];
		const out = {};
		( env ? env.vars : [] ).filter( ( v ) => v.enabled !== false && v.key ).forEach( ( v ) => {
			out[ v.key ] = v.value;
		} );
		return out;
	}

	function subst( text, v, missing ) {
		return String( text === undefined || text === null ? '' : text ).replace( /\{\{\s*([A-Za-z0-9_.\-]+)\s*\}\}/g, ( m, k ) => {
			if ( Object.prototype.hasOwnProperty.call( v, k ) ) {
				return v[ k ];
			}
			missing.add( k );
			return m;
		} );
	}

	/** Replace {{vars}} in every part of a request. Returns {req, missing[]}. */
	function resolve( req ) {
		const v = vars();
		const missing = new Set();
		const rows = ( list ) => ( list || [] ).map( ( r ) => Object.assign( {}, r, { key: subst( r.key, v, missing ), value: subst( r.value, v, missing ) } ) );
		const out = Object.assign( {}, req, {
			url: subst( req.url, v, missing ),
			headers: rows( req.headers ),
			query: rows( req.query ),
			form: rows( req.form ),
			body: subst( req.body, v, missing ),
			auth: Object.assign( {}, req.auth, {
				username: subst( ( req.auth || {} ).username, v, missing ),
				password: subst( ( req.auth || {} ).password, v, missing ),
				token: subst( ( req.auth || {} ).token, v, missing ),
			} ),
		} );
		return { req: out, missing: Array.from( missing ) };
	}

	function manageEnvs() {
		let draft = JSON.parse( JSON.stringify( envs ) );
		let idx = Math.max( 0, draft.active );
		const $body = $(
			'<div class="wprat-env-editor">' +
				'<div class="wprat-inline"><select class="wprat-select" data-env-pick></select>' +
				'<button type="button" class="wprat-btn wprat-btn--sm" data-env-add>+ New</button>' +
				'<button type="button" class="wprat-btn wprat-btn--sm wprat-btn--danger-ghost" data-env-del>Delete</button></div>' +
				'<div class="wprat-form-row"><label>Name</label><input class="wprat-input" data-env-name maxlength="60"></div>' +
				'<label>Variables — use them as <code>{{name}}</code> in the URL, params, headers, body or auth fields</label>' +
				'<div class="wprat-kv" data-env-vars></div>' +
				'<p class="wprat-help">Stored only in this browser. Values are substituted before sending and are never saved on the server.</p>' +
			'</div>'
		);
		let kv;
		const paint = () => {
			const $p = $body.find( '[data-env-pick]' ).empty();
			draft.list.forEach( ( e, i ) => $p.append( $( '<option></option>' ).val( i ).text( e.name ) ) );
			$p.val( String( idx ) );
			$body.find( '[data-env-name]' ).val( draft.list[ idx ] ? draft.list[ idx ].name : '' );
			kv = App.kvEditor( $body.find( '[data-env-vars]' ), draft.list[ idx ] ? draft.list[ idx ].vars : [] );
		};
		const keep = () => {
			if ( draft.list[ idx ] ) {
				draft.list[ idx ].name = $body.find( '[data-env-name]' ).val().trim() || 'Environment';
				draft.list[ idx ].vars = kv.get();
			}
		};
		$body.on( 'change', '[data-env-pick]', function () {
			keep();
			idx = Number( this.value );
			paint();
		} );
		$body.on( 'click', '[data-env-add]', () => {
			keep();
			draft.list.push( { name: 'New environment', vars: [] } );
			idx = draft.list.length - 1;
			paint();
		} );
		$body.on( 'click', '[data-env-del]', () => {
			draft.list.splice( idx, 1 );
			if ( ! draft.list.length ) {
				draft = defaultEnvs();
			}
			idx = 0;
			paint();
		} );
		paint();
		App.modal( {
			title: 'Environments',
			body: $body,
			wide: true,
			buttons: [
				{ label: 'Cancel', className: 'wprat-btn--ghost', onClick: ( c ) => c() },
				{
					label: 'Save',
					className: 'wprat-btn--primary',
					onClick: ( close ) => {
						keep();
						draft.active = idx;
						envs = draft;
						saveEnvs( envs );
						paintEnvSelect();
						renderCode();
						close();
					},
				},
			],
		} );
	}

	/* ----------------------------------------------------------- request state */

	function collect() {
		return {
			method: $( '#wprat-method' ).val(),
			url: $( '#wprat-url' ).val().trim(),
			mode: $( '#wprat-mode' ).val(),
			follow_redirects: $( '#wprat-follow' ).is( ':checked' ),
			headers: kvHeaders.get(),
			query: kvQuery.get(),
			form: kvForm.get(),
			body_type: bodyType,
			body: $( '#wprat-body' ).val(),
			auth: {
				type: $( '#wprat-auth-type' ).val(),
				username: $( '#wprat-auth-user' ).val(),
				password: $( '#wprat-auth-pass' ).val(),
				token: $( '#wprat-auth-token' ).val(),
			},
		};
	}

	function apply( r ) {
		$( '#wprat-method' ).val( r.method || 'GET' );
		$( '#wprat-url' ).val( r.url || '' );
		$( '#wprat-mode' ).val( r.mode || 'auto' );
		kvQuery.set( r.query || [] );
		kvHeaders.set( r.headers || [] );
		kvForm.set( r.form || [] );
		$( '#wprat-body' ).val( r.body || '' );
		setBodyType( r.body_type || 'none' );
		$( '#wprat-auth-type' ).val( ( r.auth && r.auth.type ) || 'session' ).trigger( 'change' );
		$( '#wprat-auth-user' ).val( ( r.auth && r.auth.username ) || '' );
		$( '#wprat-auth-pass, #wprat-auth-token' ).val( '' );
		counts();
		renderCode();
	}

	/** Accept either row arrays or {k: v} objects (history entries store objects). */
	function toRows( v ) {
		if ( Array.isArray( v ) ) {
			return v;
		}
		return Object.keys( v || {} ).map( ( k ) => ( { key: k, value: v[ k ], enabled: true } ) );
	}

	function counts() {
		$( '[data-count="query"]' ).text( kvQuery.get().filter( ( r ) => r.enabled ).length || '' );
		$( '[data-count="headers"]' ).text( kvHeaders.get().filter( ( r ) => r.enabled ).length || '' );
		$( '[data-count="tests"]' ).text( tests.length || '' );
		renderCode();
	}

	function setBodyType( t ) {
		bodyType = t;
		$( '[data-body-type]' ).removeClass( 'is-active' ).attr( 'aria-checked', 'false' ).filter( '[data-body-type="' + t + '"]' ).addClass( 'is-active' ).attr( 'aria-checked', 'true' );
		$( '[data-body-panel]' ).each( function () {
			$( this ).prop( 'hidden', $( this ).data( 'body-panel' ).split( ' ' ).indexOf( t ) === -1 );
		} );
	}

	/* ------------------------------------------------------------------ tests */

	function paintTests() {
		const $t = $( '#wprat-tests' ).empty();
		if ( ! tests.length ) {
			$t.append( $( '<p class="wprat-muted"></p>' ).text( 'No checks yet.' ) );
		}
		tests.forEach( ( t, i ) => {
			const $row = $( '<div class="wprat-test-row"><select class="wprat-select wprat-select--sm" data-t="type"></select><input class="wprat-input wprat-input--sm" data-t="path" placeholder="field.path (e.g. 0.id)"><input class="wprat-input wprat-input--sm" data-t="value"><button type="button" class="wprat-icon-btn" aria-label="Remove check">×</button></div>' );
			Object.keys( TEST_TYPES ).forEach( ( k ) => $row.find( 'select' ).append( $( '<option></option>' ).val( k ).text( TEST_TYPES[ k ].label ) ) );
			$row.find( 'select' ).val( t.type );
			$row.find( '[data-t="path"]' ).val( t.path || '' ).prop( 'hidden', ! TEST_TYPES[ t.type ].path ).attr( 'placeholder', t.type === 'header_exists' ? 'Header name' : 'field.path (e.g. 0.id)' );
			$row.find( '[data-t="value"]' ).val( t.value || '' ).attr( 'placeholder', TEST_TYPES[ t.type ].ph ).prop( 'hidden', t.type === 'json_exists' || t.type === 'header_exists' );
			$row.on( 'change input', '[data-t]', function () {
				tests[ i ][ $( this ).data( 't' ) ] = this.value;
				if ( $( this ).data( 't' ) === 'type' ) {
					paintTests();
				}
			} );
			$row.find( 'button' ).on( 'click', () => {
				tests.splice( i, 1 );
				paintTests();
				counts();
			} );
			$t.append( $row );
		} );
	}

	function getPath( obj, path ) {
		return String( path || '' ).split( '.' ).filter( ( p ) => p !== '' ).reduce( ( o, k ) => ( o !== null && o !== undefined && typeof o === 'object' && k in o ? o[ k ] : undefined ), obj );
	}

	/** Evaluate checks against a response. Returns [{label, ok, detail}]. */
	function runTests( list, res ) {
		let json;
		try {
			json = JSON.parse( res.body );
		} catch ( e ) {
			json = undefined;
		}
		const headers = {};
		Object.keys( res.headers || {} ).forEach( ( k ) => {
			headers[ k.toLowerCase() ] = res.headers[ k ];
		} );
		return ( list || [] ).map( ( t ) => {
			const def = TEST_TYPES[ t.type ] || { label: t.type };
			let ok = false;
			let detail = '';
			switch ( t.type ) {
				case 'status':
					ok = Number( res.status ) === Number( t.value );
					detail = 'got ' + res.status;
					break;
				case 'time_lt':
					ok = Number( res.duration_ms ) < Number( t.value );
					detail = 'took ' + App.ms( res.duration_ms );
					break;
				case 'body_contains':
					ok = String( res.body || '' ).indexOf( t.value ) !== -1;
					break;
				case 'json_exists':
					ok = getPath( json, t.path ) !== undefined;
					break;
				case 'json_eq': {
					const v = getPath( json, t.path );
					ok = v !== undefined && String( typeof v === 'object' ? JSON.stringify( v ) : v ) === String( t.value );
					detail = 'got ' + ( v === undefined ? 'nothing' : String( typeof v === 'object' ? JSON.stringify( v ) : v ).slice( 0, 60 ) );
					break;
				}
				case 'header_exists':
					ok = Object.prototype.hasOwnProperty.call( headers, String( t.path || '' ).toLowerCase() );
					break;
			}
			const label = def.label + ( t.path ? ' ' + t.path : '' ) + ( t.value && t.type !== 'json_exists' && t.type !== 'header_exists' ? ' → ' + t.value : '' );
			return { label: label, ok: ok, detail: detail };
		} );
	}

	function showTestResults( results ) {
		const $r = $( '#wprat-test-results' ).empty();
		if ( ! results.length ) {
			return;
		}
		const passed = results.filter( ( r ) => r.ok ).length;
		const $c = $( '<section class="wprat-card wprat-test-results"><header class="wprat-card__head"><h3></h3></header><ul class="wprat-checks"></ul></section>' );
		$c.find( 'h3' ).html( 'Checks ' + App.badge( passed + ' / ' + results.length + ' passed', passed === results.length ? 'success' : 'danger' ) );
		results.forEach( ( r ) => {
			const $li = $( '<li><span class="wprat-dot"></span><div></div></li>' );
			$li.find( '.wprat-dot' ).addClass( r.ok ? 'wprat-dot--good' : 'wprat-dot--critical' );
			$li.find( 'div' ).text( r.label + ( r.detail ? ' (' + r.detail + ')' : '' ) );
			$c.find( 'ul' ).append( $li );
		} );
		$r.append( $c );
	}

	/* ------------------------------------------------------------ code snippets */

	function shellQuote( s ) {
		return "'" + String( s ).replace( /'/g, "'\\''" ) + "'";
	}

	function buildUrl( r ) {
		const q = ( r.query || [] ).filter( ( x ) => x.enabled !== false && x.key );
		if ( ! q.length ) {
			return r.url;
		}
		const qs = q.map( ( x ) => encodeURIComponent( x.key ) + '=' + encodeURIComponent( x.value ) ).join( '&' );
		return r.url + ( r.url.indexOf( '?' ) === -1 ? '?' : '&' ) + qs;
	}

	/** Headers for snippets — secrets are replaced with placeholders. */
	function snippetHeaders( r ) {
		const h = {};
		( r.headers || [] ).filter( ( x ) => x.enabled !== false && x.key ).forEach( ( x ) => {
			h[ x.key ] = /authorization|key|token|secret|cookie/i.test( x.key ) ? '<' + x.key.toUpperCase().replace( /[^A-Z0-9]/g, '_' ) + '>' : x.value;
		} );
		const a = r.auth || {};
		if ( a.type === 'toolkit_key' ) {
			h[ 'X-WPRAT-Key' ] = '<YOUR_API_KEY>';
		} else if ( a.type === 'bearer' ) {
			h.Authorization = 'Bearer <YOUR_TOKEN>';
		} else if ( a.type === 'app_password' || a.type === 'basic' ) {
			h.Authorization = 'Basic <BASE64_OF_' + ( a.username || 'USERNAME' ) + ':APPLICATION_PASSWORD>';
		}
		let body = null;
		if ( r.body_type === 'json' ) {
			h[ 'Content-Type' ] = h[ 'Content-Type' ] || 'application/json';
			body = r.body;
		} else if ( r.body_type === 'raw' ) {
			body = r.body;
		} else if ( r.body_type === 'form' || r.body_type === 'multipart' ) {
			h[ 'Content-Type' ] = h[ 'Content-Type' ] || 'application/x-www-form-urlencoded';
			body = ( r.form || [] ).filter( ( x ) => x.enabled !== false && x.key ).map( ( x ) => encodeURIComponent( x.key ) + '=' + encodeURIComponent( x.value ) ).join( '&' );
		}
		return { headers: h, body: body };
	}

	function snippet( r, language ) {
		const url = buildUrl( r );
		const m = r.method;
		const p = snippetHeaders( r );
		const hk = Object.keys( p.headers );
		const note = r.auth && r.auth.type === 'session' ? '// Note: "Current session" auth only works inside wp-admin. Use an API key or application password from other apps.\n' : '';
		switch ( language ) {
			case 'curl': {
				let s = 'curl -X ' + m + ' ' + shellQuote( url );
				hk.forEach( ( k ) => {
					s += ' \\\n  -H ' + shellQuote( k + ': ' + p.headers[ k ] );
				} );
				if ( p.body !== null && p.body !== '' ) {
					s += ' \\\n  --data ' + shellQuote( p.body );
				}
				return note.replace( '//', '#' ) + s;
			}
			case 'fetch': {
				const opts = { method: m, headers: p.headers };
				let s = note + 'const response = await fetch(' + JSON.stringify( url ) + ', ' + JSON.stringify( opts, null, 2 );
				if ( p.body !== null && p.body !== '' ) {
					s = s.replace( /\n\}$/, ',\n  "body": ' + JSON.stringify( p.body ) + '\n}' );
				}
				return s + ');\nconst data = await response.json();\nconsole.log(response.status, data);';
			}
			case 'node': {
				let s = note + "const axios = require('axios');\n\nconst res = await axios({\n  method: " + JSON.stringify( m.toLowerCase() ) + ',\n  url: ' + JSON.stringify( url ) + ',\n  headers: ' + JSON.stringify( p.headers, null, 2 ).replace( /\n/g, '\n  ' );
				if ( p.body !== null && p.body !== '' ) {
					s += ',\n  data: ' + JSON.stringify( p.body );
				}
				return s + ',\n});\nconsole.log(res.status, res.data);';
			}
			case 'php': {
				let s = note + '$response = wp_remote_request(\n\t' + phpStr( url ) + ',\n\tarray(\n\t\t\'method\'  => ' + phpStr( m ) + ',\n\t\t\'headers\' => array(\n';
				hk.forEach( ( k ) => {
					s += '\t\t\t' + phpStr( k ) + ' => ' + phpStr( p.headers[ k ] ) + ',\n';
				} );
				s += '\t\t),\n';
				if ( p.body !== null && p.body !== '' ) {
					s += '\t\t\'body\'    => ' + phpStr( p.body ) + ',\n';
				}
				return s + '\t\t\'timeout\' => 15,\n\t)\n);\n$code = wp_remote_retrieve_response_code( $response );\n$data = json_decode( wp_remote_retrieve_body( $response ), true );';
			}
			case 'python': {
				let s = note.replace( '//', '#' ) + 'import requests\n\nresponse = requests.request(\n    ' + JSON.stringify( m ) + ',\n    ' + JSON.stringify( url ) + ',\n    headers=' + JSON.stringify( p.headers, null, 4 ).replace( /\n/g, '\n    ' );
				if ( p.body !== null && p.body !== '' ) {
					s += ',\n    data=' + JSON.stringify( p.body );
				}
				return s + ',\n    timeout=15,\n)\nprint(response.status_code, response.json())';
			}
		}
		return '';
	}

	function phpStr( s ) {
		return "'" + String( s ).replace( /\\/g, '\\\\' ).replace( /'/g, "\\'" ) + "'";
	}

	function renderCode() {
		if ( ! kvQuery ) {
			return;
		}
		const r = resolve( collect() ).req;
		$( '#wprat-code-out' ).text( r.url ? snippet( r, lang ) : '' );
	}

	/* ------------------------------------------------------------------ send */

	function send( e ) {
		e.preventDefault();
		const raw = collect();
		if ( ! raw.url ) {
			App.toast( 'Enter a URL.', 'warning' );
			$( '#wprat-url' ).trigger( 'focus' );
			return;
		}
		const r = resolve( raw );
		if ( r.missing.length ) {
			App.toast( 'Unknown variable(s): ' + r.missing.join( ', ' ) + '. Add them to the environment or pick another one.', 'warning' );
			return;
		}
		const $btn = $( '#wprat-send' ).addClass( 'is-loading' ).prop( 'disabled', true );
		App.loading( '#wprat-response' );
		$( '#wprat-test-results' ).empty();
		App.api( 'tester_send', { request: JSON.stringify( r.req ), saved_id: savedId } )
			.then( ( res ) => {
				App.renderResponse( '#wprat-response', res );
				showTestResults( runTests( tests, res ) );
				loadHistory();
				if ( savedId ) {
					loadSaved();
				}
			} )
			.catch( ( err ) => {
				$( '#wprat-response' ).html( '<div class="wprat-notice wprat-notice--danger"></div>' ).find( '.wprat-notice' ).text( err.message );
			} )
			.finally( () => $btn.removeClass( 'is-loading' ).prop( 'disabled', false ) );
	}

	/* --------------------------------------------------------- saved requests */

	let collections = [];

	function save() {
		const $body = $(
			'<div><div class="wprat-form-row"><label for="wprat-save-name">Name</label><input id="wprat-save-name" class="wprat-input" maxlength="190"></div>' +
			'<div class="wprat-form-row"><label for="wprat-save-coll">Collection / folder <span class="wprat-muted">(optional — use "Shop / Orders" for a sub-folder)</span></label><input id="wprat-save-coll" class="wprat-input" maxlength="190" list="wprat-coll-list"><datalist id="wprat-coll-list"></datalist></div>' +
			'<p class="wprat-help">Passwords and tokens are not saved. Use <code>{{variables}}</code> from an environment for anything secret.</p></div>'
		);
		$body.find( '#wprat-save-name' ).val( savedName );
		$body.find( '#wprat-save-coll' ).val( savedCollection );
		collections.forEach( ( c ) => $body.find( 'datalist' ).append( $( '<option></option>' ).val( c ) ) );
		const buttons = [ { label: 'Cancel', className: 'wprat-btn--ghost', onClick: ( c ) => c() } ];
		const doSave = ( asNew ) => ( close, $b ) => {
			const name = $body.find( '#wprat-save-name' ).val().trim();
			const coll = $body.find( '#wprat-save-coll' ).val().trim();
			if ( ! name ) {
				App.toast( 'Enter a name.', 'warning' );
				return;
			}
			$b.addClass( 'is-loading' );
			App.api( 'saved_save', { id: asNew ? 0 : savedId, name: name, collection: coll, tests: JSON.stringify( tests ), request: JSON.stringify( collect() ) } )
				.then( ( r ) => {
					savedId = r.id;
					savedName = name;
					savedCollection = coll;
					$( '#wprat-loaded-name' ).text( '• ' + ( coll ? coll + ' / ' : '' ) + name );
					App.toast( r.message, 'success' );
					close();
					loadSaved();
				} )
				.catch( App.error )
				.finally( () => $b.removeClass( 'is-loading' ) );
		};
		if ( savedId ) {
			buttons.push( { label: 'Save as new', onClick: doSave( true ) } );
		}
		buttons.push( { label: savedId ? 'Update' : 'Save', className: 'wprat-btn--primary', onClick: doSave( false ) } );
		App.modal( { title: 'Save request', body: $body, buttons: buttons } );
	}

	function savedItem( it ) {
		const $i = $( '<div class="wprat-list__item" role="button" tabindex="0"></div>' ).toggleClass( 'is-active', Number( it.id ) === savedId );
		$i.html(
			App.method( it.method ) +
			'<span class="wprat-list__main"><span class="wprat-list__title"></span><span class="wprat-list__sub"></span></span>' +
			( Number( it.last_status ) ? App.status( it.last_status ) : '' ) +
			'<button type="button" class="wprat-icon-btn" aria-label="Delete">×</button>'
		);
		$i.find( '.wprat-list__title' ).text( it.name );
		$i.find( '.wprat-list__sub' ).text( it.url.replace( App.cfg.restUrl, '/' ) );
		$i.on( 'click keydown', ( e ) => {
			if ( e.type === 'keydown' && e.key !== 'Enter' ) {
				return;
			}
			if ( $( e.target ).closest( '.wprat-icon-btn' ).length ) {
				return;
			}
			openSaved( it.id );
		} );
		$i.find( '.wprat-icon-btn' ).on( 'click', () => {
			App.confirm( 'Delete saved request "' + it.name + '"?', { danger: true, confirmLabel: 'Delete' } ).then( ( ok ) => {
				if ( ! ok ) {
					return;
				}
				App.api( 'saved_delete', { id: it.id } ).then( ( r ) => {
					App.toast( r.message, 'success' );
					if ( Number( it.id ) === savedId ) {
						savedId = 0;
						savedName = '';
						$( '#wprat-loaded-name' ).text( '' );
					}
					loadSaved();
				} ).catch( App.error );
			} );
		} );
		return $i;
	}

	function loadSaved() {
		App.api( 'saved_list' ).then( ( d ) => {
			const $l = $( '#wprat-saved-list' ).empty();
			if ( ! d.items.length ) {
				App.empty( $l, 'No saved requests yet. Build a request and click Save, or import a Postman / OpenAPI file.', 'star-empty' );
				collections = [];
				return;
			}
			const groups = {};
			d.items.forEach( ( it ) => {
				( groups[ it.collection || '' ] = groups[ it.collection || '' ] || [] ).push( it );
			} );
			collections = Object.keys( groups ).filter( ( k ) => k !== '' );
			Object.keys( groups ).sort( ( a, b ) => ( a === '' ? -1 : b === '' ? 1 : a.localeCompare( b ) ) ).forEach( ( name ) => {
				if ( name === '' ) {
					groups[ name ].forEach( ( it ) => $l.append( savedItem( it ) ) );
					return;
				}
				const depth = name.split( ' / ' ).length - 1;
				const $g = $( '<div class="wprat-folder"><div class="wprat-folder__head"><button type="button" class="wprat-folder__toggle" aria-expanded="true"><span class="dashicons dashicons-category" aria-hidden="true"></span> <span class="wprat-folder__name"></span> <span class="wprat-muted"></span></button><span class="wprat-folder__actions"></span></div><div class="wprat-folder__items"></div></div>' );
				$g.css( 'margin-left', depth * 10 + 'px' );
				$g.find( '.wprat-folder__name' ).text( depth ? name.split( ' / ' ).pop() : name );
				$g.find( '.wprat-muted' ).text( groups[ name ].length );
				const $acts = $g.find( '.wprat-folder__actions' );
				[ [ 'controls-play', 'Run collection', () => runner( name ) ], [ 'download', 'Export as Postman', () => exportColl( name ) ], [ 'edit', 'Rename', () => renameColl( name ) ], [ 'trash', 'Delete collection', () => deleteColl( name ) ] ].forEach( ( a ) => {
					$acts.append( $( '<button type="button" class="wprat-icon-btn"></button>' ).attr( 'aria-label', a[ 1 ] ).attr( 'title', a[ 1 ] ).html( '<span class="dashicons dashicons-' + a[ 0 ] + '" aria-hidden="true"></span>' ).on( 'click', a[ 2 ] ) );
				} );
				const $items = $g.find( '.wprat-folder__items' );
				groups[ name ].forEach( ( it ) => $items.append( savedItem( it ) ) );
				const toggle = ( open ) => {
					$items.prop( 'hidden', ! open );
					$g.find( '.wprat-folder__toggle' ).attr( 'aria-expanded', open ? 'true' : 'false' );
				};
				toggle( ! collapsed[ name ] );
				$g.find( '.wprat-folder__toggle' ).on( 'click', () => {
					collapsed[ name ] = ! collapsed[ name ];
					toggle( ! collapsed[ name ] );
				} );
				$l.append( $g );
			} );
		} ).catch( App.error );
	}

	function openSaved( id ) {
		App.api( 'saved_get', { id: id } ).then( ( d ) => {
			savedId = d.id;
			savedName = d.name;
			savedCollection = d.collection || '';
			tests = ( d.tests || [] ).slice();
			paintTests();
			apply( d.request );
			$( '#wprat-loaded-name' ).text( '• ' + ( savedCollection ? savedCollection + ' / ' : '' ) + d.name );
			$( '#wprat-test-results' ).empty();
			if ( d.last_response ) {
				App.renderResponse( '#wprat-response', d.last_response );
				$( '#wprat-response' ).prepend( $( '<p class="wprat-help"></p>' ).text( 'Previous result from ' + App.date( d.last_run_at ) ) );
			}
			loadSaved();
		} ).catch( App.error );
	}

	function exportColl( name ) {
		App.api( 'collection_export', { collection: name } ).then( ( d ) => App.download( d.filename, d.content, 'application/json' ) ).catch( App.error );
	}

	function renameColl( name ) {
		const $b = $( '<div class="wprat-form-row"><label for="wprat-coll-new">New name</label><input id="wprat-coll-new" class="wprat-input" maxlength="190"></div>' );
		$b.find( 'input' ).val( name );
		App.modal( {
			title: 'Rename collection',
			body: $b,
			buttons: [
				{ label: 'Cancel', className: 'wprat-btn--ghost', onClick: ( c ) => c() },
				{
					label: 'Rename',
					className: 'wprat-btn--primary',
					onClick: ( close ) => App.api( 'collection_rename', { from: name, to: $b.find( 'input' ).val().trim() } ).then( ( r ) => {
						App.toast( r.message, 'success' );
						close();
						loadSaved();
					} ).catch( App.error ),
				},
			],
		} );
	}

	function deleteColl( name ) {
		App.confirm( 'Delete the collection "' + name + '" and every request in it? This cannot be undone.', { danger: true, confirmLabel: 'Delete' } ).then( ( ok ) => {
			if ( ok ) {
				App.api( 'collection_delete', { collection: name } ).then( ( r ) => {
					App.toast( r.message, 'success' );
					loadSaved();
				} ).catch( App.error );
			}
		} );
	}

	function importFile( file ) {
		if ( ! file ) {
			return;
		}
		if ( file.size > 5 * 1024 * 1024 ) {
			App.toast( 'The file is larger than 5 MB.', 'error' );
			return;
		}
		const reader = new FileReader();
		reader.onload = () => {
			App.api( 'collection_import', { json: reader.result } ).then( ( r ) => {
				App.toast( r.message, 'success' );
				loadSaved();
			} ).catch( App.error );
		};
		reader.readAsText( file );
	}

	/* ----------------------------------------------------------------- runner */

	function runner( name ) {
		const $body = $( '<div class="wprat-runner"><p class="wprat-help"></p><div class="wprat-runner__bar"><span></span></div><ol class="wprat-runner__list"></ol></div>' );
		const env = envs.list[ envs.active ];
		$body.find( '.wprat-help' ).text( 'Runs every request in "' + name + '" one after another' + ( env ? ' with the "' + env.name + '" environment' : '' ) + '. Requests that need a password or token use the values in your environment variables.' );
		let stop = false;
		const close = App.modal( {
			title: 'Collection runner',
			body: $body,
			wide: true,
			onClose: () => {
				stop = true;
			},
			buttons: [ { label: 'Close', className: 'wprat-btn--ghost', onClick: ( c ) => c() } ],
		} );
		App.api( 'collection_requests', { collection: name } ).then( async ( d ) => {
			const items = d.items;
			let passed = 0;
			let failed = 0;
			for ( let i = 0; i < items.length && ! stop; i++ ) {
				const it = items[ i ];
				const $li = $( '<li><span class="wprat-runner__name"></span> <span class="wprat-runner__res"><span class="wprat-spinner"></span></span><ul class="wprat-runner__tests"></ul></li>' );
				$li.find( '.wprat-runner__name' ).html( App.method( it.request.method ) + ' ' + App.esc( it.name ) );
				$body.find( '.wprat-runner__list' ).append( $li );
				const r = resolve( it.request );
				if ( r.missing.length ) {
					failed++;
					$li.find( '.wprat-runner__res' ).html( App.badge( 'skipped — missing {{' + r.missing.join( '}}, {{' ) + '}}', 'warning' ) );
					continue;
				}
				try {
					// eslint-disable-next-line no-await-in-loop
					const res = await App.api( 'tester_send', { request: JSON.stringify( r.req ), saved_id: it.id, runner: 1 } );
					const results = runTests( it.tests, res );
					const ok = res.status < 400 && results.every( ( x ) => x.ok );
					ok ? passed++ : failed++;
					$li.find( '.wprat-runner__res' ).html( App.status( res.status ) + ' <span class="wprat-muted">' + App.esc( App.ms( res.duration_ms ) ) + '</span> ' + ( results.length ? App.badge( results.filter( ( x ) => x.ok ).length + '/' + results.length + ' checks', results.every( ( x ) => x.ok ) ? 'success' : 'danger' ) : '' ) );
					results.filter( ( x ) => ! x.ok ).forEach( ( x ) => $li.find( '.wprat-runner__tests' ).append( $( '<li></li>' ).text( '✗ ' + x.label + ( x.detail ? ' (' + x.detail + ')' : '' ) ) ) );
				} catch ( err ) {
					failed++;
					$li.find( '.wprat-runner__res' ).html( App.badge( 'error', 'danger' ) + ' <span class="wprat-muted"></span>' ).find( '.wprat-muted' ).text( err.message );
				}
				$body.find( '.wprat-runner__bar span' ).css( 'width', Math.round( ( ( i + 1 ) / items.length ) * 100 ) + '%' );
			}
			$body.prepend( $( '<div class="wprat-notice"></div>' ).addClass( failed ? 'wprat-notice--warning' : 'wprat-notice--success' ).text( stop ? 'Stopped.' : 'Finished: ' + passed + ' passed, ' + failed + ' failed out of ' + items.length + '.' ) );
			loadSaved();
			loadHistory();
		} ).catch( ( err ) => {
			App.error( err );
			close();
		} );
	}

	/* ------------------------------------------------------- history + compare */

	function selectedHistory() {
		return $( '#wprat-history-list [data-cmp]:checked' ).map( ( _, x ) => historyItems[ Number( x.value ) ] ).get();
	}

	function loadHistory() {
		App.api( 'history_list' ).then( ( d ) => {
			historyItems = d.items;
			const $l = $( '#wprat-history-list' ).empty();
			$( '#wprat-history-compare' ).prop( 'disabled', true );
			if ( ! d.items.length ) {
				App.empty( $l, 'Requests you send appear here.', 'backup' );
				return;
			}
			d.items.forEach( ( h, idx ) => {
				const $i = $( '<div class="wprat-list__item" role="button" tabindex="0"></div>' );
				$i.html( '<input type="checkbox" data-cmp aria-label="Select for compare">' + App.method( h.request.method ) + '<span class="wprat-list__main"><span class="wprat-list__title"></span><span class="wprat-list__sub"></span></span>' + App.status( h.response.status ) );
				$i.find( '[data-cmp]' ).val( idx ).on( 'change', () => {
					const n = selectedHistory().length;
					$( '#wprat-history-compare' ).prop( 'disabled', n !== 2 );
				} );
				$i.find( '.wprat-list__title' ).text( h.request.url.replace( App.cfg.restUrl, '/' ) );
				$i.find( '.wprat-list__sub' ).text( App.ago( h.time ) + ' • ' + App.ms( h.response.duration_ms ) );
				$i.on( 'click keydown', ( e ) => {
					if ( ( e.type === 'keydown' && e.key !== 'Enter' ) || $( e.target ).is( '[data-cmp]' ) ) {
						return;
					}
					savedId = 0;
					savedName = '';
					savedCollection = '';
					$( '#wprat-loaded-name' ).text( '' );
					const r = h.request;
					apply( { method: r.method, url: r.url, mode: r.mode, query: toRows( r.query ), headers: toRows( r.headers ), form: toRows( r.form ), body_type: r.body_type, body: r.body, auth: r.auth } );
					App.renderResponse( '#wprat-response', h.response );
				} );
				$l.append( $i );
			} );
		} ).catch( App.error );
	}

	function pretty( body ) {
		try {
			return JSON.stringify( JSON.parse( body ), null, 2 );
		} catch ( e ) {
			return String( body || '' );
		}
	}

	/** Line diff (LCS) — fine for responses up to a few thousand lines. */
	function diffLines( a, b ) {
		const x = a.split( '\n' ).slice( 0, 3000 );
		const y = b.split( '\n' ).slice( 0, 3000 );
		const n = x.length;
		const m = y.length;
		const dp = Array.from( { length: n + 1 }, () => new Uint16Array( m + 1 ) );
		for ( let i = n - 1; i >= 0; i-- ) {
			for ( let j = m - 1; j >= 0; j-- ) {
				dp[ i ][ j ] = x[ i ] === y[ j ] ? dp[ i + 1 ][ j + 1 ] + 1 : Math.max( dp[ i + 1 ][ j ], dp[ i ][ j + 1 ] );
			}
		}
		const out = [];
		let i = 0;
		let j = 0;
		while ( i < n && j < m ) {
			if ( x[ i ] === y[ j ] ) {
				out.push( [ ' ', x[ i ] ] );
				i++;
				j++;
			} else if ( dp[ i + 1 ][ j ] >= dp[ i ][ j + 1 ] ) {
				out.push( [ '-', x[ i++ ] ] );
			} else {
				out.push( [ '+', y[ j++ ] ] );
			}
		}
		while ( i < n ) {
			out.push( [ '-', x[ i++ ] ] );
		}
		while ( j < m ) {
			out.push( [ '+', y[ j++ ] ] );
		}
		return out;
	}

	function compare() {
		const sel = selectedHistory();
		if ( sel.length !== 2 ) {
			return;
		}
		const [ a, b ] = sel.slice().reverse();
		const d = diffLines( pretty( a.response.body ), pretty( b.response.body ) );
		const changes = d.filter( ( l ) => l[ 0 ] !== ' ' ).length;
		const $body = $( '<div class="wprat-compare"><dl class="wprat-dl"></dl><pre class="wprat-code wprat-code--tall wprat-diff"></pre></div>' );
		const $dl = $body.find( 'dl' );
		const row = ( k, va, vb ) => $dl.append( $( '<dt></dt>' ).text( k ), $( '<dd></dd>' ).html( va + ' → ' + vb ) );
		row( 'Request', App.method( a.request.method ) + ' <code>' + App.esc( a.request.url.replace( App.cfg.restUrl, '/' ) ) + '</code>', App.method( b.request.method ) + ' <code>' + App.esc( b.request.url.replace( App.cfg.restUrl, '/' ) ) + '</code>' );
		row( 'When', App.esc( App.date( a.time ) ), App.esc( App.date( b.time ) ) );
		row( 'Status', App.status( a.response.status ), App.status( b.response.status ) );
		row( 'Time', App.esc( App.ms( a.response.duration_ms ) ), App.esc( App.ms( b.response.duration_ms ) ) );
		row( 'Size', App.esc( App.bytes( a.response.size ) ), App.esc( App.bytes( b.response.size ) ) );
		const $pre = $body.find( 'pre' );
		if ( ! changes ) {
			$pre.text( 'The response bodies are identical.' );
		} else {
			d.forEach( ( l ) => $pre.append( $( '<span></span>' ).addClass( l[ 0 ] === '+' ? 'is-add' : l[ 0 ] === '-' ? 'is-del' : '' ).text( l[ 0 ] + ' ' + l[ 1 ] + '\n' ) ) );
		}
		App.modal( { title: 'Compare responses — ' + changes + ' changed line(s)', body: $body, wide: true, buttons: [ { label: 'Close', className: 'wprat-btn--ghost', onClick: ( c ) => c() } ] } );
	}

	/* ------------------------------------------------------------------- init */

	$( function () {
		kvQuery = App.kvEditor( '#wprat-kv-query', [], counts );
		kvHeaders = App.kvEditor( '#wprat-kv-headers', [], counts );
		kvForm = App.kvEditor( '#wprat-kv-form', [], renderCode );
		paintEnvSelect();
		paintTests();

		$( '[data-tab]' ).on( 'click', function () {
			const t = $( this ).data( 'tab' );
			$( '[data-tab]' ).removeClass( 'is-active' ).attr( 'aria-selected', 'false' );
			$( this ).addClass( 'is-active' ).attr( 'aria-selected', 'true' );
			$( '[data-panel]' ).prop( 'hidden', true ).filter( '[data-panel="' + t + '"]' ).prop( 'hidden', false );
			if ( t === 'code' ) {
				renderCode();
			}
		} );
		$( '[data-side-tab]' ).on( 'click', function () {
			const t = $( this ).data( 'side-tab' );
			$( '[data-side-tab]' ).removeClass( 'is-active' ).attr( 'aria-selected', 'false' );
			$( this ).addClass( 'is-active' ).attr( 'aria-selected', 'true' );
			$( '[data-side-panel]' ).prop( 'hidden', true ).filter( '[data-side-panel="' + t + '"]' ).prop( 'hidden', false );
		} );
		$( '[data-body-type]' ).on( 'click', function () {
			setBodyType( $( this ).data( 'body-type' ) );
			renderCode();
			if ( bodyType !== 'none' && $( '#wprat-method' ).val() === 'GET' ) {
				App.toast( 'Tip: GET requests usually have no body. Switch the method to POST/PUT/PATCH.', 'info' );
			}
		} );
		$( '[data-lang]' ).on( 'click', function () {
			lang = $( this ).data( 'lang' );
			$( '[data-lang]' ).removeClass( 'is-active' );
			$( this ).addClass( 'is-active' );
			renderCode();
		} );
		$( '#wprat-code-copy' ).on( 'click', () => App.copy( $( '#wprat-code-out' ).text() ) );
		$( '#wprat-method, #wprat-url, #wprat-body, #wprat-auth-user' ).on( 'input change', renderCode );
		$( '#wprat-auth-type' ).on( 'change', function () {
			const t = this.value;
			$( '[data-auth]' ).each( function () {
				$( this ).prop( 'hidden', $( this ).data( 'auth' ).split( ' ' ).indexOf( t ) === -1 );
			} );
			$( '#wprat-auth-help' ).text( AUTH_HELP[ t ] || '' );
			if ( t === 'app_password' && ! $( '#wprat-auth-user' ).val() ) {
				$( '#wprat-auth-user' ).val( App.cfg.userLogin );
			}
			renderCode();
		} ).trigger( 'change' );
		$( '#wprat-body-format' ).on( 'click', () => {
			try {
				$( '#wprat-body' ).val( JSON.stringify( JSON.parse( $( '#wprat-body' ).val() ), null, 2 ) );
			} catch ( e ) {
				App.toast( 'Invalid JSON: ' + e.message, 'error' );
			}
		} );
		$( '#wprat-test-add' ).on( 'click', () => {
			tests.push( { type: tests.length ? 'json_exists' : 'status', path: '', value: tests.length ? '' : '200' } );
			paintTests();
			counts();
		} );
		$( '#wprat-env' ).on( 'change', function () {
			envs.active = Number( this.value );
			saveEnvs( envs );
			renderCode();
		} );
		$( '#wprat-env-manage' ).on( 'click', manageEnvs );
		$( '#wprat-request-form' ).on( 'submit', send );
		$( '#wprat-url' ).on( 'keydown', ( e ) => {
			if ( ( e.ctrlKey || e.metaKey ) && e.key === 'Enter' ) {
				send( e );
			}
		} );
		$( '#wprat-save' ).on( 'click', save );
		$( '#wprat-import' ).on( 'click', () => $( '#wprat-import-file' ).val( '' ).trigger( 'click' ) );
		$( '#wprat-import-file' ).on( 'change', function () {
			importFile( this.files && this.files[ 0 ] );
		} );
		$( '#wprat-history-compare' ).on( 'click', compare );
		$( '#wprat-history-clear' ).on( 'click', () => {
			App.confirm( 'Clear your request history?', { danger: true } ).then( ( ok ) => ok && App.api( 'history_clear' ).then( loadHistory ).catch( App.error ) );
		} );

		// Deep link from the Endpoint Explorer, docs or inspector: ?url=…&method=…&body=…
		const url = App.param( 'url' );
		if ( url ) {
			$( '#wprat-url' ).val( url );
			$( '#wprat-method' ).val( ( App.param( 'method' ) || 'GET' ).toUpperCase() );
			const body = App.param( 'body' );
			if ( body ) {
				$( '#wprat-body' ).val( body );
				setBodyType( 'json' );
			}
		}
		renderCode();
		loadSaved();
		loadHistory();
	} );
}( jQuery, window.WPRATApp ) );
