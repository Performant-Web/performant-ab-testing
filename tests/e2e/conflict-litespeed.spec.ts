import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { countsOf, expectSetting, headOf, pluginInstalled, wp } from './utils/conflict';
import { fixedDraws, labContext, labMarkPage, labSetUp, labTearDown, seedTest, type LabPages } from './utils/lab';

// SPEC F7, LiteSpeed Cache criterion; §15 questions 1 and 3. Nightly: the plugin is only in the nightly stack, so elsewhere every test here skips, with that reason.
// LiteSpeed's page cache needs a LiteSpeed server and is on the release checklist; its optimiser runs anywhere.
const SLUG = 'litespeed-cache';
const OPTIMISE = [ 'optm-js_min', 'optm-js_comb', 'optm-js_comb_ext_inl', 'optm-css_min', 'optm-css_comb', 'optm-css_comb_ext_inl' ];

for ( const [ name, value ] of [ [ 'Deferred', 1 ], [ 'Delayed', 2 ] ] as const ) {
	test.describe( `LiteSpeed Cache, Load JS Deferred = ${ name } @conflict`, () => {
		let pages: LabPages;
		let testId = 0;

		test.beforeAll( async ( { requestUtils } ) => {
			test.skip( ! pluginInstalled( SLUG ), 'the nightly stack did not install LiteSpeed Cache' );
			wp( `plugin activate ${ SLUG }` );
			for ( const key of OPTIMISE ) {
				wp( `litespeed-option set ${ key } true` );
			}
			wp( `litespeed-option set optm-js_defer ${ value }` );
			for ( const key of OPTIMISE ) {
				expectSetting( `LiteSpeed option ${ key }`, wp( `litespeed-option get ${ key }` ), [ '1', 'true' ] );
			}
			expectSetting( 'LiteSpeed option optm-js_defer', wp( 'litespeed-option get optm-js_defer' ), [ String( value ) ] );
			pages = await labSetUp( requestUtils );
			testId = ( await seedTest( requestUtils, { post_id: pages.classic.id, status: 'running' } ) ).id;
			await labMarkPage( requestUtils, 'classic', pages.classic.id, testId );
		} );

		test.afterAll( async ( { requestUtils } ) => {
			if ( pluginInstalled( SLUG ) ) {
				wp( `plugin deactivate ${ SLUG }` );
			}
			await labTearDown( requestUtils );
		} );

		test( 'our script stays first in the head, late stays 0', async ( { browser } ) => {
			const anonymous = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
			const html = await ( await anonymous.request.get( pages.classic.link ) ).text();
			await anonymous.close();
			// F3's inline script is not shipped on every head; say so rather than pass.
			test.skip( ! html.includes( 'id="perfab-js"' ), 'the inline script (F3) is not printed on this head' );

			const head = headOf( html );
			const ours = head.indexOf( 'id="perfab-js"' );
			expect( ours ).toBeGreaterThan( -1 );
			const firstScript = head.search( /<script\b/ );
			expect( head.slice( firstScript, ours ).match( /<script\b/g )?.length ?? 0 ).toBe( 1 ); // only ours opens the first script tag

			const context = await labContext( browser );
			for ( let i = 0; i < 20; i++ ) {
				const page = await context.newPage();
				await fixedDraws( page, [ i % 2 === 0 ? 0.2 : 0.7 ] );
				await page.goto( pages.classic.link );
				await page.close();
			}
			await expect.poll( () => { const c = countsOf( testId ); return c.view_a + c.view_b; } ).toBe( 20 );
			expect( countsOf( testId ).late ).toBe( 0 );
			await context.close();
		} );
	} );
}
