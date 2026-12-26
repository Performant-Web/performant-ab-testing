<?php
/**
 * Covers Status::header(): every line of the SPEC F8 table, in order.
 *
 * @package Performant\AbTesting
 */

namespace Performant\AbTesting\Tests;

use Performant\AbTesting\Status;
use WP_UnitTestCase;

/**
 * The pure function: tests and counts in, one line out.
 */
class StatusTest extends WP_UnitTestCase {

	private const NOW = 1800000000;

	/**
	 * A test row started $minutes ago.
	 *
	 * @param int    $id      The id.
	 * @param string $status  The status.
	 * @param int    $minutes Minutes since it started.
	 * @return array<string,mixed>
	 */
	private function test_row( int $id, string $status = 'running', int $minutes = 10 ): array {
		return array(
			'id'      => $id,
			'name'    => 'Test ' . $id,
			'post_id' => 0,
			'status'  => $status,
			'planned' => 2501,
			'started' => gmdate( 'Y-m-d H:i:s', self::NOW - $minutes * 60 ),
		);
	}

	/**
	 * A state option with both errors.
	 *
	 * @param string $table The table error.
	 * @param string $check The check error.
	 * @return array<string,string>
	 */
	private static function state( string $table, string $check ): array {
		return array(
			'table_error' => $table,
			'check_error' => $check,
		);
	}

	/**
	 * A set of counts, for the cases with several.
	 *
	 * @param int $view_a  Views of A.
	 * @param int $view_b  Views of B.
	 * @param int $late    Late.
	 * @param int $missing Missing.
	 * @param int $stale   Stale.
	 * @return array<string,int>
	 */
	private static function c( int $view_a = 0, int $view_b = 0, int $late = 0, int $missing = 0, int $stale = 0 ): array {
		return compact( 'view_a', 'view_b', 'late', 'missing', 'stale' );
	}

	/**
	 * Counts with overrides.
	 *
	 * @param array<string,int> $set Metrics to set.
	 * @return array<string,int>
	 */
	private function counts( array $set = array() ): array {
		return array_merge( array_fill_keys( array( 'view_a', 'view_b', 'conv_a', 'conv_b', 'late', 'missing', 'stale' ), 0 ), $set );
	}

	/**
	 * Run header() on tests keyed by id.
	 *
	 * @param array<int,array{0:array<string,mixed>,1:array<string,int>}> $pairs Test and counts pairs.
	 * @param array<string,mixed>                                         $state The state option.
	 * @param int                                                         $max   The test cap.
	 * @return array{colour:string,text:string,stale_ids:int[]}
	 */
	private function header( array $pairs, array $state = array(), int $max = 100 ): array {
		$tests  = array();
		$counts = array();
		foreach ( $pairs as $pair ) {
			$tests[]                        = $pair[0];
			$counts[ (int) $pair[0]['id'] ] = $pair[1];
		}
		return Status::header( $tests, $counts, $state, self::NOW, $max, 90 );
	}

	/**
	 * One case for each line, with a running test where one is needed.
	 *
	 * @return array<string,array{0:array,1:array,2:string,3:string}>
	 */
	public static function lines(): array {
		return array(
			'table'   => array( array(), array( 'table_error' => 'Boom' ), 'red', 'The plugin\'s tables could not be created: Boom' ),
			'check'   => array( array(), array( 'check_error' => 'Gone' ), 'red', 'The automatic check failed: Gone. Tests may not stop on time until it works. It is tried again every 15 minutes and each time this screen opens; if this line stays, ask your host about the error.' ),
			'missing' => array( array( 'missing' => 5 ), array(), 'red', 'The two versions of "Test 1" were not found on Page not found. Add the A/B Test block there, or the classes perfab-1-a and perfab-1-b.' ),
			'late'    => array( self::c( late: 30, view_a: 200, view_b: 210 ), array(), 'amber', '30 page views of "Test 1" were left out, because the test\'s script ran too late. An optimisation plugin is delaying or combining it. Exclude the inline script with the id perfab-js from JavaScript delay, defer and combine.' ),
			'nocount' => array( array(), array(), 'amber', 'No page view of "Test 1" has been counted since it started. Open the page in a private window and look for perfab-js in its source. If it isn\'t there, clear your page cache.', 60 ),
			'uneven'  => array( self::c( view_a: 2800, view_b: 2501 ), array(), 'amber', 'The two versions of "Test 1" are not getting equal traffic (A: 2,800, B: 2,501). A cache or an optimisation plugin is treating them differently.' ),
			'green'   => array( self::c( view_a: 5, view_b: 5 ), array(), 'green', '1 test running.' ),
		);
	}

	/**
	 * Each line gives its colour and text.
	 *
	 * @dataProvider lines
	 *
	 * @param array<string,int>   $set     Counts of test 1.
	 * @param array<string,mixed> $state    The state.
	 * @param string              $colour   Expected colour.
	 * @param string              $text     Expected text.
	 * @param int                 $minutes  Minutes since it started.
	 */
	public function test_each_line( array $set, array $state, string $colour, string $text, int $minutes = 10 ): void {
		$header = array() === $set && array() !== $state ? $this->header( array(), $state ) : $this->header( array( array( $this->test_row( 1, 'running', $minutes ), $this->counts( $set ) ) ), $state );
		$this->assertSame( $colour, $header['colour'] );
		$this->assertSame( $text, $header['text'] );
	}

	public function test_stale_names_lowest_and_lists_both(): void {
		$header = $this->header(
			array(
				array( $this->test_row( 7, 'complete' ), $this->counts( array( 'stale' => 2 ) ) ),
				array( $this->test_row( 3, 'stopped' ), $this->counts( array( 'stale' => 3 ) ) ),
			)
		);
		$this->assertSame( 'amber', $header['colour'] );
		$this->assertStringContainsString( '"Test 3": 3 page views since it ended.', $header['text'] );
		$this->assertStringEndsWith( '(and 1 more)', $header['text'] );
		$this->assertSame( array( 3, 7 ), $header['stale_ids'] );
	}

	public function test_slow_cap_and_grey(): void {
		$row  = $this->test_row( 1, 'running', 10 * 24 * 60 );
		$slow = $this->header( array( array( $row, $this->counts( self::c( view_a: 100, view_b: 100 ) ) ) ) );
		$this->assertSame( 'At this pace "Test 1" needs about 241 more days, and tests stop after 90. End it and pick a bigger lift or a busier page.', $slow['text'] );

		$cap = $this->header( array( array( $this->test_row( 1, 'complete' ), $this->counts() ) ), array(), 1 );
		$this->assertSame( array( 'amber', '1 tests is the limit. Delete a test you no longer need.' ), array( $cap['colour'], $cap['text'] ) );

		$grey = $this->header( array( array( $this->test_row( 1, 'draft' ), $this->counts() ) ) );
		$this->assertSame( array( 'grey', 'No test is running.' ), array( $grey['colour'], $grey['text'] ) );
		$this->assertSame( '2 tests running.', $this->header( array( array( $this->test_row( 1 ), $this->counts( array( 'view_a' => 1 ) ) ), array( $this->test_row( 2 ), $this->counts( array( 'view_a' => 1 ) ) ) ) )['text'] );
	}

	/**
	 * Each adjacent pair of the first lines: where both apply, the higher one's text is shown.
	 */
	public function test_higher_line_wins(): void {
		$tables_and_check = self::state( 'a', 'b' );
		$this->assertSame( 'The plugin\'s tables could not be created: a', $this->header( array(), $tables_and_check )['text'] );

		$missing_and_late = array( array( $this->test_row( 1 ), $this->counts( self::c( missing: 5, late: 30 ) ) ) );

		$check_and_missing = $this->header( $missing_and_late, self::state( '', 'x' ) );
		$this->assertSame( array( 'red', 'The automatic check failed: x. Tests may not stop on time until it works. It is tried again every 15 minutes and each time this screen opens; if this line stays, ask your host about the error.' ), array( $check_and_missing['colour'], $check_and_missing['text'] ) );

		$missing_over_late = $this->header( $missing_and_late );
		$this->assertSame( array( 'red', 'The two versions of "Test 1" were not found on Page not found. Add the A/B Test block there, or the classes perfab-1-a and perfab-1-b.' ), array( $missing_over_late['colour'], $missing_over_late['text'] ) );

		// Late and no-count cannot both hold: late needs 20 or more counted, and no-count needs every count at 0.
		$nocount_and_stale = $this->header(
			array(
				array( $this->test_row( 1, 'running', 120 ), $this->counts() ),
				array( $this->test_row( 2, 'stopped' ), $this->counts( array( 'stale' => 1 ) ) ),
			)
		);
		$this->assertSame( array( 'amber', 'No page view of "Test 1" has been counted since it started. Open the page in a private window and look for perfab-js in its source. If it isn\'t there, clear your page cache.' ), array( $nocount_and_stale['colour'], $nocount_and_stale['text'] ) );

		$stale_and_uneven = $this->header(
			array(
				array( $this->test_row( 1, 'running' ), $this->counts( self::c( view_a: 2800, view_b: 2501 ) ) ),
				array( $this->test_row( 2, 'stopped' ), $this->counts( array( 'stale' => 1 ) ) ),
			)
		);
		$this->assertSame( array( 'amber', 'A cached copy of Page not found is still running "Test 2": 1 page views since it ended. Clear your page cache and CDN, then press Check again.' ), array( $stale_and_uneven['colour'], $stale_and_uneven['text'] ) );
	}

	/**
	 * The traffic lines: uneven over slow, slow over the cap, the cap over the running line.
	 */
	public function test_higher_line_wins_on_traffic(): void {
		// 200 and 100 views is a split of 33, above 10.828. At this pace it would also need about 241 days, so slow applies too.
		$uneven_and_slow = $this->header( array( array( $this->test_row( 1, 'running', 10 * 24 * 60 ), $this->counts( self::c( view_a: 200, view_b: 100 ) ) ) ) );
		$this->assertSame( array( 'amber', 'The two versions of "Test 1" are not getting equal traffic (A: 200, B: 100). A cache or an optimisation plugin is treating them differently.' ), array( $uneven_and_slow['colour'], $uneven_and_slow['text'] ) );

		$slow_and_cap = $this->header( array( array( $this->test_row( 1, 'running', 10 * 24 * 60 ), $this->counts( self::c( view_a: 100, view_b: 100 ) ) ) ), array(), 1 );
		$this->assertSame( array( 'amber', 'At this pace "Test 1" needs about 241 more days, and tests stop after 90. End it and pick a bigger lift or a busier page.' ), array( $slow_and_cap['colour'], $slow_and_cap['text'] ) );

		$uneven_and_cap = $this->header( array( array( $this->test_row( 1 ), $this->counts( self::c( view_a: 2800, view_b: 2501 ) ) ) ), array(), 1 );
		$this->assertSame( array( 'amber', 'The two versions of "Test 1" are not getting equal traffic (A: 2,800, B: 2,501). A cache or an optimisation plugin is treating them differently.' ), array( $uneven_and_cap['colour'], $uneven_and_cap['text'] ) );

		$cap_and_green = $this->header( array( array( $this->test_row( 1 ), $this->counts( array( 'view_a' => 1 ) ) ) ), array(), 1 );
		$this->assertSame( array( 'amber', '1 tests is the limit. Delete a test you no longer need.' ), array( $cap_and_green['colour'], $cap_and_green['text'] ) );

		// Grey shows only when nothing runs, so it cannot hold beside a running test. The nearest case: a running test beside a draft, where green wins.
		$green_and_grey = $this->header( array( array( $this->test_row( 1 ), $this->counts( array( 'view_a' => 1 ) ) ), array( $this->test_row( 2, 'draft' ), $this->counts() ) ) );
		$this->assertSame( array( 'green', '1 test running.' ), array( $green_and_grey['colour'], $green_and_grey['text'] ) );
	}

	public function test_a_share_of_30_uses_its_own_expected_split_and_estimate(): void {
		$row            = $this->test_row( 1, 'running', 10 * 24 * 60 );
		$row['split']   = 30;
		$row['planned'] = 4331;
		$even           = $this->header( array( array( $row, $this->counts( self::c( view_a: 3000, view_b: 1290 ) ) ) ) );
		$this->assertStringNotContainsString( 'not getting equal traffic', $even['text'] );
		$uneven = $this->header( array( array( $row, $this->counts( self::c( view_a: 2800, view_b: 1500 ) ) ) ) );
		$this->assertStringContainsString( 'not getting equal traffic', $uneven['text'] );
		$slow = $this->header( array( array( $row, $this->counts( self::c( view_a: 100, view_b: 40 ) ) ) ), array(), 100 );
		$this->assertStringContainsString( 'At this pace "Test 1" needs about', $slow['text'] );
	}

	public function test_late_needs_more_than_five_percent(): void {
		$low = $this->header( array( array( $this->test_row( 1 ), $this->counts( self::c( late: 30, view_a: 600, view_b: 600 ) ) ) ) );
		$this->assertSame( 'green', $low['colour'] );
	}

	public function test_no_count_waits_an_hour(): void {
		$this->assertSame( 'green', $this->header( array( array( $this->test_row( 1, 'running', 59 ), $this->counts() ) ) )['colour'] );
		$this->assertSame( 'amber', $this->header( array( array( $this->test_row( 1, 'running', 60 ), $this->counts() ) ) )['colour'] );
	}
}
