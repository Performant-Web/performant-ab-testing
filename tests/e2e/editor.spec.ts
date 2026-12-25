import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { OUR_SCREEN } from './utils/main-flow';

// The editor's main flow (SPEC F1, F8): add a draft, see its instructions; field errors under their fields.

test.describe( 'Add and edit a draft test', () => {
	test( 'saves a draft and shows the editor view', async ( { page, requestUtils } ) => {
		const created = await requestUtils.createPage( { title: 'Editor spec page', content: 'x', status: 'publish' } );
		await page.goto( `${ OUR_SCREEN as string }&action=new` );
		await page.getByLabel( 'Name', { exact: true } ).fill( 'Editor spec test' );
		await page.getByLabel( 'Page address' ).fill( created.link );
		await page.getByLabel( 'A click on a link or button in the tested part' ).check();
		await page.getByLabel( 'Conversion rate now, in percent' ).fill( '10' );
		await page.getByLabel( 'Smallest lift worth finding, in percent' ).fill( '25' );
		await page.getByRole( 'button', { name: 'Save draft' } ).click();

		await expect( page.getByText( 'Each version needs 2,501 page views' ) ).toBeVisible();
		const id = new URL( page.url() ).searchParams.get( 'test' );
		expect( id ).toBeTruthy();
		await expect( page.locator( `input[value="perfab-${ id }-a"]` ) ).toBeVisible();
		await expect( page.locator( `input[value="perfab-${ id }-b"]` ) ).toBeVisible();
		await expect( page.locator( `input[value="perfab-goal-${ id }"]` ) ).toBeVisible();
		await expect( page.getByRole( 'link', { name: 'Preview A' } ) ).toHaveAttribute( 'href', new RegExp( `perfab_preview=${ id }\\.a$` ) );
		await expect( page.getByRole( 'link', { name: 'Preview B' } ) ).toHaveAttribute( 'href', new RegExp( `perfab_preview=${ id }\\.b$` ) );

		await page.goto( OUR_SCREEN as string );
		await expect( page.getByRole( 'row', { name: /Editor spec test/ } ).filter( { hasText: 'Draft' } ).first() ).toBeVisible();
	} );

	test( 'shows the errors under their fields', async ( { page, requestUtils } ) => {
		const published = await requestUtils.createPage( { title: 'Editor error page', content: 'x', status: 'publish' } );
		const draft = await requestUtils.createPage( { title: 'Editor draft page', content: 'x', status: 'draft' } );
		await page.goto( `${ OUR_SCREEN as string }&action=new` );
		await page.getByLabel( 'Name', { exact: true } ).fill( 'Never saved' );
		await page.getByLabel( 'Page address' ).fill( published.link );
		await page.getByLabel( 'Conversion rate now, in percent' ).fill( '60' );
		await page.getByLabel( 'Smallest lift worth finding, in percent' ).fill( '70' );
		await page.getByRole( 'button', { name: 'Save draft' } ).click();
		await expect( page.getByText( 'That lift would take the rate to 100% or more. Lower the rate or the lift.' ) ).toBeVisible();
		await expect( page.getByLabel( 'Smallest lift worth finding, in percent' ) ).toHaveAttribute( 'aria-invalid', 'true' );

		await page.getByLabel( 'Page address' ).fill( draft.link );
		await page.getByLabel( 'Conversion rate now, in percent' ).fill( '10' );
		await page.getByLabel( 'Smallest lift worth finding, in percent' ).fill( '25' );
		await page.getByRole( 'button', { name: 'Save draft' } ).click();
		await expect( page.getByText( 'No published page or post was found at that address.' ) ).toBeVisible();

		await page.goto( OUR_SCREEN as string );
		await expect( page.getByText( 'Never saved' ) ).toHaveCount( 0 );
	} );

	test( 'a time goal shows its seconds field and its error', async ( { page, requestUtils } ) => {
		const published = await requestUtils.createPage( { title: 'Editor time page', content: 'x', status: 'publish' } );
		await page.goto( `${ OUR_SCREEN as string }&action=new` );
		await page.getByLabel( 'Name', { exact: true } ).fill( 'Time goal test' );
		await page.getByLabel( 'Page address' ).fill( published.link );
		await page.getByLabel( 'Time on the page' ).check();
		await expect( page.getByLabel( 'Seconds the page is in view' ) ).toBeVisible();
		await page.getByLabel( 'Conversion rate now, in percent' ).fill( '10' );
		await page.getByLabel( 'Smallest lift worth finding, in percent' ).fill( '25' );
		await page.getByLabel( 'Seconds the page is in view' ).fill( '4' );
		await page.getByRole( 'button', { name: 'Save draft' } ).click();
		await expect( page.getByText( 'Enter a number of seconds between 5 and 600.' ) ).toBeVisible();
		await page.getByLabel( 'Seconds the page is in view' ).fill( '10' );
		await page.getByRole( 'button', { name: 'Save draft' } ).click();
		await expect( page.getByRole( 'heading', { name: /Each version needs/ } ) ).toBeVisible();
	} );
} );
