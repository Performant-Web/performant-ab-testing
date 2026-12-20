<?php
/**
 * Moves a test from one status to the next, the same four steps every time (SPEC F5, §9).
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
	 * @param int    $id     The test id.
	 * @param string $result The F6 result slug.
	 * @return bool True only when this call changed the row.
	 */
	public static function reach( int $id, string $result ): bool {
		return self::automatic( $id, 'complete', $result );
	}

	/**
	 * The time ran out before the planned sample.
	 *
	 * @param int $id The test id.
	 * @return bool True only when this call changed the row.
	 */
	public static function expire( int $id ): bool {
		return self::automatic( $id, 'expired', 'early' );
	}

	/**
	 * The page is no longer published.
	 *
	 * @param int $id The test id.
	 * @return bool True only when this call changed the row.
	 */
	public static function page_gone( int $id ): bool {
		return self::automatic( $id, 'stopped', 'early' );
	}

	/**
	 * A transition the check or a page change makes: running to $to.
	 *
	 * @param int    $id     The test id.
	 * @param string $to     The new status.
	 * @param string $result The result slug.
	 */
	private static function automatic( int $id, string $to, string $result ): bool {
		$test = Tests::get( $id );
		if ( null === $test || 'running' !== $test['status'] ) {
			return false;
		}
		return self::move( $test, 'running', $to, array( 'ended' => Clock::mysql() ), $result );
	}

	/**
	 * The four steps, then what follows when the test left running.
	 *
	 * @param array<string,mixed> $test   The test row.
	 * @param string              $from   The status it must be in.
	 * @param string              $to     The new status.
	 * @param array<string,mixed> $fields Fields to write with it.
	 * @param string              $result The result slug, or '' when none is set.
	 */
	private static function move( array $test, string $from, string $to, array $fields, string $result ): bool {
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
			if ( ! Tests::has_running() ) {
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
	 * The 409 error for a test that is not running.
	 */
	private static function not_running(): WP_Error {
		return new WP_Error( 'perfab_not_running', __( 'This test is not running.', 'performant-ab-testing' ), array( 'status' => 409 ) );
	}
}
