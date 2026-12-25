<?php
/**
 * Moves a test from one status to the next, and runs the actions after a test (Show, Reset, Delete), the same four steps every time (SPEC F5, F6, §9).
 *
 * @package Performant\AbTesting
 */

namespace Performant\AbTesting;

use Performant\AbTesting\Core\Events;
use Performant\AbTesting\Core\Jobs;
use WP_Error;

/**
 * Never reads or writes post content or post meta (Must never 9).
 */
final class Transitions {

	/**
	 * Start a draft: it runs from now.
	 *
	 * @param int $id The test id.
	 * @return true|WP_Error
	 */
	public static function start( int $id ): bool|WP_Error {
		$test = Tests::get( $id );
		if ( null === $test ) {
			return self::not_found();
		}
		if ( 'draft' !== $test['status'] ) {
			return self::not_draft();
		}
		foreach ( Tests::for_post( (int) $test['post_id'] ) as $other ) {
			if ( 'running' === $other['status'] ) {
				return new WP_Error( 'perfab_page_busy', __( 'Another test is running on this page. End it first.', 'performant-ab-testing' ), array( 'status' => 409 ) );
			}
		}
		if ( 'publish' !== get_post_status( (int) $test['post_id'] ) ) {
			return new WP_Error( 'perfab_page_gone', __( 'The page is no longer published.', 'performant-ab-testing' ), array( 'status' => 409 ) );
		}
		if ( ! self::move( $test, 'draft', 'running', array( 'started' => Clock::mysql() ), '' ) ) {
			return self::not_draft();
		}
		Jobs::schedule( Lifecycle::CHECK_HOOK );
		return true;
	}

	/**
	 * The owner ends a running test early.
	 *
	 * @param int $id The test id.
	 * @return true|WP_Error
	 */
	public static function end( int $id ): bool|WP_Error {
		$test = Tests::get( $id );
		if ( null === $test ) {
			return self::not_found();
		}
		if ( 'running' !== $test['status'] || ! self::move( $test, 'running', 'stopped', array( 'ended' => Clock::mysql() ), 'early' ) ) {
			return self::not_running();
		}
		return true;
	}

	/**
	 * The planned sample was reached.
	 *
	 * @param int|array<string,mixed> $test     The test id, or the row as the check read it.
	 * @param string                  $result   The F6 result slug.
	 * @param bool                    $in_check True from the check, which asks once for the whole run whether any test still runs.
	 * @return bool True only when this call changed the row.
	 */
	public static function reach( int|array $test, string $result, bool $in_check = false ): bool {
		return self::automatic( $test, 'complete', $result, $in_check );
	}

	/**
	 * The time ran out before the planned sample.
	 *
	 * @param int|array<string,mixed> $test     The test id, or the row as the check read it.
	 * @param bool                    $in_check See reach().
	 * @return bool True only when this call changed the row.
	 */
	public static function expire( int|array $test, bool $in_check = false ): bool {
		return self::automatic( $test, 'expired', 'early', $in_check );
	}

	/**
	 * The page is no longer published.
	 *
	 * @param int|array<string,mixed> $test     The test id, or the row as the check read it.
	 * @param bool                    $in_check See reach().
	 * @return bool True only when this call changed the row.
	 */
	public static function page_gone( int|array $test, bool $in_check = false ): bool {
		return self::automatic( $test, 'stopped', 'early', $in_check );
	}

	/**
	 * Show one version to everyone after the test (F6). The status stays as it is.
	 *
	 * @param int    $id      The test id.
	 * @param string $version 'a' or 'b'.
	 * @return true|WP_Error
	 */
	public static function show( int $id, string $version ): bool|WP_Error {
		if ( 'a' !== $version && 'b' !== $version ) {
			return new WP_Error( 'perfab_bad_version', __( 'Choose version A or B.', 'performant-ab-testing' ), array( 'status' => 400 ) );
		}
		$test = self::ended_test( $id );
		if ( is_wp_error( $test ) ) {
			return $test;
		}
		if ( 'draft' === $test['status'] ) {
			return new WP_Error( 'perfab_not_started', __( 'This test has not run yet.', 'performant-ab-testing' ), array( 'status' => 409 ) );
		}
		$written = self::write( $test, $test['status'], array( 'shown' => $version ) );
		if ( is_wp_error( $written ) ) {
			return $written;
		}
		self::purge_and_record( 'show', $test, array( 'shown' => $version ) );
		return true;
	}

	/**
	 * Delete the counts and return the test to draft (F6).
	 *
	 * @param int $id The test id.
	 * @return true|WP_Error
	 */
	public static function reset( int $id ): bool|WP_Error {
		$test = self::ended_test( $id );
		if ( is_wp_error( $test ) ) {
			return $test;
		}
		if ( ! Counts::delete_for_test( $id ) ) {
			return self::db_error();
		}
		$fields  = array(
			'result'  => '',
			'shown'   => 'a',
			'started' => null,
			'ended'   => null,
		);
		$written = self::write( $test, 'draft', $fields );
		if ( is_wp_error( $written ) ) {
			return $written;
		}
		self::purge_and_record( 'reset', $test, array( 'from' => $test['status'] ) );
		return true;
	}

	/**
	 * Delete the test and its counts, which unbinds the page (F6).
	 *
	 * @param int $id The test id.
	 * @return true|WP_Error
	 */
	public static function delete( int $id ): bool|WP_Error {
		$test = self::ended_test( $id );
		if ( is_wp_error( $test ) ) {
			return $test;
		}
		// Counts first, so a failed row delete never leaves counts no test owns.
		if ( ! Counts::delete_for_test( $id ) || ! Tests::delete( $id ) ) {
			return self::db_error();
		}
		self::purge_and_record( 'delete', $test, array() );
		return true;
	}

	/**
	 * The test an F6 action may act on: it exists and is not running.
	 *
	 * @param int $id The test id.
	 * @return array<string,mixed>|WP_Error
	 */
	private static function ended_test( int $id ): array|WP_Error {
		$test = Tests::get( $id );
		if ( null === $test ) {
			return self::not_found();
		}
		return 'running' === $test['status'] ? self::running() : $test;
	}

	/**
	 * Steps 3 and 4 of an F6 action: purge the page, then one event naming the purge.
	 *
	 * @param string              $kind  The event kind: show, reset or delete.
	 * @param array<string,mixed> $test  The test row as it was read.
	 * @param array<string,mixed> $extra Event fields between the test and the purge.
	 */
	private static function purge_and_record( string $kind, array $test, array $extra ): void {
		$post_id = (int) $test['post_id'];
		Purge::page( $post_id );
		Events::record( $kind, array( 'test' => (int) $test['id'] ) + $extra + array( 'purged' => $post_id ) );
	}

	/**
	 * Steps 1 and 2 of Show and Reset: the conditional write, which rebuilds the map.
	 *
	 * When no row changed, the F5 race rule decides: a row that is still in the status read
	 * held these values already (a second click in the same second), so the action goes on;
	 * a row now running gives 409, and a missing or otherwise changed one 404.
	 *
	 * @param array<string,mixed> $test   The test row as it was read.
	 * @param string              $to     The new status.
	 * @param array<string,mixed> $fields Fields to write with it.
	 * @return true|WP_Error
	 */
	private static function write( array $test, string $to, array $fields ): bool|WP_Error {
		global $wpdb;
		$id = (int) $test['id'];
		if ( Tests::update_status( $id, $test['status'], $to, $fields ) ) {
			return true;
		}
		if ( '' !== (string) $wpdb->last_error ) {
			return self::db_error();
		}
		$now = Tests::get( $id );
		if ( null !== $now && 'running' === $now['status'] ) {
			return self::running();
		}
		return ( null !== $now && $now['status'] === $test['status'] ) ? true : self::not_found();
	}

	/**
	 * A transition the check or a page change makes: running to $to. Reads the row only when given an id.
	 *
	 * @param int|array<string,mixed> $test     The test id, or the row.
	 * @param string                  $to       The new status.
	 * @param string                  $result   The result slug.
	 * @param bool                    $in_check Whether the check asks about running tests once, after its loop.
	 */
	private static function automatic( int|array $test, string $to, string $result, bool $in_check ): bool {
		$row = is_array( $test ) ? $test : Tests::get( $test );
		if ( null === $row || 'running' !== $row['status'] ) {
			return false;
		}
		return self::move( $row, 'running', $to, array( 'ended' => Clock::mysql() ), $result, $in_check );
	}

	/**
	 * The four steps, then what follows when the test left running.
	 *
	 * @param array<string,mixed> $test     The test row.
	 * @param string              $from     The status it must be in.
	 * @param string              $to       The new status.
	 * @param array<string,mixed> $fields   Fields to write with it.
	 * @param string              $result   The result slug, or '' when none is set.
	 * @param bool                $in_check True when the check asks once after its loop instead.
	 */
	private static function move( array $test, string $from, string $to, array $fields, string $result, bool $in_check = false ): bool {
		$id = (int) $test['id'];
		if ( '' !== $result ) {
			$fields['result'] = $result;
		}
		// Steps 1 and 2: the conditional write, which rebuilds the map. The loser does nothing more.
		if ( ! Tests::update_status( $id, $from, $to, $fields ) ) {
			return false;
		}
		$post_id = (int) $test['post_id'];
		Purge::page( $post_id );
		Events::record(
			'transition',
			array(
				'test'   => $id,
				'from'   => $from,
				'to'     => $to,
				'purged' => $post_id,
			)
		);
		if ( 'running' === $from ) {
			/**
			 * Fires once when a test leaves running.
			 *
			 * @param int    $test_id The test.
			 * @param string $status  The new status.
			 * @param string $result  The result slug.
			 */
			do_action( 'perfab_test_finished', $id, $to, $result );
			if ( ! $in_check && ! Tests::has_running() ) {
				Jobs::unschedule( Lifecycle::CHECK_HOOK );
			}
		}
		return true;
	}

	/**
	 * The 404 error.
	 */
	private static function not_found(): WP_Error {
		return new WP_Error( 'perfab_not_found', __( 'Test not found.', 'performant-ab-testing' ), array( 'status' => 404 ) );
	}

	/**
	 * The 409 error for a test that is not a draft.
	 */
	private static function not_draft(): WP_Error {
		return new WP_Error( 'perfab_not_draft', __( 'Only a draft test can be started.', 'performant-ab-testing' ), array( 'status' => 409 ) );
	}

	/**
	 * The 409 error for an F6 action on a running test.
	 */
	private static function running(): WP_Error {
		return new WP_Error( 'perfab_running', __( 'End the test first.', 'performant-ab-testing' ), array( 'status' => 409 ) );
	}

	/**
	 * The 500 error for a failed delete.
	 */
	private static function db_error(): WP_Error {
		global $wpdb;
		return new WP_Error( 'perfab_db_error', (string) $wpdb->last_error, array( 'status' => 500 ) );
	}

	/**
	 * The 409 error for a test that is not running.
	 */
	private static function not_running(): WP_Error {
		return new WP_Error( 'perfab_not_running', __( 'This test is not running.', 'performant-ab-testing' ), array( 'status' => 409 ) );
	}
}
