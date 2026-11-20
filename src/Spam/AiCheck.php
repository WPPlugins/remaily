<?php

namespace VLT\Remaily\Spam;

use VLT\Remaily\Core\Ai;
use VLT\Remaily\Submission\Submission;

if ( !defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings → Spam → Ask the AI: the site's AI (Settings → Connectors) reads a message the other
 * checks let through and says whether it's spam. When it can't answer, the message goes through: a lost customer
 * costs more than a spam mail.
 */
class AiCheck {
	/**
	 * Whether a submission is spam, as the AI reads it
	 *
	 * @param Submission $submission Submission
	 *
	 * @return bool
	 */
	public static function is_spam( Submission $submission ) {
		if ( empty( Spam::settings()['ai'] ) || !Ai::available() ) {
			return false;
		}

		$text = Ai::submission_text( $submission );

		// Too little to judge
		if ( mb_strlen( $text ) < 10 ) {
			return false;
		}

		$answer = Ai::ask( self::instruction(), $text, true, 0 );

		if ( is_wp_error( $answer ) ) {
			return false;
		}

		$data = Ai::json( $answer );

		return is_array( $data ) && true === ( $data['spam'] ?? null );
	}

	/**
	 * What the AI is asked
	 *
	 * @return string
	 */
	private static function instruction() {
		$instruction = 'You screen messages sent through the contact form of the website ' . Ai::site() . '. '
			. 'Spam is advertising, SEO, marketing or link offers, crypto and investment pitches, scams, phishing, adult content, gibberish, '
			. 'and messages sent in bulk that have nothing to do with this site. '
			. 'Questions, orders, bookings, complaints, job applications and requests from real people are not spam, even when short, rude or badly written. '
			. 'When unsure, it is not spam. '
			. 'Answer only with JSON: {"spam": true} or {"spam": false}.';

		/**
		 * What the AI is told when it checks a message for spam
		 *
		 * @param string $instruction Instruction
		 */
		return (string) apply_filters( 'remaily_ai_spam_instruction', $instruction );
	}
}
