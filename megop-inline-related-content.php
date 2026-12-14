<?php
/**
 * Plugin Name: Megop Inline Related Content
 * Plugin URI:  https://megop.org/megop-inline-related-content/
 * Description: Inserts related-content boxes inside your articles at reading-friendly positions. Multi-signal relevance scoring, precomputed and stable targets, RTL-first styling, click statistics, zero external requests.
 * Version:     1.1.1
 * Author:      Mohammad Ghasemi
 * Author URI:  https://megop.org/founder-bio/
 * License:     GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: megop-inline-related-content
 * Requires at least: 6.2
 * Requires PHP: 7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MEGOP_IRC_VERSION', '1.1.1' );
define( 'MEGOP_IRC_FILE', __FILE__ );
define( 'MEGOP_IRC_PATH', plugin_dir_path( __FILE__ ) );
define( 'MEGOP_IRC_URL', plugin_dir_url( __FILE__ ) );
define( 'MEGOP_IRC_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Class autoloader: Megop_IRC_Foo_Bar => includes/class-foo-bar.php
 *
 * Classes are only loaded when first used, so the front end never pays for
 * admin, CLI or tooling code.
 *
 * @param string $class Class name.
 */
function megop_irc_autoload( $class ) {
	if ( 0 !== strpos( $class, 'Megop_IRC_' ) ) {
		return;
	}
	$slug = strtolower( str_replace( '_', '-', substr( $class, 10 ) ) );
	$file = MEGOP_IRC_PATH . 'includes/class-' . $slug . '.php';
	if ( is_file( $file ) ) {
		require_once $file;
	}
}
spl_autoload_register( 'megop_irc_autoload' );

register_activation_hook( __FILE__, array( 'Megop_IRC_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Megop_IRC_Plugin', 'deactivate' ) );

add_action( 'plugins_loaded', array( 'Megop_IRC_Plugin', 'boot' ) );
