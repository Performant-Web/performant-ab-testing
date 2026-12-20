<?php
/**
 * Clears a tested page from the page caches (SPEC F7, §9).
 *
 * @package Performant\AbTesting
 */

namespace Performant\AbTesting;

/**
 * Called when what a page prints changes. It writes no event; the caller does.
 */
final class Purge {

	/**
	 * Clear one page, in this order: WordPress's post cache, LiteSpeed, WP Super Cache, then our own hook.
	 *
	 * @param int $post_id The page.
	 */
	public static function page( int $post_id ): void {
		clean_post_cache( $post_id );
		do_action( 'litespeed_purge_post', $post_id ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed's hook.
		self::super_cache( $post_id );
		/**
		 * Fires after a tested page was cleared from the caches.
		 *
		 * @param int $post_id The page.
		 */
		do_action( 'perfab_page_changed', $post_id );
	}

	/**
	 * WP Super Cache only acts when its flag is on; set it for the call and put it back after.
	 *
	 * @param int $post_id The page.
	 */
	private static function super_cache( int $post_id ): void {
		if ( ! function_exists( 'wp_cache_post_change' ) ) {
			return;
		}
		$had = array_key_exists( 'super_cache_enabled', $GLOBALS );
		$old = $had ? $GLOBALS['super_cache_enabled'] : null;

		$GLOBALS['super_cache_enabled'] = 1; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- WP Super Cache's global.
		try {
			wp_cache_post_change( $post_id );
		} finally {
			if ( $had ) {
				$GLOBALS['super_cache_enabled'] = $old; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
			} else {
				unset( $GLOBALS['super_cache_enabled'] );
			}
		}
	}
}
