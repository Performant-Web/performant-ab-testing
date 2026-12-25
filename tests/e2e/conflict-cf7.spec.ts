import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { countsOf, pluginInstalled, wp } from './utils/conflict';
import { fixedDraws, labContext, labSetUp, labTearDown, seedTest, type LabPages } from './utils/lab';
import { testsCli } from './utils/debug-log';

// SPEC F4, Contact Form 7 criterion. Nightly: the plugin is only in the nightly stack, so elsewhere this skips, with that reason.
const SLUG = 'contact-form-7';

test.describe( 'Contact Form 7 @conflict', () => {
	let pages: LabPages;
	let testId = 0;

	test.beforeAll( async ( { requestUtils } ) => {
		test.skip( ! pluginInstalled( SLUG ), 'the nightly stack did not install Contact Form 7' );
		wp( `plugin activate ${ SLUG }` );
		pages = await labSetUp( requestUtils );
		testId = ( await seedTest( requestUtils, { post_id: pages.classic.id, status: 'running', goal: 'form' } ) ).id;

		const formId = wp( 'post list --post_type=wpcf7_contact_form --field=ID --posts_per_page=1' ).trim().split( '\n' ).pop();
		expect( Number( formId ), 'Contact Form 7 has a default form' ).toBeGreaterThan( 0 );
		const fields = wp( `post get ${ formId } --field=post_content` );
		for ( const name of [ 'your-name', 'your-email', 'your-subject', 'your-message' ] ) {
			expect( fields, `the default form has the ${ name } field` ).toContain( name );
		}
		// Mail goes nowhere real: the form's mail is sent through a filter that always succeeds.
		testsCli( `mkdir -p wp-content/mu-plugins && printf '%s' '<?php add_filter( "pre_wp_mail", "__return_true" );' > wp-content/mu-plugins/abtestlab-mail.php` );
		const content = `<!-- wp:group {"className":"perfab-${ testId }-a"} --><div class="wp-block-group perfab-${ testId }-a"><p>A</p></div><!-- /wp:group -->`
			+ `<!-- wp:group {"className":"perfab-${ testId }-b"} --><div class="wp-block-group perfab-${ testId }-b"><p>B</p>[contact-form-7 id="${ formId }"]</div><!-- /wp:group -->`;
		await requestUtils.rest( { method: 'POST', path: `/wp/v2/pages/${ pages.classic.id }`, data: { content } } );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		testsCli( 'rm -f wp-content/mu-plugins/abtestlab-mail.php' );
		if ( pluginInstalled( SLUG ) ) {
			wp( `plugin deactivate ${ SLUG }` );
		}
		if ( pages ) {
			await labTearDown( requestUtils );
		}
	} );

	test( 'a rejected form sends no conv; mail sent sends one', async ( { browser } ) => {
		const context = await labContext( browser );
		const page = await context.newPage();
		await fixedDraws( page, [ 0.7 ] ); // B, where the form is
		await page.goto( pages.classic.link );
		await expect.poll( () => countsOf( testId ).view_b ).toBe( 1 );

		const form = page.locator( '.wpcf7 form' );
		const submit = form.locator( 'input[type="submit"]' );
		await submit.click(); // the default form's required fields are empty
		await expect( page.locator( '.wpcf7-not-valid-tip' ).first() ).toBeVisible();
		expect( countsOf( testId ).conv_b ).toBe( 0 );

		await form.locator( '[name="your-name"]' ).fill( 'Test' );
		await form.locator( '[name="your-email"]' ).fill( 'test@example.com' );
		await form.locator( '[name="your-subject"]' ).fill( 'Hello' );
		await form.locator( '[name="your-message"]' ).fill( 'Hello' );
		await submit.click();
		await expect( page.locator( '.wpcf7 form.sent' ) ).toBeVisible();
		await expect.poll( () => countsOf( testId ).conv_b ).toBe( 1 );
		expect( countsOf( testId ).conv_a ).toBe( 0 );
		await context.close();
	} );
} );
