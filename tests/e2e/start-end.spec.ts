import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';
import { OUR_SCREEN } from './utils/main-flow';

// Start and End (SPEC F5, F8): start from the editor, end from the row.

test.describe( 'Start and end a test', () => {
	test( 'starts from the editor and ends from the list', async ( { page, requestUtils } ) => {
		const created = await requestUtils.createPage( { title: 'Start end page', content: 'x', status: 'publish' } );
		await page.goto( OUR_SCREEN as string );
		const nonce = await page.evaluate( () => ( window as any ).perfabAdmin.nonce );
		const root = await page.evaluate( () => ( window as any ).perfabAdmin.root );
		const made = await page.request.post( `${ root }tests`, {
			headers: { 'X-WP-Nonce': nonce },
			data: { name: 'Start end test', page: created.link, goal: 'click', goal_target: '', rate: '10', lift: '25' },
		} );
		expect( made.ok() ).toBe( true );
		const id = ( await made.json() ).id;

		try {
			await page.goto( `${ OUR_SCREEN as string }&action=edit&test=${ id }` );
			await page.getByRole( 'button', { name: 'Start', exact: true } ).click();
			await expect( page.getByText( 'Running. Open the page in a private window to see it.' ) ).toBeVisible();
			const row = page.getByRole( 'row', { name: /Start end test/ } );
			await expect( row.getByRole( 'cell', { name: 'Running', exact: true } ) ).toBeVisible();

			await row.hover();
			await row.getByRole( 'button', { name: 'End', exact: true } ).click();
			await expect( page.getByRole( 'row', { name: /Start end test/ } ).getByRole( 'cell', { name: 'Stopped early' } ) ).toBeVisible();
		} finally {
			testsCli( `wp eval 'global $wpdb; $wpdb->delete( \\Performant\\AbTesting\\Lifecycle::tests_table(), array( "id" => ${ id } ) ); $wpdb->delete( \\Performant\\AbTesting\\Lifecycle::counts_table(), array( "test_id" => ${ id } ) );'` );
			await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/pages/${ created.id }`, params: { force: true } } );
		}
	} );
} );
