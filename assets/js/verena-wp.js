/**
 * Verena for WordPress: mounts the widget in protected forms, puts the token in the form, and saves the form
 * on this site's server while the visitor verifies on an iPhone, so it can be filled in again when they come back.
 *
 * Verena.init() takes one configuration per page, so one widget is mounted at a time: at once when the page has
 * one protected form, else in the form the visitor starts filling in.
 */
( function () {
	'use strict';

	const cfg = window.verenaWP;
	if ( ! cfg || ! window.Verena ) {
		return;
	}
	const fields = Array.from( document.querySelectorAll( '.verena-field' ) );
	if ( ! fields.length ) {
		return;
	}

	const SENSITIVE = /(pass(word|wd)?|pwd|secret|card|cc[-_]?(num|number|exp|csc|cvc)|cvc|cvv|cvn|security[-_ ]?code|iban|bank|routing|sort[-_ ]?code|acc(oun)?t[-_ ]?(no|nr|num|number)|(^|[^a-z])(pin|bic|swift|otp|tan|ssn|tin)([^a-z]|$)|social[-_ ]?security|tax[-_ ]?(id|no|number)|passport|licen[cs]e|_wpnonce|nonce|token|verena_)/i;
	const SKIPPED_TYPES = [ 'password', 'file', 'hidden', 'submit', 'button', 'reset', 'image' ];

	let mounted = null; // The .verena-field the widget is in.
	let sessionId = '';

	// Each field gets an id that is the same on the page the visitor returns to: its form key and position.
	fields.forEach( ( field ) => {
		const key = field.dataset.verenaForm || 'form';
		const same = fields.filter( ( f ) => ( f.dataset.verenaForm || 'form' ) === key );
		field.dataset.verenaId = key + '#' + same.indexOf( field );
	} );

	function input( field, name ) {
		return field.querySelector( 'input[name="' + name + '"]' );
	}

	function showError( field, message ) {
		let el = field.querySelector( '.verena-error' );
		if ( ! message ) {
			if ( el ) {
				el.remove();
			}
			return;
		}
		if ( ! el ) {
			el = document.createElement( 'p' );
			el.className = 'verena-error';
			el.setAttribute( 'role', 'alert' );
			field.appendChild( el );
		}
		el.textContent = message;
	}

	function showNotice( field, message ) {
		const el = document.createElement( 'p' );
		el.className = 'verena-notice';
		el.setAttribute( 'role', 'status' );
		el.textContent = message;
		field.insertBefore( el, field.firstChild );
	}

	function returnUrl() {
		const url = new URL( location.href );
		url.searchParams.delete( 'verena_session' );
		url.hash = '';
		return url.href;
	}

	function mount( field, options ) {
		if ( mounted ) {
			return;
		}
		mounted = field;
		const form = field.closest( 'form' );
		const gate = field.dataset.verenaGate || '';
		const config = {
			siteKey: cfg.siteKey,
			theme: cfg.theme || 'auto',
			returnUrl: returnUrl(),
			onSession( id ) {
				sessionId = id;
				fields.forEach( ( f ) => {
					input( f, 'verena_session' ).value = id;
				} );
				flushDraft();
			},
			onVerified( proof, context ) {
				sessionId = context.sessionId || sessionId;
				// A plain token is good for any protected form on the page; a gate's only for its gate.
				fields
					.filter( ( f ) => ( f.dataset.verenaGate || '' ) === gate )
					.forEach( ( f ) => {
						input( f, 'verena_token' ).value = proof.token;
						input( f, 'verena_session' ).value = sessionId;
						f.classList.add( 'verena-verified' );
						showError( f, '' );
					} );
				field.dispatchEvent( new CustomEvent( 'verena:verified', { bubbles: true, detail: { proof, context } } ) );
				if ( context.returned && options && options.restored && form ) {
					const submit = form.querySelector( '[type="submit"]' );
					if ( submit ) {
						submit.focus( { preventScroll: true } );
					}
				}
			},
			onError( error ) {
				showError( field, ( error && error.message ) || cfg.i18n.failed );
			},
		};
		// Only when set: Verena.init's defaults would otherwise be overwritten with undefined.
		if ( cfg.apiUrl ) {
			config.apiUrl = cfg.apiUrl;
		}
		if ( gate ) {
			config.gate = gate;
		}
		// Not on the page the visitor returns to: what they see there was restored, not typed.
		if ( cfg.drafts && form && ! ( options && options.returned ) ) {
			watch( form, field );
		}
		try {
			window.Verena.init( config );
			window.Verena.mount( field.querySelector( '.verena-mount' ) );
		} catch ( error ) {
			showError( field, cfg.i18n.failed );
		}
	}

	// A form that reset itself after sending (Contact Form 7) needs a new check for the next message.
	function remount( field ) {
		fields.forEach( ( f ) => {
			input( f, 'verena_token' ).value = '';
			f.classList.remove( 'verena-verified' );
		} );
		field.querySelector( '.verena-mount' ).innerHTML = '';
		mounted = null;
		mount( field );
	}

	// --- Drafts -------------------------------------------------------------------------------------------------

	function saveable( el ) {
		if ( ! el.name || el.disabled || SKIPPED_TYPES.includes( el.type ) ) {
			return false;
		}
		const autocomplete = ( el.getAttribute( 'autocomplete' ) || '' ).toLowerCase();
		if ( /cc-|password|one-time-code/.test( autocomplete ) || autocomplete === 'off' ) {
			return false;
		}
		const name = el.name.toLowerCase();
		if ( ( ( cfg.drafts && cfg.drafts.skip ) || [] ).some( ( skip ) => name.includes( skip ) ) ) {
			return false; // The site's own "Never keep these fields" list.
		}
		return ! SENSITIVE.test( el.name ) && ! el.closest( '[data-verena-nosave]' );
	}

	// A card number or an IBAN, whatever its field is called. The server checks the same (is_sensitive_value).
	function sensitiveValue( value ) {
		const compact = String( value ).replace( /[\s.-]/g, '' ).toUpperCase();
		if ( /^\d{13,19}$/.test( compact ) ) {
			let sum = 0;
			compact.split( '' ).reverse().forEach( ( c, i ) => {
				let d = Number( c );
				if ( i % 2 ) {
					d *= 2;
					d = d > 9 ? d - 9 : d;
				}
				sum += d;
			} );
			return sum % 10 === 0;
		}
		if ( /^[A-Z]{2}\d{2}[A-Z0-9]{11,30}$/.test( compact ) ) {
			let rest = 0;
			( compact.slice( 4 ) + compact.slice( 0, 4 ) ).split( '' ).forEach( ( c ) => {
				String( /\d/.test( c ) ? c : c.charCodeAt( 0 ) - 55 ).split( '' ).forEach( ( d ) => {
					rest = ( rest * 10 + Number( d ) ) % 97;
				} );
			} );
			return rest === 1;
		}
		return false;
	}

	function snapshot( form ) {
		const out = new Map();
		Array.from( form.elements ).forEach( ( el ) => {
			if ( ! saveable( el ) ) {
				return;
			}
			if ( el.type === 'checkbox' || el.type === 'radio' ) {
				const entry = out.get( el.name ) || { name: el.name, value: [] };
				if ( el.checked ) {
					entry.value.push( el.value );
				}
				out.set( el.name, entry );
			} else if ( el.type === 'select-multiple' ) {
				out.set( el.name, { name: el.name, value: Array.from( el.selectedOptions ).map( ( o ) => o.value ) } );
			} else if ( ! sensitiveValue( el.value ) ) {
				out.set( el.name, { name: el.name, value: el.value } );
			}
		} );
		return Array.from( out.values() );
	}

	function restore( form, saved ) {
		saved.forEach( ( { name, value } ) => {
			const els = form.querySelectorAll( '[name="' + CSS.escape( name ) + '"]' );
			els.forEach( ( el ) => {
				if ( ! saveable( el ) ) {
					return;
				}
				const values = Array.isArray( value ) ? value : [ value ];
				if ( el.type === 'checkbox' || el.type === 'radio' ) {
					el.checked = values.includes( el.value );
				} else if ( el.type === 'select-multiple' ) {
					Array.from( el.options ).forEach( ( o ) => {
						o.selected = values.includes( o.value );
					} );
				} else {
					el.value = values[ 0 ] || '';
				}
				el.dispatchEvent( new Event( 'input', { bubbles: true } ) );
				el.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			} );
		} );
	}

	// The form is watched from the moment the widget is mounted, not from when the check's id arrives: on an
	// iPhone that id can come only as the visitor taps the widget, and Safari freezes the page's timers as soon
	// as the App Clip opens. So the draft is sent at once whenever there is something new to send and an id to
	// send it under: when the id arrives, when the visitor taps into the widget, and when the page is hidden.
	let watching = null;
	let flushDraft = () => {};
	function watch( form, field ) {
		if ( watching === form ) {
			return;
		}
		watching = form;
		let lastSent = '';
		let timer = 0;
		const send = ( leaving ) => {
			clearTimeout( timer );
			if ( ! sessionId ) {
				return;
			}
			const fields = snapshot( form );
			const key = sessionId + JSON.stringify( fields );
			// Nothing typed yet, or nothing new since the last save.
			if ( key === lastSent || ! fields.some( ( f ) => ( Array.isArray( f.value ) ? f.value.length : f.value ) ) ) {
				return;
			}
			lastSent = key;
			const body = JSON.stringify( { session: sessionId, form: field.dataset.verenaId, fields } );
			if ( leaving && navigator.sendBeacon && navigator.sendBeacon( cfg.drafts.url, new Blob( [ body ], { type: 'application/json' } ) ) ) {
				return;
			}
			fetch( cfg.drafts.url, {
				method: 'POST',
				headers: { 'Content-Type': 'application/json' },
				credentials: 'same-origin',
				keepalive: true,
				body,
			} ).catch( () => {
				lastSent = '';
			} );
		};
		flushDraft = () => send( false );
		const changed = () => {
			clearTimeout( timer );
			timer = setTimeout( () => send( false ), 800 );
		};
		form.addEventListener( 'input', changed );
		form.addEventListener( 'change', changed );
		// Tapping the widget moves focus into its frame: the page loses focus just before the App Clip opens.
		window.addEventListener( 'blur', () => send( false ) );
		document.addEventListener( 'visibilitychange', () => {
			if ( document.visibilityState === 'hidden' ) {
				send( true );
			}
		} );
		window.addEventListener( 'pagehide', () => send( true ) );
		// Sent: nothing to restore. The server removes the draft too, once the token is accepted.
		form.addEventListener( 'submit', () => {
			clearTimeout( timer );
			lastSent = 'sent';
		} );
	}

	function fetchDraft( id ) {
		const controller = new AbortController();
		const timeout = setTimeout( () => controller.abort(), 4000 );
		return fetch( cfg.drafts.url + '/restore', {
			method: 'POST',
			headers: { 'Content-Type': 'application/json' },
			credentials: 'same-origin',
			body: JSON.stringify( { session: id } ),
			signal: controller.signal,
		} )
			.then( ( res ) => ( res.ok ? res.json() : null ) )
			.then( ( data ) => ( data && data.draft ) || null )
			.catch( () => null )
			.finally( () => clearTimeout( timeout ) );
	}

	// --- Submitting ---------------------------------------------------------------------------------------------

	fields.forEach( ( field ) => {
		const form = field.closest( 'form' );
		if ( ! form ) {
			return;
		}
		// Capture: runs before the form plugin's own submit handler (CF7, WPForms, WooCommerce send by AJAX).
		form.addEventListener(
			'submit',
			( event ) => {
				if ( input( field, 'verena_token' ).value ) {
					return;
				}
				event.preventDefault();
				event.stopImmediatePropagation();
				mount( field );
				showError( field, cfg.i18n.needCheck );
				field.scrollIntoView( { block: 'center', behavior: 'smooth' } );
			},
			true
		);
		if ( fields.length > 1 ) {
			form.addEventListener( 'focusin', () => mount( field ), { once: true } );
			field.addEventListener( 'click', () => mount( field ), { once: true } );
		}
	} );

	[ 'wpcf7mailsent', 'wpcf7spam', 'wpcf7mailfailed' ].forEach( ( type ) => {
		document.addEventListener( type, ( event ) => {
			const field = event.target && event.target.querySelector && event.target.querySelector( '.verena-field' );
			if ( field ) {
				remount( field );
			}
		} );
	} );

	// WooCommerce's checkout stays on the page after an error. When the error is the human check's own
	// (expired, or already used by an order that failed later), it needs a new check.
	if ( window.jQuery ) {
		window.jQuery( document.body ).on( 'checkout_error', () => {
			const field = document.querySelector( 'form.checkout .verena-field' );
			if ( field && document.querySelector( '.woocommerce-error [data-id="verena"], .woocommerce-NoticeGroup [data-id="verena"]' ) ) {
				remount( field );
			}
		} );
	}

	// --- Start ---------------------------------------------------------------------------------------------------

	// The "turn on JavaScript" message is for visitors without it.
	document.querySelectorAll( '.verena-noscript' ).forEach( ( el ) => el.remove() );

	const returned = new URLSearchParams( location.search ).get( 'verena_session' );
	if ( returned && /^[a-f0-9]{32}$/.test( returned ) ) {
		// Back from verifying in the App Clip: mount where the visitor was, with what they had typed.
		( cfg.drafts ? fetchDraft( returned ) : Promise.resolve( null ) ).then( ( draft ) => {
			const field = ( draft && fields.find( ( f ) => f.dataset.verenaId === draft.form ) ) || fields[ 0 ];
			const form = field.closest( 'form' );
			const restored = Boolean( draft && form && draft.fields && draft.fields.length );
			if ( restored ) {
				restore( form, draft.fields );
				showNotice( field, cfg.i18n.restored );
			}
			mount( field, { restored, returned: true } );
		} );
	} else if ( fields.length === 1 ) {
		mount( fields[ 0 ] );
	}
}() );
