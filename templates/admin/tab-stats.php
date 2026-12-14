<?php
/**
 * Statistics tab.
 *
 * @package Megop_Inline_Related_Content
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- included from inside Megop_IRC_Admin::render(); every variable here is a function local.
$s       = $vars['s'];
$days    = (int) $vars['days'];
$summary = $vars['summary'];
$ctr     = $summary['impressions'] > 0 ? round( 100 * $summary['clicks'] / $summary['impressions'], 2 ) : 0;
$max_day = 0;
foreach ( $summary['by_day'] as $d ) {
	$max_day = max( $max_day, (int) $d['impressions'] );
}
$ctr_of = function ( $imp, $clk ) {
	return $imp > 0 ? number_format_i18n( 100 * $clk / $imp, 2 ) . '%' : '-';
};
$style_names = array(
	'card'   => __( 'Card', 'megop-inline-related-content' ),
	'line'   => __( 'Line', 'megop-inline-related-content' ),
	'button' => __( 'Button', 'megop-inline-related-content' ),
	'bar'    => __( 'Bar', 'megop-inline-related-content' ),
);
?>
<?php if ( ! $s['tracking'] ) : ?>
	<div class="notice notice-warning inline"><p><?php esc_html_e( 'Tracking is switched off in General settings; nothing new is being counted.', 'megop-inline-related-content' ); ?></p></div>
<?php endif; ?>
<p class="megop-irc-range">
	<?php foreach ( array( 7, 30, 90, 365 ) as $n ) : ?>
		<a class="button<?php echo $days === $n ? ' button-primary' : ''; ?>" href="<?php echo esc_url( add_query_arg( 'days', $n, Megop_IRC_Admin::url( 'stats' ) ) ); ?>"><?php echo esc_html( sprintf( /* translators: %s: number of days. */ _n( 'Last %s day', 'Last %s days', $n, 'megop-inline-related-content' ), number_format_i18n( $n ) ) ); ?></a>
	<?php endforeach; ?>
</p>
<div class="megop-irc-grid">
	<div class="megop-irc-card megop-irc-card--wide">
		<div class="megop-irc-kpis megop-irc-kpis--4">
			<div class="megop-irc-kpi"><span class="megop-irc-kpi-num"><?php echo esc_html( number_format_i18n( $summary['impressions'] ) ); ?></span><span class="megop-irc-kpi-label"><?php esc_html_e( 'box views', 'megop-inline-related-content' ); ?></span></div>
			<div class="megop-irc-kpi"><span class="megop-irc-kpi-num"><?php echo esc_html( number_format_i18n( $summary['clicks'] ) ); ?></span><span class="megop-irc-kpi-label"><?php esc_html_e( 'clicks', 'megop-inline-related-content' ); ?></span></div>
			<div class="megop-irc-kpi"><span class="megop-irc-kpi-num"><?php echo esc_html( number_format_i18n( $ctr, 2 ) ); ?>%</span><span class="megop-irc-kpi-label"><?php esc_html_e( 'CTR', 'megop-inline-related-content' ); ?></span></div>
			<div class="megop-irc-kpi"><span class="megop-irc-kpi-num"><?php echo esc_html( number_format_i18n( $summary['sources'] ) ); ?></span><span class="megop-irc-kpi-label"><?php esc_html_e( 'posts with views', 'megop-inline-related-content' ); ?></span></div>
		</div>
		<?php if ( ! empty( $summary['by_day'] ) ) : ?>
			<div class="megop-irc-bars" role="img" aria-label="<?php esc_attr_e( 'Daily box views', 'megop-inline-related-content' ); ?>">
				<?php foreach ( $summary['by_day'] as $d ) : ?>
					<?php $h = $max_day > 0 ? max( 2, (int) round( 100 * (int) $d['impressions'] / $max_day ) ) : 2; ?>
					<span class="megop-irc-bar" style="height:<?php echo (int) $h; ?>%" title="<?php echo esc_attr( $d['day'] . ': ' . number_format_i18n( (int) $d['impressions'] ) . ' / ' . number_format_i18n( (int) $d['clicks'] ) ); ?>"></span>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
	</div>

	<div class="megop-irc-card">
		<h2><?php esc_html_e( 'By position', 'megop-inline-related-content' ); ?></h2>
		<table class="widefat striped megop-irc-table">
			<thead><tr><th><?php esc_html_e( 'Position', 'megop-inline-related-content' ); ?></th><th><?php esc_html_e( 'Views', 'megop-inline-related-content' ); ?></th><th><?php esc_html_e( 'Clicks', 'megop-inline-related-content' ); ?></th><th><?php esc_html_e( 'CTR', 'megop-inline-related-content' ); ?></th></tr></thead>
			<tbody>
			<?php if ( empty( $summary['by_position'] ) ) : ?>
				<tr><td colspan="4"><?php esc_html_e( 'No data yet.', 'megop-inline-related-content' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $summary['by_position'] as $row ) : ?>
				<tr>
					<td><?php echo 0 === (int) $row['position'] ? esc_html__( 'Manual / end', 'megop-inline-related-content' ) : esc_html( number_format_i18n( (int) $row['position'] ) ); ?></td>
					<td><?php echo esc_html( number_format_i18n( (int) $row['impressions'] ) ); ?></td>
					<td><?php echo esc_html( number_format_i18n( (int) $row['clicks'] ) ); ?></td>
					<td><?php echo esc_html( $ctr_of( (int) $row['impressions'], (int) $row['clicks'] ) ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	</div>

	<div class="megop-irc-card">
		<h2><?php esc_html_e( 'By style', 'megop-inline-related-content' ); ?></h2>
		<table class="widefat striped megop-irc-table">
			<thead><tr><th><?php esc_html_e( 'Style', 'megop-inline-related-content' ); ?></th><th><?php esc_html_e( 'Views', 'megop-inline-related-content' ); ?></th><th><?php esc_html_e( 'Clicks', 'megop-inline-related-content' ); ?></th><th><?php esc_html_e( 'CTR', 'megop-inline-related-content' ); ?></th></tr></thead>
			<tbody>
			<?php if ( empty( $summary['by_style'] ) ) : ?>
				<tr><td colspan="4"><?php esc_html_e( 'No data yet.', 'megop-inline-related-content' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $summary['by_style'] as $row ) : ?>
				<tr>
					<td><?php echo esc_html( isset( $style_names[ $row['style'] ] ) ? $style_names[ $row['style'] ] : $row['style'] ); ?></td>
					<td><?php echo esc_html( number_format_i18n( (int) $row['impressions'] ) ); ?></td>
					<td><?php echo esc_html( number_format_i18n( (int) $row['clicks'] ) ); ?></td>
					<td><?php echo esc_html( $ctr_of( (int) $row['impressions'], (int) $row['clicks'] ) ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	</div>

	<?php
	$lists = array(
		'top_targets' => array( __( 'Most clicked targets', 'megop-inline-related-content' ), $vars['top_targets'] ),
		'top_sources' => array( __( 'Posts whose boxes get the most clicks', 'megop-inline-related-content' ), $vars['top_sources'] ),
		'silent'      => array( __( 'Posts with many views and no clicks', 'megop-inline-related-content' ), $vars['silent'] ),
	);
	foreach ( $lists as $key => $list ) :
		?>
		<div class="megop-irc-card<?php echo 'silent' === $key ? ' megop-irc-card--wide' : ''; ?>">
			<h2><?php echo esc_html( $list[0] ); ?></h2>
			<table class="widefat striped megop-irc-table">
				<thead><tr><th><?php esc_html_e( 'Post', 'megop-inline-related-content' ); ?></th><th><?php esc_html_e( 'Views', 'megop-inline-related-content' ); ?></th><th><?php esc_html_e( 'Clicks', 'megop-inline-related-content' ); ?></th><th><?php esc_html_e( 'CTR', 'megop-inline-related-content' ); ?></th></tr></thead>
				<tbody>
				<?php if ( empty( $list[1] ) ) : ?>
					<tr><td colspan="4"><?php esc_html_e( 'No data yet.', 'megop-inline-related-content' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $list[1] as $row ) : ?>
					<?php $pid = (int) $row['id']; $title = get_the_title( $pid ); ?>
					<tr>
						<td>
							<?php if ( $title ) : ?>
								<a href="<?php echo esc_url( get_permalink( $pid ) ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $title ); ?></a>
								<a class="megop-irc-edit" href="<?php echo esc_url( get_edit_post_link( $pid ) ); ?>"><?php esc_html_e( 'edit', 'megop-inline-related-content' ); ?></a>
							<?php else : ?>
								#<?php echo (int) $pid; ?>
							<?php endif; ?>
						</td>
						<td><?php echo esc_html( number_format_i18n( (int) $row['impressions'] ) ); ?></td>
						<td><?php echo esc_html( number_format_i18n( (int) $row['clicks'] ) ); ?></td>
						<td><?php echo esc_html( $ctr_of( (int) $row['impressions'], (int) $row['clicks'] ) ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	<?php endforeach; ?>
</div>
