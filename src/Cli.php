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
		$text     = $finished ? Verdict::text( (string) $test['result'], (string) $test['status'], (int) $test['planned'], (int) $test['lift'], $counts['view_a'], $counts['conv_a'], $counts['view_b'], $counts['conv_b'] ) : '';
		return self::row( $test, $counts ) + array(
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
		return in_array( $error->get_error_code(), array( 'perfab_not_found', 'perfab_refused' ), true ) ? 2 : 1;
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
