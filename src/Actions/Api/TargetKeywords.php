<?php // phpcs:ignore

namespace SEOPress\Actions\Api;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use SEOPress\Core\Hooks\ExecuteHooksRestApi;

/**
 * Target Keywords
 */
class TargetKeywords implements ExecuteHooksRestApi {

	/**
	 * The Target Keywords hooks.
	 *
	 * @since 5.0.0
	 */
	public function hooks() {
		add_action( 'rest_api_init', array( $this, 'register' ) );
	}

	/**
	 * The Target Keywords register.
	 *
	 * @since 5.0.0
	 *
	 * @return void
	 */
	public function register() {
		register_rest_route(
			'seopress/v1',
			'/posts/(?P<id>\d+)/target-keywords',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'processGet' ),
				'args'                => array(
					'id' => array(
						'validate_callback' => function ( $param, $request, $key ) { // phpcs:ignore
							return is_numeric( $param );
						},
					),
				),
				'permission_callback' => function ( $request ) {
					return seopress_metabox_can_read_post( (int) $request['id'], array( 'GLOBAL', 'CONTENT_ANALYSIS' ) );
				},
			)
		);

		register_rest_route(
			'seopress/v1',
			'/posts/(?P<id>\d+)/target-keywords',
			array(
				'methods'             => 'PUT',
				'callback'            => array( $this, 'processPut' ),
				'args'                => array(
					'id' => array(
						'validate_callback' => function ( $param, $request, $key ) { // phpcs:ignore
							return is_numeric( $param );
						},
					),
				),
				'permission_callback' => function ( $request ) {
					if ( seopress_metabox_role_is_blocked( 'CONTENT_ANALYSIS' ) ) {
						return false;
					}
					$post_id = $request['id'];
					return current_user_can( 'edit_post', $post_id );
				},
			)
		);
	}

	/**
	 * The Target Keywords process get.
	 *
	 * @param \WP_REST_Request $request The request.
	 *
	 * @since 5.0.0
	 */
	public function processGet( \WP_REST_Request $request ) {
		$id = $request->get_param( 'id' );
		// Preserve the user-entered casing — lower-casing here used to
		// erase capitalization in the FormTokenField on every reload and
		// caused Gutenberg to flag the post dirty after a sync because
		// the REST-exposed post meta still held the original case.
		$target_keywords = array_values(
			array_filter(
				array_map( 'trim', explode( ',', (string) get_post_meta( $id, '_seopress_analysis_target_kw', true ) ) ),
				static function ( $token ) {
					return '' !== $token;
				}
			)
		);

		$data = seopress_get_service( 'CountTargetKeywordsUse' )->getCountByKeywords( $target_keywords, $id );

		return new \WP_REST_Response(
			array(
				'value' => $target_keywords,
				'usage' => $data,
			)
		);
	}

	/**
	 * The Target Keywords process put.
	 *
	 * @param \WP_REST_Request $request The request.
	 *
	 * @since 5.0.0
	 */
	public function processPut( \WP_REST_Request $request ) {
		$id     = $request->get_param( 'id' );
		$params = $request->get_params();
		if ( ! isset( $params['_seopress_analysis_target_kw'] ) ) {
			return new \WP_REST_Response(
				array(
					'code'         => 'error',
					'code_message' => 'missed_parameters',
				),
				403
			);
		}

		try {
			$target_keywords = implode( ',', array_map( 'trim', explode( ',', $params['_seopress_analysis_target_kw'] ) ) );
			update_post_meta( $id, '_seopress_analysis_target_kw', sanitize_text_field( $target_keywords ) );

			return new \WP_REST_Response(
				array(
					'code' => 'success',
				)
			);
		} catch ( \Exception $e ) {
			return new \WP_REST_Response(
				array(
					'code'         => 'error',
					'code_message' => 'execution_failed',
				),
				403
			);
		}
	}
}
