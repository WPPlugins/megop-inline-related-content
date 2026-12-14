<?php
/**
 * Placement tab.
 *
 * @package Megop_Inline_Related_Content
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- included from inside Megop_IRC_Admin::render(); every variable here is a function local.
$s = $vars['s'];
Megop_IRC_Admin::form_open( 'placement' );
?>
<div class="megop-irc-grid">
	<div class="megop-irc-card">
		<h2><?php esc_html_e( 'Spacing (in words)', 'megop-inline-related-content' ); ?></h2>
		<?php Megop_IRC_Admin::number( 'min_words_post', __( 'Minimum post length to insert anything', 'megop-inline-related-content' ), '', array( 'min' => 0 ) ); ?>
		<?php Megop_IRC_Admin::number( 'min_words_before', __( 'Words before the first box', 'megop-inline-related-content' ), __( 'Let the reader settle in before the first suggestion.', 'megop-inline-related-content' ), array( 'min' => 0 ) ); ?>
		<?php Megop_IRC_Admin::number( 'min_words_between', __( 'Minimum words between boxes', 'megop-inline-related-content' ), '', array( 'min' => 20 ) ); ?>
		<?php Megop_IRC_Admin::number( 'min_words_after', __( 'Words after the last box', 'megop-inline-related-content' ), __( 'Keeps the end of the article free for your own call to action.', 'megop-inline-related-content' ), array( 'min' => 0 ) ); ?>
	</div>

	<div class="megop-irc-card">
		<h2><?php esc_html_e( 'Where exactly', 'megop-inline-related-content' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Boxes are spread evenly by word count and then snapped to the nearest safe boundary. A safe boundary is between two top-level elements: never inside lists, tables, quotes, code, figures or nested layouts, never right after a heading or an image, never right before a list, table, quote or figure.', 'megop-inline-related-content' ); ?></p>
		<?php Megop_IRC_Admin::checkbox( 'prefer_heading', __( 'Prefer the spot right before a section heading', 'megop-inline-related-content' ), __( 'Readers decide whether to continue at headings; a suggestion there gets the most attention.', 'megop-inline-related-content' ) ); ?>
		<?php Megop_IRC_Admin::number( 'snap_window', __( 'Heading search window (words)', 'megop-inline-related-content' ), __( 'How far from the ideal position a heading may be to still win.', 'megop-inline-related-content' ), array( 'min' => 0, 'max' => 2000 ) ); ?>
		<div class="megop-irc-field">
			<label for="s_no_box_after_classes"><?php esc_html_e( 'Never touch elements whose class starts with', 'megop-inline-related-content' ); ?></label>
			<input type="text" class="large-text" id="s_no_box_after_classes" name="s[no_box_after_classes]" value="<?php echo esc_attr( $s['no_box_after_classes'] ); ?>">
			<p class="description"><?php esc_html_e( 'Comma separated class prefixes, e.g. a table-of-contents container or an opt-in box. No box is placed directly before or after them.', 'megop-inline-related-content' ); ?></p>
		</div>
	</div>
</div>
<?php Megop_IRC_Admin::form_close(); ?>
