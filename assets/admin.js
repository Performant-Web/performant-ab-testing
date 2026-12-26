/* The test form on Tools → A/B Tests: sends it to the REST routes (SPEC F8). Plain JavaScript, no build step. */
( function () {
	'use strict';
	var config = window.perfabAdmin;
	var form = document.getElementById( 'perfab-form' );
	if ( ! config ) {
		return;
	}

	function showError( text ) {
		var wrap = document.querySelector( '.wrap.perfab' );
		var old = wrap.querySelector( '.perfab-action-error' );
		if ( old ) {
			old.parentNode.removeChild( old );
		}
		var notice = document.createElement( 'div' );
		notice.className = 'notice notice-error perfab-action-error';
		var p = document.createElement( 'p' );
		p.textContent = text;
		notice.appendChild( p );
		wrap.insertBefore( notice, wrap.firstChild );
	}

	// Start, End, Show, Reset and Delete (SPEC F5, F6, F8): one request, then the screen reloads; an error stays on the screen.
	document.addEventListener( 'click', function ( event ) {
		var button = event.target.closest ? event.target.closest( '[data-perfab-action]' ) : null;
		if ( ! button || button.disabled ) {
			return;
		}
		var action = button.getAttribute( 'data-perfab-action' );
		var id = button.getAttribute( 'data-perfab-id' );
		if ( 'delete' === action && ! window.confirm( config.confirmDelete ) ) {
			return;
		}
		var options = {
			method: 'delete' === action ? 'DELETE' : 'POST',
			headers: { 'X-WP-Nonce': config.nonce },
			credentials: 'same-origin'
		};
		if ( 'show' === action ) {
			options.headers[ 'Content-Type' ] = 'application/json';
			options.body = JSON.stringify( { version: button.getAttribute( 'data-perfab-version' ) } );
		}
		button.disabled = true;
		fetch( config.root + 'tests/' + id + ( 'delete' === action ? '' : '/' + action ), options )
			.then( function ( response ) {
				return response.json().then(
					function ( data ) {
						return { response: response, data: data };
					},
					function () {
						return { response: response, data: null };
					}
				);
			} )
			.then( function ( result ) {
				if ( result.response.ok ) {
					if ( 'start' === action || 'end' === action ) {
						window.location.href = 'start' === action ? config.listUrl + '&perfab_started=' + id : config.listUrl;
					} else if ( 'delete' === action && document.querySelector( '.perfab-controls' ) ) {
						window.location.href = config.listUrl;
					} else {
						window.location.reload();
					}
					return;
				}
				button.disabled = false;
				showError( ( result.data && result.data.message ) || config.failed );
			} )
			.catch( function () {
				button.disabled = false;
				showError( config.failed );
			} );
	} );

	// Check again (SPEC F7, F8): clear `stale` for each test the status line names, in turn, then reload.
	document.addEventListener( 'click', function ( event ) {
		var button = event.target.closest ? event.target.closest( '[data-perfab-stale]' ) : null;
		if ( ! button || button.disabled ) {
			return;
		}
		var ids = button.getAttribute( 'data-perfab-stale' ).split( ',' );
		button.disabled = true;
		var chain = Promise.resolve();
		ids.forEach( function ( id ) {
			chain = chain.then( function () {
				return fetch( config.root + 'tests/' + id + '/stale', {
					method: 'POST',
					headers: { 'X-WP-Nonce': config.nonce },
					credentials: 'same-origin'
				} ).then( function ( response ) {
					if ( ! response.ok ) {
						throw new Error( 'stale' );
					}
				} );
			} );
		} );
		chain.then( function () {
			window.location.reload();
		}, function () {
			button.disabled = false;
			showError( config.failed );
		} );
	} );

	// Keep data when the plugin is deleted (SPEC F8): a setting, saved on change, no reload.
	var keep = document.getElementById( 'perfab-keep-data' );
	if ( keep ) {
		keep.addEventListener( 'change', function () {
			var wanted = keep.checked;
			var old = keep.parentNode.parentNode.querySelector( '.perfab-saved' );
			if ( old ) {
				old.parentNode.removeChild( old );
			}
			fetch( config.root + 'settings', {
				method: 'POST',
				headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': config.nonce },
				credentials: 'same-origin',
				body: JSON.stringify( { keep_data: wanted } )
			} )
				.then( function ( response ) {
					return response.json().then( function ( data ) {
						return { response: response, data: data };
					}, function () {
						return { response: response, data: null };
					} );
				} )
				.then( function ( result ) {
					if ( ! result.response.ok ) {
						throw result.data;
					}
					var saved = document.createElement( 'span' );
					saved.className = 'notice notice-success inline perfab-saved';
					saved.textContent = config.saved;
					keep.parentNode.parentNode.appendChild( saved );
				} )
				.catch( function ( data ) {
					keep.checked = ! wanted;
					showError( ( data && data.message ) || config.failed );
				} );
		} );
	}

	if ( ! form ) {
		return;
	}
	var fields = [ 'name', 'page', 'goal', 'goal_target', 'rate', 'lift', 'split' ];

	function field( name ) {
		return form.elements[ name ];
	}

	function toggleTarget() {
		var row = document.getElementById( 'perfab-goal-target-row' );
		var chosen = form.querySelector( 'input[name="goal"]:checked' );
		var label = chosen ? chosen.getAttribute( 'data-label' ) : null;
		row.hidden = ! label;
		if ( label ) {
			row.querySelector( 'label' ).textContent = label;
			document.getElementById( 'perfab-goal_target-help' ).textContent = chosen.getAttribute( 'data-help' );
		}
	}

	function clearErrors() {
		var old = form.parentNode.querySelectorAll( '.perfab-error, .perfab-notice' );
		Array.prototype.forEach.call( old, function ( node ) {
			node.parentNode.removeChild( node );
		} );
		fields.forEach( function ( name ) {
			var input = field( name );
			var items = input && input.length && ! input.tagName ? Array.prototype.slice.call( input ) : [ input ];
			items.forEach( function ( el ) {
				if ( el ) {
					el.removeAttribute( 'aria-invalid' );
					el.removeAttribute( 'aria-describedby' );
				}
			} );
		} );
	}

	function showFieldError( name, text ) {
		var input = field( name );
		var items = input && input.length && ! input.tagName ? Array.prototype.slice.call( input ) : [ input ];
		var message = document.createElement( 'p' );
		message.className = 'perfab-error';
		message.id = 'perfab-error-' + name;
		message.style.color = '#b32d2e';
		message.textContent = text;
		items[ 0 ].closest( 'td' ).appendChild( message );
		items.forEach( function ( el ) {
			el.setAttribute( 'aria-invalid', 'true' );
			el.setAttribute( 'aria-describedby', message.id );
		} );
		return items[ 0 ];
	}

	function showNotice( text ) {
		var notice = document.createElement( 'div' );
		notice.className = 'notice notice-error perfab-notice';
		var p = document.createElement( 'p' );
		p.textContent = text;
		notice.appendChild( p );
		form.parentNode.insertBefore( notice, form );
	}

	function body() {
		var data = {};
		fields.forEach( function ( name ) {
			if ( 'goal' === name ) {
				var chosen = form.querySelector( 'input[name="goal"]:checked' );
				data.goal = chosen ? chosen.value : '';
			} else {
				data[ name ] = field( name ).value;
			}
		} );
		return data;
	}

	function fail( response, data ) {
		if ( 400 === response.status && data && ( 'perfab_invalid' === data.code || 'perfab_bad_goal' === data.code ) && data.data && data.data.fields ) {
			var first = null;
			Object.keys( data.data.fields ).forEach( function ( name ) {
				if ( -1 === fields.indexOf( name ) ) {
					return;
				}
				var el = showFieldError( name, data.data.fields[ name ] );
				first = first || el;
			} );
			if ( first ) {
				first.focus();
				return;
			}
		}
		showNotice( ( data && data.message ) || config.failed );
	}

	form.addEventListener( 'submit', function ( event ) {
		event.preventDefault();
		clearErrors();
		var testId = form.getAttribute( 'data-test' );
		var path = testId ? 'tests/' + testId : 'tests';
		fetch( config.root + path, {
			method: testId ? 'PUT' : 'POST',
			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': config.nonce },
			credentials: 'same-origin',
			body: JSON.stringify( body() )
		} )
			.then( function ( response ) {
				return response.json().then(
					function ( data ) {
						return { response: response, data: data };
					},
					function () {
						return { response: response, data: null };
					}
				);
			} )
			.then( function ( result ) {
				if ( result.response.ok && result.data && result.data.id ) {
					window.location.href = config.editUrl + result.data.id;
					return;
				}
				fail( result.response, result.data );
			} )
			.catch( function () {
				showNotice( config.failed );
			} );
	} );

	Array.prototype.forEach.call( form.querySelectorAll( 'input[name="goal"]' ), function ( radio ) {
		radio.addEventListener( 'change', toggleTarget );
	} );
	Array.prototype.forEach.call( document.querySelectorAll( '.perfab-copy' ), function ( input ) {
		input.addEventListener( 'focus', function () {
			input.select();
		} );
	} );
	toggleTarget();

	// Copy diagnostics (SPEC F8): the clipboard when there is one, else select the text. No request, no storage.
	var copyButton = document.getElementById( 'perfab-copy-diagnostics' );
	var diagnostics = document.getElementById( 'perfab-diagnostics' );
	if ( copyButton && diagnostics ) {
		var copyStatus = document.getElementById( 'perfab-copy-status' );
		var manual = function () {
			diagnostics.focus();
			diagnostics.select();
			copyStatus.textContent = config.copyManually;
		};
		copyButton.addEventListener( 'click', function () {
			if ( ! navigator.clipboard || ! navigator.clipboard.writeText ) {
				manual();
				return;
			}
			navigator.clipboard.writeText( diagnostics.value ).then( function () {
				copyStatus.textContent = config.copied;
			}, manual );
		} );
	}
}() );
