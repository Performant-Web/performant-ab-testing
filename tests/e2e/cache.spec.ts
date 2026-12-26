import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { APIResponse } from '@playwright/test';
import { testsCli } from './utils/debug-log';
import { fixedDraws, labContext, labMarkPage, labSetUp, labState, labTearDown, seedTest, STANDARD_DRAWS, type LabPages } from './utils/lab';

// P1, F7, Must never 4 (SPEC §6.4): a tested page is the same bytes for every logged-out request and stays
// cacheable; each visitor's version is picked from that one stored copy. F7 criteria 1 and 2.

// Prints, at the very end of the page, whether anything defined DONOTCACHEPAGE while it was built.
const DNC_PROBE = 'wp-content/mu-plugins/abtestlab-dnc.php';
const CACHE_HEADERS = [ 'set-cookie', 'cache-control', 'pragma', 'expires', 'x-litespeed-cache-control' ];

function cacheHeaders( response: APIResponse ): Record< string, string | undefined > {
	const headers = response.headers();
	return Object.fromEntries( CACHE_HEADERS.map( ( name ) => [ name, headers[ name ] ] ) );
}

test.describe( 'A tested page stays one cacheable page', () => {
	let pages: LabPages;
	let id: number;

	test.beforeAll( async ( { requestUtils } ) => {
		pages = await labSetUp( requestUtils );
		id = ( await seedTest( requestUtils, { post_id: pages.classic.id, status: 'running', goal: 'click' } ) ).id;
		await labMarkPage( requestUtils, 'classic', pages.classic.id, id );
		testsCli(
			`printf '%s' '<?php add_action( "wp_footer", function () { echo "<!-- abtestlab-dnc:" . ( defined( "DONOTCACHEPAGE" ) ? "yes" : "no" ) . " -->"; }, PHP_INT_MAX );' > ${ DNC_PROBE }`
		);
	} );

	test.afterAll( async ( { requestUtils } ) => {
		testsCli( `rm -f ${ DNC_PROBE }` );
		testsCli( `wp eval '\\Performant\\AbTesting\\Tests::delete( ${ id } ); \\Performant\\AbTesting\\Counts::delete_for_test( ${ id } );'` );
		await labTearDown( requestUtils );
		testsCli( 'wp option delete perfab_pages || true' );
	} );

	test( 'two logged-out requests are byte-for-byte equal, with no cache header of ours and no DONOTCACHEPAGE', async ( { browser } ) => {
		const context = await labContext( browser );
		const first = await context.request.get( pages.classic.link );
		const second = await context.request.get( pages.classic.link );
		// The landing page has no test: whatever cache headers the stack sends for any page are not ours.
		const untested = await context.request.get( pages.landing.link );

		const body = await first.body();
		expect( body.toString(), 'the page prints our script' ).toContain( 'id="perfab-js"' );
		expect( body.toString() ).toContain( '<!-- abtestlab-dnc:no -->' );
		expect( ( await second.body() ).equals( body ), 'the two bodies are the same bytes' ).toBe( true );
		expect( first.headers()[ 'set-cookie' ] ).toBeUndefined();
		for ( const response of [ first, second ] ) {
			expect( cacheHeaders( response ) ).toEqual( cacheHeaders( untested ) );
		}
		await context.close();
	} );

	test( '200 views of the replayed copy with the standard draws: 100 show A, 100 show B, each counted', async ( { browser, requestUtils } ) => {
		test.setTimeout( 600_000 );
		await labState( requestUtils, { replay: [ pages.classic.id ] } );
		const context = await labContext( browser );
		const shown = { a: 0, b: 0 };

		for ( let i = 0; i < STANDARD_DRAWS.length; i++ ) {
			// A new tab per view, so each page view draws the next number of the list.
			const page = await context.newPage();
			await fixedDraws( page, [ STANDARD_DRAWS[ i ] ] );
			const counted = page.waitForResponse( ( r ) => r.url().includes( 'performant-ab/v1/count' ) );
			const response = await page.goto( pages.classic.link );
			if ( i > 0 ) {
				expect( response?.headers()[ 'x-lab-cache' ], `view ${ i + 1 } is the replayed copy` ).toBe( 'hit' );
			}
			const b = await page.locator( `.perfab-${ id }-b` ).isVisible();
			const a = await page.locator( `.perfab-${ id }-a` ).isVisible();
			expect( a !== b, `view ${ i + 1 } shows exactly one version` ).toBe( true );
			shown[ b ? 'b' : 'a' ]++;
			expect( ( await counted ).status() ).toBe( 204 );
			await page.close();
		}

		expect( shown ).toEqual( { a: 100, b: 100 } );
		await expect
			.poll( async () => {
				const read = await requestUtils.rest< { counts: Record< string, number > } >( { path: `/performant-ab/v1/tests/${ id }` } );
				return { view_a: read.counts.view_a, view_b: read.counts.view_b };
			} )
			.toEqual( { view_a: 100, view_b: 100 } );
		await labState( requestUtils, { replay: [] } );
		await context.close();
	} );
} );

// §12 v0.2, F10 criterion 10: the same bytes for a share-30 test and for a scroll-goal test.
for ( const c of [
	{ label: 'a share-30 test', page: 'classic', test: { goal: 'click', split: 30 } },
	{ label: 'a scroll-goal test', page: 'long', test: { goal: 'scroll', goal_target: '50' } },
] as const ) {
	test.describe( `A page with ${ c.label } stays one cacheable page`, () => {
		let pages: LabPages;

		test.beforeAll( async ( { requestUtils } ) => {
			pages = await labSetUp( requestUtils );
			const { id } = await seedTest( requestUtils, { post_id: pages[ c.page ].id, status: 'running', ...c.test } );
			await labMarkPage( requestUtils, c.page, pages[ c.page ].id, id );
		} );

		test.afterAll( async ( { requestUtils } ) => {
			await labTearDown( requestUtils );
			testsCli( 'wp option delete perfab_pages || true' );
		} );

		test( 'two logged-out requests are byte-for-byte equal with no Set-Cookie', async ( { browser } ) => {
			const context = await labContext( browser );
			const first = await context.request.get( pages[ c.page ].link );
			const second = await context.request.get( pages[ c.page ].link );
			const body = await first.body();
			expect( body.toString(), 'the page prints our script' ).toContain( 'id="perfab-js"' );
			expect( ( await second.body() ).equals( body ), 'the two bodies are the same bytes' ).toBe( true );
			expect( first.headers()[ 'set-cookie' ] ).toBeUndefined();
			expect( second.headers()[ 'set-cookie' ] ).toBeUndefined();
			await context.close();
		} );
	} );
}
