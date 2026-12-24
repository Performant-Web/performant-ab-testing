<?php
/**
 * Covers Purge when WP Super Cache is not installed.
 *
 * @package Performant\AbTesting
 */

namespace Performant\AbTesting\Tests;

use Performant\AbTesting\Purge;
use PHPUnit\Framework\TestCase;

/**
 * Without WP Super Cache, Purge must still fire the LiteSpeed and our own hook.
 */
class PurgeWithoutSuperCacheTest extends TestCase {

	/**
	 * Runs in its own process: a function cannot be undefined, so the guard is only reachable where it was never defined.
	 *
	 * Not asserted: the clean_post_cache hook, which fires only for a post that exists; this test has no database fixtures.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_the_other_hooks_fire_once_each_without_super_cache(): void {
		$this->assertFalse( function_exists( 'wp_cache_post_change' ) );
		$log = array();
		foreach ( array( 'litespeed_purge_post', 'perfab_page_changed' ) as $hook ) {
			add_action(
				$hook,
				static function ( $id ) use ( &$log, $hook ) {
					$log[] = array( $hook, $id );
				}
			);
		}
		Purge::page( 7 );
		$this->assertSame(
			array(
				array( 'litespeed_purge_post', 7 ),
				array( 'perfab_page_changed', 7 ),
			),
			$log
		);
	}
}
