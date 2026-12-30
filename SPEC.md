# SPEC: Performant AB Testing

<!-- This file moves to a public repo. Facts about other plugins only: nothing about the companies behind them, and nothing about our plans. -->

| Field | Value |
| --- | --- |
| Slug | `performant-ab-testing` (free on WordPress.org when checked 2026-12-06; recheck before submission) |
| Status | draft |
| Category | search-growth |
| Last updated | 2026-12-19 |
| Minimum versions | WordPress 6.8, PHP 8.0 (factory `research/PRODUCTION_PROFILE.md`) |
| Research | factory `research/performant-ab-testing.md` (figures of 2026-12-06), rechecked in §4 and §16 |
| Taste and defaults | factory [`design-guidance.md`](https://github.com/Performant-Web/factory/blob/main/design-guidance.md) |
| Prefix | `perfab_` (options, hooks, tables) and `perfab-` (CSS classes, element ids); REST `performant-ab/v1`; namespace `Performant\AbTesting`; CLI `wp performant-ab` |

## 1. One-liner

A/B test a headline, button or section on cached pages. No flicker, no cookies, no account. A result only when the sample is big enough.

(136 characters.)

## 2. The problem and who has it

A site owner wants to know whether a different headline or button gets more clicks. The page is served from a page cache, so every visitor gets the same HTML, and a test that picks a version on the server shows one version to everybody. Tests that pick in the browser after the page has loaded make the page flicker. Most tools remember each visitor with a cookie, and most show a "winner" from the first day, long before the numbers mean anything.

| User | Job they hire it for | How they'll judge it |
| --- | --- | --- |
| Site owner or marketer | "Does headline B get more clicks than headline A?" | Two versions on the page in ten minutes; an honest answer when enough people have seen them |
| Agency or developer | Run a test on a client's cached landing page without breaking the cache, the page speed score or the cookie banner | The page stays cached and identical for everyone; nothing stored in the browser; no layout shift |
| Visitor | Read the page | Sees one version from the first paint; nothing about them is kept |

## 3. Evidence: the pains we fix

From 9 one- and two-star reviews of the category's top plugins, keyword-tagged (factory research, 2026-12-06), the review lists read on 2026-12-19 (titles only; the reviews' text was not opened), and the plugin pages read on the dates in §16. The category is small, so the evidence is thin: each row says what it rests on.

| # | Pain | Source links | Our answer |
| --- | --- | --- | --- |
| P1 | Tests and page caches don't mix: "Great plugin, only if you don't use caching plugins." One plugin's own FAQ says caching, script optimisation and CDN settings "may require adjustments"; another keeps its split address out of the cache and asks for a rule to be added for caches in front of WordPress | [review, 2024](https://wordpress.org/support/topic/great-plugin-38125/), [Nelio A/B Testing](https://wordpress.org/plugins/nelio-ab-testing/), [EasyTest](https://wordpress.org/plugins/convertpro/) | The tested page is the same bytes for every visitor and stays cached; the version is picked in the browser before anything is drawn (F3, F7, Must never 1 and 4) |
| P2 | It stops working and nobody is told: "Not working anymore", "Just can't see it", "Too slow ((((" (44% of the low-star reviews are crash or performance reports) | [review, 2023](https://wordpress.org/support/topic/not-working-anymore-249/), [review, 2020](https://wordpress.org/support/topic/just-cant-see-it/), [review](https://wordpress.org/support/topic/too-slow-6/) | Nothing fails silently (STANDARDS N10): a test whose versions are missing from the page, whose script is delayed, or that an old cached copy keeps running says so on our screen, with the fix (F7, F8) |
| P3 | The free version runs out: "Not a free plugin." (33% of the low-star reviews are about billing or licensing). One plugin's free tier is 500 tested page views a month, counted by its cloud service | [review, 2026](https://wordpress.org/support/topic/not-a-free-plugin-22/), [review](https://wordpress.org/support/topic/good-but-needs-serious-optimization-itself/), [Nelio A/B Testing](https://wordpress.org/plugins/nelio-ab-testing/) | Everything runs on the site: no account, no quota of page views, no service of ours (§7) |
| P4 | It doesn't work with the page builder: "Don't work with elementor wordpress plugin" (22% compatibility) | [review](https://wordpress.org/support/topic/dont-work-with-elementor-wordpress-plugin/) | A version is marked with a CSS class, which every builder can add, or with a block (F2); Elementor is in the nightly conflict run (§11) |
| P5 | A winner is called too early. The closest free plugin's page mentions no sample size or significance, and advises running a test "until the numbers stop jumping". Stopping at the first significant-looking result gave a 26.1% false-positive rate where 5% was intended, in the worked case of the article cited | [EasyTest](https://wordpress.org/plugins/convertpro/), [How Not To Run an A/B Test](https://www.evanmiller.org/how-not-to-run-an-ab-test.html) | The sample is planned before the test starts; a rate, a comparison or a winner is shown only for a test that reached it. A test that is still running, or was ended early, shows its counts and nothing computed from them (F5, F6, Must never 5) |
| P6 | Tests remember visitors. The plugins read keep a cookie (one for 30 days, with a row per visit under a random id), register cookies with a consent tool and wait for consent, or ship a consent banner of their own | [EasyTest](https://wordpress.org/plugins/convertpro/), [Nelio A/B Testing](https://wordpress.org/plugins/nelio-ab-testing/), [Sigmize](https://wordpress.org/plugins/sigmize/) | Nothing is stored in or read from the visitor's browser, and only totals are kept (Must never 2 and 3) |

## 4. Competitors and our angle

| Plugin | Active installs | Last updated | Rating | Does well | Falls short |
| --- | --- | --- | --- | --- | --- |
| [EasyTest – Simplify A/B Testing](https://wordpress.org/plugins/convertpro/) | 10,000+ | 2026-11-23 (API, 12-06); "2 weeks ago" on the page copy of 2026-12-04 | 5.0/5 (1 rating) | The closest product: runs on the site with no account and no visitor limit; page tests and element tests; element tests by CSS class in Elementor and the block editor; tested pages stay cached | Keeps a cookie for 30 days and a row per visit; its page mentions no sample size, significance or flicker; caches in front of WordPress need a rule added; requires WordPress 5.0 and PHP 7.0 |
| [Sigmize](https://wordpress.org/plugins/sigmize/) | 7,000+ on the page copy of 2026-12-11; 6,000+ in the API on 2026-12-06 | 2026-11-16 (API, 12-06); changelog entry of 2026-12-08 on the page | 3.7/5 (3: 2 five-star, 0, 0, 0, 1 one-star) | Tests, heatmaps, session replays and store revenue in one product; its page claims "anti-flicker technology" | Experiments "run through a secure SaaS backend" and need an account; its changelog mentions a plan's visitor limit; the page does not describe its statistics |
| [Nelio A/B Testing](https://wordpress.org/plugins/nelio-ab-testing/) | 4,000+ | "2 days ago" on the page copy of 2026-12-18; 2026-11-25 in the API on 12-06 | 4.8/5 (99: 92, 0, 2, 1, 4; 5% are 1–2★) | Well liked; tests pages, headlines, templates, menus, widgets and store products; heatmaps; confidence levels and an estimate of the page views needed | Relies on its cloud service; free up to 500 tested page views a month; its FAQ says full-page caching and combined or delayed JavaScript may need adjusting |
| [Split Test For Elementor](https://wordpress.org/plugins/split-test-for-elementor/) | 3,000+ | 2026-08-10 (API, 12-06); "4 months ago" on the page copy of 2026-12-15 | 4.4/5 (24: 20, 0, 1, 0, 3; 13% are 1–2★) | No outside service; data stays on the site; form, link and URL tracking | Elementor only; its changelog lists an automatic cache buster for paying users; tested up to WordPress 7.0.9 |

**Our angle in one sentence:** the A/B test that leaves a cached page alone: the same HTML for everyone, the version picked before the first paint, nothing stored in the browser, and no winner named before the planned sample.

It is narrower than the others on purpose. It tests parts of one page and counts what happens on that page. It does not test whole pages against each other, and it does not follow a visitor to another page.

**Parity with the closest competitor's free version** (EasyTest, page copy of 2026-12-04; the description, FAQ and changelog only, the plugin was not installed). Rows from the other three plugins follow, each named.

| Their free version | Ours | Where |
| --- | --- | --- |
| Element tests: one part of a page (headline, button, price, section), marked with a CSS class in Elementor, the block editor or any theme that takes a class | v0.1, and a block as well | F2 |
| Page tests: two separate pages behind a made-up test address | not doing: sending a visitor to another address happens either in the browser after the page has started to load, which is the flicker we rule out, or on the server, where a page cache never sees it | §7 |
| Elementor popups and saved templates not supported | not doing either: only what is in the tested page's own HTML | F2 |
| Two versions per test | v0.1 | F1 |
| Adjustable split (50/50, 70/30, any ratio) | later; v0.1 is 50/50, which the statistics assume | F3 |
| Random assignment | v0.1, for each page view | F3 |
| Returning visitors keep their version (a cookie, 30 days) | not doing: nothing is stored in the browser, so a visitor who comes back may see the other version | Must never 2 |
| Page goal: a visit to another page, such as a thank-you page | not doing: it needs the version remembered from one page to the next. v0.1 counts the click on the link or button that leads there, or the form being sent | F4 |
| Click goal: a click on a link or button, links to other sites included | v0.1 | F4 |
| Report: views, conversions and conversion rate per version, compared with the control | v0.1: views and conversions always; rates and the verdict only for a test that reached its planned sample and got a verdict. A test ended early shows its counts and no rate | F6 |
| Test reset | v0.1 | F6 |
| Tested pages stay cached; only the split address is kept out of the cache | v0.1: nothing is kept out of the cache, and there is no split address | F7 |
| Detects Cloudflare and host caches and shows a rule to add | v0.1 needs no rule, because the page is the same for everyone; it reports a cached copy that still runs an ended test | F7 |
| No visitor limit, no monthly cap, no account, data in the site's database | v0.1 | §7 |
| A tracking opt-out (in its changelog; not described) | not doing: no visitor is tracked, so there is nothing to opt out of | Must never 3 |
| An optional usage report, a deactivation form, a one-time "did it help" question | not doing (STANDARDS N1, N4) | — |
| Its own top-level admin menu | one submenu under Tools | F8 |
| *Nelio:* tests of whole pages, post headlines everywhere they appear, templates, menus, widgets, store products, CSS and JavaScript snippets, themes | not doing in v0.1; headlines later | §7 |
| *Nelio:* confidence levels; an estimate of the page views needed | v0.1: the planned sample before the test starts, and a verdict at the 5% significance level | F1, F6 |
| *Nelio:* applying the winner | v0.1: "Show B to everyone", one click, undone by one click; the page's content is never edited | F6 |
| *Nelio:* heatmaps, clickmaps, scrollmaps; *Sigmize:* session replays | not doing: they record what single visitors do | Must never 3 |
| *Nelio:* segments (device, referrer, location); tests with more than two versions | not doing in v0.1 | §7 |
| *Nelio:* test suggestions from an AI service; control by AI agents | not doing (STANDARDS N5) | — |
| *Nelio:* Google Analytics integration | not doing: nothing is sent to another service | Must never 6 |
| *Sigmize:* "anti-flicker technology" | v0.1 | Must never 1 |
| *Sigmize:* goals for scroll depth, time on page, form submissions, button clicks | v0.1: clicks and form submissions; scroll depth and time on page later | F4 |
| *Sigmize:* revenue per version for stores | not doing: an order is placed on another page | §7 |
| *Sigmize:* a consent banner, or a connection to a consent tool | not doing: v0.1 stores and reads nothing in the browser, so it has nothing to register with such a tool | §13 |
| *Split Test For Elementor:* form tracking, external link tracking | v0.1 | F4 |
| *Split Test For Elementor:* tracking by URL reached | not doing (the page-goal row above) | — |
| Adjustable split (50/50, 70/30, any ratio), the "later" row above | **v0.2**: any share of views for B from 10% to 90%, whole percents; the sample size and the uneven-traffic check follow the chosen share | F9 |
| *Sigmize:* goals for scroll depth and time on page, the "later" part of the row above | **v0.2**: a scroll goal (10 to 100 percent of the page) and a time goal (5 to 600 seconds on the page); nothing is stored in the browser | F10 |
| *Nelio:* post headlines everywhere they appear, the "later" part of the row above | not in v0.2: it needs a mark on pages that have no test, which Must never 7 forbids; the decision is Mike's | §7 |

## 5. Search keywords

| Field | Value |
| --- | --- |
| Head keyword phrase (in the name) | AB Testing |
| Tags (up to 5) | ab testing, split testing, a/b test, conversion rate, page cache |
| Other phrases for the readme | a/b testing without cookies; a/b test without flicker; a/b testing with page caching; split test a headline; a/b test sample size |

How these were chosen: three of the four plugins in §4 have "A/B Testing" or "Split Test" in their names; "without flicker" and "with page caching" are the two things this plugin is for. No tag names another product. Volumes were not measured (METHOD.md, known limits).

## 6. Must never

On top of STANDARDS §1. Checked against §4: rules 2 and 3 leave out two things the closest free plugin does, keeping a returning visitor on one version and counting a visit to another page. §2 and §7 say so plainly, and the readme does too.

1. **Flicker, or shift the layout.** The version is chosen by a script in the page's `<head>`, before the browser has parsed the `<body>`, so the first paint already shows it. When that script runs any later (an optimisation plugin delayed or moved it), it changes nothing: the visitor sees version A and the page view is left out of the test. On the lab page a running test adds no `layout-shift` entry (F3).
2. **Store or read anything in the visitor's browser.** No cookie, `localStorage`, `sessionStorage`, IndexedDB or Cache API entry is written or read, and no `Set-Cookie` header is sent by the page or by the count address. Nothing about the device is read to recognise it: the version comes from one call to `Math.random()` (F3, F4).
3. **Keep anything about a visitor.** A page view or a conversion adds 1 to a total and nothing else: no row per view, no IP address, user agent, referrer, identifier or time is stored or logged (F4).
4. **Make a cached page differ from visitor to visitor, or stop it being cached.** The HTML of a tested page is byte-for-byte the same for every logged-out request. The plugin sets no cookie, sends no cache header, defines no `DONOTCACHEPAGE` and calls no "don't cache" hook of any cache plugin (F7).
5. **Name a winner, or show a rate, before the planned sample.** While a test runs, and for good once it has ended early, the screen, the REST answers and WP-CLI give the counts and nothing computed from them: no rate, no difference, no comparison, and none of the words "winner", "better" or "leading" in any text of ours (text the owner typed, such as a test's name, is printed as typed). Rates appear only with one of the three verdicts of F6.
6. **Load anything from, or send anything to, another site.** The page gets one inline style and one inline script, no file. The only request the script makes is to the site's own count address. The server makes no outbound request at all (request-log test, STANDARDS N4).
7. **Do work on a page that has no test.** A page that no test is bound to gets +0 queries and no byte of ours (F2, §10).
8. **Show a search engine something other than what visitors get.** The HTML and the script never depend on who is asking. Google's guidance on testing says not to serve Googlebot different content; ours cannot, because nothing looks at the user agent to decide what is shown (F3).
9. **Edit the page.** The plugin never changes post content, builder data or another plugin's data, not even to keep the better version: it shows the chosen version and leaves the cleaning up to the owner (F6; STANDARDS N9).
10. **Do unbounded work** (STANDARDS N8). A count is one query. A test stops by itself at its planned sample or after 90 days. Both tables have row caps (§9).

## 7. Scope

| Capability | In v0.1 |
| --- | --- |
| A test of two versions (A, the original, and B) of any part of one page or post | yes; one running test per page; 100 tests kept |
| Marking the versions: a block, or CSS classes in any editor or builder | yes |
| The version picked in the browser for each page view, 50/50, before the first paint | yes |
| Goals on the tested page: a click on a link or button, a click on a link to a chosen address, a form being sent | yes |
| The planned sample worked out before the test starts; an automatic stop when it is reached | yes |
| The verdict: B better, A better, no difference found, too few conversions, or uneven traffic | yes |
| "Show A to everyone" or "Show B to everyone" after a test; reset; delete | yes |
| Warnings when a cache or an optimisation plugin gets in the way | yes |
| WP-CLI, Copy diagnostics, Site Health info | yes |

The plugin does the whole job of testing one change on one page, and all of it is free: no account, no card, no quota, nothing sent off the site.

Two limits follow from storing nothing in the browser, and the readme states both: a visitor who views the page twice is given a version afresh each time and may see both; and only what happens on the tested page can be counted.

**Not doing (v1), and why:**
- **Remembering a visitor's version** (a cookie or browser storage), and with it goals on another page: a thank-you page reached, a WooCommerce order, revenue (Must never 2).
- **Page against page (split URL) tests** (parity table).
- **Tests of post titles wherever they appear, templates, menus, widgets, themes, site-wide elements.** v0.1 binds a test to one page and prints nothing anywhere else.
- **More than two versions; uneven splits; more than one running test on a page; a share of traffic left out of the test.** Each adds statistics that v0.1 does not have.
- **Stopping early with a valid result** (sequential statistics); **confidence intervals; a minimum run of whole weeks.** v0.1 has one plain test at one planned sample.
- **Segments, heatmaps, session replays, scroll and time goals, analytics integrations** (parity table).
- **Waiting for a consent banner.** The script must run before the page is drawn, and a banner answers after. A site that must ask first cannot run a test for the page view on which it asks.
- **Filtering automated browsers beyond the user-agent words in F4.** Automated browsers that run scripts are counted in both versions alike.
- **Editing the page to keep the better version** (Must never 9).
- **Email when a test finishes.** The result is on our screen.

**Scope of v0.2** (the **later** list of v0.1, written as features; every v0.1 row above is unchanged):

| Capability | In v0.2 |
| --- | --- |
| A share of views for B other than half (10% to 90%), with the sample size and the uneven-traffic check worked out for that share | **v0.2**, yes (F9) |
| Goals for how far the visitor scrolled and how long the page was in view | **v0.2**, yes (F10) |
| Post headlines tested wherever they appear | **v0.2**, no: the headline appears on pages that have no test (Must never 7); see the PR's "Decisions for Mike" |

Everything else in the "Not doing (v1)" list stays out in v0.2: it is not marked later. The limits of §7 above hold for v0.2 as well: nothing is stored in the browser, and only the tested page is counted.

## 8. User flows and acceptance criteria

Each flow says where its code lives (namespace `Performant\AbTesting`, under `src/`; scripts under `assets/`), what starts it, its empty and error states, and what it leaves out. Capability for the screen and every route except the two named in §9: `manage_options` (filter `perfab_capability`). v0.1 is done when every box is ticked.

**Build order.** Milestone 1: `Lifecycle`, the two tables, `Tests`, `Pages`, `Stats::planned`, the list and the editor of `Admin\Screen`, `Rest` (create and edit), the A/B lab (§12): F1. Milestone 2: `Front\Head`, the inline script, `Count\Route`, `Counts`, class marking: F2 (classes), F3, F4. Milestone 3: `Transitions`, `Jobs`, `Purge`, the rest of `Stats`, `Verdict`, the remaining routes of `Rest`, `Status` and the status header: F5, F6, F7, F8. Milestone 4: the block (`Front\Block`, `assets/src/block.js`): the rest of F2. Milestone 5: WP-CLI, Copy diagnostics, the multisite suite, the nightly conflict run with LiteSpeed Cache, WP Super Cache, Elementor and Contact Form 7. Milestone 2's tests need a running test before `Transitions` exists: its fixture sets `status` to `running` through `Tests`. Open questions 1 to 3 touch milestones 3 and 5 only; question 4 touches milestone 2; question 5 milestone 5.

**Words used below.**
- A *test* is a row of the tests table. It has two *versions*: A, the original, and B.
- *The tested page* is the test's page or post, viewed at its own address (`is_singular()` and the queried object is that post). A page is *bound* when at least one test, in any status, names it.
- An element is *marked* for a version when it is inside the `<body>` and has the class `perfab-<id>-a` or `perfab-<id>-b`, `<id>` being the test's number. The script finds marked elements only with `document.body.querySelectorAll( '.perfab-<id>-a' )` (and `-b`), which searches inside the `<body>` and so can never return `<html>` or the `<body>` itself. *The goal area* is the element or elements of the version shown, plus any element with the class `perfab-goal-<id>`.
- *The page-level class* is `perfab-show-<id>-b`: the script puts it on `<html>` when B is drawn (F3). It has a different name from the marks on purpose: `<html>` is never marked, so it never counts as a B element, never makes the `missing` check pass, and never puts the whole page in the goal area. Nothing else of ours goes on `<html>`.
- A *page view* is one load of the tested page in a browser. A *draw* is one call to `Math.random()`. A *counted view* is a page view that sent a `view` and was stored. A *conversion* is the first goal event in a counted view.
- *The planned sample* is the number of counted views each version needs (F1). *The map* is the autoloaded option `perfab_pages` (§9).
- *Staff* are logged-in users who may edit the tested page (`edit_post`).
- *Shown* is the version every visitor gets while the test is not running: A unless the owner chose B (F6).

**Statuses.** Stored in the test's `status`; the letter is what the map holds.

| Slug | Letter | Label | Applies when | The tested page shows | Counted | Our screen shows |
| --- | --- | --- | --- | --- | --- | --- |
| `draft` | d | Draft | created, or reset | A | no | the settings |
| `running` | r | Running | the owner pressed Start | A or B, by a draw | yes | counts and progress; never a rate |
| `complete` | c | Complete | both versions reached the planned sample | the shown version | no | counts and the result; rates only with a verdict (F6) |
| `stopped` | s | Stopped early | the owner pressed End, or the page stopped being published | the shown version | no | counts and the "ended before" text; never a rate |
| `expired` | x | Ran out of time | 90 days passed before the planned sample | the shown version | no | counts and the "ran out of time" text; never a rate |

**F1 Creating a test.** Code: `Tests` (the table, validation, the map), `Pages` (address to post), `Stats::planned`, the list and the editor of `Admin\Screen`, `Rest`. Started by "Add test" on our screen. Fields:

| Field | Stored as | Rules | Error text |
| --- | --- | --- | --- |
| Name | `name` | 1 to 100 characters after trimming | "Enter a name." |
| Page address | `post_id` | `Pages` resolves it with `url_to_postid()`; the site's home address resolves to the static front page when one is set. The post must be published and of a viewable post type (`is_post_type_viewable()`) | "No published page or post was found at that address." |
| Page address, second rule | `post_id` | The post must not be the posts page (`page_for_posts`) or WooCommerce's shop page (`wc_get_page_id( 'shop' )`, when that function exists): they show a list, never the page itself, so a test there would never print or count | "That address shows a list of posts or products, which can't be tested. Choose a single page or post." |
| Goal | `goal` | `click`, `link` or `form` (F4) | — |
| Link address (only for `link`) | `goal_target` | 1 to 200 characters after trimming, starting with `/` or `https://` or `http://`; stored as typed after trimming and no other change, and escaped wherever it is printed | "Enter the address the link goes to, starting with / or https://." |
| Conversion rate now, in percent | `baseline`, in tenths of a percent | 0.1 to 90, one decimal place | "Enter a conversion rate between 0.1 and 90." |
| Smallest lift worth finding, in percent | `lift` | a whole number, 1 to 500 | "Enter a lift between 1 and 500." |

The form explains the two numbers in plain words: "Of 100 people who see this page now, how many do what you want?" and "How much better must B be before you would switch? 20 means a fifth better." With `p1` the rate as a fraction and `p2 = p1 × (1 + lift ÷ 100)`, `p2` must be below 1, otherwise: "That lift would take the rate to 100% or more. Lower the rate or the lift."

`Stats::planned` gives the planned sample per version with the usual formula for comparing two proportions at 5% significance, two-sided, and 80% power (§16):

`planned = ceil( 7.84 × ( p1 × (1 − p1) + p2 × (1 − p2) ) ÷ (p2 − p1)² )`, where 7.84 is (1.96 + 0.84)². The raw value is rounded to 6 decimal places before `ceil`, and the result is never below 100.

Saving stores the test as `draft` with its `planned`, and the editor then shows: the planned sample ("Each version needs 2,501 page views"), the three class names to copy (`perfab-<id>-a`, `perfab-<id>-b`, `perfab-goal-<id>`), how to mark the versions (F2), "Preview A" and "Preview B" links (F3), and Start. Only a draft can be edited. Creating a test calls `Purge` for its page (F7), because the page starts printing our style; an edit that changes the page calls it for the old page and the new one; any other edit calls none. At 100 tests "Add test" is replaced by "100 tests is the limit. Delete a test you no longer need." with the fix (the `perfab_max_tests` filter).
- [ ] Given a rate of 10 and a lift of 25, when the test is saved, then `baseline` is 100, `lift` is 25 and `planned` is 2,501 (7.84 × (0.09 + 0.109375) ÷ 0.000625 = 2,500.96).
- [ ] Given a rate of 5 and a lift of 20, then `planned` is 8,146. Given 20 and 50, then 291. Given 40 and 100, then 100 (the raw value is 19.6).
- [ ] Given a rate of 60 and a lift of 70, then nothing is saved and the "100% or more" text is shown.
- [ ] Given the address of a draft post, or of another site, then nothing is saved and the "No published page" text is shown.
- [ ] Given the address of the page set as the posts page, or of WooCommerce's shop page, then nothing is saved and the "shows a list" text is shown. A page that another plugin shows as an archive and that these two rules miss is accepted; its test prints nothing, and after an hour the "no page view has been counted" line of F8 says so.
- [ ] Given a running test, when `PUT /tests/<id>` is sent, then the answer is 409 `perfab_not_draft` and nothing changes.
- [ ] Empty state (no tests): "No tests yet. Add a test, then mark the two versions on its page." with the Add test button.

**F2 Marking the two versions.** Code: `Front\Block` and `assets/src/block.js` (the block), `Front\Head` (what a bound page prints while no test runs). Two ways, which can be mixed on one page:

1. **Classes.** In any editor or builder, the owner gives the original element the class `perfab-<id>-a` and the other the class `perfab-<id>-b`. Several elements may carry the same class. Nothing is registered or saved by us.
2. **The block** `performant/ab-test`, with exactly two inner blocks `performant/ab-version` (labelled "A (original)" and "B" in the editor, both visible there, locked so that neither can be removed or a third added), each holding any blocks. Its one setting is the test, chosen from this page's tests (`GET /tests?post=<id>`, F8); a block with no test chosen says "Choose a test" in the editor. Saved markup: `<div class="wp-block-performant-ab-test">` holding `<div class="wp-block-performant-ab-version" data-perfab-version="a">…</div>` and `<div class="wp-block-performant-ab-version" data-perfab-version="b" hidden>…</div>`, so a site without the plugin shows A.

When the block is rendered on the tested page of its test, `Front\Block` adds `perfab-<id>-a` and `perfab-<id>-b` to the two wrappers and removes `hidden`; from there the block behaves exactly like class-marked elements. Anywhere else (a feed, an archive, a search result, the REST API's rendered content, a page the test is not bound to, a test that no longer exists) it outputs only the wrapper of the shown version, A when there is no test. In the editor, a block whose chosen test is not in this page's list says "This test was deleted or belongs to another page. Choose a test.": the editor cannot tell the two apart, and one text covers both.

On a bound page, for each of its tests that is not running, `Front\Head` prints one rule inside the style tag of F3 that hides the version that is not shown: `.perfab-<id>-b{display:none!important}`, or `-a` when B is shown. No script is printed for such a test.

Class-marked elements have two limits the editor states under the class names: where the page's content is shown away from its own address (an archive with full posts, a feed), both elements appear; and while the plugin is deactivated, both appear. The block has neither limit.
- [ ] Given a draft test 57 and a page with elements classed `perfab-57-a` and `perfab-57-b`, when the page is requested logged out, then the HTML has one `<style id="perfab-css">` with exactly `.perfab-57-b{display:none!important}`, no script of ours, the A element is displayed and the B element's computed `display` is `none`.
- [ ] Given the block for test 57 on its page, then both wrappers are in the HTML with their `perfab-57-` classes and without `hidden`. Given the same post in the main feed and in a category archive that shows full content, then only wrapper A's content is in the output.
- [ ] Given the plugin is deactivated, when the page with the block is requested, then wrapper B has `hidden` and is not displayed.
- [ ] Given a page that no test is bound to, then it has no markup, style or script of ours and +0 queries.
- [ ] Given a user who may edit the page but lacks `manage_options`, then the block's test list loads, and the Tests screen and every other route answer 403.

**F3 Showing a version without flicker.** Code: `Front\Head`, `assets/src/inline.js` (built to `assets/inline.min.js` and read from disk into the page). On `wp_head` at priority 1, `Front\Head` does nothing unless the request is a singular view whose post is in the map. It reads the map from `wp_load_alloptions()`, the autoloaded options WordPress has already loaded, so the read costs no query; when that array has no `perfab_pages` key (a site of a network where the plugin has not set up yet, §11), there is no map, nothing is printed and no query is run. For a bound page it prints, in this order:

```html
<style id="perfab-css" data-no-optimize="1">html:not(.perfab-show-57-b) .perfab-57-b,html.perfab-show-57-b .perfab-57-a{display:none!important}</style>
<script id="perfab-js" data-no-optimize="1" data-no-defer="1">(the inline script)perfab({"u":"/wp-json/performant-ab/v1/count","i":57,"g":"click","t":"","n":0});</script>
```

The style tag holds the rules of every test bound to the page (the rule above for the running one, the F2 rule for the others). The script tag is printed only when a test on the page is running, and then `Front\Head` reads that test's goal with one query. `u` is `rest_url( 'performant-ab/v1/count' )` without its scheme and host: the path and, on a site with plain permalinks, the query string (`/index.php?rest_route=/performant-ab/v1/count`). It is never a full address, so the request is same-origin on whichever host name served the page. `i` is the test, `g` and `t` its goal and link address, `n` is 1 for staff and 0 otherwise. The values are written with `wp_json_encode` and the flags that escape `<`, `>` and `&`.

The inline script, in order:
1. **Late.** If `document.body` already exists, the script was not run from the `<head>`: it adds no class (the style shows A), remembers `late`, and goes to step 4.
2. **Draw.** Otherwise one draw: below 0.5 is A, anything else is B.
3. **Show.** For B it adds the page-level class `perfab-show-<id>-b` to the `<html>` element (never `perfab-<id>-b`, which is a mark). For A it adds nothing. This is the last thing done before the `<body>` is parsed.
4. **Report** (F4): when the document has been parsed and the page is visible, it sends `late`, `missing` or `view`, once, and then listens for the goal. With `n` 1 it sends nothing.

With JavaScript off, the style alone shows A. A page restored from the browser's back/forward cache is the same page view: nothing is drawn or sent again.

**Preview** is for staff only and is decided on the server. When a staff member requests the tested page with `?perfab_preview=<id>.a` or `<id>.b`, `Front\Head` prints for that test, whatever its status, the one rule that hides the other version, and no script for it. For anyone else the parameter changes nothing, so the logged-out HTML stays the same. The parameter is matched against `^\d+\.[ab]$` and never printed.
- [ ] Given a running test on the lab page and a draw of 0.7, then a `MutationObserver` installed before the page's own scripts sees the class `perfab-show-57-b` on `<html>` (and never `perfab-57-b` there) before any element of the `<body>` is added, and each marked element's computed `display` from the moment it is added: `none` for A, not `none` for B.
- [ ] Given a draw of 0.2, then no class is added and A is displayed, B not.
- [ ] Given the lab page (version B is three lines taller than A) loaded 20 times in Chromium with draws from the fixed list, then a `PerformanceObserver` for `layout-shift` with `buffered: true` reports no entry in any load, the same as with the plugin inactive.
- [ ] Given JavaScript is off, then A is displayed, B is not, and no request is made to the count address.
- [ ] Given the lab's "delay" switch, which moves our script tag to the end of the `<body>`, then A is displayed, `<html>` gets no class, exactly one request is sent with `late`, and no `view`.
- [ ] Given a logged-in editor of the page and `?perfab_preview=57.b`, for a draft test and for a running one, then the style is exactly `.perfab-57-a{display:none!important}`, there is no script, and B is displayed. Given the same address logged out, then the body is byte-for-byte the body of the page without the parameter.
- [ ] Given a logged-in editor of the page and a running test, with no preview parameter, then a version is shown by the draw and no request is sent.
- [ ] Given two logged-out requests for the tested page, one with the user agent of Chrome and one with `Googlebot/2.1`, then the two bodies are byte-for-byte equal and neither response has a `Set-Cookie` header.

**F4 Counting views and conversions.** Code: the inline script (the sender), `Count\Route` (the receiver), `Counts` (the only class that touches the counts table).

*The sender.* Every message is `navigator.sendBeacon( u, <JSON string> )`, which the browser sends as a POST with a `text/plain` body. If `sendBeacon` is missing, nothing is sent. When the document has been parsed (`DOMContentLoaded`, or at once if it already has) and the page is visible (`document.visibilityState` is `visible`; otherwise at the first `visibilitychange` that makes it so, which also covers a prerendered page and a background tab), the script sends exactly one of these, the first that applies:

| Message | Sent when | Body |
| --- | --- | --- |
| `late` | step 1 of F3 applied | `{"t":57,"e":"late"}` |
| `missing` | the page has no element marked for A, or none marked for B | `{"t":57,"e":"missing"}` |
| `view` | otherwise | `{"t":57,"e":"view","v":"b"}` |

After a `view`, and only then, it listens on `document` for the goal and sends `{"t":57,"e":"conv","v":"b"}` at the first event that matches, once per page view:

| Goal | Event | Matches when |
| --- | --- | --- |
| `click` | `click` | the clicked element, or an ancestor, is a link, a `button`, an `input` of type `submit` or `button`, or has `role="button"`, and lies inside the goal area |
| `link` | `click` | the clicked element, or an ancestor, is a link anywhere on the page whose address matches the link address: for one starting with `/`, the link is on the page's own host and its path starts with it; otherwise the link's full address starts with it |
| `form` | `submit`, and `wpcf7mailsent` | a `submit` event of a form inside the goal area, unless the form is inside an element with the class `wpcf7`; or Contact Form 7's `wpcf7mailsent` event from an element inside the goal area (that plugin's "mail sent" event, so a rejected form is not counted) |

"Inside the goal area" is tested with `element.closest( '.perfab-<id>-<shown letter>, .perfab-goal-<id>' )`. `<html>` never carries either class (it gets only the page-level class), so the test can't match the whole page.

A plain form counts when the browser fires `submit`, whether or not the server then accepts it; the editor says so beside the goal.

*The receiver.* `POST /performant-ab/v1/count` is public: no login and no nonce, because the page is cached and the visitor is anonymous. It is the one route not registered through CORE C4 (which makes a capability and a nonce mandatory): `Count\Route` calls `register_rest_route()` itself, with `permission_callback` set to its own named method `Count\Route::allow_anonymous()`, which returns true and carries a comment pointing to §13 (never `__return_true`, STANDARDS §3.1). The route is listed as the one declared exception in the org suite's "anonymous requests change nothing" check (§13). It reads the raw body and answers **204 with an empty body whatever happens**. In order, and the first failure ends the request with nothing stored:
1. The body is at most 200 bytes and is JSON with an integer `t`, an `e` that is one of the four messages, and for `view` and `conv` a `v` of `a` or `b`.
2. A `Sec-Fetch-Site` header, when the browser sent one, is `same-origin`.
3. The `User-Agent` header does not contain `bot`, `crawl`, `spider` or `headless`, in any letter case.
4. The map has test `t`. With status `running`, `Counts` adds 1 to the metric: `view_a`, `view_b`, `conv_a`, `conv_b`, `late` or `missing`. With `complete`, `stopped` or `expired`, a `view`, `late` or `missing` adds 1 to `stale` (a cached copy of the page is still running the test) and a `conv` is dropped. With `draft`, or no such test, nothing.

The whole request reads the map as F3 does (from `wp_load_alloptions()`, no query; no map means nothing is stored) and runs one statement: `INSERT … (test_id, metric, n) VALUES (…, 1) ON DUPLICATE KEY UPDATE n = n + 1`. A metric's row is therefore created by its first count; Start creates none. It reads no cookie, sets none, and neither stores nor logs the address, the user agent, the referrer or the time. `n` stops at 4,294,967,295.
- [ ] Given a running test and a page view with a draw of 0.7, then exactly one POST is sent, with `{"t":57,"e":"view","v":"b"}`, the answer is 204 with no body and no `Set-Cookie`, and `view_b` is 1.
- [ ] Given the page is opened in a background tab, then no request is sent until the tab is shown, and then exactly one.
- [ ] Given goal `click` and version B shown, when a link inside the B element is clicked twice, then exactly one `conv` is sent and `conv_b` is 1. When a link outside the goal area is clicked, none is sent. When a button inside an element classed `perfab-goal-57` is clicked, one is sent.
- [ ] Given goal `link` with `/signup/`, when a link to `/signup/team/` is clicked, then one `conv` is sent; a link to `/about/`, none; a link to `https://example.org/signup/` on another host, none.
- [ ] Given goal `form` and a plain form inside the goal area, when it is submitted, then one `conv` is sent. Given a Contact Form 7 form there (nightly conflict run), when it is submitted with an empty required field, then none is sent, and when its mail is sent, one is.
- [ ] Given a page where only `perfab-57-a` is marked, with a draw of 0.2 (A), then one `missing` is sent, no `view`, and a click sends nothing.
- [ ] Given the same page with a draw of 0.7 (B), so `<html>` carries `perfab-show-57-b` and no element in the `<body>` is marked for B, then exactly one `missing` is sent, no `view`, `missing` is 1 and `view_b` is 0, and a click on any link sends nothing.
- [ ] Given goal `click`, a draw of 0.7 (B) and a page with a B element and a link outside both the B element and any `perfab-goal-57` element, when that link is clicked, then no `conv` is sent and `conv_b` stays 0 (the page-level class on `<html>` does not make the whole page the goal area); when a link inside the B element is then clicked, exactly one is sent.
- [ ] Given each of these requests to the count address: a body that isn't JSON, a body of 201 bytes, `{"t":57,"e":"view"}` without `v`, test 999 that doesn't exist, a draft test, `Sec-Fetch-Site: cross-site`, the user agent `Googlebot/2.1`, the user agent `HeadlessChrome`; then each answers 204 and no row changes.
- [ ] Given a test that is `complete`, when a `view` arrives, then `stale` is 1 and `view_a` and `view_b` are unchanged; when a `conv` arrives, nothing changes.
- [ ] Given 3 counted views and 1 conversion, then our two tables, the options table's rows with our prefix and the event log differ from before only by rows added to the counts table or their `n`, and each count request ran exactly 1 query of ours.
- [ ] Given 200 page views with clicks, then `document.cookie` holds nothing added, and `localStorage`, `sessionStorage`, `indexedDB.databases()` and `caches.keys()` are empty (Must never 2).

**F5 Starting, ending and the automatic stop.** Code: `Transitions` (every change of status or shown version, and what follows it), `Jobs` (`CheckJob` on CORE C5), `Purge`, `Clock` (the time, so tests can set it). Every transition does the same four things in this order: write the test's row; rebuild the map; call `Purge` for the test's page (F7); write one event-log entry (the test's number, the old and new status, that its page was purged, no visitor data).

The write is conditional: `UPDATE … WHERE id = <id> AND status = '<From>'`. If it changes no row, another transition got there first (for example the owner's End and the automatic stop at the same moment): the losing transition does none of the other three steps and fires nothing. An owner's action that loses answers 409 with the code of its From status (`perfab_not_running` for End, `perfab_not_draft` for Start), as if the test had already been in its new status.

| Action | From | To | Also |
| --- | --- | --- | --- |
| Start (owner) | `draft` | `running` | `started` is set; refused with 409 `perfab_page_busy` ("Another test is running on this page. End it first.") when the page has a running test, and 409 `perfab_page_gone` ("The page is no longer published.") when it isn't published |
| End (owner) | `running` | `stopped` | `ended` is set; `result` becomes `early` |
| Reached (automatic) | `running` | `complete` | when `view_a` and `view_b` are both at or above `planned`; `ended` is set; `result` is stored (F6) |
| Out of time (automatic) | `running` | `expired` | when 90 days have passed since `started` (filter `perfab_max_days`, 7 to 365); `ended` is set; `result` becomes `early` |
| Page gone (automatic) | `running` | `stopped` | when the page is no longer published; `ended` is set; `result` becomes `early` |

Whenever a test leaves `running`, by any of the four rows, `Transitions` fires `perfab_test_finished` once, after the four steps, with the test's number, its new status and its stored result. Because only the transition whose write changed the row goes on, it fires once even when two transitions race.

*The event log* gets exactly one entry per transition and per action of F6 (Show, Reset, Delete), naming the purge it ran; one `purge` entry when a test is created or an edit changes its page; and one entry when a check fails. `Purge` itself writes none.

The three automatic rows are *the check*: for every running test, in the order of the table, the first row that applies. `CheckJob` runs the check every 15 minutes. It is scheduled when a test starts and unscheduled when the last running test leaves `running`, so a site with no running test has no job of ours. The check also runs when our screen is opened and from `wp performant-ab check`. It reads the running tests, all their counts and their pages' statuses in three queries and has nothing to cancel. Every caller (`CheckJob`, opening our screen, `wp performant-ab check`) takes CORE C5's lock first; when the lock is held, that call skips the check: the screen shows what the table holds, and `wp performant-ab check` prints "A check is already running. Try again in a minute." and exits 1. A check that hits a database error stops there: transitions it has already written stay, it changes no other test, and it stores the error and its time in `perfab_state` and writes one event-log entry; the next check that finishes without an error clears the stored error (F8). Because the check is periodic, a test may collect a few views beyond its planned sample; they are counted and used.

After Start the screen says: "Running. Open the page in a private window to see it. The first views appear here within a minute."
- [ ] Given a draft test whose page is published, when Start is pressed, then `status` is `running`, `started` is the clock's time, the map holds `<post>:<id>:ra`, `Purge` ran once for the page, and `CheckJob` is scheduled.
- [ ] Given a running test on a page, when Start is pressed for a second test on that page, then the answer is 409 `perfab_page_busy` and nothing changes.
- [ ] Given `planned` 2,501, `view_a` 2,501 and `view_b` 2,499, when the check runs, then the test is still `running`. Given `view_b` 2,501 as well, then it is `complete`, `ended` is set, `result` is stored, the tested page's HTML has no script of ours and hides B, and `Purge` ran once.
- [ ] Given a running test started 90 days and 1 minute ago by the test clock with 900 views per version of 8,146, when the check runs, then it is `expired` with `result` `early`.
- [ ] Given a running test whose page is moved to the trash, when the check runs, then it is `stopped` with `result` `early`, `ended` is set, and `perfab_test_finished` fired once with `stopped` and `early`.
- [ ] Given the last running test ends, then no `CheckJob` is scheduled. Given no test has ever run, then none is scheduled.
- [ ] Given a running test that the lab moves to `complete` between End's read and End's write, when End is pressed, then the answer is 409 `perfab_not_running`, `status` stays `complete`, `perfab_test_finished` fired exactly once (for `complete`), and the event log has exactly one entry for that change.
- [ ] Given C5's lock is held, when our screen is opened, then the check's three reads are not run and the screen shows the table as it is; when `wp performant-ab check` runs, then it prints "A check is already running. Try again in a minute." and exits 1.
- [ ] Given the lab makes the counts read fail, when the check runs, then no test changes, `perfab_state` holds the error, and the event log has one entry for it; when the next check runs without the failure, then the stored error is empty.

**F6 The result.** Code: `Stats` (pure functions), `Verdict` (the texts), `Transitions`. With `nA`, `nB` the counted views and `xA`, `xB` the conversions (a conversion count above its view count is read as the view count), `Stats::result` gives the stored `result`, the first matching line:

| Slug | Applies when | Text shown |
| --- | --- | --- |
| `early` | the test is `stopped` or `expired` | "Ended before the planned sample (A: 1,240 views, B: 1,198, of 2,501 each). No result is given, because stopping early finds differences that are not there." For `expired` the first sentence is "Ran out of time before the planned sample (…)." |
| `srm` | `(nA − nB)² ÷ (nA + nB)` is above 10.828 | "The two versions did not get equal traffic (A: 2,800 views, B: 2,501). A cache or an optimisation plugin is treating them differently, so no result is given." |
| `too_few` | any of `xA`, `nA − xA`, `xB`, `nB − xB` is below 5 | "Too few conversions to judge (A: 3, B: 4). Each version needs at least 5 conversions and 5 views without one." |
| `b_better` | `z` is above 1.96 | "B converted better than A: 12.5% against 10.0%. If the two were really equal, a gap this size would turn up less than 1 time in 20." |
| `a_better` | `z` is below −1.96 | "A, the original, converted better than B: 12.5% against 10.0%. …" (the same second sentence) |
| `no_difference` | otherwise | "No difference was found: A 10.0%, B 10.8%. This test was sized to find a lift of 25% or more. A smaller difference may exist." |

The last three lines are the *verdicts*. **Rates are shown only with a verdict.** A test whose result is `early`, `srm` or `too_few` shows its counts and its text, and never a rate, a difference or a comparison, however long ago it ended: a rate beside "no result is given" would be read as the result.

`z = (pB − pA) ÷ sqrt( p × (1 − p) × (1 ÷ nA + 1 ÷ nB) )`, with `pA = xA ÷ nA`, `pB = xB ÷ nB` and `p = (xA + xB) ÷ (nA + nB)`: the two-proportion test at the 5% level, two-sided (§16). 10.828 is the chi-square value for 1 degree of freedom at 0.001: with a 50/50 split, views that uneven mean something is wrong with the test, not with the versions. Rates are shown with one decimal place. A draft or running test has an empty `result`. The automatic stop decides `result` from the counts the check read; the text is built from the counts table whenever it is shown. A few views can arrive between the check's read and the map's rebuild, so the numbers in the text may differ from those in the last place; that is accepted, and `result` is not decided again.

A test's page on our screen shows, inside the screen's own container (`<div class="wrap perfab">`):
- its settings, the two numbers of F1 written without a percent sign ("Conversion rate now, in percent: 10");
- for each version the views and conversions as whole numbers, and the progress ("A 1,240 · B 1,198 of 2,501");
- while running: *the estimate*, "At this pace, about 11 more days", which is `ceil( (planned − m) ÷ (m ÷ days) )`, `m` being the smaller of the two view counts and `days` the time since `started` as a fraction (seconds ÷ 86,400). There is an estimate only when `days` is 1 or more and `m` is above 0. Before a day has passed nothing is shown in its place; after a day with `m` 0 the line reads "No page view has been counted yet.";
- once the test has left `running`: the result's text, and with a verdict the two rates inside that text.

For a test that is running, or whose result is `early`, `srm` or `too_few`, the text of that container, the answer of `GET /tests/<id>` and WP-CLI's output hold no `%`, no rate, no difference, and none of the words "winner", "better" or "leading" in any text of ours. Text the owner typed (test names, page titles, link addresses) is printed as typed and is not part of this rule, so the tests of Must never 5 use names, titles and addresses that contain neither (Must never 5).

After a test (`complete`, `stopped` or `expired`):
- **Show A to everyone / Show B to everyone** sets `shown`. The tested page then hides the other version with the one style rule of F2: no script, no count. It is undone by pressing the other button. The screen adds: "When you have decided, delete the version you don't want from the page, then delete this test."
- **Reset** deletes the test's counts and returns it to `draft` with an empty `result`, `shown` A and no `started` or `ended`; the page keeps its marks.
- **Delete** removes the test and its counts and unbinds the page. It asks first: "Delete this test? If the page still has class-marked versions, both will show. Blocks fall back to version A." A running test can't be reset, deleted or shown: 409 `perfab_running` ("End the test first.").
- [ ] Given a complete test with `nA` 2,501, `xA` 250, `nB` 2,501, `xB` 313, then `z` is 2.818, `result` is `b_better` and the text reads "B converted better than A: 12.5% against 10.0%."
- [ ] Given `xB` 270 instead, then `z` is 0.927, `result` is `no_difference` and the text has "A 10.0%, B 10.8%" and "a lift of 25% or more". Given `xA` 313 and `xB` 250, then `a_better`.
- [ ] Given `nA` 2,800 and `nB` 2,501, then the value is 16.865 and `result` is `srm`, whatever the conversions. Given `nA` 2,700 and `nB` 2,501 (7.614), then it is not `srm`.
- [ ] Given `nA` 2,501, `xA` 3, `nB` 2,501, `xB` 40, then `too_few`. Given `nA` 2,800, `nB` 2,501 and `xA` 3, then `srm` (the earlier line).
- [ ] Given a running test with `nA` 1,240, `xA` 130, `nB` 1,198, `xB` 150, started exactly 10 days ago, then the screen shows those four numbers, "A 1,240 · B 1,198 of 2,501" and "about 11 more days" (the smaller count is 1,198: ceil(1,303 ÷ 119.8) = 11), and the text of the screen's container, `GET /tests/<id>` and `wp performant-ab get <id>` contain no `%`, and none of "winner", "better", "leading".
- [ ] Given that test, when End is pressed, then `result` is `early`, the text has "A: 1,240 views, B: 1,198, of 2,501 each", the four counts are still shown, and the same three outputs still contain no `%`, no "10.5", no "12.5" and none of the three words; the list's row shows "Ended before the planned sample" and no rate.
- [ ] Given a complete test whose result is `srm` or `too_few`, then the same three outputs contain no `%`. Given one whose result is `b_better`, then the container's text has "12.5% against 10.0%".
- [ ] Given a running test started 12 hours ago, then no estimate line is shown. Given one started 2 days ago with `view_a` 40 and `view_b` 0, then the line reads "No page view has been counted yet."
- [ ] Given a complete test, when "Show B to everyone" is pressed, then the map holds `…:cb`, the tested page's style is exactly `.perfab-57-a{display:none!important}`, there is no script, `Purge` ran once, and the post's content in the database is unchanged.
- [ ] Given Reset on a complete test, then no count row of the test remains, `status` is `draft`, `result` is empty and the settings can be edited.

**F7 Page caches and script optimisers.** Code: `Front\Head`, `Purge`, `Count\Route`, `Status`. What "cache-safe" means here, each line with its test:

1. **Nothing varies.** Must never 4. A page cache may store the tested page as it stores any page, and each visitor's version is picked from that one stored copy.
2. **The count is not cacheable.** It is a POST, which page caches do not store, and its answer is 204 with no body.
3. **A change of what the page prints clears that page.** Creating a test, an edit that changes its page (F1), every transition (F5) and every action of F6 call `Purge::page( $post_id )`, which does, in order: WordPress's `clean_post_cache( $post_id )`; `do_action( 'litespeed_purge_post', $post_id )` (LiteSpeed Cache's documented hook, safe to fire when that plugin is absent); `wp_cache_post_change( $post_id )` when that function exists (WP Super Cache's documented function); and our own `do_action( 'perfab_page_changed', $post_id )` for any other cache. These are other plugins' documented APIs, called because the owner started or ended a test (STANDARDS N9).
4. **A cache we cannot clear is reported.** A CDN or a host's cache may keep serving a copy that still runs an ended test. Its page views arrive at the count address and are stored as `stale` (F4); the status header then says so (F8). "Check again", a button inside that line, sets `stale` back to 0 for every test the line covers.
5. **A cache that still holds the page from before the test started** serves a copy without our script: visitors see A and nothing is counted. After an hour with no count the status header says so (F8).
6. **A script optimiser must leave the inline script where it is.** The script and style tags carry `data-no-optimize="1"`, and the script `data-no-defer="1"` (both attributes are read by LiteSpeed Cache 7.9.5, §15.1). When it prints them, `Front\Head` also adds the string `perfab-js` to LiteSpeed Cache's three documented exclusion filters (`litespeed_optimize_js_excludes`, `litespeed_optm_js_defer_exc`, `litespeed_optm_gm_js_exc`); LiteSpeed matches them against an inline script's content, so the script's code contains `perfab-js` (§15.1). If an optimiser moves or delays the script all the same, Must never 1 holds: the page view shows A, is counted as `late`, and the status header names the fix (F8).

LiteSpeed Cache's page cache itself needs a LiteSpeed web server (its plugin page says so), which the test stack does not have. So its cache is covered by lines 1 to 3 as tests, by its optimisation features, which run on any server, in the nightly conflict run, and by the release checklist on a LiteSpeed host (QUALITY.md §7). WP Super Cache's file cache runs on any server and is tested for real, nightly.
- [ ] Given a running test, when the tested page is requested twice logged out, then the two bodies are byte-for-byte equal, and the responses carry no `Set-Cookie`, no `Cache-Control`, `Pragma` or `Expires` header added by us, and no `X-LiteSpeed-Cache-Control` header of ours; `DONOTCACHEPAGE` is not defined.
- [ ] Given the lab's replay cache (it stores the first logged-out response of a page and replays those bytes), a running test and 200 page views of the replayed copy with draws from the fixed list (100 below 0.5, 100 at or above), then 100 views show A and 100 show B, `view_a` is 100 and `view_b` is 100.
- [ ] Given a test being created, Start, End, the automatic stop, Show B, Reset and Delete, then each calls `clean_post_cache`, fires `litespeed_purge_post` and `perfab_page_changed` exactly once with the page's id, and calls `wp_cache_post_change` once when the lab defines it. Given a draft moved from page 42 to page 108, then each of the four is called once for 42 and once for 108, and the map holds `108:<id>:da` and no entry for 42. Given a draft whose name alone is edited, then none is called.
- [ ] Given WP Super Cache with caching on (nightly), a tested page served from its cache (its "Cached page generated by WP-Super-Cache" comment is in the HTML) and 20 page views, then both versions are shown according to the draws and 20 views are counted; when the test is ended, the next request for the page is not the old copy.
- [ ] Given LiteSpeed Cache active (nightly) with JS Minify, JS Combine, JS Combine External and Inline, CSS Minify, CSS Combine and CSS Combine External and Inline on, and Load JS Deferred set first to Deferred and then to Delayed, then in 20 page views of each setting our script tag is still in the `<head>` before any other script, `late` stays 0, and the F3 `MutationObserver` criterion holds.
- [ ] Given a complete test and 3 `view` messages from a replayed old copy, then `stale` is 3 and the status header shows the stale line; after "Check again" it is 0 and the line is gone. Given tests 3 and 7 both with `stale` above 0, then one press sets both to 0.

**F8 Screen, status, WP-CLI.** Code: `Admin\Screen` (CORE C3) with `assets/admin.js`, `Rest`, `Status`, `Cli`. Tools → A/B Tests, one screen, rendered by the server. Its buttons send to the REST routes of §9 from `assets/admin.js`, which is loaded only on this screen; after each action the screen reloads.

- **Status header** (`Status`), the first matching line. A line about a test names the test with the lowest number that matches and adds "(and 2 more)" when others match the same line.

| Colour | Condition | Text | Cleared when |
| --- | --- | --- | --- |
| red | a table could not be created | "The plugin's tables could not be created: <database error>" | creation succeeds (tried on each visit) |
| red | the last check stored an error in `perfab_state` (F5) | "The automatic check failed: <database error>. Tests may not stop on time until it works. It is tried again every 15 minutes and each time this screen opens; if this line stays, ask your host about the error." | a check finishes without an error |
| red | a running test has `missing` of 5 or more and no counted view | "The two versions of "<name>" were not found on <page>. Add the A/B Test block there, or the classes perfab-<id>-a and perfab-<id>-b." | a view is counted, or the test leaves `running` |
| amber | a running test has `late` of 20 or more, and `late` is more than 5% of `view_a + view_b + late` | "<n> page views of "<name>" were left out, because the test's script ran too late. An optimisation plugin is delaying or combining it. Exclude the inline script with the id perfab-js from JavaScript delay, defer and combine." | the test leaves `running` or is reset |
| amber | a running test started an hour or more ago and has no count of any kind | "No page view of "<name>" has been counted since it started. Open the page in a private window and look for perfab-js in its source. If it isn't there, clear your page cache." | any count arrives |
| amber | a test that is not running has `stale` above 0 | "A cached copy of <page> is still running "<name>": <n> page views since it ended. Clear your page cache and CDN, then press Check again." | "Check again" is pressed: it calls `POST /tests/<id>/stale` for the named test and for each of the "more" |
| amber | a running test whose `view_a + view_b` is 100 or more fits the `srm` line of F6 | "The two versions of "<name>" are not getting equal traffic (A: <n>, B: <m>). A cache or an optimisation plugin is treating them differently." | it no longer fits, or the test leaves `running` |
| amber | a running test has an estimate (F6), and it is more than the days the test has left: 90, or the filtered maximum, minus `days`, rounded down. A test without an estimate never matches | "At this pace "<name>" needs about <n> more days, and tests stop after 90. End it and pick a bigger lift or a busier page." | the estimate fits, or the test leaves `running` |
| amber | 100 tests exist | "100 tests is the limit." + fix | a test is deleted |
| green | a test is running | "<n> tests running." | — |
| grey | otherwise | "No test is running." | — |

- **The list:** one row per test, newest first, 20 a page, with a status filter: name, page (its title, linked; "Page not found" when the post is gone), status label, progress ("A 1,240 · B 1,198 of 2,501"), and for a finished test the first sentence of its result's text (which holds rates only for a verdict). Row actions by status: draft: Edit, Preview A, Preview B, Start, Delete. Running: View, Preview A, Preview B, End. Otherwise: View, Show A to everyone or Show B to everyone, Reset, Delete. Empty state: F1. A status filter with no test: "No tests with this status."
- **Add or edit a test:** F1. **A test's page:** F6.
- **Foot of the screen:** "Before you deactivate or delete this plugin, remove class-marked versions from your pages: without the plugin both show. Blocks fall back to version A." (shown when any test exists); "Keep data when the plugin is deleted" (off); and Copy diagnostics (CORE C8), also in Site Health → Info: the number of tests by status; for each running test its number, planned sample and seven counts; whether LiteSpeed Cache or WP Super Cache is active; `CheckJob`'s last run and result. No page addresses, names or link addresses.

WP-CLI (a person at the shell counts as the owner):
- `wp performant-ab list [--status=<status>] [--format=<table|json|csv>]`; columns `id`, `name`, `post_id`, `status`, `shown`, `planned`, `views_a`, `views_b`, `conversions_a`, `conversions_b`, `result`.
- `wp performant-ab get <id> [--format=<table|json>]`: those fields and `late`, `missing`, `stale`, `started`, `ended`, and the result text for a finished test.
- `wp performant-ab start <id>`, `end <id>`, `show <id> <a|b>`, `reset <id>`, `delete <id> --yes`.
- `wp performant-ab check`: the check of F5, now.
- Exit codes: 0 when the command did what it was asked; 1 when the plugin refused it for the test's state or failed (a 409 of §9, a database error, `delete` without `--yes`, `check` while a check is already running); 2 for a value we check and refuse (an id that doesn't exist, an unknown `--status` or `--format`, a version other than `a` or `b`). WP-CLI's own argument errors exit 1 before our code runs.

- [ ] Given a subscriber or a logged-out request, then the screen and every route except `POST /count` answer 403 or 401; `GET /tests?post=<id>` answers 403 to a user who can't edit that post.
- [ ] Given each line of the status-header table, then the header shows that colour and text, and the higher line wins when two apply. Given tests 3 and 7 both with `stale` above 0, then the line names test 3 and ends "(and 1 more)".
- [ ] Given a running test with 30 `late`, 200 `view_a` and 210 `view_b` (30 of 440 is 6.8%), then the `late` line shows. Given 30 `late` and 600 of each (2.4%), then it does not.
- [ ] Given `wp performant-ab start 57` on a running test, then exit code 1 and the 409 text; given `wp performant-ab get 999`, then exit code 2.
- [ ] Given axe-core on the list, the editor and a test's page, then no serious or critical violation.

## 8a. v0.2 flows and acceptance criteria

Same rules as §8: each flow names its code, what starts it, its empty, error and permission states, and what it leaves out. Everything in §8 holds unless a v0.2 flow says otherwise; the v0.1 text of §8 is not changed, and where a v0.2 flow changes a v0.1 number it says so here. Capability and nonce for every route: as §8 and §9. v0.2 is done when every box below is ticked, and every v0.1 box still is.

**F9 Adjustable split.** **v0.2.** Code: `Tests` (the field and its rule), `Stats` (`planned`, `srm`, the estimate), `Verdict` (the early text), `Front\Head` (prints the share), `assets/src/inline.js` (the draw), `Admin\Editor`, `Rest`, `Lifecycle` (the migration). Started by the new field of F1's form: **"Share of page views that see B, in percent"**, a whole number from 10 to 90, default 50. Words: *the share* is `split`, B's part of the draws; A gets `100 − split`. A test with a share of 50 behaves exactly as in v0.1, byte for byte in the page's output except one added `"s":50` in the script's settings.

| Field | Stored as | Rules | Error text |
| --- | --- | --- | --- |
| Share for B | `split`, TINYINT UNSIGNED, default 50 | a whole number, 10 to 90 | "Enter a share between 10 and 90." |

*The draw.* Step 2 of F3 becomes: one draw; below `(100 − s) ÷ 100` is A, anything else is B. At `s` 50 this is "below 0.5 is A", unchanged, and a draw of exactly the boundary is B at every share. `s` is the new key of the script's settings, written with `wp_json_encode` like the others. It comes from the same one query that reads the goal (F3), so there is no new query.

*The planned sample.* With `r = split ÷ 100` and `k = r ÷ (1 − r)` (B's views for each view of A), `p1` and `p2` as in F1:

`raw = 7.84 × ( p1 × (1 − p1) + p2 × (1 − p2) ÷ k ) ÷ (p2 − p1)²`, rounded to 6 decimal places.

`planned` (A's views) is `max( ceil( raw ), 100, ceil( 100 × (100 − split) ÷ split ) )`, and B's views needed are `planned_b = ceil( planned × split ÷ (100 − split) )`. At 50, `k` is 1, `planned_b` equals `planned`, and the result is F1's formula. `planned_b` is not stored: it is worked out from `planned` and `split` by `Stats::planned_b`. The editor says "A needs 4,331 page views and B needs 1,857", and for a share of 50 keeps v0.1's "Each version needs 2,501 page views".

*Where v0.1's text reads "the planned sample" for each version,* a test with another share means `planned` for A and `planned_b` for B. In particular: the automatic stop of F5 (`complete` when `view_a ≥ planned` and `view_b ≥ planned_b`); progress ("A 1,240 · B 480 of 4,331 and 1,857"); the early text of F6 ("…, of 4,331 for A and 1,857 for B"); the estimate of F6 is the largest, over the two versions, of `ceil( (needed − views) ÷ (views ÷ days) )`, taken only when both view counts are above 0 (with a share of 50 this is v0.1's estimate, because the smaller count gives the largest number).

*The uneven-traffic check* (`srm`, F6 and the status header) compares the counts with the share instead of with halves: with `N = nA + nB`, `eA = N × (100 − split) ÷ 100` and `eB = N × split ÷ 100`, the value is `(nA − eA)² ÷ eA + (nB − eB)² ÷ eB`, still compared with 10.828. At a share of 50 it equals `(nA − nB)² ÷ N`, v0.1's value. `z`, `too_few` and every other line of F6 are unchanged: they use the counts as they are, so a test of any share is judged on its own views.

*Editing.* Only a draft can be edited (F1), so a test's share never changes while it runs and counts stay comparable. Reset keeps the share. Preview, Start, End, Show and Delete do not look at it.

*States.* Empty: the field shows 50. Error: the text above, shown beside the field and in the 400 answer of `POST` and `PUT /tests`. Permission: as F1, `manage_options` only. `GET /tests/<id>` and `wp performant-ab get <id>` print `split`; `list` does not change.
- [ ] Given a rate of 10, a lift of 25 and a share of 30, when the test is saved, then `split` is 30, `planned` is 4,331 and the editor says B needs 1,857 (raw 4,330.293333). Given a share of 70, then 1,717 and 4,007. Given a share of 50, then `planned` is 2,501, as in F1.
- [ ] Given a rate of 40, a lift of 100 and a share of 30, then `planned` is 234 and B needs 101 (the raw value is 30.053333, so `ceil` gives 31; the third term, `ceil( 100 × 70 ÷ 30 ) = 234`, decides for A, and `planned_b = ceil( 234 × 30 ÷ 70 ) = ceil( 100.29 ) = 101`).
- [ ] Given a share of 9, of 91, of 50.5 or of "abc", then nothing is saved and "Enter a share between 10 and 90." is shown. Given no share sent to `POST /tests`, then `split` is 50.
- [ ] Given a running test with a share of 30 and the standard draw list, when the tested page is replayed 200 times, then `view_b` is 60 and `view_a` is 140 (the list is extended with 140 values below 0.7 and 60 at or above), the inline script's settings hold `"s":30`, and nothing else of the page's HTML changed from a share of 50 but that value.
- [ ] Given a share of 50, then the settings hold `"s":50` and the draw below 0.5 is A, a draw of 0.5 is B.
- [ ] Given a test with a share of 30, `planned` 4,331, `view_a` 4,331 and `view_b` 1,856, when the check runs, then it is still `running`; given `view_b` 1,857 as well, then it is `complete`.
- [ ] Given a share of 30, `nA` 3,000 and `nB` 1,290, then the uneven-traffic value is 0.010 and the result is not `srm`; given `nA` 2,800 and `nB` 1,500, then it is 48.837 and the result is `srm`. Given a share of 50, `nA` 2,800 and `nB` 2,501, then it is 16.865, as in F6.
- [ ] Given a running test with a share of 30, `nA` 1,240, `nB` 480, started exactly 10 days ago, then the screen shows "A 1,240 · B 480 of 4,331 and 1,857" and "about 29 more days" (A needs 25, B needs 29), and the text of the container, `GET /tests/<id>` and `wp performant-ab get <id>` contain no `%` and none of "winner", "better", "leading" (Must never 5).
- [ ] Given a test of share 30 ended early, then the text has "of 4,331 for A and 1,857 for B" and no rate.
- [ ] Given a running test, when `PUT /tests/<id>` changes the share, then the answer is 409 `perfab_not_draft` and `split` is unchanged. Given a subscriber or a logged-out request, then 403 or 401.
- [ ] Given a site that has v0.1's tables with one running test, a complete test and their counts, when v0.2 is activated, then both tests have `split` 50, no count and no other column changed, the running test still counts, and `perfab_db_version` is the new version (§14).

**F10 Scroll depth and time on page as goals.** **v0.2.** Code: `assets/src/goals.js` (the two watchers, built into `assets/inline.min.js` with the inline script, so the page still gets one inline script and no file), `Tests` (the rules below), `Admin\Editor`, `Rest`. Started by two new choices of F1's Goal field: **"Scroll depth"** and **"Time on the page"**. `goal` stores `scroll` or `time`; `goal_target` stores the number, as digits, with the same trimming as F1's link address. The column sizes of §9 already fit. The receiver, `conv`, the staff rule (`n` 1 sends nothing), "once per page view" and "the first goal event after a `view` only" are as F4: nothing in `Count\Route` changes.

| Goal | Field | Stored as | Rules | Error text |
| --- | --- | --- | --- | --- |
| `scroll` | "Scroll depth, in percent of the page" | `goal_target` | a whole number, 10 to 100 | "Enter a depth between 10 and 100." |
| `time` | "Seconds the page is in view" | `goal_target` | a whole number, 5 to 600 | "Enter a number of seconds between 5 and 600." |

After a `view`, and only then, the script watches for the goal:

| Goal | Matches when |
| --- | --- |
| `scroll` | the page can scroll (`document.documentElement.scrollHeight` is greater than `window.innerHeight`) and `( window.scrollY + window.innerHeight ) ÷ scrollHeight × 100` is at or above the target. It is checked once when the view is sent and again at each `scroll` event, at most once per animation frame, on a passive listener |
| `time` | the page has been visible for the target number of seconds in all. The count starts when the `view` is sent, stops while `document.visibilityState` is not `visible` and goes on when it is again. It uses a timer only |

Both send `{"t":57,"e":"conv","v":"b"}` once, as F4 does, and then stop watching. Neither has a goal area: both look at the whole page. A page that fits the screen has no way to scroll, so a scroll goal never fires there, and the editor says so beside the field. The editor also says: "The two versions can have different heights. Scroll depth is measured against the whole page, so a taller version needs more scrolling for the same percent. If your versions differ in height, choose a click or time goal." The script reads the window's size and scroll position to decide this, in the visitor's browser; it keeps nothing, sends nothing about it, and uses it for no other purpose (Must never 2 and 3). A page restored from the back/forward cache is the same page view: its timer and its once-only flag continue and nothing is sent again. A page the visitor leaves before the target has no conversion.

*States.* Empty: the target field has no default; saving without one shows the error text. Error: the texts above, and a goal other than the five of F1 and F10 is refused with 400 `perfab_bad_goal`. Permission: as F1. A test whose goal is `scroll` or `time` and has a `late` or `missing` page view behaves as F4 (no goal is watched). The status header, the list and Copy diagnostics read no goal, so none changes.

*Limits, stated in the editor and the readme:* a page whose own content scrolls inside an element (not the window) is not seen by the scroll goal; a time goal counts a tab that stays open and visible, whether or not anyone is there.
- [ ] Given goal `scroll` with 50 on a page of 3,000 px in a window of 800 px, when the visitor scrolls to a position of 1,000 px (1,800 of 3,000 is 60%), then exactly one `conv` is sent; given a scroll to 600 px (1,400 is 46.7%), none; then scrolling on sends none more.
- [ ] Given goal `scroll` with 100, when the bottom is reached, then one `conv` is sent. Given a page of 700 px in a window of 800 px, then none is sent whatever the target.
- [ ] Given goal `scroll` and a page view that starts already scrolled past the target, then one `conv` is sent after the `view`, never before it.
- [ ] Given goal `time` with 10, when the page stays visible for 10 s on the test clock of the lab's browser (fake timers), then one `conv` is sent at 10 s and not before. Given the tab is hidden at 6 s and shown again 60 s later, then the `conv` is sent 4 s after it is shown, not 10 s after the start.
- [ ] Given goal `time` and a tab closed at 9 s, then no `conv` is sent.
- [ ] Given a `late` page view (F3 step 1) or a `missing` one, then neither watcher starts and no `conv` is sent.
- [ ] Given a logged-in editor of the page (`n` 1), then no watcher starts and no request is sent.
- [ ] Given a target of 9, of 101, of 4, of 601, of "1e1" or empty, then nothing is saved and the matching text above is shown. Given goal `scroll` with 50 saved, when `PUT` changes it to `time` with an empty target, then the error text for `time` is shown and the saved test is unchanged.
- [ ] Given 200 page views with scrolling and waiting, then `document.cookie` holds nothing added, `localStorage`, `sessionStorage`, `indexedDB.databases()` and `caches.keys()` are empty, and the request count per page view is the one of F4 (§10).
- [ ] Given the lab page with a scroll goal and the replay cache, then the HTML of two logged-out requests is byte-for-byte equal and the layout-shift criterion of F3 still holds with both new goals.

## 9. Design

- **Components** (19, one job each; CORE excluded): `Tests` (the tests table, field rules, and the map: the only writer of both), `Pages` (an address to a published post), `Counts` (the counts table: add 1, read, delete), `Stats` (pure functions: `planned`, `z`, `srm`, `result`, the estimate), `Verdict` (a result and its numbers to its text), `Transitions` (the table of F5 and the actions of F6, with their four steps), `Clock` (the current time; the lab sets it), `Purge` (the calls of F7 line 3), `Jobs` (`CheckJob` on CORE C5), `Front\Head` (decide, print the style and script), `assets/src/inline.js` (the inline script), `Front\Block` (register and render the two blocks), `assets/src/block.js` (the block editor part), `Count\Route` (the public address), `Admin\Screen` (the list, the editor, a test's page, with `assets/admin.js`; the form and editor view are in `src/Admin/Editor.php`, a test's page in `src/Admin/Report.php`), `Rest` (the admin routes), `Status` (header, Site Health, diagnostics content), `Cli`, `Lifecycle` (activation, migrations, uninstall, privacy text).
- **CORE:** C1, C2, C3, C4, C5, C6, C8, C12, C13. C7 is not used: the plugin makes no outbound request. How CORE reaches this repo is settled when the repo is created. No third-party library is bundled.
- **The version is picked in the browser and counted on the site.** The server never knows which version a visitor saw until the count arrives, and never chooses one. `Stats` runs only on totals.
- **Data.**

| Setting / stored data | Where stored | Default | Removed on uninstall? |
| --- | --- | --- | --- |
| Tests | table `{prefix}perfab_tests`, cap 100 rows (filter `perfab_max_tests`; "Add test" and `POST /tests` refuse at the cap) | none | yes unless "Keep data" |
| Counts | table `{prefix}perfab_counts`: at most 7 rows per test, so 700 at the cap; a test's rows go when it is reset or deleted | none | yes unless "Keep data" |
| The map | option `perfab_pages` (autoload on): one string of `<post_id>:<test_id>:<status letter><shown letter>` entries joined by commas, every test included, for example `42:3:ra,42:5:cb,108:4:da`. Rebuilt by `Tests` on every create, edit, transition and delete | empty string | yes |
| Schema version | option `perfab_db_version` (autoload on; CORE C12) | set on activation | yes |
| Run state: the last check's time and result, the last check's error (empty after a check without one), a table-creation error | option `perfab_state` (autoload off) | empty | yes |
| Keep data on uninstall | option `perfab_keep_data` (autoload off; CORE C2) | off | yes unless "Keep data" |
| `CheckJob`'s schedule and lock | CORE C5 | none | yes |
| Event log (one entry per transition or action of F6, naming its purge; one `purge` entry per create or page-changing edit; one per failed check; never a visitor's data) | CORE C6, 30 days, cap 1,000 | empty | yes unless "Keep data" |

No transient, no user meta, no post meta, no file. The block's markup is post content: it is the owner's, and uninstall leaves it.

Table `{prefix}perfab_tests`: `id` INT UNSIGNED AUTO_INCREMENT primary key; `name` VARCHAR(100); `post_id` BIGINT UNSIGNED, indexed; `goal` VARCHAR(8) (`click`, `link`, `form`, `scroll`, `time`); `goal_target` VARCHAR(200); `baseline` SMALLINT UNSIGNED (tenths of a percent, 1 to 900); `lift` SMALLINT UNSIGNED (1 to 500); `planned` INT UNSIGNED; `split` TINYINT UNSIGNED, default 50 (v0.2, F9: B's share in percent; schema version 2); `status` VARCHAR(8), indexed (the list's filter; the check's read); `shown` CHAR(1) (`a`, `b`); `result` VARCHAR(16) (empty, or a slug of F6); `started`, `ended` DATETIME null, UTC; `created`, `modified` DATETIME, UTC. The list sorts by `id`.

Table `{prefix}perfab_counts`: `test_id` INT UNSIGNED; `metric` VARCHAR(8) (`view_a`, `view_b`, `conv_a`, `conv_b`, `late`, `missing`, `stale`); `n` INT UNSIGNED; primary key (`test_id`, `metric`), which serves the one write and every read.

- **REST**, under `performant-ab/v1`. Admin routes need `manage_options` and the REST nonce; errors use CORE C4's shape. The screen is rendered by the server; routes are for actions.

| Method and path | Who | Does | Refuses with |
| --- | --- | --- | --- |
| `POST /count` | anyone | F4 | never: always 204 |
| `GET /tests?post=<id>` | a user who may edit that post | `id`, `name` and `status` of that page's tests, for the block | 403; 400 without `post` |
| `POST /tests` | admin | creates a draft | 400 with the field and its F1 text; 409 `perfab_max_tests` |
| `GET /tests/<id>` | admin | the test, its seven counts, and for a finished test the result text | 404 |
| `PUT /tests/<id>` | admin | edits a draft | 400; 404; 409 `perfab_not_draft` |
| `POST /tests/<id>/start` | admin | F5 | 404; 409 `perfab_not_draft`, `perfab_page_busy`, `perfab_page_gone` |
| `POST /tests/<id>/end` | admin | F5 | 404; 409 `perfab_not_running` |
| `POST /tests/<id>/show` (`version`) | admin | F6 | 400; 404; 409 `perfab_running`, `perfab_not_started` (a draft) |
| `POST /tests/<id>/reset` | admin | F6 | 404; 409 `perfab_running` |
| `POST /tests/<id>/stale` | admin | "Check again": sets `stale` to 0 | 404 |
| `DELETE /tests/<id>` | admin | F6 | 404; 409 `perfab_running` |
| `POST /settings` | admin | "Keep data" | 400 |

- **Hooks for developers** (public API, STANDARDS N7). Filters: `perfab_capability`; `perfab_max_tests` (int); `perfab_max_days` (int, 7 to 365); `perfab_print( bool $print, int $post_id )` (false prints nothing of ours on that request: every version marked by class then shows, and blocks show A). Actions: `perfab_page_changed( int $post_id )` (clear your cache for this page); `perfab_test_finished( int $test_id, string $status, string $result )`.
- **Admin UI.** One submenu, Tools → A/B Tests (STANDARDS N2). No dashboard widget, no admin-bar item, no notice outside our screen. The block's own panel in the editor is part of the block.
- **Component → flows map.**

| Component (path) | Flows (§8) | Roles |
| --- | --- | --- |
| `src/Tests.php`, `src/Pages.php` | F1, F5, F6 | administrator |
| `src/Counts.php`, `src/Count/Route.php` | F4, F6, F7 | logged-out visitor, administrator |
| `src/Stats.php`, `src/Verdict.php` | F1, F6 | administrator |
| `src/Transitions.php`, `src/Clock.php`, `src/Jobs.php` | F5, F6 | administrator |
| `src/Purge.php` | F5, F6, F7 | administrator |
| `src/Front/Head.php`, `assets/src/inline.js` | F2, F3, F4, F7 | logged-out visitor, editor (not counted) |
| `src/Front/Block.php`, `assets/src/block.js` | F2 | editor, administrator, logged-out visitor |
| `src/Admin/Screen.php`, `assets/admin.js`, `src/Status.php` | F1, F5, F6, F8 | administrator, subscriber (refused) |
| `src/Rest.php` | F1, F2, F5, F6, F8 | administrator, editor (the block's list only), subscriber and logged-out (refused) |
| `src/Cli.php` | F8 | shell user |
| `src/Lifecycle.php` | §14 | administrator, network administrator |

**v0.2 additions to the design.**
- **One new component:** `assets/src/goals.js` (the scroll and time watchers of F10, built into `assets/inline.min.js`; the plugin still prints one inline script and loads no file). The other v0.2 work (F9) lives in components that already exist: `Tests`, `Stats`, `Verdict`, `Front\Head`, `assets/src/inline.js`, `Admin\Editor`, `Rest`, `Lifecycle`. So there are 20 components, CORE excluded.
- **Data.** One new column, `split` TINYINT UNSIGNED NOT NULL DEFAULT 50, on `{prefix}perfab_tests` (F9). Nothing else is stored: `goal` and `goal_target` already hold F10's goals, the counts table and the map are unchanged, and the autoload budget of §10 holds. It is removed with the table on uninstall.
- **REST.** `POST` and `PUT /tests` take `split` (F9) and the two new goals (F10) and answer 400 with the field and its text; `GET /tests/<id>` returns `split`. No new route.
- **Hooks.** None new.
- **Component → flows map, added rows.**

| Component (path) | Flows (§8a) | Roles |
| --- | --- | --- |
| `src/Tests.php`, `src/Stats.php`, `src/Verdict.php`, `src/Lifecycle.php` | F9 | administrator |
| `src/Front/Head.php`, `assets/src/inline.js` | F9 | logged-out visitor, editor (not counted) |
| `assets/src/goals.js` | F10 | logged-out visitor, editor (not counted) |
| `src/Admin/Editor.php`, `src/Rest.php` | F9, F10 | administrator, subscriber (refused) |

## 10. Performance budget

| Context | Budget | How measured |
| --- | --- | --- |
| A page no test is bound to (active vs inactive) | +0 queries, and no script, style or markup of ours (PR gate); time judged nightly | QUALITY.md §5, and the org pain suite's front-end check |
| A bound page with no running test | +0 queries; one inline style of at most 60 bytes per test bound to the page, plus its tag; no script, no request | a test on that page |
| The tested page of a running test | +1 query of ours; the inline style and script together at most 3,000 bytes before compression; no file of ours; no request of ours before `DOMContentLoaded` | a test on that page; the build's size check on `assets/inline.min.js`. Measured: `assets/inline.min.js`, built by `npm run build`, is 1,520 bytes; with the style and the config of one test the whole is under 2,000 bytes |
| A page view of a running test, from `DOMContentLoaded` on | exactly 1 POST to the count address once the document is parsed and the page is visible (F4), at most 1 more for a conversion, none otherwise | Playwright request count |
| The count request | exactly 1 query of ours, no option written, no HTTP request, an empty 204; under 50 ms from the route callback's entry to its return (nightly) | a test on that request with the perf mu-plugin for the query count; the lab times the callback |
| Layout shift on the lab page with a running test | no `layout-shift` entry, the same as with the plugin inactive | Playwright in Chromium (F3) |
| The check (`CheckJob`) | 1 query for the running tests, 1 for all their counts, 1 for their pages' statuses, then at most 4 per test that changes status, plus at most 7 a run for its own bookkeeping (CORE C5's lock, the event log's first read, the `perfab_state` write, the one has-running read), a fixed two more than before however many tests there are; all running tests in one run, 20 seconds at most | job runner test with 100 running tests, counting queries by the three groups |
| Our screen | 11 queries of ours or fewer with 100 tests, the check's three reads and the event-log read of Copy diagnostics included, measured when the check has no test to change (a check that changes tests adds its own budget above); under 300 ms (nightly) | large product fixture, with every running test below its planned sample |
| Autoloaded options | under 1,600 bytes with 100 tests, six-digit post ids and three-digit test numbers (14 bytes a test, plus the schema version) | autoload test (STANDARDS §4.3) |
| **v0.2** The tested page of a running test, with the share and both new goals built in | still +1 query of ours (the share is read by the query that reads the goal); the inline style and script together still at most 3,000 bytes before compression (measured in F10's issue: `assets/inline.min.js` is 2,635 bytes and the whole style and script of a running test of share 30 with a scroll goal is 2,944 bytes; see §15 question 6); no file, no request before `DOMContentLoaded` | the same tests as above, with a test of share 30 and one with a scroll goal; the build's size check |
| **v0.2** A page view with a scroll or time goal | exactly 1 POST for the view and at most 1 for the conversion, as above; no request while scrolling or waiting; at most one scroll handler run per animation frame; no query | Playwright request count; Jest on the handler's throttle |
| **v0.2** The check with shares other than 50 | the same three reads and the same 100-test budget as above: the planned sample for B is worked out in PHP from `planned` and `split` | the job runner test with 100 running tests of mixed shares |

## 11. Compatibility

- Versions: the `PRODUCTION_PROFILE.md` floors and matrix.
- Runs alongside the factory conflict set, and in particular:
  - **LiteSpeed Cache:** F7. Page caching on a LiteSpeed server is checked by hand at release (QUALITY.md §7); the optimisation settings named in F7 run nightly.
  - **WP Super Cache:** F7, nightly, with caching on.
  - **Elementor:** a page with two widgets classed `perfab-<id>-a` and `perfab-<id>-b` through each widget's CSS Classes field, nightly: one is displayed, the other is not, and views are counted.
  - **Contact Form 7:** the `form` goal (F4), nightly.
  - **Complianz:** active with its banner unanswered, nightly: the tested page still carries our two tags unchanged, and nothing of ours appears in its cookie list (we set none).
- Themes and builders: a block theme and a classic theme on every PR; Elementor nightly; Oxygen by hand at release (class marking). Our two rules use `display:none!important` on the marked elements and nothing else, so they add no styling of their own.
- Multisite: supported, each site with its own tests, counts and map. The tables for a new site are created on `wp_initialize_site` and removed on `wp_uninitialize_site`; for a site that existed before network activation, `Lifecycle` creates them, and the map, the first time our screen is opened or a WP-CLI command of ours runs there. Until then that site has no `perfab_pages` row, so nothing is printed and the count address stores nothing, and because `Front\Head` and `Count\Route` look for the map only in `wp_load_alloptions()` (F3), a missing map costs no query: such a site keeps the +0 of §10.
- Editors: the block in the block editor; classes in the classic editor (in the HTML) and in builders.
- Speculative loading (WordPress 6.8 and later): a prefetched page runs no script; a prerendered page is not visible, so its view is counted only if the visitor goes to it (F4).
- WooCommerce: nothing specific. A product page can be a tested page; an order cannot be a goal (§7).

## 12. Tests that prove it

**The A/B lab.** A dev-only mu-plugin and Playwright helpers give every test fixed conditions:
- **Fixed draws:** `Math.random` is replaced, before the page's own scripts run, by a function that returns the next number of a list (the standard list: 100 values below 0.5 and 100 at or above, interleaved).
- **The replay cache:** stores the first logged-out response for a page and serves the same bytes afterwards (header `X-Lab-Cache: hit`), cleared for a page by `perfab_page_changed`. It stands in for a page cache on every PR.
- **The "delay" switch:** moves our script tag to the end of the `<body>`, as a script optimiser might.
- **The clock:** `Clock` returns a time the test sets.
- **Spies** on `clean_post_cache`, `litespeed_purge_post`, `perfab_page_changed`, and a `wp_cache_post_change` function the lab defines when asked.
- **The browser** uses a desktop Chrome user agent (Playwright's own contains `HeadlessChrome`, which the count address ignores); one test uses the default on purpose. The org suite's request log records every host the browser and the site contact.
- **Fixture `tests/fixtures/ab`:** the page "Lab landing" with the block (A: a one-line heading and a link; B: a four-line heading and a link), a button classed `perfab-goal-<id>`, a link to `/signup/team/`, a link to `/about/`, and a plain form inside a goal-marked group; the page "Lab classic" with two class-marked `div`s; one test in each status. The large product fixture has 100 tests, each on its own page and all running, with counts in the millions and every one below its planned sample; the check's test raises them.

No outside service exists to stand in for: the plugin calls none.

| Pain # / flow # | Test (type, file) | Passes when |
| --- | --- | --- |
| P1, F7, Must never 4 | PHPUnit `Front/HeadTest`, `PurgeTest`; Playwright `cache.spec`; nightly `conflict-litespeed.spec`, `conflict-super-cache.spec` | every F7 criterion |
| P2, F8 | PHPUnit `StatusTest`; Playwright `status.spec` | every line of the status-header table, in order |
| P3 | the org pain suite; `fresh-install.spec` | nothing asks for an account, a key or a card; no limit other than the caps of §9 |
| P4, F2 | Playwright `marking.spec`, `block.spec`; nightly `conflict-elementor.spec` | every F2 criterion; the Elementor line of §11 |
| P5, F6, Must never 5 | PHPUnit `StatsTest`, `VerdictTest`; Playwright `result.spec` | every F6 criterion; the output for a running test and for one ended early has no rate and none of the three words |
| P6, Must never 2, 3 | Playwright `privacy.spec`; PHPUnit `Count/RouteTest` | no cookie or storage entry after 200 page views; no `Set-Cookie`; only count rows are added or changed; the event log holds no address or user agent |
| Must never 1, F3 | Playwright `flicker.spec` | the `MutationObserver`, `layout-shift`, late and no-JavaScript criteria |
| Must never 6 | the org pain suite's request log; `privacy.spec` | no request to another host from the browser or the server in any suite |
| Must never 7 | the org pain suite's front-end check; `marking.spec` | +0 queries and no byte of ours on five unbound pages |
| Must never 8 | PHPUnit `Front/HeadTest` | equal bytes for the Chrome and Googlebot user agents |
| Must never 9 | PHPUnit `TransitionsTest` | `post_content` and post meta of the page are unchanged after every action |
| Must never 10 | large fixture, nightly | the check's budget at 100 running tests; the caps hold; a count is 1 query |
| F1 | PHPUnit `TestsTest`, `PagesTest`, `StatsTest`; Playwright `editor.spec` | every F1 criterion and error text |
| F4 | Jest `inline.test.js` (the sender's rules as pure functions); PHPUnit `Count/RouteTest`, `CountsTest`; Playwright `counting.spec`; nightly `conflict-cf7.spec` | every F4 criterion |
| F5 | PHPUnit `TransitionsTest`, `JobsTest` | every F5 criterion, with the lab clock |
| F8 | Playwright `screen.spec`, `permissions.spec`, `a11y.spec`; PHPUnit `CliTest` | the list and its states; 401, 403 and 409 answers; exit codes; axe-core clean |
| §14 | upgrade and uninstall suites (CORE C12, C14); multisite suite | the leftover scan is empty after uninstall: no table, option or scheduled job |

**v0.2 tests.** The lab adds: a page "Lab long" (3,000 px tall, a link at the top) for scroll goals; fake timers in the browser for time goals; a standard draw list for a share of 30 (140 values below 0.7, 60 at or above, interleaved); and a v0.1 database dump with a running and a complete test for the upgrade test.

| Flow # | Test (type, file) | Passes when |
| --- | --- | --- |
| F9 | PHPUnit `StatsTest` (`planned`, `planned_b`, `srm` and the estimate with a share), `TestsTest` (the field's rules and default), `VerdictTest` (the early text), `Front/HeadTest` (`"s"` in the settings, equal bytes at a share of 50 but for it); Jest `inline.test.js` (the draw at the boundary); Playwright `split.spec` | every F9 criterion |
| F9, §14 | the upgrade suite (CORE C12): `UpgradeV02Test` | the v0.1 dump upgrades with `split` 50, counts and statuses unchanged, and upgrading twice changes nothing |
| F10 | Jest `goals.test.js` (depth arithmetic, the throttle, the visible-time counter with pauses); Playwright `goals-scroll-time.spec`; `privacy.spec` extended | every F10 criterion; no cookie or storage entry after 200 page views with scrolling |
| Must never 1, 2, 3, 5, 6 | the existing specs of the table above, run again with a test of share 30 and one with each new goal | each passes as it does for a v0.1 test |

Edge cases to test, each with its expected result: a page with two elements classed `perfab-57-a` (both follow the version); a page with the block for test 57 and class-marked elements for test 57 (all follow the same draw); a block whose test belongs to another page (only the shown version is output: B if that test ended with B shown, otherwise A; the editor shows the one "deleted or belongs to another page" text of F2); a block whose test was deleted (only A, and the same text); a test whose page's slug changes while it runs (still bound: the map holds the post's id); a count for a test of another site of a multisite (that site's map decides); `conv` arriving before any `view` (stored: the route does not check order, and `Stats` reads a conversion count above its view count as the view count); a draw of exactly 0.5 (B); `planned` of 100 reached by one version while the other has 99 (still running); two tests bound to one page, one complete with B shown and one running (one style tag with both rules, one script for the running test); a link address of 200 characters with quotes and `</script>` in it (stored, printed escaped, the page's HTML stays valid); the tested page set as the static front page (bound at the home address); the job runner on Action Scheduler and on plain WP-Cron; `n` at 4,294,967,295 (stays there); a site of a network that existed before network activation and has never opened our screen (a request for any page there runs +0 queries of ours, and a count for it stores nothing); deactivating and reactivating with a running test (the map is rebuilt with that test as `r`, `CheckJob` is scheduled again, and the page prints its script again).

## 13. Privacy, security and outside connections

- **Outside connections: none.** The server makes no outbound request, and the readme's "External services" section says "None". The visitor's browser makes one kind of request, to the site's own count address.
- **What a count is.** A message with the test's number, `view`, `conv`, `late` or `missing`, and the letter of the version. The site adds 1 to a total. Like any request, it reaches the site's web server with the visitor's IP address and user agent; the plugin does not read the address at all, reads the user agent only to drop automated browsers, and stores neither. What the web server writes in its own access log is the host's.
- **Nothing is stored in or read from the visitor's browser** (Must never 2), and nothing identifies a visitor, a visit or a device. The plugin therefore registers no cookie with a consent tool and no personal-data exporter or eraser. It makes no statement about any law: whether a site asks its visitors before running a test is the site owner's decision, and the readme says exactly what is and isn't stored so that they can make it.
- **Privacy-policy text** (CORE C13), offered through WordPress's privacy guide: "This site sometimes shows two versions of part of a page to compare them. Your browser picks one at random each time the page loads and tells this site which version was shown and whether a link, button or form on that page was used. Only totals are kept. No cookie is set, nothing is stored in your browser, and nothing is sent to any other company."
- Nothing is ever sent to us. No account with us, no card, no email address asked for.
- **Security beyond STANDARDS §3:** `POST /count` is a public write by design, with no login and no nonce. It can change only seven whole numbers per existing test, each by 1 per request, and creates no row for a test that doesn't exist; it accepts 200 bytes, runs one prepared statement and answers nothing. Anyone able to script requests can inflate a test's totals, as with any test counted from the browser; the uneven-traffic line of F6 catches lopsided inflation, and Reset clears it. The org suite's "anonymous requests change nothing" check lists this route as the one declared exception. Everything printed into the page (`goal_target`, ids) is escaped for its place: JSON inside a script, numbers inside class names.
- **v0.2.** Nothing changes in what is stored, sent or kept. The scroll and time goals read the window's size, scroll position and visibility in the visitor's own browser to decide whether to send the one `conv` message of F4; none of it is stored or sent, and none is used to recognise the device. The share is printed as a number in the script's settings. The privacy-policy text above stays true word for word. `split`, `goal` and `goal_target` are checked on the server (F9, F10) and printed escaped for their place.

## 14. Install, upgrade, deactivate, uninstall

- **Activate** (first activation and every reactivation alike): creates the two tables if they are missing and verifies them, sets `perfab_db_version`, rebuilds the map from the tests table (an empty string when there are no tests), and schedules `CheckJob` when a test is `running`, otherwise nothing. Makes no request and shows no notice.
- **Upgrade:** versioned, idempotent migrations keyed on `perfab_db_version` (CORE C12); v0.1 is the first version.
- **Deactivate:** unschedules `CheckJob` and changes nothing else: tests stay `running` in the table, and the check resumes on reactivation, when Activate (above) reschedules it. While the plugin is off, a page with the block shows version A (the saved markup hides B), a page with class-marked versions shows both, and nothing is counted; the foot of our screen warns about this beforehand (F8).
- **Uninstall:** drops both tables, deletes every option, the event log and the schedule (on Action Scheduler, its rows and group too). With "Keep data" ticked, the two tables, the event log and `perfab_keep_data` stay, and reinstalling rebuilds the map from the tests table on activation (above). Post content, the block's markup included, is never touched.
- **Multisite:** as §11; uninstall walks the sites 100 at a time.
- **Upgrade to v0.2.** A versioned, idempotent migration (CORE C12) raises `perfab_db_version`, and adds the column `split` TINYINT UNSIGNED NOT NULL DEFAULT 50 to `{prefix}perfab_tests` with the table-creation call that already verifies the table. No row is rewritten or removed: each existing test takes the default 50, which is what it has always done. On multisite each site migrates the first time it is loaded after the update, as §11 describes for tables. Deactivating and reactivating changes nothing here. There is no downgrade: v0.1's code ignores the column. Uninstall is as above and drops the column with the table.

## 15. Open questions

1. **Which attributes and filters keep LiteSpeed Cache from combining, deferring or delaying an inline script and an inline style.** *Answered from the source of 7.9.5, read 2026-12-24 (`src/optimize.cls.php`):* `data-no-optimize` **is** read: inline and external scripts with a non-empty value are skipped by the JS combine and minify pass, and styles by the CSS pass (inline and linked), so it stays on the style tag and the script. `data-no-defer` is read by the inline defer and delay step (`_js_inline_defer`) and by the external one. The three exclusion filters (`litespeed_optimize_js_excludes`, `litespeed_optm_js_defer_exc`, `litespeed_optm_gm_js_exc`) are matched with `str_hit_array` against a script's `src`, or for an inline script against its **content**, never its id. So `perfab-js` in a filter matches our script only if that text is inside it. *The inline script's content must contain the string `perfab-js` (F3 issue), or the filter additions of F7 line 6 are dropped. `conflict-litespeed.spec` (nightly) decides; it skips with a stated reason until the inline script ships.* *Nightly: `conflict-litespeed.spec` passed on 2026-12-29 (run 52555360527), its first run, with no skip reported. It shows that with Load JS Deferred = 1 and = 2 the inline script is the first script in the head and 20 page views are counted with `late` 0. Not shown: the exclusion filters and the attributes themselves, which the spec does not read.*
2. **WP Super Cache's `wp_cache_post_change()`.** *Answered from the source of the current release, read 2026-12-24 (`wp-cache-phase2.php`):* the function deletes the page's WP-Cache files whatever the global; it deletes the supercache (static) files, and the home page's, only `if ( $super_cache_enabled == true )`, a `global` it reads. So `Purge` setting `$GLOBALS['super_cache_enabled'] = 1` around the call, and putting it back, is right and stays. It also returns early for a post that is not `publish` or `private` and for a post type that is not public. *`conflict-super-cache.spec` (nightly) confirms the copy is gone after End.* *Nightly: `conflict-super-cache.spec` passed on 2026-12-29 (run 52555360527), its first run, with no skip reported. It shows that a cached page shows A and B across 20 views, and that after End the next request is a copy built again with a different build time from the one before End. Not shown: the cache file's deletion itself, which the spec does not read.*
3. **LiteSpeed Cache's Guest Mode.** *Read 2026-12-24 (`src/vary.cls.php`, `src/optimize.cls.php`):* Guest Mode (`LITESPEED_GUEST`) and Guest Optimization (`LITESPEED_GUEST_OPTM`) are set in PHP, from the settings and the absence of the vary cookie, and with the latter the optimiser forces minify, combine and (via `litespeed_optm_gm_js_exc`) uses the Guest Mode exclusion list in place of the defer list. Whether it runs end to end without a LiteSpeed server (it also uses QUIC.cloud and a vary request) was not shown by the source alone and was not run. *It joins the release checklist (QUALITY.md §7), with `litespeed_optm_gm_js_exc` getting `perfab-js` like the other two.*
4. **The inline script's size** after minifying is not known until it is written; the budget is 3,000 bytes with the style. *The developer records the real figure in §10 in the first F3 issue.*
6. **v0.2: the inline script's size with the share and both new goals built in.** *Closed.* Measured in F10's issue: `assets/inline.min.js` is 2,635 bytes, and the whole style and script for one running test with share 30 and a scroll goal is 2,944 bytes before compression, inside the 3,000-byte budget of §10.
7. **v0.2: which themes and builders scroll an inner element instead of the window**, so that the scroll goal of F10 never fires there. Not read for any theme or builder. *The nightly Elementor run measures a long Elementor page's scroll goal; the finding is recorded here, and the editor's stated limit (F10) stays until then.* `conflict-elementor.spec` now measures it (a 3,000 px Elementor page, scroll goal 50, one `conv` after the window scrolls past half). *Nightly, Elementor part answered: `conflict-elementor.spec` passed on 2026-12-29 (run 52555360527), its first run, with no skip reported. On a page taller than 2,500 px the window scrolls, a scroll to 60% sends one `conv`, and a second scroll sends no further one. The limit for other themes and builders stays, because the nightly measures Elementor only; this question stays open for them, and the editor's and readme's stated limit (F10, readme "Two limits") stays.*
5. **Where Elementor puts a widget's CSS class** (on the widget's wrapper, so that `display:none` hides the whole widget) was not read. *`conflict-elementor.spec` (nightly) confirms it: it builds a page with two Heading widgets whose Advanced → CSS Classes are `perfab-<id>-a` and `perfab-<id>-b`, and asserts that each class is on the widget's outer wrapper (the element that also has `elementor-widget`), so `display:none` hides the whole widget. *Nightly: `conflict-elementor.spec` passed on 2026-12-29 (run 52555360527), its first run, with no skip reported. It shows the class is on the outer widget wrapper for both versions, that the hidden version has `display:none` and the shown one is visible, and that views are counted 1/1.*

## 16. Sources

- EasyTest – Simplify A/B Testing: https://wordpress.org/plugins/convertpro/ (version 1.0.6, installs, rating, requirements, features, the cookie and the row per visit, caching, no account; page copy of 2026-12-04, read 2026-12-19). Last-updated 2026-11-23 from factory `research/performant-ab-testing.md` (API, 2026-12-06).
- Sigmize: https://wordpress.org/plugins/sigmize/ (version 1.2.2, 7,000+ installs, ratings by star, features, "anti-flicker technology", the SaaS backend, the consent banner, the visitor limit in its changelog; page copy of 2026-12-11, read 2026-12-19). Installs of 6,000+ and last-updated 2026-11-16 from the factory research.
- Nelio A/B Testing: https://wordpress.org/plugins/nelio-ab-testing/ (version 9.0.2, installs, ratings by star, features, the cloud service, 500 tested page views a month, the caching FAQ, the WP Consent API entries in its changelog; page copy of 2026-12-18, read 2026-12-19). Its review list: https://wordpress.org/support/plugin/nelio-ab-testing/reviews/ (titles and dates of the first page, read 2026-12-19).
- Split Test For Elementor: https://wordpress.org/plugins/split-test-for-elementor/ (version 1.9.3, installs, ratings by star, changelog; page copy of 2026-12-15, read 2026-12-19). Its review list: https://wordpress.org/support/plugin/split-test-for-elementor/reviews/ (titles and dates, read 2026-12-19).
- Low-star review themes and the review links of P2 to P4 that have no date: factory `research/performant-ab-testing.md` (9 reviews, 2026-12-06). The plugin each of those three is about was not confirmed on 2026-12-19.
- The peeking problem and "Decide on a sample size in advance": Evan Miller, "How Not To Run an A/B Test" (2010), https://www.evanmiller.org/how-not-to-run-an-ab-test.html (read 2026-12-19).
- The sample size for comparing two proportions, `n = (Zα/2 + Zβ)² × (p1(1 − p1) + p2(1 − p2)) ÷ (p1 − p2)²` per group, with 1.96 for 95% confidence and 0.84 for 80% power: Select Statistical Services, "Comparing Two Proportions: Sample Size", https://select-statistics.co.uk/?p=2098 (read 2026-12-19), citing Wang and Chow, "Sample Size Calculation for Comparing Proportions", Wiley Encyclopedia of Clinical Trials, 2007. Its worked example (15% to 25%) gives 248 with more decimal places of the two constants; ours gives 247.
- The two-proportion test statistic with the pooled proportion, and the two-sided rule: NIST/SEMATECH e-Handbook of Statistical Methods, 7.3.3, https://itl.nist.gov/div898/handbook/prc/section3/prc33.htm (read 2026-12-19).
- 1.960 as the upper 0.025 point of the standard normal distribution, and the table entry for 0.84: NIST handbook 1.3.6.7.1, https://itl.nist.gov/div898/handbook/eda/section3/eda3671.htm (read 2026-12-19).
- 10.828 as the chi-square critical value for 1 degree of freedom at 0.001: NIST handbook 1.3.6.7.4, https://itl.nist.gov/div898/handbook/eda/section3/eda3674.htm (read 2026-12-19).
- At least five successes and five failures in each sample for the normal approximation: OpenStax, Introductory Statistics, 10.4, as hosted at https://stats.libretexts.org/Courses/El_Camino_College/Introductory_Statistics/10%3A_Hypothesis_Testing_with_Two_Samples/10.4%3A_Comparing_Two_Independent_Population_Proportions (read 2026-12-19).
- Uneven traffic between versions (sample ratio mismatch) as a reason not to trust a result, checked with a chi-square statistic: Microsoft Research, "Diagnosing Sample Ratio Mismatch in A/B Testing" (2020), https://www.microsoft.com/en-us/research/articles/diagnosing-sample-ratio-mismatch-in-a-b-testing/ (read 2026-12-19). That article uses a threshold of 0.0005; ours is 0.001, the nearest value in the NIST table.
- Google on testing and search (no different content for Googlebot; "Run the experiment only as long as necessary"): https://developers.google.com/search/docs/crawling-indexing/website-testing (page updated 2025-12-10; copy of 2026-10-28, read 2026-12-19).
- LiteSpeed Cache: its plugin page, https://wordpress.org/plugins/litespeed-cache/ (version 7.9.5; page caching needs a LiteSpeed server, the optimisation features run on any server; read 2026-12-19); its page-optimisation settings, https://docs.litespeedtech.com/lscache/lscwp/pageopt/ (Load JS Deferred with Deferred and Delayed, the combine settings, `data-no-defer="1"`; read 2026-12-19); its API, https://docs.litespeedtech.com/lscache/lscwp/api/ (`litespeed_purge_post`, the three exclusion filters, hooks safe without the plugin; read 2026-12-19).
- WP Super Cache developer documentation (`wp_cache_post_change( $post_id )`, `DONOTCACHEPAGE`): https://developer.jetpack.com/docs/customization/wp-super-cache/wp-super-cache-developer-documentation/ (read 2026-12-19).
- `navigator.sendBeacon()` (an asynchronous POST that does not delay unload; widely available since 2018): https://developer.mozilla.org/docs/Web/API/Navigator/sendBeacon (read 2026-12-19).
- Counting only when the page is first visible, which also covers prerendered pages and background tabs: https://developer.chrome.com/docs/web-platform/prerender-pages (read 2026-12-19). WordPress 6.8's speculative loading (prefetch by default, off for logged-in users): https://make.wordpress.org/core/2025/03/06/speculative-loading-in-6-8/ (read 2026-12-19).
- Layout shift and how it is observed (`PerformanceObserver` with `layout-shift`): https://web.dev/articles/cls (read 2026-12-19).
- Contact Form 7's DOM events (`wpcf7mailsent` fires when mail is sent, and bubbles to `document`): "DOM events", https://contactform7.com/?p=21911 (read 2026-12-19).
- The `Sec-Fetch-Site` request header (`same-origin` for a request to the page's own origin): W3C, Fetch Metadata Request Headers (cited from the standard; not re-read on 2026-12-19).
