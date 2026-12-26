<?php
/**
 * A test's page on the admin screen: its settings, counts, progress, estimate and result (SPEC F6, F8).
 *
 * @package Performant\AbTesting
 */

namespace Performant\AbTesting\Admin;

use Performant\AbTesting\Clock;
use Performant\AbTesting\Counts;
use Performant\AbTesting\Stats;
use Performant\AbTesting\Tests;
use Performant\AbTesting\Verdict;

/**
 * Part of Admin\Screen. Read only: it prints, and changes nothing.
 *
 * Before a result is given it prints no rate, no difference and no percent sign (SPEC F6, Must never 5):
 * only whole counts, the progress and the estimate.
 */
final class Report {

	/**
	 * Print a test's page.
	 *
	 * @param int $id The test id.
	 */
	public static function view( int $id ): void {
		$test = Tests::get( $id );
		echo '<div class="wrap perfab">';
		if ( null === $test ) {
			echo '<h1>' . esc_html__( 'A/B Tests', 'performant-ab-testing' ) . '</h1>';
			echo '<p>' . esc_html__( 'Test not found.', 'performant-ab-testing' ) . '</p>';
			self::back();
			echo '</div>';
			return;
		}
		$statuses = Screen::statuses();
		echo '<h1>' . esc_html( (string) $test['name'] ) . '</h1>';
		self::back();
		echo '<p class="perfab-status">' . esc_html( $statuses[ $test['status'] ] ?? (string) $test['status'] ) . '</p>';
		self::settings( $test );
		if ( 'draft' === $test['status'] ) {
			$edit = Screen::url(
				array(
					'action' => 'edit',
					'test'   => $id,
				)
			);
			echo '<p><a href="' . esc_url( $edit ) . '">' . esc_html__( 'Edit', 'performant-ab-testing' ) . '</a></p></div>';
			return;
		}
		$counts = Counts::for_test( $id );
		if ( is_wp_error( $counts ) ) {
			echo '<p>' . esc_html__( 'Counts could not be read.', 'performant-ab-testing' ) . '</p></div>';
			return;
		}
		self::counts( $test, $counts );
		if ( 'running' === $test['status'] ) {
			self::estimate( $test, $counts );
		} else {
			self::result( $test, $counts );
			self::controls( $test );
		}
		echo '</div>';
	}

	/**
	 * The link back to the list.
	 */
	private static function back(): void {
		echo '<p><a href="' . esc_url( Screen::url() ) . '">' . esc_html__( 'Back to all tests', 'performant-ab-testing' ) . '</a></p>';
	}

	/**
	 * The settings of F1, as a form table. Rates are written without a percent sign; the labels say "in percent".
	 *
	 * @param array<string,mixed> $test The test.
	 */
	private static function settings( array $test ): void {
		$post  = get_post( (int) $test['post_id'] );
		$goals = array(
			'click' => __( 'A click on a link or button in the tested part', 'performant-ab-testing' ),
			'link'  => __( 'A click on a link to an address', 'performant-ab-testing' ),
			'form'  => __( 'A form being sent', 'performant-ab-testing' ),
		);
		$goal  = esc_html( $goals[ $test['goal'] ] ?? (string) $test['goal'] );
		if ( 'link' === $test['goal'] ) {
			$goal .= ': <code>' . esc_html( (string) $test['goal_target'] ) . '</code>';
		} elseif ( 'scroll' === $test['goal'] ) {
			$goal = esc_html( __( 'Scroll depth, in percent of the page', 'performant-ab-testing' ) . ': ' . $test['goal_target'] );
		} elseif ( 'time' === $test['goal'] ) {
			$goal = esc_html( __( 'Seconds the page is in view', 'performant-ab-testing' ) . ': ' . $test['goal_target'] );
		}
		$page = $post
			? '<a href="' . esc_url( (string) get_permalink( $post ) ) . '">' . esc_html( get_the_title( $post ) ) . '</a>'
			: esc_html__( 'Page not found', 'performant-ab-testing' );

		$planned = (int) $test['planned'];
		$split   = (int) ( $test['split'] ?? 50 );
		$sample  = 50 === $split
			? sprintf(
				/* translators: %s: the page views each version needs. */
				_n( 'Each version needs %s page view', 'Each version needs %s page views', $planned, 'performant-ab-testing' ),
				number_format_i18n( $planned )
			)
			: sprintf(
				/* translators: 1: page views A needs, 2: page views B needs. */
				__( 'A needs %1$s page views and B needs %2$s', 'performant-ab-testing' ),
				number_format_i18n( $planned ),
				number_format_i18n( Stats::planned_b( $planned, $split ) )
			);
		$rows = array(
			array( __( 'Page', 'performant-ab-testing' ), $page ),
			array( __( 'Goal', 'performant-ab-testing' ), $goal ),
			array( __( 'Conversion rate now, in percent', 'performant-ab-testing' ), esc_html( self::tenths( (int) $test['baseline'] ) ) ),
			array( __( 'Smallest lift worth finding, in percent', 'performant-ab-testing' ), esc_html( number_format_i18n( (int) $test['lift'] ) ) ),
			array( __( 'Share of page views that see B, in percent', 'performant-ab-testing' ), esc_html( (string) $split ) ),
			array( __( 'Planned sample', 'performant-ab-testing' ), esc_html( $sample ) ),
		);
		echo '<table class="form-table" role="presentation"><tbody>';
		foreach ( $rows as list( $label, $html ) ) {
			echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . $html . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput -- Each value is escaped where it is built.
		}
		echo '</tbody></table>';
	}

	/**
	 * The counts of both versions as whole numbers, then the progress line.
	 *
	 * @param array<string,mixed> $test   The test.
	 * @param array<string,int>   $counts Its counts.
	 */
	private static function counts( array $test, array $counts ): void {
		echo '<table class="widefat fixed striped perfab-counts"><thead><tr><td></td>';
		echo '<th scope="col">' . esc_html__( 'Views', 'performant-ab-testing' ) . '</th><th scope="col">' . esc_html__( 'Conversions', 'performant-ab-testing' ) . '</th></tr></thead><tbody>';
		foreach ( array( 'a', 'b' ) as $key ) {
			echo '<tr><th scope="row">' . esc_html( strtoupper( $key ) ) . '</th><td>' . esc_html( number_format_i18n( $counts[ 'view_' . $key ] ) ) . '</td><td>' . esc_html( number_format_i18n( $counts[ 'conv_' . $key ] ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
		echo '<p class="perfab-progress">' . esc_html( self::progress( $test, $counts ) ) . '</p>';
	}

	/**
	 * The progress line: the counts against the planned sample, for B's own when the share is not 50.
	 *
	 * Shared with the list on the admin screen so the two cannot differ (SPEC F8).
	 *
	 * @param array<string,mixed> $test   The test.
	 * @param array<string,int>   $counts Its counts.
	 */
	public static function progress( array $test, array $counts ): string {
		$planned = (int) $test['planned'];
		$split   = (int) ( $test['split'] ?? 50 );
		if ( 50 === $split ) {
			return sprintf(
				/* translators: 1: views of A, 2: views of B, 3: the planned sample for each. */
				__( 'A %1$s · B %2$s of %3$s', 'performant-ab-testing' ),
				number_format_i18n( $counts['view_a'] ),
				number_format_i18n( $counts['view_b'] ),
				number_format_i18n( $planned )
			);
		}
		return sprintf(
			/* translators: 1: views of A, 2: views of B, 3: A's planned sample, 4: B's planned sample. */
			__( 'A %1$s · B %2$s of %3$s and %4$s', 'performant-ab-testing' ),
			number_format_i18n( $counts['view_a'] ),
			number_format_i18n( $counts['view_b'] ),
			number_format_i18n( $planned ),
			number_format_i18n( Stats::planned_b( $planned, $split ) )
		);
	}

	/**
	 * While running: the days still needed at the pace so far; nothing before a full day.
	 *
	 * @param array<string,mixed> $test   The test.
	 * @param array<string,int>   $counts Its counts.
	 */
	private static function estimate( array $test, array $counts ): void {
		$started = strtotime( (string) $test['started'] . ' UTC' );
		if ( false === $started ) {
			return;
		}
		$days = ( Clock::now() - $started ) / DAY_IN_SECONDS;
		if ( $days < 1 ) {
			return;
		}
		$planned = (int) $test['planned'];
		$left    = Stats::estimate_for( $planned, Stats::planned_b( $planned, (int) ( $test['split'] ?? 50 ) ), $counts['view_a'], $counts['view_b'], $days );
		if ( null === $left ) {
			echo '<p class="perfab-estimate">' . esc_html__( 'No page view has been counted yet.', 'performant-ab-testing' ) . '</p>';
			return;
		}
		echo '<p class="perfab-estimate">' . esc_html(
			sprintf(
				/* translators: %s: whole days. */
				_n( 'At this pace, about %s more day', 'At this pace, about %s more days', $left, 'performant-ab-testing' ),
				number_format_i18n( $left )
			)
		) . '</p>';
	}

	/**
	 * Once the test has left running: the result's text, with the counts read now.
	 *
	 * @param array<string,mixed> $test   The test.
	 * @param array<string,int>   $counts Its counts.
	 */
	private static function result( array $test, array $counts ): void {
		$text = Verdict::text( (string) $test['result'], (string) $test['status'], (int) $test['planned'], (int) $test['lift'], $counts['view_a'], $counts['conv_a'], $counts['view_b'], $counts['conv_b'], (int) $test['split'] );
		if ( '' !== $text ) {
			echo '<p class="perfab-result">' . esc_html( $text ) . '</p>';
		}
	}

	/**
	 * Show, Reset and Delete, and what to do once decided (SPEC F6).
	 *
	 * @param array<string,mixed> $test The test.
	 */
	private static function controls( array $test ): void {
		$id = (int) $test['id'];
		echo '<p class="perfab-controls">' . Screen::show_button( $test, 'button' ) . ' ' . Screen::button( 'reset', $id, __( 'Reset', 'performant-ab-testing' ), 'button' ) . ' ' . Screen::button( 'delete', $id, __( 'Delete', 'performant-ab-testing' ), 'button button-link-delete' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput -- Each button is escaped where it is built.
		echo '<p class="description">' . esc_html__( "When you have decided, delete the version you don't want from the page, then delete this test.", 'performant-ab-testing' ) . '</p>';
	}

	/**
	 * Tenths of a percent as a number: one decimal only when not whole.
	 *
	 * @param int $tenths The stored rate.
	 */
	private static function tenths( int $tenths ): string {
		return 0 === $tenths % 10 ? number_format_i18n( intdiv( $tenths, 10 ) ) : number_format_i18n( $tenths / 10, 1 );
	}
}
