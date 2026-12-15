<?php // phpcs:ignore

namespace SEOPress\Actions\Api\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use SEOPress\Core\Hooks\ExecuteHooksRestApi;

/**
 * Tools Settings REST API endpoints.
 */
class ToolsSettings implements ExecuteHooksRestApi {
	/**
	 * The ToolsSettings hooks.
	 *
	 * @since 5.0.0
	 */
	public function hooks() {
		add_action( 'rest_api_init', array( $this, 'register' ) );
	}

	/**
	 * Permission check.
	 *
	 * @param \WP_REST_Request $request The request.
	 *
	 * @return boolean
	 */
	public function permissionCheck( \WP_REST_Request $request ) {
		return current_user_can( seopress_capability( 'manage_options', 'tools' ) );
	}

	/**
	 * Permission check for "Reset all settings".
	 *
	 * The reset deletes the settings of every area, the license and the role
	 * map, so a role delegated the tools page cannot run it: like the legacy
	 * form, it needs manage_options.
	 *
	 * @param \WP_REST_Request $request The request.
	 *
	 * @return boolean
	 */
	public function resetPermissionCheck( \WP_REST_Request $request ) {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Register REST routes.
	 *
	 * @return void
	 */
	public function register() {
		// Export settings.
		register_rest_route(
			'seopress/v1',
			'/tools/export',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'processExport' ),
				'permission_callback' => array( $this, 'permissionCheck' ),
			)
		);

		// Import settings.
		register_rest_route(
			'seopress/v1',
			'/tools/import',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'processImport' ),
				'permission_callback' => array( $this, 'permissionCheck' ),
			)
		);

		// Clean content scans.
		register_rest_route(
			'seopress/v1',
			'/tools/clean-content-scans',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'processCleanContentScans' ),
				'permission_callback' => array( $this, 'permissionCheck' ),
			)
		);

		// Reset notices.
		register_rest_route(
			'seopress/v1',
			'/tools/reset-notices',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'processResetNotices' ),
				'permission_callback' => array( $this, 'permissionCheck' ),
			)
		);

		// Reset all settings.
		register_rest_route(
			'seopress/v1',
			'/tools/reset-settings',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'processResetSettings' ),
				'permission_callback' => array( $this, 'resetPermissionCheck' ),
			)
		);
	}

	/**
	 * Export all settings.
	 *
	 * @param \WP_REST_Request $request The request.
	 *
	 * @return \WP_REST_Response
	 */
	public function processExport( \WP_REST_Request $request ) {
		$exclude = $request->get_param( 'exclude' );

		if ( is_string( $exclude ) ) {
			$exclude = array_filter( array_map( 'sanitize_key', explode( ',', $exclude ) ) );
		} elseif ( is_array( $exclude ) ) {
			$exclude = array_filter( array_map( 'sanitize_key', $exclude ) );
		} else {
			$exclude = array();
		}

		// The tools area can be delegated to roles that never see the license
		// or other areas' credentials: only administrators export them.
		if ( ! current_user_can( 'manage_options' ) ) {
			$exclude = array_values( array_unique( array_merge( $exclude, array( 'license', 'api_keys' ) ) ) );
		}

		$data = seopress_get_service( 'ExportSettings' )->handle( $exclude );

		return new \WP_REST_Response( $data, 200 );
	}

	/**
	 * Import settings from JSON data.
	 *
	 * @param \WP_REST_Request $request The request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function processImport( \WP_REST_Request $request ) {
		$data = $request->get_json_params();

		if ( empty( $data ) || ! is_array( $data ) ) {
			return new \WP_Error(
				'invalid_data',
				__( 'Invalid data provided. Please upload a valid SEOPress settings file.', 'wp-seopress' ),
				array( 'status' => 400 )
			);
		}

		$service  = seopress_get_service( 'ImportSettings' );
		$skipped  = $service->handle( $data );
		$imported = $service->get_imported();

		if ( empty( $skipped ) ) {
			$message = __( 'Settings imported successfully.', 'wp-seopress' );
		} elseif ( empty( $imported ) ) {
			$message = __( 'Nothing was imported: your role is not allowed to change the settings in this file.', 'wp-seopress' );
		} else {
			$message = __( 'Settings imported. Some settings were skipped because your role is not allowed to change them.', 'wp-seopress' );
		}

		return new \WP_REST_Response(
			array(
				'success'  => true,
				'message'  => $message,
				'skipped'  => $skipped,
				'imported' => $imported,
			),
			200
		);
	}

	/**
	 * Clean content scans.
	 *
	 * @param \WP_REST_Request $request The request.
	 *
	 * @return \WP_REST_Response
	 */
	public function processCleanContentScans( \WP_REST_Request $request ) {
		if ( ! $this->permissionCheck( $request ) ) {
			return new \WP_Error( 'rest_forbidden', __( 'You are not allowed to delete content scans.', 'wp-seopress' ), array( 'status' => 403 ) );
		}

		global $wpdb;

		// Delete cache option.
		delete_option( 'seopress_content_analysis_api_in_progress' );

		// Use the metadata API so warm and persistent caches lose the deleted values.
		foreach ( array( '_seopress_analysis_data', '_seopress_content_analysis_api', '_seopress_analysis_data_oxygen', '_seopress_content_analysis_api_in_progress' ) as $meta_key ) {
			delete_post_meta_by_key( $meta_key );
		}

		// Clean custom table if it exists.
		if ( $wpdb->get_var( "SHOW TABLES LIKE '{$wpdb->prefix}seopress_content_analysis'" ) === $wpdb->prefix . 'seopress_content_analysis' ) {
			$wpdb->query( "DELETE FROM `{$wpdb->prefix}seopress_content_analysis`" );
		}

		return new \WP_REST_Response(
			array(
				'success' => true,
				'message' => __( 'Content scans have been successfully deleted.', 'wp-seopress' ),
			),
			200
		);
	}

	/**
	 * Reset notices.
	 *
	 * @param \WP_REST_Request $request The request.
	 *
	 * @return \WP_REST_Response
	 */
	public function processResetNotices( \WP_REST_Request $request ) {
		global $wpdb;

		$wpdb->query( "DELETE FROM $wpdb->options WHERE option_name LIKE 'seopress_notices' " );

		return new \WP_REST_Response(
			array(
				'success' => true,
				'message' => __( 'Notices have been successfully reset.', 'wp-seopress' ),
			),
			200
		);
	}

	/**
	 * Reset all settings.
	 *
	 * @param \WP_REST_Request $request The request.
	 *
	 * @return \WP_REST_Response
	 */
	public function processResetSettings( \WP_REST_Request $request ) {
		seopress_get_service( 'ResetSettings' )->handle();

		return new \WP_REST_Response(
			array(
				'success' => true,
				'message' => __( 'All settings have been successfully reset.', 'wp-seopress' ),
			),
			200
		);
	}
}
