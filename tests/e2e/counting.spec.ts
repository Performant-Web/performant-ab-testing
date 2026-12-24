import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { Browser } from '@playwright/test';
import type { RequestUtils } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';
import { fixedDraws, labContext, settled, labMarkPage, labSetUp, labTearDown, seedTest, type LabPages } from './utils/lab';

// F4, the sender: exactly one of late, missing or view, once the page is parsed and visible.
test.describe( 'Counting page views', () => {
	let pages: LabPages;
	let id: number;

	const stored = ( metric: string ): number =>
		Number( testsCli( `wp eval 'global $wpdb; echo (int) $wpdb->get_var( $wpdb->prepare( "SELECT n FROM " . \\Performant\\AbTesting\\Lifecycle::counts_table() . " WHERE test_id = %d AND metric = %s", ${ id }, "${ metric }" ) );'` ).trim() || 0 );

	test.beforeAll( async ( { requestUtils } ) => {
		pages = await labSetUp( requestUtils );
		id = ( await seedTest( requestUtils, { post_id: pages.landing.id, status: 'running', goal: 'click' } ) ).id;
		await labMarkPage( requestUtils, 'landing', pages.landing.id, id );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await labTearDown( requestUtils );
		testsCli( 'wp option delete perfab_pages || true' );
	} );

	test( 'a draw of 0.7 sends one view for B, answered 204 without a cookie', async ( { browser } ) => {
		const context = await labContext( browser );
		const page = await context.newPage();
		await fixedDraws( page, [ 0.7 ] );
		const before = stored( 'view_b' );
		const [ response ] = await Promise.all( [
			page.waitForResponse( ( r ) => r.url().includes( 'performant-ab/v1/count' ) ),
			page.goto( pages.landing.link ),
		] );
		expect( response.request().postData() ).toBe( JSON.stringify( { t: id, e: 'view', v: 'b' } ) );
		expect( response.status() ).toBe( 204 );
		expect( await response.headerValue( 'set-cookie' ) ).toBeNull();
		await expect.poll( () => stored( 'view_b' ) ).toBe( before + 1 );
		await context.close();
	} );

	test( 'a background tab sends nothing until it is shown, then one message', async ( { browser } ) => {
		const context = await labContext( browser );
		const page = await context.newPage();
		await fixedDraws( page, [ 0.7 ] );
		const bodies: string[] = [];
		page.on( 'request', ( r ) => r.url().includes( 'performant-ab/v1/count' ) && bodies.push( r.postData() ?? '' ) );
		await page.addInitScript( () => {
			Object.defineProperty( document, 'visibilityState', { configurable: true, get: () => ( ( window as never as { __v: string } ).__v ?? 'hidden' ) } );
		} );
		await page.goto( pages.landing.link );
		await settled( page );
		expect( bodies ).toHaveLength( 0 );
		await page.evaluate( () => {
			( window as never as { __v: string } ).__v = 'visible';
			document.dispatchEvent( new Event( 'visibilitychange' ) );
			document.dispatchEvent( new Event( 'visibilitychange' ) );
		} );
		await expect.poll( () => bodies.length ).toBe( 1 );
		await settled( page );
		expect( bodies ).toHaveLength( 1 );
		await context.close();
	} );

	test( 'with no element marked for B, one missing is sent and no view', async ( { browser, requestUtils } ) => {
		await requestUtils.rest( {
			method: 'POST',
			path: `/wp/v2/pages/${ pages.landing.id }`,
			data: { content: `<!-- wp:html --><div class="perfab-${ id }-a">Only A</div><!-- /wp:html -->` },
		} );
		for ( const draw of [ 0.2, 0.7 ] ) {
			const context = await labContext( browser );
			const page = await context.newPage();
			await fixedDraws( page, [ draw ] );
			const bodies: string[] = [];
			page.on( 'request', ( r ) => r.url().includes( 'performant-ab/v1/count' ) && bodies.push( r.postData() ?? '' ) );
			const viewBefore = stored( 'view_b' );
			await page.goto( pages.landing.link );
			await expect.poll( () => bodies.length ).toBe( 1 );
			expect( bodies[ 0 ] ).toBe( JSON.stringify( { t: id, e: 'missing' } ) );
			expect( stored( 'view_b' ) ).toBe( viewBefore );
			await context.close();
		}
	} );
} );

// F4, the goals: one conv per page view, only after a view, with the shown letter.
test.describe( 'Counting conversions', () => {
	let pages: LabPages;
	let id: number;

	const stored = ( metric: string ): number =>
		Number( testsCli( `wp eval 'global $wpdb; echo (int) $wpdb->get_var( $wpdb->prepare( "SELECT n FROM " . \\Performant\\AbTesting\\Lifecycle::counts_table() . " WHERE test_id = %d AND metric = %s", ${ id }, "${ metric }" ) );'` ).trim() || 0 );

	test.beforeAll( async ( { requestUtils } ) => {
		pages = await labSetUp( requestUtils );
	} );

	test.afterEach( async ( { requestUtils } ) => {
		await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/pages/${ pages.landing.id }`, params: { force: true } } ).catch( () => undefined );
		testsCli( 'wp option delete perfab_pages || true' );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await labTearDown( requestUtils );
	} );

	/** A fresh test with a goal on the landing page; returns a page loaded with the given draw and the conv bodies sent. */
	async function open( ru: RequestUtils, browser: Browser, goal: string, draw: number, target = '' ) {
		const landing = await ru.createPage( { title: 'Lab landing', content: '', status: 'publish' } );
		pages.landing = { id: landing.id, link: landing.link };
		id = ( await seedTest( ru, { post_id: landing.id, status: 'running', goal, goal_target: target || undefined } ) ).id;
		await labMarkPage( ru, 'landing', landing.id, id );
		const context = await labContext( browser );
		const page = await context.newPage();
		await fixedDraws( page, [ draw ] );
		const bodies: string[] = [];
		page.on( 'request', ( r ) => r.url().includes( 'performant-ab/v1/count' ) && bodies.push( r.postData() ?? '' ) );
		await page.goto( landing.link );
		await expect.poll( () => bodies.length ).toBe( 1 );
		const convs = () => bodies.filter( ( b ) => b.includes( '"conv"' ) );
		return { page, context, convs };
	}

	test( 'click goal, B shown: a link in B clicked twice sends one conv; outside sends none; a goal button sends one', async ( { browser, requestUtils } ) => {
		const { page, context, convs } = await open( requestUtils, browser, 'click', 0.7 );
		await page.locator( '.perfab-' + id + '-b a' ).evaluate( ( a ) => a.addEventListener( 'click', ( e ) => e.preventDefault() ) );
		await page.locator( 'a[href="/about/"]' ).evaluate( ( a ) => a.addEventListener( 'click', ( e ) => e.preventDefault() ) );
		await page.locator( 'a[href="/about/"]' ).click();
		await settled( page );
		expect( convs() ).toHaveLength( 0 );
		await page.locator( '.perfab-' + id + '-b a' ).click();
		await page.locator( '.perfab-' + id + '-b a' ).click();
		await expect.poll( () => convs().length ).toBe( 1 );
		await settled( page );
		expect( convs() ).toHaveLength( 1 );
		expect( convs()[ 0 ] ).toBe( JSON.stringify( { t: id, e: 'conv', v: 'b' } ) );
		await expect.poll( () => stored( 'conv_b' ) ).toBe( 1 );
		await context.close();
	} );

	test( 'click goal: a button classed perfab-goal sends one conv', async ( { browser, requestUtils } ) => {
		const { page, context, convs } = await open( requestUtils, browser, 'click', 0.7 );
		await page.locator( 'button.perfab-goal-' + id ).click();
		await expect.poll( () => convs().length ).toBe( 1 );
		await context.close();
	} );

	test( 'click goal, draw 0.7: a link outside B and any goal element sends nothing, then a link in B sends one', async ( { browser, requestUtils } ) => {
		const { page, context, convs } = await open( requestUtils, browser, 'click', 0.7 );
		await page.locator( 'a[href="/about/"]' ).evaluate( ( a ) => a.addEventListener( 'click', ( e ) => e.preventDefault() ) );
		await page.locator( 'a[href="/about/"]' ).click();
		await settled( page );
		expect( convs() ).toHaveLength( 0 );
		expect( stored( 'conv_b' ) ).toBe( 0 );
		await page.locator( '.perfab-' + id + '-b a' ).evaluate( ( a ) => a.addEventListener( 'click', ( e ) => e.preventDefault() ) );
		await page.locator( '.perfab-' + id + '-b a' ).click();
		await expect.poll( () => convs().length ).toBe( 1 );
		await context.close();
	} );

	test( 'link goal /signup/: the /signup/team/ link sends one conv, /about/ none', async ( { browser, requestUtils } ) => {
		const { page, context, convs } = await open( requestUtils, browser, 'link', 0.7, '/signup/' );
		await page.locator( 'a[href="/about/"]' ).evaluate( ( a ) => a.addEventListener( 'click', ( e ) => e.preventDefault() ) );
		await page.locator( 'a[href="/about/"]' ).click();
		await settled( page );
		expect( convs() ).toHaveLength( 0 );
		await page.locator( '.perfab-' + id + '-b a' ).evaluate( ( a ) => a.addEventListener( 'click', ( e ) => e.preventDefault() ) );
		await page.locator( '.perfab-' + id + '-b a' ).click();
		await expect.poll( () => convs().length ).toBe( 1 );
		await context.close();
	} );

	test( 'form goal: submitting the plain form in the goal area sends one conv', async ( { browser, requestUtils } ) => {
		const { page, context, convs } = await open( requestUtils, browser, 'form', 0.7 );
		await page.locator( '.perfab-goal-' + id + ' input[type=submit]' ).click();
		await expect.poll( () => convs().length ).toBe( 1 );
		await context.close();
	} );

	test( 'a page with only A marked: after the missing, a click sends nothing', async ( { browser, requestUtils } ) => {
		const { page, context, convs } = await open( requestUtils, browser, 'click', 0.2 );
		// open() already waited for the one message of the page view; it is the view. Reload as only-A.
		await requestUtils.rest( {
			method: 'POST',
			path: `/wp/v2/pages/${ pages.landing.id }`,
			data: { content: `<!-- wp:html --><div class="perfab-${ id }-a"><a href="/x/" onclick="return false">Only A</a></div><!-- /wp:html -->` },
		} );
		const bodies: string[] = [];
		page.on( 'request', ( r ) => r.url().includes( 'performant-ab/v1/count' ) && bodies.push( r.postData() ?? '' ) );
		await page.goto( pages.landing.link );
		await expect.poll( () => bodies.length ).toBe( 1 );
		expect( bodies[ 0 ] ).toBe( JSON.stringify( { t: id, e: 'missing' } ) );
		await page.locator( 'a[href="/x/"]' ).click();
		await settled( page );
		expect( bodies ).toHaveLength( 1 );
		expect( convs() ).toHaveLength( 0 );
		await context.close();
	} );
} );
