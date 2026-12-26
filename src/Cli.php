<?php
/**
 * WP-CLI: wp performant-ab (SPEC F8).
 *
 * @package Performant\AbTesting
 */

namespace Performant\AbTesting;

use WP_Error;

/**
 * Reads tests for a person at the shell. The work is in the public static functions, which
 * return data or a WP_Error, so PHPUnit can reach it without WP-CLI; the command methods only
 * read arguments, call those and print.
 */
final class Cli {

	private const STATUSES = array( 'draft', 'running', 'complete', 'stopped', 'expired' );

	private const LIST_FIELDS = array( 'id', 'name', 'post_id', 'status', 'shown', 'planned', 'views_a', 'views_b', 'conversions_a', 'conversions_b', 'result' );

	/**
	 * Register the command, when WP-CLI is running.
	 */
	public static function register(): void {
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'performant-ab', self::class );
		}
	}

	/**
	 * Lists tests, newest first.
	 *
	 * ## OPTIONS
	 *
	 * [--status=<status>]
	 * : Only tests with this status: draft, running, complete, stopped or expired.
	 *
	 * [--format=<format>]
	 * : table (default), json or csv.
	 *
	 * @subcommand list
	 *
	 * @param array<int,string>    $args       Positional arguments.
	 * @param array<string,string> $assoc_args Options.
	 */
	public function list_( array $args, array $assoc_args ): void {
		unset( $args );
		Lifecycle::ensure();
		$format = isset( $assoc_args['format'] ) ? (string) $assoc_args['format'] : 'table';
		if ( ! in_array( $format, array( 'table', 'json', 'csv' ), true ) ) {
			self::fail( self::refused( sprintf( 'Unknown format "%s". Use table, json or csv.', $format ) ) );
			return;
		}
		$rows = self::rows( isset( $assoc_args['status'] ) ? (string) $assoc_args['status'] : '' );
		if ( is_wp_error( $rows ) ) {
			self::fail( $rows );
			return;
		}
		if ( array() === $rows && 'table' === $format ) {
			\WP_CLI::log( 'No tests.' );
			return;
		}
		\WP_CLI\Utils\format_items( $format, $rows, self::LIST_FIELDS );
	}

	/**
	 * Shows one test.
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : The test id.
	 *
	 * [--format=<format>]
	 * : table (default) or json.
	 *
	 * @param array<int,string>    $args       Positional arguments.
	 * @param array<string,string> $assoc_args Options.
	 */
	public function get( array $args, array $assoc_args ): void {
		Lifecycle::ensure();
		$format = isset( $assoc_args['format'] ) ? (string) $assoc_args['format'] : 'table';
		if ( ! in_array( $format, array( 'table', 'json' ), true ) ) {
			self::fail( self::refused( sprintf( 'Unknown format "%s". Use table or json.', $format ) ) );
			return;
		}
		$raw  = (string) ( $args[0] ?? '' );
		$item = ctype_digit( $raw ) && (int) $raw > 0 ? self::item( (int) $raw ) : self::not_found();
		if ( is_wp_error( $item ) ) {
			self::fail( $item );
			return;
		}
		if ( 'json' === $format ) {
			\WP_CLI::print_value( $item, array( 'format' => 'json' ) );
			return;
		}
		$fields = array();
		foreach ( $item as $field => $value ) {
			$fields[] = array(
				'Field' => $field,
				'Value' => $value,
			);
		}
		\WP_CLI\Utils\format_items( 'table', $fields, array( 'Field', 'Value' ) );
	}

	/**
	 * Starts a draft test.
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : The test id.
	 *
	 * @param array<int,string> $args Positional arguments.
	 */
	public function start( array $args ): void {
		$this->run( 'start', $args );
	}

	/**
	 * Ends a running test.
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : The test id.
	 *
	 * @param array<int,string> $args Positional arguments.
	 */
	public function end( array $args ): void {
		$this->run( 'end', $args );
	}

	/**
	 * Shows one version to everyone after the test.
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : The test id.
	 *
	 * <version>
	 * : a or b.
	 *
	 * @param array<int,string> $args Positional arguments.
	 */
	public function show( array $args ): void {
		$this->run( 'show', $args );
	}

	/**
	 * Deletes the counts and returns the test to draft.
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : The test id.
	 *
	 * @param array<int,string> $args Positional arguments.
	 */
	public function reset( array $args ): void {
		$this->run( 'reset', $args );
	}

	/**
	 * Deletes a test and its counts.
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : The test id.
	 *
	 * [--yes]
	 * : Required. Confirms the delete.
	 *
	 * @param array<int,string>    $args       Positional arguments.
	 * @param array<string,string> $assoc_args Options.
	 */
	public function delete( array $args, array $assoc_args = array() ): void {
		$this->run( 'delete', $args, $assoc_args );
	}

	/**
	 * Runs the check of running tests now.
	 */
	public function check(): void {
		Lifecycle::ensure();
		$done = self::run_check();
		if ( is_wp_error( $done ) ) {
			self::fail( $done );
			return;
		}
		\WP_CLI::success( 'The check ran.' );
	}

	/**
	 * Read the arguments, act, print.
	 *
	 * @param string               $action     start, end, show, reset or delete.
	 * @param array<int,string>    $args       Positional arguments.
	 * @param array<string,string> $assoc_args Options.
	 */
	private function run( string $action, array $args, array $assoc_args = array() ): void {
		Lifecycle::ensure();
		$raw  = (string) ( $args[0] ?? '' );
		$id   = ctype_digit( $raw ) ? (int) $raw : 0;
		$done = self::act(
			$action,
			$id,
			array(
				'version' => (string) ( $args[1] ?? '' ),
				'yes'     => isset( $assoc_args['yes'] ),
			)
		);
		if ( is_wp_error( $done ) ) {
			self::fail( $done );
			return;
		}
		\WP_CLI::success( self::done_text( $action, $id, (string) ( $args[1] ?? '' ) ) );
	}

	/**
	 * Do one action, as the REST route does.
	 *
	 * @param string              $action start, end, show, reset or delete.
	 * @param int                 $id     The test id.
	 * @param array<string,mixed> $args   version (show), yes (delete).
	 * @return true|WP_Error
	 */
	public static function act( string $action, int $id, array $args = array() ): bool|WP_Error {
		if ( $id < 1 ) {
			return new WP_Error( 'perfab_not_found', __( 'Test not found.', 'performant-ab-testing' ) );
		}
		switch ( $action ) {
			case 'start':
				return Transitions::start( $id );
			case 'end':
				return Transitions::end( $id );
			case 'show':
				return Transitions::show( $id, (string) ( $args['version'] ?? '' ) );
			case 'reset':
				return Transitions::reset( $id );
			case 'delete':
				if ( empty( $args['yes'] ) ) {
					/* translators: %d: test id */
					return new WP_Error( 'perfab_needs_yes', sprintf( __( 'Add --yes to delete test %d.', 'performant-ab-testing' ), $id ) );
				}
				return Transitions::delete( $id );
		}
		return self::refused( 'Unknown action.' );
	}

	/**
	 * The check of F5, with the messages of F8.
	 *
	 * @return true|WP_Error
	 */
	public static function run_check(): bool|WP_Error {
		$done = Jobs::check();
		if ( ! is_wp_error( $done ) ) {
			return true;
		}
		if ( 'perfab_check_busy' === $done->get_error_code() ) {
			return new WP_Error( 'perfab_check_busy', __( 'A check is already running. Try again in a minute.', 'performant-ab-testing' ) );
		}
		/* translators: %s: the database error */
		return new WP_Error( $done->get_error_code(), sprintf( __( 'The automatic check failed: %s', 'performant-ab-testing' ), $done->get_error_message() ) );
	}

	/**
	 * The success line of an action.
	 *
	 * @param string $action  The action.
	 * @param int    $id      The test id.
	 * @param string $version The version for show.
	 */
	private static function done_text( string $action, int $id, string $version ): string {
		return match ( $action ) {
			'start' => sprintf( 'Test %d is running.', $id ),
			'end' => sprintf( 'Test %d ended.', $id ),
			'show' => sprintf( 'Test %d now shows version %s to everyone.', $id, strtoupper( $version ) ),
			'reset' => sprintf( 'Test %d is a draft again. Its counts were deleted.', $id ),
			default => sprintf( 'Test %d was deleted.', $id ),
		};
	}

	/**
	 * The rows of `list`: every test, newest first, with its counts.
	 *
	 * @param string $status A status slug, or '' for all.
	 * @return array<int,array<string,mixed>>|WP_Error
	 */
	public static function rows( string $status ): array|WP_Error {
		if ( '' !== $status && ! in_array( $status, self::STATUSES, true ) ) {
			return self::refused( sprintf( 'Unknown status "%s". Use draft, running, complete, stopped or expired.', $status ) );
		}
		self::clear_db_error();
		$tests = Tests::list( $status, 1, Tests::max() );
		if ( self::db_failed() ) {
			return self::read_error( 'The tests could not be read.' );
		}
		$counts = Counts::for_tests( array_column( $tests, 'id' ) );
		if ( is_wp_error( $counts ) ) {
			return self::read_error( 'The counts could not be read.' );
		}
		$rows = array();
		foreach ( $tests as $test ) {
			$rows[] = self::row( $test, $counts[ (int) $test['id'] ] );
		}
		return $rows;
	}

	/**
	 * The fields of `get`.
	 *
	 * @param int $id The test id.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function item( int $id ): array|WP_Error {
		$test = Tests::get( $id );
		if ( ! $test ) {
			return self::not_found();
		}
		$counts = Counts::for_test( $id );
		if ( is_wp_error( $counts ) ) {
			return self::read_error( 'The counts could not be read.' );
		}
		$finished = in_array( $test['status'], array( 'complete', 'stopped', 'expired' ), true );
		$text     = $finished ? Verdict::text( (string) $test['result'], (string) $test['status'], (int) $test['planned'], (int) $test['lift'], $counts['view_a'], $counts['conv_a'], $counts['view_b'], $counts['conv_b'], (int) $test['split'] ) : '';
		return self::row( $test, $counts ) + array(
			'split'       => (int) $test['split'],
			'late'        => $counts['late'],
			'missing'     => $counts['missing'],
			'stale'       => $counts['stale'],
			'started'     => self::when( $test['started'] ?? null ),
			'ended'       => self::when( $test['ended'] ?? null ),
			'result_text' => $text,
		);
	}

	/**
	 * The exit code for an error: 2 for one we refuse, 1 for the rest (F8).
	 *
	 * @param WP_Error $error The error.
	 */
	public static function exit_code( WP_Error $error ): int {
		return in_array( $error->get_error_code(), array( 'perfab_not_found', 'perfab_refused', 'perfab_bad_version' ), true ) ? 2 : 1;
	}

	/**
	 * Forget an earlier database error, so db_failed() speaks only for the next query.
	 */
	private static function clear_db_error(): void {
		global $wpdb;
		$wpdb->last_error = '';
	}

	/**
	 * Whether the last query failed.
	 */
	private static function db_failed(): bool {
		global $wpdb;
		return '' !== (string) $wpdb->last_error;
	}

	/**
	 * One list row.
	 *
	 * @param array<string,mixed> $test   A row from Tests.
	 * @param array<string,int>   $counts Its counts.
	 * @return array<string,mixed>
	 */
	private static function row( array $test, array $counts ): array {
		return array(
			'id'            => (int) $test['id'],
			'name'          => (string) $test['name'],
			'post_id'       => (int) $test['post_id'],
			'status'        => (string) $test['status'],
			'shown'         => (string) $test['shown'],
			'planned'       => (int) $test['planned'],
			'views_a'       => $counts['view_a'],
			'views_b'       => $counts['view_b'],
			'conversions_a' => $counts['conv_a'],
			'conversions_b' => $counts['conv_b'],
			'result'        => (string) $test['result'],
		);
	}

	/**
	 * A stored UTC datetime, or '' when there is none.
	 *
	 * @param mixed $value The column value.
	 */
	private static function when( mixed $value ): string {
		return is_string( $value ) && '' !== $value && ! str_starts_with( $value, '0000' ) ? $value : '';
	}

	/**
	 * Print an error and stop with its exit code.
	 *
	 * @param WP_Error $error The error.
	 */
	private static function fail( WP_Error $error ): void {
		\WP_CLI::error( $error->get_error_message(), false );
		\WP_CLI::halt( self::exit_code( $error ) );
	}

	/**
	 * A value we check and refuse.
	 *
	 * @param string $message What to tell the person.
	 */
	private static function refused( string $message ): WP_Error {
		return new WP_Error( 'perfab_refused', $message );
	}

	/**
	 * No such test.
	 */
	private static function not_found(): WP_Error {
		return new WP_Error( 'perfab_not_found', __( 'There is no such test.', 'performant-ab-testing' ) );
	}

	/**
	 * A database error.
	 *
	 * @param string $message What to tell the person.
	 */
	private static function read_error( string $message ): WP_Error {
		return new WP_Error( 'perfab_db_error', $message );
	}
}
