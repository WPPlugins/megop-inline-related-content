<?php
/**
 * Uninstall: remove scheduled events always; remove data only when asked.
 *
 * @package Megop_Inline_Related_Content
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

wp_clear_scheduled_hook( 'megop_irc_drain' );
wp_clear_scheduled_hook( 'megop_irc_daily' );

$megop_irc_settings = get_option( 'megop_irc_settings', array() );
if ( ! is_array( $megop_irc_settings ) || empty( $megop_irc_settings['delete_data_on_uninstall'] ) ) {
	return;
}

global $wpdb;

foreach ( array( 'megop_irc_settings', 'megop_irc_queue', 'megop_irc_index_state', 'megop_irc_title_df', 'megop_irc_usage', 'megop_irc_db_version', 'megop_irc_imported_intelly' ) as $megop_irc_option ) {
	delete_option( $megop_irc_option );
}

$megop_irc_like_internal = $wpdb->esc_like( '_megop_irc_' ) . '%';
$megop_irc_like_user     = $wpdb->esc_like( 'megop_irc_' ) . '%';
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- uninstall cleanup of our own meta.
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s OR meta_key LIKE %s", $megop_irc_like_internal, $megop_irc_like_user ) );

$megop_irc_table = $wpdb->prefix . 'megop_irc_stats';
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- uninstall cleanup of our own table.
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $megop_irc_table ) );

$megop_irc_like_t  = $wpdb->esc_like( '_transient_megop_irc_' ) . '%';
$megop_irc_like_tt = $wpdb->esc_like( '_transient_timeout_megop_irc_' ) . '%';
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- uninstall cleanup of our own transients (rate limits, drain lock).
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $megop_irc_like_t, $megop_irc_like_tt ) );
