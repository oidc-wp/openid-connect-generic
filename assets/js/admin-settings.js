/**
 * Settings page tabs and login button preview.
 *
 * Without this script every section shows on one page, as before.
 */
( function () {
	var wrap = document.querySelector( '.oidc-settings' );
	if ( ! wrap ) {
		return;
	}

	// Lets admins check a secret they're entering. A saved one is never in the field, so the button only shows once
	// there is something to reveal. Without this script it stays hidden.
	wrap.querySelectorAll( '.oidc-secret-toggle' ).forEach( function ( button ) {
		var input = document.getElementById( button.getAttribute( 'aria-controls' ) );
		var icon = button.querySelector( '.dashicons' );
		if ( ! input ) {
			return;
		}

		function setRevealed( reveal ) {
			input.type = reveal ? 'text' : 'password';
			button.setAttribute( 'aria-pressed', reveal ? 'true' : 'false' );
			button.setAttribute( 'aria-label', button.getAttribute( reveal ? 'data-label-hide' : 'data-label-show' ) );
			icon.classList.toggle( 'dashicons-visibility', ! reveal );
			icon.classList.toggle( 'dashicons-hidden', reveal );
		}

		function update() {
			button.hidden = input.value === '';
			if ( button.hidden ) {
				setRevealed( false );
			}
		}

		button.addEventListener( 'click', function () {
			setRevealed( input.type === 'password' );
		} );
		input.addEventListener( 'input', update );
		update();
	} );

	// Copy buttons copy the address beside them. Without this script they stay hidden.
	wrap.querySelectorAll( '.oidc-copy-button' ).forEach( function ( button ) {
		var input = document.getElementById( button.getAttribute( 'aria-controls' ) );
		var icon = button.querySelector( '.dashicons' );
		var label = button.getAttribute( 'aria-label' );
		var timer;
		if ( ! input ) {
			return;
		}
		button.hidden = false;

		function copied() {
			button.classList.add( 'is-copied' );
			button.setAttribute( 'aria-label', button.getAttribute( 'data-label-copied' ) );
			icon.classList.replace( 'dashicons-admin-page', 'dashicons-yes' );
			clearTimeout( timer );
			timer = setTimeout( function () {
				button.classList.remove( 'is-copied' );
				button.setAttribute( 'aria-label', label );
				icon.classList.replace( 'dashicons-yes', 'dashicons-admin-page' );
			}, 2000 );
		}

		// Without the Clipboard API (pages not served over HTTPS), select the text and copy it.
		function copyBySelecting() {
			input.focus();
			input.select();
			if ( document.execCommand( 'copy' ) ) {
				copied();
			}
		}

		button.addEventListener( 'click', function () {
			if ( navigator.clipboard && window.isSecureContext ) {
				navigator.clipboard.writeText( input.value ).then( copied, copyBySelecting );
			} else {
				copyBySelecting();
			}
		} );
	} );

	var tabLinks = wrap.querySelectorAll( '[data-oidc-tab]' );
	var panels = wrap.querySelectorAll( '[data-oidc-tab-panel]' );
	var currentTab = '';

	function showTab( tab ) {
		currentTab = tab;
		tabLinks.forEach( function ( link ) {
			var active = link.getAttribute( 'data-oidc-tab' ) === tab;
			link.classList.toggle( 'nav-tab-active', active );
			if ( active ) {
				link.setAttribute( 'aria-current', 'page' );
			} else {
				link.removeAttribute( 'aria-current' );
			}
		} );
		panels.forEach( function ( panel ) {
			panel.hidden = panel.getAttribute( 'data-oidc-tab-panel' ) !== tab;
		} );
	}

	function tabFromHash() {
		var tab = window.location.hash.slice( 1 );
		return tab && wrap.querySelector( '[data-oidc-tab="' + CSS.escape( tab ) + '"]' ) ? tab : null;
	}

	showTab( tabFromHash() || tabLinks[ 0 ].getAttribute( 'data-oidc-tab' ) );

	// Links to other anchors on the page, such as "Skip to main content", keep the current tab.
	window.addEventListener( 'hashchange', function () {
		var tab = tabFromHash();
		if ( tab ) {
			showTab( tab );
		}
	} );

	tabLinks.forEach( function ( link ) {
		link.addEventListener( 'click', function ( event ) {
			event.preventDefault();
			showTab( link.getAttribute( 'data-oidc-tab' ) );
			history.replaceState( null, '', '#' + currentTab );
		} );
	} );

	// A field on a hidden tab that fails validation blocks saving, and the browser can't point at it.
	// Show its tab first. The browser reports the first invalid field, so only switch for that one.
	var switchedForInvalid = false;
	wrap.addEventListener( 'invalid', function ( event ) {
		var panel = event.target.closest( '[data-oidc-tab-panel]' );
		if ( switchedForInvalid || ! panel ) {
			return;
		}
		switchedForInvalid = true;
		setTimeout( function () {
			switchedForInvalid = false;
		} );
		if ( panel.hidden ) {
			showTab( panel.getAttribute( 'data-oidc-tab-panel' ) );
			history.replaceState( null, '', '#' + currentTab );
		}
	}, true );

	// Come back to the same tab after saving: the redirect after a form post keeps the URL's #tab.
	wrap.querySelectorAll( 'form' ).forEach( function ( form ) {
		form.addEventListener( 'submit', function () {
			// The settings form has a field named "action", so form.action isn't the URL.
			var action = form.getAttribute( 'action' ) || '';
			form.setAttribute( 'action', action.split( '#' )[ 0 ] + '#' + currentTab );
		} );
	} );

	var preview = wrap.querySelector( '.oidc-login-preview' );
	if ( ! preview ) {
		return;
	}

	var urls = JSON.parse( preview.getAttribute( 'data-oidc-preview-urls' ) );
	var notes = JSON.parse( preview.getAttribute( 'data-oidc-preview-notes' ) );
	var settingsVar = preview.getAttribute( 'data-oidc-preview-settings-var' );
	var frame = preview.querySelector( 'iframe' );
	var note = preview.querySelector( '.oidc-login-preview-note' );
	var autoCover = preview.querySelector( '.oidc-login-preview-auto' );
	var viewButtons = preview.querySelectorAll( '[data-oidc-preview-view]' );
	var fields = [ 'login_type', 'login_button_text', 'login_button_icon', 'woocommerce_login' ];
	// The setting each view's note depends on.
	var noteFields = { login: 'login_type', myaccount: 'woocommerce_login' };
	var view = viewButtons.length ? viewButtons[ 0 ].getAttribute( 'data-oidc-preview-view' ) : '';
	var timer;

	// Light or dark: start with the admin's own device setting.
	var schemeButtons = preview.querySelectorAll( '[data-oidc-preview-scheme]' );
	var scheme = window.matchMedia( '(prefers-color-scheme: dark)' ).matches ? 'dark' : 'light';
	// Whether the page in the frame has a dark mode, or null until it has loaded.
	var hasDarkMode = null;
	var originalMedia = new WeakMap();
	var schemeQuery = /\(\s*prefers-color-scheme\s*:\s*(light|dark)\s*\)/g;

	/**
	 * Turn the page's own prefers-color-scheme rules on or off for the chosen scheme.
	 * A frame always follows the device, so the rules are rewritten in the page instead.
	 *
	 * @param {MediaList} media A media list from the page's styles.
	 */
	function setSchemeMedia( media ) {
		if ( ! originalMedia.has( media ) ) {
			originalMedia.set( media, media.mediaText );
		}
		var text = originalMedia.get( media );
		if ( text.search( schemeQuery ) === -1 ) {
			return;
		}
		hasDarkMode = true;
		media.mediaText = text.replace( schemeQuery, function ( match, wanted ) {
			// Always true, or never true.
			return wanted === scheme ? '(min-width: 0px)' : '(min-width: 999999px)';
		} );
	}

	function setSchemeRules( rules ) {
		Array.prototype.forEach.call( rules, function ( rule ) {
			if ( rule.media ) {
				setSchemeMedia( rule.media );
			}
			if ( rule.styleSheet ) {
				setSchemeSheet( rule.styleSheet );
			}
			if ( rule.cssRules ) {
				setSchemeRules( rule.cssRules );
			}
		} );
	}

	function setSchemeSheet( sheet ) {
		setSchemeMedia( sheet.media );
		try {
			setSchemeRules( sheet.cssRules );
		} catch ( error ) {
			// Styles from other sites can't be read.
		}
	}

	function applyScheme() {
		var doc = frame.contentDocument;
		hasDarkMode = false;
		if ( doc ) {
			Array.prototype.forEach.call( doc.styleSheets, setSchemeSheet );
		}
		schemeButtons.forEach( function ( button ) {
			button.disabled = ! hasDarkMode;
			button.setAttribute( 'aria-pressed', hasDarkMode && button.getAttribute( 'data-oidc-preview-scheme' ) === scheme ? 'true' : 'false' );
		} );
		updateNote();
	}

	schemeButtons.forEach( function ( button ) {
		button.addEventListener( 'click', function () {
			scheme = button.getAttribute( 'data-oidc-preview-scheme' );
			applyScheme();
		} );
	} );

	frame.addEventListener( 'load', applyScheme );

	function fieldValue( key ) {
		var field = document.getElementById( key );
		return field ? field.value : '';
	}

	function update() {
		if ( ! urls[ view ] ) {
			return;
		}

		var url = new URL( urls[ view ], window.location.href );
		fields.forEach( function ( key ) {
			url.searchParams.set( settingsVar + '[' + key + ']', fieldValue( key ) );
		} );
		// A text field's change event follows its last input, so don't reload for nothing.
		if ( frame.src !== url.toString() ) {
			hasDarkMode = null;
			frame.src = url.toString();
		}

		viewButtons.forEach( function ( button ) {
			button.setAttribute( 'aria-pressed', button.getAttribute( 'data-oidc-preview-view' ) === view ? 'true' : 'false' );
		} );

		updateNote();
	}

	function updateNote() {
		var viewNotes = notes[ view ] || {};
		var value = noteFields[ view ] ? fieldValue( noteFields[ view ] ) : '';
		var text = viewNotes[ value ] || '';

		// With Auto Login, cover the page with why visitors don't see it.
		var auto = 'auto' === value;
		autoCover.hidden = ! auto;
		if ( auto ) {
			autoCover.querySelector( 'strong' ).textContent = notes.auto;
			autoCover.querySelector( 'p' ).textContent = text;
			text = '';
		}

		if ( false === hasDarkMode ) {
			text += ' ' + notes.no_dark;
		}
		note.textContent = text.trim();
	}

	viewButtons.forEach( function ( button ) {
		button.addEventListener( 'click', function () {
			view = button.getAttribute( 'data-oidc-preview-view' );
			update();
		} );
	} );

	fields.forEach( function ( key ) {
		var field = document.getElementById( key );
		if ( ! field ) {
			return;
		}
		// Wait for a pause in typing. Selects update as soon as they change.
		if ( 'INPUT' === field.tagName ) {
			field.addEventListener( 'input', function () {
				clearTimeout( timer );
				timer = setTimeout( update, 500 );
			} );
		}
		field.addEventListener( 'change', function () {
			clearTimeout( timer );
			update();
		} );
	} );

	update();
}() );
