<?php

namespace VLT\Remaily\Core;

use VLT\Remaily\Admin\Settings;

if ( !defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The settings' secrets (payment keys, captcha secrets, add-ons' API keys) kept by WordPress's Secrets API (7.2+),
 * encrypted with WP_SECRETS_KEY, instead of as plain text in remaily_settings.
 *
 * A secret control's value goes to wp_set_secret( 'remaily/{its path}' ) when the settings are saved, and the option
 * keeps a mark in its place ("wp-secret:remaily/payments-stripe-secret"). Every read of the option gets the values
 * back (option_remaily_settings), so Re:Maily and its add-ons read their keys as before, wherever they read them.
 *
 * Where the Secrets API can't keep it (WordPress before 7.2, or no WP_SECRETS_KEY yet) the value stays in the option
 * as it always did, and moves into the Secrets API on a later visit once it can.
 */
class Secrets {
	// What the option keeps in a secret's place
	const MARK = 'wp-secret:';

	// The secrets' namespace
	const SPACE = 'remaily';

	// Last time plain secrets were looked for, to move them
	const CHECKED = 'remaily_secrets_checked';

	/**
	 * Secrets read in this request, by name
	 *
	 * @var array
	 */
	private static $read = [];

	/**
	 * Init
	 */
	public static function init() {
		add_filter( 'option_' . Settings::OPTION, [ __CLASS__, 'reveal' ] );
		add_action( 'admin_init', [ __CLASS__, 'migrate' ] );
	}

	/**
	 * Whether WordPress has the Secrets API
	 *
	 * @return bool
	 */
	public static function available() {
		return function_exists( 'wp_set_secret' ) && function_exists( 'wp_get_secret' );
	}

	/**
	 * Whether this site keeps the keys encrypted: on, no-key (7.2 without WP_SECRETS_KEY) or old-wp (before 7.2)
	 *
	 * @return string
	 */
	public static function state() {
		if ( !self::available() ) {
			return 'old-wp';
		}

		return defined( 'WP_SECRETS_KEY' ) && '' !== (string) WP_SECRETS_KEY ? 'on' : 'no-key';
	}

	/**
	 * The state as a badge: [ label, tone, what to do, where, the link's words ]
	 *
	 * @return array
	 */
	public static function badge() {
		$state = self::state();

		if ( 'on' === $state ) {
			return [ __( 'Keys encrypted', 'remaily' ), 'success', __( 'Keys are kept encrypted by WordPress\'s Secrets API.', 'remaily' ), '' ];
		}

		if ( 'no-key' === $state ) {
			return [ __( 'Keys not encrypted', 'remaily' ), 'warning', __( 'The keys on this tab are kept as plain text in the database. Add WP_SECRETS_KEY to wp-config.php to keep them encrypted; Site Health shows how.', 'remaily' ), admin_url( 'site-health.php' ), __( 'Open Site Health', 'remaily' ) ];
		}

		return [ __( 'Keys not encrypted', 'remaily' ), 'warning', __( 'The keys on this tab are kept as plain text in the database. Update WordPress to 7.2 or later to keep them encrypted: they move there on their own.', 'remaily' ), current_user_can( 'update_core' ) ? admin_url( 'update-core.php' ) : '', __( 'Update WordPress', 'remaily' ) ];
	}

	/**
	 * A setting's secret name: remaily/payments-stripe-secret for payments.stripe.secret
	 *
	 * @param string $path Dotted path
	 *
	 * @return string
	 */
	public static function name( $path ) {
		return self::SPACE . '/' . trim( (string) preg_replace( '/[^a-z0-9_]+/', '-', strtolower( (string) $path ) ), '-_' );
	}

	/**
	 * Keep the secrets of saved settings in the Secrets API, their marks in the values
	 *
	 * @param array    $values Settings about to be saved
	 * @param string[] $paths  Dotted paths of the secret controls
	 *
	 * @return array
	 */
	public static function protect( array $values, array $paths ) {
		if ( !self::available() ) {
			return $values;
		}

		foreach ( $paths as $path ) {
			$keys  = explode( '.', $path );
			$value = Controls::pick( $values, $path, null );

			if ( !is_string( $value ) || self::is_mark( $value ) ) {
				continue;
			}

			$name = self::name( $path );

			// Emptied: gone from the Secrets API too
			if ( '' === $value ) {
				wp_delete_secret( $name );
				unset( self::$read[ $name ] );
				continue;
			}

			// Unchanged: not written again, which would make a new version of it
			if ( self::get( $name ) !== $value ) {
				$set = wp_set_secret( $name, $value );

				// Not kept (no WP_SECRETS_KEY yet): the value stays as it was, in the option
				if ( is_wp_error( $set ) ) {
					continue;
				}

				self::$read[ $name ] = $value;
			}

			$values = self::put( $values, $keys, self::MARK . $name );
		}

		return $values;
	}

	/**
	 * Keep one value of an option of one's own (an add-on's token) in the Secrets API
	 *
	 * @param string $key   Its name in Re:Maily's namespace, such as google-sheets-refresh
	 * @param string $value Value
	 *
	 * @return string What to store in the option: its mark, or the value itself where the Secrets API can't keep it
	 */
	public static function keep( $key, $value ) {
		$value = (string) $value;
		$name  = self::name( $key );

		if ( '' === $value || !self::available() ) {
			return $value;
		}

		if ( self::get( $name ) !== $value && is_wp_error( wp_set_secret( $name, $value ) ) ) {
			return $value;
		}

		self::$read[ $name ] = $value;

		return self::MARK . $name;
	}

	/**
	 * A value stored with keep(): the secret for its mark, a plain value as it is
	 *
	 * @param mixed $stored What the option holds
	 *
	 * @return string '' for a mark whose secret is gone
	 */
	public static function open( $stored ) {
		$stored = (string) $stored;

		return self::is_mark( $stored ) ? (string) self::get( substr( $stored, strlen( self::MARK ) ) ) : $stored;
	}

	/**
	 * Delete a value kept with keep()
	 *
	 * @param string $key Its name in Re:Maily's namespace
	 */
	public static function forget( $key ) {
		$name = self::name( $key );

		unset( self::$read[ $name ] );

		if ( function_exists( 'wp_delete_secret' ) ) {
			wp_delete_secret( $name );
		}
	}

	/**
	 * Whether a stored value is plain where the Secrets API could keep it: worth moving
	 *
	 * @param mixed $stored What the option holds
	 *
	 * @return bool
	 */
	public static function movable( $stored ) {
		return self::available() && is_string( $stored ) && '' !== $stored && !self::is_mark( $stored );
	}

	/**
	 * The option with its secrets in place of their marks (option_remaily_settings)
	 *
	 * @param mixed $values The option
	 *
	 * @return mixed
	 */
	public static function reveal( $values ) {
		if ( !is_array( $values ) ) {
			return $values;
		}

		array_walk_recursive( $values, static function ( &$value ) {
			if ( is_string( $value ) && self::is_mark( $value ) ) {
				// A mark without its secret (WordPress before 7.2 again, a key gone): not set up, never the mark
				$value = (string) self::get( substr( $value, strlen( self::MARK ) ) );
			}
		} );

		return $values;
	}

	/**
	 * Move the secrets still in the option into the Secrets API, once it can take them: on the first visit to the
	 * admin after WordPress 7.2, or after WP_SECRETS_KEY is added; looked for at most hourly
	 */
	public static function migrate() {
		if ( !self::available() || !current_user_can( 'manage_options' ) || get_transient( self::CHECKED ) ) {
			return;
		}

		set_transient( self::CHECKED, 1, HOUR_IN_SECONDS );

		remove_filter( 'option_' . Settings::OPTION, [ __CLASS__, 'reveal' ] );
		$raw = get_option( Settings::OPTION, [] );
		add_filter( 'option_' . Settings::OPTION, [ __CLASS__, 'reveal' ] );

		if ( !is_array( $raw ) ) {
			return;
		}

		$paths = Settings::page()->secret_paths();
		$plain = array_filter( $paths, static function ( $path ) use ( $raw ) {
			$value = Controls::pick( $raw, $path, '' );

			return is_string( $value ) && '' !== $value && !self::is_mark( $value );
		} );

		if ( !$plain ) {
			return;
		}

		$protected = self::protect( $raw, $plain );

		// The settings' own sanitizing keeps the marks: a mark is never a secret's mask
		if ( $protected !== $raw ) {
			update_option( Settings::OPTION, $protected );
		}
	}

	/**
	 * A secret's value, read once per request
	 *
	 * @param string $name Secret name
	 *
	 * @return string|null Null when there is none, or it can't be read
	 */
	private static function get( $name ) {
		if ( !array_key_exists( $name, self::$read ) ) {
			$secret = self::available() ? wp_get_secret( $name ) : null;
			$value  = $secret instanceof \WP_Secret ? $secret->reveal() : null;

			self::$read[ $name ] = is_string( $value ) ? $value : null;
		}

		return self::$read[ $name ];
	}

	/**
	 * Whether a stored value is a secret's mark
	 *
	 * @param string $value Value
	 *
	 * @return bool
	 */
	private static function is_mark( $value ) {
		return 0 === strpos( $value, self::MARK . self::SPACE . '/' );
	}

	/**
	 * Set a nested value
	 *
	 * @param array    $values Values
	 * @param string[] $keys   Its keys
	 * @param mixed    $value  Value
	 *
	 * @return array
	 */
	private static function put( array $values, array $keys, $value ) {
		$key = array_shift( $keys );

		$values[ $key ] = $keys ? self::put( (array) ( $values[ $key ] ?? [] ), $keys, $value ) : $value;

		return $values;
	}
}
