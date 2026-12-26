<?php
/**
 * Covers Front\Head's script tag: its config, escaping, query cost, exclusions and size (SPEC F3, §10).
 *
 * @package Performant\AbTesting
 */

namespace Performant\AbTesting\Tests\Front;

use Performant\AbTesting\Front\Head;
use Performant\AbTesting\Lifecycle;
use Performant\AbTesting\Tests;
use WP_UnitTestCase;

/**
 * Needs the real tables, as in CountsTest.
 */
class HeadScriptTest extends WP_UnitTestCase {

	/**
	 * The tested page.
	 *
	 * @var int
	 */
	private int $page;

	/**
	 * The running test.
	 *
	 * @var int
	 */
	private int $test;

	public function set_up() {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->wipe();
		$this->set_permalink_structure( '/%postname%/' );
		Lifecycle::install();
		$this->page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$id         = Tests::create(
			array(
				'name'        => 'T',
				'page'        => get_permalink( $this->page ),
				'goal'        => 'link',
				'goal_target' => '/a"</script>',
				'rate'        => '10',
				'lift'        => '25',
			)
		);
		$this->assertIsInt( $id );
		$this->test = $id;
	}

	public function tear_down() {
		remove_all_filters( 'query' );
		foreach ( array( 'litespeed_optimize_js_excludes', 'litespeed_optm_js_defer_exc', 'litespeed_optm_gm_js_exc' ) as $hook ) {
			remove_all_filters( $hook );
		}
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

	private function head( string $status = 'r' ): string {
		update_option( 'perfab_pages', "{$this->page}:{$this->test}:{$status}a", true );
		$this->go_to( get_permalink( $this->page ) );
		ob_start();
		Head::print_style();
		return (string) ob_get_clean();
	}

	public function test_running_test_prints_one_script_after_the_style() {
		$out = $this->head();
		$this->assertSame( 1, substr_count( $out, '<script id="perfab-js" data-no-optimize="1" data-no-defer="1">' ) );
		$this->assertLessThan( strpos( $out, '<script' ), strpos( $out, '</style>' ) );
		$this->assertStringContainsString( '"u":"/wp-json/performant-ab/v1/count"', $out );
		$this->assertStringContainsString( '"i":' . $this->test . ',"g":"link"', $out );
		$this->assertStringContainsString( '"t":"/a\\u0022\\u003C/script\\u003E"', $out );
		$this->assertStringContainsString( '"n":0,"s":50});</script>', $out );
		$this->assertSame( 1, substr_count( $out, '</script>' ) );
	}

	public function test_plain_permalinks_keep_the_query() {
		$this->set_permalink_structure( '' );
		$this->assertStringContainsString( '"u":"/index.php?rest_route=/performant-ab/v1/count"', $this->head() );
	}

	public function test_editor_gets_n_1() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertStringContainsString( '"n":1,"s":50}', $this->head() );
	}

	public function test_draft_alone_prints_no_script() {
		$this->assertStringNotContainsString( '<script', $this->head( 'd' ) );
	}

	public function test_preview_of_the_running_test_prints_no_script() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		update_option( 'perfab_pages', "{$this->page}:{$this->test}:ra", true );
		$this->go_to( add_query_arg( 'perfab_preview', $this->test . '.b', get_permalink( $this->page ) ) );
		ob_start();
		Head::print_style();
		$this->assertStringNotContainsString( '<script', (string) ob_get_clean() );
	}

	public function test_share_30_differs_from_share_50_only_in_s() {
		$at_50 = $this->head();
		global $wpdb;
		$wpdb->update( Lifecycle::tests_table(), array( 'split' => 30 ), array( 'id' => $this->test ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$at_30 = $this->head();
		$this->assertStringContainsString( '"s":30}', $at_30 );
		$this->assertSame( $at_50, str_replace( '"s":30}', '"s":50}', $at_30 ) );
	}

	public function test_one_query_of_ours() {
		global $wpdb;
		update_option( 'perfab_pages', "{$this->page}:{$this->test}:ra", true );
		$this->go_to( get_permalink( $this->page ) );
		$before = $wpdb->num_queries;
		ob_start();
		Head::print_style();
		ob_end_clean();
		$this->assertSame( 1, $wpdb->num_queries - $before );
	}

	public function test_litespeed_exclusions_hold_the_script_id() {
		$this->head();
		foreach ( array( 'litespeed_optimize_js_excludes', 'litespeed_optm_js_defer_exc', 'litespeed_optm_gm_js_exc' ) as $hook ) {
			$list = apply_filters( $hook, array() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Another plugin's hooks.
			$this->assertContains( 'perfab-js', $list );
		}
	}

	public function test_same_bytes_for_chrome_and_googlebot() {
		$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 Chrome/120.0';
		$chrome                     = $this->head();
		$_SERVER['HTTP_USER_AGENT'] = 'Googlebot/2.1';
		$this->assertSame( $chrome, $this->head() );
	}

	public function test_scroll_goal_settings_hold_the_target() {
		global $wpdb;
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			Lifecycle::tests_table(),
			array(
				'goal'        => 'scroll',
				'goal_target' => '50',
			),
			array( 'id' => $this->test )
		);
		$out = $this->head();
		$this->assertStringContainsString( '"g":"scroll","t":"50"', $out );
		$this->assertLessThanOrEqual( 3000, strlen( $out ) );
	}

	public function test_style_and_script_are_at_most_3000_bytes() {
		$this->assertLessThanOrEqual( 3000, strlen( $this->head() ) );
	}
}
