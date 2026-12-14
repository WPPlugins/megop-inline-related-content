<?php
/**
 * Admin screen: menu, tabs, saving, AJAX tools.
 *
 * @package Megop_Inline_Related_Content
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Top-level "Megop Related" menu with tabbed settings and tools.
 */
final class Megop_IRC_Admin {

	const PAGE  = 'megop-inline-related';
	const NONCE = 'megop_irc_admin';
	const CAP   = 'manage_options';

	/**
	 * Register hooks.
	 */
	public static function hooks() {
		add_filter( 'determine_locale', array( __CLASS__, 'ui_locale' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'handle_language' ) );
		add_action( 'admin_init', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'menu_style' ) );
		add_filter( 'submenu_file', array( __CLASS__, 'highlight_submenu' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_filter( 'plugin_action_links_' . MEGOP_IRC_BASENAME, array( __CLASS__, 'action_links' ) );
		foreach ( array( 'rebuild', 'test', 'import_intelly', 'coverage', 'mode', 'purge', 'reset' ) as $op ) {
			add_action( 'wp_ajax_megop_irc_' . $op, array( __CLASS__, 'ajax_' . $op ) );
		}
	}

	/**
	 * Menu.
	 */
	public static function menu() {
		$title = __( 'Megop Inline Related Content', 'megop-inline-related-content' );
		$tabs  = self::tabs();
		add_menu_page(
			$title,
			__( 'Megop Related', 'megop-inline-related-content' ),
			self::CAP,
			self::PAGE,
			array( __CLASS__, 'render' ),
			'none', // Painted by menu_style() so it follows the admin color scheme.
			58
		);
		// A submenu entry with the parent slug replaces the duplicated parent
		// title WordPress would add on its own.
		add_submenu_page( self::PAGE, $title, $tabs['dashboard'], self::CAP, self::PAGE, array( __CLASS__, 'render' ) );
		$shortcuts = array(
			'general'    => __( 'Settings', 'megop-inline-related-content' ),
			'appearance' => $tabs['appearance'],
			'stats'      => $tabs['stats'],
			'tools'      => $tabs['tools'],
		);
		foreach ( $shortcuts as $tab => $label ) {
			add_submenu_page( self::PAGE, $title, $label, self::CAP, 'admin.php?page=' . self::PAGE . '&tab=' . $tab );
		}
	}

	/**
	 * Keep the right submenu entry highlighted on every tab.
	 *
	 * @param string|null $file Current submenu file.
	 * @return string|null
	 */
	public static function highlight_submenu( $file ) {
		if ( ! self::is_our_screen() ) {
			return $file;
		}
		$tab = self::current_tab();
		if ( in_array( $tab, array( 'placement', 'engine' ), true ) ) {
			$tab = 'general';
		}
		return 'dashboard' === $tab ? self::PAGE : 'admin.php?page=' . self::PAGE . '&tab=' . $tab;
	}

	/**
	 * The menu icon, drawn as a CSS mask so it takes the colors and the hover
	 * and current states of the admin color scheme, exactly like the core
	 * dashicons above and below it.
	 */
	public static function menu_style() {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20">'
			. '<rect x="1" y="2.4" width="18" height="2.2" rx="1.1"/>'
			. '<rect x="1" y="6.2" width="12" height="2.2" rx="1.1"/>'
			. '<rect x="1" y="11.2" width="18" height="1.4" rx=".7"/>'
			. '<rect x="1" y="17.4" width="18" height="1.4" rx=".7"/>'
			. '<rect x="1" y="11.2" width="1.4" height="7.6" rx=".7"/>'
			. '<rect x="17.6" y="11.2" width="1.4" height="7.6" rx=".7"/>'
			. '<rect x="3.8" y="14" width="7" height="2" rx="1"/>'
			. '<path d="M13.4 13.5l3.2 2-3.2 2z"/>'
			. '</svg>';
		$uri = 'data:image/svg+xml;utf8,' . rawurlencode( $svg );
		$sel = '#adminmenu #toplevel_page_' . self::PAGE . ' .wp-menu-image::before';
		$css = '@supports ((-webkit-mask-image:url("")) or (mask-image:url(""))){'
			. $sel . '{content:"";display:inline-block;box-sizing:content-box;width:20px;height:20px;padding:7px 0;'
			. 'background-color:currentColor;'
			. '-webkit-mask-image:url("' . $uri . '");mask-image:url("' . $uri . '");'
			. '-webkit-mask-repeat:no-repeat;mask-repeat:no-repeat;'
			. '-webkit-mask-position:50% 7px;mask-position:50% 7px;'
			. '-webkit-mask-size:20px 20px;mask-size:20px 20px;}}';
		wp_add_inline_style( 'admin-menu', $css );
	}

	/**
	 * Settings link in the plugins list.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Settings', 'megop-inline-related-content' ) . '</a>' );
		return $links;
	}

	/**
	 * Admin URL for a tab.
	 *
	 * @param string $tab Tab.
	 * @return string
	 */
	public static function url( $tab = '' ) {
		$url = admin_url( 'admin.php?page=' . self::PAGE );
		return $tab ? add_query_arg( 'tab', $tab, $url ) : $url;
	}

	/**
	 * Tabs.
	 *
	 * @return array
	 */
	public static function tabs() {
		return array(
			'dashboard'  => __( 'Overview', 'megop-inline-related-content' ),
			'general'    => __( 'General', 'megop-inline-related-content' ),
			'placement'  => __( 'Placement', 'megop-inline-related-content' ),
			'engine'     => __( 'Engine', 'megop-inline-related-content' ),
			'appearance' => __( 'Appearance', 'megop-inline-related-content' ),
			'stats'      => __( 'Statistics', 'megop-inline-related-content' ),
			'report'     => __( 'Report', 'megop-inline-related-content' ),
			'tools'      => __( 'Tools', 'megop-inline-related-content' ),
		);
	}

	/**
	 * Current tab.
	 *
	 * @return string
	 */
	public static function current_tab() {
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'dashboard'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- navigation only.
		return array_key_exists( $tab, self::tabs() ) ? $tab : 'dashboard';
	}

	/**
	 * The locale the plugin screens are shown in.
	 *
	 * Only our own screens and our own AJAX requests are affected, so the rest
	 * of the admin keeps the language of the site.
	 *
	 * @param string $locale Locale WordPress settled on.
	 * @return string
	 */
	public static function ui_locale( $locale ) {
		static $busy = false;
		if ( $busy || ! is_admin() ) {
			return $locale;
		}
		$ours = self::is_our_screen();
		if ( ! $ours && wp_doing_ajax() ) {
			$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- reads the routed action name only; the handlers check the nonce.
			$ours   = ( 0 === strpos( $action, 'megop_irc_' ) );
		}
		if ( ! $ours ) {
			return $locale;
		}
		$busy = true;
		$want = (string) Megop_IRC_Settings::get( 'admin_locale' );
		$busy = false;
		return in_array( $want, array( 'en_US', 'fa_IR' ), true ) ? $want : $locale;
	}

	/**
	 * Store the language picked in the header and reload the tab.
	 */
	public static function handle_language() {
		if ( ! isset( $_GET['megop_irc_lang'] ) || ! self::is_our_screen() || ! current_user_can( self::CAP ) ) {
			return;
		}
		check_admin_referer( self::NONCE );
		$lang = sanitize_text_field( wp_unslash( $_GET['megop_irc_lang'] ) );
		Megop_IRC_Settings::update( array( 'admin_locale' => $lang ) );
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		wp_safe_redirect( self::url( $tab ) );
		exit;
	}

	/**
	 * Is a translation catalogue installed for this locale?
	 *
	 * @param string $locale Locale.
	 * @return bool
	 */
	private static function catalog_exists( $locale ) {
		return is_readable( WP_LANG_DIR . '/plugins/megop-inline-related-content-' . $locale . '.mo' );
	}

	/**
	 * Is this our screen?
	 *
	 * @return bool
	 */
	public static function is_our_screen() {
		return isset( $_GET['page'] ) && self::PAGE === sanitize_key( wp_unslash( $_GET['page'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- navigation only.
	}

	/**
	 * Assets on our screen.
	 *
	 * @param string $hook Hook suffix.
	 */
	public static function assets( $hook ) {
		if ( ! self::is_our_screen() ) {
			return;
		}
		$css = MEGOP_IRC_PATH . 'assets/css/admin.css';
		$js  = MEGOP_IRC_PATH . 'assets/js/admin.js';
		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_style( 'megop-irc-admin', MEGOP_IRC_URL . 'assets/css/admin.css', array(), is_file( $css ) ? (string) filemtime( $css ) : MEGOP_IRC_VERSION );
		wp_enqueue_script( 'megop-irc-admin', MEGOP_IRC_URL . 'assets/js/admin.js', array( 'jquery', 'wp-color-picker' ), is_file( $js ) ? (string) filemtime( $js ) : MEGOP_IRC_VERSION, true );
		wp_localize_script( 'megop-irc-admin', 'megopIrcAdmin', array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( self::NONCE ),
			'home'    => home_url( '/' ),
			'l10n'    => array(
				'working'   => __( 'Working…', 'megop-inline-related-content' ),
				'done'      => __( 'Done.', 'megop-inline-related-content' ),
				/* translators: %s: number of posts. */
				'remaining' => __( '%s remaining', 'megop-inline-related-content' ),
				'confirm'   => __( 'Are you sure?', 'megop-inline-related-content' ),
				'error'     => __( 'Request failed.', 'megop-inline-related-content' ),
				'noPost'    => __( 'Enter a post ID first.', 'megop-inline-related-content' ),
			),
			'defaultLabel' => __( 'Read next', 'megop-inline-related-content' ),
		) );
	}

	/**
	 * Notices: shadow mode reminder, save confirmation.
	 */
	public static function notices() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		if ( self::is_our_screen() && isset( $_GET['updated'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Settings saved.', 'megop-inline-related-content' ) . '</p></div>';
		}
		if ( 'shadow' === Megop_IRC_Settings::get( 'mode' ) && Megop_IRC_Settings::get( 'enabled' ) ) {
			$screen = get_current_screen();
			if ( $screen && ( self::is_our_screen() || 'dashboard' === $screen->id || 'plugins' === $screen->id ) ) {
				echo '<div class="notice notice-info"><p>' . wp_kses_post( sprintf(
					/* translators: %s: settings URL. */
					__( 'Megop Inline Related Content is in <strong>shadow mode</strong>: targets are computed but no box is shown to visitors. Switch to live mode from the <a href="%s">Overview</a> when you are ready.', 'megop-inline-related-content' ),
					esc_url( self::url() )
				) ) . '</p></div>';
			}
		}
	}

	/**
	 * Save settings (POST to our page).
	 */
	public static function handle_save() {
		if ( ! self::is_our_screen() || ( ! isset( $_POST['megop_irc_save'] ) && ! isset( $_POST['megop_irc_import_json'] ) ) ) {
			return;
		}
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'megop-inline-related-content' ) );
		}
		check_admin_referer( self::NONCE, '_megop_irc_nonce' );

		if ( isset( $_POST['megop_irc_import_json'] ) ) {
			$raw     = isset( $_POST['megop_irc_json'] ) ? wp_unslash( $_POST['megop_irc_json'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON is decoded and then sanitized key by key.
			$decoded = json_decode( (string) $raw, true );
			if ( is_array( $decoded ) ) {
				Megop_IRC_Settings::update( $decoded );
				Megop_IRC_Integrations::purge_all();
			}
			wp_safe_redirect( add_query_arg( array( 'updated' => 1 ), self::url( 'tools' ) ) );
			exit;
		}

		$in = isset( $_POST['s'] ) && is_array( $_POST['s'] ) ? wp_unslash( $_POST['s'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized by Megop_IRC_Settings::sanitize().
		$before = Megop_IRC_Settings::all();
		$after  = Megop_IRC_Settings::update( $in );

		// A changed hook priority takes effect on the next request; a changed
		// look must reach cached pages.
		$visual = array( 'style', 'label', 'show_label', 'show_image', 'show_excerpt', 'show_reading_time', 'show_arrow', 'color_accent', 'color_hover', 'color_title', 'color_title_hover', 'color_bg', 'color_label_text', 'radius', 'shadow', 'margin_top', 'margin_bottom', 'font_scale', 'font_scale_tablet', 'font_scale_phone', 'line_height', 'line_height_tablet', 'line_height_phone', 'title_weight', 'title_weight_tablet', 'title_weight_phone', 'dark_mode', 'css_mode', 'link_target', 'thumb_ratio', 'style_test', 'ab_styles', 'boxes', 'links_per_box', 'end_box', 'min_words_post', 'min_words_before', 'min_words_between', 'min_words_after', 'prefer_heading', 'snap_window', 'no_box_after_classes', 'enabled', 'mode', 'tracking' );
		foreach ( $visual as $k ) {
			if ( $before[ $k ] !== $after[ $k ] ) {
				Megop_IRC_Integrations::purge_all();
				break;
			}
		}
		// The map counts the links that actually render, so it has to be counted
		// again when that number changes.
		if ( (int) $before['boxes'] !== (int) $after['boxes'] || (int) $before['links_per_box'] !== (int) $after['links_per_box'] ) {
			Megop_IRC_Engine::rebuild_usage();
		}
		$engine = array( 'post_types', 'w_category', 'w_title', 'w_keywords', 'w_recency', 'w_inlinks', 'max_age_days', 'min_age_hours', 'candidates_per_post', 'exclude_categories', 'exclude_tags', 'exclude_posts', 'exclude_noindex', 'title_expansion', 'avoid_already_linked', 'count_own_links', 'max_uses_per_target', 'diversity', 'w_reciprocal', 'min_score' );
		$needs_rebuild = false;
		foreach ( $engine as $k ) {
			if ( $before[ $k ] !== $after[ $k ] ) {
				$needs_rebuild = true;
				break;
			}
		}
		$tab = isset( $_POST['tab'] ) ? sanitize_key( wp_unslash( $_POST['tab'] ) ) : 'general';
		$url = add_query_arg( array( 'updated' => 1, 'rebuild' => $needs_rebuild ? 1 : 0 ), self::url( $tab ) );
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Render the page.
	 */
	public static function render() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$tab  = self::current_tab();
		$file = MEGOP_IRC_PATH . 'templates/admin/tab-' . $tab . '.php';
		$vars = array(
			'tab'      => $tab,
			'tabs'     => self::tabs(),
			's'        => Megop_IRC_Settings::all(),
			'state'    => Megop_IRC_Index::state(),
			'page_url' => self::url(),
		);
		if ( 'stats' === $tab ) {
			$days                = isset( $_GET['days'] ) ? max( 1, min( 365, absint( $_GET['days'] ) ) ) : 30; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display filter.
			$vars['days']        = $days;
			$vars['summary']     = Megop_IRC_Tracker::summary( $days );
			$vars['top_targets'] = Megop_IRC_Tracker::top( 'target_id', $days, 20 );
			$vars['top_sources'] = Megop_IRC_Tracker::top( 'source_id', $days, 20 );
			$vars['silent']      = Megop_IRC_Tracker::silent_sources( $days, 20 );
		}
		if ( 'dashboard' === $tab ) {
			$vars['coverage'] = self::coverage( false );
			$vars['summary']  = Megop_IRC_Tracker::summary( 7 );
			$vars['intelly']  = Megop_IRC_Importer::has_intelly();
		}
		if ( 'tools' === $tab ) {
			$vars['intelly'] = Megop_IRC_Importer::has_intelly();
		}
		if ( 'report' === $tab ) {
			$fresh = isset( $_GET['refresh'] ) ? '1' === sanitize_key( wp_unslash( $_GET['refresh'] ) ) : false; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- rebuilds a cached read-only report.
			$cache = $fresh ? null : Megop_IRC_Engine::report_cached();
			$vars['report']  = is_array( $cache ) ? $cache : Megop_IRC_Engine::report();
			$vars['summary'] = Megop_IRC_Tracker::summary( 30 );
		}
		if ( 'appearance' === $tab ) {
			$vars['candidates'] = self::preview_candidates();
		}
		if ( 'engine' === $tab ) {
			$vars['categories'] = get_categories( array( 'hide_empty' => false, 'number' => 500 ) );
			$vars['tags']       = get_tags( array( 'hide_empty' => false, 'number' => 300 ) );
			$vars['usage']      = self::usage_summary();
		}
		echo '<div class="wrap megop-irc-wrap">';
		self::header( $tab );
		if ( is_file( $file ) ) {
			include $file;
		} else {
			echo '<p>' . esc_html__( 'Missing template.', 'megop-inline-related-content' ) . '</p>';
		}
		echo '</div>';
	}

	/**
	 * Page header with tabs.
	 *
	 * @param string $current Current tab.
	 */
	private static function header( $current ) {
		echo '<div class="megop-irc-head"><h1>' . esc_html__( 'Megop Inline Related Content', 'megop-inline-related-content' ) . ' <span class="megop-irc-ver">' . esc_html( MEGOP_IRC_VERSION ) . '</span></h1>';
		$mode = Megop_IRC_Settings::get( 'mode' );
		echo '<span class="megop-irc-mode megop-irc-mode--' . esc_attr( $mode ) . '">' . ( 'live' === $mode ? esc_html__( 'Live', 'megop-inline-related-content' ) : esc_html__( 'Shadow', 'megop-inline-related-content' ) ) . '</span></div>';
		echo '<nav class="nav-tab-wrapper megop-irc-tabs">';
		foreach ( self::tabs() as $slug => $label ) {
			$cls = 'nav-tab' . ( $slug === $current ? ' nav-tab-active' : '' );
			echo '<a class="' . esc_attr( $cls ) . '" href="' . esc_url( self::url( $slug ) ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</nav>';
		$lang    = (string) Megop_IRC_Settings::get( 'admin_locale' );
		$choices = array(
			'site'  => __( 'Site language', 'megop-inline-related-content' ),
			'en_US' => 'English',
			'fa_IR' => 'فارسی',
		);
		echo '<div class="megop-irc-lang" role="group" aria-label="' . esc_attr__( 'Language of these screens', 'megop-inline-related-content' ) . '">';
		foreach ( $choices as $code => $label ) {
			$url = wp_nonce_url( add_query_arg( 'megop_irc_lang', $code, self::url( $current ) ), self::NONCE );
			$cls = 'megop-irc-lang__btn' . ( $code === $lang ? ' is-on' : '' );
			echo '<a class="' . esc_attr( $cls ) . '" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</div>';
		if ( 'fa_IR' === $lang && ! self::catalog_exists( 'fa_IR' ) ) {
			echo '<p class="megop-irc-lang-note">' . esc_html__( 'No Persian catalogue is installed, so these screens stay in English.', 'megop-inline-related-content' ) . '</p>';
		}
	}

	/**
	 * Open the settings form for a tab.
	 *
	 * @param string $tab Tab.
	 */
	public static function form_open( $tab ) {
		echo '<form method="post" action="' . esc_url( self::url( $tab ) ) . '" class="megop-irc-form">';
		wp_nonce_field( self::NONCE, '_megop_irc_nonce' );
		echo '<input type="hidden" name="tab" value="' . esc_attr( $tab ) . '">';
	}

	/**
	 * Close the settings form.
	 */
	public static function form_close() {
		echo '<p class="megop-irc-actions"><button type="submit" name="megop_irc_save" value="1" class="button button-primary button-hero">' . esc_html__( 'Save changes', 'megop-inline-related-content' ) . '</button></p></form>';
	}

	/**
	 * Checkbox helper (hidden 0 + checkbox 1 so unchecked still submits).
	 *
	 * @param string $key   Setting key.
	 * @param string $label Label.
	 * @param string $help  Help text.
	 */
	public static function checkbox( $key, $label, $help = '' ) {
		$v = (int) Megop_IRC_Settings::get( $key );
		echo '<label class="megop-irc-check"><input type="hidden" name="s[' . esc_attr( $key ) . ']" value="0"><input type="checkbox" name="s[' . esc_attr( $key ) . ']" value="1" ' . checked( $v, 1, false ) . '> <span>' . esc_html( $label ) . '</span></label>';
		if ( $help ) {
			echo '<p class="description">' . esc_html( $help ) . '</p>';
		}
	}

	/**
	 * Number input helper.
	 *
	 * @param string $key   Key.
	 * @param string $label Label.
	 * @param string $help  Help.
	 * @param array  $attrs min/max/step.
	 */
	public static function number( $key, $label, $help = '', array $attrs = array() ) {
		$attrs = wp_parse_args( $attrs, array( 'min' => 0, 'max' => 100000, 'step' => 1 ) );
		echo '<div class="megop-irc-field"><label for="s_' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label>';
		echo '<input type="number" id="s_' . esc_attr( $key ) . '" name="s[' . esc_attr( $key ) . ']" value="' . esc_attr( (string) Megop_IRC_Settings::get( $key ) ) . '" min="' . esc_attr( (string) $attrs['min'] ) . '" max="' . esc_attr( (string) $attrs['max'] ) . '" step="' . esc_attr( (string) $attrs['step'] ) . '">';
		if ( $help ) {
			echo '<p class="description">' . esc_html( $help ) . '</p>';
		}
		echo '</div>';
	}

	/**
	 * Select helper.
	 *
	 * @param string $key     Key.
	 * @param string $label   Label.
	 * @param array  $options value => label.
	 * @param string $help    Help.
	 */
	public static function select( $key, $label, array $options, $help = '' ) {
		$cur = (string) Megop_IRC_Settings::get( $key );
		echo '<div class="megop-irc-field"><label for="s_' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label><select id="s_' . esc_attr( $key ) . '" name="s[' . esc_attr( $key ) . ']">';
		foreach ( $options as $v => $l ) {
			echo '<option value="' . esc_attr( $v ) . '" ' . selected( $cur, (string) $v, false ) . '>' . esc_html( $l ) . '</option>';
		}
		echo '</select>';
		if ( $help ) {
			echo '<p class="description">' . esc_html( $help ) . '</p>';
		}
		echo '</div>';
	}

	/**
	 * Color helper.
	 *
	 * @param string $key   Key.
	 * @param string $label Label.
	 */
	public static function color( $key, $label ) {
		echo '<div class="megop-irc-field megop-irc-field--color"><label for="s_' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label><input type="text" class="megop-irc-color" id="s_' . esc_attr( $key ) . '" name="s[' . esc_attr( $key ) . ']" value="' . esc_attr( (string) Megop_IRC_Settings::get( $key ) ) . '" data-default-color="' . esc_attr( Megop_IRC_Settings::defaults()[ $key ] ) . '"></div>';
	}

	/**
	 * One row of the per-device typography grid: the same setting once per
	 * breakpoint, so shrinking the phone never shrinks the desktop.
	 *
	 * @param string $label   Row label, also the accessible name of each cell.
	 * @param array  $keys    Setting keys in column order.
	 * @param array  $columns Column labels in the same order.
	 * @param string $type    'number' or 'select'.
	 * @param array  $arg     min/max/step for numbers, value => label for selects.
	 */
	public static function type_row( $label, array $keys, array $columns, $type, array $arg = array() ) {
		echo '<tr><th scope="row">' . esc_html( $label ) . '</th>';
		foreach ( array_values( $keys ) as $i => $key ) {
			$column = isset( $columns[ $i ] ) ? $columns[ $i ] : '';
			/* translators: 1: setting name, for example "Line height". 2: device name, for example "Phone". */
			$aria  = sprintf( __( '%1$s on %2$s', 'megop-inline-related-content' ), $label, $column );
			$value = (string) Megop_IRC_Settings::get( $key );
			echo '<td>';
			if ( 'select' === $type ) {
				echo '<select id="s_' . esc_attr( $key ) . '" name="s[' . esc_attr( $key ) . ']" aria-label="' . esc_attr( $aria ) . '">';
				foreach ( $arg as $v => $l ) {
					echo '<option value="' . esc_attr( $v ) . '" ' . selected( $value, (string) $v, false ) . '>' . esc_html( $l ) . '</option>';
				}
				echo '</select>';
			} else {
				$a = wp_parse_args( $arg, array( 'min' => 0, 'max' => 1000, 'step' => 1 ) );
				echo '<input type="number" id="s_' . esc_attr( $key ) . '" name="s[' . esc_attr( $key ) . ']" value="' . esc_attr( $value ) . '" min="' . esc_attr( (string) $a['min'] ) . '" max="' . esc_attr( (string) $a['max'] ) . '" step="' . esc_attr( (string) $a['step'] ) . '" aria-label="' . esc_attr( $aria ) . '">';
			}
			echo '</td>';
		}
		echo '</tr>';
	}

	/**
	 * Font weights offered for the title.
	 *
	 * @return array
	 */
	public static function weight_options() {
		return array(
			'300' => __( 'Light (300)', 'megop-inline-related-content' ),
			'400' => __( 'Regular (400)', 'megop-inline-related-content' ),
			'500' => __( 'Medium (500)', 'megop-inline-related-content' ),
			'600' => __( 'Semi-bold (600)', 'megop-inline-related-content' ),
			'700' => __( 'Bold (700)', 'megop-inline-related-content' ),
			'800' => __( 'Extra-bold (800)', 'megop-inline-related-content' ),
			'900' => __( 'Black (900)', 'megop-inline-related-content' ),
		);
	}

	/**
	 * How the links this plugin renders are spread over the targets.
	 *
	 * @return array {targets, max, median}
	 */
	public static function usage_summary() {
		$map = Megop_IRC_Engine::usage_counts();
		if ( empty( $map ) ) {
			return array( 'targets' => 0, 'max' => 0, 'median' => 0 );
		}
		$vals = array_map( 'intval', array_values( $map ) );
		sort( $vals );
		$n = count( $vals );
		return array(
			'targets' => $n,
			'max'     => (int) end( $vals ),
			'median'  => (int) $vals[ (int) floor( ( $n - 1 ) / 2 ) ],
		);
	}

	/**
	 * Coverage report: how many posts have targets, which do not.
	 *
	 * @param bool $with_lists Include lists (slower).
	 * @return array
	 */
	public static function coverage( $with_lists = true ) {
		global $wpdb;
		$types = array_values( array_filter( array_map( 'sanitize_key', (array) Megop_IRC_Settings::get( 'post_types' ) ) ) );
		if ( empty( $types ) ) {
			return array( 'total' => 0, 'built' => 0, 'missing' => 0 );
		}
		$meta_args = array_merge( array( Megop_IRC_Engine::META_RELATED ), $types );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- admin coverage report.
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN (" . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ')', $types ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- admin coverage report.
		$built = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s WHERE p.post_status = 'publish' AND p.post_type IN (" . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ") AND m.meta_value <> '' AND m.meta_value <> 'a:0:{}'", $meta_args ) );
		$out = array(
			'total'   => $total,
			'built'   => $built,
			'missing' => max( 0, $total - $built ),
		);
		if ( $with_lists ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- admin coverage report.
			$out['missing_ids'] = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s WHERE p.post_status = 'publish' AND p.post_type IN (" . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ") AND ( m.meta_value IS NULL OR m.meta_value = '' OR m.meta_value = 'a:0:{}' ) ORDER BY p.post_date_gmt DESC LIMIT 40", $meta_args ) ) );
			// Most-targeted posts: unserialize every stored list (admin tool only).
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- admin report.
			$rows  = $wpdb->get_col( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s", Megop_IRC_Engine::META_RELATED ) );
			$count = array();
			$top_n = max( 1, (int) Megop_IRC_Settings::get( 'boxes' ) );
			foreach ( (array) $rows as $raw ) {
				$list = maybe_unserialize( $raw );
				if ( ! is_array( $list ) ) {
					continue;
				}
				foreach ( array_slice( $list, 0, $top_n ) as $row ) {
					$id = isset( $row['id'] ) ? (int) $row['id'] : 0;
					if ( $id ) {
						$count[ $id ] = isset( $count[ $id ] ) ? $count[ $id ] + 1 : 1;
					}
				}
			}
			arsort( $count );
			$out['most_targeted'] = array_slice( $count, 0, 20, true );
			$out['distinct_targets'] = count( $count );
		}
		return $out;
	}

	/**
	 * Posts that make a good live preview: published, already indexed, and
	 * ideally long enough and with a featured image.
	 *
	 * @param int $limit How many to offer.
	 * @return array[] Rows of id, title, url.
	 */
	public static function preview_candidates( $limit = 20 ) {
		$posts = get_posts( array(
			'post_type'           => (array) Megop_IRC_Settings::get( 'post_types' ),
			'post_status'         => 'publish',
			'posts_per_page'      => 60,
			'orderby'             => 'date',
			'order'               => 'DESC',
			'no_found_rows'       => true,
			'ignore_sticky_posts' => true,
		) );
		$min  = (int) Megop_IRC_Settings::get( 'min_words_post' );
		$best = array();
		$rest = array();
		foreach ( $posts as $post ) {
			$targets = get_post_meta( $post->ID, Megop_IRC_Engine::META_RELATED, true );
			if ( empty( $targets ) || ! is_array( $targets ) || Megop_IRC_Engine::is_disabled( $post->ID ) ) {
				continue;
			}
			$row = array(
				'id'    => (int) $post->ID,
				'title' => wp_strip_all_tags( get_the_title( $post ) ),
				'url'   => add_query_arg( 'megop_irc_preview', '1', get_permalink( $post ) ),
			);
			if ( has_post_thumbnail( $post ) && Megop_IRC_Text::word_count( $post->post_content ) >= $min ) {
				$best[] = $row;
			} else {
				$rest[] = $row;
			}
			if ( count( $best ) >= $limit ) {
				break;
			}
		}
		return array_slice( array_merge( $best, $rest ), 0, $limit );
	}

	/**
	 * AJAX capability guard. The nonce is checked inline in every handler so
	 * the verification is visible to static analysis.
	 */
	private static function guard() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_send_json_error( array( 'message' => __( 'Not allowed.', 'megop-inline-related-content' ) ), 403 );
		}
	}

	/**
	 * Rebuild queue control.
	 */
	public static function ajax_rebuild() {
		check_ajax_referer( self::NONCE, 'nonce' );
		self::guard();
		$op = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : 'status';
		if ( 'start' === $op ) {
			$n = Megop_IRC_Index::queue_full_build();
			wp_send_json_success( array( 'remaining' => $n, 'finished' => 0 === $n, 'message' => sprintf( /* translators: %s: number of posts. */ __( 'Queued %s posts.', 'megop-inline-related-content' ), number_format_i18n( $n ) ) ) );
		}
		if ( 'cancel' === $op ) {
			Megop_IRC_Index::cancel();
			wp_send_json_success( array( 'remaining' => 0, 'finished' => true, 'message' => __( 'Cancelled.', 'megop-inline-related-content' ) ) );
		}
		if ( 'step' === $op ) {
			$r = Megop_IRC_Index::drain( 12 );
			wp_send_json_success( array( 'remaining' => $r['remaining'], 'done' => $r['done'], 'locked' => ! empty( $r['locked'] ), 'finished' => 0 === $r['remaining'], 'message' => 0 === $r['remaining'] ? __( 'Index complete.', 'megop-inline-related-content' ) : sprintf( /* translators: %s: number of posts. */ __( '%s remaining', 'megop-inline-related-content' ), number_format_i18n( $r['remaining'] ) ) ) );
		}
		$state = Megop_IRC_Index::state();
		wp_send_json_success( array( 'remaining' => $state['remaining'], 'finished' => 0 === (int) $state['remaining'], 'message' => '' ) );
	}

	/**
	 * Explain one post.
	 */
	public static function ajax_test() {
		check_ajax_referer( self::NONCE, 'nonce' );
		self::guard();
		$id   = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		$post = $id ? get_post( $id ) : null;
		if ( ! $post ) {
			wp_send_json_error( array( 'message' => __( 'Post not found.', 'megop-inline-related-content' ) ), 404 );
		}
		$save = ! empty( $_POST['save'] );
		$eng  = Megop_IRC_Engine::build( $post->ID, $save );
		if ( is_wp_error( $eng ) ) {
			wp_send_json_error( array( 'message' => $eng->get_error_message() ), 400 );
		}
		$targets = array();
		foreach ( array_slice( $eng['targets'], 0, 12 ) as $row ) {
			$targets[] = array(
				'id'    => (int) $row['id'],
				'title' => get_the_title( (int) $row['id'] ),
				'url'   => get_permalink( (int) $row['id'] ),
				'edit'  => get_edit_post_link( (int) $row['id'], 'raw' ),
				's'     => $row['s'],
				'c'     => $row['c'],
				't'     => $row['t'],
				'k'     => $row['k'],
				'r'     => $row['r'],
				'l'     => $row['l'],
			);
		}
		// Placement on the rendered content (without our own filter).
		remove_filter( 'the_content', array( 'Megop_IRC_Frontend', 'filter_content' ), (int) Megop_IRC_Settings::get( 'hook_priority', 30 ) );
		$GLOBALS['post'] = $post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- needed so content filters see the right post; restored below.
		setup_postdata( $post );
		$content = apply_filters( 'the_content', $post->post_content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core filter.
		wp_reset_postdata();
		$placement = Megop_IRC_Frontend::inject( $post, $content, true );

		wp_send_json_success( array(
			'title'      => get_the_title( $post ),
			'url'        => get_permalink( $post ),
			'preview'    => add_query_arg( 'megop_irc_preview', '1', get_permalink( $post ) ),
			'engine'     => array(
				'candidates' => $eng['candidates'],
				'ms'         => $eng['ms'],
				'source'     => $eng['source'],
				'saved'      => $save,
			),
			'targets'    => $targets,
			'placement'  => array(
				'words'    => $placement['words'],
				'segments' => $placement['segments'],
				'points'   => $placement['points'],
				'boxes'    => $placement['boxes'],
				'chosen'   => $placement['chosen'],
				'reasons'  => $placement['reasons'],
			),
			'disabled'   => Megop_IRC_Engine::is_disabled( $post->ID ),
		) );
	}

	/**
	 * Import Intelly settings.
	 */
	public static function ajax_import_intelly() {
		check_ajax_referer( self::NONCE, 'nonce' );
		self::guard();
		$summary = Megop_IRC_Importer::import_intelly();
		wp_send_json_success( array( 'summary' => $summary, 'message' => __( 'Imported.', 'megop-inline-related-content' ) ) );
	}

	/**
	 * Coverage report.
	 */
	public static function ajax_coverage() {
		check_ajax_referer( self::NONCE, 'nonce' );
		self::guard();
		$c = self::coverage( true );
		$missing = array();
		foreach ( (array) ( isset( $c['missing_ids'] ) ? $c['missing_ids'] : array() ) as $id ) {
			$missing[] = array( 'id' => $id, 'title' => get_the_title( $id ), 'edit' => get_edit_post_link( $id, 'raw' ) );
		}
		$most = array();
		foreach ( (array) ( isset( $c['most_targeted'] ) ? $c['most_targeted'] : array() ) as $id => $n ) {
			$most[] = array( 'id' => (int) $id, 'title' => get_the_title( (int) $id ), 'edit' => get_edit_post_link( (int) $id, 'raw' ), 'n' => (int) $n );
		}
		wp_send_json_success( array(
			'total'            => $c['total'],
			'built'            => $c['built'],
			'missing'          => $c['missing'],
			'distinct_targets' => isset( $c['distinct_targets'] ) ? $c['distinct_targets'] : 0,
			'missing_list'     => $missing,
			'most_targeted'    => $most,
		) );
	}

	/**
	 * Switch shadow/live.
	 */
	public static function ajax_mode() {
		check_ajax_referer( self::NONCE, 'nonce' );
		self::guard();
		$mode = isset( $_POST['mode'] ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : '';
		if ( ! in_array( $mode, array( 'shadow', 'live' ), true ) ) {
			wp_send_json_error( array( 'message' => __( 'Unknown mode.', 'megop-inline-related-content' ) ), 400 );
		}
		Megop_IRC_Settings::update( array( 'mode' => $mode ) );
		Megop_IRC_Integrations::purge_all();
		wp_send_json_success( array( 'mode' => $mode, 'message' => 'live' === $mode ? __( 'Boxes are now live. Page caches were purged.', 'megop-inline-related-content' ) : __( 'Shadow mode enabled. Page caches were purged.', 'megop-inline-related-content' ) ) );
	}

	/**
	 * Purge all page caches.
	 */
	public static function ajax_purge() {
		check_ajax_referer( self::NONCE, 'nonce' );
		self::guard();
		Megop_IRC_Integrations::purge_all();
		wp_send_json_success( array( 'message' => __( 'Page caches purged.', 'megop-inline-related-content' ) ) );
	}

	/**
	 * Reset settings to defaults (keeps data).
	 */
	public static function ajax_reset() {
		check_ajax_referer( self::NONCE, 'nonce' );
		self::guard();
		if ( empty( $_POST['confirm'] ) ) {
			wp_send_json_error( array( 'need_confirm' => true, 'message' => __( 'Reset every setting to its default? Computed targets and statistics are kept.', 'megop-inline-related-content' ) ), 409 );
		}
		Megop_IRC_Settings::replace( Megop_IRC_Settings::defaults() );
		Megop_IRC_Integrations::purge_all();
		wp_send_json_success( array( 'message' => __( 'Settings reset.', 'megop-inline-related-content' ) ) );
	}
}
