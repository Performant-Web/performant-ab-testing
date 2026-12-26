import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli, wpCli } from './utils/debug-log';
import { labSetUp, labTearDown, seedTest } from './utils/lab';
import { OUR_SCREEN } from './utils/main-flow';

// A test's page (SPEC F6, F8): from the list, View opens the counts and the progress.

test.describe( "A test's page", () => {
	test.afterAll( async ( { requestUtils } ) => {
		await labTearDown( requestUtils );
	} );

	test( 'View on a running row shows its counts and progress', async ( { page, requestUtils } ) => {
		const pages = await labSetUp( requestUtils );
		const seeded = await seedTest( requestUtils, { post_id: pages.classic.id, status: 'running', name: 'Result page test' } );
		const id = seeded.id;
		testsCli(
			`wp eval 'global $wpdb; foreach ( array( "view_a" => 1240, "conv_a" => 130, "view_b" => 1198, "conv_b" => 150 ) as $m => $n ) { $wpdb->insert( \\Performant\\AbTesting\\Lifecycle::counts_table(), array( "test_id" => ${ id }, "metric" => $m, "n" => $n ) ); }'`
		);

		try {
			await page.goto( OUR_SCREEN as string );
			const row = page.getByRole( 'row', { name: /Result page test/ } );
			await row.hover();
			await row.getByRole( 'link', { name: 'View', exact: true } ).click();

			await expect( page.getByRole( 'heading', { level: 1, name: 'Result page test' } ) ).toBeVisible();
			const counts = page.locator( '.perfab-counts' );
			await expect( counts.locator( 'tbody tr' ).nth( 0 ) ).toHaveText( /A\s*1,240\s*130/ );
			await expect( counts.locator( 'tbody tr' ).nth( 1 ) ).toHaveText( /B\s*1,198\s*150/ );
			await expect( page.locator( '.perfab-progress' ) ).toHaveText( /A 1,240 · B 1,198 of [\d,]+/ );
			await expect( page.locator( '.wrap.perfab' ) ).not.toContainText( '%' );
		} finally {
			testsCli( `wp eval 'global $wpdb; $wpdb->delete( \\Performant\\AbTesting\\Lifecycle::tests_table(), array( "id" => ${ id } ) ); $wpdb->delete( \\Performant\\AbTesting\\Lifecycle::counts_table(), array( "test_id" => ${ id } ) );'` );
		}
	} );

	test( 'Show B to everyone reloads with Show A, and Delete asks first', async ( { page, requestUtils } ) => {
		const pages = await labSetUp( requestUtils );
		const seeded = await seedTest( requestUtils, { post_id: pages.classic.id, status: 'complete', name: 'Decide test' } );

		await page.goto( `${ OUR_SCREEN as string }&action=view&test=${ seeded.id }` );
		await expect( page.getByText( "When you have decided, delete the version you don't want from the page, then delete this test." ) ).toBeVisible();
		await page.getByRole( 'button', { name: 'Show B to everyone' } ).click();
		await expect( page.getByRole( 'button', { name: 'Show A to everyone' } ) ).toBeVisible();

		let message = '';
		page.once( 'dialog', async ( dialog ) => {
			message = dialog.message();
			await dialog.accept();
		} );
		await page.getByRole( 'button', { name: 'Delete', exact: true } ).click();
		await expect( page.getByRole( 'heading', { level: 1, name: 'A/B Tests' } ) ).toBeVisible();
		expect( message ).toBe( 'Delete this test? If the page still has class-marked versions, both will show. Blocks fall back to version A.' );
		await expect( page.getByText( 'Decide test' ) ).toHaveCount( 0 );
	} );

	// Must never 5 (SPEC §6.5), §12 v0.2: a share of 30 shows no rate and names no winner, running or ended early.
	test( 'a share-30 test shows no % and no winner word, running or ended early', async ( { page, requestUtils } ) => {
		const pages = await labSetUp( requestUtils );
		const { id } = await seedTest( requestUtils, { post_id: pages.classic.id, status: 'running', name: 'Share 30 result test', split: 30 } );
		testsCli(
			`wp eval 'global $wpdb; foreach ( array( "view_a" => 1400, "conv_a" => 130, "view_b" => 600, "conv_b" => 150 ) as $m => $n ) { $wpdb->insert( \\Performant\\AbTesting\\Lifecycle::counts_table(), array( "test_id" => ${ id }, "metric" => $m, "n" => $n ) ); }'`
		);
		const words = /winner|better|leading/i;

		const check = async ( state: string ) => {
			await page.goto( `${ OUR_SCREEN as string }&action=view&test=${ id }` );
			await expect( page.getByRole( 'heading', { level: 1, name: 'Share 30 result test' } ) ).toBeVisible();
			const text = await page.locator( '.wrap.perfab' ).innerText();
			expect( text, `the screen of the ${ state } test shows no %` ).not.toContain( '%' );
			expect( text, `the screen of the ${ state } test names no winner` ).not.toMatch( words );

			const read = JSON.stringify( await requestUtils.rest( { path: `/performant-ab/v1/tests/${ id }` } ) );
			expect( read, `GET /tests/<id> of the ${ state } test` ).not.toMatch( words );
			expect( read ).not.toContain( '%' );

			const cli = wpCli( `performant-ab get ${ id }` );
			expect( cli, `wp performant-ab get of the ${ state } test` ).not.toMatch( words );
			expect( cli ).not.toContain( '%' );
		};

		try {
			await check( 'running' );
			await requestUtils.rest( { method: 'POST', path: `/performant-ab/v1/tests/${ id }/end` } );
			await check( 'ended early' );
		} finally {
			testsCli( `wp eval 'global $wpdb; $wpdb->delete( \\Performant\\AbTesting\\Lifecycle::tests_table(), array( "id" => ${ id } ) ); $wpdb->delete( \\Performant\\AbTesting\\Lifecycle::counts_table(), array( "test_id" => ${ id } ) );'` );
		}
	} );
} );
