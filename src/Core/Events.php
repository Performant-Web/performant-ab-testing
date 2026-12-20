<?php
/**
 * The event log: one option of recent entries, kept 30 days and at most 1,000 (CORE C6; SPEC F5, §9).
 *
 * @package Performant\AbTesting
 */

namespace Performant\AbTesting\Core;

use Performant\AbTesting\Clock;

/**
 * Holds the entries in the option perfab_events, oldest first. Entries never hold visitor data (P6).
 */
final class Events {

	/**
	 * The option that holds the list.
	 */
	public const OPTION = 'perfab_events';

	/**
	 * Entries older than this many days are dropped on each record.
	 */
	private const KEEP_DAYS = 30;

	/**
	 * The most entries kept; the oldest go first.
	 */
	private const CAP = 1000;

	/**
	 * Append one entry, then apply the retention and the cap. One read and one write of the option.
	 *
	 * @param string              $kind One of transition, action, purge, check_failed.
	 * @param array<string,mixed> $data The kind's fields; never a user, IP or user agent.
	 */
	public static function record( string $kind, array $data ): void {
		$entries   = self::entries();
		$entries[] = array(
			'time' => Clock::mysql(),
			'kind' => $kind,
			'data' => $data,
		);
		update_option( self::OPTION, self::trim( $entries ), false );
	}

	/**
	 * The newest entries, newest first.
	 *
	 * @param int $n How many to return.
	 * @return array<int,array{time:string,kind:string,data:array<string,mixed>}>
	 */
	public static function last( int $n ): array {
		return array_slice( array_reverse( self::sorted( self::entries() ) ), 0, max( 0, $n ) );
	}

	/**
	 * How many entries the log holds.
	 */
	public static function count(): int {
		return count( self::entries() );
	}

	/**
	 * The stored list, or none when the option is missing or not a list.
	 *
	 * @return array<int,array{time:string,kind:string,data:array<string,mixed>}>
	 */
	private static function entries(): array {
		$stored = get_option( self::OPTION, array() );
		return is_array( $stored ) ? array_values( $stored ) : array();
	}

	/**
	 * Drop what is older than the retention, then keep only the newest entries up to the cap.
	 *
	 * @param array<int,array{time:string,kind:string,data:array<string,mixed>}> $entries Oldest first.
	 * @return array<int,array{time:string,kind:string,data:array<string,mixed>}>
	 */
	private static function trim( array $entries ): array {
		$cutoff = gmdate( 'Y-m-d H:i:s', Clock::now() - self::KEEP_DAYS * DAY_IN_SECONDS );
		$kept   = array_filter( $entries, static fn( array $entry ): bool => $entry['time'] >= $cutoff );
		return array_slice( self::sorted( $kept ), -self::CAP );
	}

	/**
	 * The entries ordered by time; equal times keep their insertion order.
	 *
	 * @param array<int,array{time:string,kind:string,data:array<string,mixed>}> $entries The entries.
	 * @return array<int,array{time:string,kind:string,data:array<string,mixed>}>
	 */
	private static function sorted( array $entries ): array {
		usort( $entries, static fn( array $a, array $b ): int => strcmp( $a['time'], $b['time'] ) );
		return $entries;
	}
}
