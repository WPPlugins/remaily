<?php

namespace VLT\Remaily\Fields;

use VLT\Remaily\Submission\Submission;

if ( !defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A time of day (HH:MM), with optional limits and a step in minutes
 */
class Time extends Text {
	public function type() {
		return 'time';
	}

	public function label() {
		return __( 'Time', 'remaily' );
	}

	public function tip() {
		return __( 'A time picker. Earliest and latest keep the times in your opening hours; a step of 15 allows 9:00, 9:15, 9:30…', 'remaily' );
	}

	public function menu() {
		return 'more';
	}

	public function summary() {
		return __( 'A time of day, such as 14:30', 'remaily' );
	}

	protected function input_type() {
		return 'time';
	}

	protected function own_defaults() {
		return [
			'min'          => '',
			'max'          => '',
			// Minutes; empty: any minute
			'step'         => '',
			'autocomplete' => '',
		];
	}

	protected function sanitize_own( array $clean, array $field ) {
		// Typed any common way ("13 13"): as HH:MM, else none
		foreach ( [ 'default', 'min', 'max' ] as $key ) {
			$time          = '' !== $clean[ $key ] ? self::parse( $clean[ $key ] ) : '';
			$clean[ $key ] = self::is_time( $time ) ? substr( $time, 0, 5 ) : '';
		}

		$clean['step'] = is_numeric( $clean['step'] ) && $clean['step'] > 0 ? (string) absint( $clean['step'] ) : '';

		return $clean;
	}

	protected function input_attributes( array $field ) {
		return [
			// For the script, where the browser makes it a text field
			'data-remaily-time' => true,
			'min'  => $field['min'] ?: null,
			'max'  => $field['max'] ?: null,
			// The browser counts it in seconds
			'step' => $field['step'] ? (string) ( 60 * (int) $field['step'] ) : null,
		];
	}

	// A time as typed where the browser has no time field (or sent without it): "12 35", "12.35", "1235", "9" → HH:MM
	public function value( $raw, array $field ) {
		$value = is_scalar( $raw ) ? trim( sanitize_text_field( (string) $raw ) ) : '';

		return '' === $value ? '' : self::parse( $value );
	}

	/**
	 * A time typed any common way as HH:MM: "12:35", "12 35", "12.35", "12h35", "1235", "935", "9" (09:00); what
	 * isn't one stays as it is, for the check to refuse
	 *
	 * @param string $value Value
	 *
	 * @return string
	 */
	public static function parse( $value ) {
		$value = trim( (string) $value );

		if ( preg_match( '/^(\d{1,2})(?:\s*[\s:.,hH-]\s*(\d{1,2}))?(?:\s*[:.]\s*\d{1,2})?$/', $value, $m ) ) {
			[ $hours, $minutes ] = [ (int) $m[1], isset( $m[2] ) ? (int) $m[2] : 0 ];
		} elseif ( preg_match( '/^(\d{1,2})(\d{2})$/', $value, $m ) ) {
			[ $hours, $minutes ] = [ (int) $m[1], (int) $m[2] ];
		} else {
			return $value;
		}

		return $hours < 24 && $minutes < 60 ? sprintf( '%02d:%02d', $hours, $minutes ) : $value;
	}

	public function messages() {
		return [
			'invalid_time'   => [ 'label' => __( 'Time isn\'t valid', 'remaily' ), 'default' => __( 'Please enter a valid time.', 'remaily' ) ],
			'time_too_early' => [ 'label' => __( 'Time too early', 'remaily' ), 'default' => __( 'This time is too early.', 'remaily' ) ],
			'time_too_late'  => [ 'label' => __( 'Time too late', 'remaily' ), 'default' => __( 'This time is too late.', 'remaily' ) ],
		];
	}

	public function validate( $value, array $field, Submission $submission ) {
		$error = Field::validate( $value, $field, $submission );

		if ( $error || '' === $value ) {
			return $error;
		}

		if ( !self::is_time( $value ) ) {
			return 'invalid_time';
		}

		// HH:MM compares as text
		$value = substr( $value, 0, 5 );

		if ( '' !== $field['min'] && $value < $field['min'] ) {
			return 'time_too_early';
		}

		if ( '' !== $field['max'] && $value > $field['max'] ) {
			return 'time_too_late';
		}

		return '';
	}

	// The limits in the site's time format
	protected function own_info( array $field, $value = '' ) {
		$time = static fn( $value ) => self::is_time( $value ) ? gmdate( get_option( 'time_format' ), (int) strtotime( '1970-01-01 ' . $value . ' UTC' ) ) : '';

		return [
			'min' => [ 'label' => __( 'Earliest', 'remaily' ), 'value' => $time( $field['min'] ) ],
			'max' => [ 'label' => __( 'Latest', 'remaily' ), 'value' => $time( $field['max'] ) ],
		];
	}

	public function editor_schema() {
		return [
			'default' => [ 'type' => 'time', 'label' => __( 'Default value', 'remaily' ), 'help' => __( 'The time already in the field when the page opens.', 'remaily' ) ],
			'min'     => [ 'type' => 'time', 'label' => __( 'Earliest', 'remaily' ), 'help' => __( 'The first time visitors can pick. Empty: no limit.', 'remaily' ) ],
			'max'     => [ 'type' => 'time', 'label' => __( 'Latest', 'remaily' ), 'help' => __( 'The last time visitors can pick. Empty: no limit.', 'remaily' ) ],
			'step'    => [ 'type' => 'number', 'label' => __( 'Step, minutes', 'remaily' ), 'help' => __( 'Which minutes are allowed: 15 allows :00, :15, :30 and :45. Empty: any minute.', 'remaily' ) ],
		];
	}

	/**
	 * Whether a value is a time of day: HH:MM, or HH:MM:SS
	 *
	 * @param string $value Value
	 *
	 * @return bool
	 */
	private static function is_time( $value ) {
		return (bool) preg_match( '/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', (string) $value );
	}
}
