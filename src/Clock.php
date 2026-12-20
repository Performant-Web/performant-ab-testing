<?php
/**
 * The current time, which the lab can set (SPEC §9, §12).
 *
 * @package Performant\AbTesting
 */

namespace Performant\AbTesting;

/**
 * One place that says what time it is, so tests can freeze it. No filter and no option: only tests set it.
 */
final class Clock {

	/**
	 * The frozen Unix time, or null for the real time.
	 *
	 * @var int|null
	 */
	private static ?int $frozen = null;

	/**
	 * The current Unix timestamp.
	 */
	public static function now(): int {
		return self::$frozen ?? time();
	}

	/**
	 * Set the time, or clear it with null (tests only).
	 *
	 * @param int|null $time A Unix timestamp, or null for the real time.
	 */
	public static function freeze( ?int $time ): void {
		self::$frozen = $time;
	}

	/**
	 * The current time as a UTC MySQL datetime.
	 */
	public static function mysql(): string {
		return gmdate( 'Y-m-d H:i:s', self::now() );
	}
}
