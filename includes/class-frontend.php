<?php
/**
 * Front-end integration: content filter, shortcode, block, assets.
 *
 * @package Megop_Inline_Related_Content
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Puts boxes into content.
 */
final class Megop_IRC_Frontend {

	/**
	 * Posts already processed in this request.
	 *
	 * @var array
	 */
	private static $done = array();

	/**
	 * Posts where a manual box (shortcode/block) was rendered.
	 *
	 * @var array
	 */
	private static $manual = array();

	/**
	 * Register hooks.
	 */
	public static function hooks() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_filter( 'the_content', array( __CLASS__, 'filter_content' ), (int) Megop_IRC_Settings::get( 'hook_priority', 30 ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'maybe_enqueue_styles' ) );
		add_action( 'wp_footer', array( __CLASS__, 'maybe_enqueue_beacon' ), 1 );
	}

	/**
	 * Shortcode and block.
	 */
	public static function register() {
		add_shortcode( 'megop_related', array( __CLASS__, 'shortcode' ) );

		if ( function_exists( 'register_block_type' ) ) {
			$script = MEGOP_IRC_PATH . 'assets/js/block.js';
			wp_register_script( 'megop-irc-block', MEGOP_IRC_URL . 'assets/js/block.js', array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-server-side-render', 'wp-i18n' ), is_file( $script ) ? (string) filemtime( $script ) : MEGOP_IRC_VERSION, true );
			wp_set_script_translations( 'megop-irc-block', 'megop-inline-related-content', MEGOP_IRC_PATH . 'languages' );
			register_block_type( 'megop/related-box', array(
				'api_version'     => 2,
				'editor_script'   => 'megop-irc-block',
				'render_callback' => array( __CLASS__, 'render_block' ),
				'attributes'      => array(
					'posts' => array( 'type' => 'string', 'default' => '' ),
					'count' => array( 'type' => 'number', 'default' => 1 ),
					'style' => array( 'type' => 'string', 'default' => '' ),
					'label' => array( 'type' => 'string', 'default' => '' ),
				),
			) );
		}
	}

	/**
	 * Is the current request a singular view we handle?
	 *
	 * @return WP_Post|null
	 */
	private static function current_post() {
		if ( is_admin() || is_feed() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return null;
		}
		$types = (array) Megop_IRC_Settings::get( 'post_types' );
		if ( empty( $types ) || ! is_singular( $types ) ) {
			return null;
		}
		$post = get_post();
		if ( ! $post || (int) get_queried_object_id() !== (int) $post->ID ) {
			return null;
		}
		return $post;
	}

	/**
	 * Are automatic boxes active for this view (live, or admin preview)?
	 *
	 * @return bool
	 */
	private static function is_live() {
		if ( ! Megop_IRC_Settings::get( 'enabled' ) ) {
			return false;
		}
		if ( 'live' === Megop_IRC_Settings::get( 'mode' ) ) {
			return true;
		}
		// Shadow mode: only an administrator previewing explicitly sees boxes.
		return Megop_IRC_Renderer::is_preview();
	}

	/**
	 * the_content filter.
	 *
	 * @param string $content Content.
	 * @return string
	 */
	public static function filter_content( $content ) {
		$post = self::current_post();
		if ( ! $post || isset( self::$done[ $post->ID ] ) ) {
			return $content;
		}
		// Excerpt generation (meta descriptions, cards) and anything that runs
		// before the body starts must never consume the one insertion pass.
		if ( doing_filter( 'get_the_excerpt' ) || ! did_action( 'wp_head' ) || '' === trim( $content ) ) {
			return $content;
		}
		self::$done[ $post->ID ] = true;

		if ( ! self::is_live() || isset( self::$manual[ $post->ID ] ) || Megop_IRC_Engine::is_disabled( $post->ID ) ) {
			return $content;
		}
		if ( false !== strpos( $content, 'megop-irc' ) ) {
			return $content; // Boxes already present (manual or a second pass).
		}

		$result = self::inject( $post, $content );
		return is_array( $result ) ? $result['html'] : $content;
	}

	/**
	 * Compute and insert boxes for a post's content.
	 *
	 * @param WP_Post $post    Post.
	 * @param string  $content Rendered content.
	 * @param bool    $explain Return placement details.
	 * @return array|null {html, boxes, words, chosen, reasons}
	 */
	public static function inject( $post, $content, $explain = false ) {
		$s        = Megop_IRC_Settings::all();
		$segments = Megop_IRC_Splitter::segments( $content );
		$total    = Megop_IRC_Splitter::total_words( $segments );
		$reasons  = array();

		$boxes = Megop_IRC_Engine::boxes_for( $post->ID );
		if ( $total < (int) $s['min_words_post'] ) {
			$reasons[] = sprintf( 'too_short:%d<%d', $total, (int) $s['min_words_post'] );
			$boxes     = 0;
		}
		$per   = max( 1, (int) $s['links_per_box'] );
		$need  = ( $boxes + ( ! empty( $s['end_box'] ) ? 1 : 0 ) ) * $per;
		$ids   = $need > 0 ? Megop_IRC_Engine::targets( $post->ID, $need ) : array();
		if ( $need > 0 && empty( $ids ) ) {
			$reasons[] = 'no_targets';
		}
		$posts = array();
		if ( ! empty( $ids ) ) {
			$objects = get_posts( array(
				'post__in'               => $ids,
				'post_type'              => (array) $s['post_types'],
				'post_status'            => 'publish',
				'posts_per_page'         => count( $ids ),
				'orderby'                => 'post__in',
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
				'ignore_sticky_posts'    => true,
			) );
			foreach ( (array) $objects as $o ) {
				$posts[] = $o;
			}
		}

		$chosen = array();
		if ( $boxes > 0 && ! empty( $posts ) ) {
			$points = Megop_IRC_Splitter::points( $segments, Megop_IRC_Settings::no_box_after_classes() );
			$chosen = Megop_IRC_Splitter::place( $points, $total, array(
				'boxes'          => $boxes,
				'min_before'     => (int) $s['min_words_before'],
				'min_between'    => (int) $s['min_words_between'],
				'min_after'      => (int) $s['min_words_after'],
				'prefer_heading' => (int) $s['prefer_heading'],
				'snap_window'    => (int) $s['snap_window'],
			) );
			if ( empty( $chosen ) ) {
				$reasons[] = 'no_safe_position';
			}
		}

		$html_boxes = array();
		$cursor     = 0;
		foreach ( $chosen as $k => $point ) {
			$slice = array_slice( $posts, $cursor, $per );
			if ( empty( $slice ) ) {
				break;
			}
			$cursor      += $per;
			$html_boxes[] = Megop_IRC_Renderer::box( $slice, $k + 1, array( 'source' => $post->ID ) );
		}
		$chosen = array_slice( $chosen, 0, count( $html_boxes ) );

		$end = '';
		if ( ! empty( $s['end_box'] ) && $total >= (int) $s['min_words_post'] ) {
			$slice = array_slice( $posts, $cursor, $per );
			if ( ! empty( $slice ) ) {
				$end = Megop_IRC_Renderer::box( $slice, 0, array( 'source' => $post->ID ) );
			}
		}

		$out = ( empty( $html_boxes ) && '' === $end ) ? $content : Megop_IRC_Splitter::insert( $content, $segments, $chosen, $html_boxes, $end );

		$result = array(
			'html'    => $out,
			'boxes'   => count( $html_boxes ) + ( '' !== $end ? 1 : 0 ),
			'words'   => $total,
			'reasons' => $reasons,
		);
		if ( $explain ) {
			$result['segments'] = count( $segments );
			$result['chosen']   = array();
			foreach ( $chosen as $point ) {
				$result['chosen'][] = Megop_IRC_Splitter::describe( $point, $segments, $content );
			}
			$result['targets'] = array_map( function ( $p ) {
				return array( 'id' => $p->ID, 'title' => get_the_title( $p ) );
			}, $posts );
			$result['points'] = count( isset( $points ) ? $points : array() );
		}
		return $result;
	}

	/**
	 * [megop_related posts="12,34" count="1" style="card" label="..." image="1"]
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$a = shortcode_atts( array(
			'posts' => '',
			'count' => 1,
			'style' => '',
			'label' => '',
			'image' => '',
		), $atts, 'megop_related' );
		return self::manual_box( $a );
	}

	/**
	 * Block render callback.
	 *
	 * @param array $attributes Attributes.
	 * @return string
	 */
	public static function render_block( $attributes ) {
		$a = wp_parse_args( (array) $attributes, array(
			'posts' => '',
			'count' => 1,
			'style' => '',
			'label' => '',
			'image' => '',
		) );
		return self::manual_box( $a );
	}

	/**
	 * Shared shortcode/block renderer.
	 *
	 * @param array $a Attributes.
	 * @return string
	 */
	private static function manual_box( array $a ) {
		$post_id = (int) get_the_ID();
		$count   = max( 1, min( 3, (int) $a['count'] ) );
		$ids     = Megop_IRC_Settings::sanitize_id_list( $a['posts'] );
		if ( empty( $ids ) && $post_id > 0 ) {
			$ids = Megop_IRC_Engine::targets( $post_id, $count );
		}
		if ( $post_id > 0 ) {
			$ids = array_values( array_diff( $ids, array( $post_id ) ) );
		}
		if ( empty( $ids ) ) {
			return '';
		}
		$posts = get_posts( array(
			'post__in'            => array_slice( $ids, 0, $count ),
			'post_type'           => 'any',
			'post_status'         => 'publish',
			'posts_per_page'      => $count,
			'orderby'             => 'post__in',
			'no_found_rows'       => true,
			'ignore_sticky_posts' => true,
		) );
		if ( empty( $posts ) ) {
			return '';
		}
		if ( $post_id > 0 ) {
			self::$manual[ $post_id ] = true;
		}
		$opts = array( 'source' => $post_id );
		if ( '' !== $a['style'] ) {
			$opts['style'] = sanitize_key( $a['style'] );
		}
		if ( '' !== $a['label'] ) {
			$opts['label'] = sanitize_text_field( $a['label'] );
		}
		if ( '' !== (string) $a['image'] ) {
			$opts['show_image'] = ! empty( $a['image'] ) && '0' !== (string) $a['image'];
		}
		return Megop_IRC_Renderer::box( $posts, 0, $opts );
	}

	/**
	 * Enqueue CSS early on views that will likely show a box.
	 */
	public static function maybe_enqueue_styles() {
		$post = self::current_post();
		if ( ! $post ) {
			return;
		}
		$manual = false !== strpos( (string) $post->post_content, '[megop_related' ) || false !== strpos( (string) $post->post_content, 'wp:megop/related-box' );
		if ( ! $manual && ( ! self::is_live() || Megop_IRC_Engine::is_disabled( $post->ID ) ) ) {
			return;
		}
		Megop_IRC_Renderer::enqueue_styles();
	}

	/**
	 * Enqueue the beacon only when a box was actually rendered.
	 */
	public static function maybe_enqueue_beacon() {
		if ( Megop_IRC_Renderer::$rendered ) {
			Megop_IRC_Renderer::enqueue_beacon();
			if ( ! wp_style_is( Megop_IRC_Renderer::STYLE_HANDLE, 'enqueued' ) ) {
				Megop_IRC_Renderer::enqueue_styles();
			}
		}
	}
}
