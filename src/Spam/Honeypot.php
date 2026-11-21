<?php

namespace VLT\Remaily\Spam;

use VLT\Remaily\Forms\Form;
use VLT\Remaily\Submission\Submission;

if ( !defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A text field people never see; bots that fill every field fill it too
 */
class Honeypot {
	const NAME = 'remaily_website';

	/**
	 * The field, out of sight and out of the tab order
	 *
	 * @param string $html Form markup
	 * @param Form   $form Form
	 *
	 * @return string
	 */
	public static function html( $html, Form $form ) {
		if ( !self::on( $form ) ) {
			return $html;
		}

		return $html . sprintf(
			'<div class="remaily__hp" aria-hidden="true"><label>%s <input type="text" name="%s" value="" tabindex="-1" autocomplete="off"></label></div>',
			esc_html__( 'Leave this field empty', 'remaily' ),
			esc_attr( self::NAME )
		);
	}

	/**
	 * Whether the field was filled
	 *
	 * @param Submission $submission Submission
	 *
	 * @return bool
	 */
	public static function is_spam( Submission $submission ) {
		$value = strtolower( trim( (string) $submission->raw( self::NAME ) ) );

		if ( !self::on( $submission->form() ) || '' === $value ) {
			return false;
		}

		// A browser's autofill copies a value the person typed (their name, email, site) into it: not a bot
		foreach ( $submission->posted() as $posted ) {
			if ( is_string( $posted ) && strtolower( trim( $posted ) ) === $value ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Whether the honeypot is on
	 *
	 * @param Form $form Form
	 *
	 * @return bool
	 */
	private static function on( Form $form ) {
		return !empty( Spam::settings()['honeypot'] ) && Spam::enabled( $form );
	}
}
