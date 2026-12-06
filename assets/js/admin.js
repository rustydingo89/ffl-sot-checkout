/* FFL/SOT Checkout admin helpers: rules table rows and select-all. */
( function () {
	'use strict';
	document.addEventListener( 'click', function ( e ) {
		var t = e.target;
		if ( t.classList.contains( 'ffl-sot-add-rule' ) ) {
			var tpl = document.getElementById( 'ffl-sot-rule-template' );
			var body = document.querySelector( '.ffl-sot-rules tbody' );
			if ( tpl && body ) {
				var html = tpl.innerHTML.replace( /__i__/g, 'n' + Date.now() );
				body.insertAdjacentHTML( 'beforeend', html );
			}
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
