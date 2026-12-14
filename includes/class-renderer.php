<?php
/**
 * Box markup and styling.
 *
 * @package Megop_Inline_Related_Content
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders semantic, RTL-first boxes and the CSS that styles them.
 */
final class Megop_IRC_Renderer {

	const STYLE_HANDLE = 'megop-irc';

	/**
	 * Did this request render at least one box?
	 *
	 * @var bool
	 */
	public static $rendered = false;

	/**
	 * Is an administrator previewing the boxes on this request?
	 *
	 * In preview mode every optional part of a box is rendered and the parts
	 * that are switched off are hidden with CSS instead, so the appearance
	 * screen can turn them on and off live without reloading the page.
	 *
	 * @return bool
	 */
	public static function is_preview() {
		static $preview = null;
		if ( null === $preview ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only preview flag; the capability below is the check that matters.
			$preview = isset( $_GET['megop_irc_preview'] ) && current_user_can( 'manage_options' );
		}
		return $preview;
	}

	/**
	 * Rules that hide the parts a preview renders but the settings switch off.
	 *
	 * @return string
	 */
	public static function preview_css() {
		$s   = Megop_IRC_Settings::all();
		$p   = '.megop-irc[data-megop-irc-preview]';
		$css = $p . ' .megop-irc__btn{display:none}'
			. $p . '.megop-irc--button .megop-irc__btn{display:inline-flex}'
			. $p . '.megop-irc--button .megop-irc__label{display:none}'
			. $p . '.megop-irc--button .megop-irc__arrow{display:none}'
			. $p . '.megop-irc--line .megop-irc__media{display:none}';
		if ( empty( $s['show_label'] ) ) {
			$css .= $p . ' .megop-irc__label{display:none}';
		}
		if ( empty( $s['show_image'] ) ) {
			$css .= $p . ' .megop-irc__media{display:none}';
		}
		if ( empty( $s['show_excerpt'] ) ) {
			$css .= $p . ' .megop-irc__excerpt{display:none}';
		}
		if ( empty( $s['show_reading_time'] ) ) {
			$css .= $p . ' .megop-irc__meta{display:none}';
		}
		if ( empty( $s['show_arrow'] ) ) {
			$css .= $p . ' .megop-irc__arrow{display:none}';
		}
		return $css;
	}

	/**
	 * Render one box.
	 *
	 * @param WP_Post[] $targets  Target posts (1..3).
	 * @param int       $position 1-based position in the article (0 = manual/end).
	 * @param array     $opts     Overrides: style, label, show_image, show_excerpt, show_reading_time, show_arrow, source.
	 * @return string
	 */
	public static function box( array $targets, $position, array $opts = array() ) {
		$targets = array_values( array_filter( $targets, function ( $p ) {
			return $p instanceof WP_Post;
		} ) );
		if ( empty( $targets ) ) {
			return '';
		}
		$s     = Megop_IRC_Settings::all();
		$label = isset( $opts['label'] ) ? (string) $opts['label'] : (string) $s['label'];
		if ( '' === trim( $label ) ) {
			$label = __( 'Read next', 'megop-inline-related-content' );
		}
		$preview      = self::is_preview();
		$show_label   = isset( $opts['show_label'] ) ? (bool) $opts['show_label'] : (bool) $s['show_label'];
		$show_image   = isset( $opts['show_image'] ) ? (bool) $opts['show_image'] : (bool) $s['show_image'];
		$show_excerpt = isset( $opts['show_excerpt'] ) ? (bool) $opts['show_excerpt'] : (bool) $s['show_excerpt'];
		$show_time    = isset( $opts['show_reading_time'] ) ? (bool) $opts['show_reading_time'] : (bool) $s['show_reading_time'];
		$show_arrow   = isset( $opts['show_arrow'] ) ? (bool) $opts['show_arrow'] : (bool) $s['show_arrow'];
		if ( $preview ) {
			$show_label   = true;
			$show_image   = true;
			$show_excerpt = true;
			$show_time    = true;
			$show_arrow   = true;
		}
		$source       = isset( $opts['source'] ) ? (int) $opts['source'] : (int) get_the_ID();
		$target_attr  = ( '_blank' === $s['link_target'] ) ? '_blank' : '_self';
		$position     = (int) $position;
		$style        = isset( $opts['style'] ) ? sanitize_key( $opts['style'] ) : self::style_for( $s, $source, $position );
		if ( ! in_array( $style, array( 'line', 'card', 'button', 'bar' ), true ) ) {
			$style = 'card';
		}

		$classes = array( 'megop-irc', 'megop-irc--' . $style, 'megop-irc--pos-' . $position );
		if ( count( $targets ) > 1 ) {
			$classes[] = 'megop-irc--multi';
		}
		if ( 'auto' === $s['dark_mode'] ) {
			$classes[] = 'megop-irc--dark-auto';
		}
		if ( ! empty( $s['shadow'] ) ) {
			$classes[] = 'megop-irc--shadow';
		}
		if ( 'line' === $style || ! $show_image ) {
			$classes[] = 'megop-irc--no-image';
		}

		$items = array();
		foreach ( $targets as $t ) {
			$items[] = self::item( $t, $style, $label, $show_label, $show_image, $show_excerpt, $show_time, $show_arrow, $target_attr, count( $targets ) > 1 );
		}

		$data = sprintf( '%d:%d:%s', $source, $position, $style );
		$html = '<aside class="' . esc_attr( implode( ' ', $classes ) ) . '" data-megop-irc="' . esc_attr( $data ) . '"';
		if ( $preview ) {
			$html .= ' data-megop-irc-preview="1"';
		}
		if ( ! empty( $s['tracking'] ) && $source > 0 && ! $preview ) {
			// The beacon reads its endpoint from the markup, so it keeps working
			// when a JS optimizer moves, combines or delays inline scripts.
			$html .= ' data-megop-irc-endpoint="' . esc_url( rest_url( 'megop-irc/v1/beacon' ) ) . '"';
		}
		$html .= ' aria-label="' . esc_attr( $label ) . '">';
		if ( count( $items ) > 1 ) {
			if ( $show_label ) {
				$html .= '<span class="megop-irc__label megop-irc__label--group">' . esc_html( $label ) . '</span>';
			}
			$html .= '<ul class="megop-irc__list">';
			foreach ( $items as $it ) {
				$html .= '<li class="megop-irc__item">' . $it . '</li>';
			}
			$html .= '</ul>';
		} else {
			$html .= $items[0];
		}
		$html .= '</aside>';

		self::$rendered = true;
		return $html;
	}

	/**
	 * The style one box uses. While a test runs, the style is derived from the
	 * post and the position, so a cached page always shows the same look and
	 * the counters stay comparable.
	 *
	 * @param array $s        Settings.
	 * @param int   $source   Source post ID.
	 * @param int   $position Position in the article.
	 * @return string
	 */
	private static function style_for( array $s, $source, $position ) {
		if ( 'ab' !== $s['style_test'] || self::is_preview() ) {
			return (string) $s['style'];
		}
		$pool = array();
		foreach ( (array) $s['ab_styles'] as $v ) {
			$v = sanitize_key( (string) $v );
			if ( in_array( $v, array( 'line', 'card', 'button', 'bar' ), true ) ) {
				$pool[] = $v;
			}
		}
		$pool = array_values( array_unique( $pool ) );
		if ( count( $pool ) < 2 ) {
			return (string) $s['style'];
		}
		return $pool[ abs( crc32( (int) $source . ':' . (int) $position ) ) % count( $pool ) ];
	}

	/**
	 * One link inside a box.
	 *
	 * @param WP_Post $t            Target.
	 * @param string  $style        Style.
	 * @param string  $label        Label.
	 * @param bool    $show_label   Show the label chip.
	 * @param bool    $show_image   Show thumbnail.
	 * @param bool    $show_excerpt Show excerpt.
	 * @param bool    $show_time    Show reading time.
	 * @param bool    $show_arrow   Show arrow.
	 * @param string  $target_attr  Link target.
	 * @param bool    $in_group     Part of a multi-link box.
	 * @return string
	 */
	private static function item( $t, $style, $label, $show_label, $show_image, $show_excerpt, $show_time, $show_arrow, $target_attr, $in_group ) {
		$preview = self::is_preview();
		$url     = get_permalink( $t );
		$title   = get_the_title( $t );
		$html    = '<a class="megop-irc__link" href="' . esc_url( $url ) . '" target="' . esc_attr( $target_attr ) . '" data-megop-irc-target="' . (int) $t->ID . '">';

		if ( $show_image && ( 'line' !== $style || $preview ) && has_post_thumbnail( $t ) ) {
			$img = get_the_post_thumbnail( $t, 'medium', array(
				'class'    => 'megop-irc__img',
				'loading'  => 'lazy',
				'decoding' => 'async',
				'alt'      => $title,
			) );
			if ( $img ) {
				$html .= '<span class="megop-irc__media">' . $img . '</span>';
			}
		}

		$html .= '<span class="megop-irc__body">';
		if ( ! $in_group && $show_label && ( 'button' !== $style || $preview ) ) {
			$html .= '<span class="megop-irc__label">' . esc_html( $label ) . '</span>';
		}
		$html .= '<span class="megop-irc__title">' . esc_html( $title ) . '</span>';
		if ( $show_time ) {
			$min = Megop_IRC_Integrations::reading_minutes( $t );
			/* translators: %s: number of minutes. */
			$html .= '<span class="megop-irc__meta">' . esc_html( sprintf( _n( '%s minute read', '%s minutes read', $min, 'megop-inline-related-content' ), number_format_i18n( $min ) ) ) . '</span>';
		}
		if ( $show_excerpt ) {
			$excerpt = has_excerpt( $t ) ? $t->post_excerpt : wp_trim_words( Megop_IRC_Text::plain( $t->post_content ), 22, '…' );
			if ( '' !== $excerpt ) {
				$html .= '<span class="megop-irc__excerpt">' . esc_html( $excerpt ) . '</span>';
			}
		}
		if ( 'button' === $style || ( $preview && ! $in_group ) ) {
			$html .= '<span class="megop-irc__btn">' . esc_html( $label ) . self::arrow_svg() . '</span>';
		}
		$html .= '</span>';

		if ( $show_arrow && ( 'button' !== $style || $preview ) && ! $in_group ) {
			$html .= '<span class="megop-irc__arrow" aria-hidden="true">' . self::arrow_svg() . '</span>';
		}
		$html .= '</a>';
		return $html;
	}

	/**
	 * Inline arrow icon; flips automatically in RTL through CSS.
	 *
	 * @return string
	 */
	private static function arrow_svg() {
		return '<svg class="megop-irc__svg" viewBox="0 0 24 24" width="20" height="20" focusable="false" aria-hidden="true"><path d="M5 12h12m0 0-5-5m5 5-5 5" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
	}

	/**
	 * CSS variables derived from settings.
	 *
	 * @return string
	 */
	public static function css_vars() {
		$s   = Megop_IRC_Settings::all();
		$acc = self::rgb( $s['color_accent'] );
		$ttl = self::rgb( $s['color_title'] );
		$hov = self::rgb( $s['color_hover'] );
		$css = '.megop-irc{'
			. '--mirc-accent:' . $s['color_accent'] . ';'
			. '--mirc-accent-rgb:' . $acc . ';'
			. '--mirc-hover:' . $s['color_hover'] . ';'
			. '--mirc-hover-rgb:' . $hov . ';'
			. '--mirc-title:' . $s['color_title'] . ';'
			. '--mirc-title-rgb:' . $ttl . ';'
			. '--mirc-title-hover:' . $s['color_title_hover'] . ';'
			. '--mirc-bg:' . $s['color_bg'] . ';'
			. '--mirc-label-text:' . $s['color_label_text'] . ';'
			. '--mirc-radius:' . (int) $s['radius'] . 'px;'
			. '--mirc-mt:' . (float) $s['margin_top'] . 'em;'
			. '--mirc-mb:' . (float) $s['margin_bottom'] . 'em;'
			. '--mirc-thumb-ratio:' . self::ratio( $s ) . ';'
			. self::type_vars( $s, '' )
			. '}';
		// Typography is set per breakpoint, so a smaller size on the phone does
		// not shrink the desktop.
		$css .= '@media (max-width:1024px){.megop-irc{' . self::type_vars( $s, '_tablet' ) . '}}';
		$css .= '@media (max-width:560px){.megop-irc{' . self::type_vars( $s, '_phone' ) . '}}';
		return $css;
	}

	/**
	 * Preview-only rules, appended to the variable block.
	 *
	 * @return string
	 */
	private static function extra_css() {
		return self::is_preview() ? "\n" . self::preview_css() : '';
	}

	/**
	 * The three typography variables for one breakpoint.
	 *
	 * @param array  $s      Settings.
	 * @param string $suffix '', '_tablet' or '_phone'.
	 * @return string
	 */
	private static function type_vars( array $s, $suffix ) {
		$scale  = isset( $s[ 'font_scale' . $suffix ] ) ? (int) $s[ 'font_scale' . $suffix ] : 100;
		$lh     = isset( $s[ 'line_height' . $suffix ] ) ? (float) $s[ 'line_height' . $suffix ] : 1.5;
		$weight = isset( $s[ 'title_weight' . $suffix ] ) ? (int) $s[ 'title_weight' . $suffix ] : 700;
		return '--mirc-scale:' . ( $scale / 100 ) . ';--mirc-lh:' . $lh . ';--mirc-weight:' . $weight . ';';
	}

	/**
	 * Thumbnail aspect ratio as a CSS value.
	 *
	 * @param array $s Settings.
	 * @return string
	 */
	private static function ratio( array $s ) {
		$map = array( '16_9' => '16/9', '3_2' => '3/2', '4_3' => '4/3', '1_1' => '1/1' );
		$key = isset( $s['thumb_ratio'] ) ? (string) $s['thumb_ratio'] : '16_9';
		return isset( $map[ $key ] ) ? $map[ $key ] : '16/9';
	}

	/**
	 * Hex color to "r,g,b".
	 *
	 * @param string $hex Hex color.
	 * @return string
	 */
	private static function rgb( $hex ) {
		$hex = ltrim( (string) $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		if ( 6 !== strlen( $hex ) || ! ctype_xdigit( $hex ) ) {
			return '0,0,0';
		}
		return hexdec( substr( $hex, 0, 2 ) ) . ',' . hexdec( substr( $hex, 2, 2 ) ) . ',' . hexdec( substr( $hex, 4, 2 ) );
	}

	/**
	 * Enqueue the stylesheet (file or inline) plus the variable block.
	 */
	public static function enqueue_styles() {
		$mode = Megop_IRC_Settings::get( 'css_mode' );
		$file = MEGOP_IRC_PATH . 'assets/css/front.css';
		$ver  = is_file( $file ) ? (string) filemtime( $file ) : MEGOP_IRC_VERSION;
		if ( 'inline' === $mode && is_file( $file ) ) {
			wp_register_style( self::STYLE_HANDLE, false, array(), $ver );
			wp_enqueue_style( self::STYLE_HANDLE );
			wp_add_inline_style( self::STYLE_HANDLE, file_get_contents( $file ) . "\n" . self::css_vars() . self::extra_css() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local plugin asset.
			return;
		}
		wp_enqueue_style( self::STYLE_HANDLE, MEGOP_IRC_URL . 'assets/css/front.css', array(), $ver );
		wp_add_inline_style( self::STYLE_HANDLE, self::css_vars() . self::extra_css() );
	}

	/**
	 * Enqueue the click/impression beacon.
	 */
	public static function enqueue_beacon() {
		// A preview must never be counted as a real impression.
		if ( ! Megop_IRC_Settings::get( 'tracking' ) || self::is_preview() ) {
			return;
		}
		$file = MEGOP_IRC_PATH . 'assets/js/beacon.js';
		$ver  = is_file( $file ) ? (string) filemtime( $file ) : MEGOP_IRC_VERSION;
		wp_enqueue_script( 'megop-irc-beacon', MEGOP_IRC_URL . 'assets/js/beacon.js', array(), $ver, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		wp_localize_script( 'megop-irc-beacon', 'megopIrc', array(
			'endpoint' => esc_url_raw( rest_url( 'megop-irc/v1/beacon' ) ),
		) );
	}
}
