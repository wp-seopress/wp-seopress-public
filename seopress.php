<?php
/**
 * Plugin Name: SEOPress
 * Plugin URI: https://www.seopress.org/
 * Description: One of the best SEO plugins for WordPress.
 * Author: The SEO Guys at SEOPress
 * Version: 10.5.1
 * Author URI: https://www.seopress.org/
 * License: GPLv3 or later
 * Text Domain: wp-seopress
 * Domain Path: /languages
 * Requires PHP: 7.4
 * Requires at least: 6.5
 * WC requires at least: 7.0
 * WC tested up to: 11.0
 *
 * @package SEOPress
 */

/*
	Copyright 2016 - 2026 - Benjamin Denis  (email : contact@seopress.org)

	This program is free software; you can redistribute it and/or modify
	it under the terms of the GNU General Public License, version 3, as
	published by the Free Software Foundation.

	This program is distributed in the hope that it will be useful,
	but WITHOUT ANY WARRANTY; without even the implied warranty of
	MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
	GNU General Public License for more details.

	You should have received a copy of the GNU General Public License
	along with this program; if not, write to the Free Software
	Foundation, Inc., 51 Franklin St, Fifth Floor, Boston, MA  02110-1301  USA
*/

defined( 'ABSPATH' ) || exit( 'Please don’t call the plugin directly. Thanks :)' );

/**
 * Define constants
 */
define( 'SEOPRESS_VERSION', '10.5.1' );
define( 'SEOPRESS_AUTHOR', 'Benjamin Denis' );
define( 'SEOPRESS_PLUGIN_DIR_PATH', plugin_dir_path( __FILE__ ) );
define( 'SEOPRESS_PLUGIN_DIR_URL', plugin_dir_url( __FILE__ ) );
define( 'SEOPRESS_ASSETS_DIR', SEOPRESS_PLUGIN_DIR_URL . 'assets' );
define( 'SEOPRESS_TEMPLATE_DIR', SEOPRESS_PLUGIN_DIR_PATH . 'templates' );
define( 'SEOPRESS_TEMPLATE_SITEMAP_DIR', SEOPRESS_TEMPLATE_DIR . '/sitemap' );
define( 'SEOPRESS_TEMPLATE_JSON_SCHEMAS', SEOPRESS_TEMPLATE_DIR . '/json-schemas' );
define( 'SEOPRESS_PATH_PUBLIC', SEOPRESS_PLUGIN_DIR_PATH . 'public' );
define( 'SEOPRESS_URL_PUBLIC', SEOPRESS_PLUGIN_DIR_URL . 'public' );
define( 'SEOPRESS_URL_ASSETS', SEOPRESS_PLUGIN_DIR_URL . 'assets' );

/**
 * Declare WooCommerce feature compatibility.
 *
 * SEOPress reads product data but never writes an order and never renders
 * anything inside the cart or the checkout, so both features are supported.
 * WooCommerce assumes the opposite until told otherwise, and lists every
 * plugin that stays silent as incompatible on its own settings screen, which
 * is what pushes a store owner to keep HPOS turned off.
 *
 * `before_woocommerce_init` is the only hook where this can be declared: it
 * fires before WooCommerce decides whether the features can be enabled.
 */
add_action(
	'before_woocommerce_init',
	function () {
		if ( ! class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			return;
		}

		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
	}
);

/**
 * Kernel
 */
use SEOPress\Core\Kernel;
require_once SEOPRESS_PLUGIN_DIR_PATH . 'seopress-autoload.php';

if ( file_exists( SEOPRESS_PLUGIN_DIR_PATH . 'vendor/autoload.php' ) ) {
	require_once SEOPRESS_PLUGIN_DIR_PATH . 'seopress-functions.php';
}

// Initialize the kernel if the vendor autoload exists.
if ( file_exists( SEOPRESS_PLUGIN_DIR_PATH . 'vendor/autoload.php' ) ) {
	Kernel::execute(
		array(
			'file'      => __FILE__,
			'slug'      => 'wp-seopress',
			'main_file' => 'seopress',
			'root'      => __DIR__,
		)
	);
} else {
	// During a plugin update the directory is replaced in stages: seopress.php can be
	// present while vendor/ (and seopress-functions.php) is not yet extracted. In that
	// window the runtime functions are undefined, so we must not register any runtime
	// hook (e.g. plugins_loaded -> options.php -> seopress_get_toggle_option()).
	// Activation/deactivation hooks above are intentionally kept registered.
	return;
}

/**
 * Activation hook
 *
 * @return void
 */
function seopress_activation() {
	add_option( 'seopress_activated', 'yes' );

	// Register sitemap rewrite rules.
	$sitemap_options = get_option( 'seopress_xml_sitemap_option_name' );
	$toggle_options  = get_option( 'seopress_toggle' );

	\SEOPress\Actions\Sitemap\Router::registerRewriteRules( $sitemap_options, $toggle_options );

	flush_rewrite_rules( false );

	do_action( 'seopress_activation' );
}
register_activation_hook( __FILE__, 'seopress_activation' );

/**
 * Deactivation hook
 *
 * @return void
 */
function seopress_deactivation() {
	deactivate_plugins( array( 'wp-seopress-pro/seopress-pro.php' ) );
	delete_option( 'seopress_activated' );
	flush_rewrite_rules( false );
	do_action( 'seopress_deactivation' );
}
register_deactivation_hook( __FILE__, 'seopress_deactivation' );

/**
 * Redirect User After Plugin Activation
 *
 * @return void
 */
function seopress_redirect_after_activation() {
	// Do not redirect if WP is doing AJAX requests OR multisite page OR incorrect user permissions.
	if ( wp_doing_ajax() || is_network_admin() || ! current_user_can( 'manage_options' ) ) {
		return;
	}

	// Only act right after our own activation.
	if ( 'yes' !== get_option( 'seopress_activated' ) ) {
		return;
	}

	// Consume the activation flag so this runs at most once.
	delete_option( 'seopress_activated' );

	// Never hijack a bulk activation: the user enabled several plugins at once
	// (e.g. SEOPress + SEOPress PRO) and must stay on the plugins screen to
	// manage the others rather than being whisked off to the wizard.
	if ( isset( $_GET['activate-multi'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return;
	}

	// If the wizard has already been completed, do not redirect the user.
	$seopress_notices = get_option( 'seopress_notices', array() );

	if ( empty( $seopress_notices ) || ! isset( $seopress_notices['notice-wizard'] ) ) {
		wp_safe_redirect( esc_url_raw( admin_url( 'admin.php?page=seopress-setup' ) ) );
		exit();
	}
}
add_action( 'admin_init', 'seopress_redirect_after_activation' );

/**
 * Run one-shot data migrations when the stored DB version trails the code version.
 *
 * Hooked on admin_init so it runs once after the plugin is updated, on the first
 * subsequent admin request. Each migration block must be idempotent and gated on
 * version_compare( $stored, 'X.Y.Z', '<' ) so re-runs are no-ops.
 *
 * @return void
 */
function seopress_maybe_run_upgrades() {
	$stored = get_option( 'seopress_db_version', '0' );

	if ( version_compare( $stored, SEOPRESS_VERSION, '>=' ) ) {
		return;
	}

	// 9.8.2 — restore the legacy "Disable the universal SEO metabox" preference into
	// the new "Hide the SEO beacon on the frontend" toggle introduced in 9.8.1.
	// The old admin-side disable cannot be recreated (universal metabox is always-on
	// since 9.8.0), but the frontend beacon hide is the closest preserving mapping.
	if ( version_compare( $stored, '9.8.2', '<' ) ) {
		$advanced = get_option( 'seopress_advanced_option_name' );

		if ( is_array( $advanced ) ) {
			$changed = false;

			$legacy_disable = isset( $advanced['seopress_advanced_appearance_universal_metabox_disable'] )
				? $advanced['seopress_advanced_appearance_universal_metabox_disable']
				: null;

			$has_new_key = array_key_exists(
				'seopress_advanced_appearance_universal_metabox_disable_frontend',
				$advanced
			);

			if ( '1' === $legacy_disable && ! $has_new_key ) {
				$advanced['seopress_advanced_appearance_universal_metabox_disable_frontend'] = '1';
				$changed = true;
			}

			if ( array_key_exists( 'seopress_advanced_appearance_universal_metabox_disable', $advanced ) ) {
				unset( $advanced['seopress_advanced_appearance_universal_metabox_disable'] );
				$changed = true;
			}

			if ( $changed ) {
				update_option( 'seopress_advanced_option_name', $advanced, false );
			}
		}
	}

	// 10.5.0: complete the post type archive titles still holding the broken default.
	if ( version_compare( $stored, '10.5.0', '<' ) ) {
		seopress_upgrade_cpt_archive_title_default();

		// 10.5.0: redirections imported from SmartCrawl kept their leading slash and never matched.
		\SEOPress\Helpers\RedirectionOrigin::repair_leading_slash();
	}

	update_option( 'seopress_db_version', SEOPRESS_VERSION, false );
}
add_action( 'admin_init', 'seopress_maybe_run_upgrades' );

/**
 * Add the missing %%sitetitle%% to the post type archive titles saved with the broken default.
 *
 * Until 10.5.0 the default archive title was built by a sprintf() with three placeholders
 * for four arguments, and activation stored "%%cpt_plural%% %%current_pagination%% %%sep%%"
 * for every post type. Only a title still equal to that string is replaced: a title the
 * user edited is left as it is.
 *
 * @since 10.5.0
 *
 * @return void
 */
function seopress_upgrade_cpt_archive_title_default() {
	$titles = get_option( 'seopress_titles_option_name' );

	if ( ! is_array( $titles ) || empty( $titles['seopress_titles_archive_titles'] ) || ! is_array( $titles['seopress_titles_archive_titles'] ) ) {
		return;
	}

	$broken  = '%%cpt_plural%% %%current_pagination%% %%sep%%';
	$changed = false;

	foreach ( $titles['seopress_titles_archive_titles'] as $post_type => $settings ) {
		if ( is_array( $settings ) && isset( $settings['title'] ) && $broken === $settings['title'] ) {
			$titles['seopress_titles_archive_titles'][ $post_type ]['title'] = \SEOPress\Constants\MetasDefaultValues::getArchiveTitlePostType();
			$changed = true;
		}
	}

	if ( $changed ) {
		update_option( 'seopress_titles_option_name', $titles );
	}
}

/**
 * Loads the SEOPress admin + core + API
 *
 * @param string $hook Hook.
 * @return void
 */
function seopress_plugins_loaded( $hook ) { // phpcs:ignore
	global $pagenow, $typenow, $wp_version;

	$plugin_dir = plugin_dir_path( __FILE__ );

	// Load Docs.
	require_once $plugin_dir . 'inc/admin/docs/DocsLinks.php';

	if ( is_admin() || is_network_admin() ) {
		require_once $plugin_dir . 'inc/admin/admin.php';

		// Install the current locale's language pack on demand (activation / first SEOPress screen).
		require_once $plugin_dir . 'inc/functions/language-packs.php';

		// Load metaboxes only when editing posts or terms.
		if ( in_array( $pagenow, array( 'post-new.php', 'post.php' ), true ) && 'seopress_schemas' !== $typenow ) {
			require_once $plugin_dir . 'inc/admin/metaboxes/admin-metaboxes.php';
		} elseif ( in_array( $pagenow, array( 'term.php', 'edit-tags.php' ), true ) ) {
			require_once $plugin_dir . 'inc/admin/metaboxes/admin-term-metaboxes.php';
		}

		// Load admin header unless explicitly disabled.
		if ( ! defined( 'SEOPRESS_WL_ADMIN_HEADER' ) || SEOPRESS_WL_ADMIN_HEADER !== false ) {
			require_once $plugin_dir . 'inc/admin/admin-bar/admin-header.php';
		}

		// Settings loading spinner - must always be available regardless of white label.
		if ( ! function_exists( 'seopress_settings_skeleton' ) ) {
			function seopress_settings_skeleton() {
				?>
				<div style="display:flex;justify-content:center;align-items:center;min-height:200px;padding:40px"><span class="spinner is-active" style="float:none"></span></div>
				<?php
			}
		}

		// Admin notices anchor - same story: every settings template calls it, so
		// it has to exist even when the white-label header kept admin-header.php
		// from loading. See that file for what the marker is for.
		if ( ! function_exists( 'seopress_admin_notices_anchor' ) ) {
			function seopress_admin_notices_anchor() {
				echo '<hr class="wp-header-end seopress-notices-anchor">';
			}
		}

		// Load contextual ads.
		require_once $plugin_dir . 'inc/admin/promotions/contextual-ads.php';
	}

	// Load options, sanitization and admin bar.
	require_once $plugin_dir . 'inc/functions/user-consent-state.php';
	require_once $plugin_dir . 'inc/functions/options.php';
	require_once $plugin_dir . 'inc/admin/sanitize/Sanitize.php';
	require_once $plugin_dir . 'inc/admin/admin-bar/admin-bar.php';

	if ( version_compare( $wp_version, '5.0', '>=' ) ) {
		include_once $plugin_dir . 'inc/admin/page-builders/gutenberg/blocks.php';
	}

	if ( is_admin() ) {
		include_once $plugin_dir . 'inc/admin/page-builders/classic/classic-editor.php';
		include_once $plugin_dir . 'inc/admin/page-builders/gutenberg/link-rel.php';
	}
}
add_action( 'plugins_loaded', 'seopress_plugins_loaded', 999 );

/**
 * Loads the SEOPress i18n + dynamic variables
 *
 * @return void
 */
function seopress_init() {
	// i18n.
	load_plugin_textdomain( 'wp-seopress', false, dirname( plugin_basename( __FILE__ ) ) . '/languages/' );

	// Preload dynamic variables file.
	include_once plugin_dir_path( __FILE__ ) . 'inc/functions/variables/dynamic-variables.php';
}
add_action( 'init', 'seopress_init' );

/**
 * Render dynamic variables
 *
 * @param array   $variables Dynamic variables.
 * @param object  $post Post object.
 * @param boolean $is_oembed Is oembed.
 * @return array $variables
 */
function seopress_dyn_variables_init( $variables, $post = '', $is_oembed = false ) {
	if ( wp_doing_ajax() ) {
		return array();
	}

	// Ensure the dynamic variables function is loaded.
	// This handles cases where filters run before the init hook (e.g., early 404 pages from security plugins).
	if ( ! function_exists( 'seopress_get_dynamic_variables' ) ) {
		$dynamic_variables_file = plugin_dir_path( __FILE__ ) . 'inc/functions/variables/dynamic-variables.php';
		if ( file_exists( $dynamic_variables_file ) ) {
			include_once $dynamic_variables_file;
		}
	}

	// If the function still doesn't exist, return empty array to avoid fatal errors.
	if ( ! function_exists( 'seopress_get_dynamic_variables' ) ) {
		return array();
	}

	// The title, description and social tags printed in one wp_head run all
	// resolve the same variables for the same query: compute them once per run.
	// Anywhere else (REST previews, WP-CLI) the query or the options may change
	// between two calls, so each call computes its own.
	if ( doing_action( 'wp_head' ) ) {
		return SEOPress\Helpers\Metas\HeadDynamicVariables::get()( $variables, $post, $is_oembed );
	}

	return SEOPress\Helpers\CachedMemoizeFunctions::memoize( 'seopress_get_dynamic_variables' )( $variables, $post, $is_oembed );
}
add_filter( 'seopress_dyn_variables_fn', 'seopress_dyn_variables_init', 10, 3 );
add_action( 'wp_head', array( 'SEOPress\Helpers\Metas\HeadDynamicVariables', 'reset' ), PHP_INT_MIN );

/**
 * Loads the JS/CSS in admin
 *
 * @param string $hook Hook.
 * @return void
 */
function seopress_add_admin_options_scripts( $hook ) { // phpcs:ignore
	$prefix = defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ? '' : '.min';

	// Register the admin stylesheet. Depends on wp-components so that
	// --wp-admin-theme-color (and its rgb / darker variants) are available
	// wherever it loads, including PHP-rendered pages that don't load the
	// React shell (wizard, term metaboxes).
	wp_register_style( 'seopress-admin', plugins_url( 'assets/css/seopress' . $prefix . '.css', __FILE__ ), array( 'wp-components' ), SEOPRESS_VERSION );

	// Scope the admin stylesheet to the screens that actually use it instead of
	// loading it on every wp-admin page: SEOPress's own pages (free + Pro all
	// carry "seopress" in their page slug), the SEO metabox / primary category /
	// keyword inputs on the post & term editors, the SEO columns, quick-edit and
	// bulk-action notices on the post/term list tables, and the WP Dashboard
	// (the Pro Google Analytics / Matomo widgets reuse this file's
	// .seopress-summary-item-data and .wrap-chart-stat rules). It is not needed
	// on unrelated screens (Plugins, Users, Settings, other plugins' pages…).
	$current_page     = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$is_seopress_page = '' !== $current_page && false !== strpos( $current_page, 'seopress' );
	$css_hooks        = array( 'index.php', 'post.php', 'post-new.php', 'edit.php', 'edit-tags.php', 'term.php' );

	/**
	 * Filter whether the SEOPress admin stylesheet should load on the current screen.
	 * Lets add-ons force-load it on extra screens they render SEOPress markup on.
	 *
	 * @param bool   $needs_style  Whether to enqueue the stylesheet.
	 * @param string $hook         Current admin page hook suffix.
	 * @param string $current_page The `page` query var, if any.
	 */
	$needs_admin_style = (bool) apply_filters(
		'seopress_enqueue_admin_style',
		$is_seopress_page || in_array( $hook, $css_hooks, true ),
		$hook,
		$current_page
	);

	if ( $needs_admin_style ) {
		wp_enqueue_style( 'seopress-admin' );
	}

	// Early return if no page query var.
	if ( ! isset( $_GET['page'] ) ) {
		return;
	}

	// Preload scripts that are required for specific pages.
	$page    = sanitize_text_field( wp_unslash( $_GET['page'] ) );
	$scripts = array();

	// Network options page.
	if ( 'seopress-network-option' === $page ) {
		$scripts[] = 'seopress-network-tabs';
	}

	// The legacy assets/js/seopress-dashboard.js (jQuery) has been removed:
	// every behaviour it carried (notices dismissal, activity panel, the
	// SEO Tools tab navigation, the sitemap-URL copy button, feature/display
	// toggles) is now owned by the native React admin header / dashboard /
	// settings apps. No jQuery dashboard bundle is enqueued anymore.

	// Setup Wizard page.
	if ( 'seopress-setup' === $page ) {
		wp_enqueue_style( 'seopress-setup', plugins_url( 'assets/css/seopress-setup' . $prefix . '.css', __FILE__ ), array(), SEOPRESS_VERSION );
		wp_enqueue_script( 'seopress-migrate', plugins_url( 'assets/js/seopress-migrate' . $prefix . '.js', __FILE__ ), array( 'jquery' ), SEOPRESS_VERSION, true );
		wp_enqueue_media();
		wp_enqueue_script( 'seopress-media-uploader', plugins_url( 'assets/js/seopress-media-uploader' . $prefix . '.js', __FILE__ ), array( 'jquery' ), SEOPRESS_VERSION, true );
	}

	// Promotions CSS and JS on all SEOPress pages.
	if ( strpos( $page, 'seopress' ) !== false ) {
		wp_enqueue_style( 'seopress-promotions', plugins_url( 'assets/css/seopress-promotions.css', __FILE__ ), array(), SEOPRESS_VERSION );
		wp_enqueue_script( 'seopress-promotions', plugins_url( 'assets/js/seopress-promotions.js', __FILE__ ), array( 'jquery' ), SEOPRESS_VERSION, true );

		// Localize promotions script.
		wp_localize_script(
			'seopress-promotions',
			'seopressPromotions',
			array(
				'dismiss_nonce'  => wp_create_nonce( 'seopress_dismiss_promotion_nonce' ),
				'toggle_nonce'   => wp_create_nonce( 'seopress_toggle_promotions_nonce' ),
				'ajaxurl'        => admin_url( 'admin-ajax.php' ),
				'stats_endpoint' => \SEOPress\Constants\Promotions::getApiUrl() . '/stats',
			)
		);

		// Promo Modal (React component using wp-components).
		$modal_promotion = seopress_get_service( 'PromotionService' )->getPromotion( 'modal' );
		if ( $modal_promotion ) {
			wp_enqueue_script( 'wp-element' );
			wp_enqueue_script( 'wp-components' );
			wp_enqueue_style( 'wp-components' );
			wp_enqueue_script(
				'seopress-promo-modal',
				plugins_url( 'assets/js/seopress-promo-modal.js', __FILE__ ),
				array( 'wp-element', 'wp-components' ),
				SEOPRESS_VERSION,
				true
			);

			// Pass modal promotion data.
			wp_localize_script(
				'seopress-promo-modal',
				'seopressPromoModal',
				array(
					'promotion' => array(
						'id'               => $modal_promotion['id'] ?? '',
						'title'            => $modal_promotion['content']['title'] ?? '',
						'body'             => $modal_promotion['content']['body'] ?? '',
						'cta_text'         => $modal_promotion['content']['cta_text'] ?? '',
						'cta_url'          => $modal_promotion['content']['cta_url'] ?? '',
						'icon'             => $modal_promotion['content']['icon'] ?? 'megaphone',
						'styling'          => $modal_promotion['styling'] ?? array(),
						'dismissible'      => $modal_promotion['dismissible'] ?? true,
						'dismiss_duration' => $modal_promotion['dismiss_duration_days'] ?? 30,
					),
				)
			);
		}
	}

	// Load common migration scripts for multiple pages.
	if ( in_array( $page, array( 'seopress-option', 'seopress-import-export' ), true ) ) {
		$scripts[] = 'seopress-migrate';
	}

	// Load scripts conditionally.
	foreach ( $scripts as $script ) {
		wp_enqueue_script( $script, plugins_url( 'assets/js/' . $script . $prefix . '.js', __FILE__ ), array( 'jquery' ), SEOPRESS_VERSION, true );
	}

	// Notices dismissal + the "Display" panel are now native React
	// (NotificationsPanel / DisplayPanel) and persist through their own
	// payloads / REST routes, so the seopressAjaxHideNotices and
	// seopressAjaxDisplay localizes that fed the removed jQuery bundle are
	// gone.

	// Localize migration data once for all migration pages (the React wizard
	// passes its own nonces via SEOPRESS_WIZARD_DATA so it isn't listed here).
	if ( in_array( $page, array( 'seopress-option', 'seopress-import-export' ), true ) ) {
		$seopress_migrate = array(
			'seopress_aio_migrate'              => array(
				'seopress_nonce'         => wp_create_nonce( 'seopress_aio_migrate_nonce' ),
				'seopress_aio_migration' => admin_url( 'admin-ajax.php' ),
			),
			'seopress_yoast_migrate'            => array(
				'seopress_nonce'           => wp_create_nonce( 'seopress_yoast_migrate_nonce' ),
				'seopress_yoast_migration' => admin_url( 'admin-ajax.php' ),
			),
			'seopress_seo_framework_migrate'    => array(
				'seopress_nonce'                   => wp_create_nonce( 'seopress_seo_framework_migrate_nonce' ),
				'seopress_seo_framework_migration' => admin_url( 'admin-ajax.php' ),
			),
			'seopress_rk_migrate'               => array(
				'seopress_nonce'        => wp_create_nonce( 'seopress_rk_migrate_nonce' ),
				'seopress_rk_migration' => admin_url( 'admin-ajax.php' ),
			),
			'seopress_squirrly_migrate'         => array(
				'seopress_nonce'              => wp_create_nonce( 'seopress_squirrly_migrate_nonce' ),
				'seopress_squirrly_migration' => admin_url( 'admin-ajax.php' ),
			),
			'seopress_seo_ultimate_migrate'     => array(
				'seopress_nonce'                  => wp_create_nonce( 'seopress_seo_ultimate_migrate_nonce' ),
				'seopress_seo_ultimate_migration' => admin_url( 'admin-ajax.php' ),
			),
			'seopress_wp_meta_seo_migrate'      => array(
				'seopress_nonce'                 => wp_create_nonce( 'seopress_meta_seo_migrate_nonce' ),
				'seopress_wp_meta_seo_migration' => admin_url( 'admin-ajax.php' ),
			),
			'seopress_premium_seo_pack_migrate' => array(
				'seopress_nonce'                      => wp_create_nonce( 'seopress_premium_seo_pack_migrate_nonce' ),
				'seopress_premium_seo_pack_migration' => admin_url( 'admin-ajax.php' ),
			),
			'seopress_wpseo_migrate'            => array(
				'seopress_nonce'           => wp_create_nonce( 'seopress_wpseo_migrate_nonce' ),
				'seopress_wpseo_migration' => admin_url( 'admin-ajax.php' ),
			),
			'seopress_smart_crawl_migrate'      => array(
				'seopress_nonce'                 => wp_create_nonce( 'seopress_smart_crawl_migrate_nonce' ),
				'seopress_smart_crawl_migration' => admin_url( 'admin-ajax.php' ),
			),
			'seopress_slim_seo_migrate'         => array(
				'seopress_nonce'              => wp_create_nonce( 'seopress_slim_seo_migrate_nonce' ),
				'seopress_slim_seo_migration' => admin_url( 'admin-ajax.php' ),
			),
			'seopress_siteseo_migrate'          => array(
				'seopress_nonce'             => wp_create_nonce( 'seopress_siteseo_migrate_nonce' ),
				'seopress_siteseo_migration' => admin_url( 'admin-ajax.php' ),
			),
			'seopress_surerank_migrate'         => array(
				'seopress_nonce'              => wp_create_nonce( 'seopress_surerank_migrate_nonce' ),
				'seopress_surerank_migration' => admin_url( 'admin-ajax.php' ),
			),
			'seopress_metadata_csv'             => array(
				'seopress_nonce'           => wp_create_nonce( 'seopress_export_csv_metadata_nonce' ),
				'seopress_metadata_export' => admin_url( 'admin-ajax.php' ),
			),
			'i18n'                              => array(
				'migration' => __( 'Migration completed!', 'wp-seopress' ),
				'export'    => __( 'Export completed!', 'wp-seopress' ),
			),
		);
		wp_localize_script( 'seopress-migrate', 'seopressAjaxMigrate', $seopress_migrate );
	}

	// Media uploader for social page.
	if ( 'seopress-social' === $page ) {
		wp_enqueue_script( 'seopress-media-uploader', plugins_url( 'assets/js/seopress-media-uploader' . $prefix . '.js', __FILE__ ), array( 'jquery' ), SEOPRESS_VERSION, false );
		wp_enqueue_media();
	}

	// Instant Indexing page.
	if ( 'seopress-instant-indexing' === $page ) {
		// The Instant Indexing AJAX bridges (seopressAjaxInstantIndexingPost
		// / ...ApiKey) previously rode on the removed jQuery dashboard
		// bundle; the page is now driven by the native React settings app.
		$settings = wp_enqueue_code_editor( array( 'type' => 'application/json' ) );

		wp_add_inline_script(
			'code-editor',
			sprintf(
				'jQuery(function($) {
			function initializeEditor(elementId, settings) {
				var $textarea = $("#" + elementId);
				if ($textarea.length && !$textarea.data("codeMirrorInitialized")) {
					wp.codeEditor.initialize(elementId, settings);
					$textarea.data("codeMirrorInitialized", true);
				}
			}
			function initializeEditors() {
				initializeEditor("seopress_instant_indexing_google_api_key", %s);
			}
			$(document).ready(function() {
				initializeEditors();
				setTimeout(initializeEditors, 100);
			});
		});',
				wp_json_encode( $settings )
			)
		);
	}

	// CSV Importer.
	if ( 'seopress_csv_importer' === $_GET['page'] ) {
		wp_enqueue_style( 'seopress-setup', plugins_url( 'assets/css/seopress-setup' . $prefix . '.css', __FILE__ ), array( 'dashicons' ), SEOPRESS_VERSION );
	}
}
add_action( 'admin_enqueue_scripts', 'seopress_add_admin_options_scripts', 10, 1 );

/**
 * Render license renewal modal on SEOPress admin pages.
 *
 * @since 9.6.0
 *
 * @return void
 */
function seopress_render_admin_promotions_modal() {
	// Only on SEOPress pages.
	$page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';

	if ( empty( $page ) || strpos( $page, 'seopress' ) === false ) {
		return;
	}

	// Include and render license modal.
	require_once SEOPRESS_PLUGIN_DIR_PATH . 'inc/admin/promotions/license-modal.php';
	seopress_render_license_modal();
}
add_action( 'admin_footer', 'seopress_render_admin_promotions_modal' );

/**
 * Admin bar CSS.
 *
 * @return void
 */
function seopress_admin_bar_css() {
	// Only run when the admin bar is showing and the user is logged in.
	// The stylesheet is loaded in every case: when the SEO menu is removed, the
	// admin bar can still display the standalone noindex warning, which needs it.
	if ( is_user_logged_in() && is_admin_bar_showing() ) {
		$prefix = defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ? '' : '.min';
		wp_enqueue_style( 'seopress-admin-bar', plugins_url( 'assets/css/seopress-admin-bar' . $prefix . '.css', __FILE__ ), array(), SEOPRESS_VERSION );
	}
}
add_action( 'init', 'seopress_admin_bar_css', 12 );

/**
 * Quick Edit - Enqueue Scripts for All Post Types.
 *
 * @return void
 */
function seopress_add_admin_options_scripts_quick_edit() {
	$screen = get_current_screen();
	if ( 'edit' !== $screen->base ) {
		return;
	}

	if ( is_plugin_active( 'admin-columns-pro/admin-columns-pro.php' ) ) {
		return;
	}

	$prefix     = defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ? '' : '.min';
	$script_url = plugins_url( 'assets/js/seopress-quick-edit' . $prefix . '.js', __FILE__ );

	wp_enqueue_script( 'seopress-quick-edit', $script_url, array( 'jquery', 'inline-edit-post' ), SEOPRESS_VERSION, true );
}
add_action( 'admin_print_scripts-edit.php', 'seopress_add_admin_options_scripts_quick_edit' );

/**
 * Add custom body classes for specific SEOPress admin pages.
 *
 * @param string $classes Existing body classes.
 * @return string Updated body classes.
 */
function seopress_admin_body_class( $classes ) {
	if ( empty( $_GET['page'] ) ) {
		return $classes;
	}

	// List of pages to apply classes.
	$seopress_pages = array(
		'seopress_csv_importer',
		'seopress-option',
		'seopress-network-option',
		'seopress-titles',
		'seopress-xml-sitemap',
		'seopress-social',
		'seopress-google-analytics',
		'seopress-advanced',
		'seopress-import-export',
		'seopress-pro-page',
		'seopress-instant-indexing',
		'seopress-bot-batch',
		'seopress-license',
	);

	$current_page = sanitize_text_field( wp_unslash( $_GET['page'] ) );

	// Check if current page is in the defined pages.
	if ( in_array( $current_page, $seopress_pages, true ) ) {
		$classes .= ' seopress-styles';

		// Site Audit (PRO) takes the page styles but, unlike the settings
		// screens, reserves no room above its content for a fixed admin
		// header: the header stays in the flow there (header.css).
		if ( 'seopress-bot-batch' === $current_page ) {
			$classes .= ' seopress-admin-header-in-flow';
		}

		// Additional class for specific pages.
		if ( 'seopress-option' === $current_page ) {
			$classes .= ' seopress-dashboard';
		} elseif ( 'seopress_csv_importer' === $current_page ) {
			$classes .= ' seopress-setup';
		}
	}

	// Add white-label class if applicable.
	if ( defined( 'SEOPRESS_WL_ADMIN_HEADER' ) && SEOPRESS_WL_ADMIN_HEADER === false ) {
		$classes .= ' seopress-white-label-noheader';
	}

	if ( '1' === seopress_get_toggle_option( 'white-label' ) ) {
		$classes .= ' seopress-white-label';
	}

	// Add simple view class if applicable.
	if ( ! empty( get_option( 'seopress_dashboard' ) ) ) {
		if ( 'simple' === get_option( 'seopress_dashboard' )['view'] ) {
			$classes .= ' seopress-simple-view';
		}
	}

	return $classes;
}
add_filter( 'admin_body_class', 'seopress_admin_body_class', 100 );

/**
 * Plugin action links.
 *
 * @param array  $links Plugin action links.
 * @param string $file Plugin file.
 * @return array $links Plugin action links.
 */
function seopress_plugin_action_links( $links, $file ) {
	static $this_plugin;
	if ( ! $this_plugin ) {
		$this_plugin = plugin_basename( __FILE__ );
	}

	if ( $file === $this_plugin ) {
		// A callback hooked earlier can return null or a string for our row
		// (seen with Jetpack Sync). array_unshift() would throw on PHP 8.
		if ( ! is_array( $links ) ) {
			$links = array();
		}

		// Define action links.
		$settings_link = '<a href="' . admin_url( 'admin.php?page=seopress-option' ) . '">' . __( 'Settings', 'wp-seopress' ) . '</a>';
		$wizard_link   = '<a href="' . admin_url( 'admin.php?page=seopress-setup' ) . '">' . __( 'Configuration Wizard', 'wp-seopress' ) . '</a>';
		$website_link  = '<a href="https://www.seopress.org/support/" target="_blank">' . __( 'Docs', 'wp-seopress' ) . '</a>';

		// Add "GO PRO!" link for non-PRO users.
		if ( ! is_plugin_active( 'wp-seopress-pro/seopress-pro.php' ) ) {
			$pro_link = '<a href="https://www.seopress.org/seopress-pro/" style="color:red;font-weight:bold" target="_blank">' . __( 'GO PRO!', 'wp-seopress' ) . '</a>';
			array_unshift( $links, $pro_link );
		}

		// Remove "Deactivate" link if PRO plugins are active.
		$is_pro_active = is_plugin_active( 'wp-seopress-pro/seopress-pro.php' );
		if ( $is_pro_active && isset( $links['deactivate'] ) ) {
			unset( $links['deactivate'] );
		}

		// Determine white-label behavior.
		$use_white_label_links = function_exists( 'seopress_pro_get_service' ) &&
			'1' === seopress_get_service( 'ToggleOption' )->getToggleWhiteLabel() &&
			method_exists( seopress_pro_get_service( 'OptionPro' ), 'getWhiteLabelHelpLinks' ) &&
			'1' === seopress_pro_get_service( 'OptionPro' )->getWhiteLabelHelpLinks();

		// Add appropriate links.
		if ( $use_white_label_links ) {
			array_unshift( $links, $settings_link, $wizard_link );
		} else {
			array_unshift( $links, $settings_link, $wizard_link, $website_link );
		}
	}

	return $links;
}
add_filter( 'plugin_action_links', 'seopress_plugin_action_links', 10, 2 );
