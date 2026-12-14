<?php
/**
 * WP-CLI commands.
 *
 * @package Megop_Inline_Related_Content
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * wp megop-irc <command>
 */
final class Megop_IRC_Cli {

	/**
	 * Register with WP-CLI.
	 */
	public static function register() {
		if ( class_exists( 'WP_CLI' ) ) {
			WP_CLI::add_command( 'megop-irc', __CLASS__ );
		}
	}

	/**
	 * Rebuild target lists.
	 *
	 * ## OPTIONS
	 *
	 * [--all]
	 * : Queue every published post and drain the queue now.
	 *
	 * [--post=<id>]
	 * : Rebuild one post.
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Named args.
	 */
	public function rebuild( $args, $assoc_args ) {
		if ( ! empty( $assoc_args['post'] ) ) {
			$res = Megop_IRC_Engine::build( (int) $assoc_args['post'], true );
			if ( is_wp_error( $res ) ) {
				WP_CLI::error( $res->get_error_message() );
			}
			Megop_IRC_Integrations::purge_post( (int) $assoc_args['post'] );
			WP_CLI::success( sprintf( '%d targets from %d candidates in %d ms.', count( $res['targets'] ), $res['candidates'], $res['ms'] ) );
			return;
		}
		if ( ! empty( $assoc_args['all'] ) ) {
			$n = Megop_IRC_Index::queue_full_build();
			WP_CLI::log( sprintf( 'Queued %d posts.', $n ) );
		}
		$total = 0;
		do {
			$r = Megop_IRC_Index::drain( 25 );
			if ( ! empty( $r['locked'] ) ) {
				WP_CLI::log( 'Another drain is running, waiting…' );
				sleep( 3 );
				continue;
			}
			$total += (int) $r['done'];
			WP_CLI::log( sprintf( 'Built %d, %d remaining.', $total, $r['remaining'] ) );
		} while ( $r['remaining'] > 0 && ( $r['done'] > 0 || ! empty( $r['locked'] ) ) );
		Megop_IRC_Index::ensure_drain_scheduled();
		WP_CLI::success( sprintf( 'Done. %d posts built.', $total ) );
	}

	/**
	 * Explain targets and placement for one post.
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : Post ID.
	 *
	 * @param array $args Positional args.
	 */
	public function test( $args ) {
		$id   = isset( $args[0] ) ? (int) $args[0] : 0;
		$post = $id ? get_post( $id ) : null;
		if ( ! $post ) {
			WP_CLI::error( 'Post not found.' );
		}
		$res = Megop_IRC_Engine::explain( $id );
		if ( is_wp_error( $res ) ) {
			WP_CLI::error( $res->get_error_message() );
		}
		WP_CLI::log( sprintf( '%s (#%d): %d candidates, %d ms, %d words', get_the_title( $post ), $id, $res['candidates'], $res['ms'], $res['source']['words'] ) );
		$rows = array();
		foreach ( $res['targets'] as $row ) {
			$rows[] = array(
				'id'    => $row['id'],
				'score' => $row['s'],
				'cat'   => $row['c'],
				'title' => $row['t'],
				'kw'    => $row['k'],
				'rec'   => $row['r'],
				'links' => $row['l'],
				'post'  => mb_substr( get_the_title( (int) $row['id'] ), 0, 60, 'UTF-8' ),
			);
		}
		if ( function_exists( 'WP_CLI\Utils\format_items' ) ) {
			\WP_CLI\Utils\format_items( 'table', $rows, array( 'id', 'score', 'cat', 'title', 'kw', 'rec', 'links', 'post' ) );
		}
		remove_filter( 'the_content', array( 'Megop_IRC_Frontend', 'filter_content' ), (int) Megop_IRC_Settings::get( 'hook_priority', 30 ) );
		$GLOBALS['post'] = $post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- CLI context, restored by wp_reset_postdata().
		setup_postdata( $post );
		$content = apply_filters( 'the_content', $post->post_content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core filter.
		wp_reset_postdata();
		$p = Megop_IRC_Frontend::inject( $post, $content, true );
		WP_CLI::log( sprintf( 'Placement: %d words, %d segments, %d safe points, %d boxes', $p['words'], $p['segments'], $p['points'], $p['boxes'] ) );
		foreach ( $p['chosen'] as $c ) {
			WP_CLI::log( '  ' . $c );
		}
		if ( ! empty( $p['reasons'] ) ) {
			WP_CLI::warning( implode( ' · ', $p['reasons'] ) );
		}
	}

	/**
	 * Index and queue status.
	 */
	public function status() {
		$state = Megop_IRC_Index::state();
		$cov   = Megop_IRC_Admin::coverage( false );
		WP_CLI::log( sprintf( 'Mode: %s · enabled: %s', Megop_IRC_Settings::get( 'mode' ), Megop_IRC_Settings::get( 'enabled' ) ? 'yes' : 'no' ) );
		WP_CLI::log( sprintf( 'Posts: %d · with targets: %d · missing: %d · queue: %d', $cov['total'], $cov['built'], $cov['missing'], $state['remaining'] ) );
		if ( ! empty( $state['full_finished'] ) ) {
			WP_CLI::log( 'Last full build: ' . gmdate( 'Y-m-d H:i', (int) $state['full_finished'] ) . ' UTC' );
		}
	}

	/**
	 * Show, and optionally recount, how the rendered links are spread over targets.
	 *
	 * ## OPTIONS
	 *
	 * [--recount]
	 * : Count every stored target list again instead of reading the saved map.
	 *
	 * ## EXAMPLES
	 *
	 *     wp megop-irc usage --recount
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Named args.
	 */
	public function usage( $args, $assoc_args ) {
		$map = empty( $assoc_args['recount'] ) ? Megop_IRC_Engine::usage_counts() : Megop_IRC_Engine::rebuild_usage();
		if ( empty( $map ) ) {
			WP_CLI::warning( 'No rendered links recorded yet.' );
			return;
		}
		arsort( $map );
		$vals = array_map( 'intval', array_values( $map ) );
		$n    = count( $vals );
		WP_CLI::log( sprintf( 'Targets in use: %d · rendered links: %d · most used: %d · median: %d', $n, array_sum( $vals ), $vals[0], $vals[ (int) floor( ( $n - 1 ) / 2 ) ] ) );
		$rows = array();
		foreach ( array_slice( $map, 0, 10, true ) as $id => $uses ) {
			$rows[] = array( 'id' => $id, 'uses' => $uses, 'title' => (string) get_the_title( $id ) );
		}
		WP_CLI\Utils\format_items( 'table', $rows, array( 'id', 'uses', 'title' ) );
	}

	/**
	 * Switch mode.
	 *
	 * ## OPTIONS
	 *
	 * <mode>
	 * : shadow or live.
	 *
	 * @param array $args Positional args.
	 */
	public function mode( $args ) {
		$mode = isset( $args[0] ) ? sanitize_key( $args[0] ) : '';
		if ( ! in_array( $mode, array( 'shadow', 'live' ), true ) ) {
			WP_CLI::error( 'Mode must be shadow or live.' );
		}
		Megop_IRC_Settings::update( array( 'mode' => $mode ) );
		Megop_IRC_Integrations::purge_all();
		WP_CLI::success( 'Mode: ' . $mode . ' (page caches purged).' );
	}
}
