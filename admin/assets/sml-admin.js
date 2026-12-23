/*
 * Smart Login settings page: saving, and the behaviour of its own fields and
 * tools. Tabs, menu, multi-selects, toasts and the chart come from slui-*.js,
 * which load after this file. Data and strings: window.SML_ADMIN.
 */
( function ( window, document ) {
	'use strict';

	var root = document.querySelector( '.slui' );
	var CFG = window.SML_ADMIN;
	if ( ! root || ! CFG ) { return; }
	var T = CFG.i18n;

	function $( sel, from ) { return ( from || root ).querySelector( sel ); }
	function $$( sel, from ) { return Array.prototype.slice.call( ( from || root ).querySelectorAll( sel ) ); }
	function byName( name ) { return $( '[data-sml-field][name="' + name + '"]' ); }
	function change( el ) { el.dispatchEvent( new Event( 'change', { bubbles: true } ) ); }
	function toast( text, type ) { window.SLUI.toast( text, { type: type || 'success' } ); }

	function status( el, text, ok ) {
		el.textContent = text;
		el.classList.toggle( 'is-ok', true === ok );
		el.classList.toggle( 'is-bad', false === ok );
	}

	/** REST call; resolves with the decoded answer and rejects on an HTTP error. */
	function rest( path, method, body ) {
		// Sites without pretty permalinks have the route inside a query string.
		var url = CFG.restUrl.replace( /\/$/, '' ) + ( CFG.restUrl.indexOf( '?' ) > -1 ? path.replace( '?', '&' ) : path );
		var opts = { method: method || 'GET', credentials: 'same-origin', headers: { 'X-WP-Nonce': CFG.restNonce } };
		if ( body ) {
			opts.headers[ 'Content-Type' ] = 'application/json';
			opts.body = JSON.stringify( body );
		}
		return fetch( url, opts ).then( function ( r ) {
			if ( ! r.ok ) { throw new Error( 'HTTP ' + r.status ); }
			return r.json();
		} );
	}

	/** admin-ajax call; resolves with the data of a successful answer. */
	function ajax( data ) {
		return fetch( window.ajaxurl, { method: 'POST', credentials: 'same-origin', body: new URLSearchParams( data ) } )
			.then( function ( r ) { return r.json(); } )
			.then( function ( res ) {
				if ( ! res || ! res.success ) { throw new Error( 'ajax' ); }
				return res.data;
			} );
	}

	function download( text, name, type ) {
		var a = document.createElement( 'a' );
		a.href = URL.createObjectURL( new Blob( [ text ], { type: type } ) );
		a.download = name;
		document.body.appendChild( a );
		a.click();
		a.remove();
		setTimeout( function () { URL.revokeObjectURL( a.href ); }, 1000 );
	}

	function readFile( input, done ) {
		var file = input.files && input.files[ 0 ];
		if ( ! file ) { return; }
		var reader = new FileReader();
		reader.onload = function () { done( String( reader.result || '' ) ); };
		reader.readAsText( file );
	}

	/* ── address hash ────────────────────────────────────────────────────
	   The menu keeps "#section". An inner tab writes its own id, and every id
	   that was a section of the older menu (#general, #sms, …) is an inner tab
	   now, so such links open the right place. */

	/** The section and inner tab a hash stands for, or null for a plain section. */
	function innerTab( hash ) {
		var panel = hash && document.getElementById( hash );
		var section = panel && panel.parentNode.closest( '.slui-app__content > .slui-tabpanel' );
		var tab = section && $( '[data-slui-tabs] > [aria-controls="' + hash + '"]', section );
		return tab ? { section: section.id, tab: tab } : null;
	}
	function setHash( id ) { window.history.replaceState( null, '', '#' + id ); }

	var asked = window.location.hash.slice( 1 );
	var target = /^[\w-]+$/.test( asked ) ? innerTab( asked ) : null;
	if ( target ) {
		// The kit opens the section in the hash and the inner tab marked as selected.
		target.tab.setAttribute( 'aria-selected', 'true' );
		setHash( target.section );
		window.addEventListener( 'load', function () { setHash( asked ); } );
	}
	window.addEventListener( 'hashchange', function () {
		var to = innerTab( window.location.hash.slice( 1 ) );
		if ( to ) {
			$( '#nav-' + to.section ).click();
			to.tab.click();
		}
	} );
	root.addEventListener( 'slui:tab', function ( e ) {
		if ( e.target.classList.contains( 'slui-tab' ) && e.target.offsetParent ) { setHash( e.detail.panel ); }
	} );

	/* ── fields: dependencies, unsaved changes, saving ───────────────── */

	var bar = document.getElementById( 'sml-savebar' );
	var saved = {};
	var dirty = {};

	function value( el ) { return 'checkbox' === el.type ? ( el.checked ? '1' : '0' ) : el.value; }

	function syncDeps() {
		$$( '[data-sml-master]' ).forEach( function ( master ) {
			var on = 'checkbox' === master.type ? master.checked : !! master.value;
			$$( '[data-sml-dep="' + master.getAttribute( 'data-sml-master' ) + '"]' ).forEach( function ( row ) {
				var want = row.getAttribute( 'data-sml-dep-value' );
				row.hidden = want ? want.split( ',' ).indexOf( master.value ) === -1 : ! on;
			} );
		} );
	}

	function drawBar() {
		var n = Object.keys( dirty ).length;
		bar.hidden = ! n;
		if ( n ) { $( '.slui-savebar__text', bar ).textContent = 1 === n ? T.unsavedOne : T.unsavedMany.replace( '%d', window.SLUI.formatNumber( n ) ); }
	}

	function mark( e ) {
		var el = e.target.closest( '[data-sml-field]' );
		if ( ! el ) { return; }
		var v = value( el );
		if ( v === saved[ el.name ] ) { delete dirty[ el.name ]; } else { dirty[ el.name ] = v; }
		drawBar();
		syncDeps();
	}
	root.addEventListener( 'input', mark );
	root.addEventListener( 'change', mark );

	$$( '[data-sml-field]' ).forEach( function ( el ) { saved[ el.name ] = value( el ); } );
	syncDeps();

	$( '[data-sml-save]' ).addEventListener( 'click', function () {
		var btn = this, sent = Object.assign( {}, dirty );
		btn.disabled = true;
		rest( '/settings', 'POST', sent ).then( function () {
			// A field edited while the request ran stays unsaved.
			Object.keys( sent ).forEach( function ( name ) {
				saved[ name ] = sent[ name ];
				if ( dirty[ name ] === sent[ name ] ) { delete dirty[ name ]; }
			} );
			drawBar();
			toast( T.saved );
		} ).catch( function () {
			toast( T.saveFailed, 'error' );
		} ).then( function () { btn.disabled = false; } );
	} );

	$( '[data-sml-discard]' ).addEventListener( 'click', function () {
		Object.keys( dirty ).forEach( function ( name ) {
			var el = byName( name );
			if ( 'checkbox' === el.type ) { el.checked = '1' === saved[ name ]; } else { el.value = saved[ name ]; }
		} );
		dirty = {};
		drawBar();
		syncDeps();
		redraw.forEach( function ( draw ) { draw(); } );
		toast( T.discarded, 'info' );
	} );

	window.addEventListener( 'beforeunload', function ( e ) {
		if ( Object.keys( dirty ).length ) { e.preventDefault(); e.returnValue = ''; }
	} );

	/** Functions that show the stored value of a custom control again. */
	var redraw = [];

	/* ── lists saved as comma-separated values ───────────────────────── */

	$$( '[data-sml-csv]' ).forEach( function ( list ) {
		var field = byName( list.getAttribute( 'data-sml-csv' ) );
		var ids = function () { return field.value.split( ',' ).map( function ( s ) { return s.trim(); } ).filter( Boolean ); };

		list.addEventListener( 'change', function () {
			var chosen = $$( 'option', list ).filter( function ( o ) { return o.selected; } ).map( function ( o ) { return o.value; } );
			var had = ids();
			// Items that stay keep their place; new ones go to the end.
			field.value = had.filter( function ( id ) { return chosen.indexOf( id ) > -1; } )
				.concat( chosen.filter( function ( id ) { return had.indexOf( id ) === -1; } ) ).join( ',' );
			change( field );
		} );
		redraw.push( function () {
			var now = ids();
			$$( 'option', list ).forEach( function ( o ) { o.selected = now.indexOf( o.value ) > -1; } );
			list.dispatchEvent( new Event( 'slui:sync' ) );
		} );
	} );

	/* ── appearance: design, colours, logo ───────────────────────────── */

	( function () {
		var picker = $( '[data-sml-designs]' );
		var design = byName( picker.getAttribute( 'data-sml-designs' ) );
		var colors = $$( '[data-sml-color]' );

		function draw() {
			$$( '[role="radio"]', picker ).forEach( function ( b ) { b.setAttribute( 'aria-checked', b.getAttribute( 'data-value' ) === design.value ? 'true' : 'false' ); } );
			colors.forEach( function ( row ) {
				var v = $( '[data-sml-field]', row ).value;
				$( '[type="color"]', row ).value = v || byName( row.getAttribute( 'data-auto' ) ).value;
				$( '[data-hex]', row ).textContent = v || T.automatic;
			} );
			picker.style.setProperty( '--dz-bg', byName( 'button_bg_color' ).value );
			picker.style.setProperty( '--dz-fg', byName( 'button_text_color' ).value );
		}
		function set( field, v ) { field.value = v; change( field ); draw(); }

		picker.addEventListener( 'click', function ( e ) {
			var b = e.target.closest( '[role="radio"]' );
			if ( b ) { set( design, b.getAttribute( 'data-value' ) ); }
		} );
		colors.forEach( function ( row ) {
			var field = $( '[data-sml-field]', row ), reset = $( '[data-reset]', row );
			$( '[type="color"]', row ).addEventListener( 'input', function () { set( field, this.value ); } );
			if ( reset ) { reset.addEventListener( 'click', function () { set( field, '' ); } ); }
		} );
		redraw.push( draw );
		draw();
	} )();

	$$( '[data-sml-image]' ).forEach( function ( box ) {
		var field = $( '[data-sml-field]', box ), img = $( 'img', box ), remove = $( '[data-remove]', box );
		var urls = {}, frame;
		urls[ field.value ] = img.getAttribute( 'src' );

		function draw() {
			var url = urls[ field.value ];
			if ( url ) { img.src = url; }
			img.hidden = remove.hidden = ! url;
		}
		$( '[data-pick]', box ).addEventListener( 'click', function () {
			if ( ! frame ) {
				frame = window.wp.media( { title: box.getAttribute( 'data-sml-image' ), library: { type: 'image' }, multiple: false } );
				frame.on( 'select', function () {
					var a = frame.state().get( 'selection' ).first().toJSON();
					urls[ a.id ] = a.sizes && a.sizes.medium ? a.sizes.medium.url : a.url;
					field.value = a.id;
					change( field );
					draw();
				} );
			}
			frame.open();
		} );
		remove.addEventListener( 'click', function () { field.value = '0'; change( field ); draw(); } );
		redraw.push( draw );
	} );

	/* ── copy buttons ────────────────────────────────────────────────── */

	function copy( text ) {
		if ( window.navigator.clipboard ) { return window.navigator.clipboard.writeText( text ); }
		// Pages without HTTPS have no clipboard API.
		var ta = document.createElement( 'textarea' );
		ta.value = text;
		ta.style.position = 'fixed';
		document.body.appendChild( ta );
		ta.select();
		var ok = document.execCommand( 'copy' );
		ta.remove();
		return ok ? Promise.resolve() : Promise.reject( new Error( 'copy' ) );
	}
	root.addEventListener( 'click', function ( e ) {
		var b = e.target.closest( '[data-sml-copy]' );
		if ( b ) { copy( b.getAttribute( 'data-sml-copy' ) ).then( function () { toast( T.copied ); }, function () { toast( T.failed, 'error' ); } ); }
	} );

	/* ── Google client file ──────────────────────────────────────────── */

	document.getElementById( 'sml-google-json' ).addEventListener( 'change', function () {
		var note = document.getElementById( 'sml-google-json-status' );
		readFile( this, function ( text ) {
			var data = null;
			try { data = JSON.parse( text ); } catch ( e ) { /* reported below */ }
			var client = data && ( data.web || data.installed );
			if ( ! client || ! client.client_id || ! client.client_secret ) { status( note, T.badGoogle, false ); return; }
			[ 'client_id', 'client_secret' ].forEach( function ( key ) {
				var field = byName( 'google_' + key );
				field.value = client[ key ];
				change( field );
			} );
			status( note, T.googleFilled, true );
		} );
	} );

	/* ── SMS and email: preview and test ─────────────────────────────── */

	( function () {
		var out = document.getElementById( 'sml-sms-preview' );
		if ( ! out ) { return; }
		function draw() {
			var text = byName( 'sms_message' ).value.replace( /<[^>]*>/g, '' ).replace( /\r\n?/g, '\n' ).slice( 0, 280 );
			var site = ( byName( 'sms_site' ).value.trim() || out.dataset.site ).replace( /^https?:\/\//i, '' ).replace( /\/+$/, '' );
			if ( ! /\{code\}|%code%/.test( text ) ) { text += '\n{code}'; }
			var values = { '{code}': '123456', '%code%': '123456', '{site}': site, '{site_name}': out.dataset.name, '{expiry_minutes}': out.dataset.minutes };
			out.textContent = text.replace( /\{code\}|%code%|\{site\}|\{site_name\}|\{expiry_minutes\}/g, function ( key ) { return values[ key ]; } );
		}
		root.addEventListener( 'input', function ( e ) { if ( /^sms_(message|site)$/.test( e.target.name ) ) { draw(); } } );
		redraw.push( draw );
		draw();
	} )();

	$$( '[data-sml-test]' ).forEach( function ( btn ) {
		btn.addEventListener( 'click', function () {
			var kind = btn.getAttribute( 'data-sml-test' );
			var note = $( '.sml-status', btn.closest( '.slui-control' ) );
			btn.disabled = true;
			status( note, T.sending );
			rest( '/test-' + kind, 'POST', 'sms' === kind ? { phone: document.getElementById( 'sml-test-sms-number' ).value } : {} )
				.then( function ( d ) { status( note, d.message, !! d.sent ); } )
				.catch( function () { status( note, T.failed, false ); } )
				.then( function () { btn.disabled = false; } );
		} );
	} );

	root.addEventListener( 'click', function ( e ) {
		var btn = e.target.closest( '[data-sml-email-preview]' );
		if ( ! btn ) { return; }
		var type = btn.getAttribute( 'data-sml-email-preview' ), dialog = document.getElementById( 'sml-email-preview' );
		var text = function ( part ) { var f = byName( type + '_' + part ); return f ? f.value : ''; };
		btn.disabled = true;
		ajax( { action: 'sml_email_preview', nonce: CFG.previewNonce, type: type, subject: text( 'subject' ), body: text( 'body' ) } )
			.then( function ( d ) {
				btn.disabled = false; // Focus can only return to an enabled button.
				btn.focus();
				$( 'iframe', dialog ).srcdoc = d.html;
				dialog.showModal();
			} )
			.catch( function () { btn.disabled = false; toast( T.failed, 'error' ); } );
	} );

	/* ── users table ─────────────────────────────────────────────────── */

	( function () {
		var box = document.getElementById( 'sml-users' );
		var body = $( 'tbody', box ), pager = $( '[data-users-pager]', box ), count = $( '[data-users-count]', box );
		var state = { search: '', status: '', customer: '', window: '', orderby: 'registered', order: 'desc', page: 1 };
		var timer, request = 0;

		function arrows() {
			$$( 'th[data-sort]', box ).forEach( function ( th ) {
				th.setAttribute( 'aria-sort', th.dataset.sort !== state.orderby ? 'none' : 'asc' === state.order ? 'ascending' : 'descending' );
			} );
		}
		function load() {
			var mine = ++request;
			body.setAttribute( 'aria-busy', 'true' );
			arrows();
			return ajax( Object.assign( { action: 'sml_users_table', nonce: box.dataset.nonce }, state ) ).then( function ( d ) {
				if ( mine !== request ) { return; } // A later search is already on its way.
				body.innerHTML = d.tbody;
				pager.innerHTML = d.pager;
				count.textContent = d.count || '';
			} ).catch( function () {
				if ( mine === request ) { toast( T.failed, 'error' ); }
			} ).then( function () { if ( mine === request ) { body.removeAttribute( 'aria-busy' ); } } );
		}

		box.addEventListener( 'input', function ( e ) {
			if ( ! e.target.matches( '[data-filter="search"]' ) ) { return; }
			state.search = e.target.value;
			state.page = 1;
			clearTimeout( timer );
			timer = setTimeout( load, 350 );
		} );
		box.addEventListener( 'change', function ( e ) {
			if ( ! e.target.matches( 'select[data-filter]' ) ) { return; }
			state[ e.target.dataset.filter ] = e.target.value;
			state.page = 1;
			load();
		} );
		box.addEventListener( 'click', function ( e ) {
			var sort = e.target.closest( '.slui-sort' ), page = e.target.closest( '[data-page]' );
			if ( sort ) {
				var key = sort.parentNode.dataset.sort;
				state.order = state.orderby === key && 'desc' === state.order ? 'asc' : 'desc';
				state.orderby = key;
				state.page = 1;
				load();
			} else if ( page ) {
				state.page = parseInt( page.dataset.page, 10 );
				load().then( function () { var now = $( '[aria-current="page"]', pager ); if ( now ) { now.focus(); } } );
			}
		} );
		arrows();
	} )();

	/* ── logs ────────────────────────────────────────────────────────── */

	var loadLogs = ( function () {
		var body = document.getElementById( 'sml-logs-body' ), filter = document.getElementById( 'sml-logs-filter' ), meta = document.getElementById( 'sml-logs-meta' );

		function get( limit ) {
			var v = filter.value;
			return rest( '/logs?limit=' + limit + ( 'errors' === v ? '&only=errors' : v ? '&channel=' + encodeURIComponent( v ) : '' ) );
		}
		function cell( label, content ) {
			var td = document.createElement( 'td' );
			td.setAttribute( 'data-label', label );
			td.append( content );
			return td;
		}
		function el( tag, text, cls ) {
			var node = document.createElement( tag );
			node.textContent = text;
			if ( cls ) { node.className = cls; }
			return node;
		}
		function draw( entries ) {
			body.textContent = '';
			entries.forEach( function ( e ) {
				var bad = 'error' === e.level, tr = document.createElement( 'tr' ), time = el( 'bdi', e.time ), text = el( 'bdi', e.message );
				time.dir = text.dir = 'ltr';
				tr.append(
					cell( T.logTime, time ),
					cell( T.logLevel, el( 'span', bad ? T.problem : T.ok, 'slui-badge ' + ( bad ? 'slui-badge--danger' : 'slui-badge--success' ) ) ),
					cell( T.logChannel, e.channel || '—' ),
					cell( T.logMessage, text )
				);
				body.append( tr );
			} );
			if ( ! entries.length ) {
				var row = el( 'tr', '', 'slui-table__empty' ), only = el( 'td', T.logEmpty );
				only.colSpan = 4;
				row.append( only );
				body.append( row );
			}
		}
		function load() {
			return get( 200 ).then( function ( d ) {
				draw( d.entries || [] );
				meta.textContent = window.SLUI.formatNumber( Math.round( ( d.size || 0 ) / 1024 ) ) + ' KB';
			} ).catch( function () { meta.textContent = T.logFailed; } );
		}

		filter.addEventListener( 'change', load );
		document.getElementById( 'sml-logs-refresh' ).addEventListener( 'click', load );
		document.getElementById( 'sml-logs-clear' ).addEventListener( 'click', function () {
			if ( window.confirm( T.logConfirm ) ) { rest( '/logs/clear', 'POST' ).then( load, function () { toast( T.failed, 'error' ); } ); }
		} );
		document.getElementById( 'sml-logs-download' ).addEventListener( 'click', function () {
			get( 2000 ).then( function ( d ) {
				var lines = ( d.entries || [] ).map( function ( e ) { return '[' + e.time + '] [' + e.level.toUpperCase() + '] [' + e.channel + '] ' + e.message; } );
				download( lines.join( '\n' ) + '\n', 'smart-login-log.txt', 'text/plain' );
			} ).catch( function () { toast( T.failed, 'error' ); } );
		} );
		return load;
	} )();

	/* ── import and export ───────────────────────────────────────────── */

	( function () {
		var ex = document.getElementById( 'sml-export-btn' ), exNote = document.getElementById( 'sml-export-status' );
		var im = document.getElementById( 'sml-import-btn' ), imNote = document.getElementById( 'sml-import-status' ), json = document.getElementById( 'sml-import-json' );

		ex.addEventListener( 'click', function () {
			ex.disabled = true;
			status( exNote, '' );
			rest( '/export', 'POST' ).then( function ( d ) {
				if ( ! d.json ) { throw new Error( 'export' ); }
				download( d.json, d.filename || 'smart-login-settings.json', 'application/json' );
				status( exNote, T.downloaded, true );
			} ).catch( function () { status( exNote, T.exportFailed, false ); } ).then( function () { ex.disabled = false; } );
		} );
		document.getElementById( 'sml-import-file' ).addEventListener( 'change', function () {
			readFile( this, function ( text ) { json.value = text; } );
		} );
		im.addEventListener( 'click', function () {
			im.disabled = true;
			status( imNote, T.importing );
			rest( '/import', 'POST', { json: json.value } ).then( function ( d ) {
				status( imNote, d.message || T.importFailed, !! d.ok );
				if ( d.ok ) {
					dirty = {}; // The imported settings replace whatever was being edited.
					setTimeout( function () { window.location.reload(); }, 900 );
				}
			} ).catch( function () { status( imNote, T.failed, false ); } ).then( function () { im.disabled = false; } );
		} );
	} )();

	/* ── content drawn when its section opens ────────────────────────── */

	root.addEventListener( 'slui:section', function ( e ) {
		var chart = document.getElementById( 'sml-chart' );
		if ( 'logs' === e.detail.id ) { loadLogs(); }
		if ( 'dashboard' === e.detail.id && ! chart.firstChild ) {
			window.SLUI.barChart( chart, { rows: JSON.parse( chart.dataset.rows ), name: chart.dataset.name, okLabel: chart.dataset.value, tableLabel: chart.dataset.table, headLabel: chart.dataset.head } );
		}
	} );
} )( window, document );
