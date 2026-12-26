<?php
/**
 * Covers Stats::planned() (SPEC F1, the planned sample row) and the rest of Stats (SPEC F6, §9).
 *
 * @package Performant\AbTesting
 */

namespace Performant\AbTesting\Tests;

use Performant\AbTesting\Stats;
use WP_UnitTestCase;

/**
 * The planned sample per version: the worked figures of F1; z, srm, result and the estimate: F6.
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

	/**
	 * The F6 two-proportion statistic, to the three decimal places SPEC writes.
	 *
	 * @return array<string, array{int, int, int, int, float}>
	 */
	public static function z_figures(): array {
		return array(
			'B clearly better: 313 against 250'          => array( 2501, 250, 2501, 313, 2.818 ),
			'B only slightly better: 270 against 250'    => array( 2501, 250, 2501, 270, 0.927 ),
			'A clearly better: 313 against 250, swapped' => array( 2501, 313, 2501, 250, -2.818 ),
		);
	}

	/**
	 * Each F6 statistic comes out to the figure SPEC gives.
	 *
	 * @dataProvider z_figures
	 *
	 * @param int   $na       Views of A.
	 * @param int   $xa       Conversions of A.
	 * @param int   $nb       Views of B.
	 * @param int   $xb       Conversions of B.
	 * @param float $expected The statistic to three decimal places.
	 */
	public function test_z_matches_the_spec_figures( int $na, int $xa, int $nb, int $xb, float $expected ): void {
		$z = Stats::z( $na, $xa, $nb, $xb );

		$this->assertNotNull( $z );
		$this->assertSame( $expected, round( $z, 3 ) );
	}

	public function test_z_is_null_when_a_version_has_no_views(): void {
		$this->assertNull( Stats::z( 0, 0, 100, 5 ) );
		$this->assertNull( Stats::z( 100, 5, 0, 0 ) );
	}

	public function test_z_is_null_when_the_pooled_rate_is_0_or_1(): void {
		$this->assertNull( Stats::z( 100, 0, 100, 0 ) );
		$this->assertNull( Stats::z( 100, 100, 100, 100 ) );
	}

	public function test_z_reads_conversions_above_views_as_the_view_count(): void {
		$this->assertSame( Stats::z( 200, 200, 300, 30 ), Stats::z( 200, 300, 300, 30 ) );
	}

	/**
	 * The SRM statistic (SPEC F6, the uneven-traffic line).
	 */
	public function test_srm_matches_the_spec_figures(): void {
		$this->assertEqualsWithDelta( 16.865, Stats::srm( 2800, 2501 ), 0.0005 );
		$this->assertEqualsWithDelta( 7.614, Stats::srm( 2700, 2501 ), 0.0005 );
	}

	public function test_srm_is_zero_when_no_views_have_been_counted(): void {
		$this->assertSame( 0.0, Stats::srm( 0, 0 ) );
	}

	/**
	 * The first matching line of F6 decides the result.
	 *
	 * @dataProvider result_figures
	 *
	 * @param string $status   The test's status.
	 * @param int    $na       Views of A.
	 * @param int    $xa       Conversions of A.
	 * @param int    $nb       Views of B.
	 * @param int    $xb       Conversions of B.
	 * @param string $expected The slug of F6.
	 */
	public function test_result_is_the_first_matching_line( string $status, int $na, int $xa, int $nb, int $xb, string $expected ): void {
		$this->assertSame( $expected, Stats::result( $status, $na, $xa, $nb, $xb ) );
	}

	/**
	 * Every line of F6, with the counts SPEC uses for it.
	 *
	 * @return array<string, array{string, int, int, int, int, string}>
	 */
	public static function result_figures(): array {
		return array(
			'B better'                          => array( 'running', 2501, 250, 2501, 313, 'b_better' ),
			'no difference'                     => array( 'running', 2501, 250, 2501, 270, 'no_difference' ),
			'A better'                          => array( 'running', 2501, 313, 2501, 250, 'a_better' ),
			'uneven traffic is srm'             => array( 'running', 2800, 250, 2501, 313, 'srm' ),
			'a little uneven is not srm'        => array( 'running', 2700, 250, 2501, 313, 'b_better' ),
			'too few conversions'               => array( 'running', 2501, 3, 2501, 40, 'too_few' ),
			'srm comes before too few'          => array( 'running', 2800, 3, 2501, 40, 'srm' ),
			'stopped is early'                  => array( 'stopped', 2501, 250, 2501, 313, 'early' ),
			'expired is early'                  => array( 'expired', 2501, 250, 2501, 313, 'early' ),
			'early comes before srm'            => array( 'stopped', 2800, 250, 2501, 313, 'early' ),
			'no views is too few, not an error' => array( 'running', 0, 0, 0, 0, 'too_few' ),
		);
	}

	/**
	 * A conversion count above its view count is read as the view count.
	 */
	public function test_result_caps_conversions_at_views(): void {
		$this->assertSame(
			Stats::result( 'running', 200, 200, 300, 30 ),
			Stats::result( 'running', 200, 300, 300, 30 )
		);
	}

	/**
	 * The estimate of F6: days still needed at the pace so far.
	 *
	 * @dataProvider estimate_figures
	 *
	 * @param int      $planned  The planned views per version.
	 * @param int      $m        The smaller of the two view counts.
	 * @param float    $days     Days since the test started.
	 * @param int|null $expected The estimate, or null.
	 */
	public function test_estimate_follows_the_pace( int $planned, int $m, float $days, ?int $expected ): void {
		$this->assertSame( $expected, Stats::estimate_for( $planned, $planned, $m, $m, $days ) );
	}

	/**
	 * Estimate cases from the issue's acceptance criteria.
	 *
	 * @return array<string, array{int, int, float, ?int}>
	 */
	public static function estimate_figures(): array {
		return array(
			'1,198 of 2,501 in 10 days is 11 more' => array( 2501, 1198, 10.0, 11 ),
			'half a day is too early to estimate'  => array( 2501, 1198, 0.5, null ),
			'no views yet has no estimate'         => array( 2501, 0, 2.0, null ),
			'already past the planned sample is 0' => array( 2501, 2600, 2.0, 0 ),
		);
	}

	public function test_planned_and_planned_b_with_a_share(): void {
		$this->assertSame( 4331, Stats::planned( 100, 25, 30 ) );
		$this->assertSame( 1857, Stats::planned_b( 4331, 30 ) );
		$this->assertSame( 1717, Stats::planned( 100, 25, 70 ) );
		$this->assertSame( 4007, Stats::planned_b( 1717, 70 ) );
		$this->assertSame( 2501, Stats::planned( 100, 25, 50 ) );
		$this->assertSame( 2501, Stats::planned_b( 2501, 50 ) );
	}

	public function test_rate_40_lift_100_share_30_gives_234_and_101(): void {
		// Raw value 30.053333 is below 100 only after the third term: ceil( 100 × 70 ÷ 30 ) = 234 decides.
		$planned = Stats::planned( 400, 100, 30 );

		$this->assertSame( 234, $planned );
		$this->assertSame( 101, Stats::planned_b( $planned, 30 ) );
	}

	public function test_srm_and_result_with_a_share(): void {
		$this->assertEqualsWithDelta( 0.010, Stats::srm( 3000, 1290, 30 ), 0.0005 );
		$this->assertNotSame( 'srm', Stats::result( 'complete', 3000, 300, 1290, 129, 30 ) );
		$this->assertEqualsWithDelta( 48.837, Stats::srm( 2800, 1500, 30 ), 0.0005 );
		$this->assertSame( 'srm', Stats::result( 'complete', 2800, 280, 1500, 150, 30 ) );
		$this->assertEqualsWithDelta( 16.865, Stats::srm( 2800, 2501, 50 ), 0.0005 );
	}

	public function test_estimate_for_takes_the_slower_version(): void {
		$this->assertSame( 29, Stats::estimate_for( 4331, 1857, 1240, 480, 10.0 ) );
		$this->assertSame( 11, Stats::estimate_for( 2501, 2501, 1240, 1198, 10.0 ) );
		$this->assertNull( Stats::estimate_for( 4331, 1857, 1240, 480, 0.5 ) );
		$this->assertNull( Stats::estimate_for( 4331, 1857, 1240, 0, 10.0 ) );
	}
}
