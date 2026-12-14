<?php
/**
 * One-time import of settings from Inline Related Posts (Intelly) installs.
 *
 * @package Megop_Inline_Related_Content
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads the IRP_* options left by the previous plugin so the site keeps
 * its behaviour (box count, spacing, exclusions) after switching.
 */
final class Megop_IRC_Importer {

	const OPT_DONE = 'megop_irc_imported_intelly';

	/**
	 * Are Intelly options present?
	 *
	 * @return bool
	 */
	public static function has_intelly() {
		return false !== get_option( 'IRP_RewriteBoxesCount', false ) || false !== get_option( 'IRP_TemplateStyle', false );
	}

	/**
	 * Import once on activation.
	 */
	public static function maybe_import_intelly() {
		if ( get_option( self::OPT_DONE ) || ! self::has_intelly() ) {
			return;
		}
		self::import_intelly();
	}

	/**
	 * Import and return a summary of what was mapped.
	 *
	 * @return array
	 */
	public static function import_intelly() {
		$in      = array();
		$summary = array();

		$boxes = get_option( 'IRP_RewriteBoxesCount', false );
		if ( false !== $boxes ) {
			$in['boxes']      = (int) $boxes;
			$summary['boxes'] = (int) $boxes;
		}
		$thr = get_option( 'IRP_RewriteThreshold', false );
		if ( false !== $thr && (int) $thr > 0 ) {
			$in['min_words_between']      = (int) $thr;
			$summary['min_words_between'] = (int) $thr;
		}
		$days = get_option( 'IRP_RewritePostsDays', false );
		if ( false !== $days ) {
			$in['max_age_days']      = (int) $days;
			$summary['max_age_days'] = (int) $days;
		}
		$types = get_option( 'IRP_RewritePostTypes', false );
		if ( is_array( $types ) ) {
			$on = array();
			foreach ( $types as $type => $flag ) {
				if ( (int) $flag > 0 && post_type_exists( $type ) ) {
					$on[] = $type;
				}
			}
			if ( ! empty( $on ) ) {
				$in['post_types']      = $on;
				$summary['post_types'] = $on;
			}
		}
		$excluded = get_option( 'IRP_ExcludedPostsIds', false );
		if ( is_array( $excluded ) && ! empty( $excluded ) ) {
			$in['exclude_posts']      = array_map( 'absint', $excluded );
			$summary['exclude_posts'] = count( $excluded );
		}
		$cats = get_option( 'IRP_ExcludedCategories', false );
		if ( is_array( $cats ) && ! empty( $cats ) ) {
			$ids = array();
			foreach ( $cats as $name ) {
				$id = (int) get_cat_ID( (string) $name );
				if ( $id > 0 ) {
					$ids[] = $id;
				}
			}
			if ( ! empty( $ids ) ) {
				$in['exclude_categories']      = $ids;
				$summary['exclude_categories'] = count( $ids );
			}
		}
		$end = get_option( 'IRP_RewriteAtEnd', false );
		if ( false !== $end ) {
			$in['end_box']      = (int) $end ? 1 : 0;
			$summary['end_box'] = $in['end_box'];
		}
		$style = get_option( 'IRP_TemplateStyle', false );
		if ( is_array( $style ) ) {
			if ( ! empty( $style['ctaText'] ) && 'READ' !== $style['ctaText'] ) {
				$in['label']      = (string) $style['ctaText'];
				$summary['label'] = $in['label'];
			}
			if ( ! empty( $style['linkTarget'] ) && in_array( $style['linkTarget'], array( '_self', '_blank' ), true ) ) {
				$in['link_target']      = $style['linkTarget'];
				$summary['link_target'] = $style['linkTarget'];
			}
		}

		if ( ! empty( $in ) ) {
			Megop_IRC_Settings::update( $in );
		}
		update_option( self::OPT_DONE, time(), false );
		return $summary;
	}
}
