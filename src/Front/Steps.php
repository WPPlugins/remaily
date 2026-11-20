<?php

namespace VLT\Remaily\Front;

use VLT\Remaily\Core\Messages;
use VLT\Remaily\Fields\Field;
use VLT\Remaily\Forms\Form;
use VLT\Remaily\Forms\Template;

if ( !defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A form in steps: each group set as a step is a page of it, the front script (steps.js) shows one at a time
 *
 *     [[group:details]] … [[details:back]] [[details:next]] [[/group]]
 *
 * [[step:back]], [[step:next]] and [[step:progress]] (step = a step's name) are Back and Next (form/{style}/step-button.php)
 * and "Step 2 of 3" (form/{style}/progress.php): in a step for that step, or once outside the steps for all of them.
 * [[step:current]] and [[step:total]] are the numbers alone, anywhere in the text (a heading, an attribute): the step's
 * number, and how many steps show, kept up to date by the script.
 * The words of Back, Next and the progress take {current}, {total}, {prev}, {next}, {title}, {prev_title} and
 * {next_title} (fill()); the script fills them again as the steps shown change. Without the script every
 * step shows and the form is sent as one. A step inside another step is a plain group.
 */
class Steps {
	// What a step's chips print
	const PARTS = [ 'back', 'next', 'progress', 'current', 'total' ];

	/**
	 * A form's steps, in the order of the markup
	 *
	 * @param Form $form Form
	 *
	 * @return string[] Group names
	 */
	public static function of( Form $form ) {
		static $cache = [];

		$key = spl_object_id( $form );

		if ( !isset( $cache[ $key ] ) ) {
			$groups = $form->groups();
			$steps  = [];

			foreach ( Template::ancestry( $form->template() )['groups'] as $name => $parents ) {
				if ( !empty( $groups[ $name ]['step'] ) && !array_intersect( $parents, $steps ) ) {
					$steps[] = $name;
				}
			}

			$cache[ $key ] = $steps;
		}

		return $cache[ $key ];
	}

	/**
	 * Whether a group is one of the form's steps
	 *
	 * @param Form   $form  Form
	 * @param string $group Group
	 *
	 * @return bool
	 */
	public static function is_step( Form $form, $group ) {
		return in_array( (string) $group, self::of( $form ), true );
	}

	/**
	 * A step's chip: its Back or Next button, its progress, or a number; '' for anything else
	 *
	 * @param Form   $form   Form
	 * @param string $group  Step
	 * @param string $part   back, next, progress, current or total
	 * @param bool   $in_tag Inside an HTML tag (an attribute): the number as text
	 *
	 * @return string
	 */
	public static function part( Form $form, $group, $part, $in_tag = false ) {
		if ( !in_array( $part, self::PARTS, true ) || !self::is_step( $form, $group ) ) {
			return '';
		}

		if ( 'current' === $part || 'total' === $part ) {
			$steps  = self::of( $form );
			$number = 'total' === $part ? count( $steps ) : (int) array_search( $group, $steps, true ) + 1;

			return $in_tag ? (string) $number : '<span class="remaily-step-number" data-remaily-step-number="' . esc_attr( $part ) . '">' . (int) $number . '</span>';
		}

		return 'progress' === $part ? self::progress( $form, $group ) : self::button( $form, $group, $part );
	}

	/**
	 * A step's Back or Next button (form/{style}/step-button.php), hidden until the script shows it
	 *
	 * @param Form   $form   Form
	 * @param string $group  Step
	 * @param string $action back or next
	 *
	 * @return string
	 */
	private static function button( Form $form, $group, $action ) {
		$own    = (string) ( $form->groups()[ $group ][ $action ] ?? '' );
		$format = '' !== $own ? $own : Messages::get( $form, 'step_' . $action );

		return StyleManager::render_template( StyleManager::form_file( $form->style(), 'step-button.php' ), [
			'action'     => $action,
			'label'      => self::fill( $form, $group, $format ),
			// The words before they're filled in, for the script (the label's element: [data-remaily-step-label])
			'format'     => $format,
			'attributes' => Field::html_attributes( [
				'type'                         => 'button',
				// Next in the default look of a theme whose theme.json styles buttons: the theme's button, as the send one
				'class'                        => 'remaily-step__' . $action . ( 'next' === $action && 'default' === $form->style() && StyleManager::theme_styles()['button'] ? ' wp-element-button' : '' ),
				'data-remaily-step-' . $action => true,
				'hidden'                       => true,
			] ),
			'group'      => $group,
			'form'       => $form,
		] );
	}

	/**
	 * A step's "Step 2 of 3" and its bar (form/{style}/progress.php), hidden until the script counts the steps shown
	 *
	 * @param Form   $form  Form
	 * @param string $group Step
	 *
	 * @return string
	 */
	private static function progress( Form $form, $group ) {
		$steps   = self::of( $form );
		$current = (int) array_search( $group, $steps, true ) + 1;
		$total   = count( $steps );
		$format  = self::format( $form, $group );

		return StyleManager::render_template( StyleManager::form_file( $form->style(), 'progress.php' ), [
			'attributes' => Field::html_attributes( [
				'class'                 => 'remaily-progress',
				'data-remaily-progress' => true,
				'hidden'                => true,
				'style'                 => '--remaily-progress:' . round( 100 * $current / max( 1, $total ) ) . '%',
				// What the script writes as the steps shown change
				'data-remaily-progress-format' => $format,
			] ),
			'text'       => self::fill( $form, $group, $format ),
			'current'    => $current,
			'total'      => $total,
			'group'      => $group,
			'form'       => $form,
		] );
	}

	/**
	 * A step's words with its values: {current}, {total}, {prev}, {next} (numbers, '' past the ends), {title},
	 * {prev_title}, {next_title} (the steps' titles); in the order of the markup, as the page first shows it
	 *
	 * @param Form   $form   Form
	 * @param string $group  Step
	 * @param string $format Words
	 *
	 * @return string
	 */
	public static function fill( Form $form, $group, $format ) {
		if ( false === strpos( (string) $format, '{' ) ) {
			return (string) $format;
		}

		$steps  = self::of( $form );
		$at     = (int) array_search( $group, $steps, true );
		$title  = static fn( $i ) => isset( $steps[ $i ] ) ? (string) ( $form->groups()[ $steps[ $i ] ]['title'] ?? '' ) : '';

		return strtr( (string) $format, [
			'{current}'    => (string) ( $at + 1 ),
			'{total}'      => (string) count( $steps ),
			'{prev}'       => $at > 0 ? (string) $at : '',
			'{next}'       => $at < count( $steps ) - 1 ? (string) ( $at + 2 ) : '',
			'{title}'      => $title( $at ),
			'{prev_title}' => $title( $at - 1 ),
			'{next_title}' => $title( $at + 1 ),
		] );
	}

	/**
	 * A step's "Step {current} of {total}": its own words, else the form's message
	 *
	 * @param Form   $form  Form
	 * @param string $group Step
	 *
	 * @return string
	 */
	public static function format( Form $form, $group ) {
		$own = (string) ( $form->groups()[ $group ]['progress'] ?? '' );

		return '' !== $own ? $own : Messages::get( $form, 'step_progress' );
	}
}
