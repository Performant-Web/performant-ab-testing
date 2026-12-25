<?php
/**
 * The A/B Test block: registration and render (SPEC F2).
 *
 * @package Performant\AbTesting
 */

namespace Performant\AbTesting\Front;

use WP_HTML_Tag_Processor;

/**
 * On the tested page both versions are printed, marked with the test's classes. Anywhere else only
 * the shown version is printed. Runs no query.
 */
final class Block {

	/**
	 * Hook the registration.
	 */
	public static function register(): void {
		add_action( 'init', array( self::class, 'register_blocks' ) );
	}

	/**
	 * Register both block types.
	 */
	public static function register_blocks(): void {
		wp_register_script(
			'perfab-block',
			plugins_url( 'assets/block.min.js', PERFAB_FILE ), // @phpstan-ignore argument.type
			array( 'wp-blocks', 'wp-block-editor', 'wp-components', 'wp-element', 'wp-i18n', 'wp-api-fetch', 'wp-data' ),
			PERFAB_VERSION,
			true
		);
		wp_set_script_translations( 'perfab-block', 'performant-ab-testing' );
		register_block_type(
			PERFAB_DIR . '/assets/blocks/ab-test',
			array( 'render_callback' => array( self::class, 'render' ) )
		);
		register_block_type( PERFAB_DIR . '/assets/blocks/ab-version' );
	}

	/**
	 * Render the A/B Test block from its saved markup.
	 *
	 * @param array<string,mixed> $attributes Block attributes.
	 * @param string              $content    The saved inner markup.
	 */
	public static function render( array $attributes, string $content ): string {
		$test  = (int) ( $attributes['test'] ?? 0 );
		$entry = self::entry( $test );
		if ( null !== $entry && self::at_home( $entry['post'] ) ) {
			return self::mark( $content, $test );
		}
		$shown = null !== $entry && 'r' !== $entry['status'] ? $entry['shown'] : 'a';
		return self::only( $content, $shown );
	}

	/**
	 * The map entry of a test, read from the options WordPress has already loaded.
	 *
	 * @param int $test Test id.
	 * @return array{post: int, status: string, shown: string}|null
	 */
	private static function entry( int $test ): ?array {
		$alloptions = wp_load_alloptions();
		$map        = (string) ( $alloptions['perfab_pages'] ?? '' );
		if ( $test <= 0 || '' === $map ) {
			return null;
		}
		foreach ( explode( ',', $map ) as $item ) {
			if ( 1 === preg_match( '/^(\d+):(\d+):([a-z])([ab])$/', $item, $m ) && (int) $m[2] === $test ) {
				return array(
					'post'   => (int) $m[1],
					'status' => $m[3],
					'shown'  => $m[4],
				);
			}
		}
		return null;
	}

	/**
	 * Whether this is the singular view of the test's page and the page may be changed.
	 *
	 * @param int $post_id The test's page.
	 */
	private static function at_home( int $post_id ): bool {
		return is_singular()
			&& (int) get_queried_object_id() === $post_id
			&& apply_filters( 'perfab_print', true, $post_id );
	}

	/**
	 * Add the test's classes to the version wrappers and show both.
	 *
	 * @param string $content Saved markup.
	 * @param int    $test    Test id.
	 */
	private static function mark( string $content, int $test ): string {
		$tags = new WP_HTML_Tag_Processor( $content );
		while ( $tags->next_tag( 'div' ) ) {
			$version = $tags->get_attribute( 'data-perfab-version' );
			if ( 'a' === $version || 'b' === $version ) {
				$tags->add_class( "perfab-{$test}-{$version}" );
				$tags->remove_attribute( 'hidden' );
			}
		}
		return $tags->get_updated_html();
	}

	/**
	 * Only one version's wrapper, shown.
	 *
	 * @param string $content Saved markup.
	 * @param string $shown   'a' or 'b'.
	 */
	private static function only( string $content, string $shown ): string {
		$preg = preg_match_all( '#<(/?)div\b[^>]*>#i', $content, $found, PREG_OFFSET_CAPTURE | PREG_SET_ORDER );
		if ( ! $preg ) {
			return $content;
		}
		$depth = 0;
		$start = null;
		foreach ( $found as $tag ) {
			$closing = '/' === $tag[1][0];
			if ( ! $closing ) {
				++$depth;
				if ( 2 === $depth && 1 === preg_match( '/data-perfab-version=["\']' . $shown . '["\']/', $tag[0][0] ) ) {
					$start = $tag[0][1];
				}
				continue;
			}
			if ( 2 === $depth && null !== $start ) {
				$end  = $tag[0][1] + strlen( $tag[0][0] );
				$html = new WP_HTML_Tag_Processor( substr( $content, $start, $end - $start ) );
				if ( $html->next_tag( 'div' ) ) {
					$html->remove_attribute( 'hidden' );
				}
				return $html->get_updated_html();
			}
			--$depth;
		}
		return $content;
	}
}
