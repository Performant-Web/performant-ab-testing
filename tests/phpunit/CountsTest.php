<?php
/**
 * Covers Counts: add 1 in one query, the seven reads, delete, and the refusal of unknown metrics (SPEC F4, §9, §10).
 *
 * @package Performant\AbTesting
 */

namespace Performant\AbTesting\Tests;

use Performant\AbTesting\Counts;
use Performant\AbTesting\Lifecycle;
use WP_Error;
use WP_UnitTestCase;

/**
 * Real tables are needed, as in LifecycleTest.
 */
class CountsTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->wipe();
		Lifecycle::install();
	}

	public function tear_down() {
		remove_all_filters( 'query' );
		$this->wipe();
		parent::tear_down();
	}

	private function wipe(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS `' . Lifecycle::tests_table() . '`, `' . Lifecycle::counts_table() . '`' ); // phpcs:ignore WordPress.DB
		foreach ( array( 'perfab_pages', 'perfab_db_version', 'perfab_state' ) as $name ) {
			delete_option( $name );
		}
	}

	private function queries(): int {
		global $wpdb;
		return (int) $wpdb->num_queries;
	}

	private function zeros(): array {
		return array_fill_keys( Counts::METRICS, 0 );
	}

	public function test_three_adds_count_three_and_leave_the_other_metrics_at_zero() {
		Counts::add( 57, 'view_b' );
		Counts::add( 57, 'view_b' );
		Counts::add( 57, 'view_b' );

		$this->assertSame( array_replace( $this->zeros(), array( 'view_b' => 3 ) ), Counts::for_test( 57 ) );
	}

	public function test_each_add_runs_exactly_one_query() {
		$before = $this->queries();
		Counts::add( 57, 'view_a' );
		$this->assertSame( 1, $this->queries() - $before );

		$before = $this->queries();
		Counts::add( 57, 'view_a' );
		$this->assertSame( 1, $this->queries() - $before );
	}

	public function test_unknown_metric_is_refused_without_a_query() {
		$before = $this->queries();
		$this->assertFalse( Counts::add( 57, 'clicks' ) );
		$this->assertSame( 0, $this->queries() - $before );
		$this->assertSame( $this->zeros(), Counts::for_test( 57 ) );
	}

	public function test_every_metric_is_accepted() {
		foreach ( Counts::METRICS as $metric ) {
			$this->assertTrue( Counts::add( 4, $metric ), $metric );
		}
		$expected = array_fill_keys( Counts::METRICS, 1 );
		$this->assertSame( $expected, Counts::for_test( 4 ) );
	}

	public function test_count_stops_at_the_column_maximum_without_an_error() {
		global $wpdb;
		Counts::add( 57, 'conv_a' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Sets the row to the column's maximum, which only a direct write can do.
		$wpdb->update(
			Lifecycle::counts_table(),
			array( 'n' => 4294967295 ),
			array(
				'test_id' => 57,
				'metric'  => 'conv_a',
			)
		);

		$this->assertTrue( Counts::add( 57, 'conv_a' ) );
		$this->assertSame( '', (string) $wpdb->last_error );
		$this->assertSame( 4294967295, Counts::for_test( 57 )['conv_a'] );
	}

	public function test_many_tests_are_read_in_one_query() {
		Counts::add( 3, 'view_a' );
		Counts::add( 7, 'view_b' );
		Counts::add( 7, 'view_b' );

		$before = $this->queries();
		$rows   = Counts::for_tests( array( 3, 7, 9 ) );
		$this->assertSame( 1, $this->queries() - $before );

		$this->assertSame( array( 3, 7, 9 ), array_keys( $rows ) );
		$this->assertSame( 1, $rows[3]['view_a'] );
		$this->assertSame( 2, $rows[7]['view_b'] );
		$this->assertSame( $this->zeros(), $rows[9] );
	}

	public function test_an_empty_list_of_tests_runs_no_query() {
		$before = $this->queries();
		$this->assertSame( array(), Counts::for_tests( array() ) );
		$this->assertSame( 0, $this->queries() - $before );
	}

	public function test_delete_removes_one_test_and_keeps_the_others() {
		Counts::add( 3, 'view_a' );
		Counts::add( 7, 'view_a' );

		$this->assertTrue( Counts::delete_for_test( 3 ) );

		$this->assertSame( $this->zeros(), Counts::for_test( 3 ) );
		$this->assertSame( 1, Counts::for_test( 7 )['view_a'] );
	}

	public function test_clear_stale_zeroes_one_test_in_one_query() {
		$stale = array(
			3 => 3,
			7 => 2,
		);
		foreach ( $stale as $id => $n ) {
			for ( $i = 0; $i < $n; $i++ ) {
				Counts::add( $id, 'stale' );
			}
		}
		Counts::add( 3, 'view_a' );

		$before = $this->queries();
		$this->assertTrue( Counts::clear_stale( 3 ) );
		$this->assertSame( 1, $this->queries() - $before );

		$this->assertSame( 0, Counts::for_test( 3 )['stale'] );
		$this->assertSame( 1, Counts::for_test( 3 )['view_a'] );
		$this->assertSame( 2, Counts::for_test( 7 )['stale'] );
	}

	public function test_reads_return_an_error_when_the_table_is_missing() {
		global $wpdb;
		$wpdb->query( 'DROP TABLE `' . Lifecycle::counts_table() . '`' ); // phpcs:ignore WordPress.DB

		// The failing statements print their errors; the test checks the return values instead.
		$shown = $wpdb->suppress_errors( true );
		$read  = Counts::for_test( 57 );
		$this->assertInstanceOf( WP_Error::class, $read );
		$this->assertSame( 'perfab_db_error', $read->get_error_code() );

		$this->assertInstanceOf( WP_Error::class, Counts::for_tests( array( 57 ) ) );
		$this->assertFalse( Counts::add( 57, 'view_a' ) );
		$this->assertFalse( Counts::delete_for_test( 57 ) );
		$wpdb->suppress_errors( $shown );
	}
}
