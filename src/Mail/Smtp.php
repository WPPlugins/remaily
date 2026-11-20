<?php

namespace VLT\Remaily\Mail;

if ( !defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The SMTP plugin that sends the site's mail: WP Mail SMTP, FluentSMTP, Post SMTP and others.
 *
 * Forms hand their mail to wp_mail(), which these plugins take over, so sending needs nothing from us.
 * What we need is to know one is there, whether it's set up, and the address it sends from: a form's
 * default sender is that address, since a mail service turns down or bins mail from another one.
 */
class Smtp {
	/**
	 * The plugin found, once looked for
	 *
	 * @var array|false|null
	 */
	private static $plugin;

	/**
	 * The plugins we know: how to find each, its settings page, its sender and whether it's set up
	 *
	 * @return array
	 */
	public static function known() {
		$option = static fn( $name, $key ) => (string) ( ( (array) get_option( $name, [] ) )[ $key ] ?? '' );

		// WP Mail SMTP and Easy WP SMTP share their code: "mail" is PHP mail, nothing set up yet
		$wpms = static function ( $class ) {
			$options = $class::init();

			return [ (string) $options->get( 'mail', 'from_email' ), 'mail' !== $options->get( 'mail', 'mailer' ) ];
		};

		/**
		 * The SMTP plugins Re:Maily knows
		 *
		 * @param array $plugins id => [ name, active (callable), page (admin page slug), state (callable → [ sender, set up ]) ]
		 */
		return (array) apply_filters( 'remaily_smtp_plugins', [
			'wp-mail-smtp' => [
				'name'   => 'WP Mail SMTP',
				'active' => static fn() => class_exists( '\WPMailSMTP\Options' ),
				'page'   => 'wp-mail-smtp',
				'state'  => static fn() => $wpms( '\WPMailSMTP\Options' ),
			],
			'fluent-smtp'  => [
				'name'   => 'FluentSMTP',
				'active' => static fn() => function_exists( 'fluentMailDefaultConnection' ),
				'page'   => 'fluent-mail',
				'state'  => static function () {
					$connection = (array) fluentMailDefaultConnection();

					return [ (string) ( $connection['sender_email'] ?? '' ), (bool) $connection ];
				},
			],
			'post-smtp'    => [
				'name'   => 'Post SMTP',
				'active' => static fn() => class_exists( 'PostmanOptions' ),
				'page'   => 'postman',
				'state'  => static fn() => [ (string) \PostmanOptions::getInstance()->getMessageSenderEmail(), '' !== (string) \PostmanOptions::getInstance()->getTransportType() ],
			],
			'easy-wp-smtp' => [
				'name'   => 'Easy WP SMTP',
				'active' => static fn() => class_exists( '\EasyWPSMTP\Options' ),
				'page'   => 'easy-wp-smtp',
				'state'  => static fn() => $wpms( '\EasyWPSMTP\Options' ),
			],
			'yaysmtp'      => [
				'name'   => 'YaySMTP',
				'active' => static fn() => defined( 'YAY_SMTP_VERSION' ),
				'page'   => 'yaysmtp',
				'state'  => static fn() => [ $option( 'yaysmtp_settings', 'fromEmail' ), !in_array( $option( 'yaysmtp_settings', 'currentMailer' ), [ '', 'mail' ], true ) ],
			],
			'gosmtp'       => [
				'name'   => 'GoSMTP',
				'active' => static fn() => defined( 'GOSMTP_VERSION' ),
				'page'   => 'gosmtp',
				'state'  => static function () use ( $option ) {
					$mailer = (array) ( ( (array) get_option( 'gosmtp_options', [] ) )['mailer'][0] ?? [] );

					return [ $option( 'gosmtp_options', 'from_email' ), !in_array( (string) ( $mailer['mail_type'] ?? '' ), [ '', 'mail' ], true ) ];
				},
			],
			'smtp-mailer'  => [
				'name'   => 'SMTP Mailer',
				'active' => static fn() => defined( 'SMTP_MAILER_VERSION' ),
				'page'   => 'smtp-mailer-settings',
				'state'  => static fn() => [ $option( 'smtp_mailer_options', 'from_email' ), '' !== $option( 'smtp_mailer_options', 'smtp_host' ) ],
			],
		] );
	}

	/**
	 * The SMTP plugin that sends the site's mail
	 *
	 * @return array|null [ 'id', 'name', 'url' (its settings, or ''), 'from' (its sender, or ''), 'ready' ]
	 */
	public static function plugin() {
		if ( null === self::$plugin ) {
			self::$plugin = self::find() ?: false;
		}

		if ( !self::$plugin ) {
			return null;
		}

		// Menus are registered late: the link is made when asked for
		$page = self::$plugin['page'];
		$url  = '' !== $page && is_admin() && function_exists( 'menu_page_url' ) ? (string) menu_page_url( $page, false ) : '';

		return [ 'url' => $url ?: ( '' !== $page ? admin_url( 'admin.php?page=' . $page ) : '' ) ] + self::$plugin;
	}

	/**
	 * The address the SMTP plugin sends from, when it's set up with one
	 *
	 * @return string
	 */
	public static function from() {
		$plugin = self::plugin();

		return $plugin && $plugin['ready'] ? $plugin['from'] : '';
	}

	/**
	 * A mail's From: WordPress's own default (wordpress@site) becomes the SMTP plugin's sender, keeping the name
	 *
	 * @param string $from From, as "Name <address>" or an address
	 *
	 * @return string
	 */
	public static function sender( $from ) {
		$smtp = self::from();

		if ( '' === $smtp || '' === $from ) {
			return $from;
		}

		$address = preg_match( '/<([^>]*)>/', $from, $match ) ? trim( $match[1] ) : trim( $from );

		return strtolower( $address ) === strtolower( self::wp_default() ) ? str_replace( $address, $smtp, $from ) : $from;
	}

	/**
	 * WordPress's default sender, wordpress@ the site's domain
	 *
	 * @return string
	 */
	public static function wp_default() {
		$host = preg_replace( '/^www\./', '', (string) wp_parse_url( network_home_url(), PHP_URL_HOST ) );

		return 'wordpress@' . ( $host ?: 'localhost' );
	}

	/**
	 * Look for the plugin: a known one, then any that takes over wp_mail() or sets PHPMailer up
	 *
	 * @return array|null
	 */
	private static function find() {
		foreach ( self::known() as $id => $plugin ) {
			try {
				if ( !is_callable( $plugin['active'] ?? null ) || !call_user_func( $plugin['active'] ) ) {
					continue;
				}

				[ $from, $ready ] = is_callable( $plugin['state'] ?? null ) ? (array) call_user_func( $plugin['state'] ) + [ '', true ] : [ '', true ];
			} catch ( \Throwable $error ) {
				// A plugin changed its code: it's there, we just can't read it
				[ $from, $ready ] = [ '', true ];
			}

			return self::entry( (string) $id, (string) $plugin['name'], (string) ( $plugin['page'] ?? '' ), (string) $from, (bool) $ready );
		}

		$name = self::wp_mail_owner();

		if ( '' !== $name ) {
			return self::entry( 'other', $name, '', '', true );
		}

		if ( has_action( 'phpmailer_init' ) ) {
			return self::entry( 'other', __( 'SMTP plugin', 'remaily' ), '', '', true );
		}

		return null;
	}

	/**
	 * One plugin's entry
	 *
	 * @param string $id    ID
	 * @param string $name  Name
	 * @param string $page  Settings page slug
	 * @param string $from  Sender
	 * @param bool   $ready Whether it's set up
	 *
	 * @return array
	 */
	private static function entry( $id, $name, $page, $from, $ready ) {
		return [
			'id'    => $id,
			'name'  => $name,
			'page'  => $page,
			'from'  => is_email( $from ) ? $from : '',
			'ready' => $ready,
		];
	}

	/**
	 * The name of the plugin whose wp_mail() replaces WordPress's own, or ''
	 *
	 * @return string
	 */
	private static function wp_mail_owner() {
		if ( !function_exists( 'wp_mail' ) ) {
			return '';
		}

		$file = wp_normalize_path( (string) ( new \ReflectionFunction( 'wp_mail' ) )->getFileName() );

		if ( wp_normalize_path( ABSPATH . WPINC . '/pluggable.php' ) === $file ) {
			return '';
		}

		$dir    = trailingslashit( wp_normalize_path( WP_PLUGIN_DIR ) );
		$folder = 0 === strpos( $file, $dir ) ? strtok( substr( $file, strlen( $dir ) ), '/' ) : '';

		if ( $folder && ( function_exists( 'get_plugins' ) || is_readable( ABSPATH . 'wp-admin/includes/plugin.php' ) ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';

			foreach ( get_plugins( '/' . $folder ) as $data ) {
				if ( !empty( $data['Name'] ) ) {
					return (string) $data['Name'];
				}
			}
		}

		return __( 'SMTP plugin', 'remaily' );
	}
}
