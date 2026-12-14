<?php
/**
 * Plugin bootstrap and lifecycle.
 *
 * @package Megop_Inline_Related_Content
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Wires the plugin together. Every part registers its own hooks; this class
 * only decides which parts are needed for the current request.
 */
final class Megop_IRC_Plugin {

	/**
	 * Option that remembers which schema version created the tables.
	 */
	const OPT_DB_VERSION = 'megop_irc_db_version';

	/**
	 * Current schema version.
	 */
	const DB_VERSION = '1';

	/**
	 * Boot on plugins_loaded.
	 */
	public static function boot() {
		// Index maintenance (save hooks, queue drain, cron) is needed everywhere.
		Megop_IRC_Index::hooks();

		// Click/impression beacon: REST route must exist on every request type.
		Megop_IRC_Tracker::hooks();

		// Block + shortcode are registered on init for both editor and front end.
		Megop_IRC_Frontend::hooks();

		if ( is_admin() ) {
			Megop_IRC_Admin::hooks();
			Megop_IRC_Metabox::hooks();
		}

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			Megop_IRC_Cli::register();
		}

		// Schema upgrades after a plugin update without re-activation.
		if ( get_option( self::OPT_DB_VERSION ) !== self::DB_VERSION ) {
			add_action( 'admin_init', array( __CLASS__, 'maybe_upgrade' ), 1 );
		}
	}

	/**
	 * Activation: tables, defaults, one-time import, queue a full build.
	 */
	public static function activate() {
		Megop_IRC_Tracker::install_table();
		Megop_IRC_Settings::ensure_defaults();
		Megop_IRC_Importer::maybe_import_intelly();
		update_option( self::OPT_DB_VERSION, self::DB_VERSION, true );
		Megop_IRC_Index::queue_full_build();
	}

	/**
	 * Deactivation: leave data in place, only remove scheduled events.
	 */
	public static function deactivate() {
		Megop_IRC_Index::unschedule_all();
	}

	/**
	 * Create/upgrade schema when the stored version is behind.
	 */
	public static function maybe_upgrade() {
		if ( get_option( self::OPT_DB_VERSION ) === self::DB_VERSION ) {
			return;
		}
		Megop_IRC_Tracker::install_table();
		Megop_IRC_Settings::ensure_defaults();
		update_option( self::OPT_DB_VERSION, self::DB_VERSION, true );
	}
}
