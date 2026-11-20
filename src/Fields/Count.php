<?php

namespace VLT\Remaily\Fields;

if ( !defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * How many characters another field has, updated as the visitor types; never sent
 *
 * Its text has {count}, {left}, {max}, {over}, {min} and {need}, with texts of its own while nothing is typed and once
 * past the max length. The page's script sends remaily:count as the count changes (form.js), and the element carries
 * is-empty, is-under and is-over and the --remaily-count, --remaily-max custom properties, for a theme's own look.
 */
class Count extends Field {
	public function type() {
		return 'count';
	}

	public function label() {
		return __( 'Count', 'remaily' );
	}

	public function menu() {
		return 'more';
	}

	public function summary() {
		return __( 'Counts the characters visitors type in another field', 'remaily' );
	}

	public function tip() {
		return __( 'Counts the characters in another field. For example, pick the message, give it a max length of 500 and use the format "{left} characters left".', 'remaily' );
	}

	public function submits() {
		return false;
	}

	protected function own_defaults() {
		return [
			'source'       => '',
			'format'       => '{count}',
			// While nothing is typed, and once past the max length ('' = the text above)
			'format_empty' => '',
			'format_over'  => '',
		];
	}

	/**
	 * The words for a number of characters: the field's text for its state, its values filled in
	 *
	 * @param array $field Settings (format, format_empty, format_over)
	 * @param int   $count Characters typed
	 * @param int   $max   Max length, 0 for none
	 * @param int   $min   Min length, 0 for none
	 *
	 * @return string
	 */
	public static function text( array $field, $count, $max, $min = 0 ) {
		$format = (string) ( $field['format'] ?? '' ) ?: '{count}';

		if ( 0 === $count && '' !== (string) ( $field['format_empty'] ?? '' ) ) {
			$format = $field['format_empty'];
		} elseif ( $max && $count > $max && '' !== (string) ( $field['format_over'] ?? '' ) ) {
			$format = $field['format_over'];
		}

		return strtr( $format, [
			'{count}' => $count,
			'{left}'  => $max ? max( 0, $max - $count ) : '',
			'{max}'   => $max ?: '',
			'{over}'  => $max ? max( 0, $count - $max ) : '',
			'{min}'   => $min ?: '',
			'{need}'  => $min ? max( 0, $min - $count ) : '',
		] );
	}

	public function control( array $field, array $ctx ) {
		$source = $field['source'];
		$limits = $ctx['form']->fields()[ $source ] ?? [];
		$max    = (int) ( $limits['maxlength'] ?? 0 );
		$min    = (int) ( $limits['minlength'] ?? 0 );
		$value  = $ctx['values'][ $source ] ?? '';
		$count  = is_scalar( $value ) ? mb_strlen( (string) $value ) : 0;
		$state  = $max && $count > $max ? ' is-over' : ( $min && $count && $count < $min ? ' is-under' : ( 0 === $count ? ' is-empty' : '' ) );

		$attrs = array_merge( $this->custom_attributes( $field ), [
			'id'                => $ctx['id'],
			'class'             => trim( 'remaily-count' . $state . ' ' . $field['class'] ),
			'for'               => $ctx['ids'][ $source ] ?? null,
			'data-remaily-count' => $source,
			'data-format'       => $field['format'] ?: '{count}',
			'data-format-empty' => $field['format_empty'] ?: null,
			'data-format-over'  => $field['format_over'] ?: null,
			'data-max'          => $max ?: null,
			'data-min'          => $min ?: null,
			// For progress bars: width: calc(var(--remaily-count) / var(--remaily-max) * 100%)
			'style'             => '--remaily-count:' . $count . ';--remaily-max:' . $max,
		] );

		return '<output' . self::html_attributes( $attrs ) . '>' . esc_html( self::text( $field, $count, $max, $min ) ) . '</output>';
	}

	// Never sent, so nothing to require
	public function shared() {
		return array_diff_key( parent::shared(), [ 'required' => true ] );
	}

	public function editor_schema() {
		return [
			'source' => [ 'type' => 'field', 'label' => __( 'Count of', 'remaily' ), 'help' => __( 'The field whose characters are counted as visitors type, usually a textarea.', 'remaily' ) ],
			'format' => [
				'type'     => 'format',
				'label'    => __( 'Text shown', 'remaily' ),
				'help'     => __( 'Write the text and click a value to add it, such as: 120 characters left.', 'remaily' ),
				'tokens'   => self::tokens(),
				// Empty until the counted field has a max length
				'need_max' => [ '{left}', '{max}', '{over}' ],
			],
			'format_empty' => [
				'type'   => 'format',
				'label'  => __( 'Text before anything is typed', 'remaily' ),
				'help'   => __( 'Such as: Up to 500 characters. Leave empty to show the text above.', 'remaily' ),
				'tokens' => self::tokens(),
			],
			'format_over'  => [
				'type'     => 'format',
				'label'    => __( 'Text past the max length', 'remaily' ),
				'help'     => __( 'Such as: {over} characters too many. Leave empty to show the text above.', 'remaily' ),
				'tokens'   => self::tokens(),
				'need_max' => [ '{left}', '{max}', '{over}' ],
			],
		];
	}

	/**
	 * The values its texts can show
	 *
	 * @return array [ token => label ]
	 */
	private static function tokens() {
		return [
			'{count}' => __( 'Characters typed', 'remaily' ),
			'{left}'  => __( 'Characters left', 'remaily' ),
			'{max}'   => __( 'Max length', 'remaily' ),
			'{over}'  => __( 'Characters too many', 'remaily' ),
			'{min}'   => __( 'Min length', 'remaily' ),
			'{need}'  => __( 'Characters still needed', 'remaily' ),
		];
	}
}
