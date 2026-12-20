<?php
/**
 * The public count address: POST /performant-ab/v1/count (SPEC F4, §9, §13).
 *
 * @package Performant\AbTesting
 */

namespace Performant\AbTesting\Count;

use Performant\AbTesting\Counts;
use Performant\AbTesting\Rest;
use WP_REST_Request;
use WP_REST_Response;

/**
 * The one route not registered through Rest::route(): anyone may call it, and it always answers 204.
 * It keeps nothing about the visitor: no cookie is read, and the user agent is only tested.
 */
final class Route {

	private const MAX_BYTES = 200;

	/**
	 * Hook the route registration.
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	/**
	 * Register the route.
	 */
	public static function routes(): void {
		register_rest_route(
			Rest::NAMESPACE,
			'/count',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'handle' ),
				'permission_callback' => array( self::class, 'allow_anonymous' ),
			)
		);
	}

	/**
	 * Anyone may send a count. This is the one declared public write (SPEC §13); every message is
	 * checked in handle() and a bad one changes nothing.
	 */
	public static function allow_anonymous(): bool {
		return true;
	}

	/**
	 * Run F4's four checks and add 1. Always 204 with no body.
	 *
	 * @param WP_REST_Request $request The request.
	 */
	public static function handle( WP_REST_Request $request ): WP_REST_Response {
		$message = self::message( (string) $request->get_body() );
		if ( null !== $message && self::from_a_visitor( $request ) ) {
			$metric = self::metric( $message['t'], $message['e'], $message['v'] );
			if ( null !== $metric ) {
				Counts::add( $message['t'], $metric );
			}
		}
		return new WP_REST_Response( null, 204 );
	}

	/**
	 * Check 1: the shape of the body.
	 *
	 * @param string $body The raw body.
	 * @return array{t:int,e:string,v:string}|null
	 */
	private static function message( string $body ): ?array {
		if ( strlen( $body ) > self::MAX_BYTES ) {
			return null;
		}
		$data = json_decode( $body );
		if ( ! $data instanceof \stdClass || ! isset( $data->t, $data->e ) || ! is_int( $data->t ) || ! is_string( $data->e ) ) {
			return null;
		}
		if ( ! in_array( $data->e, array( 'view', 'conv', 'late', 'missing' ), true ) ) {
			return null;
		}
		$version = $data->v ?? '';
		if ( in_array( $data->e, array( 'view', 'conv' ), true ) && ! in_array( $version, array( 'a', 'b' ), true ) ) {
			return null;
		}
		return array(
			't' => $data->t,
			'e' => $data->e,
			'v' => is_string( $version ) ? $version : '',
		);
	}

	/**
	 * Checks 2 and 3: same-origin when the browser says, and not a robot.
	 *
	 * @param WP_REST_Request $request The request.
	 */
	private static function from_a_visitor( WP_REST_Request $request ): bool {
		$site = $request->get_header( 'sec_fetch_site' );
		if ( null !== $site && 'same-origin' !== $site ) {
			return false;
		}
		$agent = strtolower( (string) $request->get_header( 'user_agent' ) );
		foreach ( array( 'bot', 'crawl', 'spider', 'headless' ) as $word ) {
			if ( str_contains( $agent, $word ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Check 4: the metric this message counts for the test's status in the map, or null for none.
	 * The map is read as F3 does, from the autoloaded option, so the request loads nothing else.
	 *
	 * @param int    $test_id The test id.
	 * @param string $event   view, conv, late or missing.
	 * @param string $version a or b.
	 */
	private static function metric( int $test_id, string $event, string $version ): ?string {
		$map = wp_load_alloptions()['perfab_pages'] ?? '';
		if ( ! is_string( $map ) || '' === $map ) {
			return null;
		}
		foreach ( explode( ',', $map ) as $entry ) {
			if ( 1 !== preg_match( '/^\d+:(\d+):([drcsx])[ab]$/', $entry, $m ) || (int) $m[1] !== $test_id ) {
				continue;
			}
			if ( 'r' === $m[2] ) {
				return in_array( $event, array( 'view', 'conv' ), true ) ? $event . '_' . $version : $event;
			}
			if ( in_array( $m[2], array( 'c', 's', 'x' ), true ) && 'conv' !== $event ) {
				return 'stale';
			}
			return null;
		}
		return null;
	}
}
