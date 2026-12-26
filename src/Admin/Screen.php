<?php
/**
 * The admin screen: Tools → A/B Tests (SPEC F8, F1, §9).
 *
 * @package Performant\AbTesting
 */

namespace Performant\AbTesting\Admin;

use Performant\AbTesting\Counts;
use Performant\AbTesting\Jobs;
use Performant\AbTesting\Lifecycle;
use Performant\AbTesting\Status;
use Performant\AbTesting\Tests;
use Performant\AbTesting\Verdict;

/**
 * Renders the list of tests on the server. This file holds the shell and the list; the form is the next component part.
 */
final class Screen {

	public const SLUG = 'performant-ab-testing';

	private const PER_PAGE = 20;

	/**
	 * Add the one menu entry.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
	}

	/**
	 * Load admin.js on our screen only.
	 *
	 * @param string $hook The admin page's hook suffix.
	 */
	public static function enqueue( string $hook ): void {
		if ( 'tools_page_' . self::SLUG !== $hook ) {
			return;
		}
		wp_enqueue_script( 'perfab-admin', plugins_url( 'assets/admin.js', PERFAB_FILE ), array(), PERFAB_VERSION, true );
		wp_add_inline_script(
			'perfab-admin',
			'window.perfabAdmin = ' . wp_json_encode(
				array(
					'root'          => rest_url( 'performant-ab/v1/' ),
					'nonce'         => wp_create_nonce( 'wp_rest' ),
					'editUrl'       => self::url( array( 'action' => 'edit' ) ) . '&test=',
					'listUrl'       => self::url(),
					'failed'        => __( 'The test could not be saved. Try again.', 'performant-ab-testing' ),
					'copied'        => __( 'Copied.', 'performant-ab-testing' ),
					'copyManually'  => __( 'Press Ctrl+C (or Cmd+C) to copy.', 'performant-ab-testing' ),
					'saved'         => __( 'Saved.', 'performant-ab-testing' ),
					'confirmDelete' => __( 'Delete this test? If the page still has class-marked versions, both will show. Blocks fall back to version A.', 'performant-ab-testing' ),
				)
			) . ';',
			'before'
		);
	}

	/**
	 * Tools → A/B Tests.
	 */
	public static function add_menu(): void {
		/** This filter is documented in src/Rest.php. */
		$capability = (string) apply_filters( 'perfab_capability', 'manage_options' );
		add_management_page(
			__( 'A/B Tests', 'performant-ab-testing' ),
			__( 'A/B Tests', 'performant-ab-testing' ),
			$capability,
			self::SLUG,
			array( self::class, 'render' )
		);
	}

	/**
	 * The status slugs and their labels (SPEC §8).
	 *
	 * @return array<string,string>
	 */
	public static function statuses(): array {
		return array(
			'draft'    => __( 'Draft', 'performant-ab-testing' ),
			'running'  => __( 'Running', 'performant-ab-testing' ),
			'complete' => __( 'Complete', 'performant-ab-testing' ),
			'stopped'  => __( 'Stopped early', 'performant-ab-testing' ),
			'expired'  => __( 'Ran out of time', 'performant-ab-testing' ),
		);
	}

	/**
	 * Print the screen.
	 */
	public static function render(): void {
		Lifecycle::ensure();
		// A busy lock or a database error changes nothing here: the list shows the table as it is.
		Jobs::check();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Choosing a view; nothing is changed.
		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
		if ( 'new' === $action ) {
			Editor::new_view();
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Choosing a test to show; nothing is changed.
		$test = isset( $_GET['test'] ) ? absint( wp_unslash( $_GET['test'] ) ) : 0;
		if ( 'edit' === $action ) {
			Editor::edit_view( $test );
			return;
		}
		if ( 'view' === $action ) {
			Report::view( $test );
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Reading a filter and a page number; nothing is changed.
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		$paged  = isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1;
		// phpcs:enable
		if ( ! isset( self::statuses()[ $status ] ) ) {
			$status = '';
		}
		$all       = Tests::list( '', 1, Tests::max() );
		$by_status = array_count_values( array_map( 'strval', array_column( $all, 'status' ) ) );
		$total     = count( $all );
		$shown     = '' === $status ? $total : ( $by_status[ $status ] ?? 0 );
		// A page past the last one shows the last page, so the list is never empty while tests match.
		$paged = min( $paged, max( 1, (int) ceil( $shown / self::PER_PAGE ) ) );

		echo '<div class="wrap perfab"><h1 class="wp-heading-inline">' . esc_html__( 'A/B Tests', 'performant-ab-testing' ) . '</h1> ';
		if ( $total >= Tests::max() ) {
			echo '<span class="perfab-cap">' . esc_html(
				/* translators: %d: the most tests allowed. */
				sprintf( __( '%d tests is the limit. Delete a test you no longer need.', 'performant-ab-testing' ), Tests::max() )
			) . '</span>';
		} else {
			echo '<a href="' . esc_url( self::url( array( 'action' => 'new' ) ) ) . '" class="page-title-action">' . esc_html__( 'Add test', 'performant-ab-testing' ) . '</a>';
		}
		echo '<hr class="wp-header-end">';
		$counts = array();
		$header = self::status_header( $all, $counts );
		self::started_notice();

		if ( 0 === $total ) {
			echo '<p>' . esc_html__( 'No tests yet. Add a test, then mark the two versions on its page.', 'performant-ab-testing' ) . '</p>';
			self::keep_data();
			self::diagnostics( $all, $counts, $header );
			echo '</div>';
			return;
		}
		self::filter( $by_status, $total, $status );
		if ( 0 === $shown ) {
			echo '<p>' . esc_html__( 'No tests with this status.', 'performant-ab-testing' ) . '</p>';
		} else {
			// The unfiltered page is a slice of the list already read: one query less (SPEC §10's budget).
			$page = '' === $status ? array_slice( $all, ( $paged - 1 ) * self::PER_PAGE, self::PER_PAGE ) : Tests::list( $status, $paged, self::PER_PAGE );
			self::table( $page );
			self::pagination( $shown, $paged, $status );
		}
		echo '<p class="description">' . esc_html__( 'Before you deactivate or delete this plugin, remove class-marked versions from your pages: without the plugin both show. Blocks fall back to version A.', 'performant-ab-testing' ) . '</p>';
		self::keep_data();
		self::diagnostics( $all, $counts, $header );
		echo '</div>';
	}

	/**
	 * The "Copy diagnostics" block at the foot of the list (F8, C8): a readonly textarea, so it works without JavaScript.
	 *
	 * @param array<int,array<string,mixed>> $all    All tests.
	 * @param array<int,array<string,int>>   $counts Their counts.
	 * @param array<string,mixed>            $header The status header.
	 */
	private static function diagnostics( array $all, array $counts, array $header ): void {
		$text = Status::diagnostics( $all, $counts, $header );
		echo '<h2>' . esc_html__( 'Copy diagnostics', 'performant-ab-testing' ) . '</h2>';
		echo '<p><label for="perfab-diagnostics">' . esc_html__( 'Paste this into your support request.', 'performant-ab-testing' ) . '</label></p>';
		echo '<p><textarea id="perfab-diagnostics" class="large-text code" rows="12" readonly>' . esc_textarea( $text ) . '</textarea></p>';
		echo '<p><button type="button" class="button" id="perfab-copy-diagnostics">' . esc_html__( 'Copy diagnostics', 'performant-ab-testing' ) . '</button> <span id="perfab-copy-status" role="status"></span></p>';
	}

	/**
	 * The foot of the list view: "Keep data when the plugin is deleted" (F8).
	 */
	private static function keep_data(): void {
		echo '<p><label><input type="checkbox" id="perfab-keep-data"' . checked( (bool) get_option( 'perfab_keep_data' ), true, false ) . '> ' . esc_html__( 'Keep data when the plugin is deleted', 'performant-ab-testing' ) . '</label></p>';
	}

	/**
	 * The screen's address.
	 *
	 * @param array<string,string|int> $args Query arguments to add.
	 */
	public static function url( array $args = array() ): string {
		return add_query_arg( array_merge( array( 'page' => self::SLUG ), $args ), admin_url( 'tools.php' ) );
	}

	/**
	 * The status links: All, then each status with its count.
	 *
	 * @param array<string,int> $by_status Counts by status.
	 * @param int               $total     All tests.
	 * @param string            $current   The current status slug, or ''.
	 */
	private static function filter( array $by_status, int $total, string $current ): void {
		$links   = array();
		$links[] = self::filter_link( __( 'All', 'performant-ab-testing' ), $total, '', $current );
		foreach ( self::statuses() as $slug => $label ) {
			$links[] = self::filter_link( $label, $by_status[ $slug ] ?? 0, $slug, $current );
		}
		echo '<ul class="subsubsub"><li>' . implode( ' | </li><li>', $links ) . '</li></ul><br class="clear">'; // phpcs:ignore WordPress.Security.EscapeOutput -- Each link is escaped where it is built.
	}

	/**
	 * One status link.
	 *
	 * @param string $label   The label.
	 * @param int    $count   The count.
	 * @param string $slug    The status slug, or '' for All.
	 * @param string $current The current slug.
	 */
	private static function filter_link( string $label, int $count, string $slug, string $current ): string {
		$args = '' === $slug ? array() : array( 'status' => $slug );
		$aria = $slug === $current ? ' class="current" aria-current="page"' : '';
		return '<a href="' . esc_url( self::url( $args ) ) . '"' . $aria . '>' . esc_html( $label ) . ' <span class="count">(' . esc_html( number_format_i18n( $count ) ) . ')</span></a>';
	}

	/**
	 * The table of one page of tests.
	 *
	 * @param array<int,array<string,mixed>> $tests The rows.
	 */
	private static function table( array $tests ): void {
		$ids    = array_map( 'intval', array_column( $tests, 'id' ) );
		$counts = Counts::for_tests( $ids );
		_prime_post_caches( array_map( 'intval', array_column( $tests, 'post_id' ) ), false, false );

		echo '<table class="wp-list-table widefat fixed striped"><thead><tr>';
		foreach ( array( __( 'Name', 'performant-ab-testing' ), __( 'Page', 'performant-ab-testing' ), __( 'Status', 'performant-ab-testing' ), __( 'Progress', 'performant-ab-testing' ), __( 'Result', 'performant-ab-testing' ) ) as $heading ) {
			echo '<th scope="col">' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $tests as $test ) {
			self::row( $test, is_wp_error( $counts ) ? null : $counts[ (int) $test['id'] ] );
		}
		echo '</tbody></table>';
		if ( is_wp_error( $counts ) ) {
			echo '<p>' . esc_html__( 'Counts could not be read.', 'performant-ab-testing' ) . '</p>';
		}
	}

	/**
	 * One row.
	 *
	 * @param array<string,mixed>    $test   The test.
	 * @param array<string,int>|null $counts Its counts, or null when they could not be read.
	 */
	private static function row( array $test, ?array $counts ): void {
		$id       = (int) $test['id'];
		$post     = get_post( (int) $test['post_id'] );
		$statuses = self::statuses();
		echo '<tr><td><strong>' . esc_html( (string) $test['name'] ) . '</strong>';
		self::actions( $test, $post );
		echo '</td><td>';
		if ( $post ) {
			echo '<a href="' . esc_url( (string) get_permalink( $post ) ) . '">' . esc_html( get_the_title( $post ) ) . '</a>';
		} else {
			echo esc_html__( 'Page not found', 'performant-ab-testing' );
		}
		echo '</td><td>' . esc_html( $statuses[ $test['status'] ] ?? (string) $test['status'] ) . '</td><td>';
		echo esc_html( self::progress( $test, $counts ) ) . '</td><td>' . esc_html( self::result( $test, $counts ) ) . '</td></tr>';
	}

	/**
	 * A row's actions: a draft has Edit, the previews and Start; a running test View, the previews and End; any other View.
	 *
	 * @param array<string,mixed> $test The test.
	 * @param \WP_Post|null       $post Its page.
	 */
	private static function actions( array $test, ?\WP_Post $post ): void {
		$id      = (int) $test['id'];
		$actions = array();
		if ( 'draft' !== $test['status'] ) {
			$view = self::url(
				array(
					'action' => 'view',
					'test'   => $id,
				)
			);

			$actions['view'] = '<a href="' . esc_url( $view ) . '">' . esc_html__( 'View', 'performant-ab-testing' ) . '</a>';
		}
		if ( 'draft' === $test['status'] && $post ) {
			$edit = self::url(
				array(
					'action' => 'edit',
					'test'   => $id,
				)
			);

			$actions['edit'] = '<a href="' . esc_url( $edit ) . '">' . esc_html__( 'Edit', 'performant-ab-testing' ) . '</a>';
		}
		if ( $post && in_array( $test['status'], array( 'draft', 'running' ), true ) ) {
			$link = (string) get_permalink( $post );

			$actions['preview-a'] = '<a href="' . esc_url( add_query_arg( 'perfab_preview', $id . '.a', $link ) ) . '">' . esc_html__( 'Preview A', 'performant-ab-testing' ) . '</a>';
			$actions['preview-b'] = '<a href="' . esc_url( add_query_arg( 'perfab_preview', $id . '.b', $link ) ) . '">' . esc_html__( 'Preview B', 'performant-ab-testing' ) . '</a>';
		}
		if ( 'draft' === $test['status'] && $post ) {
			$actions['start'] = self::button( 'start', $id, __( 'Start', 'performant-ab-testing' ) );
		} elseif ( 'running' === $test['status'] ) {
			$actions['end'] = self::button( 'end', $id, __( 'End', 'performant-ab-testing' ) );
		}
		if ( 'draft' === $test['status'] ) {
			$actions['delete'] = self::button( 'delete', $id, __( 'Delete', 'performant-ab-testing' ), 'button-link button-link-delete' );
		} elseif ( 'running' !== $test['status'] ) {
			$actions['show']   = self::show_button( $test, 'button-link' );
			$actions['reset']  = self::button( 'reset', $id, __( 'Reset', 'performant-ab-testing' ) );
			$actions['delete'] = self::button( 'delete', $id, __( 'Delete', 'performant-ab-testing' ), 'button-link button-link-delete' );
		}
		$out = array();
		foreach ( $actions as $class => $html ) {
			$out[] = '<span class="' . esc_attr( $class ) . '">' . $html . '</span>';
		}
		echo '<div class="row-actions">' . implode( ' | ', $out ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- Each action is escaped where it is built.
	}

	/**
	 * A button that needs JavaScript: a link in a row, a button on a test's page.
	 *
	 * @param string $action  start, end, show, reset or delete.
	 * @param int    $id      The test.
	 * @param string $label   The label.
	 * @param string $classes Its CSS classes.
	 * @param string $version For show: a or b.
	 */
	public static function button( string $action, int $id, string $label, string $classes = 'button-link', string $version = '' ): string {
		$extra = '' === $version ? '' : ' data-perfab-version="' . esc_attr( $version ) . '"';
		return '<button type="button" class="' . esc_attr( $classes ) . '" data-perfab-action="' . esc_attr( $action ) . '" data-perfab-id="' . esc_attr( (string) $id ) . '"' . $extra . '>' . esc_html( $label ) . '</button>';
	}

	/**
	 * The one Show button: for the version that is not shown now, so the other button undoes it (SPEC F6).
	 *
	 * @param array<string,mixed> $test  The test.
	 * @param string              $classes Its CSS classes.
	 */
	public static function show_button( array $test, string $classes ): string {
		$to    = 'b' === $test['shown'] ? 'a' : 'b';
		$label = 'a' === $to ? __( 'Show A to everyone', 'performant-ab-testing' ) : __( 'Show B to everyone', 'performant-ab-testing' );
		return self::button( 'show', (int) $test['id'], $label, $classes, $to );
	}

	/**
	 * After Start (SPEC F5): the text, only for a test that is running now.
	 */
	private static function started_notice(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Showing a notice; nothing is changed.
		$id   = isset( $_GET['perfab_started'] ) ? absint( wp_unslash( $_GET['perfab_started'] ) ) : 0;
		$test = $id ? Tests::get( $id ) : null;
		if ( $test && 'running' === $test['status'] ) {
			echo '<div class="notice notice-success"><p>' . esc_html__( 'Running. Open the page in a private window to see it. The first views appear here within a minute.', 'performant-ab-testing' ) . '</p></div>';
		}
	}

	/**
	 * The status header: one line, in WordPress's own notice classes (SPEC F8).
	 *
	 * @param array<int,array<string,mixed>> $all    All tests.
	 * @param array<int,array<string,int>>   $counts Receives their counts.
	 * @return array<string,mixed> The header.
	 */
	private static function status_header( array $all, array &$counts ): array {
		$header = Status::current( $all, $counts );
		$class  = array(
			'red'   => 'error',
			'amber' => 'warning',
			'green' => 'success',
			'grey'  => 'info',
		)[ $header['colour'] ];
		echo '<div class="notice notice-' . esc_attr( $class ) . ' inline perfab-status perfab-status-' . esc_attr( $header['colour'] ) . '"><p>' . esc_html( $header['text'] );
		if ( array() !== $header['stale_ids'] ) {
			echo ' <button type="button" class="button-link" data-perfab-stale="' . esc_attr( implode( ',', $header['stale_ids'] ) ) . '">' . esc_html__( 'Check again', 'performant-ab-testing' ) . '</button>';
		}
		echo '</p></div>';
		return $header;
	}

	/**
	 * The progress cell: counts only, never a rate.
	 *
	 * @param array<string,mixed>    $test   The test.
	 * @param array<string,int>|null $counts Its counts, or null.
	 */
	private static function progress( array $test, ?array $counts ): string {
		if ( null === $counts ) {
			return __( 'Counts could not be read.', 'performant-ab-testing' );
		}
		if ( 'draft' === $test['status'] ) {
			return '—';
		}
		return sprintf(
			/* translators: 1: views of A, 2: views of B, 3: the planned sample for each. */
			__( 'A %1$s · B %2$s of %3$s', 'performant-ab-testing' ),
			number_format_i18n( $counts['view_a'] ),
			number_format_i18n( $counts['view_b'] ),
			number_format_i18n( (int) $test['planned'] )
		);
	}

	/**
	 * The result cell: the first sentence of a finished test's result; nothing otherwise.
	 *
	 * @param array<string,mixed>    $test   The test.
	 * @param array<string,int>|null $counts Its counts, or null.
	 */
	private static function result( array $test, ?array $counts ): string {
		if ( null === $counts || ! in_array( $test['status'], array( 'complete', 'stopped', 'expired' ), true ) ) {
			return '';
		}
		return Verdict::first_sentence( (string) $test['result'], (string) $test['status'], (int) $test['planned'], (int) $test['lift'], $counts['view_a'], $counts['conv_a'], $counts['view_b'], $counts['conv_b'], (int) $test['split'] );
	}

	/**
	 * Page links.
	 *
	 * @param int    $total   Tests in this filter.
	 * @param int    $current The current page.
	 * @param string $status  The status filter.
	 */
	private static function pagination( int $total, int $current, string $status ): void {
		$pages = (int) ceil( $total / self::PER_PAGE );
		if ( $pages < 2 ) {
			return;
		}
		$links = paginate_links(
			array(
				'base'      => add_query_arg( 'paged', '%#%', self::url( '' === $status ? array() : array( 'status' => $status ) ) ),
				'format'    => '',
				'current'   => $current,
				'total'     => $pages,
				'prev_text' => '‹',
				'next_text' => '›',
			)
		);
		echo '<div class="tablenav bottom"><div class="tablenav-pages">' . wp_kses_post( (string) $links ) . '</div></div>';
	}
}
