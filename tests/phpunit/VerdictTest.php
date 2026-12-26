<?php
/**
 * Covers Verdict (SPEC F6, the "Text shown" column; F8 the list's first sentence; P5, Must never 5).
 *
 * @package Performant\AbTesting
 */

namespace Performant\AbTesting\Tests;

use Performant\AbTesting\Verdict;
use WP_UnitTestCase;

/**
 * The text of each result, built from the test's numbers, and its first sentence.
 */
class VerdictTest extends WP_UnitTestCase {

	/**
	 * Text for a result, with the test's planned sample 2,501 and lift 25%.
	 *
	 * @param string $result The F6 slug.
	 * @param int    $na     Views of A.
	 * @param int    $xa     Conversions of A.
	 * @param int    $nb     Views of B.
	 * @param int    $xb     Conversions of B.
	 * @param string $status The test's status.
	 */
	private function text_for( string $result, int $na, int $xa, int $nb, int $xb, string $status = 'complete' ): string {
		return Verdict::text( $result, $status, 2501, 25, $na, $xa, $nb, $xb );
	}

	public function test_b_better_names_the_rates_with_the_better_version_first(): void {
		$this->assertSame(
			'B converted better than A: 12.5% against 10.0%. If the two were really equal, a gap this size would turn up less than 1 time in 20.',
			$this->text_for( 'b_better', 2501, 250, 2501, 313 )
		);
	}

	public function test_a_better_names_the_rates_with_a_first(): void {
		$this->assertStringStartsWith(
			'A, the original, converted better than B: 12.5% against 10.0%.',
			$this->text_for( 'a_better', 2501, 313, 2501, 250 )
		);
	}

	public function test_no_difference_gives_both_rates_and_the_lift_sized_for(): void {
		$text = $this->text_for( 'no_difference', 2501, 250, 2501, 270 );

		$this->assertSame(
			'No difference was found: A 10.0%, B 10.8%. This test was sized to find a lift of 25% or more. A smaller difference may exist.',
			$text
		);
	}

	public function test_early_for_a_stopped_test_gives_the_counts_and_no_rate(): void {
		$text = $this->text_for( 'early', 1240, 124, 1198, 120, 'stopped' );

		$this->assertStringStartsWith( 'Ended before the planned sample (A: 1,240 views, B: 1,198, of 2,501 each).', $text );
		$this->assertStringNotContainsString( '%', $text );
	}

	public function test_early_with_a_share_of_30_names_each_versions_planned_sample(): void {
		$text = Verdict::text( 'early', 'stopped', 4331, 25, 1240, 124, 480, 48, 30 );

		$this->assertStringStartsWith( 'Ended before the planned sample (A: 1,240 views, B: 480, of 4,331 for A and 1,857 for B).', $text );
		$this->assertStringNotContainsString( '%', $text );
		$this->assertStringStartsWith( 'Ran out of time before the planned sample', Verdict::text( 'early', 'expired', 4331, 25, 1240, 124, 480, 48, 30 ) );
		$this->assertStringContainsString( 'of 4,331 for A and 1,857 for B', Verdict::first_sentence( 'early', 'stopped', 4331, 25, 1240, 124, 480, 48, 30 ) );
	}

	public function test_early_for_an_expired_test_starts_with_ran_out_of_time(): void {
		$text = $this->text_for( 'early', 1240, 124, 1198, 120, 'expired' );

		$this->assertStringStartsWith( 'Ran out of time before the planned sample (A: 1,240 views, B: 1,198, of 2,501 each).', $text );
		$this->assertStringNotContainsString( '%', $text );
	}

	public function test_srm_names_the_views_and_no_rate(): void {
		$text = $this->text_for( 'srm', 2800, 280, 2501, 250 );

		$this->assertStringContainsString( '(A: 2,800 views, B: 2,501)', $text );
		$this->assertStringNotContainsString( '%', $text );
	}

	public function test_too_few_names_the_conversions_and_no_rate(): void {
		$text = $this->text_for( 'too_few', 2501, 3, 2501, 4 );

		$this->assertStringContainsString( '(A: 3, B: 4)', $text );
		$this->assertStringNotContainsString( '%', $text );
	}

	/**
	 * Only a verdict may show a rate, and no text of ours may say "winner" or "leading".
	 *
	 * @return array<string, array{string, int, int, int, int, string}>
	 */
	public static function texts_without_a_verdict(): array {
		return array(
			'early, stopped' => array( 'early', 1240, 124, 1198, 120, 'stopped' ),
			'early, expired' => array( 'early', 1240, 124, 1198, 120, 'expired' ),
			'srm'            => array( 'srm', 2800, 280, 2501, 250, 'complete' ),
			'too few'        => array( 'too_few', 2501, 3, 2501, 4, 'complete' ),
		);
	}

	/**
	 * Each text with a result, and no rate for those that have no verdict.
	 *
	 * @dataProvider texts_without_a_verdict
	 *
	 * @param string $result The F6 slug.
	 * @param int    $na     Views of A.
	 * @param int    $xa     Conversions of A.
	 * @param int    $nb     Views of B.
	 * @param int    $xb     Conversions of B.
	 * @param string $status The test's status.
	 */
	public function test_texts_without_a_verdict_have_no_rate_and_no_winner_word( string $result, int $na, int $xa, int $nb, int $xb, string $status ): void {
		$text = $this->text_for( $result, $na, $xa, $nb, $xb, $status );

		$this->assertStringNotContainsString( '%', $text );
		$this->assertDoesNotMatchRegularExpression( '/winner|leading|better/i', $text );
	}

	public function test_first_sentence_of_an_early_text_ends_at_its_first_full_stop(): void {
		$this->assertSame(
			'Ended before the planned sample (A: 1,240 views, B: 1,198, of 2,501 each).',
			Verdict::first_sentence( 'early', 'stopped', 2501, 25, 1240, 124, 1198, 120 )
		);
	}

	public function test_first_sentence_of_a_verdict_keeps_its_rates(): void {
		$this->assertSame(
			'B converted better than A: 12.5% against 10.0%.',
			Verdict::first_sentence( 'b_better', 'complete', 2501, 25, 2501, 250, 2501, 313 )
		);
	}

	public function test_an_empty_result_gives_an_empty_text(): void {
		$this->assertSame( '', Verdict::text( '', 'running', 2501, 25, 0, 0, 0, 0 ) );
		$this->assertSame( '', Verdict::first_sentence( '', 'running', 2501, 25, 0, 0, 0, 0 ) );
	}
}
