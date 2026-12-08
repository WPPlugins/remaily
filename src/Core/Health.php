<?php

namespace VLT\Remaily\Core;

use VLT\Remaily\Admin\Admin;
use VLT\Remaily\Admin\EntriesList;
use VLT\Remaily\Admin\Settings;
use VLT\Remaily\Api\Rest;
use VLT\Remaily\Mail\Smtp;
use VLT\Remaily\Submission\Uploads;

if ( !defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Re:Maily's tests in Tools → Site Health: whether its mail goes out, whether forms send from the site's own domain,
 * and whether uploaded files are closed to the web. WordPress tests the rest itself (cron, the Secrets API's key).
 */
class Health {
	// The last sends: [ sent, failed, error, failures in a row ]
	const LOG = 'remaily_mail_log';

	const PROBE = 'remaily-health-check.txt';

	/**
	 * The mail server's last error, while a form's mail is sent
	 *
	 * @var string
	 */
	private static $error = '';

	/**
	 * Init
	 */
	public static function init() {
		add_filter( 'site_status_tests', [ __CLASS__, 'tests' ] );
		add_action( 'rest_api_init', [ __CLASS__, 'route' ] );
		add_action( 'wp_mail_failed', static function ( $error ) {
			self::$error = is_wp_error( $error ) ? $error->get_error_message() : '';
		} );
		add_action( 'remaily_mail_sent', static fn() => self::log( true ) );
		add_action( 'remaily_mail_failed', static fn() => self::log( false ) );
	}

	/**
	 * Keep the outcome of a form's mail (a message sent again too)
	 *
	 * @param bool $sent Sent
	 */
	public static function log( $sent ) {
		$log = self::read();

		if ( $sent ) {
			$log['sent']     = time();
			$log['failures'] = 0;
		} else {
			$log['failed']   = time();
			$log['error']    = sanitize_text_field( self::$error );
			$log['failures'] = (int) $log['failures'] + 1;
		}

		update_option( self::LOG, $log, false );
		self::$error = '';
	}

	/**
	 * The kept outcomes: when mail last went and last failed, the server's last error, failures in a row
	 *
	 * @return array [ 'sent', 'failed', 'error', 'failures' ]
	 */
	public static function read() {
		return wp_parse_args( (array) get_option( self::LOG, [] ), [ 'sent' => 0, 'failed' => 0, 'error' => '', 'failures' => 0 ] );
	}

	/**
	 * The tests
	 *
	 * @param array $tests Site Health's tests
	 *
	 * @return array
	 */
	public static function tests( $tests ) {
		$tests['direct']['remaily_mail']      = [ 'label' => __( 'Re:Maily mail is sent', 'remaily' ), 'test' => [ __CLASS__, 'test_mail' ] ];
		$tests['direct']['remaily_mail_from'] = [ 'label' => __( 'Re:Maily forms send from your domain', 'remaily' ), 'test' => [ __CLASS__, 'test_from' ] ];
		$tests['async']['remaily_uploads']    = [
			'label'             => __( 'Files sent with Re:Maily forms are closed to the web', 'remaily' ),
			'test'              => rest_url( Rest::NS . '/health/uploads' ),
			'has_rest'          => true,
			'async_direct_test' => [ __CLASS__, 'test_uploads' ],
		];

		return $tests;
	}

	/**
	 * The uploads test's route, as Site Health asks it
	 */
	public static function route() {
		register_rest_route( Rest::NS, '/health/uploads', [
			'methods'             => 'GET',
			'callback'            => static fn() => rest_ensure_response( self::test_uploads() ),
			'permission_callback' => static fn() => current_user_can( 'view_site_health_checks' ),
		] );
	}

	/**
	 * Whether the forms' mail goes out
	 *
	 * @return array
	 */
	public static function test_mail() {
		$log    = self::read();
		$result = self::result( 'remaily_mail', __( 'Re:Maily mail is sent', 'remaily' ), 'good', __( 'The last message sent with a form was mailed to you.', 'remaily' ) );

		if ( !$log['sent'] && !$log['failed'] ) {
			$result['description'] = self::p( __( 'No form has sent a message yet. Send one to yourself to make sure it arrives.', 'remaily' ) );

			return $result;
		}

		if ( $log['failures'] > 0 ) {
			$result['status']      = $log['failures'] >= 3 || !$log['sent'] ? 'critical' : 'recommended';
			$result['label']       = __( 'Re:Maily mail is not being sent', 'remaily' );
			$result['description'] = self::p( sprintf(
				/* translators: 1: number of messages, 2: time ago */
				_n( 'The last %1$d message, sent %2$s ago, was not mailed.', 'The last %1$d messages were not mailed, the latest %2$s ago.', $log['failures'], 'remaily' ),
				$log['failures'],
				human_time_diff( $log['failed'] )
			) . ' ' . __( 'They are kept in Entries, so nothing is lost.', 'remaily' ) . ' ' . self::smtp_advice() );

			if ( '' !== $log['error'] ) {
				/* translators: %s: error message */
				$result['description'] .= self::p( sprintf( __( 'The mail server said: %s', 'remaily' ), $log['error'] ) );
			}

			$result['actions'] = sprintf( '<p><a href="%s">%s</a></p>', esc_url( admin_url( EntriesList::LIST_PAGE ) ), esc_html__( 'See the entries', 'remaily' ) );
		}

		return $result;
	}

	/**
	 * What to do about mail that doesn't go, by what sends it
	 *
	 * @return string
	 */
	private static function smtp_advice() {
		$smtp = Smtp::plugin();

		if ( !$smtp ) {
			return __( 'WordPress sends mail through the server\'s PHP mail, which many hosts block or send to spam: an SMTP plugin with your mail service fixes that.', 'remaily' );
		}

		return $smtp['ready']
			/* translators: %s: SMTP plugin's name */
			? sprintf( __( 'Mail goes through %s: its email log and settings show what the mail service said.', 'remaily' ), $smtp['name'] )
			/* translators: %s: SMTP plugin's name */
			: sprintf( __( '%s is on but not set up yet, so mail still goes through the server\'s PHP mail. Connect your mail service in its settings.', 'remaily' ), $smtp['name'] );
	}

	/**
	 * Whether the forms' mails send from the site's own domain: mail "from" another domain, or from the visitor's
	 * address, is what mail servers mark as spam
	 *
	 * @return array
	 */
	public static function test_from() {
		$result = self::result( 'remaily_mail_from', __( 'Re:Maily forms send from your domain', 'remaily' ), 'good', __( 'Every form sends its mail from an address on your site\'s domain, which mail services trust.', 'remaily' ) );
		$host   = self::host( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$wrong  = [];
		// An SMTP plugin may send through another domain's service: only a visitor's address is wrong then
		$smtp = (bool) Smtp::plugin();

		foreach ( get_posts( [ 'post_type' => PostType::NAME, 'post_status' => 'publish', 'numberposts' => 200, 'fields' => 'ids' ] ) as $id ) {
			$config = Config::get( $id );

			foreach ( [ 'mail', 'mail_2' ] as $which ) {
				if ( 'mail_2' === $which && empty( $config['mail_2']['active'] ) ) {
					continue;
				}

				$from = (string) ( $config[ $which ]['from'] ?? '' );
				$from = preg_match( '/<([^>]*)>/', $from, $match ) ? $match[1] : $from;

				// A field's tag: the visitor's own address
				$field = (bool) preg_match( '/\[(?!_site_)[^\]]+\]/', $from );
				$other = !$field && !$smtp && false !== strpos( $from, '@' ) && !self::same( self::host( substr( strrchr( $from, '@' ), 1 ) ), $host );

				if ( $field || $other ) {
					$wrong[ $id ] = get_the_title( $id );
				}
			}
		}

		if ( $wrong ) {
			$links = array_map( static fn( $id, $title ) => sprintf( '<a href="%s">%s</a>', esc_url( Admin::edit_url( $id ) ), esc_html( $title ?: '#' . $id ) ), array_keys( $wrong ), $wrong );

			$result['status']      = 'recommended';
			$result['label']       = __( 'Some Re:Maily forms send from another domain', 'remaily' );
			$result['description'] = self::p( sprintf(
				/* translators: %s: site's domain */
				__( 'Mail services mark mail as spam when it says it comes from a domain other than the server that sends it. Set From in the Mail tab to an address on %s, and put the visitor\'s address in Reply-To so your answer still goes to them.', 'remaily' ),
				$host
			) ) . '<p>' . implode( ', ', $links ) . '</p>';
		}

		return $result;
	}

	/**
	 * Whether a file in the uploads folder can be opened from the web: a request for a test file put there
	 *
	 * @return array
	 */
	public static function test_uploads() {
		$result = self::result( 'remaily_uploads', __( 'Files sent with Re:Maily forms are closed to the web', 'remaily' ), 'good', __( 'Files visitors send wait in a folder the web can\'t open until they are mailed.', 'remaily' ) );
		$dir    = Uploads::dir();
		$file   = trailingslashit( $dir ) . self::PROBE;
		$token  = wp_generate_password( 20, false );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- a test file, deleted below
		if ( false === @file_put_contents( $file, $token ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			$result['status']      = 'recommended';
			$result['label']       = __( 'Re:Maily can\'t write to its uploads folder', 'remaily' );
			$result['description'] = self::p( __( 'Files sent with a form can\'t be saved, so they won\'t reach your mail. Make the uploads folder writable.', 'remaily' ) );

			return $result;
		}

		$url      = trailingslashit( wp_upload_dir()['baseurl'] ) . basename( $dir ) . '/' . self::PROBE;
		// A request to this site itself: SSL checked as WordPress checks its own (Site Health's loopback)
		$response = wp_remote_get( $url, [ 'timeout' => 10, 'sslverify' => apply_filters( 'https_local_ssl_verify', false ), 'redirection' => 0 ] ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own filter
		wp_delete_file( $file );

		if ( !is_wp_error( $response ) && 200 === wp_remote_retrieve_response_code( $response ) && $token === trim( wp_remote_retrieve_body( $response ) ) ) {
			$result['status']      = 'critical';
			$result['label']       = __( 'Files sent with Re:Maily forms can be opened from the web', 'remaily' );
			$result['description'] = self::p( __( 'Your server doesn\'t read the .htaccess file that closes the folder, as nginx doesn\'t. Until files are mailed and deleted, anyone with a file\'s address could open it. Ask your host to deny access to the folder, on nginx with:', 'remaily' ) )
				. '<p><code>location ^~ ' . esc_html( wp_make_link_relative( trailingslashit( wp_upload_dir()['baseurl'] ) . basename( $dir ) ) ) . '/ { deny all; }</code></p>';
		}

		return $result;
	}

	/**
	 * A result as Site Health shows it
	 *
	 * @param string $test        Test
	 * @param string $label       Label
	 * @param string $status      good, recommended or critical
	 * @param string $description Description
	 *
	 * @return array
	 */
	private static function result( $test, $label, $status, $description ) {
		return [
			'label'       => $label,
			'status'      => $status,
			'badge'       => [ 'label' => __( 'Re:Maily', 'remaily' ), 'color' => 'blue' ],
			'description' => self::p( $description ),
			'actions'     => sprintf( '<p><a href="%s">%s</a></p>', esc_url( Settings::url() ), esc_html__( 'Re:Maily Settings', 'remaily' ) ),
			'test'        => $test,
		];
	}

	/**
	 * A paragraph
	 *
	 * @param string $text Text, may hold links
	 *
	 * @return string
	 */
	private static function p( $text ) {
		return '<p>' . wp_kses( $text, [ 'a' => [ 'href' => true ], 'code' => [] ] ) . '</p>';
	}

	/**
	 * A host without www.
	 *
	 * @param string $host Host
	 *
	 * @return string
	 */
	private static function host( $host ) {
		return strtolower( (string) preg_replace( '/^www\./i', '', trim( $host ) ) );
	}

	/**
	 * Whether two domains are one: the same, or one the other's subdomain
	 *
	 * @param string $a A domain
	 * @param string $b Another
	 *
	 * @return bool
	 */
	private static function same( $a, $b ) {
		return $a === $b || ( '' !== $a && '' !== $b && ( substr( $a, -strlen( '.' . $b ) ) === '.' . $b || substr( $b, -strlen( '.' . $a ) ) === '.' . $a ) );
	}
}
