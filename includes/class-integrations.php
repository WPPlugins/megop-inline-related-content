<?php
/**
 * Optional integrations: Megop SEO link index, page caches.
 *
 * Every method degrades to a neutral value when the other plugin is absent.
 *
 * @package Megop_Inline_Related_Content
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Bridges to other plugins.
 */
final class Megop_IRC_Integrations {

	/**
	 * Cached existence of the Megop SEO link index table.
	 *
	 * @var bool|null
	 */
	private static $has_linkindex = null;

	/**
	 * Does the Megop SEO link index exist?
	 *
	 * @return bool
	 */
	public static function has_linkindex() {
		if ( null === self::$has_linkindex ) {
			global $wpdb;
			$table = $wpdb->prefix . 'megop_linkindex';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- schema probe, once per request.
			self::$has_linkindex = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table );
		}
		return self::$has_linkindex;
	}

	/**
	 * Inbound internal link counts for a set of posts.
	 *
	 * @param int[] $ids Post IDs.
	 * @return array id => count
	 */
	public static function inlink_counts( array $ids ) {
		if ( empty( $ids ) || ! self::has_linkindex() ) {
			return array();
		}
		global $wpdb;
		$table = $wpdb->prefix . 'megop_linkindex';
		$ids   = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
		$out   = array();
		foreach ( array_chunk( $ids, 1000 ) as $chunk ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- read-only aggregate over the Megop SEO link index, used at build time.
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT link_to, COUNT(*) AS n FROM %i WHERE type_to = %s AND link_to IN (' . implode( ',', array_fill( 0, count( $chunk ), '%d' ) ) . ') GROUP BY link_to', array_merge( array( $table, 'post' ), $chunk ) ), ARRAY_A );
			foreach ( (array) $rows as $r ) {
				$out[ (int) $r['link_to'] ] = (int) $r['n'];
			}
		}
		return $out;
	}

	/**
	 * Posts whose content links to the given post.
	 *
	 * @param int $post_id Target.
	 * @return int[]
	 */
	public static function inlink_sources( $post_id ) {
		if ( ! self::has_linkindex() ) {
			return array();
		}
		global $wpdb;
		$table = $wpdb->prefix . 'megop_linkindex';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- read-only lookup in the Megop SEO link index, used at build time.
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT link_from FROM %i WHERE type_to = %s AND link_to = %d', $table, 'post', (int) $post_id ) );
		return array_map( 'intval', (array) $ids );
	}

	/**
	 * Every content link as a "from:to" key, for pair lookups in reports.
	 *
	 * @return array "from:to" => true
	 */
	public static function link_pairs() {
		if ( ! self::has_linkindex() ) {
			return array();
		}
		global $wpdb;
		$table = $wpdb->prefix . 'megop_linkindex';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- read-only scan of the Megop SEO link index; the report result is cached in a transient.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT link_from, link_to FROM %i WHERE type_to = %s', $table, 'post' ), ARRAY_A );
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$out[ (int) $r['link_from'] . ':' . (int) $r['link_to'] ] = true;
		}
		return $out;
	}

	/**
	 * Posts a source already links to through the auto-linker.
	 *
	 * @param int $post_id Source.
	 * @return int[]
	 */
	public static function outlinks( $post_id ) {
		if ( ! self::has_linkindex() ) {
			return array();
		}
		global $wpdb;
		$table = $wpdb->prefix . 'megop_linkindex';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- read-only lookup in the Megop SEO link index, used at build time.
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT link_to FROM %i WHERE type_to = %s AND link_from = %d', $table, 'post', (int) $post_id ) );
		return array_map( 'intval', (array) $ids );
	}

	/**
	 * Purge the page cache of one post after its targets changed.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function purge_post( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 ) {
			return;
		}
		if ( has_action( 'litespeed_purge_post' ) ) {
			do_action( 'litespeed_purge_post', $post_id ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache public API hook.
		}
		if ( function_exists( 'rocket_clean_post' ) ) {
			rocket_clean_post( $post_id );
		}
		if ( function_exists( 'w3tc_flush_post' ) ) {
			w3tc_flush_post( $post_id );
		}
		if ( function_exists( 'wp_cache_post_change' ) ) {
			wp_cache_post_change( $post_id );
		}
		do_action( 'megop_irc_purge_post', $post_id );
	}

	/**
	 * Purge everything (after a full rebuild or a design change).
	 */
	public static function purge_all() {
		if ( has_action( 'litespeed_purge_all' ) ) {
			do_action( 'litespeed_purge_all' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache public API hook.
		}
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
		}
		if ( function_exists( 'w3tc_flush_all' ) ) {
			w3tc_flush_all();
		}
		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			wp_cache_clear_cache();
		}
		do_action( 'megop_irc_purge_all' );
	}

	/**
	 * Estimated reading minutes for a post (Persian/English ~200 wpm).
	 *
	 * @param WP_Post $post Post.
	 * @return int
	 */
	public static function reading_minutes( $post ) {
		$words = Megop_IRC_Text::word_count( (string) $post->post_content );
		return max( 1, (int) ceil( $words / 200 ) );
	}
}
