import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';
import { fixedDraws, labContext, labMarkPage, labSetUp, labTearDown, seedTest, settled, STANDARD_DRAWS, type LabPages } from './utils/lab';

// Must never 2 (SPEC §6.2), F4 criterion 11: 200 page views with clicks leave nothing in the browser.
test.describe( 'Nothing is kept in the browser', () => {
	let pages: LabPages;

	test.beforeAll( async ( { requestUtils } ) => {
		pages = await labSetUp( requestUtils );
		const { id } = await seedTest( requestUtils, { post_id: pages.landing.id, status: 'running', goal: 'click' } );
		await labMarkPage( requestUtils, 'landing', pages.landing.id, id );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await labTearDown( requestUtils );
		testsCli( 'wp option delete perfab_pages || true' );
	} );

	test( '200 page views with clicks add no cookie, storage, database or cache', async ( { browser } ) => {
		const context = await labContext( browser );
		const page = await context.newPage();
		await fixedDraws( page, STANDARD_DRAWS );
		const setCookies: string[] = [];
		page.on( 'response', async ( r ) => {
			if ( r.url().startsWith( 'http://localhost:8888' ) && ( await r.headerValue( 'set-cookie' ) ) ) {
				setCookies.push( r.url() );
			}
		} );
		for ( let i = 0; i < 200; i++ ) {
			await page.goto( pages.landing.link );
			await page.locator( 'a[href="/about/"]' ).evaluate( ( a ) => a.addEventListener( 'click', ( e ) => e.preventDefault() ) );
			await page.locator( 'a[href="/about/"]' ).click();
		}
		await settled( page );
		const kept = await page.evaluate( async () => ( {
			cookie: document.cookie,
			local: localStorage.length,
			// WordPress core's emoji check keeps one key of its own; nothing of ours may be there.
			session: Object.keys( sessionStorage ).filter( ( k ) => k !== 'wpEmojiSettingsSupports' ),
			databases: ( await indexedDB.databases() ).length,
			caches: ( await caches.keys() ).length,
		} ) );
		expect( kept ).toEqual( { cookie: '', local: 0, session: [], databases: 0, caches: 0 } );
		expect( setCookies ).toEqual( [] );
		await context.close();
	} );
} );
