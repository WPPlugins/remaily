<?php

namespace VLT\Remaily\Admin;

use VLT\Remaily\Core\PostType;
use VLT\Remaily\Entries\Entries;
use VLT\Remaily\Entries\Export;
use VLT\Remaily\Entries\Insights;

if ( !defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Contact Form → Entries: WordPress's list of entries, with their email and form, a form filter, unread ones in bold
 * and a CSV export
 */
class EntriesList {
	const LIST_PAGE = 'edit.php?post_type=' . Entries::POST_TYPE;

	/**
	 * Init
	 */
	public static function init() {
		add_filter( 'manage_' . Entries::POST_TYPE . '_posts_columns', [ __CLASS__, 'columns' ] );
		add_action( 'manage_' . Entries::POST_TYPE . '_posts_custom_column', [ __CLASS__, 'column' ], 10, 2 );
		add_filter( 'post_row_actions', [ __CLASS__, 'row_actions' ], 10, 2 );
		add_filter( 'post_class', [ __CLASS__, 'row_class' ], 10, 3 );
		add_action( 'restrict_manage_posts', [ __CLASS__, 'filter' ] );
		add_action( 'pre_get_posts', [ __CLASS__, 'query' ] );
		add_filter( 'bulk_actions-edit-' . Entries::POST_TYPE, [ __CLASS__, 'bulk_actions' ] );
		add_filter( 'views_edit-' . Entries::POST_TYPE, [ __CLASS__, 'views' ] );
		add_filter( 'post_date_column_status', [ __CLASS__, 'date_status' ], 10, 2 );
	}

	/**
	 * The menu entry, with the unread count
	 */
	public static function menu() {
		$unread = Entries::unread();
		$label  = __( 'Entries', 'remaily' ) . ( $unread ? ' <span class="awaiting-mod count-' . $unread . '"><span class="pending-count">' . number_format_i18n( $unread ) . '</span></span>' : '' );

		add_submenu_page( Admin::LIST_PAGE, __( 'Entries', 'remaily' ), $label, Admin::CAPABILITY, self::LIST_PAGE );
	}

	/**
	 * Columns: the entry, its email, its form, the date
	 *
	 * @param array $columns Columns
	 *
	 * @return array
	 */
	public static function columns( $columns ) {
		return [
			'cb'           => $columns['cb'] ?? '',
			'title'        => __( 'Entry', 'remaily' ),
		] + ( Insights::on() ? [ 'remaily_summary' => __( 'Summary', 'remaily' ) ] : [] ) + [
			'remaily_email' => __( 'Email', 'remaily' ),
			'remaily_form'  => __( 'Form', 'remaily' ),
			'date'         => $columns['date'] ?? __( 'Date', 'remaily' ),
		];
	}

	/**
	 * A column's cell
	 *
	 * @param string $column  Column
	 * @param int    $post_id Entry ID
	 */
	public static function column( $column, $post_id ) {
		if ( 'remaily_summary' === $column ) {
			$insight = Insights::get( $post_id );

			if ( '' !== $insight['topic'] ) {
				echo '<span class="remaily-entry-flag is-topic">' . esc_html( $insight['topic'] ) . '</span> ';
			}

			echo '' !== $insight['summary'] ? esc_html( $insight['summary'] ) : '<span aria-hidden="true">—</span>';
		} elseif ( 'remaily_email' === $column ) {
			$email = Entries::email( Entries::data( $post_id ) );

			echo $email ? '<a href="mailto:' . esc_attr( $email ) . '">' . esc_html( $email ) . '</a>' : '<span aria-hidden="true">—</span>';

			if ( get_post_meta( $post_id, '_remaily_mail_failed', true ) ) {
				echo '<span class="remaily-entry-flag">' . esc_html__( 'Mail not sent', 'remaily' ) . '</span>';
			}
		} elseif ( 'remaily_form' === $column ) {
			$form = (int) wp_get_post_parent_id( $post_id );

			if ( PostType::NAME === get_post_type( $form ) ) {
				printf( '<a href="%s">%s</a>', esc_url( add_query_arg( 'remaily_form', $form, admin_url( self::LIST_PAGE ) ) ), esc_html( get_the_title( $form ) ) );
			} else {
				echo '<span class="remaily-entry-flag">' . esc_html__( 'Form deleted', 'remaily' ) . '</span>';
			}
		}
	}

	/**
	 * An entry's row: View and Trash
	 *
	 * @param array    $actions Actions
	 * @param \WP_Post $post    Post
	 *
	 * @return array
	 */
	public static function row_actions( $actions, $post ) {
		if ( Entries::POST_TYPE !== $post->post_type ) {
			return $actions;
		}

		$keep = array_intersect_key( $actions, array_flip( [ 'trash', 'untrash', 'delete' ] ) );

		return 'trash' === $post->post_status ? $keep : [ 'view' => '<a href="' . esc_url( EntryView::url( $post->ID ) ) . '">' . esc_html__( 'View', 'remaily' ) . '</a>' ] + $keep;
	}

	/**
	 * Unread rows stand out
	 *
	 * @param array $classes Classes
	 * @param array $class   Extra classes asked for
	 * @param int   $post_id Post ID
	 *
	 * @return array
	 */
	public static function row_class( $classes, $class, $post_id ) {
		if ( is_admin() && Entries::POST_TYPE === get_post_type( $post_id ) && get_post_meta( $post_id, '_remaily_unread', true ) ) {
			$classes[] = 'remaily-unread';
		}

		return $classes;
	}

	/**
	 * The form filter and the export button over the list
	 *
	 * @param string $post_type Post type of the list
	 */
	public static function filter( $post_type ) {
		if ( Entries::POST_TYPE !== $post_type ) {
			return;
		}

		$current = absint( $_GET['remaily_form'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a list filter
		$forms   = get_posts( [ 'post_type' => PostType::NAME, 'post_status' => 'publish', 'posts_per_page' => -1, 'orderby' => 'title', 'order' => 'ASC' ] );
		?>
		<label class="screen-reader-text" for="remaily-entries-form"><?php esc_html_e( 'Filter by form', 'remaily' ); ?></label>
		<select name="remaily_form" id="remaily-entries-form">
			<option value="0"><?php esc_html_e( 'All forms', 'remaily' ); ?></option>
			<?php foreach ( $forms as $form ) : ?>
				<option value="<?php echo esc_attr( $form->ID ); ?>" <?php selected( $current, $form->ID ); ?>><?php echo esc_html( $form->post_title ); ?></option>
			<?php endforeach; ?>
		</select>
		<?php
		add_action( 'manage_posts_extra_tablenav', static function ( $which ) use ( $current ) {
			if ( 'top' === $which ) {
				printf( '<a class="button" href="%s">%s</a>', esc_url( Export::url( $current ) ), esc_html__( 'Export CSV', 'remaily' ) );
			}
		} );
	}

	/**
	 * The list of one form's entries
	 *
	 * @param \WP_Query $query Query
	 */
	public static function query( $query ) {
		if ( !is_admin() || !$query->is_main_query() || Entries::POST_TYPE !== $query->get( 'post_type' ) ) {
			return;
		}

		$form = absint( $_GET['remaily_form'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a list filter

		if ( $form ) {
			$query->set( 'post_parent', $form );
		}
	}

	/**
	 * Bulk actions: no Edit (entries aren't edited)
	 *
	 * @param array $actions Actions
	 *
	 * @return array
	 */
	public static function bulk_actions( $actions ) {
		unset( $actions['edit'] );

		return $actions;
	}

	/**
	 * Views: no "Mine" (visitors send entries)
	 *
	 * @param array $views Views
	 *
	 * @return array
	 */
	public static function views( $views ) {
		// An entry is never a draft: "Published" would only repeat All
		unset( $views['mine'], $views['publish'] );

		return $views;
	}

	/**
	 * The date alone in an entry's Date column, without "Published"
	 *
	 * @param string   $status Status
	 * @param \WP_Post $post   Post
	 *
	 * @return string
	 */
	public static function date_status( $status, $post ) {
		return Entries::POST_TYPE === $post->post_type ? '' : $status;
	}
}
