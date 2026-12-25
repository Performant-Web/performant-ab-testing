import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { APIRequestContext } from '@playwright/test';
import { OUR_SCREEN } from './utils/main-flow';

// F8 criterion 1 and F2 criterion 5: logged out, every admin route answers 401; a subscriber gets 403 on the
// screen and every route; an editor of the page without manage_options reads the page's tests (the block's
// list) and gets 403 everywhere else. POST /count answers 204 to all three.

const PASSWORD = 'Permissions-pass-1';

type Who = 'logged out' | 'subscriber' | 'editor';

test.describe( 'Who may do what', () => {
	let pageId = 0;
	let testId = 0;
	const users: number[] = [];
	const clients: Partial< Record< Who, { request: APIRequestContext; nonce: string } > > = {};

	// Every admin route of §9 but GET /tests?post=<id>, with one body that has every required field.
	const routes = () => {
		const tests = '/wp-json/performant-ab/v1/tests';
		return [
			[ 'POST', tests ],
			[ 'GET', `${ tests }/${ testId }` ],
			[ 'PUT', `${ tests }/${ testId }` ],
			[ 'DELETE', `${ tests }/${ testId }` ],
			[ 'POST', `${ tests }/${ testId }/start` ],
			[ 'POST', `${ tests }/${ testId }/end` ],
			[ 'POST', `${ tests }/${ testId }/show` ],
			[ 'POST', `${ tests }/${ testId }/reset` ],
			[ 'POST', `${ tests }/${ testId }/stale` ],
			[ 'POST', '/wp-json/performant-ab/v1/settings' ],
		] as const;
	};
	const body = { name: 'Refused', page: '/', goal: 'click', rate: '10', lift: '25', version: 'b', keep_data: true };

	test.beforeAll( async ( { requestUtils, playwright, baseURL } ) => {
		// Without its own empty storage state, a request context would carry the administrator's cookies.
		const fresh = () => playwright.request.newContext( { baseURL, storageState: { cookies: [], origins: [] } } );
		const created = await requestUtils.createPage( { title: 'Permissions page', content: 'x', status: 'publish' } );
		pageId = created.id;
		const draft = await requestUtils.rest< { id: number } >( {
			method: 'POST',
			path: '/performant-ab/v1/tests',
			data: { name: 'Permissions test', page: created.link, goal: 'click', rate: '10', lift: '25' },
		} );
		testId = draft.id;

		clients[ 'logged out' ] = { request: await fresh(), nonce: '' };
		for ( const role of [ 'subscriber', 'editor' ] as const ) {
			const name = `perm${ role }${ Date.now() }`;
			const user = await requestUtils.createUser( { username: name, email: `${ name }@example.com`, password: PASSWORD, roles: [ role ] } );
			users.push( user.id );
			const request = await fresh();
			// The cookies are set by the 302 itself: the dashboard it points to need not load.
			await request.post( '/wp-login.php', { form: { log: name, pwd: PASSWORD }, maxRedirects: 0 } );
			// Core's own action: the logged-in user's REST nonce.
			const nonce = ( await ( await request.get( '/wp-admin/admin-ajax.php?action=rest-nonce' ) ).text() ).trim();
			expect( nonce, `${ role } is logged in` ).toMatch( /^[0-9a-f]{10}$/ );
			clients[ role ] = { request, nonce };
		}
	} );

	test.afterAll( async ( { requestUtils } ) => {
		for ( const client of Object.values( clients ) ) {
			await client?.request.dispose();
		}
		if ( testId ) {
			await requestUtils.rest( { method: 'DELETE', path: `/performant-ab/v1/tests/${ testId }` } );
		}
		for ( const id of users ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/users/${ id }`, params: { force: true, reassign: 1 } } );
		}
		if ( pageId ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/pages/${ pageId }`, params: { force: true } } );
		}
	} );

	const expected: Record< Who, { screen: number; list: number; other: number } > = {
		'logged out': { screen: 302, list: 401, other: 401 },
		subscriber: { screen: 403, list: 403, other: 403 },
		editor: { screen: 403, list: 200, other: 403 },
	};

	for ( const who of Object.keys( expected ) as Who[] ) {
		const want = expected[ who ];

		test( `${ who }: screen ${ want.screen }, the page's tests ${ want.list }, every other route ${ want.other }, a count 204`, async ( { requestUtils } ) => {
			const { request, nonce } = clients[ who ]!;
			const headers: Record< string, string > = nonce ? { 'X-WP-Nonce': nonce } : {};

			const screen = await request.get( OUR_SCREEN as string, { maxRedirects: 0 } );
			expect( screen.status(), 'Tools → A/B Tests' ).toBe( want.screen );
			if ( want.screen === 302 ) {
				expect( screen.headers().location ).toContain( 'wp-login.php' );
			} else {
				expect( await screen.text() ).not.toContain( 'perfab-status' );
			}

			const list = await request.get( `/wp-json/performant-ab/v1/tests?post=${ pageId }`, { headers } );
			expect( list.status(), 'GET /tests?post=<id>' ).toBe( want.list );
			if ( want.list === 200 ) {
				expect( await list.json() ).toEqual( [ { id: testId, name: 'Permissions test', status: 'draft' } ] );
			}

			for ( const [ method, path ] of routes() ) {
				const response = await request.fetch( path, { method, headers, data: method === 'GET' ? undefined : body } );
				expect( response.status(), `${ method } ${ path }` ).toBe( want.other );
			}

			const count = await request.post( '/wp-json/performant-ab/v1/count', {
				headers: { ...headers, 'Content-Type': 'text/plain' },
				data: JSON.stringify( { t: testId, e: 'view', v: 'a' } ),
			} );
			expect( count.status(), 'POST /count' ).toBe( 204 );

			// Nothing was changed by the refused requests.
			const still = await requestUtils.rest< { name: string; status: string } >( { path: `/performant-ab/v1/tests/${ testId }` } );
			expect( still ).toMatchObject( { name: 'Permissions test', status: 'draft' } );
		} );
	}
} );
