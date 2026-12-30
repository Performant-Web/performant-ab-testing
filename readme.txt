=== Performant AB Testing ===
Contributors: performantweb
Tags: ab testing, split testing, a/b test, conversion rate, page cache
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A/B test a headline, button or section on cached pages. No flicker, no cookies, no account. A result only when the sample is big enough.

== Description ==

Performant AB Testing compares two versions (A, the original, and B) of one part of one page or post. It is built for sites that use page caching: the tested page is the same stored copy for every visitor, and each visitor's version is picked in their browser.

How it works:

* You mark version A and version B with a block, or with CSS classes in any editor or builder.
* The version is picked at random in the browser before the first paint, so there is no flicker and the page does not move. By default half the page views see B; you can choose any share from 10 to 90 percent, and the planned sample follows it.
* Only totals are counted: how many views each version had, and how many of them used the goal you chose (a click on a link or button, a click on a link to a chosen address, a form being sent, scrolling to a depth of the page, or a number of seconds with the page in view).
* The planned sample is worked out before the test starts. The test stops by itself when it is reached, and only then is a result shown.

Two limits, because nothing is stored in the browser:

* A visitor who views the page twice is given a version afresh each time, so they may see both.
* Only what happens on the tested page can be counted.

Two limits of the scroll and time goals:

* The scroll depth goal does not see content that scrolls inside a box rather than the window.
* The time on the page goal counts a tab that stays open and visible, whether or not anyone is looking at it.

What it does not do: test two different pages against each other, remember a visitor's version, count goals on another page (such as a thank-you page or an order), test more than two versions, run more than one test on a page, wait for a cookie or consent banner, or edit your page to keep the better version. It sends nothing off the site and needs no account.

== Frequently Asked Questions ==

= Does it work with my page cache? =

Yes. The tested page's HTML is the same for every visitor, so a page cache can store it like any other page, and each visitor's version is chosen from that one copy. The count is sent with a POST request, which page caches do not store. When a test starts or ends, the plugin asks the caches it knows about (LiteSpeed Cache and WP Super Cache) to clear that page.

A CDN or host cache that the plugin cannot clear may keep serving a copy that still runs an ended test. The status header on the plugin's screen says so, and "Check again" clears that warning once the cache has been cleared.

= Is a cookie set? Do I need to ask visitors first? =

No cookie is set, and nothing is stored in or read from the visitor's browser. Nothing identifies a visitor, a visit or a device. Whether your site must ask visitors before running a test is a decision for you as the site owner. A suggested privacy-policy text is offered in WordPress's privacy guide (Tools → Privacy).

= Why is there no winner yet? =

A test shows a result only when it reaches the sample it was planned for. Before that, a winner or a rate would be misleading, so none is shown. The screen shows progress towards the planned sample.

= Can B get fewer page views than A? =

Yes. Set "Share of page views that see B, in percent" when you create the test, from 10 to 90 percent. A smaller share for B needs more page views in all before a result is shown; the editor says how many each version needs. The share can't be changed once the test has started.

= What happens when I deactivate or delete the plugin? =

Before you deactivate or delete the plugin, remove class-marked versions from your pages: without the plugin, both versions show. A page with a block shows version A, because the block saves version B as hidden. Deactivating keeps your tests, which resume when the plugin is activated again; nothing is counted while it is off. Deleting it removes the tests and counts, unless you tick "Keep data when the plugin is deleted".

= No page view of "<name>" has been counted since it started. =

The test has run for an hour without a single count. Open the page in a private window and look for perfab-js in its source. If it is not there, clear your page cache.

= <n> page views of "<name>" were left out, because the test's script ran too late. =

An optimisation plugin is delaying or combining the plugin's script. Exclude the inline script with the id perfab-js from JavaScript delay, defer and combine.

= A cached copy of <page> is still running "<name>": <n> page views since it ended. =

A cache outside WordPress is still serving a copy of the page from while the test was running. Clear your page cache and CDN, then press Check again.

= The two versions of "<name>" are not getting equal traffic (A: <n>, B: <m>). =

One version is being counted much more often than the other. A cache or an optimisation plugin is treating the two versions differently. Check the page in a private window and clear your caches.

= Where do I get help? =

Open Tools → A/B Tests and use Copy diagnostics. Paste your diagnostics into your support request. The same text is also in Site Health → Info.

== External services ==

None.

The plugin makes no outbound request from the server. The visitor's browser makes one kind of request: a count, sent to this site's own address.

== Privacy ==

A count is a message with the test's number, one of `view`, `conv`, `late` or `missing`, and the letter of the version. The site adds 1 to a total. Like any request, it reaches the site's web server with the visitor's IP address and user agent. The plugin does not read the address, reads the user agent only to drop automated browsers, and stores neither. The web server's own access log is the host's responsibility.

No cookie is set, and nothing is stored in or read from the visitor's browser. No personal data is kept by the plugin, and nothing is sent to any other company.

Suggested privacy-policy text, offered in WordPress's privacy guide:

"This site sometimes shows two versions of part of a page to compare them. Your browser picks one at random each time the page loads and tells this site which version was shown and whether a link, button or form on that page was used. Only totals are kept. No cookie is set, nothing is stored in your browser, and nothing is sent to any other company."

== For developers ==

Source: the inline script `assets/inline.min.js` is built from `assets/src/inline.js`, at https://github.com/Performant-Web/performant-ab-testing/blob/main/assets/src/inline.js (build with `npm run build`).

Filters:

* `perfab_capability` (string, default `manage_options`): the capability needed to use the plugin's screen and its routes.
* `perfab_max_tests` (int, default 100): the number of tests the site may keep. At the limit, "Add test" is refused.
* `perfab_max_days` (int, default 90, from 7 to 365): the number of days a test may run before it stops.
* `perfab_print( bool $print, int $post_id )`: return false to print nothing of the plugin on that request. Every version marked by class then shows, and blocks show version A.

Actions:

* `perfab_page_changed( int $post_id )`: fired when the plugin changes what a page prints. Clear your own cache for that page here.
* `perfab_test_finished( int $test_id, string $status, string $result )`: fired when a test ends.
* `perfab_loaded()`: fired once the plugin has booted.

WP-CLI commands (`wp performant-ab`):

* `list [--status=<status>] [--format=<table|json|csv>]`: list the tests.
* `get <id> [--format=<table|json>]`: show one test, its counts and its result.
* `start <id>`, `end <id>`, `show <id> <a|b>`, `reset <id>`, `delete <id> --yes`: change a test.
* `check`: run the check that starts and stops tests, now.

Exit codes: 0 when the command did what it was asked. 1 when the plugin refused it for the test's state, or failed (a database error, `delete` without `--yes`, or `check` while a check is already running). 2 for a value the plugin refuses (a test id that does not exist, an unknown `--status` or `--format`, or a version other than `a` or `b`).

== Changelog ==

= 0.1.0 =
* First release.
* Choose the share of page views that see B (10 to 90 percent).
* Scroll depth and time on the page as goals.
* Warnings on the plugin's screen when a page cache, a CDN or an optimisation plugin gets in the way.
* Copy diagnostics on the plugin's screen, and the same facts in Site Health → Info.
* WP-CLI commands (`wp performant-ab`) to list, show, start, end, reset and delete tests, and to run the check.
