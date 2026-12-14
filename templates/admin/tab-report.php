<?php
/**
 * Internal linking report tab.
 *
 * @package Megop_Inline_Related_Content
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- included from inside Megop_IRC_Admin::render(); every variable here is a function local.
$s       = $vars['s'];
$r       = $vars['report'];
$summary = $vars['summary'];
$hist    = (array) $r['hist'];
$hist_mx = max( 1, max( array_map( 'intval', array_values( $hist ) ) ) );
$ctr_of  = function ( $imp, $clk ) {
	return $imp > 0 ? number_format_i18n( 100 * $clk / $imp, 2 ) . '%' : '-';
};
$style_names = array(
	'card'   => __( 'Card', 'megop-inline-related-content' ),
	'line'   => __( 'Line', 'megop-inline-related-content' ),
	'button' => __( 'Button', 'megop-inline-related-content' ),
	'bar'    => __( 'Bar', 'megop-inline-related-content' ),
);
?>
<p class="megop-irc-range">
	<a class="button button-primary" href="<?php echo esc_url( add_query_arg( 'refresh', 1, Megop_IRC_Admin::url( 'report' ) ) ); ?>"><?php esc_html_e( 'Count again', 'megop-inline-related-content' ); ?></a>
	<span class="description">
		<?php
		echo esc_html(
			sprintf(
				/* translators: %s: human readable time difference. */
				__( 'Counted %s ago. The figures are kept for an hour.', 'megop-inline-related-content' ),
				human_time_diff( (int) $r['built_at'], time() )
			)
		);
		?>
	</span>
</p>

<?php if ( empty( $r['posts'] ) ) : ?>
	<div class="notice notice-warning inline"><p><?php esc_html_e( 'No target lists are stored yet. Build the index on the Overview tab first.', 'megop-inline-related-content' ); ?></p></div>
<?php endif; ?>

<div class="megop-irc-grid">
	<div class="megop-irc-card megop-irc-card--wide">
		<div class="megop-irc-kpis megop-irc-kpis--4">
			<div class="megop-irc-kpi"><span class="megop-irc-kpi-num"><?php echo esc_html( number_format_i18n( (int) $r['links'] ) ); ?></span><span class="megop-irc-kpi-label"><?php esc_html_e( 'links rendered', 'megop-inline-related-content' ); ?></span></div>
			<div class="megop-irc-kpi"><span class="megop-irc-kpi-num"><?php echo esc_html( number_format_i18n( (int) $r['targets'] ) ); ?></span><span class="megop-irc-kpi-label"><?php esc_html_e( 'different targets', 'megop-inline-related-content' ); ?></span></div>
			<div class="megop-irc-kpi"><span class="megop-irc-kpi-num"><?php echo esc_html( number_format_i18n( (float) $r['top50_share'], 1 ) ); ?>%</span><span class="megop-irc-kpi-label"><?php esc_html_e( 'share of the top 50', 'megop-inline-related-content' ); ?></span></div>
			<div class="megop-irc-kpi"><span class="megop-irc-kpi-num"><?php echo esc_html( number_format_i18n( (int) $r['max'] ) ); ?></span><span class="megop-irc-kpi-label"><?php esc_html_e( 'most used target', 'megop-inline-related-content' ); ?></span></div>
		</div>
		<p class="description">
			<?php
			echo esc_html(
				sprintf(
					/* translators: 1: number of posts, 2: median number of uses. */
					__( '%1$s posts carry boxes. A target is used %2$s times in the middle of the range.', 'megop-inline-related-content' ),
					number_format_i18n( (int) $r['posts'] ),
					number_format_i18n( (int) $r['median'] )
				)
			);
			?>
		</p>
	</div>

	<div class="megop-irc-card">
		<h2><?php esc_html_e( 'How often one target is used', 'megop-inline-related-content' ); ?></h2>
		<table class="widefat striped megop-irc-table">
			<thead><tr><th><?php esc_html_e( 'Uses', 'megop-inline-related-content' ); ?></th><th><?php esc_html_e( 'Targets', 'megop-inline-related-content' ); ?></th><th></th></tr></thead>
			<tbody>
			<?php foreach ( $hist as $bucket => $n ) : ?>
				<tr>
					<td><?php echo esc_html( $bucket ); ?></td>
					<td><?php echo esc_html( number_format_i18n( (int) $n ) ); ?></td>
					<td class="megop-irc-hist"><span style="width:<?php echo (int) round( 100 * (int) $n / $hist_mx ); ?>%"></span></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<p class="description"><?php esc_html_e( 'A long tail on the left and a short head on the right is what spreads link equity.', 'megop-inline-related-content' ); ?></p>
	</div>

	<div class="megop-irc-card">
		<h2><?php esc_html_e( 'Closed loops and rescued orphans', 'megop-inline-related-content' ); ?></h2>
		<table class="widefat striped megop-irc-table">
			<tbody>
				<tr>
					<td><?php esc_html_e( 'Rendered links whose target links back in its text', 'megop-inline-related-content' ); ?></td>
					<td><strong><?php echo esc_html( number_format_i18n( (int) $r['recip'] ) ); ?></strong> (<?php echo esc_html( number_format_i18n( (float) $r['recip_share'], 1 ) ); ?>%)</td>
				</tr>
				<tr>
					<td><?php esc_html_e( 'Posts with at least one such link', 'megop-inline-related-content' ); ?></td>
					<td><strong><?php echo esc_html( number_format_i18n( (int) $r['recip_posts'] ) ); ?></strong></td>
				</tr>
				<tr>
					<td><?php esc_html_e( 'Targets with no link to them anywhere in the text of the site', 'megop-inline-related-content' ); ?></td>
					<td><strong><?php echo esc_html( number_format_i18n( (int) $r['rescued'] ) ); ?></strong> (<?php echo esc_html( number_format_i18n( (float) $r['rescued_share'], 1 ) ); ?>%)</td>
				</tr>
				<?php if ( (int) $s['max_uses_per_target'] > 0 ) : ?>
					<tr>
						<td><?php esc_html_e( 'Targets that reached the cap', 'megop-inline-related-content' ); ?></td>
						<td><strong><?php echo esc_html( number_format_i18n( (int) $r['saturated'] ) ); ?></strong></td>
					</tr>
				<?php endif; ?>
			</tbody>
		</table>
		<?php if ( empty( $r['has_index'] ) ) : ?>
			<p class="description"><?php esc_html_e( 'Without the Megop SEO link index the first and third rows cannot be counted.', 'megop-inline-related-content' ); ?></p>
		<?php else : ?>
			<p class="description">
				<?php
				echo esc_html(
					sprintf(
						/* translators: %s: current penalty value. */
						__( 'The penalty for a target that links back is set to %s on the Engine tab. Raise it and rebuild to close more loops.', 'megop-inline-related-content' ),
						number_format_i18n( (float) $s['w_reciprocal'], 2 )
					)
				);
				?>
			</p>
		<?php endif; ?>
	</div>

	<div class="megop-irc-card">
		<h2><?php esc_html_e( 'Click-through rate per style', 'megop-inline-related-content' ); ?></h2>
		<table class="widefat striped megop-irc-table">
			<thead><tr><th><?php esc_html_e( 'Style', 'megop-inline-related-content' ); ?></th><th><?php esc_html_e( 'Views', 'megop-inline-related-content' ); ?></th><th><?php esc_html_e( 'Clicks', 'megop-inline-related-content' ); ?></th><th><?php esc_html_e( 'CTR', 'megop-inline-related-content' ); ?></th></tr></thead>
			<tbody>
			<?php if ( empty( $summary['by_style'] ) ) : ?>
				<tr><td colspan="4"><?php esc_html_e( 'No data yet.', 'megop-inline-related-content' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( (array) $summary['by_style'] as $row ) : ?>
				<tr>
					<td><?php echo esc_html( isset( $style_names[ $row['style'] ] ) ? $style_names[ $row['style'] ] : $row['style'] ); ?></td>
					<td><?php echo esc_html( number_format_i18n( (int) $row['impressions'] ) ); ?></td>
					<td><?php echo esc_html( number_format_i18n( (int) $row['clicks'] ) ); ?></td>
					<td><?php echo esc_html( $ctr_of( (int) $row['impressions'], (int) $row['clicks'] ) ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<p class="description">
			<?php if ( 'ab' === $s['style_test'] ) : ?>
				<?php esc_html_e( 'A style test is running. Give it enough views before you pick a winner, and remember that one style may suit some posts better than others.', 'megop-inline-related-content' ); ?>
			<?php else : ?>
				<?php esc_html_e( 'Last 30 days. Switch the style test on in Appearance to compare two or more looks on the same site.', 'megop-inline-related-content' ); ?>
			<?php endif; ?>
		</p>
	</div>

	<div class="megop-irc-card megop-irc-card--wide">
		<h2><?php esc_html_e( 'Most used targets', 'megop-inline-related-content' ); ?></h2>
		<table class="widefat striped megop-irc-table">
			<thead><tr><th><?php esc_html_e( 'Post', 'megop-inline-related-content' ); ?></th><th><?php esc_html_e( 'Boxes pointing at it', 'megop-inline-related-content' ); ?></th></tr></thead>
			<tbody>
			<?php if ( empty( $r['top'] ) ) : ?>
				<tr><td colspan="2"><?php esc_html_e( 'No data yet.', 'megop-inline-related-content' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( (array) $r['top'] as $id => $n ) : ?>
				<?php
				$pid   = (int) $id;
				$title = get_the_title( $pid );
				?>
				<tr>
					<td>
						<?php if ( $title ) : ?>
							<a href="<?php echo esc_url( get_permalink( $pid ) ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $title ); ?></a>
							<a class="megop-irc-edit" href="<?php echo esc_url( get_edit_post_link( $pid ) ); ?>"><?php esc_html_e( 'edit', 'megop-inline-related-content' ); ?></a>
						<?php else : ?>
							#<?php echo (int) $pid; ?>
						<?php endif; ?>
					</td>
					<td><?php echo esc_html( number_format_i18n( (int) $n ) ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	</div>
</div>
