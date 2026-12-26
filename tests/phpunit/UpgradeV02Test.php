<?php
/**
 * The upgrade from a v0.1 database to schema 2: the split column (SPEC F9, §14; CORE C12).
 *
 * @package Performant\AbTesting
 */

namespace Performant\AbTesting\Tests;

use Performant\AbTesting\Counts;
use Performant\AbTesting\Lifecycle;
use WP_UnitTestCase;

/**
 * Loads tests/phpunit/fixtures/v01-dump.php into real tables, as LifecycleTest does, then upgrades.
 */
class UpgradeV02Test extends WP_UnitTestCase {

	/**
	 * The loaded dump.
	 *
	 * @var array<string,mixed>
	 */
	private array $dump;

	public function set_up() {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->wipe();
		$this->load_dump();
	}

	public function tear_down() {
		remove_all_filters( 'query' );
		wp_clear_scheduled_hook( Lifecycle::CHECK_HOOK );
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

	/**
	 * Create v0.1's tables, insert its rows and options, as a site at schema 1 has them.
	 */
	private function load_dump(): void {
		global $wpdb;
		$build      = require __DIR__ . '/fixtures/v01-dump.php';
		$this->dump = $build( Lifecycle::tests_table(), Lifecycle::counts_table(), $wpdb->get_charset_collate() );
		foreach ( $this->dump['tables'] as $sql ) {
			$wpdb->query( $sql ); // phpcs:ignore WordPress.DB
		}
		foreach ( $this->dump['tests'] as $row ) {
			$wpdb->insert( Lifecycle::tests_table(), $row ); // phpcs:ignore WordPress.DB
		}
		foreach ( $this->dump['counts'] as list( $test_id, $metric, $n ) ) {
			$wpdb->insert( // phpcs:ignore WordPress.DB
				Lifecycle::counts_table(),
				array(
					'test_id' => $test_id,
					'metric'  => $metric,
					'n'       => $n,
				)
			);
		}
		update_option( 'perfab_pages', $this->dump['map'], true );
		update_option( 'perfab_db_version', 1, true );
		$this->assertNotContains( 'split', $this->columns() );
	}

	private function columns(): array {
		global $wpdb;
		return $wpdb->get_col( 'SHOW COLUMNS FROM `' . Lifecycle::tests_table() . '`' ); // phpcs:ignore WordPress.DB
	}

	private function test_rows(): array {
		global $wpdb;
		return $wpdb->get_results( 'SELECT * FROM `' . Lifecycle::tests_table() . '` ORDER BY id', ARRAY_A ); // phpcs:ignore WordPress.DB
	}

	private function count_rows(): array {
		global $wpdb;
		return $wpdb->get_results( 'SELECT * FROM `' . Lifecycle::counts_table() . '` ORDER BY test_id, metric', ARRAY_A ); // phpcs:ignore WordPress.DB
	}

	private function count_of( int $test_id, string $metric ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT n FROM `' . Lifecycle::counts_table() . '` WHERE test_id = %d AND metric = %s', $test_id, $metric ) ); // phpcs:ignore WordPress.DB
	}

	public function test_ensure_adds_split_50_and_keeps_every_row_as_it_was() {
		$tests  = $this->test_rows();
		$counts = $this->count_rows();

		Lifecycle::ensure();

		$after = $this->test_rows();
		$this->assertCount( 2, $after );
		foreach ( $after as $i => $row ) {
			$this->assertSame( '50', $row['split'], "Test {$row['id']}" );
			unset( $row['split'] );
			$this->assertSame( $tests[ $i ], $row );
		}
		$this->assertSame( $counts, $this->count_rows() );
		$this->assertSame( 2, (int) get_option( 'perfab_db_version' ) );
		$this->assertSame( 2, Lifecycle::DB_VERSION );
		$this->assertArrayNotHasKey( 'table_error', (array) get_option( 'perfab_state', array() ) );
	}

	public function test_the_running_test_still_counts_and_the_map_is_unchanged() {
		Lifecycle::ensure();
		$before = $this->count_of( 1, 'view_a' );

		$this->assertTrue( Counts::add( 1, 'view_a' ) );

		$this->assertSame( $before + 1, $this->count_of( 1, 'view_a' ) );
		$this->assertSame( $this->dump['map'], get_option( 'perfab_pages' ) );
	}

	public function test_a_second_install_changes_no_row_and_no_column() {
		Lifecycle::ensure();
		$columns = $this->columns();
		$tests   = $this->test_rows();
		$counts  = $this->count_rows();

		$this->assertTrue( Lifecycle::install() );

		$this->assertSame( $columns, $this->columns() );
		$this->assertSame( $tests, $this->test_rows() );
		$this->assertSame( $counts, $this->count_rows() );
		$this->assertSame( 2, (int) get_option( 'perfab_db_version' ) );
	}

	public function test_a_missing_split_column_is_recorded_and_the_version_stays() {
		$skip        = static fn( $sql ) => str_contains( $sql, 'ADD COLUMN `split`' ) || str_contains( $sql, 'ADD COLUMN split' ) ? 'SELECT 1' : $sql;
		$wpdb_errors = $GLOBALS['wpdb']->suppress_errors( true );
		add_filter( 'query', $skip );
		$this->assertFalse( Lifecycle::install() );
		remove_filter( 'query', $skip );
		$GLOBALS['wpdb']->suppress_errors( $wpdb_errors );

		$this->assertNotEmpty( get_option( 'perfab_state' )['table_error'] );
		$this->assertSame( 1, (int) get_option( 'perfab_db_version' ) );

		Lifecycle::ensure();
		$this->assertContains( 'split', $this->columns() );
		$this->assertSame( 2, (int) get_option( 'perfab_db_version' ) );
		$this->assertArrayNotHasKey( 'table_error', (array) get_option( 'perfab_state' ) );
	}
}
