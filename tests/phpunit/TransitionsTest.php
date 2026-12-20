<?php
/**
 * Covers Transitions: the four steps, the race rule and perfab_test_finished (SPEC F5).
 *
 * @package Performant\AbTesting
 */

namespace Performant\AbTesting\Tests;

use Performant\AbTesting\Clock;
use Performant\AbTesting\Core\Events;
use Performant\AbTesting\Core\Jobs;
use Performant\AbTesting\Lifecycle;
use Performant\AbTesting\Tests;
use Performant\AbTesting\Transitions;
use WP_Error;
use WP_UnitTestCase;

/**
 * Real tables are needed, as in TestsTest.
 */
class TransitionsTest extends WP_UnitTestCase {

	/**
	 * How many times perfab_test_finished fired.
	 *
	 * @var int
	 */
	private int $finished = 0;

	/**
	 * Arguments of each perfab_test_finished call.
	 *
	 * @var array<int,array<int,mixed>>
	 */
	private array $finished_args = array();

	public function set_up() {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->wipe();
		$this->set_permalink_structure( '/%postname%/' );
		Lifecycle::install();
		Clock::freeze( 1800000000 );
		$this->finished      = 0;
		$this->finished_args = array();
		add_action( 'perfab_test_finished', array( $this, 'on_finished' ), 10, 3 );
	}

	public function tear_down() {
		remove_all_filters( 'query' );
		remove_action( 'perfab_test_finished', array( $this, 'on_finished' ), 10 );
		Clock::freeze( null );
		Jobs::unschedule( Lifecycle::CHECK_HOOK );
		$this->wipe();
		parent::tear_down();
	}

	public function on_finished( ...$args ): void {
		++$this->finished;
		$this->finished_args[] = $args;
	}

	private function wipe(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS `' . Lifecycle::tests_table() . '`, `' . Lifecycle::counts_table() . '`' ); // phpcs:ignore WordPress.DB
		foreach ( array( 'perfab_pages', 'perfab_db_version', 'perfab_state', Events::OPTION ) as $name ) {
			delete_option( $name );
		}
	}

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

	private function events(): array {
		return array_filter( Events::last( 100 ), static fn( $e ) => 'transition' === $e['kind'] );
	}

	public function test_start_runs_the_four_steps() {
		$post  = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$id    = $this->insert( $post );
		$purge = 0;
		add_action(
			'perfab_page_changed',
			static function () use ( &$purge ) {
				++$purge;
			}
		);

		$this->assertTrue( Transitions::start( $id ) );

		$test = Tests::get( $id );
		$this->assertSame( 'running', $test['status'] );
		$this->assertSame( '2027-01-15 08:00:00', $test['started'] );
		$this->assertSame( "$post:$id:ra", get_option( 'perfab_pages' ) );
		$this->assertSame( 1, $purge );
		$this->assertCount( 1, $this->events() );
		$this->assertTrue( Jobs::is_scheduled( Lifecycle::CHECK_HOOK ) );
	}

	public function test_start_refuses_a_busy_or_gone_page() {
		$post  = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$first = $this->insert( $post );
		$this->assertTrue( Transitions::start( $first ) );
		$second = $this->insert( $post );
		$map    = get_option( 'perfab_pages' );
		$count  = Events::count();

		$busy = Transitions::start( $second );
		$this->assertInstanceOf( WP_Error::class, $busy );
		$this->assertSame( 'perfab_page_busy', $busy->get_error_code() );
		$this->assertSame( 'draft', Tests::get( $second )['status'] );
		$this->assertSame( $map, get_option( 'perfab_pages' ) );
		$this->assertSame( $count, Events::count() );

		$trashed = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'trash',
			)
		);
		$gone    = Transitions::start( $this->insert( $trashed ) );
		$this->assertSame( 'perfab_page_gone', $gone->get_error_code() );
	}

	public function test_page_gone_stops_and_unschedules() {
		$post = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$id   = $this->insert( $post );
		Transitions::start( $id );

		$this->assertTrue( Transitions::page_gone( $id ) );
		$test = Tests::get( $id );
		$this->assertSame( 'stopped', $test['status'] );
		$this->assertSame( 'early', $test['result'] );
		$this->assertNotEmpty( $test['ended'] );
		$this->assertSame( array( array( $id, 'stopped', 'early' ) ), $this->finished_args );
		$this->assertFalse( Jobs::is_scheduled( Lifecycle::CHECK_HOOK ) );
		$this->assertFalse( Transitions::page_gone( $id ) );
		$this->assertSame( 1, $this->finished );
	}

	public function test_end_on_a_draft_is_refused() {
		$id    = $this->insert( self::factory()->post->create( array( 'post_type' => 'page' ) ) );
		$error = Transitions::end( $id );
		$this->assertSame( 'perfab_not_running', $error->get_error_code() );
		$this->assertSame( 'perfab_not_found', Transitions::end( 99999 )->get_error_code() );
	}

	public function test_a_lost_race_does_nothing() {
		$post = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$id   = $this->insert( $post );
		Transitions::start( $id );

		$fired = false;
		add_filter(
			'query',
			static function ( $sql ) use ( &$fired, $id ) {
				if ( ! $fired && str_starts_with( $sql, 'UPDATE' ) && str_contains( $sql, "'stopped'" ) ) {
					$fired = true;
					Transitions::reach( $id, 'a_better' );
				}
				return $sql;
			}
		);

		$error = Transitions::end( $id );
		remove_all_filters( 'query' );

		$this->assertTrue( $fired );
		$this->assertSame( 'perfab_not_running', $error->get_error_code() );
		$this->assertSame( 'complete', Tests::get( $id )['status'] );
		$this->assertSame( 1, $this->finished );
		$this->assertSame( 'complete', $this->finished_args[0][1] );
		$ours = array_filter( $this->events(), static fn( $e ) => 'running' === $e['data']['from'] );
		$this->assertCount( 1, $ours );
	}

	public function test_no_transition_touches_the_page() {
		$post = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => 'Hello',
			)
		);
		update_post_meta( $post, 'keep', 'me' );
		$before = array( get_post( $post )->post_content, get_post_meta( $post ) );

		$a = $this->insert( $post );
		Transitions::start( $a );
		Transitions::end( $a );
		$b = $this->insert( $post );
		Transitions::start( $b );
		Transitions::reach( $b, 'no_difference' );
		$c = $this->insert( $post );
		Transitions::start( $c );
		Transitions::expire( $c );
		$d = $this->insert( $post );
		Transitions::start( $d );
		Transitions::page_gone( $d );

		$this->assertSame( 'expired', Tests::get( $c )['status'] );
		clean_post_cache( $post );
		$this->assertSame( $before, array( get_post( $post )->post_content, get_post_meta( $post ) ) );
	}
}
