<?php
/**
 * Test-only: the large product fixture (SPEC §12). tests/ never ships (.distignore).
 *
 * Run with `wp eval-file tests/e2e/fixtures/large.php` to build it, or with the argument `clean` to remove
 * it: 100 published pages and 100 running tests (shares cycling 30, 50, 70), one per page, with counts in the millions and every test
 * below its planned sample. Tests are written through Tests::create() so the map is real; status, start and
 * counts go straight to the tables, as the lab's seed-test does.
 *
 * @package Performant\AbTesting
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals, WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- a test-only file.

use Performant\AbTesting\Lifecycle;
use Performant\AbTesting\Stats;
use Performant\AbTesting\Tests;

const PERFAB_LARGE_PREFIX = 'Large fixture ';

/**
 * Remove every page, test and count row the fixture made, then rebuild the map.
 */
function perfab_large_clean(): void {
	global $wpdb;
	$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM `' . Lifecycle::tests_table() . '` WHERE name LIKE %s', $wpdb->esc_like( PERFAB_LARGE_PREFIX ) . '%' ) );
	foreach ( $ids as $id ) {
		Tests::delete( (int) $id );
		$wpdb->delete( Lifecycle::counts_table(), array( 'test_id' => (int) $id ) );
	}
	$pages = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'page' AND post_title LIKE %s", $wpdb->esc_like( PERFAB_LARGE_PREFIX ) . '%' ) );
	foreach ( $pages as $page ) {
		wp_delete_post( (int) $page, true );
	}
	Tests::rebuild_map();
}

/**
 * Build the fixture: 100 pages, 100 running tests, counts of 2,000,000 views and 2,000 conversions a version.
 */
function perfab_large_build(): void {
	global $wpdb;
	$planned = Stats::planned( 1, 1 );
	$now     = gmdate( 'Y-m-d H:i:s' );
	$started = gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS );
	for ( $i = 1; $i <= 100; $i++ ) {
		$page = wp_insert_post(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => PERFAB_LARGE_PREFIX . $i,
			)
		);
		$id   = Tests::create(
			array(
				'name'        => PERFAB_LARGE_PREFIX . $i,
				'page'        => (string) get_permalink( $page ),
				'goal'        => 'click',
				'goal_target' => '',
				'rate'        => '0.1',
				'lift'        => '1',
			)
		);
		if ( is_wp_error( $id ) ) {
			WP_CLI::error( $id->get_error_message() );
		}
		$wpdb->update(
			Lifecycle::tests_table(),
			array(
				'status'   => 'running',
				// Shares cycle 30, 50, 70 by ascending id (the ids rise with $i).
				'split'    => array( 30, 50, 70 )[ ( $i - 1 ) % 3 ],
				'started'  => $started,
				'modified' => $now,
			),
			array( 'id' => $id )
		);
		foreach ( array(
			'view_a' => 2000000,
			'view_b' => 2000000,
			'conv_a' => 2000,
			'conv_b' => 2000,
		) as $metric => $n ) {
			$wpdb->replace(
				Lifecycle::counts_table(),
				array(
					'test_id' => $id,
					'metric'  => $metric,
					'n'       => $n,
				)
			);
		}
	}
	Tests::rebuild_map();
	WP_CLI::log( 'planned ' . $planned );
}

if ( isset( $args ) && in_array( 'clean', $args, true ) ) {
	perfab_large_clean();
} else {
	perfab_large_clean();
	perfab_large_build();
}
