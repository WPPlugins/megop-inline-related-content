<?php
/**
 * Relevance engine: candidate discovery, multi-signal scoring, storage.
 *
 * @package Megop_Inline_Related_Content
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds and reads the per-post related-target list.
 *
 * Signals (each 0..1, weighted by settings):
 *  - category overlap, rarer categories weigh more (IDF over term counts)
 *  - title/heading token overlap with IDF over all published titles
 *  - Megop SEO keyword phrases of the candidate found in the source text
 *  - recency of the candidate
 *  - inbound internal links of the candidate (fewer links = larger boost)
 */
final class Megop_IRC_Engine {

	const META_RELATED   = '_megop_irc_related';
	const META_BUILT     = '_megop_irc_built';
	const META_DISABLED  = 'megop_irc_disabled';
	const META_NO_TARGET = 'megop_irc_no_target';
	const META_PINNED    = 'megop_irc_pinned';
	const META_BLOCKED   = 'megop_irc_blocked';
	const META_BOXES     = 'megop_irc_boxes';
	const OPT_DF         = 'megop_irc_title_df';
	const OPT_USAGE      = 'megop_irc_usage';
	const OPT_REPORT     = 'megop_irc_report';

	/**
	 * Per-request cache of the DF table.
	 *
	 * @var array|null
	 */
	private static $df = null;

	/**
	 * Per-request cache of url_to_postid results.
	 *
	 * @var array
	 */
	private static $url_cache = array();

	/**
	 * Target ID => how many posts link to it through a box.
	 *
	 * @var array|null
	 */
	private static $usage = null;

	/**
	 * Unsaved changes to that map, as signed increments.
	 *
	 * @var array
	 */
	private static $usage_delta = array();

	/**
	 * While true, usage changes are held until flush_usage().
	 *
	 * @var bool
	 */
	private static $usage_batch = false;

	/**
	 * Build the target list for one post.
	 *
	 * @param int  $post_id Post ID.
	 * @param bool $save    Persist to post meta.
	 * @return array|WP_Error {targets, candidates, ms, reasons}
	 */
	public static function build( $post_id, $save = true ) {
		$t0   = microtime( true );
		$post = get_post( $post_id );
		if ( ! $post || 'publish' !== $post->post_status ) {
			return new WP_Error( 'megop_irc_not_published', 'Post is not published.' );
		}
		$s     = Megop_IRC_Settings::all();
		$types = (array) $s['post_types'];
		if ( ! in_array( $post->post_type, $types, true ) ) {
			return new WP_Error( 'megop_irc_type', 'Post type is not enabled.' );
		}

		$source = self::source_profile( $post );
		$rows   = self::candidates( $post, $source, $s );
		$scored = self::score( $post, $source, $rows, $s );

		$limit   = max( 3, (int) $s['candidates_per_post'] );
		$scored  = self::demote_saturated( $scored, $s );
		$scored  = self::diversify( $scored, $rows, $s );
		$targets = array_slice( $scored, 0, $limit );

		if ( $save ) {
			$before = get_post_meta( $post_id, self::META_RELATED, true );
			update_post_meta( $post_id, self::META_RELATED, $targets );
			update_post_meta( $post_id, self::META_BUILT, time() );
			self::usage_note( $before, $targets );
		}

		return array(
			'targets'    => $targets,
			'candidates' => count( $rows ),
			'ms'         => (int) round( ( microtime( true ) - $t0 ) * 1000 ),
			'source'     => array(
				'words'      => $source['words'],
				'categories' => $source['cats'],
				'tokens'     => count( $source['tokens'] ),
			),
		);
	}

	/**
	 * How many links the plugin renders in one post.
	 *
	 * @param array $s Settings.
	 * @return int
	 */
	private static function rendered_per_post( array $s ) {
		return max( 1, (int) $s['boxes'] * (int) $s['links_per_box'] );
	}

	/**
	 * The part of a stored candidate list that is actually shown to visitors.
	 *
	 * @param mixed $stored Stored list.
	 * @param int   $n      How many render.
	 * @return int[]
	 */
	private static function rendered_slice( $stored, $n ) {
		$ids = array();
		if ( ! is_array( $stored ) ) {
			return $ids;
		}
		foreach ( $stored as $row ) {
			if ( count( $ids ) >= $n ) {
				break;
			}
			$id = is_array( $row ) ? ( isset( $row['id'] ) ? (int) $row['id'] : 0 ) : (int) $row;
			if ( $id > 0 ) {
				$ids[] = $id;
			}
		}
		return $ids;
	}

	/**
	 * Inbound links the plugin itself renders, per target.
	 *
	 * @return array Target ID => count.
	 */
	public static function usage_counts() {
		if ( null === self::$usage ) {
			$stored = get_option( self::OPT_USAGE, null );
			self::$usage = is_array( $stored ) ? $stored : self::rebuild_usage();
		}
		return self::$usage;
	}

	/**
	 * Count every stored candidate list from scratch and store the result.
	 *
	 * @return array
	 */
	public static function rebuild_usage() {
		global $wpdb;
		$n    = self::rendered_per_post( Megop_IRC_Settings::all() );
		$map  = array();
		$last = 0;
		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- maintenance job, paged by meta_id; the result is the cache.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT meta_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_id > %d ORDER BY meta_id ASC LIMIT 500", self::META_RELATED, $last ), ARRAY_A );
			foreach ( (array) $rows as $r ) {
				$last = (int) $r['meta_id'];
				foreach ( self::rendered_slice( maybe_unserialize( $r['meta_value'] ), $n ) as $id ) {
					$map[ $id ] = isset( $map[ $id ] ) ? $map[ $id ] + 1 : 1;
				}
			}
		} while ( ! empty( $rows ) );
		update_option( self::OPT_USAGE, $map, false );
		self::$usage       = $map;
		self::$usage_delta = array();
		return $map;
	}

	/**
	 * Hold usage writes until flush_usage(), so a drain writes the option once
	 * per batch instead of once per post.
	 *
	 * @param bool $on On.
	 */
	public static function usage_batch( $on ) {
		self::$usage_batch = (bool) $on;
	}

	/**
	 * Record what one rebuild changed about the links the plugin renders.
	 *
	 * @param mixed $before Previously stored list.
	 * @param array $after  New list.
	 */
	private static function usage_note( $before, array $after ) {
		$n   = self::rendered_per_post( Megop_IRC_Settings::all() );
		$old = self::rendered_slice( $before, $n );
		$new = self::rendered_slice( $after, $n );
		if ( $old === $new ) {
			return;
		}
		foreach ( $old as $id ) {
			self::usage_bump( $id, -1 );
		}
		foreach ( $new as $id ) {
			self::usage_bump( $id, 1 );
		}
		if ( ! self::$usage_batch ) {
			self::flush_usage();
		}
	}

	/**
	 * Move one target's count, in memory.
	 *
	 * @param int $id Target ID.
	 * @param int $by Increment.
	 */
	private static function usage_bump( $id, $by ) {
		$map = self::usage_counts();
		$now = isset( $map[ $id ] ) ? (int) $map[ $id ] : 0;
		$map[ $id ] = max( 0, $now + $by );
		self::$usage = $map;
		self::$usage_delta[ $id ] = ( isset( self::$usage_delta[ $id ] ) ? (int) self::$usage_delta[ $id ] : 0 ) + $by;
	}

	/**
	 * Persist pending usage changes.
	 *
	 * Only the increments are applied, on top of what the database holds right
	 * now: a post saved while a drain is running must not lose the drain's work.
	 */
	public static function flush_usage() {
		if ( empty( self::$usage_delta ) ) {
			return;
		}
		wp_cache_delete( self::OPT_USAGE, 'options' );
		$map = get_option( self::OPT_USAGE, array() );
		if ( ! is_array( $map ) ) {
			$map = array();
		}
		foreach ( self::$usage_delta as $id => $by ) {
			$v = ( isset( $map[ $id ] ) ? (int) $map[ $id ] : 0 ) + (int) $by;
			if ( $v > 0 ) {
				$map[ (int) $id ] = $v;
			} else {
				unset( $map[ (int) $id ] );
			}
		}
		update_option( self::OPT_USAGE, $map, false );
		self::$usage       = $map;
		self::$usage_delta = array();
	}

	/**
	 * Push targets that already carry their full share of boxes below the rest.
	 *
	 * Nothing is dropped: a post never loses links because its best target is
	 * popular, the saturated ones only stop taking the visible slots. Since the
	 * counts move while a full build runs, the spread settles by itself.
	 *
	 * @param array $scored Scored candidates, best first.
	 * @param array $s      Settings.
	 * @return array
	 */
	private static function demote_saturated( array $scored, array $s ) {
		$cap = isset( $s['max_uses_per_target'] ) ? (int) $s['max_uses_per_target'] : 0;
		if ( $cap < 1 || empty( $scored ) ) {
			return $scored;
		}
		$use   = self::usage_counts();
		$under = array();
		$over  = array();
		foreach ( $scored as $row ) {
			$id = isset( $row['id'] ) ? (int) $row['id'] : 0;
			if ( $id && isset( $use[ $id ] ) && (int) $use[ $id ] >= $cap ) {
				$over[] = $row;
			} else {
				$under[] = $row;
			}
		}
		return array_merge( $under, $over );
	}

	/**
	 * Target IDs for rendering, validated and ordered.
	 *
	 * @param int $post_id Post ID.
	 * @param int $limit   How many.
	 * @return int[]
	 */
	public static function targets( $post_id, $limit ) {
		$limit  = max( 1, (int) $limit );
		$stored = get_post_meta( $post_id, self::META_RELATED, true );
		$pinned = self::id_list( get_post_meta( $post_id, self::META_PINNED, true ) );
		$blocked = array_flip( self::id_list( get_post_meta( $post_id, self::META_BLOCKED, true ) ) );

		$ids = array();
		foreach ( $pinned as $id ) {
			$ids[ $id ] = true;
		}
		if ( is_array( $stored ) ) {
			foreach ( $stored as $row ) {
				$id = isset( $row['id'] ) ? (int) $row['id'] : 0;
				if ( $id > 0 && ! isset( $blocked[ $id ] ) ) {
					$ids[ $id ] = true;
				}
			}
		}
		$ids = array_keys( $ids );
		if ( empty( $ids ) ) {
			return array();
		}

		$rotation = Megop_IRC_Settings::get( 'rotation' );
		if ( 'weekly' === $rotation ) {
			// Deterministic weekly shuffle: order the top candidates by a hash of
			// (ISO week, source, target). Same order all week, no RNG seeding.
			$pool = array_slice( $ids, count( $pinned ), $limit * 2 );
			$week = gmdate( 'oW' );
			usort( $pool, function ( $a, $b ) use ( $week, $post_id ) {
				return crc32( $week . '-' . $post_id . '-' . $a ) <=> crc32( $week . '-' . $post_id . '-' . $b );
			} );
			$ids = array_merge( array_slice( $ids, 0, count( $pinned ) ), $pool );
		}

		$candidates = array_slice( $ids, 0, $limit + 4 );
		$valid      = get_posts( array(
			'post__in'               => $candidates,
			'post_type'              => (array) Megop_IRC_Settings::get( 'post_types' ),
			'post_status'            => 'publish',
			'posts_per_page'         => count( $candidates ),
			'orderby'                => 'post__in',
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
			'update_post_meta_cache' => false,
			'ignore_sticky_posts'    => true,
		) );
		$valid = array_map( 'intval', (array) $valid );
		return array_slice( array_values( array_unique( $valid ) ), 0, $limit );
	}

	/**
	 * Has this post opted out of boxes?
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function is_disabled( $post_id ) {
		if ( '1' === (string) get_post_meta( $post_id, self::META_DISABLED, true ) ) {
			return true;
		}
		$global = (array) Megop_IRC_Settings::get( 'exclude_posts', array() );
		return in_array( (int) $post_id, array_map( 'intval', $global ), true );
	}

	/**
	 * Boxes for this post: meta override or global setting.
	 *
	 * @param int $post_id Post ID.
	 * @return int
	 */
	public static function boxes_for( $post_id ) {
		$meta = get_post_meta( $post_id, self::META_BOXES, true );
		if ( '' !== $meta && null !== $meta && is_numeric( $meta ) ) {
			return max( 0, min( 10, (int) $meta ) );
		}
		return (int) Megop_IRC_Settings::get( 'boxes' );
	}

	/**
	 * Explain scoring for the admin test tool (never saves).
	 *
	 * @param int $post_id Post ID.
	 * @return array|WP_Error
	 */
	public static function explain( $post_id ) {
		return self::build( $post_id, false );
	}

	/**
	 * Everything the scorer needs to know about the source post.
	 *
	 * @param WP_Post $post Source.
	 * @return array
	 */
	private static function source_profile( $post ) {
		$content   = (string) $post->post_content;
		$title_tok = Megop_IRC_Text::tokens( $post->post_title );
		$head_tok  = Megop_IRC_Text::tokens( Megop_IRC_Text::headings_text( $content ) );
		$tokens    = array();
		foreach ( $title_tok as $t ) {
			$tokens[ $t ] = 1.0;
		}
		foreach ( $head_tok as $t ) {
			if ( ! isset( $tokens[ $t ] ) ) {
				$tokens[ $t ] = 0.5;
			}
		}
		$plain = Megop_IRC_Text::plain( $content );
		return array(
			'cats'     => array_map( 'intval', (array) wp_get_post_categories( $post->ID ) ),
			'tokens'   => $tokens,
			'keywords' => self::keyword_list( get_post_meta( $post->ID, 'megop_link_keywords', true ) ),
			'norm_title'    => Megop_IRC_Text::normalize( $post->post_title ),
			'norm_headings' => Megop_IRC_Text::normalize( Megop_IRC_Text::headings_text( $content ) ),
			'norm_body'     => Megop_IRC_Text::normalize( $plain ),
			'body_tokens'   => array_flip( Megop_IRC_Text::tokens( $plain ) ),
			'words'    => Megop_IRC_Text::word_count( $plain ),
			'linked'   => self::linked_post_ids( $post ),
		);
	}

	/**
	 * Candidate rows: same-category posts plus title-token expansion.
	 *
	 * @param WP_Post $post   Source.
	 * @param array   $source Source profile.
	 * @param array   $s      Settings.
	 * @return array[] Rows with ID, post_title, post_date_gmt.
	 */
	private static function candidates( $post, array $source, array $s ) {
		global $wpdb;

		$types = array_values( array_filter( array_map( 'sanitize_key', (array) $s['post_types'] ) ) );
		if ( empty( $types ) ) {
			return array();
		}

		// Date bounds are always bound; an unused bound gets a value that excludes nothing.
		$min_age  = (int) $s['min_age_hours'];
		$max_age  = (int) $s['max_age_days'];
		$newest   = $min_age > 0 ? gmdate( 'Y-m-d H:i:s', time() - $min_age * HOUR_IN_SECONDS ) : '9999-12-31 23:59:59';
		$oldest   = $max_age > 0 ? gmdate( 'Y-m-d H:i:s', time() - $max_age * DAY_IN_SECONDS ) : '0000-00-00 00:00:00';
		$tail     = array_merge( $types, array( (int) $post->ID, $newest, $oldest ) );

		$rows = array();
		$cats = array_values( array_filter( array_map( 'absint', $source['cats'] ) ) );
		if ( ! empty( $cats ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- build-time query, results are stored in post meta.
			$found = $wpdb->get_results( $wpdb->prepare( "SELECT p.ID, p.post_title, p.post_date_gmt FROM {$wpdb->posts} p INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id = p.ID INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id WHERE tt.taxonomy = 'category' AND tt.term_id IN (" . implode( ',', array_fill( 0, count( $cats ), '%d' ) ) . ") AND p.post_status = 'publish' AND p.post_password = '' AND p.post_type IN (" . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ') AND p.ID <> %d AND p.post_date_gmt <= %s AND p.post_date_gmt >= %s GROUP BY p.ID ORDER BY p.post_date_gmt DESC LIMIT 800', array_merge( $cats, $tail ) ), ARRAY_A );
			foreach ( (array) $found as $r ) {
				$rows[ (int) $r['ID'] ] = $r;
			}
		}

		if ( ! empty( $s['title_expansion'] ) ) {
			$rare = self::rarest_tokens( array_keys( $source['tokens'] ), 3 );
			foreach ( $rare as $tok ) {
				$like = '%' . $wpdb->esc_like( $tok ) . '%';
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- build-time query, results are stored in post meta.
				$found = $wpdb->get_results( $wpdb->prepare( "SELECT p.ID, p.post_title, p.post_date_gmt FROM {$wpdb->posts} p WHERE p.post_title LIKE %s AND p.post_status = 'publish' AND p.post_password = '' AND p.post_type IN (" . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ') AND p.ID <> %d AND p.post_date_gmt <= %s AND p.post_date_gmt >= %s ORDER BY p.post_date_gmt DESC LIMIT 150', array_merge( array( $like ), $tail ) ), ARRAY_A );
				foreach ( (array) $found as $r ) {
					$rows[ (int) $r['ID'] ] = $r;
				}
			}
		}

		return self::filter_candidates( $rows, $post, $s );
	}

	/**
	 * Remove excluded, no-index, blocked and opted-out candidates.
	 *
	 * @param array   $rows Candidate rows keyed by ID.
	 * @param WP_Post $post Source.
	 * @param array   $s    Settings.
	 * @return array
	 */
	private static function filter_candidates( array $rows, $post, array $s ) {
		global $wpdb;
		if ( empty( $rows ) ) {
			return $rows;
		}
		$ids = array_values( array_filter( array_map( 'absint', array_keys( $rows ) ) ) );
		if ( empty( $ids ) ) {
			return array();
		}

		$drop = array();
		foreach ( (array) $s['exclude_posts'] as $id ) {
			$drop[ (int) $id ] = true;
		}
		foreach ( self::id_list( get_post_meta( $post->ID, self::META_BLOCKED, true ) ) as $id ) {
			$drop[ $id ] = true;
		}

		$terms = array_merge( array_map( 'absint', (array) $s['exclude_categories'] ), array_map( 'absint', (array) $s['exclude_tags'] ) );
		$terms = array_values( array_unique( array_filter( $terms ) ) );
		if ( ! empty( $terms ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- build-time query, results are stored in post meta.
			$hit = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT tr.object_id FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id WHERE tt.term_id IN (" . implode( ',', array_fill( 0, count( $terms ), '%d' ) ) . ') AND tr.object_id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', array_merge( $terms, $ids ) ) );
			foreach ( (array) $hit as $id ) {
				$drop[ (int) $id ] = true;
			}
		}

		$keys = array( self::META_NO_TARGET );
		if ( ! empty( $s['exclude_noindex'] ) ) {
			$keys[] = 'rank_math_robots';
			$keys[] = '_yoast_wpseo_meta-robots-noindex';
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- build-time query, results are stored in post meta.
		$meta = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE meta_key IN (" . implode( ',', array_fill( 0, count( $keys ), '%s' ) ) . ') AND post_id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', array_merge( $keys, $ids ) ), ARRAY_A );
		foreach ( (array) $meta as $m ) {
			$v = (string) $m['meta_value'];
			if ( self::META_NO_TARGET === $m['meta_key'] && '1' === $v ) {
				$drop[ (int) $m['post_id'] ] = true;
			} elseif ( 'rank_math_robots' === $m['meta_key'] && false !== strpos( $v, 'noindex' ) ) {
				$drop[ (int) $m['post_id'] ] = true;
			} elseif ( '_yoast_wpseo_meta-robots-noindex' === $m['meta_key'] && '1' === $v ) {
				$drop[ (int) $m['post_id'] ] = true;
			}
		}

		foreach ( $drop as $id => $unused ) {
			unset( $rows[ $id ] );
		}
		return $rows;
	}

	/**
	 * Score candidates and sort them.
	 *
	 * @param WP_Post $post   Source.
	 * @param array   $source Source profile.
	 * @param array   $rows   Candidate rows keyed by ID.
	 * @param array   $s      Settings.
	 * @return array[] Sorted rows: id, s, c, t, k, r, l.
	 */
	private static function score( $post, array $source, array $rows, array $s ) {
		global $wpdb;
		if ( empty( $rows ) ) {
			return array();
		}
		$ids = array_values( array_filter( array_map( 'absint', array_keys( $rows ) ) ) );
		if ( empty( $ids ) ) {
			return array();
		}

		// Categories of candidates + term counts for IDF.
		$cat_of = array();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- build-time query, results are stored in post meta.
		$rel = $wpdb->get_results( $wpdb->prepare( "SELECT tr.object_id, tt.term_id, tt.count FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id WHERE tt.taxonomy = 'category' AND tr.object_id IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', $ids ), ARRAY_A );
		$count_of = array();
		foreach ( (array) $rel as $r ) {
			$cat_of[ (int) $r['object_id'] ][] = (int) $r['term_id'];
			$count_of[ (int) $r['term_id'] ]  = (int) $r['count'];
		}
		$src_cats    = array();
		$default_cat = (int) get_option( 'default_category' );
		foreach ( $source['cats'] as $c ) {
			if ( ! isset( $count_of[ $c ] ) ) {
				$term            = get_term( $c, 'category' );
				$count_of[ $c ] = ( $term && ! is_wp_error( $term ) ) ? (int) $term->count : 1;
			}
			$n = $count_of[ $c ];
			if ( $c === $default_cat ) {
				// "Uncategorized" says nothing about the topic, however small it is.
				$n = max( $n, self::published_count( (array) $s['post_types'] ) );
			}
			$src_cats[ $c ] = self::cat_weight( $n );
		}
		$src_cat_total = max( 0.0001, array_sum( $src_cats ) );

		// Keywords (Megop SEO) of candidates.
		$kw_of  = array();
		$src_kw = array();
		if ( (float) $s['w_keywords'] > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- build-time query, results are stored in post meta.
			$km = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s AND post_id IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', array_merge( array( 'megop_link_keywords' ), $ids ) ), ARRAY_A );
			foreach ( (array) $km as $m ) {
				$list = self::keyword_list( maybe_unserialize( $m['meta_value'] ) );
				if ( ! empty( $list ) ) {
					$kw_of[ (int) $m['post_id'] ] = $list;
				}
			}
			$src_kw = isset( $source['keywords'] ) ? (array) $source['keywords'] : array();
		}

		// Inbound links: the Megop SEO link index sees only links written into
		// post_content, and boxes are injected at render time, so the plugin's own
		// links are added from its usage map. Without that, a target this plugin
		// already links from 200 posts still counts as an orphan and keeps winning
		// the orphan bonus for ever.
		$inlinks = array();
		$own     = array();
		if ( (float) $s['w_inlinks'] > 0 ) {
			$inlinks = Megop_IRC_Integrations::inlink_counts( $ids );
			if ( ! empty( $s['count_own_links'] ) ) {
				$own = self::usage_counts();
			}
		}

		// Reciprocal links. Two articles that point at each other keep sending
		// the same visitor back and forth and add nothing to the rest of the
		// site, so a target that already links back is pushed down.
		$wrp      = max( 0.0, min( 0.9, (float) $s['w_reciprocal'] ) );
		$back     = array();
		$back_box = array();
		if ( $wrp > 0 ) {
			$back     = array_flip( Megop_IRC_Integrations::inlink_sources( (int) $post->ID ) );
			$back_box = self::box_backlinks( (int) $post->ID, $ids, $s );
		}

		$df      = self::title_df();
		$linked  = $source['linked'];
		$avoid   = ! empty( $s['avoid_already_linked'] );
		$now     = time();
		$wc      = (float) $s['w_category'];
		$wt      = (float) $s['w_title'];
		$wk      = (float) $s['w_keywords'];
		$wr      = (float) $s['w_recency'];
		$wl      = (float) $s['w_inlinks'];
		$floor   = max( 0.0, (float) $s['min_score'] );
		$src_idf = self::idf_sum( array_keys( $source['tokens'] ), $df, $source['tokens'] );

		$out = array();
		foreach ( $rows as $id => $r ) {
			$id = (int) $id;
			if ( $avoid && isset( $linked[ $id ] ) ) {
				continue;
			}

			// Category overlap.
			$c = 0.0;
			if ( isset( $cat_of[ $id ] ) ) {
				foreach ( $cat_of[ $id ] as $cid ) {
					if ( isset( $src_cats[ $cid ] ) ) {
						$c += $src_cats[ $cid ];
					}
				}
			}
			$c = min( 1.0, $c / $src_cat_total );

			// Title coverage: how much of the candidate title (IDF mass) the
			// source title (1.0) and headings (0.5) already talk about. Unlike a
			// cosine this does not shrink for long posts with many headings.
			$t        = 0.0;
			$c_tokens = array_unique( Megop_IRC_Text::tokens( $r['post_title'] ) );
			if ( ! empty( $c_tokens ) && $src_idf > 0 ) {
				$matched = 0.0;
				$c_total = 0.0;
				foreach ( $c_tokens as $tok ) {
					$idf      = self::idf( $tok, $df );
					$c_total += $idf;
					if ( isset( $source['tokens'][ $tok ] ) ) {
						$matched += $idf * $source['tokens'][ $tok ];
					}
				}
				if ( $c_total > 0 ) {
					$t = min( 1.0, $matched / $c_total );
					if ( count( $c_tokens ) < 2 ) {
						$t *= 0.5; // A one-word title is weak evidence.
					}
				}
			}

			// Keyword phrases of the candidate present in the source, and the
			// source's own phrases present in the candidate title.
			$k = 0.0;
			if ( isset( $kw_of[ $id ] ) ) {
				foreach ( $kw_of[ $id ] as $phrase ) {
					$k += self::phrase_hit( $phrase, $source, $df );
					if ( $k >= 1.5 ) {
						break;
					}
				}
			}
			if ( $k < 1.5 && ! empty( $src_kw ) ) {
				$c_norm = Megop_IRC_Text::normalize( $r['post_title'] );
				$c_tok  = array_flip( Megop_IRC_Text::tokens( $r['post_title'] ) );
				foreach ( $src_kw as $phrase ) {
					if ( Megop_IRC_Text::contains_phrase( $c_norm, $phrase ) ) {
						$k += 0.8;
					} elseif ( self::tokens_in( Megop_IRC_Text::tokens( $phrase ), $c_tok ) ) {
						$k += 0.5;
					}
					if ( $k >= 1.5 ) {
						break;
					}
				}
			}
			$k = min( 1.0, $k / 1.5 );

			// Recency.
			$age_days = max( 0, ( $now - strtotime( $r['post_date_gmt'] . ' UTC' ) ) / DAY_IN_SECONDS );
			$rec      = exp( -1 * $age_days / 548 );

			// Inbound links: orphans get the full boost.
			$n_in = isset( $inlinks[ $id ] ) ? (int) $inlinks[ $id ] : 0;
			if ( isset( $own[ $id ] ) ) {
				$n_in += (int) $own[ $id ];
			}
			$l    = 1 / ( 1 + log( 1 + $n_in ) );

			// Relevance decides; recency and orphan status only reorder relevant
			// candidates, so a fresh unlinked post never outranks on freshness alone.
			$relevance = ( $wc + $wt + $wk ) > 0 ? $wc * $c + $wt * $t + $wk * $k : 1.0;
			if ( $relevance <= 0 ) {
				continue;
			}
			$p = 0.0;
			if ( $wrp > 0 ) {
				if ( isset( $back[ $id ] ) ) {
					$p = 1.0;
				} elseif ( isset( $back_box[ $id ] ) ) {
					$p = 0.6;
				}
			}
			$total = $relevance * ( 1 + $wr * $rec + $wl * $l ) * ( 1 - $wrp * $p );
			if ( $floor > 0 && $total < $floor ) {
				continue;
			}
			$out[] = array(
				'id' => $id,
				's'  => round( $total, 3 ),
				'c'  => round( $c, 2 ),
				't'  => round( $t, 2 ),
				'k'  => round( $k, 2 ),
				'r'  => round( $rec, 2 ),
				'l'  => round( $l, 2 ),
				'p'  => round( $p, 2 ),
				'd'  => $r['post_date_gmt'],
			);
		}

		usort( $out, function ( $a, $b ) {
			if ( $a['s'] === $b['s'] ) {
				return strcmp( $b['d'], $a['d'] );
			}
			return ( $a['s'] < $b['s'] ) ? 1 : -1;
		} );
		foreach ( $out as &$row ) {
			unset( $row['d'] );
		}
		return $out;
	}

	/**
	 * Candidates whose own boxes already point back at the source.
	 *
	 * @param int   $source_id Source post.
	 * @param int[] $ids       Candidate IDs.
	 * @param array $s         Settings.
	 * @return array ID => true
	 */
	private static function box_backlinks( $source_id, array $ids, array $s ) {
		if ( empty( $ids ) ) {
			return array();
		}
		update_meta_cache( 'post', $ids );
		$n   = self::rendered_per_post( $s );
		$out = array();
		foreach ( $ids as $id ) {
			$slice = self::rendered_slice( get_post_meta( (int) $id, self::META_RELATED, true ), $n );
			if ( in_array( (int) $source_id, $slice, true ) ) {
				$out[ (int) $id ] = true;
			}
		}
		return $out;
	}

	/**
	 * How the rendered links are spread over the site. One pass over the
	 * stored lists, cached for an hour.
	 *
	 * @return array
	 */
	public static function report() {
		global $wpdb;
		$s     = Megop_IRC_Settings::all();
		$n     = self::rendered_per_post( $s );
		$count = array();
		$pairs = array();
		$posts = 0;
		$links = 0;
		$last  = 0;
		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- admin report, paged by meta_id; the result is cached in a transient.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT meta_id, post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_id > %d ORDER BY meta_id ASC LIMIT 500", self::META_RELATED, $last ), ARRAY_A );
			foreach ( (array) $rows as $r ) {
				$last  = (int) $r['meta_id'];
				$src   = (int) $r['post_id'];
				$slice = self::rendered_slice( maybe_unserialize( $r['meta_value'] ), $n );
				if ( empty( $slice ) ) {
					continue;
				}
				++$posts;
				foreach ( $slice as $id ) {
					++$links;
					$count[ $id ] = isset( $count[ $id ] ) ? $count[ $id ] + 1 : 1;
					$pairs[]      = $src . ':' . $id;
				}
			}
		} while ( ! empty( $rows ) );

		arsort( $count );
		$vals = array_values( $count );
		sort( $vals );
		$n_t   = max( 1, count( $vals ) );
		$sum   = max( 1, array_sum( $vals ) );
		$top50 = array_sum( array_slice( array_reverse( $vals ), 0, 50 ) );
		$hist  = array( '1' => 0, '2-3' => 0, '4-6' => 0, '7-12' => 0, '13+' => 0 );
		foreach ( $vals as $v ) {
			if ( $v <= 1 ) {
				++$hist['1'];
			} elseif ( $v <= 3 ) {
				++$hist['2-3'];
			} elseif ( $v <= 6 ) {
				++$hist['4-6'];
			} elseif ( $v <= 12 ) {
				++$hist['7-12'];
			} else {
				++$hist['13+'];
			}
		}

		$index = Megop_IRC_Integrations::link_pairs();
		$recip = 0;
		$loops = array();
		foreach ( $pairs as $pair ) {
			$parts = explode( ':', $pair );
			if ( isset( $index[ $parts[1] . ':' . $parts[0] ] ) ) {
				++$recip;
				$loops[ (int) $parts[0] ] = true;
			}
		}

		$inlinks = Megop_IRC_Integrations::inlink_counts( array_keys( $count ) );
		$rescued = 0;
		foreach ( $count as $id => $c ) {
			if ( empty( $inlinks[ $id ] ) ) {
				++$rescued;
			}
		}

		$cap       = (int) $s['max_uses_per_target'];
		$saturated = 0;
		if ( $cap > 0 ) {
			foreach ( $vals as $v ) {
				if ( $v >= $cap ) {
					++$saturated;
				}
			}
		}

		$out = array(
			'built_at'      => time(),
			'posts'         => $posts,
			'links'         => $links,
			'targets'       => count( $count ),
			'max'           => count( $vals ) ? (int) max( $vals ) : 0,
			'median'        => count( $vals ) ? (int) $vals[ (int) floor( ( count( $vals ) - 1 ) / 2 ) ] : 0,
			'top50_share'   => round( 100 * $top50 / $sum, 1 ),
			'hist'          => $hist,
			'top'           => array_slice( $count, 0, 20, true ),
			'rescued'       => $rescued,
			'rescued_share' => round( 100 * $rescued / $n_t, 1 ),
			'recip'         => $recip,
			'recip_posts'   => count( $loops ),
			'recip_share'   => round( 100 * $recip / max( 1, $links ), 1 ),
			'saturated'     => $saturated,
			'has_index'     => ! empty( $index ),
		);
		set_transient( self::OPT_REPORT, $out, HOUR_IN_SECONDS );
		return $out;
	}

	/**
	 * The stored report, or null when none was built in the last hour.
	 *
	 * @return array|null
	 */
	public static function report_cached() {
		$r = get_transient( self::OPT_REPORT );
		return is_array( $r ) ? $r : null;
	}

	/**
	 * Spread the chosen targets apart.
	 *
	 * Three headlines that differ by one word are three links to the same idea,
	 * and a cluster of near-identical articles ends up pointing only at itself.
	 * Greedy re-ranking: keep the best candidate, then discount every remaining
	 * one by how much its title already repeats what has been picked. Only the
	 * first slots are re-ranked; the reserve keeps its score order.
	 *
	 * @param array $scored Scored candidates, best first.
	 * @param array $rows   Candidate rows keyed by ID, for the titles.
	 * @param array $s      Settings.
	 * @return array
	 */
	private static function diversify( array $scored, array $rows, array $s ) {
		$lambda = isset( $s['diversity'] ) ? (float) $s['diversity'] : 0.0;
		$lambda = max( 0.0, min( 1.0, $lambda ) );
		if ( $lambda <= 0.0 || count( $scored ) < 3 ) {
			return $scored;
		}
		$depth = min( count( $scored ), max( 30, 3 * (int) $s['candidates_per_post'] ) );
		$pool  = array_slice( $scored, 0, $depth );
		$tail  = array_slice( $scored, $depth );
		$toks  = array();
		foreach ( $pool as $i => $row ) {
			$id         = isset( $row['id'] ) ? (int) $row['id'] : 0;
			$title      = isset( $rows[ $id ]['post_title'] ) ? (string) $rows[ $id ]['post_title'] : '';
			$toks[ $i ] = Megop_IRC_Text::tokens( $title );
		}
		$slots  = min( 6, count( $pool ) );
		$out    = array();
		$picked = array();
		for ( $n = 0; $n < $slots; $n++ ) {
			$best     = null;
			$best_val = -1.0;
			foreach ( $pool as $i => $row ) {
				$sim = 0.0;
				foreach ( $picked as $j ) {
					$sim = max( $sim, self::title_overlap( $toks[ $i ], $toks[ $j ] ) );
				}
				$val = (float) $row['s'] * ( 1 - $lambda * $sim );
				if ( $val > $best_val ) {
					$best_val = $val;
					$best     = $i;
				}
			}
			if ( null === $best ) {
				break;
			}
			$out[]    = $pool[ $best ];
			$picked[] = $best;
			unset( $pool[ $best ] );
		}
		return array_merge( $out, array_values( $pool ), $tail );
	}

	/**
	 * Jaccard overlap of two title token sets.
	 *
	 * @param string[] $a Tokens.
	 * @param string[] $b Tokens.
	 * @return float 0 .. 1
	 */
	private static function title_overlap( array $a, array $b ) {
		if ( empty( $a ) || empty( $b ) ) {
			return 0.0;
		}
		$inter = count( array_intersect( $a, $b ) );
		if ( 0 === $inter ) {
			return 0.0;
		}
		$union = count( array_unique( array_merge( $a, $b ) ) );
		return $union > 0 ? $inter / $union : 0.0;
	}

	/**
	 * How strongly one keyword phrase of a candidate shows up in the source.
	 *
	 * An exact phrase is the strongest evidence, but Persian reorders words and
	 * adds ezafe freely, and these phrases run five words on average, so a
	 * contiguous match almost never happens: measured on a live index it fired
	 * on 2.8% of candidate pairs. The same words in any order are accepted for
	 * less, and in the body only when the phrase's rarest word also appears in
	 * the title or a heading, so a phrase built from common words cannot light
	 * up inside any long article.
	 *
	 * @param string $phrase Keyword phrase.
	 * @param array  $source Source profile.
	 * @param array  $df     Title document frequencies.
	 * @return float 0, or 0.25 .. 1.
	 */
	private static function phrase_hit( $phrase, array $source, array $df ) {
		if ( Megop_IRC_Text::contains_phrase( $source['norm_title'], $phrase ) ) {
			return 1.0;
		}
		if ( Megop_IRC_Text::contains_phrase( $source['norm_headings'], $phrase ) ) {
			return 0.7;
		}
		$tokens = Megop_IRC_Text::tokens( $phrase );
		if ( ! empty( $tokens ) ) {
			$in_title = true;
			$in_head  = true;
			foreach ( $tokens as $tok ) {
				if ( ! isset( $source['tokens'][ $tok ] ) ) {
					$in_title = false;
					$in_head  = false;
					break;
				}
				if ( $source['tokens'][ $tok ] < 1.0 ) {
					$in_title = false;
				}
			}
			if ( $in_title ) {
				return 0.6;
			}
			if ( $in_head ) {
				return 0.45;
			}
		}
		if ( Megop_IRC_Text::contains_phrase( $source['norm_body'], $phrase ) ) {
			return 0.4;
		}
		if ( ! empty( $tokens ) && self::body_phrase_hit( $tokens, $source, $df ) ) {
			return 0.25;
		}
		return 0.0;
	}

	/**
	 * All words of a phrase somewhere in the body, and its rarest word in the
	 * title or a heading. Both halves are needed: the first one alone matches
	 * almost any long article.
	 *
	 * @param string[] $tokens Phrase tokens.
	 * @param array    $source Source profile.
	 * @param array    $df     Title document frequencies.
	 * @return bool
	 */
	private static function body_phrase_hit( array $tokens, array $source, array $df ) {
		$body = isset( $source['body_tokens'] ) ? $source['body_tokens'] : array();
		$rare = '';
		$best = PHP_INT_MAX;
		foreach ( $tokens as $tok ) {
			if ( ! isset( $body[ $tok ] ) ) {
				return false;
			}
			$d = isset( $df['df'][ $tok ] ) ? (int) $df['df'][ $tok ] : 0;
			if ( $d < $best ) {
				$best = $d;
				$rare = $tok;
			}
		}
		if ( '' === $rare || ! isset( $source['tokens'][ $rare ] ) ) {
			return false;
		}
		$titles = isset( $df['n'] ) ? (int) $df['n'] : 0;
		return $best <= (int) floor( $titles * 0.05 );
	}

	/**
	 * Are all of these tokens in the map?
	 *
	 * @param string[] $tokens Tokens.
	 * @param array    $map    Token => anything.
	 * @return bool
	 */
	private static function tokens_in( array $tokens, array $map ) {
		if ( empty( $tokens ) ) {
			return false;
		}
		foreach ( $tokens as $tok ) {
			if ( ! isset( $map[ $tok ] ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Rarer categories weigh more.
	 *
	 * @param int $count Posts in the category.
	 * @return float
	 */
	private static function cat_weight( $count ) {
		return 1 / log( 2 + max( 0, (int) $count ), 2 );
	}

	/**
	 * Published posts across the enabled types (cached per request).
	 *
	 * @param array $types Post types.
	 * @return int
	 */
	private static function published_count( array $types ) {
		static $cache = array();
		$key = implode( ',', $types );
		if ( ! isset( $cache[ $key ] ) ) {
			$n = 0;
			foreach ( $types as $type ) {
				$counts = wp_count_posts( $type );
				$n     += isset( $counts->publish ) ? (int) $counts->publish : 0;
			}
			$cache[ $key ] = $n;
		}
		return $cache[ $key ];
	}

	/**
	 * Normalize a Megop SEO keyword meta value (array or delimited string) to a short list.
	 *
	 * @param mixed $value Meta value.
	 * @return string[]
	 */
	private static function keyword_list( $value ) {
		if ( is_string( $value ) ) {
			$value = preg_split( '/[,\x{060C}\n]+/u', $value );
		}
		if ( ! is_array( $value ) ) {
			return array();
		}
		$out = array();
		foreach ( $value as $phrase ) {
			if ( is_string( $phrase ) && '' !== trim( $phrase ) ) {
				$out[] = trim( $phrase );
			}
			if ( count( $out ) >= 8 ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Post IDs the source already links to (link index + hrefs in content).
	 *
	 * @param WP_Post $post Source.
	 * @return array Map id => true.
	 */
	private static function linked_post_ids( $post ) {
		$map = array();
		foreach ( Megop_IRC_Integrations::outlinks( $post->ID ) as $id ) {
			$map[ (int) $id ] = true;
		}
		if ( preg_match_all( '/<a\b[^>]*\bhref\s*=\s*["\']([^"\']+)["\']/i', (string) $post->post_content, $m ) ) {
			$home = wp_parse_url( home_url(), PHP_URL_HOST );
			foreach ( array_unique( $m[1] ) as $href ) {
				$host = wp_parse_url( $href, PHP_URL_HOST );
				if ( $host && $home && strcasecmp( $host, $home ) !== 0 ) {
					continue;
				}
				if ( 0 === strpos( $href, '#' ) || 0 === strpos( $href, 'mailto:' ) || 0 === strpos( $href, 'tel:' ) ) {
					continue;
				}
				$key = md5( $href );
				if ( ! isset( self::$url_cache[ $key ] ) ) {
					self::$url_cache[ $key ] = (int) url_to_postid( $href );
				}
				if ( self::$url_cache[ $key ] > 0 ) {
					$map[ self::$url_cache[ $key ] ] = true;
				}
			}
		}
		return $map;
	}

	/**
	 * Document-frequency table of title tokens over all published posts.
	 *
	 * @param bool $force Rebuild even if fresh.
	 * @return array {n, t, df}
	 */
	public static function title_df( $force = false ) {
		if ( null !== self::$df && ! $force ) {
			return self::$df;
		}
		$stored = get_option( self::OPT_DF, false );
		if ( ! $force && is_array( $stored ) && isset( $stored['t'] ) && ( time() - (int) $stored['t'] ) < 7 * DAY_IN_SECONDS ) {
			self::$df = $stored;
			return $stored;
		}
		global $wpdb;
		$types  = array_values( array_filter( array_map( 'sanitize_key', (array) Megop_IRC_Settings::get( 'post_types' ) ) ) );
		$titles = array();
		if ( ! empty( $types ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- runs at most weekly; the result is stored in an option.
			$titles = $wpdb->get_col( $wpdb->prepare( "SELECT post_title FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN (" . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ')', $types ) );
		}
		$df     = array();
		foreach ( (array) $titles as $title ) {
			foreach ( Megop_IRC_Text::tokens( $title ) as $tok ) {
				$df[ $tok ] = isset( $df[ $tok ] ) ? $df[ $tok ] + 1 : 1;
			}
		}
		$table = array(
			'n'  => count( $titles ),
			't'  => time(),
			'df' => $df,
		);
		update_option( self::OPT_DF, $table, false );
		self::$df = $table;
		return $table;
	}

	/**
	 * Inverse document frequency of a token.
	 *
	 * @param string $tok Token.
	 * @param array  $df  DF table.
	 * @return float
	 */
	private static function idf( $tok, array $df ) {
		$n = isset( $df['n'] ) ? (int) $df['n'] : 1;
		$d = isset( $df['df'][ $tok ] ) ? (int) $df['df'][ $tok ] : 0;
		return log( ( $n + 1 ) / ( $d + 1 ) ) + 0.05;
	}

	/**
	 * Weighted IDF sum for the source token map.
	 *
	 * @param array $tokens  Tokens.
	 * @param array $df      DF table.
	 * @param array $weights Token => weight.
	 * @return float
	 */
	private static function idf_sum( array $tokens, array $df, array $weights ) {
		$sum = 0.0;
		foreach ( $tokens as $tok ) {
			$w    = isset( $weights[ $tok ] ) ? (float) $weights[ $tok ] : 1.0;
			$sum += self::idf( $tok, $df ) * $w;
		}
		return $sum;
	}

	/**
	 * Tokens with the highest IDF (most specific) first.
	 *
	 * @param array $tokens Tokens.
	 * @param int   $n      How many.
	 * @return string[]
	 */
	private static function rarest_tokens( array $tokens, $n ) {
		$df     = self::title_df();
		$scored = array();
		foreach ( $tokens as $tok ) {
			if ( mb_strlen( $tok, 'UTF-8' ) < 3 || is_numeric( $tok ) ) {
				continue;
			}
			$d = isset( $df['df'][ $tok ] ) ? (int) $df['df'][ $tok ] : 0;
			if ( $d < 2 ) {
				continue; // Unique tokens (typos, names) find nothing useful.
			}
			$scored[ $tok ] = self::idf( $tok, $df );
		}
		arsort( $scored );
		return array_slice( array_keys( $scored ), 0, (int) $n );
	}

	/**
	 * Normalize a stored ID list.
	 *
	 * @param mixed $raw Meta value.
	 * @return int[]
	 */
	public static function id_list( $raw ) {
		return Megop_IRC_Settings::sanitize_id_list( $raw );
	}
}
