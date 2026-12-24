import { test, expect } from '@wordpress/e2e-test-utils-playwright';

// The A/B Test block's main flow (SPEC F2): choose a test, fill both versions, save, see A when logged out.

test( 'insert the block, choose the test, fill A and B, save', async ( { page, admin, editor, requestUtils, browser } ) => {
	const created = await requestUtils.createPage( { title: 'Block spec page', content: 'Intro', status: 'publish' } );
	const test_ = await requestUtils.rest< { id: number } >( {
		method: 'POST',
		path: '/performant-ab/v1/tests',
		data: { name: 'Block spec test', page: created.link, goal: 'click', rate: '10', lift: '25' },
	} );
	try {
		await admin.editPost( created.id );
		await editor.insertBlock( { name: 'performant/ab-test' } );
		const block = editor.canvas.locator( '[data-type="performant/ab-test"]' );
		await expect( block.getByText( 'Choose a test' ) ).toBeVisible();
		await expect( block.getByText( 'A (original)' ) ).toBeVisible();

		await editor.openDocumentSettingsSidebar();
		await page.getByLabel( 'Test', { exact: true } ).selectOption( { label: 'Block spec test' } );
		await expect( block.getByText( 'Choose a test' ) ).toHaveCount( 0 );

		await page.evaluate( () => {
			const wp = ( window as any ).wp;
			const root = wp.data.select( 'core/block-editor' ).getBlocks().find( ( b: any ) => 'performant/ab-test' === b.name );
			root.innerBlocks.forEach( ( version: any, i: number ) => {
				const heading = wp.blocks.createBlock( 'core/heading', { content: i ? 'Heading B' : 'Heading A' } );
				wp.data.dispatch( 'core/block-editor' ).insertBlock( heading, 0, version.clientId );
			} );
		} );
		await expect( block.getByRole( 'document', { name: 'Block: Heading' } ) ).toHaveCount( 2 );
		await page.getByRole( 'region', { name: 'Editor top bar' } ).getByRole( 'button', { name: 'Save', exact: true } ).click();
		await expect( page.getByText( 'Page updated.' ).first() ).toBeVisible();

		const saved = await requestUtils.rest< { content: { raw: string } } >( {
			path: `/wp/v2/pages/${ created.id }`,
			params: { context: 'edit' },
		} );
		const raw = saved.content.raw;
		expect( raw ).toContain( '<div class="wp-block-performant-ab-test">' );
		expect( raw ).toContain( 'data-perfab-version="a"' );
		expect( raw ).toMatch( /data-perfab-version="b" hidden/ );

		const visitor = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const front = await visitor.newPage();
		await front.goto( created.link );
		await expect( front.getByText( 'Heading A' ) ).toBeVisible();
		await expect( front.getByText( 'Heading B' ) ).toBeHidden();
		await visitor.close();
	} finally {
		await requestUtils.rest( { method: 'DELETE', path: `/performant-ab/v1/tests/${ test_.id }` } ).catch( () => undefined );
		await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/pages/${ created.id }`, params: { force: true } } );
	}
} );
