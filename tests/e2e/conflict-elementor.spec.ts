import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { countsOf, pluginInstalled, wp } from './utils/conflict';
import { fixedDraws, labContext, labSetUp, labTearDown, seedTest, type LabPages } from './utils/lab';
import { testsCli } from './utils/debug-log';

// SPEC §11 Elementor line; §15 question 5. Nightly: Elementor is only in the nightly stack, so elsewhere this skips, with that reason.
const SLUG = 'elementor';

function widget( id: string, text: string, cssClass: string ) {
	return { id, elType: 'widget', widgetType: 'heading', settings: { title: text, _css_classes: cssClass }, elements: [] };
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

		const data = [ { id: 'perfab01', elType: 'container', settings: {}, elements: [
			widget( 'perfab0a', 'Elementor A', `perfab-${ testId }-a` ),
			widget( 'perfab0b', 'Elementor B', `perfab-${ testId }-b` ),
		] } ];
		const file = 'wp-content/elementor-data.json';
		testsCli( `printf '%s' '${ JSON.stringify( data ).replace( /'/g, "'\\''" ) }' > ${ file }` );
		wp( `post meta update ${ pages.classic.id } _elementor_data "$(cat ${ file })"` );
		wp( `post meta update ${ pages.classic.id } _elementor_edit_mode builder` );
		wp( `post meta update ${ pages.classic.id } _elementor_version 3.0.0` );
		testsCli( `rm -f ${ file }` );
		const stored = JSON.parse( wp( `post meta get ${ pages.classic.id } _elementor_data` ) );
		const text = JSON.stringify( stored );
		expect( text, 'the stored _elementor_data carries the A class' ).toContain( `perfab-${ testId }-a` );
		expect( text, 'the stored _elementor_data carries the B class' ).toContain( `perfab-${ testId }-b` );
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
} );
