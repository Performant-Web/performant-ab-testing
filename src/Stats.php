<?php
/**
 * The statistics of a test, as pure functions: the planned sample (SPEC F1) and the result (SPEC F6).
 *
 * @package Performant\AbTesting
 */

namespace Performant\AbTesting;

/**
 * Pure functions: no WordPress call, no database, no hook.
 */
final class Stats {

	/**
	 * (1.96 + 0.84)²: two-sided 5% significance and 80% power (SPEC §16).
	 */
	private const SAMPLE_FACTOR = 7.84;

	/**
	 * The smallest planned sample a version may have.
	 */
	private const SAMPLE_FLOOR = 100;

	/**
	 * The planned number of counted views per version, before a test starts.
	 *
	 * The rate is kept in tenths of a percent and the lift in whole percent, as F1 stores them.
	 * Returns null when the lifted rate would reach 100% or more, which F1 refuses. The raw value
	 * is rounded to 6 decimal places before ceil(), so floating-point noise cannot add one to a
	 * whole number.
	 *
	 * @param int $baseline_tenths The conversion rate now, in tenths of a percent (1 to 900).
	 * @param int $lift            The smallest lift worth finding, in percent (1 to 500).
	 * @return int|null The planned views per version, or null when p2 is 100% or more.
	 */
	public static function planned( int $baseline_tenths, int $lift ): ?int {
		$p1 = $baseline_tenths / 1000;
		$p2 = $p1 * ( 1 + $lift / 100 );
		if ( $p2 >= 1 ) {
			return null;
		}

		$variance = $p1 * ( 1 - $p1 ) + $p2 * ( 1 - $p2 );
		$raw      = self::SAMPLE_FACTOR * $variance / ( ( $p2 - $p1 ) ** 2 );

		return max( self::SAMPLE_FLOOR, (int) ceil( round( $raw, 6 ) ) );
	}

	/**
	 * The two-proportion statistic of SPEC F6: how far B's rate is from A's, in standard errors.
	 *
	 * Conversions above their views are read as the views. Null when a version has no views, or
	 * when the pooled rate is 0 or 1 (no spread to measure).
	 *
	 * @param int $na Views of A.
	 * @param int $xa Conversions of A.
	 * @param int $nb Views of B.
	 * @param int $xb Conversions of B.
	 * @return float|null The statistic, positive when B converted better.
	 */
	public static function z( int $na, int $xa, int $nb, int $xb ): ?float {
		if ( $na <= 0 || $nb <= 0 ) {
			return null;
		}

		$xa     = min( $xa, $na );
		$xb     = min( $xb, $nb );
		$pooled = ( $xa + $xb ) / ( $na + $nb );
		$spread = $pooled * ( 1 - $pooled ) * ( 1 / $na + 1 / $nb );
		if ( $spread <= 0 ) {
			return null;
		}

		return ( $xb / $nb - $xa / $na ) / sqrt( $spread );
	}

	/**
	 * The uneven-traffic statistic of SPEC F6: a chi-square of the two view counts against an even split.
	 *
	 * @param int $na Views of A.
	 * @param int $nb Views of B.
	 * @return float 0.0 when no views have been counted.
	 */
	public static function srm( int $na, int $nb ): float {
		$total = $na + $nb;
		if ( 0 === $total ) {
			return 0.0;
		}

		return ( ( $na - $nb ) ** 2 ) / (float) $total;
	}

	/**
	 * The result of a test (SPEC F6): the first matching line decides.
	 *
	 * A test that was stopped or ran out of time never gets a verdict, however its counts look,
	 * so that check comes first. Conversions are capped at their views, as z() does.
	 *
	 * @param string $status The test's status.
	 * @param int    $na     Views of A.
	 * @param int    $xa     Conversions of A.
	 * @param int    $nb     Views of B.
	 * @param int    $xb     Conversions of B.
	 * @return string One of the F6 slugs: early, srm, too_few, b_better, a_better, no_difference.
	 */
	public static function result( string $status, int $na, int $xa, int $nb, int $xb ): string {
		if ( in_array( $status, array( 'stopped', 'expired' ), true ) ) {
			return 'early';
		}

		if ( self::srm( $na, $nb ) > 10.828 ) {
			return 'srm';
		}

		$xa = min( $xa, $na );
		$xb = min( $xb, $nb );
		if ( min( $xa, $na - $xa, $xb, $nb - $xb ) < 5 ) {
			return 'too_few';
		}

		$z = self::z( $na, $xa, $nb, $xb );
		if ( null === $z ) {
			return 'too_few';
		}

		if ( $z > 1.96 ) {
			return 'b_better';
		}

		return $z < -1.96 ? 'a_better' : 'no_difference';
	}

	/**
	 * Days still needed at the pace so far (SPEC F6, the estimate).
	 *
	 * Null before a day has passed or while no view has been counted. The caller passes the
	 * smaller of the two view counts as $m.
	 *
	 * @param int   $planned The planned views per version.
	 * @param int   $m      The smaller view count so far.
	 * @param float $days   Days since the test started.
	 * @return int|null Whole days, 0 once the planned sample is reached.
	 */
	public static function estimate( int $planned, int $m, float $days ): ?int {
		if ( $days < 1 || $m <= 0 ) {
			return null;
		}

		if ( $m >= $planned ) {
			return 0;
		}

		$per_day = $m / $days;

		return (int) ceil( round( ( $planned - $m ) / $per_day, 6 ) );
	}
}
