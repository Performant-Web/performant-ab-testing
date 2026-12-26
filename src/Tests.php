<?php
/**
 * The tests table, F1's field rules and the page map (SPEC F1, §9).
 *
 * @package Performant\AbTesting
 */

namespace Performant\AbTesting;

use WP_Error;

/**
 * The only writer of {prefix}perfab_tests and of the option perfab_pages.
 */
final class Tests {

	private const LETTERS = array(
		'draft'    => 'd',
		'running'  => 'r',
		'complete' => 'c',
		'stopped'  => 's',
		'expired'  => 'x',
	);

	/**
	 * Columns a status change may set besides status.
	 */
	private const STATUS_FIELDS = array( 'shown', 'result', 'started', 'ended' );

	/**
	 * The most tests a site may hold (Must never 10).
	 */
	public static function max(): int {
		return max( 1, (int) apply_filters( 'perfab_max_tests', 100 ) );
	}

	/**
	 * The target of a scroll or time goal as digits, or null when it is out of range.
	 *
	 * @param string $goal   'scroll' or 'time'.
	 * @param string $target The trimmed input.
	 */
	private static function number_target( string $goal, string $target ): ?string {
		if ( ! preg_match( '/^\d{1,3}$/', $target ) ) {
			return null;
		}
		$n  = (int) $target;
		$ok = 'scroll' === $goal ? ( $n >= 10 && $n <= 100 ) : ( $n >= 5 && $n <= 600 );
		return $ok ? (string) $n : null;
	}

	/**
	 * Check the owner's input against F1. Every failing field is reported at once.
	 *
	 * @param array<string,mixed> $input Keys name, page, goal, goal_target, rate, lift, split.
	 * @return array<string,mixed>|WP_Error The row fields, or the error with a 'fields' map.
	 */
	public static function validate( array $input ): array|WP_Error {
		$errors   = array();
		$row      = array();
		$bad_goal = false;

		$name = trim( (string) ( $input['name'] ?? '' ) );
		$len  = mb_strlen( $name );
		if ( $len < 1 || $len > 100 ) {
			$errors['name'] = __( 'Enter a name.', 'performant-ab-testing' );
		}
		$row['name'] = $name;

		$post_id = Pages::resolve( (string) ( $input['page'] ?? '' ) );
		if ( is_wp_error( $post_id ) ) {
			$errors['page'] = $post_id->get_error_message();
			$post_id        = 0;
		}
		$row['post_id'] = $post_id;

		$goal = (string) ( $input['goal'] ?? '' );
		if ( ! in_array( $goal, array( 'click', 'link', 'form', 'scroll', 'time' ), true ) ) {
			$bad_goal       = true;
			$errors['goal'] = __( 'Choose a goal.', 'performant-ab-testing' );
		}
		$row['goal'] = $goal;

		$target = trim( (string) ( $input['goal_target'] ?? '' ) );
		if ( 'link' === $goal ) {
			$target_len = mb_strlen( $target );
			if ( $target_len < 1 || $target_len > 200 || ! preg_match( '#^(/|https://|http://)#', $target ) ) {
				$errors['goal_target'] = __( 'Enter the address the link goes to, starting with / or https://.', 'performant-ab-testing' );
			}
		} elseif ( 'scroll' === $goal || 'time' === $goal ) {
			$target = self::number_target( $goal, $target );
			if ( null === $target ) {
				$errors['goal_target'] = 'scroll' === $goal
					? __( 'Enter a depth between 10 and 100.', 'performant-ab-testing' )
					: __( 'Enter a number of seconds between 5 and 600.', 'performant-ab-testing' );
				$target                = '';
			}
		} else {
			$target = '';
		}
		$row['goal_target'] = $target;

		$baseline = self::parse_rate( (string) ( $input['rate'] ?? '' ) );
		if ( null === $baseline ) {
			$errors['rate'] = __( 'Enter a conversion rate between 0.1 and 90.', 'performant-ab-testing' );
		}
		$lift = trim( (string) ( $input['lift'] ?? '' ) );
		$lift = preg_match( '/^\d{1,3}$/', $lift ) ? (int) $lift : 0;
		if ( $lift < 1 || $lift > 500 ) {
			$errors['lift'] = __( 'Enter a lift between 1 and 500.', 'performant-ab-testing' );
		}
		$row['baseline'] = (int) $baseline;
		$row['lift']     = $lift;

		$split_text = trim( (string) ( $input['split'] ?? '' ) );
		$split      = '' === $split_text ? 50 : ( preg_match( '/^\d{1,2}$/', $split_text ) ? (int) $split_text : 0 );
		if ( $split < 10 || $split > 90 ) {
			$errors['split'] = __( 'Enter a share between 10 and 90.', 'performant-ab-testing' );
			$split           = 50;
		}
		$row['split'] = $split;

		$planned = 0;
		if ( null !== $baseline && ! isset( $errors['lift'] ) ) {
			$planned = Stats::planned( $baseline, $lift, $split );
			if ( null === $planned ) {
				$errors['lift'] = __( 'That lift would take the rate to 100% or more. Lower the rate or the lift.', 'performant-ab-testing' );
				$planned        = 0;
			}
		}
		$row['planned'] = $planned;

		if ( $errors ) {
			return new WP_Error(
				$bad_goal ? 'perfab_bad_goal' : 'perfab_invalid',
				__( 'Check the highlighted fields.', 'performant-ab-testing' ),
				array(
					'status' => 400,
					'fields' => $errors,
				)
			);
		}
		return $row;
	}

	/**
	 * Create a draft test.
	 *
	 * @param array<string,mixed> $input See validate().
	 * @return int|WP_Error The new id.
	 */
	public static function create( array $input ): int|WP_Error {
		global $wpdb;
		$count = self::count();
		if ( null === $count ) {
			return self::db_error();
		}
		if ( $count >= self::max() ) {
			return new WP_Error(
				'perfab_max_tests',
				/* translators: %d: the most tests allowed. */
				sprintf( __( '%d tests is the limit. Delete a test you no longer need.', 'performant-ab-testing' ), self::max() ),
				array( 'status' => 409 )
			);
		}
		$row = self::validate( $input );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		$now = gmdate( 'Y-m-d H:i:s' );
		$row = array_merge(
			$row,
			array(
				'status'   => 'draft',
				'shown'    => 'a',
				'result'   => '',
				'created'  => $now,
				'modified' => $now,
			)
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->insert( Lifecycle::tests_table(), $row );
		if ( '' !== (string) $wpdb->last_error ) {
			return self::db_error();
		}
		$id = (int) $wpdb->insert_id;
		self::rebuild_map();
		return $id;
	}

	/**
	 * Edit a draft test.
	 *
	 * @param int                 $id    The test id.
	 * @param array<string,mixed> $input See validate().
	 * @return true|WP_Error
	 */
	public static function update( int $id, array $input ): bool|WP_Error {
		global $wpdb;
		$test = self::get( $id );
		if ( null === $test ) {
			return new WP_Error( 'perfab_not_found', __( 'Test not found.', 'performant-ab-testing' ), array( 'status' => 404 ) );
		}
		if ( 'draft' !== $test['status'] ) {
			return new WP_Error( 'perfab_not_draft', __( 'Only a draft test can be edited.', 'performant-ab-testing' ), array( 'status' => 409 ) );
		}
		$row = self::validate( $input );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		$row['modified'] = gmdate( 'Y-m-d H:i:s' );
		$where           = array(
			'id'     => $id,
			'status' => 'draft',
		);
		// The status condition keeps an edit from overwriting a test that started in the meantime.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->update( Lifecycle::tests_table(), $row, $where );
		if ( '' !== (string) $wpdb->last_error ) {
			return self::db_error();
		}
		self::rebuild_map();
		return true;
	}

	/**
	 * One test, or null when there is none.
	 *
	 * @param int $id The test id.
	 * @return array<string,mixed>|null
	 */
	public static function get( int $id ): ?array {
		global $wpdb;
		$table = Lifecycle::tests_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Our own table name.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE id = %d", $id ), ARRAY_A );
		return is_array( $row ) ? self::typed( $row ) : null;
	}

	/**
	 * A page of tests, newest first.
	 *
	 * @param string $status   A status slug, or '' for all.
	 * @param int    $page     The page, from 1.
	 * @param int    $per_page Rows a page.
	 * @return array<int,array<string,mixed>>
	 */
	public static function list( string $status = '', int $page = 1, int $per_page = 20 ): array {
		global $wpdb;
		$table  = Lifecycle::tests_table();
		$limit  = max( 1, $per_page );
		$offset = max( 0, $page - 1 ) * $limit;
		if ( '' === $status ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Our own table name.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$table}` ORDER BY id DESC LIMIT %d OFFSET %d", $limit, $offset ), ARRAY_A );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Our own table name.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE status = %s ORDER BY id DESC LIMIT %d OFFSET %d", $status, $limit, $offset ), ARRAY_A );
		}
		return is_array( $rows ) ? array_map( array( self::class, 'typed' ), $rows ) : array();
	}

	/**
	 * Tests by status: slug to count, one query.
	 *
	 * @return array<string,int>
	 */
	public static function count_by_status(): array {
		global $wpdb;
		$table = Lifecycle::tests_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Our own table name.
		$rows = $wpdb->get_results( "SELECT status, COUNT(*) AS n FROM `{$table}` GROUP BY status", ARRAY_A );
		$out  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$out[ $row['status'] ] = (int) $row['n'];
		}
		return $out;
	}

	/**
	 * Whether any test is running: one query.
	 */
	public static function has_running(): bool {
		global $wpdb;
		$table = Lifecycle::tests_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Our own table name.
		return null !== $wpdb->get_var( "SELECT 1 FROM `{$table}` WHERE status = 'running' LIMIT 1" );
	}

	/**
	 * Every running test, by id: the check's one read of them.
	 *
	 * @return array<int,array<string,mixed>>|WP_Error
	 */
	public static function running(): array|WP_Error {
		global $wpdb;
		$table = Lifecycle::tests_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Our own table name.
		$rows = $wpdb->get_results( "SELECT * FROM `{$table}` WHERE status = 'running' ORDER BY id ASC", ARRAY_A );
		if ( ! is_array( $rows ) || '' !== (string) $wpdb->last_error ) {
			return new WP_Error( 'perfab_db_error', (string) $wpdb->last_error );
		}
		return array_map( array( self::class, 'typed' ), $rows );
	}

	/**
	 * The tests of one post, oldest first.
	 *
	 * @param int $post_id The post id.
	 * @return array<int,array<string,mixed>>
	 */
	public static function for_post( int $post_id ): array {
		global $wpdb;
		$table = Lifecycle::tests_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Our own table name.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE post_id = %d ORDER BY id ASC", $post_id ), ARRAY_A );
		return is_array( $rows ) ? array_map( array( self::class, 'typed' ), $rows ) : array();
	}

	/**
	 * Delete a test.
	 *
	 * @param int $id The test id.
	 */
	public static function delete( int $id ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$deleted = $wpdb->delete( Lifecycle::tests_table(), array( 'id' => $id ), array( '%d' ) );
		if ( '' !== (string) $wpdb->last_error || ! $deleted ) {
			return false;
		}
		self::rebuild_map();
		return true;
	}

	/**
	 * F5's conditional write: change status only while it is still $from.
	 *
	 * @param int                 $id     The test id.
	 * @param string              $from   The status the test must be in.
	 * @param string              $to     The new status.
	 * @param array<string,mixed> $fields Any of shown, result, started, ended.
	 * @return bool True only when one row changed.
	 */
	public static function update_status( int $id, string $from, string $to, array $fields = array() ): bool {
		global $wpdb;
		if ( ! isset( self::LETTERS[ $from ], self::LETTERS[ $to ] ) ) {
			return false;
		}
		$set = array( 'status' => $to );
		foreach ( self::STATUS_FIELDS as $key ) {
			if ( array_key_exists( $key, $fields ) ) {
				$set[ $key ] = $fields[ $key ];
			}
		}
		$set['modified'] = gmdate( 'Y-m-d H:i:s' );
		$where           = array(
			'id'     => $id,
			'status' => $from,
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$changed = $wpdb->update( Lifecycle::tests_table(), $set, $where );
		if ( '' !== (string) $wpdb->last_error || 1 !== $changed ) {
			return false;
		}
		self::rebuild_map();
		return true;
	}

	/**
	 * Rewrite perfab_pages from the table: <post_id>:<test_id>:<status letter><shown letter>, by test id.
	 */
	public static function rebuild_map(): void {
		global $wpdb;
		$table = Lifecycle::tests_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Our own table name.
		$rows = $wpdb->get_results( "SELECT id, post_id, status, shown FROM `{$table}` ORDER BY id ASC", ARRAY_A );
		if ( ! is_array( $rows ) || '' !== (string) $wpdb->last_error ) {
			return;
		}
		$entries = array();
		foreach ( $rows as $row ) {
			$entries[] = $row['post_id'] . ':' . $row['id'] . ':' . ( self::LETTERS[ $row['status'] ] ?? 'd' ) . ( 'b' === $row['shown'] ? 'b' : 'a' );
		}
		update_option( 'perfab_pages', implode( ',', $entries ), true );
	}

	/**
	 * Read a rate typed in percent, with a point or a comma, into tenths of a percent.
	 *
	 * @param string $text The rate as typed.
	 * @return int|null Tenths of a percent (1 to 900), or null when invalid.
	 */
	private static function parse_rate( string $text ): ?int {
		$text = str_replace( ',', '.', trim( $text ) );
		if ( ! preg_match( '/^\d{1,2}(\.\d)?$/', $text ) ) {
			return null;
		}
		$tenths = (int) round( (float) $text * 10 );
		return ( $tenths >= 1 && $tenths <= 900 ) ? $tenths : null;
	}

	/**
	 * The number of tests, or null on a database error.
	 */
	private static function count(): ?int {
		global $wpdb;
		$table = Lifecycle::tests_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Our own table name.
		$n = $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}`" );
		return ( null === $n || '' !== (string) $wpdb->last_error ) ? null : (int) $n;
	}

	/**
	 * Cast the numeric columns of a row.
	 *
	 * @param array<string,mixed> $row A row as strings.
	 * @return array<string,mixed>
	 */
	private static function typed( array $row ): array {
		foreach ( array( 'id', 'post_id', 'baseline', 'lift', 'planned', 'split' ) as $key ) {
			$row[ $key ] = (int) $row[ $key ];
		}
		return $row;
	}

	/**
	 * The database error as a WP_Error.
	 */
	private static function db_error(): WP_Error {
		global $wpdb;
		return new WP_Error( 'perfab_db_error', (string) $wpdb->last_error, array( 'status' => 500 ) );
	}
}
