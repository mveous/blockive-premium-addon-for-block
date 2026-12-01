(function () {
	'use strict';

	const dashboard = document.querySelector( '.bpafb-mcp-mcp-app' );
	if ( ! dashboard ) return;

	let toastTimeout;
	const config = JSON.parse( dashboard.dataset.mcpConfig );

	// AJAX: Update Server Settings
	function bpafbMcpUpdateServerSetting( key, val ) {
		var payload = {};
		payload[key] = val;

		fetch( config.restUrl + '/settings', {
			method: 'POST',
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': config.nonce
			},
			body: JSON.stringify( payload )
		} )
		.then( function( res ) { return res.json(); } )
		.then( function( data ) {
			if ( data.success ) {
				bpafbMcpShowToast( config.settingsUpdated );
			}
		} );
	}

	// AJAX: Revoke Credential
	function bpafbMcpRevokeConnection( uuid ) {
		if ( ! confirm( config.confirmRevoke ) ) {
			return;
		}

		fetch( config.restUrl + '/revoke-credential', {
			method: 'POST',
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': config.nonce
			},
			body: JSON.stringify( { uuid: uuid } )
		} )
		.then( function( res ) { return res.json(); } )
		.then( function( res ) {
			if ( res.success ) {
				var item = document.getElementById( 'conn-' + uuid );
				if ( item ) item.remove();
				if ( ! document.querySelector( '#bpafb-mcp-connections-list .bpafb-mcp-conn-item, #bpafb-mcp-oauth-connections .bpafb-mcp-conn-item' ) ) { document.getElementById( 'bpafb-mcp-active-connections' ).hidden = true; }
				bpafbMcpShowToast( config.connectionRevoked );
			}
		} );
	}

	// Shows a dashicon + text status without parsing any server text as HTML.
	function bpafbMcpSetStatus( el, iconClass, text ) {
		var icon = document.createElement( 'span' );
		icon.className = 'dashicons ' + iconClass;
		el.textContent = '';
		el.appendChild( icon );
		el.appendChild( document.createTextNode( ' ' + ( text || '' ) ) );
	}

	// AJAX: Ping Endpoint
	function bpafbMcpPingServer() {
		var statusEl = document.getElementById( 'bpafb-mcp-ping-status' );
		if ( statusEl ) statusEl.textContent = config.checking;

		fetch( config.restUrl + '/ping', {
			headers: { 'X-WP-Nonce': config.nonce }
		} )
		.then( function( res ) { return res.json(); } )
		.then( function( data ) {
			if ( statusEl ) {
				bpafbMcpSetStatus( statusEl, 'dashicons-yes bpafb-mcp-health-success', data.message );
				setTimeout( function() { statusEl.textContent = ''; }, 4000 );
			}
			bpafbMcpShowToast( config.healthy );
		} )
		.catch( function() {
			if ( statusEl ) bpafbMcpSetStatus( statusEl, 'dashicons-no bpafb-mcp-health-error', config.unreachable );
		} );
	}

	// Bulletproof Copy Utilities (Works on HTTPS, HTTP, and local environments)
	function bpafbMcpCopyText( text, btn ) {
		if ( ! text ) {
			text = '';
		}

		function onCopiedSuccess() {
			if ( btn ) {
				var origHtml = btn.getAttribute( 'data-orig-html' );
				if ( ! origHtml ) {
					origHtml = btn.innerHTML;
					btn.setAttribute( 'data-orig-html', origHtml );
				}
				btn.innerHTML = '<span class="dashicons dashicons-yes bpafb-mcp-copy-success"></span> ' + config.copied;
				btn.classList.add( 'is-copied' );
				setTimeout( function() {
					btn.innerHTML = origHtml;
					btn.classList.remove( 'is-copied' );
				}, 2000 );
			}
			bpafbMcpShowToast( config.clipboardSuccess );
		}

		function execCommandFallback() {
			var textArea = document.createElement( 'textarea' );
			textArea.value = text;
			textArea.setAttribute( 'readonly', '' );
			textArea.className = 'bpafb-mcp-copy-fallback';
			document.body.appendChild( textArea );
			textArea.focus();
			textArea.select();
			textArea.setSelectionRange( 0, 999999 );

			var success = false;
			try {
				success = document.execCommand( 'copy' );
			} catch ( e ) {
				console.error( 'execCommand copy error:', e );
			}
			document.body.removeChild( textArea );

			if ( success ) {
				onCopiedSuccess();
			} else {
				window.prompt( config.clipboardFallback, text );
			}
		}

		// Try modern Clipboard API if available and context is secure
		if ( navigator.clipboard && window.isSecureContext ) {
			navigator.clipboard.writeText( text )
				.then( onCopiedSuccess )
				.catch( function( err ) {
					console.warn( 'navigator.clipboard failed, fallback to execCommand:', err );
					execCommandFallback();
				} );
		} else {
			execCommandFallback();
		}
	}

	function bpafbMcpShowToast( msg ) {
		var toast = document.getElementById( 'bpafb-mcp-toast' );
		var msgEl = document.getElementById( 'bpafb-mcp-toast-msg' );
		if ( ! toast || ! msgEl ) return;

		msgEl.textContent = msg;
		toast.classList.add( 'is-active' );
		clearTimeout( toastTimeout );
		toastTimeout = setTimeout( function() {
			toast.classList.remove( 'is-active' );
		}, 2500 );
	}

	// Aggressively remove any notices injected by WP core or plugins
	function bpafbMcpPurgeNotices() {
		var selectors = ['.notice', '.updated', '.error', '.update-nag'];
		selectors.forEach( function( sel ) {
			document.querySelectorAll( sel ).forEach( function( el ) {
				el.remove();
			} );
		} );
	}
	bpafbMcpPurgeNotices();
	document.addEventListener( 'DOMContentLoaded', bpafbMcpPurgeNotices );
	window.addEventListener( 'load', bpafbMcpPurgeNotices );
	if ( window.MutationObserver ) {
		var bpafbMcpObserver = new MutationObserver( function( mutations ) {
			mutations.forEach( function( mutation ) {
				mutation.addedNodes.forEach( function( node ) {
					if ( node.nodeType === 1 ) {
						if ( node.matches && ( node.matches( '.notice' ) ) ) {
							node.remove();
						} else if ( node.querySelectorAll ) {
							node.querySelectorAll( '.notice' ).forEach( function( child ) {
								child.remove();
							} );
						}
					}
				} );
			} );
		} );
		var targetNode = document.getElementById( 'wpbody-content' ) || document.body;
		bpafbMcpObserver.observe( targetNode, { childList: true, subtree: true } );
	}
	dashboard.querySelector( '[data-mcp-copy]' )?.addEventListener( 'click', function () {
		bpafbMcpCopyText( document.getElementById( 'bpafb-mcp-endpoint-input' ).value, this );
	} );
	dashboard.querySelectorAll( '[data-mcp-copy-target]' ).forEach( function ( button ) {
		button.addEventListener( 'click', function () {
			bpafbMcpCopyText( document.getElementById( button.dataset.mcpCopyTarget ).value, button );
		} );
	} );
	dashboard.querySelectorAll( '[data-mcp-revoke]' ).forEach( function ( button ) {
		button.addEventListener( 'click', function () {
			bpafbMcpRevokeConnection( button.dataset.mcpRevoke );
		} );
	} );
	dashboard.querySelectorAll( '[data-mcp-setting]' ).forEach( function ( input ) {
		input.addEventListener( 'change', function () {
			bpafbMcpUpdateServerSetting( input.dataset.mcpSetting, input.checked );
		} );
	} );
	dashboard.querySelector( '[data-mcp-ping]' )?.addEventListener( 'click', bpafbMcpPingServer );
}());
