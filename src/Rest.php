<?php
/**
 * The admin REST routes (SPEC §9, CORE C4).
 *
 * @package Performant\AbTesting
 */

namespace Performant\AbTesting;

use Performant\AbTesting\Core\Events;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Routes under performant-ab/v1. Every route is registered through route(), which makes the
 * capability check mandatory. Core's REST cookie nonce (X-WP-Nonce) is the nonce: without a valid
 * one a cookie request counts as logged out, and gets 401.
 */
final class Rest {

	public const NAMESPACE = 'performant-ab/v1';

	/**
	 * Hook the route registration.
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	/**
	 * Register the routes.
	 */
	public static function routes(): void {
		self::route( '/tests', WP_REST_Server::CREATABLE, array( self::class, 'create' ), self::fields() );
		self::route(
			'/tests',
			WP_REST_Server::READABLE,
			array( self::class, 'for_post' ),
			array(
				'post' => array(
					'type'     => 'integer',
					'required' => true,
				),
			),
			array( self::class, 'can_edit_post' )
		);
		self::route(
			'/tests/(?P<id>\d+)',
			WP_REST_Server::EDITABLE,
			array( self::class, 'update' ),
			self::fields()
		);
		self::route( '/tests/(?P<id>\d+)/start', WP_REST_Server::CREATABLE, array( self::class, 'start' ) );
		self::route( '/tests/(?P<id>\d+)/end', WP_REST_Server::CREATABLE, array( self::class, 'end' ) );
		self::route( '/tests/(?P<id>\d+)', WP_REST_Server::READABLE, array( self::class, 'read' ) );
		self::route( '/tests/(?P<id>\d+)', WP_REST_Server::DELETABLE, array( self::class, 'delete' ) );
		self::route(
			'/tests/(?P<id>\d+)/show',
			WP_REST_Server::CREATABLE,
			array( self::class, 'show' ),
			array(
				'version' => array(
					'type'     => 'string',
					'enum'     => array( 'a', 'b' ),
					'required' => true,
				),
			)
		);
		self::route( '/tests/(?P<id>\d+)/reset', WP_REST_Server::CREATABLE, array( self::class, 'reset' ) );
		self::route( '/tests/(?P<id>\d+)/stale', WP_REST_Server::CREATABLE, array( self::class, 'stale' ) );
		self::route(
			'/settings',
			WP_REST_Server::CREATABLE,
			array( self::class, 'settings' ),
			array(
				'keep_data' => array(
					'type'     => 'boolean',
					'required' => true,
				),
			)
		);
	}

	/**
	 * Register one admin route. The permission check is not optional.
	 *
	 * @param string              $path     Route path after the namespace.
	 * @param string              $methods  HTTP methods.
	 * @param callable            $callback The handler.
	 * @param array<string,mixed> $args     Argument schema.
	 * @param callable|null       $check    The permission check; can_manage() when null.
	 */
	private static function route( string $path, string $methods, callable $callback, array $args = array(), ?callable $check = null ): void {
		register_rest_route(
			self::NAMESPACE,
			'/' . ltrim( $path, '/' ),
			array(
				'methods'             => $methods,
				'callback'            => $callback,
				'permission_callback' => $check ?? array( self::class, 'can_manage' ),
				'args'                => $args,
			)
		);
	}

	/**
	 * The capability check shared by every admin route.
	 *
	 * @return true|WP_Error
	 */
	public static function can_manage(): bool|WP_Error {
		/**
		 * The capability needed to manage tests.
		 *
		 * @param string $capability Defaults to manage_options.
		 */
		$capability = (string) apply_filters( 'perfab_capability', 'manage_options' );
		if ( current_user_can( $capability ) ) {
			return true;
		}
		return new WP_Error(
			'rest_forbidden',
			__( 'You are not allowed to do that.', 'performant-ab-testing' ),
			array( 'status' => is_user_logged_in() ? 403 : 401 )
		);
	}

	/**
	 * The check of GET /tests?post=<id>: whoever may edit that post, not only managers.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return true|WP_Error
	 */
	public static function can_edit_post( WP_REST_Request $request ): bool|WP_Error {
		if ( current_user_can( 'edit_post', (int) $request['post'] ) ) {
			return true;
		}
		return new WP_Error(
			'rest_forbidden',
			__( 'You are not allowed to do that.', 'performant-ab-testing' ),
			array( 'status' => rest_authorization_required_code() )
		);
	}

	/**
	 * GET /tests?post=<id>: id, name and status of that page's tests.
	 *
	 * @param WP_REST_Request $request The request.
	 */
	public static function for_post( WP_REST_Request $request ): WP_REST_Response {
		$out = array();
		foreach ( Tests::for_post( (int) $request['post'] ) as $test ) {
			$out[] = array(
				'id'     => (int) $test['id'],
				'name'   => (string) $test['name'],
				'status' => (string) $test['status'],
			);
		}
		return new WP_REST_Response( $out, 200 );
	}

	/**
	 * The body fields of a test. Not marked required: Tests::validate() reports every missing
	 * field at once, with F1's text.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private static function fields(): array {
		$args = array();
		foreach ( array( 'name', 'page', 'goal', 'goal_target', 'rate', 'lift', 'split' ) as $field ) {
			$args[ $field ] = array(
				'type'     => 'string',
				'required' => false,
			);
		}
		return $args;
	}

	/**
	 * POST /tests.
	 *
	 * @param WP_REST_Request $request The request.
	 */
	public static function create( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$id = Tests::create( self::input( $request ) );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$test = (array) Tests::get( $id );
		self::purge( $id, (int) $test['post_id'] );
		return new WP_REST_Response( self::present( $test ), 201 );
	}

	/**
	 * PUT /tests/<id>.
	 *
	 * @param WP_REST_Request $request The request.
	 */
	public static function update( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$id     = (int) $request['id'];
		$before = Tests::get( $id );
		$result = Tests::update( $id, self::input( $request ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$test = (array) Tests::get( $id );
		$old  = $before ? (int) $before['post_id'] : 0;
		if ( $old && $old !== (int) $test['post_id'] ) {
			self::purge( $id, $old );
			self::purge( $id, (int) $test['post_id'] );
		}
		return new WP_REST_Response( self::present( $test ), 200 );
	}

	/**
	 * POST /tests/<id>/start.
	 *
	 * @param WP_REST_Request $request The request.
	 */
	public static function start( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return self::transition( (int) $request['id'], array( Transitions::class, 'start' ) );
	}

	/**
	 * POST /tests/<id>/end.
	 *
	 * @param WP_REST_Request $request The request.
	 */
	public static function end( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return self::transition( (int) $request['id'], array( Transitions::class, 'end' ) );
	}

	/**
	 * Run a transition (which clears the page and logs it) and answer with the test as it is now.
	 *
	 * @param int      $id         The test.
	 * @param callable $transition Transitions::start or ::end.
	 */
	private static function transition( int $id, callable $transition ): WP_REST_Response|WP_Error {
		$result = $transition( $id );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return self::current( $id );
	}

	/**
	 * GET /tests/<id>: the test, its seven counts, and the result text of a finished test (F6).
	 * No rate or comparison is added here; only Verdict's text for a verdict carries rates.
	 *
	 * @param WP_REST_Request $request The request.
	 */
	public static function read( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$test = Tests::get( (int) $request['id'] );
		if ( ! $test ) {
			return self::not_found();
		}
		$counts = Counts::for_test( (int) $test['id'] );
		if ( is_wp_error( $counts ) ) {
			return new WP_Error( 'perfab_db_error', __( 'The counts could not be read.', 'performant-ab-testing' ), array( 'status' => 500 ) );
		}
		$finished = in_array( $test['status'], array( 'complete', 'stopped', 'expired' ), true );
		$text     = $finished ? Verdict::text( (string) $test['result'], (string) $test['status'], (int) $test['planned'], (int) $test['lift'], $counts['view_a'], $counts['conv_a'], $counts['view_b'], $counts['conv_b'], (int) $test['split'] ) : null;
		return new WP_REST_Response( self::present( $test ) + array( 'counts' => $counts ) + array( 'result_text' => $text ), 200 );
	}

	/**
	 * POST /tests/<id>/show.
	 *
	 * @param WP_REST_Request $request The request.
	 */
	public static function show( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$id = (int) $request['id'];
		return self::answer( Transitions::show( $id, (string) $request['version'] ), $id );
	}

	/**
	 * POST /tests/<id>/reset.
	 *
	 * @param WP_REST_Request $request The request.
	 */
	public static function reset( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$id = (int) $request['id'];
		return self::answer( Transitions::reset( $id ), $id );
	}

	/**
	 * DELETE /tests/<id>.
	 *
	 * @param WP_REST_Request $request The request.
	 */
	public static function delete( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$id     = (int) $request['id'];
		$result = Transitions::delete( $id );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return new WP_REST_Response(
			array(
				'deleted' => true,
				'id'      => $id,
			),
			200
		);
	}

	/**
	 * POST /tests/<id>/stale: "Check again" (F7). Changes nothing the page prints, so no purge.
	 *
	 * @param WP_REST_Request $request The request.
	 */
	public static function stale( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$id = (int) $request['id'];
		if ( ! Tests::get( $id ) ) {
			return self::not_found();
		}
		if ( ! Counts::clear_stale( $id ) ) {
			return new WP_Error( 'perfab_db_error', __( 'The counts could not be changed.', 'performant-ab-testing' ), array( 'status' => 500 ) );
		}
		return new WP_REST_Response(
			array(
				'id'    => $id,
				'stale' => 0,
			),
			200
		);
	}

	/**
	 * POST /settings: "Keep data when the plugin is deleted" (F8). Not autoloaded (CORE C2).
	 *
	 * @param WP_REST_Request $request The request.
	 */
	public static function settings( WP_REST_Request $request ): WP_REST_Response {
		$keep = (bool) $request['keep_data'];
		update_option( 'perfab_keep_data', $keep ? 1 : 0, false );
		return new WP_REST_Response( array( 'keep_data' => $keep ), 200 );
	}

	/**
	 * The answer of a transition: its error, or the test as it is now.
	 *
	 * @param bool|WP_Error $result What Transitions returned.
	 * @param int           $id     The test.
	 */
	private static function answer( bool|WP_Error $result, int $id ): WP_REST_Response|WP_Error {
		return is_wp_error( $result ) ? $result : self::current( $id );
	}

	/**
	 * The test as it is now, as a 200 answer.
	 *
	 * @param int $id The test.
	 */
	private static function current( int $id ): WP_REST_Response {
		return new WP_REST_Response( self::present( (array) Tests::get( $id ) ), 200 );
	}

	/**
	 * A 404 for no such test.
	 */
	private static function not_found(): WP_Error {
		return new WP_Error( 'perfab_not_found', __( 'There is no such test.', 'performant-ab-testing' ), array( 'status' => 404 ) );
	}

	/**
	 * Clear a page and log it (SPEC F7, F5).
	 *
	 * @param int $test_id The test.
	 * @param int $post_id The page to clear.
	 */
	private static function purge( int $test_id, int $post_id ): void {
		Purge::page( $post_id );
		Events::record(
			'purge',
			array(
				'test'   => $test_id,
				'purged' => $post_id,
			)
		);
	}

	/**
	 * The editor fields from a request.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return array<string,string>
	 */
	private static function input( WP_REST_Request $request ): array {
		$input = array();
		foreach ( array( 'name', 'page', 'goal', 'goal_target', 'rate', 'lift', 'split' ) as $field ) {
			$input[ $field ] = (string) $request->get_param( $field );
		}
		return $input;
	}

	/**
	 * A test row as the JSON answer (SPEC F1). No rate of conversions and no counts.
	 *
	 * @param array<string,mixed> $test A row from Tests::get().
	 * @return array<string,mixed>
	 */
	public static function present( array $test ): array {
		$id      = (int) $test['id'];
		$post_id = (int) $test['post_id'];
		$post    = $post_id ? get_post( $post_id ) : null;
		return array(
			'id'          => $id,
			'name'        => (string) $test['name'],
			'post_id'     => $post_id,
			'page_title'  => $post ? get_the_title( $post ) : '',
			'page_url'    => $post ? (string) get_permalink( $post ) : '',
			'goal'        => (string) $test['goal'],
			'goal_target' => (string) $test['goal_target'],
			'baseline'    => (int) $test['baseline'],
			'lift'        => (int) $test['lift'],
			'planned'     => (int) $test['planned'],
			'split'       => (int) ( $test['split'] ?? 50 ),
			'status'      => (string) $test['status'],
			'shown'       => (string) $test['shown'],
			'result'      => (string) $test['result'],
			'started'     => self::iso( $test['started'] ?? null ),
			'ended'       => self::iso( $test['ended'] ?? null ),
			'classes'     => array(
				"perfab-{$id}-a",
				"perfab-{$id}-b",
				"perfab-goal-{$id}",
			),
		);
	}

	/**
	 * A stored UTC datetime as ISO 8601, or null.
	 *
	 * @param mixed $value The column value.
	 */
	private static function iso( mixed $value ): ?string {
		if ( ! is_string( $value ) || '' === $value || str_starts_with( $value, '0000' ) ) {
			return null;
		}
		return str_replace( ' ', 'T', $value ) . 'Z';
	}
}
