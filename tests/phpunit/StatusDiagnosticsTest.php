<?php
/**
 * Covers Status::diagnostics() and the Site Health section (SPEC F8, CORE C8).
 *
 * @package Performant\AbTesting
 */

namespace Performant\AbTesting\Tests;

use Performant\AbTesting\Core\Events;
use Performant\AbTesting\Counts;
use Performant\AbTesting\Lifecycle;
use Performant\AbTesting\Status;
use Performant\AbTesting\Tests;
use WP_UnitTestCase;

/**
 * Real tables are needed, as in ScreenTest.
 */
class StatusDiagnosticsTest extends WP_UnitTestCase {

	/**
	 * The administrator.
	 *
	 * @var int
	 */
	private int $admin_id = 0;

	public function set_up() {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->wipe();
		Lifecycle::install();
		$this->admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $this->admin_id );
	}

	public function tear_down() {
		remove_all_filters( 'query' );
		$this->wipe();
		parent::tear_down();
	}

	private function wipe(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS `' . Lifecycle::tests_table() . '`, `' . Lifecycle::counts_table() . '`' ); // phpcs:ignore WordPress.DB
		foreach ( array( 'perfab_pages', 'perfab_db_version', 'perfab_state', 'perfab_events' ) as $name ) {
			delete_option( $name );
		}
	}

	private function make( string $name ): int {
		$post_id = self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'Secret page title',
			)
		);
		$id      = Tests::create(
			array(
				'name'        => $name,
				'page'        => get_permalink( $post_id ),
				'goal'        => 'click',
				'goal_target' => 'https://goal.example.net/target',
				'rate'        => '10',
				'lift'        => '25',
			)
		);
		$this->assertIsInt( $id );
		return $id;
	}

	public function test_the_text_has_the_parts_and_leaks_nothing(): void {
		$this->make( 'Draft one' );
		$running  = $this->make( 'Running Hero' );
		$complete = $this->make( 'Done Banner' );
		Tests::update_status( $running, 'draft', 'running', array( 'planned' => 2501 ) );
		Tests::update_status( $complete, 'draft', 'complete' );
		$sent = array(
			'view_a' => 12,
			'conv_b' => 2,
		);
		foreach ( $sent as $metric => $n ) {
			for ( $i = 0; $i < $n; $i++ ) {
				Counts::add( $running, $metric );
			}
		}
		for ( $i = 0; $i < 3; $i++ ) {
			Counts::add( $complete, 'stale' );
		}
		$tests  = Tests::list( '', 1, Tests::max() );
		$counts = Counts::for_tests( array_map( 'intval', array_column( $tests, 'id' ) ) );
		$header = Status::current( $tests );
		$text   = Status::diagnostics( $tests, $counts, $header );

		$this->assertStringContainsString( 'Tests: draft 1, running 1, complete 1, stopped 0, expired 0 (3 of 100)', $text );
		$this->assertStringContainsString( "#{$running} planned 2501: view_a 12, view_b 0, conv_a 0, conv_b 2, late 0, missing 0, stale 0", $text );
		$this->assertStringContainsString( 'Status: amber stale', $text );
		$this->assertStringContainsString( 'Performant AB Testing ' . PERFAB_VERSION . ' (schema', $text );
		$this->assertStringContainsString( 'Keep data on uninstall: off', $text );
		foreach ( array( 'Draft one', 'Running Hero', 'Done Banner', 'Secret page title', 'goal.example.net', get_userdata( $this->admin_id )->user_email, '%', '?p=' ) as $needle ) {
			$this->assertStringNotContainsString( $needle, $text );
		}
		$positions = array_map( static fn( string $p ): int|false => strpos( $text, $p ), array( 'Performant AB Testing', 'WordPress ', 'Site: ', 'Theme: ', 'Job runner: ', 'Caches: ', 'Keep data', 'Tests: ', '#', 'Status: ', 'Log (last 20):' ) );
		$sorted    = $positions;
		sort( $sorted );
		$this->assertSame( $sorted, $positions );
	}

	public function test_the_site_line_is_scheme_and_host_and_the_log_is_capped(): void {
		for ( $i = 0; $i < 25; $i++ ) {
			Events::record( 'action', array( 'n' => $i ) );
		}
		$text  = Status::diagnostics( array(), array(), Status::current( array() ) );
		$lines = explode( "\n", $text );
		$site  = array_values( preg_grep( '/^Site: /', $lines ) )[0];
		$this->assertSame( 'Site: ' . wp_parse_url( home_url(), PHP_URL_SCHEME ) . '://' . wp_parse_url( home_url(), PHP_URL_HOST ), $site );
		$log = array_slice( $lines, (int) array_search( 'Log (last 20):', $lines, true ) + 1 );
		$this->assertCount( 20, $log );
		$this->assertStringContainsString( '"n":24', $log[0] );
	}

	public function test_site_health_has_the_section_and_seven_fields(): void {
		Status::register();
		set_current_screen( 'dashboard' );
		Status::register();
		$info = Status::debug_information( array() );
		$this->assertSame( array( 'version', 'tests', 'running', 'caches', 'last_check', 'status', 'keep_data' ), array_keys( $info['performant-ab-testing']['fields'] ) );
		$this->assertSame( 'None', $info['performant-ab-testing']['fields']['running']['value'] );
		$this->assertSame( 'Performant AB Testing', $info['performant-ab-testing']['label'] );
	}
}
