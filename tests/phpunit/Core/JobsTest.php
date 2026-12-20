<?php
/**
 * Jobs: the 15-minute schedule and the lock on WP-Cron.
 *
 * @package Performant\AbTesting
 */

namespace Performant\AbTesting\Tests\Core;

use Performant\AbTesting\Core\Jobs;
use WP_UnitTestCase;

/**
 * Covers CORE C5 (SPEC F5, §10).
 */
class JobsTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		Jobs::register();
		Jobs::unschedule( 'perfab_check' );
		Jobs::unlock( 'check' );
	}

	public function tear_down() {
		Jobs::unschedule( 'perfab_check' );
		Jobs::unlock( 'check' );
		parent::tear_down();
	}

	public function test_schedule_twice_leaves_one_event_every_900_seconds() {
		Jobs::schedule( 'perfab_check' );
		Jobs::schedule( 'perfab_check' );

		$this->assertTrue( Jobs::is_scheduled( 'perfab_check' ) );
		$events = array();
		foreach ( _get_cron_array() as $time => $hooks ) {
			if ( isset( $hooks['perfab_check'] ) ) {
				$events[ $time ] = $hooks['perfab_check'];
			}
		}
		$this->assertCount( 1, $events );
		$event = reset( $events );
		$event = reset( $event );
		$this->assertSame( 'perfab_15min', $event['schedule'] );
		$this->assertSame( 900, $event['interval'] );
		$this->assertGreaterThanOrEqual( time() + 890, (int) key( $events ) );
	}

	public function test_unschedule_leaves_none() {
		Jobs::schedule( 'perfab_check' );
		Jobs::unschedule( 'perfab_check' );
		$this->assertFalse( Jobs::is_scheduled( 'perfab_check' ) );
	}

	public function test_lock_is_exclusive_and_released() {
		$this->assertTrue( Jobs::lock( 'check' ) );
		$this->assertFalse( Jobs::lock( 'check' ) );
		Jobs::unlock( 'check' );
		$this->assertTrue( Jobs::lock( 'check' ) );
	}

	public function test_a_stale_lock_is_replaced() {
		update_option( 'perfab_lock_check', time() - 121, false );
		$this->assertTrue( Jobs::lock( 'check' ) );
		$this->assertGreaterThan( time() - 5, (int) get_option( 'perfab_lock_check' ) );
	}

	public function test_lock_is_not_autoloaded() {
		global $wpdb;
		Jobs::lock( 'check' );
		$autoload = $wpdb->get_var( "SELECT autoload FROM {$wpdb->options} WHERE option_name = 'perfab_lock_check'" ); // phpcs:ignore WordPress.DB
		$this->assertContains( $autoload, array( 'off', 'no' ) );
	}
}
