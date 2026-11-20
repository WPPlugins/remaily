<?php

namespace VLT\Remaily\Fields;

use VLT\Remaily\Submission\Submission;

if ( !defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A rating: radio buttons drawn as stars, hearts or thumbs (or an icon added through remaily_rating_icons), so the keyboard and screen readers work as with any radio
 * group. Its value is the number picked, "4"; the mail shows ★★★★☆ 4/5
 */
class Rating extends Field {
	// The built-in icons, Re:Maily's own: each a 24×24 path, filled, with soft rounded shapes
	const HEART = 'M12 20.6C11.6 20.6 11.2 20.45 10.9 20.2C6.2 16.3 2 12.9 2 8.6C2 5.5 4.4 3.2 7.3 3.2C9.2 3.2 10.9 4.2 12 5.8C13.1 4.2 14.8 3.2 16.7 3.2C19.6 3.2 22 5.5 22 8.6C22 12.9 17.8 16.3 13.1 20.2C12.8 20.45 12.4 20.6 12 20.6Z';

	const THUMB = 'M3.5 10h1A1.5 1.5 0 0 1 6 11.5v8A1.5 1.5 0 0 1 4.5 21h-1A1.5 1.5 0 0 1 2 19.5v-8A1.5 1.5 0 0 1 3.5 10ZM8 10.2L11.6 3.6C11.9 3.05 12.5 2.8 13.1 2.95C14.3 3.25 15 4.45 14.7 5.65L13.9 8.9H19C20.66 8.9 21.9 10.45 21.55 12.07L20.2 18.4C19.9 19.9 18.6 21 17.05 21H9.5C8.67 21 8 20.33 8 19.5Z';

	const STAR = 'M10.59 3.77Q12 1.35 13.41 3.77L14.98 6.47Q15.69 7.68 17.05 7.97L20.11 8.63Q22.84 9.23 20.98 11.32L18.9 13.64Q17.96 14.69 18.1 16.08L18.42 19.19Q18.7 21.97 16.14 20.84L13.28 19.58Q12 19.02 10.72 19.58L7.86 20.84Q5.3 21.97 5.58 19.19L5.9 16.08Q6.04 14.69 5.1 13.64L3.02 11.32Q1.16 9.23 3.89 8.63L6.95 7.97Q8.31 7.68 9.02 6.47Z';

	/**
	 * The icons a rating can show: a star, a heart, a thumb up, and more through remaily_rating_icons
	 *
	 *     add_filter( 'remaily_rating_icons', fn( $icons ) => $icons + [
	 *         'diamond' => [ 'label' => 'Diamond', 'path' => 'M12 2l10 10l-10 10l-10-10z' ],
	 *     ] );
	 *
	 * @return array [ name => [ 'label', 'path' (the d of a 24×24 path, filled) ] ]
	 */
	public static function icons() {
		static $icons = null;

		if ( null === $icons ) {
			$icons = [];

			foreach ( (array) apply_filters( 'remaily_rating_icons', [
				'star'  => [ 'label' => __( 'Star', 'remaily' ), 'path' => self::STAR ],
				'heart' => [ 'label' => __( 'Heart', 'remaily' ), 'path' => self::HEART ],
				'thumb' => [ 'label' => __( 'Thumb up', 'remaily' ), 'path' => self::THUMB ],
			] ) as $name => $icon ) {
				$path = (string) ( $icon['path'] ?? '' );

				// Path data only: commands and numbers
				if ( preg_match( '/^[a-z][a-z0-9_-]*$/', (string) $name ) && preg_match( '/^[MmLlHhVvCcSsQqTtAaZz0-9.,\s-]+$/', $path ) ) {
					$icons[ $name ] = [ 'label' => (string) ( $icon['label'] ?? $name ), 'path' => $path ];
				}
			}
		}

		return $icons;
	}

	public function type() {
		return 'rating';
	}

	public function label() {
		return __( 'Rating', 'remaily' );
	}

	public function menu() {
		return 'more';
	}

	public function summary() {
		return __( 'Stars to click, from one to ten', 'remaily' );
	}

	public function tip() {
		return __( 'Put it in a <p> or <div> with its question rather than a <label>. Clicking the star picked clears it, unless the field is required.', 'remaily' );
	}

	protected function own_defaults() {
		return [
			'stars' => 5,
			'icon'  => 'star',
		];
	}

	protected function sanitize_own( array $clean, array $field ) {
		$clean['stars'] = max( 2, min( 10, (int) $clean['stars'] ?: 5 ) );
		$clean['icon']  = isset( self::icons()[ $clean['icon'] ] ) ? $clean['icon'] : 'star';

		return $clean;
	}

	public function messages() {
		return [
			'invalid_rating' => [ 'label' => __( 'Rating out of range', 'remaily' ), 'default' => __( 'Please pick one of the stars.', 'remaily' ) ],
		];
	}

	public function control( array $field, array $ctx ) {
		$value = (int) ( is_array( $ctx['value'] ) ? reset( $ctx['value'] ) : $ctx['value'] );
		$base  = $this->attributes( $field, $ctx );
		$icon  = '<svg class="remaily-rating__icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="currentColor" d="' . esc_attr( ( self::icons()[ $field['icon'] ] ?? self::icons()['star'] ?? [ 'path' => self::STAR ] )['path'] ) . '"/></svg>';
		$stars = '';

		for ( $i = 1; $i <= $field['stars']; $i++ ) {
			$stars .= '<label class="remaily-rating__star"><input' . self::html_attributes( [
				'type'             => 'radio',
				'class'            => 'remaily-rating__input',
				'name'             => $field['name'],
				'id'               => $ctx['id'] . '-' . $i,
				'value'            => (string) $i,
				'checked'          => $i === $value,
				'required'         => $field['required'],
				/* translators: 1: stars picked, 2: stars in all */
				'aria-label'       => sprintf( _n( '%1$d star of %2$d', '%1$d stars of %2$d', $i, 'remaily' ), $i, $field['stars'] ),
				'aria-invalid'     => $base['aria-invalid'],
				'aria-describedby' => $base['aria-describedby'],
			] ) . '>' . $icon . '</label>';
		}

		return '<span' . self::html_attributes( array_merge( $this->custom_attributes( $field ), [
			'id'                  => $ctx['id'],
			'class'               => trim( 'remaily-rating remaily-rating--' . $field['icon'] . ' ' . $field['class'] ),
			'role'                => 'radiogroup',
			// Not required: the one picked can be clicked again to clear it (form.js)
			'data-remaily-rating' => $field['required'] ? null : 'clear',
		] ) ) . '>' . $stars . '</span>';
	}

	public function value( $raw, array $field ) {
		$number = is_scalar( $raw ) && preg_match( '/^\d+$/', trim( (string) $raw ) ) ? (int) $raw : 0;

		return $number ? (string) $number : '';
	}

	public function validate( $value, array $field, Submission $submission ) {
		$error = parent::validate( $value, $field, $submission );

		if ( $error || '' === (string) $value ) {
			return $error;
		}

		return (int) $value >= 1 && (int) $value <= (int) $field['stars'] ? '' : 'invalid_rating';
	}

	public function mail_value( $value, array $field, $raw = false ) {
		$value = (int) ( is_array( $value ) ? reset( $value ) : $value );

		if ( !$value ) {
			return '';
		}

		if ( $raw ) {
			return (string) $value;
		}

		$stars = (int) $field['stars'];

		return str_repeat( '★', min( $value, $stars ) ) . str_repeat( '☆', max( 0, $stars - $value ) ) . ' ' . $value . '/' . $stars;
	}

	protected function own_info( array $field, $value = '' ) {
		return [
			'stars' => [ 'label' => __( 'Number of stars', 'remaily' ), 'value' => (string) $field['stars'] ],
		];
	}

	public function editor_schema() {
		$schema = [
			'stars' => [ 'type' => 'number', 'min' => 2, 'max' => 10, 'label' => __( 'Number of stars', 'remaily' ), 'help' => __( 'From 2 to 10. Their colors and size are CSS variables a theme sets: --remaily-rating-on, --remaily-rating-off, --remaily-rating-size.', 'remaily' ) ],
		];

		// A pick when there is more than one (a theme may have left one)
		if ( count( self::icons() ) > 1 ) {
			$schema['icon'] = [ 'type' => 'select', 'label' => __( 'Icon', 'remaily' ), 'options' => wp_list_pluck( self::icons(), 'label' ) ];
		}

		return $schema;
	}
}
