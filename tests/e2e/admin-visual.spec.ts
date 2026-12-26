import { test, expect, type Page } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';
import { OUR_SCREEN } from './utils/main-flow';

// Visual regression (#85, QUALITY §2, SPEC F8): the list, the editor of a draft and a running test's page,
// left-to-right and right-to-left. Baselines are made in the dev image by the visual-baselines workflow
// (the label `update-baselines` on a PR); to accept a change on purpose, run it again and show the before
// and after in the PR.
//
// tests/e2e/fixtures/rtl.php, copied into mu-plugins, turns the locale rtl while the option perfab_e2e_rtl
// is 1, freezes the plugin's Clock, and seeds the three tests with fixed names and numbers. The site
// timezone is UTC for the spec.
const MU_PLUGIN = 'wp-content/mu-plugins/perfab-e2e-rtl.php';
const SHOT = { maxDiffPixelRatio: 0.01, threshold: 0.05, animations: 'disabled' } as const;
const PAGE_TITLE = 'Visual pricing page';

type Seeded = { draft: number; running: number; complete: number };

function option( name: string ): string {
	return testsCli( `wp option get ${ name } 2>/dev/null || true` ).trim();
}

function rtl( on: boolean ): void {
	testsCli(
		on
			? 'wp option update perfab_e2e_rtl 1 --autoload=no >/dev/null'
			: 'wp option delete perfab_e2e_rtl >/dev/null 2>&1 || true'
	);
}

/**
 * Only our screen's own content, and the same text on every run: other plugins' notices hidden, and the
 * test ids (which depend on the site's earlier tests) written as 7 in class names.
 */
async function steady( page: Page ): Promise< void > {
	await page.addStyleTag( { content: '.wrap.perfab .notice:not(.perfab-status) { display: none !important; }' } );
	await page.evaluate( () => {
		const fix = ( value: string ) => value.replace( /perfab-(goal-)?\d+/g, ( _m, goal ) => `perfab-${ goal ?? '' }7` );
		const walker = document.createTreeWalker( document.querySelector( '.wrap.perfab' ) as Node, NodeFilter.SHOW_TEXT );
		for ( let node = walker.nextNode(); node; node = walker.nextNode() ) {
			node.textContent = fix( node.textContent ?? '' );
		}
		document.querySelectorAll< HTMLInputElement >( '.wrap.perfab input.perfab-copy' ).forEach( ( input ) => ( input.value = fix( input.value ) ) );
	} );
	// The admin bar's empty middle: a corner would open its account menu in one direction or the other.
	await page.mouse.move( ( page.viewportSize()?.width ?? 1280 ) / 2, 4 );
	await page.evaluate( () => ( document.activeElement as HTMLElement | null )?.blur() );
	await page.evaluate( () => document.fonts.ready );
}

async function visit( page: Page, path: string, direction: 'ltr' | 'rtl' ): Promise< void > {
	rtl( direction === 'rtl' );
	await page.goto( path );
	if ( direction === 'rtl' ) {
		await expect( page.locator( 'html' ) ).toHaveAttribute( 'dir', 'rtl' );
	} else {
		await expect( page.locator( 'html' ) ).not.toHaveAttribute( 'dir', 'rtl' );
	}
}

async function shoot( page: Page, name: string ): Promise< void > {
	// Tall enough for the whole screen: a page just under the viewport's height was cut off at its foot.
	await page.setViewportSize( { width: page.viewportSize()?.width ?? 1280, height: 1600 } );
	await steady( page );
	// Masked: the diagnostics (versions, the log's times) and the page address (the site's host) differ by site.
	await expect( page.locator( '.wrap.perfab' ) ).toHaveScreenshot( name, {
		...SHOT,
		mask: [ page.locator( '#perfab-diagnostics' ), page.locator( '#perfab-page' ) ],
	} );
}

test.describe( 'Admin screen, visual', () => {
	let timezone = '';
	let offset = '';
	let pageId = 0;
	let ids: Seeded = { draft: 0, running: 0, complete: 0 };

	test.beforeAll( async ( { requestUtils } ) => {
		timezone = option( 'timezone_string' );
		offset = option( 'gmt_offset' );
		testsCli( 'wp option update timezone_string UTC >/dev/null' );
		testsCli( `mkdir -p wp-content/mu-plugins && cp wp-content/plugins/performant-ab-testing/tests/e2e/fixtures/rtl.php ${ MU_PLUGIN }` );
		const created = await requestUtils.createPage( { title: PAGE_TITLE, content: 'x', status: 'publish' } );
		pageId = created.id;
		ids = JSON.parse( testsCli( `wp eval 'perfab_e2e_seed( ${ pageId } );'` ).trim() ) as Seeded;
	} );

	test.afterEach( () => {
		rtl( false );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		for ( const id of Object.values( ids ) ) {
			if ( id ) {
				testsCli( `wp eval '\\Performant\\AbTesting\\Tests::delete( ${ id } ); \\Performant\\AbTesting\\Counts::delete_for_test( ${ id } );'` );
			}
		}
		if ( pageId ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/pages/${ pageId }`, params: { force: true } } );
		}
		rtl( false );
		testsCli( `rm -f ${ MU_PLUGIN }` );
		testsCli( `wp option update timezone_string '${ timezone.replace( /'/g, '' ) }' >/dev/null` );

		// Nothing of the spec stays behind.
		for ( const id of Object.values( ids ) ) {
			expect( testsCli( `wp eval 'echo null === \\Performant\\AbTesting\\Tests::get( ${ id } ) ? "gone" : "kept";'` ).trim() ).toBe( 'gone' );
		}
		expect( option( 'perfab_e2e_rtl' ) ).toBe( '' );
		expect( testsCli( `test -e ${ MU_PLUGIN } && echo yes || echo no` ).trim() ).toBe( 'no' );
		expect( option( 'timezone_string' ) ).toBe( timezone );
		expect( option( 'gmt_offset' ) ).toBe( offset );
	} );

	for ( const direction of [ 'ltr', 'rtl' ] as const ) {
		test( `the list, ${ direction }`, async ( { page } ) => {
			await visit( page, OUR_SCREEN as string, direction );
			await expect( page.locator( '.perfab-status' ) ).toHaveClass( /perfab-status-(green|grey)/ );
			await expect( page.locator( '.wrap.perfab table.wp-list-table tbody tr' ) ).toHaveCount( 3 );
			for ( const name of [ 'Visual draft', 'Visual running', 'Visual complete' ] ) {
				await expect( page.getByRole( 'row', { name: new RegExp( name ) } ) ).toBeVisible();
			}
			await shoot( page, `list-${ direction }.png` );
		} );

		test( `the editor of a draft, ${ direction }`, async ( { page } ) => {
			await visit( page, `${ OUR_SCREEN as string }&action=edit&test=${ ids.draft }`, direction );
			await expect( page.getByRole( 'link', { name: 'Preview A' } ) ).toBeVisible();
			await expect( page.locator( 'input.perfab-copy' ).first() ).toHaveValue( `perfab-${ ids.draft }-a` );
			await shoot( page, `editor-${ direction }.png` );
		} );

		test( `a running test's page, ${ direction }`, async ( { page } ) => {
			await visit( page, `${ OUR_SCREEN as string }&action=view&test=${ ids.running }`, direction );
			await expect( page.locator( '.perfab-progress' ) ).toHaveText( /A 1,240 · B 1,198 of [\d,]+/ );
			await expect( page.locator( '.perfab-estimate' ) ).toBeVisible();
			await shoot( page, `test-${ direction }.png` );
		} );
	}
} );
