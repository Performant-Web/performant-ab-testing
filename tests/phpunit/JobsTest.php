<?php
/**
 * Covers the check: F5's table, the lock, errors and the query budget (SPEC F5, §10).
 *
 * @package Performant\AbTesting
 */

namespace Performant\AbTesting\Tests;

use Performant\AbTesting\Admin\Screen;
use Performant\AbTesting\Clock;
use Performant\AbTesting\Core\Events;
use Performant\AbTesting\Core\Jobs as Schedule;
use Performant\AbTesting\Counts;
use Performant\AbTesting\Jobs;
use Performant\AbTesting\Lifecycle;
use Performant\AbTesting\Stats;
use Performant\AbTesting\Tests;
use WP_Error;
use WP_UnitTestCase;

/**
 * Real tables are needed, as in TransitionsTest.
 */
class JobsTest extends WP_UnitTestCase {

	private const NOW = 1800000000;

	public function set_up() {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->wipe();
		Lifecycle::install();
		Clock::freeze( self::NOW );
	}

	public function tear_down() {
		remove_all_filters( 'query' );
		remove_all_filters( 'perfab_max_days' );
		Clock::freeze( null );
		Schedule::unlock( 'check' );
		Schedule::unschedule( Lifecycle::CHECK_HOOK );
		$this->wipe();
		parent::tear_down();
	}

	private function wipe(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS `' . Lifecycle::tests_table() . '`, `' . Lifecycle::counts_table() . '`' ); // phpcs:ignore WordPress.DB
		foreach ( array( 'perfab_pages', 'perfab_db_version', 'perfab_state', Events::OPTION ) as $name ) {
			delete_option( $name );
		}
	}

	private function running( int $planned, int $views_a, int $views_b, int $post = 0, int $age = 3600 ): int {
		global $wpdb;
		$post = 0 !== $post ? $post : self::factory()->post->create( array( 'post_type' => 'page' ) );
		$now  = gmdate( 'Y-m-d H:i:s', self::NOW );
		// phpcs:ignore WordPress.DB
		$wpdb->insert(
			Lifecycle::tests_table(),
			array(
				'post_id'  => $post,
				'status'   => 'running',
				'planned'  => $planned,
				'started'  => gmdate( 'Y-m-d H:i:s', self::NOW - $age ),
				'created'  => $now,
				'modified' => $now,
			)
		);
		$id = (int) $wpdb->insert_id;
		$this->set_counts( $id, $views_a, $views_b );
		Tests::rebuild_map();
		return $id;
	}

	private function set_counts( int $id, int $views_a, int $views_b ): void {
		global $wpdb;
		foreach ( array(
			'view_a' => $views_a,
			'view_b' => $views_b,
		) as $metric => $n ) {
			// phpcs:ignore WordPress.DB
			$wpdb->insert(
				Lifecycle::counts_table(),
				array(
					'test_id' => $id,
					'metric'  => $metric,
					'n'       => $n,
				)
			);
		}
	}

	public function test_the_planned_sample_needs_both_versions() {
		$id = $this->running( 2501, 2501, 2499 );
		$this->assertTrue( Jobs::check() );
		$this->assertSame( 'running', Tests::get( $id )['status'] );

		$this->set_counts_to( $id, 2501, 2501 );
		$purged = 0;
		add_action(
			'perfab_page_changed',
			static function () use ( &$purged ) {
				++$purged;
			}
		);
		$this->assertTrue( Jobs::check() );
		$test = Tests::get( $id );
		$this->assertSame( 'complete', $test['status'] );
		$this->assertNotEmpty( $test['ended'] );
		$this->assertSame( Stats::result( 'complete', 2501, 0, 2501, 0 ), $test['result'] );
		$this->assertStringEndsWith( ":$id:ca", get_option( 'perfab_pages' ) );
		$this->assertSame( 1, $purged );
	}

	private function set_counts_to( int $id, int $a, int $b ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB
		$wpdb->query( $wpdb->prepare( 'UPDATE `' . Lifecycle::counts_table() . "` SET n = %d WHERE test_id = %d AND metric = 'view_a'", $a, $id ) );
		// phpcs:ignore WordPress.DB
		$wpdb->query( $wpdb->prepare( 'UPDATE `' . Lifecycle::counts_table() . "` SET n = %d WHERE test_id = %d AND metric = 'view_b'", $b, $id ) );
	}

	private function set_split( int $id, int $split ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB
		$wpdb->update( Lifecycle::tests_table(), array( 'split' => $split ), array( 'id' => $id ) );
	}

	public function test_a_share_of_30_needs_b_planned_sample() {
		$id = $this->running( 4331, 4331, 1856 );
		$this->set_split( $id, 30 );
		Jobs::check();
		$this->assertSame( 'running', Tests::get( $id )['status'] );

		$this->set_counts_to( $id, 4331, 1857 );
		Jobs::check();
		$test = Tests::get( $id );
		$this->assertSame( 'complete', $test['status'] );
		$this->assertSame( Stats::result( 'complete', 4331, 0, 1857, 0, 30 ), $test['result'] );
	}

	public function test_a_share_of_30_with_a_50_50_split_of_views_completes_as_srm() {
		$id = $this->running( 2800, 2800, 1500 );
		$this->set_split( $id, 30 );
		$this->set_counts_to( $id, 2800, 1500 );
		Jobs::check();
		$test = Tests::get( $id );
		$this->assertSame( 'complete', $test['status'] );
		$this->assertSame( 'srm', $test['result'] );
	}

	public function test_a_share_of_30_with_views_on_30_70_is_not_srm() {
		// Views that match a 30% share must not read as SRM. Judged against 50/50 they would, so this fails if the share is dropped.
		$id = $this->running( 2800, 2800, 1200 );
		$this->set_split( $id, 30 );
		$this->set_counts_to( $id, 2800, 1200 );
		Jobs::check();
		$test = Tests::get( $id );
		$this->assertSame( 'complete', $test['status'] );
		$this->assertSame( Stats::result( 'complete', 2800, 0, 1200, 0, 30 ), $test['result'] );
		$this->assertNotSame( 'srm', $test['result'] );
	}

	public function test_shares_30_50_and_70_cost_the_same_queries() {
		$count = function ( array $splits ): int {
			global $wpdb;
			$wpdb->query( 'DELETE FROM `' . Lifecycle::tests_table() . '`' ); // phpcs:ignore WordPress.DB
			foreach ( $splits as $split ) {
				$this->set_split( $this->running( 8146, 1, 1 ), $split );
			}
			$queries = 0;
			$filter  = static function ( $sql ) use ( &$queries ) {
				++$queries;
				return $sql;
			};
			add_filter( 'query', $filter );
			Jobs::check();
			remove_filter( 'query', $filter );
			return $queries;
		};
		$count( array( 50 ) ); // Warms the options and the schedule, which the first check reads once.
		$this->assertSame( $count( array( 50, 50, 50 ) ), $count( array( 30, 50, 70 ) ) );
	}

	public function test_planned_of_100_with_99_keeps_running() {
		$id = $this->running( 100, 100, 99 );
		Jobs::check();
		$this->assertSame( 'running', Tests::get( $id )['status'] );
	}

	public function test_expires_after_the_limit_only() {
		$edge = $this->running( 8146, 900, 900, 0, 90 * DAY_IN_SECONDS );
		Jobs::check();
		$this->assertSame( 'running', Tests::get( $edge )['status'] );

		Clock::freeze( self::NOW + 60 );
		Jobs::check();
		$test = Tests::get( $edge );
		$this->assertSame( 'expired', $test['status'] );
		$this->assertSame( 'early', $test['result'] );
	}

	public function test_max_days_is_clamped_to_seven() {
		add_filter( 'perfab_max_days', static fn() => 3 );
		$this->assertSame( 7, Jobs::max_days() );
		$id = $this->running( 8146, 10, 10, 0, 5 * DAY_IN_SECONDS );
		Jobs::check();
		$this->assertSame( 'running', Tests::get( $id )['status'] );
		add_filter( 'perfab_max_days', static fn() => 9999 );
		$this->assertSame( 365, Jobs::max_days() );
	}

	public function test_a_trashed_or_deleted_page_stops_the_test() {
		$trashed = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'trash',
			)
		);
		$deleted = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$a       = $this->running( 8146, 1, 1, $trashed );
		$b       = $this->running( 8146, 1, 1, $deleted );
		wp_delete_post( $deleted, true );

		Jobs::check();
		foreach ( array( $a, $b ) as $id ) {
			$test = Tests::get( $id );
			$this->assertSame( 'stopped', $test['status'] );
			$this->assertSame( 'early', $test['result'] );
		}
	}

	public function test_a_held_lock_skips_the_reads_and_the_screen_still_renders() {
		$this->running( 8146, 1, 1 );
		$this->assertTrue( Schedule::lock( 'check' ) );
		$reads = 0;
		add_filter(
			'query',
			static function ( $sql ) use ( &$reads ) {
				if ( str_contains( $sql, 'perfab_tests' ) || str_contains( $sql, 'perfab_counts' ) || str_contains( $sql, 'SELECT ID, post_status' ) ) {
					++$reads;
				}
				return $sql;
			}
		);
		$result = Jobs::check();
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'perfab_check_busy', $result->get_error_code() );
		$this->assertSame( 0, $reads );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		set_current_screen( 'tools_page_' . Screen::SLUG );
		ob_start();
		Screen::render();
		$this->assertStringContainsString( 'A/B Tests', ob_get_clean() );
	}

	public function test_a_database_error_is_stored_once_and_cleared() {
		$id   = $this->running( 8146, 1, 1 );
		$fail = static function ( $sql ) {
			return str_contains( $sql, 'perfab_counts' ) ? 'SELECT nope FROM nowhere' : $sql;
		};
		global $wpdb;
		$wpdb->suppress_errors( true );
		add_filter( 'query', $fail );
		$result = Jobs::check();
		remove_filter( 'query', $fail );
		$wpdb->suppress_errors( false );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'running', Tests::get( $id )['status'] );
		$state = get_option( 'perfab_state' );
		$this->assertNotEmpty( $state['check_error'] );
		$this->assertSame( gmdate( 'Y-m-d H:i:s', self::NOW ), $state['check_error_time'] );
		$this->assertSame( 'error', $state['last_result'] );
		$failed = array_filter( Events::last( 100 ), static fn( $e ) => 'check_failed' === $e['kind'] );
		$this->assertCount( 1, $failed );

		$this->assertTrue( Jobs::check() );
		$state = get_option( 'perfab_state' );
		$this->assertArrayNotHasKey( 'check_error', $state );
		$this->assertArrayNotHasKey( 'check_error_time', $state );
		$this->assertSame( 'ok', $state['last_result'] );
	}

	public function test_the_query_budget_holds_for_100_running_tests() {
		for ( $i = 0; $i < 100; $i++ ) {
			$this->running( 8146, 1, 1 );
		}
		$reads  = 0;
		$others = 0;
		global $wpdb;
		add_filter(
			'query',
			static function ( $sql ) use ( &$reads, &$others, $wpdb ) {
				$is_read = ( str_contains( $sql, 'perfab_tests' ) || str_contains( $sql, 'perfab_counts' ) || str_contains( $sql, $wpdb->posts ) )
					&& ! str_contains( $sql, $wpdb->options );
				$is_read ? ++$reads : ++$others;
				return $sql;
			}
		);
		$this->assertTrue( Jobs::check() );
		$this->assertSame( 3, $reads );
		$this->assertLessThanOrEqual( 5, $others );
	}

	public function test_the_query_budget_holds_for_100_running_tests_of_mixed_shares() {
		global $wpdb;
		$shares = array( 30, 50, 70 );
		for ( $i = 0; $i < 100; $i++ ) {
			$this->set_split( $this->running( 8146, 1, 1 ), $shares[ $i % 3 ] );
		}
		$reads  = 0;
		$others = 0;
		add_filter(
			'query',
			static function ( $sql ) use ( &$reads, &$others, $wpdb ) {
				$is_read = ( str_contains( $sql, 'perfab_tests' ) || str_contains( $sql, 'perfab_counts' ) || str_contains( $sql, $wpdb->posts ) )
					&& ! str_contains( $sql, $wpdb->options );
				$is_read ? ++$reads : ++$others;
				return $sql;
			}
		);
		$this->assertTrue( Jobs::check() );
		// SPEC §10: three reads, no test changes, so only the run's own bookkeeping (at most 7).
		$this->assertSame( 3, $reads );
		$this->assertLessThanOrEqual( 7, $others );
	}

	public function test_a_check_that_completes_all_100_tests_stays_in_budget() {
		global $wpdb;
		for ( $i = 0; $i < 100; $i++ ) {
			$this->running( 8146, 8146, 8146 );
		}
		$reads    = 0;
		$others   = 0;
		$writing  = false;
		$tests_in = Lifecycle::tests_table();
		add_filter(
			'query',
			static function ( $sql ) use ( &$reads, &$others, &$writing, $wpdb, $tests_in ) {
				// The three reads come first; from the first look at a single test on, each statement belongs to a test's own four.
				$writing = $writing || str_contains( $sql, 'WHERE id =' ) || 0 === strpos( ltrim( $sql ), 'UPDATE `' . $tests_in . '`' );
				$is_read = ! $writing
					&& ( str_contains( $sql, 'perfab_tests' ) || str_contains( $sql, 'perfab_counts' ) || str_contains( $sql, $wpdb->posts ) )
					&& ! str_contains( $sql, $wpdb->options );
				$is_read ? ++$reads : ++$others;
				return $sql;
			}
		);
		$this->assertTrue( Jobs::check() );
		$this->assertSame( 3, $reads );
		// SPEC §10: at most 4 a test (the conditional update, the map's read and write, the event-log write),
		// plus at most 7 a run for the lock (3), the event log's first read, the state write and the one has-running read.
		$this->assertLessThanOrEqual( 4 * 100 + 7, $others );
		$this->assertGreaterThanOrEqual( 4 * 100, $others );
		$complete = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM `' . Lifecycle::tests_table() . "` WHERE status = 'complete'" ); // phpcs:ignore WordPress.DB
		$this->assertSame( 100, $complete );
	}

	public function test_a_check_that_moves_the_last_running_test_unschedules_the_job() {
		$id = $this->running( 100, 100, 100 );
		Schedule::schedule( Lifecycle::CHECK_HOOK );
		$this->assertTrue( Jobs::check() );
		$this->assertSame( 'complete', Tests::get( $id )['status'] );
		$this->assertFalse( Schedule::is_scheduled( Lifecycle::CHECK_HOOK ) );
	}

	public function test_a_check_that_leaves_a_test_running_keeps_the_job() {
		$done    = $this->running( 100, 100, 100 );
		$running = $this->running( 100, 1, 1 );
		Schedule::schedule( Lifecycle::CHECK_HOOK );
		$this->assertTrue( Jobs::check() );
		$this->assertSame( 'complete', Tests::get( $done )['status'] );
		$this->assertSame( 'running', Tests::get( $running )['status'] );
		$this->assertTrue( Schedule::is_scheduled( Lifecycle::CHECK_HOOK ) );
	}
}
