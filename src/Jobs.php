<?php
/**
 * The check: moves running tests to their automatic stop (SPEC F5, F6, §9, §10).
 *
 * @package Performant\AbTesting
 */

namespace Performant\AbTesting;

use Performant\AbTesting\Core\Events;
use Performant\AbTesting\Core\Jobs as Schedule;
use WP_Error;

/**
 * Three reads for any number of running tests, then the first row of F5's table that applies to each.
 */
final class Jobs {

	/**
	 * The lock's name (CORE C5).
	 */
	private const LOCK = 'check';

	/**
	 * Run the check on the schedule.
	 */
	public static function register(): void {
		add_action( Lifecycle::CHECK_HOOK, array( self::class, 'run' ) );
	}

	/**
	 * The scheduled run: the check, with its result ignored.
	 */
	public static function run(): void {
		self::check();
	}

	/**
	 * Check every running test.
	 *
	 * @return true|WP_Error perfab_check_busy when the lock is held; perfab_db_error after a database error.
	 */
	public static function check(): bool|WP_Error {
		if ( ! Schedule::lock( self::LOCK ) ) {
			return new WP_Error( 'perfab_check_busy', __( 'A check is already running.', 'performant-ab-testing' ) );
		}
		try {
			$error = self::decide();
			self::save_state( $error );
			if ( null !== $error ) {
				Events::record( 'check_failed', array( 'error' => $error ) );
				return new WP_Error( 'perfab_db_error', $error );
			}
			return true;
		} finally {
			Schedule::unlock( self::LOCK );
		}
	}

	/**
	 * The most days a test may run: the filter, a whole number from 7 to 365.
	 */
	public static function max_days(): int {
		/**
		 * Days after which a running test that has not reached its planned sample expires.
		 *
		 * @param int $days Default 90; kept between 7 and 365.
		 */
		return max( 7, min( 365, (int) apply_filters( 'perfab_max_days', 90 ) ) );
	}

	/**
	 * Read, then move each test by the table. Returns the database error, or null.
	 */
	private static function decide(): ?string {
		global $wpdb;
		$tests = Tests::running();
		if ( is_wp_error( $tests ) ) {
			return $tests->get_error_message();
		}
		if ( array() === $tests ) {
			return null;
		}
		$ids    = array_column( $tests, 'id' );
		$counts = Counts::for_tests( $ids );
		if ( is_wp_error( $counts ) ) {
			return $counts->get_error_message();
		}
		$pages = Pages::statuses( array_column( $tests, 'post_id' ) );
		if ( is_wp_error( $pages ) ) {
			return $pages->get_error_message();
		}

		$limit = self::max_days() * DAY_IN_SECONDS;
		$moved = false;
		foreach ( $tests as $test ) {
			$moved = self::apply( $test, $counts[ (int) $test['id'] ], $pages, $limit ) || $moved;
			if ( '' !== (string) $wpdb->last_error ) {
				return (string) $wpdb->last_error;
			}
		}
		// One read for the whole run: the schedule goes only when no test is left running.
		if ( $moved && ! Tests::has_running() ) {
			Schedule::unschedule( Lifecycle::CHECK_HOOK );
		}
		return null;
	}

	/**
	 * The first row of the table that applies to one test. A transition that loses its race is skipped.
	 *
	 * @param array<string,mixed> $test   The running test.
	 * @param array<string,int>   $counts Its counts.
	 * @param array<int,string>   $pages  Post id to status.
	 * @param int                 $limit  Seconds a test may run.
	 * @return bool True when this test changed status.
	 */
	private static function apply( array $test, array $counts, array $pages, int $limit ): bool {
		$planned = (int) $test['planned'];
		$split   = (int) $test['split'];
		if ( $counts['view_a'] >= $planned && $counts['view_b'] >= Stats::planned_b( $planned, $split ) ) {
			return Transitions::reach( $test, Stats::result( 'complete', $counts['view_a'], $counts['conv_a'], $counts['view_b'], $counts['conv_b'], $split ), true );
		}
		$started = strtotime( $test['started'] . ' UTC' );
		if ( false !== $started && Clock::now() > $started + $limit ) {
			return Transitions::expire( $test, true );
		}
		if ( 'publish' !== ( $pages[ (int) $test['post_id'] ] ?? '' ) ) {
			return Transitions::page_gone( $test, true );
		}
		return false;
	}

	/**
	 * Write the run state in one update: when it ran, how it went, and the error if any.
	 *
	 * @param string|null $error The database error, or null.
	 */
	private static function save_state( ?string $error ): void {
		$state = get_option( 'perfab_state', array() );
		$state = is_array( $state ) ? $state : array();

		$state['last_check']  = Clock::mysql();
		$state['last_result'] = null === $error ? 'ok' : 'error';
		if ( null === $error ) {
			unset( $state['check_error'], $state['check_error_time'] );
		} else {
			$state['check_error']      = $error;
			$state['check_error_time'] = Clock::mysql();
		}
		update_option( 'perfab_state', $state, false );
	}
}
