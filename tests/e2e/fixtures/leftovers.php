<?php
/**
 * Test-only: the leftover scan of QUALITY §3.1 for tests/e2e/org/lifecycle.spec.ts. Run with
 * `wp eval-file <this file>`, with the plugin inactive or uninstalled: it uses no plugin code.
 *
 * Prints a JSON list of what still carries our prefix, each as `<where>:<name>`: options and network
 * options, user and post meta keys, cron hooks on any site, Action Scheduler groups, tables, and an
 * uploads folder.
 *
 * @package Performant\AbTesting
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.NamingConventions.PrefixAllGlobals -- a test-only scan.

global $wpdb;
$perfab_like  = '%' . $wpdb->esc_like( 'perfab' ) . '%';
$perfab_found = array();
$perfab_scan  = static function ( string $where, string $sql ) use ( $wpdb, &$perfab_found ) {
	foreach ( (array) $wpdb->get_col( $sql ) as $name ) {
		$perfab_found[] = $where . ':' . $name;
	}
};

$perfab_sites = is_multisite() ? get_sites(
	array(
		'fields' => 'ids',
		'number' => 0,
	)
) : array( get_current_blog_id() );
foreach ( $perfab_sites as $perfab_site ) {
	if ( is_multisite() ) {
		switch_to_blog( (int) $perfab_site );
	}
	$perfab_scan( 'option', $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $perfab_like ) );
	$perfab_scan( 'postmeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $perfab_like ) );
	wp_cache_delete( 'cron', 'options' );
	foreach ( (array) _get_cron_array() as $perfab_hooks ) {
		foreach ( array_keys( (array) $perfab_hooks ) as $perfab_hook ) {
			if ( false !== strpos( (string) $perfab_hook, 'perfab' ) ) {
				$perfab_found[] = 'cron:' . $perfab_hook;
			}
		}
	}
	// Tables named with this site's prefix: the database also holds other installs' (Plugin Check's `wp_pc_`).
	$perfab_scan( 'table', $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'perfab' ) . '%' ) );
	$perfab_groups = $wpdb->prefix . 'actionscheduler_groups';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $perfab_groups ) ) ) ) {
		$perfab_scan( 'actionscheduler_group', $wpdb->prepare( "SELECT slug FROM {$perfab_groups} WHERE slug LIKE %s", $perfab_like ) );
	}
	if ( is_multisite() ) {
		restore_current_blog();
	}
}
if ( is_multisite() ) {
	$perfab_scan( 'sitemeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s", $perfab_like ) );
}
$perfab_scan( 'usermeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $perfab_like ) );
foreach ( (array) glob( wp_upload_dir( null, false )['basedir'] . '/*perfab*' ) as $perfab_path ) {
	$perfab_found[] = 'uploads:' . basename( (string) $perfab_path );
}

$perfab_found = array_values( array_unique( $perfab_found ) );
sort( $perfab_found );
echo wp_json_encode( $perfab_found );
