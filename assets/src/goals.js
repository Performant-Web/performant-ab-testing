/**
 * The scroll and time goals (SPEC F10). Started by inline.js after a view, and only then.
 * Nothing is stored and nothing is sent until the goal is met; the caller sends the one conv.
 */

/** Scroll goal: the page can scroll and the bottom edge of the window is at or past target percent of it. */
const scrollHit = ( scrollY, innerHeight, scrollHeight, target ) =>
	scrollHeight > innerHeight && ( ( scrollY + innerHeight ) / scrollHeight ) * 100 >= target;

/** Time goal: the milliseconds still to wait, never below 0. */
const timeLeft = ( targetMs, elapsedMs ) => Math.max( 0, targetMs - elapsedMs );

/** Run fn at most once per frame, however many times the returned function is called before it. */
const frameThrottle = ( raf, fn ) => {
	let waiting = false;
	return () => {
		if ( waiting ) {
			return;
		}
		waiting = true;
		raf( () => {
			waiting = false;
			fn();
		} );
	};
};

/**
 * Watch the scroll depth: once now, then at most once per frame; one send, then the listener goes.
 *
 * @param {Window}   win    The window.
 * @param {Document} doc    The document.
 * @param {number}   target Percent of the page.
 * @param {Function} send   Sends the conv.
 */
const watchScroll = ( win, doc, target, send ) => {
	let done = false;
	const check = () => {
		if ( done || ! scrollHit( win.scrollY, win.innerHeight, doc.documentElement.scrollHeight, target ) ) {
			return;
		}
		done = true;
		win.removeEventListener( 'scroll', onScroll );
		send();
	};
	const onScroll = frameThrottle( ( f ) => win.requestAnimationFrame( f ), check );
	win.addEventListener( 'scroll', onScroll, { passive: true } );
	check();
};

/**
 * Watch the visible time, from now: a timer, paused while the page is hidden.
 *
 * @param {Window}   win     The window.
 * @param {Document} doc     The document.
 * @param {number}   seconds Visible seconds to wait.
 * @param {Function} send    Sends the conv.
 */
const watchTime = ( win, doc, seconds, send ) => {
	const total = seconds * 1000;
	const now = () => win.performance.now();
	let elapsed = 0;
	let started = null;
	let timer = 0;
	let done = false;
	const start = () => {
		started = now();
		timer = win.setTimeout( fire, timeLeft( total, elapsed ) );
	};
	const pause = () => {
		win.clearTimeout( timer );
		elapsed += now() - started;
		started = null;
	};
	const onChange = () => {
		if ( 'hidden' === doc.visibilityState && null !== started ) {
			pause();
		} else if ( 'visible' === doc.visibilityState && null === started && ! done ) {
			start();
		}
	};
	function fire() {
		done = true;
		doc.removeEventListener( 'visibilitychange', onChange );
		send();
	}
	doc.addEventListener( 'visibilitychange', onChange );
	if ( 'visible' === doc.visibilityState ) {
		start();
	}
};

module.exports = { scrollHit, timeLeft, frameThrottle, watchScroll, watchTime };
