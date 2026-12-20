<?php
/**
 * The status header: the one line at the top of the list (SPEC F8, F7, F5).
 *
 * @package Performant\AbTesting
 */

namespace Performant\AbTesting;

/**
 * Decides the first matching line of the F8 table. header() is a pure function; current() reads what it needs.
 */
final class Status {

	/**
	 * The header for this site now: two queries and one option read.
	 *
	 * @param array<int,array<string,mixed>>|null $tests All tests, when the caller has read them already.
	 * @return array{colour:string,text:string,stale_ids:int[]}
	 */
	public static function current( ?array $tests = null ): array {
		$tests  = $tests ?? Tests::list( '', 1, Tests::max() );
		$counts = Counts::for_tests( array_map( 'intval', array_column( $tests, 'id' ) ) );
		$state  = get_option( 'perfab_state', array() );
		_prime_post_caches( array_map( 'intval', array_column( $tests, 'post_id' ) ), false, false );
		return self::header( $tests, is_wp_error( $counts ) ? array() : $counts, is_array( $state ) ? $state : array(), Clock::now(), Tests::max(), Jobs::max_days() );
	}

	/**
	 * The first matching line.
	 *
	 * @param array<int,array<string,mixed>> $tests     All tests.
	 * @param array<int,array<string,int>>   $counts    Test id to its seven counts; a test without an entry is skipped by the count lines.
	 * @param array<string,mixed>            $state     The perfab_state option.
	 * @param int                            $now       The time now.
	 * @param int                            $max_tests The most tests allowed.
	 * @param int                            $max_days  The most days a test may run.
	 * @return array{colour:string,text:string,stale_ids:int[]} The text is plain; the caller escapes it.
	 */
	public static function header( array $tests, array $counts, array $state, int $now, int $max_tests, int $max_days ): array {
		if ( ! empty( $state['table_error'] ) ) {
			/* translators: %s: the database error. */
			return self::line( 'red', sprintf( __( 'The plugin\'s tables could not be created: %s', 'performant-ab-testing' ), (string) $state['table_error'] ) );
		}
		if ( ! empty( $state['check_error'] ) ) {
			/* translators: %s: the database error. */
			return self::line( 'red', sprintf( __( 'The automatic check failed: %s. Tests may not stop on time until it works. It is tried again every 15 minutes and each time this screen opens; if this line stays, ask your host about the error.', 'performant-ab-testing' ), (string) $state['check_error'] ) );
		}

		usort(
			$tests,
			static fn( array $a, array $b ): int => (int) $a['id'] <=> (int) $b['id']
		);
		foreach ( self::rules( $now, $max_days ) as $rule ) {
			$matches = array();
			foreach ( $tests as $test ) {
				$c = $counts[ (int) $test['id'] ] ?? null;
				if ( null !== $c && $rule['when']( $test, $c ) ) {
					$matches[] = $test;
				}
			}
			if ( array() === $matches ) {
				continue;
			}
			$text = $rule['text']( $matches[0], $counts[ (int) $matches[0]['id'] ] );
			if ( count( $matches ) > 1 ) {
				/* translators: %d: how many other tests match the same line. */
				$text .= ' ' . sprintf( __( '(and %d more)', 'performant-ab-testing' ), count( $matches ) - 1 );
			}
			return self::line( $rule['colour'], $text, 'stale' === $rule['key'] ? array_map( 'intval', array_column( $matches, 'id' ) ) : array() );
		}

		if ( count( $tests ) >= $max_tests ) {
			/* translators: %d: the most tests allowed. */
			return self::line( 'amber', sprintf( __( '%d tests is the limit. Delete a test you no longer need.', 'performant-ab-testing' ), $max_tests ) );
		}
		$running = count( array_filter( $tests, static fn( array $t ): bool => 'running' === $t['status'] ) );
		if ( $running > 0 ) {
			/* translators: %d: tests running. */
			return self::line( 'green', sprintf( _n( '%d test running.', '%d tests running.', $running, 'performant-ab-testing' ), $running ) );
		}
		return self::line( 'grey', __( 'No test is running.', 'performant-ab-testing' ) );
	}

	/**
	 * The lines about tests, in the order of SPEC F8, between the two red lines and the cap line.
	 *
	 * @param int $now      The time now.
	 * @param int $max_days The most days a test may run.
	 * @return array<int,array{key:string,colour:string,when:callable,text:callable}>
	 */
	private static function rules( int $now, int $max_days ): array {
		$running = static fn( array $t ): bool => 'running' === $t['status'];
		$views   = static fn( array $c ): int => $c['view_a'] + $c['view_b'];
		$days    = static fn( array $t ): float => ( $now - (int) strtotime( $t['started'] . ' UTC' ) ) / DAY_IN_SECONDS;
		$name    = static fn( array $t ): string => (string) $t['name'];
		$page    = static fn( array $t ): string => self::page_title( (int) $t['post_id'] );

		return array(
			array(
				'key'    => 'missing',
				'colour' => 'red',
				'when'   => static fn( array $t, array $c ): bool => $running( $t ) && $c['missing'] >= 5 && 0 === $views( $c ),
				/* translators: 1: test name, 2: page title, 3: test number (twice). */
				'text'   => static fn( array $t ): string => sprintf( __( 'The two versions of "%1$s" were not found on %2$s. Add the A/B Test block there, or the classes perfab-%3$d-a and perfab-%3$d-b.', 'performant-ab-testing' ), $name( $t ), $page( $t ), (int) $t['id'] ),
			),
			array(
				'key'    => 'late',
				'colour' => 'amber',
				'when'   => static fn( array $t, array $c ): bool => $running( $t ) && $c['late'] >= 20 && $c['late'] * 20 > $views( $c ) + $c['late'],
				/* translators: 1: page views left out, 2: test name. */
				'text'   => static fn( array $t, array $c ): string => sprintf( __( '%1$s page views of "%2$s" were left out, because the test\'s script ran too late. An optimisation plugin is delaying or combining it. Exclude the inline script with the id perfab-js from JavaScript delay, defer and combine.', 'performant-ab-testing' ), number_format_i18n( $c['late'] ), $name( $t ) ),
			),
			array(
				'key'    => 'nocount',
				'colour' => 'amber',
				'when'   => static fn( array $t, array $c ): bool => $running( $t ) && $now - (int) strtotime( $t['started'] . ' UTC' ) >= HOUR_IN_SECONDS && 0 === array_sum( $c ),
				/* translators: %s: test name. */
				'text'   => static fn( array $t ): string => sprintf( __( 'No page view of "%s" has been counted since it started. Open the page in a private window and look for perfab-js in its source. If it isn\'t there, clear your page cache.', 'performant-ab-testing' ), $name( $t ) ),
			),
			array(
				'key'    => 'stale',
				'colour' => 'amber',
				'when'   => static fn( array $t, array $c ): bool => ! $running( $t ) && $c['stale'] > 0,
				/* translators: 1: page title, 2: test name, 3: page views since it ended. */
				'text'   => static fn( array $t, array $c ): string => sprintf( __( 'A cached copy of %1$s is still running "%2$s": %3$s page views since it ended. Clear your page cache and CDN, then press Check again.', 'performant-ab-testing' ), $page( $t ), $name( $t ), number_format_i18n( $c['stale'] ) ),
			),
			array(
				'key'    => 'uneven',
				'colour' => 'amber',
				'when'   => static fn( array $t, array $c ): bool => $running( $t ) && $views( $c ) >= 100 && Stats::srm( $c['view_a'], $c['view_b'] ) > 10.828,
				/* translators: 1: test name, 2: views of A, 3: views of B. */
				'text'   => static fn( array $t, array $c ): string => sprintf( __( 'The two versions of "%1$s" are not getting equal traffic (A: %2$s, B: %3$s). A cache or an optimisation plugin is treating them differently.', 'performant-ab-testing' ), $name( $t ), number_format_i18n( $c['view_a'] ), number_format_i18n( $c['view_b'] ) ),
			),
			array(
				'key'    => 'slow',
				'colour' => 'amber',
				'when'   => static fn( array $t, array $c ): bool => $running( $t ) && self::needs_days( $t, $c, $days( $t ) ) > (int) floor( $max_days - $days( $t ) ),
				/* translators: 1: test name, 2: days needed. */
				'text'   => static fn( array $t, array $c ): string => sprintf( __( 'At this pace "%1$s" needs about %2$s more days, and tests stop after %3$d. End it and pick a bigger lift or a busier page.', 'performant-ab-testing' ), $name( $t ), number_format_i18n( self::needs_days( $t, $c, $days( $t ) ) ), $max_days ),
			),
		);
	}

	/**
	 * The estimate of days still needed, or 0 when there is none (a test without an estimate never matches).
	 *
	 * @param array<string,mixed> $test The test.
	 * @param array<string,int>   $c    Its counts.
	 * @param float               $days Days since it started.
	 */
	private static function needs_days( array $test, array $c, float $days ): int {
		return Stats::estimate( (int) $test['planned'], min( $c['view_a'], $c['view_b'] ), $days ) ?? 0;
	}

	/**
	 * A page's title, or "Page not found".
	 *
	 * @param int $post_id The post id.
	 */
	private static function page_title( int $post_id ): string {
		$post = get_post( $post_id );
		return $post ? get_the_title( $post ) : __( 'Page not found', 'performant-ab-testing' );
	}

	/**
	 * One line.
	 *
	 * @param string $colour    red, amber, green or grey.
	 * @param string $text      Plain text.
	 * @param int[]  $stale_ids Tests "Check again" covers.
	 * @return array{colour:string,text:string,stale_ids:int[]}
	 */
	private static function line( string $colour, string $text, array $stale_ids = array() ): array {
		return array(
			'colour'    => $colour,
			'text'      => $text,
			'stale_ids' => $stale_ids,
		);
	}
}
