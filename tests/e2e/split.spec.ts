import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';
import { fixedDraws, labContext, labMarkPage, labSetUp, labState, labTearDown, seedTest, SHARE_30_DRAWS, type LabPages } from './utils/lab';

// F9, the draw: a running share-30 test on a replayed copy of the page; 200 views give 140 for A and 60 for B.
test.describe( 'The draw uses the test share', () => {
	let pages: LabPages;
	let id: number;

	test.beforeAll( async ( { requestUtils } ) => {
		pages = await labSetUp( requestUtils );
		id = ( await seedTest( requestUtils, { post_id: pages.classic.id, status: 'running', goal: 'click', split: 30 } ) ).id;
		await labMarkPage( requestUtils, 'classic', pages.classic.id, id );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await labState( requestUtils, { replay: [] } );
		await labTearDown( requestUtils );
		testsCli( 'wp option delete perfab_pages || true' );
	} );

	test( '200 views of the replayed copy at share 30: 140 show A, 60 show B, each counted', async ( { browser, requestUtils } ) => {
		test.setTimeout( 600_000 );
		await labState( requestUtils, { replay: [ pages.classic.id ] } );
		const context = await labContext( browser );
		const shown = { a: 0, b: 0 };

		for ( let i = 0; i < SHARE_30_DRAWS.length; i++ ) {
			const page = await context.newPage();
			await fixedDraws( page, [ SHARE_30_DRAWS[ i ] ] );
			const counted = page.waitForResponse( ( r ) => r.url().includes( 'performant-ab/v1/count' ) );
			const response = await page.goto( pages.classic.link );
			if ( i === 0 ) {
				expect( await response?.text(), 'the settings carry the share' ).toContain( '"s":30' );
			}
			shown[ ( await page.locator( `.perfab-${ id }-b` ).isVisible() ) ? 'b' : 'a' ]++;
			expect( ( await counted ).status() ).toBe( 204 );
			await page.close();
		}

		expect( shown ).toEqual( { a: 140, b: 60 } );
		await expect
			.poll( async () => {
				const read = await requestUtils.rest< { counts: Record< string, number > } >( { path: `/performant-ab/v1/tests/${ id }` } );
				return { view_a: read.counts.view_a, view_b: read.counts.view_b };
			} )
			.toEqual( { view_a: 140, view_b: 60 } );
		await context.close();
	} );
} );
