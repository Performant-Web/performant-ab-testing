<?php
/**
 * Lifecycle on a network: late sites, one map per site, network activation, uninstall (SPEC §11, §14).
 *
 * @package Performant\AbTesting
 */

namespace Performant\AbTesting\Tests;

use Performant\AbTesting\Admin\Screen;
use Performant\AbTesting\Core\Jobs;
use Performant\AbTesting\Lifecycle;
use WP_UnitTestCase;

/**
 * Runs only in the multisite PHPUnit run. Real tables are needed, so the suite's temporary-table filters are
 * removed; every site made here is deleted in tear_down().
 */
class LifecycleMultisiteTest extends WP_UnitTestCase {

	/**
	 * Ids of the sites this test created.
	 *
	 * @var int[]
	 */
	private array $sites = array();

	/**
	 * Queries naming our tables, recorded by count_queries().
	 *
	 * @var string[]
	 */
	private array $ours = array();

	/**
	 * The network's active plugins before the test.
	 *
	 * @var mixed
	 */
	private $active_before;

	public function set_up() {
		parent::set_up();
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->active_before = get_site_option( 'active_sitewide_plugins' );
		$this->wipe_current_site();
	}

	public function tear_down() {
		if ( is_multisite() ) {
			remove_all_filters( 'query' );
			remove_all_actions( 'parse_site_query' );
			foreach ( $this->sites as $id ) {
				wp_delete_site( $id );
			}
			$this->wipe_current_site();
			update_site_option( 'active_sitewide_plugins', is_array( $this->active_before ) ? $this->active_before : array() );
			$GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- core's global.
			// Creating and dropping tables commits the suite's transaction midway, so the rollback in
			// parent::tear_down() would undo only the last part of this cleanup. Commit it all.
			$GLOBALS['wpdb']->query( 'COMMIT' ); // phpcs:ignore WordPress.DB
		}
		parent::tear_down();
	}

	private function wipe_current_site(): void {
		global $wpdb;
		Jobs::unschedule( Lifecycle::CHECK_HOOK );
		$wpdb->query( 'DROP TABLE IF EXISTS `' . Lifecycle::tests_table() . '`, `' . Lifecycle::counts_table() . '`' ); // phpcs:ignore WordPress.DB
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'perfab\\_%'" ); // phpcs:ignore WordPress.DB
		wp_cache_flush();
	}

	/**
	 * Add a site while the plugin is not network-active, so Lifecycle's site hook does nothing.
	 */
	private function make_site(): int {
		static $n = 0;
		++$n;
		$id = wp_insert_site(
			array(
				'domain' => 'perfab-ms-' . $n . '.example.org',
				'path'   => '/',
			)
		);
		$this->assertIsInt( $id );
		$this->sites[] = $id;
		return $id;
	}

	private function network_activate_without_install(): void {
		update_site_option( 'active_sitewide_plugins', array( plugin_basename( PERFAB_FILE ) => time() ) );
	}

	private function exists( string $table ): bool {
		global $wpdb;
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ); // phpcs:ignore WordPress.DB
	}

	private function has_both_tables(): bool {
		return $this->exists( Lifecycle::tests_table() ) && $this->exists( Lifecycle::counts_table() );
	}

	private function autoloaded( string $name ): bool {
		global $wpdb;
		return in_array( $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", $name ) ), array( 'on', 'yes', 'auto' ), true ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Names of the options of the current site that start with perfab_.
	 *
	 * @return string[]
	 */
	private function our_options(): array {
		global $wpdb;
		return $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'perfab\\_%'" ); // phpcs:ignore WordPress.DB
	}

	private function insert_test( string $status ): void {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB
			Lifecycle::tests_table(),
			array(
				'name'     => 'T',
				'post_id'  => 7,
				'status'   => $status,
				'created'  => '2026-01-01 00:00:00',
				'modified' => '2026-01-01 00:00:00',
			)
		);
		\Performant\AbTesting\Tests::rebuild_map();
	}

	/**
	 * Run a callback on a site and return its result.
	 *
	 * @param int      $id       Site id.
	 * @param callable $callback The callback.
	 * @return mixed
	 */
	private function on_site( int $id, callable $callback ) {
		switch_to_blog( $id );
		try {
			return $callback();
		} finally {
			restore_current_blog();
		}
	}

	/**
	 * Start recording the statements that name one of our tables.
	 */
	private function count_queries(): void {
		$this->ours = array();
		add_filter(
			'query',
			function ( $sql ) {
				if ( str_contains( $sql, 'perfab_' ) ) {
					$this->ours[] = $sql;
				}
				return $sql;
			}
		);
	}

	private function boot_rest(): void {
		$GLOBALS['wp_rest_server'] = new \WP_REST_Server(); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- core's global.
		do_action( 'rest_api_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- core's hook.
	}

	private function send( string $event, int $test, string $version = 'a' ): int {
		$request = new \WP_REST_Request( 'POST', '/performant-ab/v1/count' );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body(
			wp_json_encode(
				array(
					't' => $test,
					'e' => $event,
					'v' => $version,
				)
			)
		);
		return rest_get_server()->dispatch( $request )->get_status();
	}

	/**
	 * The counts table of the current site as metric to n.
	 *
	 * @return array<string,string>
	 */
	private function counts(): array {
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT metric, n FROM `' . Lifecycle::counts_table() . '`', ARRAY_A ); // phpcs:ignore WordPress.DB
		return array_column( $rows, 'n', 'metric' );
	}

	public function test_a_site_set_up_before_network_activation_costs_nothing_until_the_screen_opens() {
		$late = $this->make_site();
		$this->network_activate_without_install();
		$this->boot_rest();

		$this->on_site(
			$late,
			function () use ( $late ) {
				$post = self::factory()->post->create( array( 'post_type' => 'page' ) );
				$this->assertArrayNotHasKey( 'perfab_pages', wp_load_alloptions() );

				$this->go_to( get_permalink( $post ) );
				$this->assertTrue( is_singular() );
				$this->count_queries();
				ob_start();
				\Performant\AbTesting\Front\Head::print_style();
				$printed = ob_get_clean();
				$this->assertSame( '', $printed );
				$this->assertSame( array(), $this->ours );

				$this->assertSame( 204, $this->send( 'view', 1 ) );
				$this->assertSame( array(), $this->ours, 'The count address ran a query of ours.' );
				remove_all_filters( 'query' );
				$this->assertFalse( $this->exists( Lifecycle::tests_table() ) );
				$this->assertFalse( $this->exists( Lifecycle::counts_table() ) );

				ob_start();
				Screen::render();
				ob_end_clean();
				$this->assertTrue( $this->has_both_tables() );
				$this->assertTrue( $this->autoloaded( 'perfab_pages' ) );
			}
		);
	}

	public function test_a_second_late_site_is_set_up_by_the_command() {
		$late = $this->make_site();
		$this->network_activate_without_install();
		// CliTest has no double for WP-CLI, so this runs Lifecycle::ensure() as Cli::list_() calls it first.
		$this->on_site(
			$late,
			function () {
				$this->assertFalse( $this->exists( Lifecycle::tests_table() ) );
				Lifecycle::ensure();
				$this->assertTrue( $this->has_both_tables() );
				$this->assertTrue( $this->autoloaded( 'perfab_pages' ) );
			}
		);
	}

	public function test_each_site_has_its_own_map() {
		$two = $this->make_site();
		$this->boot_rest();
		Lifecycle::install();
		$this->insert_test( 'running' );
		$this->on_site(
			$two,
			function () {
				Lifecycle::install();
				$this->insert_test( 'draft' );
				$this->assertSame( 204, $this->send( 'view', 1 ) );
				$this->assertSame( array(), $this->counts() );
			}
		);
		$this->assertSame( array(), $this->counts() );

		$this->assertSame( 204, $this->send( 'view', 1 ) );
		$this->assertSame( array( 'view_a' => '1' ), $this->counts() );
		$this->on_site( $two, fn() => $this->assertSame( array(), $this->counts() ) );
	}

	public function test_network_activation_installs_every_site_and_schedules_only_where_a_test_runs() {
		$two   = $this->make_site();
		$three = $this->make_site();
		$all   = array( get_current_blog_id(), $two, $three );

		Lifecycle::activate( true );
		foreach ( $all as $id ) {
			$this->on_site(
				$id,
				function () {
					$this->assertTrue( $this->has_both_tables() );
					$this->assertSame( Lifecycle::DB_VERSION, (int) get_option( 'perfab_db_version' ) );
					$this->assertFalse( Jobs::is_scheduled( Lifecycle::CHECK_HOOK ) );
				}
			);
		}

		$this->on_site( $two, fn() => $this->insert_test( 'running' ) );
		Lifecycle::activate( true );
		foreach ( $all as $id ) {
			$scheduled = $this->on_site( $id, fn() => Jobs::is_scheduled( Lifecycle::CHECK_HOOK ) );
			$this->assertSame( $id === $two, $scheduled, "Site $id" );
		}

		Lifecycle::deactivate( true );
		foreach ( $all as $id ) {
			$this->on_site(
				$id,
				function () use ( $id, $two ) {
					$this->assertFalse( Jobs::is_scheduled( Lifecycle::CHECK_HOOK ) );
					$this->assertTrue( $this->has_both_tables() );
					$this->assertSame( $id === $two, \Performant\AbTesting\Tests::has_running() );
				}
			);
		}
	}

	public function test_uninstall_walks_the_network_100_at_a_time_by_site_id() {
		$this->make_site();
		$this->make_site();
		$calls = array();
		add_action(
			'parse_site_query',
			static function ( $query ) use ( &$calls ) {
				$calls[] = $query->query_vars;
			}
		);
		Lifecycle::uninstall();
		remove_all_actions( 'parse_site_query' );

		$this->assertNotEmpty( $calls );
		foreach ( $calls as $i => $vars ) {
			$this->assertSame( 100, (int) $vars['number'] );
			$this->assertSame( 'id', $vars['orderby'] );
			$this->assertSame( 'ASC', strtoupper( (string) $vars['order'] ) );
			$this->assertSame( $i * 100, (int) $vars['offset'] );
		}
		// Three sites are fewer than one batch, so the walk ends after one call.
		$this->assertCount( 1, $calls );
	}

	public function test_uninstall_leaves_nothing_on_any_site() {
		$two   = $this->make_site();
		$three = $this->make_site();
		Lifecycle::activate( true );
		$this->on_site( $two, fn() => $this->insert_test( 'running' ) );
		Lifecycle::activate( true );

		Lifecycle::uninstall();

		foreach ( array( get_current_blog_id(), $two, $three ) as $id ) {
			$this->on_site(
				$id,
				function () use ( $id ) {
					$this->assertFalse( $this->exists( Lifecycle::tests_table() ), "Site $id tests table" );
					$this->assertFalse( $this->exists( Lifecycle::counts_table() ), "Site $id counts table" );
					$this->assertSame( array(), $this->our_options(), "Site $id options" );
					$this->assertFalse( Jobs::is_scheduled( Lifecycle::CHECK_HOOK ), "Site $id job" );
				}
			);
		}
	}

	public function test_uninstall_keeps_the_data_of_the_site_that_asked() {
		$two   = $this->make_site();
		$three = $this->make_site();
		Lifecycle::activate( true );
		$this->on_site(
			$two,
			function () {
				update_option( 'perfab_keep_data', 1 );
				update_option(
					'perfab_events',
					array(
						array(
							'time' => '2026-12-01 00:00:00',
							'kind' => 'purge',
							'data' => array(),
						),
					),
					false
				);
			}
		);

		Lifecycle::uninstall();

		$this->on_site(
			$two,
			function () {
				$this->assertTrue( $this->has_both_tables() );
				$this->assertEqualsCanonicalizing( array( 'perfab_events', 'perfab_keep_data' ), $this->our_options() );
			}
		);
		foreach ( array( get_current_blog_id(), $three ) as $id ) {
			$this->on_site(
				$id,
				function () use ( $id ) {
					$this->assertFalse( $this->exists( Lifecycle::tests_table() ), "Site $id tests table" );
					$this->assertFalse( $this->exists( Lifecycle::counts_table() ), "Site $id counts table" );
					$this->assertSame( array(), $this->our_options(), "Site $id options" );
				}
			);
		}
	}
}
