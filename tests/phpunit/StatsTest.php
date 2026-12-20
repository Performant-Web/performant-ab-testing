<?php
/**
 * Covers Stats::planned() (SPEC F1, the planned sample row).
 *
 * @package Performant\AbTesting
 */

namespace Performant\AbTesting\Tests;

use Performant\AbTesting\Stats;
use WP_UnitTestCase;

/**
 * The planned sample per version: the worked figures of F1.
 */
class StatsTest extends WP_UnitTestCase {

	/**
	 * Figures from SPEC F1 (rate in tenths of a percent, lift in percent).
	 *
	 * @return array<string, array{int, int, ?int}>
	 */
	public static function planned_figures(): array {
		return array(
			'10 and 25 gives 2,501'                 => array( 100, 25, 2501 ),
			'5 and 20 gives 8,146'                  => array( 50, 20, 8146 ),
			'20 and 50 gives 291'                   => array( 200, 50, 291 ),
			'40 and 100 is raised to the floor 100' => array( 400, 100, 100 ),
			'60 and 70 takes the rate over 100%'    => array( 600, 70, null ),
			'50 and 100 makes p2 exactly 1'         => array( 500, 100, null ),
			'10 and 100 is a whole number, 196'     => array( 100, 100, 196 ),
			'2.5 and 200 is a whole number, 294'    => array( 25, 200, 294 ),
		);
	}

	/**
	 * Each F1 figure comes out exactly.
	 *
	 * @dataProvider planned_figures
	 *
	 * @param int      $baseline_tenths The rate in tenths of a percent.
	 * @param int      $lift            The lift in percent.
	 * @param int|null $expected        The planned views per version, or null.
	 */
	public function test_planned_matches_the_spec_figures( int $baseline_tenths, int $lift, ?int $expected ): void {
		$this->assertSame( $expected, Stats::planned( $baseline_tenths, $lift ) );
	}

	public function test_planned_never_goes_below_one_hundred(): void {
		$this->assertGreaterThanOrEqual( 100, Stats::planned( 400, 100 ) );
	}
}
