<?php
/**
 * Appearance tab: every control on one side, a live preview of a real post on
 * the other. Changes are applied to the preview at once, before saving.
 *
 * @package Megop_Inline_Related_Content
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- included from inside Megop_IRC_Admin::render(); every variable here is a function local.
$s      = $vars['s'];
$styles = array(
	'card'   => array( __( 'Card', 'megop-inline-related-content' ), __( 'Thumbnail, label and title. The richest option.', 'megop-inline-related-content' ) ),
	'line'   => array( __( 'Line', 'megop-inline-related-content' ), __( 'A tinted single line: label and title, no image.', 'megop-inline-related-content' ) ),
	'button' => array( __( 'Button', 'megop-inline-related-content' ), __( 'Title with a call-to-action pill.', 'megop-inline-related-content' ) ),
	'bar'    => array( __( 'Bar', 'megop-inline-related-content' ), __( 'A gradient band with light text. Loud.', 'megop-inline-related-content' ) ),
);
$candidates = isset( $vars['candidates'] ) ? (array) $vars['candidates'] : array();
$devices    = array(
	__( 'Desktop', 'megop-inline-related-content' ),
	__( 'Tablet', 'megop-inline-related-content' ),
	__( 'Phone', 'megop-inline-related-content' ),
);
Megop_IRC_Admin::form_open( 'appearance' );
?>
<div class="megop-irc-appearance">
	<div class="megop-irc-appearance__controls">
		<div class="megop-irc-card">
			<h2><?php esc_html_e( 'Style', 'megop-inline-related-content' ); ?></h2>
			<div class="megop-irc-styles">
				<?php foreach ( $styles as $key => $info ) : ?>
					<label class="megop-irc-style<?php echo $s['style'] === $key ? ' is-selected' : ''; ?>">
						<input type="radio" name="s[style]" value="<?php echo esc_attr( $key ); ?>" <?php checked( $s['style'], $key ); ?>>
						<span class="megop-irc-style-demo megop-irc-style-demo--<?php echo esc_attr( $key ); ?>" aria-hidden="true"><i></i><b></b><em></em></span>
						<strong><?php echo esc_html( $info[0] ); ?></strong>
						<small><?php echo esc_html( $info[1] ); ?></small>
					</label>
				<?php endforeach; ?>
			</div>
			<div class="megop-irc-field">
				<label for="s_label"><?php esc_html_e( 'Label text', 'megop-inline-related-content' ); ?></label>
				<input type="text" id="s_label" name="s[label]" value="<?php echo esc_attr( $s['label'] ); ?>" placeholder="<?php echo esc_attr__( 'Read next', 'megop-inline-related-content' ); ?>" class="regular-text">
				<p class="description"><?php esc_html_e( 'Shown as the small chip above the title (and as the button text). Empty uses the translated default.', 'megop-inline-related-content' ); ?></p>
			</div>
			<?php Megop_IRC_Admin::checkbox( 'show_label', __( 'Show the label chip above the title', 'megop-inline-related-content' ), __( 'The button style keeps its call-to-action pill either way.', 'megop-inline-related-content' ) ); ?>
			<?php Megop_IRC_Admin::checkbox( 'show_image', __( 'Show the featured image (card style)', 'megop-inline-related-content' ) ); ?>
			<?php Megop_IRC_Admin::select( 'thumb_ratio', __( 'Thumbnail shape', 'megop-inline-related-content' ), array(
				'16_9' => __( '16:9 wide', 'megop-inline-related-content' ),
				'3_2'  => __( '3:2 photo', 'megop-inline-related-content' ),
				'4_3'  => __( '4:3 classic', 'megop-inline-related-content' ),
				'1_1'  => __( '1:1 square', 'megop-inline-related-content' ),
			) ); ?>
			<?php Megop_IRC_Admin::checkbox( 'show_excerpt', __( 'Show a one-line excerpt', 'megop-inline-related-content' ) ); ?>
			<?php Megop_IRC_Admin::checkbox( 'show_reading_time', __( 'Show the reading time', 'megop-inline-related-content' ) ); ?>
			<?php Megop_IRC_Admin::checkbox( 'show_arrow', __( 'Show the arrow', 'megop-inline-related-content' ) ); ?>
		</div>

		<div class="megop-irc-card">
			<h2><?php esc_html_e( 'Style test', 'megop-inline-related-content' ); ?></h2>
			<?php Megop_IRC_Admin::select( 'style_test', __( 'Compare styles', 'megop-inline-related-content' ), array(
				'off' => __( 'Off: every box uses the style chosen above', 'megop-inline-related-content' ),
				'ab'  => __( 'On: split the posts between the styles ticked below', 'megop-inline-related-content' ),
			), __( 'The split is derived from the post and the position, so a cached page always shows the same style. The Report tab compares the click-through rate of each style.', 'megop-inline-related-content' ) ); ?>
			<div class="megop-irc-field">
				<span class="megop-irc-field__label"><?php esc_html_e( 'Styles in the test', 'megop-inline-related-content' ); ?></span>
				<input type="hidden" name="s[ab_styles][]" value="">
				<?php foreach ( $styles as $key => $info ) : ?>
					<label class="megop-irc-inline-check">
						<input type="checkbox" name="s[ab_styles][]" value="<?php echo esc_attr( $key ); ?>" <?php checked( in_array( $key, (array) $s['ab_styles'], true ) ); ?>>
						<?php echo esc_html( $info[0] ); ?>
					</label>
				<?php endforeach; ?>
				<p class="description"><?php esc_html_e( 'Tick at least two. The preview below always shows the style chosen above.', 'megop-inline-related-content' ); ?></p>
			</div>
		</div>

		<div class="megop-irc-card">
			<h2><?php esc_html_e( 'Colors', 'megop-inline-related-content' ); ?></h2>
			<?php Megop_IRC_Admin::color( 'color_accent', __( 'Accent (line, label, button)', 'megop-inline-related-content' ) ); ?>
			<?php Megop_IRC_Admin::color( 'color_hover', __( 'Accent on hover', 'megop-inline-related-content' ) ); ?>
			<?php Megop_IRC_Admin::color( 'color_title', __( 'Title', 'megop-inline-related-content' ) ); ?>
			<?php Megop_IRC_Admin::color( 'color_title_hover', __( 'Title on hover', 'megop-inline-related-content' ) ); ?>
			<?php Megop_IRC_Admin::color( 'color_bg', __( 'Box background', 'megop-inline-related-content' ) ); ?>
			<?php Megop_IRC_Admin::color( 'color_label_text', __( 'Label text', 'megop-inline-related-content' ) ); ?>
			<p><button type="button" class="button" data-megop-palette="1"><?php esc_html_e( 'Reset to the Megop palette', 'megop-inline-related-content' ); ?></button></p>
			<p class="description"><?php esc_html_e( 'Contrast guide: the title colors must stay readable on the background (4.5:1). The accent is used for lines, chips and large bold text only.', 'megop-inline-related-content' ); ?></p>
		</div>

		<div class="megop-irc-card">
			<h2><?php esc_html_e( 'Shape and spacing', 'megop-inline-related-content' ); ?></h2>
			<?php Megop_IRC_Admin::number( 'radius', __( 'Corner radius (px)', 'megop-inline-related-content' ), '', array( 'min' => 0, 'max' => 60 ) ); ?>
			<?php Megop_IRC_Admin::checkbox( 'shadow', __( 'Soft shadow', 'megop-inline-related-content' ) ); ?>
			<?php Megop_IRC_Admin::number( 'margin_top', __( 'Space above (em)', 'megop-inline-related-content' ), '', array( 'min' => 0, 'max' => 10, 'step' => 0.1 ) ); ?>
			<?php Megop_IRC_Admin::number( 'margin_bottom', __( 'Space below (em)', 'megop-inline-related-content' ), '', array( 'min' => 0, 'max' => 10, 'step' => 0.1 ) ); ?>
			<?php Megop_IRC_Admin::select( 'dark_mode', __( 'Dark mode', 'megop-inline-related-content' ), array(
				'auto' => __( 'Follow the visitor system setting', 'megop-inline-related-content' ),
				'off'  => __( 'Always light', 'megop-inline-related-content' ),
			) ); ?>
		</div>

		<div class="megop-irc-card">
			<h2><?php esc_html_e( 'Typography', 'megop-inline-related-content' ); ?></h2>
			<table class="megop-irc-type">
				<thead>
					<tr>
						<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Setting', 'megop-inline-related-content' ); ?></span></th>
						<?php foreach ( $devices as $device ) : ?>
							<th scope="col"><?php echo esc_html( $device ); ?></th>
						<?php endforeach; ?>
					</tr>
				</thead>
				<tbody>
					<?php
					Megop_IRC_Admin::type_row(
						__( 'Font size (% of the article text)', 'megop-inline-related-content' ),
						array( 'font_scale', 'font_scale_tablet', 'font_scale_phone' ),
						$devices,
						'number',
						array( 'min' => 50, 'max' => 200 )
					);
					Megop_IRC_Admin::type_row(
						__( 'Line height', 'megop-inline-related-content' ),
						array( 'line_height', 'line_height_tablet', 'line_height_phone' ),
						$devices,
						'number',
						array( 'min' => 1, 'max' => 3, 'step' => 0.05 )
					);
					Megop_IRC_Admin::type_row(
						__( 'Title weight', 'megop-inline-related-content' ),
						array( 'title_weight', 'title_weight_tablet', 'title_weight_phone' ),
						$devices,
						'select',
						Megop_IRC_Admin::weight_options()
					);
					?>
				</tbody>
			</table>
			<p class="description"><?php esc_html_e( 'Each column stands on its own: tablet values take over below 1024px and phone values below 560px, so making the box smaller on a phone leaves the desktop untouched. Use the device buttons above the preview to see each one.', 'megop-inline-related-content' ); ?></p>
		</div>

		<div class="megop-irc-card">
			<h2><?php esc_html_e( 'Links and stylesheet', 'megop-inline-related-content' ); ?></h2>
			<?php Megop_IRC_Admin::select( 'link_target', __( 'Open links', 'megop-inline-related-content' ), array(
				'_self'  => __( 'In the same tab (recommended)', 'megop-inline-related-content' ),
				'_blank' => __( 'In a new tab', 'megop-inline-related-content' ),
			) ); ?>
			<?php Megop_IRC_Admin::select( 'css_mode', __( 'Stylesheet delivery', 'megop-inline-related-content' ), array(
				'file'   => __( 'Separate small file (cacheable)', 'megop-inline-related-content' ),
				'inline' => __( 'Inline in the page head', 'megop-inline-related-content' ),
			) ); ?>
		</div>
	</div>

	<div class="megop-irc-appearance__preview">
		<div class="megop-irc-card megop-irc-live">
			<h2><?php esc_html_e( 'Live preview', 'megop-inline-related-content' ); ?></h2>
			<?php if ( empty( $candidates ) ) : ?>
				<p class="description"><?php esc_html_e( 'No post has computed targets yet. Build the index from the Overview tab first.', 'megop-inline-related-content' ); ?></p>
			<?php else : ?>
				<div class="megop-irc-live__bar">
					<select data-megop-preview-post aria-label="<?php esc_attr_e( 'Preview on a real post', 'megop-inline-related-content' ); ?>">
						<?php foreach ( $candidates as $c ) : ?>
							<option value="<?php echo esc_url( $c['url'] ); ?>"><?php echo esc_html( mb_strimwidth( $c['title'], 0, 60, '…', 'UTF-8' ) ); ?></option>
						<?php endforeach; ?>
					</select>
					<span class="megop-irc-devices">
						<button type="button" class="button is-active" data-megop-device="1280"><?php echo esc_html( $devices[0] ); ?></button>
						<button type="button" class="button" data-megop-device="768"><?php echo esc_html( $devices[1] ); ?></button>
						<button type="button" class="button" data-megop-device="390"><?php echo esc_html( $devices[2] ); ?></button>
					</span>
					<button type="button" class="button" data-megop-preview-reload="1"><?php esc_html_e( 'Reload', 'megop-inline-related-content' ); ?></button>
					<a class="button-link" target="_blank" rel="noopener" data-megop-preview-open><?php esc_html_e( 'Open in a new tab', 'megop-inline-related-content' ); ?></a>
				</div>
				<div class="megop-irc-live__stage" data-megop-preview-stage>
					<div class="megop-irc-live__viewport" data-megop-preview-viewport>
						<iframe title="<?php esc_attr_e( 'Preview', 'megop-inline-related-content' ); ?>" data-megop-preview-frame></iframe>
					</div>
				</div>
				<p class="description"><?php esc_html_e( 'Every change here shows up in the preview at once, before you save. The preview is the real post in your theme; visitors see nothing until you save.', 'megop-inline-related-content' ); ?></p>
			<?php endif; ?>
		</div>
	</div>
</div>
<?php Megop_IRC_Admin::form_close(); ?>
