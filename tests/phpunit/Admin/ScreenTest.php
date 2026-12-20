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

	private function make( int $post_id = 0, string $name = 'Test' ): int {
		$post_id = $post_id ? $post_id : self::factory()->post->create( array( 'post_type' => 'page' ) );
		$id      = Tests::create(
			array(
				'name'        => $name,
				'page'        => get_permalink( $post_id ),
				'goal'        => 'click',
				'goal_target' => '',
				'rate'        => '10',
				'lift'        => '25',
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

	public function test_opening_the_screen_creates_the_tables(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS `' . Lifecycle::tests_table() . '`, `' . Lifecycle::counts_table() . '`' ); // phpcs:ignore WordPress.DB
		delete_option( 'perfab_db_version' );
		$this->output();
		$this->assertSame( Lifecycle::tests_table(), $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', Lifecycle::tests_table() ) ) ); // phpcs:ignore WordPress.DB
		$this->assertSame( Lifecycle::counts_table(), $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', Lifecycle::counts_table() ) ) ); // phpcs:ignore WordPress.DB
	}

	public function test_a_hundred_tests_run_ten_queries_or_fewer(): void {
		$post = self::factory()->post->create( array( 'post_type' => 'page' ) );
		for ( $i = 0; $i < 100; $i++ ) {
			$this->make( $post );
		}
		global $wpdb;
		$before = $wpdb->num_queries;
		$this->output();
		$this->assertLessThanOrEqual( 10, $wpdb->num_queries - $before );
	}
}
