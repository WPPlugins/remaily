<?php

namespace VLT\Remaily\Fields;

use VLT\Remaily\Submission\Submission;

if ( !defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A signature: drawn with a mouse or a finger, or the name typed, on a pad (front parts/signature.js). The value is
 * the signature as a PNG data URL, or without the script the name typed in its place. A mail gets it as
 * signature.png through Attachments (Submission::files()), an entry keeps the image.
 */
class Signature extends Field {
	// The largest PNG taken, and its largest side
	const MAX_BYTES = 512000;

	const MAX_SIDE = 4000;

	public function type() {
		return 'signature';
	}

	public function label() {
		return __( 'Signature', 'remaily' );
	}

	public function menu() {
		return 'more';
	}

	public function summary() {
		return __( 'Signed with a mouse or a finger', 'remaily' );
	}

	public function tip() {
		return __( 'Put [your_signature] in the mail\'s Attachments to get it as an image. Its pen color is the CSS variable --remaily-signature-pen.', 'remaily' );
	}

	// Not kept in the form's draft: a picture, not something typed
	public function drafts() {
		return false;
	}

	protected function own_defaults() {
		return [
			// draw, type, or both
			'modes'  => 'draw',
			'height' => 160,
		];
	}

	protected function sanitize_own( array $clean, array $field ) {
		$clean['modes']  = in_array( $clean['modes'], [ 'draw', 'type', 'both' ], true ) ? $clean['modes'] : 'draw';
		$clean['height'] = max( 100, min( 400, (int) $clean['height'] ?: 160 ) );

		return $clean;
	}

	public function messages() {
		return [
			'invalid_signature' => [ 'label' => __( 'Signature not readable', 'remaily' ), 'default' => __( 'The signature couldn\'t be read. Please sign again.', 'remaily' ) ],
		];
	}

	// A text input out of sight, so the browser checks it as required; the pad around it is the template's
	public function control( array $field, array $ctx ) {
		$value = is_scalar( $ctx['value'] ) ? (string) $ctx['value'] : '';

		return '<input' . self::html_attributes( array_merge( $this->attributes( $field, $ctx ), [
			'type'                   => 'text',
			'value'                  => self::is_image( $value ) ? $value : '',
			'class'                  => trim( 'remaily-control remaily-control--signature remaily-signature__value ' . $field['class'] ),
			'tabindex'               => '-1',
			'autocomplete'           => 'off',
			'data-remaily-signature-value' => true,
		] ) ) . '>';
	}

	/**
	 * What the template's pad needs
	 *
	 * @param array $field Field
	 * @param array $ctx   Context
	 *
	 * @return array
	 */
	public function template_vars( array $field, array $ctx ) {
		return [
			'pad' => [
				'for'    => (string) $ctx['id'],
				'draw'   => 'type' !== $field['modes'],
				'type'   => 'draw' !== $field['modes'],
				'height' => (int) $field['height'],
			],
		];
	}

	/**
	 * Whether a value is a signature drawn (a PNG data URL) rather than a name typed
	 *
	 * @param mixed $value Value
	 *
	 * @return bool
	 */
	public static function is_image( $value ) {
		return is_string( $value ) && 0 === strpos( $value, 'data:image/png;base64,' );
	}

	/**
	 * The PNG of a signature drawn, '' for a name typed or anything not a PNG of a sane size
	 *
	 * @param mixed $value Value
	 *
	 * @return string Binary
	 */
	public static function png( $value ) {
		if ( !self::is_image( $value ) || strlen( $value ) > self::MAX_BYTES * 4 / 3 + 64 ) {
			return '';
		}

		$png = base64_decode( substr( $value, 22 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- a canvas's PNG
		// The PNG signature, and a size PHP reads without GD
		$size = is_string( $png ) && strlen( $png ) <= self::MAX_BYTES && 0 === strpos( $png, "\x89PNG\r\n\x1a\n" ) ? @getimagesizefromstring( $png ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a bad image is just refused

		return $size && IMAGETYPE_PNG === $size[2] && $size[0] <= self::MAX_SIDE && $size[1] <= self::MAX_SIDE ? $png : '';
	}

	// A PNG kept as it is (written again from its bytes), a name typed as text
	public function value( $raw, array $field ) {
		if ( !is_scalar( $raw ) ) {
			return '';
		}

		$raw = trim( (string) $raw );

		if ( self::is_image( $raw ) ) {
			$png = self::png( $raw );

			// Not readable: kept as a mark, so validate() can say so
			return '' !== $png ? 'data:image/png;base64,' . base64_encode( $png ) : 'data:image/png;base64,'; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		}

		return mb_substr( sanitize_text_field( $raw ), 0, 100 );
	}

	public function validate( $value, array $field, Submission $submission ) {
		if ( 'data:image/png;base64,' === $value ) {
			return 'invalid_signature';
		}

		return parent::validate( $value, $field, $submission );
	}

	// "Signed", or the name typed
	public function mail_value( $value, array $field, $raw = false ) {
		$value = is_scalar( $value ) ? (string) $value : '';

		if ( '' === $value ) {
			return '';
		}

		return self::is_image( $value ) ? __( 'Signed', 'remaily' ) : $value;
	}

	protected function own_info( array $field, $value = '' ) {
		return [];
	}

	public function editor_schema() {
		return [
			'modes'  => [
				'type'    => 'select',
				'label'   => __( 'How to sign', 'remaily' ),
				'options' => [
					'draw' => __( 'Draw', 'remaily' ),
					'type' => __( 'Type the name', 'remaily' ),
					'both' => __( 'Draw or type', 'remaily' ),
				],
				'help'    => __( 'A name typed is drawn in a handwriting font, so it comes as an image too.', 'remaily' ),
			],
			'height' => [ 'type' => 'number', 'min' => 100, 'max' => 400, 'label' => __( 'Pad height (px)', 'remaily' ) ],
		];
	}
}
