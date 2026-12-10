/**
 * Fairwhirl front end: teaser, wheel dialog, reminder bar. No libraries.
 * The result always comes from the server; this script only animates to it.
 */
( function () {
	'use strict';

	var C = window.fairwhirlConfig;
	if ( ! C || ! document.querySelector ) {
		return;
	}

	var KEY = 'fairwhirl_v1';
	var T = C.text;
	var D = C.display;
	var NS = 'http://www.w3.org/2000/svg';
	var now = function () {
		return Date.now();
	};
	var reduced = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
	var mobile = window.matchMedia && window.matchMedia( '(max-width: 767px)' ).matches;
	var state = load();
	var root, dialog, svg, lastFocus, token, tokenAt, odds, opening, rotation = 0, opened = false, busy = false, cssReady = false, timer;
	// True once the wheel has opened or been closed on this page: the automatic triggers then stay quiet.
	var autoDone = false;

	function load() {
		try {
			return JSON.parse( window.localStorage.getItem( KEY ) ) || {};
		} catch ( e ) {
			return {};
		}
	}
	function save() {
		try {
			window.localStorage.setItem( KEY, JSON.stringify( state ) );
		} catch ( e ) {}
	}
	function sess( k, v ) {
		try {
			if ( undefined === v ) {
				return window.sessionStorage.getItem( 'fairwhirl_' + k );
			}
			window.sessionStorage.setItem( 'fairwhirl_' + k, v );
		} catch ( e ) {}
		return null;
	}
	function fmt( s, v ) {
		// A function, so a "$" in a label is never read as a replacement pattern.
		return String( s ).replace( '%s', function () {
			return v;
		} );
	}
	function el( tag, cls, text ) {
		var n = document.createElement( tag );
		if ( cls ) {
			n.className = cls;
		}
		if ( undefined !== text ) {
			n.textContent = text;
		}
		return n;
	}
	function svgEl( tag, attrs ) {
		var n = document.createElementNS( NS, tag );
		Object.keys( attrs ).forEach( function ( k ) {
			n.setAttribute( k, attrs[ k ] );
		} );
		return n;
	}
	function api( path, body ) {
		var headers = { 'Content-Type': 'application/json' };
		if ( C.nonce ) {
			headers[ 'X-WP-Nonce' ] = C.nonce;
		}
		return fetch( C.rest + path, {
			method: 'POST',
			credentials: 'same-origin',
			headers: headers,
			body: JSON.stringify( body || {} ),
		} ).then( function ( r ) {
			return r.json().then( function ( j ) {
				j = j || {};
				j.httpStatus = r.status;
				return j;
			} );
		} );
	}
	function css( cb ) {
		if ( cssReady ) {
			cb();
			return;
		}
		var link = el( 'link' );
		link.rel = 'stylesheet';
		link.href = C.css;
		link.onload = link.onerror = function () {
			cssReady = true;
			cb();
		};
		document.head.appendChild( link );
	}
	function lum( hex ) {
		var h = String( hex ).replace( '#', '' );
		if ( 3 === h.length ) {
			h = h[ 0 ] + h[ 0 ] + h[ 1 ] + h[ 1 ] + h[ 2 ] + h[ 2 ];
		}
		var v = parseInt( h, 16 ) || 0;
		return ( 0.299 * ( ( v >> 16 ) & 255 ) + 0.587 * ( ( v >> 8 ) & 255 ) + 0.114 * ( v & 255 ) ) / 255;
	}
	function on( hex ) {
		return lum( hex ) > 0.62 ? '#1d2330' : '#fff';
	}
	function vars( n ) {
		var g = C.design, st = n.style;
		st.setProperty( '--fwhl-btn', g.button );
		st.setProperty( '--fwhl-btn-text', g.buttonText );
		st.setProperty( '--fwhl-ink', g.ink );
		st.setProperty( '--fwhl-on-ink', on( g.ink ) );
		st.setProperty( '--fwhl-bg', g.bg );
		st.setProperty( '--fwhl-text', g.text );
		st.setProperty( '--fwhl-panel', g.panel );
		st.setProperty( '--fwhl-radius', g.radius + 'px' );
		st.setProperty( '--fwhl-ov', g.overlay / 100 );
		n.setAttribute( 'dir', C.rtl ? 'rtl' : 'ltr' );
	}
	function left( exp ) {
		var s = Math.max( 0, Math.floor( exp - now() / 1000 ) );
		var h = Math.floor( s / 3600 ), m = Math.floor( ( s % 3600 ) / 60 ), x = s % 60;
		var pad = function ( v ) {
			return ( v < 10 ? '0' : '' ) + v;
		};
		return ( h > 47 ? fmt( T.days, Math.floor( h / 24 ) ) + ' ' + pad( h % 24 ) : pad( h ) ) + ':' + pad( m ) + ':' + pad( x );
	}
	function tick() {
		if ( timer ) {
			return;
		}
		timer = setInterval( function () {
			var nodes = document.querySelectorAll( '[data-fwhl-exp]' );
			nodes.forEach( function ( n ) {
				n.textContent = fmt( T.expiresIn, left( +n.getAttribute( 'data-fwhl-exp' ) ) );
			} );
			if ( state.code && state.exp * 1000 < now() ) {
				state.code = null;
				save();
				removeBar();
			}
		}, 1000 );
	}
	function hasCode() {
		return !! ( state.code && state.exp && state.exp * 1000 > now() );
	}

	/* ---------- Wheel ---------- */

	// Six wheel styles. Slice i is centred at i * (360 / n) degrees, clockwise from the top, where the pointer sits.
	var WHEELS = {
		halo: { sw: 3, stroke: '#fff', big: 24, dark: '', light: '#fff', ptr: 'drop' },
		aurora: { sw: 1.4, stroke: 'rgba(255,255,255,.34)', big: 26, grad: 1, dark: '#1d2330', light: '#fff', ptr: 'drop' },
		maison: { sw: 0.9, stroke: '#b8935a', big: 25, dark: '#171512', light: '#dcbc82', ptr: 'needle' },
		clay: { sw: 5, stroke: '#fff', big: 25, dark: '#3a2a26', light: '#fff', ptr: 'drop' },
		neon: { sw: 2, big: 22, tube: 1, gap: 1.7, inner: 36, r: 177, ptr: 'tri' },
		pop: { sw: 3, stroke: '#111', big: 27, dark: '#111', light: '#fff', ptr: 'tri' },
	};
	var uid = 0;
	function style() {
		return WHEELS[ C.design.wheel ] || WHEELS.halo;
	}
	function pt( r, deg ) {
		var a = ( deg * Math.PI ) / 180;
		return ( r * Math.sin( a ) ).toFixed( 2 ) + ' ' + ( -r * Math.cos( a ) ).toFixed( 2 );
	}
	function arc( r0, r1, a0, a1 ) {
		var big = a1 - a0 > 180 ? 1 : 0, out = 'L' + pt( r1, a0 ) + 'A' + r1 + ' ' + r1 + ' 0 ' + big + ' 1 ' + pt( r1, a1 );
		return r0 ? 'M' + pt( r0, a0 ) + out + 'L' + pt( r0, a1 ) + 'A' + r0 + ' ' + r0 + ' 0 ' + big + ' 0 ' + pt( r0, a0 ) + 'Z' : 'M0 0' + out + 'Z';
	}
	function rgb( hex ) {
		var h = String( hex ).replace( '#', '' );
		if ( 3 === h.length ) {
			h = h[ 0 ] + h[ 0 ] + h[ 1 ] + h[ 1 ] + h[ 2 ] + h[ 2 ];
		}
		var v = parseInt( h, 16 ) || 0;
		return [ ( v >> 16 ) & 255, ( v >> 8 ) & 255, v & 255 ];
	}
	function mix( a, b, w ) {
		var x = rgb( a ), y = rgb( b );
		return '#' + [ 0, 1, 2 ].map( function ( i ) {
			return ( '0' + Math.round( x[ i ] + ( y[ i ] - x[ i ] ) * w ).toString( 16 ) ).slice( -2 );
		} ).join( '' );
	}
	// Text colour on a slice: the shop's own choice, or the one the wheel style reads best with.
	function labelColor( w, fill ) {
		var g = C.design;
		if ( w.tube ) {
			return lum( fill ) < 0.45 ? mix( fill, '#ffffff', 0.55 ) : fill;
		}
		if ( g.sliceText ) {
			return g.sliceText;
		}
		if ( lum( fill ) > 0.62 ) {
			return w.dark || ( lum( g.ink ) > 0.5 ? '#202020' : mix( g.ink, '#000000', 0.38 ) );
		}
		return w.light;
	}
	function text( parent, cls, value, size, y ) {
		var t = svgEl( 'text', { class: cls, y: y, 'text-anchor': 'middle', 'font-size': size.toFixed( 1 ) } );
		t.textContent = value;
		parent.appendChild( t );
		return t;
	}
	function drawWheel( gone ) {
		var w = style(), n = C.slices.length, seg = 360 / n, r1 = w.r || 180, id = 'fwhl-g' + ( ++uid );
		var s = svgEl( 'svg', { viewBox: '-220 -220 440 440', class: 'fwhl-svg', 'aria-hidden': 'true', focusable: 'false' } );
		var defs = svgEl( 'defs', {} );
		s.appendChild( defs );
		C.slices.forEach( function ( sl, i ) {
			var isGone = gone && gone[ i ], fill = isGone ? '#9aa0a6' : sl.color, label = isGone ? T.gone : sl.label, gap = n > 1 ? w.gap || 0 : 0;
			var grp = svgEl( 'g', { class: 'fwhl-sl', 'data-i': i, 'data-label': label, color: fill } );
			var paint = fill;
			if ( w.grad ) {
				var gr = svgEl( 'radialGradient', { id: id + i, gradientUnits: 'userSpaceOnUse', cx: 0, cy: 0, r: r1 } );
				[ [ 0.12, 0.5 ], [ 0.7, 1 ], [ 1, 1 ] ].forEach( function ( x ) {
					gr.appendChild( svgEl( 'stop', { offset: x[ 0 ], 'stop-color': fill, 'stop-opacity': x[ 1 ] } ) );
				} );
				defs.appendChild( gr );
				paint = 'url(#' + id + i + ')';
			}
			var d = 1 === n ?
				'M0 ' + -r1 + 'A' + r1 + ' ' + r1 + ' 0 1 1 0 ' + r1 + 'A' + r1 + ' ' + r1 + ' 0 1 1 0 ' + -r1 + 'Z' :
				arc( w.inner || 0, r1, ( i - 0.5 ) * seg + gap, ( i + 0.5 ) * seg - gap );
			grp.appendChild( svgEl( 'path', {
				d: d,
				fill: paint,
				'fill-opacity': w.tube ? 0.1 : 1,
				stroke: w.tube ? fill : w.stroke,
				'stroke-width': w.sw,
				'stroke-linejoin': 'round',
			} ) );
			var box = svgEl( 'g', { fill: labelColor( w, fill ) } );
			var words = String( label ).split( ' ' ), last = words[ words.length - 1 ], t;
			if ( n > 8 ) {
				// Many slices: one line along the radius.
				var along = Math.max( 8, Math.min( 17, 104 / ( Math.max( 4, label.length ) * 0.6 ), ( 2 * Math.PI * 118 / n ) * 0.52 ) );
				box.setAttribute( 'transform', 'rotate(' + ( i * seg - 90 ) + ')' );
				t = text( box, 'fwhl-lb', label, along, 0 );
				t.setAttribute( 'x', 118 );
				t.setAttribute( 'dominant-baseline', 'central' );
			} else {
				// Few slices: across the slice, the last word small underneath (10% over OFF).
				var wide = Math.min( 150, 2 * 134 * Math.sin( Math.PI / Math.max( n, 2 ) ) * 0.94 );
				var two = words.length > 1 && ! /\d/.test( last ) && ! isGone;
				var big = two ? words.slice( 0, -1 ).join( ' ' ) : label;
				box.setAttribute( 'transform', 'rotate(' + ( i * seg ) + ')' );
				t = text( box, 'fwhl-lb', big, Math.max( 8, Math.min( w.big, wide / ( Math.max( 2, big.length ) * 0.64 ) ) ), two ? -134 : -126 );
				if ( two ) {
					box.appendChild( document.createTextNode( ' ' ) );
					text( box, 'fwhl-ls', last, Math.max( 6, Math.min( 9.5, ( wide * 0.86 ) / ( last.length * 0.84 ) ) ), -117 );
				}
			}
			if ( isGone ) {
				t.setAttribute( 'text-decoration', 'line-through' );
			}
			grp.appendChild( box );
			s.appendChild( grp );
		} );
		return s;
	}
	// The part of the wheel that does not turn: rim, rings and lights.
	function drawDeco() {
		var g = C.design, k, s = svgEl( 'svg', { viewBox: '-220 -220 440 440', class: 'fwhl-deco', 'aria-hidden': 'true', focusable: 'false' } );
		var ring = function ( r, stroke, width, opacity ) {
			s.appendChild( svgEl( 'circle', { r: r, fill: 'none', stroke: stroke, 'stroke-width': width, 'stroke-opacity': undefined === opacity ? 1 : opacity } ) );
		};
		var dot = function ( r, deg, size, fill, cls ) {
			var p = pt( r, deg ).split( ' ' );
			return s.appendChild( svgEl( 'circle', { cx: p[ 0 ], cy: p[ 1 ], r: size, fill: fill, class: cls || '' } ) );
		};
		switch ( g.wheel ) {
			case 'aurora':
				var id = 'fwhl-r' + ( ++uid ), defs = svgEl( 'defs', {} ), lg = svgEl( 'linearGradient', { id: id, x1: 0, y1: 0, x2: 1, y2: 1 } );
				[ [ 0, '#67e8f9' ], [ 0.5, '#a78bfa' ], [ 1, '#f472b6' ] ].forEach( function ( x ) {
					lg.appendChild( svgEl( 'stop', { offset: x[ 0 ], 'stop-color': x[ 1 ] } ) );
				} );
				defs.appendChild( lg );
				s.appendChild( defs );
				ring( 190, 'url(#' + id + ')', 5 );
				ring( 203, '#fff', 1, 0.2 );
				break;
			case 'maison':
				ring( 185, '#b8935a', 1.6 );
				ring( 206, '#b8935a', 0.8, 0.75 );
				for ( k = 0; k < 80; k++ ) {
					var long = 5 === k % 10;
					s.appendChild( svgEl( 'line', { x1: 0, y1: long ? -188 : -191, x2: 0, y2: long ? -203 : -198, stroke: '#b8935a', 'stroke-width': long ? 1.6 : 0.7, 'stroke-opacity': long ? 1 : 0.7, transform: 'rotate(' + k * 4.5 + ')' } ) );
				}
				break;
			case 'neon':
				ring( 199, '#11142a', 20 );
				ring( 209.5, '#2a3052', 1 );
				ring( 188.5, '#2a3052', 1 );
				for ( k = 0; g.lights && k < 24; k++ ) {
					dot( 199, k * 15 + 7.5, 3.4, k % 2 ? '#ff4fd8' : '#2ee6ff', 'fwhl-bulb' ).style.setProperty( '--fwhl-k', k );
				}
				break;
			case 'pop':
				ring( 185, '#111', 11 );
				for ( k = 0; g.lights && k < 12; k++ ) {
					dot( 185, k * 30 + 15, 3, '#ffde59', 'fwhl-bulb' ).style.setProperty( '--fwhl-k', k );
				}
				break;
			case 'clay':
				break;
			default:
				ring( 187, '#fff', 13 );
				[ [ 214, 0.24 ], [ 242, 0.14 ], [ 272, 0.08 ] ].forEach( function ( x ) {
					ring( x[ 0 ], g.ink, 1, x[ 1 ] );
				} );
		}
		return s;
	}
	function pointer() {
		var g = C.design, kind = style().ptr, p, box = el( 'div', 'fwhl-pointer' );
		var path = function ( d, fill, stroke, width ) {
			p.appendChild( svgEl( 'path', { d: d, fill: fill, stroke: stroke, 'stroke-width': width, 'stroke-linejoin': 'round' } ) );
		};
		if ( 'tri' === kind ) {
			p = svgEl( 'svg', { viewBox: '0 0 40 44' } );
			path( 'M5 4h30a2 2 0 0 1 1.7 3L21.8 39a2 2 0 0 1-3.6 0L3.3 7A2 2 0 0 1 5 4z', 'neon' === g.wheel ? '#ff4fd8' : '#ff5a5f', 'neon' === g.wheel ? '#ffd1f5' : '#111', 'neon' === g.wheel ? 2 : 3 );
		} else if ( 'needle' === kind ) {
			p = svgEl( 'svg', { viewBox: '0 0 24 46' } );
			path( 'M12 45L2 12a10 10 0 0 1 20 0z', '#d2b274', '#171512', 1 );
			p.appendChild( svgEl( 'circle', { cx: 12, cy: 12, r: 3, fill: '#171512' } ) );
		} else {
			var white = 'aurora' === g.wheel;
			p = svgEl( 'svg', { viewBox: '0 0 40 52' } );
			path( 'M20 50C14 38 3 30 3 18a17 17 0 0 1 34 0c0 12-11 20-17 32z', white ? '#fff' : g.ink, white ? 'none' : '#fff', white ? 0 : 3.5 );
			p.appendChild( svgEl( 'circle', { cx: 20, cy: 18, r: 6, fill: white ? '#8b5cf6' : '#fff' } ) );
		}
		p.setAttribute( 'aria-hidden', 'true' );
		p.setAttribute( 'focusable', 'false' );
		box.appendChild( p );
		return box;
	}
	function hub() {
		var g = C.design, h = el( 'div', 'fwhl-hub' );
		h.setAttribute( 'aria-hidden', 'true' );
		if ( g.logo ) {
			var img = el( 'img', 'fwhl-logo' );
			img.src = g.logo;
			img.alt = '';
			h.appendChild( img );
		} else if ( 'maison' === g.wheel ) {
			var star = svgEl( 'svg', { viewBox: '0 0 24 24' } );
			star.appendChild( svgEl( 'path', { d: 'M12 1l2.2 8.8L23 12l-8.8 2.2L12 23l-2.2-8.8L1 12l8.8-2.2z', fill: 'currentColor' } ) );
			h.appendChild( star );
		} else {
			h.appendChild( el( 'span', '', T.hub ) );
		}
		// A click on the middle of the wheel does the same as the button.
		h.addEventListener( 'click', function () {
			var b = dialog.querySelector( '.fwhl-form .fwhl-btn' );
			if ( b && ! dialog.querySelector( '.fwhl-main' ).hidden ) {
				b.click();
			}
		} );
		return h;
	}
	function spinTo( index, done ) {
		var n = C.slices.length, seg = 360 / n, wrap = svg.parentNode, ptr = wrap.querySelector( '.fwhl-pointer' );
		var target = ( ( -index * seg + ( Math.random() - 0.5 ) * seg * 0.6 ) % 360 + 360 ) % 360;
		var from = rotation, to = from + ( ( target - ( ( from % 360 ) + 360 ) % 360 + 360 ) % 360 ) + ( reduced ? 0 : 5 * 360 );
		var dur = C.design.spin * 1000, t0 = 0, last = Math.floor( ( from + seg / 2 ) / seg ), kick = 0, finished = false;
		var end = function () {
			if ( finished ) {
				return;
			}
			finished = true;
			rotation = to;
			svg.style.transform = 'rotate(' + to + 'deg)';
			ptr.style.setProperty( '--fwhl-kick', 0 );
			wrap.classList.remove( 'fwhl-spinning' );
			wrap.classList.add( 'fwhl-done' );
			var win = svg.querySelector( '.fwhl-sl[data-i="' + index + '"]' );
			if ( win ) {
				win.classList.add( 'fwhl-hit' );
			}
			setTimeout( done, reduced ? 0 : 450 );
		};
		if ( reduced ) {
			end();
			return;
		}
		wrap.classList.add( 'fwhl-spinning' );
		// The pointer flicks each time a slice edge passes under it, slower and slower.
		var step = function ( ts ) {
			if ( finished ) {
				return;
			}
			t0 = t0 || ts;
			var t = Math.min( 1, ( ts - t0 ) / dur ), cur = from + ( to - from ) * ( 1 - Math.pow( 1 - t, 4 ) ), idx = Math.floor( ( cur + seg / 2 ) / seg );
			svg.style.transform = 'rotate(' + cur.toFixed( 2 ) + 'deg)';
			if ( idx !== last ) {
				last = idx;
				kick = 1;
			}
			kick *= 0.86;
			ptr.style.setProperty( '--fwhl-kick', ( kick * 24 ).toFixed( 1 ) );
			if ( t < 1 ) {
				window.requestAnimationFrame( step );
			} else {
				end();
			}
		};
		window.requestAnimationFrame( step );
		// A hidden tab pauses the animation: the result must still arrive.
		setTimeout( end, dur + 1500 );
	}
	function confetti() {
		if ( reduced || ! C.design.confetti ) {
			return;
		}
		var box = el( 'div', 'fwhl-confetti' );
		for ( var i = 0; i < 60; i++ ) {
			var b = el( 'i' );
			b.style.left = ( Math.random() * 100 ).toFixed( 1 ) + '%';
			b.style.background = C.slices[ i % C.slices.length ].color;
			b.style.animationDelay = ( Math.random() * 0.5 ).toFixed( 2 ) + 's';
			b.style.setProperty( '--fwhl-dx', ( Math.random() * 200 - 100 ).toFixed( 0 ) + 'px' );
			b.style.setProperty( '--fwhl-rot', ( Math.random() * 900 - 450 ).toFixed( 0 ) + 'deg' );
			box.appendChild( b );
		}
		root.appendChild( box );
		setTimeout( function () {
			box.remove();
		}, 3600 );
	}

	/* ---------- Dialog ---------- */

	function build() {
		var g = C.design, halo = 'halo' === g.popup;
		root = el( 'div', 'fwhl-root fwhl-p-' + g.popup + ' fwhl-s-' + g.side + ' fwhl-f-' + g.font + ( g.blur ? ' fwhl-blur' : '' ) );
		vars( root );
		var overlay = el( 'div', 'fwhl-overlay' );
		overlay.addEventListener( 'click', close );
		dialog = el( 'div', 'fwhl-dialog' );
		dialog.setAttribute( 'role', 'dialog' );
		dialog.setAttribute( 'aria-modal', 'true' );
		dialog.setAttribute( 'aria-labelledby', 'fwhl-h' );
		dialog.tabIndex = -1;

		var x = el( 'button', 'fwhl-x' );
		x.type = 'button';
		x.setAttribute( 'aria-label', T.close );
		var cross = svgEl( 'svg', { viewBox: '0 0 16 16', 'aria-hidden': 'true', focusable: 'false' } );
		cross.appendChild( svgEl( 'path', { d: 'M2 2l12 12M14 2L2 14', stroke: 'currentColor', 'stroke-width': 2, 'stroke-linecap': 'round' } ) );
		x.appendChild( cross );
		x.addEventListener( 'click', close );

		var stage = el( 'div', 'fwhl-stage' );
		var wrap = el( 'div', 'fwhl-wheel fwhl-w-' + g.wheel );
		svg = drawWheel( null );
		wrap.appendChild( svg );
		wrap.appendChild( drawDeco() );
		wrap.appendChild( hub() );
		wrap.appendChild( pointer() );
		stage.appendChild( wrap );

		var body = el( 'div', 'fwhl-body' );
		var main = el( 'div', 'fwhl-main' );
		if ( false !== C.form.badge && T.badge ) {
			main.appendChild( el( 'p', 'fwhl-eb', T.badge ) );
		}
		var h = el( 'h2', 'fwhl-h' );
		h.id = 'fwhl-h';
		// Words between stars in the heading are highlighted.
		String( T.heading ).split( '*' ).forEach( function ( part, i ) {
			if ( part ) {
				h.appendChild( i % 2 ? el( 'em', '', part ) : document.createTextNode( part ) );
			}
		} );
		main.appendChild( h );
		main.appendChild( el( 'p', 'fwhl-p', T.text ) );

		var form = el( 'form', 'fwhl-form' );
		form.noValidate = true;
		if ( C.form.name ) {
			form.appendChild( field( 'text', 'name', T.name, 'given-name', false ) );
		}
		var row = el( 'div', 'fwhl-row' );
		row.appendChild( field( 'email', 'email', T.email, 'email', true ) );
		form.appendChild( row );
		var btn = el( 'button', 'fwhl-btn', T.button );
		btn.type = 'submit';
		// Halo keeps the button inside the email field; the others put it under the checkbox.
		if ( halo ) {
			row.appendChild( btn );
		}
		var hp = el( 'input', 'fwhl-hp' );
		hp.name = 'website';
		hp.tabIndex = -1;
		hp.autocomplete = 'off';
		hp.setAttribute( 'aria-hidden', 'true' );
		form.appendChild( hp );
		if ( C.form.consent ) {
			var lab = el( 'label', 'fwhl-check' );
			var cb = el( 'input' );
			cb.type = 'checkbox';
			cb.name = 'consent';
			lab.appendChild( cb );
			lab.appendChild( el( 'span', '', T.consent ) );
			form.appendChild( lab );
		}
		if ( ! halo ) {
			form.appendChild( btn );
		}
		var err = el( 'p', 'fwhl-err' );
		err.id = 'fwhl-err';
		err.setAttribute( 'role', 'alert' );
		form.appendChild( err );
		form.elements.email.setAttribute( 'aria-describedby', 'fwhl-err' );
		form.addEventListener( 'submit', submit );
		main.appendChild( form );

		var links = el( 'p', 'fwhl-links' );
		if ( C.form.odds ) {
			var ob = el( 'button', 'fwhl-link', T.odds );
			ob.type = 'button';
			ob.addEventListener( 'click', showOdds );
			links.appendChild( ob );
		}
		var nt = el( 'button', 'fwhl-link', T.noThanks );
		nt.type = 'button';
		nt.addEventListener( 'click', close );
		links.appendChild( nt );
		if ( T.privacy ) {
			var pl = el( 'a', 'fwhl-link', T.privacyL );
			pl.href = T.privacy;
			pl.target = '_blank';
			pl.rel = 'noopener';
			links.appendChild( pl );
		}
		main.appendChild( links );
		main.appendChild( el( 'p', 'fwhl-small', T.oneSpin ) );
		body.appendChild( main );

		var res = el( 'div', 'fwhl-result' );
		res.hidden = true;
		body.appendChild( res );
		var oddsBox = el( 'div', 'fwhl-odds' );
		oddsBox.hidden = true;
		body.appendChild( oddsBox );

		var live = el( 'div', 'fwhl-sr' );
		live.setAttribute( 'aria-live', 'polite' );

		dialog.appendChild( x );
		dialog.appendChild( stage );
		dialog.appendChild( body );
		dialog.appendChild( live );
		root.appendChild( overlay );
		root.appendChild( dialog );
		document.body.appendChild( root );
		root.addEventListener( 'keydown', keys );
	}
	function field( type, name, label, ac, req ) {
		var wrap = el( 'label', 'fwhl-field' );
		wrap.appendChild( el( 'span', 'fwhl-sr', label ) );
		var i = el( 'input', 'fwhl-input' );
		i.type = type;
		i.name = name;
		i.placeholder = label;
		i.autocomplete = ac;
		if ( req ) {
			i.required = true;
		}
		wrap.appendChild( i );
		return wrap;
	}
	function keys( e ) {
		if ( 'Escape' === e.key ) {
			e.preventDefault();
			close();
			return;
		}
		if ( 'Tab' !== e.key ) {
			return;
		}
		var f = Array.prototype.filter.call(
			dialog.querySelectorAll( 'button, a[href], input:not(.fwhl-hp), [tabindex="0"]' ),
			function ( n ) {
				return ! n.disabled && n.offsetParent !== null;
			}
		);
		if ( ! f.length ) {
			return;
		}
		var first = f[ 0 ], last = f[ f.length - 1 ];
		if ( e.shiftKey && ( document.activeElement === first || document.activeElement === dialog ) ) {
			e.preventDefault();
			last.focus();
		} else if ( ! e.shiftKey && document.activeElement === last ) {
			e.preventDefault();
			first.focus();
		}
	}
	function open( how ) {
		if ( opened || busy ) {
			return;
		}
		autoDone = true;
		if ( hasCode() && ! C.preview ) {
			return;
		}
		busy = true;
		css( function () {
			busy = false;
			if ( ! root ) {
				build();
			}
			opened = true;
			lastFocus = document.activeElement;
			root.classList.add( 'fwhl-open' );
			document.documentElement.classList.add( 'fwhl-lock' );
			hideTeaser( true );
			var input = dialog.querySelector( 'input[name="email"]' );
			( input || dialog ).focus( { preventScroll: true } );
			if ( 'auto' === how && ! C.preview ) {
				sess( 'auto', '1' );
			}
			opening = hello().catch( function () {} );
		} );
	}
	// Tell the server the wheel is open: it answers with a spin token, the live odds and the slices as they are now.
	function hello() {
		return api( 'open', { preview: !! C.preview } ).then( function ( j ) {
			if ( 403 === j.httpStatus && 'off' !== j.code && C.nonce ) {
				// The sign-in check on this page went stale (an old tab, or a cached page). Go on as a guest.
				C.nonce = '';
				return hello();
			}
			if ( ! j.token ) {
				if ( 'off' === j.code ) {
					close();
				}
				return;
			}
			token = j.token;
			tokenAt = now();
			odds = j.odds || [];
			var gone = odds.map( function ( o ) {
				return !! o.gone;
			} );
			// A cached page may hold an older list of slices. The wheel must show what the server will pick from.
			var fresh = j.slices && j.slices.length ? JSON.stringify( j.slices ) : '';
			var stale = fresh && fresh !== JSON.stringify( C.slices );
			if ( stale ) {
				C.slices = j.slices;
			}
			if ( stale || gone.indexOf( true ) > -1 ) {
				var next = drawWheel( gone );
				svg.parentNode.replaceChild( next, svg );
				svg = next;
				rotation = 0;
			}
			var box = dialog.querySelector( '.fwhl-odds' );
			if ( box && ! box.hidden ) {
				renderOdds( true );
			}
		} );
	}
	function close() {
		if ( ! opened ) {
			return;
		}
		opened = false;
		autoDone = true;
		root.classList.remove( 'fwhl-open' );
		document.documentElement.classList.remove( 'fwhl-lock' );
		if ( ! state.spun ) {
			state.closed = now();
			save();
			showTeaser();
		} else if ( hasCode() ) {
			showBar();
			if ( C.page.cart && state.applied ) {
				window.location.reload();
				return;
			}
		}
		if ( lastFocus && lastFocus.focus ) {
			lastFocus.focus( { preventScroll: true } );
		}
	}
	function setError( msg ) {
		dialog.querySelector( '.fwhl-err' ).textContent = msg || '';
	}
	function submit( e ) {
		e.preventDefault();
		var form = e.target;
		var email = form.elements.email;
		if ( busy ) {
			return;
		}
		if ( ! email.value || ! email.checkValidity() ) {
			setError( T.badEmail );
			email.setAttribute( 'aria-invalid', 'true' );
			email.focus();
			return;
		}
		email.removeAttribute( 'aria-invalid' );
		setError( '' );
		busy = true;
		var btn = form.querySelector( '.fwhl-btn' );
		btn.disabled = true;
		btn.textContent = T.spinning;
		// A disabled button loses the keyboard focus: keep it inside the dialog while the wheel turns.
		dialog.focus( { preventScroll: true } );
		var go = function () {
			api( 'spin', {
				email: email.value,
				name: form.elements.name ? form.elements.name.value : '',
				consent: form.elements.consent ? form.elements.consent.checked : false,
				website: form.elements.website.value,
				token: token || '',
				device: state.dev,
			} ).then( function ( j ) {
				if ( 'number' !== typeof j.index ) {
					busy = false;
					btn.disabled = false;
					btn.textContent = T.button;
					setError( j.message || T.error );
					return;
				}
				state.spun = now();
				if ( j.code ) {
					state.code = j.code;
					state.exp = j.expires;
					state.label = j.label;
					state.applied = !! j.applied;
				}
				save();
				spinTo( j.index, function () {
					busy = false;
					result( j );
					if ( ! opened ) {
						// The visitor closed the wheel while it was turning. The spin is used, so the result must still reach them:
						// through the reminder bar when there is one, otherwise by showing the wheel again.
						hideTeaser();
						if ( j.code && D.bar && ! C.page.checkout && ! sess( 'barOff' ) ) {
							showBar();
						} else {
							opened = true;
							root.classList.add( 'fwhl-open' );
							document.documentElement.classList.add( 'fwhl-lock' );
							dialog.querySelector( '.fwhl-result .fwhl-btn' ).focus( { preventScroll: true } );
						}
					}
				} );
			} ).catch( function () {
				busy = false;
				btn.disabled = false;
				btn.textContent = T.button;
				setError( T.error );
			} );
		};
		// The server wants the form to have been open for at least a second: wait for the token first.
		( opening || Promise.resolve() ).then( function () {
			setTimeout( go, tokenAt ? Math.max( 0, 1100 - ( now() - tokenAt ) ) : 0 );
		} );
	}
	function result( j ) {
		var res = dialog.querySelector( '.fwhl-result' );
		dialog.querySelector( '.fwhl-main' ).hidden = true;
		dialog.querySelector( '.fwhl-odds' ).hidden = true;
		res.textContent = '';
		var h = el( 'h2', 'fwhl-h' ), parts = j.code ? String( T.yourCode ).split( '%s' ) : [ '', '' ];
		h.appendChild( document.createTextNode( parts[ 0 ] ) );
		h.appendChild( el( 'em', 'fwhl-reward', j.label ) );
		h.appendChild( document.createTextNode( parts[ 1 ] || '' ) );
		h.id = 'fwhl-h';
		dialog.querySelector( '.fwhl-main .fwhl-h' ).removeAttribute( 'id' );
		res.appendChild( h );
		if ( j.code ) {
			res.appendChild( codeBox( j.code, 'fwhl-code' ) );
			res.appendChild( el( 'p', j.applied ? 'fwhl-ok' : 'fwhl-note', j.message ) );
			var small = el( 'p', 'fwhl-small' );
			small.appendChild( document.createTextNode( T.single + ' ' + ( j.rules ? j.rules + ' ' : '' ) ) );
			var cd = el( 'b', '', fmt( T.expiresIn, left( j.expires ) ) );
			cd.setAttribute( 'data-fwhl-exp', j.expires );
			small.appendChild( cd );
			res.appendChild( small );
			tick();
		} else {
			res.appendChild( el( 'p', 'fwhl-p', j.message ) );
		}
		if ( T.testNote ) {
			res.appendChild( el( 'p', 'fwhl-small', T.testNote ) );
		}
		var cont = el( 'button', 'fwhl-btn', T.continue );
		cont.type = 'button';
		cont.addEventListener( 'click', close );
		res.appendChild( cont );
		res.hidden = false;
		res.classList.add( 'fwhl-in' );
		if ( j.code ) {
			confetti();
		}
		dialog.querySelector( '.fwhl-sr[aria-live]' ).textContent = fmt( T.live, j.label ) + ( j.code ? ' ' + j.code + '. ' + j.message : '' );
		cont.focus( { preventScroll: true } );
	}
	function codeBox( code, cls ) {
		var box = el( 'div', cls );
		box.appendChild( el( 'span', 'fwhl-code-text', code ) );
		var b = el( 'button', 'fwhl-copy', T.copy );
		b.type = 'button';
		b.addEventListener( 'click', function () {
			var ok = function () {
				b.textContent = T.copied;
				setTimeout( function () {
					b.textContent = T.copy;
				}, 1500 );
			};
			if ( navigator.clipboard && window.isSecureContext ) {
				navigator.clipboard.writeText( code ).then( ok, ok );
			} else {
				var ta = el( 'textarea' );
				ta.value = code;
				ta.setAttribute( 'readonly', '' );
				ta.style.position = 'fixed';
				ta.style.opacity = '0';
				document.body.appendChild( ta );
				ta.select();
				try {
					document.execCommand( 'copy' );
				} catch ( e ) {}
				ta.remove();
				ok();
			}
		} );
		box.appendChild( b );
		return box;
	}
	function showOdds() {
		// Shown at once, with dots where the live numbers go; hello() fills them in when the server has answered.
		renderOdds();
	}
	function renderOdds( again ) {
		var box = dialog.querySelector( '.fwhl-odds' );
		// The "Left" column only when a reward has a stock limit.
		var cols = C.stock ? [ T.reward, T.chance, T.left ] : [ T.reward, T.chance ];
		var main = dialog.querySelector( '.fwhl-main' );
		box.textContent = '';
		box.appendChild( el( 'h3', 'fwhl-h3', T.oddsTitle ) );
		var table = el( 'table', 'fwhl-table' );
		var head = el( 'tr' );
		cols.forEach( function ( t ) {
			var th = el( 'th', '', t );
			th.scope = 'col';
			head.appendChild( th );
		} );
		table.appendChild( head );
		C.slices.forEach( function ( sl, i ) {
			var o = odds && odds[ i ] ? odds[ i ] : null;
			var tr = el( 'tr' );
			var td = el( 'td' );
			var sw = el( 'span', 'fwhl-sw' );
			sw.style.background = sl.color;
			td.appendChild( sw );
			td.appendChild( document.createTextNode( sl.label ) );
			tr.appendChild( td );
			tr.appendChild( el( 'td', '', o ? ( o.gone ? T.gone : o.chance + '%' ) : '…' ) );
			if ( C.stock ) {
				tr.appendChild( el( 'td', '', o && o.left >= 0 ? String( o.left ) : '–' ) );
			}
			table.appendChild( tr );
		} );
		box.appendChild( table );
		box.appendChild( el( 'p', 'fwhl-small', T.oddsNote ) );
		box.appendChild( el( 'p', 'fwhl-small', T.oneSpin ) );
		if ( T.rules ) {
			box.appendChild( el( 'p', 'fwhl-small fwhl-pre', T.rules ) );
		}
		var back = el( 'button', 'fwhl-link', T.back );
		back.type = 'button';
		back.addEventListener( 'click', function () {
			box.hidden = true;
			main.hidden = false;
			main.querySelector( '.fwhl-link' ).focus();
		} );
		box.appendChild( back );
		main.hidden = true;
		box.hidden = false;
		if ( ! again || box.contains( document.activeElement ) || document.activeElement === document.body ) {
			back.focus( { preventScroll: true } );
		}
	}

	/* ---------- Teaser and reminder bar ---------- */

	var teaser, bar;
	function icon() {
		var n = C.slices.length, i = el( 'span', 'fwhl-teaser-icon' );
		i.style.background = 'conic-gradient(' + C.slices.map( function ( sl, k ) {
			return sl.color + ' ' + ( ( k * 100 ) / n ).toFixed( 1 ) + '% ' + ( ( ( k + 1 ) * 100 ) / n ).toFixed( 1 ) + '%';
		} ).join( ',' ) + ')';
		return i;
	}
	function showTeaser() {
		var want = mobile ? 'tab' === D.mobile : D.teaserDesktop;
		if ( ! C.auto || ! want || state.spun || hasCode() ) {
			return;
		}
		if ( state.teaserOff && now() - state.teaserOff < Math.max( 1, D.closeDays ) * 864e5 ) {
			return;
		}
		css( function () {
			if ( ! teaser ) {
				teaser = el( 'div', 'fwhl-teaser fwhl-' + D.teaserSide );
				vars( teaser );
				var b = el( 'button', 'fwhl-teaser-btn' );
				b.type = 'button';
				b.appendChild( icon() );
				b.appendChild( el( 'span', '', T.teaser ) );
				b.addEventListener( 'click', function () {
					open( 'click' );
				} );
				var x = el( 'button', 'fwhl-teaser-x', '×' );
				x.type = 'button';
				x.setAttribute( 'aria-label', T.dismiss );
				x.addEventListener( 'click', function () {
					state.teaserOff = now();
					save();
					hideTeaser();
				} );
				teaser.appendChild( b );
				teaser.appendChild( x );
				document.body.appendChild( teaser );
			}
			teaser.hidden = false;
		} );
	}
	function hideTeaser() {
		if ( teaser ) {
			teaser.hidden = true;
		}
	}
	function showBar() {
		if ( ! D.bar || ! hasCode() || C.page.checkout || sess( 'barOff' ) ) {
			return;
		}
		css( function () {
			if ( bar ) {
				return;
			}
			bar = el( 'div', 'fwhl-bar fwhl-bar-' + D.barSide );
			vars( bar );
			bar.setAttribute( 'role', 'region' );
			bar.setAttribute( 'aria-label', fmt( T.barText, state.label ) );
			bar.appendChild( icon() );
			bar.appendChild( el( 'span', 'fwhl-bar-text', fmt( T.barText, state.label ) ) );
			bar.appendChild( codeBox( state.code, 'fwhl-pill' ) );
			var cd = el( 'span', 'fwhl-bar-time', fmt( T.expiresIn, left( state.exp ) ) );
			cd.setAttribute( 'data-fwhl-exp', state.exp );
			bar.appendChild( cd );
			var x = el( 'button', 'fwhl-bar-x', '×' );
			x.type = 'button';
			x.setAttribute( 'aria-label', T.dismiss );
			x.addEventListener( 'click', function () {
				sess( 'barOff', '1' );
				removeBar();
			} );
			bar.appendChild( x );
			document.body.appendChild( bar );
			document.documentElement.classList.add( 'fwhl-has-bar-' + D.barSide );
			tick();
		} );
	}
	function removeBar() {
		if ( bar ) {
			bar.remove();
			bar = null;
			document.documentElement.classList.remove( 'fwhl-has-bar-' + D.barSide );
		}
	}

	/* ---------- Triggers ---------- */

	function triggers() {
		if ( sess( 'auto' ) && ! C.preview ) {
			return;
		}
		if ( state.closed && now() - state.closed < D.closeDays * 864e5 && ! C.preview ) {
			return;
		}
		if ( mobile && 'tab' === D.mobile && ! C.preview ) {
			return; // Phones get the small tab only, never a popup that covers the page.
		}
		var off = [], wait;
		// Whichever trigger comes first opens the wheel, once. After that (or once the visitor has opened
		// or closed it themselves) every trigger is switched off for this page.
		var fire = function () {
			clearTimeout( wait );
			off.forEach( function ( o ) {
				o[ 0 ].removeEventListener( o[ 1 ], o[ 2 ] );
			} );
			off = [];
			if ( ! autoDone ) {
				open( 'auto' );
			}
		};
		var listen = function ( target, type, fn ) {
			target.addEventListener( type, fn, { passive: true } );
			off.push( [ target, type, fn ] );
		};
		if ( C.preview ) {
			fire();
			return;
		}
		if ( D.delay > 0 ) {
			wait = setTimeout( fire, D.delay * 1000 );
		}
		if ( D.scroll > 0 ) {
			listen( window, 'scroll', function () {
				var h = document.documentElement.scrollHeight - window.innerHeight;
				if ( h > 0 && ( window.scrollY / h ) * 100 >= D.scroll ) {
					fire();
				}
			} );
		}
		if ( D.exit ) {
			if ( ! mobile ) {
				listen( document, 'mouseout', function ( e ) {
					if ( ! e.relatedTarget && e.clientY <= 0 ) {
						fire();
					}
				} );
			} else {
				// On phones: a fast scroll back up after reading down the page.
				var lastY = window.scrollY, lastT = now(), maxY = 0;
				listen( window, 'scroll', function () {
					var y = window.scrollY, t = now();
					maxY = Math.max( maxY, y );
					if ( maxY > 600 && lastY - y > 250 && t - lastT < 400 ) {
						fire();
					}
					if ( t - lastT > 400 ) {
						lastY = y;
						lastT = t;
					}
				} );
			}
		}
	}
	function cartOk( cb ) {
		if ( ! ( D.minCart > 0 ) ) {
			cb( true );
			return;
		}
		fetch( C.cartApi, { credentials: 'same-origin' } ).then( function ( r ) {
			return r.json();
		} ).then( function ( cart ) {
			var t = cart && cart.totals ? cart.totals : null;
			var total = t ? parseInt( t.total_items, 10 ) / Math.pow( 10, t.currency_minor_unit || 0 ) : 0;
			cb( total >= D.minCart );
		} ).catch( function () {
			cb( false );
		} );
	}

	function start() {
		if ( C.used && C.used.length && state.code && C.used.indexOf( String( state.code ).toUpperCase() ) > -1 ) {
			state.code = null;
			save();
		}
		// "The same email can spin again after N days": after that time this browser is offered the wheel again.
		if ( state.spun && C.repeat > 0 && now() - state.spun > C.repeat * 864e5 && ! hasCode() ) {
			delete state.spun;
			delete state.closed;
			save();
		}
		if ( ! state.dev ) {
			var a = new Uint8Array( 16 );
			( window.crypto || window.msCrypto ).getRandomValues( a );
			state.dev = Array.prototype.map.call( a, function ( b ) {
				return ( '0' + b.toString( 16 ) ).slice( -2 );
			} ).join( '' );
			save();
		}
		document.addEventListener( 'click', function ( e ) {
			var t = e.target && e.target.closest ? e.target.closest( '.fairwhirl-open, a[href="#fairwhirl"]' ) : null;
			if ( t ) {
				e.preventDefault();
				open( 'click' );
			}
		} );
		if ( hasCode() ) {
			if ( ! C.embed ) {
				showBar();
			}
			// A shop manager's preview always opens the wheel, even after a test spin.
			if ( ! C.preview ) {
				return;
			}
		}
		if ( ! C.auto || ( state.spun && ! C.preview ) ) {
			return;
		}
		if ( 'desktop' === D.devices && mobile ) {
			return;
		}
		if ( 'mobile' === D.devices && ! mobile ) {
			return;
		}
		cartOk( function ( ok ) {
			if ( ! ok && ! C.preview ) {
				return;
			}
			showTeaser();
			triggers();
		} );
	}

	var go = function () {
		if ( window.requestIdleCallback ) {
			window.requestIdleCallback( start, { timeout: 2000 } );
		} else {
			setTimeout( start, 300 );
		}
	};
	if ( 'complete' === document.readyState ) {
		go();
	} else {
		window.addEventListener( 'load', go );
	}
}() );
