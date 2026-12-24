<?php
/**
 * Test-only fixture for tests/e2e/admin-visual.spec.ts (#85). tests/ never ships (.distignore).
 *
 * The spec copies this file into the tests site's wp-content/mu-plugins, and removes it and the option
 * afterwards (the pilot's approach, performant-activity-log #100). While it is there:
 *
 * - Right-to-left without a language pack: while the option perfab_e2e_rtl is 1, WordPress's locale and
 *   its styles say rtl, so `<html dir="rtl">` and core's -rtl.css stylesheets load.
 * - The plugin's Clock reads PERFAB_E2E_NOW, so the estimate and the status line are the same on every run.
 *   Playwright runs one worker, so no other spec sees the frozen time.
 * - perfab_e2e_seed() (called through `wp eval`) makes the spec's three tests with fixed numbers.
 *
 * @package Performant\AbTesting
 */

// phpcs:disable Universal.Files.SeparateFunctionsFromOO -- a test-only file.

const PERFAB_E2E_NOW = 1764590400; // 2025-12-01 12:00:00 UTC.

add_action(
	'plugins_loaded',
	static function () {
		if ( class_exists( '\Performant\AbTesting\Clock' ) ) {
			\Performant\AbTesting\Clock::freeze( PERFAB_E2E_NOW );
		}
	},
	0
);

add_action(
	'init',
	static function () {
		if ( '1' !== (string) get_option( 'perfab_e2e_rtl', '' ) ) {
			return;
		}
		$GLOBALS['wp_locale']->text_direction = 'rtl';
		wp_styles()->text_direction           = 'rtl';
	}
);

/**
 * The spec's three tests on one page: a draft, a running test four days in, a complete test with B better.
 * Prints their ids as JSON: draft, running, complete.
 *
 * @param int $post_id The page they test.
 */
function perfab_e2e_seed( int $post_id ): void {
	global $wpdb;
	$link    = (string) get_permalink( $post_id );
	$day     = DAY_IN_SECONDS;
	$tests   = array(
		'draft'    => array( 'Visual draft', '5', '20', array(), array() ),
		'running'  => array( 'Visual running', '10', '25', array( 'started' => PERFAB_E2E_NOW - 4 * $day ), array( 1240, 130, 1198, 150 ) ),
		'complete' => array( 'Visual complete', '10', '25', array( 'started' => PERFAB_E2E_NOW - 30 * $day, 'ended' => PERFAB_E2E_NOW - 2 * $day, 'result' => 'b_better' ), array( 2900, 290, 2910, 380 ) ),
	);
	$ids     = array();
	foreach ( $tests as $status => list( $name, $rate, $lift, $times, $counts ) ) {
		$id = \Performant\AbTesting\Tests::create(
			array(
				'name' => $name,
				'page' => $link,
				'goal' => 'click',
				'rate' => $rate,
				'lift' => $lift,
			)
		);
		if ( is_wp_error( $id ) ) {
			WP_CLI::error( $id->get_error_message() );
		}
		$fields = array();
		foreach ( $times as $key => $value ) {
			$fields[ $key ] = is_int( $value ) ? gmdate( 'Y-m-d H:i:s', $value ) : $value;
		}
		if ( 'complete' === $status ) {
			\Performant\AbTesting\Tests::update_status( $id, 'draft', 'running', array( 'started' => $fields['started'] ) );
			\Performant\AbTesting\Tests::update_status( $id, 'running', 'complete', $fields );
		} elseif ( 'running' === $status ) {
			\Performant\AbTesting\Tests::update_status( $id, 'draft', 'running', $fields );
		}
		foreach ( array_combine( array( 'view_a', 'conv_a', 'view_b', 'conv_b' ), $counts ?: array( 0, 0, 0, 0 ) ) as $metric => $n ) {
			if ( $n > 0 ) {
				$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					\Performant\AbTesting\Lifecycle::counts_table(),
					array(
						'test_id' => $id,
						'metric'  => $metric,
						'n'       => $n,
					)
				);
			}
		}
		$ids[ $status ] = $id;
	}
	echo wp_json_encode( $ids );
}
