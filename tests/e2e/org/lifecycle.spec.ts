import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { clearDebugLog, ourLogLines, readDebugLog, testsCli, wpCli } from '../utils/debug-log';
import { mainFlow, OUR_SCREEN, setPluginStatus } from '../utils/main-flow';

// Org pain suite, lifecycle (QUALITY §3 and §3.1, SPEC §14): activate → the main flow → deactivate →
// uninstall, with nothing of ours in debug.log and, after uninstall, nothing with our prefix left
// (tests/e2e/fixtures/leftovers.php). Uninstall runs uninstall.php through WP-CLI with --skip-delete:
// the plugin's folder is this checkout, which deleting would remove. The second run ticks "Keep data
// when the plugin is deleted" on the screen: the kept tables stay, and reinstalling rebuilds the map.
const KEEP_LABEL = 'Keep data when the plugin is deleted';

function leftovers(): string[] {
	return JSON.parse( testsCli( 'wp eval-file wp-content/plugins/performant-ab-testing/tests/e2e/fixtures/leftovers.php' ) );
}

// The scan prints `table:<prefix>perfab_…`; the site's prefix is not the point of the check.
function normalise( found: string[] ): string[] {
	return found.map( ( name ) => name.replace( /^table:.*?(perfab_\w+)$/, 'table:$1' ) ).sort();
}

function newestTestId(): number {
	return Number( wpCli( 'eval \'global $wpdb; echo (int) $wpdb->get_var( "SELECT id FROM {$wpdb->prefix}perfab_tests ORDER BY id DESC LIMIT 1" );\'' ).trim() );
}

test.describe( 'Org pain suite: lifecycle', () => {
	test.describe.configure( { timeout: 300_000 } );

	test.afterAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		await requestUtils.deleteAllPages();
	} );

	test( 'activate, use, deactivate and uninstall leaves nothing behind', async ( { browser, page, admin, editor, requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		clearDebugLog();
		await mainFlow( { browser, page, admin, editor, requestUtils } );

		await setPluginStatus( requestUtils, 'inactive' );
		expect( wpCli( 'plugin uninstall performant-ab-testing --skip-delete' ) ).toContain( 'Success' );

		expect( ourLogLines( readDebugLog() ), 'debug.log lines from our files' ).toEqual( [] );
		expect( leftovers(), 'nothing with our prefix after uninstall (QUALITY §3.1)' ).toEqual( [] );
	} );

	test( 'with Keep data ticked, uninstall keeps only what SPEC §14 names; reinstall rebuilds the map', async ( { browser, page, admin, editor, requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		clearDebugLog();
		await mainFlow( { browser, page, admin, editor, requestUtils } );

		// The main flow makes no test, so this run makes one: the map and the kept table have a row to check.
		const created = await requestUtils.createPage( { title: 'Keep data page', content: 'Keep data.', status: 'publish' } );
		await requestUtils.rest( {
			method: 'POST',
			path: '/performant-ab/v1/tests',
			data: { name: 'Keep data test', page: created.link, goal: 'click', rate: '10', lift: '25' },
		} );
		const testId = newestTestId();
		expect( testId, 'the test row exists' ).toBeGreaterThan( 0 );

		await page.goto( OUR_SCREEN as string );
		const saved = page.waitForResponse( ( response ) => response.url().includes( '/settings' ) && 'POST' === response.request().method() );
		await page.getByLabel( KEEP_LABEL ).check();
		expect( ( await saved ).status(), 'POST /settings' ).toBe( 200 );
		expect( wpCli( 'option get perfab_keep_data' ).trim(), 'the choice is stored' ).toBe( '1' );

		await setPluginStatus( requestUtils, 'inactive' );
		expect( wpCli( 'plugin uninstall performant-ab-testing --skip-delete' ) ).toContain( 'Success' );
		expect(
			normalise( leftovers() ),
			'kept: the two tables, perfab_keep_data and the event log; nothing else (SPEC §14)'
		).toEqual( [ 'option:perfab_events', 'option:perfab_keep_data', 'table:perfab_counts', 'table:perfab_tests' ] );

		await setPluginStatus( requestUtils, 'active' );
		expect( wpCli( 'option get perfab_db_version' ).trim(), 'schema version after reinstall (2 since #138)' ).toBe( '2' );
		expect( wpCli( 'option get perfab_pages' ), 'map rebuilt from the kept table (SPEC §14)' ).toContain( `${ created.id }:${ testId }:` );

		// Clean up: Keep data off, then uninstall again, so nothing is left for the next run.
		wpCli( 'option update perfab_keep_data 0' );
		await setPluginStatus( requestUtils, 'inactive' );
		expect( wpCli( 'plugin uninstall performant-ab-testing --skip-delete' ) ).toContain( 'Success' );
		expect( leftovers(), 'nothing left once Keep data is off' ).toEqual( [] );

		expect( ourLogLines( readDebugLog() ), 'debug.log lines from our files' ).toEqual( [] );
	} );
} );
