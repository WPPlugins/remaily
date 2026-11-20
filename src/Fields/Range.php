<?php

namespace VLT\Remaily\Fields;

if ( !defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A slider between a min and a max, its value beside it as it moves ("{value} km")
 */
class Range extends Number {
	public function type() {
		return 'range';
	}

	public function label() {
		return __( 'Range', 'remaily' );
	}

	public function tip() {
		return __( 'A slider. Set its min, max and step, and the text beside it, such as "{value} km" or "Up to {value} guests".', 'remaily' );
	}

	public function menu() {
		return 'more';
	}

	public function summary() {
		return __( 'A slider between two numbers', 'remaily' );
	}

	protected function input_type() {
		return 'range';
	}

	protected function own_defaults() {
		return [
			'min'          => '0',
			'max'          => '100',
			'step'         => '1',
			// The value beside the slider
			'format'       => '{value}',
			'autocomplete' => '',
		];
	}

	protected function sanitize_own( array $clean, array $field ) {
		$clean         = parent::sanitize_own( $clean, $field );
		$clean['min']  = '' !== $clean['min'] ? $clean['min'] : '0';
		$clean['max']  = '' !== $clean['max'] && (float) $clean['max'] > (float) $clean['min'] ? $clean['max'] : (string) ( (float) $clean['min'] + 100 );
		$clean['step'] = '' !== $clean['step'] && (float) $clean['step'] > 0 ? $clean['step'] : '1';

		return $clean;
	}

	protected function input_attributes( array $field ) {
		return [
			'min'  => $field['min'],
			'max'  => $field['max'],
			'step' => $field['step'],
		];
	}

	/**
	 * The value it shows: the one given, else the middle as the browser puts it, on a step
	 *
	 * @param array $field Settings
	 * @param mixed $value Value
	 *
	 * @return string
	 */
	private static function current( array $field, $value ) {
		if ( is_numeric( $value ) ) {
			return (string) $value;
		}

		$min  = (float) $field['min'];
		$step = (float) $field['step'] ?: 1;

		return (string) ( $min + round( ( (float) $field['max'] - $min ) / 2 / $step ) * $step );
	}

	public function control( array $field, array $ctx ) {
		$value        = self::current( $field, $ctx['value'] );
		$ctx['value'] = $value;
		$format       = $field['format'] ?: '{value}';

		return '<span class="remaily-range">' . parent::control( $field, $ctx )
			. '<output' . self::html_attributes( [
				'class'                    => 'remaily-range__value',
				'for'                      => $ctx['id'],
				'data-remaily-range-value' => true,
				'data-format'              => $format,
				'aria-hidden'              => 'true',
			] ) . '>' . esc_html( str_replace( '{value}', $value, $format ) ) . '</output></span>';
	}

	public function editor_schema() {
		return [
			'default' => [ 'type' => 'number', 'label' => __( 'Default value', 'remaily' ), 'help' => __( 'Where the slider starts. Empty: in the middle.', 'remaily' ) ],
			'min'     => [ 'type' => 'number', 'label' => __( 'Min', 'remaily' ) ],
			'max'     => [ 'type' => 'number', 'label' => __( 'Max', 'remaily' ) ],
			'step'    => [ 'type' => 'number', 'label' => __( 'Step', 'remaily' ), 'help' => __( 'How far one move goes: 5 allows 0, 5, 10…', 'remaily' ) ],
			'format'  => [
				'type'   => 'format',
				'label'  => __( 'Text beside it', 'remaily' ),
				'help'   => __( 'Such as {value} km. Leave {value} out to show nothing.', 'remaily' ),
				'tokens' => [ '{value}' => __( 'Value', 'remaily' ) ],
			],
		];
	}
}
