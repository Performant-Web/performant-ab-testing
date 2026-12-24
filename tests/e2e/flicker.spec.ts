import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';
import { fixedDraws, labContext, labMarkPage, labPageChanged, labSetUp, labState, labTearDown, seedTest, type LabPages } from './utils/lab';

// F3: the inline script shows a version before the first paint, never shifts the layout, and fails safe.
test.describe( 'No flicker', () => {
	let pages: LabPages;
	let id: number;

	test.beforeAll( async ( { requestUtils } ) => {
		pages = await labSetUp( requestUtils );
		id = ( await seedTest( requestUtils, { post_id: pages.landing.id, status: 'running', goal: 'click' } ) ).id;
		await labMarkPage( requestUtils, 'landing', pages.landing.id, id );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await labTearDown( requestUtils );
		testsCli( 'wp option delete perfab_pages || true' );
	} );

	for ( const [ draw, letter ] of [ [ 0.7, 'b' ], [ 0.2, 'a' ] ] as const ) {
		test( `a draw of ${ draw } shows ${ letter.toUpperCase() } from the first element`, async ( { browser } ) => {
			const context = await labContext( browser );
			const page = await context.newPage();
			await fixedDraws( page, [ draw ] );
			await page.addInitScript( ( testId ) => {
				const w = window as unknown as { __seen: { cls: boolean; marks: string[] } };
				w.__seen = { cls: false, marks: [] };
				new MutationObserver( ( records ) => {
					const html = document.documentElement;
					if ( html.classList.contains( `perfab-${ testId }-b` ) || html.classList.contains( `perfab-${ testId }-a` ) ) {
						w.__seen.cls = true;
					}
					for ( const r of records ) {
						r.addedNodes.forEach( ( n ) => {
							if ( n instanceof HTMLElement && n.matches( `.perfab-${ testId }-a, .perfab-${ testId }-b` ) ) {
								const v = n.classList.contains( `perfab-${ testId }-a` ) ? 'a' : 'b';
								// Computed at the moment the element is added.
								w.__seen.marks.push( `${ v }:${ getComputedStyle( n ).display }` );
							}
						} );
					}
				} ).observe( document, { childList: true, subtree: true } );
			}, id );
			await page.goto( pages.landing.link );
			const seen = await page.evaluate( () => ( window as unknown as { __seen: { cls: boolean; marks: string[] } } ).__seen );
			expect( seen.cls ).toBe( false );
			expect( seen.marks.length ).toBeGreaterThan( 0 );
			for ( const m of seen.marks ) {
				const [ v, display ] = m.split( ':' );
				expect( display === 'none' ).toBe( v !== letter );
			}
			const hasClass = await page.evaluate( ( t ) => document.documentElement.classList.contains( `perfab-show-${ t }-b` ), id );
			expect( hasClass ).toBe( 'b' === letter );
			await context.close();
		} );
	}

	test( '20 loads report no layout shift', async ( { browser } ) => {
		const context = await labContext( browser );
		const page = await context.newPage();
		await fixedDraws( page );
		for ( let n = 0; n < 20; n++ ) {
			await page.goto( pages.landing.link );
			const shifts = await page.evaluate(
				() =>
					new Promise< number >( ( resolve ) => {
						const seen: PerformanceEntry[] = [];
						// A shift whose every source is the theme's own header or navigation does not depend on the plugin.
						const ours = ( e: PerformanceEntry ) => {
							const sources = ( ( e as unknown as { sources?: { node: Node | null }[] } ).sources ) ?? [];
							return ! sources.length || ! sources.every( ( x ) => x.node?.parentElement?.closest( 'header, nav' ) );
						};
						new PerformanceObserver( ( list ) => seen.push( ...list.getEntries().filter( ours ) ) ).observe( { type: 'layout-shift', buffered: true } );
						setTimeout( () => resolve( seen.length ), 300 );
					} )
			);
			expect( shifts ).toBe( 0 );
		}
		await context.close();
	} );

	test( 'with JavaScript off A is displayed and nothing is sent', async ( { browser } ) => {
		const context = await browser.newContext( { javaScriptEnabled: false } );
		const page = await context.newPage();
		const counted: string[] = [];
		page.on( 'request', ( r ) => r.url().includes( 'performant-ab/v1/count' ) && counted.push( r.url() ) );
		await page.goto( pages.landing.link );
		await expect( page.locator( `.perfab-${ id }-a` ).first() ).toBeVisible();
		await expect( page.locator( `.perfab-${ id }-b` ).first() ).toBeHidden();
		expect( counted ).toHaveLength( 0 );
		await context.close();
	} );

	test( 'with the delay switch A is displayed and one late message is sent', async ( { browser, requestUtils } ) => {
		await labState( requestUtils, { delay: true } );
		await labPageChanged( requestUtils, pages.landing.id );
		const context = await labContext( browser );
		const page = await context.newPage();
		await fixedDraws( page, [ 0.7 ] );
		const bodies: string[] = [];
		page.on( 'request', ( r ) => r.url().includes( 'performant-ab/v1/count' ) && bodies.push( r.postData() ?? '' ) );
		await page.goto( pages.landing.link );
		await expect( page.locator( `.perfab-${ id }-a` ).first() ).toBeVisible();
		await page.waitForTimeout( 500 );
		expect( await page.evaluate( () => document.documentElement.className ) ).not.toContain( 'perfab-show' );
		expect( bodies ).toEqual( [ JSON.stringify( { t: id, e: 'late' } ) ] );
		await labState( requestUtils, { delay: false } );
		await context.close();
	} );

	test( 'a logged-in editor sees a version by the draw and sends nothing', async ( { page } ) => {
		await fixedDraws( page, [ 0.7 ] );
		const counted: string[] = [];
		page.on( 'request', ( r ) => r.url().includes( 'performant-ab/v1/count' ) && counted.push( r.url() ) );
		await page.goto( pages.landing.link );
		await expect( page.locator( `.perfab-${ id }-b` ).first() ).toBeVisible();
		await page.waitForTimeout( 500 );
		expect( counted ).toHaveLength( 0 );
	} );
} );
