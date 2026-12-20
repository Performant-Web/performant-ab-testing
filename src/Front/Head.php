<?php
/**
 * The style tag of a bound page: which version each test hides (SPEC F2 classes, F3).
 *
 * @package Performant\AbTesting
 */

namespace Performant\AbTesting\Front;

/**
 * Prints one style tag on wp_head. Runs no query, sets no header, reads no cookie or user agent.
 */
final class Head {

	/**
	 * Hook the printer on the front end only.
	 */
	public static function register(): void {
		if ( is_admin() || wp_doing_cron() || wp_doing_ajax() || ( defined( 'WP_CLI' ) && WP_CLI ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		add_action( 'wp_head', array( self::class, 'print_style' ), 1 );
	}

	/**
	 * Print the style tag when the request is a singular view of a page that has tests.
	 */
	public static function print_style(): void {
		if ( ! is_singular() ) {
			return;
		}
		$post_id = (int) get_queried_object_id();
		$tests   = self::tests_for( $post_id );
		if ( array() === $tests || ! apply_filters( 'perfab_print', true, $post_id ) ) {
			return;
		}
		$preview = self::preview( $post_id, $tests );
		$rules   = '';
		foreach ( $tests as $id => $test ) {
			$rules .= self::rule( $id, $test['status'], $test['shown'], $preview );
		}
		echo '<style id="perfab-css" data-no-optimize="1">' . $rules . '</style>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from integers and fixed text.
	}

	/**
	 * The tests bound to a post, by test id, read from the map WordPress has already loaded (no query).
	 *
	 * @param int $post_id The queried post.
	 * @return array<int, array{status: string, shown: string}>
	 */
	private static function tests_for( int $post_id ): array {
		$alloptions = wp_load_alloptions();
		$map        = $alloptions['perfab_pages'] ?? '';
		if ( '' === $map || $post_id <= 0 ) {
			return array();
		}
		$tests = array();
		foreach ( explode( ',', (string) $map ) as $entry ) {
			if ( 1 === preg_match( '/^(\d+):(\d+):([a-z])([ab])$/', $entry, $m ) && (int) $m[1] === $post_id ) {
				$tests[ (int) $m[2] ] = array(
					'status' => $m[3],
					'shown'  => $m[4],
				);
			}
		}
		ksort( $tests );
		return $tests;
	}

	/**
	 * The staff preview asked for: test id and version, or null. Anyone who can't edit the page gets null.
	 *
	 * @param int                                              $post_id The queried post.
	 * @param array<int, array{status: string, shown: string}> $tests   The tests bound to it.
	 * @return array{id: int, version: string}|null
	 */
	private static function preview( int $post_id, array $tests ): ?array {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A read-only view choice, checked against the user's capability.
		$value = isset( $_GET['perfab_preview'] ) && is_string( $_GET['perfab_preview'] ) ? sanitize_text_field( wp_unslash( $_GET['perfab_preview'] ) ) : '';
		if ( 1 !== preg_match( '/^(\d+)\.([ab])$/', $value, $m ) || ! isset( $tests[ (int) $m[1] ] ) ) {
			return null;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return null;
		}
		return array(
			'id'      => (int) $m[1],
			'version' => $m[2],
		);
	}

	/**
	 * One test's rule.
	 *
	 * @param int                                  $id      Test id.
	 * @param string                               $status  Status letter.
	 * @param string                               $shown   Shown version letter, for a test that is not running.
	 * @param array{id: int, version: string}|null $preview The staff preview, if any.
	 */
	private static function rule( int $id, string $status, string $shown, ?array $preview ): string {
		$id = absint( $id );
		if ( null !== $preview && $preview['id'] === $id ) {
			return self::hide( $id, 'a' === $preview['version'] ? 'b' : 'a' );
		}
		if ( 'r' === $status ) {
			return "html:not(.perfab-show-{$id}-b) .perfab-{$id}-b,html.perfab-show-{$id}-b .perfab-{$id}-a{display:none!important}";
		}
		return self::hide( $id, 'a' === $shown ? 'b' : 'a' );
	}

	/**
	 * The rule that hides one version.
	 *
	 * @param int    $id      Test id.
	 * @param string $version 'a' or 'b'.
	 */
	private static function hide( int $id, string $version ): string {
		return ".perfab-{$id}-{$version}{display:none!important}";
	}
}
