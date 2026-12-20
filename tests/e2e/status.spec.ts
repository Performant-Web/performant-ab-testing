import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';
import { OUR_SCREEN } from './utils/main-flow';

// The status header's stale line and Check again (SPEC F7, F8).

test.describe( 'Status header', () => {
	test( 'shows the stale line and Check again clears it', async ( { page, requestUtils } ) => {
		const created = await requestUtils.createPage( { title: 'Status page', content: 'x', status: 'publish' } );
		await page.goto( OUR_SCREEN as string );
		const nonce = await page.evaluate( () => ( window as any ).perfabAdmin.nonce );
		const root = await page.evaluate( () => ( window as any ).perfabAdmin.root );
		const made = await page.request.post( `${ root }tests`, {
			headers: { 'X-WP-Nonce': nonce },
			data: { name: 'Status test', page: created.link, goal: 'click', goal_target: '', rate: '10', lift: '25' },
		} );
		expect( made.ok() ).toBe( true );
		const id = ( await made.json() ).id;

		try {
			testsCli( `wp eval '\\Performant\\AbTesting\\Tests::update_status( ${ id }, "draft", "running" ); \\Performant\\AbTesting\\Tests::update_status( ${ id }, "running", "complete" ); for ( $i = 0; $i < 3; $i++ ) { \\Performant\\AbTesting\\Counts::add( ${ id }, "stale" ); }'` );
			await page.goto( OUR_SCREEN as string );
			const line = page.locator( '.perfab-status-amber' );
			await expect( line ).toContainText( 'A cached copy of Status page is still running "Status test": 3 page views since it ended.' );

			await line.getByRole( 'button', { name: 'Check again' } ).click();
			await expect( page.locator( '.perfab-status-amber' ) ).toHaveCount( 0 );

			const got = await page.request.get( `${ root }tests/${ id }`, { headers: { 'X-WP-Nonce': nonce } } );
			expect( ( await got.json() ).counts.stale ).toBe( 0 );
		} finally {
			testsCli( `wp eval 'global $wpdb; $wpdb->delete( \\Performant\\AbTesting\\Lifecycle::tests_table(), array( "id" => ${ id } ) ); $wpdb->delete( \\Performant\\AbTesting\\Lifecycle::counts_table(), array( "test_id" => ${ id } ) );'` );
			await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/pages/${ created.id }`, params: { force: true } } );
		}
	} );
} );
