<?php
/**
 * A test's page: the address the owner typed, resolved to a published, testable post (SPEC F1).
 *
 * @package Performant\AbTesting
 */

namespace Performant\AbTesting;

use WP_Error;

/**
 * Turns an address into a post id, or the F1 error text. Stores nothing.
 */
final class Pages {

	/**
	 * Resolve the address the owner typed to a post id.
	 *
	 * A path starting with "/" is read relative to the site. Any other value must be an absolute
	 * http:// or https:// address on this site; another site's address is refused as not found,
	 * because it would never print anything here.
	 *
	 * @param string $address The address as typed.
	 * @return int|WP_Error The post id, or the error with the F1 text.
	 */
	public static function resolve( string $address ): int|WP_Error {
		$url = self::absolute_url( trim( $address ) );
		if ( null === $url || ! self::is_this_site( $url ) ) {
			return self::not_found();
		}

		$post_id = self::is_home( $url ) ? self::static_front_page() : url_to_postid( $url );
		// Checked first: url_to_postid() gives 0 for the posts page's own address, which must still be refused as a list.
		if ( self::is_list( $post_id, $url ) ) {
			return new WP_Error(
				'perfab_page_is_list',
				__( "That address shows a list of posts or products, which can't be tested. Choose a single page or post.", 'performant-ab-testing' ),
				array(
					'status' => 400,
					'field'  => 'page',
				)
			);
		}
		if ( $post_id <= 0 || ! self::is_published( $post_id ) ) {
			return self::not_found();
		}

		return $post_id;
	}

	/**
	 * Whether a post is published and its type is viewable on the front end: the rule a test's page must meet.
	 *
	 * @param int $post_id The post id.
	 */
	public static function is_published( int $post_id ): bool {
		$post = get_post( $post_id );
		return null !== $post && 'publish' === $post->post_status && is_post_type_viewable( $post->post_type );
	}

	/**
	 * The status of each post, in one query. A post that does not exist is absent from the result.
	 *
	 * @param int[] $post_ids The post ids.
	 * @return array<int,string>|WP_Error Post id to post_status.
	 */
	public static function statuses( array $post_ids ): array|WP_Error {
		global $wpdb;
		$ids = array_values( array_unique( array_map( 'intval', $post_ids ) ) );
		if ( array() === $ids ) {
			return array();
		}
		$placeholders = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- The IN list is one %d per id, so the values are prepared.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_status FROM {$wpdb->posts} WHERE ID IN ( {$placeholders} )", ...$ids ), ARRAY_A );
		if ( ! is_array( $rows ) || '' !== (string) $wpdb->last_error ) {
			return new WP_Error( 'perfab_db_error', (string) $wpdb->last_error );
		}
		$out = array();
		foreach ( $rows as $row ) {
			$out[ (int) $row['ID'] ] = (string) $row['post_status'];
		}
		return $out;
	}

	/**
	 * Expand a path to a full address on this site; null when the value is neither.
	 *
	 * @param string $address Trimmed address as typed.
	 */
	private static function absolute_url( string $address ): ?string {
		if ( str_starts_with( $address, '//' ) ) {
			return null;
		}
		if ( str_starts_with( $address, '/' ) ) {
			return home_url( $address );
		}
		return preg_match( '#^https?://#i', $address ) === 1 ? $address : null;
	}

	/**
	 * Whether the address is on this site: the host is compared case-insensitively, a leading "www." ignored.
	 *
	 * @param string $url A full address.
	 */
	private static function is_this_site( string $url ): bool {
		$host = self::normal_host( wp_parse_url( $url, PHP_URL_HOST ) );
		$home = self::normal_host( wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
		return '' !== $host && $host === $home;
	}

	/**
	 * Whether the address is the site's home address, with or without a trailing slash.
	 *
	 * @param string $url A full address on this site.
	 */
	private static function is_home( string $url ): bool {
		$path      = wp_parse_url( $url, PHP_URL_PATH );
		$home_path = wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		return rtrim( (string) $path, '/' ) === rtrim( (string) $home_path, '/' );
	}

	/**
	 * The static front page, or 0 when the front shows posts.
	 */
	private static function static_front_page(): int {
		if ( 'page' !== get_option( 'show_on_front' ) ) {
			return 0;
		}
		return (int) get_option( 'page_on_front' );
	}

	/**
	 * Whether the address is the posts page or WooCommerce's shop page: both show a list, never the page itself.
	 * Matched by id, and by path for an address that url_to_postid() does not map to an id.
	 *
	 * @param int    $post_id The post id the address resolved to, 0 when none.
	 * @param string $url     The full address.
	 */
	private static function is_list( int $post_id, string $url ): bool {
		$path = rtrim( (string) wp_parse_url( $url, PHP_URL_PATH ), '/' );
		foreach ( self::list_page_ids() as $list_id ) {
			$list_path = rtrim( (string) wp_parse_url( (string) get_permalink( $list_id ), PHP_URL_PATH ), '/' );
			if ( $list_id === $post_id || ( '' !== $list_path && $list_path === $path ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The ids of the posts page and, when WooCommerce is active, its shop page. Ids of 0 (not set) are left out.
	 *
	 * @return int[]
	 */
	private static function list_page_ids(): array {
		$ids = array( (int) get_option( 'page_for_posts' ) );
		if ( function_exists( 'wc_get_page_id' ) ) {
			$ids[] = (int) wc_get_page_id( 'shop' );
		}
		return array_values( array_filter( $ids, static fn( int $id ): bool => $id > 0 ) );
	}

	/**
	 * Lower-case host without a leading "www.".
	 *
	 * @param string|false|null $host The host from wp_parse_url().
	 */
	private static function normal_host( $host ): string {
		return (string) preg_replace( '/^www\./', '', strtolower( (string) $host ) );
	}

	/**
	 * The F1 error for an address that is not a published, testable page.
	 */
	private static function not_found(): WP_Error {
		return new WP_Error(
			'perfab_page_not_found',
			__( 'No published page or post was found at that address.', 'performant-ab-testing' ),
			array(
				'status' => 400,
				'field'  => 'page',
			)
		);
	}
}
