<?php
/**
 * Covers Admin\Report: a test's page (SPEC F6, F8).
 *
 * @package Performant\AbTesting
 */

namespace Performant\AbTesting\Tests\Admin;

use Performant\AbTesting\Admin\Report;
use Performant\AbTesting\Clock;
use Performant\AbTesting\Lifecycle;
use Performant\AbTesting\Tests;
use Performant\AbTesting\Transitions;
use WP_UnitTestCase;

/**
 * Real tables are needed, as in ScreenTest.
 */
class ReportTest extends WP_UnitTestCase {

	private const NOW = 1798000000;

	private const COUNTS = array(
		'view_a' => 1240,
		'conv_a' => 130,
		'view_b' => 1198,
		'conv_b' => 150,
	);

	public function set_up() {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->wipe();
		$this->set_permalink_structure( '/%postname%/' );
		Lifecycle::install();
		Clock::freeze( self::NOW );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down() {
		Clock::freeze( null );
		$this->wipe();
		parent::tear_down();
	}

	private function wipe(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS `' . Lifecycle::tests_table() . '`, `' . Lifecycle::counts_table() . '`' ); // phpcs:ignore WordPress.DB
		foreach ( array( 'perfab_pages', 'perfab_db_version', 'perfab_state' ) as $name ) {
			delete_option( $name );
		}
	}

	/**
	 * A test on a new page, moved to a status, with counts.
	 *
	 * @param string              $status The status.
	 * @param int                 $ago    Seconds since it started.
	 * @param array<string,int>   $counts Metric to count.
	 * @param array<string,mixed> $fields Other fields for the status change.
	 * @param array<string,mixed> $goal   Goal and goal_target for the test.
	 */
	private function make( string $status, int $ago, array $counts, array $fields = array(), array $goal = array() ): int {
		$post = self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'Pricing',
			)
		);
		$id   = Tests::create(
			array_merge(
				array(
					'name'        => 'Pricing headline',
					'page'        => get_permalink( $post ),
					'goal'        => 'click',
					'goal_target' => '',
					'rate'        => '10',
					'lift'        => '25',
				),
				$goal
			)
		);
		$this->assertIsInt( $id );
		if ( 'draft' !== $status ) {
			$this->assertTrue( Tests::update_status( $id, 'draft', $status, array_merge( array( 'started' => gmdate( 'Y-m-d H:i:s', self::NOW - $ago ) ), $fields ) ) );
		}
		global $wpdb;
		foreach ( $counts as $metric => $n ) {
			$wpdb->insert( // phpcs:ignore WordPress.DB
				Lifecycle::counts_table(),
				array(
					'test_id' => $id,
					'metric'  => $metric,
					'n'       => $n,
				)
			);
		}
		return $id;
	}

	private function output( int $id ): string {
		ob_start();
		Report::view( $id );
		return (string) ob_get_clean();
	}

	private function assert_no_rate( string $out ): void {
		$text = wp_strip_all_tags( $out );
		$this->assertStringNotContainsString( '%', $text );
		$this->assertDoesNotMatchRegularExpression( '/winner|better|leading/i', $text );
	}

	public function test_a_running_test_shows_counts_progress_and_estimate_without_a_rate(): void {
		$id  = $this->make( 'running', 10 * DAY_IN_SECONDS, self::COUNTS );
		$out = $this->output( $id );
		$this->assertStringContainsString( '<div class="wrap perfab">', $out );
		foreach ( array( '1,240', '130', '1,198', '150', 'A 1,240 · B 1,198 of 2,501', 'about 11 more days', 'Each version needs 2,501 page views', 'Back to all tests', 'Pricing' ) as $needle ) {
			$this->assertStringContainsString( $needle, $out );
		}
		$this->assert_no_rate( $out );

		$this->assertTrue( Transitions::end( $id ) );
		$out = $this->output( $id );
		$this->assertStringContainsString( 'A: 1,240 views, B: 1,198, of 2,501 each', $out );
		foreach ( array( '1,240', '130', '1,198', '150' ) as $needle ) {
			$this->assertStringContainsString( $needle, $out );
		}
		$this->assertStringContainsString( '<p class="perfab-result">', $out );
		$this->assertStringNotContainsString( '10.5', $out );
		$this->assertStringNotContainsString( '12.5', $out );
		$this->assert_no_rate( $out );
	}

	public function test_a_complete_test_with_a_verdict_shows_the_rates(): void {
		$counts = array(
			'view_a' => 2501,
			'conv_a' => 250,
			'view_b' => 2501,
			'conv_b' => 313,
		);
		$id     = $this->make(
			'complete',
			20 * DAY_IN_SECONDS,
			$counts,
			array(
				'result' => 'b_better',
				'ended'  => gmdate( 'Y-m-d H:i:s', self::NOW ),
			)
		);
		$this->assertStringContainsString( '12.5% against 10.0%', $this->output( $id ) );
	}

	public function test_a_scroll_goal_shows_its_depth_without_a_percent_sign(): void {
		$id  = $this->make(
			'running',
			3600,
			array(),
			array(),
			array(
				'goal'        => 'scroll',
				'goal_target' => '50',
			)
		);
		$out = $this->output( $id );
		$this->assertStringContainsString( 'Scroll depth, in percent of the page: 50', $out );
		$this->assertStringNotContainsString( 'page: 50%', $out );
	}

	public function test_no_estimate_before_a_day(): void {
		$id  = $this->make( 'running', 12 * HOUR_IN_SECONDS, self::COUNTS );
		$out = $this->output( $id );
		$this->assertStringNotContainsString( 'At this pace', $out );
		$this->assertStringNotContainsString( 'No page view has been counted yet.', $out );
	}

	public function test_a_share_of_30_shows_both_planned_samples_and_the_estimate(): void {
		$counts = array(
			'view_a' => 1240,
			'conv_a' => 130,
			'view_b' => 480,
			'conv_b' => 60,
		);
		$id     = $this->make( 'running', 10 * DAY_IN_SECONDS, $counts, array(), array( 'split' => '30' ) );
		$out    = $this->output( $id );
		$this->assertStringContainsString( 'A 1,240 · B 480 of 4,331 and 1,857', $out );
		$this->assertStringContainsString( 'about 29 more days', $out );
		$this->assert_no_rate( $out );
	}

	public function test_a_share_of_30_with_no_view_of_b_yet(): void {
		$id  = $this->make( 'running', 2 * DAY_IN_SECONDS, array( 'view_a' => 40 ), array(), array( 'split' => '30' ) );
		$out = $this->output( $id );
		$this->assertStringContainsString( 'A 40 · B 0 of 4,331 and 1,857', $out );
		$this->assertStringContainsString( 'No page view has been counted yet.', $out );
	}

	public function test_no_view_of_one_version_yet(): void {
		$id  = $this->make( 'running', 2 * DAY_IN_SECONDS, array( 'view_a' => 40 ) );
		$out = $this->output( $id );
		$this->assertStringContainsString( 'No page view has been counted yet.', $out );
		$this->assertStringNotContainsString( 'At this pace', $out );
	}

	public function test_an_unknown_test(): void {
		$out = $this->output( 999999 );
		$this->assertStringContainsString( 'Test not found.', $out );
		$this->assertStringContainsString( 'Back to all tests', $out );
	}

	public function test_a_draft_shows_the_settings_and_edit_only(): void {
		$id  = $this->make( 'draft', 0, array() );
		$out = $this->output( $id );
		$this->assertStringContainsString( 'action=edit&#038;test=' . $id, $out );
		$this->assertStringNotContainsString( 'perfab-counts', $out );
		$this->assert_no_rate( $out );
	}

	public function test_a_finished_page_has_the_buttons_and_the_text_and_a_running_page_has_none(): void {
		$id  = $this->make( 'running', 10 * DAY_IN_SECONDS, self::COUNTS );
		$out = $this->output( $id );
		foreach ( array( 'data-perfab-action="show"', 'data-perfab-action="reset"', 'data-perfab-action="delete"', 'When you have decided' ) as $needle ) {
			$this->assertStringNotContainsString( $needle, $out );
		}
		$this->assertTrue( Transitions::end( $id ) );
		$out = $this->output( $id );
		foreach ( array( 'data-perfab-action="show"', 'Show B to everyone', 'data-perfab-action="reset"', 'data-perfab-action="delete"', "When you have decided, delete the version you don't want from the page, then delete this test." ) as $needle ) {
			$this->assertStringContainsString( $needle, html_entity_decode( $out, ENT_QUOTES ) );
		}
	}

	public function test_the_settings_show_the_share_without_a_percent_sign(): void {
		$id  = $this->make( 'draft', 0, array(), array(), array( 'split' => '30' ) );
		$out = $this->output( $id );
		$this->assertMatchesRegularExpression( '/Share of page views that see B, in percent<\/th><td>30<\/td>/', $out );
		$this->assertStringContainsString( 'A needs 4,331 page views and B needs 1,857', $out );
		$this->assert_no_rate( $out );
	}
}
