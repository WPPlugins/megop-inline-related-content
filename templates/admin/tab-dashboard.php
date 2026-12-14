<?php
/**
 * Overview tab.
 *
 * @package Megop_Inline_Related_Content
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- included from inside Megop_IRC_Admin::render(); every variable here is a function local.
$s        = $vars['s'];
$state    = $vars['state'];
$coverage = $vars['coverage'];
$summary  = $vars['summary'];
$ctr      = $summary['impressions'] > 0 ? round( 100 * $summary['clicks'] / $summary['impressions'], 2 ) : 0;
$mode     = $s['mode'];
?>
<div class="megop-irc-grid">
	<div class="megop-irc-card megop-irc-card--wide">
		<h2><?php esc_html_e( 'Status', 'megop-inline-related-content' ); ?></h2>
		<p>
			<?php if ( ! $s['enabled'] ) : ?>
				<span class="megop-irc-pill megop-irc-pill--off"><?php esc_html_e( 'Disabled', 'megop-inline-related-content' ); ?></span>
				<?php esc_html_e( 'The plugin is switched off in General settings.', 'megop-inline-related-content' ); ?>
			<?php elseif ( 'live' === $mode ) : ?>
				<span class="megop-irc-pill megop-irc-pill--live"><?php esc_html_e( 'Live', 'megop-inline-related-content' ); ?></span>
				<?php esc_html_e( 'Boxes are inserted into published posts.', 'megop-inline-related-content' ); ?>
			<?php else : ?>
				<span class="megop-irc-pill megop-irc-pill--shadow"><?php esc_html_e( 'Shadow', 'megop-inline-related-content' ); ?></span>
				<?php esc_html_e( 'Targets are computed, nothing is shown to visitors. Administrators can preview any post by adding ?megop_irc_preview=1 to its address.', 'megop-inline-related-content' ); ?>
			<?php endif; ?>
		</p>
		<p class="megop-irc-inline-actions">
			<?php if ( 'live' === $mode ) : ?>
				<button type="button" class="button" data-megop-mode="shadow"><?php esc_html_e( 'Switch to shadow mode', 'megop-inline-related-content' ); ?></button>
			<?php else : ?>
				<button type="button" class="button button-primary" data-megop-mode="live"><?php esc_html_e( 'Go live', 'megop-inline-related-content' ); ?></button>
			<?php endif; ?>
			<button type="button" class="button" data-megop-purge="1"><?php esc_html_e( 'Purge page caches', 'megop-inline-related-content' ); ?></button>
			<span class="megop-irc-status" data-megop-status="mode"></span>
		</p>
	</div>

	<div class="megop-irc-card">
		<h2><?php esc_html_e( 'Index', 'megop-inline-related-content' ); ?></h2>
		<div class="megop-irc-kpis">
			<div class="megop-irc-kpi"><span class="megop-irc-kpi-num"><?php echo esc_html( number_format_i18n( $coverage['built'] ) ); ?></span><span class="megop-irc-kpi-label"><?php esc_html_e( 'posts with targets', 'megop-inline-related-content' ); ?></span></div>
			<div class="megop-irc-kpi"><span class="megop-irc-kpi-num"><?php echo esc_html( number_format_i18n( $coverage['missing'] ) ); ?></span><span class="megop-irc-kpi-label"><?php esc_html_e( 'without targets', 'megop-inline-related-content' ); ?></span></div>
			<div class="megop-irc-kpi"><span class="megop-irc-kpi-num"><?php echo esc_html( number_format_i18n( (int) $state['remaining'] ) ); ?></span><span class="megop-irc-kpi-label"><?php esc_html_e( 'in queue', 'megop-inline-related-content' ); ?></span></div>
		</div>
		<p class="megop-irc-inline-actions">
			<button type="button" class="button" data-megop-rebuild="start"><?php esc_html_e( 'Rebuild all', 'megop-inline-related-content' ); ?></button>
			<?php if ( (int) $state['remaining'] > 0 ) : ?>
				<button type="button" class="button" data-megop-rebuild="resume"><?php esc_html_e( 'Continue queue', 'megop-inline-related-content' ); ?></button>
				<button type="button" class="button-link" data-megop-rebuild="cancel"><?php esc_html_e( 'Cancel', 'megop-inline-related-content' ); ?></button>
			<?php endif; ?>
			<span class="megop-irc-status" data-megop-status="rebuild"></span>
		</p>
		<?php if ( ! empty( $state['full_finished'] ) ) : ?>
			<p class="description"><?php echo esc_html( sprintf( /* translators: %s: relative time. */ __( 'Last full build finished %s ago.', 'megop-inline-related-content' ), human_time_diff( (int) $state['full_finished'] ) ) ); ?></p>
		<?php endif; ?>
	</div>

	<div class="megop-irc-card">
		<h2><?php esc_html_e( 'Last 7 days', 'megop-inline-related-content' ); ?></h2>
		<div class="megop-irc-kpis">
			<div class="megop-irc-kpi"><span class="megop-irc-kpi-num"><?php echo esc_html( number_format_i18n( $summary['impressions'] ) ); ?></span><span class="megop-irc-kpi-label"><?php esc_html_e( 'box views', 'megop-inline-related-content' ); ?></span></div>
			<div class="megop-irc-kpi"><span class="megop-irc-kpi-num"><?php echo esc_html( number_format_i18n( $summary['clicks'] ) ); ?></span><span class="megop-irc-kpi-label"><?php esc_html_e( 'clicks', 'megop-inline-related-content' ); ?></span></div>
			<div class="megop-irc-kpi"><span class="megop-irc-kpi-num"><?php echo esc_html( number_format_i18n( $ctr, 2 ) ); ?>%</span><span class="megop-irc-kpi-label"><?php esc_html_e( 'CTR', 'megop-inline-related-content' ); ?></span></div>
		</div>
		<p><a href="<?php echo esc_url( Megop_IRC_Admin::url( 'stats' ) ); ?>"><?php esc_html_e( 'Full statistics', 'megop-inline-related-content' ); ?></a></p>
	</div>

	<div class="megop-irc-card megop-irc-card--wide">
		<h2><?php esc_html_e( 'Test a post', 'megop-inline-related-content' ); ?></h2>
		<p class="description"><?php esc_html_e( 'See the computed targets with their score breakdown, the exact positions the boxes would take, and why a post gets fewer boxes than expected.', 'megop-inline-related-content' ); ?></p>
		<p class="megop-irc-inline-actions">
			<input type="number" min="1" class="regular-text" style="width:10em" data-megop-test-id placeholder="<?php esc_attr_e( 'Post ID', 'megop-inline-related-content' ); ?>">
			<button type="button" class="button" data-megop-test="explain"><?php esc_html_e( 'Analyze', 'megop-inline-related-content' ); ?></button>
			<button type="button" class="button" data-megop-test="save"><?php esc_html_e( 'Analyze and save targets', 'megop-inline-related-content' ); ?></button>
			<span class="megop-irc-status" data-megop-status="test"></span>
		</p>
		<div class="megop-irc-test-result" data-megop-test-result hidden></div>
	</div>
</div>
