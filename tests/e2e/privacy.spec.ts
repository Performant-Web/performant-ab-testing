import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';
import { fixedDraws, labContext, labMarkPage, labSetUp, labTearDown, seedTest, settled, SHARE_30_DRAWS, STANDARD_DRAWS, type LabPages } from './utils/lab';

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

	// F10 criterion 9: scrolling and waiting leave nothing in the browser and cost at most 2 requests a page view.
	test( '200 scrolled page views add nothing and make at most 2 requests each', async ( { browser, requestUtils } ) => {
		test.setTimeout( 600_000 );
		const { id } = await seedTest( requestUtils, { post_id: pages.long.id, status: 'running', goal: 'scroll', goal_target: '50' } );
		await labMarkPage( requestUtils, 'long', pages.long.id, id );
		const context = await labContext( browser );
		const page = await context.newPage();
		await fixedDraws( page, STANDARD_DRAWS );
		let requests = 0;
		const seen: string[] = [];
		page.on( 'request', ( r ) => {
			if ( r.url().includes( 'performant-ab/v1/count' ) ) {
				requests++;
				seen.push( `${ requests }:${ r.postData() }` );
			}
		} );
		for ( let i = 0; i < 200; i++ ) {
			const before = requests;
			await page.goto( pages.long.link );
			await page.evaluate( () => window.scrollTo( 0, 1000 ) );
			await page.evaluate( () => new Promise( ( r ) => requestAnimationFrame( () => requestAnimationFrame( r ) ) ) );
			await page.evaluate( () => window.scrollTo( 0, 2200 ) );
			await settled( page );
			// A beacon's request event can reach us after the next page view has begun, and then it is
			// counted against that one. Wait until this page view's own two are in before the next.
			await expect.poll( () => requests - before, { message: seen.slice( -6 ).join( ' | ' ) } ).toBeGreaterThanOrEqual( 2 );
			expect( requests - before, seen.slice( -6 ).join( ' | ' ) ).toBeLessThanOrEqual( 2 );
		}
		await settled( page );
		expect( requests, 'the view and the one conv of each page view, nothing more' ).toBe( 400 );
		const kept = await page.evaluate( async () => ( {
			cookie: document.cookie,
			local: localStorage.length,
			session: Object.keys( sessionStorage ).filter( ( k ) => k !== 'wpEmojiSettingsSupports' ),
			databases: ( await indexedDB.databases() ).length,
			caches: ( await caches.keys() ).length,
		} ) );
		expect( kept ).toEqual( { cookie: '', local: 0, session: [], databases: 0, caches: 0 } );
		await context.close();
	} );

	// §12 v0.2: a share of 30 keeps nothing either.
	test( '200 page views of a share-30 test add no cookie or storage entry', async ( { browser, requestUtils } ) => {
		test.setTimeout( 600_000 );
		await seedTest( requestUtils, { post_id: pages.classic.id, status: 'running', goal: 'click', split: 30 } ).then( ( t ) => labMarkPage( requestUtils, 'classic', pages.classic.id, t.id ) );
		const context = await labContext( browser );
		const page = await context.newPage();
		await fixedDraws( page, SHARE_30_DRAWS );
		const setCookies: string[] = [];
		page.on( 'response', async ( r ) => {
			if ( r.url().startsWith( 'http://localhost:8888' ) && ( await r.headerValue( 'set-cookie' ) ) ) {
				setCookies.push( r.url() );
			}
		} );
		for ( let i = 0; i < 200; i++ ) {
			await page.goto( pages.classic.link );
		}
		await settled( page );
		const kept = await page.evaluate( async () => ( {
			cookie: document.cookie,
			local: localStorage.length,
			session: Object.keys( sessionStorage ).filter( ( k ) => k !== 'wpEmojiSettingsSupports' ),
			databases: ( await indexedDB.databases() ).length,
			caches: ( await caches.keys() ).length,
		} ) );
		expect( kept ).toEqual( { cookie: '', local: 0, session: [], databases: 0, caches: 0 } );
		expect( setCookies ).toEqual( [] );
		await context.close();
	} );
} );
