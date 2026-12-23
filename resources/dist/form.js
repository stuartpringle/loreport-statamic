/* LorePort signup forms and popups.
   Forms are sent in the background and show the answer in place; without
   JavaScript they still work (they post and come back to the page).
   Popups are <dialog class="loreport-popup"> elements, opened by any link or
   button with data-loreport-open (optionally naming a popup's id), a link to
   #loreport-popup, an address with the popup's hash (data-loreport-hash: on
   arrival, or when a link changes it), a "loreport:open" event, and
   optionally on their own: after a delay, or on computers when the visitor
   moves to leave. Phones and tablets have their own delay and wait for a
   later page of the visit. Closed, a popup stays away for its "closed" days;
   after a signup (any form on the site, or arriving from a LorePort
   newsletter), for its "signed up" days. ?loreport_popup=preview shows it. */
( function () {
	var DAY = 864e5;
	var SIGNED_UP = 'loreport-signed-up';
	var VIEWS = 'loreport-popup-views';
	var PREVIEW = /[?&]loreport_popup=preview(&|$)/.test( window.location.search );

	function read( store, key ) {
		try {
			return window[ store ].getItem( key );
		} catch ( e ) {
			return null; // Storage blocked (private mode): the popup can open once per page.
		}
	}

	function write( store, key, value ) {
		try {
			window[ store ].setItem( key, value );
		} catch ( e ) {}
	}

	function number( dialog, name, fallback ) {
		var n = parseInt( dialog.getAttribute( 'data-loreport-' + name ), 10 );
		return isNaN( n ) ? fallback : n;
	}

	// Signed up (through any LorePort form on the site, or arriving from a LorePort
	// newsletter): popups stay away for their "signed up" time, 0 meaning for good.
	function markSignedUp() {
		if ( ! PREVIEW ) {
			write( 'localStorage', SIGNED_UP, String( Date.now() ) );
		}
	}

	function signedUp( dialog ) {
		var at = parseInt( read( 'localStorage', SIGNED_UP ) || '0', 10 );
		var keep = number( dialog, 'signed-up-days', 365 );
		return at > 0 && ( keep === 0 || Date.now() - at < keep * DAY );
	}

	// Closed without signing up: away for its "closed" time (0: not remembered).
	function dismissed( dialog ) {
		var at = parseInt( read( 'localStorage', 'loreport-popup:' + dialog.id ) || '0', 10 );
		var keep = number( dialog, 'dismiss-days', 7 );
		return keep > 0 && at > 0 && Date.now() - at < keep * DAY;
	}

	( function () {
		var query = window.location.search;
		if ( /[?&]utm_source=loreport(&|$)/.test( query ) || /[?&]loreport_status=(pending|subscribed|already|queued)(&|$)/.test( query ) ) {
			markSignedUp();
		}
	}() );

	// A popup sits in the top layer, away from the page's backgrounds: borrow
	// the nearest one, so light text on a dark site stays readable.
	function pageBackground( el ) {
		for ( var node = el.parentElement; node; node = node.parentElement ) {
			var bg = window.getComputedStyle( node ).backgroundColor;
			if ( bg && bg !== 'transparent' && ! /,\s*0\)$/.test( bg ) ) {
				return bg;
			}
		}
		return '';
	}

	function openPopup( dialog ) {
		if ( ! dialog || dialog.open || typeof dialog.showModal !== 'function' ) {
			return false;
		}
		var panel = dialog.querySelector( '.loreport-popup__panel' );
		if ( panel && ! window.getComputedStyle( dialog ).getPropertyValue( '--loreport-popup-bg' ).trim() ) {
			panel.style.background = pageBackground( dialog );
		}
		var y = window.scrollY;
		dialog.setAttribute( 'data-loreport-scroll', String( y ) );
		dialog.showModal();
		document.documentElement.classList.add( 'loreport-popup-open' );
		// Some layouts still move the page when scrolling stops: put it back.
		if ( window.scrollY !== y ) {
			window.scrollTo( window.scrollX, y );
		}
		var email = dialog.querySelector( 'input[type="email"]' );
		if ( email && ! dialog.querySelector( '.is-done' ) ) {
			email.focus();
		}
		return true;
	}

	function findPopup( name ) {
		return ( name && document.getElementById( name ) ) || document.querySelector( 'dialog.loreport-popup' );
	}

	function popupForHash( hash ) {
		var name = String( hash || '' ).replace( /^#/, '' );
		if ( ! name ) {
			return null;
		}
		var dialogs = document.querySelectorAll( 'dialog.loreport-popup[data-loreport-hash]' );
		for ( var i = 0; i < dialogs.length; i++ ) {
			if ( dialogs[ i ].getAttribute( 'data-loreport-hash' ) === name ) {
				return dialogs[ i ];
			}
		}
		return null;
	}

	// A link to this page with a popup's hash opens it in place, so the same
	// link works again after the popup is closed.
	function hashLinkPopup( link ) {
		if ( ! link || ! link.hash || link.target === '_blank' ) {
			return null;
		}
		var here = window.location;
		if ( link.origin !== here.origin || link.pathname !== here.pathname || link.search !== here.search ) {
			return null;
		}
		return popupForHash( link.hash );
	}

	document.addEventListener( 'click', function ( event ) {
		var target = event.target;
		if ( ! target.closest ) {
			return;
		}
		var trigger = target.closest( '[data-loreport-open], a[href$="#loreport-popup"]' );
		if ( trigger ) {
			if ( openPopup( findPopup( trigger.getAttribute( 'data-loreport-open' ) || '' ) ) ) {
				event.preventDefault();
			}
			return;
		}
		var link = target.closest( 'a[href*="#"]' );
		var linked = hashLinkPopup( link );
		if ( linked ) {
			if ( openPopup( linked ) ) {
				event.preventDefault();
			}
			return;
		}

		var dialog = target.closest( 'dialog.loreport-popup' );
		// A click on the dim area around the panel lands on the dialog itself.
		if ( dialog && ( target === dialog || target.closest( '[data-loreport-close]' ) ) ) {
			event.preventDefault();
			dialog.close();
		}
	} );

	document.addEventListener( 'close', function ( event ) {
		var dialog = event.target;
		if ( dialog.classList && dialog.classList.contains( 'loreport-popup' ) ) {
			document.documentElement.classList.remove( 'loreport-popup-open' );
			var y = parseInt( dialog.getAttribute( 'data-loreport-scroll' ) || '', 10 );
			if ( ! isNaN( y ) && window.scrollY !== y ) {
				window.scrollTo( window.scrollX, y );
			}
			if ( ! PREVIEW && ! signedUp( dialog ) ) {
				write( 'localStorage', 'loreport-popup:' + dialog.id, String( Date.now() ) ); // Closed: away for a while.
			}
			// Opened from the address (/#newsletter): drop the hash, so a reload
			// doesn't open it again and the same link works next time.
			var hash = dialog.getAttribute( 'data-loreport-hash' );
			if ( hash && window.location.hash === '#' + hash && window.history && window.history.replaceState ) {
				window.history.replaceState( window.history.state, '', window.location.pathname + window.location.search );
			}
		}
	}, true );

	// Scripts open a popup with: window.dispatchEvent(new CustomEvent('loreport:open', {detail: {id: 'loreport-popup'}})),
	// or Alpine's $dispatch('loreport:open'). Events from elements bubble up to window.
	window.addEventListener( 'loreport:open', function ( event ) {
		var detail = event.detail || {};
		openPopup( findPopup( typeof detail === 'string' ? detail : ( detail.id || '' ) ) );
	} );

	function openFromAddress() {
		var dialog = popupForHash( window.location.hash );
		if ( dialog && ! document.querySelector( 'dialog[open]' ) ) {
			openPopup( dialog );
		}
	}

	window.addEventListener( 'hashchange', openFromAddress );

	// The image is lazy-loaded, and a hidden image never loads: fetch it just
	// before the popup can open, so it isn't blank when it does.
	function warm( dialog ) {
		var image = dialog.querySelector( 'img.loreport-popup__image' );
		if ( image && image.loading === 'lazy' ) {
			image.loading = 'eager';
		}
	}

	// Someone typing in another form (a contact form, a search box): don't take
	// the focus away from them.
	function typingElsewhere() {
		var el = document.activeElement;
		if ( ! el || el === document.body || ( el.closest && el.closest( 'dialog.loreport-popup' ) ) ) {
			return false;
		}
		return el.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test( el.tagName );
	}

	function openOnItsOwn( dialog ) {
		if ( typingElsewhere() ) {
			// Try again once they've moved on.
			window.setTimeout( function () {
				openOnItsOwn( dialog );
			}, 5000 );
			return;
		}
		if ( ! document.querySelector( 'dialog[open]' ) && ! signedUp( dialog ) && ! dismissed( dialog ) ) {
			warm( dialog );
			openPopup( dialog );
		}
	}

	// A page that already has a signup form (outside popups) doesn't need one popping up.
	function pageHasForm() {
		var forms = document.querySelectorAll( '.loreport-signup' );
		for ( var i = 0; i < forms.length; i++ ) {
			if ( ! forms[ i ].closest( 'dialog' ) ) {
				return true;
			}
		}
		return false;
	}

	// Phones and tablets (no hover, a coarse pointer) wait longer, and only from
	// the Nth page of the visit: Google counts a popup over the first page someone
	// opens from search against the page.
	var touch = window.matchMedia && window.matchMedia( '(hover: none), (pointer: coarse)' ).matches;
	var finePointer = window.matchMedia && window.matchMedia( '(pointer: fine)' ).matches;

	function autoOpen() {
		var dialogs = document.querySelectorAll( 'dialog.loreport-popup' );
		if ( ! dialogs.length ) {
			return;
		}
		if ( PREVIEW ) {
			// ?loreport_popup=preview: show it straight away, remembering nothing.
			if ( ! document.querySelector( 'dialog[open]' ) ) {
				warm( dialogs[ 0 ] );
				openPopup( dialogs[ 0 ] );
			}
			return;
		}
		var views = parseInt( read( 'sessionStorage', VIEWS ) || '0', 10 ) + 1;
		write( 'sessionStorage', VIEWS, String( views ) );
		var hasForm = pageHasForm();

		Array.prototype.forEach.call( dialogs, function ( dialog ) {
			var delay = number( dialog, 'delay', 0 );
			var exit = dialog.hasAttribute( 'data-loreport-exit' );
			if ( ( delay <= 0 && ! exit ) || hasForm || signedUp( dialog ) || dismissed( dialog ) ) {
				return;
			}
			if ( touch ) {
				if ( views < number( dialog, 'touch-views', 2 ) ) {
					return;
				}
				delay = number( dialog, 'touch-delay', 30 );
				exit = false;
			}
			if ( delay > 0 ) {
				window.setTimeout( function () {
					warm( dialog );
				}, Math.max( 0, delay - 3 ) * 1000 );
				window.setTimeout( function () {
					openOnItsOwn( dialog );
				}, delay * 1000 );
			}
			// Exit intent on computers: the pointer leaves through the top of the
			// window, after a few seconds' grace.
			if ( exit && finePointer ) {
				window.setTimeout( function () {
					warm( dialog );
					document.addEventListener( 'mouseout', function leaving( event ) {
						if ( ! event.relatedTarget && event.clientY <= 0 ) {
							document.removeEventListener( 'mouseout', leaving );
							openOnItsOwn( dialog );
						}
					} );
				}, 3000 );
			}
		} );
	}

	function ready() {
		openFromAddress();
		autoOpen();
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', ready );
	} else {
		ready();
	}

	// A form on a statically cached page can be weeks old; its token runs out
	// after 30 days. Swap an old one for a fresh one before sending.
	var RENEW_AFTER = 7 * 864e5;

	function tokenAge( input ) {
		try {
			var part = input.value.split( '.' )[ 0 ].replace( /-/g, '+' ).replace( /_/g, '/' );
			var shown = parseInt( window.atob( part + '==='.slice( ( part.length + 3 ) % 4 ) ).split( '|' )[ 1 ], 10 );
			return shown > 0 ? Date.now() - shown * 1000 : 0;
		} catch ( e ) {
			return 0;
		}
	}

	function freshToken( form ) {
		var input = form.querySelector( 'input[name="loreport_token"]' );
		if ( ! input || tokenAge( input ) < RENEW_AFTER ) {
			return Promise.resolve();
		}
		var body = new FormData();
		body.append( 'loreport_token', input.value );
		return fetch( form.action.replace( /\/signup(\?.*)?$/, '/token' ), {
			method: 'POST',
			body: body,
			headers: { Accept: 'application/json' },
			credentials: 'same-origin',
		} )
			.then( function ( response ) {
				return response.ok ? response.json() : {};
			} )
			.then( function ( result ) {
				if ( result && result.token ) {
					input.value = result.token;
				}
			} )
			.catch( function () {} ); // Sent as it is: the answer asks the reader to reload.
	}

	document.addEventListener( 'submit', function ( event ) {
		var form = event.target;
		if ( ! form.classList || ! form.classList.contains( 'loreport-signup__form' ) || ! window.fetch || ! window.FormData ) {
			return;
		}
		event.preventDefault();
		if ( form.getAttribute( 'aria-busy' ) === 'true' ) {
			return;
		}
		var wrapper = form.closest( '.loreport-signup' );
		var message = form.querySelector( '.loreport-signup__message' );
		var messageText = form.querySelector( '.loreport-signup__message-text' ) || message;
		form.setAttribute( 'aria-busy', 'true' );

		freshToken( form )
			.then( function () {
				return fetch( form.action, {
					method: 'POST',
					body: new FormData( form ),
					headers: { Accept: 'application/json' },
					credentials: 'same-origin',
				} );
			} )
			.then( function ( response ) {
				return response.json();
			} )
			.then( function ( result ) {
				var good = [ 'pending', 'subscribed', 'already', 'queued' ].indexOf( result.status ) !== -1;
				messageText.textContent = result.message || '';
				message.className = 'loreport-signup__message ' + ( good ? 'is-good' : 'is-bad' );
				if ( good && wrapper ) {
					wrapper.classList.add( 'is-done' );
				}
				// Signed up through any form on the site: popups stay away.
				if ( good ) {
					markSignedUp();
				}
				// A Turnstile answer works once: get a new one for another try.
				var check = form.querySelector( '.cf-turnstile' );
				if ( ! good && check && window.turnstile ) {
					try {
						window.turnstile.reset( check );
					} catch ( e ) {}
				}
			} )
			.catch( function () {
				// Couldn't use the background route: send the form the ordinary way.
				form.submit();
			} )
			.finally( function () {
				form.removeAttribute( 'aria-busy' );
			} );
	} );
}() );
