<?php
/**
 * Plugin entry point.
 *
 * @package Performant\AbTesting
 */

namespace Performant\AbTesting;

/**
 * Wires the components together on plugins_loaded. Components are added as they're built (SPEC §9, ROADMAP).
 */
final class Plugin {

	/**
	 * Whether boot() has run.
	 *
	 * @var bool
	 */
	private static bool $booted = false;

	/**
	 * Hook everything up, once.
	 */
	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		Lifecycle::register();
		Core\Jobs::register();
		Jobs::register();
		Rest::register();
		Cli::register();
		Status::register();
		Count\Route::register();
		Front\Head::register();
		Front\Block::register();
		if ( is_admin() ) {
			Admin\Screen::register();
		}

		/**
		 * Fires once the plugin has booted.
		 */
		do_action( 'perfab_loaded' );
	}
}
