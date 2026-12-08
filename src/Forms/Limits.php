<?php

namespace VLT\Remaily\Forms;

use VLT\Remaily\Core\Messages;
use VLT\Remaily\Entries\Entries;

if ( !defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Open and close (Advanced → Open and close): a form shown and taken from a date, until a date, or until it has so
 * many entries. Goes through remaily_form_closed, so it holds both where the form is shown and where it's sent.
 */
class Limits {
	/**
	 * Init
	 */
	public static function init() {
		add_filter( 'remaily_form_closed', [ __CLASS__, 'closed' ], 5, 2 );
	}

	/**
	 * The message of a form not open yet, closed or full; '' while it's open
	 *
	 * @param string $message Message so far
	 * @param Form   $form    Form
	 *
	 * @return string
	 */
	public static function closed( $message, Form $form ) {
		if ( '' !== (string) $message ) {
			return $message;
		}

		$settings = $form->config()['settings'];
		$now      = time();
		$from     = self::time( $settings['open_from'] ?? '' );
		$until    = self::time( $settings['close_at'] ?? '' );

		if ( $from && $now < $from ) {
			return str_replace( '{date}', wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $from ), Messages::get( $form, 'form_not_open' ) );
		}

		if ( $until && $now >= $until ) {
			return Messages::get( $form, 'form_closed' );
		}

		if ( self::left( $form ) === 0 ) {
			return Messages::get( $form, 'form_full' );
		}

		return '';
	}

	/**
	 * Places left: entries still taken under the form's limit, null with no limit
	 *
	 * @param Form $form Form
	 *
	 * @return int|null
	 */
	public static function left( Form $form ) {
		$settings = $form->config()['settings'];
		$max      = (int) ( $settings['max_entries'] ?? 0 );

		// The limit counts saved entries: none are saved without Save entries
		if ( !$max || empty( $settings['store_entries'] ) ) {
			return null;
		}

		return max( 0, $max - Entries::count( $form->id() ) );
	}

	/**
	 * A setting's date as a timestamp, in the site's time zone; 0 for none
	 *
	 * @param string $time Y-m-d\TH:i
	 *
	 * @return int
	 */
	private static function time( $time ) {
		if ( '' === (string) $time ) {
			return 0;
		}

		$date = date_create_immutable( (string) $time, wp_timezone() );

		return $date ? $date->getTimestamp() : 0;
	}
}
