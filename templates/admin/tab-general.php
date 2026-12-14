<?php
/**
 * General tab.
 *
 * @package Megop_Inline_Related_Content
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- included from inside Megop_IRC_Admin::render(); every variable here is a function local.
$s     = $vars['s'];
$types = get_post_types( array( 'public' => true ), 'objects' );
Megop_IRC_Admin::form_open( 'general' );
?>
<div class="megop-irc-grid">
	<div class="megop-irc-card">
		<h2><?php esc_html_e( 'Activation', 'megop-inline-related-content' ); ?></h2>
		<?php Megop_IRC_Admin::checkbox( 'enabled', __( 'Enable the plugin', 'megop-inline-related-content' ) ); ?>
		<?php Megop_IRC_Admin::select( 'mode', __( 'Mode', 'megop-inline-related-content' ), array(
			'shadow' => __( 'Shadow: compute targets, show nothing', 'megop-inline-related-content' ),
			'live'   => __( 'Live: insert boxes into posts', 'megop-inline-related-content' ),
		), __( 'Shadow mode lets you build and inspect the index safely before visitors see anything.', 'megop-inline-related-content' ) ); ?>
		<div class="megop-irc-field">
			<label><?php esc_html_e( 'Post types', 'megop-inline-related-content' ); ?></label>
			<input type="hidden" name="s[post_types]" value="">
			<?php foreach ( $types as $type ) : ?>
				<?php if ( 'attachment' === $type->name ) { continue; } ?>
				<label class="megop-irc-check"><input type="checkbox" name="s[post_types][]" value="<?php echo esc_attr( $type->name ); ?>" <?php checked( in_array( $type->name, (array) $s['post_types'], true ) ); ?>> <span><?php echo esc_html( $type->labels->name ); ?> <code><?php echo esc_html( $type->name ); ?></code></span></label>
			<?php endforeach; ?>
			<p class="description"><?php esc_html_e( 'Boxes are inserted into single views of these types and their posts are the only possible targets.', 'megop-inline-related-content' ); ?></p>
		</div>
	</div>

	<div class="megop-irc-card">
		<h2><?php esc_html_e( 'How many', 'megop-inline-related-content' ); ?></h2>
		<?php Megop_IRC_Admin::number( 'boxes', __( 'Boxes per post', 'megop-inline-related-content' ), __( 'Long posts get all of them, short posts fewer, depending on the placement rules.', 'megop-inline-related-content' ), array( 'min' => 0, 'max' => 10 ) ); ?>
		<?php Megop_IRC_Admin::number( 'links_per_box', __( 'Links per box', 'megop-inline-related-content' ), __( '1 keeps the classic single suggestion; 2 or 3 render a small list.', 'megop-inline-related-content' ), array( 'min' => 1, 'max' => 3 ) ); ?>
		<?php Megop_IRC_Admin::checkbox( 'end_box', __( 'Add one more box after the last paragraph', 'megop-inline-related-content' ) ); ?>
	</div>

	<div class="megop-irc-card">
		<h2><?php esc_html_e( 'Advanced', 'megop-inline-related-content' ); ?></h2>
		<?php Megop_IRC_Admin::number( 'hook_priority', __( 'the_content filter priority', 'megop-inline-related-content' ), __( 'Default 30: after paragraphs, shortcodes and table-of-contents plugins, before auto-linkers that run last.', 'megop-inline-related-content' ), array( 'min' => 1, 'max' => 100000 ) ); ?>
		<?php Megop_IRC_Admin::checkbox( 'tracking', __( 'Count impressions and clicks (lightweight beacon)', 'megop-inline-related-content' ), __( 'The only JavaScript the plugin adds to the front end. Works with page caches.', 'megop-inline-related-content' ) ); ?>
		<?php Megop_IRC_Admin::number( 'stats_retention_days', __( 'Keep statistics for (days)', 'megop-inline-related-content' ), '', array( 'min' => 7, 'max' => 3650 ) ); ?>
		<?php Megop_IRC_Admin::checkbox( 'delete_data_on_uninstall', __( 'Delete all plugin data when the plugin is uninstalled', 'megop-inline-related-content' ) ); ?>
	</div>
</div>
<?php Megop_IRC_Admin::form_close(); ?>
