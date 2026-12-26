<?php
/**
 * Lifecycle: tables, schema version, uninstall, multisite site hooks.
 *
 * @package Performant\AbTesting
 */

namespace Performant\AbTesting\Tests;

use Performant\AbTesting\Lifecycle;
use WP_UnitTestCase;

/**
 * Covers CORE C12 (SPEC §14). Real tables are needed (SHOW TABLES doesn't list temporary ones), so the
 * suite's temporary-table filters are removed and the tables dropped by hand afterwards.
 */
class LifecycleTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->wipe();
	}

	public function tear_down() {
		remove_all_filters( 'query' );
		$this->wipe();
		parent::tear_down();
	}

	private function wipe(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS `' . Lifecycle::tests_table() . '`, `' . Lifecycle::counts_table() . '`' ); // phpcs:ignore WordPress.DB
		foreach ( array( 'perfab_pages', 'perfab_db_version', 'perfab_state', 'perfab_keep_data', 'perfab_events', 'perfab_lock_check' ) as $name ) {
			delete_option( $name );
		}
	}

	private function exists( string $table ): bool {
		global $wpdb;
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ); // phpcs:ignore WordPress.DB
	}

	private function autoloaded( string $name ): bool {
		global $wpdb;
		return 'on' === $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", $name ) ) // phpcs:ignore WordPress.DB
			|| 'yes' === $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", $name ) ); // phpcs:ignore WordPress.DB
	}

	public function test_activate_creates_tables_with_columns_and_indexes() {
		global $wpdb;
		Lifecycle::activate();

		$cols = $wpdb->get_col( 'SHOW COLUMNS FROM `' . Lifecycle::tests_table() . '`' ); // phpcs:ignore WordPress.DB
		$this->assertSame(
			array( 'id', 'name', 'post_id', 'goal', 'goal_target', 'baseline', 'lift', 'planned', 'split', 'status', 'shown', 'result', 'started', 'ended', 'created', 'modified' ),
			$cols
		);
		$keys = $wpdb->get_results( 'SHOW INDEX FROM `' . Lifecycle::tests_table() . '`', ARRAY_A ); // phpcs:ignore WordPress.DB
		$this->assertEqualsCanonicalizing( array( 'PRIMARY:id', 'post_id:post_id', 'status:status' ), array_map( static fn( $k ) => $k['Key_name'] . ':' . $k['Column_name'], $keys ) );

		$this->assertSame( array( 'test_id', 'metric', 'n' ), $wpdb->get_col( 'SHOW COLUMNS FROM `' . Lifecycle::counts_table() . '`' ) ); // phpcs:ignore WordPress.DB
		$keys = $wpdb->get_results( 'SHOW INDEX FROM `' . Lifecycle::counts_table() . '`', ARRAY_A ); // phpcs:ignore WordPress.DB
		$this->assertSame( array( 'PRIMARY:test_id', 'PRIMARY:metric' ), array_map( static fn( $k ) => $k['Key_name'] . ':' . $k['Column_name'], $keys ) );

		$this->assertSame( Lifecycle::DB_VERSION, (int) get_option( 'perfab_db_version' ) );
		$this->assertSame( '', get_option( 'perfab_pages' ) );
		$this->assertTrue( $this->autoloaded( 'perfab_db_version' ) );
		$this->assertTrue( $this->autoloaded( 'perfab_pages' ) );
	}

	public function test_a_fresh_install_has_split_with_default_50() {
		global $wpdb;
		Lifecycle::install();
		$split = $wpdb->get_row( 'SHOW COLUMNS FROM `' . Lifecycle::tests_table() . "` LIKE 'split'", ARRAY_A ); // phpcs:ignore WordPress.DB
		$this->assertSame( '50', $split['Default'] );
		$this->assertSame( 'NO', $split['Null'] );
		$this->assertStringStartsWith( 'tinyint', $split['Type'] );
		$this->assertStringEndsWith( 'unsigned', $split['Type'] );
		$this->assertSame( 2, Lifecycle::DB_VERSION );
		$this->assertSame( 2, (int) get_option( 'perfab_db_version' ) );
	}

	public function test_activate_twice_rebuilds_the_map_from_the_table() {
		Lifecycle::activate();
		update_option( 'perfab_pages', '7:1:da' );
		Lifecycle::activate();
		$this->assertSame( '', get_option( 'perfab_pages' ) );
		$this->assertSame( Lifecycle::DB_VERSION, (int) get_option( 'perfab_db_version' ) );
	}

	public function test_table_failure_is_recorded_and_ensure_recovers() {
		$reject      = static fn( $sql ) => str_contains( $sql, 'CREATE TABLE' ) ? 'SELECT 1 FROM perfab_no_such_table' : $sql;
		$wpdb_errors = $GLOBALS['wpdb']->suppress_errors( true );
		add_filter( 'query', $reject );
		Lifecycle::activate();
		$GLOBALS['wpdb']->suppress_errors( $wpdb_errors );
		remove_filter( 'query', $reject );

		$state = get_option( 'perfab_state' );
		$this->assertNotEmpty( $state['table_error'] );
		$this->assertFalse( get_option( 'perfab_db_version' ) );

		Lifecycle::ensure();
		$this->assertTrue( $this->exists( Lifecycle::tests_table() ) );
		$this->assertArrayNotHasKey( 'table_error', (array) get_option( 'perfab_state' ) );
		$this->assertSame( Lifecycle::DB_VERSION, (int) get_option( 'perfab_db_version' ) );
	}

	public function test_ensure_on_installed_site_runs_no_query() {
		global $wpdb;
		Lifecycle::activate();
		get_option( 'perfab_db_version' );
		$before = $wpdb->num_queries;
		Lifecycle::ensure();
		$this->assertSame( $before, $wpdb->num_queries );
	}

	private function insert_test( string $status ): void {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB
			Lifecycle::tests_table(),
			array(
				'name'     => 'T',
				'status'   => $status,
				'created'  => '2026-01-01 00:00:00',
				'modified' => '2026-01-01 00:00:00',
			)
		);
	}

	public function test_activation_schedules_the_check_only_with_a_running_test() {
		Lifecycle::activate();
		$this->assertFalse( wp_next_scheduled( 'perfab_check' ) );
		$this->insert_test( 'draft' );
		Lifecycle::activate();
		$this->assertFalse( wp_next_scheduled( 'perfab_check' ) );
		$this->insert_test( 'running' );
		Lifecycle::activate();
		$this->assertNotFalse( wp_next_scheduled( 'perfab_check' ) );
		wp_clear_scheduled_hook( 'perfab_check' );
	}

	public function test_deactivation_unschedules_and_changes_nothing_else() {
		Lifecycle::activate();
		$this->insert_test( 'running' );
		Lifecycle::activate();
		$map = get_option( 'perfab_pages' );
		Lifecycle::deactivate();
		$this->assertFalse( wp_next_scheduled( 'perfab_check' ) );
		$this->assertTrue( $this->exists( Lifecycle::tests_table() ) );
		$this->assertTrue( $this->exists( Lifecycle::counts_table() ) );
		$this->assertSame( $map, get_option( 'perfab_pages' ) );
		$this->assertTrue( \Performant\AbTesting\Tests::has_running() );
	}

	/**
	 * Uninstall leaves no schedule and no lock.
	 *
	 * @dataProvider keep_data_values
	 * @param int $keep Whether "Keep data" is on.
	 */
	public function test_uninstall_removes_the_schedule_and_lock( int $keep ) {
		Lifecycle::activate();
		$this->insert_test( 'running' );
		Lifecycle::activate();
		update_option( 'perfab_keep_data', $keep );
		\Performant\AbTesting\Core\Jobs::lock( 'check' );
		Lifecycle::uninstall();
		$this->assertFalse( wp_next_scheduled( 'perfab_check' ) );
		$this->assertFalse( get_option( 'perfab_lock_check' ) );
	}

	public function keep_data_values(): array {
		return array(
			'without keep' => array( 0 ),
			'with keep'    => array( 1 ),
		);
	}

	public function test_uninstall_removes_everything() {
		global $wpdb;
		Lifecycle::activate();
		update_option( 'perfab_keep_data', 0 );
		Lifecycle::uninstall();
		$this->assertFalse( $this->exists( Lifecycle::tests_table() ) );
		$this->assertFalse( $this->exists( Lifecycle::counts_table() ) );
		$this->assertSame( 0, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE 'perfab\\_%'" ) ); // phpcs:ignore WordPress.DB
	}

	public function test_uninstall_with_keep_data_keeps_tables_and_flag() {
		Lifecycle::activate();
		update_option( 'perfab_keep_data', 1 );
		update_option( 'perfab_state', array( 'x' => 1 ) );
		Lifecycle::uninstall();
		$this->assertTrue( $this->exists( Lifecycle::tests_table() ) );
		$this->assertTrue( $this->exists( Lifecycle::counts_table() ) );
		$this->assertSame( '1', (string) get_option( 'perfab_keep_data' ) );
		$this->assertFalse( get_option( 'perfab_pages' ) );
		$this->assertFalse( get_option( 'perfab_db_version' ) );
		$this->assertFalse( get_option( 'perfab_state' ) );
	}

	public function test_uninstall_keeps_both_tables_when_keep_data_was_set_through_the_route() {
		Lifecycle::activate();
		$GLOBALS['wp_rest_server'] = new \WP_REST_Server(); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- core's global.
		do_action( 'rest_api_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- core's hook.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$request = new \WP_REST_Request( 'POST', '/performant-ab/v1/settings' );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body( wp_json_encode( array( 'keep_data' => true ) ) );
		$this->assertSame( 200, rest_get_server()->dispatch( $request )->get_status() );
		Lifecycle::uninstall();
		$this->assertTrue( $this->exists( Lifecycle::tests_table() ) );
		$this->assertTrue( $this->exists( Lifecycle::counts_table() ) );
		$GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- core's global.
	}

	public function test_uninstall_removes_the_event_log() {
		Lifecycle::activate();
		update_option( 'perfab_keep_data', 0 );
		update_option( 'perfab_events', $this->one_entry(), false );
		Lifecycle::uninstall();
		$this->assertFalse( get_option( 'perfab_events' ) );
	}

	public function test_uninstall_with_keep_data_keeps_the_event_log() {
		Lifecycle::activate();
		update_option( 'perfab_keep_data', 1 );
		update_option( 'perfab_events', $this->one_entry(), false );
		Lifecycle::uninstall();
		$this->assertCount( 1, get_option( 'perfab_events' ) );
	}

	/**
	 * A one-entry event log, as the option holds it.
	 */
	private function one_entry(): array {
		return array(
			array(
				'time' => '2026-12-01 00:00:00',
				'kind' => 'purge',
				'data' => array(),
			),
		);
	}

	public function test_privacy_text_is_offered() {
		$this->assertNotFalse( has_action( 'admin_init', array( Lifecycle::class, 'add_privacy_text' ) ) );
	}

	/**
	 * Creating and deleting a site creates and drops its tables (multisite only).
	 */
	public function test_site_hooks_create_and_drop_tables() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		update_site_option( 'active_sitewide_plugins', array( plugin_basename( PERFAB_FILE ) => time() ) );
		$id = wp_insert_site(
			array(
				'domain' => 'perfab-new.example.org',
				'path'   => '/',
			)
		);
		$this->assertIsInt( $id );
		switch_to_blog( $id );
		$tests = Lifecycle::tests_table();
		$this->assertTrue( $this->exists( $tests ) );
		$this->assertTrue( $this->exists( Lifecycle::counts_table() ) );
		restore_current_blog();

		wp_delete_site( $id );
		$this->assertFalse( $this->exists( $tests ) );
		delete_site_option( 'active_sitewide_plugins' );
	}
}
