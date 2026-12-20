<?php
/**
 * Smoke test: the plugin bootstraps inside WordPress.
 *
 * @package Performant\AbTesting
 */

namespace Performant\AbTesting\Tests;

use Performant\AbTesting\Plugin;
use WP_UnitTestCase;

/**
 * Covers the bootstrap file.
 */
class PluginLoadsTest extends WP_UnitTestCase {

	public function test_constants_are_defined() {
		$this->assertTrue( defined( 'PERFAB_VERSION' ) );
		$this->assertTrue( defined( 'PERFAB_FILE' ) );
		$this->assertTrue( defined( 'PERFAB_DIR' ) );
		$this->assertFileExists( PERFAB_FILE );
	}

	public function test_version_constant_matches_the_header_and_the_readme() {
		$data = get_plugin_data( PERFAB_FILE, false, false );
		$this->assertSame( $data['Version'], PERFAB_VERSION );
		$this->assertStringContainsString( 'Stable tag: ' . PERFAB_VERSION . "\n", (string) file_get_contents( PERFAB_DIR . '/readme.txt' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
	}

	public function test_classes_autoload() {
		$this->assertTrue( class_exists( Plugin::class ) );
	}

	public function test_boot_runs_once() {
		Plugin::boot();
		$this->assertSame( 1, did_action( 'perfab_loaded' ) );
	}
}
