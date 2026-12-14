<?php
/**
 * Tools tab.
 *
 * @package Megop_Inline_Related_Content
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- included from inside Megop_IRC_Admin::render(); every variable here is a function local.
$s       = $vars['s'];
$intelly = ! empty( $vars['intelly'] );
$export  = wp_json_encode( $s, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
?>
<div class="megop-irc-grid">
	<div class="megop-irc-card megop-irc-card--wide">
		<h2><?php esc_html_e( 'Coverage', 'megop-inline-related-content' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Which posts have no computed targets, and which posts are suggested most often.', 'megop-inline-related-content' ); ?></p>
		<p class="megop-irc-inline-actions">
			<button type="button" class="button" data-megop-coverage="1"><?php esc_html_e( 'Run coverage report', 'megop-inline-related-content' ); ?></button>
			<span class="megop-irc-status" data-megop-status="coverage"></span>
		</p>
		<div data-megop-coverage-result hidden></div>
	</div>

	<?php if ( $intelly ) : ?>
		<div class="megop-irc-card">
			<h2><?php esc_html_e( 'Import from Inline Related Posts', 'megop-inline-related-content' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Settings of the previous plugin were found (box count, spacing, recency window, excluded posts and categories, label, link target). Importing overwrites the matching settings here.', 'megop-inline-related-content' ); ?></p>
			<p class="megop-irc-inline-actions">
				<button type="button" class="button" data-megop-import-intelly="1"><?php esc_html_e( 'Import now', 'megop-inline-related-content' ); ?></button>
				<span class="megop-irc-status" data-megop-status="import"></span>
			</p>
		</div>
	<?php endif; ?>

	<div class="megop-irc-card">
		<h2><?php esc_html_e( 'Maintenance', 'megop-inline-related-content' ); ?></h2>
		<p class="megop-irc-inline-actions">
			<button type="button" class="button" data-megop-purge="1"><?php esc_html_e( 'Purge page caches', 'megop-inline-related-content' ); ?></button>
			<button type="button" class="button" data-megop-reset="1"><?php esc_html_e( 'Reset settings to defaults', 'megop-inline-related-content' ); ?></button>
			<span class="megop-irc-status" data-megop-status="maintenance"></span>
		</p>
		<p class="description"><?php esc_html_e( 'Reset keeps computed targets and statistics. WP-CLI: wp megop-irc rebuild --all · wp megop-irc test <id> · wp megop-irc status · wp megop-irc mode live', 'megop-inline-related-content' ); ?></p>
	</div>

	<div class="megop-irc-card megop-irc-card--wide">
		<h2><?php esc_html_e( 'Export / import settings', 'megop-inline-related-content' ); ?></h2>
		<?php Megop_IRC_Admin::form_open( 'tools' ); ?>
		<div class="megop-irc-field">
			<label for="megop_irc_json"><?php esc_html_e( 'Settings as JSON', 'megop-inline-related-content' ); ?></label>
			<textarea id="megop_irc_json" name="megop_irc_json" rows="10" class="large-text code" dir="ltr"><?php echo esc_textarea( $export ); ?></textarea>
			<p class="description"><?php esc_html_e( 'Copy this to move the configuration to another site. Paste a JSON document and save to import it; unknown keys are ignored, missing keys keep their current value.', 'megop-inline-related-content' ); ?></p>
		</div>
		<p class="megop-irc-actions"><button type="submit" name="megop_irc_import_json" value="1" class="button"><?php esc_html_e( 'Import JSON', 'megop-inline-related-content' ); ?></button></p>
		</form>
	</div>

	<div class="megop-irc-card megop-irc-card--wide">
		<h2><?php esc_html_e( 'Manual placement', 'megop-inline-related-content' ); ?></h2>
		<p><?php esc_html_e( 'Shortcode:', 'megop-inline-related-content' ); ?> <code>[megop_related]</code>: <?php esc_html_e( 'uses the automatic targets of the current post; automatic insertion is skipped in that post.', 'megop-inline-related-content' ); ?></p>
		<p><code>[megop_related posts="12,345" count="2" style="line" label="See also" image="0"]</code>: <?php esc_html_e( 'explicit targets, number of links, style, label and image switch.', 'megop-inline-related-content' ); ?></p>
		<p><?php esc_html_e( 'The block editor has a “Megop related box” block with the same options, and the classic editor toolbar has a “Related” button.', 'megop-inline-related-content' ); ?></p>
	</div>
</div>
