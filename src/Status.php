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
	 * @param array<int,array<string,int>>        $counts Receives the counts it read, for a caller that needs them too.
	 * @return array{colour:string,text:string,stale_ids:int[],key:string}
	 */
	public static function current( ?array $tests = null, array &$counts = array() ): array {
		$tests  = $tests ?? Tests::list( '', 1, Tests::max() );
		$read   = Counts::for_tests( array_map( 'intval', array_column( $tests, 'id' ) ) );
		$counts = is_wp_error( $read ) ? array() : $read;
		$state  = get_option( 'perfab_state', array() );
		_prime_post_caches( array_map( 'intval', array_column( $tests, 'post_id' ) ), false, false );
		return self::header( $tests, $counts, is_array( $state ) ? $state : array(), Clock::now(), Tests::max(), Jobs::max_days() );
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
	 * @return array{colour:string,text:string,stale_ids:int[],key:string} The text is plain; the caller escapes it.
	 */
	public static function header( array $tests, array $counts, array $state, int $now, int $max_tests, int $max_days ): array {
		if ( ! empty( $state['table_error'] ) ) {
			/* translators: %s: the database error. */
			return self::line( 'red', 'table_error', sprintf( __( 'The plugin\'s tables could not be created: %s', 'performant-ab-testing' ), (string) $state['table_error'] ) );
		}
		if ( ! empty( $state['check_error'] ) ) {
			/* translators: %s: the database error. */
			return self::line( 'red', 'check_error', sprintf( __( 'The automatic check failed: %s. Tests may not stop on time until it works. It is tried again every 15 minutes and each time this screen opens; if this line stays, ask your host about the error.', 'performant-ab-testing' ), (string) $state['check_error'] ) );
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
			return self::line( $rule['colour'], $rule['key'], $text, 'stale' === $rule['key'] ? array_map( 'intval', array_column( $matches, 'id' ) ) : array() );
		}

		if ( count( $tests ) >= $max_tests ) {
			/* translators: %d: the most tests allowed. */
			return self::line( 'amber', 'limit', sprintf( __( '%d tests is the limit. Delete a test you no longer need.', 'performant-ab-testing' ), $max_tests ) );
		}
		$running = count( array_filter( $tests, static fn( array $t ): bool => 'running' === $t['status'] ) );
		if ( $running > 0 ) {
			/* translators: %d: tests running. */
			return self::line( 'green', 'running', sprintf( _n( '%d test running.', '%d tests running.', $running, 'performant-ab-testing' ), $running ) );
		}
		return self::line( 'grey', 'idle', __( 'No test is running.', 'performant-ab-testing' ) );
	}

	/**
	 * The plain-text support block (SPEC F8, CORE C8): counts and versions, never a name, page, address or person.
	 *
	 * @param array<int,array<string,mixed>> $tests  All tests.
	 * @param array<int,array<string,int>>   $counts Test id to its seven counts.
	 * @param array<string,mixed>            $header The result of header() or current().
	 */
	public static function diagnostics( array $tests, array $counts, array $header ): string {
		$lines = array(
			self::line_version(),
			self::line_environment(),
			'Site: ' . self::site(),
			self::line_extensions(),
			self::line_job(),
			self::line_caches(),
			'Keep data on uninstall: ' . ( get_option( 'perfab_keep_data' ) ? 'on' : 'off' ),
			self::line_tests( $tests ),
		);
		foreach ( self::running_lines( $tests, $counts ) as $line ) {
			$lines[] = $line;
		}
		$lines[] = 'Status: ' . (string) ( $header['colour'] ?? '' ) . ' ' . (string) ( $header['key'] ?? '' );
		$lines[] = 'Log (last 20):';
		foreach ( Core\Events::last( 20 ) as $e ) {
			$lines[] = $e['time'] . ' ' . $e['kind'] . ' ' . wp_json_encode( $e['data'] );
		}
		return implode( "\n", $lines );
	}

	/**
	 * The Site Health → Info section (SPEC F8): the same facts as fields.
	 *
	 * @param array<string,mixed> $info The sections so far.
	 * @return array<string,mixed>
	 */
	public static function debug_information( array $info ): array {
		$tests   = Tests::list( '', 1, Tests::max() );
		$counts  = self::counts( $tests );
		$running = self::running_lines( $tests, $counts );
		$header  = self::header( $tests, $counts, self::state(), Clock::now(), Tests::max(), Jobs::max_days() );

		$info['performant-ab-testing'] = array(
			'label'  => __( 'Performant AB Testing', 'performant-ab-testing' ),
			'fields' => array(
				'version'    => array(
					'label' => __( 'Version', 'performant-ab-testing' ),
					'value' => self::line_version(),
				),
				'tests'      => array(
					'label' => __( 'Tests', 'performant-ab-testing' ),
					'value' => self::line_tests( $tests ),
				),
				'running'    => array(
					'label' => __( 'Running tests', 'performant-ab-testing' ),
					'value' => array() === $running ? 'None' : implode( '; ', $running ),
				),
				'caches'     => array(
					'label' => __( 'Caches', 'performant-ab-testing' ),
					'value' => self::line_caches(),
				),
				'last_check' => array(
					'label' => __( 'Check job', 'performant-ab-testing' ),
					'value' => self::line_job(),
				),
				'status'     => array(
					'label' => __( 'Status', 'performant-ab-testing' ),
					'value' => $header['colour'] . ' ' . $header['key'],
				),
				'keep_data'  => array(
					'label' => __( 'Keep data on uninstall', 'performant-ab-testing' ),
					'value' => get_option( 'perfab_keep_data' ) ? 'on' : 'off',
				),
			),
		);
		return $info;
	}

	/**
	 * Add the Site Health filter, in the admin only.
	 */
	public static function register(): void {
		if ( is_admin() ) {
			add_filter( 'debug_information', array( self::class, 'debug_information' ) );
		}
	}

	/**
	 * The perfab_state option as an array.
	 *
	 * @return array<string,mixed>
	 */
	private static function state(): array {
		$state = get_option( 'perfab_state', array() );
		return is_array( $state ) ? $state : array();
	}

	/**
	 * Counts of the running tests only, in one query.
	 *
	 * @param array<int,array<string,mixed>> $tests All tests.
	 * @return array<int,array<string,int>>
	 */
	private static function counts( array $tests ): array {
		$ids = array();
		foreach ( $tests as $t ) {
			if ( 'running' === $t['status'] ) {
				$ids[] = (int) $t['id'];
			}
		}
		$counts = Counts::for_tests( $ids );
		return is_wp_error( $counts ) ? array() : $counts;
	}

	/**
	 * Line 1.
	 */
	private static function line_version(): string {
		return 'Performant AB Testing ' . PERFAB_VERSION . ' (schema ' . (int) get_option( 'perfab_db_version', 0 ) . ')';
	}

	/**
	 * Line 2.
	 */
	private static function line_environment(): string {
		global $wpdb;
		$server = isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : 'unknown';
		return 'WordPress ' . get_bloginfo( 'version' ) . '; PHP ' . PHP_VERSION . '; database ' . (string) $wpdb->db_server_info() . '; web server ' . ( '' === $server ? 'unknown' : $server ) . '; multisite ' . ( is_multisite() ? 'yes' : 'no' );
	}

	/**
	 * The home address as scheme and host: nothing else.
	 */
	private static function site(): string {
		$home = (string) wp_parse_url( home_url(), PHP_URL_SCHEME ) . '://' . (string) wp_parse_url( home_url(), PHP_URL_HOST );
		return $home;
	}

	/**
	 * Line 4: the theme and the active plugins, names and versions.
	 */
	private static function line_extensions(): string {
		$theme   = wp_get_theme();
		$plugins = array();
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$all = get_plugins();
		foreach ( wp_get_active_and_valid_plugins() as $file ) {
			$key = plugin_basename( $file );
			if ( isset( $all[ $key ] ) ) {
				$plugins[] = $all[ $key ]['Name'] . ' ' . $all[ $key ]['Version'];
			}
		}
		return 'Theme: ' . $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ) . "\nPlugins: " . implode( ', ', $plugins );
	}

	/**
	 * Line 5.
	 */
	private static function line_job(): string {
		$state = self::state();
		$last  = ! empty( $state['last_check'] ) ? (string) $state['last_check'] . ' UTC ' . (string) ( $state['last_result'] ?? '' ) : 'never';
		return 'Job runner: ' . ( function_exists( 'as_has_scheduled_action' ) ? 'Action Scheduler' : 'WP-Cron' ) . '; CheckJob scheduled: ' . ( Core\Jobs::is_scheduled( Lifecycle::CHECK_HOOK ) ? 'yes' : 'no' ) . '; last check: ' . trim( $last );
	}

	/**
	 * Line 6.
	 */
	private static function line_caches(): string {
		return 'Caches: LiteSpeed Cache active ' . ( defined( 'LSCWP_V' ) ? 'yes' : 'no' ) . '; WP Super Cache active ' . ( defined( 'WPCACHEHOME' ) ? 'yes' : 'no' );
	}

	/**
	 * Line 8.
	 *
	 * @param array<int,array<string,mixed>> $tests All tests.
	 */
	private static function line_tests( array $tests ): string {
		$by    = array_count_values( array_map( 'strval', array_column( $tests, 'status' ) ) );
		$parts = array();
		foreach ( array( 'draft', 'running', 'complete', 'stopped', 'expired' ) as $s ) {
			$parts[] = $s . ' ' . ( $by[ $s ] ?? 0 );
		}
		return 'Tests: ' . implode( ', ', $parts ) . ' (' . count( $tests ) . ' of ' . Tests::max() . ')';
	}

	/**
	 * Line 9, one per running test by id.
	 *
	 * @param array<int,array<string,mixed>> $tests  All tests.
	 * @param array<int,array<string,int>>   $counts Their counts.
	 * @return string[]
	 */
	private static function running_lines( array $tests, array $counts ): array {
		usort( $tests, static fn( array $a, array $b ): int => (int) $a['id'] <=> (int) $b['id'] );
		$out = array();
		foreach ( $tests as $t ) {
			if ( 'running' !== $t['status'] ) {
				continue;
			}
			$c     = $counts[ (int) $t['id'] ] ?? array_fill_keys( Counts::METRICS, 0 );
			$out[] = '#' . (int) $t['id'] . ' planned ' . (int) $t['planned'] . ': view_a ' . $c['view_a'] . ', view_b ' . $c['view_b'] . ', conv_a ' . $c['conv_a'] . ', conv_b ' . $c['conv_b'] . ', late ' . $c['late'] . ', missing ' . $c['missing'] . ', stale ' . $c['stale'];
		}
		return $out;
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
				'when'   => static fn( array $t, array $c ): bool => $running( $t ) && $views( $c ) >= 100 && Stats::srm( $c['view_a'], $c['view_b'], (int) ( $t['split'] ?? 50 ) ) > 10.828,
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
		$planned = (int) $test['planned'];
		return Stats::estimate_for( $planned, Stats::planned_b( $planned, (int) ( $test['split'] ?? 50 ) ), $c['view_a'], $c['view_b'], $days ) ?? 0;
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
	 * @param string $key       The rule that matched; no names in it.
	 * @param string $text      Plain text.
	 * @param int[]  $stale_ids Tests "Check again" covers.
	 * @return array{colour:string,text:string,stale_ids:int[],key:string}
	 */
	private static function line( string $colour, string $key, string $text, array $stale_ids = array() ): array {
		return array(
			'colour'    => $colour,
			'text'      => $text,
			'stale_ids' => $stale_ids,
			'key'       => $key,
		);
	}
}
