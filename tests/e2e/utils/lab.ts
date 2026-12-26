import type { Browser, BrowserContext, Page } from '@playwright/test';
import type { RequestUtils } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './debug-log';

// The A/B lab's browser half (SPEC §12). The server half is tests/e2e/fixtures/ab-lab.php, copied into
// the tests site's mu-plugins by labSetUp() and removed by labTearDown().

/** A desktop Chrome user agent without "HeadlessChrome", which the count address ignores. */
export const LAB_USER_AGENT =
	'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36';

/** 200 draws, 100 below 0.5 and 100 at or above, interleaved. */
export const STANDARD_DRAWS: number[] = Array.from( { length: 200 }, ( _, i ) => ( i % 2 === 0 ? 0.2 : 0.7 ) );

/** 200 draws for a share of 30: 140 below 0.7 (A) and 60 at or above (B; the boundary is B), 7 A then 3 B, repeated. */
export const SHARE_30_DRAWS: number[] = Array.from( { length: 200 }, ( _, i ) => ( i % 10 < 7 ? 0.2 : 0.7 ) );

/** Replace Math.random, before the page's own scripts run, by the next number of the list (then again). */
export async function fixedDraws( page: Page, list: number[] = STANDARD_DRAWS ): Promise< void > {
	await page.addInitScript( ( draws ) => {
		let next = 0;
		Math.random = () => draws[ next++ % draws.length ];
	}, list );
}

/**
 * Wait until everything the page already queued has reached the network, without a sleep: a same-origin
 * round trip, which the browser sends after the beacons queued before it. Use it before asserting that nothing was sent.
 */
export async function settled( page: Page ): Promise< void > {
	await page.evaluate( () => fetch( location.href, { method: 'HEAD', cache: 'no-store' } ).then( () => undefined ) );
}

/** A logged-out browser context with the lab's user agent. The global config is not changed. */
export async function labContext( browser: Browser ): Promise< BrowserContext > {
	return browser.newContext( { userAgent: LAB_USER_AGENT, storageState: { cookies: [], origins: [] } } );
}

export type LabPages = { classic: { id: number; link: string }; landing: { id: number; link: string }; long: { id: number; link: string } };

const LAB_PATH = 'wp-content/mu-plugins/abtestlab.php';

function group( className: string, inner: string ): string {
	return `<!-- wp:group {"className":"${ className }"} --><div class="wp-block-group ${ className }">${ inner }</div><!-- /wp:group -->`;
}

/** Test ids are not known before the test is made, so the lab pages hold placeholders replaced by labMarkPages(). */
function classicContent( id: number ): string {
	return group( `perfab-${ id }-a`, '<!-- wp:paragraph --><p>Lab classic A</p><!-- /wp:paragraph -->' )
		+ group( `perfab-${ id }-b`, '<!-- wp:paragraph --><p>Lab classic B</p><!-- /wp:paragraph -->' );
}

function landingContent( id: number ): string {
	const heading = ( text: string ) => `<!-- wp:heading --><h2 class="wp-block-heading">${ text }</h2><!-- /wp:heading -->`;
	const link = '<!-- wp:paragraph --><p><a href="/signup/team/">Sign up</a></p><!-- /wp:paragraph -->';
	return group( `perfab-${ id }-a`, heading( 'Lab landing A' ) + link )
		+ group( `perfab-${ id }-b`, heading( 'Lab landing B is a much longer heading that wraps across four lines on a narrow column of text' ) + link )
		+ `<!-- wp:html --><button class="perfab-goal-${ id }">Go</button> <a href="/about/">About</a><!-- /wp:html -->`
		+ group( `perfab-goal-${ id }`, '<!-- wp:html --><form action="#" method="get" onsubmit="return false"><input type="text" name="q"><input type="submit" value="Send"></form><!-- /wp:html -->' );
}

/** The long page: a 3,000 px tall body under a link at the top, both versions class-marked (F10). */
function longContent( id: number ): string {
	const tall = '<!-- wp:html --><div style="height:3000px"></div><!-- /wp:html -->';
	return group( `perfab-${ id }-a`, '<!-- wp:paragraph --><p><a href="/about/">Lab long A</a></p><!-- /wp:paragraph -->' )
		+ group( `perfab-${ id }-b`, '<!-- wp:paragraph --><p><a href="/about/">Lab long B</a></p><!-- /wp:paragraph -->' )
		+ tall;
}

/** Copy the mu-plugin in, with its state empty, and make the two published lab pages. */
export async function labSetUp( requestUtils: RequestUtils ): Promise< LabPages > {
	testsCli( `mkdir -p wp-content/mu-plugins && cp wp-content/plugins/performant-ab-testing/tests/e2e/fixtures/ab-lab.php ${ LAB_PATH }` );
	const classic = await requestUtils.createPage( { title: 'Lab classic', content: '', status: 'publish' } );
	const landing = await requestUtils.createPage( { title: 'Lab landing', content: '', status: 'publish' } );
	const long = await requestUtils.createPage( { title: 'Lab long', content: '', status: 'publish' } );
	return {
		long: { id: long.id, link: long.link },
		classic: { id: classic.id, link: classic.link },
		landing: { id: landing.id, link: landing.link },
	};
}

/** Give a lab page the marked content for a test made by seedTest(). */
export async function labMarkPage( requestUtils: RequestUtils, page: 'classic' | 'landing' | 'long', pageId: number, testId: number ): Promise< void > {
	await requestUtils.rest( {
		method: 'POST',
		path: `/wp/v2/pages/${ pageId }`,
		data: { content: page === 'classic' ? classicContent( testId ) : page === 'long' ? longContent( testId ) : landingContent( testId ) },
	} );
}

/** Remove the mu-plugin, its state and the lab pages. */
export async function labTearDown( requestUtils: RequestUtils ): Promise< void > {
	await requestUtils.deleteAllPages();
	// Deleting a lab page ends its running test but leaves the row; a later spec (the screen's empty state, the
	// large fixture's 100 tests against Tests::max()) needs the table empty, so remove what the lab seeded.
	testsCli( `wp eval 'foreach ( \\Performant\\AbTesting\\Tests::list( "", 1, \\Performant\\AbTesting\\Tests::max() ) as $t ) { \\Performant\\AbTesting\\Tests::delete( (int) $t["id"] ); \\Performant\\AbTesting\\Counts::delete_for_test( (int) $t["id"] ); } \\Performant\\AbTesting\\Tests::rebuild_map();'` );
	testsCli( `rm -f ${ LAB_PATH } && wp option delete abtestlab_state || true` );
}

export type LabState = { replay?: number[]; delay?: boolean; spy_fn?: boolean; clear_spies?: boolean };

export async function labState( requestUtils: RequestUtils, state: LabState ): Promise< void > {
	await requestUtils.rest( { method: 'POST', path: '/abtestlab/v1/state', data: state } );
}

export async function labSpies( requestUtils: RequestUtils ): Promise< { name: string; post_id: number }[] > {
	const answer = await requestUtils.rest< { calls: { name: string; post_id: number }[] } >( { path: '/abtestlab/v1/spies' } );
	return answer.calls;
}

export async function labPageChanged( requestUtils: RequestUtils, postId: number ): Promise< void > {
	await requestUtils.rest( { method: 'POST', path: '/abtestlab/v1/page-changed', data: { post_id: postId } } );
}

export type SeededTest = { id: number; status: string; classes: string[] };

export async function seedTest(
	requestUtils: RequestUtils,
	data: { post_id: number; status?: string; name?: string; goal?: string; goal_target?: string; split?: number }
): Promise< SeededTest > {
	return requestUtils.rest< SeededTest >( { method: 'POST', path: '/abtestlab/v1/seed-test', data } );
}
