<?php
/**
 * A step's "Step 2 of 3" and its bar (Front\Steps)
 *
 * Variables: $attributes (escaped: keep them on the element, the script shows it and sets --remaily-progress, the
 * share of steps done, from the words in data-remaily-progress-format), $text ("Step 2 of 3"), $current, $total, $group (the step's name), $form.
 * The script writes the text into [data-remaily-progress-text] as the steps shown change: keep that element.
 * Copy to your-theme/remaily/form/default/progress.php to change it.
 *
 * @package VLT\Remaily
 */

if ( !defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div<?php echo $attributes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by Field::html_attributes() ?>>
	<span class="remaily-progress__text" data-remaily-progress-text><?php echo esc_html( $text ); ?></span>
	<span class="remaily-progress__bar" aria-hidden="true"><span></span></span>
</div>
