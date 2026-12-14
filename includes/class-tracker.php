<?php
/**
 * Impression/click statistics: table, REST beacon, reports.
 *
 * @package Megop_Inline_Related_Content
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Aggregated per day: (source, target, position, style) => impressions, clicks.
 *
 * The beacon runs from cached pages, so it deliberately carries no nonce;
 * it only increments counters and is rate limited per client.
 */
final class Megop_IRC_Tracker {

	const ROUTE_NS = 'megop-irc/v1';

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'megop_irc_stats';
	}

	/**
	 * Register hooks.
	 */
	public static function hooks() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Create the table.
	 */
	public static function install_table() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = self::table();
		$charset = $wpdb->get_charset_collate();
		$sql     = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			day date NOT NULL,
			source_id bigint(20) unsigned NOT NULL DEFAULT 0,
			target_id bigint(20) unsigned NOT NULL DEFAULT 0,
			position tinyint(3) unsigned NOT NULL DEFAULT 0,
			style varchar(16) NOT NULL DEFAULT '',
			impressions int(10) unsigned NOT NULL DEFAULT 0,
			clicks int(10) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY cell (day, source_id, target_id, position, style),
			KEY target (target_id),
			KEY source (source_id)
		) {$charset};";
		dbDelta( $sql );
	}

	/**
	 * REST routes.
	 */
	public static function routes() {
		register_rest_route( self::ROUTE_NS, '/beacon', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'beacon' ),
			'permission_callback' => '__return_true',
		) );
	}

	/**
	 * Beacon handler.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function beacon( $request ) {
		$response = new WP_REST_Response( null, 204 );
		$response->header( 'Cache-Control', 'no-store' );

		if ( ! Megop_IRC_Settings::get( 'tracking' ) ) {
			return $response;
		}
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		if ( '' === $ua || preg_match( '/bot|crawl|spider|slurp|preview|headless/i', $ua ) ) {
			return $response;
		}
		if ( ! self::allow_client() ) {
			return $response;
		}

		$body = $request->get_json_params();
		if ( ! is_array( $body ) ) {
			$body = (array) $request->get_body_params();
		}
		$type   = isset( $body['t'] ) && 'click' === $body['t'] ? 'click' : 'view';
		$source = isset( $body['s'] ) ? absint( $body['s'] ) : 0;
		$items  = isset( $body['i'] ) && is_array( $body['i'] ) ? array_slice( $body['i'], 0, 12 ) : array();
		if ( $source <= 0 || empty( $items ) ) {
			return $response;
		}

		global $wpdb;
		$table = self::table();
		$day   = gmdate( 'Y-m-d' );
		$imp   = ( 'view' === $type ) ? 1 : 0;
		$clk   = ( 'click' === $type ) ? 1 : 0;
		foreach ( $items as $it ) {
			if ( ! is_array( $it ) ) {
				continue;
			}
			$target = isset( $it['i'] ) ? absint( $it['i'] ) : 0;
			$pos    = isset( $it['p'] ) ? min( 10, absint( $it['p'] ) ) : 0;
			$style  = isset( $it['y'] ) ? sanitize_key( $it['y'] ) : '';
			if ( $target <= 0 || $target === $source ) {
				continue;
			}
			if ( ! in_array( $style, array( 'line', 'card', 'button', 'bar' ), true ) ) {
				$style = '';
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom stats table, values are prepared.
			$wpdb->query( $wpdb->prepare( "INSERT INTO %i (day, source_id, target_id, position, style, impressions, clicks) VALUES (%s, %d, %d, %d, %s, %d, %d) ON DUPLICATE KEY UPDATE impressions = impressions + VALUES(impressions), clicks = clicks + VALUES(clicks)", $table, $day, $source, $target, $pos, $style, $imp, $clk ) );
		}
		return $response;
	}

	/**
	 * Simple per-client rate limit (object cache / transient).
	 *
	 * @return bool
	 */
	private static function allow_client() {
		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$key = 'megop_irc_rl_' . md5( $ip . '|' . gmdate( 'YmdHi' ) );
		$n   = (int) get_transient( $key );
		if ( $n >= 90 ) {
			return false;
		}
		set_transient( $key, $n + 1, 2 * MINUTE_IN_SECONDS );
		return true;
	}

	/**
	 * Delete rows older than the retention window.
	 */
	public static function prune() {
		global $wpdb;
		$days   = max( 7, (int) Megop_IRC_Settings::get( 'stats_retention_days', 365 ) );
		$cutoff = gmdate( 'Y-m-d', time() - $days * DAY_IN_SECONDS );
		$table  = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table; value prepared.
		$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE day < %s", $table, $cutoff ) );
	}

	/**
	 * Totals, by position and by style for the last N days.
	 *
	 * @param int $days Window.
	 * @return array
	 */
	public static function summary( $days = 30 ) {
		global $wpdb;
		$table = self::table();
		$from  = gmdate( 'Y-m-d', time() - max( 1, (int) $days ) * DAY_IN_SECONDS );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table; value prepared.
		$total = $wpdb->get_row( $wpdb->prepare( "SELECT SUM(impressions) AS impressions, SUM(clicks) AS clicks, COUNT(DISTINCT source_id) AS sources FROM %i WHERE day >= %s", $table, $from ), ARRAY_A );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table; value prepared.
		$by_pos = $wpdb->get_results( $wpdb->prepare( "SELECT position, SUM(impressions) AS impressions, SUM(clicks) AS clicks FROM %i WHERE day >= %s GROUP BY position ORDER BY position", $table, $from ), ARRAY_A );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table; value prepared.
		$by_style = $wpdb->get_results( $wpdb->prepare( "SELECT style, SUM(impressions) AS impressions, SUM(clicks) AS clicks FROM %i WHERE day >= %s GROUP BY style ORDER BY impressions DESC", $table, $from ), ARRAY_A );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table; value prepared.
		$by_day = $wpdb->get_results( $wpdb->prepare( "SELECT day, SUM(impressions) AS impressions, SUM(clicks) AS clicks FROM %i WHERE day >= %s GROUP BY day ORDER BY day", $table, $from ), ARRAY_A );
		return array(
			'impressions' => (int) ( $total ? $total['impressions'] : 0 ),
			'clicks'      => (int) ( $total ? $total['clicks'] : 0 ),
			'sources'     => (int) ( $total ? $total['sources'] : 0 ),
			'by_position' => (array) $by_pos,
			'by_style'    => (array) $by_style,
			'by_day'      => (array) $by_day,
		);
	}

	/**
	 * Most clicked targets / most shown sources.
	 *
	 * @param string $col   'target_id' or 'source_id'.
	 * @param int    $days  Window.
	 * @param int    $limit Rows.
	 * @return array
	 */
	public static function top( $col, $days = 30, $limit = 20 ) {
		global $wpdb;
		$col   = ( 'source_id' === $col ) ? 'source_id' : 'target_id';
		$table = self::table();
		$from  = gmdate( 'Y-m-d', time() - max( 1, (int) $days ) * DAY_IN_SECONDS );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table; column whitelisted; values prepared.
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT %i AS id, SUM(impressions) AS impressions, SUM(clicks) AS clicks FROM %i WHERE day >= %s GROUP BY %i ORDER BY clicks DESC, impressions DESC LIMIT %d', $col, $table, $from, $col, (int) $limit ), ARRAY_A );
	}

	/**
	 * Sources whose boxes are shown a lot but never clicked.
	 *
	 * @param int $days  Window.
	 * @param int $limit Rows.
	 * @return array
	 */
	public static function silent_sources( $days = 30, $limit = 20 ) {
		global $wpdb;
		$table = self::table();
		$from  = gmdate( 'Y-m-d', time() - max( 1, (int) $days ) * DAY_IN_SECONDS );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table; values prepared.
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT source_id AS id, SUM(impressions) AS impressions, SUM(clicks) AS clicks FROM %i WHERE day >= %s GROUP BY source_id HAVING SUM(impressions) >= 40 AND SUM(clicks) = 0 ORDER BY impressions DESC LIMIT %d", $table, $from, (int) $limit ), ARRAY_A );
	}

	/**
	 * Drop the table (uninstall).
	 */
	public static function drop_table() {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- uninstall cleanup of our own table.
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table ) );
	}
}
