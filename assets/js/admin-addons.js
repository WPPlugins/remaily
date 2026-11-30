/* ========================================
 * Contact Form → Add-ons (Addons\Addons): the filters and search of the cards, and each add-on's window, opened
 * by its Settings button or by #slug in the address (a link from the form editor, the page after a save)
 * ======================================== */

( function () {
	var config = window.remailyAddons || {};
	// What the visitor had picked, kept when the page is read again after an activation
	var view = { filter: 'all', category: '', words: '' };

	function open( slug ) {
		var dialog = document.getElementById( 'remaily-addon-' + slug );

		if ( dialog && ! dialog.open ) {
			dialog.showModal();
			history.replaceState( null, '', '#' + slug );
		}
	}

	// A window's note under its head: what the last action said
	function note( dialog, type, text ) {
		var el = dialog.querySelector( ':scope > .vlt-settings-page__note' );

		if ( ! el ) {
			el = document.createElement( 'p' );
			dialog.querySelector( '.remaily-addon-window__head' ).after( el );
		}

		el.className = 'vlt-settings-page__note is-' + type;
		el.setAttribute( 'role', 'status' );
		el.textContent = text;
	}

	function json( response ) {
		return response.json().then( function ( body ) {
			if ( ! response.ok ) {
				throw new Error( body && body.message ? body.message : config.error );
			}

			return body;
		} );
	}

	function init( root ) {
		var groups = Array.prototype.slice.call( root.querySelectorAll( '[data-remaily-group]' ) );
		var filters = Array.prototype.slice.call( root.querySelectorAll( '[data-remaily-filter]' ) );
		var categories = Array.prototype.slice.call( root.querySelectorAll( '[data-remaily-category-filter]' ) );
		var search = root.querySelector( '[data-remaily-search]' );
		var empty = root.querySelector( '[data-remaily-empty]' );

		function apply() {
			var words = search ? search.value.trim().toLowerCase() : '';
			var shown = 0;

			view.words = search ? search.value : '';

			groups.forEach( function ( group ) {
				var inGroup = 0;

				group.querySelectorAll( '[data-remaily-card]' ).forEach( function ( card ) {
					var show = ( 'all' === view.filter || group.dataset.remailyGroup === view.filter || ( 'free' === view.filter && '1' === card.dataset.remailyFree ) ) && ( ! view.category || card.dataset.remailyCategory === view.category ) && ( ! words || -1 < card.dataset.remailyFind.indexOf( words ) );

					card.hidden = ! show;
					inGroup += show ? 1 : 0;
				} );

				group.hidden = ! inGroup;
				shown += inGroup;
			} );

			if ( empty ) {
				empty.hidden = 0 < shown;

				// A search that finds nothing, or a filter with nothing in it
				empty.querySelectorAll( '[data-for]' ).forEach( function ( part ) {
					part.hidden = part.dataset.for !== ( words ? 'search' : view.category ? 'category' : 'none' );
				} );

				empty.querySelectorAll( '[data-text]' ).forEach( function ( text ) {
					text.textContent = text.dataset.text.replace( '%s', search.value.trim() );
				} );
			}
		}

		function press() {
			filters.forEach( function ( button ) {
				button.setAttribute( 'aria-pressed', button.dataset.remailyFilter === view.filter ? 'true' : 'false' );
			} );

			categories.forEach( function ( button ) {
				button.setAttribute( 'aria-pressed', view.category && button.dataset.remailyCategoryFilter === view.category ? 'true' : 'false' );
			} );
		}

		filters.forEach( function ( button ) {
			button.addEventListener( 'click', function () {
				view.filter = button.dataset.remailyFilter;
				press();
				apply();
			} );
		} );

		// A second click on a category lets go of it
		categories.forEach( function ( button ) {
			button.addEventListener( 'click', function () {
				view.category = view.category === button.dataset.remailyCategoryFilter ? '' : button.dataset.remailyCategoryFilter;
				press();
				apply();
			} );
		} );

		if ( search ) {
			search.value = view.words;
			search.addEventListener( 'input', apply );
		}

		root.querySelectorAll( '[data-remaily-open]' ).forEach( function ( button ) {
			button.addEventListener( 'click', function () {
				open( button.dataset.remailyOpen );
			} );
		} );

		root.querySelectorAll( '.remaily-addon-window' ).forEach( function ( dialog ) {
			dialog.addEventListener( 'close', function () {
				history.replaceState( null, '', location.pathname + location.search );
			} );

			// A click on the backdrop closes it
			dialog.addEventListener( 'click', function ( e ) {
				if ( e.target === dialog ) {
					dialog.close();
				}
			} );
		} );

		// On/off saved through REST: the window stays open, its card shows the new state
		root.querySelectorAll( '[data-remaily-save]' ).forEach( function ( form ) {
			form.addEventListener( 'submit', function ( e ) {
				var slug = form.dataset.remailySave;
				var dialog = form.closest( 'dialog' );
				var button = form.querySelector( '[type="submit"]' );
				var box = form.querySelector( 'input[type="checkbox"][name="enabled"]' );

				if ( ! config.rest || ! window.fetch ) {
					return;
				}

				e.preventDefault();
				button.disabled = true;

				fetch( config.rest + slug, {
					method: 'POST',
					credentials: 'same-origin',
					headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': config.nonce },
					body: JSON.stringify( { enabled: !! ( box && box.checked ) } ),
				} )
					.then( json )
					.then( function ( body ) {
						var state = root.querySelector( '[data-remaily-card="' + slug + '"] [data-remaily-state]' );

						note( dialog, 'success', body.message );

						if ( state ) {
							state.className = 'remaily-addon__state is-' + body.tone;
							state.textContent = body.state;
						}
					} )
					.catch( function ( error ) {
						note( dialog, 'danger', error.message || config.error );
					} )
					.finally( function () {
						button.disabled = false;
					} );
			} );
		} );

		press();
		apply();
	}

	// "/" jumps to the search, as on most sites
	document.addEventListener( 'keydown', function ( e ) {
		var tag = e.target.tagName;
		var search = document.querySelector( '[data-remaily-search]' );

		if ( search && '/' === e.key && ! /^(INPUT|TEXTAREA|SELECT)$/.test( tag ) && ! e.target.isContentEditable && ! document.querySelector( 'dialog[open]' ) ) {
			e.preventDefault();
			search.focus();
		}
	} );

	init( document.querySelector( '[data-remaily-addons-page]' ) || document );

	if ( location.hash ) {
		open( location.hash.slice( 1 ).replace( /[^a-z0-9_-]/g, '' ) );
	}
} )();
