<?php
/**
 * Covers Purge.
 *
 * @package Performant\AbTesting
 */

namespace Performant\AbTesting\Tests;

use Performant\AbTesting\Purge;
use WP_UnitTestCase;

/**
 * The order of the calls and WP Super Cache's flag.
 */
class PurgeTest extends WP_UnitTestCase {

	/**
	 * Our listeners, removed again so that no closure outlives its test.
	 *
	 * @var array<string,callable>
	 */
	private array $listeners = array();

	public function tear_down() {
		foreach ( $this->listeners as $hook => $listener ) {
			remove_action( $hook, $listener );
		}
		$this->listeners = array();
		unset( $GLOBALS['super_cache_enabled'], $GLOBALS['perfab_test_seen'] );
		parent::tear_down();
	}

	public function test_fires_the_hooks_once_each_in_order(): void {
		$id  = self::factory()->post->create();
		$log = array();
		foreach ( array( 'clean_post_cache', 'litespeed_purge_post', 'perfab_page_changed' ) as $hook ) {
			$this->listeners[ $hook ] = static function ( $id ) use ( &$log, $hook ) {
				$log[] = array( $hook, $id );
			};
			add_action( $hook, $this->listeners[ $hook ] );
		}
		$log = array();
		Purge::page( $id );
		$this->assertSame(
			array(
				array( 'clean_post_cache', $id ),
				array( 'litespeed_purge_post', $id ),
				array( 'perfab_page_changed', $id ),
			),
			$log
		);
	}

	/**
	 * Runs in its own process: the eval below defines a global function that would otherwise outlive this test.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_super_cache_is_called_with_the_flag_on_and_restored(): void {
		if ( ! function_exists( 'wp_cache_post_change' ) ) {
			// phpcs:ignore Universal.Files.SeparateFunctionsFromOO, WordPress.NamingConventions.PrefixAllGlobals
			eval( 'function wp_cache_post_change( $id ) { $GLOBALS["perfab_test_seen"][] = array( $id, $GLOBALS["super_cache_enabled"] ?? null ); }' ); // phpcs:ignore Squiz.PHP.Eval
		}
		Purge::page( 42 );
		$this->assertSame( array( array( 42, 1 ) ), $GLOBALS['perfab_test_seen'] );
		$this->assertArrayNotHasKey( 'super_cache_enabled', $GLOBALS );

		$GLOBALS['super_cache_enabled'] = 0; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		Purge::page( 42 );
		$this->assertSame( 0, $GLOBALS['super_cache_enabled'] );
	}
}
