import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { OUR_SCREEN } from './utils/main-flow';

// The list's main flow (SPEC F8, F1): the empty state, a row after POST /tests, a subscriber refused.

test.describe( 'Tools → A/B Tests', () => {
	test( 'lists tests; a subscriber gets no screen', async ( { page, requestUtils, playwright, baseURL } ) => {
		await page.goto( OUR_SCREEN as string );
		await expect( page.getByText( 'No tests yet. Add a test, then mark the two versions on its page.' ) ).toBeVisible();
		await expect( page.getByRole( 'link', { name: 'Add test' } ) ).toBeVisible();

		const created = await requestUtils.createPage( { title: 'Screen spec page', content: 'x', status: 'publish' } );
		await requestUtils.rest( {
			method: 'POST',
			path: '/performant-ab/v1/tests',
			data: { name: 'Screen spec test', page: created.link, goal: 'click', rate: '10', lift: '25' },
		} );

		await page.goto( OUR_SCREEN as string );
		const row = page.getByRole( 'row', { name: /Screen spec test/ } );
		await expect( row ).toBeVisible();
		await row.hover();
		await expect( row.getByRole( 'link', { name: 'Edit' } ) ).toBeVisible();
		await expect( row.getByRole( 'link', { name: 'Preview A' } ) ).toBeVisible();
		await expect( row.getByRole( 'link', { name: 'Preview B' } ) ).toBeVisible();

		const user = await requestUtils.createUser( { username: `scr${ Date.now() }`, email: `scr${ Date.now() }@example.com`, password: 'Subscriber-pass-1', roles: [ 'subscriber' ] } );
		const sub = await playwright.request.newContext( { baseURL } );
		await sub.post( '/wp-login.php', { form: { log: user.username, pwd: 'Subscriber-pass-1' } } );
		const denied = await sub.get( OUR_SCREEN as string );
		expect( denied.status() ).toBe( 403 );
		await sub.dispose();
		await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/users/${ user.id }`, params: { force: true, reassign: 1 } } );
	} );
} );
