import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { OUR_SCREEN } from './utils/main-flow';
import { testsCli } from './utils/debug-log';

// The list's main flow (SPEC F8, F1): the empty state, a row after POST /tests, a subscriber refused.
// The spec removes what it made in afterAll, so a repeat run starts from the empty state again.

const TEST_NAME = 'Screen spec test';

// What this spec may leave behind: its test, its page and its subscriber (scr*). Counted through WP-CLI after cleanup.
function leftOver(): { tests: number; pages: number; users: number } {
	const count = ( php: string ): number => Number( testsCli( `wp eval '${ php }'` ).trim() );
	return {
		tests: count( `echo count( array_filter( \\Performant\\AbTesting\\Tests::list( "", 1, \\Performant\\AbTesting\\Tests::max() ), fn( $t ) => "${ TEST_NAME }" === $t["name"] ) );` ),
		pages: count( `echo count( get_posts( array( "post_type" => "page", "post_status" => "any", "title" => "Screen spec page", "numberposts" => -1 ) ) );` ),
		users: count( `echo count( get_users( array( "search" => "scr*", "search_columns" => array( "user_login" ) ) ) );` ),
	};
}

test.describe( 'Tools → A/B Tests', () => {
	let pageId: number | undefined;
	let userId: number | undefined;

	test.afterAll( async ( { requestUtils } ) => {
		testsCli( `wp eval 'foreach ( \\Performant\\AbTesting\\Tests::list( "", 1, \\Performant\\AbTesting\\Tests::max() ) as $t ) { if ( "${ TEST_NAME }" === $t["name"] ) { \\Performant\\AbTesting\\Tests::delete( (int) $t["id"] ); } }'` );
		if ( pageId ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/pages/${ pageId }`, params: { force: true } } );
		}
		if ( userId ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/users/${ userId }`, params: { force: true, reassign: 1 } } );
		}
		// The self-check: a cleanup line that stops working fails this run, not a later one.
		expect( leftOver() ).toEqual( { tests: 0, pages: 0, users: 0 } );
	} );

	test( 'lists tests; a subscriber gets no screen', async ( { page, requestUtils, playwright, baseURL } ) => {
		await page.goto( OUR_SCREEN as string );
		await expect( page.getByText( 'No tests yet. Add a test, then mark the two versions on its page.' ) ).toBeVisible();
		await expect( page.getByRole( 'link', { name: 'Add test' } ) ).toBeVisible();

		const created = await requestUtils.createPage( { title: 'Screen spec page', content: 'x', status: 'publish' } );
		pageId = created.id;
		await requestUtils.rest( {
			method: 'POST',
			path: '/performant-ab/v1/tests',
			data: { name: TEST_NAME, page: created.link, goal: 'click', rate: '10', lift: '25' },
		} );

		await page.goto( OUR_SCREEN as string );
		const row = page.getByRole( 'row', { name: new RegExp( TEST_NAME ) } );
		await expect( row ).toBeVisible();
		await row.hover();
		await expect( row.getByRole( 'link', { name: 'Edit' } ) ).toBeVisible();
		await expect( row.getByRole( 'link', { name: 'Preview A' } ) ).toBeVisible();
		await expect( row.getByRole( 'link', { name: 'Preview B' } ) ).toBeVisible();

		const user = await requestUtils.createUser( { username: `scr${ Date.now() }`, email: `scr${ Date.now() }@example.com`, password: 'Subscriber-pass-1', roles: [ 'subscriber' ] } );
		userId = user.id;
		const sub = await playwright.request.newContext( { baseURL } );
		await sub.post( '/wp-login.php', { form: { log: user.username, pwd: 'Subscriber-pass-1' } } );
		const denied = await sub.get( OUR_SCREEN as string );
		expect( denied.status() ).toBe( 403 );
		await sub.dispose();
	} );
} );
