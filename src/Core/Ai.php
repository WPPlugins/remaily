<?php

namespace VLT\Remaily\Core;

use VLT\Remaily\Api\Describe;
use VLT\Remaily\Submission\Submission;

if ( !defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The AI connected to WordPress (Settings → Connectors), as Re:Maily asks it: a spam check, an entry's summary and
 * topic, a reply's draft. Only the text people typed goes to it, never files, payments or the visit.
 */
class Ai {
	// Field types whose values are never sent: files, payments, the form's own machinery
	const SKIPPED = [ 'file', 'signature', 'payment', 'submit', 'hidden', 'captcha', 'quiz', 'acceptance', 'output', 'count' ];

	// The most of a message sent
	const LENGTH = 4000;

	/**
	 * Whether the site has an AI model that writes text
	 *
	 * @return bool
	 */
	public static function available() {
		return Describe::available();
	}

	/**
	 * Ask the model
	 *
	 * @param string $instruction What it is asked to do
	 * @param string $text        The text it works on
	 * @param bool   $json        Ask for JSON
	 * @param float  $temperature Freedom of the answer
	 *
	 * @return string|\WP_Error
	 */
	public static function ask( $instruction, $text, $json = false, $temperature = 0.2 ) {
		/**
		 * An answer given before the AI is asked (tests, a model of one's own); null asks it
		 *
		 * @param string|null $answer      Answer
		 * @param string      $instruction What it is asked to do
		 * @param string      $text        The text it works on
		 */
		$answer = apply_filters( 'remaily_pre_ai_answer', null, $instruction, $text );

		if ( null !== $answer ) {
			return (string) $answer;
		}

		if ( !self::available() ) {
			return new \WP_Error( 'remaily_ai_unavailable', __( 'Connect an AI service to WordPress in Settings → Connectors.', 'remaily' ), [ 'status' => 503 ] );
		}

		$prompt = wp_ai_client_prompt( $text )->using_system_instruction( $instruction )->using_temperature( (float) $temperature );

		if ( $json ) {
			$prompt = $prompt->as_json_response();
		}

		$answer = $prompt->generate_text();

		return is_wp_error( $answer ) ? $answer : (string) $answer;
	}

	/**
	 * A JSON answer as an array: in a code fence, or after a line of words, as some models write it
	 *
	 * @param string $answer Answer
	 *
	 * @return array|null
	 */
	public static function json( $answer ) {
		$answer = trim( (string) preg_replace( '/^```(?:json)?|```$/m', '', trim( (string) $answer ) ) );
		$data   = json_decode( $answer, true );

		if ( !is_array( $data ) && preg_match( '/\{.*\}/s', $answer, $match ) ) {
			$data = json_decode( $match[0], true );
		}

		return is_array( $data ) ? $data : null;
	}

	/**
	 * What a visitor typed in a form, a line per field: "name: value"
	 *
	 * @param Submission $submission Submission
	 *
	 * @return string
	 */
	public static function submission_text( Submission $submission ) {
		$lines = [];

		foreach ( $submission->form()->fields() as $name => $field ) {
			if ( in_array( $field['type'], self::SKIPPED, true ) ) {
				continue;
			}

			$value = trim( $submission->text( $name ) );

			if ( '' !== $value ) {
				$lines[] = $name . ': ' . $value;
			}
		}

		return mb_substr( implode( "\n", $lines ), 0, self::LENGTH );
	}

	/**
	 * What an entry keeps of a message, a line per field
	 *
	 * @param array $data The entry's values: [ name => [ 'type', 'value' ] ]
	 *
	 * @return string
	 */
	public static function entry_text( array $data ) {
		$lines = [];

		foreach ( $data as $name => $item ) {
			$value = is_array( $item ) ? trim( (string) ( $item['value'] ?? '' ) ) : '';

			if ( '' !== $value && !in_array( $item['type'] ?? '', self::SKIPPED, true ) && 0 !== strpos( (string) $name, '_' ) ) {
				$lines[] = $name . ': ' . $value;
			}
		}

		return mb_substr( implode( "\n", $lines ), 0, self::LENGTH );
	}

	/**
	 * Who the site is, for the model
	 *
	 * @return string "Site name (https://…)"
	 */
	public static function site() {
		return wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) . ' (' . home_url( '/' ) . ')';
	}
}
