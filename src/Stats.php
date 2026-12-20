<?php
/**
 * The statistics of a test, as pure functions. This file holds the planned sample only (SPEC F1).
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
}
