import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli, wpCli } from './utils/debug-log';
import { labSetUp, labTearDown, seedTest } from './utils/lab';
import { OUR_SCREEN } from './utils/main-flow';

// Accuracy (QUALITY §9, SPEC §12): what the screens say about a test matches the counts table.
// Every expected value is worked out here from the raw rows, with SPEC's formulas (F6, F9),
// and never by calling Stats, Verdict or any code of src/.

type Raw = { counts: Record< string, number >; split: number; planned: number; started: string; status: string; result: string };

const TESTS = '\\Performant\\AbTesting\\Lifecycle::tests_table()';
const COUNTS = '\\Performant\\AbTesting\\Lifecycle::counts_table()';
const DAY = 86400;

function setCounts( id: number, counts: Record< string, number > ): void {
	testsCli(
		`wp eval 'global $wpdb; $wpdb->delete( ${ COUNTS }, array( "test_id" => ${ id } ) ); foreach ( json_decode( "${ JSON.stringify( counts ).replace( /"/g, '\\"' ) }", true ) as $m => $n ) { $wpdb->insert( ${ COUNTS }, array( "test_id" => ${ id }, "metric" => $m, "n" => $n ) ); }'`
	);
}

/** Set `planned` and `started` (seconds before now, UTC), straight in the tests table. */
function setPlan( id: number, planned: number, secondsAgo: number ): void {
	testsCli(
		`wp eval 'global $wpdb; $wpdb->update( ${ TESTS }, array( "planned" => ${ planned }, "started" => gmdate( "Y-m-d H:i:s", time() - ${ secondsAgo } ) ), array( "id" => ${ id } ) );'`
	);
}

/** The tests row and the counts rows, read back through WP-CLI. */
function readRaw( id: number ): Raw {
	const out = testsCli(
		`wp eval 'global $wpdb; $t = $wpdb->get_row( $wpdb->prepare( "SELECT planned, split, started, status, result FROM " . ${ TESTS } . " WHERE id = %d", ${ id } ), ARRAY_A ); $c = $wpdb->get_results( $wpdb->prepare( "SELECT metric, n FROM " . ${ COUNTS } . " WHERE test_id = %d", ${ id } ), OBJECT_K ); $t["counts"] = array_map( static fn( $r ) => (int) $r->n, $c ); echo "JSON:" . wp_json_encode( $t );'`
	);
	const t = JSON.parse( out.slice( out.indexOf( 'JSON:' ) + 5 ) );
	const counts: Record< string, number > = { view_a: 0, conv_a: 0, view_b: 0, conv_b: 0, ...t.counts };
	return { counts, split: Number( t.split ), planned: Number( t.planned ), started: t.started, status: t.status, result: t.result };
}

const fmt = ( n: number ) => n.toLocaleString( 'en-US' );
const pct = ( x: number, n: number ) => ( ( x / n ) * 100 ).toFixed( 1 );

/** The two-proportion z of F6. */
function zOf( c: Record< string, number > ): number {
	const pA = c.conv_a / c.view_a;
	const pB = c.conv_b / c.view_b;
	const p = ( c.conv_a + c.conv_b ) / ( c.view_a + c.view_b );
	return ( pB - pA ) / Math.sqrt( p * ( 1 - p ) * ( 1 / c.view_a + 1 / c.view_b ) );
}

/** The uneven-traffic value of F9 (F6 at a share of 50). */
function srmOf( c: Record< string, number >, split: number ): number {
	const n = c.view_a + c.view_b;
	const eA = ( n * ( 100 - split ) ) / 100;
	const eB = ( n * split ) / 100;
	return ( c.view_a - eA ) ** 2 / eA + ( c.view_b - eB ) ** 2 / eB;
}

const plannedB = ( planned: number, split: number ) => Math.ceil( ( planned * split ) / ( 100 - split ) );

/** The estimate of F6 and F9: the largest over the two versions of ceil( ( needed - views ) / ( views / days ) ). */
function estimateOf( raw: Raw ): number {
	const days = ( Date.now() / 1000 - Date.parse( raw.started.replace( ' ', 'T' ) + 'Z' ) / 1000 ) / DAY;
	const need = [
		[ raw.planned, raw.counts.view_a ],
		[ plannedB( raw.planned, raw.split ), raw.counts.view_b ],
	];
	return Math.max( ...need.map( ( [ needed, views ] ) => Math.ceil( ( needed - views ) / ( views / days ) ) ) );
}

function clean( id: number ): void {
	testsCli( `wp eval 'global $wpdb; $wpdb->delete( ${ TESTS }, array( "id" => ${ id } ) ); $wpdb->delete( ${ COUNTS }, array( "test_id" => ${ id } ) );'` );
}

const viewUrl = ( id: number ) => `${ OUR_SCREEN as string }&action=view&test=${ id }`;

test.describe( 'Accuracy of what the screens say', () => {
	test.afterAll( async ( { requestUtils } ) => {
		await labTearDown( requestUtils );
	} );

	test( 'running, share 50: the progress and the estimate match the counts, and there is no rate', async ( { page, requestUtils } ) => {
		const pages = await labSetUp( requestUtils );
		const { id } = await seedTest( requestUtils, { post_id: pages.classic.id, status: 'running', name: 'Accuracy running 50' } );
		try {
			setCounts( id, { view_a: 1240, conv_a: 130, view_b: 1198, conv_b: 150 } );
			setPlan( id, 2501, 864000 );
			await page.goto( viewUrl( id ) );
			const raw = readRaw( id );

			const progress = `A ${ fmt( raw.counts.view_a ) } · B ${ fmt( raw.counts.view_b ) } of ${ fmt( raw.planned ) }`;
			expect( progress ).toBe( 'A 1,240 · B 1,198 of 2,501' );
			await expect( page.locator( '.perfab-progress' ) ).toHaveText( progress );

			const left = estimateOf( raw );
			expect( left ).toBe( 11 );
			await expect( page.locator( '.perfab-estimate' ) ).toHaveText( `At this pace, about ${ left } more days` );
			await expect( page.locator( '.wrap.perfab' ) ).not.toContainText( '%' );
		} finally {
			clean( id );
		}
	} );

	test( 'running, share 30: the progress and the estimate use B’s own sample', async ( { page, requestUtils } ) => {
		const pages = await labSetUp( requestUtils );
		const { id } = await seedTest( requestUtils, { post_id: pages.classic.id, status: 'running', name: 'Accuracy running 30', split: 30 } );
		try {
			setCounts( id, { view_a: 1240, conv_a: 0, view_b: 480, conv_b: 0 } );
			setPlan( id, 4331, 864000 );
			await page.goto( viewUrl( id ) );
			const raw = readRaw( id );
			expect( raw.split ).toBe( 30 );

			const pb = plannedB( raw.planned, raw.split );
			expect( pb ).toBe( 1857 );
			const progress = `A ${ fmt( raw.counts.view_a ) } · B ${ fmt( raw.counts.view_b ) } of ${ fmt( raw.planned ) } and ${ fmt( pb ) }`;
			expect( progress ).toBe( 'A 1,240 · B 480 of 4,331 and 1,857' );
			await expect( page.locator( '.perfab-progress' ) ).toHaveText( progress );

			const left = estimateOf( raw );
			expect( left ).toBe( 29 );
			await expect( page.locator( '.perfab-estimate' ) ).toHaveText( `At this pace, about ${ left } more days` );
			await expect( page.locator( '.wrap.perfab' ) ).not.toContainText( '%' );
		} finally {
			clean( id );
		}
	} );

	test( 'ended with a verdict: the rates and the result match the counts, on the page and in the list', async ( { page, requestUtils } ) => {
		const pages = await labSetUp( requestUtils );
		const { id } = await seedTest( requestUtils, { post_id: pages.classic.id, status: 'running', name: 'Accuracy verdict' } );
		try {
			setCounts( id, { view_a: 2501, conv_a: 250, view_b: 2501, conv_b: 313 } );
			setPlan( id, 2501, 3600 );
			wpCli( 'performant-ab check' );
			const raw = readRaw( id );
			expect( raw.status ).toBe( 'complete' );

			const z = zOf( raw.counts );
			expect( z ).toBeGreaterThan( 1.96 );
			expect( z.toFixed( 3 ) ).toBe( '2.818' );
			expect( raw.result ).toBe( 'b_better' );

			const sentence = `B converted better than A: ${ pct( raw.counts.conv_b, raw.counts.view_b ) }% against ${ pct( raw.counts.conv_a, raw.counts.view_a ) }%.`;
			expect( sentence ).toBe( 'B converted better than A: 12.5% against 10.0%.' );

			await page.goto( viewUrl( id ) );
			await expect( page.locator( '.perfab-result' ) ).toContainText( sentence );

			await page.goto( OUR_SCREEN as string );
			await expect( page.getByRole( 'row', { name: /Accuracy verdict/ } ) ).toContainText( sentence );
		} finally {
			clean( id );
		}
	} );

	test( 'ended early: the counts show and no rate or winner is given', async ( { page, requestUtils } ) => {
		const pages = await labSetUp( requestUtils );
		const { id } = await seedTest( requestUtils, { post_id: pages.classic.id, status: 'running', name: 'Accuracy early' } );
		try {
			setCounts( id, { view_a: 1240, conv_a: 130, view_b: 1198, conv_b: 150 } );
			setPlan( id, 2501, 864000 );
			wpCli( `performant-ab end ${ id }` );
			const raw = readRaw( id );
			expect( raw.result ).toBe( 'early' );

			const counts = `A: ${ fmt( raw.counts.view_a ) } views, B: ${ fmt( raw.counts.view_b ) }, of ${ fmt( raw.planned ) } each`;
			expect( counts ).toBe( 'A: 1,240 views, B: 1,198, of 2,501 each' );

			await page.goto( viewUrl( id ) );
			await expect( page.locator( '.perfab-result' ) ).toContainText( counts );
			const rows = page.locator( '.perfab-counts tbody tr' );
			await expect( rows.nth( 0 ) ).toHaveText( /A\s*1,240\s*130/ );
			await expect( rows.nth( 1 ) ).toHaveText( /B\s*1,198\s*150/ );
			const container = page.locator( '.wrap.perfab' );
			await expect( container ).not.toContainText( '%' );
			await expect( container ).not.toContainText( '10.5' );
			await expect( container ).not.toContainText( '12.5' );
		} finally {
			clean( id );
		}
	} );

	test( 'status header: green line for one running test, amber when the traffic is uneven', async ( { page, requestUtils } ) => {
		const pages = await labSetUp( requestUtils );
		const { id } = await seedTest( requestUtils, { post_id: pages.classic.id, status: 'running', name: 'Accuracy status' } );
		try {
			setCounts( id, { view_a: 1240, conv_a: 130, view_b: 1198, conv_b: 150 } );
			setPlan( id, 2501, 864000 );
			expect( srmOf( readRaw( id ).counts, 50 ) ).toBeLessThan( 10.828 );
			await page.goto( OUR_SCREEN as string );
			await expect( page.locator( '.perfab-status-green' ) ).toContainText( '1 test running.' );

			// Opening the screen runs the F5 check. With both counts at 2,501 or more and planned 2,501 the test would complete,
			// so the sample is 5,000 here (SPEC F5 completes at view_a ≥ planned and view_b ≥ planned_b).
			setCounts( id, { view_a: 2800, conv_a: 130, view_b: 2501, conv_b: 150 } );
			setPlan( id, 5000, 864000 );
			const raw = readRaw( id );
			expect( srmOf( raw.counts, raw.split ).toFixed( 3 ) ).toBe( '16.865' );
			await page.goto( OUR_SCREEN as string );
			// A completed test shows no uneven-traffic line, so confirm the test is still running before the amber check.
			expect( readRaw( id ).status ).toBe( 'running' );
			await expect( page.locator( '.perfab-status-amber' ) ).toContainText(
				`are not getting equal traffic (A: ${ fmt( raw.counts.view_a ) }, B: ${ fmt( raw.counts.view_b ) })`
			);
		} finally {
			clean( id );
		}
	} );
} );
