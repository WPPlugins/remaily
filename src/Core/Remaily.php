<?php

namespace VLT\Remaily\Core;

use VLT\Remaily\Addons\Addons;
use VLT\Remaily\Admin\Admin;
use VLT\Remaily\Admin\Settings;
use VLT\Remaily\Admin\Preview;
use VLT\Remaily\Admin\ReviewNotice;
use VLT\Remaily\Admin\Transfer;
use VLT\Remaily\Api\Abilities;
use VLT\Remaily\Api\Describe;
use VLT\Remaily\Api\Rest;
use VLT\Remaily\Entries\Entries;
use VLT\Remaily\Entries\Insights;
use VLT\Remaily\Entries\Stats;
use VLT\Remaily\Front\Renderer;
use VLT\Remaily\Front\Shortcode;
use VLT\Remaily\Integrations\Block;
use VLT\Remaily\Integrations\Elementor;
use VLT\Remaily\Integrations\Cf7;
use VLT\Remaily\Integrations\Ocdi;
use VLT\Remaily\Integrations\Webhooks;
use VLT\Remaily\Integrations\Widget;
use VLT\Remaily\Integrations\WPBakery;
use VLT\Remaily\Payments\Payments;
use VLT\Remaily\Spam\Spam;
use VLT\Remaily\Mail\Delivery;
use VLT\Remaily\Mail\Mailer;
use VLT\Remaily\Mail\MailTags;
use VLT\Remaily\Submission\NoScript;

if ( !defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Starts the parts
 */
class Remaily {
	/**
	 * Instance
	 *
	 * @var Remaily|null
	 */
	private static $instance = null;

	/**
	 * Instance
	 *
	 * @return Remaily
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Constructor
	 */
	private function __construct() {
		// First: every read of the settings, add-ons' too, gets the secrets kept by WordPress's Secrets API
		Secrets::init();
		Health::init();
		// The UI icons, in WordPress's icon API: the admin and its REST answers draw them (a file is read only once drawn)
		\VLT\Remaily\Admin\Icons::register();

		// What add-ons ask of core, through hooks only: a setting by its path, mail tags of a submission, a mail in
		// the mail template, the default sender
		add_filter( 'remaily_setting', static fn( $default, $path = '' ) => Settings::value( (string) $path, $default ), 10, 2 );
		add_filter( 'remaily_replace_tags', static fn( $text, $submission, $html = false ) => MailTags::replace( (string) $text, $submission, (bool) $html ), 10, 3 );
		add_filter( 'remaily_mail_html', static fn( $body, $subject, $submission ) => Mailer::html( (string) $body, (string) $subject, $submission ), 10, 3 );
		add_filter( 'remaily_mail_from', static fn( $from = '' ) => $from ?: Config::mail_defaults()['from'] );

		// Then the add-ons: they hook into the parts that start below
		Addons::init();
		PostType::register();
		Entries::init();
		Insights::init();
		Stats::init();
		Delivery::init();
		\VLT\Remaily\Entries\Workflow::init();
		Spam::init();
		Payments::init();
		Webhooks::init();
		Block::init();
		Elementor\Integration::init();
		WPBakery\Integration::init();
		Widget::init();
		Cf7::init();
		Transfer::init();
		Ocdi::init();
		Abilities::init();
		Describe::init();
		Shortcode::init();
		Renderer::init();
		Rest::init();
		\VLT\Remaily\Forms\Revisions::init();
		\VLT\Remaily\Forms\Limits::init();
		\VLT\Remaily\Submission\Unique::init();
		NoScript::init();
		Preview::init();

		// Asked once, after the first message: listens on the front end, shows in the admin
		ReviewNotice::init();

		// Edit links of forms open the editor, from the admin bar too
		add_filter( 'get_edit_post_link', [ Admin::class, 'edit_link' ], 10, 2 );
		// After WordPress adds + New (70)
		add_action( 'admin_bar_menu', [ Admin::class, 'new_content' ], 80 );

		if ( is_admin() ) {
			Admin::init();
		}

		do_action( 'remaily_init' );
	}
}
