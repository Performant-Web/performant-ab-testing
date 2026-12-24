import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';
import { labContext, labMarkPage, labSetUp, labTearDown, seedTest, type LabPages } from './utils/lab';

// F2 classes: a draft test marks its B version hidden by one inline style, with no script.
test.describe( 'Class marking', () => {
	let pages: LabPages;
	let testId: number;

	test.beforeAll( async ( { requestUtils } ) => {
		pages = await labSetUp( requestUtils );
		testId = ( await seedTest( requestUtils, { post_id: pages.classic.id, status: 'draft' } ) ).id;
		await labMarkPage( requestUtils, 'classic', pages.classic.id, testId );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await labTearDown( requestUtils );
		// Delete this test's row and rebuild the map, so the option stays as a production site leaves it.
		testsCli( `wp eval 'Performant\\AbTesting\\Tests::delete( ${ testId } ); Performant\\AbTesting\\Tests::rebuild_map();'` );
	} );

	test( 'logged out, one style hides B and no script is printed', async ( { browser } ) => {
		const context = await labContext( browser );
		const page = await context.newPage();
		const response = await page.goto( pages.classic.link );
		const html = await ( response as NonNullable< typeof response > ).text();
		expect( html.match( /<style id="perfab-css"/g ) ).toHaveLength( 1 );
		expect( html ).toContain( `<style id="perfab-css" data-no-optimize="1">.perfab-${ testId }-b{display:none!important}</style>` );
		expect( html ).not.toContain( 'id="perfab-js"' );
		await expect( page.locator( `.perfab-${ testId }-a` ) ).toBeVisible();
		const display = await page.locator( `.perfab-${ testId }-b` ).evaluate( ( el ) => getComputedStyle( el ).display );
		expect( display ).toBe( 'none' );
		await context.close();
	} );
} );
