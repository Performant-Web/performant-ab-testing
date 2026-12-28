# Rolling back Performant AB Testing

This page is for site owners and whoever runs the site. It says how to go back to an earlier copy of the plugin, what the plugin leaves in your database, and what turning it off stops.

## Before you roll back

1. **Note your tests.** Open Tools → A/B Tests and write down which tests are running.
2. **End the tests that an older copy may not count correctly.** A copy from before v0.2 ignores the share column, so a test with a share other than 50 would be read as 50/50. It also has no scroll or time goals. End those tests first (Tools → A/B Tests), then roll back.
3. **Tick "Keep data when the plugin is deleted"** on the plugin's screen, so the tests, counts and event log survive the delete.
4. **Keep the zip** of the version you are leaving, in case you want to return to it.

## Going back to the previous zip

1. Deactivate the current plugin (Plugins → Deactivate).
2. Delete it (Plugins → Delete). Because "Keep data" is ticked, the two tables and the event log stay in the database.
3. Upload the older zip (Plugins → Add Plugin → Upload Plugin) and activate it.
4. Open Tools → A/B Tests and check that your tests are listed with the status you expect.

There is no downgrade step. The older copy reads the tables as they are. If it does not know a column, it ignores that column (the share is the one added in v0.2).

If the release has no older zip, which is the case for the first release, the rollback is step 1 and step 2 without step 3: the plugin is gone and your site shows the original page (see "What turning it off stops" below).

## What the plugin leaves in the database

Everything below is per site. On a multisite network, each site has its own copy.

**Tables** (with your table prefix, for example `wp_`):

- `{prefix}perfab_tests`: your tests, their goal, share, planned sample and status.
- `{prefix}perfab_counts`: the counts for each test.

**Options:**

- `perfab_db_version`: the version of the tables.
- `perfab_pages`: the map of which page carries which test.
- `perfab_state`: the time and result of the last check, and any table error.
- `perfab_keep_data`: whether "Keep data" is ticked.
- `perfab_events`: the event log, the last 1,000 entries kept for 30 days. Each entry holds a test number, a status change or a purged page's id. It holds no address, user agent or visitor detail.
- `perfab_lock_check`: a short-lived lock while the check runs.

**Scheduled job:** one recurring job named `perfab_check`, every 15 minutes. It runs on Action Scheduler (in the group `perfab`) when that is installed, and on WP-Cron otherwise.

**Not touched:** your posts and pages, including the block's markup and the CSS classes you added. The plugin writes no post meta, no transients and no cookies.

## What turning it off stops

**Deactivating** stops the 15-minute job and nothing else:

- Counting stops. Nothing is counted while the plugin is off.
- A page with a block shows version A, because the block saves version B as hidden.
- A page with class-marked versions shows both versions, because the plugin's style is not printed.
- Your tests and counts stay in the database. Running tests resume when you activate the plugin again.

**Deleting** the plugin, with "Keep data" not ticked:

- Drops both tables.
- Deletes the options listed above, the event log and the `perfab_keep_data` option.
- Removes the job and its Action Scheduler group.

**Deleting** with "Keep data" ticked:

- Keeps both tables, the event log and `perfab_keep_data`.
- Deletes the other options and the job, as above. Reinstalling and activating rebuilds the map from your tests.

Before you delete the plugin, remove class-marked versions from your pages. Otherwise both versions show.

## Checks

- Deactivate and delete work the same on each site of a network, one site at a time.
- A deleted plugin's tables cannot be recovered after "Keep data" is off. Keep a database backup before you delete.
