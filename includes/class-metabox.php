<?php
/**
 * Post editor meta box: per-post control over boxes and targets.
 *
 * @package Megop_Inline_Related_Content
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Meta box + save handler + classic editor button.
 */
final class Megop_IRC_Metabox {

	const NONCE = 'megop_irc_metabox';

	/**
	 * Register hooks.
	 */
	public static function hooks() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'add' ) );
		add_action( 'save_post', array( __CLASS__, 'save' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'mce_button' ) );
		add_filter( 'manage_posts_columns', array( __CLASS__, 'column' ) );
		add_action( 'manage_posts_custom_column', array( __CLASS__, 'column_value' ), 10, 2 );
	}

	/**
	 * Add the box to enabled post types.
	 */
	public static function add() {
		foreach ( (array) Megop_IRC_Settings::get( 'post_types' ) as $type ) {
			add_meta_box( 'megop_irc_box', __( 'Megop related boxes', 'megop-inline-related-content' ), array( __CLASS__, 'render' ), $type, 'side', 'default' );
		}
	}

	/**
	 * Render the box.
	 *
	 * @param WP_Post $post Post.
	 */
	public static function render( $post ) {
		wp_nonce_field( self::NONCE, self::NONCE );
		$disabled  = '1' === (string) get_post_meta( $post->ID, Megop_IRC_Engine::META_DISABLED, true );
		$no_target = '1' === (string) get_post_meta( $post->ID, Megop_IRC_Engine::META_NO_TARGET, true );
		$boxes     = get_post_meta( $post->ID, Megop_IRC_Engine::META_BOXES, true );
		$pinned    = Megop_IRC_Engine::id_list( get_post_meta( $post->ID, Megop_IRC_Engine::META_PINNED, true ) );
		$blocked   = Megop_IRC_Engine::id_list( get_post_meta( $post->ID, Megop_IRC_Engine::META_BLOCKED, true ) );
		$stored    = get_post_meta( $post->ID, Megop_IRC_Engine::META_RELATED, true );
		$built     = (int) get_post_meta( $post->ID, Megop_IRC_Engine::META_BUILT, true );
		?>
		<p>
			<label><input type="checkbox" name="megop_irc[disabled]" value="1" <?php checked( $disabled ); ?>> <?php esc_html_e( 'No boxes in this post', 'megop-inline-related-content' ); ?></label>
		</p>
		<p>
			<label><input type="checkbox" name="megop_irc[no_target]" value="1" <?php checked( $no_target ); ?>> <?php esc_html_e( 'Never suggest this post in other posts', 'megop-inline-related-content' ); ?></label>
		</p>
		<p>
			<label for="megop_irc_boxes"><?php esc_html_e( 'Boxes in this post (empty = default)', 'megop-inline-related-content' ); ?></label><br>
			<input type="number" min="0" max="10" id="megop_irc_boxes" name="megop_irc[boxes]" value="<?php echo esc_attr( (string) $boxes ); ?>" style="width:6em">
		</p>
		<p>
			<label for="megop_irc_pinned"><?php esc_html_e( 'Pinned target IDs (shown first)', 'megop-inline-related-content' ); ?></label><br>
			<input type="text" id="megop_irc_pinned" name="megop_irc[pinned]" value="<?php echo esc_attr( implode( ', ', $pinned ) ); ?>" class="widefat" placeholder="12, 345">
		</p>
		<p>
			<label for="megop_irc_blocked"><?php esc_html_e( 'Blocked target IDs (never shown here)', 'megop-inline-related-content' ); ?></label><br>
			<input type="text" id="megop_irc_blocked" name="megop_irc[blocked]" value="<?php echo esc_attr( implode( ', ', $blocked ) ); ?>" class="widefat" placeholder="12, 345">
		</p>
		<?php if ( is_array( $stored ) && ! empty( $stored ) ) : ?>
			<p><strong><?php esc_html_e( 'Current targets', 'megop-inline-related-content' ); ?></strong>
				<?php if ( $built ) : ?>
					<span class="description">(<?php echo esc_html( human_time_diff( $built ) ); ?>)</span>
				<?php endif; ?>
			</p>
			<ol style="margin:0 1.2em .6em 0;padding:0;font-size:12px;line-height:1.5">
				<?php foreach ( array_slice( $stored, 0, 6 ) as $row ) : ?>
					<li><a href="<?php echo esc_url( get_edit_post_link( (int) $row['id'] ) ); ?>"><?php echo esc_html( get_the_title( (int) $row['id'] ) ); ?></a> <span class="description"><?php echo esc_html( number_format_i18n( (float) $row['s'], 2 ) ); ?></span></li>
				<?php endforeach; ?>
			</ol>
		<?php else : ?>
			<p class="description"><?php esc_html_e( 'No targets computed yet. They are built after publishing.', 'megop-inline-related-content' ); ?></p>
		<?php endif; ?>
		<p class="description"><?php esc_html_e( 'Shortcode: [megop_related] places a box manually.', 'megop-inline-related-content' ); ?></p>
		<?php
	}

	/**
	 * Save meta.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post.
	 */
	public static function save( $post_id, $post ) {
		if ( ! isset( $_POST[ self::NONCE ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE ] ) ), self::NONCE ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$in = isset( $_POST['megop_irc'] ) && is_array( $_POST['megop_irc'] ) ? wp_unslash( $_POST['megop_irc'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each leaf sanitized below.

		self::flag( $post_id, Megop_IRC_Engine::META_DISABLED, ! empty( $in['disabled'] ) );
		self::flag( $post_id, Megop_IRC_Engine::META_NO_TARGET, ! empty( $in['no_target'] ) );

		$boxes = isset( $in['boxes'] ) ? trim( (string) $in['boxes'] ) : '';
		if ( '' === $boxes ) {
			delete_post_meta( $post_id, Megop_IRC_Engine::META_BOXES );
		} else {
			update_post_meta( $post_id, Megop_IRC_Engine::META_BOXES, max( 0, min( 10, (int) $boxes ) ) );
		}
		foreach ( array( 'pinned' => Megop_IRC_Engine::META_PINNED, 'blocked' => Megop_IRC_Engine::META_BLOCKED ) as $field => $key ) {
			$ids = isset( $in[ $field ] ) ? Megop_IRC_Settings::sanitize_id_list( (string) $in[ $field ] ) : array();
			$ids = array_values( array_diff( $ids, array( (int) $post_id ) ) );
			if ( empty( $ids ) ) {
				delete_post_meta( $post_id, $key );
			} else {
				update_post_meta( $post_id, $key, $ids );
			}
		}
		if ( $post instanceof WP_Post && 'publish' === $post->post_status ) {
			Megop_IRC_Integrations::purge_post( $post_id );
		}
	}

	/**
	 * Store a boolean flag as "1" or delete it.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $key     Meta key.
	 * @param bool   $on      Value.
	 */
	private static function flag( $post_id, $key, $on ) {
		if ( $on ) {
			update_post_meta( $post_id, $key, '1' );
		} else {
			delete_post_meta( $post_id, $key );
		}
	}

	/**
	 * Classic editor button.
	 */
	public static function mce_button() {
		global $typenow;
		if ( ! $typenow || ! in_array( $typenow, (array) Megop_IRC_Settings::get( 'post_types' ), true ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_posts' ) || 'true' !== get_user_option( 'rich_editing' ) ) {
			return;
		}
		add_filter( 'mce_external_plugins', function ( $plugins ) {
			$plugins['megop_irc'] = MEGOP_IRC_URL . 'assets/js/editor-button.js';
			return $plugins;
		} );
		add_filter( 'mce_buttons', function ( $buttons ) {
			$buttons[] = 'megop_irc';
			return $buttons;
		} );
		// Labels for the TinyMCE plugin file.
		$data = wp_json_encode( array(
			'title' => __( 'Insert a Megop related box', 'megop-inline-related-content' ),
			'text'  => __( 'Related', 'megop-inline-related-content' ),
		) );
		wp_register_script( 'megop-irc-mce', false, array(), MEGOP_IRC_VERSION, false );
		wp_enqueue_script( 'megop-irc-mce' );
		wp_add_inline_script( 'megop-irc-mce', 'window.megopIrcMce = ' . $data . ';' );
	}

	/**
	 * Column in the posts list.
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public static function column( $columns ) {
		global $typenow;
		if ( $typenow && in_array( $typenow, (array) Megop_IRC_Settings::get( 'post_types' ), true ) ) {
			$columns['megop_irc'] = __( 'Related', 'megop-inline-related-content' );
		}
		return $columns;
	}

	/**
	 * Column value: number of computed targets.
	 *
	 * @param string $column  Column.
	 * @param int    $post_id Post ID.
	 */
	public static function column_value( $column, $post_id ) {
		if ( 'megop_irc' !== $column ) {
			return;
		}
		if ( '1' === (string) get_post_meta( $post_id, Megop_IRC_Engine::META_DISABLED, true ) ) {
			echo '<span style="color:#a00">' . esc_html__( 'off', 'megop-inline-related-content' ) . '</span>';
			return;
		}
		$stored = get_post_meta( $post_id, Megop_IRC_Engine::META_RELATED, true );
		$n      = is_array( $stored ) ? count( $stored ) : 0;
		echo $n > 0 ? esc_html( number_format_i18n( $n ) ) : '<span style="color:#999">-</span>';
	}
}
