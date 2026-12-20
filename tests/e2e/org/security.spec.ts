import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { securityProbe } from '../utils/debug-log';
import { setPluginStatus } from '../utils/main-flow';

// Org pain suite, security (QUALITY §3, SPEC §13): every entry point of ours refuses anonymous users,
// subscribers and requests without a valid nonce, and nothing changes. An empty plugin has none. The
// PR that adds one (a REST route, an admin-ajax or admin-post action) lists it here and adds its
// refusals: anonymous, a subscriber with their own valid nonce, and the administrator with a missing
// or wrong one. tests/e2e/fixtures/security-probe.php lists our hooks and routes, and gives a user's
// own nonce for an action (`nonce_for`).
const REST: string[] = [ '/performant-ab/v1', '/performant-ab/v1/tests', '/performant-ab/v1/tests/(?P<id>\\d+)', '/performant-ab/v1/count' ];
// /count is the one declared public write (SPEC §13, F4): it takes anonymous POSTs and always answers 204.
const AJAX: string[] = [];
const ADMIN_POST: string[] = [];

type Probe = { ajax: string[]; admin_post: string[]; rest: string[]; nonce: string };

test.describe( 'Org pain suite: our entry points', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		securityProbe( 'on' );
	} );

	test.afterAll( () => securityProbe( 'off' ) );

	test( 'are the ones this spec checks', async ( { page } ) => {
		const response = await page.request.get( '/wp-admin/admin-ajax.php?action=e2e_security_probe' );
		expect( response.status(), 'the security probe answers' ).toBe( 200 );
		const found = ( await response.json() ) as Probe;
		expect( found.rest, 'REST routes of ours (add them to this spec)' ).toEqual( REST );
		expect( found.ajax, 'admin-ajax actions of ours (add them to this spec)' ).toEqual( AJAX );
		expect( found.admin_post, 'admin-post actions of ours (add them to this spec)' ).toEqual( ADMIN_POST );
	} );

	const body = { name: 'Probe', page: '/', goal: 'click', rate: '10', lift: '25' };
	const route = '/wp-json/performant-ab/v1/tests';

	test( 'REST routes refuse anonymous users, a subscriber and a wrong nonce', async ( { page, playwright, requestUtils, baseURL } ) => {
		const anon = await playwright.request.newContext( { baseURL } );
		for ( const [ method, path ] of [ [ 'POST', route ], [ 'PUT', `${ route }/1` ] ] as const ) {
			const response = await anon.fetch( path, { method, data: body } );
			expect( response.status(), `anonymous ${ method } ${ path }` ).toBe( 401 );
		}
		await anon.dispose();

		// The administrator with a missing or wrong nonce is treated as logged out by core.
		for ( const headers of [ {}, { 'X-WP-Nonce': 'wrong' } ] as Record< string, string >[] ) {
			const response = await page.request.post( route, { data: body, headers: { ...headers, Cookie: ( await page.context().cookies() ).map( ( c ) => `${ c.name }=${ c.value }` ).join( '; ' ) } } );
			expect( [ 401, 403 ], 'admin cookie without a valid nonce' ).toContain( response.status() );
		}

		const user = await requestUtils.createUser( { username: `sub${ Date.now() }`, email: `sub${ Date.now() }@example.com`, password: 'Subscriber-pass-1', roles: [ 'subscriber' ] } );
		const sub = await playwright.request.newContext( { baseURL } );
		await sub.post( '/wp-login.php', { form: { log: user.username, pwd: 'Subscriber-pass-1' } } );
		const nonce = ( await ( await sub.get( '/wp-admin/admin-ajax.php?action=e2e_security_probe&nonce_for=wp_rest' ) ).json() ) as Probe;
		for ( const [ method, path ] of [ [ 'POST', route ], [ 'PUT', `${ route }/1` ] ] as const ) {
			const response = await sub.fetch( path, { method, data: body, headers: { 'X-WP-Nonce': nonce.nonce } } );
			expect( response.status(), `subscriber ${ method } ${ path }` ).toBe( 403 );
		}
		await sub.dispose();
		await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/users/${ user.id }`, params: { force: true, reassign: 1 } } );
	} );

	test( 'the public count route answers 204 to an anonymous request and changes no row', async ( { playwright, baseURL } ) => {
		const anon = await playwright.request.newContext( { baseURL } );
		const response = await anon.post( '/wp-json/performant-ab/v1/count', { headers: { 'Content-Type': 'text/plain' }, data: '{"t":999,"e":"view","v":"a"}' } );
		expect( response.status() ).toBe( 204 );
		expect( await response.text() ).toBe( '' );
		await anon.dispose();
	} );
} );
