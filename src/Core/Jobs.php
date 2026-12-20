<?php
/**
 * One recurring 15-minute schedule and a lock, on Action Scheduler or WP-Cron (CORE C5; SPEC F5, §10).
 *
 * @package Performant\AbTesting
 */

namespace Performant\AbTesting\Core;

/**
 * Only recurring scheduling and a lock: the check runs in one request and has nothing to cancel.
 */
final class Jobs {

	/**
	 * Seconds between runs.
	 */
	public const INTERVAL = 900;

	/**
	 * The WP-Cron interval name.
	 */
	public const CRON_INTERVAL = 'perfab_15min';

	/**
	 * The Action Scheduler group.
	 */
	public const GROUP = 'perfab';

	/**
	 * A lock older than this many seconds is stale (the check has a 20-second budget, SPEC §10).
	 */
	private const LOCK_TTL = 120;

	/**
	 * Add the 15-minute interval to WP-Cron. Needed on every request so the event can run.
	 */
	public static function register(): void {
		add_filter( 'cron_schedules', array( self::class, 'add_interval' ) ); // phpcs:ignore WordPress.WP.CronInterval.ChangeDetected -- Fixed 900 seconds.
	}

	/**
	 * The cron_schedules filter.
	 *
	 * @param array<string,mixed> $schedules Existing intervals.
	 * @return array<string,mixed>
	 */
	public static function add_interval( array $schedules ): array {
		$schedules[ self::CRON_INTERVAL ] = array(
			'interval' => self::INTERVAL,
			'display'  => __( 'Every 15 minutes', 'performant-ab-testing' ),
		);
		return $schedules;
	}

	/**
	 * Schedule the hook every 15 minutes, first run 15 minutes from now. Never doubled.
	 *
	 * @param string $hook The action hook to run.
	 */
	public static function schedule( string $hook ): void {
		if ( self::is_scheduled( $hook ) ) {
			return;
		}
		if ( function_exists( 'as_schedule_recurring_action' ) ) {
			as_schedule_recurring_action( time() + self::INTERVAL, self::INTERVAL, $hook, array(), self::GROUP );
			return;
		}
		self::register();
		wp_schedule_event( time() + self::INTERVAL, self::CRON_INTERVAL, $hook );
	}

	/**
	 * Remove the schedule.
	 *
	 * @param string $hook The action hook.
	 */
	public static function unschedule( string $hook ): void {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( $hook, array(), self::GROUP );
		}
		wp_clear_scheduled_hook( $hook );
	}

	/**
	 * Whether the hook has a recurring event.
	 *
	 * @param string $hook The action hook.
	 */
	public static function is_scheduled( string $hook ): bool {
		if ( function_exists( 'as_has_scheduled_action' ) ) {
			return (bool) as_has_scheduled_action( $hook, array(), self::GROUP );
		}
		return false !== wp_next_scheduled( $hook );
	}

	/**
	 * Take a lock. Atomic on the options table's unique key; a stale lock is replaced.
	 *
	 * @param string $name The lock name.
	 * @return bool True when taken.
	 */
	public static function lock( string $name ): bool {
		$option = 'perfab_lock_' . $name;
		if ( add_option( $option, time(), '', false ) ) {
			return true;
		}
		// Read past the object cache: another request may have written it.
		wp_cache_delete( $option, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		$taken = (int) get_option( $option, 0 );
		if ( $taken > time() - self::LOCK_TTL ) {
			return false;
		}
		self::unlock( $name );
		return (bool) add_option( $option, time(), '', false );
	}

	/**
	 * Release a lock.
	 *
	 * @param string $name The lock name.
	 */
	public static function unlock( string $name ): void {
		delete_option( 'perfab_lock_' . $name );
	}
}
