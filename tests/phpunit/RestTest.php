<?php
/**
 * Covers Rest: POST /tests and PUT /tests/<id>, permission and error shape.
 *
 * @package Performant\AbTesting
 */

namespace Performant\AbTesting\Tests;

use Performant\AbTesting\Counts;
use Performant\AbTesting\Lifecycle;
use Performant\AbTesting\Stats;
use Performant\AbTesting\Tests;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Dispatches through WP_REST_Server, with real tables as in TestsTest.
 */
class RestTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->wipe();
		$this->set_permalink_structure( '/%postname%/' );
		Lifecycle::install();
		$GLOBALS['wp_rest_server'] = new \WP_REST_Server(); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- core's global.
		do_action( 'rest_api_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- core's hook.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down() {
		remove_all_filters( 'query' );
		remove_all_filters( 'perfab_max_tests' );
		remove_all_filters( 'perfab_capability' );
		$GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- core's global.
		$this->wipe();
		parent::tear_down();
	}

	private function wipe(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS `' . Lifecycle::tests_table() . '`, `' . Lifecycle::counts_table() . '`' ); // phpcs:ignore WordPress.DB
		foreach ( array( 'perfab_pages', 'perfab_db_version', 'perfab_state', 'perfab_events', 'perfab_keep_data' ) as $name ) {
			delete_option( $name );
		}
	}

	private function body( array $over = array() ): array {
		$post = self::factory()->post->create( array( 'post_type' => 'page' ) );
		return array_merge(
			array(
				'name'        => 'Test',
				'page'        => get_permalink( $post ),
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

	private function send( string $method, string $path, array $body = array() ) {
		$request = new WP_REST_Request( $method, '/performant-ab/v1' . $path );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body( wp_json_encode( $body ) );
		return rest_get_server()->dispatch( $request );
	}

	private function rows(): int {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM `' . Lifecycle::tests_table() . '`' ); // phpcs:ignore WordPress.DB
	}

	public function test_create_answers_201_with_the_test(): void {
		$response = $this->send( 'POST', '/tests', $this->body() );
		$data     = $response->get_data();
		$this->assertSame( 201, $response->get_status() );
		$this->assertSame( 2501, $data['planned'] );
		$this->assertSame( 'draft', $data['status'] );
		$id = $data['id'];
		$this->assertSame( array( "perfab-{$id}-a", "perfab-{$id}-b", "perfab-goal-{$id}" ), $data['classes'] );
		$this->assertNotSame( '', $data['page_url'] );
		$this->assertNull( $data['started'] );
	}

	public function test_create_invalid_answers_400_and_adds_no_row(): void {
		$body     = $this->body(
			array(
				'rate' => '60',
				'lift' => '70',
			)
		);
		$response = $this->send( 'POST', '/tests', $body );
		$data     = $response->get_data();
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'perfab_invalid', $data['code'] );
		$this->assertStringContainsString( '100% or more', $data['data']['fields']['lift'] );
		$this->assertSame( 0, $this->rows() );
	}

	public function test_changing_to_time_with_an_empty_target_is_refused_and_changes_nothing(): void {
		$id       = $this->send( 'POST', '/tests', $this->body( $this->goal( 'scroll', '50' ) ) )->get_data()['id'];
		$response = $this->send( 'PUT', "/tests/{$id}", $this->body( $this->goal( 'time', '' ) ) );
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'Enter a number of seconds between 5 and 600.', $response->get_data()['data']['fields']['goal_target'] );
		$this->assertSame( 'scroll', Tests::get( $id )['goal'] );
		$this->assertSame( '50', Tests::get( $id )['goal_target'] );
	}

	public function test_an_unknown_goal_answers_400_perfab_bad_goal(): void {
		$response = $this->send( 'POST', '/tests', $this->body( array( 'goal' => 'hover' ) ) );
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'perfab_bad_goal', $response->get_data()['code'] );
		$this->assertSame( 'Choose a goal.', $response->get_data()['data']['fields']['goal'] );
		$this->assertSame( 0, $this->rows() );
	}

	public function test_a_subscriber_cannot_save_a_scroll_goal(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$response = $this->send( 'POST', '/tests', $this->body( $this->goal( 'scroll', '50' ) ) );
		$this->assertSame( 403, $response->get_status() );
	}

	public function test_update_a_draft_changes_the_row(): void {
		$id       = $this->send( 'POST', '/tests', $this->body() )->get_data()['id'];
		$response = $this->send( 'PUT', "/tests/{$id}", $this->body( array( 'name' => 'Renamed' ) ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'Renamed', Tests::get( $id )['name'] );
	}

	public function test_update_a_running_test_answers_409_and_changes_nothing(): void {
		$id = $this->send( 'POST', '/tests', $this->body() )->get_data()['id'];
		Tests::update_status( $id, 'draft', 'running' );
		$response = $this->send( 'PUT', "/tests/{$id}", $this->body( array( 'name' => 'Renamed' ) ) );
		$this->assertSame( 409, $response->get_status() );
		$this->assertSame( 'perfab_not_draft', $response->get_data()['code'] );
		$this->assertSame( 'Test', Tests::get( $id )['name'] );
	}

	/**
	 * Count purges per page through our own hook.
	 *
	 * @return array<int,int> Page ids in the order purged.
	 */
	private function watch_purges(): \ArrayObject {
		$seen = new \ArrayObject();
		add_action(
			'perfab_page_changed',
			static function ( $id ) use ( $seen ) {
				$seen[] = $id;
			}
		);
		return $seen;
	}

	private function purge_entries(): array {
		return array_values(
			array_filter(
				\Performant\AbTesting\Core\Events::last( 50 ),
				static fn( array $e ): bool => 'purge' === $e['kind']
			)
		);
	}

	public function test_create_purges_its_page_once_and_logs_it(): void {
		$seen = $this->watch_purges();
		$body = $this->body();
		$data = $this->send( 'POST', '/tests', $body )->get_data();
		$this->assertSame( array( $data['post_id'] ), $seen->getArrayCopy() );
		$entries = $this->purge_entries();
		$this->assertCount( 1, $entries );
		$this->assertSame(
			array(
				'test'   => $data['id'],
				'purged' => $data['post_id'],
			),
			$entries[0]['data']
		);
	}

	public function test_moving_a_draft_purges_the_old_page_then_the_new(): void {
		$first  = $this->body();
		$second = $this->body();
		$data   = $this->send( 'POST', '/tests', $first )->get_data();
		$old    = $data['post_id'];
		$seen   = $this->watch_purges();
		$resp   = $this->send( 'PUT', "/tests/{$data['id']}", $second );
		$new    = $resp->get_data()['post_id'];
		$this->assertNotSame( $old, $new );
		$this->assertSame( array( $old, $new ), $seen->getArrayCopy() );
		$this->assertCount( 3, $this->purge_entries() );
		$entries = array_filter( explode( ',', (string) get_option( 'perfab_pages' ) ) );
		$this->assertContains( "{$new}:{$data['id']}:da", $entries );
		$this->assertEmpty( array_filter( $entries, static fn( string $e ): bool => str_starts_with( $e, "{$old}:" ) ) );
	}

	public function test_editing_the_name_alone_purges_nothing(): void {
		$body = $this->body();
		$id   = $this->send( 'POST', '/tests', $body )->get_data()['id'];
		$seen = $this->watch_purges();
		$this->send( 'PUT', "/tests/{$id}", array_merge( $body, array( 'name' => 'Renamed' ) ) );
		$this->assertSame( array(), $seen->getArrayCopy() );
		$this->assertCount( 1, $this->purge_entries() );
	}

	public function test_a_failed_edit_or_create_purges_nothing(): void {
		$body = $this->body();
		$id   = $this->send( 'POST', '/tests', $body )->get_data()['id'];
		$seen = $this->watch_purges();
		$this->assertSame( 400, $this->send( 'PUT', "/tests/{$id}", array_merge( $this->body(), array( 'name' => '' ) ) )->get_status() );
		$this->assertSame( 400, $this->send( 'POST', '/tests', array_merge( $this->body(), array( 'name' => '' ) ) )->get_status() );
		$this->assertSame( array(), $seen->getArrayCopy() );
		$this->assertCount( 1, $this->purge_entries() );
	}

	public function test_update_a_missing_test_answers_404(): void {
		$this->assertSame( 404, $this->send( 'PUT', '/tests/999', $this->body() )->get_status() );
	}

	public function test_logged_out_gets_401_and_a_subscriber_403(): void {
		$id = $this->send( 'POST', '/tests', $this->body() )->get_data()['id'];
		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->send( 'POST', '/tests', $this->body() )->get_status() );
		$this->assertSame( 401, $this->send( 'PUT', "/tests/{$id}", $this->body( array( 'name' => 'X' ) ) )->get_status() );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 403, $this->send( 'POST', '/tests', $this->body() )->get_status() );
		$this->assertSame( 403, $this->send( 'PUT', "/tests/{$id}", $this->body( array( 'name' => 'X' ) ) )->get_status() );
		$this->assertSame( 1, $this->rows() );
		$this->assertSame( 'Test', Tests::get( $id )['name'] );
	}

	public function test_settings_saves_keep_data_without_autoload(): void {
		global $wpdb;
		$response = $this->send( 'POST', '/settings', array( 'keep_data' => true ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'keep_data' => true ), $response->get_data() );
		$this->assertSame( '1', (string) get_option( 'perfab_keep_data' ) );
		$autoload = $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", 'perfab_keep_data' ) ); // phpcs:ignore WordPress.DB
		$this->assertContains( $autoload, array( 'no', 'off' ) );
		$response = $this->send( 'POST', '/settings', array( 'keep_data' => false ) );
		$this->assertSame( array( 'keep_data' => false ), $response->get_data() );
		$this->assertEmpty( get_option( 'perfab_keep_data' ) );
	}

	public function test_settings_rejects_a_missing_or_non_boolean_value(): void {
		update_option( 'perfab_keep_data', 1, false );
		$this->assertSame( 400, $this->send( 'POST', '/settings' )->get_status() );
		$this->assertSame( 400, $this->send( 'POST', '/settings', array( 'keep_data' => 'maybe' ) )->get_status() );
		$this->assertSame( '1', (string) get_option( 'perfab_keep_data' ) );
	}

	public function test_settings_needs_the_capability(): void {
		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->send( 'POST', '/settings', array( 'keep_data' => true ) )->get_status() );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 403, $this->send( 'POST', '/settings', array( 'keep_data' => true ) )->get_status() );
		$this->assertFalse( get_option( 'perfab_keep_data' ) );
	}

	public function test_the_capability_is_filterable(): void {
		add_filter( 'perfab_capability', static fn() => 'edit_posts' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( 201, $this->send( 'POST', '/tests', $this->body() )->get_status() );
	}

	public function test_the_cap_answers_409(): void {
		add_filter( 'perfab_max_tests', static fn() => 1 );
		$this->assertSame( 201, $this->send( 'POST', '/tests', $this->body() )->get_status() );
		$response = $this->send( 'POST', '/tests', $this->body() );
		$this->assertSame( 409, $response->get_status() );
		$this->assertSame( 'perfab_max_tests', $response->get_data()['code'] );
	}

	private function draft( array $over = array() ): int {
		return (int) $this->send( 'POST', '/tests', $this->body( $over ) )->get_data()['id'];
	}

	public function test_start_and_end_walk_a_test_through_its_states(): void {
		$id       = $this->draft();
		$response = $this->send( 'POST', "/tests/{$id}/start" );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'running', $response->get_data()['status'] );
		$again = $this->send( 'POST', "/tests/{$id}/start" );
		$this->assertSame( 409, $again->get_status() );
		$this->assertSame( 'perfab_not_draft', $again->get_data()['code'] );

		$ended = $this->send( 'POST', "/tests/{$id}/end" );
		$this->assertSame( 200, $ended->get_status() );
		$this->assertSame( 'stopped', $ended->get_data()['status'] );
		$this->assertSame( 'early', $ended->get_data()['result'] );
		$twice = $this->send( 'POST', "/tests/{$id}/end" );
		$this->assertSame( 409, $twice->get_status() );
		$this->assertSame( 'perfab_not_running', $twice->get_data()['code'] );
	}

	public function test_start_answers_409_for_a_busy_page_and_a_gone_page(): void {
		$first = $this->draft();
		$page  = Tests::get( $first )['post_id'];
		$other = $this->draft( array( 'page' => get_permalink( $page ) ) );
		$this->assertSame( 200, $this->send( 'POST', "/tests/{$first}/start" )->get_status() );
		$busy = $this->send( 'POST', "/tests/{$other}/start" );
		$this->assertSame( 409, $busy->get_status() );
		$this->assertSame( 'perfab_page_busy', $busy->get_data()['code'] );

		$third = $this->draft();
		wp_trash_post( Tests::get( $third )['post_id'] );
		$gone = $this->send( 'POST', "/tests/{$third}/start" );
		$this->assertSame( 409, $gone->get_status() );
		$this->assertSame( 'perfab_page_gone', $gone->get_data()['code'] );
	}

	public function test_start_and_end_answer_404_for_a_missing_test(): void {
		$this->assertSame( 404, $this->send( 'POST', '/tests/999999/start' )->get_status() );
		$this->assertSame( 404, $this->send( 'POST', '/tests/999999/end' )->get_status() );
	}

	public function test_start_and_end_need_the_capability(): void {
		$id = $this->draft();
		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->send( 'POST', "/tests/{$id}/start" )->get_status() );
		$this->assertSame( 401, $this->send( 'POST', "/tests/{$id}/end" )->get_status() );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 403, $this->send( 'POST', "/tests/{$id}/start" )->get_status() );
		$this->assertSame( 403, $this->send( 'POST', "/tests/{$id}/end" )->get_status() );
		$this->assertSame( 'draft', Tests::get( $id )['status'] );
	}

	private function get_for( ?int $post ) {
		$request = new WP_REST_Request( 'GET', '/performant-ab/v1/tests' );
		if ( null !== $post ) {
			$request->set_param( 'post', $post );
		}
		return rest_get_server()->dispatch( $request );
	}

	public function test_editor_lists_the_tests_of_a_page_they_may_edit(): void {
		$body = $this->body( array( 'name' => 'Hero' ) );
		$id   = $this->send( 'POST', '/tests', $body )->get_data()['id'];
		$post = Tests::get( $id )['post_id'];
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$response = $this->get_for( $post );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame(
			array(
				array(
					'id'     => $id,
					'name'   => 'Hero',
					'status' => 'draft',
				),
			),
			$response->get_data()
		);
		$this->assertSame( 403, $this->send( 'POST', '/tests', $body )->get_status() );
		$this->assertSame( 403, $this->send( 'PUT', "/tests/{$id}", $body )->get_status() );
	}

	public function test_page_without_tests_gives_an_empty_list(): void {
		$post = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$this->assertSame( array(), $this->get_for( $post )->get_data() );
	}

	public function test_author_who_cannot_edit_the_page_gets_403(): void {
		$post = self::factory()->post->create( array( 'post_type' => 'page' ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$this->assertSame( 403, $this->get_for( $post )->get_status() );
	}

	public function test_logged_out_gets_401_and_missing_post_400(): void {
		$post = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$this->assertSame( 400, $this->get_for( null )->get_status() );
		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->get_for( $post )->get_status() );
	}

	private function entries(): array {
		return \Performant\AbTesting\Core\Events::last( 50 );
	}

	public function test_start_and_end_purge_once_and_log_one_entry_each(): void {
		$id     = $this->draft();
		$seen   = $this->watch_purges();
		$before = count( $this->entries() );
		$purges = count( $this->purge_entries() );
		$this->send( 'POST', "/tests/{$id}/start" );
		$this->assertCount( 1, $seen );
		$this->assertCount( $before + 1, $this->entries() );
		$this->send( 'POST', "/tests/{$id}/end" );
		$this->assertCount( 2, $seen );
		$this->assertCount( $before + 2, $this->entries() );
		$this->assertCount( $purges, $this->purge_entries() );
	}

	private function seed_counts( int $id ): void {
		foreach ( array(
			'view_a' => 1240,
			'conv_a' => 130,
			'view_b' => 1198,
			'conv_b' => 150,
		) as $metric => $n ) {
			global $wpdb;
			$wpdb->query( $wpdb->prepare( 'INSERT INTO `' . Lifecycle::counts_table() . '` (test_id, metric, n) VALUES (%d, %s, %d)', $id, $metric, $n ) ); // phpcs:ignore WordPress.DB
		}
	}

	public function test_get_gives_counts_and_no_rate_or_verdict_while_running(): void {
		$id = $this->draft();
		$this->send( 'POST', "/tests/{$id}/start" );
		$this->seed_counts( $id );
		$response = $this->send( 'GET', "/tests/{$id}" );
		$data     = $response->get_data();
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 1240, $data['counts']['view_a'] );
		$this->assertSame( 130, $data['counts']['conv_a'] );
		$this->assertSame( 1198, $data['counts']['view_b'] );
		$this->assertSame( 150, $data['counts']['conv_b'] );
		$this->assertNull( $data['result_text'] );
		$json = wp_json_encode( $data );
		$this->assertStringNotContainsString( '%', $json );
		foreach ( array( 'winner', 'better', 'leading' ) as $word ) {
			$this->assertStringNotContainsStringIgnoringCase( $word, $json );
		}
	}

	public function test_get_gives_result_text_after_end_and_404_for_none(): void {
		$id = $this->draft();
		$this->send( 'POST', "/tests/{$id}/start" );
		$this->seed_counts( $id );
		$this->send( 'POST', "/tests/{$id}/end" );
		$data = $this->send( 'GET', "/tests/{$id}" )->get_data();
		$this->assertStringContainsString( 'A: 1,240 views, B: 1,198, of ' . number_format_i18n( $data['planned'] ) . ' each', $data['result_text'] );
		$this->assertStringNotContainsString( '%', wp_json_encode( $data['counts'] ) );
		$this->assertSame( 404, $this->send( 'GET', '/tests/999999' )->get_status() );
	}

	public function test_a_stopped_share_of_30_names_both_planned_samples(): void {
		$id = $this->draft( array( 'split' => '30' ) );
		$this->send( 'POST', "/tests/{$id}/start" );
		$this->seed_counts( $id );
		$this->send( 'POST', "/tests/{$id}/end" );
		$text = $this->send( 'GET', "/tests/{$id}" )->get_data()['result_text'];
		$test = Tests::get( $id );
		$this->assertStringContainsString( 'of ' . number_format_i18n( $test['planned'] ) . ' for A and ' . number_format_i18n( Stats::planned_b( $test['planned'], 30 ) ) . ' for B', $text );
		$this->assertStringNotContainsString( '%', $text );
		foreach ( array( 'winner', 'better', 'leading' ) as $word ) {
			$this->assertStringNotContainsStringIgnoringCase( $word, $text );
		}
	}

	public function test_show_reset_and_delete_answer_and_refuse_as_specified(): void {
		$id = $this->draft();
		$this->assertSame( 409, $this->send( 'POST', "/tests/{$id}/show", array( 'version' => 'b' ) )->get_status() );
		$this->assertSame( 'perfab_not_started', $this->send( 'POST', "/tests/{$id}/show", array( 'version' => 'b' ) )->get_data()['code'] );
		$this->send( 'POST', "/tests/{$id}/start" );
		foreach ( array( 'POST /show', 'POST /reset', 'DELETE ' ) as $call ) {
			list( $method, $suffix ) = explode( ' ', $call );
			$r                       = $this->send( $method, "/tests/{$id}{$suffix}", array( 'version' => 'b' ) );
			$this->assertSame( 409, $r->get_status() );
			$this->assertSame( 'perfab_running', $r->get_data()['code'] );
		}
		$this->send( 'POST', "/tests/{$id}/end" );
		$this->assertSame( 400, $this->send( 'POST', "/tests/{$id}/show", array( 'version' => 'c' ) )->get_status() );
		$shown = $this->send( 'POST', "/tests/{$id}/show", array( 'version' => 'b' ) );
		$this->assertSame( 200, $shown->get_status() );
		$this->assertSame( 'b', $shown->get_data()['shown'] );
		$reset = $this->send( 'POST', "/tests/{$id}/reset" );
		$this->assertSame( 200, $reset->get_status() );
		$this->assertSame( 'draft', $reset->get_data()['status'] );
		$deleted = $this->send( 'DELETE', "/tests/{$id}" );
		$this->assertSame( 200, $deleted->get_status() );
		$expected = array(
			'deleted' => true,
			'id'      => $id,
		);
		$this->assertSame( $expected, $deleted->get_data() );
		$this->assertNull( Tests::get( $id ) );
	}

	public function test_new_routes_answer_404_and_check_the_capability(): void {
		foreach ( array( 'POST /show', 'POST /reset', 'POST /stale', 'DELETE ' ) as $call ) {
			list( $method, $suffix ) = explode( ' ', $call );
			$this->assertSame( 404, $this->send( $method, "/tests/999999{$suffix}", array( 'version' => 'a' ) )->get_status() );
		}
		$id = $this->draft();
		foreach ( array( 0, self::factory()->user->create( array( 'role' => 'subscriber' ) ) ) as $user ) {
			wp_set_current_user( $user );
			foreach ( array( 'GET ', 'POST /show', 'POST /reset', 'POST /stale', 'DELETE ' ) as $call ) {
				list( $method, $suffix ) = explode( ' ', $call );
				$status                  = $this->send( $method, "/tests/{$id}{$suffix}", array( 'version' => 'a' ) )->get_status();
				$this->assertSame( $user ? 403 : 401, $status );
			}
		}
		$this->assertNotNull( Tests::get( $id ) );
	}

	public function test_stale_clears_only_that_test(): void {
		Counts::add( 3, 'stale' );
		Counts::add( 7, 'stale' );
		$id = $this->draft();
		Counts::add( $id, 'stale' );
		$seen     = $this->watch_purges();
		$response = $this->send( 'POST', "/tests/{$id}/stale" );
		$this->assertSame( 200, $response->get_status() );
		$expected = array(
			'id'    => $id,
			'stale' => 0,
		);
		$this->assertSame( $expected, $response->get_data() );
		$this->assertSame( 0, Counts::for_test( $id )['stale'] );
		$this->assertSame( 1, Counts::for_test( 7 )['stale'] );
		$this->assertCount( 0, $seen );
	}

	public function test_the_share_defaults_to_50_and_is_refused_outside_10_to_90(): void {
		$response = $this->send( 'POST', '/tests', $this->body() );
		$this->assertSame( 50, $response->get_data()['split'] );
		$bad = $this->send( 'POST', '/tests', $this->body( array( 'split' => '9' ) ) );
		$this->assertSame( 400, $bad->get_status() );
		$this->assertArrayHasKey( 'split', $bad->get_data()['data']['fields'] );
	}

	public function test_the_share_cannot_change_on_a_running_test(): void {
		$id = $this->send( 'POST', '/tests', $this->body( array( 'split' => '30' ) ) )->get_data()['id'];
		Tests::update_status( $id, 'draft', 'running' );
		$response = $this->send( 'PUT', "/tests/{$id}", $this->body( array( 'split' => '70' ) ) );
		$this->assertSame( 409, $response->get_status() );
		$this->assertSame( 'perfab_not_draft', $response->get_data()['code'] );
		$this->assertSame( 30, Tests::get( $id )['split'] );
	}
}
