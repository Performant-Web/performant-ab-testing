<?php
/**
 * Covers Pages::resolve() and Pages::is_published() (SPEC F1, the page address rows).
 *
 * @package Performant\AbTesting
 */

namespace Performant\AbTesting\Tests;

use Performant\AbTesting\Pages;
use WP_Error;
use WP_UnitTestCase;

/**
 * Address to a published, testable post.
 */
class PagesTest extends WP_UnitTestCase {

	private const NOT_FOUND = 'No published page or post was found at that address.';
	private const IS_LIST   = "That address shows a list of posts or products, which can't be tested. Choose a single page or post.";

	public function set_up() {
		parent::set_up();
		$this->set_permalink_structure( '/%postname%/' );
	}

	private function published_page( string $title = 'Landing' ): int {
		return self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => $title,
			)
		);
	}

	private function assert_error( string $code, string $text, $result ): void {
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( $code, $result->get_error_code() );
		$this->assertSame( $text, $result->get_error_message() );
		$this->assertSame( 'page', ( $result->get_error_data() ?? array() )['field'] );
	}

	public function test_full_address_of_a_published_page_resolves_to_its_id() {
		$id = $this->published_page();
		$this->assertSame( $id, Pages::resolve( get_permalink( $id ) ) );
	}

	public function test_path_starting_with_a_slash_resolves_to_the_page() {
		$id   = $this->published_page( 'Pricing' );
		$path = wp_parse_url( get_permalink( $id ), PHP_URL_PATH );
		$this->assertSame( $id, Pages::resolve( '  ' . $path . '  ' ) );
	}

	public function test_draft_post_address_is_not_found() {
		$draft = self::factory()->post->create( array( 'post_status' => 'draft' ) );
		$this->assert_error( 'perfab_page_not_found', self::NOT_FOUND, Pages::resolve( get_permalink( $draft ) ) );
	}

	public function test_address_on_another_site_is_not_found() {
		$this->assert_error( 'perfab_page_not_found', self::NOT_FOUND, Pages::resolve( 'https://other-site.test/landing/' ) );
	}

	public function test_address_that_is_not_http_or_a_path_is_not_found() {
		$this->assert_error( 'perfab_page_not_found', self::NOT_FOUND, Pages::resolve( 'landing' ) );
	}

	public function test_home_address_resolves_to_the_static_front_page() {
		$front = $this->published_page( 'Front' );
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $front );

		$this->assertSame( $front, Pages::resolve( home_url( '/' ) ) );
		$this->assertSame( $front, Pages::resolve( untrailingslashit( home_url( '/' ) ) ) );
		$this->assertSame( $front, Pages::resolve( '/' ) );
	}

	public function test_home_address_without_a_static_front_page_is_not_found() {
		update_option( 'show_on_front', 'posts' );
		$this->assert_error( 'perfab_page_not_found', self::NOT_FOUND, Pages::resolve( home_url( '/' ) ) );
	}

	public function test_the_posts_page_is_refused_as_a_list() {
		$posts_page = $this->published_page( 'News' );
		update_option( 'show_on_front', 'page' );
		update_option( 'page_for_posts', $posts_page );

		$this->assert_error( 'perfab_page_is_list', self::IS_LIST, Pages::resolve( get_permalink( $posts_page ) ) );
	}

	public function test_woocommerce_shop_page_is_refused_as_a_list() {
		if ( ! function_exists( 'wc_get_page_id' ) ) {
			$this->markTestSkipped( 'WooCommerce is not loaded on this run; the shop-page rule did not run.' );
		}
		$shop = $this->published_page( 'Shop' );
		update_option( 'woocommerce_shop_page_id', $shop );

		$this->assert_error( 'perfab_page_is_list', self::IS_LIST, Pages::resolve( get_permalink( $shop ) ) );
	}

	public function test_post_of_a_non_viewable_type_is_not_found() {
		register_post_type(
			'perfab_hidden',
			array(
				'public'             => false,
				'publicly_queryable' => false,
			)
		);
		$hidden = self::factory()->post->create(
			array(
				'post_type'   => 'perfab_hidden',
				'post_status' => 'publish',
			)
		);

		$address = add_query_arg( 'p', $hidden, home_url( '/' ) );
		$this->assert_error( 'perfab_page_not_found', self::NOT_FOUND, Pages::resolve( $address ) );
		$this->assertFalse( Pages::is_published( $hidden ) );

		unregister_post_type( 'perfab_hidden' );
	}

	public function test_is_published_is_true_for_a_published_page_and_false_after_trash() {
		$id = $this->published_page();
		$this->assertTrue( Pages::is_published( $id ) );

		wp_trash_post( $id );
		$this->assertFalse( Pages::is_published( $id ) );
	}
}
