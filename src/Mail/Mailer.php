<?php

namespace VLT\Remaily\Mail;

use VLT\Remaily\Front\StyleManager;
use VLT\Remaily\Submission\Submission;

if ( !defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sends a submission's mails: Mail, then Mail 2 when it is on and Mail went
 */
class Mailer {
	/**
	 * Send the mails
	 *
	 * @param Submission $submission Submission
	 *
	 * @return bool Whether Mail went
	 */
	public static function send_all( Submission $submission ) {
		// The form's "Don't send mail" setting, or REMAILY_DISABLE_MAIL for every form: the entry is still saved
		$skip = !empty( $submission->form()->config()['settings']['skip_mail'] ) || ( defined( 'REMAILY_DISABLE_MAIL' ) && REMAILY_DISABLE_MAIL );

		if ( apply_filters( 'remaily_skip_mail', $skip, $submission ) ) {
			return true;
		}

		$sent = self::send( $submission, 'mail' );

		if ( $sent && !empty( $submission->form()->config()['mail_2']['active'] ) ) {
			self::send( $submission, 'mail_2' );
		}

		return $sent;
	}

	/**
	 * Send one mail
	 *
	 * @param Submission $submission Submission
	 * @param string     $which      mail or mail_2
	 *
	 * @return bool
	 */
	public static function send( Submission $submission, $which ) {
		$mail = (array) $submission->form()->config()[ $which ];
		$html = !empty( $mail['html'] );
		$line = static fn( $text, $raw = false ) => trim( str_replace( [ "\r", "\n" ], ' ', MailTags::replace( (string) $text, $submission, false, $raw ) ) );

		// Addresses take the options' values, not their labels: To: [department] with "sales@example.com : Sales"
		$components = [
			'to'          => $line( $mail['to'], true ),
			'from'        => $line( $mail['from'] ),
			'subject'     => $line( $mail['subject'] ),
			'body'        => MailTags::replace( (string) $mail['body'], $submission, $html ),
			// One header a line; a value can't add lines
			'headers'     => array_values( array_filter( array_map( static fn( $header ) => $line( $header, true ), preg_split( '/\R/', (string) $mail['headers'] ) ), static fn( $header ) => (bool) preg_match( '/^[A-Za-z][\w-]*:\s*\S/', $header ) ) ),
			'attachments' => self::attachments( (string) $mail['attachments'], $submission ),
			'html'        => $html,
		];

		if ( $html ) {
			$components['body'] = self::html( wpautop( $components['body'] ), $components['subject'], $submission );
		}

		// REMAILY_MAIL_TO: every mail to one address (a staging site), no copies to anyone else
		if ( defined( 'REMAILY_MAIL_TO' ) && is_email( REMAILY_MAIL_TO ) ) {
			$components['to']      = REMAILY_MAIL_TO;
			$components['headers'] = array_values( array_filter( $components['headers'], static fn( $header ) => !preg_match( '/^(cc|bcc)\s*:/i', $header ) ) );
		}

		// WordPress's default sender, set before an SMTP plugin was: its own sender, which the mail service accepts
		$components['from'] = Smtp::sender( $components['from'] );

		$components = (array) apply_filters( 'remaily_mail', $components, $which, $submission );

		if ( '' === $components['to'] ) {
			return false;
		}

		$headers = $components['headers'];

		if ( '' !== $components['from'] ) {
			array_unshift( $headers, 'From: ' . $components['from'] );
		}

		if ( $components['html'] ) {
			$headers[] = 'Content-Type: text/html; charset=' . get_bloginfo( 'charset' );
		}

		return (bool) wp_mail( $components['to'], $components['subject'], $components['body'], $headers, $components['attachments'] );
	}

	/**
	 * The files of the tags listed in Attachments
	 *
	 * @param string     $text       Attachments setting
	 * @param Submission $submission Submission
	 *
	 * @return string[] Paths
	 */
	private static function attachments( $text, Submission $submission ) {
		preg_match_all( '/\[([a-zA-Z_][\w-]*)\]/', $text, $matches );

		$paths = [];

		foreach ( $matches[1] as $name ) {
			foreach ( $submission->files( $name ) as $file ) {
				if ( !empty( $file['path'] ) && is_readable( $file['path'] ) ) {
					$paths[] = $file['path'];
				}
			}
		}

		/**
		 * The files a mail carries: an add-on adds its own for a tag of its own in Attachments, such as
		 * [_entry_pdf] (remaily_attachment_tags lists it in the editor)
		 *
		 * @param string[]   $paths      Paths
		 * @param string     $text       The mail's Attachments
		 * @param Submission $submission Submission
		 */
		return (array) apply_filters( 'remaily_mail_attachments', $paths, $text, $submission );
	}

	/**
	 * An HTML body in the mail template (mail/html.php)
	 *
	 * @param string     $body       Body
	 * @param string     $subject    Subject
	 * @param Submission $submission Submission
	 *
	 * @return string
	 */
	public static function html( $body, $subject, Submission $submission ) {
		return StyleManager::render_template( 'mail/html.php', [
			'body'       => $body,
			'subject'    => $subject,
			'submission' => $submission,
		] ) ?: $body;
	}
}
