<?php
/**
 * Covers Front\Block: render on the tested page and elsewhere (SPEC F2).
 *
 * @package Performant\AbTesting
 */

namespace Performant\AbTesting\Tests\Front;

use Performant\AbTesting\Front\Block;
use WP_UnitTestCase;

/**
 * Renders the saved markup through do_blocks().
 */
class BlockTest extends WP_UnitTestCase {

	/**
	 * The tested page.
	 *
	 * @var int
	 */
	private int $page;

	public function set_up() {
		parent::set_up();
		$this->page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		if ( ! \WP_Block_Type_Registry::get_instance()->is_registered( 'performant/ab-test' ) ) {
			Block::register_blocks();
		}
	}

	public function tear_down() {
		remove_all_filters( 'perfab_print' );
		delete_option( 'perfab_pages' );
		parent::tear_down();
	}

	private function markup( int $test ): string {
		return '<!-- wp:performant/ab-test {"test":' . $test . '} --><div class="wp-block-performant-ab-test">'
			. '<!-- wp:performant/ab-version --><div class="wp-block-performant-ab-version" data-perfab-version="a"><p>Alpha <div>deep</div></p></div><!-- /wp:performant/ab-version -->'
			. '<!-- wp:performant/ab-version {"version":"b"} --><div class="wp-block-performant-ab-version" data-perfab-version="b" hidden><p>Beta</p></div><!-- /wp:performant/ab-version -->'
			. '</div><!-- /wp:performant/ab-test -->';
	}

	private function map( string $value ): void {
		update_option( 'perfab_pages', $value, true );
	}

	public function test_tested_page_prints_both_marked_and_visible(): void {
		$this->map( "{$this->page}:57:da" );
		$this->go_to( get_permalink( $this->page ) );
		$out = do_blocks( $this->markup( 57 ) );
		$this->assertStringContainsString( 'perfab-57-a', $out );
		$this->assertStringContainsString( 'perfab-57-b', $out );
		$this->assertStringNotContainsString( 'hidden', $out );
		$this->assertStringContainsString( 'Beta', $out );
	}

	public function test_elsewhere_prints_only_the_shown_version(): void {
		$other = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$this->map( "{$this->page}:57:da" );
		foreach ( array( home_url( '/?feed=rss2' ), get_term_link( 1, 'category' ), get_permalink( $other ) ) as $url ) {
			$this->go_to( $url );
			$out = do_blocks( $this->markup( 57 ) );
			$this->assertStringContainsString( 'Alpha', $out, $url );
			$this->assertStringNotContainsString( 'Beta', $out, $url );
		}
	}

	public function test_complete_test_showing_b_prints_only_b_elsewhere(): void {
		$other = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$this->map( "{$this->page}:57:cb" );
		$this->go_to( get_permalink( $other ) );
		$out = do_blocks( $this->markup( 57 ) );
		$this->assertStringContainsString( 'Beta', $out );
		$this->assertStringNotContainsString( 'Alpha', $out );
		$this->assertStringNotContainsString( 'hidden', $out );
	}

	public function test_unknown_or_zero_test_prints_a(): void {
		$this->map( "{$this->page}:57:cb" );
		$this->go_to( get_permalink( $this->page ) );
		foreach ( array( 99, 0 ) as $test ) {
			$out = do_blocks( $this->markup( $test ) );
			$this->assertStringContainsString( 'Alpha', $out );
			$this->assertStringNotContainsString( 'Beta', $out );
		}
	}

	public function test_perfab_print_false_prints_only_a(): void {
		$this->map( "{$this->page}:57:da" );
		add_filter( 'perfab_print', '__return_false' );
		$this->go_to( get_permalink( $this->page ) );
		$out = do_blocks( $this->markup( 57 ) );
		$this->assertStringContainsString( 'Alpha', $out );
		$this->assertStringNotContainsString( 'Beta', $out );
	}

	public function test_unregistered_block_keeps_b_hidden(): void {
		unregister_block_type( 'performant/ab-test' );
		unregister_block_type( 'performant/ab-version' );
		$out = do_blocks( $this->markup( 57 ) );
		$this->assertStringContainsString( 'data-perfab-version="b" hidden', $out );
		Block::register_blocks();
	}

	public function test_editor_script_is_registered_for_both_block_types(): void {
		$deps = array( 'wp-blocks', 'wp-block-editor', 'wp-components', 'wp-element', 'wp-i18n', 'wp-api-fetch', 'wp-data' );
		$this->assertTrue( wp_script_is( 'perfab-block', 'registered' ) );
		$this->assertSame( $deps, wp_scripts()->registered['perfab-block']->deps );
		$registry = \WP_Block_Type_Registry::get_instance();
		foreach ( array( 'performant/ab-test', 'performant/ab-version' ) as $name ) {
			$this->assertSame( array( 'perfab-block' ), $registry->get_registered( $name )->editor_script_handles );
		}
	}

	public function test_front_end_request_enqueues_no_script_of_ours(): void {
		$this->map( "{$this->page}:57:da" );
		$this->go_to( get_permalink( $this->page ) );
		do_blocks( $this->markup( 57 ) );
		$this->assertFalse( wp_script_is( 'perfab-block', 'enqueued' ) );
		$this->assertFalse( wp_script_is( 'perfab-block', 'done' ) );
	}
}
