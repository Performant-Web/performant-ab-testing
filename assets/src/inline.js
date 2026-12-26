/**
 * The inline script (SPEC F3, F4): draw, show, and the one report message.
 * It reads and writes no cookie or storage. Printed inline by Front\Head after the style tag.
 */

const { watchScroll, watchTime } = require( './goals' );

/** Below (100 - s) / 100 is A; that and above is B. A missing or non-numeric share is 50. */
const letterFor = ( draw, s ) => ( draw < ( 100 - ( s > 0 ? s : 50 ) ) / 100 ? 'a' : 'b' );

/**
 * The one message of a page view: late, missing (no A mark or no B mark) or view.
 *
 * @param {number}  id      The test.
 * @param {boolean} late    Step 1 applied.
 * @param {number}  marksA  Elements marked for A.
 * @param {number}  marksB  Elements marked for B.
 * @param {string}  letter  The version drawn.
 */
const messageFor = ( id, late, marksA, marksB, letter ) => {
	if ( late ) {
		return { t: id, e: 'late' };
	}
	if ( ! marksA || ! marksB ) {
		return { t: id, e: 'missing' };
	}
	return { t: id, e: 'view', v: letter };
};

/** What a click goal treats as a link or button. A link is an anchor with an href. */
const CLICKABLE = 'a[href],button,input[type=submit],input[type=button],[role=button]';

/** The goal area: the shown version's element or a goal element. <html> carries neither class. */
const areaOf = ( id, letter ) => '.perfab-' + id + '-' + letter + ',.perfab-goal-' + id;

/** Click goal: a link or button inside the goal area. */
const clickHit = ( target, id, letter ) => {
	const el = target.closest( CLICKABLE );
	return !! el && !! el.closest( areaOf( id, letter ) );
};

/** Link goal: a link to a path of this site (target starts with /) or to an address starting with target. */
const linkHit = ( target, wanted, host ) => {
	const a = target.closest( 'a[href]' );
	if ( ! a || ! wanted ) {
		return false;
	}
	return '/' === wanted[ 0 ] ? a.host === host && 0 === a.pathname.indexOf( wanted ) : 0 === a.href.indexOf( wanted );
};

/** Form goal on submit: a plain form inside the goal area; Contact Form 7 reports by wpcf7mailsent. */
const formHit = ( form, id, letter ) =>
	!! form.closest( areaOf( id, letter ) ) && ! form.closest( '.wpcf7' );

/** Form goal on wpcf7mailsent: from an element inside the goal area. */
const mailSentHit = ( target, id, letter ) => !! target.closest( areaOf( id, letter ) );

if ( typeof module !== 'undefined' && module.exports ) {
	module.exports = { letterFor, messageFor, clickHit, linkHit, formHit, mailSentHit };
}

/** @param {{u:string,i:number,g:string,t:string,n:number,s:number}} c The config. */
window.perfab = function ( c ) {
	const d = document;
	const late = !! d.body;
	let letter = '';
	let sent = false;
	if ( ! late ) {
		letter = letterFor( Math.random(), c.s );
		if ( 'b' === letter ) {
			d.documentElement.classList.add( 'perfab-show-' + c.i + '-b' );
		}
	}
	if ( c.n || ! navigator.sendBeacon ) {
		return;
	}
	const count = ( v ) => d.body.querySelectorAll( '.perfab-' + c.i + '-' + v ).length;
	const report = () => {
		if ( sent || 'visible' !== d.visibilityState ) {
			return;
		}
		sent = true;
		const m = messageFor( c.i, late, late ? 0 : count( 'a' ), late ? 0 : count( 'b' ), letter );
		navigator.sendBeacon( c.u, JSON.stringify( m ) );
		if ( 'view' === m.e ) {
			listen();
		}
	};
	// After a view, and only then: one conv per page view, sent as a beacon so a leaving click still counts.
	const listen = () => {
		let done = false;
		const send = () => navigator.sendBeacon( c.u, JSON.stringify( { t: c.i, e: 'conv', v: letter } ) );
		const target = parseInt( c.t, 10 );
		if ( ( 'scroll' === c.g || 'time' === c.g ) && target > 0 ) {
			( 'scroll' === c.g ? watchScroll : watchTime )( window, d, target, send );
			return;
		}
		const hit = ( on, test ) =>
			d.addEventListener( on, ( e ) => {
				if ( ! done && e.target.closest && test( e.target ) ) {
					done = true;
					navigator.sendBeacon( c.u, JSON.stringify( { t: c.i, e: 'conv', v: letter } ) );
				}
			}, true );
		if ( 'click' === c.g ) {
			hit( 'click', ( el ) => clickHit( el, c.i, letter ) );
		} else if ( 'link' === c.g ) {
			hit( 'click', ( el ) => linkHit( el, c.t, location.host ) );
		} else if ( 'form' === c.g ) {
			hit( 'submit', ( el ) => formHit( el, c.i, letter ) );
			hit( 'wpcf7mailsent', ( el ) => mailSentHit( el, c.i, letter ) );
		}
	};
	const parsed = () => {
		report();
		d.addEventListener( 'visibilitychange', report );
	};
	if ( 'loading' === d.readyState ) {
		d.addEventListener( 'DOMContentLoaded', parsed );
	} else {
		parsed();
	}
};
