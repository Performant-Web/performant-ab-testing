<?php
/**
 * Covers Admin\Editor: the address fields read left to right in every locale.
 *
 * @package Performant\AbTesting
 */

namespace Performant\AbTesting\Tests\Admin;

use Performant\AbTesting\Admin\Editor;
use Performant\AbTesting\Lifecycle;
use Performant\AbTesting\Tests;
use WP_UnitTestCase;

/**
 * Real tables are needed, as in ScreenTest.
 */
class EditorTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->wipe();
		$this->set_permalink_structure( '/%postname%/' );
		Lifecycle::install();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down() {
		remove_all_filters( 'query' );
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

	private function draft(): int {
		$post_id = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$id      = Tests::create(
			array(
				'name'        => 'Pricing',
				'page'        => get_permalink( $post_id ),
				'goal'        => 'link',
				'goal_target' => '/thanks/',
				'rate'        => '10',
				'lift'        => '25',
			)
		);
		$this->assertIsInt( $id );
		return $id;
	}

	/**
	 * The opening tags of every input on the edit screen, keyed by id.
	 *
	 * @return array<string,string>
	 */
	private function inputs_by_id(): array {
		ob_start();
		Editor::edit_view( $this->draft() );
		$out = (string) ob_get_clean();
		preg_match_all( '/<input\b[^>]*>/', $out, $matches );
		$by_id = array();
		foreach ( $matches[0] as $tag ) {
			preg_match( '/\bid="([^"]*)"/', $tag, $id );
			$by_id[ $id[1] ?? '' ] = $tag;
		}
		return $by_id;
	}

	public function test_five_goals_and_a_scroll_draft_shows_its_target_row(): void {
		$post_id = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$id      = Tests::create(
			array(
				'name'        => 'Scroller',
				'page'        => get_permalink( $post_id ),
				'goal'        => 'scroll',
				'goal_target' => '50',
				'rate'        => '10',
				'lift'        => '25',
			)
		);
		$this->assertIsInt( $id );
		ob_start();
		Editor::edit_view( $id );
		$out = (string) ob_get_clean();
		$this->assertSame( 5, preg_match_all( '/<input type="radio" name="goal"/', $out ) );
		$this->assertDoesNotMatchRegularExpression( '/id="perfab-goal-target-row" hidden/', $out );
		$this->assertStringContainsString( '>Scroll depth, in percent of the page</label>', $out );
		$this->assertStringContainsString( 'can&#039;t be scrolled', $out );
		$this->assertStringContainsString( 'different heights', $out );
	}

	public function test_page_address_and_link_address_read_left_to_right(): void {
		$inputs = $this->inputs_by_id();
		$this->assertStringContainsString( 'dir="ltr"', $inputs['perfab-page'] ?? '' );
		$this->assertStringContainsString( 'dir="ltr"', $inputs['perfab-goal_target'] ?? '' );
	}

	public function test_no_other_input_sets_a_direction(): void {
		foreach ( $this->inputs_by_id() as $id => $tag ) {
			if ( in_array( $id, array( 'perfab-page', 'perfab-goal_target' ), true ) ) {
				continue;
			}
			$this->assertStringNotContainsString( 'dir=', $tag, "Input $id should not set a direction." );
		}
	}

	private function edit_output( array $over ): string {
		$post_id = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$id      = Tests::create(
			array_merge(
				array(
					'name'        => 'Pricing',
					'page'        => get_permalink( $post_id ),
					'goal'        => 'click',
					'goal_target' => '',
					'rate'        => '10',
					'lift'        => '25',
				),
				$over
			)
		);
		ob_start();
		Editor::edit_view( $id );
		return (string) ob_get_clean();
	}

	public function test_the_form_has_the_share_field_and_the_planned_sample_reads_by_share(): void {
		$out = $this->edit_output( array( 'split' => '30' ) );
		$this->assertStringContainsString( 'Share of page views that see B, in percent', $out );
		$this->assertMatchesRegularExpression( '/name="split"[^>]*value="30"/', $out );
		$this->assertStringContainsString( 'A needs 4,331 page views and B needs 1,857', $out );
		$even = $this->edit_output( array() );
		$this->assertMatchesRegularExpression( '/name="split"[^>]*value="50"/', $even );
		$this->assertStringContainsString( 'Each version needs 2,501 page views', $even );
	}

	public function test_a_new_test_shows_50(): void {
		ob_start();
		Editor::new_view();
		$this->assertMatchesRegularExpression( '/name="split"[^>]*value="50"/', (string) ob_get_clean() );
	}
}
