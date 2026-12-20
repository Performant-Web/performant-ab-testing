<?php
/**
 * The event log: record, read the newest, retention and cap (CORE C6; SPEC F5, §9).
 *
 * @package Performant\AbTesting
 */

namespace Performant\AbTesting\Tests\Core;

use Performant\AbTesting\Core\Events;
use WP_UnitTestCase;

/**
 * One option, perfab_events, holding a list of entries, oldest first.
 */
class EventsTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		delete_option( 'perfab_events' );
	}

	public function tear_down() {
		delete_option( 'perfab_events' );
		parent::tear_down();
	}

	private function ago( int $days ): string {
		return gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
	}

	private function autoload_flag(): string {
		global $wpdb;
		return (string) $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", 'perfab_events' ) ); // phpcs:ignore WordPress.DB
	}

	public function test_recorded_transition_comes_back_with_its_keys() {
		$data = array(
			'test'   => 3,
			'from'   => 'running',
			'to'     => 'ended',
			'purged' => 12,
		);
		Events::record( 'transition', $data );

		$last = Events::last( 1 );
		$this->assertCount( 1, $last );
		$this->assertSame( 'transition', $last[0]['kind'] );
		$this->assertSame( $data, $last[0]['data'] );
		$this->assertMatchesRegularExpression( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $last[0]['time'] );
	}

	public function test_last_returns_newest_first() {
		Events::record( 'purge', array( 'n' => 1 ) );
		Events::record( 'purge', array( 'n' => 2 ) );
		Events::record( 'purge', array( 'n' => 3 ) );

		$last = Events::last( 2 );
		$this->assertSame( array( 3, 2 ), array_column( array_column( $last, 'data' ), 'n' ) );
	}

	public function test_cap_keeps_the_newest_1000() {
		for ( $i = 0; $i < 1001; $i++ ) {
			Events::record( 'purge', array( 'n' => $i ) );
		}

		$this->assertSame( 1000, Events::count() );
		$ns = array_column( array_column( Events::last( 1000 ), 'data' ), 'n' );
		$this->assertSame( 1000, $ns[0] );
		$this->assertSame( 1, end( $ns ) );
		$this->assertNotContains( 0, $ns );
	}

	public function test_entries_older_than_30_days_are_dropped_on_record() {
		update_option(
			'perfab_events',
			array(
				array(
					'time' => $this->ago( 31 ),
					'kind' => 'purge',
					'data' => array( 'n' => 'old' ),
				),
				array(
					'time' => $this->ago( 29 ),
					'kind' => 'purge',
					'data' => array( 'n' => 'kept' ),
				),
			),
			false
		);

		Events::record( 'purge', array( 'n' => 'new' ) );

		$ns = array_column( array_column( Events::last( 10 ), 'data' ), 'n' );
		$this->assertSame( array( 'new', 'kept' ), $ns );
	}

	public function test_missing_option_reads_as_no_entries_and_record_starts_a_list() {
		$this->assertSame( array(), Events::last( 5 ) );
		$this->assertSame( 0, Events::count() );

		Events::record( 'check_failed', array( 'error' => 'timeout' ) );

		$this->assertSame( 1, Events::count() );
		$this->assertSame( 'check_failed', Events::last( 1 )[0]['kind'] );
	}

	public function test_non_array_option_reads_as_no_entries() {
		update_option( 'perfab_events', 'garbage', false );

		$this->assertSame( array(), Events::last( 5 ) );
		$this->assertSame( 0, Events::count() );

		Events::record( 'purge', array( 'n' => 1 ) );
		$this->assertSame( 1, Events::count() );
	}

	public function test_option_is_not_autoloaded() {
		Events::record( 'purge', array( 'n' => 1 ) );

		$this->assertTrue( in_array( $this->autoload_flag(), array( 'no', 'off' ), true ) );
	}
}
