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

test( 'letterFor: the draw at the boundary of a share', () => {
	assert.equal( letterFor( 0.4999, 50 ), 'a' );
	assert.equal( letterFor( 0.5, 50 ), 'b' );
	assert.equal( letterFor( 0.6999, 30 ), 'a' );
	assert.equal( letterFor( 0.7, 30 ), 'b' );
	assert.equal( letterFor( 0.5, undefined ), 'b' );
	assert.equal( letterFor( 0.4999, undefined ), 'a' );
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

// The goal matchers take anything with closest(), so these tests need no DOM library.
const { clickHit, linkHit, formHit, mailSentHit } = require( '../../assets/src/inline.js' );

/** A fake element: its own selectors and the chain of ancestors it matches for closest(). */
const el = ( own, parent ) => ( {
	closest( sel ) {
		const wanted = sel.split( ',' );
		for ( let n = this; n; n = n.parent ) {
			if ( n.own.some( ( o ) => wanted.includes( o ) ) ) {
				return n;
			}
		}
		return null;
	},
	own,
	parent,
} );
const B = '.perfab-57-b';
const GOAL = '.perfab-goal-57';
const CLICKABLE = 'a[href],button,input[type=submit],input[type=button],[role=button]'.split( ',' );
const inB = el( [ B ] );
const inGoal = el( [ GOAL ] );

test( 'clickHit: link in B, button in a goal element, span in a link in B', () => {
	assert.ok( clickHit( el( CLICKABLE, inB ), 57, 'b' ) );
	assert.ok( clickHit( el( CLICKABLE, inGoal ), 57, 'b' ) );
	assert.ok( clickHit( el( [], el( CLICKABLE, inB ) ), 57, 'b' ) );
} );

test( 'clickHit: link outside the goal area, plain text in B, A element when B is shown', () => {
	assert.ok( ! clickHit( el( CLICKABLE, el( [] ) ), 57, 'b' ) );
	assert.ok( ! clickHit( el( [], inB ), 57, 'b' ) );
	assert.ok( ! clickHit( el( CLICKABLE, el( [ '.perfab-57-a' ] ) ), 57, 'b' ) );
} );

const anchor = ( host, pathname, href ) => Object.assign( el( [ 'a[href]' ] ), { host, pathname, href } );

test( 'linkHit: a path of this site', () => {
	assert.ok( linkHit( anchor( 'x.test', '/signup/team/', 'http://x.test/signup/team/' ), '/signup/', 'x.test' ) );
	assert.ok( ! linkHit( anchor( 'x.test', '/about/', 'http://x.test/about/' ), '/signup/', 'x.test' ) );
	assert.ok( ! linkHit( anchor( 'example.org', '/signup/', 'https://example.org/signup/' ), '/signup/', 'x.test' ) );
	assert.ok( ! linkHit( el( [] ), '/signup/', 'x.test' ) );
} );

test( 'linkHit: an address', () => {
	assert.ok( linkHit( anchor( 'example.org', '/x/y', 'https://example.org/x/y' ), 'https://example.org/x', 'x.test' ) );
	assert.ok( ! linkHit( anchor( 'example.com', '/x', 'https://example.com/x' ), 'https://example.org/x', 'x.test' ) );
} );

test( 'formHit and mailSentHit', () => {
	assert.ok( formHit( el( [], inGoal ), 57, 'b' ) );
	assert.ok( ! formHit( el( [], el( [] ) ), 57, 'b' ) );
	const cf7 = el( [ '.wpcf7' ], inGoal );
	assert.ok( ! formHit( el( [], cf7 ), 57, 'b' ) );
	assert.ok( mailSentHit( el( [], cf7 ), 57, 'b' ) );
	assert.ok( ! mailSentHit( el( [], el( [ '.wpcf7' ] ) ), 57, 'b' ) );
} );
