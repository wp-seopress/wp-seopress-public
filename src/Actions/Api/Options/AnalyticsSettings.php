<?php // phpcs:ignore

namespace SEOPress\Actions\Api\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use SEOPress\Core\Hooks\ExecuteHooksRestApi;

/**
 * Analytics Settings
 */
class AnalyticsSettings implements ExecuteHooksRestApi {

	/**
	 * The Analytics Settings hooks.
	 *
	 * @since 5.5
	 *
	 * @return void
	 */
	public function hooks() {
		add_action( 'rest_api_init', array( $this, 'register' ) );
	}

	/**
	 * The Analytics Settings permission check.
	 *
	 * @param \WP_REST_Request $request The request.
	 *
	 * @since 5.5
	 *
	 * @return boolean
	 */
	public function permissionCheck( \WP_REST_Request $request ) {
		return current_user_can( seopress_capability( 'manage_options', 'analytics' ) );
	}

	/**
	 * The Analytics Settings register.
	 *
	 * @since 5.5
	 *
	 * @return void
	 */
	public function register() {
		register_rest_route(
			'seopress/v1',
			'/options/analytics-settings',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'processGet' ),
				'permission_callback' => array( $this, 'permissionCheck' ),
			)
		);

		register_rest_route(
			'seopress/v1',
			'/options/analytics-settings',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'processPost' ),
				'permission_callback' => array( $this, 'permissionCheck' ),
			)
		);
	}

	/**
	 * The Analytics Settings process post.
	 *
	 * @param \WP_REST_Request $request The request.
	 *
	 * @since 5.5
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function processPost( \WP_REST_Request $request ) {
		$new_options = $request->get_json_params();

		// An empty object is a valid payload: it is what a settings screen sends
		// when nothing has ever been saved for it and no field was touched.
		// Rejecting it told the user their data was invalid for pressing Save on
		// an untouched page. Only a body that is not an array is invalid.
		if ( ! is_array( $new_options ) ) {
			return new \WP_Error(
				'invalid_data',
				__( 'Invalid data provided.', 'wp-seopress' ),
				array( 'status' => 400 )
			);
		}

		if ( array_key_exists( 'seopress_google_analytics_linker_domains', $new_options ) ) {
			$domains = \SEOPress\Services\Options\GoogleAnalyticsOption::parse_linker_domains( $new_options['seopress_google_analytics_linker_domains'] );
			if ( is_wp_error( $domains ) ) {
				$domains->add_data( array( 'status' => 400 ) );
				return $domains;
			}
			$new_options['seopress_google_analytics_linker_domains'] = implode( ', ', $domains );
		}
		if ( isset( $new_options['seopress_google_analytics_linker_accept_incoming'] ) && ! in_array( $new_options['seopress_google_analytics_linker_accept_incoming'], array( '', '1', '0' ), true ) ) {
			return new \WP_Error( 'invalid_linker_incoming', __( 'Choose a valid incoming linker setting.', 'wp-seopress' ), array( 'status' => 400 ) );
		}

		// Sanitize using the same function as PHP form saves.
		$sanitized_options = seopress_sanitize_options_fields( $new_options, 'seopress_google_analytics_option_name' );

		update_option( 'seopress_google_analytics_option_name', $sanitized_options );

		do_action( 'seopress_analytics_settings_updated', $sanitized_options );

		$response = array(
			'success' => true,
			'message' => __( 'Settings saved successfully.', 'wp-seopress' ),
			'data'    => $sanitized_options,
		);

		// The custom tracking script fields keep their raw markup, so the
		// sanitizer stores them only for users with the `unfiltered_html`
		// capability. On multisite with DISALLOW_UNFILTERED_HTML that capability
		// is removed from everyone, super admins included, and the submitted
		// scripts are dropped. Surface that instead of reporting a plain success,
		// so the save is not silently misleading.
		$warnings = array_filter(
			array(
				$this->trackingScriptsWarning( $new_options, $sanitized_options ),
				$this->cookieBarCssWarning( $new_options, $sanitized_options ),
			)
		);
		if ( ! empty( $warnings ) ) {
			$response['warning'] = implode( ' ', $warnings );
		}

		// The cookie bar colours and width are stored as validated, which can
		// differ from what was typed ("500px" is kept as "500", an invalid colour
		// as ""). List those keys so the screen shows what was stored.
		$adjusted = $this->cookieBarCssAdjusted( $new_options, $sanitized_options );
		if ( ! empty( $adjusted ) ) {
			$response['adjusted'] = $adjusted;
		}

		return new \WP_REST_Response( $response, 200 );
	}

	/**
	 * The cookie bar settings written into its inline stylesheet.
	 *
	 * @return string[]
	 */
	protected function cookieBarCssKeys() {
		return array(
			'seopress_google_analytics_cb_backdrop_bg',
			'seopress_google_analytics_cb_bg',
			'seopress_google_analytics_cb_txt_col',
			'seopress_google_analytics_cb_lk_col',
			'seopress_google_analytics_cb_btn_bg',
			'seopress_google_analytics_cb_btn_col',
			'seopress_google_analytics_cb_btn_bg_hov',
			'seopress_google_analytics_cb_btn_col_hov',
			'seopress_google_analytics_cb_btn_sec_bg',
			'seopress_google_analytics_cb_btn_sec_col',
			'seopress_google_analytics_cb_btn_sec_bg_hov',
			'seopress_google_analytics_cb_btn_sec_col_hov',
			'seopress_google_analytics_cb_width',
		);
	}

	/**
	 * The cookie bar CSS settings stored differently from what was sent.
	 *
	 * @param array $submitted The values sent by the client.
	 * @param array $saved     The values actually persisted after sanitization.
	 *
	 * @since 10.5.0
	 *
	 * @return string[] Setting keys.
	 */
	protected function cookieBarCssAdjusted( $submitted, $saved ) {
		$adjusted = array();

		foreach ( $this->cookieBarCssKeys() as $key ) {
			if ( ! isset( $submitted[ $key ] ) || ! is_scalar( $submitted[ $key ] ) ) {
				continue;
			}

			$stored = isset( $saved[ $key ] ) ? (string) $saved[ $key ] : '';

			if ( (string) $submitted[ $key ] !== $stored ) {
				$adjusted[] = $key;
			}
		}

		return $adjusted;
	}

	/**
	 * Build a warning when a cookie bar colour or width was refused.
	 *
	 * @param array $submitted The values sent by the client.
	 * @param array $saved     The values actually persisted after sanitization.
	 *
	 * @since 10.5.0
	 *
	 * @return string The warning message, or an empty string when nothing was refused.
	 */
	protected function cookieBarCssWarning( $submitted, $saved ) {
		foreach ( $this->cookieBarCssAdjusted( $submitted, $saved ) as $key ) {
			$stored = isset( $saved[ $key ] ) ? (string) $saved[ $key ] : '';

			if ( '' === $stored && '' !== trim( (string) $submitted[ $key ] ) ) {
				return __( 'Some cookie bar colors or the width were not saved because they are not valid CSS values, so their defaults apply. Use a hex value, a color function such as rgb() or hsl(), var(--name) or a color keyword, and a width in px or %.', 'wp-seopress' );
			}
		}

		return '';
	}

	/**
	 * Build a warning when submitted custom tracking scripts were not stored
	 * because the current user lacks the `unfiltered_html` capability.
	 *
	 * @param array $submitted The values sent by the client.
	 * @param array $saved     The values actually persisted after sanitization.
	 *
	 * @since 10.1.0
	 *
	 * @return string The warning message, or an empty string when nothing was dropped.
	 */
	protected function trackingScriptsWarning( $submitted, $saved ) {
		if ( current_user_can( 'unfiltered_html' ) ) {
			return '';
		}

		$fields = array(
			'seopress_google_analytics_other_tracking',
			'seopress_google_analytics_other_tracking_body',
			'seopress_google_analytics_other_tracking_footer',
		);

		foreach ( $fields as $field ) {
			$sent   = isset( $submitted[ $field ] ) ? (string) $submitted[ $field ] : '';
			$stored = isset( $saved[ $field ] ) ? (string) $saved[ $field ] : '';

			if ( '' !== trim( $sent ) && $sent !== $stored ) {
				return __( 'Your custom tracking scripts could not be saved: this installation does not allow unfiltered HTML (the "unfiltered_html" capability is disabled, typically by DISALLOW_UNFILTERED_HTML on multisite). Every other setting on this page was saved.', 'wp-seopress' );
			}
		}

		return '';
	}

	/**
	 * The Analytics Settings process get.
	 *
	 * @param \WP_REST_Request $request The request.
	 *
	 * @since 5.5
	 */
	public function processGet( \WP_REST_Request $request ) {
		$options = get_option( 'seopress_google_analytics_option_name' );

		if ( empty( $options ) ) {
			return new \WP_REST_Response( array() );
		}

		$data = array();

		foreach ( $options as $key => $value ) {
			$data[ $key ] = $value;
		}

		return new \WP_REST_Response( $data );
	}
}
