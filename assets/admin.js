/* Fairwhirl admin: slice editor, live preview, templates and wheel styles, logo picker, lead tools. */
( function () {
	'use strict';
	var A = window.fairwhirlAdmin || {};
	var I = A.i18n || {};
	var $ = function ( s, c ) {
		return ( c || document ).querySelector( s );
	};
	var $$ = function ( s, c ) {
		return Array.prototype.slice.call( ( c || document ).querySelectorAll( s ) );
	};

	var esc = function ( t ) {
		return String( t ).replace( /[&<>"]/g, function ( ch ) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[ ch ];
		} );
	};
	var onColor = function ( hex ) {
		var v = parseInt( String( hex ).replace( '#', '' ), 16 ) || 0;
		return ( 0.299 * ( ( v >> 16 ) & 255 ) + 0.587 * ( ( v >> 8 ) & 255 ) + 0.114 * ( v & 255 ) ) / 255 > 0.62 ? '#1d2330' : '#fff';
	};
	var mixHex = function ( a, b, w ) {
		var x = parseInt( a.slice( 1 ), 16 ), y = parseInt( b.slice( 1 ), 16 ), out = '#';
		[ 16, 8, 0 ].forEach( function ( sh ) {
			var p = ( x >> sh ) & 255, q = ( y >> sh ) & 255;
			out += ( '0' + Math.round( p + ( q - p ) * w ).toString( 16 ) ).slice( -2 );
		} );
		return out;
	};
	// Slice colours of a wheel style, the same way the server makes them.
	var palette = function ( wheel, count, accent ) {
		var set = ( A.wheels && A.wheels[ wheel ] ) || { slices: [] }, pal = set.slices, out = [];
		if ( ! pal.length ) {
			accent = /^#[0-9a-f]{6}$/i.test( accent || '' ) ? accent : '#6647f0';
			pal = [ accent, mixHex( accent, '#ffffff', 0.91 ), mixHex( accent, '#000000', 0.2 ), mixHex( accent, '#ffffff', 0.8 ) ];
		}
		for ( var i = 0; i < count; i++ ) {
			out.push( i > 0 && i === count - 1 && 0 === i % pal.length ? ( set.alt || pal[ 2 ] ) : pal[ i % pal.length ] );
		}
		return out;
	};
	// How each wheel style is sketched in the admin: slice outline, rim, centre and whether the slices are outlines on a dark dial.
	var SKETCH = {
		halo: { line: '#fff', lw: 3, rim: '#fff', edge: '#dcdcde', hub: '#fff', hubEdge: '#dcdcde' },
		aurora: { line: 'rgba(255,255,255,.45)', lw: 1.4, rim: '#161233', edge: '#a78bfa', hub: '#2a2456', hubEdge: '#a78bfa' },
		maison: { line: '#b8935a', lw: 1, rim: '#171512', edge: '#b8935a', hub: '#b8935a', hubEdge: '#171512' },
		clay: { line: '#fff', lw: 5, rim: '#fff', edge: '#f3d5c4', hub: '#fff', hubEdge: '#f3d5c4' },
		neon: { line: '', lw: 2.5, rim: '#090a12', edge: '#2ee6ff', hub: '#090a12', hubEdge: '#2ee6ff', tube: 1 },
		pop: { line: '#111', lw: 3, rim: '#fff', edge: '#111', hub: '#111', hubEdge: '#fff' },
	};
	// A small static sketch of the wheel: the slices, their colours and the wheel style.
	var wheelSvg = function ( rows, ink, sliceText, size, style ) {
		var n = Math.max( 1, rows.length ), c = 160, r = 142, seg = 360 / n, k = SKETCH[ style ] || SKETCH.halo;
		var pt = function ( a, rr ) {
			a = ( a * Math.PI ) / 180;
			return ( c + rr * Math.sin( a ) ).toFixed( 2 ) + ',' + ( c - rr * Math.cos( a ) ).toFixed( 2 );
		};
		var svg = '<svg viewBox="0 -14 320 334" width="' + size + '" height="' + Math.round( size * 1.044 ) + '"><circle cx="160" cy="160" r="157" fill="' + k.rim + '" stroke="' + k.edge + '" stroke-width="' + ( 'pop' === style ? 4 : 2 ) + '"/>';
		rows.forEach( function ( row, i ) {
			// Slice i is centred at the top pointer for i = 0, like on the store.
			var mid = i * seg, a0 = mid - seg / 2, a1 = mid + seg / 2;
			var fill = k.tube ? row.color + '33' : row.color, line = k.tube ? row.color : k.line;
			svg += 1 === n ? '<circle cx="160" cy="160" r="142" fill="' + fill + '" stroke="' + line + '" stroke-width="' + k.lw + '"/>' :
				'<path d="M160,160 L' + pt( a0, r ) + ' A142,142 0 ' + ( seg > 180 ? 1 : 0 ) + ' 1 ' + pt( a1, r ) + ' Z" fill="' + fill + '" stroke="' + line + '" stroke-width="' + k.lw + '" stroke-linejoin="round"/>';
			var fs = Math.max( 8, Math.min( 17, ( r * 0.68 ) / ( Math.max( 4, row.label.length ) * 0.62 ), ( ( 2 * Math.PI * r * 0.62 ) / n ) * 0.55 ) );
			// Along the spoke, turned so that no label is upside down.
			var turn = ( ( mid % 360 ) + 360 ) % 360, flip = turn > 180;
			svg += '<text x="160" y="' + ( c - r * 0.6 ) + '" transform="rotate(' + mid + ' 160 160) rotate(' + ( flip ? 90 : -90 ) + ' 160 ' + ( c - r * 0.6 ) + ')" fill="' + ( k.tube ? row.color : ( sliceText || onColor( row.color ) ) ) + '" font-size="' + fs.toFixed( 1 ) + '" font-weight="800" text-anchor="middle" dominant-baseline="central">' + esc( row.label ) + '</text>';
		} );
		return svg + '<circle cx="160" cy="160" r="26" fill="' + k.hub + '" stroke="' + k.hubEdge + '" stroke-width="2"/><path d="M160 30 C149 13 145 8 145 2 A15 14 0 1 1 175 2 C175 8 171 13 160 30 Z" fill="' + ink + '" stroke="#fff" stroke-width="3"/></svg>';
	};

	var body = $( '.fwhl-slices tbody' );
	if ( body ) {
		var reindex = function () {
			$$( 'tr.fwhl-slice', body ).forEach( function ( tr, i ) {
				$$( '[name^="fairwhirl[slices]"]', tr ).forEach( function ( inp ) {
					inp.name = inp.name.replace( /fairwhirl\[slices\]\[\d+\]/, 'fairwhirl[slices][' + i + ']' );
				} );
				// A row added now has no id yet: "Reward for all" names it by its place in the list.
				var id = tr.querySelector( 'input[type="hidden"][name$="[id]"]' );
				if ( id && '' === id.value ) {
					tr.querySelector( '.fwhl-same-cell input' ).value = 'new' + i;
				}
			} );
			var count = $$( 'tr.fwhl-slice', body ).length;
			$( '.fwhl-add' ).disabled = count >= ( A.max || 12 );
			$$( '.fwhl-remove', body ).forEach( function ( b ) {
				b.disabled = count <= 2;
			} );
		};
		var mode = function () {
			var m = $( 'input[name="fairwhirl[mode]"]:checked' );
			return m ? m.value : 'chance';
		};
		var update = function () {
			var total = 0;
			$$( '.fwhl-chance', body ).forEach( function ( i ) {
				total += parseFloat( i.value ) || 0;
			} );
			total = Math.round( total * 100 ) / 100;
			var t = $( '.fwhl-total' );
			var same = 'same' === mode();
			document.body.classList.toggle( 'fwhl-mode-same', same );
			t.textContent = same ? '' : ( I.total || 'Total: %s' ).replace( '%s', total + '%' );
			t.className = 'fwhl-total' + ( ! same && Math.abs( total - 100 ) > 0.01 ? ' fwhl-bad' : '' );
			$$( 'tr.fwhl-slice', body ).forEach( function ( tr ) {
				var type = $( '.fwhl-type', tr ).value;
				$( '.fwhl-amount', tr ).disabled = 'ship' === type || 'none' === type;
			} );
			draw();
		};
		var draw = function () {
			var box = $( '.fwhl-admin-wheel' );
			if ( ! box ) {
				return;
			}
			var rows = $$( 'tr.fwhl-slice', body ).map( function ( tr ) {
				return {
					label: $( '.fwhl-label', tr ).value || '',
					color: $( 'input[type="color"]', tr ).value,
					chance: parseFloat( $( '.fwhl-chance', tr ).value ) || 0,
					same: $( '.fwhl-same-cell input', tr ).checked,
				};
			} );
			if ( 'same' === mode() ) {
				var one = rows.filter( function ( r ) {
					return r.same;
				} )[ 0 ] || rows[ 0 ];
				// Like the store: the one reward on six slices, in its own colour and the wheel style's next colour.
				var two = palette( ( $( '#fwhl-wheel' ) || {} ).value, 2, ( $( 'input[data-key="ink"]' ) || {} ).value );
				var other = two[ 1 ].toLowerCase() === String( one.color ).toLowerCase() ? two[ 0 ] : two[ 1 ];
				rows = [ 0, 1, 2, 3, 4, 5 ].map( function ( i ) {
					return { label: one.label, color: i % 2 ? other : one.color };
				} );
			} else {
				rows = rows.filter( function ( r ) {
					return r.chance > 0 && r.label;
				} );
			}
			var ink = ( $( 'input[data-key="ink"]' ) || {} ).value || '#1d2330';
			var auto = $( 'input[name="fairwhirl[design][slice_auto]"]' );
			var st = auto && auto.checked ? '' : ( ( $( 'input[data-key="slice_text"]' ) || {} ).value || '#ffffff' );
			var svg = wheelSvg( rows, ink, st, 270, ( $( '#fwhl-wheel' ) || {} ).value );
			box.innerHTML = svg;
		};
		$( '.fwhl-add' ).addEventListener( 'click', function () {
			var rows = $$( 'tr.fwhl-slice', body );
			if ( rows.length >= ( A.max || 12 ) ) {
				return;
			}
			var clone = rows[ rows.length - 1 ].cloneNode( true );
			$$( 'input', clone ).forEach( function ( i ) {
				if ( i.type === 'hidden' ) {
					i.value = '';
				} else if ( i.type === 'checkbox' || i.type === 'radio' ) {
					i.checked = false;
				}
			} );
			$( '.fwhl-label', clone ).value = I.newLabel || 'NEW OFFER';
			$( '.fwhl-chance', clone ).value = 0;
			$( '.fwhl-same-cell input', clone ).value = 'new' + rows.length;
			var given = $( '.fwhl-given', clone );
			if ( given ) {
				given.textContent = '';
			}
			var fresh = palette( $( '#fwhl-wheel' ).value, rows.length + 1, $( 'input[data-key="ink"]' ).value );
			$( 'input[type="color"]', clone ).value = fresh[ rows.length ];
			body.appendChild( clone );
			reindex();
			update();
			$( '.fwhl-label', clone ).focus();
			$( '.fwhl-label', clone ).select();
		} );
		body.addEventListener( 'click', function ( e ) {
			if ( e.target.classList.contains( 'fwhl-remove' ) && $$( 'tr.fwhl-slice', body ).length > 2 ) {
				e.target.closest( 'tr' ).remove();
				reindex();
				update();
			}
		} );
		document.addEventListener( 'input', update );
		document.addEventListener( 'change', update );
		var recolor = function () {
			var trs = $$( 'tr.fwhl-slice', body ), colors = palette( $( '#fwhl-wheel' ).value, trs.length, $( 'input[data-key="ink"]' ).value );
			trs.forEach( function ( tr, i ) {
				$( 'input[type="color"]', tr ).value = colors[ i ];
			} );
			$( 'input[name="fairwhirl[design][slice_auto]"]' ).checked = true;
			update();
		};
		var apply = $( '.fwhl-apply-preset' );
		if ( apply ) {
			apply.addEventListener( 'click', function () {
				var p = A.presets[ $( '#fwhl-preset' ).value ];
				if ( ! p ) {
					return;
				}
				$( 'input[data-key="button"]' ).value = p.button;
				$( 'input[data-key="button_text"]' ).value = p.btext;
				$( 'input[data-key="ink"]' ).value = p.ink;
				$( 'input[data-key="bg"]' ).value = p.bg;
				$( 'input[data-key="text"]' ).value = p.text;
				$( 'input[data-key="panel"]' ).value = p.panel;
				$( '#fwhl-wheel' ).value = p.wheel;
				$( '#fwhl-side' ).value = p.side;
				$( 'input[name="fairwhirl[design][radius]"]' ).value = p.radius;
				recolor();
			} );
			$( '.fwhl-apply-wheel' ).addEventListener( 'click', recolor );
		}
		var pick = $( '.fwhl-logo-pick' );
		if ( pick && window.wp && window.wp.media ) {
			var frame;
			pick.addEventListener( 'click', function () {
				if ( ! frame ) {
					frame = window.wp.media( { title: I.pickLogo, button: { text: I.useLogo }, library: { type: 'image' }, multiple: false } );
					frame.on( 'select', function () {
						var a = frame.state().get( 'selection' ).first().toJSON();
						$( '.fwhl-logo-id' ).value = a.id;
						var img = $( '.fwhl-logo-img' );
						img.src = ( a.sizes && a.sizes.thumbnail ? a.sizes.thumbnail.url : a.url );
						img.hidden = false;
						$( '.fwhl-logo-clear' ).hidden = false;
					} );
				}
				frame.open();
			} );
			$( '.fwhl-logo-clear' ).addEventListener( 'click', function () {
				$( '.fwhl-logo-id' ).value = 0;
				$( '.fwhl-logo-img' ).hidden = true;
				$( '.fwhl-logo-clear' ).hidden = true;
			} );
		}
		$( '.fwhl-equal' ).addEventListener( 'click', function () {
			var inputs = $$( '.fwhl-chance', body ), each = Math.floor( 10000 / inputs.length ) / 100;
			inputs.forEach( function ( i, k ) {
				i.value = k === inputs.length - 1 ? Math.round( ( 100 - each * ( inputs.length - 1 ) ) * 100 ) / 100 : each;
			} );
			update();
		} );
		// The extra columns stay hidden until asked for, unless one of them is in use.
		var more = $( '.fwhl-more-toggle' ), table = $( '.fwhl-slices' );
		var used = $$( 'td.fwhl-adv input', body ).some( function ( i ) {
			return 'checkbox' === i.type ? i.checked : ( /expiry/.test( i.name ) ? '24' !== i.value : parseFloat( i.value ) > 0 );
		} );
		var stored = null;
		try {
			stored = window.localStorage.getItem( 'fairwhirl_more' );
		} catch ( e ) {}
		more.checked = used || '1' === stored;
		var showMore = function () {
			table.classList.toggle( 'fwhl-simple', ! more.checked );
			try {
				window.localStorage.setItem( 'fairwhirl_more', more.checked ? '1' : '0' );
			} catch ( e ) {}
		};
		more.addEventListener( 'change', showMore );
		showMore();
		reindex();
		update();
	}

	/* ---------- Quick setup: live preview ---------- */

	var frameBox = $( '.fwhl-frame' );
	if ( frameBox ) {
		var frame = $( 'iframe', frameBox ), wait;
		var val = function ( name ) {
			var r = $( 'input[name="fairwhirl_quick[' + name + ']"]:checked' );
			return r ? r.value : '';
		};
		var refresh = function () {
			clearTimeout( wait );
			wait = setTimeout( function () {
				var offer = val( 'template' );
				var acc = $( 'input[name="fairwhirl_quick[accent]"]' );
				var url = A.preview + '&fairwhirl_look=' + encodeURIComponent( val( 'preset' ) ) + '&fairwhirl_wheel=' + encodeURIComponent( val( 'wheel' ) ) +
					( acc ? '&fairwhirl_accent=' + encodeURIComponent( acc.value.replace( '#', '' ) ) : '' ) +
					( offer && 'keep' !== offer && 'ai' !== offer ? '&fairwhirl_offer=' + encodeURIComponent( offer ) : '' );
				if ( frame.getAttribute( 'src' ) !== url ) {
					frame.setAttribute( 'src', url );
				}
			}, 150 );
		};
		// The heading and the button text go straight into the preview as they are typed.
		var words = function () {
			var doc;
			try {
				doc = frame.contentDocument;
			} catch ( e ) {}
			var h = doc && doc.querySelector( '.fwhl-main .fwhl-h' ), b = doc && doc.querySelector( '.fwhl-form .fwhl-btn' );
			var hv = $( 'input[name="fairwhirl_quick[heading]"]' ), bv = $( 'input[name="fairwhirl_quick[button]"]' );
			if ( h && hv && hv.value.trim() ) {
				h.textContent = '';
				hv.value.split( '*' ).forEach( function ( part, i ) {
					if ( part ) {
						var n = i % 2 ? doc.createElement( 'em' ) : doc.createTextNode( part );
						if ( i % 2 ) {
							n.textContent = part;
						}
						h.appendChild( n );
					}
				} );
			}
			if ( b && bv && bv.value.trim() ) {
				b.textContent = bv.value;
			}
		};
		[ 'heading', 'button' ].forEach( function ( name ) {
			var f = $( 'input[name="fairwhirl_quick[' + name + ']"]' );
			if ( f ) {
				f.addEventListener( 'input', words );
			}
		} );
		// The popup is built a moment after the preview page has loaded.
		frame.addEventListener( 'load', function () {
			var tries = 0, t = setInterval( function () {
				var ready = false;
				try {
					ready = !! frame.contentDocument.querySelector( '.fwhl-main .fwhl-h' );
				} catch ( e ) {}
				if ( ready || ++tries > 40 ) {
					clearInterval( t );
					words();
				}
			}, 250 );
		} );
		var accent = $( 'input[name="fairwhirl_quick[accent]"]' );
		var tint = function () {
			// The Halo wheel thumbnail follows the accent colour.
			var t = $( '.fwhl-wthumb-halo i' ), c = palette( 'halo', 8, accent.value ), n = c.length;
			if ( t ) {
				t.style.background = 'conic-gradient(from -30deg,' + c.map( function ( x, i ) {
					return x + ' ' + ( i * 100 / n ).toFixed( 1 ) + '% ' + ( ( i + 1 ) * 100 / n ).toFixed( 1 ) + '%';
				} ).join( ',' ) + ')';
			}
		};
		$$( '.fwhl-quick input[type="radio"]' ).forEach( function ( r ) {
			r.addEventListener( 'change', function () {
				// A template brings its matching wheel and accent colour; the wheel can be changed afterwards.
				var p = 'fairwhirl_quick[preset]' === r.name && A.presets[ r.value ], w;
				if ( p ) {
					w = $( 'input[name="fairwhirl_quick[wheel]"][value="' + p.wheel + '"]' );
					if ( w ) {
						w.checked = true;
					}
					if ( accent ) {
						accent.value = p.ink;
						tint();
					}
				}
				refresh();
			} );
		} );
		if ( accent ) {
			accent.addEventListener( 'input', function () {
				tint();
				refresh();
			} );
		}
		$$( '.fwhl-device button' ).forEach( function ( b ) {
			b.addEventListener( 'click', function () {
				$$( '.fwhl-device button' ).forEach( function ( x ) {
					x.classList.toggle( 'fwhl-dev-on', x === b );
				} );
				frameBox.setAttribute( 'data-device', b.getAttribute( 'data-device' ) );
				// A phone-sized frame makes the page use its phone layout: load it again at that size.
				var src = frame.getAttribute( 'src' );
				frame.setAttribute( 'src', 'about:blank' );
				setTimeout( function () {
					frame.setAttribute( 'src', src );
				}, 50 );
			} );
		} );
		refresh();
	}

	/* ---------- Quick setup: create with AI ---------- */

	var ai = $( '.fwhl-ai' );
	if ( ai && ! ai.getAttribute( 'data-off' ) ) {
		var photo = '', phone = '', poll, proposal;
		var say = function ( t ) {
			$( '.fwhl-ai-status', ai ).textContent = t || '';
		};
		var photoSay = function ( t ) {
			$( '.fwhl-ai-photo-state', ai ).textContent = t || '';
		};
		var call = function ( path, method, data ) {
			return fetch( A.rest + path, {
				method: method,
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': A.nonce },
				body: data ? JSON.stringify( data ) : undefined,
			} ).then( function ( r ) {
				return r.json().then( function ( j ) {
					if ( ! r.ok ) {
						throw new Error( ( j && j.message ) || I.aiError );
					}
					return j;
				} );
			} );
		};
		$( '.fwhl-ai-file', ai ).addEventListener( 'change', function ( e ) {
			var f = e.target.files && e.target.files[ 0 ];
			if ( ! f ) {
				return;
			}
			var url = URL.createObjectURL( f ), img = new Image();
			img.onload = function () {
				var k = Math.min( 1, 1400 / Math.max( img.width, img.height ) ), c = document.createElement( 'canvas' );
				c.width = Math.round( img.width * k );
				c.height = Math.round( img.height * k );
				c.getContext( '2d' ).drawImage( img, 0, 0, c.width, c.height );
				URL.revokeObjectURL( url );
				photo = c.toDataURL( 'image/jpeg', 0.82 );
				phone = '';
				photoSay( I.aiPhoto );
			};
			img.src = url;
		} );
		$( '.fwhl-ai-phone', ai ).addEventListener( 'click', function () {
			clearInterval( poll );
			call( 'phone/start', 'POST', {} ).then( function ( j ) {
				var box = $( '.fwhl-ai-qr', ai );
				var code = qrSvg( j.url );
				if ( code ) {
					$( '.fwhl-qr', box ).innerHTML = code;
				} else {
					// The address is too long for the code: show it to type or send to the phone.
					$( '.fwhl-qr', box ).textContent = j.url;
				}
				box.hidden = false;
				photo = '';
				phone = '';
				photoSay( I.aiWait );
				poll = setInterval( function () {
					call( 'phone/status' + ( A.rest.indexOf( '?' ) > -1 ? '&' : '?' ) + 'token=' + j.token, 'GET' ).then( function ( st ) {
						if ( st.done ) {
							clearInterval( poll );
							phone = j.token;
							box.hidden = true;
							photoSay( I.aiPhoto );
						} else if ( st.expired ) {
							clearInterval( poll );
							box.hidden = true;
							photoSay( I.aiExpired );
						}
					} ).catch( function () {} );
				}, 2500 );
			} ).catch( function ( err ) {
				photoSay( err.message );
			} );
		} );
		var show = function ( p ) {
			proposal = p;
			var colors = ( A.presets[ p.theme ] || A.presets[ ( $( 'input[name="fairwhirl_quick[preset]"]:checked' ) || {} ).value ] || A.presets.halo );
			var rows = p.slices.map( function ( sl, i ) {
				return { label: sl.label, color: colors.slices[ i % colors.slices.length ] };
			} );
			$( '.fwhl-ai-wheel', ai ).innerHTML = wheelSvg( rows, colors.ink, '', 200, p.theme && A.presets[ p.theme ] ? A.presets[ p.theme ].wheel : ( $( 'input[name="fairwhirl_quick[wheel]"]:checked' ) || {} ).value );
			$( '.fwhl-ai-head', ai ).textContent = [ p.heading, p.text ].filter( Boolean ).join( ' · ' );
			var list = $( '.fwhl-ai-list', ai );
			list.textContent = '';
			p.slices.forEach( function ( sl ) {
				var li = document.createElement( 'li' );
				li.textContent = ( I.aiRow || '%1$s, %2$s%% chance' ).replace( '%1$s', sl.label ).replace( '%2$s', sl.chance ).replace( '%%', '%' );
				list.appendChild( li );
			} );
			$( '.fwhl-ai-result', ai ).hidden = false;
		};
		$$( '.fwhl-ai-go', ai ).forEach( function ( go ) {
			go.addEventListener( 'click', function () {
				var buttons = $$( '.fwhl-ai-go', ai );
				buttons.forEach( function ( b ) {
					b.disabled = true;
				} );
				say( I.aiWorking );
				call( 'ai', 'POST', { prompt: $( '.fwhl-ai-text', ai ).value, image: photo, phone: phone } ).then( function ( j ) {
					say( '' );
					phone = '';
					show( j.proposal );
				} ).catch( function ( err ) {
					say( err.message );
				} ).then( function () {
					buttons.forEach( function ( b ) {
						b.disabled = false;
					} );
				} );
			} );
		} );
		$( '.fwhl-ai-use', ai ).addEventListener( 'click', function () {
			if ( ! proposal ) {
				return;
			}
			$( '.fwhl-ai-json' ).value = JSON.stringify( proposal );
			var card = $( '.fwhl-card-ai' );
			card.hidden = false;
			$( 'input', card ).checked = true;
			var chips = $( '.fwhl-ai-chips', card );
			chips.textContent = '';
			proposal.slices.forEach( function ( sl ) {
				var c = document.createElement( 'span' );
				c.textContent = sl.label;
				chips.appendChild( c );
			} );
			if ( proposal.heading ) {
				$( 'input[name="fairwhirl_quick[heading]"]' ).value = proposal.heading;
			}
			if ( proposal.button ) {
				$( 'input[name="fairwhirl_quick[button]"]' ).value = proposal.button;
			}
			var look = proposal.theme && $( 'input[name="fairwhirl_quick[preset]"][value="' + proposal.theme + '"]' );
			if ( look ) {
				look.checked = true;
				look.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			}
			say( I.aiUsed );
			card.scrollIntoView( { block: 'center', behavior: 'smooth' } );
		} );
	}

	/* ---------- QR code (byte mode, error correction L, versions 1 to 8) ---------- */

	function qrSvg( text ) {
		var bytes = [], i, j;
		var utf = unescape( encodeURIComponent( text ) );
		for ( i = 0; i < utf.length; i++ ) {
			bytes.push( utf.charCodeAt( i ) );
		}
		// Per version: data codewords, error correction codewords per block, blocks, alignment centres.
		var V = [ null, [ 19, 7, 1, [] ], [ 34, 10, 1, [ 6, 18 ] ], [ 55, 15, 1, [ 6, 22 ] ], [ 80, 20, 1, [ 6, 26 ] ], [ 108, 26, 1, [ 6, 30 ] ],
			[ 136, 18, 2, [ 6, 34 ] ], [ 156, 20, 2, [ 6, 22, 38 ] ], [ 194, 24, 2, [ 6, 24, 42 ] ] ];
		var ver = 1;
		while ( ver < 8 && bytes.length + 2 > V[ ver ][ 0 ] ) {
			ver++;
		}
		if ( bytes.length + 2 > V[ ver ][ 0 ] ) {
			return '';
		}
		var cap = V[ ver ][ 0 ], ecLen = V[ ver ][ 1 ], blocks = V[ ver ][ 2 ], size = ver * 4 + 17;
		var bits = [];
		var put = function ( val, len ) {
			for ( var k = len - 1; k >= 0; k-- ) {
				bits.push( ( val >>> k ) & 1 );
			}
		};
		put( 4, 4 );
		put( bytes.length, 8 );
		bytes.forEach( function ( b ) {
			put( b, 8 );
		} );
		put( 0, Math.min( 4, cap * 8 - bits.length ) );
		put( 0, ( 8 - ( bits.length % 8 ) ) % 8 );
		for ( var pad = 0xec; bits.length < cap * 8; pad ^= 0xec ^ 0x11 ) {
			put( pad, 8 );
		}
		var data = [];
		for ( i = 0; i < bits.length; i += 8 ) {
			var v = 0;
			for ( j = 0; j < 8; j++ ) {
				v = ( v << 1 ) | bits[ i + j ];
			}
			data.push( v );
		}
		var mul = function ( x, y ) {
			var z = 0;
			for ( var k = 7; k >= 0; k-- ) {
				z = ( z << 1 ) ^ ( ( z >>> 7 ) * 0x11d );
				z ^= ( ( y >>> k ) & 1 ) * x;
			}
			return z;
		};
		var div = [], root = 1;
		for ( i = 0; i < ecLen - 1; i++ ) {
			div.push( 0 );
		}
		div.push( 1 );
		for ( i = 0; i < ecLen; i++ ) {
			for ( j = 0; j < div.length; j++ ) {
				div[ j ] = mul( div[ j ], root );
				if ( j + 1 < div.length ) {
					div[ j ] ^= div[ j + 1 ];
				}
			}
			root = mul( root, 2 );
		}
		var per = cap / blocks, dataBlocks = [], ecBlocks = [];
		for ( i = 0; i < blocks; i++ ) {
			var chunk = data.slice( i * per, ( i + 1 ) * per ), rem = div.map( function () {
				return 0;
			} );
			chunk.forEach( function ( b ) {
				var factor = b ^ rem.shift();
				rem.push( 0 );
				div.forEach( function ( coef, k ) {
					rem[ k ] ^= mul( coef, factor );
				} );
			} );
			dataBlocks.push( chunk );
			ecBlocks.push( rem );
		}
		var all = [];
		for ( i = 0; i < per; i++ ) {
			for ( j = 0; j < blocks; j++ ) {
				all.push( dataBlocks[ j ][ i ] );
			}
		}
		for ( i = 0; i < ecLen; i++ ) {
			for ( j = 0; j < blocks; j++ ) {
				all.push( ecBlocks[ j ][ i ] );
			}
		}
		var m = [], fn = [];
		for ( i = 0; i < size; i++ ) {
			m.push( new Array( size ).fill( false ) );
			fn.push( new Array( size ).fill( false ) );
		}
		var set = function ( x, y, dark ) {
			m[ y ][ x ] = dark;
			fn[ y ][ x ] = true;
		};
		var bit = function ( val, k ) {
			return 1 === ( ( val >>> k ) & 1 );
		};
		for ( i = 0; i < size; i++ ) {
			set( 6, i, 0 === i % 2 );
			set( i, 6, 0 === i % 2 );
		}
		[ [ 3, 3 ], [ size - 4, 3 ], [ 3, size - 4 ] ].forEach( function ( c ) {
			for ( var dy = -4; dy <= 4; dy++ ) {
				for ( var dx = -4; dx <= 4; dx++ ) {
					var d = Math.max( Math.abs( dx ), Math.abs( dy ) ), x = c[ 0 ] + dx, y = c[ 1 ] + dy;
					if ( x >= 0 && x < size && y >= 0 && y < size ) {
						set( x, y, 2 !== d && 4 !== d );
					}
				}
			}
		} );
		var al = V[ ver ][ 3 ];
		al.forEach( function ( ax, a ) {
			al.forEach( function ( ay, b ) {
				if ( ( 0 === a && 0 === b ) || ( 0 === a && b === al.length - 1 ) || ( a === al.length - 1 && 0 === b ) ) {
					return;
				}
				for ( var dy = -2; dy <= 2; dy++ ) {
					for ( var dx = -2; dx <= 2; dx++ ) {
						set( ax + dx, ay + dy, 1 !== Math.max( Math.abs( dx ), Math.abs( dy ) ) );
					}
				}
			} );
		} );
		var format = function ( mask ) {
			var d = ( 1 << 3 ) | mask, r = d;
			for ( var k = 0; k < 10; k++ ) {
				r = ( r << 1 ) ^ ( ( r >>> 9 ) * 0x537 );
			}
			var f = ( ( d << 10 ) | r ) ^ 0x5412;
			for ( k = 0; k <= 5; k++ ) {
				set( 8, k, bit( f, k ) );
			}
			set( 8, 7, bit( f, 6 ) );
			set( 8, 8, bit( f, 7 ) );
			set( 7, 8, bit( f, 8 ) );
			for ( k = 9; k < 15; k++ ) {
				set( 14 - k, 8, bit( f, k ) );
			}
			for ( k = 0; k < 8; k++ ) {
				set( size - 1 - k, 8, bit( f, k ) );
			}
			for ( k = 8; k < 15; k++ ) {
				set( 8, size - 15 + k, bit( f, k ) );
			}
			set( 8, size - 8, true );
		};
		format( 0 );
		if ( ver >= 7 ) {
			var vr = ver;
			for ( i = 0; i < 12; i++ ) {
				vr = ( vr << 1 ) ^ ( ( vr >>> 11 ) * 0x1f25 );
			}
			var vb = ( ver << 12 ) | vr;
			for ( i = 0; i < 18; i++ ) {
				var a = size - 11 + ( i % 3 ), b = Math.floor( i / 3 );
				set( a, b, bit( vb, i ) );
				set( b, a, bit( vb, i ) );
			}
		}
		var n = 0;
		for ( var right = size - 1; right >= 1; right -= 2 ) {
			if ( 6 === right ) {
				right = 5;
			}
			for ( var vert = 0; vert < size; vert++ ) {
				for ( j = 0; j < 2; j++ ) {
					var x = right - j, up = 0 === ( ( right + 1 ) & 2 ), y = up ? size - 1 - vert : vert;
					if ( ! fn[ y ][ x ] && n < all.length * 8 ) {
						m[ y ][ x ] = bit( all[ n >>> 3 ], 7 - ( n & 7 ) );
						n++;
					}
				}
			}
		}
		var masks = [
			function ( x, y ) { return 0 === ( x + y ) % 2; },
			function ( x, y ) { return 0 === y % 2; },
			function ( x ) { return 0 === x % 3; },
			function ( x, y ) { return 0 === ( x + y ) % 3; },
			function ( x, y ) { return 0 === ( Math.floor( x / 3 ) + Math.floor( y / 2 ) ) % 2; },
			function ( x, y ) { return 0 === ( ( x * y ) % 2 ) + ( ( x * y ) % 3 ); },
			function ( x, y ) { return 0 === ( ( ( x * y ) % 2 ) + ( ( x * y ) % 3 ) ) % 2; },
			function ( x, y ) { return 0 === ( ( ( x + y ) % 2 ) + ( ( x * y ) % 3 ) ) % 2; },
		];
		var flip = function ( k ) {
			for ( var y = 0; y < size; y++ ) {
				for ( var x = 0; x < size; x++ ) {
					if ( ! fn[ y ][ x ] && masks[ k ]( x, y ) ) {
						m[ y ][ x ] = ! m[ y ][ x ];
					}
				}
			}
		};
		// Pick the mask with the fewest long runs and 2x2 blocks.
		var best = 0, low = Infinity;
		for ( var k = 0; k < 8; k++ ) {
			flip( k );
			var score = 0;
			for ( var y = 0; y < size; y++ ) {
				var runR = 1, runC = 1;
				for ( var x = 1; x < size; x++ ) {
					runR = m[ y ][ x ] === m[ y ][ x - 1 ] ? runR + 1 : 1;
					runC = m[ x ][ y ] === m[ x - 1 ][ y ] ? runC + 1 : 1;
					score += ( 5 === runR ? 3 : ( runR > 5 ? 1 : 0 ) ) + ( 5 === runC ? 3 : ( runC > 5 ? 1 : 0 ) );
					if ( y > 0 && m[ y ][ x ] === m[ y ][ x - 1 ] && m[ y ][ x ] === m[ y - 1 ][ x ] && m[ y ][ x ] === m[ y - 1 ][ x - 1 ] ) {
						score += 3;
					}
				}
			}
			if ( score < low ) {
				low = score;
				best = k;
			}
			flip( k );
		}
		flip( best );
		format( best );
		var path = '';
		for ( var yy = 0; yy < size; yy++ ) {
			for ( var xx = 0; xx < size; xx++ ) {
				if ( m[ yy ][ xx ] ) {
					path += 'M' + ( xx + 4 ) + ',' + ( yy + 4 ) + 'h1v1h-1z';
				}
			}
		}
		return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' + ( size + 8 ) + ' ' + ( size + 8 ) + '" width="220" height="220" shape-rendering="crispEdges"><rect width="100%" height="100%" fill="#fff"/><path d="' + path + '" fill="#000"/></svg>';
	}

	var all = $( '.fwhl-all' );
	if ( all ) {
		all.addEventListener( 'change', function () {
			$$( 'input[name="ids[]"]' ).forEach( function ( c ) {
				c.checked = all.checked;
			} );
		} );
	}
	var rs = $( '.fwhl-reset button' );
	if ( rs ) {
		rs.addEventListener( 'click', function ( e ) {
			if ( ! window.confirm( I.confirmRs ) ) {
				e.preventDefault();
			}
		} );
	}
	var del = $( '.fwhl-delete' );
	if ( del ) {
		del.addEventListener( 'click', function ( e ) {
			if ( ! window.confirm( I.confirmDl ) ) {
				e.preventDefault();
			}
		} );
	}
}() );
