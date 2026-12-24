import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';
import {
	fixedDraws,
	labContext,
	labPageChanged,
	labSetUp,
	labSpies,
	labState,
	labTearDown,
	labMarkPage,
	seedTest,
	type LabPages,
} from './utils/lab';

// The A/B lab proves itself (SPEC §12): fixed draws, the replay cache, the delay switch, the spies, seed-test.
const STAND_IN = 'wp-content/mu-plugins/abtestlab-stand-in.php';

test.describe( 'A/B lab', () => {
	let pages: LabPages;

	test.beforeAll( async ( { requestUtils } ) => {
		pages = await labSetUp( requestUtils );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		testsCli( `rm -f ${ STAND_IN }` );
		await labTearDown( requestUtils );
	} );

	// The four Math.random() calls assume no page script draws before them. That holds
	// because the lab pages print no script of ours while this test runs.
	test( 'fixed draws return 0.2, 0.7, 0.2, 0.7', async ( { browser } ) => {
		const context = await labContext( browser );
		const page = await context.newPage();
		await fixedDraws( page );
		await page.goto( pages.classic.link );
		const draws = await page.evaluate( () => [ Math.random(), Math.random(), Math.random(), Math.random() ] );
		expect( draws ).toEqual( [ 0.2, 0.7, 0.2, 0.7 ] );
		await context.close();
	} );

	test( 'the replay cache serves the same bytes until the page changes', async ( { browser, requestUtils } ) => {
		await labState( requestUtils, { replay: [ pages.classic.id ] } );
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const get = () => context.request.get( pages.classic.link );

		const first = await get();
		expect( first.headers()[ 'x-lab-cache' ] ).toBeUndefined();
		const second = await get();
		expect( second.headers()[ 'x-lab-cache' ] ).toBe( 'hit' );
		expect( ( await second.body() ).equals( await first.body() ) ).toBe( true );

		await labPageChanged( requestUtils, pages.classic.id );
		const third = await get();
		expect( third.headers()[ 'x-lab-cache' ] ).toBeUndefined();

		await labState( requestUtils, { replay: [] } );
		await context.close();
	} );

	test( 'the delay switch moves the script tag to the end of the body', async ( { browser, requestUtils } ) => {
		testsCli(
			`printf '%s' '<?php add_action( "wp_head", function () { echo "<script id=\\"perfab-js\\">window.standIn=1;</script>"; } );' > ${ STAND_IN }`
		);
		await labState( requestUtils, { delay: true } );
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const html = await ( await context.request.get( pages.classic.link ) ).text();
		const head = html.slice( 0, html.indexOf( '</head>' ) );
		expect( head ).not.toContain( 'id="perfab-js"' );
		const tag = html.indexOf( '<script id="perfab-js"' );
		expect( tag ).toBeGreaterThan( html.indexOf( '<body' ) );
		expect( html.slice( tag ) ).not.toMatch( /<(div|p|h[1-6]|header|footer|main|section)[ >]/ );
		await labState( requestUtils, { delay: false } );
		await context.close();
	} );

	test( 'spies record purge calls and seed-test makes a running test', async ( { page, requestUtils } ) => {
		await labState( requestUtils, { clear_spies: true } );
		await page.goto( '/wp-admin/' );
		testsCli( `wp eval 'clean_post_cache( ${ pages.classic.id } );'` );
		const calls = ( await labSpies( requestUtils ) ).filter( ( c ) => c.name === 'clean_post_cache' );
		expect( calls ).toEqual( [ { name: 'clean_post_cache', post_id: pages.classic.id } ] );

		await labPageChanged( requestUtils, pages.classic.id );
		const changed = ( await labSpies( requestUtils ) ).filter( ( c ) => c.name === 'perfab_page_changed' );
		expect( changed ).toEqual( [ { name: 'perfab_page_changed', post_id: pages.classic.id } ] );

		const test1 = await seedTest( requestUtils, { post_id: pages.landing.id, status: 'running' } );
		expect( test1.status ).toBe( 'running' );
		await labMarkPage( requestUtils, 'landing', pages.landing.id, test1.id );
	} );
} );
