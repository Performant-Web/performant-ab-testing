import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { headOf, pluginInstalled, wp } from './utils/conflict';
import { labContext, labMarkPage, settled, labSetUp, labTearDown, seedTest, type LabPages } from './utils/lab';

// SPEC §11 Complianz line. Nightly: the plugin is only in the nightly stack, so elsewhere this skips, with that reason.
const SLUG = 'complianz-gdpr';

function ourTags( html: string ): string[] {
	const head = headOf( html );
	return [ /<style\b[^>]*id="perfab-css"[^>]*>[\s\S]*?<\/style>/, /<script\b[^>]*id="perfab-js"[^>]*>[\s\S]*?<\/script>/ ].map( ( re ) => {
		const found = head.match( re );
		expect( found, `${ re } is in the head` ).not.toBeNull();
		return found![ 0 ];
	} );
}

test.describe( 'Complianz @conflict', () => {
	let pages: LabPages;

	test.beforeAll( async ( { requestUtils } ) => {
		test.skip( ! pluginInstalled( SLUG ), 'the nightly stack did not install Complianz' );
		wp( `plugin activate ${ SLUG }` );
		expect( wp( `plugin list --status=active --field=name` ).split( '\n' ), 'Complianz is active' ).toContain( SLUG );
		wp( `plugin deactivate ${ SLUG }` ); // the test switches it on and off itself
		pages = await labSetUp( requestUtils );
		const seeded = await seedTest( requestUtils, { post_id: pages.classic.id, status: 'running' } );
		await labMarkPage( requestUtils, 'classic', pages.classic.id, seeded.id );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		if ( pluginInstalled( SLUG ) ) {
			wp( `plugin deactivate ${ SLUG }` );
		}
		if ( pages ) {
			await labTearDown( requestUtils );
		}
	} );

	test( 'with the banner unanswered, our tags are unchanged and no cookie of ours is set', async ( { browser } ) => {
		const anonymous = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		wp( `plugin deactivate ${ SLUG }` );
		const before = ourTags( await ( await anonymous.request.get( pages.classic.link ) ).text() );
		wp( `plugin activate ${ SLUG }` );
		const after = ourTags( await ( await anonymous.request.get( pages.classic.link ) ).text() );
		expect( after ).toEqual( before ); // byte for byte
		await anonymous.close();

		const context = await labContext( browser );
		const page = await context.newPage();
		// Our page view is the one message this page sends; wait for it, then for what was queued before it.
		const viewSent = page.waitForRequest( ( request ) => decodeURIComponent( request.url() ).includes( 'performant-ab/v1/count' ) );
		await page.goto( pages.classic.link ); // banner shown, never answered
		await viewSent;
		await settled( page );
		const names = ( await context.cookies() ).map( ( c ) => c.name );
		expect( names.filter( ( n ) => /perfab|abtest/i.test( n ) ) ).toEqual( [] );
		expect( await page.evaluate( () => document.cookie ) ).not.toMatch( /perfab|abtest/i );
		await context.close();
	} );
} );
