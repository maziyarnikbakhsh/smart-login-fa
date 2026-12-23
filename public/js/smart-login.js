/**
 * Smart Login front-end: tab switching, AJAX form handling, and the resend
 * cooldown countdown, driven by a server-supplied absolute timestamp.
 */
( function () {
	'use strict';

	if ( typeof SmartLogin === 'undefined' ) {
		return;
	}

	var resendTimer = null;
	var expiryTimer = null;

	// Turnstile widget id per panel name ('login' | 'register' | 'forgot' |
	// 'reset'). Each form gets its own widget, rendered only once it's on
	// screen; recaptcha v3 is invisible and needs none of this.
	var turnstileWidgets = {};
	// Whether a valid, unspent Turnstile token is currently held per panel.
	var turnstileReady = {};

	/**
	 * True when this panel's form must not be submittable yet because its
	 * Turnstile challenge hasn't produced a token (or the token expired).
	 */
	function botGatePending( name ) {
		return 'turnstile' === SmartLogin.botProvider
			&& !! SmartLogin.botSiteKey
			&& 'undefined' !== typeof turnstileWidgets[ name ]
			&& ! turnstileReady[ name ];
	}

	function setSubmitDisabled( form, disabled ) {
		var btn = form && qs( 'button[type="submit"]', form );
		if ( btn ) { btn.disabled = !! disabled; }
	}

	/**
	 * Renders a Turnstile widget into the given panel's form, once. Safe to
	 * call repeatedly and before the Turnstile API has loaded. While the
	 * widget has no token the form's submit button stays disabled, so an
	 * account/login/reset request can't be made until Cloudflare passes.
	 */
	function renderTurnstileFor( name, root ) {
		if ( 'turnstile' !== SmartLogin.botProvider || ! window.turnstile || ! SmartLogin.botSiteKey ) {
			return;
		}
		var form = qs( '[data-sml-form="' + name + '"]', root );
		if ( ! form ) { return; }
		var holder = qs( '[data-sml-turnstile]', form );
		if ( ! holder || holder.getAttribute( 'data-rendered' ) ) { return; }

		var tokenInput = qs( '[data-sml-bot-token]', form );
		var onToken = function ( value ) {
			if ( tokenInput ) { tokenInput.value = value || ''; }
			turnstileReady[ name ] = !! value;
			setSubmitDisabled( form, ! value );
		};

		try {
			var id = window.turnstile.render( holder, {
				sitekey: SmartLogin.botSiteKey,
				callback: onToken,
				'error-callback': function () { onToken( '' ); },
				'expired-callback': function () { onToken( '' ); },
				'timeout-callback': function () { onToken( '' ); }
			} );
			holder.setAttribute( 'data-rendered', '1' );
			turnstileWidgets[ name ] = id;
			turnstileReady[ name ] = false;
			setSubmitDisabled( form, true );
		} catch ( e ) {}
	}

	// Turnstile's api.js?onload= calls this once the API object exists.
	window.smlTurnstileOnload = function () {
		qsa( '[data-sml-root]' ).forEach( function ( root ) {
			var visible = qs( '[data-sml-panel]:not([hidden])', root );
			if ( visible ) {
				renderTurnstileFor( visible.getAttribute( 'data-sml-panel' ), root );
			}
		} );
	};

	/**
	 * Discards the current Turnstile token for a panel and asks the widget
	 * for a fresh one — call after a failed submit, since a Turnstile token
	 * is single-use and the widget won't reissue on its own.
	 */
	function resetTurnstile( name ) {
		if ( 'turnstile' !== SmartLogin.botProvider || ! window.turnstile ) { return; }
		var id = turnstileWidgets[ name ];
		if ( 'undefined' === typeof id ) { return; }
		turnstileReady[ name ] = false;
		try { window.turnstile.reset( id ); } catch ( e ) {}
	}

	/**
	 * Resolves to a bot-protection response token for the currently
	 * configured provider, or an empty string when none is configured or a
	 * token can't be obtained (the server re-validates regardless).
	 *
	 * @param {HTMLElement} form  The form being submitted.
	 * @param {string}      name  Panel name — 'login' | 'register' | 'forgot' | 'reset'.
	 */
	function getBotToken( form, name ) {
		if ( 'recaptcha' === SmartLogin.botProvider && window.grecaptcha && SmartLogin.botSiteKey ) {
			return new Promise( function ( resolve ) {
				window.grecaptcha.ready( function () {
					window.grecaptcha.execute( SmartLogin.botSiteKey, { action: 'sml_' + name } )
						.then( resolve )
						.catch( function () { resolve( '' ); } );
				} );
			} );
		}

		if ( 'turnstile' === SmartLogin.botProvider && window.turnstile ) {
			var id    = turnstileWidgets[ name ];
			var token = 'undefined' !== typeof id ? ( window.turnstile.getResponse( id ) || '' ) : '';
			if ( ! token ) {
				// Fallback to whatever the callback last wrote, in case the
				// widget id lookup is unavailable for any reason.
				var input = qs( '[data-sml-bot-token]', form );
				token = input ? input.value : '';
			}
			return Promise.resolve( token );
		}

		return Promise.resolve( '' );
	}

	function qs( sel, ctx ) {
		return ( ctx || document ).querySelector( sel );
	}

	function qsa( sel, ctx ) {
		return Array.prototype.slice.call( ( ctx || document ).querySelectorAll( sel ) );
	}

	// Generic "group digits in 3s" display formatting (e.g. "555 123 4567") —
	// not a claim of any country's official number format, just a readable
	// grouping while the visitor types. Digits beyond the selected country's
	// max are dropped rather than accepted and rejected later server-side.
	// Persian and Arabic-Indic digits to ASCII, so typing with a Persian
	// keyboard works in the numeric fields.
	function toLatinDigits( value ) {
		return ( value || '' )
			.replace( /[\u06F0-\u06F9]/g, function ( d ) { return String( d.charCodeAt( 0 ) - 0x06F0 ); } )
			.replace( /[\u0660-\u0669]/g, function ( d ) { return String( d.charCodeAt( 0 ) - 0x0660 ); } );
	}

	function formatPhoneDigits( value, maxDigits ) {
		var digits = toLatinDigits( value ).replace( /\D/g, '' ).slice( 0, maxDigits );
		var groups = [];
		var remaining = digits;
		while ( remaining.length > 4 ) {
			groups.push( remaining.slice( 0, 3 ) );
			remaining = remaining.slice( 3 );
		}
		groups.push( remaining );
		return groups.join( ' ' ).trim();
	}

	function showMessage( root, text, isError ) {
		var el = qs( '[data-sml-message]', root );
		if ( ! el ) { return; }
		el.textContent = text;
		el.hidden = ! text;
		el.classList.toggle( 'sml-message--error', !! isError );
		el.classList.toggle( 'sml-message--ok', ! isError );
	}

	// Adds a link after the current message. Built node by node so nothing
	// from the server is ever parsed as HTML; showMessage() clears it again.
	function appendMessageLink( root, url, label ) {
		var el = qs( '[data-sml-message]', root );
		if ( ! el || ! url || ! /^https?:\/\//i.test( url ) ) { return; }
		var a = document.createElement( 'a' );
		a.href = url;
		a.textContent = label || url;
		el.appendChild( document.createTextNode( ' ' ) );
		el.appendChild( a );
	}

	function showPanel( root, name ) {
		qsa( '[data-sml-panel]', root ).forEach( function ( panel ) {
			panel.hidden = panel.getAttribute( 'data-sml-panel' ) !== name;
		} );
		qsa( '[data-sml-tab]', root ).forEach( function ( tab ) {
			var active = tab.getAttribute( 'data-sml-tab' ) === name;
			tab.classList.toggle( 'active', active );
			tab.setAttribute( 'aria-selected', active ? 'true' : 'false' );
		} );
		// Render this panel's Turnstile widget the first time it's shown.
		renderTurnstileFor( name, root );
	}

	/**
	 * Wires the one-box-per-digit verification code input: typing advances
	 * to the next box, Backspace on an empty box returns to the previous
	 * one, and pasting a full code distributes it across all boxes. The
	 * boxes themselves carry no name — their combined value is kept in a
	 * single hidden `code` field that actually submits with the form.
	 */
	function wireOtpGroup( group ) {
		var boxes  = qsa( '.sml-otp-box', group );
		var hidden = qs( '[data-sml-otp-value]', group.closest( 'form' ) );

		function sync() {
			hidden.value = boxes.map( function ( b ) { return b.value; } ).join( '' );
		}

		// The last digit sends the form by itself: no need to press the button.
		function submitWhenComplete() {
			var form = group.closest( 'form' );
			var btn  = qs( 'button[type="submit"]', form );
			if ( hidden.value.length !== boxes.length || ( btn && btn.disabled ) ) { return; }
			if ( form.requestSubmit ) {
				form.requestSubmit();
			} else if ( btn ) {
				btn.click();
			}
		}

		function fill( digits ) {
			boxes.forEach( function ( b, idx ) { b.value = digits.charAt( idx ); } );
			sync();
			boxes[ Math.min( digits.length, boxes.length - 1 ) ].focus();
			submitWhenComplete();
		}

		boxes.forEach( function ( box, i ) {
			box.addEventListener( 'input', function () {
				var typed = toLatinDigits( box.value ).replace( /[^0-9]/g, '' );
				// SMS autofill drops the whole code into one box.
				if ( typed.length === boxes.length && typed.length > 1 ) {
					fill( typed );
					return;
				}
				box.value = typed.slice( -1 );
				if ( box.value && boxes[ i + 1 ] ) {
					boxes[ i + 1 ].focus();
				}
				sync();
				if ( box.value ) { submitWhenComplete(); }
			} );

			box.addEventListener( 'keydown', function ( e ) {
				if ( 'Backspace' === e.key && ! box.value && boxes[ i - 1 ] ) {
					boxes[ i - 1 ].focus();
				}
			} );

			box.addEventListener( 'paste', function ( e ) {
				e.preventDefault();
				var text = ( e.clipboardData || window.clipboardData ).getData( 'text' );
				text = toLatinDigits( text ).replace( /[^0-9]/g, '' ).slice( 0, boxes.length );
				if ( text ) { fill( text ); }
			} );
		} );
	}

	// Every code box group on the page (verification, sign-in code) is wired alike.
	function wireOtp( root ) {
		qsa( '[data-sml-otp]', root ).forEach( wireOtpGroup );
	}

	function resetOtp( root, form ) {
		var scope  = form || root;
		var boxes  = qsa( '.sml-otp-box', scope );
		var hidden = qs( '[data-sml-otp-value]', scope );
		boxes.forEach( function ( b ) { b.value = ''; } );
		if ( hidden ) { hidden.value = ''; }
		if ( boxes[ 0 ] ) { boxes[ 0 ].focus(); }
	}

	function post( action, nonce, data ) {
		var body = new URLSearchParams( data );
		body.set( 'action', action );
		body.set( 'nonce', nonce );

		return fetch( SmartLogin.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body: body.toString(),
		} ).then( function ( r ) { return r.json(); } );
	}

	function formData( form ) {
		var data = {};
		qsa( 'input[name], select[name], textarea[name]', form ).forEach( function ( field ) {
			data[ field.name ] = field.value;
		} );
		return data;
	}

	function startResendCooldown( root, availableAtMs, btnSelector ) {
		var btn = qs( btnSelector || '[data-sml-resend]', root );
		if ( ! btn ) { return; }

		clearInterval( resendTimer );
		btn.disabled = true;

		function tick() {
			var remaining = Math.max( 0, Math.ceil( ( availableAtMs - Date.now() ) / 1000 ) );
			if ( remaining <= 0 ) {
				btn.disabled = false;
				btn.textContent = SmartLogin.i18n.resend;
				clearInterval( resendTimer );
				return;
			}
			btn.textContent = SmartLogin.i18n.resendIn.replace( '%d', remaining );
		}

		tick();
		resendTimer = setInterval( tick, 1000 );
	}

	// "This code is valid for 1:58", counted from the seconds the server gave, so
	// a wrong clock on the visitor's device does not matter.
	function startExpiry( form, seconds ) {
		var el = qs( '[data-sml-countdown]', form );
		clearInterval( expiryTimer );
		if ( ! el ) { return; }
		if ( ! ( seconds > 0 ) ) { el.hidden = true; return; }

		var end = Date.now() + seconds * 1000;
		function tick() {
			var left = Math.max( 0, Math.ceil( ( end - Date.now() ) / 1000 ) );
			el.classList.toggle( 'is-expired', ! left );
			if ( ! left ) {
				el.textContent = SmartLogin.i18n.codeExpired;
				clearInterval( expiryTimer );
				return;
			}
			var s = left % 60;
			putValue( el, SmartLogin.i18n.expiresIn, Math.floor( left / 60 ) + ':' + ( s < 10 ? '0' : '' ) + s );
		}
		el.hidden = false;
		tick();
		expiryTimer = setInterval( tick, 1000 );
	}

	// Puts a left-to-right value (number, email, time) in place of %s without
	// ever parsing it as HTML.
	function putValue( el, template, value ) {
		var parts = template.split( '%s' );
		var bdi = document.createElement( 'bdi' );
		bdi.dir = 'ltr';
		bdi.textContent = value;
		el.textContent = '';
		el.appendChild( document.createTextNode( parts[ 0 ] ) );
		el.appendChild( bdi );
		el.appendChild( document.createTextNode( parts[ 1 ] || '' ) );
	}

	// Where the code went. `back` is the panel to return to for correcting it;
	// without one there is nothing the visitor could change.
	function showDestination( root, form, to, template, via, back ) {
		var row = qs( '[data-sml-otp-dest]', form );
		if ( ! row ) { return; }
		row.hidden = ! to;
		if ( ! to ) { return; }
		putValue( qs( '[data-sml-otp-dest-text]', row ), template, to );

		var btn = qs( '[data-sml-otp-change]', row );
		btn.hidden = ! back;
		btn.textContent = 'email' === via ? SmartLogin.i18n.changeEmail : SmartLogin.i18n.changePhone;
		btn.onclick = function () {
			clearInterval( expiryTimer );
			showMessage( root, '' );
			showPanel( root, back );
			var field = qs( 'email' === via ? '[name="email"], [name="username"]' : '[name="phone_number"]', qs( '[data-sml-form="' + back + '"]', root ) );
			if ( field ) { field.focus(); }
		};
	}

	// What the visitor typed on the login form, as they would recognise it.
	function typedLogin( root ) {
		var form = qs( '[data-sml-form="login"]', root );
		var mode = form && qs( '[data-sml-login-mode]', form );
		if ( ! form ) { return { to: '', via: '' }; }
		if ( mode && 'mobile' === mode.value ) {
			var country = qs( '[data-sml-flag-select]', form );
			var opt     = country && country.options ? country.options[ country.selectedIndex ] : country;
			var dial    = opt ? opt.getAttribute( 'data-dial' ) || '' : '';
			var digits  = qs( '[name="phone_number"]', form ).value.replace( /\D/g, '' );
			return { to: digits ? ( '98' === dial ? '0' : '+' + dial ) + digits : '', via: 'sms' };
		}
		var user = qs( '[name="username"]', form );
		return { to: user ? user.value.trim() : '', via: 'email' };
	}

	// The "enter your sign-in code" step: after asking for a code, or after a
	// correct password when a code is required as well.
	function enterLoginOtp( root, data, isResend ) {
		var form = qs( '[data-sml-form="loginotp"]', root );
		if ( ! form ) { return; }
		qs( '[data-sml-lotp-ticket]', form ).value = data.ticket || '';
		showPanel( root, 'loginotp' );
		resetOtp( root, form );
		startResendCooldown( root, data.resend_available, '[data-sml-lotp-resend]' );
		startExpiry( form, data.code_expires_in );

		if ( isResend ) {
			showMessage( root, data.warning || data.message || SmartLogin.i18n.codeSent, !! data.warning );
			return;
		}

		// After a correct password the server says where the code went. Without
		// one it must not confirm that the account exists, so the line only
		// repeats what the visitor typed.
		var typed = data.sent_to ? { to: data.sent_to, via: data.sent_via } : typedLogin( root );
		showDestination( root, form, typed.to, data.warning ? '%s' : ( data.sent_to ? SmartLogin.i18n.sentTo : SmartLogin.i18n.sentToMaybe ), typed.via, data.sent_to ? '' : 'login' );
		showMessage( root, data.warning || ( data.sent_to ? SmartLogin.i18n.codeSent : ( typed.to ? '' : data.message ) ), !! data.warning );
	}

	function enterVerifyStep( root, userId, resendAvailableMs, opts ) {
		opts = opts || {};
		qs( '[data-sml-user-id]', root ).value = userId;
		showPanel( root, 'verify' );
		var form = qs( '[data-sml-form="verify"]', root );
		var data = opts.data || {};
		resetOtp( root, form );
		startResendCooldown( root, resendAvailableMs );
		startExpiry( form, data.code_expires_in );
		showDestination( root, form, data.sent_to, data.warning ? '%s' : SmartLogin.i18n.sentTo, data.sent_via, opts.back );

		// The stock "we sent you an SMS" sentence only repeats the line above.
		var intro = qs( '[data-sml-stock-intro]', root );
		if ( intro ) { intro.hidden = !! data.sent_to; }

		// "Not now": shown only on the soft path (a pre-existing, unverified
		// account that is already logged in and may skip). Carries the URL
		// to continue to.
		var skip = qs( '[data-sml-verify-skip]', root );
		if ( skip ) {
			if ( opts.soft ) {
				skip.dataset.redirect = opts.redirect || '';
				skip.hidden = false;
			} else {
				skip.hidden = true;
			}
		}
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		qsa( '[data-sml-root]' ).forEach( function ( root ) {

			qsa( '[data-sml-tab]', root ).forEach( function ( tab ) {
				tab.addEventListener( 'click', function ( e ) {
					// These are real links (?action=register / current URL
					// without it) so a direct visit or reload lands on the
					// right panel — intercept the click to swap panels
					// instantly instead of a full page reload.
					e.preventDefault();
					showMessage( root, '' );
					showPanel( root, tab.getAttribute( 'data-sml-tab' ) );
					if ( window.history && window.history.pushState && tab.href ) {
						window.history.pushState( {}, '', tab.href );
					}
				} );
			} );

			wireOtp( root );

			// Login form: "Email or username" / "Mobile number" tabs. The choice is
			// remembered in the browser so a returning visitor lands on their own.
			var loginTabsForm = qs( '[data-sml-form="login"]', root );
			if ( loginTabsForm && qs( '[data-sml-login-tab]', loginTabsForm ) ) {
				var loginModeField = qs( '[data-sml-login-mode]', loginTabsForm );
				var loginTabs = qsa( '[data-sml-login-tab]', loginTabsForm );
				var setLoginMode = function ( mode ) {
					loginModeField.value = mode;
					loginTabs.forEach( function ( tab ) {
						var on = tab.getAttribute( 'data-sml-login-tab' ) === mode;
						tab.classList.toggle( 'is-active', on );
						tab.setAttribute( 'aria-selected', on ? 'true' : 'false' );
					} );
					qsa( '[data-sml-login-group]', loginTabsForm ).forEach( function ( group ) {
						var on = group.getAttribute( 'data-sml-login-group' ) === mode;
						group.hidden = ! on;
						qsa( 'input, select', group ).forEach( function ( field ) { field.disabled = ! on; } );
					} );
					var userField = qs( '[name="username"]', loginTabsForm );
					var phoneField = qs( '[name="phone_number"]', loginTabsForm );
					if ( userField ) { userField.required = 'account' === mode; }
					if ( phoneField ) { phoneField.required = 'mobile' === mode; }
					try { window.localStorage.setItem( 'sml-login-mode', mode ); } catch ( err ) { /* storage blocked */ }
				};
				loginTabs.forEach( function ( tab ) {
					tab.addEventListener( 'click', function () {
						setLoginMode( tab.getAttribute( 'data-sml-login-tab' ) );
					} );
				} );
				var savedMode = 'account';
				try { savedMode = window.localStorage.getItem( 'sml-login-mode' ) || 'account'; } catch ( err ) { /* storage blocked */ }
				setLoginMode( 'mobile' === savedMode ? 'mobile' : 'account' );
			}

			// Persian / Arabic digits in an email address, or in a login that
			// is a phone number, become ASCII as they are typed. The server
			// does the same, so this only keeps what the visitor sees honest.
			qsa( '#sml-reg-email, #sml-login-user, #sml-forgot-email', root ).forEach( function ( input ) {
				// The registration box only ever holds an email, so it always
				// converts; the login / forgot boxes may hold a username, which
				// is only touched once it is clearly an email or a phone number.
				var emailOnly = 'sml-reg-email' === input.id;
				input.addEventListener( 'input', function () {
					var v = input.value;
					if ( /[\u06F0-\u06F9\u0660-\u0669]/.test( v ) && ( emailOnly || v.indexOf( '@' ) !== -1 || /^[+\d\u06F0-\u06F9\u0660-\u0669\s().-]+$/.test( v ) ) ) {
						input.value = toLatinDigits( v );
					}
				} );
			} );

			// The <select> can't render an SVG inside its own closed state,
			// so a real flag icon sits next to it and is swapped by hand
			// whenever the selection changes.
			qsa( '[data-sml-flag-select]', root ).forEach( function ( select ) {
				// Each country select belongs to its own phone box (registration and
				// the login "Mobile number" tab each have one).
				var phoneInput = qs( '[data-sml-phone-input]', select.closest( '.sml-phone-group' ) || root );

				// Digits the visitor may type for the selected country. With Iran
				// selected the trunk 0 is removed from the box as soon as it is
				// typed (0912… becomes 912…), so 10 digits are what is left.
				// With a single allowed country the "select" is a hidden field.
				var selectedOption = function () {
					return select.options ? select.options[ select.selectedIndex ] : null;
				};
				var attrOfSelected = function ( name ) {
					var opt = selectedOption();
					return ( opt ? opt.getAttribute( name ) : select.getAttribute( name ) ) || '';
				};
				var phoneLimit = function () {
					if ( 'ir' === select.value ) { return 10; }
					return parseInt( attrOfSelected( 'data-max' ), 10 ) || 14;
				};
				var tidyPhone = function () {
					var raw = toLatinDigits( phoneInput.value );
					var digits = raw.replace( /\D/g, '' );
					var dial = attrOfSelected( 'data-dial' );
					// A typed country code (+98 912…, 0098 912…, 98912… for Iran) is
					// dropped, so every way of writing the number ends up the same.
					if ( /^\s*00/.test( raw ) ) { digits = digits.slice( 2 ); }
					if ( dial && ( /^\s*(\+|00)/.test( raw ) ) && 0 === digits.indexOf( dial ) ) {
						digits = digits.slice( dial.length );
					} else if ( '98' === dial && digits.length >= 12 && 0 === digits.indexOf( '98' ) ) {
						digits = digits.slice( 2 );
					}
					if ( 'ir' === select.value ) { digits = digits.replace( /^0+/, '' ); }
					return formatPhoneDigits( digits, phoneLimit() );
				};

				var applyMaxForSelected = function () {
					if ( ! phoneInput ) { return; }
					// +4 allows for the display spaces inserted by formatPhoneDigits().
					phoneInput.setAttribute( 'maxlength', phoneLimit() + 4 );
					phoneInput.value = tidyPhone();
				};

				// The national ID field only applies to Iran: show it (and make
				// it required, when configured) only for that selection.
				var ownForm = select.closest( '[data-sml-form="register"]' );
				var idWrap = ownForm ? qs( '[data-sml-national-id-wrap]', ownForm ) : null;
				var idInput = idWrap ? qs( 'input', idWrap ) : null;
				var syncNationalId = function () {
					if ( ! idWrap || ! idInput ) { return; }
					var isIran = 'ir' === select.value;
					idWrap.hidden = ! isIran;
					idInput.disabled = ! isIran;
					idInput.required = isIran && '1' === idWrap.getAttribute( 'data-sml-national-id-required' );
				};
				if ( idInput ) {
					syncNationalId();
					idInput.addEventListener( 'input', function () {
						idInput.value = toLatinDigits( idInput.value ).replace( /\D/g, '' ).slice( 0, 10 );
					} );
				}

				if ( ! select.options ) { syncNationalId(); }

				select.addEventListener( 'change', function () {
					syncNationalId();
					// Swapped as markup (not a sprite <use> href) so the
					// neutral fallback badge for countries without a hand
					// drawn flag also displays correctly.
					var wrap = select.parentElement && select.parentElement.querySelector( '[data-sml-flag-wrap]' );
					var opt = selectedOption();
					if ( wrap && opt && opt.getAttribute( 'data-flag' ) ) {
						try {
							wrap.innerHTML = atob( opt.getAttribute( 'data-flag' ) );
						} catch ( err ) { /* leave existing flag in place */ }
					}
					applyMaxForSelected();
				} );

				if ( phoneInput ) {
					applyMaxForSelected();
					phoneInput.addEventListener( 'input', function () {
						var caretAtEnd = phoneInput.selectionStart === phoneInput.value.length;
						phoneInput.value = tidyPhone();
						if ( caretAtEnd ) {
							phoneInput.setSelectionRange( phoneInput.value.length, phoneInput.value.length );
						}
					} );
				}
			} );

			qsa( '[data-sml-password-toggle]', root ).forEach( function ( toggle ) {
				toggle.addEventListener( 'click', function () {
					var input = toggle.previousElementSibling;
					if ( ! input ) { return; }
					var isHidden = 'password' === input.type;
					input.type = isHidden ? 'text' : 'password';
					toggle.textContent = isHidden ? SmartLogin.i18n.hide : SmartLogin.i18n.show;
					toggle.setAttribute( 'aria-label', isHidden ? SmartLogin.i18n.hide : SmartLogin.i18n.show );
				} );
			} );

			var loginForm = qs( '[data-sml-form="login"]', root );
			if ( loginForm ) {
				// Ask for a sign-in code instead of using a password.
				var requestLoginCode = function () {
					if ( botGatePending( 'login' ) ) { return; }
					showMessage( root, '' );

					var codeBtn = qs( 'button[type="submit"]', loginForm );
					codeBtn.disabled = true;
					var codeBtnText = codeBtn.textContent;
					codeBtn.textContent = SmartLogin.i18n.sending;

					getBotToken( loginForm, 'login' )
						.then( function ( token ) {
							var tokenField = qs( '[data-sml-bot-token]', loginForm );
							if ( tokenField ) { tokenField.value = token || ''; }
							var data = formData( loginForm );
							delete data.password;
							return post( 'sml_login_otp_send', SmartLogin.loginNonce, data );
						} )
						.then( function ( res ) {
							resetTurnstile( 'login' );
							if ( res.success ) {
								enterLoginOtp( root, res.data );
							} else {
								showMessage( root, res.data.message || SmartLogin.i18n.genericError, true );
							}
						} )
						.catch( function () {
							resetTurnstile( 'login' );
							showMessage( root, SmartLogin.i18n.genericError, true );
						} )
						.finally( function () {
							codeBtn.disabled = botGatePending( 'login' );
							codeBtn.textContent = codeBtnText;
						} );
				};

				var codeLink = qs( '[data-sml-login-code]', loginForm );
				if ( codeLink ) {
					codeLink.addEventListener( 'click', requestLoginCode );
				}

				loginForm.addEventListener( 'submit', function ( e ) {
					e.preventDefault();
					if ( 'only' === loginForm.getAttribute( 'data-sml-otp-mode' ) ) {
						requestLoginCode();
						return;
					}
					if ( botGatePending( 'login' ) ) { return; }
					showMessage( root, '' );

					var submitBtn = qs( 'button[type="submit"]', loginForm );
					submitBtn.disabled = true;
					submitBtn.dataset.originalText = submitBtn.textContent;
					submitBtn.textContent = SmartLogin.i18n.loggingIn;

					getBotToken( loginForm, 'login' )
						.then( function ( token ) {
							var tokenField = qs( '[data-sml-bot-token]', loginForm );
							if ( tokenField ) { tokenField.value = token || ''; }
							return post( 'sml_login', SmartLogin.loginNonce, formData( loginForm ) );
						} )
						.then( function ( res ) {
							if ( res.success && res.data && res.data.otp_required ) {
								// Password accepted; a code is still needed.
								resetTurnstile( 'login' );
								enterLoginOtp( root, res.data );
								return;
							}
							if ( res.success ) {
								var redirect = function () {
									window.location.href = res.data.redirect || window.location.href;
								};
								// A pre-existing, unverified account that's now
								// logged in: show the verify screen with a
								// "Not now" button instead of redirecting.
								if ( res.data.soft_verify ) {
									enterVerifyStep( root, res.data.user_id, res.data.resend_available, { soft: true, redirect: res.data.redirect, data: res.data } );
									showMessage( root, SmartLogin.i18n.softVerify, false );
									return;
								}
								// A pre-existing (pre-plugin) account that still
								// isn't verified gets a quiet reminder email
								// instead of being blocked — give them a moment
								// to actually see that before redirecting away.
								if ( res.data.notice ) {
									showMessage( root, res.data.notice, false );
									setTimeout( redirect, 2200 );
								} else {
									redirect();
								}
								return;
							}
							resetTurnstile( 'login' );
							if ( res.data.unverified ) {
								// Rather than leaving them on the login form
								// with an error, drop straight into the
								// verify-code screen — the server already
								// issued (or is honoring the cooldown on) a
								// fresh code, so there's something valid
								// waiting there.
								enterVerifyStep( root, res.data.user_id, res.data.resend_available, { data: res.data } );
								showMessage( root, res.data.message || SmartLogin.i18n.genericError, false );
								return;
							}
							var failText = res.data.message || SmartLogin.i18n.genericError;
							var linkLabel = res.data.link_label || '';
							// The message was stripped of its tags, so its link text is
							// still at the end of it; drop that and show the real link.
							if ( res.data.link && linkLabel && failText.slice( -linkLabel.length ) === linkLabel ) {
								failText = failText.slice( 0, -linkLabel.length ).replace( /\s+$/, '' );
							}
							showMessage( root, failText, true );
							appendMessageLink( root, res.data.link, linkLabel );
						} )
						.catch( function () {
							resetTurnstile( 'login' );
							showMessage( root, SmartLogin.i18n.genericError, true );
						} )
						.finally( function () {
							submitBtn.disabled = botGatePending( 'login' );
							submitBtn.textContent = submitBtn.dataset.originalText;
						} );
				} );
			}

			var registerForm = qs( '[data-sml-form="register"]', root );
			if ( registerForm ) {
				var replaceToken = '';
				registerForm.addEventListener( 'submit', function ( e ) {
					e.preventDefault();
					if ( botGatePending( 'register' ) ) { return; }
					showMessage( root, '' );

					var submitBtn = qs( 'button[type="submit"]', registerForm );
					submitBtn.disabled = true;
					submitBtn.dataset.originalText = submitBtn.textContent;
					submitBtn.textContent = SmartLogin.i18n.sending;

					getBotToken( registerForm, 'register' )
						.then( function ( token ) {
							var tokenField = qs( '[data-sml-bot-token]', registerForm );
							if ( tokenField ) { tokenField.value = token || ''; }
							var regData = formData( registerForm );
							// Coming back from "Change number": replace the unfinished account.
							if ( replaceToken ) { regData.replace_token = replaceToken; }
							return post( 'sml_register', SmartLogin.registrationNonce, regData );
						} )
						.then( function ( res ) {
							if ( res.success && res.data && 'none' === res.data.channel ) {
								// Verification is switched off: the account exists and
								// is already signed in — just move on.
								showMessage( root, res.data.message, false );
								setTimeout( function () {
									window.location.href = res.data.redirect || window.location.href;
								}, 1200 );
							} else if ( res.success ) {
								replaceToken = res.data.replace_token || '';
								resetTurnstile( 'register' );
								enterVerifyStep( root, res.data.user_id, res.data.resend_available, { data: res.data, back: 'register' } );
								showMessage( root, res.data.warning || SmartLogin.i18n.codeSent, !! res.data.warning );
							} else {
								resetTurnstile( 'register' );
								showMessage( root, res.data.message || SmartLogin.i18n.genericError, true );
							}
						} )
						.catch( function () {
							resetTurnstile( 'register' );
							showMessage( root, SmartLogin.i18n.genericError, true );
						} )
						.finally( function () {
							submitBtn.disabled = botGatePending( 'register' );
							submitBtn.textContent = submitBtn.dataset.originalText;
						} );
				} );
			}

			var verifyForm = qs( '[data-sml-form="verify"]', root );
			if ( verifyForm ) {
				verifyForm.addEventListener( 'submit', function ( e ) {
					e.preventDefault();
					showMessage( root, '' );

					var submitBtn = qs( 'button[type="submit"]', verifyForm );
					if ( submitBtn.disabled ) { return; }
					submitBtn.disabled = true;
					submitBtn.dataset.originalText = submitBtn.textContent;
					submitBtn.textContent = SmartLogin.i18n.verifying;

					post( 'sml_verify_code', SmartLogin.registrationNonce, formData( verifyForm ) )
						.then( function ( res ) {
							if ( res.success ) {
								showMessage( root, res.data.message, false );
								// Goes back to Cart/Checkout (or wherever sent
								// the visitor here) when that's set, otherwise
								// just reloads this page as a logged-in user.
								if ( res.data.redirect ) {
									window.location.href = res.data.redirect;
								} else {
									window.location.reload();
								}
							} else {
								resetOtp( root, verifyForm );
								showMessage( root, res.data.message || SmartLogin.i18n.genericError, true );
							}
						} )
						.catch( function () {
							showMessage( root, SmartLogin.i18n.genericError, true );
						} )
						.finally( function () {
							submitBtn.disabled = false;
							submitBtn.textContent = submitBtn.dataset.originalText;
						} );
				} );
			}

			var lotpForm = qs( '[data-sml-form="loginotp"]', root );
			if ( lotpForm ) {
				lotpForm.addEventListener( 'submit', function ( e ) {
					e.preventDefault();
					showMessage( root, '' );

					var lotpBtn = qs( 'button[type="submit"]', lotpForm );
					if ( lotpBtn.disabled ) { return; }
					lotpBtn.disabled = true;
					var lotpText = lotpBtn.textContent;
					lotpBtn.textContent = SmartLogin.i18n.loggingIn;

					post( 'sml_login_otp_verify', SmartLogin.loginNonce, formData( lotpForm ) )
						.then( function ( res ) {
							if ( res.success ) {
								showMessage( root, res.data.message, false );
								window.location.href = res.data.redirect || window.location.href;
								return;
							}
							if ( res.data && res.data.expired ) {
								showPanel( root, 'login' );
							} else {
								resetOtp( root, lotpForm );
							}
							showMessage( root, ( res.data && res.data.message ) || SmartLogin.i18n.genericError, true );
						} )
						.catch( function () {
							showMessage( root, SmartLogin.i18n.genericError, true );
						} )
						.finally( function () {
							lotpBtn.disabled = false;
							lotpBtn.textContent = lotpText;
						} );
				} );

				var lotpResend = qs( '[data-sml-lotp-resend]', lotpForm );
				if ( lotpResend ) {
					lotpResend.addEventListener( 'click', function () {
						showMessage( root, '' );
						lotpResend.disabled = true;

						post( 'sml_login_otp_resend', SmartLogin.loginNonce, { ticket: qs( '[data-sml-lotp-ticket]', lotpForm ).value, redirect_to: ( qs( '[name="redirect_to"]', lotpForm ) || {} ).value || '' } )
							.then( function ( res ) {
								if ( res.success ) {
									enterLoginOtp( root, res.data, true );
								} else if ( res.data && res.data.expired ) {
									showPanel( root, 'login' );
									showMessage( root, res.data.message, true );
								} else {
									showMessage( root, ( res.data && res.data.message ) || SmartLogin.i18n.genericError, true );
									if ( res.data && res.data.resend_available ) {
										startResendCooldown( root, res.data.resend_available, '[data-sml-lotp-resend]' );
									} else {
										lotpResend.disabled = false;
									}
								}
							} )
							.catch( function () {
								lotpResend.disabled = false;
								showMessage( root, SmartLogin.i18n.genericError, true );
							} );
					} );
				}
			}

			var forgotForm = qs( '[data-sml-form="forgot"]', root );
			if ( forgotForm ) {
				forgotForm.addEventListener( 'submit', function ( e ) {
					e.preventDefault();
					if ( botGatePending( 'forgot' ) ) { return; }
					showMessage( root, '' );

					var submitBtn = qs( 'button[type="submit"]', forgotForm );
					submitBtn.disabled = true;
					submitBtn.dataset.originalText = submitBtn.textContent;
					submitBtn.textContent = SmartLogin.i18n.sending;

					getBotToken( forgotForm, 'forgot' )
						.then( function ( token ) {
							var tokenField = qs( '[data-sml-bot-token]', forgotForm );
							if ( tokenField ) { tokenField.value = token || ''; }
							return post( 'sml_forgot_password', SmartLogin.passwordResetNonce, formData( forgotForm ) );
						} )
						.then( function ( res ) {
							showMessage( root, ( res.data && res.data.message ) || SmartLogin.i18n.genericError, ! res.success );
							if ( res.success ) {
								// A mobile number was texted a code: move on to the
								// code + new password step, carrying the number along.
								var codeForm = qs( '[data-sml-form="resetcode"]', root );
								if ( res.data && 'sms' === res.data.mode && codeForm ) {
									qs( '[name="login"]', codeForm ).value = qs( '[name="login"]', forgotForm ).value;
									forgotForm.reset();
									showPanel( root, 'resetcode' );
									var codeInput = qs( '[name="code"]', codeForm );
									if ( codeInput ) { codeInput.focus(); }
									return;
								}
								forgotForm.reset();
							} else {
								resetTurnstile( 'forgot' );
							}
						} )
						.catch( function () {
							resetTurnstile( 'forgot' );
							showMessage( root, SmartLogin.i18n.genericError, true );
						} )
						.finally( function () {
							submitBtn.disabled = botGatePending( 'forgot' );
							submitBtn.textContent = submitBtn.dataset.originalText;
						} );
				} );
			}

			var resetForm = qs( '[data-sml-form="reset"]', root );
			if ( resetForm ) {
				resetForm.addEventListener( 'submit', function ( e ) {
					e.preventDefault();
					if ( botGatePending( 'reset' ) ) { return; }
					showMessage( root, '' );

					var submitBtn = qs( 'button[type="submit"]', resetForm );
					submitBtn.disabled = true;
					submitBtn.dataset.originalText = submitBtn.textContent;
					submitBtn.textContent = SmartLogin.i18n.resetting;

					getBotToken( resetForm, 'reset' )
						.then( function ( token ) {
							var tokenField = qs( '[data-sml-bot-token]', resetForm );
							if ( tokenField ) { tokenField.value = token || ''; }
							return post( 'sml_reset_password', SmartLogin.passwordResetNonce, formData( resetForm ) );
						} )
						.then( function ( res ) {
							if ( res.success ) {
								showMessage( root, res.data.message, false );
								setTimeout( function () {
									window.location.href = res.data.redirect || window.location.href;
								}, 1500 );
							} else {
								resetTurnstile( 'reset' );
								showMessage( root, res.data.message || SmartLogin.i18n.genericError, true );
							}
						} )
						.catch( function () {
							resetTurnstile( 'reset' );
							showMessage( root, SmartLogin.i18n.genericError, true );
						} )
						.finally( function () {
							submitBtn.disabled = botGatePending( 'reset' );
							submitBtn.textContent = submitBtn.dataset.originalText;
						} );
				} );
			}

			var resetCodeForm = qs( '[data-sml-form="resetcode"]', root );
			if ( resetCodeForm ) {
				var codeField = qs( '[name="code"]', resetCodeForm );
				if ( codeField ) {
					codeField.addEventListener( 'input', function () {
						codeField.value = toLatinDigits( codeField.value ).replace( /\D/g, '' );
					} );
				}

				resetCodeForm.addEventListener( 'submit', function ( e ) {
					e.preventDefault();
					if ( botGatePending( 'resetcode' ) ) { return; }
					showMessage( root, '' );

					var submitBtn = qs( 'button[type="submit"]', resetCodeForm );
					submitBtn.disabled = true;
					submitBtn.dataset.originalText = submitBtn.textContent;
					submitBtn.textContent = SmartLogin.i18n.resetting;

					getBotToken( resetCodeForm, 'resetcode' )
						.then( function ( token ) {
							var tokenField = qs( '[data-sml-bot-token]', resetCodeForm );
							if ( tokenField ) { tokenField.value = token || ''; }
							return post( 'sml_reset_with_code', SmartLogin.passwordResetNonce, formData( resetCodeForm ) );
						} )
						.then( function ( res ) {
							if ( res.success ) {
								showMessage( root, res.data.message, false );
								setTimeout( function () {
									window.location.href = res.data.redirect || window.location.href;
								}, 1500 );
							} else {
								resetTurnstile( 'resetcode' );
								showMessage( root, res.data.message || SmartLogin.i18n.genericError, true );
							}
						} )
						.catch( function () {
							resetTurnstile( 'resetcode' );
							showMessage( root, SmartLogin.i18n.genericError, true );
						} )
						.finally( function () {
							submitBtn.disabled = botGatePending( 'resetcode' );
							submitBtn.textContent = submitBtn.dataset.originalText;
						} );
				} );
			}

			var resendBtn = qs( '[data-sml-resend]', root );
			if ( resendBtn ) {
				resendBtn.addEventListener( 'click', function () {
					var userId = qs( '[data-sml-user-id]', root ).value;
					if ( ! userId ) { return; }
					var redirectField = qs( '[name="redirect_to"]', root );
					post( 'sml_resend', SmartLogin.registrationNonce, { user_id: userId, redirect_to: redirectField ? redirectField.value : '' } )
						.then( function ( res ) {
							if ( res.success ) {
								startResendCooldown( root, res.data.resend_available );
								startExpiry( verifyForm, res.data.code_expires_in );
								resetOtp( root, verifyForm );
								showMessage( root, SmartLogin.i18n.newCodeSent, false );
							} else {
								showMessage( root, res.data.message || SmartLogin.i18n.genericError, true );
							}
						} );
				} );
			}

			var verifySkip = qs( '[data-sml-verify-skip]', root );
			if ( verifySkip ) {
				verifySkip.addEventListener( 'click', function () {
					var to = verifySkip.dataset.redirect || '';
					window.location.href = to || window.location.href;
				} );
			}
		} );
	} );
} )();
