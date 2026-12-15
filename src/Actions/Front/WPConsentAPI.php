<?php
/**
 * The cookie banner as a WP Consent API provider.
 *
 * @package SEOPress
 */

namespace SEOPress\Actions\Front;

defined( 'ABSPATH' ) || exit;

use SEOPress\Core\Hooks\ExecuteHooks;

/**
 * Declare the cookie banner to the WP Consent API.
 *
 * Plugins supporting that API, WooCommerce order attribution among them, track
 * every visitor until a consent plugin sets a consent type. The visitor's
 * answer itself is relayed in the browser by assets/js/seopress-cookies-ajax.js,
 * since a cached page cannot carry it.
 *
 * Not limited to the front end: plugins can also ask wp_has_consent() during
 * an admin-ajax request.
 *
 * @since 10.5.0
 */
class WPConsentAPI implements ExecuteHooks {
	/**
	 * Register the hooks, only when the WP Consent API is active.
	 *
	 * @return void
	 */
	public function hooks() {
		if ( ! class_exists( 'WP_CONSENT_API' ) ) {
			return;
		}

		add_filter( 'wp_get_consent_type', array( $this, 'consent_type' ) );
		add_filter( 'wp_consent_api_registered_' . plugin_basename( SEOPRESS_PLUGIN_DIR_PATH . 'seopress.php' ), '__return_true' );
		// Right after seopress_google_analytics_cookies_js() enqueues the banner script.
		add_action( 'wp_enqueue_scripts', array( $this, 'localize_categories' ), 21 );
	}

	/**
	 * The consent type, while the banner asks this visitor for consent.
	 *
	 * Opt-in in the auto-accept mode too: that mode prints the SEOPress trackers
	 * before the answer, but keeps all four Consent Mode signals denied until
	 * then. Opt-out would allow `marketing` before the answer, and WooCommerce
	 * would set its order attribution cookies.
	 *
	 * @param string $type The consent type set so far.
	 *
	 * @return string
	 */
	public function consent_type( $type ) {
		if ( ! function_exists( 'seopress_user_consent_banner_is_active' ) || ! seopress_user_consent_banner_is_active() ) {
			return $type;
		}

		return 'optin';
	}

	/**
	 * Give the banner script the categories it relays to the WP Consent API.
	 *
	 * @return void
	 */
	public function localize_categories() {
		if ( ! wp_script_is( 'seopress-cookies-ajax', 'registered' ) ) {
			return;
		}

		wp_localize_script( 'seopress-cookies-ajax', 'seopressWpConsentCategories', seopress_user_consent_wp_consent_categories() );
	}
}
