<?php

namespace VLT\Remaily\Front;

use VLT\Remaily\Fields\Field;

if ( !defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Values from the visit, as {tokens} in the texts a form's author writes (a field's default value and placeholder, a
 * button's label, an acceptance text, the form's markup): the URL, a POST, the shortcode, the page (its custom field,
 * title, address, ID), the site (title, address, admin email, today's date) or the logged-in user.
 *
 *     {page_title}   {get:ref}   {get:ref|direct}   {user_first_name|friend}
 *
 * After a colon, the name a source reads (the field's own name without one); after |, what goes in when it is empty.
 * Never in what visitors type: a visitor's {admin_email} stays as typed
 */
class Defaults {
	// Sources read under a name ({get:ref}): the field's own name without one
	const NAMED = [ 'get', 'post', 'shortcode', 'post_meta' ];

	/**
	 * The sources the sidebar offers
	 *
	 * @return array [ id => label ]
	 */
	public static function sources() {
		return (array) apply_filters( 'remaily_default_sources', [
			'get'               => __( 'URL parameter (?name=…)', 'remaily' ),
			'post'              => __( 'Data posted to the page', 'remaily' ),
			'shortcode'         => __( 'Shortcode attribute', 'remaily' ),
			'post_meta'         => __( 'Custom field of the page', 'remaily' ),
			'page_title'        => __( 'Page title', 'remaily' ),
			'page_url'          => __( 'Page address', 'remaily' ),
			'page_id'           => __( 'Page ID', 'remaily' ),
			'site_title'        => __( 'Site title', 'remaily' ),
			'site_url'          => __( 'Site address', 'remaily' ),
			'admin_email'       => __( 'Admin email', 'remaily' ),
			'date'              => __( 'Today\'s date', 'remaily' ),
			'user_email'        => __( 'Email', 'remaily' ),
			'user_display_name' => __( 'Display name', 'remaily' ),
			'user_first_name'   => __( 'First name', 'remaily' ),
			'user_last_name'    => __( 'Last name', 'remaily' ),
			'user_nickname'     => __( 'Nickname', 'remaily' ),
			'user_login'        => __( 'Username', 'remaily' ),
			'user_url'          => __( 'Website', 'remaily' ),
		] );
	}

	/**
	 * Where each source goes in the editor's menu: [ id => group label ]; a source of a filter's own goes under "More"
	 *
	 * @return array
	 */
	public static function groups() {
		$groups = [];

		foreach ( array_keys( self::sources() ) as $id ) {
			if ( '' === $id ) {
				continue;
			}

			if ( 0 === strpos( $id, 'user_' ) ) {
				$groups[ $id ] = __( 'Logged-in user', 'remaily' );
			} elseif ( in_array( $id, [ 'site_title', 'site_url', 'admin_email', 'date' ], true ) ) {
				$groups[ $id ] = __( 'Site', 'remaily' );
			} elseif ( in_array( $id, [ 'get', 'post', 'shortcode', 'post_meta', 'page_title', 'page_url', 'page_id' ], true ) ) {
				$groups[ $id ] = __( 'The link and the page', 'remaily' );
			} else {
				$groups[ $id ] = __( 'More', 'remaily' );
			}
		}

		return $groups;
	}

	/**
	 * A text's {tokens} filled in; a token of no source stays as written
	 *
	 * @param mixed $text   The author's text
	 * @param array $field  The field it belongs to ('name', 'type'); [] for the form's markup
	 * @param array $atts   The shortcode's attributes
	 * @param bool  $escape Escape the values, for HTML
	 *
	 * @return mixed
	 */
	public static function expand( $text, array $field = [], array $atts = [], $escape = false ) {
		if ( !is_string( $text ) || false === strpos( $text, '{' ) ) {
			return $text;
		}

		$sources = self::sources();

		return (string) preg_replace_callback(
			'/\{([a-z][a-z0-9_]*)(?::([A-Za-z0-9_.-]+))?(?:\|([^{}]*))?\}/',
			static function ( $m ) use ( $sources, $field, $atts, $escape ) {
				if ( '' === $m[1] || !isset( $sources[ $m[1] ] ) ) {
					return $m[0];
				}

				$value = self::clean( self::resolve( $m[1], ( $m[2] ?? '' ) ?: (string) ( $field['name'] ?? '' ), $field, $atts ) );
				$value = is_array( $value ) ? implode( ', ', $value ) : $value;
				$value = '' === $value ? (string) ( $m[3] ?? '' ) : $value;

				return $escape ? esc_html( $value ) : $value;
			},
			$text
		);
	}

	/**
	 * The token of a source, as a value the author wrote: a form of Re:Maily 1.0.0's "Fill from", a CF7 default:get
	 *
	 * @param string $from     Source
	 * @param string $key      The name it reads ('': the field's)
	 * @param string $fallback What goes in when it is empty
	 *
	 * @return string
	 */
	public static function token( $from, $key = '', $fallback = '' ) {
		$fallback = str_replace( [ '{', '}' ], '', (string) $fallback );

		return '{' . $from . ( '' !== (string) $key && in_array( $from, self::NAMED, true ) ? ':' . $key : '' ) . ( '' !== $fallback ? '|' . $fallback : '' ) . '}';
	}

	/**
	 * A tokens' list for the editor's { } menu: [ token => label ]
	 *
	 * @param string $name The field's name, read by a named source
	 *
	 * @return array
	 */
	public static function tokens( $name = 'name' ) {
		$groups = self::groups();
		$tokens = [];

		foreach ( self::sources() as $id => $label ) {
			if ( '' === $id ) {
				continue;
			}

			$token            = '{' . $id . ( in_array( $id, self::NAMED, true ) ? ':' . $name : '' ) . '}';
			$tokens[ $token ] = 0 === strpos( $id, 'user_' ) ? $groups[ $id ] . ': ' . $label : $label;
		}

		return $tokens;
	}

	/**
	 * A source's value, as the visit gives it
	 *
	 * @param string $from  Source
	 * @param string $key   The name it reads
	 * @param array  $field Field
	 * @param array  $atts  The shortcode's attributes
	 *
	 * @return mixed
	 */
	private static function resolve( $from, $key, array $field, array $atts ) {
		$value = '';

		// phpcs:disable WordPress.Security.NonceVerification -- read to fill a field, as a link or another form asks
		switch ( $from ) {
			case 'get':
				$value = isset( $_GET[ $key ] ) ? wp_unslash( $_GET[ $key ] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cleaned below
				break;

			case 'post':
				// Not Remaily's own POST: a form sent without the script shows what was posted anyway
				$value = isset( $_POST[ $key ] ) && !isset( $_POST['_remaily_form'] ) ? wp_unslash( $_POST[ $key ] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cleaned below
				break;

			case 'shortcode':
				// WordPress lowercases attribute names
				$value = $atts[ strtolower( $key ) ] ?? '';
				break;

			case 'post_meta':
				$post  = get_queried_object_id();
				$value = $post && !is_protected_meta( $key, 'post' ) ? get_post_meta( $post, $key, true ) : '';
				break;

			case 'page_title':
				$value = get_queried_object_id() ? get_the_title( get_queried_object_id() ) : '';
				break;

			case 'page_url':
				$value = get_queried_object_id() ? (string) get_permalink( get_queried_object_id() ) : '';
				break;

			case 'page_id':
				$value = get_queried_object_id() ? (string) get_queried_object_id() : '';
				break;

			case 'site_title':
				$value = get_bloginfo( 'name' );
				break;

			case 'site_url':
				$value = home_url( '/' );
				break;

			case 'admin_email':
				$value = (string) get_option( 'admin_email' );
				break;

			case 'date':
				// As the field takes it: a date field's, a time field's, else as the site writes dates
				$type  = (string) ( $field['type'] ?? '' );
				$value = 'date' === $type ? current_time( 'Y-m-d' ) : ( 'time' === $type ? current_time( 'H:i' ) : date_i18n( (string) get_option( 'date_format' ) ) );
				break;

			case '':
				break;

			default:
				if ( 0 === strpos( $from, 'user_' ) && is_user_logged_in() ) {
					// user_email, user_login and user_url are named so on the user; the others without "user_"
					$value = wp_get_current_user()->get( in_array( $from, [ 'user_email', 'user_login', 'user_url' ], true ) ? $from : substr( $from, 5 ) );
				}
		}
		// phpcs:enable

		return apply_filters( 'remaily_default_value', $value, $field, $from, $key );
	}

	/**
	 * A value as text, or a list of texts
	 *
	 * @param mixed $value Value
	 *
	 * @return string|string[]
	 */
	private static function clean( $value ) {
		return is_array( $value ) ? array_values( array_filter( array_map( 'sanitize_text_field', array_filter( $value, 'is_scalar' ) ), 'strlen' ) ) : sanitize_text_field( is_scalar( $value ) ? (string) $value : '' );
	}
}
