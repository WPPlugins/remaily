<?php
/**
 * The note shown when the form brings back what the visitor typed before (the form's "Keep what visitors type")
 *
 * Variables: $attributes (escaped: keep them on the element, the script shows it), $message, $clear (the button's
 * text), $button (the button's attributes, escaped: keep them, the script finds the button by them), $form.
 * Copy to your-theme/remaily/form/default/draft.php to change it.
 *
 * @package VLT\Remaily
 */

if ( !defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div<?php echo $attributes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by Field::html_attributes() ?>>
	<span class="remaily-draft__text"><?php echo esc_html( $message ); ?></span>
	<button<?php echo $button; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by Field::html_attributes() ?>><?php echo esc_html( $clear ); ?></button>
</div>
