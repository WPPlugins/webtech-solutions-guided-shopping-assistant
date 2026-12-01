/**
 * Aisle — front end.
 *
 * The bubble renders on page load without any network request.
 * State is fetched the first time the panel is opened, so an
 * assistant nobody opens costs nothing.
 */
( function ( $ ) {
	'use strict';

	if ( typeof window.AISLE === 'undefined' ) {
		return;
	}

	var cfg    = window.AISLE;
	var loaded = false;
	var busy   = false;
	var state  = { messages: [], replies: [], mode: {}, list: null, upsell: null };

	/*
	 * Categories toggled on but not yet sent.
	 *
	 * Panel state rather than conversation state on purpose: nothing
	 * has been answered until Continue is pressed, and a half-made
	 * choice is not worth a round trip or a row in the transcript. It
	 * is cleared whenever the panel leaves the opening question — see
	 * `syncPicked()`, which is what stops a set chosen before "Start
	 * over" reappearing, pre-ticked, in the next conversation.
	 */
	var picked = [];

	/**
	 * Whether a reply value is a category rather than an action.
	 *
	 * @param {string} value Reply value.
	 * @returns {boolean}
	 */
	function isNeed( value ) {
		return 0 === String( value ).indexOf( 'need:' );
	}

	/**
	 * The category slug inside a `need:` reply value.
	 *
	 * @param {string} value Reply value.
	 * @returns {string}
	 */
	function needSlug( value ) {
		return String( value ).slice( 5 );
	}

	/**
	 * Drop anything toggled on that the current question does not offer.
	 *
	 * Called before every render of the replies. Two things depend on
	 * it: leaving the opening question empties the set, and a set that
	 * survived a "Start over" cannot carry a slug the new question no
	 * longer has.
	 *
	 * @returns {void}
	 */
	/**
	 * The labels of the toggled categories, in the order chosen.
	 *
	 * Read off the offered replies rather than stored beside the slug,
	 * so the transcript shows the merchant's current wording for a
	 * category rather than whatever it was called when it was tapped.
	 *
	 * @returns {string[]}
	 */
	function pickedLabels() {

		return picked.map( function ( slug ) {

			var match = ( state.replies || [] ).filter( function ( r ) {
				return r && isNeed( r.value ) && needSlug( r.value ) === slug;
			} )[ 0 ];

			return match ? match.label : slug;
		} );
	}

	/**
	 * Put focus back on a category chip after it has been re-rendered.
	 *
	 * Toggling replaces every chip in the box, so the button the
	 * customer just pressed no longer exists — and focus falls to
	 * <body>, which for a keyboard user ends the conversation. The
	 * replacement carries the same `data-pick`, so it can be found
	 * again. `keepFocus()` is the equivalent for the case where the
	 * question itself has moved on and there is nothing to go back to.
	 *
	 * @param {string} slug Category slug that was toggled.
	 * @returns {void}
	 */
	function focusPick( slug ) {

		var again = root.querySelector( '.aisle-chip--pick[data-pick="' + slug.replace( /"/g, '' ) + '"]' );

		if ( again ) {
			again.focus();
		}
	}

	function syncPicked() {

		if ( ! state.mode || ! state.mode.multi ) {
			picked = [];
			return;
		}

		var offered = ( state.replies || [] )
			.filter( function ( r ) { return r && isNeed( r.value ); } )
			.map( function ( r ) { return needSlug( r.value ); } );

		picked = picked.filter( function ( slug ) {
			return offered.indexOf( slug ) > -1;
		} );
	}

	/* Build the container if PHP has not printed it. Footer hook
	   ordering is easy to get wrong and a missing div should not
	   be the difference between a working assistant and none. */
	var root = document.getElementById( 'aisle-root' );

	if ( ! root ) {

		/* Not where the merchant kept the bubble off (M8, 1.0.15). An
		   older cached page without the flag keeps the old behaviour. */
		if ( false === cfg.bubble ) {
			return;
		}

		root = document.createElement( 'div' );
		root.id = 'aisle-root';
		root.className = 'aisle-root' + ( false === cfg.phones ? ' aisle-root--no-phone' : '' );
		document.body.appendChild( root );
	}

	/* PHP prints the side class so a left-hand bubble never flashes on
	   the right (S-18). This only has to cover the case above, where
	   the container did not exist to be printed. */
	if ( 'left' === cfg.position ) {
		root.classList.add( 'aisle-root--left' );
	}

	/*
	 * Inline or bubble (S-24).
	 *
	 * The block renders the panel into the page, where there is no
	 * corner to float in and nothing to open — the panel is simply
	 * there. Read from the container rather than from cfg, because a
	 * page decides this per placement while cfg is store-wide.
	 */
	var inline = root.classList.contains( 'aisle-root--inline' );

	/*
	 * The bubble icons.
	 *
	 * The path data lives here rather than in PHP on purpose: only the
	 * chosen slug crosses from the option into the page, so no stored
	 * value ever reaches innerHTML as markup. An unrecognised slug —
	 * an option written by hand, or a setting saved by a newer version
	 * of the plugin against an older cached copy of this file — falls
	 * back to the speech bubble rather than rendering an empty button.
	 */
	var ICONS = {
		chat:    'M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z',
		bag:     'M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z M3 6h18 M16 10a4 4 0 0 1-8 0',
		cart:    'M8 21a1 1 0 1 0 0-2 1 1 0 0 0 0 2z M19 21a1 1 0 1 0 0-2 1 1 0 0 0 0 2z M2 3h3l2.7 12.4a2 2 0 0 0 2 1.6h8.7a2 2 0 0 0 2-1.6L23 7H6',
		sparkle: 'M12 3l1.9 5.1L19 10l-5.1 1.9L12 17l-1.9-5.1L5 10l5.1-1.9z M18 15l.8 2.2L21 18l-2.2.8L18 21l-.8-2.2L15 18l2.2-.8z',
		help:    'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20z M9.1 9a3 3 0 0 1 5.8 1c0 2-3 3-3 3 M12 17h.01'
	};

	function iconPath() {
		return ICONS[ cfg.icon ] || ICONS.chat;
	}

	/* ---------- helpers ---------- */

	function esc( text ) {
		return String( text === null || text === undefined ? '' : text )
			.replace( /&/g, '&amp;' )
			.replace( /</g, '&lt;' )
			.replace( />/g, '&gt;' )
			.replace( /"/g, '&quot;' );
	}

	function lines( text ) {
		return esc( text ).replace( /\n/g, '<br>' );
	}

	/* Translated strings arrive from PHP on cfg.i18n. The English
	   fallback is not decoration — a cached copy of this file running
	   against a different PHP version, in either direction, should
	   degrade to readable English rather than printing "undefined" at
	   a customer. */
	function t( key, fallback ) {
		return ( cfg.i18n && cfg.i18n[ key ] ) || fallback;
	}

	/* The REST nonce, fetched at runtime and never printed into the
	   page. See aisle/v1/token and includes/frontend.php (S-23). */
	var nonce = '';

	function token() {

		if ( nonce ) {
			return Promise.resolve( nonce );
		}

		return fetch( cfg.root + 'token', {
			credentials: 'same-origin',
			/* Belt and braces with the no-store headers the endpoint
			   sends: a cached token is the bug this replaces. */
			cache: 'no-store'
		} ).then( function ( res ) {
			return res.json();
		} ).then( function ( data ) {
			nonce = ( data && data.nonce ) || '';
			return nonce;
		} );
	}

	function request( path, method, body, key ) {

		return fetch( cfg.root + path, {
			method: method || 'GET',
			credentials: 'same-origin',
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': key
			},
			body: body ? JSON.stringify( body ) : undefined
		} );
	}

	function api( path, method, body ) {

		return token().then( function ( key ) {

			return request( path, method, body, key ).then( function ( res ) {

				/*
				 * One retry on 403, with a freshly minted nonce.
				 *
				 * The token is fetched once per page and the panel can
				 * stay open for hours, so a long conversation can
				 * outlive its own nonce. Refetching once turns what
				 * used to be a dead end — "Session expired. Please
				 * reload." — into something the customer never sees.
				 */
				if ( 403 !== res.status ) {
					return res;
				}

				nonce = '';

				return token().then( function ( fresh ) {
					return request( path, method, body, fresh );
				} );

			} ).then( function ( res ) {
				return res.json().then( function ( data ) {
					if ( ! res.ok ) {
						throw new Error( data && data.message ? data.message : t( 'wentWrong', 'Something went wrong.' ) );
					}
					return data;
				} );
			} );
		} );
	}

	/* ---------- shell ---------- */

	function shell() {

		/*
		 * Inline mode is not a dialog.
		 *
		 * role="dialog" on a panel that is part of the page, cannot be
		 * dismissed and traps nothing would be a lie told to a screen
		 * reader. It is a titled region instead, and the close button
		 * goes with the dialog it belonged to — there is nothing to
		 * close back to.
		 */
		var frame = inline
			? '<section class="aisle-panel" role="region" aria-label="' + esc( cfg.title ) + '" tabindex="-1">'
			: '<section class="aisle-panel" id="aisle-panel" role="dialog" aria-modal="true" aria-label="' + esc( cfg.title ) + '" tabindex="-1" hidden>';

		var launcher = inline ? '' :
			'<button type="button" class="aisle-bubble" aria-expanded="false" aria-controls="aisle-panel" aria-label="' + esc( t( 'openAssistant', 'Open the shopping assistant' ) ) + '">' +
				'<span class="aisle-bubble__icon">' +
					'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' +
					'<path d="' + iconPath() + '"/></svg>' +
				'</span>' +
				'<span class="aisle-bubble__pulse" aria-hidden="true"></span>' +
			'</button>' +
			'<div class="aisle-tip" aria-hidden="true">' + esc( cfg.intro ) + '</div>';

		var closer = inline ? '' :
			'<button type="button" class="aisle-icon aisle-close" title="' + esc( t( 'close', 'Close' ) ) + '" aria-label="' + esc( t( 'close', 'Close' ) ) + '">' +
				'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' +
				'<path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>' +
			'</button>';

		root.innerHTML =
			launcher +
			frame +
				'<header class="aisle-panel__head">' +
					'<span class="aisle-panel__title">' + esc( cfg.title ) + '</span>' +
					'<button type="button" class="aisle-icon aisle-reset" title="' + esc( t( 'startOver', 'Start over' ) ) + '" aria-label="' + esc( t( 'startOver', 'Start over' ) ) + '">' +
						'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' +
						'<path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/></svg>' +
					'</button>' +
					closer +
				'</header>' +
				/* "Start over" asks here when there is a list to lose
				   (D4, 1.0.15). Empty and hidden until then. */
				'<div class="aisle-confirm" role="group" aria-labelledby="aisle-confirm-text" hidden></div>' +
				/*
				 * The transcript scrolls; the list does not live in it.
				 *
				 * Crew Store #3 was that the newest assistant line sat
				 * above the fold: `.aisle-list` was inside `.aisle-body`
				 * below the transcript, and `scrollToEnd()` scrolls
				 * `.aisle-body`, so "the bottom" was the bottom of the
				 * *list*. On the first real store that hid "Nothing came
				 * up for that" four times in a row.
				 *
				 * That was fixed by putting the list first, which fixed
				 * the scroll and produced a panel you read your basket
				 * in before you read the conversation. Juan's words:
				 * *"I did not ask you to put the list at the beginning
				 * of the chat, that does not make sense."* He is right —
				 * it was the wrong fix for a real bug.
				 *
				 * The list is **state**, not transcript, so it is not in
				 * the scrolling region at all. `.aisle-body` now holds
				 * only messages, which makes "scroll to the end" mean
				 * the newest message again — the thing #3 actually
				 * asked for — and the list sits where it is acted on,
				 * directly above the replies, with its own scroll so a
				 * long basket cannot crowd out the conversation.
				 */
				'<div class="aisle-body">' +
					/* The only live region in the assistant (S-25).
					   aria-atomic="false" so a new message is read on
					   its own rather than the whole transcript being
					   re-read every turn. */
					'<div class="aisle-messages" aria-live="polite" aria-atomic="false" role="log"></div>' +
				'</div>' +
				'<div class="aisle-list"></div>' +
				'<div class="aisle-replies"></div>' +
				'<form class="aisle-input">' +
					'<input type="text" class="aisle-field" placeholder="' + esc( t( 'typeMessage', 'Type a message…' ) ) + '" autocomplete="off">' +
					'<button type="submit" class="aisle-send" aria-label="' + esc( t( 'send', 'Send' ) ) + '">' +
						'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' +
						'<path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>' +
					'</button>' +
				'</form>' +
			'</section>';
	}

	/* ---------- rendering ---------- */

	function renderMessages() {

		var box = root.querySelector( '.aisle-messages' );

		if ( ! box ) {
			return;
		}

		if ( ! state.messages || ! state.messages.length ) {
			state.messages = [];
		}

		var html = '';

		state.messages.forEach( function ( m ) {
			if ( ! m ) {
				return;
			}
			var who = ( 'user' === m.role ) ? 'me' : 'bot';
			html += '<div class="aisle-msg aisle-msg--' + who + '">' + lines( m.content ) + '</div>';
		} );

		if ( busy ) {
			/* Hidden from assistive technology (S-25). The dots live
			   inside the live region, so without this a screen reader
			   announces the spinner on every turn and then announces
			   the real reply — the customer is told twice, once
			   meaninglessly. */
			html += '<div class="aisle-msg aisle-msg--bot aisle-typing" aria-hidden="true"><span></span><span></span><span></span></div>';
		}

		box.innerHTML = html;
		scrollToEnd();
	}

	/**
	 * The scrolling container is .aisle-body, which now holds the
	 * transcript and nothing else — so its bottom is the newest
	 * message, which is what Crew Store #3 was asking for. The list
	 * is a sibling below it and scrolls independently.
	 *
	 * Setting scrollTop immediately after writing innerHTML reads a
	 * height the browser has not laid out yet, so it lands short.
	 * Two frames is enough for layout to have settled.
	 */
	function scrollToEnd() {

		var body = root.querySelector( '.aisle-body' );

		if ( ! body ) {
			return;
		}

		var jump = function () {
			body.scrollTop = body.scrollHeight;
		};

		jump();

		/* Reopening on another page rebuilds the whole history at
		   once, and product thumbnails in the list have no height
		   until they load — so a single jump lands short. Repeat
		   over the first second, and again as each image arrives. */

		[ 0, 30, 90, 200, 400, 700, 1000 ].forEach( function ( ms ) {
			window.setTimeout( jump, ms );
		} );

		var images = body.querySelectorAll( 'img' );

		for ( var i = 0; i < images.length; i++ ) {
			if ( ! images[ i ].complete ) {
				images[ i ].addEventListener( 'load', jump, { once: true } );
			}
		}
	}

	function renderReplies() {

		var box = root.querySelector( '.aisle-replies' );

		if ( ! box ) {
			return;
		}

		var replies = ( state.replies || [] ).filter( function ( r ) {
			return !! r;
		} );

		syncPicked();

		var html = '';

		/*
		 * The opening question takes a set, not one answer.
		 *
		 * *"I need the user to be able to select multiple categories in
		 * chat instead of only 1."* A shopper wants food and sun cream
		 * and a torch, and running the conversation once per category
		 * is the assistant failing at the thing it exists for.
		 *
		 * So the category replies toggle rather than send, and a
		 * Continue button — which only exists once something is picked
		 * — sends the whole set as `needs:a,b,c`. The action replies
		 * ("Describe what I need", "Something you don't stock") still
		 * send immediately: they are not part of the set, and burying
		 * them behind Continue would make them unreachable.
		 *
		 * `mode.picker` still means what it meant — more categories
		 * than fit flat (#7) — but it now puts them in a bounded,
		 * scrolling box instead of a dropdown. A `<select>` cannot
		 * express a set, and the reason for the threshold was never
		 * the control: it was that a dozen categories must not fill the
		 * panel and push the conversation off screen.
		 */
		var multi   = !! ( state.mode && state.mode.multi );
		var picking = false;

		if ( multi ) {

			var picks  = replies.filter( function ( r ) { return isNeed( r.value ); } );
			var others = replies.filter( function ( r ) { return ! isNeed( r.value ); } );

			if ( picks.length ) {

				picking = true;

				var chips = picks.map( function ( r ) {
					var on = picked.indexOf( needSlug( r.value ) ) > -1;
					return '<button type="button" class="aisle-chip aisle-chip--pick' +
						( on ? ' aisle-chip--picked' : '' ) +
						'" data-pick="' + esc( needSlug( r.value ) ) +
						'" data-label="' + esc( r.label ) +
						'" aria-pressed="' + ( on ? 'true' : 'false' ) + '">' +
						esc( r.label ) + '</button>';
				} ).join( '' );

				/* Bounded and scrolling only where there are enough to
				   need it, so a five-category store is not given a
				   scroll box with nothing to scroll. */
				html += '<div class="aisle-picker' +
					( state.mode.picker ? ' aisle-picker--scroll' : '' ) + '">' +
					'<span class="aisle-picker__label">' +
						esc( t( 'pickCategories', 'Choose one or more' ) ) + '</span>' +
					'<div class="aisle-picker__chips" role="group" aria-label="' +
						esc( t( 'pickCategories', 'Choose one or more' ) ) + '">' +
						chips +
					'</div>' +
				'</div>';
			}

			replies = others;
		}

		replies.forEach( function ( r ) {
			html += '<button type="button" class="aisle-chip" data-choice="' + esc( r.value ) + '" data-label="' + esc( r.label ) + '">' + esc( r.label ) + '</button>';
		} );

		/* Last, so it reads as the end of the question rather than one
		   more thing to consider. Absent at zero picks, because a
		   Continue that cannot continue is a dead control. */
		if ( multi && picked.length ) {
			html += '<button type="button" class="aisle-chip aisle-chip--go" data-go="1">' +
				esc( t( 'continueWith', 'Continue' ) ) +
				' (' + picked.length + ')</button>';
		}

		box.innerHTML = html;

		/*
		 * The replies strip is capped at 132px so a long set of options
		 * cannot swallow the panel. A category box plus its label plus
		 * the action chips plus Continue does not fit in that, and the
		 * first thing to fall off the bottom is Continue — the one
		 * control that ends the question.
		 *
		 * So the strip is given more room while it is holding the
		 * picker, and the picker's own chips do the scrolling. Set from
		 * here rather than with `:has()` in the stylesheet, which is
		 * newer than the browsers this has to work on.
		 */
		box.classList.toggle( 'aisle-replies--picking', picking );

		var typing = state.mode && state.mode.typing;
		var form   = root.querySelector( '.aisle-input' );
		var field  = root.querySelector( '.aisle-field' );

		if ( form ) {
			form.style.display = typing ? 'flex' : 'none';
		}

		if ( field && typing && state.mode.hint ) {
			field.placeholder = state.mode.hint;
		}

		/* A field that takes a number says so to the phone's keyboard
		   (S1, 1.0.15) — the budget question accepts a typed amount. */
		if ( field ) {
			field.setAttribute( 'inputmode', state.mode && state.mode.numeric ? 'decimal' : 'text' );
		}

		fitPicker();
	}

	/**
	 * The variation controls for one list row.
	 *
	 * Three shapes, in order of how much the product gives us to work
	 * with:
	 *
	 * 1. **Axes** — one dropdown per attribute, which is how a shirt
	 *    with colours and sizes should ask (Juan's #4). A dropdown of
	 *    every combination is unreadable the moment a product has two
	 *    attributes: four colours and five sizes is twenty rows to read
	 *    in order to change one of them.
	 * 2. **A flat list** — for a product whose variations do not divide
	 *    into attributes cleanly. This is what shipped for Crew Store
	 *    #12 and it stays as the fallback rather than being replaced,
	 *    because a product it fits is still better served by it than by
	 *    nothing.
	 * 3. **A label** — one buyable variation is not a choice, so it is
	 *    stated rather than asked (S-19).
	 *
	 * @param {Object} item A row of the list payload.
	 * @returns {string} HTML.
	 */
	function variantHtml( item ) {

		var options = item.variations || [];

		if ( options.length > 1 && item.axes && item.axes.length ) {

			var chosen = options.filter( function ( v ) { return v.selected; } )[ 0 ] || options[ 0 ];
			var at     = chosen.attributes || {};

			return '<div class="aisle-line__axes">' + item.axes.map( function ( axis ) {

				var id = 'aisle-var-' + item.product_id + '-' + axis.key.replace( /[^a-zA-Z0-9_-]/g, '' );

				return '<div class="aisle-line__axis">' +
					'<label class="aisle-line__variant-label" for="' + esc( id ) + '">' +
						esc( axis.label ) + '</label>' +
					'<select class="aisle-line__variant-select aisle-line__axis-select" id="' + esc( id ) + '" ' +
						'data-axis="' + esc( axis.key ) + '" ' +
						'aria-label="' + esc( axis.label + ': ' + item.name ) + '">' +
						axis.values.map( function ( v ) {
							return '<option value="' + esc( v.value ) + '"' +
								( at[ axis.key ] === v.value ? ' selected' : '' ) + '>' +
								esc( v.label ) + '</option>';
						} ).join( '' ) +
					'</select>' +
				'</div>';

			} ).join( '' ) + '</div>';
		}

		if ( options.length > 1 ) {

			return '<label class="aisle-line__variant-label" for="aisle-var-' + item.product_id + '">' +
				esc( t( 'chooseOption', 'Option' ) ) + '</label>' +
				'<select class="aisle-line__variant-select" id="aisle-var-' + item.product_id + '" ' +
				'aria-label="' + esc( t( 'chooseOption', 'Option' ) + ': ' + item.name ) + '">' +
				options.map( function ( v ) {
					return '<option value="' + v.variation_id + '"' +
						( v.selected ? ' selected' : '' ) + '>' +
						esc( v.label + ' — ' + v.price_html ) + '</option>';
				} ).join( '' ) +
				'</select>';
		}

		return item.variation_label
			? '<div class="aisle-line__variant">' + esc( item.variation_label ) + '</div>'
			: '';
	}

	/**
	 * The variation that best answers the combination now on screen.
	 *
	 * Not every combination exists. A shop can sell Navy in Small and
	 * Medium and Red in Large only, and a customer moving the colour
	 * dropdown to Red while Small is showing has asked for something
	 * that was never made. The honest answer is not "no such product" —
	 * they said Red, and Red exists.
	 *
	 * So the axis they just moved is **held**, and the rest are treated
	 * as preferences: the best match is the one agreeing on the most
	 * other axes, cheapest first where several tie. The server re-reads
	 * the resolved variation and sends the row back, so whatever the
	 * other dropdowns end up on is what they then show — the panel
	 * never claims a combination it did not get.
	 *
	 * @param {Object} item  List row.
	 * @param {Object} want  Axis key => value, as the selects read now.
	 * @param {string} hold  Axis the customer just changed.
	 * @returns {number} A variation id, or 0 when nothing matches.
	 */
	function resolveVariation( item, want, hold ) {

		var best  = 0;
		var score = -1;
		var price = 0;

		( item.variations || [] ).forEach( function ( v ) {

			var at = v.attributes || {};

			/* The axis they touched is not negotiable. */
			if ( hold && at[ hold ] !== want[ hold ] ) {
				return;
			}

			var agree = 0;

			Object.keys( want ).forEach( function ( key ) {
				if ( at[ key ] === want[ key ] ) {
					agree++;
				}
			} );

			if ( agree > score || ( agree === score && v.price < price ) ) {
				best  = v.variation_id;
				score = agree;
				price = v.price;
			}
		} );

		return best;
	}

	/* ---------- the list: what is in flight (1.0.15) ---------- */

	/*
	 * Every list action used to send its request and then wait, with
	 * nothing on screen changing until the server answered, and every
	 * failure was caught and thrown away. Three things followed from that
	 * on a slow host: quick taps on + were lost (each sent "the number on
	 * screen plus one", and the number had not moved yet), a pressed
	 * button looked exactly like one that had not been pressed, and a
	 * refused add looked exactly like a slow one. The state below is what
	 * lets the panel answer at once and say what happened.
	 */

	/* Quantities on screen that the server has not confirmed, by product id. */
	var wantQty = {};

	/* The pause after the last tap before a quantity is sent. */
	var QTY_WAIT = 450;

	/* WooCommerce's own ceiling, for a line whose payload carries none. */
	var QTY_MAX = 99;

	var qtyTimer  = {};
	var qtyFlight = {};

	/* Lines with a request in flight — 'add', 'remove' or 'variation'. */
	var lineBusy = {};

	/* A sentence under a line: why it could not be added, or that a change failed. */
	var lineNote = {};

	/* The Add all bar: working, and what it last has to say. */
	var barBusy = false;
	var barNote = '';
	var barTone = '';

	/* "Start over" waiting on an answer: what it will send when confirmed. */
	var confirming = null;

	/* Set while this script is the one telling WooCommerce the cart changed,
	   so its own announcement does not send it back to refresh the list. */
	var announcing = false;

	function findItem( id ) {
		return ( ( state.list && state.list.items ) || [] ).filter( function ( row ) {
			return row.product_id === id;
		} )[ 0 ] || null;
	}

	function shownQty( item ) {
		return undefined !== wantQty[ item.product_id ] ? wantQty[ item.product_id ] : item.qty;
	}

	function lineMax( item ) {
		return Math.max( 1, Math.min( QTY_MAX, parseInt( item.max, 10 ) || QTY_MAX ) );
	}

	/**
	 * The price of one, then the line (1.0.15).
	 *
	 * "$63.10" beside two pairs of socks reads as one pair costing
	 * $63.10. While a new quantity is waiting for the server the line
	 * total is left off rather than shown wrong — the server is what
	 * knows the price, and it answers within the second.
	 *
	 * @param {Object} item List row.
	 * @returns {string} HTML.
	 */
	function priceHtml( item ) {

		var qty = shownQty( item );

		if ( qty < 2 ) {
			return '<strong>' + esc( item.price_html ) + '</strong>';
		}

		var each = esc( qty + ' × ' + item.price_html );

		return undefined !== wantQty[ item.product_id ]
			? each
			: each + ' = <strong>' + esc( item.line_html ) + '</strong>';
	}

	function lineHtml( item ) {

		var id   = item.product_id;
		var qty  = shownQty( item );
		var max  = lineMax( item );
		var busy = lineBusy[ id ];
		var note = lineNote[ id ];

		return '<div class="aisle-line' +
				( busy ? ' is-busy' : '' ) +
				( undefined !== wantQty[ id ] ? ' is-pending' : '' ) +
				( note ? ' has-note' : '' ) +
				'" data-id="' + id + '"' + ( busy ? ' aria-busy="true"' : '' ) + '>' +
			/*
			 * The thumbnail is decorative, and taken out of both trees
			 * (S-25): it links to the same product as the name beside
			 * it, and a second, nameless link per row is a redundant tab
			 * stop that a screen reader announces as a bare "link".
			 */
			'<a class="aisle-line__thumb" href="' + esc( item.permalink ) + '" tabindex="-1" aria-hidden="true"><img src="' + esc( item.image ) + '" alt=""></a>' +
			'<div class="aisle-line__main">' +
				'<a class="aisle-line__name" href="' + esc( item.permalink ) + '">' + esc( item.name ) + '</a>' +
				/* Which variation, and where there is a choice, the
				   choice — next to the price, just before Add (#12, #4). */
				variantHtml( item ) +
				'<div class="aisle-line__price">' + priceHtml( item ) + '</div>' +
				( note ? '<div class="aisle-line__note">' + esc( note ) + '</div>' : '' ) +
				'<div class="aisle-line__ctrl">' +
					/*
					 * Every control names its product (S-25), so a screen
					 * reader working down the list hears which line each
					 * button belongs to.
					 *
					 * `aria-disabled` rather than `disabled` at the ends of
					 * the range and while a request runs: a disabled button
					 * cannot hold focus, so a keyboard user pressing − down
					 * to one would be thrown out of the list by the press
					 * that got them there.
					 */
					'<button type="button" class="aisle-step" data-op="dec" aria-disabled="' + ( qty <= 1 ? 'true' : 'false' ) + '" aria-label="' + esc( t( 'oneFewer', 'One fewer' ) + ': ' + item.name ) + '">−</button>' +
					/* Typed as well as stepped (1.0.15): going from 18
					   to 40 was 22 taps. */
					'<input type="number" class="aisle-qty" inputmode="numeric" min="1" max="' + max + '" step="1" value="' + qty + '" aria-label="' + esc( t( 'quantity', 'Quantity' ) + ': ' + item.name ) + '">' +
					'<button type="button" class="aisle-step" data-op="inc" aria-disabled="' + ( qty >= max ? 'true' : 'false' ) + '" aria-label="' + esc( t( 'oneMore', 'One more' ) + ': ' + item.name ) + '">+</button>' +
					( item.in_cart && undefined === wantQty[ id ]
						? '<span class="aisle-incart">' + esc( t( 'inCart', 'In cart' ) ) + '</span>'
						: '<button type="button" class="aisle-add" aria-disabled="' + ( busy ? 'true' : 'false' ) + '" aria-label="' + esc( t( 'add', 'Add' ) + ': ' + item.name ) + '">' +
							esc( 'add' === busy ? t( 'adding', 'Adding…' ) : t( 'add', 'Add' ) ) + '</button>' ) +
					'<button type="button" class="aisle-drop" aria-disabled="' + ( busy ? 'true' : 'false' ) + '" aria-label="' + esc( t( 'remove', 'Remove' ) + ': ' + item.name ) + '">×</button>' +
				'</div>' +
			'</div>' +
		'</div>';
	}

	function totalsHtml( list ) {

		var html = '<div class="aisle-totals">' +
			'<div class="aisle-total"><span>' + esc( t( 'listTotal', 'List total' ) ) + '</span><strong>' + esc( list.list_total_html ) + '</strong></div>';

		if ( list.budget_html ) {
			html += '<div class="aisle-total aisle-total--soft"><span>' +
				( list.over_budget ? esc( t( 'overBudgetBy', 'Over budget by' ) ) : esc( t( 'leftInBudget', 'Left in budget' ) ) ) +
				'</span><strong>' + esc( list.left_html ) + '</strong></div>';
		}

		/* Only once part of the list is in the cart. Before that "Still
		   to add" is the list total again under another name. */
		if ( list.remaining_qty > 0 && someInCart( list ) ) {
			html += '<div class="aisle-total aisle-total--soft"><span>' + esc( t( 'stillToAdd', 'Still to add' ) ) + '</span><strong>' + esc( list.remaining_html ) + '</strong></div>';
		}

		return html + '</div>';
	}

	function someInCart( list ) {
		return list.items.some( function ( item ) {
			return item.cart_qty > 0;
		} );
	}

	/**
	 * The one Add all control, pinned under the list (1.0.15).
	 *
	 * It replaced a button repeated under the heading, after every third
	 * product and again at the end — six copies on a fourteen-product
	 * list, one of them ever on screen, each costing 55px of a 304px
	 * window. The repeats were there so the button was never a long
	 * scroll away; pinned, it never is, and it can carry the total and
	 * say what happened, which a copy in the middle of the list could
	 * not.
	 *
	 * Four states: ready, working (says so, and cannot be pressed
	 * twice), done (the next step is the checkout) and partly done (how
	 * many could not be added; the lines themselves say why).
	 *
	 * @param {Object} list List payload.
	 * @returns {string} HTML.
	 */
	function barHtml( list ) {

		var done    = ! ( list.remaining_qty > 0 );
		var partial = ! done && someInCart( list );
		var label   = done ? t( 'inYourCart', 'In your cart' ) : ( partial ? t( 'stillToAdd', 'Still to add' ) : list.summary );
		var amount  = partial ? list.remaining_html : list.list_total_html;
		var pending = Object.keys( wantQty ).length > 0;

		var html = '<div class="aisle-bar' + ( barBusy ? ' is-busy' : '' ) + ( pending ? ' is-pending' : '' ) + '">';

		if ( barNote ) {
			html += '<p class="aisle-bar__note' + ( 'error' === barTone ? ' aisle-bar__note--error' : '' ) + '">' + esc( barNote ) + '</p>';
		}

		html += '<div class="aisle-bar__row">' +
			'<div class="aisle-bar__sum"><span>' + esc( label || '' ) + '</span><strong>' + esc( amount ) + '</strong></div>';

		if ( done ) {
			html += '<a class="aisle-addall aisle-addall--done" href="' + esc( list.done_url || list.checkout_url ) + '">' +
				esc( list.done_label || t( 'goToCheckout', 'Go to checkout' ) ) + '</a>';
		} else {
			html += '<button type="button" class="aisle-addall" aria-disabled="' + ( barBusy ? 'true' : 'false' ) + '">' +
				esc( barBusy ? t( 'addingToCart', 'Adding to cart…' ) : t( 'addAllToCart', 'Add all to cart' ) ) + '</button>';
		}

		return html + '</div></div>';
	}

	function renderList() {

		var box = root.querySelector( '.aisle-list' );

		if ( ! box ) {
			return;
		}

		var panel = root.querySelector( '.aisle-panel' );
		var list  = state.list;
		var keep  = focusKey();
		var was   = box.querySelector( '.aisle-list__scroll' );
		var top   = was ? was.scrollTop : 0;

		if ( ! list || ! list.items || ! list.items.length ) {

			box.innerHTML = state.upsell ? '<div class="aisle-list__scroll">' + upsellHtml() + '</div>' : '';

			if ( panel ) {
				panel.classList.remove( 'has-list' );
			}

			restoreFocus( keep );
			return;
		}

		/* The list is the main thing on screen once it exists, so it
		   takes the height and the transcript keeps enough for the
		   newest message (S8, 1.0.15). See `.has-list` in the CSS. */
		if ( panel ) {
			panel.classList.add( 'has-list' );
		}

		var html = '<div class="aisle-card">' +
			'<div class="aisle-card__head">' + esc( t( 'yourList', 'Your list' ) ) + '</div>' +
			'<div class="aisle-list__scroll">';

		list.items.forEach( function ( item ) {
			html += lineHtml( item );
		} );

		html += totalsHtml( list );

		if ( state.upsell ) {
			html += upsellHtml();
		}

		html += '</div>' + barHtml( list ) + '</div>';

		box.innerHTML = html;

		/* Where the customer had scrolled to, so a tap halfway down a long
		   list does not throw them back to the top of it. */
		var now = box.querySelector( '.aisle-list__scroll' );

		if ( now ) {
			now.scrollTop = top;
		}

		restoreFocus( keep );
	}

	/**
	 * Just the parts of one line a new quantity changes.
	 *
	 * In place rather than through renderList(), because re-rendering
	 * replaces the field the customer may be typing in.
	 *
	 * @param {number} id Product id.
	 * @returns {void}
	 */
	function paintQty( id ) {

		var line = root.querySelector( '.aisle-line[data-id="' + id + '"]' );
		var item = findItem( id );

		if ( ! line || ! item ) {
			renderList();
			return;
		}

		var qty   = shownQty( item );
		var field = line.querySelector( '.aisle-qty' );
		var price = line.querySelector( '.aisle-line__price' );
		var dec   = line.querySelector( '[data-op="dec"]' );
		var inc   = line.querySelector( '[data-op="inc"]' );
		var note  = line.querySelector( '.aisle-line__note' );
		var bar   = root.querySelector( '.aisle-bar' );

		if ( field && document.activeElement !== field ) {
			field.value = qty;
		}

		if ( price ) {
			price.innerHTML = priceHtml( item );
		}

		if ( dec ) {
			dec.setAttribute( 'aria-disabled', qty <= 1 ? 'true' : 'false' );
		}

		if ( inc ) {
			inc.setAttribute( 'aria-disabled', qty >= lineMax( item ) ? 'true' : 'false' );
		}

		if ( note ) {
			note.parentNode.removeChild( note );
			line.classList.remove( 'has-note' );
		}

		line.classList.toggle( 'is-pending', undefined !== wantQty[ id ] );

		if ( bar ) {
			bar.classList.toggle( 'is-pending', Object.keys( wantQty ).length > 0 );
		}
	}

	/**
	 * Change a quantity on screen now, and tell the server once the
	 * tapping stops (D1, 1.0.15).
	 *
	 * @param {number}  id  Product id.
	 * @param {number}  qty The quantity asked for.
	 * @param {boolean} now Send at once — a typed number is a decision, not a tap.
	 * @returns {void}
	 */
	function setQty( id, qty, now ) {

		var item = findItem( id );

		if ( ! item || lineBusy[ id ] ) {
			return;
		}

		qty = Math.max( 1, Math.min( lineMax( item ), parseInt( qty, 10 ) || 1 ) );

		delete lineNote[ id ];

		if ( qty === item.qty && undefined === qtyFlight[ id ] ) {
			delete wantQty[ id ];
			window.clearTimeout( qtyTimer[ id ] );
			delete qtyTimer[ id ];
		} else {
			wantQty[ id ] = qty;
			window.clearTimeout( qtyTimer[ id ] );
			qtyTimer[ id ] = window.setTimeout( function () {
				sendQty( id );
			}, now ? 0 : QTY_WAIT );
		}

		paintQty( id );
	}

	/**
	 * Send the newest quantity for one line — one request at a time per
	 * line, so an answer to an older tap can never overwrite a newer one.
	 *
	 * @param {number} id Product id.
	 * @returns {Promise}
	 */
	function sendQty( id ) {

		window.clearTimeout( qtyTimer[ id ] );
		delete qtyTimer[ id ];

		if ( undefined === wantQty[ id ] ) {
			return qtyFlight[ id ] || Promise.resolve();
		}

		if ( qtyFlight[ id ] ) {
			return qtyFlight[ id ].then( function () {
				return sendQty( id );
			} );
		}

		var qty = wantQty[ id ];

		var run = api( 'list', 'POST', { op: 'qty', product_id: id, qty: qty } ).then( function ( data ) {

			delete qtyFlight[ id ];

			if ( wantQty[ id ] === qty ) {
				delete wantQty[ id ];
			}

			if ( data && data.list ) {
				state.list = data.list;
			}

			renderList();

		}, function () {

			delete qtyFlight[ id ];

			if ( wantQty[ id ] === qty ) {
				delete wantQty[ id ];
			}

			lineNote[ id ] = t( 'qtyFailed', 'That change did not go through. Try again.' );
			renderList();
		} );

		qtyFlight[ id ] = run;

		return run;
	}

	/* Everything waiting, sent — before an add, so the cart gets the
	   number the customer last chose rather than the one before it. */
	function flushQty() {

		var ids = Object.keys( wantQty ).concat( Object.keys( qtyFlight ) );

		return Promise.all( ids.map( function ( key ) {
			return sendQty( parseInt( key, 10 ) );
		} ) );
	}

	/**
	 * Say something to a screen reader without a second live region.
	 *
	 * The messages are the panel's one live region on purpose (S-25), so
	 * the result of an add is spoken through it: a node that is not
	 * shown, appended to the log and removed again.
	 *
	 * @param {string} text What to say.
	 * @returns {void}
	 */
	function announce( text ) {

		var box = root.querySelector( '.aisle-messages' );

		if ( ! box || ! text ) {
			return;
		}

		var node = document.createElement( 'div' );

		node.className   = 'aisle-sr';
		node.textContent = text;
		box.appendChild( node );

		window.setTimeout( function () {
			if ( node.parentNode ) {
				node.parentNode.removeChild( node );
			}
		}, 8000 );
	}

	/**
	 * Tell the theme the cart changed.
	 *
	 * `wc_fragment_refresh` is what classic themes listen for. The
	 * Mini-Cart block on today's block themes listens for
	 * `wc-blocks_added_to_cart` instead, and until 1.0.15 never heard
	 * about anything the assistant added — the header kept its old count
	 * until the page was reloaded. The event is sent the way WooCommerce
	 * sends it itself (checked in 11.0.1's own blocks code): on
	 * `document.body`, bubbling, with `preserveCartData: false`, which is
	 * what makes the block fetch the cart again.
	 *
	 * @returns {void}
	 */
	function cartChanged() {

		announcing = true;

		try {
			$( document.body ).trigger( 'wc_fragment_refresh' );

			if ( 'function' === typeof window.CustomEvent ) {
				document.body.dispatchEvent( new window.CustomEvent( 'wc-blocks_added_to_cart', {
					bubbles: true,
					cancelable: true,
					detail: { preserveCartData: false }
				} ) );
			}
		} catch ( err ) {
			if ( window.console ) {
				window.console.error( '[aisle] could not tell the theme the cart changed', err );
			}
		}

		announcing = false;
	}

	/* ---------- focus across a re-render (S-25) ---------- */

	/**
	 * Which list control has focus, in terms that survive a re-render.
	 *
	 * @returns {Object|null}
	 */
	function focusKey() {

		var el = document.activeElement;

		if ( ! el || ! root.contains( el ) || ! el.closest( '.aisle-list' ) ) {
			return null;
		}

		var line = el.closest( '.aisle-line' );
		var role = null;

		if ( el.getAttribute( 'data-op' ) ) {
			role = '[data-op="' + el.getAttribute( 'data-op' ) + '"]';
		} else if ( el.classList.contains( 'aisle-qty' ) ) {
			role = '.aisle-qty';
		} else if ( el.classList.contains( 'aisle-add' ) ) {
			role = '.aisle-add';
		} else if ( el.classList.contains( 'aisle-drop' ) ) {
			role = '.aisle-drop';
		} else if ( el.classList.contains( 'aisle-addall' ) ) {
			role = '.aisle-addall';
		} else if ( el.classList.contains( 'aisle-line__name' ) ) {
			role = '.aisle-line__name';
		} else if ( el.classList.contains( 'aisle-upsell__add' ) ) {
			role = '.aisle-upsell__add';
		} else if ( el.classList.contains( 'aisle-line__variant-select' ) ) {
			role = el.getAttribute( 'data-axis' )
				? '.aisle-line__axis-select[data-axis="' + el.getAttribute( 'data-axis' ).replace( /"/g, '' ) + '"]'
				: '.aisle-line__variant-select';
		}

		if ( ! role ) {
			return null;
		}

		var ids = Array.prototype.map.call( root.querySelectorAll( '.aisle-line' ), function ( node ) {
			return node.getAttribute( 'data-id' );
		} );

		return {
			id: line ? line.getAttribute( 'data-id' ) : null,
			role: role,
			next: line ? ids[ ids.indexOf( line.getAttribute( 'data-id' ) ) + 1 ] || null : null,

			/* A number half typed into a quantity, not yet committed — a
			   reply to an earlier change must not wipe it out. */
			typed: el.classList.contains( 'aisle-qty' ) ? el.value : null
		};
	}

	/**
	 * Put focus back on the same control, or the nearest sensible one.
	 *
	 * Add turns into "In cart", which is not a control, and a removed
	 * line takes its controls with it. Either way focus would fall to
	 * <body> and a keyboard customer would be thrown out of the list by
	 * the act of using it — so it moves on: to the next line's Add, then
	 * to the bar.
	 *
	 * @param {Object|null} key From focusKey().
	 * @returns {void}
	 */
	function restoreFocus( key ) {

		if ( ! key || ( document.activeElement && root.contains( document.activeElement ) && document.activeElement !== document.body && document.activeElement.isConnected ) ) {
			return;
		}

		var find = function ( id, selector ) {
			var scope = id ? root.querySelector( '.aisle-line[data-id="' + id + '"]' ) : root.querySelector( '.aisle-list' );
			return scope ? scope.querySelector( selector ) : null;
		};

		var target = find( key.id, key.role ) ||
			( key.id ? find( key.id, '.aisle-qty' ) : null ) ||
			( key.next ? ( find( key.next, '.aisle-add' ) || find( key.next, '.aisle-line__name' ) ) : null ) ||
			root.querySelector( '.aisle-addall' ) ||
			root.querySelector( '.aisle-panel' );

		if ( ! target ) {
			return;
		}

		target.focus();

		if ( null !== key.typed && target.classList.contains( 'aisle-qty' ) && target.closest( '.aisle-line' ) && target.closest( '.aisle-line' ).getAttribute( 'data-id' ) === key.id ) {
			target.value = key.typed;
		}
	}

	function upsellHtml() {

		var u = state.upsell;

		/* A normal card with a heading (S9, 1.0.15). It was grey with a
		   dashed border, which reads as "unavailable" — the one product
		   the shop most wanted to show looked like the one it could not
		   sell. */
		return '<div class="aisle-upsell" data-id="' + u.product_id + '">' +
			'<span class="aisle-upsell__head">' + esc( t( 'alsoWorthALook', 'Also worth a look' ) ) + '</span>' +
			'<div class="aisle-upsell__row">' +
				'<img src="' + esc( u.image ) + '" alt="">' +
				'<div class="aisle-upsell__main">' +
					'<a href="' + esc( u.permalink ) + '">' + esc( u.name ) + '</a>' +
					'<span>' + esc( u.price_html ) + '</span>' +
				'</div>' +
				'<button type="button" class="aisle-upsell__add" aria-label="' + esc( t( 'addToList', 'Add to list' ) + ': ' + u.name ) + '">' + esc( t( 'add', 'Add' ) ) + '</button>' +
			'</div>' +
		'</div>';
	}

	function render() {

		/* Noted before anything is replaced, so keepFocus() below can
		   tell whether the node focus was on survived (S-25). */
		var focused = document.activeElement;

		/* Messages first, and never inside a silent catch. If this
		   throws the customer sees nothing, so any failure has to
		   be visible in the console rather than swallowed. */
		try {
			renderMessages();
		} catch ( e ) {
			if ( window.console ) {
				window.console.error( '[aisle] renderMessages failed', e );
			}
		}

		try {
			renderReplies();
		} catch ( e ) {
			if ( window.console ) {
				window.console.error( '[aisle] renderReplies failed', e );
			}
		}

		try {
			renderList();
		} catch ( e ) {
			if ( window.console ) {
				window.console.error( '[aisle] renderList failed', e );
			}
		}

		fitPicker();
		scrollToEnd();
		keepFocus( focused );
	}

	/* ---------- focus (S-25) ---------- */

	/*
	 * The floating panel is a modal and has to behave like one: focus
	 * goes in when it opens, cannot leave while it is open, and comes
	 * back to the bubble when it closes. Without the last of those, a
	 * keyboard user who closes the panel is returned to the top of the
	 * document and has to tab all the way back to where they were.
	 *
	 * Inline traps nothing, deliberately. It is part of the page, the
	 * customer can tab straight past it to the rest of the content, and
	 * trapping them inside a region they never opened would be the
	 * accessibility bug rather than the fix.
	 */

	var returnFocusTo = null;

	function focusable() {

		var panel = root.querySelector( '.aisle-panel' );

		if ( ! panel ) {
			return [];
		}

		/* Recomputed on every call rather than cached. The panel
		   replaces its own contents on every turn, so a cached list
		   goes stale the moment the customer answers anything. */
		var nodes = panel.querySelectorAll(
			'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'
		);

		return Array.prototype.filter.call( nodes, function ( node ) {
			return node.offsetWidth > 0 || node.offsetHeight > 0 || node === document.activeElement;
		} );
	}

	function trap( e ) {

		if ( 'Tab' !== e.key || inline || ! root.classList.contains( 'is-open' ) ) {
			return;
		}

		var items = focusable();

		if ( ! items.length ) {
			return;
		}

		var first = items[ 0 ];
		var last  = items[ items.length - 1 ];

		/* Focus can also be outside the panel entirely — a click on the
		   page behind it, or a render that removed the focused node.
		   Pulling it back is the whole point of a trap. */
		if ( ! root.contains( document.activeElement ) ) {
			e.preventDefault();
			first.focus();
			return;
		}

		if ( e.shiftKey && document.activeElement === first ) {
			e.preventDefault();
			last.focus();
			return;
		}

		if ( ! e.shiftKey && document.activeElement === last ) {
			e.preventDefault();
			first.focus();
		}
	}

	/*
	 * Keep focus somewhere real across a re-render.
	 *
	 * Answering a question replaces the reply chips, which destroys the
	 * chip the customer just activated. Focus then falls to <body> and
	 * the next Tab starts at the top of the page — so a keyboard
	 * customer is thrown out of the conversation by the act of taking
	 * part in it. This lands them on the next thing worth being on.
	 */
	function keepFocus( was ) {

		if ( ! was || document.contains( was ) ) {
			return;
		}

		if ( ! root.classList.contains( 'is-open' ) ) {
			return;
		}

		var panel = root.querySelector( '.aisle-panel' );
		var form  = root.querySelector( '.aisle-input' );

		/*
		 * The text field is only a candidate when its form is actually
		 * showing.
		 *
		 * The state machine hides the whole `.aisle-input` form whenever
		 * the current step takes chips rather than free text, and it
		 * does that by setting `display: none` on the FORM — not on the
		 * field. Testing the field's own style therefore said "visible"
		 * about something inside a hidden parent, and
		 * `HTMLElement.focus()` on a hidden element does nothing at all,
		 * silently: focus stayed on <body>, which is the exact failure
		 * this function exists to prevent.
		 */
		var typable = form && 'none' !== form.style.display;
		var next    = root.querySelector( '.aisle-chip' )
			|| ( typable ? root.querySelector( '.aisle-field' ) : null )
			|| panel;

		if ( ! next ) {
			return;
		}

		next.focus();

		/* Belt and braces: anything that turns out not to be focusable
		   leaves focus on <body>, so fall back to the panel, which
		   carries tabindex="-1" precisely so it always can be. */
		if ( document.activeElement !== next && panel ) {
			panel.focus();
		}
	}

	/* ---------- actions ---------- */

	function open() {

		/* Remembered before anything moves, so close() can put it back
		   (S-25). Usually the bubble; not always — a theme could open
		   the panel from a menu link. */
		if ( ! inline ) {
			returnFocusTo = document.activeElement;
		}

		root.querySelector( '.aisle-panel' ).hidden = false;
		root.classList.add( 'is-open' );

		var bubble = root.querySelector( '.aisle-bubble' );

		if ( bubble ) {
			bubble.setAttribute( 'aria-expanded', 'true' );
		}

		/* Focus the panel itself rather than the first control, so a
		   screen reader reads the dialog's own label before its
		   contents. tabindex="-1" makes that possible without putting
		   the panel in the tab order. */
		if ( ! inline ) {
			root.querySelector( '.aisle-panel' ).focus();
		}

		/* No tooltip exists inline. Querying it unconditionally threw
		   here, which killed open() before it ever fetched state — so
		   the inline panel rendered its furniture and then sat empty
		   forever, with one console error to explain it. */
		var tip = root.querySelector( '.aisle-tip' );

		if ( tip ) {
			tip.style.display = 'none';
		}

		if ( loaded ) {
			refreshList();
			scrollToEnd();
			return;
		}

		busy = true;
		render();

		api( 'state' ).then( function ( data ) {
			loaded         = true;
			busy           = false;
			state.messages = data.messages || [];
			state.replies  = data.replies || [];
			state.mode     = data.mode || {};
			state.list     = data.list || null;
			render();
			/* Opening on a new page rebuilds the whole history, so
			   land on the newest turn rather than the greeting. */
			scrollToEnd();
		} ).catch( function ( err ) {
			busy = false;
			state.messages.push( { role: 'assistant', content: err.message } );
			render();
		} );
	}

	function close() {

		if ( inline ) {
			return;
		}

		root.querySelector( '.aisle-panel' ).hidden = true;
		root.classList.remove( 'is-open' );

		var bubble = root.querySelector( '.aisle-bubble' );

		if ( bubble ) {
			bubble.setAttribute( 'aria-expanded', 'false' );
		}

		/*
		 * Back where they came from.
		 *
		 * Without this, closing drops focus onto <body> and the next
		 * Tab starts at the top of the document — so a keyboard
		 * customer who glances at the assistant and closes it has to
		 * traverse the entire page again to get back to what they were
		 * reading.
		 */
		var back = returnFocusTo && document.contains( returnFocusTo ) ? returnFocusTo : bubble;

		returnFocusTo = null;

		if ( back ) {
			back.focus();
		}
	}

	function send( text, choice, label ) {

		if ( busy ) {
			return;
		}

		state.messages.push( { role: 'user', content: label || text || choice } );
		state.replies = [];
		state.upsell  = null;
		busy          = true;

		/* Any question that is sent ends the one being answered, so a
		   half-made set of categories is stale whatever was sent —
		   Continue, "Describe what I need", or Start over. Clearing it
		   here rather than at the Continue button is what stops a set
		   toggled and then abandoned coming back pre-ticked in the next
		   conversation. */
		picked = [];

		render();

		api( 'message', 'POST', { message: text || '', choice: choice || '', label: label || '' } )
			.then( function ( data ) {

				busy = false;

				if ( data && data.reply ) {
					state.messages.push( { role: 'assistant', content: data.reply } );
				}

				state.replies = ( data && data.replies ) ? data.replies : [];
				state.mode    = ( data && data.mode ) ? data.mode : {};
				state.upsell  = ( data && data.upsell ) ? data.upsell : null;

				/* Only replace the list when the server actually
				   sent one. Overwriting it with undefined was what
				   made the whole panel go blank. */
				if ( data && data.list ) {
					state.list = data.list;
				}

				render();
			} )
			.catch( function ( err ) {
				busy = false;
				state.messages.push( { role: 'assistant', content: err.message } );
				render();
			} );
	}

	function listOp( op, productId, qty, variationId ) {

		if ( lineBusy[ productId ] ) {
			return;
		}

		var body = { op: op, product_id: productId, qty: qty };

		if ( variationId ) {
			body.variation_id = variationId;
		}

		/* A removed line must not have a quantity sent for it afterwards. */
		if ( 'remove' === op ) {
			window.clearTimeout( qtyTimer[ productId ] );
			delete qtyTimer[ productId ];
			delete wantQty[ productId ];
		}

		if ( findItem( productId ) ) {
			lineBusy[ productId ] = op;
			delete lineNote[ productId ];
			renderList();
		}

		var wait = 'remove' === op ? Promise.resolve() : flushQty();

		wait.then( function () {
			return api( 'list', 'POST', body );
		} ).then( function ( data ) {

			delete lineBusy[ productId ];

			if ( 'remove' === op ) {
				delete lineNote[ productId ];
			}

			if ( data && data.list ) {
				state.list = data.list;
			}

			renderList();

		} ).catch( function () {

			delete lineBusy[ productId ];

			var said = 'remove' === op
				? t( 'removeFailed', 'That did not come off your list. Try again.' )
				: t( 'listFailed', 'Your list did not change. Try again.' );

			if ( findItem( productId ) ) {
				lineNote[ productId ] = said;
			} else {
				barNote = said;
				barTone = 'error';
			}

			renderList();
			announce( said );
		} );
	}

	function cartOp( op, productId ) {

		var all = 'add_all' === op;

		if ( all ? barBusy : lineBusy[ productId ] ) {
			return;
		}

		if ( all ) {
			barBusy  = true;
			barNote  = '';
			barTone  = '';
			lineNote = {};
		} else {
			lineBusy[ productId ] = 'add';
			delete lineNote[ productId ];
		}

		renderList();

		flushQty().then( function () {
			return api( 'cart', 'POST', { op: op, product_id: productId } );
		} ).then( function ( data ) {

			if ( all ) {
				barBusy = false;
			} else {
				delete lineBusy[ productId ];
			}

			if ( data && data.list ) {
				state.list = data.list;
			}

			var missed = ( data && data.not_added ) || [];

			missed.forEach( function ( row ) {
				lineNote[ row.product_id ] = row.message;
			} );

			if ( all ) {
				barNote = missed.length ? ( data.summary || '' ) : '';
				barTone = missed.length ? 'error' : '';
			}

			renderList();
			cartChanged();

			if ( missed.length ) {
				announce( all ? data.summary : missed[ 0 ].message );
			} else if ( state.list && ! ( state.list.remaining_qty > 0 ) ) {
				announce( t( 'allInCart', 'Everything on your list is in your cart.' ) );
			} else {
				announce( t( 'addedToCart', 'Added to your cart.' ) );
			}

		} ).catch( function () {

			var said = t( 'cartFailed', 'Nothing was added — the shop did not answer. Check your connection and try again.' );

			if ( all ) {
				barBusy = false;
				barNote = said;
				barTone = 'error';
			} else {
				delete lineBusy[ productId ];
				lineNote[ productId ] = said;
			}

			renderList();
			announce( said );
		} );
	}

	function refreshList() {

		if ( ! loaded ) {
			return;
		}

		api( 'state' ).then( function ( data ) {
			state.list = data.list;
			renderList();
			scrollToEnd();
		} ).catch( function () {} );
	}

	/* Everything the list was doing, forgotten — for a new conversation. */
	function forgetList() {

		Object.keys( qtyTimer ).forEach( function ( key ) {
			window.clearTimeout( qtyTimer[ key ] );
		} );

		wantQty   = {};
		qtyTimer  = {};
		qtyFlight = {};
		lineBusy  = {};
		lineNote  = {};
		barBusy   = false;
		barNote   = '';
		barTone   = '';
	}

	function reset() {

		forgetList();
		busy = true;
		render();

		api( 'reset', 'POST', {} ).then( function ( data ) {
			busy           = false;
			state.messages = data.messages || [];
			state.replies  = data.replies || [];
			state.mode     = data.mode || {};
			state.list     = data.list || null;
			state.upsell   = null;
			render();
		} ).catch( function () {
			busy = false;
			render();
		} );
	}

	/**
	 * "Start over", asked first when there is a list to lose (D4, 1.0.15).
	 *
	 * Both ways of starting over — the icon beside the close button and
	 * the reply under the list — used to discard the list on one tap,
	 * and the icon is 32px wide, next to ✕. Products already in the cart
	 * were never at risk; everything else was gone with no way back. So
	 * a list with anything on it asks, with the answer that keeps it
	 * focused first.
	 *
	 * @param {string} choice '' for the header icon, or the reply value.
	 * @param {string} label  The reply's label, for the transcript.
	 * @returns {void}
	 */
	function askReset( choice, label ) {

		var list = state.list;

		if ( ! list || ! list.items || ! list.items.length ) {
			startOver( choice, label );
			return;
		}

		confirming = { choice: choice, label: label };
		renderConfirm();
	}

	function startOver( choice, label ) {

		confirming = null;
		renderConfirm();

		if ( choice ) {
			forgetList();
			send( '', choice, label );
			return;
		}

		reset();
	}

	function cancelReset() {

		var was = confirming;

		confirming = null;
		renderConfirm();

		/* Back to whichever control asked. */
		var back = was && was.choice
			? root.querySelector( '.aisle-chip[data-choice="' + was.choice + '"]' )
			: root.querySelector( '.aisle-reset' );

		if ( back ) {
			back.focus();
		}
	}

	function renderConfirm() {

		var box = root.querySelector( '.aisle-confirm' );

		if ( ! box ) {
			return;
		}

		if ( ! confirming ) {
			box.hidden    = true;
			box.innerHTML = '';
			return;
		}

		box.innerHTML =
			'<p class="aisle-confirm__text" id="aisle-confirm-text">' +
				esc( ( state.list && state.list.clear_question ) || t( 'clearListQuestion', 'Clear your list? Anything already in your cart stays there.' ) ) +
			'</p>' +
			'<div class="aisle-confirm__actions">' +
				'<button type="button" class="aisle-confirm__no">' + esc( t( 'keepList', 'Keep my list' ) ) + '</button>' +
				'<button type="button" class="aisle-confirm__yes">' + esc( t( 'clearList', 'Clear the list' ) ) + '</button>' +
			'</div>';

		box.hidden = false;
		box.querySelector( '.aisle-confirm__no' ).focus();
	}

	/**
	 * Let the opening categories use the room the panel has (S6, 1.0.15).
	 *
	 * The category box was capped at 108px everywhere. On a phone that
	 * left eight categories in a strip with the third row cut off while
	 * most of the panel above stood empty. Until there is a list the
	 * only other thing on screen is the greeting, so the box takes what
	 * the greeting does not need. Once a list exists, the list needs the
	 * room and the cap returns.
	 *
	 * @returns {void}
	 */
	function fitPicker() {

		var panel = root.querySelector( '.aisle-panel' );
		var box   = root.querySelector( '.aisle-replies' );
		var chips = box ? box.querySelector( '.aisle-picker--scroll .aisle-picker__chips' ) : null;

		if ( ! panel || ! box ) {
			return;
		}

		box.style.maxHeight = '';

		if ( ! chips ) {
			return;
		}

		chips.style.maxHeight = '';

		if ( panel.classList.contains( 'has-list' ) || panel.hidden ) {
			return;
		}

		var head  = root.querySelector( '.aisle-panel__head' );
		var form  = root.querySelector( '.aisle-input' );
		var rest  = box.offsetHeight - chips.offsetHeight;
		var spare = panel.clientHeight -
			( head ? head.offsetHeight : 0 ) -
			( form && 'none' !== form.style.display ? form.offsetHeight : 0 ) -
			140 - rest;

		if ( spare > 108 ) {
			box.style.maxHeight   = 'none';
			chips.style.maxHeight = spare + 'px';
		}
	}

	/* ---------- events ---------- */

	/**
	 * A typed quantity, kept within what the line can hold.
	 *
	 * @param {HTMLInputElement} field The quantity field.
	 * @returns {void}
	 */
	function commitTyped( field ) {

		var row = field.closest( '.aisle-line' );

		if ( ! row ) {
			return;
		}

		var id = parseInt( row.getAttribute( 'data-id' ), 10 );

		setQty( id, field.value, true );

		var item = findItem( id );

		if ( item ) {
			field.value = shownQty( item );
		}
	}

	function bind() {

		root.addEventListener( 'click', function ( e ) {

			var t = e.target;

			if ( t.closest( '.aisle-bubble' ) ) {
				root.classList.contains( 'is-open' ) ? close() : open();
				return;
			}

			if ( t.closest( '.aisle-close' ) ) {
				close();
				return;
			}

			if ( t.closest( '.aisle-reset' ) ) {
				askReset( '', '' );
				return;
			}

			if ( t.closest( '.aisle-confirm__yes' ) && confirming ) {
				var panelNow = root.querySelector( '.aisle-panel' );
				if ( panelNow ) {
					panelNow.focus();
				}
				startOver( confirming.choice, confirming.label );
				return;
			}

			if ( t.closest( '.aisle-confirm__no' ) ) {
				cancelReset();
				return;
			}

			var chip = t.closest( '.aisle-chip' );

			if ( chip ) {

				/* A category toggles and stays in the panel. Nothing is
				   sent, nothing is logged, and the customer can change
				   their mind as many times as they like before they
				   commit to the set. */
				var pick = chip.getAttribute( 'data-pick' );

				if ( pick ) {

					var at = picked.indexOf( pick );

					if ( at > -1 ) {
						picked.splice( at, 1 );
					} else {
						picked.push( pick );
					}

					renderReplies();
					focusPick( pick );
					return;
				}

				/* Continue: the whole set, in the order it was chosen,
				   as one answer. The label is what goes in the
				   transcript, so it reads back as the customer's own
				   sentence rather than as a list of slugs. */
				if ( chip.getAttribute( 'data-go' ) ) {

					if ( ! picked.length ) {
						return;
					}

					send( '', 'needs:' + picked.join( ',' ), pickedLabels().join( ', ' ) );
					return;
				}

				/* The reply under the list starts over too, and asks
				   the same question the header icon does. */
				if ( 'restart' === chip.getAttribute( 'data-choice' ) ) {
					askReset( 'restart', chip.getAttribute( 'data-label' ) );
					return;
				}

				send( '', chip.getAttribute( 'data-choice' ), chip.getAttribute( 'data-label' ) );
				return;
			}

			var line = t.closest( '.aisle-line' );

			if ( line ) {

				var id   = parseInt( line.getAttribute( 'data-id' ), 10 );
				var item = findItem( id );
				var step = t.closest( '.aisle-step' );

				/* From what is on screen, which already counts the taps
				   the server has not answered yet (D1). */
				if ( step ) {
					if ( item && 'true' !== step.getAttribute( 'aria-disabled' ) ) {
						setQty( id, shownQty( item ) + ( 'inc' === step.getAttribute( 'data-op' ) ? 1 : -1 ) );
					}
					return;
				}

				if ( t.closest( '.aisle-drop' ) ) {
					listOp( 'remove', id, 0 );
					return;
				}

				if ( t.closest( '.aisle-add' ) ) {
					cartOp( 'add_one', id );
					return;
				}
			}

			if ( t.closest( '.aisle-addall' ) && ! t.closest( '.aisle-addall--done' ) ) {
				cartOp( 'add_all', 0 );
				return;
			}

			var up = t.closest( '.aisle-upsell' );

			if ( up && t.closest( '.aisle-upsell__add' ) ) {
				listOp( 'add', parseInt( up.getAttribute( 'data-id' ), 10 ), 1 );
				state.upsell = null;
				return;
			}
		} );

		/*
		 * Changing a variation (Crew Store #12).
		 *
		 * `change` rather than `click`, so it works from the keyboard
		 * and from a mobile picker as well as from a mouse — a select
		 * driven by arrow keys never fires a click on the option (S-25).
		 */
		root.addEventListener( 'change', function ( e ) {

			/* A typed quantity (S5, 1.0.15), committed on Enter or on
			   leaving the field — sent at once, since a typed number is a
			   decision rather than one tap of several. */
			var typed = e.target.closest ? e.target.closest( '.aisle-qty' ) : null;

			if ( typed ) {
				commitTyped( typed );
				return;
			}

			var select = e.target.closest ? e.target.closest( '.aisle-line__variant-select' ) : null;

			if ( ! select ) {
				return;
			}

			var line = select.closest( '.aisle-line' );

			if ( ! line ) {
				return;
			}

			var productId = parseInt( line.getAttribute( 'data-id' ), 10 );

			/*
			 * The flat picker's value IS a variation id. The per-axis
			 * selects hold attribute values, so the combination has to
			 * be read off every dropdown on the row and resolved before
			 * anything is sent — changing the size must not discard the
			 * colour sitting in the select beside it.
			 */
			var axis = select.getAttribute( 'data-axis' );

			if ( ! axis ) {
				listOp( 'variation', productId, 0, parseInt( select.value, 10 ) );
				return;
			}

			var item = ( state.list && state.list.items || [] ).filter( function ( row ) {
				return row.product_id === productId;
			} )[ 0 ];

			if ( ! item ) {
				return;
			}

			var want = {};

			Array.prototype.forEach.call(
				line.querySelectorAll( '.aisle-line__axis-select' ),
				function ( node ) {
					want[ node.getAttribute( 'data-axis' ) ] = node.value;
				}
			);

			var resolved = resolveVariation( item, want, axis );

			if ( resolved ) {
				listOp( 'variation', productId, 0, resolved );
			}
		} );

		root.querySelector( '.aisle-input' ).addEventListener( 'submit', function ( e ) {

			e.preventDefault();

			var field = root.querySelector( '.aisle-field' );
			var value = field.value.trim();

			if ( ! value ) {
				return;
			}

			field.value = '';
			send( value, '', '' );
		} );

		/* Something added from a product page shows as in-cart
		   here without the customer doing anything. */
		$( document.body ).on( 'added_to_cart removed_from_cart updated_cart_totals', function () {
			if ( root.classList.contains( 'is-open' ) ) {
				refreshList();
			}
		} );

		/* Enter in a quantity field commits it, the way it would in a form. */
		root.addEventListener( 'keydown', function ( e ) {

			var typed = 'Enter' === e.key && e.target.closest ? e.target.closest( '.aisle-qty' ) : null;

			if ( typed ) {
				e.preventDefault();
				commitTyped( typed );
			}
		} );

		/* Something added through the Mini-Cart block or a block-theme
		   product button shows here as well — the block counterpart of
		   the jQuery events above. Not this script's own announcement,
		   which would only fetch back what it already has. */
		[ 'wc-blocks_added_to_cart', 'wc-blocks_removed_from_cart' ].forEach( function ( name ) {
			document.body.addEventListener( name, function () {
				if ( ! announcing && root.classList.contains( 'is-open' ) ) {
					refreshList();
				}
			} );
		} );

		var resized = 0;

		window.addEventListener( 'resize', function () {
			window.clearTimeout( resized );
			resized = window.setTimeout( fitPicker, 150 );
		} );

		document.addEventListener( 'keydown', function ( e ) {

			/* Escape answers the open question before it closes anything. */
			if ( 'Escape' === e.key && confirming ) {
				e.preventDefault();
				cancelReset();
				return;
			}

			if ( 'Escape' === e.key && root.classList.contains( 'is-open' ) ) {
				close();
				return;
			}

			/* The trap is bound at document level rather than on the
			   panel, because Tab from the last control inside it would
			   otherwise have already left before any panel handler ran. */
			trap( e );
		} );
	}

	/* A single nudge, and only once per browser session. Inline has no
	   bubble to nudge anybody towards. */
	function nudge() {

		if ( inline ) {
			return;
		}

		try {
			if ( window.sessionStorage.getItem( 'aisle_tip' ) ) {
				return;
			}
			window.setTimeout( function () {
				var tip = root.querySelector( '.aisle-tip' );
				if ( tip && ! root.classList.contains( 'is-open' ) ) {
					tip.classList.add( 'is-on' );
					window.sessionStorage.setItem( 'aisle_tip', '1' );
					window.setTimeout( function () {
						tip.classList.remove( 'is-on' );
					}, 6000 );
				}
			}, 4000 );
		} catch ( err ) {}
	}

	function boot() {

		shell();
		bind();
		nudge();

		/*
		 * Inline loads immediately.
		 *
		 * The bubble deliberately costs nothing until somebody opens it
		 * — an assistant nobody opens makes no request. A block is
		 * different: the merchant placed it on the page precisely so it
		 * would be there, and an empty panel waiting for a click that
		 * has nowhere to land is not a saving.
		 */
		if ( inline ) {
			open();
		}
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}

} )( jQuery );
