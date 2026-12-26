<?php

namespace VLT\Remaily\Core;

use VLT\Remaily\Addons\Addons;
use VLT\Remaily\Fields\FieldRegistry;
use VLT\Remaily\Forms\Repeater;
use VLT\Remaily\Forms\Template;

if ( !defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A form's settings (_remaily_config): fields, groups, mails, messages, settings
 *
 * Read through get(): upgraded, merged with the defaults. Saved through save(): sanitized.
 */
class Config {
	const META = '_remaily_config';

	const VERSION = 2;

	const OPERATORS = [ 'is', 'is_not', 'contains', 'not_contains', 'empty', 'not_empty', 'gt', 'lt' ];

	/**
	 * Defaults of a form
	 *
	 * @return array
	 */
	public static function defaults() {
		$defaults = [
			'version'  => self::VERSION,
			'fields'   => [],
			'groups'   => [],
			'mail'     => self::mail_defaults(),
			'mail_2'   => [ 'active' => false ] + self::mail_defaults(),
			'messages' => [],
			'settings' => [
				'style'            => 'default',
				'store_entries'    => true,
				'redirect'         => '',
				// The success message fades out after a few seconds (form.js)
				'hide_success'     => false,
				// What the visitor types is kept in their browser until the form is sent (draft.js)
				'keep_draft'       => false,
				'class'            => '',
				// Browser autofill of the fields
				'autocomplete'     => true,
				// Fields are checked, nothing is sent or saved, the visitor sees "sent"
				'demo'             => false,
				// No mail; the entry is still saved
				'skip_mail'        => false,
				// Shown and accepted for logged-in users only
				'subscribers_only' => false,
				// Open and close (Forms\Limits): site-time dates as Y-m-d\TH:i, '' none; entries taken, 0 any number
				'open_from'        => '',
				'close_at'         => '',
				'max_entries'      => 0,
				// The captcha it runs (Spam\Captcha::of()): '' those Settings → Spam runs on every form, 'none', or one by its ID
				'captcha'          => '',
				// Addresses each message is posted to as JSON (Integrations\Webhooks)
				'webhooks'         => [],
				// The CSS and JavaScript tabs: "selector" is this form's wrapper
				'css'              => '',
				'js'               => '',
			],
			// The values of the editor's tabs of add-ons: [ tab => values ] (Addons\Addons::form_tabs())
			'addons'   => Addons::form_defaults(),
			// The values of the Style tab (remaily_style_controls), printed as the form's CSS
			'style'    => Addons::style_defaults(),
		];

		return (array) apply_filters( 'remaily_config_defaults', $defaults );
	}

	/**
	 * Defaults of one mail
	 *
	 * @return array
	 */
	public static function mail_defaults() {
		return [
			'to'          => '[_site_admin_email]',
			'from'        => '[_site_title] <' . self::from_address() . '>',
			'subject'     => '[_site_title]',
			'headers'     => '',
			'body'        => '',
			'html'        => true,
			'attachments' => '',
		];
	}

	/**
	 * The address forms send from: the SMTP plugin's sender, or one on the site's own domain
	 *
	 * @return string
	 */
	public static function from_address() {
		return \VLT\Remaily\Mail\Smtp::from() ?: \VLT\Remaily\Mail\Smtp::wp_default();
	}

	/**
	 * A form's settings, upgraded and merged with the defaults
	 *
	 * @param int $post_id Form ID
	 *
	 * @return array
	 */
	public static function get( $post_id ) {
		$stored = json_decode( (string) get_post_meta( $post_id, self::META, true ), true );

		return self::merge( self::defaults(), self::upgrade( is_array( $stored ) ? $stored : [] ) );
	}

	/**
	 * Save a form's settings
	 *
	 * @param int   $post_id Form ID
	 * @param array $config  Settings
	 */
	public static function save( $post_id, array $config ) {
		// Webhooks send visitors' messages to other servers: only those who manage the site set them
		if ( !current_user_can( 'manage_options' ) ) {
			$config['settings']['webhooks'] = self::get( $post_id )['settings']['webhooks'];
		}

		// JavaScript runs for every visitor: only those trusted with any markup write it
		if ( !current_user_can( 'unfiltered_html' ) ) {
			$config['settings']['js'] = self::get( $post_id )['settings']['js'];
		}

		// From another site (an import, pasted form code): its images by this site's copies; the list isn't kept
		if ( !empty( $config['media'] ) ) {
			$config = Addons::local_media( $config, (array) json_decode( (string) wp_json_encode( $config['media'] ), true ) );
		}

		$clean = self::sanitize( $config );

		// Add-ons that are off or gone keep what was saved for them, and so do read-only ones (by their own word)
		$saved  = json_decode( (string) get_post_meta( $post_id, self::META, true ), true );
		$saved  = self::upgrade( is_array( $saved ) ? $saved : [] );
		$stored = (array) ( $saved['addons'] ?? [] );

		// No Style tab now (its theme switched off): what was set stays for when it's back
		if ( !isset( Addons::form_tabs()[ Addons::STYLE ] ) && !empty( $saved['style'] ) ) {
			$clean['style'] = $saved['style'];
		}

		$clean['style'] = (object) $clean['style'];

		foreach ( $stored as $slug => $values ) {
			if ( !isset( $clean['addons'][ $slug ] ) ) {
				$clean['addons'][ $slug ] = $values;
			}
		}

		foreach ( array_keys( $clean['addons'] ) as $slug ) {
			if ( '' !== Addons::readonly( (string) ( Addons::form_tabs()[ $slug ]['addon'] ?? $slug ) ) ) {
				if ( isset( $stored[ $slug ] ) ) {
					$clean['addons'][ $slug ] = $stored[ $slug ];
				} else {
					unset( $clean['addons'][ $slug ] );
				}
			}
		}

		$clean['addons'] = (object) $clean['addons'];

		update_post_meta( $post_id, self::META, wp_slash( wp_json_encode( $clean ) ) );
	}

	/**
	 * Run the upgrade steps a stored config hasn't had
	 *
	 * @param array $config Stored settings
	 *
	 * @return array
	 */
	public static function upgrade( array $config ) {
		$version = (int) ( $config['version'] ?? self::VERSION );

		// [ version => callable ]
		$steps = [
			// 2 (Re:Maily 1.0.1): "Fill from" becomes a {token} in the default value, the old default after its |
			2 => static function ( array $config ) {
				foreach ( (array) ( $config['fields'] ?? [] ) as $name => $field ) {
					if ( is_array( $field ) && !empty( $field['default_from'] ) && is_string( $field['default_from'] ) ) {
						$default = is_array( $field['default'] ?? '' ) ? implode( ', ', $field['default'] ) : (string) ( $field['default'] ?? '' );

						$config['fields'][ $name ]['default'] = \VLT\Remaily\Front\Defaults::token( $field['default_from'], (string) ( $field['default_key'] ?? '' ), $default );
					}

					unset( $config['fields'][ $name ]['default_from'], $config['fields'][ $name ]['default_key'] );
				}

				return $config;
			},
		];

		foreach ( (array) apply_filters( 'remaily_config_upgrades', $steps ) as $step_version => $step ) {
			if ( $step_version > $version && is_callable( $step ) ) {
				$config = (array) $step( $config );
			}
		}

		$config['version'] = self::VERSION;

		return $config;
	}

	/**
	 * Keyed arrays merged, lists replaced
	 *
	 * @param array $defaults Defaults
	 * @param array $config   Values
	 *
	 * @return array
	 */
	public static function merge( array $defaults, array $config ) {
		foreach ( $config as $key => $value ) {
			if ( is_array( $value ) && isset( $defaults[ $key ] ) && is_array( $defaults[ $key ] ) && $defaults[ $key ] && !wp_is_numeric_array( $defaults[ $key ] ) ) {
				$defaults[ $key ] = self::merge( $defaults[ $key ], $value );
			} else {
				$defaults[ $key ] = $value;
			}
		}

		return $defaults;
	}

	/**
	 * Clean settings from the editor
	 *
	 * @param array $config Settings
	 *
	 * @return array
	 */
	public static function sanitize( array $config ) {
		$config = self::merge( self::defaults(), $config );
		$clean  = [ 'version' => self::VERSION ];

		$clean['fields'] = [];

		foreach ( (array) $config['fields'] as $name => $field ) {
			$name = strtolower( (string) $name );
			$type = FieldRegistry::get( (string) ( $field['type'] ?? '' ) );

			if ( $type && Template::valid_name( $name ) && is_array( $field ) ) {
				$clean['fields'][ $name ] = $type->sanitize( $field );
			}
		}

		$clean['groups'] = [];

		foreach ( (array) $config['groups'] as $name => $group ) {
			$name = strtolower( (string) $name );

			if ( Template::valid_name( $name ) && is_array( $group ) ) {
				$clean['groups'][ $name ] = self::sanitize_group( $group );
			}
		}

		$clean['mail']   = self::sanitize_mail( (array) $config['mail'] );
		$clean['mail_2'] = [ 'active' => !empty( $config['mail_2']['active'] ) ] + self::sanitize_mail( (array) $config['mail_2'] );

		$clean['messages'] = [];

		foreach ( (array) $config['messages'] as $key => $message ) {
			$message = sanitize_text_field( (string) $message );

			// The defaults aren't stored, so a changed default reaches every form that kept it
			if ( '' !== $message && Messages::default( (string) $key ) !== $message ) {
				$clean['messages'][ sanitize_key( $key ) ] = $message;
			}
		}

		$settings          = (array) $config['settings'];
		$clean['settings'] = [
			'style'            => sanitize_key( (string) $settings['style'] ) ?: 'default',
			'store_entries'    => !empty( $settings['store_entries'] ),
			'redirect'         => esc_url_raw( (string) $settings['redirect'] ),
			'hide_success'     => !empty( $settings['hide_success'] ),
			'keep_draft'       => !empty( $settings['keep_draft'] ),
			'class'            => implode( ' ', array_map( 'sanitize_html_class', preg_split( '/\s+/', (string) $settings['class'], -1, PREG_SPLIT_NO_EMPTY ) ) ),
			'autocomplete'     => !empty( $settings['autocomplete'] ),
			'demo'             => !empty( $settings['demo'] ),
			'skip_mail'        => !empty( $settings['skip_mail'] ),
			'subscribers_only' => !empty( $settings['subscribers_only'] ),
			'open_from'        => self::sanitize_time( $settings['open_from'] ?? '' ),
			'close_at'         => self::sanitize_time( $settings['close_at'] ?? '' ),
			'max_entries'      => absint( $settings['max_entries'] ?? 0 ),
			'captcha'          => sanitize_key( (string) ( $settings['captcha'] ?? '' ) ),
			'webhooks'         => self::sanitize_urls( $settings['webhooks'] ),
			// Printed in a <style> and a <script>: neither may close its tag
			'css'              => (string) preg_replace( '#<\s*/?\s*style\b[^>]*>#i', '', (string) $settings['css'] ),
			'js'               => str_ireplace( '</script', '<\/script', (string) $settings['js'] ),
		];

		// Cleaned by their tabs' trees; Config::save() keeps those of add-ons not running, or read-only
		$clean['addons'] = Addons::form_sanitize( (array) $config['addons'] );
		$clean['style']  = Addons::style_sanitize( $config['style'] ?? [] );

		return (array) apply_filters( 'remaily_config_sanitize', $clean, $config );
	}

	/**
	 * A date and time as datetime-local writes it (Y-m-d\TH:i), '' when it isn't one
	 *
	 * @param mixed $time Value
	 *
	 * @return string
	 */
	private static function sanitize_time( $time ) {
		$time = is_string( $time ) ? substr( trim( $time ), 0, 16 ) : '';

		return preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $time ) ? $time : '';
	}

	/**
	 * Web addresses, one per line or a list; only http and https
	 *
	 * @param array|string $urls Addresses
	 *
	 * @return string[]
	 */
	private static function sanitize_urls( $urls ) {
		$urls = is_array( $urls ) ? $urls : preg_split( '/\s+/', (string) $urls, -1, PREG_SPLIT_NO_EMPTY );

		$clean = [];

		foreach ( $urls as $url ) {
			$url = trim( (string) $url );

			// A full http(s) address only: esc_url_raw() would make "http://words" of anything
			if ( preg_match( '~^https?://[^\s/?#]+~i', $url ) && filter_var( $url, FILTER_VALIDATE_URL ) ) {
				$clean[] = esc_url_raw( $url, [ 'http', 'https' ] );
			}
		}

		return array_values( array_unique( $clean ) );
	}

	/**
	 * Clean a group's condition and repeat
	 *
	 * @param array $group Group
	 *
	 * @return array
	 */
	private static function sanitize_group( array $group ) {
		$rules = [];

		foreach ( (array) ( $group['rules'] ?? [] ) as $rule ) {
			$op    = (string) ( $rule['op'] ?? 'is' );
			$field = strtolower( (string) ( $rule['field'] ?? '' ) );

			if ( Template::valid_name( $field ) && in_array( $op, self::OPERATORS, true ) ) {
				$rules[] = [
					'field' => $field,
					'op'    => $op,
					'value' => sanitize_text_field( (string) ( $rule['value'] ?? '' ) ),
				];
			}
		}

		$max = min( absint( $group['max'] ?? 0 ), Repeater::LIMIT );

		return [
			'action' => 'hide' === ( $group['action'] ?? '' ) ? 'hide' : 'show',
			'match'  => 'any' === ( $group['match'] ?? '' ) ? 'any' : 'all',
			'rules'  => $rules,
			// Visitors add rows of it: min rows to start with and keep, max ones (0 = up to Repeater::LIMIT)
			'repeat' => !empty( $group['repeat'] ) && empty( $group['step'] ),
			'min'    => $max ? min( absint( $group['min'] ?? 1 ), $max ) : min( absint( $group['min'] ?? 1 ), Repeater::LIMIT ),
			'max'    => $max,
			'add'    => sanitize_text_field( (string) ( $group['add'] ?? '' ) ),
			'remove' => sanitize_text_field( (string) ( $group['remove'] ?? '' ) ),
			// A page of the form (Front\Steps), with its own Next and Back words ('' = the form's messages)
			'step'   => !empty( $group['step'] ),
			// What visitors call it, for {title}, {prev_title} and {next_title} in its words
			'title'  => sanitize_text_field( (string) ( $group['title'] ?? '' ) ),
			'next'   => sanitize_text_field( (string) ( $group['next'] ?? '' ) ),
			'back'   => sanitize_text_field( (string) ( $group['back'] ?? '' ) ),
			// Its "Step {current} of {total}" ('' = the form's message)
			'progress' => sanitize_text_field( (string) ( $group['progress'] ?? '' ) ),
		];
	}

	/**
	 * Clean a mail
	 *
	 * @param array $mail Mail
	 *
	 * @return array
	 */
	private static function sanitize_mail( array $mail ) {
		$mail += self::mail_defaults();
		$body  = (string) $mail['body'];

		// Addresses keep their "Name <address>" form, so no tag stripping; they only ever go into mail headers
		$line = static fn( $text ) => trim( preg_replace( '/[\r\n\t]+/', ' ', wp_check_invalid_utf8( (string) $text ) ) );

		return [
			'to'          => $line( $mail['to'] ),
			'from'        => $line( $mail['from'] ),
			'subject'     => sanitize_text_field( (string) $mail['subject'] ),
			'headers'     => implode( "\n", array_filter( array_map( $line, preg_split( '/\R/', (string) $mail['headers'] ) ) ) ),
			'body'        => current_user_can( 'unfiltered_html' ) ? $body : wp_kses_post( $body ),
			'html'        => !empty( $mail['html'] ),
			'attachments' => sanitize_textarea_field( (string) $mail['attachments'] ),
		];
	}
}
