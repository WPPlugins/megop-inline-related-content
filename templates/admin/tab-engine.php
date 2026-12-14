<?php
/**
 * Engine tab.
 *
 * @package Megop_Inline_Related_Content
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- included from inside Megop_IRC_Admin::render(); every variable here is a function local.
$s          = $vars['s'];
$categories = $vars['categories'];
$tags       = $vars['tags'];
$has_index  = Megop_IRC_Integrations::has_linkindex();
$usage      = isset( $vars['usage'] ) ? (array) $vars['usage'] : array();
Megop_IRC_Admin::form_open( 'engine' );
if ( isset( $_GET['rebuild'] ) && '1' === $_GET['rebuild'] ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
	?>
	<div class="notice notice-warning inline"><p><?php esc_html_e( 'Engine settings changed. Rebuild the index from the Overview tab so every post uses the new rules.', 'megop-inline-related-content' ); ?></p></div>
<?php endif; ?>
<div class="megop-irc-grid">
	<div class="megop-irc-card">
		<h2><?php esc_html_e( 'Signal weights', 'megop-inline-related-content' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Each signal scores 0 to 1. Categories, titles and keywords are weighted and added up into a relevance score; recency and inbound links multiply that score, so they only reorder posts that are already relevant. Set a weight to 0 to ignore a signal.', 'megop-inline-related-content' ); ?></p>
		<?php Megop_IRC_Admin::number( 'w_category', __( 'Shared categories (rarer categories count more)', 'megop-inline-related-content' ), '', array( 'min' => 0, 'max' => 10, 'step' => 0.1 ) ); ?>
		<?php Megop_IRC_Admin::number( 'w_title', __( 'Title and heading overlap (Persian-aware, IDF weighted)', 'megop-inline-related-content' ), '', array( 'min' => 0, 'max' => 10, 'step' => 0.1 ) ); ?>
		<?php Megop_IRC_Admin::number( 'w_keywords', __( 'Megop SEO keywords of the target found in this post', 'megop-inline-related-content' ), __( 'Uses the keyword list each post has in Megop SEO. Neutral when Megop SEO is not installed.', 'megop-inline-related-content' ), array( 'min' => 0, 'max' => 10, 'step' => 0.1 ) ); ?>
		<?php Megop_IRC_Admin::number( 'w_recency', __( 'Recency of the target', 'megop-inline-related-content' ), '', array( 'min' => 0, 'max' => 10, 'step' => 0.1 ) ); ?>
		<?php Megop_IRC_Admin::number( 'w_inlinks', __( 'Few inbound internal links (spread link equity to orphans)', 'megop-inline-related-content' ), $has_index ? __( 'Megop SEO link index detected.', 'megop-inline-related-content' ) : __( 'Needs the Megop SEO link index; neutral otherwise.', 'megop-inline-related-content' ), array( 'min' => 0, 'max' => 10, 'step' => 0.1 ) ); ?>
	</div>

	<div class="megop-irc-card">
		<h2><?php esc_html_e( 'Candidates', 'megop-inline-related-content' ); ?></h2>
		<?php Megop_IRC_Admin::checkbox( 'title_expansion', __( 'Also consider posts from other categories whose title shares a specific word', 'megop-inline-related-content' ) ); ?>
		<?php Megop_IRC_Admin::checkbox( 'avoid_already_linked', __( 'Skip targets this post already links to in its text', 'megop-inline-related-content' ) ); ?>
		<?php Megop_IRC_Admin::checkbox( 'exclude_noindex', __( 'Never target noindex posts (Rank Math / Yoast)', 'megop-inline-related-content' ) ); ?>
		<?php Megop_IRC_Admin::number( 'min_age_hours', __( 'Target must be at least this old (hours)', 'megop-inline-related-content' ), __( 'Fresh posts are often still being edited.', 'megop-inline-related-content' ), array( 'min' => 0, 'max' => 8760 ) ); ?>
		<?php Megop_IRC_Admin::number( 'max_age_days', __( 'Ignore targets older than (days, 0 = no limit)', 'megop-inline-related-content' ), '', array( 'min' => 0, 'max' => 36500 ) ); ?>
		<?php Megop_IRC_Admin::number( 'candidates_per_post', __( 'Targets stored per post', 'megop-inline-related-content' ), __( 'The top of this list is what gets shown; the rest is the reserve when a target is unpublished or blocked.', 'megop-inline-related-content' ), array( 'min' => 3, 'max' => 40 ) ); ?>
		<?php Megop_IRC_Admin::number( 'diversity', __( 'Variety among the targets of one post (0 = off, 1 = strongest)', 'megop-inline-related-content' ), __( 'Discounts a target whose headline repeats one already chosen for the same post, so the boxes are not three versions of the same idea.', 'megop-inline-related-content' ), array( 'min' => 0, 'max' => 1, 'step' => 0.05 ) ); ?>
		<?php Megop_IRC_Admin::number( 'min_score', __( 'Lowest score worth showing (0 = show the best whatever it scores)', 'megop-inline-related-content' ), __( 'A post whose best candidates all fall below this gets no box at all. Use the test tool to see real scores before raising it.', 'megop-inline-related-content' ), array( 'min' => 0, 'max' => 10, 'step' => 0.1 ) ); ?>
		<?php Megop_IRC_Admin::select( 'rotation', __( 'Rotation', 'megop-inline-related-content' ), array(
			'none'   => __( 'Stable: the same targets until the index changes', 'megop-inline-related-content' ),
			'weekly' => __( 'Weekly: shuffle among the top candidates every week', 'megop-inline-related-content' ),
		), __( 'Stable targets are best for search engines and page caches.', 'megop-inline-related-content' ) ); ?>
		<?php Megop_IRC_Admin::checkbox( 'daily_refresh', __( 'Refresh old target lists a little every day', 'megop-inline-related-content' ) ); ?>
	</div>

	<div class="megop-irc-card">
		<h2><?php esc_html_e( 'Link distribution', 'megop-inline-related-content' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Boxes are built while the page is rendered, so the links inside them are never written into the post text and no link index can see them. Left alone, the plugin keeps giving the orphan bonus to a post it has already linked from hundreds of others.', 'megop-inline-related-content' ); ?></p>
		<?php Megop_IRC_Admin::checkbox( 'count_own_links', __( 'Count the links this plugin renders as inbound links', 'megop-inline-related-content' ), __( 'Works together with the inbound-links weight above; set that weight to 0 and this does nothing.', 'megop-inline-related-content' ) ); ?>
		<?php Megop_IRC_Admin::number( 'max_uses_per_target', __( 'Send a target to the reserve after this many uses (0 = never)', 'megop-inline-related-content' ), __( 'Nothing is thrown away: a saturated target keeps its place in the stored list and only stops taking the visible slots, so no post ends up with fewer boxes.', 'megop-inline-related-content' ), array( 'min' => 0, 'max' => 100000 ) ); ?>
		<?php Megop_IRC_Admin::number( 'w_reciprocal', __( 'Penalty for a target that links back to this post (0 = off, 0.9 = strongest)', 'megop-inline-related-content' ), __( 'Two articles that point at each other send the same reader back and forth and leave the rest of the site untouched. A content link back costs the full penalty, a box pointing back costs most of it.', 'megop-inline-related-content' ), array( 'min' => 0, 'max' => 0.9, 'step' => 0.05 ) ); ?>
		<?php if ( ! empty( $usage['targets'] ) ) : ?>
			<p class="description"><?php echo esc_html( sprintf(
				/* translators: 1: number of distinct targets. 2: uses of the most linked target. 3: median uses. */
				__( 'Right now: %1$s targets in use, the most linked one is shown in %2$s posts, the middle one in %3$s.', 'megop-inline-related-content' ),
				number_format_i18n( $usage['targets'] ),
				number_format_i18n( $usage['max'] ),
				number_format_i18n( $usage['median'] )
			) ); ?></p>
		<?php endif; ?>
	</div>

	<div class="megop-irc-card megop-irc-card--wide">
		<h2><?php esc_html_e( 'Exclusions', 'megop-inline-related-content' ); ?></h2>
		<div class="megop-irc-cols">
			<div class="megop-irc-field">
				<label><?php esc_html_e( 'Never target posts in these categories', 'megop-inline-related-content' ); ?></label>
				<input type="hidden" name="s[exclude_categories]" value="">
				<div class="megop-irc-scroll">
					<?php foreach ( $categories as $cat ) : ?>
						<label class="megop-irc-check"><input type="checkbox" name="s[exclude_categories][]" value="<?php echo (int) $cat->term_id; ?>" <?php checked( in_array( (int) $cat->term_id, array_map( 'intval', (array) $s['exclude_categories'] ), true ) ); ?>> <span><?php echo esc_html( $cat->name ); ?> <small>(<?php echo esc_html( number_format_i18n( $cat->count ) ); ?>)</small></span></label>
					<?php endforeach; ?>
				</div>
			</div>
			<div class="megop-irc-field">
				<label><?php esc_html_e( 'Never target posts with these tags', 'megop-inline-related-content' ); ?></label>
				<input type="hidden" name="s[exclude_tags]" value="">
				<div class="megop-irc-scroll">
					<?php if ( empty( $tags ) ) : ?>
						<p class="description"><?php esc_html_e( 'No tags on this site.', 'megop-inline-related-content' ); ?></p>
					<?php endif; ?>
					<?php foreach ( $tags as $tag ) : ?>
						<label class="megop-irc-check"><input type="checkbox" name="s[exclude_tags][]" value="<?php echo (int) $tag->term_id; ?>" <?php checked( in_array( (int) $tag->term_id, array_map( 'intval', (array) $s['exclude_tags'] ), true ) ); ?>> <span><?php echo esc_html( $tag->name ); ?> <small>(<?php echo esc_html( number_format_i18n( $tag->count ) ); ?>)</small></span></label>
					<?php endforeach; ?>
				</div>
			</div>
		</div>
		<div class="megop-irc-field">
			<label for="s_exclude_posts"><?php esc_html_e( 'Posts that get no boxes and are never targets (IDs, comma separated)', 'megop-inline-related-content' ); ?></label>
			<input type="text" class="large-text" id="s_exclude_posts" name="s[exclude_posts]" value="<?php echo esc_attr( implode( ', ', array_map( 'intval', (array) $s['exclude_posts'] ) ) ); ?>">
			<p class="description"><?php esc_html_e( 'The meta box on each post offers the same switches individually.', 'megop-inline-related-content' ); ?></p>
		</div>
	</div>
</div>
<?php Megop_IRC_Admin::form_close(); ?>
