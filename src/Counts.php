<?php
/**
 * The counts table: add 1, read and delete (SPEC F4, §9).
 *
 * @package Performant\AbTesting
 */

namespace Performant\AbTesting;

use WP_Error;

/**
 * The only class that touches {prefix}perfab_counts. It keeps totals only, never anything about a visitor (P6).
 */
final class Counts {

	/**
	 * The metrics a test has. Anything else is refused before a query runs.
	 */
	public const METRICS = array( 'view_a', 'view_b', 'conv_a', 'conv_b', 'late', 'missing', 'stale' );

	/**
	 * The largest value the column holds; a count stops here rather than overflowing (F4).
	 */
	private const MAX = 4294967295;

	/**
	 * Add 1 to one metric of one test, in one statement. The first count creates the row.
	 *
	 * @param int    $test_id The test id.
	 * @param string $metric  One of METRICS.
	 * @return bool False on an unknown metric or a database error.
	 */
	public static function add( int $test_id, string $metric ): bool {
		global $wpdb;
		if ( ! in_array( $metric, self::METRICS, true ) ) {
			return false;
		}
		$table = Lifecycle::counts_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Our own table name; the values are prepared.
		$result = $wpdb->query( $wpdb->prepare( "INSERT INTO `{$table}` (test_id, metric, n) VALUES (%d, %s, 1) ON DUPLICATE KEY UPDATE n = LEAST( n + 1, %d )", $test_id, $metric, self::MAX ) );
		return false !== $result && '' === (string) $wpdb->last_error;
	}

	/**
	 * The seven counts of one test, each 0 where no row exists.
	 *
	 * @param int $test_id The test id.
	 * @return array<string,int>|WP_Error
	 */
	public static function for_test( int $test_id ): array|WP_Error {
		$rows = self::for_tests( array( $test_id ) );
		return is_wp_error( $rows ) ? $rows : $rows[ $test_id ];
	}

	/**
	 * The seven counts of each test, in one query.
	 *
	 * @param int[] $test_ids The test ids.
	 * @return array<int,array<string,int>>|WP_Error Test id to its counts, in the order given; [] with no query for an empty list.
	 */
	public static function for_tests( array $test_ids ): array|WP_Error {
		global $wpdb;
		$ids = array_map( 'intval', $test_ids );
		if ( array() === $ids ) {
			return array();
		}

		$out = array();
		foreach ( $ids as $id ) {
			$out[ $id ] = array_fill_keys( self::METRICS, 0 );
		}

		$table        = Lifecycle::counts_table();
		$placeholders = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Our own table name; the IN list is one %d per id, so the values are prepared.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT test_id, metric, n FROM `{$table}` WHERE test_id IN ( {$placeholders} )", ...$ids ), ARRAY_A );
		if ( ! is_array( $rows ) || '' !== (string) $wpdb->last_error ) {
			return new WP_Error( 'perfab_db_error', (string) $wpdb->last_error );
		}

		foreach ( $rows as $row ) {
			$id     = (int) $row['test_id'];
			$metric = (string) $row['metric'];
			if ( isset( $out[ $id ][ $metric ] ) ) {
				$out[ $id ][ $metric ] = (int) $row['n'];
			}
		}
		return $out;
	}

	/**
	 * Delete a test's counts: Reset and Delete (F6).
	 *
	 * @param int $test_id The test id.
	 * @return bool False on a database error.
	 */
	public static function delete_for_test( int $test_id ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$deleted = $wpdb->delete( Lifecycle::counts_table(), array( 'test_id' => $test_id ), array( '%d' ) );
		return false !== $deleted && '' === (string) $wpdb->last_error;
	}

	/**
	 * Set `stale` back to 0 by deleting its row: a missing row reads as 0 (F4, F7 "Check again").
	 *
	 * @param int $test_id The test id.
	 * @return bool False on a database error.
	 */
	public static function clear_stale( int $test_id ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$deleted = $wpdb->delete(
			Lifecycle::counts_table(),
			array(
				'test_id' => $test_id,
				'metric'  => 'stale',
			),
			array( '%d', '%s' )
		);
		return false !== $deleted && '' === (string) $wpdb->last_error;
	}
}
