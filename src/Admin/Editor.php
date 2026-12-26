<?php
/**
 * The add and edit form of a draft test, and the draft's editor view (SPEC F1, F8).
 *
 * @package Performant\AbTesting
 */

namespace Performant\AbTesting\Admin;

use Performant\AbTesting\Stats;
use Performant\AbTesting\Tests;

/**
 * Prints the form; assets/admin.js sends it to the REST routes. Part of the Admin\Screen component.
 */
final class Editor {

	/**
	 * Print the new-test view.
	 */
	public static function new_view(): void {
		echo '<div class="wrap perfab"><h1>' . esc_html__( 'Add test', 'performant-ab-testing' ) . '</h1>';
		if ( Tests::count_by_status() && array_sum( Tests::count_by_status() ) >= Tests::max() ) {
			echo '<p>' . esc_html(
				/* translators: %d: the most tests allowed. */
				sprintf( __( '%d tests is the limit. Delete a test you no longer need.', 'performant-ab-testing' ), Tests::max() )
			) . '</p>';
		} else {
			self::form( null );
		}
		echo '</div>';
	}

	/**
	 * Print the edit view of one test.
	 *
	 * @param int $id The test id.
	 */
	public static function edit_view( int $id ): void {
		$test = Tests::get( $id );
		echo '<div class="wrap perfab"><h1>' . esc_html__( 'Edit test', 'performant-ab-testing' ) . '</h1>';
		if ( null === $test ) {
			echo '<p>' . esc_html__( 'Test not found.', 'performant-ab-testing' ) . '</p>';
		} elseif ( 'draft' !== $test['status'] ) {
			echo '<p>' . esc_html__( 'Only a draft test can be edited.', 'performant-ab-testing' ) . '</p>';
		} else {
			self::form( $test );
			self::instructions( $test );
			echo '</div>';
			return;
		}
		echo '<p><a href="' . esc_url( Screen::url() ) . '">' . esc_html__( 'Back to the list', 'performant-ab-testing' ) . '</a></p></div>';
	}

	/**
	 * The form, filled in for a test.
	 *
	 * @param array<string,mixed>|null $test The draft, or null for a new one.
	 */
	private static function form( ?array $test ): void {
		$post   = $test ? get_post( (int) $test['post_id'] ) : null;
		$values = array(
			'name'        => $test ? (string) $test['name'] : '',
			'page'        => $post ? (string) get_permalink( $post ) : '',
			'goal'        => $test ? (string) $test['goal'] : 'click',
			'goal_target' => $test ? (string) $test['goal_target'] : '',
			'rate'        => $test ? self::rate( (int) $test['baseline'] ) : '',
			'lift'        => $test ? (string) $test['lift'] : '',
			'split'       => $test ? (string) $test['split'] : '50',
		);
		echo '<noscript><p>' . esc_html__( 'This screen needs JavaScript to save a test.', 'performant-ab-testing' ) . '</p></noscript>';
		echo '<form id="perfab-form" method="post" action="" novalidate' . ( $test ? ' data-test="' . esc_attr( (string) $test['id'] ) . '"' : '' ) . '><table class="form-table" role="presentation"><tbody>';
		self::text_row( 'name', __( 'Name', 'performant-ab-testing' ), $values['name'], '', 'regular-text' );
		self::text_row( 'page', __( 'Page address', 'performant-ab-testing' ), $values['page'], __( 'The address of the page or post to test, for example /pricing/.', 'performant-ab-testing' ), 'regular-text', 'ltr' );
		self::goal_rows( $values['goal'], $values['goal_target'] );
		self::text_row( 'rate', __( 'Conversion rate now, in percent', 'performant-ab-testing' ), $values['rate'], __( 'Of 100 people who see this page now, how many do what you want?', 'performant-ab-testing' ), 'small-text' );
		self::text_row( 'lift', __( 'Smallest lift worth finding, in percent', 'performant-ab-testing' ), $values['lift'], __( 'How much better must B be before you would switch? 20 means a fifth better.', 'performant-ab-testing' ), 'small-text' );
		self::text_row( 'split', __( 'Share of page views that see B, in percent', 'performant-ab-testing' ), $values['split'], '', 'small-text' );
		echo '</tbody></table><p class="submit"><button type="submit" class="button button-primary">' . esc_html__( 'Save draft', 'performant-ab-testing' ) . '</button></p></form>';
	}

	/**
	 * Tenths of a percent as the owner types it.
	 *
	 * @param int $tenths The stored rate.
	 */
	private static function rate( int $tenths ): string {
		return 0 === $tenths % 10 ? (string) intdiv( $tenths, 10 ) : number_format( $tenths / 10, 1, '.', '' );
	}

	/**
	 * One text input row.
	 *
	 * @param string $name  Field name.
	 * @param string $label Label.
	 * @param string $value Value.
	 * @param string $help  Help text.
	 * @param string $css  CSS class.
	 * @param string $dir  Optional text direction, for an address: 'ltr'.
	 */
	private static function text_row( string $name, string $label, string $value, string $help, string $css, string $dir = '' ): void {
		$id = 'perfab-' . $name;
		echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label></th><td>';
		echo '<input type="text" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" class="' . esc_attr( $css ) . '" value="' . esc_attr( $value ) . '"' . ( '' !== $dir ? ' dir="' . esc_attr( $dir ) . '"' : '' ) . ( '' !== $help ? ' aria-describedby="' . esc_attr( $id ) . '-help"' : '' ) . '>';
		if ( '' !== $help ) {
			echo '<p class="description" id="' . esc_attr( $id ) . '-help">' . esc_html( $help ) . '</p>';
		}
		echo '</td></tr>';
	}

	/**
	 * The goal radios and the link address.
	 *
	 * @param string $goal   The chosen goal.
	 * @param string $target The link address.
	 */
	private static function goal_rows( string $goal, string $target ): void {
		$goals = array(
			'click'  => __( 'A click on a link or button in the tested part', 'performant-ab-testing' ),
			'link'   => __( 'A click on a link to an address', 'performant-ab-testing' ),
			'form'   => __( 'A form being sent', 'performant-ab-testing' ),
			'scroll' => __( 'Scroll depth', 'performant-ab-testing' ),
			'time'   => __( 'Time on the page', 'performant-ab-testing' ),
		);
		$extra = array(
			'link'   => array( __( 'Link address', 'performant-ab-testing' ), '' ),
			'scroll' => array(
				__( 'Scroll depth, in percent of the page', 'performant-ab-testing' ),
				__( "A page that fits on the screen can't be scrolled, so this goal never counts there. The two versions can have different heights. Scroll depth is measured against the whole page, so a taller version needs more scrolling for the same percent. If your versions differ in height, choose a click or time goal. A page whose content scrolls inside a box, not the window, is not measured.", 'performant-ab-testing' ),
			),
			'time'   => array(
				__( 'Seconds the page is in view', 'performant-ab-testing' ),
				__( 'Counts a tab that stays open and visible, whether or not anyone is looking at it.', 'performant-ab-testing' ),
			),
		);
		echo '<tr><th scope="row">' . esc_html__( 'Goal', 'performant-ab-testing' ) . '</th><td><fieldset>';
		foreach ( $goals as $value => $label ) {
			$data = isset( $extra[ $value ] ) ? ' data-label="' . esc_attr( $extra[ $value ][0] ) . '" data-help="' . esc_attr( $extra[ $value ][1] ) . '"' : '';
			echo '<label><input type="radio" name="goal" value="' . esc_attr( $value ) . '"' . $data . checked( $goal, $value, false ) . '> ' . esc_html( $label ) . '</label>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
			if ( 'form' === $value ) {
				echo '<p class="description">' . esc_html__( 'A form counts when the visitor sends it, whether or not your site then accepts it. Contact Form 7 forms count only when their mail is sent.', 'performant-ab-testing' ) . '</p>';
			} else {
				echo '<br>';
			}
		}
		echo '</fieldset></td></tr>';
		$current = $extra[ $goal ] ?? array( __( 'Link address', 'performant-ab-testing' ), '' );
		echo '<tr id="perfab-goal-target-row"' . ( isset( $extra[ $goal ] ) ? '' : ' hidden' ) . '><th scope="row"><label for="perfab-goal_target">' . esc_html( $current[0] ) . '</label></th><td>';
		echo '<input type="text" id="perfab-goal_target" name="goal_target" class="regular-text" dir="ltr" value="' . esc_attr( $target ) . '" aria-describedby="perfab-goal_target-help">';
		echo '<p class="description" id="perfab-goal_target-help">' . esc_html( $current[1] ) . '</p></td></tr>';
	}

	/**
	 * The planned sample: one number at an even share, one for each version otherwise.
	 *
	 * @param array<string,mixed> $test The draft.
	 */
	private static function planned_text( array $test ): string {
		$planned = (int) $test['planned'];
		$split   = (int) $test['split'];
		if ( 50 === $split ) {
			return sprintf(
				/* translators: %s: the page views each version needs. */
				_n( 'Each version needs %s page view', 'Each version needs %s page views', $planned, 'performant-ab-testing' ),
				number_format_i18n( $planned )
			);
		}
		return sprintf(
			/* translators: 1: page views A needs, 2: page views B needs. */
			__( 'A needs %1$s page views and B needs %2$s', 'performant-ab-testing' ),
			number_format_i18n( $planned ),
			number_format_i18n( Stats::planned_b( $planned, $split ) )
		);
	}

	/**
	 * What follows the form: the planned sample, the class names, how to mark, the previews.
	 *
	 * @param array<string,mixed> $test The draft.
	 */
	private static function instructions( array $test ): void {
		$id = (int) $test['id'];
		echo '<h2>' . esc_html( self::planned_text( $test ) ) . '</h2>';
		$names = array(
			array( __( 'Original element', 'performant-ab-testing' ), "perfab-{$id}-a" ),
			array( __( 'New version', 'performant-ab-testing' ), "perfab-{$id}-b" ),
			array( __( 'Goal area', 'performant-ab-testing' ), "perfab-goal-{$id}" ),
		);

		echo '<table class="form-table" role="presentation"><tbody>';
		foreach ( $names as list( $label, $css ) ) {
			echo '<tr><th scope="row"><label for="' . esc_attr( $css ) . '">' . esc_html( $label ) . '</label></th><td><input type="text" readonly id="' . esc_attr( $css ) . '" class="perfab-copy regular-text code" value="' . esc_attr( $css ) . '"></td></tr>';
		}
		echo '</tbody></table>';
		echo '<p>' . esc_html(
			sprintf(
				/* translators: 1: class of version A, 2: class of version B, 3: goal class. */
				__( 'Give the original element the class %1$s and the new version the class %2$s, in any editor or builder. Several elements may carry the same class. To count clicks or forms outside them, give that area the class %3$s.', 'performant-ab-testing' ),
				"perfab-{$id}-a",
				"perfab-{$id}-b",
				"perfab-goal-{$id}"
			)
		) . '</p>';
		echo '<p class="description">' . esc_html__( "Where the page's content is shown away from its own address, such as an archive with full posts or a feed, both versions appear. While the plugin is deactivated, both appear.", 'performant-ab-testing' ) . '</p>';
		$post = get_post( (int) $test['post_id'] );
		if ( $post ) {
			$link = (string) get_permalink( $post );
			echo '<p><a class="button" target="_blank" rel="noopener" href="' . esc_url( add_query_arg( 'perfab_preview', $id . '.a', $link ) ) . '">' . esc_html__( 'Preview A', 'performant-ab-testing' ) . '</a> ';
			echo '<a class="button" target="_blank" rel="noopener" href="' . esc_url( add_query_arg( 'perfab_preview', $id . '.b', $link ) ) . '">' . esc_html__( 'Preview B', 'performant-ab-testing' ) . '</a> ';
			echo '<button type="button" class="button button-primary" data-perfab-action="start" data-perfab-id="' . esc_attr( (string) $id ) . '">' . esc_html__( 'Start', 'performant-ab-testing' ) . '</button></p>';
		}
	}
}
