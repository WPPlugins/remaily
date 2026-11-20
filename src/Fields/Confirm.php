<?php

namespace VLT\Remaily\Fields;

use VLT\Remaily\Forms\Form;
use VLT\Remaily\Submission\Submission;

if ( !defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * "Type it again": a second input that must match another field (the form's first email by default); checked in the
 * browser and on the server, never sent
 */
class Confirm extends Email {
	public function type() {
		return 'confirm';
	}

	public function label() {
		return __( 'Confirm', 'remaily' );
	}

	public function tip() {
		return __( 'Asks visitors to type an address again, so a typo doesn\'t lose your answer. It must match the field you pick, and it isn\'t sent.', 'remaily' );
	}

	public function menu() {
		return 'more';
	}

	public function summary() {
		return __( 'Type the email again, checked against the first', 'remaily' );
	}

	// Checked, never sent or kept
	public function submits() {
		return false;
	}

	public function checks() {
		return true;
	}

	protected function own_defaults() {
		return [
			// Empty: the form's first email field
			'source'       => '',
			'autocomplete' => 'off',
		];
	}

	/**
	 * The field it must match
	 *
	 * @param array $field Settings
	 * @param Form  $form  Form
	 *
	 * @return string Field name, '' for none
	 */
	public static function source( array $field, Form $form ) {
		if ( '' !== (string) $field['source'] && $form->field( $field['source'] ) ) {
			return (string) $field['source'];
		}

		foreach ( $form->fields() as $name => $other ) {
			if ( 'email' === $other['type'] ) {
				return (string) $name;
			}
		}

		return '';
	}

	public function control( array $field, array $ctx ) {
		$source = self::source( $field, $ctx['form'] );
		$type   = $source ? ( $ctx['form']->field( $source )['type'] ?? 'email' ) : 'email';
		// Never filled back in: it's typed again
		$html = parent::control( $field, [ 'value' => '' ] + $ctx );
		// The field it repeats, for the check in the browser (form.js)
		$html = (string) preg_replace( '/^<input\b/', '<input data-remaily-match="' . esc_attr( $source ) . '"', $html, 1 );

		// The same kind of input as the field it repeats (an email, a phone number…)
		return 'email' === $type ? $html : (string) preg_replace( '/\stype="email"/', ' type="' . ( 'tel' === $type ? 'tel' : 'text' ) . '"', $html, 1 );
	}

	public function messages() {
		return [
			'confirm_mismatch' => [ 'label' => __( 'Typed again differently', 'remaily' ), 'default' => __( 'This doesn\'t match. Please type it again.', 'remaily' ) ],
		];
	}

	public function validate( $value, array $field, Submission $submission ) {
		$typed  = trim( (string) ( is_scalar( $submission->raw( $field['name'] ) ) ? $submission->raw( $field['name'] ) : '' ) );
		$source = self::source( $field, $submission->form() );
		$other  = $source ? trim( (string) ( is_scalar( $submission->posted( $source ) ) ? $submission->posted( $source ) : '' ) ) : '';

		if ( '' === $typed ) {
			return !empty( $field['required'] ) ? 'required' : ( '' !== $other ? 'confirm_mismatch' : '' );
		}

		// Addresses match whatever the case
		return 0 === strcasecmp( $typed, $other ) ? '' : 'confirm_mismatch';
	}

	public function editor_schema() {
		return [
			'source'      => [ 'type' => 'field', 'label' => __( 'Must match', 'remaily' ), 'help' => __( 'The field typed again. Empty: the form\'s first email field.', 'remaily' ) ],
			'placeholder' => [ 'type' => 'text', 'label' => __( 'Placeholder', 'remaily' ), 'help' => __( 'Such as: Type your email again.', 'remaily' ) ],
		];
	}
}
