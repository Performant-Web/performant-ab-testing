<?php
/**
 * Covers Count\Route: the four checks, the metrics, and the always-empty 204 (SPEC F4, §10, §13).
 *
 * @package Performant\AbTesting
 */

namespace Performant\AbTesting\Tests\Count;

use Performant\AbTesting\Counts;
use Performant\AbTesting\Lifecycle;
use Performant\AbTesting\Tests;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Real tables are needed, as in CountsTest.
 */
class RouteTest extends WP_UnitTestCase {

	/**
	 * The running test.
	 *
	 * @var int
	 */
	private int $id = 0;

	public function set_up() {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->wipe();
		Lifecycle::install();
		$this->id = $this->make_test( 'running' );
		do_action( 'rest_api_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Core's hook.
	}

	public function tear_down() {
		remove_all_filters( 'query' );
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

	private function make_test( string $status ): int {
		global $wpdb;
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$wpdb->insert( // phpcs:ignore WordPress.DB
			Lifecycle::tests_table(),
			array(
				'post_id'  => $page,
				'name'     => 'T',
				'status'   => 'draft',
				'created'  => gmdate( 'Y-m-d H:i:s' ),
				'modified' => gmdate( 'Y-m-d H:i:s' ),
			)
		);
		$id = (int) $wpdb->insert_id;
		if ( 'draft' !== $status ) {
			Tests::update_status( $id, 'draft', $status );
		} else {
			Tests::rebuild_map();
		}
		return $id;
	}

	private function send( string $body, array $headers = array() ) {
		$request = new WP_REST_Request( 'POST', '/performant-ab/v1/count' );
		$request->set_header( 'content-type', 'text/plain' );
		foreach ( $headers as $name => $value ) {
			$request->set_header( $name, $value );
		}
		$request->set_body( $body );
		return rest_do_request( $request );
	}

	private function msg( string $e, string $v = 'a', ?int $t = null ): string {
		return wp_json_encode(
			array(
				't' => $t ?? $this->id,
				'e' => $e,
				'v' => $v,
			)
		);
	}

	private function counts( ?int $id = null ): array {
		return Counts::for_test( $id ?? $this->id );
	}

	private function zeros(): array {
		return array_fill_keys( Counts::METRICS, 0 );
	}

	public function test_a_view_is_counted_with_one_query_and_an_empty_204() {
		global $wpdb;
		wp_load_alloptions();
		$before   = $wpdb->num_queries;
		$response = $this->send( $this->msg( 'view', 'b' ) );
		$after    = $wpdb->num_queries;

		$this->assertSame( 204, $response->get_status() );
		$this->assertNull( $response->get_data() );
		$this->assertSame( 1, $after - $before );
		$this->assertSame( array_replace( $this->zeros(), array( 'view_b' => 1 ) ), $this->counts() );
	}

	public function test_conv_late_and_missing_are_counted() {
		$this->send( $this->msg( 'conv', 'a' ) );
		$this->send( $this->msg( 'late', '' ) );
		$this->send( '{"t":' . $this->id . ',"e":"missing"}' );
		$expected = array_replace(
			$this->zeros(),
			array(
				'conv_a'  => 1,
				'late'    => 1,
				'missing' => 1,
			)
		);
		$this->assertSame( $expected, $this->counts() );
	}

	/**
	 * A refused request answers 204 and changes nothing.
	 *
	 * @dataProvider refused
	 * @param string $body    The body.
	 * @param array  $headers The headers.
	 */
	public function test_a_refused_request_answers_204_and_changes_nothing( string $body, array $headers ) {
		$draft = $this->make_test( 'draft' );
		$body  = str_replace( array( '%ID%', '%DRAFT%' ), array( (string) $this->id, (string) $draft ), $body );
		$r     = $this->send( $body, $headers );
		$this->assertSame( 204, $r->get_status() );
		$this->assertNull( $r->get_data() );
		$this->assertSame( $this->zeros(), $this->counts() );
		$this->assertSame( $this->zeros(), $this->counts( $draft ) );
	}

	public static function refused(): array {
		$ok = '{"t":%ID%,"e":"view","v":"a"}';
		return array(
			'not json'     => array( 'nope', array() ),
			'201 bytes'    => array( '{"t":%ID%,"e":"view","v":"a","x":"' . str_repeat( 'y', 170 ) . '"}', array() ),
			'array'        => array( '[1,2]', array() ),
			'no v'         => array( '{"t":%ID%,"e":"view"}', array() ),
			't as string'  => array( '{"t":"%ID%","e":"view","v":"a"}', array() ),
			't as float'   => array( '{"t":%ID%.0,"e":"view","v":"a"}', array() ),
			'e click'      => array( '{"t":%ID%,"e":"click","v":"a"}', array() ),
			'unknown test' => array( '{"t":999,"e":"view","v":"a"}', array() ),
			'draft test'   => array( '{"t":%DRAFT%,"e":"view","v":"a"}', array() ),
			'cross-site'   => array( $ok, array( 'Sec-Fetch-Site' => 'cross-site' ) ),
			'googlebot'    => array( $ok, array( 'User-Agent' => 'Googlebot/2.1' ) ),
			'headless'     => array( $ok, array( 'User-Agent' => 'Mozilla/5.0 HeadlessChrome/120' ) ),
		);
	}

	public function test_same_origin_and_no_header_are_counted() {
		$this->send( $this->msg( 'view' ), array( 'Sec-Fetch-Site' => 'same-origin' ) );
		$this->send( $this->msg( 'view' ) );
		$this->assertSame( 2, $this->counts()['view_a'] );
	}

	/**
	 * A view after the end is stale; a conversion is ignored.
	 *
	 * @dataProvider ended
	 * @param string $status The ending status.
	 */
	public function test_an_ended_test_counts_a_view_as_stale_and_ignores_a_conversion( string $status ) {
		$id = $this->make_test( 'running' );
		Tests::update_status( $id, 'running', $status );
		$this->send( $this->msg( 'view', 'a', $id ) );
		$this->send( $this->msg( 'conv', 'a', $id ) );
		$this->assertSame( array_replace( $this->zeros(), array( 'stale' => 1 ) ), $this->counts( $id ) );
	}

	public static function ended(): array {
		return array(
			'complete' => array( 'complete' ),
			'stopped'  => array( 'stopped' ),
			'expired'  => array( 'expired' ),
		);
	}

	public function test_without_a_map_nothing_is_stored_and_no_query_of_ours_runs() {
		global $wpdb;
		delete_option( 'perfab_pages' );
		wp_cache_flush();
		$ours = 0;
		add_filter(
			'query',
			static function ( $sql ) use ( &$ours ) {
				if ( str_contains( $sql, 'perfab_counts' ) || str_contains( $sql, 'perfab_tests' ) ) {
					++$ours;
				}
				return $sql;
			}
		);
		$r = $this->send( $this->msg( 'view' ) );
		$this->assertSame( 204, $r->get_status() );
		$this->assertSame( 0, $ours );
		$this->assertSame( $this->zeros(), $this->counts() );
	}

	public function test_counting_changes_only_count_rows_and_makes_no_http_request() {
		global $wpdb;
		$http = 0;
		add_filter(
			'pre_http_request',
			static function ( $pre ) use ( &$http ) {
				++$http;
				return $pre;
			}
		);
		$options = $wpdb->get_results( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE 'perfab%' ORDER BY option_name", ARRAY_A ); // phpcs:ignore WordPress.DB
		$tests   = $wpdb->get_results( 'SELECT * FROM `' . Lifecycle::tests_table() . '`', ARRAY_A ); // phpcs:ignore WordPress.DB
		for ( $i = 0; $i < 3; $i++ ) {
			$this->send( $this->msg( 'view' ) );
		}
		$this->send( $this->msg( 'conv' ) );
		wp_cache_flush();
		$this->assertSame( $options, $wpdb->get_results( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE 'perfab%' ORDER BY option_name", ARRAY_A ) ); // phpcs:ignore WordPress.DB
		$this->assertSame( $tests, $wpdb->get_results( 'SELECT * FROM `' . Lifecycle::tests_table() . '`', ARRAY_A ) ); // phpcs:ignore WordPress.DB
		$this->assertSame( 0, $http );
		$expected = array_replace(
			$this->zeros(),
			array(
				'view_a' => 3,
				'conv_a' => 1,
			)
		);
		$this->assertSame( $expected, $this->counts() );
	}
}
