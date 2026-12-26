<?php
/**
 * Activation, upgrade, multisite site hooks, uninstall and the privacy-policy text (CORE C12, C13; SPEC §14).
 *
 * @package Performant\AbTesting
 */

namespace Performant\AbTesting;

/**
 * Owns the two tables and the options that describe them. Every other component reads or writes them.
 */
final class Lifecycle {

	/**
	 * The schema version this code expects, stored in the option perfab_db_version.
	 */
	public const DB_VERSION = 2;

	/**
	 * Sites handled per query when walking a network, so the work is bounded (Must never 10).
	 */
	private const SITE_BATCH = 100;

	/**
	 * The hook the check runs on (SPEC F5).
	 */
	public const CHECK_HOOK = 'perfab_check';

	/**
	 * Hook the parts that run on ordinary requests.
	 */
	public static function register(): void {
		add_action( 'wp_initialize_site', array( self::class, 'on_initialize_site' ), 20 );
		add_action( 'wp_uninitialize_site', array( self::class, 'on_uninitialize_site' ) );
		add_action( 'admin_init', array( self::class, 'add_privacy_text' ) );
	}

	/**
	 * Activation hook: install this site, or every site when network-activated.
	 *
	 * @param bool $network_wide Whether the plugin was activated for the whole network.
	 */
	public static function activate( bool $network_wide = false ): void {
		if ( $network_wide && is_multisite() ) {
			self::for_each_site( array( self::class, 'install' ) );
			return;
		}
		self::install();
	}

	/**
	 * Deactivation hook: unschedule the check, change nothing else (SPEC §14).
	 *
	 * @param bool $network_wide Whether the plugin was deactivated for the whole network.
	 */
	public static function deactivate( bool $network_wide = false ): void {
		if ( $network_wide && is_multisite() ) {
			self::for_each_site( array( self::class, 'unschedule_check' ) );
			return;
		}
		self::unschedule_check();
	}

	/**
	 * Unschedule the check on the current site.
	 */
	public static function unschedule_check(): void {
		Core\Jobs::unschedule( self::CHECK_HOOK );
	}

	/**
	 * Install if this site is not at the current schema version. One autoloaded-option read when it is.
	 * A failed install leaves the version unset, so it is retried here.
	 */
	public static function ensure(): void {
		if ( (int) get_option( 'perfab_db_version', 0 ) < self::DB_VERSION ) {
			self::install();
		}
	}

	/**
	 * Create and verify the two tables, run the migrations, make sure the map option exists.
	 *
	 * @return bool Whether both tables, and every column dbDelta adds to an older table, exist afterwards.
	 */
	public static function install(): bool {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		foreach ( self::table_definitions() as $sql ) {
			dbDelta( $sql );
		}

		$missing = self::missing_part();
		if ( '' !== $missing ) {
			self::set_table_error( '' !== (string) $wpdb->last_error ? (string) $wpdb->last_error : $missing );
			return false;
		}

		self::set_table_error( '' );
		self::migrate( (int) get_option( 'perfab_db_version', 0 ) );
		add_option( 'perfab_pages', '', '', true );
		Tests::rebuild_map();
		if ( Tests::has_running() ) {
			Core\Jobs::schedule( self::CHECK_HOOK );
		}
		return true;
	}

	/**
	 * Name of the tests table on the current site.
	 */
	public static function tests_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'perfab_tests';
	}

	/**
	 * Name of the counts table on the current site.
	 */
	public static function counts_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'perfab_counts';
	}

	/**
	 * Create the tables for a site added to the network, when the plugin is network-active.
	 *
	 * @param \WP_Site $site The new site.
	 */
	public static function on_initialize_site( \WP_Site $site ): void {
		if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( ! is_plugin_active_for_network( plugin_basename( PERFAB_FILE ) ) ) {
			return;
		}
		switch_to_blog( (int) $site->blog_id );
		self::install();
		restore_current_blog();
	}

	/**
	 * Drop the tables of a site that is being deleted.
	 *
	 * @param \WP_Site $site The site being removed.
	 */
	public static function on_uninitialize_site( \WP_Site $site ): void {
		switch_to_blog( (int) $site->blog_id );
		self::drop_tables();
		restore_current_blog();
	}

	/**
	 * Uninstall: on every site, remove our data unless the owner chose to keep it (SPEC §14).
	 */
	public static function uninstall(): void {
		if ( is_multisite() ) {
			self::for_each_site( array( self::class, 'uninstall_site' ) );
			return;
		}
		self::uninstall_site();
	}

	/**
	 * Uninstall the current site.
	 */
	public static function uninstall_site(): void {
		$keep = (bool) get_option( 'perfab_keep_data' );
		if ( ! $keep ) {
			self::drop_tables();
			delete_option( 'perfab_events' );
			delete_option( 'perfab_keep_data' );
		}
		self::unschedule_check();
		Core\Jobs::remove_group();
		delete_option( 'perfab_lock_check' );
		delete_option( 'perfab_pages' );
		delete_option( 'perfab_db_version' );
		delete_option( 'perfab_state' );
	}

	/**
	 * Offer the privacy-guide text (CORE C13; SPEC §13).
	 */
	public static function add_privacy_text(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		wp_add_privacy_policy_content(
			'Performant AB Testing',
			wp_kses_post(
				wpautop(
					__( 'This site sometimes shows two versions of part of a page to compare them. Your browser picks one at random each time the page loads and tells this site which version was shown and whether a link, button or form on that page was used. Only totals are kept. No cookie is set, nothing is stored in your browser, and nothing is sent to any other company.', 'performant-ab-testing' )
				)
			)
		);
	}

	/**
	 * Run each migration step above the stored version, storing the version after each. No version so far
	 * has a step beyond dbDelta (v0.2's split column is added by it): a later version that needs one adds a
	 * method named migrate_to_<version>.
	 *
	 * @param int $from The stored version, 0 when none.
	 */
	private static function migrate( int $from ): void {
		for ( $version = $from + 1; $version <= self::DB_VERSION; $version++ ) {
			$step = array( self::class, 'migrate_to_' . $version );
			if ( is_callable( $step ) ) {
				call_user_func( $step );
			}
			update_option( 'perfab_db_version', $version, true );
		}
	}

	/**
	 * Run a callback on each site of the network, 100 at a time, ordered by site id.
	 *
	 * @param callable $callback Called with no arguments, with the site switched to.
	 */
	private static function for_each_site( callable $callback ): void {
		$offset = 0;
		do {
			$ids   = get_sites(
				array(
					'fields'  => 'ids',
					'number'  => self::SITE_BATCH,
					'offset'  => $offset,
					'orderby' => 'id',
					'order'   => 'ASC',
				)
			);
			$found = count( $ids );
			foreach ( $ids as $id ) {
				switch_to_blog( (int) $id );
				call_user_func( $callback );
				restore_current_blog();
			}
			$offset += self::SITE_BATCH;
		} while ( self::SITE_BATCH === $found );
	}

	/**
	 * Store or clear the table-creation error in perfab_state (SPEC §9).
	 *
	 * @param string $error The message, or '' to clear.
	 */
	private static function set_table_error( string $error ): void {
		$state = get_option( 'perfab_state', array() );
		$state = is_array( $state ) ? $state : array();
		if ( '' === $error ) {
			if ( ! isset( $state['table_error'] ) ) {
				return;
			}
			unset( $state['table_error'] );
		} else {
			$state['table_error'] = $error;
		}
		update_option( 'perfab_state', $state, false );
	}

	/**
	 * Drop both tables of the current site.
	 */
	private static function drop_tables(): void {
		global $wpdb;
		foreach ( array( self::tests_table(), self::counts_table() ) as $table ) {
			$wpdb->query( "DROP TABLE IF EXISTS `{$table}`" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Our own table names.
		}
	}

	/**
	 * What install() did not manage to create, as the message to show, or '' when nothing is missing.
	 * A half-upgraded tests table fails like a missing one, so ensure() tries again (SPEC §14).
	 */
	private static function missing_part(): string {
		global $wpdb;
		foreach ( array( self::tests_table(), self::counts_table() ) as $table ) {
			if ( ! self::table_exists( $table ) ) {
				return sprintf( 'Table %s is missing.', $table );
			}
		}
		$tests = self::tests_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Our own table name; install path only.
		return null === $wpdb->get_var( "SHOW COLUMNS FROM `{$tests}` LIKE 'split'" ) ? 'Column split is missing.' : '';
	}

	/**
	 * Whether a table exists.
	 *
	 * @param string $table Full table name.
	 */
	private static function table_exists( string $table ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}

	/**
	 * The CREATE TABLE statements, as SPEC §9 lists the columns.
	 *
	 * @return string[]
	 */
	private static function table_definitions(): array {
		global $wpdb;
		$charset = $wpdb->get_charset_collate();
		$tests   = self::tests_table();
		$counts  = self::counts_table();

		return array(
			"CREATE TABLE {$tests} (
  id int(10) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(100) NOT NULL DEFAULT '',
  post_id bigint(20) unsigned NOT NULL DEFAULT 0,
  goal varchar(8) NOT NULL DEFAULT '',
  goal_target varchar(200) NOT NULL DEFAULT '',
  baseline smallint(5) unsigned NOT NULL DEFAULT 0,
  lift smallint(5) unsigned NOT NULL DEFAULT 0,
  planned int(10) unsigned NOT NULL DEFAULT 0,
  split tinyint(3) unsigned NOT NULL DEFAULT 50,
  status varchar(8) NOT NULL DEFAULT '',
  shown char(1) NOT NULL DEFAULT 'a',
  result varchar(16) NOT NULL DEFAULT '',
  started datetime NULL DEFAULT NULL,
  ended datetime NULL DEFAULT NULL,
  created datetime NOT NULL,
  modified datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY post_id (post_id),
  KEY status (status)
) {$charset};",
			"CREATE TABLE {$counts} (
  test_id int(10) unsigned NOT NULL,
  metric varchar(8) NOT NULL,
  n int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (test_id,metric)
) {$charset};",
		);
	}
}
