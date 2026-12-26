import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { countsOf, pluginInstalled, wp } from './utils/conflict';
import { fixedDraws, labContext, labSetUp, labTearDown, seedTest, type LabPages } from './utils/lab';
import { testsCli } from './utils/debug-log';

// SPEC §11 Elementor line; §15 question 5. Nightly: Elementor is only in the nightly stack, so elsewhere this skips, with that reason.
const SLUG = 'elementor';

function widget( id: string, text: string, cssClass: string ) {
	return { id, elType: 'widget', widgetType: 'heading', settings: { title: text, _css_classes: cssClass }, elements: [] };
}

/** Write _elementor_data for a page: the A and B headings of the test, then any extra widgets. */
function buildElementorPage( postId: number, id: number, extra: object[] ): void {
	const data = [ { id: 'perfab01', elType: 'container', settings: {}, elements: [
		widget( 'perfab0a', 'Elementor A', `perfab-${ id }-a` ),
		widget( 'perfab0b', 'Elementor B', `perfab-${ id }-b` ),
		...extra,
	] } ];
	const file = 'wp-content/elementor-data.json';
	testsCli( `printf '%s' '${ JSON.stringify( data ).replace( /'/g, "'\\''" ) }' > ${ file }` );
	wp( `post meta update ${ postId } _elementor_data "$(cat ${ file })"` );
	wp( `post meta update ${ postId } _elementor_edit_mode builder` );
	wp( `post meta update ${ postId } _elementor_version 3.0.0` );
	testsCli( `rm -f ${ file }` );
	const text = JSON.stringify( JSON.parse( wp( `post meta get ${ postId } _elementor_data` ) ) );
	expect( text, 'the stored _elementor_data carries the A class' ).toContain( `perfab-${ id }-a` );
	expect( text, 'the stored _elementor_data carries the B class' ).toContain( `perfab-${ id }-b` );
}

test.describe( 'Elementor @conflict', () => {
	let pages: LabPages;
	let testId = 0;
	let link = '';

	test.beforeAll( async ( { requestUtils } ) => {
		test.skip( ! pluginInstalled( SLUG ), 'the nightly stack did not install Elementor' );
		wp( `plugin activate ${ SLUG }` );
		pages = await labSetUp( requestUtils );
		testId = ( await seedTest( requestUtils, { post_id: pages.classic.id, status: 'running' } ) ).id;

		buildElementorPage( pages.classic.id, testId, [] );
		link = pages.classic.link;
	} );

	test.afterAll( async ( { requestUtils } ) => {
		if ( pluginInstalled( SLUG ) ) {
			wp( `plugin deactivate ${ SLUG }` );
		}
		testsCli( 'rm -f wp-content/elementor-data.json' );
		if ( pages ) {
			await labTearDown( requestUtils );
		}
	} );

	test( 'the class is on the widget wrapper: one is displayed, the other hidden, views counted', async ( { browser } ) => {
		const context = await labContext( browser );
		for ( const [ draw, shown, hidden ] of [ [ 0.2, 'a', 'b' ], [ 0.7, 'b', 'a' ] ] as const ) {
			const page = await context.newPage();
			await fixedDraws( page, [ draw ] );
			await page.goto( link );
			const shownEl = page.locator( `.perfab-${ testId }-${ shown }` );
			const hiddenEl = page.locator( `.perfab-${ testId }-${ hidden }` );
			// §15.5: the class is on the outer wrapper, so display:none hides the whole widget.
			await expect( shownEl ).toHaveClass( /elementor-widget\b/ );
			await expect( hiddenEl ).toHaveClass( /elementor-widget\b/ );
			await expect( hiddenEl ).toHaveCSS( 'display', 'none' );
			await expect( shownEl ).not.toHaveCSS( 'display', 'none' );
			await expect( shownEl ).toBeVisible();
			await page.close();
		}
		await expect.poll( () => { const c = countsOf( testId ); return `${ c.view_a }/${ c.view_b }`; } ).toBe( '1/1' );
		await context.close();
	} );

	// §15 question 7 (v0.2): does the window scroll on a long Elementor page, so that the scroll goal of F10 fires?
	test( 'a scroll-50 goal on a 3,000 px Elementor page sends one conv after the window scrolls past half', async ( { browser, requestUtils } ) => {
		const id = ( await seedTest( requestUtils, { post_id: pages.long.id, status: 'running', goal: 'scroll', goal_target: '50' } ) ).id;
		const spacer = { id: 'perfab0c', elType: 'widget', widgetType: 'spacer', settings: { space: { unit: 'px', size: 3000 } }, elements: [] };
		buildElementorPage( pages.long.id, id, [ spacer ] );

		const context = await labContext( browser );
		const page = await context.newPage();
		const sent: string[] = [];
		page.on( 'request', ( r ) => {
			if ( r.url().includes( 'performant-ab/v1/count' ) && r.postData() ) {
				sent.push( JSON.parse( r.postData() as string ).e );
			}
		} );
		await fixedDraws( page, [ 0.2 ] );
		await page.goto( pages.long.link );
		const height = await page.evaluate( () => document.documentElement.scrollHeight );
		expect( height, 'the Elementor page is long' ).toBeGreaterThan( 2500 );
		await page.evaluate( ( h ) => window.scrollTo( 0, h * 0.6 ), height );
		await expect.poll( () => countsOf( id ).conv_a ?? 0 ).toBe( 1 );
		await page.evaluate( () => window.scrollTo( 0, 0 ) );
		await page.evaluate( ( h ) => window.scrollTo( 0, h ), height );
		expect( sent.filter( ( e ) => e === 'conv' ) ).toHaveLength( 1 );
		await context.close();
	} );
} );
