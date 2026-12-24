// Run with `npm run test:js` (Node's own test runner, so no dependency).
const test = require( 'node:test' );
const assert = require( 'node:assert/strict' );

global.window = {}; // The script adds window.perfab when it loads.
const { letterFor, messageFor } = require( '../../assets/src/inline.js' );

test( 'letterFor: below 0.5 is a, 0.5 and above is b', () => {
	assert.equal( letterFor( 0.2 ), 'a' );
	assert.equal( letterFor( 0.5 ), 'b' );
	assert.equal( letterFor( 0.7 ), 'b' );
} );

test( 'messageFor: late', () => {
	assert.deepEqual( messageFor( 57, true, 1, 1, '' ), { t: 57, e: 'late' } );
} );

test( 'messageFor: missing without an A mark or a B mark', () => {
	assert.deepEqual( messageFor( 57, false, 0, 1, 'b' ), { t: 57, e: 'missing' } );
	assert.deepEqual( messageFor( 57, false, 1, 0, 'a' ), { t: 57, e: 'missing' } );
} );

test( 'messageFor: view with the letter', () => {
	assert.deepEqual( messageFor( 57, false, 2, 1, 'b' ), { t: 57, e: 'view', v: 'b' } );
} );
