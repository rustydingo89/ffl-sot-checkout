/* Node tests for the browser helpers: node --test tests/js */
'use strict';
const test = require( 'node:test' );
const assert = require( 'node:assert' );
const { fmt, dealerValues, foundText, setStrings } = require( '../../assets/js/checkout.js' );
const { applySuggestions } = require( '../../assets/js/admin.js' );

test( 'fmt fills %s and numbered placeholders', () => {
	assert.strictEqual( fmt( 'Source: ATF list, %s.', 'March 2026' ), 'Source: ATF list, March 2026.' );
	assert.strictEqual( fmt( '%2$s then %1$s', 'a', 'b' ), 'b then a' );
	assert.strictEqual( fmt( undefined ), '' );
} );

test( 'dealerValues formats the dealer fields', () => {
	const v = dealerValues( { name: 'Example Arms (DEMO)', license: '9-00-001-01-6A-00001', city: 'Demoville', state: 'YY', zip: '00101', phone: '5550100001' } );
	assert.deepStrictEqual( v, { name: 'Example Arms (DEMO)', license: '9-00-001-01-6A-00001', city: 'Demoville, YY 00101', phone: '(555) 010-0001' } );
	assert.strictEqual( dealerValues( { name: 'x', license: 'y', city: 'c', state: 'YY', zip: '1', phone: '' } ).phone, '' );
	assert.strictEqual( dealerValues( { name: 'x', license: 'y', city: 'c', state: 'YY', zip: '1', phone: '555-0100' } ).phone, '555-0100', 'non-10-digit numbers are left as typed' );
} );

function fakeSelect( value, hint ) {
	const classes = new Set();
	return {
		value,
		getAttribute: ( k ) => ( k === 'data-suggest' ? hint : null ),
		classList: { add: ( c ) => classes.add( c ), has: ( c ) => classes.has( c ) },
	};
}

test( 'applySuggestions fills only empty rows that have a hint', () => {
	const empty = fakeSelect( '', 'handgun' );
	const set = fakeSelect( 'accessory', 'handgun' );
	const none = fakeSelect( '', '' );
	assert.strictEqual( applySuggestions( [ empty, set, none ] ), 1 );
	assert.strictEqual( empty.value, 'handgun' );
	assert.ok( empty.classList.has( 'is-suggested' ) );
	assert.strictEqual( set.value, 'accessory', 'a class the shop chose is never replaced' );
	assert.strictEqual( none.value, '' );
} );

test( 'foundText picks none, one or many', () => {
	setStrings( { found: '%1$s dealers within %2$s miles, closest first.', foundOne: '1 dealer within %s miles.', none: 'No dealers found within %s miles.' } );
	assert.strictEqual( foundText( 0, 25 ), 'No dealers found within 25 miles.' );
	assert.strictEqual( foundText( 1, 25 ), '1 dealer within 25 miles.' );
	assert.strictEqual( foundText( 7, 50 ), '7 dealers within 50 miles, closest first.' );
} );
