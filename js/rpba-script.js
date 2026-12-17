/**
 * Related Posts by ArchaTok - Frontend Script v1.2.1
 *
 * Vanilla JavaScript (no jQuery dependency). Handles the AJAX "Load More"
 * functionality using the canonical override contract (count/layout/title),
 * a stable pagination snapshot token, and focus management when the button
 * disappears. Announces progress via the section's polite live region.
 *
 * Loaded with the "defer" strategy on WordPress 6.3+; only enqueued when a
 * Load More button was actually rendered.
 */
( function () {
	'use strict';

	/**
	 * Post a status message into the section's aria-live region.
	 *
	 * @param {HTMLElement} container The .rpba-related-posts wrapper.
	 * @param {string}      message   Plain-text message (already localized).
	 * @return {void}
	 */
	function announce( container, message ) {
		var region = container.querySelector( '[role="status"]' );

		if ( region ) {
			region.textContent = message;
		}
	}

	/**
	 * Move keyboard focus to the most useful element after the Load More
	 * button disappears (BUG-02): the last newly loaded item's title link.
	 *
	 * @param {HTMLElement[]} newItems The newly appended <li> elements.
	 * @return {void}
	 */
	function moveFocusAfterButtonRemoval( newItems ) {
		var target = null;

		if ( newItems && newItems.length ) {
			target = newItems[ newItems.length - 1 ].querySelector( '.rpba-post-title, .rpba-overlay-link' );
		}

		if ( ! target ) {
			target = document.querySelector( '.rpba-related-posts .rpba-post-title' );
		}

		if ( target ) {
			target.focus();
		}
	}

	/**
	 * Handle a click on a Load More button.
	 *
	 * @param {HTMLElement} btn The clicked button.
	 * @return {void}
	 */
	function loadMore( btn ) {
		var container = btn.closest( '.rpba-related-posts' );

		if ( ! container || btn.classList.contains( 'rpba-loading' ) ) {
			return;
		}

		var postId    = parseInt( container.getAttribute( 'data-post-id' ), 10 );
		var loaded    = parseInt( container.getAttribute( 'data-loaded' ), 10 );
		var total     = parseInt( container.getAttribute( 'data-total' ), 10 );
		var override  = container.getAttribute( 'data-rpba-override' ) || '';
		var poolToken = container.getAttribute( 'data-pool-token' ) || '';
		var list      = container.querySelector( '.rpba-posts-list' );

		// Guard: prevent double-click or missing data.
		if ( ! postId || isNaN( loaded ) || ! list ) {
			return;
		}

		// Sanity-check the override JSON before sending it.
		if ( override ) {
			try {
				JSON.parse( override );
			} catch ( e ) {
				override = '';
			}
		}

		// Capture the focus state BEFORE disabling the button — a disabled
		// button loses focus to <body>, and we need to know whether the user
		// was keyboard-focused so the Load More removal can restore focus.
		var hadFocus = document.activeElement === btn;

		btn.classList.add( 'rpba-loading' );
		btn.disabled = true;

		var body = new FormData();
		body.append( 'action', 'rpba_load_more' );
		body.append( 'nonce', rpba_ajax.nonce );
		body.append( 'post_id', postId );
		body.append( 'offset', loaded );
		body.append( 'override', override );
		body.append( 'token', poolToken );

		window.fetch( rpba_ajax.ajax_url, {
			method: 'POST',
			body: body,
			credentials: 'same-origin'
		} ).then( function ( response ) {
			return response.json();
		} ).then( function ( data ) {
			var payload = ( data && data.data ) ? data.data : null;

			/*
			 * FIX-02: every successful response is processed by its METADATA,
			 * independently of whether it carried HTML. A page may legitimately
			 * be empty (every entry of its slice vanished between pool and
			 * render) while more valid results remain (has_more=true); and a
			 * reset may replace the list with an empty state. Counters, token,
			 * reset handling and button availability must never depend on
			 * payload.html being truthy.
			 */
			if ( data && data.success && payload ) {
				var newItems = [];

				if ( payload.reset ) {
					/*
					 * The pagination snapshot expired, the token is foreign,
					 * or the pool changed (FIX-03 fingerprint mode): replace
					 * the list with the fresh page — INCLUDING an empty one —
					 * instead of appending, so the visitor can never see
					 * duplicates or gaps. The effective offset restarts at
					 * zero with the new pool (FIX-01).
					 */
					list.innerHTML = '';
					container.setAttribute( 'data-loaded', '0' );
				}

				if ( payload.html ) {
					var wrapper = document.createElement( 'ul' );
					wrapper.style.display = 'none';
					wrapper.innerHTML = payload.html;
					newItems = Array.prototype.slice.call( wrapper.children );

					newItems.forEach( function ( item ) {
						list.appendChild( item );
					} );

					// Remove animation class after the transition completes.
					window.setTimeout( function () {
						newItems.forEach( function ( item ) {
							item.classList.remove( 'rpba-new-item' );
						} );
					}, 500 );
				}

				// Trust the server-computed counters (keeps client and
				// server consistent even when items were skipped or the
				// page was empty).
				if ( 'number' === typeof payload.loaded ) {
					container.setAttribute( 'data-loaded', String( parseInt( payload.loaded, 10 ) ) );
				} else if ( newItems.length ) {
					container.setAttribute( 'data-loaded', String( loaded + newItems.length ) );
				}

				if ( 'number' === typeof payload.total ) {
					container.setAttribute( 'data-total', String( parseInt( payload.total, 10 ) ) );
				}

				if ( payload.token ) {
					container.setAttribute( 'data-pool-token', payload.token );
				}

				if ( payload.reset && rpba_ajax.refresh_text ) {
					announce( container, rpba_ajax.refresh_text );
				} else if ( newItems.length && rpba_ajax.loaded_text ) {
					announce( container, rpba_ajax.loaded_text.replace( '%d', newItems.length ) );
				}

				/*
				 * Button availability follows ONLY the pagination metadata:
				 * the button stays available while the server reports more
				 * valid results, even when this particular page was empty.
				 */
				var allDone = ( payload.has_more === false ) ||
					( parseInt( container.getAttribute( 'data-loaded' ), 10 ) >= parseInt( container.getAttribute( 'data-total' ), 10 ) );

				if ( allDone ) {
					var wrap = btn.closest( '.rpba-load-more-wrap' );

					if ( wrap ) {
						wrap.style.display = 'none';
					}

					if ( hadFocus ) {
						moveFocusAfterButtonRemoval( newItems );
					}

					if ( rpba_ajax.end_text && ! payload.reset ) {
						announce( container, rpba_ajax.end_text );
					}
				}
			} else if ( data && data.data && data.data.message ) {
				// Request rejected (e.g. expired nonce on page-cached sites) —
				// show the server's message, announce it, keep the button usable.
				btn.textContent = data.data.message;
				announce( container, data.data.message );
			} else {
				// No more posts — hide the button gracefully.
				var moreWrap = btn.closest( '.rpba-load-more-wrap' );

				if ( moreWrap ) {
					moreWrap.style.display = 'none';
				}

				if ( document.activeElement === btn ) {
					moveFocusAfterButtonRemoval( [] );
				}

				if ( rpba_ajax.end_text ) {
					announce( container, rpba_ajax.end_text );
				}
			}

			// Always re-enable: disabling the button dropped focus to <body>,
			// so a focus-conditional re-enable would leave it disabled
			// forever and make pagination single-shot.
			btn.classList.remove( 'rpba-loading' );
			btn.disabled = false;
		} ).catch( function () {
			// Use the localized string if available, fall back to English.
			var msg = ( rpba_ajax && rpba_ajax.error_text )
				? rpba_ajax.error_text
				: 'Something went wrong. Please try again.';
			btn.textContent = msg;
			announce( container, msg );
			btn.classList.remove( 'rpba-loading' );
			btn.disabled = false;
		} );
	}

	document.addEventListener( 'click', function ( event ) {
		var btn = event.target.closest( '.rpba-load-more-btn' );

		if ( btn ) {
			loadMore( btn );
		}
	} );
} )();
