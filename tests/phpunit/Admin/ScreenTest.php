<?php
/**
 * Covers Admin\Screen: the list, its filter, empty states, cap and progress cell.
 *
 * @package Performant\AbTesting
 */

namespace Performant\AbTesting\Tests\Admin;

use Performant\AbTesting\Admin\Screen;
use Performant\AbTesting\Counts;
use Performant\AbTesting\Lifecycle;
use Performant\AbTesting\Tests;
use WP_UnitTestCase;

/**
 * Real tables are needed, as in TestsTest.
 */
class ScreenTest extends WP_UnitTestCase {

	private const EARLY = array(
		'view_a' => 1240,
		'conv_a' => 130,
		'view_b' => 1198,
		'conv_b' => 150,
	);

	private const BETTER = array(
		'view_a' => 2501,
		'conv_a' => 250,
		'view_b' => 2501,
		'conv_b' => 313,
	);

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
		remove_all_filters( 'perfab_max_tests' );
		$_GET = array();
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

	private function make( int $post_id = 0, string $name = 'Test', string $split = '' ): int {
		$post_id = $post_id ? $post_id : self::factory()->post->create( array( 'post_type' => 'page' ) );
		$id      = Tests::create(
			array(
				'name'        => $name,
				'page'        => get_permalink( $post_id ),
				'goal'        => 'click',
				'goal_target' => '',
				'rate'        => '10',
				'lift'        => '25',
				'split'       => $split,
			)
		);
		$this->assertIsInt( $id );
		return $id;
	}

	private function output(): string {
		ob_start();
		Screen::render();
		return (string) ob_get_clean();
	}

	public function test_no_tests_shows_the_empty_state_and_add_test(): void {
		$out = $this->output();
		$this->assertStringContainsString( 'No tests yet. Add a test, then mark the two versions on its page.', $out );
		$this->assertStringContainsString( 'Add test', $out );
	}

	public function test_the_keep_data_checkbox_shows_with_and_without_tests(): void {
		delete_option( 'perfab_keep_data' );
		$empty = $this->output();
		$this->assertStringContainsString( 'id="perfab-keep-data"', $empty );
		$this->assertStringContainsString( 'Keep data when the plugin is deleted', $empty );
		$this->assertDoesNotMatchRegularExpression( '/id="perfab-keep-data"[^>]*checked/', $empty );
		$this->make();
		$list = $this->output();
		$this->assertStringContainsString( 'id="perfab-keep-data"', $list );
		$this->assertDoesNotMatchRegularExpression( '/id="perfab-keep-data"[^>]*checked/', $list );
		update_option( 'perfab_keep_data', 1, false );
		$this->assertMatchesRegularExpression( '/id="perfab-keep-data"[^>]*checked/', $this->output() );
	}

	public function test_the_diagnostics_block_shows_with_and_without_tests(): void {
		foreach ( array( $this->output(), $this->make() ? $this->output() : '' ) as $out ) {
			$this->assertMatchesRegularExpression( '/<label for="perfab-diagnostics">/', $out );
			$this->assertMatchesRegularExpression( '/<textarea id="perfab-diagnostics"[^>]* readonly>/', $out );
			$this->assertStringContainsString( 'id="perfab-copy-diagnostics">Copy diagnostics</button>', $out );
		}
	}

	public function test_twenty_a_page_newest_first(): void {
		$ids = array();
		for ( $i = 1; $i <= 21; $i++ ) {
			$ids[] = $this->make( 0, "Row {$i}" );
		}
		$out = $this->output();
		$this->assertStringContainsString( 'Row 21', $out );
		$this->assertStringContainsString( 'Row 2<', $out );
		$this->assertStringNotContainsString( 'Row 1<', $out );
		$this->assertLessThan( strpos( $out, 'Row 20<' ), strpos( $out, 'Row 21<' ) );

		$_GET['paged'] = '2';
		$out           = $this->output();
		$this->assertSame( 1, substr_count( $out, '<strong>' ) );
		$this->assertStringContainsString( 'Row 1<', $out );
	}

	public function test_a_page_past_the_last_shows_the_last_page(): void {
		for ( $i = 1; $i <= 21; $i++ ) {
			$this->make( 0, "Row {$i}" );
		}
		$_GET['paged'] = '9';
		$out           = $this->output();
		$this->assertSame( 1, substr_count( $out, '<strong>' ) );
		$this->assertStringContainsString( 'Row 1<', $out );
		$this->assertStringContainsString( 'tablenav-pages', $out );
	}

	public function test_a_status_without_tests(): void {
		$this->make();
		$_GET['status'] = 'running';
		$this->assertStringContainsString( 'No tests with this status.', $this->output() );
	}

	public function test_the_cap_replaces_add_test(): void {
		add_filter( 'perfab_max_tests', fn() => 2 );
		$this->make();
		$this->make();
		$out = $this->output();
		$this->assertStringContainsString( '2 tests is the limit. Delete a test you no longer need.', $out );
		$this->assertStringNotContainsString( 'Add test', $out );
	}

	public function test_a_deleted_page(): void {
		$post = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$this->make( $post );
		wp_delete_post( $post, true );
		$this->assertStringContainsString( 'Page not found', $this->output() );
	}

	public function test_progress_shows_counts_and_no_percent(): void {
		$id = $this->make();
		Tests::update_status( $id, 'draft', 'running' );
		global $wpdb;
		$table = Lifecycle::counts_table();
		$wpdb->query( $wpdb->prepare( "INSERT INTO `{$table}` (test_id, metric, n) VALUES (%d, 'view_a', 1240), (%d, 'view_b', 1198)", $id, $id ) ); // phpcs:ignore WordPress.DB
		$out = $this->output();
		$this->assertStringContainsString( 'A 1,240 · B 1,198 of 2,501', $out );
		$this->assertStringNotContainsString( '%', $out );
	}

	public function test_progress_for_a_share_of_30_shows_both_planned_samples(): void {
		$id = $this->make( 0, 'Test', '30' );
		Tests::update_status( $id, 'draft', 'running' );
		global $wpdb;
		$table = Lifecycle::counts_table();
		$wpdb->query( $wpdb->prepare( "INSERT INTO `{$table}` (test_id, metric, n) VALUES (%d, 'view_a', 1240), (%d, 'view_b', 480)", $id, $id ) ); // phpcs:ignore WordPress.DB
		$this->assertStringContainsString( 'A 1,240 · B 480 of 4,331 and 1,857', $this->output() );
	}

	public function test_opening_the_screen_creates_the_tables(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS `' . Lifecycle::tests_table() . '`, `' . Lifecycle::counts_table() . '`' ); // phpcs:ignore WordPress.DB
		delete_option( 'perfab_db_version' );
		$this->output();
		$this->assertSame( Lifecycle::tests_table(), $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', Lifecycle::tests_table() ) ) ); // phpcs:ignore WordPress.DB
		$this->assertSame( Lifecycle::counts_table(), $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', Lifecycle::counts_table() ) ) ); // phpcs:ignore WordPress.DB
	}

	public function test_a_hundred_tests_run_eleven_queries_or_fewer(): void {
		$post = self::factory()->post->create( array( 'post_type' => 'page' ) );
		for ( $i = 0; $i < 100; $i++ ) {
			$this->make( $post );
		}
		global $wpdb;
		// WordPress's own admin request has loaded the theme by now; it is not ours to count.
		wp_get_theme()->get( 'Name' );
		$before = $wpdb->num_queries;
		$this->output();
		$this->assertLessThanOrEqual( 11, $wpdb->num_queries - $before );
	}

	public function test_admin_js_loads_on_our_screen_only(): void {
		wp_dequeue_script( 'perfab-admin' );
		Screen::enqueue( 'index.php' );
		Screen::enqueue( 'post.php' );
		$this->assertFalse( wp_script_is( 'perfab-admin', 'enqueued' ) );
		Screen::enqueue( 'tools_page_performant-ab-testing' );
		$this->assertTrue( wp_script_is( 'perfab-admin', 'enqueued' ) );
	}

	public function test_a_running_test_cannot_be_edited(): void {
		$id = $this->make();
		Tests::update_status( $id, 'draft', 'running' );
		$_GET['action'] = 'edit';
		$_GET['test']   = (string) $id;
		$out            = $this->output();
		$this->assertStringContainsString( 'Only a draft test can be edited.', $out );
		$this->assertStringNotContainsString( '<form', $out );

		$_GET['test'] = '99999';
		$this->assertStringContainsString( 'Test not found.', $this->output() );
	}

	public function test_the_new_form_hides_the_link_address_while_click_is_chosen(): void {
		$_GET['action'] = 'new';
		$out            = $this->output();
		$this->assertMatchesRegularExpression( '/<tr id="perfab-goal-target-row" hidden>/', $out );
		$this->assertStringContainsString( 'name="goal_target"', $out );
		$this->assertStringContainsString( 'This screen needs JavaScript to save a test.', $out );
	}

	public function test_a_draft_editor_view_shows_the_sample_and_the_classes_without_a_percent_or_verdict(): void {
		$id             = $this->make();
		$_GET['action'] = 'edit';
		$_GET['test']   = (string) $id;
		$out            = $this->output();
		$this->assertStringContainsString( 'Each version needs 2,501 page views', $out );
		foreach ( array( "perfab-{$id}-a", "perfab-{$id}-b", "perfab-goal-{$id}" ) as $class ) {
			$this->assertStringContainsString( 'value="' . $class . '"', $out );
		}
		$this->assertStringContainsString( "perfab_preview={$id}.a", $out );
		$this->assertStringContainsString( "perfab_preview={$id}.b", $out );
		$text = wp_strip_all_tags( $out );
		$this->assertStringNotContainsString( '%', $text );
		$this->assertDoesNotMatchRegularExpression( '/winner|leading/i', $text );
	}

	public function test_a_draft_row_has_start_and_a_running_row_has_end(): void {
		$draft = $this->make( 0, 'Draft one' );
		$out   = $this->output();
		$this->assertStringContainsString( 'data-perfab-action="start" data-perfab-id="' . $draft . '"', $out );
		$this->assertStringNotContainsString( 'data-perfab-action="end"', $out );

		Tests::update_status( $draft, 'draft', 'running' );
		$out = $this->output();
		$this->assertStringContainsString( 'data-perfab-action="end" data-perfab-id="' . $draft . '"', $out );
		$this->assertStringNotContainsString( 'data-perfab-action="start"', $out );
		$this->assertStringNotContainsString( '>Edit<', $out );
		$this->assertStringContainsString( 'Preview A', $out );
	}

	public function test_running_and_stopped_rows_have_view_and_a_draft_has_none(): void {
		$draft   = $this->make( 0, 'Draft one' );
		$running = $this->make( 0, 'Running one' );
		$stopped = $this->make( 0, 'Stopped one' );
		Tests::update_status( $running, 'draft', 'running' );
		Tests::update_status( $stopped, 'draft', 'stopped' );
		$out = $this->output();
		$this->assertStringContainsString( 'action=view&#038;test=' . $running . '">View<', $out );
		$this->assertStringContainsString( 'action=view&#038;test=' . $stopped . '">View<', $out );
		$this->assertStringNotContainsString( 'action=view&#038;test=' . $draft . '"', $out );

		$_GET['action'] = 'view';
		$_GET['test']   = (string) $running;
		$this->assertStringContainsString( 'A 0 · B 0 of 2,501', $this->output() );
	}

	public function test_the_started_notice_shows_only_for_a_running_test(): void {
		$text                   = 'Running. Open the page in a private window to see it. The first views appear here within a minute.';
		$id                     = $this->make();
		$_GET['perfab_started'] = (string) $id;
		$this->assertStringNotContainsString( $text, $this->output() );
		Tests::update_status( $id, 'draft', 'running' );
		$this->assertStringContainsString( $text, $this->output() );
		unset( $_GET['perfab_started'] );
		$this->assertStringNotContainsString( $text, $this->output() );
	}

	private function finish( int $id, string $status, string $result, string $shown = 'a', array $counts = array() ): void {
		global $wpdb;
		Tests::update_status(
			$id,
			'draft',
			$status,
			array(
				'started' => gmdate( 'Y-m-d H:i:s', 1798000000 - 20 * DAY_IN_SECONDS ),
				'ended'   => gmdate( 'Y-m-d H:i:s', 1798000000 ),
				'result'  => $result,
				'shown'   => $shown,
			)
		);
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
	}

	public function test_finished_rows_have_one_show_button_reset_and_delete(): void {
		$id = $this->make( 0, 'Done' );
		$this->finish( $id, 'complete', 'tie', 'a' );
		$out = $this->output();
		$this->assertStringContainsString( 'action=view&#038;test=' . $id . '">View<', $out );
		$this->assertStringContainsString( 'data-perfab-action="show" data-perfab-id="' . $id . '" data-perfab-version="b">Show B to everyone<', $out );
		$this->assertStringNotContainsString( 'Show A to everyone', $out );
		$this->assertStringContainsString( 'data-perfab-action="reset"', $out );
		$this->assertStringContainsString( 'data-perfab-action="delete"', $out );

		Tests::update_status( $id, 'complete', 'complete', array( 'shown' => 'b' ) );
		$out = $this->output();
		$this->assertStringContainsString( 'Show A to everyone', $out );
		$this->assertStringNotContainsString( 'Show B to everyone', $out );
	}

	public function test_a_draft_row_has_delete_and_a_running_row_has_no_show_reset_or_delete(): void {
		$draft = $this->make( 0, 'Draft one' );
		$out   = $this->output();
		$this->assertStringContainsString( 'data-perfab-action="delete" data-perfab-id="' . $draft . '"', $out );
		Tests::update_status( $draft, 'draft', 'running' );
		$out = $this->output();
		foreach ( array( 'show', 'reset', 'delete' ) as $action ) {
			$this->assertStringNotContainsString( 'data-perfab-action="' . $action . '"', $out );
		}
	}

	public function test_the_filter_counts_and_rows_newest_first_for_three_statuses(): void {
		$this->make( 0, 'Draft one' );
		$running = $this->make( 0, 'Running one' );
		$done    = $this->make( 0, 'Done one' );
		Tests::update_status( $running, 'draft', 'running' );
		$this->finish( $done, 'complete', 'tie' );
		$out = $this->output();
		$this->assertStringContainsString( 'All <span class="count">(3)</span>', $out );
		$this->assertStringContainsString( 'Draft <span class="count">(1)</span>', $out );
		$this->assertStringContainsString( 'Running <span class="count">(1)</span>', $out );
		$this->assertStringContainsString( 'Complete <span class="count">(1)</span>', $out );
		$this->assertStringContainsString( 'Stopped early <span class="count">(0)</span>', $out );
		$this->assertLessThan( strpos( $out, 'Running one' ), strpos( $out, 'Done one' ) );
		$this->assertLessThan( strpos( $out, 'Draft one' ), strpos( $out, 'Running one' ) );
	}

	public function test_the_result_column(): void {
		$stopped = $this->make( 0, 'Stopped one' );
		$this->finish( $stopped, 'stopped', 'early', 'a', self::EARLY );
		$out = $this->output();
		$this->assertStringContainsString( '>Result<', $out );
		$this->assertStringContainsString( 'Ended before the planned sample', $out );
		$this->assertStringNotContainsString( '%', wp_strip_all_tags( $out ) );

		$done = $this->make( 0, 'Done one' );
		$this->finish( $done, 'complete', 'b_better', 'a', self::BETTER );
		$this->assertStringContainsString( '12.5% against 10.0%', $this->output() );
	}
}
