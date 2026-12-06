/* FFL/SOT Checkout admin helpers: rules table rows, select-all and category suggestions. */
( function () {
	'use strict';

	/**
	 * Copy each select's data-suggest value into it when the select is still empty.
	 * Rows the shop already set are never changed.
	 *
	 * @param {Array} selects Select elements (or objects with value, getAttribute, classList).
	 * @return {number} How many selects changed.
	 */
	function applySuggestions( selects ) {
		var n = 0;
		Array.prototype.forEach.call( selects, function ( s ) {
			var hint = s.getAttribute( 'data-suggest' );
			if ( hint && ! s.value ) {
				s.value = hint;
				s.classList.add( 'is-suggested' );
				n++;
			}
		} );
		return n;
	}

	if ( typeof module !== 'undefined' && module.exports ) {
		module.exports = { applySuggestions: applySuggestions };
	}
	if ( typeof document === 'undefined' ) {
		return;
	}

	document.addEventListener( 'click', function ( e ) {
		var t = e.target;
		if ( t.classList.contains( 'ffl-sot-add-rule' ) ) {
			var tpl = document.getElementById( 'ffl-sot-rule-template' );
			var body = document.querySelector( '.ffl-sot-rules tbody' );
			if ( tpl && body ) {
				var html = tpl.innerHTML.replace( /__i__/g, 'n' + Date.now() );
				body.insertAdjacentHTML( 'beforeend', html );
			}
		} else if ( t.classList.contains( 'ffl-sot-apply-suggestions' ) ) {
			applySuggestions( document.querySelectorAll( '.ffl-sot-cat-table select[data-suggest]' ) );
		} else if ( t.classList.contains( 'ffl-sot-remove-rule' ) ) {
			var row = t.closest( 'tr' );
			if ( row ) {
				row.parentNode.removeChild( row );
			}
		}
	} );
	document.addEventListener( 'change', function ( e ) {
		if ( e.target.classList.contains( 'ffl-sot-check-all' ) ) {
			var on = e.target.checked;
			document.querySelectorAll( '.ffl-sot-suggest tbody input[type="checkbox"]' ).forEach( function ( c ) {
				c.checked = on;
			} );
		}
	} );
}() );
