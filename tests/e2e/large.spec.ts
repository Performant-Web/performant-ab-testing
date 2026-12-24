import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { OUR_SCREEN } from './utils/main-flow';
import { LAB_USER_AGENT } from './utils/lab';
import { perfHarness, perfSamples, testsCli } from './utils/debug-log';

// The large product fixture (SPEC §10, §12, Must never 10): 100 running tests, counts in the millions, each below
// its planned sample. The screen, the count callback and the check are timed on it, by medians so one slow
// request on a shared runner does not fail the nightly. Nightly only; nothing of the fixture is left behind.
const PLUGIN_DIR = 'wp-content/plugins/performant-ab-testing';
const LAB = 'wp-content/mu-plugins/abtestlab.php';
const FIXTURE = `${ PLUGIN_DIR }/tests/e2e/fixtures/large.php`;

function median( values: number[] ): number {
	const sorted = [ ...values ].sort( ( a, b ) => a - b );
	const middle = Math.floor( sorted.length / 2 );
	return sorted.length % 2 ? sorted[ middle ] : ( sorted[ middle - 1 ] + sorted[ middle ] ) / 2;
}

function statuses(): string {
	return testsCli( `wp eval 'global $wpdb; echo $wpdb->get_var( "SELECT GROUP_CONCAT(DISTINCT status) FROM " . \\Performant\\AbTesting\\Lifecycle::tests_table() );'` ).trim();
}

test.describe( 'Large product fixture', () => {
	test.describe.configure( { timeout: 600_000 } );

	let firstTest = 0;

	test.beforeAll( () => {
		testsCli( `wp eval-file ${ FIXTURE }` );
		testsCli( `mkdir -p wp-content/mu-plugins && cp ${ PLUGIN_DIR }/tests/e2e/fixtures/ab-lab.php ${ LAB }` );
		perfHarness( 'on' );
		firstTest = Number( testsCli( `wp eval 'global $wpdb; echo $wpdb->get_var( "SELECT MIN(id) FROM " . \\Performant\\AbTesting\\Lifecycle::tests_table() );'` ).trim() );
	} );

	test.afterAll( () => {
		perfHarness( 'off' );
		testsCli( `rm -f ${ LAB } && wp option delete abtestlab_state || true` );
		testsCli( `wp eval-file ${ FIXTURE } clean` );
	} );

	test( 'the screen: median of 5 loads under 300 ms', async ( { page } ) => {
		await page.request.get( OUR_SCREEN as string ); // Warm-up, not measured.
		perfSamples();
		for ( let i = 0; i < 5; i++ ) {
			await page.request.get( OUR_SCREEN as string, { headers: { 'X-Perfab-Perf': '1' } } );
		}
		const rows = perfSamples()[ OUR_SCREEN as string ] ?? [];
		expect( rows.length ).toBeGreaterThanOrEqual( 5 );
		expect( median( rows.map( ( row ) => row.total_ms ) ) ).toBeLessThan( 300 );
		expect( statuses() ).toBe( 'running' );
	} );

	test( 'the count callback: median of 20 under 50 ms, 204 and no body', async ( { requestUtils, playwright, baseURL } ) => {
		const visitor = await playwright.request.newContext( { baseURL, userAgent: LAB_USER_AGENT, storageState: { cookies: [], origins: [] } } );
		const times: number[] = [];
		for ( let i = 0; i < 20; i++ ) {
			const response = await visitor.post( '/index.php?rest_route=/performant-ab/v1/count', {
				data: JSON.stringify( { t: firstTest, e: 'view', v: 'a' } ),
				headers: { 'Content-Type': 'text/plain' },
			} );
			expect( response.status() ).toBe( 204 );
			expect( ( await response.body() ).length ).toBe( 0 );
			const answer = await requestUtils.rest< { ms: number } >( { path: '/abtestlab/v1/count-ms' } );
			times.push( answer.ms );
		}
		await visitor.dispose();
		expect( Math.min( ...times ) ).toBeGreaterThanOrEqual( 0 );
		expect( median( times ) ).toBeLessThan( 50 );
	} );

	test( 'the check: under 20 seconds, ok, every test still running', () => {
		const out = testsCli( `wp eval '$t = microtime( true ); $ok = \\Performant\\AbTesting\\Jobs::check(); echo ( $ok ? "ok" : "fail" ) . " " . round( microtime( true ) - $t, 2 );'` ).trim();
		const [ result, seconds ] = out.split( ' ' );
		expect( result ).toBe( 'ok' );
		expect( Number( seconds ) ).toBeLessThan( 20 );
		expect( statuses() ).toBe( 'running' );
	} );

	test( 'the caps hold: a 101st test is a 409; at most 7 count rows a test', async ( { requestUtils } ) => {
		const page = await requestUtils.createPage( { title: 'Large cap page', content: 'x', status: 'publish' } );
		try {
			const response = await requestUtils.rest< { code: string } >( {
				method: 'POST',
				path: '/performant-ab/v1/tests',
				data: { name: 'Over the cap', page: page.link, goal: 'click', rate: '10', lift: '25' },
			} ).then( () => null, ( error: { code?: string; data?: { status?: number } } ) => error );
			expect( response?.code ).toBe( 'perfab_max_tests' );
			expect( response?.data?.status ).toBe( 409 );
		} finally {
			await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/pages/${ page.id }`, params: { force: true } } );
		}
		const rows = Number( testsCli( `wp eval 'global $wpdb; echo $wpdb->get_var( "SELECT COUNT(*) FROM " . \\Performant\\AbTesting\\Lifecycle::counts_table() );'` ).trim() );
		expect( rows ).toBeLessThanOrEqual( 700 );
	} );
} );
