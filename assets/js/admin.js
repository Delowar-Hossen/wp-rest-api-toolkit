/**
 * WP REST API Toolkit — shared admin UI library.
 * Everything rendered from data goes through esc() to prevent XSS.
 */
/* global jQuery, WPRAT */
( function ( $, cfg ) {
	'use strict';

	const i18n = cfg.i18n || {};

	const App = {
		cfg: cfg,

		/** HTML-escape any value. */
		esc( v ) {
			return String( v === null || v === undefined ? '' : v )
				.replace( /&/g, '&amp;' )
				.replace( /</g, '&lt;' )
				.replace( />/g, '&gt;' )
				.replace( /"/g, '&quot;' )
				.replace( /'/g, '&#039;' );
		},

		/** POST to admin-ajax with nonce. Resolves with data, rejects with {message}. */
		api( action, data ) {
			return new Promise( ( resolve, reject ) => {
				$.ajax( {
					url: cfg.ajaxUrl,
					method: 'POST',
					dataType: 'json',
					data: Object.assign( {}, data || {}, { action: 'wprat_' + action, nonce: cfg.nonce } ),
				} )
					.done( ( res ) => {
						if ( res && res.success ) {
							resolve( res.data );
						} else {
							reject( { message: ( res && res.data && res.data.message ) || i18n.error } );
						}
					} )
					.fail( ( xhr ) => {
						const msg = xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message;
						reject( { message: msg || ( xhr.status ? i18n.error + ' (HTTP ' + xhr.status + ')' : i18n.network ), status: xhr.status } );
					} );
			} );
		},

		toast( message, type ) {
			const $t = $( '<div class="wprat-toast"></div>' ).addClass( 'wprat-toast--' + ( type || 'info' ) ).text( message );
			$( '#wprat-toasts' ).append( $t );
			setTimeout( () => $t.fadeOut( 200, () => $t.remove() ), type === 'error' ? 7000 : 3500 );
		},

		error( err ) {
			App.toast( ( err && err.message ) || i18n.error, 'error' );
		},

		/** Generic modal. Returns a close() function. */
		modal( opts ) {
			const $m = $( '#wprat-modal' );
			let lastFocus = document.activeElement;
			$m.toggleClass( 'wprat-modal--wide', !! opts.wide );
			$m.find( '#wprat-modal-title' ).text( opts.title || '' );
			$m.find( '.wprat-modal__body' ).empty().append( opts.body );
			const $foot = $m.find( '.wprat-modal__foot' ).empty();
			( opts.buttons || [] ).forEach( ( b ) => {
				const $b = $( '<button type="button" class="wprat-btn"></button>' ).addClass( b.className || '' ).text( b.label );
				$b.on( 'click', () => b.onClick && b.onClick( close, $b ) );
				$foot.append( $b );
			} );
			function close() {
				$m.attr( 'hidden', true );
				$( document ).off( 'keydown.wpratmodal' );
				if ( opts.onClose ) {
					opts.onClose();
				}
				if ( lastFocus && lastFocus.focus ) {
					lastFocus.focus();
				}
			}
			$m.find( '[data-close]' ).off( 'click' ).on( 'click', close );
			$( document ).on( 'keydown.wpratmodal', ( e ) => {
				if ( e.key === 'Escape' ) {
					close();
				}
				if ( e.key === 'Tab' ) {
					const f = $m.find( 'button, [href], input, select, textarea' ).filter( ':visible' );
					if ( ! f.length ) {
						return;
					}
					if ( e.shiftKey && document.activeElement === f[ 0 ] ) {
						e.preventDefault();
						f[ f.length - 1 ].focus();
					} else if ( ! e.shiftKey && document.activeElement === f[ f.length - 1 ] ) {
						e.preventDefault();
						f[ 0 ].focus();
					}
				}
			} );
			$m.removeAttr( 'hidden' );
			setTimeout( () => {
				const $f = $m.find( '.wprat-modal__body input, .wprat-modal__body select, .wprat-modal__body textarea' ).first();
				( $f.length ? $f : $m.find( '.wprat-modal__foot button' ).last() ).trigger( 'focus' );
			}, 30 );
			return close;
		},

		/** Confirmation dialog → Promise<boolean>. */
		confirm( message, opts ) {
			opts = opts || {};
			return new Promise( ( resolve ) => {
				let answered = false;
				App.modal( {
					title: opts.title || i18n.confirm,
					body: $( '<p></p>' ).text( message ),
					onClose: () => ! answered && resolve( false ),
					buttons: [
						{ label: i18n.cancel, className: 'wprat-btn--ghost', onClick: ( close ) => close() },
						{
							label: opts.confirmLabel || i18n.confirm,
							className: opts.danger ? 'wprat-btn--danger' : 'wprat-btn--primary',
							onClick: ( close ) => {
								answered = true;
								close();
								resolve( true );
							},
						},
					],
				} );
			} );
		},

		/** Show a secret once with copy button. */
		showSecret( title, intro, secret, extraHtml ) {
			const $body = $( '<div></div>' );
			$body.append( $( '<p></p>' ).text( intro ) );
			const $s = $( '<div class="wprat-secret"><code></code><button type="button" class="wprat-btn wprat-btn--sm">Copy</button></div>' );
			$s.find( 'code' ).text( secret );
			$s.find( 'button' ).on( 'click', () => App.copy( secret ) );
			$body.append( $s );
			if ( extraHtml ) {
				$body.append( extraHtml );
			}
			App.modal( { title: title, body: $body, buttons: [ { label: 'Done', className: 'wprat-btn--primary', onClick: ( c ) => c() } ] } );
		},

		copy( text ) {
			const ok = () => App.toast( i18n.copied, 'success' );
			if ( navigator.clipboard && window.isSecureContext ) {
				navigator.clipboard.writeText( text ).then( ok, () => App.copyFallback( text ) );
			} else {
				App.copyFallback( text );
			}
		},

		copyFallback( text ) {
			const ta = document.createElement( 'textarea' );
			ta.value = text;
			ta.setAttribute( 'readonly', '' );
			ta.style.position = 'fixed';
			ta.style.opacity = '0';
			document.body.appendChild( ta );
			ta.select();
			try {
				document.execCommand( 'copy' );
				App.toast( i18n.copied, 'success' );
			} catch ( e ) {
				App.toast( i18n.copyFailed, 'error' );
			}
			document.body.removeChild( ta );
		},

		download( filename, content, mime ) {
			const blob = new Blob( [ content ], { type: ( mime || 'text/plain' ) + ';charset=utf-8' } );
			const url = URL.createObjectURL( blob );
			const a = document.createElement( 'a' );
			a.href = url;
			a.download = filename;
			document.body.appendChild( a );
			a.click();
			setTimeout( () => {
				URL.revokeObjectURL( url );
				a.remove();
			}, 100 );
		},

		/* ---------- formatting ---------- */
		num( n ) {
			return n === null || n === undefined || n === '' ? '–' : Number( n ).toLocaleString();
		},
		ms( n ) {
			if ( n === null || n === undefined || n === '' ) {
				return '–';
			}
			n = Number( n );
			return n >= 1000 ? ( n / 1000 ).toFixed( 2 ) + ' s' : n.toFixed( n < 10 ? 1 : 0 ) + ' ms';
		},
		bytes( n ) {
			if ( n === null || n === undefined || n === '' ) {
				return '–';
			}
			n = Number( n );
			if ( n < 1024 ) {
				return n + ' B';
			}
			if ( n < 1048576 ) {
				return ( n / 1024 ).toFixed( 1 ) + ' KB';
			}
			return ( n / 1048576 ).toFixed( 2 ) + ' MB';
		},
		/** UTC "Y-m-d H:i:s" → local string. */
		date( s ) {
			if ( ! s ) {
				return '–';
			}
			const d = new Date( String( s ).replace( ' ', 'T' ) + ( /Z|[+-]\d\d:?\d\d$/.test( s ) ? '' : 'Z' ) );
			return isNaN( d ) ? App.esc( s ) : d.toLocaleString( undefined, { year: 'numeric', month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit', second: '2-digit' } );
		},
		ago( s ) {
			if ( ! s ) {
				return '–';
			}
			const d = new Date( String( s ).replace( ' ', 'T' ) + 'Z' );
			const sec = Math.round( ( Date.now() - d.getTime() ) / 1000 );
			if ( sec < 60 ) {
				return sec + 's ago';
			}
			if ( sec < 3600 ) {
				return Math.round( sec / 60 ) + 'm ago';
			}
			if ( sec < 86400 ) {
				return Math.round( sec / 3600 ) + 'h ago';
			}
			return Math.round( sec / 86400 ) + 'd ago';
		},
		method( m ) {
			m = String( m || '' ).toUpperCase();
			return '<span class="wprat-method wprat-method--' + App.esc( m ) + '">' + App.esc( m ) + '</span>';
		},
		statusClass( code ) {
			code = Number( code );
			if ( code >= 500 || code === 0 ) {
				return 'danger';
			}
			if ( code >= 400 ) {
				return 'warning';
			}
			if ( code >= 300 ) {
				return 'info';
			}
			return 'success';
		},
		status( code ) {
			return '<span class="wprat-badge wprat-badge--' + App.statusClass( code ) + '">' + App.esc( code ) + '</span>';
		},
		badge( text, type ) {
			return '<span class="wprat-badge wprat-badge--' + App.esc( type || 'neutral' ) + '">' + App.esc( text ) + '</span>';
		},

		loading( el ) {
			$( el ).html( '<div class="wprat-loading"><span class="wprat-spinner"></span>' + App.esc( i18n.loading ) + '</div>' );
		},
		empty( el, text, icon ) {
			$( el ).html( '<div class="wprat-empty wprat-empty--compact"><span class="wprat-empty__icon dashicons dashicons-' + App.esc( icon || 'info-outline' ) + '"></span><p>' + App.esc( text ) + '</p></div>' );
		},

		/**
		 * Render a data table.
		 * columns: [{key, label, render(row)->html, num, sortable}]
		 */
		table( el, columns, rows, opts ) {
			opts = opts || {};
			const $el = $( el );
			if ( ! rows || ! rows.length ) {
				App.empty( $el, opts.emptyText || i18n.noData, opts.emptyIcon );
				return;
			}
			let h = '<div class="wprat-table-wrap"><table class="wprat-table"><thead><tr>';
			if ( opts.selectable ) {
				h += '<th style="width:28px"><input type="checkbox" data-select-all aria-label="Select all"></th>';
			}
			columns.forEach( ( c ) => {
				let label = App.esc( c.label );
				if ( c.sortable && opts.onSort ) {
					const active = opts.sort && opts.sort.by === c.key;
					label = '<button type="button" data-sort="' + App.esc( c.key ) + '">' + label + ( active ? ( opts.sort.order === 'ASC' ? ' ↑' : ' ↓' ) : '' ) + '</button>';
				}
				h += '<th' + ( c.num ? ' class="is-num"' : '' ) + '>' + label + '</th>';
			} );
			h += '</tr></thead><tbody>';
			rows.forEach( ( r, i ) => {
				h += '<tr data-i="' + i + '"' + ( opts.onRow ? ' class="is-clickable" tabindex="0"' : '' ) + '>';
				if ( opts.selectable ) {
					h += '<td><input type="checkbox" data-select value="' + App.esc( r.id ) + '" aria-label="Select row"></td>';
				}
				columns.forEach( ( c ) => {
					const v = c.render ? c.render( r ) : App.esc( r[ c.key ] );
					h += '<td' + ( c.num ? ' class="is-num"' : '' ) + '>' + v + '</td>';
				} );
				h += '</tr>';
			} );
			h += '</tbody></table></div>';
			$el.html( h );
			if ( opts.onRow ) {
				$el.find( 'tbody tr' ).on( 'click keydown', function ( e ) {
					if ( e.type === 'keydown' && e.key !== 'Enter' ) {
						return;
					}
					if ( $( e.target ).is( 'input, button, a' ) || $( e.target ).closest( 'button, a' ).length ) {
						return;
					}
					opts.onRow( rows[ $( this ).data( 'i' ) ] );
				} );
			}
			if ( opts.selectable ) {
				const sync = () => opts.onSelect && opts.onSelect( $el.find( '[data-select]:checked' ).map( ( _, x ) => x.value ).get() );
				$el.find( '[data-select-all]' ).on( 'change', function () {
					$el.find( '[data-select]' ).prop( 'checked', this.checked );
					sync();
				} );
				$el.find( '[data-select]' ).on( 'change', sync );
			}
			if ( opts.onSort ) {
				$el.find( '[data-sort]' ).on( 'click', function () {
					const by = $( this ).data( 'sort' );
					const order = opts.sort && opts.sort.by === by && opts.sort.order === 'DESC' ? 'ASC' : 'DESC';
					opts.onSort( by, order );
				} );
			}
		},

		pagination( el, page, perPage, total, onPage ) {
			const pages = Math.max( 1, Math.ceil( total / perPage ) );
			const $p = $( '<div class="wprat-pagination"><span></span><div class="wprat-pagination__btns"></div></div>' );
			$p.find( 'span' ).text( App.num( total ) + ' • ' + i18n.page + ' ' + page + ' ' + i18n.of + ' ' + pages );
			const $prev = $( '<button type="button" class="wprat-btn wprat-btn--sm"></button>' ).text( i18n.prev ).prop( 'disabled', page <= 1 );
			const $next = $( '<button type="button" class="wprat-btn wprat-btn--sm"></button>' ).text( i18n.next ).prop( 'disabled', page >= pages );
			$prev.on( 'click', () => onPage( page - 1 ) );
			$next.on( 'click', () => onPage( page + 1 ) );
			$p.find( '.wprat-pagination__btns' ).append( $prev, $next );
			$( el ).append( $p );
		},

		/** Syntax-highlight a JSON value (escapes first). */
		highlight( value ) {
			const json = typeof value === 'string' ? value : JSON.stringify( value, null, 2 );
			return App.esc( json ).replace(
				/(&quot;(\\u[a-zA-Z0-9]{4}|\\[^u]|[^\\&]|&(?!quot;))*?&quot;(\s*:)?|\b(true|false)\b|\bnull\b|-?\d+(?:\.\d*)?(?:[eE][+\-]?\d+)?)/g,
				( m ) => {
					let cls = 'wprat-json-number';
					if ( /^&quot;/.test( m ) ) {
						cls = /:$/.test( m ) ? 'wprat-json-key' : 'wprat-json-string';
					} else if ( /true|false/.test( m ) ) {
						cls = 'wprat-json-bool';
					} else if ( /null/.test( m ) ) {
						cls = 'wprat-json-null';
					}
					return '<span class="' + cls + '">' + m + '</span>';
				}
			);
		},

		/** Key/value editor rows: [{key, value, enabled}] */
		kvEditor( el, rows, onChange ) {
			const $el = $( el ).empty();
			const add = ( r ) => {
				r = r || { key: '', value: '', enabled: true };
				const $row = $(
					'<div class="wprat-kv-row">' +
						'<input type="checkbox" aria-label="Enabled">' +
						'<input class="wprat-input wprat-kv-key" placeholder="Key" spellcheck="false">' +
						'<input class="wprat-input wprat-kv-value" placeholder="Value" spellcheck="false">' +
						'<button type="button" class="wprat-icon-btn" aria-label="Remove">×</button>' +
					'</div>'
				);
				$row.find( '[type=checkbox]' ).prop( 'checked', r.enabled !== false );
				$row.find( '.wprat-kv-key' ).val( r.key );
				$row.find( '.wprat-kv-value' ).val( r.value );
				$row.find( 'button' ).on( 'click', () => {
					$row.remove();
					ensureBlank();
					onChange && onChange();
				} );
				$row.on( 'input change', 'input', () => {
					ensureBlank();
					onChange && onChange();
				} );
				$el.append( $row );
			};
			const ensureBlank = () => {
				const $last = $el.find( '.wprat-kv-row' ).last();
				if ( ! $last.length || $last.find( '.wprat-kv-key' ).val() !== '' || $last.find( '.wprat-kv-value' ).val() !== '' ) {
					add();
				}
			};
			( rows || [] ).forEach( add );
			ensureBlank();
			return {
				get() {
					return $el.find( '.wprat-kv-row' ).map( ( _, row ) => ( {
						key: $( row ).find( '.wprat-kv-key' ).val().trim(),
						value: $( row ).find( '.wprat-kv-value' ).val(),
						enabled: $( row ).find( '[type=checkbox]' ).is( ':checked' ),
					} ) ).get().filter( ( r ) => r.key !== '' );
				},
				set( r ) {
					$el.empty();
					( r || [] ).forEach( add );
					ensureBlank();
				},
			};
		},

		/** Date range filter component. */
		rangeFilter( onChange, initial ) {
			const $f = $( '[data-range-filter]' );
			let state = { range: initial || cfg.dashboardRange || '7d', from: '', to: '' };
			const paint = () => {
				$f.find( '[data-range]' ).removeClass( 'is-active' ).attr( 'aria-pressed', 'false' );
				$f.find( '[data-range="' + state.range + '"]' ).addClass( 'is-active' ).attr( 'aria-pressed', 'true' );
				$f.find( '.wprat-range__custom' ).prop( 'hidden', state.range !== 'custom' );
			};
			$f.on( 'click', '[data-range]', function () {
				const r = $( this ).data( 'range' );
				state.range = r;
				paint();
				if ( r !== 'custom' ) {
					onChange( state );
				} else {
					const today = new Date().toISOString().slice( 0, 10 );
					$f.find( '[data-range-to]' ).val( $f.find( '[data-range-to]' ).val() || today );
					$f.find( '[data-range-from]' ).val( $f.find( '[data-range-from]' ).val() || new Date( Date.now() - 13 * 864e5 ).toISOString().slice( 0, 10 ) );
				}
			} );
			$f.on( 'click', '[data-range-apply]', () => {
				state.from = $f.find( '[data-range-from]' ).val();
				state.to = $f.find( '[data-range-to]' ).val();
				if ( ! state.from || ! state.to || state.from > state.to ) {
					App.toast( 'Choose a valid date range.', 'warning' );
					return;
				}
				onChange( state );
			} );
			paint();
			return state;
		},

		stat( label, value, opts ) {
			opts = opts || {};
			return (
				'<div class="wprat-stat' + ( opts.variant ? ' wprat-stat--' + App.esc( opts.variant ) : '' ) + '">' +
				'<div class="wprat-stat__label">' + App.esc( label ) + '</div>' +
				'<div class="wprat-stat__value">' + value + '</div>' +
				( opts.hint ? '<div class="wprat-stat__hint">' + App.esc( opts.hint ) + '</div>' : '' ) +
				'</div>'
			);
		},

		statSkeleton( el, n ) {
			let h = '';
			for ( let i = 0; i < n; i++ ) {
				h += '<div class="wprat-stat is-loading"><div class="wprat-stat__label">&nbsp;</div><div class="wprat-stat__value">0</div></div>';
			}
			$( el ).html( h );
		},

		/**
		 * Response viewer component (used by tester, history, saved results).
		 * result: {status, status_text, duration_ms, size, headers, body, is_json, is_binary, content_type, url, method, redirects, truncated}
		 */
		renderResponse( el, result ) {
			const $el = $( el ).empty();
			const status = Number( result.status );
			const cls = Math.floor( status / 100 );
			const explain = ( cfg.statusMessages || {} )[ status ];
			let parsed = null;
			let parseError = false;
			const body = result.body || '';
			if ( body.trim() !== '' && ! result.is_binary ) {
				try {
					parsed = JSON.parse( body );
				} catch ( e ) {
					parseError = true;
				}
			}
			const $head = $( '<div class="wprat-resp-head"></div>' );
			$head.append( '<span class="wprat-resp-status wprat-resp-status--' + cls + '">' + App.esc( status + ' ' + ( result.status_text || '' ) ) + '</span>' );
			$head.append( '<span class="wprat-resp-metric">Time <strong>' + App.esc( App.ms( result.duration_ms ) ) + '</strong></span>' );
			$head.append( '<span class="wprat-resp-metric">Size <strong>' + App.esc( App.bytes( result.size ) ) + '</strong></span>' );
			if ( result.transport ) {
				$head.append( App.badge( result.transport === 'internal' ? 'in-process' : 'HTTP', 'neutral' ) );
			}
			const $actions = $( '<div class="wprat-resp-actions"></div>' );
			const $copy = $( '<button type="button" class="wprat-btn wprat-btn--sm">Copy</button>' ).on( 'click', () => App.copy( parsed !== null ? JSON.stringify( parsed, null, 2 ) : body ) );
			const ext = parsed !== null ? 'json' : ( /html/.test( result.content_type ) ? 'html' : 'txt' );
			const $dl = $( '<button type="button" class="wprat-btn wprat-btn--sm">Download</button>' ).on( 'click', () => App.download( 'response-' + status + '.' + ext, parsed !== null ? JSON.stringify( parsed, null, 2 ) : body, parsed !== null ? 'application/json' : 'text/plain' ) );
			$actions.append( $copy, $dl );
			$head.append( $actions );
			$el.append( $head );

			if ( explain ) {
				$el.append( $( '<p class="wprat-resp-explain wprat-muted"></p>' ).text( explain ) );
			}
			if ( status >= 400 && parsed && typeof parsed === 'object' && parsed.code ) {
				$el.append(
					'<div class="wprat-resp-error"><strong>' + App.esc( parsed.code ) + '</strong> — ' + App.esc( parsed.message || '' ) + '</div>'
				);
			}
			if ( result.redirects && result.redirects.length ) {
				$el.append( $( '<p class="wprat-help"></p>' ).text( 'Followed redirects: ' + result.redirects.join( ' → ' ) ) );
			}
			if ( result.truncated ) {
				$el.append( '<div class="wprat-notice wprat-notice--warning">The response was larger than the configured limit and was truncated.</div>' );
			}

			const $tabs = $( '<div class="wprat-tabs" role="tablist"><button type="button" class="is-active" data-v="pretty">Pretty</button><button type="button" data-v="raw">Raw</button><button type="button" data-v="headers">Headers (' + Object.keys( result.headers || {} ).length + ')</button></div>' );
			const $pane = $( '<div></div>' );
			const show = ( v ) => {
				$tabs.find( 'button' ).removeClass( 'is-active' ).filter( '[data-v="' + v + '"]' ).addClass( 'is-active' );
				if ( v === 'headers' ) {
					const rows = Object.keys( result.headers || {} ).map( ( k ) => ( { k: k, v: result.headers[ k ] } ) );
					App.table( $pane, [ { key: 'k', label: 'Header', render: ( r ) => '<code>' + App.esc( r.k ) + '</code>' }, { key: 'v', label: 'Value' } ], rows, { emptyText: 'No headers' } );
					return;
				}
				if ( result.is_binary ) {
					App.empty( $pane, i18n.binary, 'media-default' );
					return;
				}
				if ( body.trim() === '' ) {
					App.empty( $pane, i18n.emptyBody, 'marker' );
					return;
				}
				if ( v === 'pretty' && parsed !== null ) {
					$pane.html( '<pre class="wprat-code"><code>' + App.highlight( parsed ) + '</code></pre>' );
					return;
				}
				const $pre = $( '<pre class="wprat-code wprat-code--wrap"><code></code></pre>' );
				$pre.find( 'code' ).text( body );
				$pane.empty();
				if ( v === 'pretty' && parseError ) {
					$pane.append( $( '<p class="wprat-help"></p>' ).text( i18n.invalidJson ) );
				}
				$pane.append( $pre );
			};
			$tabs.on( 'click', 'button', function () {
				show( $( this ).data( 'v' ) );
			} );
			$el.append( $tabs, $pane );
			show( 'pretty' );
		},

		/** Read a query-string parameter from the current admin URL. */
		param( name ) {
			return new URLSearchParams( window.location.search ).get( name );
		},
	};

	window.WPRATApp = App;
}( jQuery, window.WPRAT || {} ) );
