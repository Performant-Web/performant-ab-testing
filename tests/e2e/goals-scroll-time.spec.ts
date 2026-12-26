import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { Page } from '@playwright/test';
import { testsCli } from './utils/debug-log';
import { fixedDraws, labContext, labMarkPage, labSetUp, labState, labTearDown, seedTest, settled, type LabPages } from './utils/lab';

// F10: the scroll goal and the time goal, on "Lab long" (a 3,000 px body, a window of 800 px).

/** The messages a page sends to the count address, by event name. */
function watch( page: Page ): string[] {
	const sent: string[] = [];
	page.on( 'request', ( r ) => {
		if ( r.url().includes( 'performant-ab/v1/count' ) && r.postData() ) {
			sent.push( JSON.parse( r.postData() as string ).e );
		}
	} );
	return sent;
}

/** Playwright has no hidden-tab switch: override the state and dispatch the event. */
async function setVisibility( page: Page, state: 'hidden' | 'visible' ): Promise< void > {
	await page.evaluate( ( s ) => {
		Object.defineProperty( document, 'visibilityState', { configurable: true, get: () => s } );
		document.dispatchEvent( new Event( 'visibilitychange' ) );
	}, state );
}

for ( const goal of [ { type: 'scroll', target: '50' }, { type: 'time', target: '10' } ] ) {
	test.describe( `The ${ goal.type } goal`, () => {
		let pages: LabPages;

		test.beforeAll( async ( { requestUtils } ) => {
			pages = await labSetUp( requestUtils );
			const { id } = await seedTest( requestUtils, { post_id: pages.long.id, status: 'running', goal: goal.type, goal_target: goal.target } );
			await labMarkPage( requestUtils, 'long', pages.long.id, id );
		} );

		test.afterAll( async ( { requestUtils } ) => {
			await labState( requestUtils, { delay: false } );
			await labTearDown( requestUtils );
			testsCli( 'wp option delete perfab_pages || true' );
		} );

		test( 'a late page view starts no watcher', async ( { browser, requestUtils } ) => {
			await labState( requestUtils, { delay: true } );
			const context = await labContext( browser );
			const page = await context.newPage();
			const sent = watch( page );
			await page.clock.install();
			await page.goto( pages.long.link );
			await page.evaluate( () => window.scrollTo( 0, 2200 ) );
			await page.clock.runFor( 60_000 );
			await settled( page );
			expect( sent ).toEqual( [ 'late' ] );
			await labState( requestUtils, { delay: false } );
			await context.close();
		} );

		test( 'a logged-in editor sends nothing', async ( { page } ) => {
			const sent = watch( page );
			await page.clock.install();
			await page.goto( pages.long.link );
			await page.evaluate( () => window.scrollTo( 0, 2200 ) );
			await page.clock.runFor( 60_000 );
			await settled( page );
			expect( sent ).toEqual( [] );
		} );
	} );
}

test.describe( 'The scroll goal sends one conv', () => {
	let pages: LabPages;

	test.beforeAll( async ( { requestUtils } ) => {
		pages = await labSetUp( requestUtils );
		const { id } = await seedTest( requestUtils, { post_id: pages.long.id, status: 'running', goal: 'scroll', goal_target: '50' } );
		await labMarkPage( requestUtils, 'long', pages.long.id, id );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await labTearDown( requestUtils );
		testsCli( 'wp option delete perfab_pages || true' );
	} );

	test( 'at 1,000 px one conv, at 600 px none, and scrolling on sends no more', async ( { browser } ) => {
		const context = await labContext( browser );
		const page = await context.newPage();
		await page.setViewportSize( { width: 1000, height: 800 } );
		await fixedDraws( page );
		const sent = watch( page );
		await page.goto( pages.long.link );
		await page.evaluate( () => window.scrollTo( 0, 600 ) );
		await page.evaluate( () => new Promise( ( r ) => requestAnimationFrame( () => requestAnimationFrame( r ) ) ) );
		await settled( page );
		expect( sent ).toEqual( [ 'view' ] );
		await page.evaluate( () => window.scrollTo( 0, 1000 ) );
		await expect.poll( () => sent.length ).toBe( 2 );
		await page.evaluate( () => window.scrollTo( 0, 2200 ) );
		await page.evaluate( () => new Promise( ( r ) => requestAnimationFrame( () => requestAnimationFrame( r ) ) ) );
		await settled( page );
		expect( sent ).toEqual( [ 'view', 'conv' ] );
		await context.close();
	} );

	test( 'a page view that starts scrolled past the target sends its conv after the view', async ( { browser } ) => {
		const context = await labContext( browser );
		const page = await context.newPage();
		await page.setViewportSize( { width: 1000, height: 800 } );
		await page.addInitScript( () => {
			history.scrollRestoration = 'manual';
			window.addEventListener( 'DOMContentLoaded', () => window.scrollTo( 0, 1500 ) );
		} );
		const sent = watch( page );
		await page.goto( pages.long.link );
		await expect.poll( () => sent.length ).toBe( 2 );
		expect( sent ).toEqual( [ 'view', 'conv' ] );
		await context.close();
	} );
} );

test.describe( 'The time goal sends one conv', () => {
	let pages: LabPages;

	test.beforeAll( async ( { requestUtils } ) => {
		pages = await labSetUp( requestUtils );
		const { id } = await seedTest( requestUtils, { post_id: pages.long.id, status: 'running', goal: 'time', goal_target: '10' } );
		await labMarkPage( requestUtils, 'long', pages.long.id, id );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await labTearDown( requestUtils );
		testsCli( 'wp option delete perfab_pages || true' );
	} );

	async function open( browser: import( '@playwright/test' ).Browser ) {
		const context = await labContext( browser );
		const page = await context.newPage();
		const sent = watch( page );
		await page.clock.install();
		await page.goto( pages.long.link );
		await expect.poll( () => sent.length ).toBe( 1 );
		return { context, page, sent };
	}

	test( 'one conv at 10 s and not before', async ( { browser } ) => {
		const { context, page, sent } = await open( browser );
		await page.clock.runFor( 9_000 );
		await settled( page );
		expect( sent ).toEqual( [ 'view' ] );
		await page.clock.runFor( 1_000 );
		await expect.poll( () => sent.length ).toBe( 2 );
		await page.clock.runFor( 60_000 );
		await settled( page );
		expect( sent ).toEqual( [ 'view', 'conv' ] );
		await context.close();
	} );

	test( 'hidden at 6 s and shown 60 s later sends it 4 s after shown', async ( { browser } ) => {
		const { context, page, sent } = await open( browser );
		await page.clock.runFor( 6_000 );
		await setVisibility( page, 'hidden' );
		await page.clock.runFor( 60_000 );
		await settled( page );
		expect( sent ).toEqual( [ 'view' ] );
		await setVisibility( page, 'visible' );
		await page.clock.runFor( 3_000 );
		await settled( page );
		expect( sent ).toEqual( [ 'view' ] );
		await page.clock.runFor( 1_000 );
		await expect.poll( () => sent.length ).toBe( 2 );
		await context.close();
	} );

	test( 'a tab closed at 9 s sends none', async ( { browser } ) => {
		const { context, page, sent } = await open( browser );
		await page.clock.runFor( 9_000 );
		await page.close();
		expect( sent ).toEqual( [ 'view' ] );
		await context.close();
	} );
} );
