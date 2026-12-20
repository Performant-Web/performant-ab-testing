<?php
/**
 * Jobs on Action Scheduler, with recording stubs.
 *
 * @package Performant\AbTesting
 */

namespace Performant\AbTesting\Tests\Core;

use Performant\AbTesting\Core\Jobs;
use WP_UnitTestCase;

/**
 * Runs in a separate process because the stubs define global functions.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class JobsActionSchedulerTest extends WP_UnitTestCase {

	public function test_schedule_and_unschedule_use_action_scheduler() {
		$GLOBALS['perfab_as_calls'] = array();
		// phpcs:disable
		eval(
			'function as_schedule_recurring_action( $t, $i, $h, $a = array(), $g = "" ) { $GLOBALS["perfab_as_calls"][] = array( "recurring", $t, $i, $h, $g ); return 1; }
			function as_has_scheduled_action( $h, $a = array(), $g = "" ) { return (bool) array_filter( $GLOBALS["perfab_as_calls"], function ( $c ) { return "recurring" === $c[0]; } ); }
			function as_unschedule_all_actions( $h, $a = array(), $g = "" ) { $GLOBALS["perfab_as_calls"][] = array( "unschedule", $h, $g ); }'
		);
		// phpcs:enable

		Jobs::schedule( 'perfab_check' );
		Jobs::schedule( 'perfab_check' );
		$recurring = array_values( array_filter( $GLOBALS['perfab_as_calls'], fn( $c ) => 'recurring' === $c[0] ) );
		$this->assertCount( 1, $recurring );
		$this->assertSame( 900, $recurring[0][2] );
		$this->assertSame( 'perfab_check', $recurring[0][3] );
		$this->assertSame( 'perfab', $recurring[0][4] );

		Jobs::unschedule( 'perfab_check' );
		$this->assertContains( array( 'unschedule', 'perfab_check', 'perfab' ), $GLOBALS['perfab_as_calls'] );
	}
}
