<?php

namespace VLT\Remaily\Entries;

use VLT\Remaily\Admin\Admin;
use VLT\Remaily\Admin\Settings;
use VLT\Remaily\Api\Rest;
use VLT\Remaily\Core\PostType;
use VLT\Remaily\Forms\Form;
use VLT\Remaily\Submission\Submission;

if ( !defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * How often each form is seen, started and sent, by day: sums only, nothing about the visitor
 *
 * The page counts views and starts itself (a cached page too) and posts them for all its forms at once as it is left:
 *
 *     POST remaily/v1/stats  f[12]=3&r[12]=4  (1: seen, 2: started; summed; r: the page's sampling rate)
 *
 * A busy form is sampled: past DAILY views a day, a page counts one visitor in N (a power of 2, from the last week's
 * views, kept by the daily cleanup) as N, so the counts stay right with at most about DAILY requests a day.
 *
 * Sends are counted here, as a submission ends. People who edit forms aren't counted, nor requests from other sites
 * or from crawlers: both are told by the headers, before any query.
 */
class Stats {
	const TABLE = 'remaily_stats';

	const SEEN = 1;

	const STARTED = 2;

	// Forms one request may count
	const MAX_FORMS = 20;

	// Days kept
	const KEEP = 400;

	// Views a day a form is counted in full; past them it is sampled
	const DAILY = 500;

	// The busy forms' sampling rates, [ form ID => N ]: autoloaded, so reading it costs no query
	const RATES = 'remaily_stats_rates';

	/**
	 * Init
	 */
	public static function init() {
		add_action( 'rest_api_init', [ __CLASS__, 'route' ] );
		add_action( 'remaily_submitted', [ __CLASS__, 'sent' ] );
		add_action( Entries::CRON, [ __CLASS__, 'cleanup' ] );
		add_action( 'deleted_post', [ __CLASS__, 'forget' ], 10, 2 );
	}

	/**
	 * The table's name
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;

		return $wpdb->prefix . self::TABLE;
	}

	/**
	 * Create the table (an Upgrade step)
	 */
	public static function install() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		dbDelta( 'CREATE TABLE ' . self::table() . " (
			form_id bigint(20) unsigned NOT NULL,
			day date NOT NULL,
			views int(10) unsigned NOT NULL DEFAULT 0,
			starts int(10) unsigned NOT NULL DEFAULT 0,
			sent int(10) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (form_id,day),
			KEY day (day)
		) " . $wpdb->get_charset_collate() . ';' );
	}

	/**
	 * Whether forms are counted (Settings → Entries)
	 *
	 * @return bool
	 */
	public static function on() {
		return (bool) apply_filters( 'remaily_stats_enabled', !empty( Settings::value( 'entries.stats', true ) ) );
	}

	/**
	 * Whether this view of a form is counted: not for those who edit forms
	 *
	 * @param Form $form Form
	 *
	 * @return bool
	 */
	public static function counts( Form $form ) {
		return self::on() && $form->id() && !current_user_can( Admin::CAPABILITY );
	}

	/**
	 * Route
	 */
	public static function route() {
		register_rest_route( Rest::NS, '/stats', [
			'methods'             => 'POST',
			'callback'            => [ __CLASS__, 'receive' ],
			'permission_callback' => '__return_true',
		] );
	}

	/**
	 * The page's views and starts, one query for all its forms
	 *
	 * @param \WP_REST_Request $request Request
	 *
	 * @return \WP_REST_Response
	 */
	public static function receive( \WP_REST_Request $request ) {
		$done = new \WP_REST_Response( null, 204 );
		$sent = $request->get_param( 'f' );

		if ( !self::on() || !is_array( $sent ) || !self::from_site( $request ) || self::is_bot( (string) $request->get_header( 'user_agent' ) ) ) {
			return $done;
		}

		$flags = [];

		foreach ( array_slice( $sent, 0, self::MAX_FORMS, true ) as $id => $flag ) {
			$flag = (int) $flag & ( self::SEEN | self::STARTED );

			if ( (int) $id > 0 && $flag ) {
				$flags[ (int) $id ] = $flag;
			}
		}

		// Published forms only
		$ids = $flags ? get_posts( [
			'post_type'      => PostType::NAME,
			'post_status'    => 'publish',
			'post__in'       => array_keys( $flags ),
			'posts_per_page' => self::MAX_FORMS,
			'fields'         => 'ids',
			'no_found_rows'  => true,
		] ) : [];

		$rows = [];

		$rates = (array) $request->get_param( 'r' );

		foreach ( $ids as $id ) {
			$weight      = self::weight( (int) ( $rates[ $id ] ?? 1 ), self::rate( $id ) );
			$rows[ $id ] = [ $flags[ $id ] & self::SEEN ? $weight : 0, $flags[ $id ] & self::STARTED ? $weight : 0, 0 ];
		}

		self::add( $rows );

		return $done;
	}

	/**
	 * A form's sampling rate: one visitor in N is counted, as N
	 *
	 * @param int $id Form ID
	 *
	 * @return int
	 */
	public static function rate( $id ) {
		$rates = get_option( self::RATES, [] );

		return max( 1, (int) ( is_array( $rates ) ? ( $rates[ $id ] ?? 1 ) : 1 ) );
	}

	/**
	 * What one sampled visitor counts as: the rate the page was served with, near today's. A cached page may carry an
	 * older rate, so it's taken within four times of today's; a power of 2, as rates are, never more
	 *
	 * @param int $page  The page's rate
	 * @param int $today Today's rate
	 *
	 * @return int
	 */
	private static function weight( $page, $today ) {
		$page = max( 1, min( $page, $today * 4 ) );
		$page = max( $page, (int) ceil( $today / 4 ) );

		return 2 ** (int) floor( log( $page, 2 ) );
	}

	/**
	 * The busy forms' rates from the last week's views, kept only when they change
	 */
	public static function update_rates() {
		global $wpdb;

		$today = wp_date( 'Y-m-d' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own table, once a day
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT form_id, SUM(views) AS views FROM %i WHERE day >= %s AND day < %s GROUP BY form_id', self::table(), wp_date( 'Y-m-d', time() - 7 * DAY_IN_SECONDS ), $today ) );
		$rates = [];

		foreach ( (array) $rows as $row ) {
			$daily = (int) $row->views / 7;

			if ( $daily > self::DAILY ) {
				$rates[ (int) $row->form_id ] = 2 ** (int) ceil( log( $daily / self::DAILY, 2 ) );
			}
		}

		if ( get_option( self::RATES, [] ) !== $rates ) {
			update_option( self::RATES, $rates, true );
		}
	}

	/**
	 * Whether the request comes from a page of this site: its Origin, else its Referer, on the site's host
	 *
	 * @param \WP_REST_Request $request Request
	 *
	 * @return bool
	 */
	private static function from_site( \WP_REST_Request $request ) {
		$from = (string) ( $request->get_header( 'origin' ) ?: $request->get_header( 'referer' ) );
		$host = strtolower( (string) wp_parse_url( $from, PHP_URL_HOST ) );

		return '' !== $host && in_array( $host, array_map( static fn( $url ) => strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ), [ home_url(), site_url() ] ), true );
	}

	/**
	 * Whether the browser is a crawler, a headless one or a speed test: they run scripts, but aren't visitors
	 *
	 * @param string $agent User agent
	 *
	 * @return bool
	 */
	public static function is_bot( $agent ) {
		return '' === $agent || (bool) preg_match( '/bot|crawl|spider|slurp|headless|lighthouse|pagespeed|gtmetrix|pingdom|phantom|selenium|puppeteer|playwright|prerender|facebookexternalhit|curl|wget|python|java\//i', $agent );
	}

	/**
	 * A submission that went through (sent, or saved when the mail failed)
	 *
	 * @param Submission $submission Submission
	 */
	public static function sent( Submission $submission ) {
		if ( in_array( $submission->status(), [ 'success', 'failed' ], true ) && !$submission->is_demo() && self::counts( $submission->form() ) ) {
			self::add( [ $submission->form()->id() => [ 0, 0, 1 ] ] );
		}
	}

	/**
	 * Add to today's sums
	 *
	 * @param array $rows [ form ID => [ views, starts, sent ] ]
	 */
	private static function add( array $rows ) {
		global $wpdb;

		if ( !$rows ) {
			return;
		}

		$day = current_time( 'Y-m-d' );

		// One row per form: a page holds a form or two
		foreach ( $rows as $id => $row ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own table, counted up in place
			$wpdb->query( $wpdb->prepare( 'INSERT INTO %i (form_id, day, views, starts, sent) VALUES (%d, %s, %d, %d, %d) ON DUPLICATE KEY UPDATE views = views + VALUES(views), starts = starts + VALUES(starts), sent = sent + VALUES(sent)', self::table(), $id, $day, $row[0], $row[1], $row[2] ) );
		}
	}

	/**
	 * Each form's sums over the last days, read once per request
	 *
	 * @param int $days Days, today included
	 *
	 * @return array [ form ID => [ 'views', 'starts', 'sent' ] ]
	 */
	public static function totals( $days = 30 ) {
		global $wpdb;

		static $cache = [];

		$days = max( 1, (int) $days );

		if ( !isset( $cache[ $days ] ) ) {
			$since = wp_date( 'Y-m-d', time() - ( $days - 1 ) * DAY_IN_SECONDS );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own table, cached for the request
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT form_id, SUM(views) AS views, SUM(starts) AS starts, SUM(sent) AS sent FROM %i WHERE day >= %s GROUP BY form_id', self::table(), $since ), ARRAY_A );

			$cache[ $days ] = [];

			foreach ( (array) $rows as $row ) {
				$cache[ $days ][ (int) $row['form_id'] ] = [ 'views' => (int) $row['views'], 'starts' => (int) $row['starts'], 'sent' => (int) $row['sent'] ];
			}
		}

		return $cache[ $days ];
	}

	/**
	 * One form's sums, or every form's together
	 *
	 * @param int|null $id   Form ID (null: all)
	 * @param int      $days Days
	 *
	 * @return array [ 'views', 'starts', 'sent', 'rate' (sent per view, %; null without views) ]
	 */
	public static function get( $id = null, $days = 30 ) {
		$totals = self::totals( $days );
		$sums   = [ 'views' => 0, 'starts' => 0, 'sent' => 0 ];

		foreach ( null === $id ? $totals : [ $totals[ (int) $id ] ?? $sums ] as $row ) {
			foreach ( $sums as $key => $sum ) {
				$sums[ $key ] = $sum + $row[ $key ];
			}
		}

		// Sends can outnumber views (a visitor's blocked script): never past 100%
		$sums['rate'] = $sums['views'] ? min( 100, round( 100 * $sums['sent'] / $sums['views'], 1 ) ) : null;

		return $sums;
	}

	/**
	 * A share as people read it: 12%, 12.5%; — without views
	 *
	 * @param float|null $rate Stats::get()'s rate
	 *
	 * @return string
	 */
	public static function percent( $rate ) {
		return null === $rate ? '—' : number_format_i18n( $rate, fmod( (float) $rate, 1 ) ? 1 : 0 ) . '%';
	}

	/**
	 * Days past what's kept go, with the daily cleanup of entries; the busy forms' rates are worked out again
	 */
	public static function cleanup() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own table
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE day < %s', self::table(), wp_date( 'Y-m-d', time() - self::KEEP * DAY_IN_SECONDS ) ) );

		self::update_rates();
	}

	/**
	 * A deleted form's sums go with it
	 *
	 * @param int      $id   Post ID
	 * @param \WP_Post $post Post
	 */
	public static function forget( $id, $post ) {
		global $wpdb;

		if ( $post instanceof \WP_Post && PostType::NAME === $post->post_type ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->delete( self::table(), [ 'form_id' => (int) $id ], [ '%d' ] );
		}
	}
}
