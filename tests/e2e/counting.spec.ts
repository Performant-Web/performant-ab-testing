import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';
import { fixedDraws, labContext, labMarkPage, labSetUp, labTearDown, seedTest, type LabPages } from './utils/lab';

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
		await page.waitForTimeout( 500 );
		expect( bodies ).toHaveLength( 0 );
		await page.evaluate( () => {
			( window as never as { __v: string } ).__v = 'visible';
			document.dispatchEvent( new Event( 'visibilitychange' ) );
			document.dispatchEvent( new Event( 'visibilitychange' ) );
		} );
		await expect.poll( () => bodies.length ).toBe( 1 );
		await page.waitForTimeout( 300 );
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
