<?php
/**
 * Build queue, invalidation hooks and scheduled maintenance.
 *
 * @package Megop_Inline_Related_Content
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keeps the per-post target lists fresh without doing work on page views.
 */
final class Megop_IRC_Index {

	const OPT_QUEUE   = 'megop_irc_queue';
	const OPT_STATE   = 'megop_irc_index_state';
	const CRON_DRAIN  = 'megop_irc_drain';
	const CRON_DAILY  = 'megop_irc_daily';
	const LOCK        = 'megop_irc_drain_lock';

	/**
	 * Register hooks.
	 */
	public static function hooks() {
		add_action( 'transition_post_status', array( __CLASS__, 'on_transition' ), 20, 3 );
		add_action( 'set_object_terms', array( __CLASS__, 'on_terms' ), 20, 6 );
		add_action( self::CRON_DRAIN, array( __CLASS__, 'cron_drain' ) );
		add_action( self::CRON_DAILY, array( __CLASS__, 'daily' ) );
		add_action( 'admin_init', array( __CLASS__, 'admin_drain' ), 5 );
		add_action( 'init', array( __CLASS__, 'ensure_daily' ), 20 );
	}

	/**
	 * Post published or updated: rebuild it; on first publish also refresh
	 * a bounded set of siblings so the new post can appear in their boxes.
	 *
	 * @param string  $new  New status.
	 * @param string  $old  Old status.
	 * @param WP_Post $post Post.
	 */
	public static function on_transition( $new, $old, $post ) {
		if ( ! $post instanceof WP_Post || ! self::is_enabled_type( $post->post_type ) ) {
			return;
		}
		if ( 'publish' !== $new ) {
			return;
		}
		$ids = array( (int) $post->ID );
		if ( 'publish' !== $old ) {
			$ids = array_merge( $ids, self::sibling_ids( $post, 30 ) );
		}
		self::queue( $ids );
	}

	/**
	 * Category assignment changed.
	 *
	 * @param int    $object_id Post ID.
	 * @param array  $terms     Terms.
	 * @param array  $tt_ids    Term taxonomy IDs.
	 * @param string $taxonomy  Taxonomy.
	 */
	public static function on_terms( $object_id, $terms, $tt_ids, $taxonomy ) {
		if ( 'category' !== $taxonomy ) {
			return;
		}
		$post = get_post( $object_id );
		if ( $post && 'publish' === $post->post_status && self::is_enabled_type( $post->post_type ) ) {
			self::queue( array( (int) $object_id ) );
		}
	}

	/**
	 * Is the post type handled?
	 *
	 * @param string $type Post type.
	 * @return bool
	 */
	public static function is_enabled_type( $type ) {
		return in_array( $type, (array) Megop_IRC_Settings::get( 'post_types' ), true );
	}

	/**
	 * Recent posts sharing a category with the given post.
	 *
	 * @param WP_Post $post  Post.
	 * @param int     $limit Max IDs.
	 * @return int[]
	 */
	private static function sibling_ids( $post, $limit ) {
		$cats = wp_get_post_categories( $post->ID );
		if ( empty( $cats ) ) {
			return array();
		}
		$ids = get_posts( array(
			'post_type'              => $post->post_type,
			'post_status'            => 'publish',
			'category__in'           => array_map( 'intval', $cats ),
			'posts_per_page'         => (int) $limit + 1,
			'orderby'                => 'date',
			'order'                  => 'DESC',
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
			'update_post_meta_cache' => false,
		) );
		$ids = array_diff( array_map( 'intval', (array) $ids ), array( (int) $post->ID ) );
		return array_slice( array_values( $ids ), 0, (int) $limit );
	}

	/**
	 * Add IDs to the queue and make sure a drain is scheduled.
	 *
	 * @param int[] $ids Post IDs.
	 */
	public static function queue( array $ids ) {
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
		if ( empty( $ids ) ) {
			return;
		}
		$queue = get_option( self::OPT_QUEUE, array() );
		if ( ! is_array( $queue ) ) {
			$queue = array();
		}
		$queue = array_values( array_unique( array_merge( $queue, $ids ) ) );
		update_option( self::OPT_QUEUE, $queue, false );
		self::touch_state( array( 'queued_total' => count( $queue ) ) );
		if ( ! wp_next_scheduled( self::CRON_DRAIN ) ) {
			wp_schedule_single_event( time() + 30, self::CRON_DRAIN );
		}
	}

	/**
	 * Queue every published post of the enabled types.
	 *
	 * @return int Queue length.
	 */
	public static function queue_full_build() {
		$types = array_values( array_filter( array_map( 'sanitize_key', (array) Megop_IRC_Settings::get( 'post_types' ) ) ) );
		if ( empty( $types ) ) {
			return 0;
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off ID list when a full build is requested.
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_password = '' AND post_type IN (" . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ') ORDER BY post_date_gmt DESC', $types ) );
		$ids = array_map( 'intval', (array) $ids );
		update_option( self::OPT_QUEUE, $ids, false );
		Megop_IRC_Engine::title_df( true );
		Megop_IRC_Engine::rebuild_usage();
		self::touch_state( array(
			'queued_total' => count( $ids ),
			'full_started' => time(),
			'built'        => 0,
		) );
		if ( ! wp_next_scheduled( self::CRON_DRAIN ) ) {
			wp_schedule_single_event( time() + 30, self::CRON_DRAIN );
		}
		return count( $ids );
	}

	/**
	 * Process the queue for up to N seconds.
	 *
	 * @param int $seconds Time budget.
	 * @return array {done, remaining}
	 */
	public static function drain( $seconds = 10 ) {
		$queue = get_option( self::OPT_QUEUE, array() );
		if ( ! is_array( $queue ) || empty( $queue ) ) {
			delete_option( self::OPT_QUEUE );
			return array( 'done' => 0, 'remaining' => 0 );
		}
		// One drain at a time: cron, admin page loads and WP-CLI must not pop the same queue.
		if ( get_transient( self::LOCK ) ) {
			return array( 'done' => 0, 'remaining' => count( $queue ), 'locked' => true );
		}
		set_transient( self::LOCK, 1, (int) max( 30, $seconds + 30 ) );
		// The slice is bounded by $seconds; what is left stays in the queue for
		// the next event.
		$until = microtime( true ) + max( 2, (float) $seconds );
		$done  = 0;
		Megop_IRC_Engine::usage_batch( true );
		try {
			while ( ! empty( $queue ) && microtime( true ) < $until ) {
				$id  = (int) array_shift( $queue );
				$res = Megop_IRC_Engine::build( $id, true );
				if ( ! is_wp_error( $res ) ) {
					$done++;
					Megop_IRC_Integrations::purge_post( $id );
				}
				update_option( self::OPT_QUEUE, $queue, false );
			}
		} finally {
			Megop_IRC_Engine::flush_usage();
			Megop_IRC_Engine::usage_batch( false );
			delete_transient( self::LOCK );
		}
		$state = self::state();
		self::touch_state( array(
			'built'      => (int) $state['built'] + $done,
			'last_drain' => time(),
		) );
		if ( empty( $queue ) ) {
			delete_option( self::OPT_QUEUE );
			wp_clear_scheduled_hook( self::CRON_DRAIN );
			self::touch_state( array( 'full_finished' => time() ) );
		} elseif ( ! ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			// A WP-CLI loop drives its own drains; rescheduling from there would
			// rewrite the cron option every chunk for nothing.
			self::ensure_drain_scheduled();
		}
		return array( 'done' => $done, 'remaining' => count( $queue ) );
	}

	/**
	 * Make sure a drain event exists while the queue is not empty.
	 */
	public static function ensure_drain_scheduled() {
		$queue = get_option( self::OPT_QUEUE, array() );
		if ( is_array( $queue ) && ! empty( $queue ) && ! wp_next_scheduled( self::CRON_DRAIN ) ) {
			wp_schedule_single_event( time() + 60, self::CRON_DRAIN );
		}
	}

	/**
	 * Cron entry point.
	 */
	public static function cron_drain() {
		self::drain( 20 );
	}

	/**
	 * Fallback drain on admin page loads (short slices).
	 */
	public static function admin_drain() {
		if ( wp_doing_ajax() || wp_doing_cron() ) {
			return;
		}
		$queue = get_option( self::OPT_QUEUE, array() );
		if ( is_array( $queue ) && ! empty( $queue ) ) {
			self::drain( 4 );
		}
	}

	/**
	 * Daily maintenance: refresh stale target lists, prune statistics.
	 */
	public static function daily() {
		if ( Megop_IRC_Settings::get( 'daily_refresh' ) ) {
			global $wpdb;
			$types  = array_values( array_filter( array_map( 'sanitize_key', (array) Megop_IRC_Settings::get( 'post_types' ) ) ) );
			$cutoff = time() - 14 * DAY_IN_SECONDS;
			$ids    = array();
			if ( ! empty( $types ) ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- daily job, stale-list lookup.
				$ids = $wpdb->get_col( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s WHERE p.post_status = 'publish' AND p.post_type IN (" . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ') AND ( m.meta_value IS NULL OR m.meta_value < %d ) ORDER BY p.post_date_gmt DESC LIMIT 200', array_merge( array( Megop_IRC_Engine::META_BUILT ), $types, array( $cutoff ) ) ) );
			}
			if ( ! empty( $ids ) ) {
				self::queue( array_map( 'intval', $ids ) );
			}
		}
		Megop_IRC_Engine::rebuild_usage();
		Megop_IRC_Tracker::prune();
	}

	/**
	 * Make sure the daily event exists.
	 */
	public static function ensure_daily() {
		if ( ! wp_next_scheduled( self::CRON_DAILY ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_DAILY );
		}
	}

	/**
	 * Remove all scheduled events.
	 */
	public static function unschedule_all() {
		wp_clear_scheduled_hook( self::CRON_DRAIN );
		wp_clear_scheduled_hook( self::CRON_DAILY );
	}

	/**
	 * Index state summary.
	 *
	 * @return array
	 */
	public static function state() {
		$state = get_option( self::OPT_STATE, array() );
		if ( ! is_array( $state ) ) {
			$state = array();
		}
		$queue = get_option( self::OPT_QUEUE, array() );
		return array_merge( array(
			'queued_total'  => 0,
			'built'         => 0,
			'full_started'  => 0,
			'full_finished' => 0,
			'last_drain'    => 0,
		), $state, array( 'remaining' => is_array( $queue ) ? count( $queue ) : 0 ) );
	}

	/**
	 * Merge values into the state option.
	 *
	 * @param array $values Values.
	 */
	private static function touch_state( array $values ) {
		$state = get_option( self::OPT_STATE, array() );
		if ( ! is_array( $state ) ) {
			$state = array();
		}
		update_option( self::OPT_STATE, array_merge( $state, $values ), false );
	}

	/**
	 * Cancel a running build.
	 */
	public static function cancel() {
		delete_option( self::OPT_QUEUE );
		wp_clear_scheduled_hook( self::CRON_DRAIN );
	}
}
