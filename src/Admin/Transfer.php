<?php

namespace VLT\Remaily\Admin;

use VLT\Remaily\Addons\Addons;
use VLT\Remaily\Core\Config;
use VLT\Remaily\Core\PostType;
use VLT\Remaily\Forms\Form;
use VLT\Remaily\Forms\Template;

if ( !defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings → Export & import: every form in one JSON file, and that file (or one form's code from its Advanced tab)
 * read back on this or another site
 *
 * A form keeps its hash when this site doesn't have it yet, so [remaily id="…"] on the moved pages still finds it.
 */
class Transfer {
	const EXPORT = 'remaily_export';
	const IMPORT = 'remaily_import';

	/**
	 * Init
	 */
	public static function init() {
		add_filter( 'remaily_settings_tabs', [ __CLASS__, 'tab' ] );
		add_action( 'admin_post_' . self::EXPORT, [ __CLASS__, 'export' ] );
		add_action( 'admin_post_' . self::IMPORT, [ __CLASS__, 'import_request' ] );
		// A theme's demo import: do_action( 'remaily_import_forms', $file_or_url_or_json, $replace )
		add_action( 'remaily_import_forms', [ __CLASS__, 'import_source' ], 10, 2 );
	}

	/**
	 * Import from a file path, a URL, JSON or the decoded data
	 *
	 * @param string|array $source  Where the forms are
	 * @param bool         $replace Overwrite forms with the same hash
	 *
	 * @return int[] [ added, replaced ]
	 */
	public static function import_source( $source, $replace = false ) {
		if ( is_string( $source ) ) {
			$source = trim( $source );

			if ( preg_match( '#^https?://#', $source ) ) {
				$response = wp_safe_remote_get( $source, [ 'timeout' => 20 ] );
				$source   = is_wp_error( $response ) ? '' : wp_remote_retrieve_body( $response );
			} elseif ( '' !== $source && '{' !== $source[0] && is_readable( $source ) ) {
				$source = (string) file_get_contents( $source ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local file the theme names
			}

			$source = json_decode( $source, true );
		}

		return is_array( $source ) ? self::import( $source, (bool) $replace ) : [ 0, 0 ];
	}

	/**
	 * The tab
	 *
	 * @param array $tabs Tabs
	 *
	 * @return array
	 */
	public static function tab( array $tabs ) {
		return $tabs + [
			'transfer' => [
				'label'  => __( 'Export & import', 'remaily' ),
				'icon'   => 'arrow-left-right',
				'render' => [ __CLASS__, 'render' ],
			],
		];
	}

	/**
	 * The tab: export and import side by side
	 */
	public static function render() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the result of the import just done
		$done   = isset( $_GET['remaily-transfer'] ) ? array_map( 'absint', explode( '-', sanitize_text_field( wp_unslash( $_GET['remaily-transfer'] ) ) ) ) + [ 0, 0 ] : null;
		$failed = isset( $_GET['remaily-transfer-error'] );
		// phpcs:enable
		$ids    = self::ids();
		$drafts = count( array_filter( $ids, static fn( $id ) => 'draft' === get_post_status( $id ) ) );
		?>
		<div class="vlt-settings-page__head">
			<h2><?php esc_html_e( 'Export & import', 'remaily' ); ?></h2>
			<p><?php esc_html_e( 'Move your forms to another site, or keep a copy. Entries stay where they are.', 'remaily' ); ?></p>
		</div>

		<?php if ( $failed ) : ?>
			<p class="remaily-import__done is-error"><?php esc_html_e( 'That file has no Re:Maily forms in it. Pick a file made with Download forms.', 'remaily' ); ?></p>
		<?php elseif ( $done ) : ?>
			<p class="remaily-import__done">
				<?php
				/* translators: 1: forms added, 2: forms replaced */
				echo esc_html( sprintf( __( 'Done. Added: %1$d, replaced: %2$d.', 'remaily' ), $done[0], $done[1] ) );
				?>
			</p>
		<?php endif; ?>

		<div class="remaily-transfer">
			<form class="remaily-transfer__col" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::EXPORT ); ?>">
				<?php wp_nonce_field( self::EXPORT ); ?>
				<div class="remaily-transfer__icon"><?php Icons::the_glyph( 'download' ); ?></div>
				<h3><?php esc_html_e( 'Export', 'remaily' ); ?></h3>
				<p><?php esc_html_e( 'Every form in one .json file, with its fields, mails, messages and settings.', 'remaily' ); ?></p>
				<p class="remaily-transfer__stat">
					<strong><?php echo esc_html( number_format_i18n( count( $ids ) ) ); ?></strong>
					<span>
						<?php
						/* translators: %d: number of drafts among the forms */
						echo esc_html( $drafts ? sprintf( _n( 'forms, %d of them a draft', 'forms, %d of them drafts', $drafts, 'remaily' ), $drafts ) : _n( 'form', 'forms', count( $ids ), 'remaily' ) );
						?>
					</span>
				</p>
				<button type="submit" class="vlt-settings-page__button is-primary" <?php disabled( !$ids ); ?>><?php Icons::the_glyph( 'download' ); ?><?php esc_html_e( 'Download forms', 'remaily' ); ?></button>
			</form>

			<form class="remaily-transfer__col" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::IMPORT ); ?>">
				<?php wp_nonce_field( self::IMPORT ); ?>
				<div class="remaily-transfer__icon"><?php Icons::the_glyph( 'upload' ); ?></div>
				<h3><?php esc_html_e( 'Import', 'remaily' ); ?></h3>
				<p><?php esc_html_e( 'A file from Export, or one form\'s code saved as .json. Forms keep their shortcode when it is free here.', 'remaily' ); ?></p>
				<label class="remaily-transfer__drop">
					<input type="file" name="remaily_file" accept=".json,application/json" required aria-label="<?php esc_attr_e( 'Forms file (.json)', 'remaily' ); ?>">
				</label>
				<label class="remaily-transfer__replace vlt-settings-page__check">
					<input type="checkbox" name="replace" value="1">
					<span><?php esc_html_e( 'Replace forms with the same shortcode (off: copies with a new one)', 'remaily' ); ?></span>
				</label>
				<button type="submit" class="vlt-settings-page__button is-primary"><?php Icons::the_glyph( 'upload' ); ?><?php esc_html_e( 'Import forms', 'remaily' ); ?></button>
			</form>
		</div>
		<?php
	}

	/**
	 * Every form's ID, oldest first
	 *
	 * @return int[]
	 */
	private static function ids() {
		return get_posts( [ 'post_type' => PostType::NAME, 'post_status' => [ 'publish', 'draft' ], 'posts_per_page' => -1, 'fields' => 'ids', 'orderby' => 'ID', 'order' => 'ASC' ] );
	}

	/**
	 * Every form, as the file holds them
	 *
	 * @return array
	 */
	public static function data() {
		$forms = [];

		foreach ( self::ids() as $id ) {
			$form = Form::get( $id );

			if ( $form ) {
				// The same shape as one form's code in its Advanced tab
				$forms[] = [
					'remaily'      => 1,
					'title'       => $form->title(),
					'description' => $form->description(),
					'status'      => $form->status(),
					'hash'        => $form->hash(),
					'template'    => $form->template(),
					'config'      => self::portable( $form->config() ),
				];
			}
		}

		return [ 'remaily' => 1, 'site' => home_url( '/' ), 'date' => gmdate( 'c' ), 'forms' => $forms ];
	}

	/**
	 * A form's settings as they leave the site: the values of add-ons that are off or gone stay behind (they wait in
	 * the database for the add-on), so another site gets no data of add-ons it never had
	 *
	 * @param array $config Settings
	 *
	 * @return array
	 */
	private static function portable( array $config ) {
		$config['addons'] = (object) array_intersect_key( (array) ( $config['addons'] ?? [] ), Addons::form_tabs() );
		// The images' files: the other site's Config::save() finds its copies by them
		$config['media'] = (object) Addons::media( $config );

		return $config;
	}

	/**
	 * The values of tabs this site doesn't have yet (a theme's Style tab before the theme is on), kept as they came:
	 * cleaned and printed once their controls are there
	 *
	 * @param int   $id     Form
	 * @param array $config Settings of the file
	 */
	private static function keep_unknown( $id, array $config ) {
		$tabs   = Addons::form_tabs();
		$stored = json_decode( (string) get_post_meta( $id, Config::META, true ), true );

		if ( !is_array( $stored ) ) {
			return;
		}

		$changed = false;

		foreach ( (array) ( $config['addons'] ?? [] ) as $tab => $values ) {
			if ( !isset( $tabs[ $tab ] ) && empty( $stored['addons'][ $tab ] ) && is_array( $values ) ) {
				$stored['addons'][ $tab ] = self::plain( $values );
				$changed                  = true;
			}
		}

		if ( !isset( $tabs[ Addons::STYLE ] ) && empty( $stored['style'] ) && !empty( $config['style'] ) && is_array( $config['style'] ) ) {
			$stored['style'] = self::plain( $config['style'] );
			$changed         = true;
		}

		if ( $changed ) {
			update_post_meta( $id, Config::META, wp_slash( wp_json_encode( $stored ) ) );
		}
	}

	/**
	 * Values of no known shape, only text, numbers and lists of them
	 *
	 * @param array $values Values
	 *
	 * @return array
	 */
	private static function plain( array $values ) {
		$clean = [];

		foreach ( $values as $key => $value ) {
			$key = sanitize_key( (string) $key );

			if ( is_array( $value ) ) {
				$clean[ $key ] = self::plain( $value );
			} elseif ( is_int( $value ) || is_float( $value ) || is_bool( $value ) ) {
				$clean[ $key ] = $value;
			} elseif ( is_scalar( $value ) ) {
				$clean[ $key ] = sanitize_text_field( (string) $value );
			}
		}

		return $clean;
	}

	/**
	 * Download the file
	 */
	public static function export() {
		check_admin_referer( self::EXPORT );

		if ( !current_user_can( Admin::CAPABILITY ) ) {
			wp_die( esc_html__( 'You can\'t export forms.', 'remaily' ) );
		}

		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="remaily-forms-' . gmdate( 'Y-m-d' ) . '.json"' );

		echo wp_json_encode( self::data(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		exit;
	}

	/**
	 * The import, from the tab
	 */
	public static function import_request() {
		check_admin_referer( self::IMPORT );

		if ( !current_user_can( Admin::CAPABILITY ) ) {
			wp_die( esc_html__( 'You can\'t import forms.', 'remaily' ) );
		}

		$file   = $_FILES['remaily_file']['tmp_name'] ?? ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- a temporary path, only read
		$data   = is_uploaded_file( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local upload
		$result = is_array( $data ) ? self::import( $data, !empty( $_POST['replace'] ) ) : null;
		$back   = [ 'page' => Settings::PAGE ];

		if ( $result && array_sum( $result ) ) {
			$back['remaily-transfer'] = implode( '-', $result );
		} else {
			$back['remaily-transfer-error'] = 1;
		}

		wp_safe_redirect( add_query_arg( $back, admin_url( 'admin.php' ) ) . '#transfer' );
		exit;
	}

	/**
	 * Import forms
	 *
	 * @param array $data    The file: { forms: [ … ] }, or one form's code
	 * @param bool  $replace Overwrite a form with the same hash instead of adding a copy
	 *
	 * @return int[] [ added, replaced ]
	 */
	public static function import( array $data, $replace = false ) {
		$forms  = isset( $data['forms'] ) && is_array( $data['forms'] ) ? $data['forms'] : [ $data ];
		$result = [ 0, 0 ];

		foreach ( $forms as $item ) {
			if ( !is_array( $item ) || 1 !== ( $item['remaily'] ?? null ) || !is_string( $item['template'] ?? null ) || !is_array( $item['config'] ?? null ) ) {
				continue;
			}

			$hash     = preg_match( '/^[a-f0-9]{7}$/', (string) ( $item['hash'] ?? '' ) ) ? $item['hash'] : '';
			$existing = $hash ? Form::find( $hash ) : null;
			$post     = [
				'post_type'    => PostType::NAME,
				'post_status'  => 'draft' === ( $item['status'] ?? '' ) ? 'draft' : 'publish',
				'post_title'   => sanitize_text_field( (string) ( $item['title'] ?? '' ) ) ?: __( 'Imported form', 'remaily' ),
				'post_excerpt' => sanitize_text_field( (string) ( $item['description'] ?? '' ) ),
				// Users without unfiltered_html get it through kses, as the editor's save
				'post_content' => Template::lower_names( $item['template'] ),
			];

			if ( $existing && $replace ) {
				$id = wp_update_post( wp_slash( [ 'ID' => $existing->id() ] + $post ), true );
			} else {
				$id = wp_insert_post( wp_slash( $post ), true );
			}

			if ( is_wp_error( $id ) || !$id ) {
				continue;
			}

			// Defaults this site has and the file doesn't keep their values (config['media'] swaps the images)
			$config = $item['config'];

			Config::save( $id, Config::merge( Config::defaults(), $config ) );
			self::keep_unknown( $id, $config );
			Form::forget( $id );

			if ( $hash && !$existing ) {
				update_post_meta( $id, Form::HASH, $hash );
			}

			$result[ $existing && $replace ? 1 : 0 ]++;
		}

		return $result;
	}
}
