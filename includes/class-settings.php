<?php
/**
 * Settings storage, defaults and sanitization.
 *
 * @package Megop_Inline_Related_Content
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One option, whitelisted keys, typed sanitization.
 *
 * Absence of a key in an incoming update never means "reset it": only keys
 * that are present are touched (see update()).
 */
final class Megop_IRC_Settings {

	const OPTION = 'megop_irc_settings';

	/**
	 * In-request cache.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * Default values. Raw strings only: this may run before init.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			// General.
			'enabled'            => 1,
			'mode'               => 'shadow', // shadow | live.
			'post_types'         => array( 'post' ),
			'boxes'              => 3,
			'links_per_box'      => 1,
			'end_box'            => 0,
			'hook_priority'      => 30,

			// Placement.
			'min_words_post'     => 300,
			'min_words_before'   => 150,
			'min_words_between'  => 250,
			'min_words_after'    => 120,
			'prefer_heading'     => 1,
			'snap_window'        => 80,
			'no_box_after_classes' => 'ez-toc-container,ez-toc,megop-irc,wp-block-buttons,lwptoc,toc',

			// Engine.
			'w_category'         => 1.0,
			'w_title'            => 1.2,
			'w_keywords'         => 1.0,
			'w_recency'          => 0.3,
			'w_inlinks'          => 0.4,
			'max_age_days'       => 0,
			'min_age_hours'      => 48,
			'candidates_per_post' => 12,
			'exclude_categories' => array(),
			'exclude_tags'       => array(),
			'exclude_posts'      => array(),
			'exclude_noindex'    => 1,
			'title_expansion'    => 1,
			'avoid_already_linked' => 1,
			'count_own_links'    => 1,
			'diversity'          => 0.35,
			'w_reciprocal'       => 0.35,
			'min_score'          => 0,
			'max_uses_per_target' => 0,
			'rotation'           => 'none', // none | weekly.
			'daily_refresh'      => 1,

			// Appearance.
			'style'              => 'card', // line | card | button | bar.
			'label'              => '',
			'show_label'         => 1,
			'show_image'         => 1,
			'show_excerpt'       => 0,
			'show_reading_time'  => 0,
			'show_arrow'         => 1,
			'color_accent'       => '#dc661e',
			'color_hover'        => '#e4a039',
			'color_title'        => '#003a4d',
			'color_title_hover'  => '#7a121c',
			'color_bg'           => '#ffffff',
			'color_label_text'   => '#ffffff',
			'radius'             => 12,
			'shadow'             => 1,
			'margin_top'         => 1.5,
			'margin_bottom'      => 1.5,
			'font_scale'         => 100,
			'font_scale_tablet'  => 100,
			'font_scale_phone'   => 100,
			'line_height'        => 1.5,
			'line_height_tablet' => 1.5,
			'line_height_phone'  => 1.5,
			'title_weight'       => 700,
			'title_weight_tablet' => 700,
			'title_weight_phone' => 700,
			'dark_mode'          => 'off', // off | auto. Off is right for the light-only themes most sites run.
			'css_mode'           => 'file', // file | inline.
			'link_target'        => '_self',
			'thumb_ratio'        => '16_9', // 16_9 | 3_2 | 4_3 | 1_1.
			'style_test'         => 'off',  // off | ab.
			'ab_styles'          => array( 'card', 'line' ),

			// Tracking.
			'admin_locale'       => 'site', // site | en_US | fa_IR.
			'tracking'           => 1,
			'stats_retention_days' => 365,

			// Advanced.
			'delete_data_on_uninstall' => 0,
		);
	}

	/**
	 * All settings merged over defaults.
	 *
	 * @return array
	 */
	public static function all() {
		if ( null === self::$cache ) {
			$stored = get_option( self::OPTION, array() );
			if ( ! is_array( $stored ) ) {
				$stored = array();
			}
			self::$cache = array_merge( self::defaults(), $stored );
		}
		return self::$cache;
	}

	/**
	 * One setting.
	 *
	 * @param string $key     Key.
	 * @param mixed  $default Fallback when the key is unknown.
	 * @return mixed
	 */
	public static function get( $key, $default = null ) {
		$all = self::all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $default;
	}

	/**
	 * Store the option if it does not exist yet.
	 */
	public static function ensure_defaults() {
		if ( false === get_option( self::OPTION, false ) ) {
			add_option( self::OPTION, self::defaults(), '', true );
		}
		self::$cache = null;
	}

	/**
	 * Merge and persist a partial update. Only keys present in $in change.
	 *
	 * @param array $in Raw input (already unslashed).
	 * @return array Stored settings.
	 */
	public static function update( array $in ) {
		// Merge onto what the database holds right now, not onto a copy this
		// process (or a stale persistent object cache) loaded earlier; a
		// long-running WP-CLI job must never write old values back.
		wp_cache_delete( self::OPTION, 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		self::$cache = null;
		$current = self::all();
		$clean   = self::sanitize( $in, $current );
		$merged  = array_merge( $current, $clean );
		update_option( self::OPTION, $merged, true );
		self::$cache = null;
		return $merged;
	}

	/**
	 * Replace everything (import / reset).
	 *
	 * @param array $values Full settings array.
	 */
	public static function replace( array $values ) {
		$clean = self::sanitize( $values, self::defaults() );
		$all   = array_merge( self::defaults(), $clean );
		update_option( self::OPTION, $all, true );
		self::$cache = null;
	}

	/**
	 * Sanitize a partial set of values against the known schema.
	 *
	 * @param array $in      Raw values.
	 * @param array $current Current values (for range fallbacks).
	 * @return array Sanitized subset.
	 */
	public static function sanitize( array $in, array $current ) {
		$out = array();
		$def = self::defaults();

		$bools = array( 'enabled', 'end_box', 'prefer_heading', 'exclude_noindex', 'title_expansion', 'avoid_already_linked', 'count_own_links', 'daily_refresh', 'show_label', 'show_image', 'show_excerpt', 'show_reading_time', 'show_arrow', 'shadow', 'tracking', 'delete_data_on_uninstall' );
		foreach ( $bools as $k ) {
			if ( array_key_exists( $k, $in ) ) {
				$out[ $k ] = empty( $in[ $k ] ) ? 0 : 1;
			}
		}

		$ints = array(
			'boxes'                => array( 0, 10 ),
			'links_per_box'        => array( 1, 3 ),
			'hook_priority'        => array( 1, 100000 ),
			'min_words_post'       => array( 0, 100000 ),
			'min_words_before'     => array( 0, 100000 ),
			'min_words_between'    => array( 20, 100000 ),
			'min_words_after'      => array( 0, 100000 ),
			'snap_window'          => array( 0, 2000 ),
			'max_age_days'         => array( 0, 36500 ),
			'min_age_hours'        => array( 0, 8760 ),
			'candidates_per_post'  => array( 3, 40 ),
			'max_uses_per_target'  => array( 0, 100000 ),
			'radius'               => array( 0, 60 ),
			'font_scale'           => array( 50, 200 ),
			'font_scale_tablet'    => array( 50, 200 ),
			'font_scale_phone'     => array( 50, 200 ),
			'title_weight'         => array( 100, 900 ),
			'title_weight_tablet'  => array( 100, 900 ),
			'title_weight_phone'   => array( 100, 900 ),
			'stats_retention_days' => array( 7, 3650 ),
		);
		foreach ( $ints as $k => $range ) {
			if ( array_key_exists( $k, $in ) ) {
				$v         = (int) $in[ $k ];
				$out[ $k ] = max( $range[0], min( $range[1], $v ) );
			}
		}

		$floats = array( 'w_category', 'w_title', 'w_keywords', 'w_recency', 'w_inlinks', 'diversity', 'w_reciprocal', 'min_score', 'margin_top', 'margin_bottom', 'line_height', 'line_height_tablet', 'line_height_phone' );
		foreach ( $floats as $k ) {
			if ( array_key_exists( $k, $in ) ) {
				$v         = (float) str_replace( ',', '.', (string) $in[ $k ] );
				$out[ $k ] = max( 0, min( 10, round( $v, 2 ) ) );
			}
		}

		$enums = array(
			'mode'        => array( 'shadow', 'live' ),
			'rotation'    => array( 'none', 'weekly' ),
			'style'       => array( 'line', 'card', 'button', 'bar' ),
			'dark_mode'   => array( 'auto', 'off' ),
			'thumb_ratio' => array( '16_9', '3_2', '4_3', '1_1' ),
			'style_test'  => array( 'off', 'ab' ),
			'css_mode'    => array( 'file', 'inline' ),
			'link_target' => array( '_self', '_blank' ),
		);
		foreach ( $enums as $k => $allowed ) {
			if ( array_key_exists( $k, $in ) ) {
				$v         = sanitize_key( (string) $in[ $k ] );
				$out[ $k ] = in_array( $v, $allowed, true ) ? $v : $def[ $k ];
			}
		}

		$colors = array( 'color_accent', 'color_hover', 'color_title', 'color_title_hover', 'color_bg', 'color_label_text' );
		foreach ( $colors as $k ) {
			if ( array_key_exists( $k, $in ) ) {
				$v         = sanitize_hex_color( trim( (string) $in[ $k ] ) );
				$out[ $k ] = $v ? $v : $def[ $k ];
			}
		}

		if ( array_key_exists( 'admin_locale', $in ) ) {
			$v                    = trim( (string) $in['admin_locale'] );
			$out['admin_locale'] = in_array( $v, array( 'site', 'en_US', 'fa_IR' ), true ) ? $v : 'site';
		}
		if ( array_key_exists( 'ab_styles', $in ) ) {
			$pool = array();
			foreach ( (array) $in['ab_styles'] as $v ) {
				$v = sanitize_key( (string) $v );
				if ( in_array( $v, array( 'line', 'card', 'button', 'bar' ), true ) ) {
					$pool[] = $v;
				}
			}
			$pool              = array_values( array_unique( $pool ) );
			$out['ab_styles'] = count( $pool ) > 1 ? $pool : $def['ab_styles'];
		}
		if ( array_key_exists( 'label', $in ) ) {
			$out['label'] = sanitize_text_field( (string) $in['label'] );
		}
		if ( array_key_exists( 'no_box_after_classes', $in ) ) {
			$out['no_box_after_classes'] = self::sanitize_class_list( (string) $in['no_box_after_classes'] );
		}
		if ( array_key_exists( 'post_types', $in ) ) {
			$types = array();
			foreach ( (array) $in['post_types'] as $t ) {
				$t = sanitize_key( (string) $t );
				if ( '' !== $t && post_type_exists( $t ) ) {
					$types[] = $t;
				}
			}
			$out['post_types'] = array_values( array_unique( $types ) );
		}
		foreach ( array( 'exclude_categories', 'exclude_tags', 'exclude_posts' ) as $k ) {
			if ( array_key_exists( $k, $in ) ) {
				$out[ $k ] = self::sanitize_id_list( $in[ $k ] );
			}
		}

		return $out;
	}

	/**
	 * Comma/space separated class prefixes.
	 *
	 * @param string $raw Raw list.
	 * @return string
	 */
	public static function sanitize_class_list( $raw ) {
		$parts = preg_split( '/[\s,]+/', $raw );
		$clean = array();
		foreach ( (array) $parts as $p ) {
			$p = preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $p );
			if ( '' !== $p ) {
				$clean[] = $p;
			}
		}
		return implode( ',', array_unique( $clean ) );
	}

	/**
	 * Accept an array or a comma separated string of IDs.
	 *
	 * @param mixed $raw Raw value.
	 * @return int[]
	 */
	public static function sanitize_id_list( $raw ) {
		if ( is_string( $raw ) ) {
			$raw = preg_split( '/[\s,]+/', $raw );
		}
		$ids = array();
		foreach ( (array) $raw as $v ) {
			$v = absint( $v );
			if ( $v > 0 ) {
				$ids[] = $v;
			}
		}
		return array_values( array_unique( $ids ) );
	}

	/**
	 * Class prefixes after which no box may be inserted, as an array.
	 *
	 * @return string[]
	 */
	public static function no_box_after_classes() {
		$raw = (string) self::get( 'no_box_after_classes', '' );
		return array_filter( array_map( 'trim', explode( ',', $raw ) ) );
	}
}
