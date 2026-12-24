import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { mailCalls, mailLogger, runDueCron, wpCli } from '../utils/debug-log';
import { mainFlow, OUR_SCREEN, setPluginStatus } from '../utils/main-flow';

// Org pain suite, no-email (QUALITY §3, SPEC §7 Not doing "Email when a test finishes", #84):
// deactivating and activating the plugin, the main flow (log in, edit a page, open our screen), a
// save of "Keep data when the plugin is deleted" and the due cron events make no wp_mail() call.
// The test-only mu-plugin tests/e2e/fixtures/mail-logger.php short-circuits every wp_mail() on
// pre_wp_mail, so nothing is sent, and notes each call with its call stack. None of these flows
// makes core send mail either, so the whole log must stay empty.
const OURS = 'plugins/performant-ab-testing/';
const KEEP_LABEL = 'Keep data when the plugin is deleted';

test.describe( 'Org pain suite: no email', () => {
	test.describe.configure( { timeout: 300_000 } );

	test.beforeAll( () => {
		mailLogger( 'on' );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		mailLogger( 'off' );
		wpCli( 'option update perfab_keep_data 0' );
		await setPluginStatus( requestUtils, 'active' );
		await requestUtils.deleteAllPages();
	} );

	test( 'activation, the main flow, a settings save and cron send no email', async ( { browser, page, admin, editor, requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		await setPluginStatus( requestUtils, 'inactive' );
		mailCalls();

		await setPluginStatus( requestUtils, 'active' );
		await mainFlow( { browser, page, admin, editor, requestUtils } );

		await page.goto( OUR_SCREEN as string );
		const keep = page.getByLabel( KEEP_LABEL );
		for ( const tick of [ true, false ] ) {
			const saved = page.waitForResponse( ( response ) => response.url().includes( '/settings' ) && 'POST' === response.request().method() );
			await keep.setChecked( tick );
			expect( ( await saved ).status(), 'POST /settings' ).toBe( 200 );
		}

		runDueCron();

		const calls = mailCalls();
		console.table( calls.map( ( call ) => ( { subject: call.subject, recipients: call.recipients } ) ) );
		const ours = calls.filter( ( call ) => call.callers.some( ( file ) => file.startsWith( OURS ) ) );
		expect( ours, 'wp_mail() calls made from our files (SPEC §7)' ).toEqual( [] );
		expect( calls, 'wp_mail() calls during flows where core sends none either' ).toEqual( [] );
	} );
} );
