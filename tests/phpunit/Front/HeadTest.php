<?php
/**
 * Covers Front\Head: the style tag, staff preview and the zero-cost paths (SPEC F2 classes, F3).
 *
 * @package Performant\AbTesting
 */

namespace Performant\AbTesting\Tests\Front;

use Performant\AbTesting\Front\Head;
use WP_UnitTestCase;

/**
 * Output of wp_head's priority 1 callback.
 */
class HeadTest extends WP_UnitTestCase {

	/**
	 * The tested page.
	 *
	 * @var int
	 */
	private int $page;

	public function set_up() {
		parent::set_up();
		$this->page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		// A running test with no row (these tests use no table) prints no script; keep the lookup's error out of the output.
		$GLOBALS['wpdb']->suppress_errors( true );
	}

	public function tear_down() {
		$GLOBALS['wpdb']->suppress_errors( false );
		remove_all_filters( 'perfab_print' );
		delete_option( 'perfab_pages' );
		parent::tear_down();
	}

	private function map( string $value ): void {
		update_option( 'perfab_pages', $value, true );
	}

	private function head( string $preview = '' ): string {
		// go_to() resets $_GET from the address, so the parameter goes in the address.
		$this->go_to( add_query_arg( '' === $preview ? array() : array( 'perfab_preview' => $preview ), get_permalink( $this->page ) ) );
		ob_start();
		Head::print_style();
		return (string) ob_get_clean();
	}

	private function tag( string $rules ): string {
		return '<style id="perfab-css" data-no-optimize="1">' . $rules . "</style>\n";
	}

	public function test_draft_test_hides_b() {
		$this->map( "{$this->page}:57:da" );
		$out = $this->head();
		$this->assertSame( $this->tag( '.perfab-57-b{display:none!important}' ), $out );
		$this->assertStringNotContainsString( '<script', $out );
	}

	public function test_complete_test_showing_b_hides_a() {
		$this->map( "{$this->page}:57:cb" );
		$this->assertSame( $this->tag( '.perfab-57-a{display:none!important}' ), $this->head() );
	}

	public function test_two_tests_give_one_tag_in_id_order() {
		$this->map( "{$this->page}:60:ra,{$this->page}:57:cb,999:3:da" );
		$this->assertSame(
			$this->tag( '.perfab-57-a{display:none!important}html:not(.perfab-show-60-b) .perfab-60-b,html.perfab-show-60-b .perfab-60-a{display:none!important}' ),
			$this->head()
		);
	}

	public function test_unbound_page_prints_nothing_and_runs_no_query() {
		global $wpdb;
		$this->map( '999:3:da' );
		$this->go_to( get_permalink( $this->page ) );
		$before = $wpdb->num_queries;
		ob_start();
		Head::print_style();
		$out = ob_get_clean();
		$this->assertSame( '', $out );
		$this->assertSame( $before, $wpdb->num_queries );
	}

	public function test_missing_map_and_empty_map_print_nothing_without_queries() {
		global $wpdb;
		delete_option( 'perfab_pages' );
		$this->go_to( get_permalink( $this->page ) );
		$before = $wpdb->num_queries;
		ob_start();
		Head::print_style();
		$this->assertSame( '', ob_get_clean() );
		$this->assertSame( $before, $wpdb->num_queries );
		$this->map( '' );
		$this->assertSame( '', $this->head() );
	}

	public function test_feed_and_archive_print_nothing() {
		$this->map( "{$this->page}:57:da" );
		foreach ( array( get_feed_link(), home_url( '/?m=2020' ) ) as $url ) {
			$this->go_to( $url );
			ob_start();
			Head::print_style();
			$this->assertSame( '', ob_get_clean() );
		}
	}

	public function test_print_filter_false_prints_nothing() {
		$this->map( "{$this->page}:57:da" );
		add_filter( 'perfab_print', '__return_false' );
		$this->assertSame( '', $this->head() );
	}

	public function test_editor_preview_replaces_the_rule_for_draft_and_running() {
		$this->map( "{$this->page}:57:da" );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertSame( $this->tag( '.perfab-57-a{display:none!important}' ), $this->head( '57.b' ) );
		$this->map( "{$this->page}:57:ra" );
		$this->assertSame( $this->tag( '.perfab-57-a{display:none!important}' ), $this->head( '57.b' ) );
	}

	public function test_preview_changes_nothing_for_visitors_subscribers_and_bad_values() {
		$this->map( "{$this->page}:57:da" );
		$plain = $this->head();
		$this->assertSame( $plain, $this->head( '57.b' ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( $plain, $this->head( '57.b' ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		foreach ( array( '57.c', '58.a' ) as $value ) {
			$this->assertSame( $plain, $this->head( $value ) );
		}
	}

	public function test_output_is_the_same_for_every_user_agent_and_sends_no_header() {
		$this->map( "{$this->page}:57:da" );
		$headers = headers_list();
		$agents  = array( 'Mozilla/5.0 Chrome/120.0', 'Googlebot/2.1' );
		$outputs = array();
		foreach ( $agents as $agent ) {
			$_SERVER['HTTP_USER_AGENT'] = $agent;
			$outputs[]                  = $this->head();
		}
		$this->assertSame( $outputs[0], $outputs[1] );
		$this->assertSame( $headers, headers_list() );
	}
}
