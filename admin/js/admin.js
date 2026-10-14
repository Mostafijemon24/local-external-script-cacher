/**
 * Local External Script Cacher — admin interactions.
 *
 * Vanilla JS, no framework. Every control maps to a real AJAX endpoint guarded
 * by a nonce and capability check on the server.
 */
( function () {
	'use strict';

	var cfg = window.lescAdmin || {};
	var i18n = cfg.i18n || {};

	/** Post an AJAX action. Returns a Promise resolving to the JSON payload. */
	function request( task, data ) {
		var body = new URLSearchParams();
		body.append( 'action', 'lesc_' + task );
		body.append( 'nonce', cfg.nonce );
		Object.keys( data || {} ).forEach( function ( key ) {
			var value = data[ key ];
			if ( Array.isArray( value ) ) {
				value.forEach( function ( v ) {
					body.append( key + '[]', v );
				} );
			} else {
				body.append( key, value );
			}
		} );

		return fetch( cfg.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body: body.toString()
		} ).then( function ( r ) {
			return r.json();
		} );
	}

	/** Show an inline feedback message. */
	function feedback( message, isError ) {
		var box = document.querySelector( '.lesc-js-feedback' );
		if ( ! box ) {
			window.alert( message ); // eslint-disable-line no-alert
			return;
		}
		box.innerHTML = '';
		var notice = document.createElement( 'div' );
		notice.className = 'notice ' + ( isError ? 'notice-error' : 'notice-success' ) + ' is-dismissible';
		var p = document.createElement( 'p' );
		p.textContent = message;
		notice.appendChild( p );
		box.appendChild( notice );
		box.scrollIntoView( { behavior: 'smooth', block: 'nearest' } );
	}

	/** Resolve the asset id from a row action button. */
	function assetIdFrom( el ) {
		var row = el.closest( '[data-asset-id]' );
		return row ? row.getAttribute( 'data-asset-id' ) : 0;
	}

	function setBusy( el, busy ) {
		if ( ! el ) {
			return;
		}
		el.disabled = busy;
		if ( busy ) {
			el.dataset.label = el.textContent;
			el.textContent = i18n.working || 'Working…';
		} else if ( el.dataset.label ) {
			el.textContent = el.dataset.label;
		}
	}

	/* --- Scan ------------------------------------------------------------ */
	function runScan( button ) {
		var scopeSelect = document.getElementById( 'lesc-scan-scope' );
		var scope = scopeSelect ? scopeSelect.value : ( button.getAttribute( 'data-scope' ) || 'home' );
		var spinner = document.querySelector( '.lesc-scan-spinner' );

		setBusy( button, true );
		if ( spinner ) {
			spinner.classList.add( 'is-active' );
		}
		feedback( i18n.scanning || 'Scanning…', false );

		request( 'scan', { scope: scope } ).then( function ( res ) {
			setBusy( button, false );
			if ( spinner ) {
				spinner.classList.remove( 'is-active' );
			}
			if ( res && res.success ) {
				var d = res.data || {};
				feedback(
					( d.discovered || 0 ) + ' references across ' + ( d.scanned || 0 ) + ' page(s).',
					false
				);
				updateScanState( d );
			} else {
				feedback( ( res && res.data && res.data.message ) || i18n.genericError, true );
			}
		} ).catch( function () {
			setBusy( button, false );
			if ( spinner ) {
				spinner.classList.remove( 'is-active' );
			}
			feedback( i18n.genericError, true );
		} );
	}

	function updateScanState( d ) {
		var map = {
			'.lesc-js-scan-status': ( d.status || '' ).replace( /_/g, ' ' ),
			'.lesc-js-scan-scanned': d.scanned,
			'.lesc-js-scan-discovered': d.discovered
		};
		Object.keys( map ).forEach( function ( sel ) {
			var el = document.querySelector( sel );
			if ( el && typeof map[ sel ] !== 'undefined' ) {
				el.textContent = map[ sel ];
			}
		} );
	}

	/* --- Row actions ----------------------------------------------------- */
	function rowAction( button, task, confirmMsg ) {
		if ( confirmMsg && ! window.confirm( confirmMsg ) ) { // eslint-disable-line no-alert
			return;
		}
		var id = assetIdFrom( button );
		if ( ! id ) {
			return;
		}
		setBusy( button, true );
		request( task, { asset_id: id } ).then( function ( res ) {
			setBusy( button, false );
			if ( res && res.success ) {
				feedback( ( res.data && res.data.message ) || 'Done.', false );
				if ( task === 'localize' || task === 'rollback' || task === 'exclude' || task === 'include' || task === 'delete' || task === 'delete_copy' ) {
					setTimeout( function () {
						window.location.reload();
					}, 700 );
				}
			} else {
				feedback( ( res && res.data && res.data.message ) || i18n.genericError, true );
			}
		} ).catch( function () {
			setBusy( button, false );
			feedback( i18n.genericError, true );
		} );
	}

	/* --- Inspector ------------------------------------------------------- */
	function openInspector( id ) {
		var modal = document.getElementById( 'lesc-inspector' );
		var body = document.querySelector( '.lesc-js-inspector-body' );
		if ( ! modal || ! body ) {
			return;
		}
		body.innerHTML = '<p>' + ( i18n.working || 'Working…' ) + '</p>';
		modal.hidden = false;
		modal.setAttribute( 'aria-hidden', 'false' );

		request( 'details', { asset_id: id } ).then( function ( res ) {
			if ( ! res || ! res.success ) {
				body.innerHTML = '<p>' + ( ( res && res.data && res.data.message ) || i18n.genericError ) + '</p>';
				return;
			}
			body.innerHTML = renderDetails( res.data.asset, res.data.concerns || [] );
		} );
	}

	function esc( value ) {
		var div = document.createElement( 'div' );
		div.textContent = value == null ? '' : String( value );
		return div.innerHTML;
	}

	function renderDetails( a, concerns ) {
		var rows = [
			[ 'Original URL', esc( a.original_url ) ],
			[ 'Origin', esc( a.origin ) ],
			[ 'Type', esc( a.asset_type ) ],
			[ 'Source', esc( a.source ) ],
			[ 'Status', esc( a.status ) ],
			[ 'MIME', esc( a.mime || '—' ) ],
			[ 'Size', a.file_size ? esc( a.file_size ) + ' bytes' : '—' ],
			[ 'Local URL', a.local_url ? esc( a.local_url ) : '—' ],
			[ 'Local path', a.local_path ? esc( a.local_path ) : '—' ],
			[ 'Last error', a.last_error ? esc( a.last_error ) : '—' ]
		];
		var html = '<table class="lesc-kv">';
		rows.forEach( function ( r ) {
			html += '<tr><th>' + r[ 0 ] + '</th><td>' + r[ 1 ] + '</td></tr>';
		} );
		html += '</table>';
		if ( concerns.length ) {
			html += '<h3>Localization concerns</h3><ul class="lesc-bullets">';
			concerns.forEach( function ( c ) {
				html += '<li>' + esc( c ) + '</li>';
			} );
			html += '</ul>';
		}
		return html;
	}

	function closeInspector() {
		var modal = document.getElementById( 'lesc-inspector' );
		if ( modal ) {
			modal.hidden = true;
			modal.setAttribute( 'aria-hidden', 'true' );
		}
	}

	/* --- Bulk ------------------------------------------------------------ */
	function applyBulk( button ) {
		var select = document.querySelector( '.lesc-js-bulk-action' );
		var action = select ? select.value : '';
		var ids = Array.prototype.slice
			.call( document.querySelectorAll( '.lesc-js-check:checked' ) )
			.map( function ( cb ) {
				return cb.value;
			} );
		if ( ! action || ! ids.length ) {
			feedback( 'Select an action and at least one asset.', true );
			return;
		}
		if ( ! window.confirm( 'Apply "' + action + '" to ' + ids.length + ' asset(s)?' ) ) { // eslint-disable-line no-alert
			return;
		}
		setBusy( button, true );
		request( 'bulk', { bulk_action: action, ids: ids } ).then( function ( res ) {
			setBusy( button, false );
			if ( res && res.success ) {
				feedback( ( res.data && res.data.message ) || 'Done.', false );
				setTimeout( function () {
					window.location.reload();
				}, 900 );
			} else {
				feedback( ( res && res.data && res.data.message ) || i18n.genericError, true );
			}
		} ).catch( function () {
			setBusy( button, false );
			feedback( i18n.genericError, true );
		} );
	}

	/* --- Event delegation ------------------------------------------------ */
	document.addEventListener( 'click', function ( e ) {
		var t = e.target.closest( 'button, a' );
		if ( ! t ) {
			return;
		}

		if ( t.classList.contains( 'lesc-js-scan' ) ) {
			e.preventDefault();
			runScan( t );
		} else if ( t.classList.contains( 'lesc-js-localize' ) ) {
			rowAction( t, 'localize', i18n.confirmLocalize );
		} else if ( t.classList.contains( 'lesc-js-rollback' ) ) {
			rowAction( t, 'rollback', i18n.confirmRollback );
		} else if ( t.classList.contains( 'lesc-js-exclude' ) ) {
			rowAction( t, 'exclude', i18n.confirmExclude );
		} else if ( t.classList.contains( 'lesc-js-include' ) ) {
			rowAction( t, 'include' );
		} else if ( t.classList.contains( 'lesc-js-delete' ) ) {
			rowAction( t, 'delete', i18n.confirmDelete );
		} else if ( t.classList.contains( 'lesc-js-test' ) ) {
			rowAction( t, 'test_url' );
		} else if ( t.classList.contains( 'lesc-js-details' ) ) {
			openInspector( assetIdFrom( t ) );
		} else if ( t.classList.contains( 'lesc-js-inspector-close' ) ) {
			closeInspector();
		} else if ( t.classList.contains( 'lesc-js-bulk-apply' ) ) {
			applyBulk( t );
		} else if ( t.classList.contains( 'lesc-copy__btn' ) ) {
			e.preventDefault();
			var value = t.getAttribute( 'data-copy' );
			if ( navigator.clipboard ) {
				navigator.clipboard.writeText( value );
				feedback( 'Copied to clipboard.', false );
			}
		}
	} );

	// Close inspector on overlay click / Escape.
	document.addEventListener( 'click', function ( e ) {
		if ( e.target && e.target.id === 'lesc-inspector' ) {
			closeInspector();
		}
	} );
	document.addEventListener( 'keydown', function ( e ) {
		if ( e.key === 'Escape' ) {
			closeInspector();
		}
	} );

	// Select-all checkbox.
	document.addEventListener( 'change', function ( e ) {
		if ( e.target && e.target.classList.contains( 'lesc-js-check-all' ) ) {
			var checked = e.target.checked;
			document.querySelectorAll( '.lesc-js-check' ).forEach( function ( cb ) {
				cb.checked = checked;
			} );
		}
	} );
}() );
