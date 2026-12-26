<?php
/**
 * The text of each result of a test, from its numbers (SPEC F6, F8 for the list's first sentence).
 *
 * @package Performant\AbTesting
 */

namespace Performant\AbTesting;

/**
 * Pure functions: the caller passes the numbers; nothing is read from the database.
 *
 * Rates appear only in the three verdicts and in no_difference; the other texts never print a
 * rate (SPEC F6, Must never 5). The words "winner" and "leading" appear in no text.
 */
final class Verdict {

	/**
	 * The text of a result, with every number it names.
	 *
	 * @param string $result  An F6 slug: early, srm, too_few, b_better, a_better or no_difference.
	 * @param string $status  The test's status, which tells `early` apart by `expired`.
	 * @param int    $planned The planned views per version.
	 * @param int    $lift    The lift the test was sized for, in percent.
	 * @param int    $na      Views of A.
	 * @param int    $xa      Conversions of A.
	 * @param int    $nb      Views of B.
	 * @param int    $xb      Conversions of B.
	 * @param int    $split   B's share of page views, in percent.
	 * @return string The text, or an empty string for an empty or unknown result.
	 */
	public static function text( string $result, string $status, int $planned, int $lift, int $na, int $xa, int $nb, int $xb, int $split = 50 ): string {
		return match ( $result ) {
			'early'         => self::early( $status, $planned, $na, $nb, $split ),
			'srm'           => self::srm( $na, $nb ),
			'too_few'       => self::too_few( $xa, $xb ),
			'b_better'      => self::converted( 'B', $na, $xa, $nb, $xb ),
			'a_better'      => self::converted( 'A', $na, $xa, $nb, $xb ),
			'no_difference' => self::no_difference( $lift, $na, $xa, $nb, $xb ),
			default         => '',
		};
	}

	/**
	 * The first sentence of a result's text: what the list shows (SPEC F8).
	 *
	 * @param string $result  An F6 slug, as text().
	 * @param string $status  The test's status, as text().
	 * @param int    $planned The planned views per version.
	 * @param int    $lift    The lift in percent.
	 * @param int    $na      Views of A.
	 * @param int    $xa      Conversions of A.
	 * @param int    $nb      Views of B.
	 * @param int    $xb      Conversions of B.
	 * @param int    $split   B's share of page views, in percent.
	 * @return string The text up to and including its first full stop and space.
	 */
	public static function first_sentence( string $result, string $status, int $planned, int $lift, int $na, int $xa, int $nb, int $xb, int $split = 50 ): string {
		$text = self::text( $result, $status, $planned, $lift, $na, $xa, $nb, $xb, $split );
		$end  = strpos( $text, '. ' );

		return false === $end ? $text : substr( $text, 0, $end + 1 );
	}

	/**
	 * The text of `early`: the test stopped, or ran out of time, before its planned sample.
	 *
	 * @param string $status  `stopped` or `expired`.
	 * @param int    $planned The planned views per version.
	 * @param int    $na      Views of A.
	 * @param int    $nb      Views of B.
	 * @param int    $split   B's share of page views, in percent.
	 */
	private static function early( string $status, int $planned, int $na, int $nb, int $split ): string {
		$counts = self::counts_of_planned( $na, $nb, $planned, $split );

		if ( 'expired' === $status ) {
			return sprintf(
				/* translators: %s: the counts, "A: 1,240 views, B: 1,198, of 2,501 each". */
				__( 'Ran out of time before the planned sample (%s). No result is given, because stopping early finds differences that are not there.', 'performant-ab-testing' ),
				$counts
			);
		}

		return sprintf(
			/* translators: %s: the counts, "A: 1,240 views, B: 1,198, of 2,501 each". */
			__( 'Ended before the planned sample (%s). No result is given, because stopping early finds differences that are not there.', 'performant-ab-testing' ),
			$counts
		);
	}

	/**
	 * The text of `srm`: the two versions did not get equal traffic.
	 *
	 * @param int $na Views of A.
	 * @param int $nb Views of B.
	 */
	private static function srm( int $na, int $nb ): string {
		return sprintf(
			/* translators: %1$s: views of A, %2$s: views of B, both formatted as numbers. */
			__( 'The two versions did not get equal traffic (A: %1$s views, B: %2$s). A cache or an optimisation plugin is treating them differently, so no result is given.', 'performant-ab-testing' ),
			number_format_i18n( $na ),
			number_format_i18n( $nb )
		);
	}

	/**
	 * The text of `too_few`: not enough conversions to judge.
	 *
	 * @param int $xa Conversions of A.
	 * @param int $xb Conversions of B.
	 */
	private static function too_few( int $xa, int $xb ): string {
		return sprintf(
			/* translators: %1$s: conversions of A, %2$s: conversions of B, both formatted as numbers. */
			__( 'Too few conversions to judge (A: %1$s, B: %2$s). Each version needs at least 5 conversions and 5 views without one.', 'performant-ab-testing' ),
			number_format_i18n( $xa ),
			number_format_i18n( $xb )
		);
	}

	/**
	 * The text of a verdict that names B or A as the better version, with the better one's rate first.
	 *
	 * @param string $better `B` or `A`.
	 * @param int    $na     Views of A.
	 * @param int    $xa     Conversions of A.
	 * @param int    $nb     Views of B.
	 * @param int    $xb     Conversions of B.
	 */
	private static function converted( string $better, int $na, int $xa, int $nb, int $xb ): string {
		$rate_a = self::rate( $xa, $na );
		$rate_b = self::rate( $xb, $nb );
		$chance = __( 'If the two were really equal, a gap this size would turn up less than 1 time in 20.', 'performant-ab-testing' );

		if ( 'B' === $better ) {
			$first = sprintf(
				/* translators: %1$s: B's rate, %2$s: A's rate, both as percentages with one decimal place. */
				__( 'B converted better than A: %1$s against %2$s.', 'performant-ab-testing' ),
				$rate_b,
				$rate_a
			);
		} else {
			$first = sprintf(
				/* translators: %1$s: A's rate, %2$s: B's rate, both as percentages with one decimal place. */
				__( 'A, the original, converted better than B: %1$s against %2$s.', 'performant-ab-testing' ),
				$rate_a,
				$rate_b
			);
		}

		return $first . ' ' . $chance;
	}

	/**
	 * The text of `no_difference`: both rates, and the lift the test was sized for.
	 *
	 * @param int $lift The lift in percent.
	 * @param int $na   Views of A.
	 * @param int $xa   Conversions of A.
	 * @param int $nb   Views of B.
	 * @param int $xb   Conversions of B.
	 */
	private static function no_difference( int $lift, int $na, int $xa, int $nb, int $xb ): string {
		return sprintf(
			/* translators: %1$s: A's rate, %2$s: B's rate, %3$s: the lift in percent, e.g. "25%". */
			__( 'No difference was found: A %1$s, B %2$s. This test was sized to find a lift of %3$s or more. A smaller difference may exist.', 'performant-ab-testing' ),
			self::rate( $xa, $na ),
			self::rate( $xb, $nb ),
			number_format_i18n( $lift ) . '%'
		);
	}

	/**
	 * "A: 1,240 views, B: 1,198, of 2,501 each", the counts that the early texts name.
	 *
	 * @param int $na      Views of A.
	 * @param int $nb      Views of B.
	 * @param int $planned The planned views per version.
	 * @param int $split   B's share of page views, in percent.
	 */
	private static function counts_of_planned( int $na, int $nb, int $planned, int $split ): string {
		if ( 50 !== $split ) {
			return sprintf(
				/* translators: 1: views of A, 2: views of B, 3: the planned views for A, 4: the planned views for B; all formatted as numbers. */
				__( 'A: %1$s views, B: %2$s, of %3$s for A and %4$s for B', 'performant-ab-testing' ),
				number_format_i18n( $na ),
				number_format_i18n( $nb ),
				number_format_i18n( $planned ),
				number_format_i18n( Stats::planned_b( $planned, $split ) )
			);
		}

		return sprintf(
			/* translators: 1: views of A, 2: views of B, 3: the planned views per version; all formatted as numbers. */
			__( 'A: %1$s views, B: %2$s, of %3$s each', 'performant-ab-testing' ),
			number_format_i18n( $na ),
			number_format_i18n( $nb ),
			number_format_i18n( $planned )
		);
	}

	/**
	 * A conversion rate as a percentage with one decimal place. Conversions are capped at their views.
	 *
	 * @param int $x Conversions.
	 * @param int $n Views.
	 */
	private static function rate( int $x, int $n ): string {
		if ( $n <= 0 ) {
			return number_format_i18n( 0, 1 ) . '%';
		}

		return number_format_i18n( 100 * min( $x, $n ) / $n, 1 ) . '%';
	}
}
