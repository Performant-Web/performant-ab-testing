<?php
/**
 * Covers Cli's testable core: rows(), item() and exit_code() (SPEC F8, F6).
 *
 * @package Performant\AbTesting
 */

namespace Performant\AbTesting\Tests;

use Performant\AbTesting\Cli;
use Performant\AbTesting\Lifecycle;
use Performant\AbTesting\Tests;
use Performant\AbTesting\Transitions;
use Performant\AbTesting\Verdict;
use WP_UnitTestCase;

/**
 * Real tables, as in RestTest.
 */
class CliTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->wipe();
		$this->set_permalink_structure( '/%postname%/' );
		Lifecycle::install();
	}

	public function tear_down() {
		remove_all_filters( 'query' );
		$this->wipe();
		parent::tear_down();
	}

	private function wipe(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS `' . Lifecycle::tests_table() . '`, `' . Lifecycle::counts_table() . '`, `' . Lifecycle::tests_table() . '_x`' ); // phpcs:ignore WordPress.DB
		foreach ( array( 'perfab_pages', 'perfab_db_version', 'perfab_state', 'perfab_events' ) as $name ) {
			delete_option( $name );
		}
	}

	private function make( string $name = 'Test', string $title = 'Plain page' ): int {
		$post = self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => $title,
			)
		);
		$id   = Tests::create(
			array(
				'name'        => $name,
				'page'        => get_permalink( $post ),
				'goal'        => 'click',
				'goal_target' => '',
				'rate'        => '10',
				'lift'        => '25',
			)
		);
		$this->assertIsInt( $id );
		return $id;
	}

	private function set_count( int $id, string $metric, int $n ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->replace(
			Lifecycle::counts_table(),
			array(
				'test_id' => $id,
				'metric'  => $metric,
				'n'       => $n,
			)
		);
	}

	public function test_rows_lists_newest_first_with_counts(): void {
		$one   = $this->make();
		$two   = $this->make();
		$three = $this->make();
		Transitions::start( $two );
		$this->set_count( $two, 'view_a', 40 );
		$this->set_count( $two, 'conv_b', 3 );
		Transitions::start( $three );
		Transitions::reach( $three, 'b_better' );

		$rows = Cli::rows( '' );
		$this->assertSame( array( $three, $two, $one ), array_column( $rows, 'id' ) );
		$this->assertSame( array( 'id', 'name', 'post_id', 'status', 'shown', 'planned', 'views_a', 'views_b', 'conversions_a', 'conversions_b', 'result' ), array_keys( $rows[1] ) );
		$this->assertSame( 40, $rows[1]['views_a'] );
		$this->assertSame( 3, $rows[1]['conversions_b'] );
		$this->assertSame( 0, $rows[1]['views_b'] );
		$this->assertSame( 0, $rows[1]['conversions_a'] );
		$this->assertSame( array( $two ), array_column( Cli::rows( 'running' ), 'id' ) );
	}

	public function test_rows_refuses_an_unknown_status_with_exit_2(): void {
		$error = Cli::rows( 'paused' );
		$this->assertWPError( $error );
		$this->assertSame( 2, Cli::exit_code( $error ) );
		$this->assertStringContainsString( 'Unknown status "paused"', $error->get_error_message() );
	}

	public function test_item_has_the_extra_fields_and_the_verdict_text(): void {
		$this->make();
		$two   = $this->make();
		$three = $this->make();
		Transitions::start( $two );
		Transitions::start( $three );
		Transitions::reach( $three, 'b_better' );

		$item = Cli::item( $two );
		$this->assertSame( array( 'late', 'missing', 'stale', 'started', 'ended', 'result_text' ), array_slice( array_keys( $item ), 11 ) );
		$this->assertSame( '', $item['result_text'] );
		$this->assertSame( '', $item['ended'] );
		$this->assertMatchesRegularExpression( '/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/', $item['started'] );

		$test = Tests::get( $three );
		$this->assertSame( Verdict::text( 'b_better', $test['status'], $test['planned'], $test['lift'], 0, 0, 0, 0 ), Cli::item( $three )['result_text'] );

		$missing = Cli::item( 999 );
		$this->assertWPError( $missing );
		$this->assertSame( 'perfab_not_found', $missing->get_error_code() );
		$this->assertSame( 2, Cli::exit_code( $missing ) );
	}

	public function test_item_json_has_no_percent_or_verdict_words_while_running_or_after_ending(): void {
		$id = $this->make( 'Alpha', 'Landing' );
		Transitions::start( $id );
		$this->set_count( $id, 'view_a', 1240 );
		$this->set_count( $id, 'conv_a', 130 );
		$this->set_count( $id, 'view_b', 1198 );
		$this->set_count( $id, 'conv_b', 150 );
		$this->assert_plain( Cli::item( $id ) );
		Transitions::end( $id );
		$this->assert_plain( Cli::item( $id ) );
	}

	private function assert_plain( array $item ): void {
		$json = (string) wp_json_encode( $item );
		$this->assertStringNotContainsString( '%', $json );
		foreach ( array( 'winner', 'better', 'leading' ) as $word ) {
			$this->assertStringNotContainsStringIgnoringCase( $word, $json );
		}
	}

	public function test_a_database_error_in_rows_exits_1(): void {
		global $wpdb;
		$this->make();
		$table = Lifecycle::tests_table();
		$wpdb->query( "RENAME TABLE `{$table}` TO `{$table}_x`" ); // phpcs:ignore WordPress.DB
		$wpdb->suppress_errors( true );
		$error = Cli::rows( '' );
		$wpdb->suppress_errors( false );
		$wpdb->query( "RENAME TABLE `{$table}_x` TO `{$table}`" ); // phpcs:ignore WordPress.DB
		$this->assertWPError( $error );
		$this->assertSame( 1, Cli::exit_code( $error ) );
	}
}
