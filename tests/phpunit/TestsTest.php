<?php
/**
 * Covers Tests: F1's field rules, the cap, the conditional status write and the map.
 *
 * @package Performant\AbTesting
 */

namespace Performant\AbTesting\Tests;

use Performant\AbTesting\Lifecycle;
use Performant\AbTesting\Tests;
use Performant\AbTesting\Transitions;
use WP_Error;
use WP_UnitTestCase;

/**
 * Real tables are needed, as in LifecycleTest.
 */
class TestsTest extends WP_UnitTestCase {

	/**
	 * True from fail_next() until its statement has been rewritten.
	 *
	 * @var bool
	 */
	private $fault_pending = false;

	public function set_up() {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->wipe();
		$this->set_permalink_structure( '/%postname%/' );
		Lifecycle::install();
	}

	public function tear_down() {
		remove_all_filters( 'query' );
		remove_all_filters( 'perfab_max_tests' );
		$this->wipe();
		parent::tear_down();
		// A fault that never met its statement would make the test prove nothing.
		$missed              = $this->fault_pending;
		$this->fault_pending = false;
		if ( $missed ) {
			$this->fail( 'fail_next matched nothing' );
		}
	}

	private function wipe(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS `' . Lifecycle::tests_table() . '`, `' . Lifecycle::counts_table() . '`' ); // phpcs:ignore WordPress.DB
		foreach ( array( 'perfab_pages', 'perfab_db_version', 'perfab_state' ) as $name ) {
			delete_option( $name );
		}
	}

	private function page(): int {
		return self::factory()->post->create( array( 'post_type' => 'page' ) );
	}

	private function input( int $post_id, array $over = array() ): array {
		return array_merge(
			array(
				'name'        => 'Test',
				'page'        => get_permalink( $post_id ),
				'goal'        => 'click',
				'goal_target' => '',
				'rate'        => '10',
				'lift'        => '25',
			),
			$over
		);
	}

	private function goal( string $goal, string $target ): array {
		return array(
			'goal'        => $goal,
			'goal_target' => $target,
		);
	}

	private function fields( $error ): array {
		$this->assertInstanceOf( WP_Error::class, $error );
		return $error->get_error_data()['fields'];
	}

	/**
	 * Create a test straight in the table, for the map and cap tests.
	 *
	 * @param int    $post_id The post.
	 * @param string $status  The status slug.
	 */
	private function insert( int $post_id, string $status = 'draft' ): int {
		global $wpdb;
		$now = gmdate( 'Y-m-d H:i:s' );
		// phpcs:ignore WordPress.DB
		$wpdb->insert(
			Lifecycle::tests_table(),
			array(
				'post_id'  => $post_id,
				'status'   => $status,
				'created'  => $now,
				'modified' => $now,
			)
		);
		return (int) $wpdb->insert_id;
	}

	public function test_create_stores_a_draft_with_the_planned_sample() {
		$id   = Tests::create( $this->input( $this->page() ) );
		$test = Tests::get( $id );
		$this->assertSame( 100, $test['baseline'] );
		$this->assertSame( 25, $test['lift'] );
		$this->assertSame( 2501, $test['planned'] );
		$this->assertSame( 'draft', $test['status'] );
		$this->assertSame( 'a', $test['shown'] );
	}

	public function test_comma_decimal_is_read_as_a_point() {
		$id = Tests::create( $this->input( $this->page(), array( 'rate' => '2,5' ) ) );
		$this->assertSame( 25, Tests::get( $id )['baseline'] );
	}

	public function test_lift_taking_rate_to_100_percent_saves_nothing() {
		$over   = array(
			'rate' => '60',
			'lift' => '70',
		);
		$result = Tests::create( $this->input( $this->page(), $over ) );
		$this->assertSame( 'That lift would take the rate to 100% or more. Lower the rate or the lift.', $this->fields( $result )['lift'] );
		$this->assertSame( array(), Tests::list() );
	}

	public function test_bad_pages_give_the_pages_texts() {
		$draft = self::factory()->post->create( array( 'post_status' => 'draft' ) );
		$this->assertSame( 'No published page or post was found at that address.', $this->fields( Tests::create( $this->input( $draft ) ) )['page'] );

		$posts_page = $this->page();
		update_option( 'page_for_posts', $posts_page );
		$this->assertStringContainsString( 'shows a list', $this->fields( Tests::create( $this->input( $posts_page ) ) )['page'] );
		$this->assertSame( array(), Tests::list() );
	}

	public function test_every_failure_is_reported_at_once() {
		$input  = $this->input(
			$this->page(),
			array(
				'name'        => '  ',
				'goal'        => 'link',
				'goal_target' => '/' . str_repeat( 'a', 200 ),
				'lift'        => '0',
			)
		);
		$fields = $this->fields( Tests::create( $input ) );
		$this->assertSame( array( 'name', 'goal_target', 'lift' ), array_keys( $fields ) );
		$this->assertSame( 'Enter a name.', $fields['name'] );
		$this->assertSame( 'Enter a lift between 1 and 500.', $fields['lift'] );
	}

	public function test_unknown_goal_and_bad_rates_are_refused() {
		$over   = array(
			'goal' => 'x',
			'rate' => '90.5',
		);
		$fields = $this->fields( Tests::validate( $this->input( $this->page(), $over ) ) );
		$this->assertSame( 'Choose a goal.', $fields['goal'] );
		$this->assertSame( 'Enter a conversion rate between 0.1 and 90.', $fields['rate'] );
		$this->assertArrayHasKey( 'rate', $this->fields( Tests::validate( $this->input( $this->page(), array( 'rate' => '0' ) ) ) ) );
	}

	public function test_scroll_and_time_targets_are_stored_as_digits() {
		foreach ( array( array( 'scroll', '50', '50' ), array( 'scroll', '050', '50' ), array( 'time', '10', '10' ) ) as list( $goal, $typed, $stored ) ) {
			$row = Tests::validate( $this->input( $this->page(), $this->goal( $goal, " {$typed} " ) ) );
			$this->assertSame( $stored, $row['goal_target'] );
		}
	}

	public function test_scroll_and_time_targets_out_of_range_are_refused() {
		$scroll = 'Enter a depth between 10 and 100.';
		$time   = 'Enter a number of seconds between 5 and 600.';
		foreach ( array( array( 'scroll', '9', $scroll ), array( 'scroll', '101', $scroll ), array( 'scroll', '1e1', $scroll ), array( 'scroll', '', $scroll ), array( 'time', '4', $time ), array( 'time', '601', $time ), array( 'time', '', $time ) ) as list( $goal, $typed, $text ) ) {
			$fields = $this->fields( Tests::validate( $this->input( $this->page(), $this->goal( $goal, $typed ) ) ) );
			$this->assertSame( $text, $fields['goal_target'], "{$goal} {$typed}" );
		}
	}

	public function test_link_address_is_stored_as_typed_after_trimming() {
		$target = '/' . str_repeat( 'a', 160 ) . '"</script>' . str_repeat( 'b', 29 );
		$this->assertSame( 200, strlen( $target ) );
		$over = $this->goal( 'link', "  $target  " );
		$id   = Tests::create( $this->input( $this->page(), $over ) );
		$this->assertSame( $target, Tests::get( $id )['goal_target'] );
	}

	public function test_goal_target_is_cleared_for_other_goals() {
		$id = Tests::create( $this->input( $this->page(), array( 'goal_target' => '/x' ) ) );
		$this->assertSame( '', Tests::get( $id )['goal_target'] );
	}

	public function test_cap_follows_the_filter() {
		add_filter( 'perfab_max_tests', fn() => 2 );
		$page = $this->page();
		Tests::create( $this->input( $page ) );
		Tests::create( $this->input( $page ) );
		$third = Tests::create( $this->input( $page ) );
		$this->assertSame( 'perfab_max_tests', $third->get_error_code() );
		$this->assertSame( 409, $third->get_error_data()['status'] );
		$this->assertSame( '2 tests is the limit. Delete a test you no longer need.', $third->get_error_message() );
	}

	public function test_only_a_draft_can_be_edited() {
		$id = Tests::create( $this->input( $this->page() ) );
		$this->assertTrue( Tests::update_status( $id, 'draft', 'running' ) );
		$before = Tests::get( $id );
		$result = Tests::update( $id, $this->input( $this->page(), array( 'name' => 'Other' ) ) );
		$this->assertSame( 'perfab_not_draft', $result->get_error_code() );
		$this->assertSame( 409, $result->get_error_data()['status'] );
		$this->assertSame( $before, Tests::get( $id ) );
		$this->assertSame( 'perfab_not_found', Tests::update( 9999, $this->input( $this->page() ) )->get_error_code() );
	}

	public function test_a_draft_can_be_edited() {
		$id = Tests::create( $this->input( $this->page() ) );
		$this->assertTrue( Tests::update( $id, $this->input( $this->page(), array( 'name' => 'New' ) ) ) );
		$this->assertSame( 'New', Tests::get( $id )['name'] );
	}

	public function test_status_write_is_conditional() {
		$id = $this->insert( 42 );
		$this->assertTrue( Tests::update_status( $id, 'draft', 'running' ) );
		$this->assertFalse( Tests::update_status( $id, 'draft', 'running' ) );
		// A stale "from" must not move a test that has already moved on: this changes a real row, so only the condition stops it.
		$this->assertFalse( Tests::update_status( $id, 'draft', 'complete' ) );
		$this->assertSame( 'running', Tests::get( $id )['status'] );
	}

	public function test_the_map_follows_every_write() {
		$a = $this->insert( 42 );
		$b = $this->insert( 42 );
		$this->insert( 108 );
		Tests::rebuild_map();
		Tests::update_status( $a, 'draft', 'running' );
		$this->assertSame( "42:$a:ra,42:$b:da,108:" . ( $b + 1 ) . ':da', get_option( 'perfab_pages' ) );

		$this->assertTrue( Tests::delete( $b ) );
		$this->assertSame( "42:$a:ra,108:" . ( $b + 1 ) . ':da', get_option( 'perfab_pages' ) );
		$this->assertSame( array( $a ), array_column( Tests::for_post( 42 ), 'id' ) );
		$expected = array(
			'draft'   => 1,
			'running' => 1,
		);
		$this->assertSame( $expected, Tests::count_by_status() );

		Tests::delete( $a );
		Tests::delete( $b + 1 );
		$this->assertSame( '', get_option( 'perfab_pages' ) );
	}

	public function test_shown_b_is_in_the_map() {
		$id     = $this->insert( 7, 'running' );
		$fields = array(
			'shown' => 'b',
			'bogus' => 'x',
		);
		Tests::update_status( $id, 'running', 'complete', $fields );
		$this->assertSame( "7:$id:cb", get_option( 'perfab_pages' ) );
	}

	public function test_activate_rebuilds_a_deleted_map() {
		$id = $this->insert( 5 );
		delete_option( 'perfab_pages' );
		Lifecycle::activate();
		$this->assertSame( "5:$id:da", get_option( 'perfab_pages' ) );
	}

	public function test_map_of_100_tests_fits_the_autoload_budget_and_list_pages() {
		for ( $i = 0; $i < 100; $i++ ) {
			$this->insert( 900000 + $i, 'running' );
		}
		Tests::rebuild_map();
		$this->assertLessThan( 1600, strlen( (string) get_option( 'perfab_pages' ) ) );
		$rows = Tests::list( '', 1 );
		$this->assertCount( 20, $rows );
		$this->assertSame( 100, $rows[0]['id'] );
		$this->assertCount( 20, Tests::list( 'running', 5 ) );
	}

	/**
	 * Make the next statement of one kind on the tests table invalid, as a failing database would.
	 *
	 * @param string $verb INSERT or UPDATE.
	 */
	private function fail_next( string $verb ): void {
		$table               = Lifecycle::tests_table();
		$this->fault_pending = true;
		$fault               = function ( $sql ) use ( &$fault, $verb, $table ) {
			if ( preg_match( '/^\s*' . $verb . '\s+(INTO\s+)?`' . preg_quote( $table, '/' ) . '`/i', $sql ) ) {
				// Remove itself, so later queries in the test are not broken too.
				remove_filter( 'query', $fault );
				$this->fault_pending = false;
				return 'PERFAB NOT SQL';
			}
			return $sql;
		};
		add_filter( 'query', $fault );
	}

	public function test_a_failed_insert_saves_nothing_and_leaves_the_map() {
		global $wpdb;
		$this->insert( 42 );
		Tests::rebuild_map();
		$map = get_option( 'perfab_pages' );
		$this->fail_next( 'INSERT' );

		$suppress = $wpdb->suppress_errors( true );
		$result   = Tests::create( $this->input( $this->page() ) );
		$wpdb->suppress_errors( $suppress );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'perfab_db_error', $result->get_error_code() );
		$this->assertCount( 1, Tests::list() );
		$this->assertSame( $map, get_option( 'perfab_pages' ) );
	}

	public function test_a_failed_update_changes_nothing_and_leaves_the_map() {
		global $wpdb;
		$id     = Tests::create( $this->input( $this->page() ) );
		$before = Tests::get( $id );
		$map    = get_option( 'perfab_pages' );
		$this->fail_next( 'UPDATE' );

		$suppress = $wpdb->suppress_errors( true );
		$result   = Tests::update( $id, $this->input( $this->page(), array( 'name' => 'Changed' ) ) );
		$wpdb->suppress_errors( $suppress );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'perfab_db_error', $result->get_error_code() );
		$this->assertSame( $before, Tests::get( $id ) );
		$this->assertSame( $map, get_option( 'perfab_pages' ) );
	}

	public function test_deleting_a_missing_test_returns_false_and_keeps_the_map() {
		$this->insert( 42 );
		Tests::rebuild_map();
		$map = get_option( 'perfab_pages' );
		// Stale on purpose: a rebuild after the failed delete would now add 43, so the map shows it.
		$this->insert( 43 );
		$this->assertFalse( Tests::delete( 999999 ) );
		$this->assertSame( $map, get_option( 'perfab_pages' ) );
	}

	public function test_the_share_is_saved_with_the_planned_sample_for_it(): void {
		foreach ( array(
			30 => 4331,
			70 => 1717,
			50 => 2501,
		) as $split => $planned ) {
			$test = Tests::get( Tests::create( $this->input( $this->page(), array( 'split' => (string) $split ) ) ) );
			$this->assertSame( $split, $test['split'] );
			$this->assertSame( $planned, $test['planned'] );
		}
	}

	public function test_no_share_or_an_empty_one_is_50(): void {
		$this->assertSame( 50, Tests::get( Tests::create( $this->input( $this->page() ) ) )['split'] );
		$this->assertSame( 50, Tests::get( Tests::create( $this->input( $this->page(), array( 'split' => ' ' ) ) ) )['split'] );
	}

	public function test_a_share_outside_10_to_90_or_not_a_whole_number_saves_nothing(): void {
		foreach ( array( '9', '91', '50.5', 'abc', '-20', '100' ) as $bad ) {
			$error = Tests::create( $this->input( $this->page(), array( 'split' => $bad ) ) );
			$this->assertWPError( $error, $bad );
			$this->assertSame( 'Enter a share between 10 and 90.', $error->get_error_data()['fields']['split'] );
		}
		$this->assertSame( 0, Tests::count_by_status()['draft'] ?? 0 );
	}

	public function test_reset_keeps_the_share(): void {
		$id = Tests::create( $this->input( $this->page(), array( 'split' => '30' ) ) );
		Transitions::start( $id );
		Transitions::reset( $id );
		$this->assertSame( 30, Tests::get( $id )['split'] );
	}
}
