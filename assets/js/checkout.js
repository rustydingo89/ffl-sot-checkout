/**
 * FFL/SOT Checkout: dealer finder for block and classic checkout.
 *
 * The shipping-rate radio is the only fulfillment control. This script never
 * selects a rate; it only shows the dealer finder when "ship to dealer" is
 * chosen and fills the dealer fields. The server validates everything again.
 */
( function () {
	'use strict';

	var C = ( typeof window !== 'undefined' && window.FFL_SOT ) || {};
	var T = C.i18n || {};
	var RADII = [ 10, 25, 50, 100 ];

	function el( tag, attrs, kids ) {
		var n = document.createElement( tag );
		Object.keys( attrs || {} ).forEach( function ( k ) {
			if ( k === 'text' ) {
				n.textContent = attrs[ k ];
			} else if ( k === 'class' ) {
				n.className = attrs[ k ];
			} else {
				n.setAttribute( k, attrs[ k ] );
			}
		} );
		( kids || [] ).forEach( function ( c ) {
			if ( c ) {
				n.appendChild( c );
			}
		} );
		return n;
	}

	function fmt( s ) {
		var args = Array.prototype.slice.call( arguments, 1 );
		return String( s || '' ).replace( /%(\d)\$s/g, function ( m, i ) {
			return args[ i - 1 ];
		} ).replace( /%s/, args[ 0 ] );
	}

	/**
	 * Build the finder panel.
	 *
	 * @param {Object}   opts
	 * @param {Function} opts.onPick  Called with a dealer record.
	 * @param {Function} opts.getZip  Returns a default ZIP.
	 * @param {Function} opts.isNfa   Returns true when the cart has an NFA item.
	 */
	function Panel( opts ) {
		var self = this;
		this.opts = opts;
		this.root = el( 'section', { class: 'ffl-sot-finder', 'aria-labelledby': 'ffl-sot-finder-title' } );
		this.root.appendChild( el( 'h3', { id: 'ffl-sot-finder-title', class: 'ffl-sot-finder__title', text: T.title } ) );
		this.nfa = el( 'p', { class: 'ffl-sot-finder__sot', text: T.sotNote } );
		this.root.appendChild( this.nfa );

		if ( ! C.ready ) {
			this.root.appendChild( el( 'p', { class: 'ffl-sot-finder__msg', text: T.notReady } ) );
			this.syncNfa();
			return;
		}
		this.zip = el( 'input', { type: 'text', inputmode: 'numeric', maxlength: '5', pattern: '[0-9]{5}', id: 'ffl-sot-zip', autocomplete: 'postal-code', class: 'ffl-sot-finder__zip' } );
		this.radius = el( 'select', { id: 'ffl-sot-radius', class: 'ffl-sot-finder__radius' } );
		RADII.forEach( function ( r ) {
			var o = el( 'option', { value: String( r ), text: r + ' ' + ( T.miles || 'mi' ) } );
			if ( r === 25 ) {
				o.selected = true;
			}
			self.radius.appendChild( o );
		} );
		this.btn = el( 'button', { type: 'button', class: 'ffl-sot-finder__go', text: T.search } );
		var form = el( 'div', { class: 'ffl-sot-finder__form' }, [
			el( 'label', { for: 'ffl-sot-zip', text: T.zip } ), this.zip,
			el( 'label', { for: 'ffl-sot-radius', text: T.within } ), this.radius,
			this.btn,
		] );
		this.root.appendChild( form );
		this.msg = el( 'p', { class: 'ffl-sot-finder__msg', role: 'status', 'aria-live': 'polite' } );
		this.list = el( 'ol', { class: 'ffl-sot-finder__list' } );
		this.chosen = el( 'div', { class: 'ffl-sot-finder__chosen', hidden: 'hidden' } );
		this.root.appendChild( this.msg );
		this.root.appendChild( this.chosen );
		this.root.appendChild( this.list );
		this.root.appendChild( el( 'p', { class: 'ffl-sot-finder__manual', text: T.manual } ) );
		if ( C.listMonth ) {
			this.root.appendChild( el( 'p', { class: 'ffl-sot-finder__source', text: fmt( T.listSource, C.listMonth ) } ) );
		}
		this.btn.addEventListener( 'click', function () {
			self.search();
		} );
		this.zip.addEventListener( 'keydown', function ( e ) {
			if ( e.key === 'Enter' ) {
				e.preventDefault();
				self.search();
			}
		} );
		this.syncNfa();
	}

	Panel.prototype.syncNfa = function () {
		this.nfa.hidden = ! this.opts.isNfa();
	};

	Panel.prototype.prefill = function () {
		if ( this.zip && ! this.zip.value ) {
			var z = String( this.opts.getZip() || '' ).replace( /\D/g, '' ).slice( 0, 5 );
			if ( z.length === 5 ) {
				this.zip.value = z;
			}
		}
	};

	Panel.prototype.search = function () {
		var self = this;
		var zip = ( this.zip.value || '' ).replace( /\D/g, '' );
		if ( zip.length !== 5 ) {
			this.msg.textContent = T.badZip;
			this.zip.focus();
			return;
		}
		var radius = this.radius.value;
		this.msg.textContent = T.searching;
		this.btn.disabled = true;
		this.list.textContent = '';
		var url = C.endpoint + ( C.endpoint.indexOf( '?' ) > -1 ? '&' : '?' ) + 'zip=' + zip + '&radius=' + radius;
		fetch( url, { credentials: 'same-origin', headers: { Accept: 'application/json' } } )
			.then( function ( r ) {
				return r.json().then( function ( j ) {
					return { ok: r.ok, body: j };
				} );
			} )
			.then( function ( res ) {
				self.btn.disabled = false;
				if ( ! res.ok ) {
					self.msg.textContent = ( res.body && res.body.message ) || T.failed;
					return;
				}
				var rows = res.body.results || [];
				self.msg.textContent = foundText( rows.length, radius );
				rows.forEach( function ( d ) {
					self.list.appendChild( self.row( d ) );
				} );
			} )
			.catch( function () {
				self.btn.disabled = false;
				self.msg.textContent = T.failed;
			} );
	};

	Panel.prototype.row = function ( d ) {
		var self = this;
		var pick = el( 'button', { type: 'button', class: 'ffl-sot-finder__pick', text: T.select } );
		pick.addEventListener( 'click', function () {
			self.choose( d );
		} );
		return el( 'li', { class: 'ffl-sot-dealer' }, [
			el( 'div', { class: 'ffl-sot-dealer__main' }, [
				el( 'strong', { text: d.name } ),
				el( 'span', { class: 'ffl-sot-dealer__addr', text: d.street + ', ' + d.city + ', ' + d.state + ' ' + d.zip } ),
				el( 'span', { class: 'ffl-sot-dealer__meta', text: d.license + ' · ' + d.miles + ' ' + ( T.miles || 'mi' ) } ),
			] ),
			pick,
		] );
	};

	Panel.prototype.choose = function ( d ) {
		var self = this;
		this.opts.onPick( d );
		this.list.textContent = '';
		this.msg.textContent = '';
		this.chosen.textContent = '';
		var change = el( 'button', { type: 'button', class: 'ffl-sot-finder__change', text: T.change } );
		change.addEventListener( 'click', function () {
			self.chosen.hidden = true;
			self.search();
		} );
		this.chosen.appendChild( el( 'p', {}, [ el( 'span', { class: 'ffl-sot-finder__tick', text: '✔ ' + T.selected + ': ' } ), el( 'strong', { text: d.name } ) ] ) );
		this.chosen.appendChild( el( 'p', { class: 'ffl-sot-dealer__addr', text: d.street + ', ' + d.city + ', ' + d.state + ' ' + d.zip + ' · ' + d.license } ) );
		if ( this.opts.isNfa() ) {
			this.chosen.appendChild( el( 'p', { class: 'ffl-sot-badge ffl-sot-badge--sot', text: T.sotBadge } ) );
		}
		this.chosen.appendChild( change );
		this.chosen.hidden = false;
	};

	function foundText( n, radius ) {
		if ( ! n ) {
			return fmt( T.none, radius );
		}
		return 1 === n && T.foundOne ? fmt( T.foundOne, radius ) : fmt( T.found, n, radius );
	}

	function dealerValues( d ) {
		return {
			name: d.name,
			license: d.license,
			city: d.city + ', ' + d.state + ' ' + d.zip,
			phone: d.phone ? String( d.phone ).replace( /^(\d{3})(\d{3})(\d{4})$/, '($1) $2-$3' ) : '',
		};
	}

	/* ---------- Block checkout ---------- */

	function initBlocks() {
		var wp = window.wp;
		if ( ! wp || ! wp.data || ! wp.data.select( 'wc/store/cart' ) ) {
			return false;
		}
		var panel = null;
		var flags = {};

		function cartFlags() {
			var cart = wp.data.select( 'wc/store/cart' ).getCartData() || {};
			return ( cart.extensions && cart.extensions.fflsot ) || {};
		}

		function zip() {
			var cart = wp.data.select( 'wc/store/cart' ).getCartData() || {};
			return ( cart.shippingAddress && cart.shippingAddress.postcode ) || '';
		}

		function mount() {
			var anchor = document.querySelector( '.wp-block-woocommerce-checkout-shipping-methods-block' ) || document.getElementById( 'shipping-option' );
			if ( ! anchor || ! anchor.parentNode ) {
				return;
			}
			if ( ! panel ) {
				panel = new Panel( {
					getZip: zip,
					isNfa: function () {
						return !! flags.has_nfa;
					},
					onPick: function ( d ) {
						var v = dealerValues( d );
						var f = C.fields;
						var add = {};
						add[ f.name ] = v.name;
						add[ f.license ] = v.license;
						add[ f.city ] = v.city;
						add[ f.phone ] = v.phone;
						var store = wp.data.dispatch( 'wc/store/checkout' );
						var cur = wp.data.select( 'wc/store/checkout' ).getAdditionalFields ? wp.data.select( 'wc/store/checkout' ).getAdditionalFields() : {};
						store.setAdditionalFields( Object.assign( {}, cur, add ) );
					},
				} );
			}
			if ( panel.root.parentNode !== anchor.parentNode || panel.root.previousSibling !== anchor ) {
				anchor.parentNode.insertBefore( panel.root, anchor.nextSibling );
			}
			panel.syncNfa();
			panel.prefill();
		}

		function unmount() {
			if ( panel && panel.root.parentNode ) {
				panel.root.parentNode.removeChild( panel.root );
			}
		}

		var last = null;
		function sync() {
			flags = cartFlags();
			var key = JSON.stringify( flags );
			var want = !! flags.show_dealer;
			if ( want ) {
				mount();
			} else if ( key !== last ) {
				unmount();
			}
			last = key;
		}

		wp.data.subscribe( sync, 'wc/store/cart' );
		// The checkout DOM renders after the store; re-check briefly on load.
		var tries = 0;
		var t = setInterval( function () {
			sync();
			if ( ++tries > 20 ) {
				clearInterval( t );
			}
		}, 500 );
		return true;
	}

	/* ---------- Classic checkout ---------- */

	function initClassic() {
		var form = document.querySelector( 'form.checkout' );
		if ( ! form ) {
			return false;
		}
		var panel = null;
		function byId( id ) {
			return document.getElementById( id );
		}
		function chosenDealer() {
			var r = form.querySelector( 'input[name^="shipping_method"]:checked' ) || form.querySelector( 'input[type="hidden"][name^="shipping_method"]' );
			var all = form.querySelectorAll( 'input[name^="shipping_method"]' );
			for ( var i = 0; i < all.length; i++ ) {
				if ( ( all[ i ].checked || all[ i ].type === 'hidden' ) && all[ i ].value === 'ffl_sot_transfer:dealer' ) {
					return true;
				}
			}
			return !! ( r && r.value === 'ffl_sot_transfer:dealer' );
		}
		function sync() {
			var box = form.querySelector( '[data-ffl-sot-dealer-fields]' );
			if ( ! box ) {
				return;
			}
			var on = chosenDealer();
			box.hidden = ! on;
			if ( ! panel ) {
				panel = new Panel( {
					getZip: function () {
						var s = byId( 'shipping_postcode' );
						var b = byId( 'billing_postcode' );
						return ( s && s.value ) || ( b && b.value ) || '';
					},
					isNfa: function () {
						return !! byId( 'ffl_sot_nfa_ack' );
					},
					onPick: function ( d ) {
						var v = dealerValues( d );
						[ 'name', 'license', 'city', 'phone' ].forEach( function ( k ) {
							var i = byId( 'ffl_sot_dealer_' + k );
							if ( i ) {
								i.value = v[ k ];
								i.dispatchEvent( new Event( 'change', { bubbles: true } ) );
							}
						} );
					},
				} );
				box.parentNode.insertBefore( panel.root, box );
			}
			panel.root.hidden = ! on;
			if ( on ) {
				panel.prefill();
			}
		}
		form.addEventListener( 'change', function ( e ) {
			if ( e.target && /^shipping_method/.test( e.target.name || '' ) ) {
				sync();
			}
		} );
		if ( window.jQuery ) {
			window.jQuery( document.body ).on( 'updated_checkout', sync );
		}
		sync();
		return true;
	}

	// Pure helpers are exported for the Node tests in tests/js.
	if ( typeof module !== 'undefined' && module.exports ) {
		module.exports = { fmt: fmt, dealerValues: dealerValues, foundText: foundText, setStrings: function ( t ) {
			T = t;
		} };
	}
	if ( typeof document === 'undefined' ) {
		return;
	}

	function boot() {
		if ( document.querySelector( '.wp-block-woocommerce-checkout' ) ) {
			initBlocks();
		} else {
			initClassic();
		}
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
}() );
