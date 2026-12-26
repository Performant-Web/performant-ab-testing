<?php
/**
 * Test-only: the server half of the A/B lab (SPEC §12). tests/ never ships (.distignore).
 *
 * tests/e2e/utils/lab.ts copies this file into the tests site's wp-content/mu-plugins and removes it
 * afterwards. It gives a test fixed conditions: a replay cache standing in for a page cache, the "delay"
 * switch, spies on the purge calls, and routes to drive them. Its names use `abtestlab`, never `perfab`,
 * so the org leftover scan and security.spec.ts never see it. All state is in the option abtestlab_state.
 *
 * @package Performant\AbTesting
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals, Universal.Files.SeparateFunctionsFromOO -- a test-only file.

const ABTESTLAB_MAX_SPIES = 200;

/**
 * The lab's state: replay (post id => stored bytes or null), delay, spy_fn, spies.
 *
 * @return array<string,mixed>
 */
function abtestlab_state(): array {
	$state = get_option( 'abtestlab_state', array() );
	return array_merge(
		array(
			'replay' => array(),
			'delay'  => false,
			'spy_fn' => false,
			'spies'  => array(),
		),
		is_array( $state ) ? $state : array()
	);
}

/**
 * Save the lab's state, not autoloaded.
 *
 * @param array<string,mixed> $state The state.
 */
function abtestlab_save( array $state ): void {
	update_option( 'abtestlab_state', $state, false );
}

/**
 * Record one spy call (bounded).
 *
 * @param string $name The hook or function.
 * @param int    $id   The post id.
 */
function abtestlab_spy( string $name, $id ): void {
	$state            = abtestlab_state();
	$state['spies'][] = array(
		'name'    => $name,
		'post_id' => (int) $id,
	);
	$state['spies']   = array_slice( $state['spies'], -ABTESTLAB_MAX_SPIES );
	abtestlab_save( $state );
}

if ( ! empty( abtestlab_state()['spy_fn'] ) && ! function_exists( 'wp_cache_post_change' ) ) {
	/**
	 * Stand-in for WP Super Cache's function: records its calls.
	 *
	 * @param int $post_id The post id.
	 */
	function wp_cache_post_change( $post_id ) {
		abtestlab_spy( 'wp_cache_post_change', $post_id );
	}
}

add_action(
	'clean_post_cache',
	static function ( $post_id ) {
		abtestlab_spy( 'clean_post_cache', $post_id );
	}
);
add_action(
	'litespeed_purge_post',
	static function ( $post_id ) {
		abtestlab_spy( 'litespeed_purge_post', $post_id );
	}
);
add_action(
	'perfab_page_changed',
	static function ( $post_id ) {
		abtestlab_spy( 'perfab_page_changed', $post_id );
		abtestlab_clear_copy( (int) $post_id );
	}
);

/**
 * Forget a page's replayed copy.
 *
 * @param int $post_id The post id.
 */
function abtestlab_clear_copy( int $post_id ): void {
	$state = abtestlab_state();
	if ( array_key_exists( $post_id, $state['replay'] ) ) {
		$state['replay'][ $post_id ] = null;
		abtestlab_save( $state );
	}
}

/**
 * Move the script tag perfab-js from the head to just before </body>.
 *
 * @param string $html The page.
 */
function abtestlab_delay( string $html ): string {
	$end = strpos( $html, '</head>' );
	if ( false === $end ) {
		return $html;
	}
	$head = substr( $html, 0, $end );
	if ( ! preg_match( '#<script id="perfab-js"[^>]*>.*?</script>#s', $head, $match ) ) {
		return $html;
	}
	$html = substr_replace( $html, '', strpos( $html, $match[0] ), strlen( $match[0] ) );
	$pos  = strrpos( $html, '</body>' );
	return false === $pos ? $html : substr_replace( $html, $match[0], $pos, 0 );
}

add_action(
	'template_redirect',
	static function () {
		if ( is_user_logged_in() || 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			return;
		}
		$state = abtestlab_state();
		$id    = is_singular() ? (int) get_queried_object_id() : 0;
		if ( $state['delay'] ) {
			ob_start( 'abtestlab_delay' );
		}
		if ( ! $id || ! array_key_exists( $id, $state['replay'] ) ) {
			return;
		}
		if ( is_string( $state['replay'][ $id ] ) ) {
			header( 'X-Lab-Cache: hit' );
			echo $state['replay'][ $id ]; // phpcs:ignore WordPress.Security.EscapeOutput -- the bytes of an earlier response.
			exit;
		}
		// The first full response: stored after the delay buffer (started above, so inside this one) has run.
		ob_start(
			static function ( string $html ) use ( $id ) {
				if ( 200 === http_response_code() ) {
					$now                     = abtestlab_state();
					$now['replay'][ $id ]    = $html;
					abtestlab_save( $now );
				}
				return $html;
			}
		);
	},
	0
);

/**
 * The count callback's time: the route /performant-ab/v1/count only, from before its callback to after it.
 * It changes nothing in the answer. The last value is kept in the state and read by GET /count-ms.
 */
$GLOBALS['abtestlab_count_start'] = null;
add_filter(
	'rest_request_before_callbacks',
	static function ( $response, $handler, $request ) {
		if ( '/performant-ab/v1/count' === $request->get_route() ) {
			$GLOBALS['abtestlab_count_start'] = hrtime( true );
		}
		return $response;
	},
	10,
	3
);
add_filter(
	'rest_request_after_callbacks',
	static function ( $response, $handler, $request ) {
		if ( null !== $GLOBALS['abtestlab_count_start'] && '/performant-ab/v1/count' === $request->get_route() ) {
			$ms                               = ( hrtime( true ) - $GLOBALS['abtestlab_count_start'] ) / 1e6;
			$GLOBALS['abtestlab_count_start'] = null;
			$state                            = abtestlab_state();
			$state['count_ms']                = $ms;
			abtestlab_save( $state );
		}
		return $response;
	},
	10,
	3
);

add_action(
	'rest_api_init',
	static function () {
		$can = static fn() => current_user_can( 'manage_options' );
		register_rest_route(
			'abtestlab/v1',
			'/state',
			array(
				'methods'             => 'POST',
				'permission_callback' => $can,
				'callback'            => static function ( WP_REST_Request $request ) {
					$state = abtestlab_state();
					if ( null !== $request->get_param( 'replay' ) ) {
						$ids = array_map( 'intval', (array) $request->get_param( 'replay' ) );
						$new = array();
						foreach ( $ids as $id ) {
							$new[ $id ] = null;
						}
						$state['replay'] = $new;
					}
					foreach ( array( 'delay', 'spy_fn' ) as $key ) {
						if ( null !== $request->get_param( $key ) ) {
							$state[ $key ] = rest_sanitize_boolean( $request->get_param( $key ) );
						}
					}
					if ( $request->get_param( 'clear_spies' ) ) {
						$state['spies'] = array();
					}
					abtestlab_save( $state );
					return array( 'ok' => true );
				},
			)
		);
		register_rest_route(
			'abtestlab/v1',
			'/spies',
			array(
				'methods'             => 'GET',
				'permission_callback' => $can,
				'callback'            => static fn() => array( 'calls' => abtestlab_state()['spies'] ),
			)
		);
		register_rest_route(
			'abtestlab/v1',
			'/count-ms',
			array(
				'methods'             => 'GET',
				'permission_callback' => $can,
				'callback'            => static fn() => array( 'ms' => (float) ( abtestlab_state()['count_ms'] ?? -1 ) ),
			)
		);
		register_rest_route(
			'abtestlab/v1',
			'/page-changed',
			array(
				'methods'             => 'POST',
				'permission_callback' => $can,
				'callback'            => static function ( WP_REST_Request $request ) {
					do_action( 'perfab_page_changed', (int) $request->get_param( 'post_id' ) );
					return array( 'ok' => true );
				},
			)
		);
		register_rest_route(
			'abtestlab/v1',
			'/seed-test',
			array(
				'methods'             => 'POST',
				'permission_callback' => $can,
				'callback'            => 'abtestlab_seed_test',
			)
		);
	}
);

/**
 * POST /seed-test: a test through Tests::create(), moved to the asked status through Tests::update_status().
 *
 * @param WP_REST_Request $request The request: post_id, status, name, goal, goal_target, rate, lift.
 */
function abtestlab_seed_test( WP_REST_Request $request ) {
	if ( ! class_exists( '\Performant\AbTesting\Tests' ) ) {
		return new WP_Error( 'abtestlab_inactive', 'The plugin is not active.', array( 'status' => 500 ) );
	}
	$status = (string) ( $request->get_param( 'status' ) ?: 'draft' );
	$goal   = (string) ( $request->get_param( 'goal' ) ?: 'click' );
	$id     = \Performant\AbTesting\Tests::create(
		array(
			'name'        => (string) ( $request->get_param( 'name' ) ?: 'Lab test' ),
			'page'        => (string) get_permalink( (int) $request->get_param( 'post_id' ) ),
			'goal'        => $goal,
			'goal_target' => (string) ( $request->get_param( 'goal_target' ) ?: ( 'link' === $goal ? '/signup/team/' : '' ) ),
			'rate'        => (string) ( $request->get_param( 'rate' ) ?: '5' ),
			'lift'        => (string) ( $request->get_param( 'lift' ) ?: '20' ),
			'split'       => (string) ( $request->get_param( 'split' ) ?: '50' ),
		)
	);
	if ( is_wp_error( $id ) ) {
		return $id;
	}
	if ( 'draft' !== $status ) {
		$now    = gmdate( 'Y-m-d H:i:s' );
		$fields = array( 'started' => $now );
		if ( 'running' !== $status ) {
			$fields['ended'] = $now;
		}
		if ( ! \Performant\AbTesting\Tests::update_status( $id, 'draft', $status, $fields ) ) {
			return new WP_Error( 'abtestlab_status', 'The status was not accepted.', array( 'status' => 400 ) );
		}
	}
	return \Performant\AbTesting\Rest::present( (array) \Performant\AbTesting\Tests::get( $id ) );
}
