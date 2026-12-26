// Run with `npm run test:js` (Node's own test runner, so no dependency).
const test = require( 'node:test' );
const assert = require( 'node:assert/strict' );
const { scrollHit, timeLeft, frameThrottle, watchTime } = require( '../../assets/src/goals.js' );

test( 'scrollHit: the bottom edge at or past the target', () => {
	assert.equal( scrollHit( 1000, 800, 3000, 50 ), true );
	assert.equal( scrollHit( 600, 800, 3000, 50 ), false );
	assert.equal( scrollHit( 2200, 800, 3000, 100 ), true );
} );

test( 'scrollHit: a page that cannot scroll never hits', () => {
	assert.equal( scrollHit( 0, 800, 700, 10 ), false );
	assert.equal( scrollHit( 0, 800, 800, 10 ), false );
} );

test( 'timeLeft: a pause at 6 s and a resume leaves 4 s', () => {
	assert.equal( timeLeft( 10000, 0 ), 10000 );
	assert.equal( timeLeft( 10000, 6000 ), 4000 );
	assert.equal( timeLeft( 10000, 12000 ), 0 );
} );

test( 'frameThrottle: many events in one frame run the check once', () => {
	const queue = [];
	let runs = 0;
	const onScroll = frameThrottle( ( f ) => queue.push( f ), () => runs++ );
	for ( let i = 0; i < 50; i++ ) {
		onScroll();
	}
	assert.equal( queue.length, 1 );
	queue.shift()();
	assert.equal( runs, 1 );
	onScroll();
	assert.equal( queue.length, 1 );
} );

test( 'watchTime: hidden at 6 s clears the timer; shown again waits the 4 s left, then sends once', () => {
	let now = 0;
	const timers = [];
	const cleared = [];
	const win = {
		performance: { now: () => now },
		setTimeout: ( fn, ms ) => timers.push( { fn, ms } ) && timers.length,
		clearTimeout: ( id ) => cleared.push( id ),
	};
	const listeners = [];
	const doc = {
		visibilityState: 'visible',
		addEventListener: ( type, fn ) => listeners.push( fn ),
		removeEventListener: ( type, fn ) => listeners.splice( listeners.indexOf( fn ), 1 ),
	};
	let sends = 0;
	watchTime( win, doc, 10, () => sends++ );
	assert.deepEqual( timers.map( ( t ) => t.ms ), [ 10000 ] );

	now = 6000;
	doc.visibilityState = 'hidden';
	listeners[ 0 ]();
	assert.deepEqual( cleared, [ 1 ] );

	now = 60000;
	doc.visibilityState = 'visible';
	listeners[ 0 ]();
	assert.deepEqual( timers.map( ( t ) => t.ms ), [ 10000, 4000 ] );
	assert.equal( sends, 0 );

	timers[ 1 ].fn();
	assert.equal( sends, 1 );
	assert.equal( listeners.length, 0 );
} );
