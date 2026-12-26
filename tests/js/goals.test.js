// Run with `npm run test:js` (Node's own test runner, so no dependency).
const test = require( 'node:test' );
const assert = require( 'node:assert/strict' );
const { scrollHit, timeLeft, frameThrottle } = require( '../../assets/src/goals.js' );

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
