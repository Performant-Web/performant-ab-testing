<?php
/**
 * Covers Clock.
 *
 * @package Performant\AbTesting
 */

namespace Performant\AbTesting\Tests;

use Performant\AbTesting\Clock;
use WP_UnitTestCase;

/**
 * Freezing and unfreezing the time.
 */
class ClockTest extends WP_UnitTestCase {

	public function tear_down() {
		Clock::freeze( null );
		parent::tear_down();
	}

	public function test_freeze_sets_now_and_mysql(): void {
		Clock::freeze( 1700000000 );
		$this->assertSame( 1700000000, Clock::now() );
		$this->assertSame( '2023-11-14 22:13:20', Clock::mysql() );
	}

	public function test_freeze_null_returns_to_real_time(): void {
		Clock::freeze( 1700000000 );
		Clock::freeze( null );
		$this->assertEqualsWithDelta( time(), Clock::now(), 2 );
	}
}
