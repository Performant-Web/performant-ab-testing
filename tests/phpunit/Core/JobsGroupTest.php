<?php
/**
 * Removing our Action Scheduler group and its rows (QUALITY §3.1: nothing with our prefix after uninstall).
 *
 * @package Performant\AbTesting
 */

namespace Performant\AbTesting\Tests\Core;

use Performant\AbTesting\Core\Jobs;
use WP_UnitTestCase;

/**
 * The three tables are made here with the columns the code uses, under a table prefix of their own so
 * that a real Action Scheduler in the test database is never touched. WP_UnitTestCase turns CREATE TABLE
 * into a temporary table.
 */
class JobsGroupTest extends WP_UnitTestCase {

	/**
	 * The real table prefix, put back after each test.
	 *
	 * @var string
	 */
	private $prefix = '';

	public function set_up() {
		parent::set_up();
		global $wpdb;
		$this->prefix = $wpdb->prefix;
		$wpdb->prefix = 'perfabtest_'; // Only the queries of this class run while it is set; tear_down restores it.
		// phpcs:disable WordPress.DB, PluginCheck.Security.DirectDB
		$wpdb->query( "CREATE TABLE {$wpdb->prefix}actionscheduler_groups ( group_id bigint unsigned NOT NULL AUTO_INCREMENT, slug varchar(255) NOT NULL, PRIMARY KEY (group_id) )" );
		$wpdb->query( "CREATE TABLE {$wpdb->prefix}actionscheduler_actions ( action_id bigint unsigned NOT NULL AUTO_INCREMENT, hook varchar(191) NOT NULL, group_id bigint unsigned NOT NULL DEFAULT 0, PRIMARY KEY (action_id) )" );
		$wpdb->query( "CREATE TABLE {$wpdb->prefix}actionscheduler_logs ( log_id bigint unsigned NOT NULL AUTO_INCREMENT, action_id bigint unsigned NOT NULL, PRIMARY KEY (log_id) )" );
		// phpcs:enable
	}

	public function tear_down() {
		global $wpdb;
		// phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB
		$wpdb->query( "DROP TEMPORARY TABLE IF EXISTS {$wpdb->prefix}actionscheduler_groups, {$wpdb->prefix}actionscheduler_actions, {$wpdb->prefix}actionscheduler_logs" );
		$wpdb->prefix = $this->prefix;
		parent::tear_down();
	}

	private function rows( string $table, string $where = '1=1' ): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}actionscheduler_{$table} WHERE {$where}" );
	}

	private function add_action( string $hook, int $group ): int {
		global $wpdb;
		// phpcs:disable WordPress.DB
		$wpdb->insert(
			$wpdb->prefix . 'actionscheduler_actions',
			array(
				'hook'     => $hook,
				'group_id' => $group,
			)
		);
		$id = (int) $wpdb->insert_id;
		$wpdb->insert( $wpdb->prefix . 'actionscheduler_logs', array( 'action_id' => $id ) );
		// phpcs:enable
		return $id;
	}

	public function test_remove_group_deletes_our_group_actions_and_logs_only() {
		global $wpdb;
		$wpdb->insert( $wpdb->prefix . 'actionscheduler_groups', array( 'slug' => 'perfab' ) ); // phpcs:ignore WordPress.DB
		$ours = (int) $wpdb->insert_id;
		$wpdb->insert( $wpdb->prefix . 'actionscheduler_groups', array( 'slug' => 'other' ) ); // phpcs:ignore WordPress.DB
		$other = (int) $wpdb->insert_id;
		$this->add_action( 'perfab_check', $ours );
		$this->add_action( 'perfab_check', $ours );
		$this->add_action( 'other_hook', $other );

		Jobs::remove_group();

		$this->assertSame( 0, $this->rows( 'groups', "slug = 'perfab'" ) );
		$this->assertSame( 0, $this->rows( 'actions', "group_id = {$ours}" ) );
		$this->assertSame( 1, $this->rows( 'logs' ), 'only the other plugin\'s log row is left' );
		$this->assertSame( 1, $this->rows( 'groups', "slug = 'other'" ) );
		$this->assertSame( 1, $this->rows( 'actions', "group_id = {$other}" ) );
	}

	public function test_remove_group_is_bounded_by_batches() {
		global $wpdb;
		$wpdb->insert( $wpdb->prefix . 'actionscheduler_groups', array( 'slug' => 'perfab' ) ); // phpcs:ignore WordPress.DB
		$ours = (int) $wpdb->insert_id;
		for ( $i = 0; $i < 7; $i++ ) {
			$this->add_action( 'perfab_check', $ours );
		}
		Jobs::remove_group( 3 );
		$this->assertSame( 0, $this->rows( 'actions' ) );
		$this->assertSame( 0, $this->rows( 'groups' ) );
	}

	public function test_remove_group_without_action_scheduler_tables_does_nothing() {
		global $wpdb;
		$wpdb->query( "DROP TEMPORARY TABLE {$wpdb->prefix}actionscheduler_groups" ); // phpcs:ignore WordPress.DB
		$this->expectOutputString( '' ); // A database error would be printed.
		Jobs::remove_group();
	}
}
