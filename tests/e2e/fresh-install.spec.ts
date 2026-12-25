import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { Page } from '@playwright/test';
import { testsCli } from './utils/debug-log';
import { OUR_SCREEN, setPluginStatus } from './utils/main-flow';

// P3 (SPEC §12): after activation nothing asks for an account, a key, an email or a card, and there is no
// limit other than the caps of §9: creating a test is refused only at Tests::max().

// What a plugin that wants an account, a key or a payment asks for, in the words it would use.
const ASKS = /\b(sign ?up|sign in|log ?in|register|create an account|your account|api key|licen[cs]e|activation key|e-?mail|credit card|card number|payment|billing|upgrade|go pro|subscribe|trial)\b/i;

async function asksNothing( page: Page, path: string ): Promise< void > {
	const response = await page.goto( path );
	expect( response?.status(), path ).toBe( 200 );
	const wrap = page.locator( '.wrap.perfab' );
	await expect( wrap ).toBeVisible();
	expect( await wrap.innerText(), `${ path } asks for nothing` ).not.toMatch( ASKS );
	await expect( wrap.locator( 'input[type=email], input[type=password], input[autocomplete^="cc-"]' ) ).toHaveCount( 0 );
}

const php = ( code: string ): string => testsCli( `wp eval '${ code }'` ).trim();

test.describe( 'A fresh install asks for nothing', () => {
	let pageId = 0;
	let pageLink = '';
	const made: number[] = [];

	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'inactive' );
		await setPluginStatus( requestUtils, 'active' );
		const created = await requestUtils.createPage( { title: 'Fresh install page', content: 'x', status: 'publish' } );
		pageId = created.id;
		pageLink = created.link;
	} );

	test.afterAll( async ( { requestUtils } ) => {
		if ( made.length ) {
			php( `foreach ( array( ${ made.join( ', ' ) } ) as $id ) { \\Performant\\AbTesting\\Tests::delete( $id ); }` );
		}
		if ( pageId ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/pages/${ pageId }`, params: { force: true } } );
		}
	} );

	test( 'the list, the editor and a test\'s page ask for no account, key, email or card', async ( { page, requestUtils } ) => {
		await asksNothing( page, OUR_SCREEN as string );
		await asksNothing( page, `${ OUR_SCREEN as string }&action=new` );
		const draft = await requestUtils.rest< { id: number } >( {
			method: 'POST',
			path: '/performant-ab/v1/tests',
			data: { name: 'Fresh install test', page: pageLink, goal: 'click', rate: '10', lift: '25' },
		} );
		made.push( draft.id );
		await asksNothing( page, `${ OUR_SCREEN as string }&action=edit&test=${ draft.id }` );
		await requestUtils.rest( { method: 'POST', path: `/performant-ab/v1/tests/${ draft.id }/start` } );
		await asksNothing( page, `${ OUR_SCREEN as string }&action=view&test=${ draft.id }` );
	} );

	test( 'creating a test is refused only at Tests::max()', async ( { page } ) => {
		test.setTimeout( 600_000 );
		const max = Number( php( 'echo \\Performant\\AbTesting\\Tests::max();' ) );
		expect( max, 'the cap of §9' ).toBe( 100 );
		const existing = Number( php( 'echo array_sum( \\Performant\\AbTesting\\Tests::count_by_status() );' ) );
		const nonce = ( await ( await page.request.get( '/wp-admin/admin-ajax.php?action=rest-nonce' ) ).text() ).trim();
		const create = ( n: number ) =>
			page.request.post( '/wp-json/performant-ab/v1/tests', {
				headers: { 'X-WP-Nonce': nonce },
				data: { name: `Fresh install ${ n }`, page: pageLink, goal: 'click', rate: '10', lift: '25' },
			} );

		for ( let n = existing; n < max; n++ ) {
			const response = await create( n );
			expect( response.ok(), `test ${ n + 1 } of ${ max } is accepted` ).toBe( true );
			made.push( ( ( await response.json() ) as { id: number } ).id );
		}
		const refused = await create( max );
		expect( refused.status() ).toBe( 409 );
		expect( ( ( await refused.json() ) as { message: string } ).message ).toBe( `${ max } tests is the limit. Delete a test you no longer need.` );
	} );
} );
