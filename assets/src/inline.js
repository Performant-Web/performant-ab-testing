/**
 * The inline script (SPEC F3, F4): draw, show, and the one report message.
 * It reads and writes no cookie or storage. Printed inline by Front\Head after the style tag.
 */

/** Below 0.5 is A; 0.5 and above is B. */
const letterFor = ( draw ) => ( draw < 0.5 ? 'a' : 'b' );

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

if ( typeof module !== 'undefined' && module.exports ) {
	module.exports = { letterFor, messageFor };
}

/** @param {{u:string,i:number,g:string,t:string,n:number}} c The config. */
window.perfab = function ( c ) {
	const d = document;
	const late = !! d.body;
	let letter = '';
	let sent = false;
	if ( ! late ) {
		letter = letterFor( Math.random() );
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
