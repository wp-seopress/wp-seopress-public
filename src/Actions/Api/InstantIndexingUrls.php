<?php // phpcs:ignore

namespace SEOPress\Actions\Api;

defined( 'ABSPATH' ) || exit;

use SEOPress\Core\Hooks\ExecuteHooks;
use SEOPress\Helpers\PagesAdmin;
use SEOPress\Services\InstantIndexing\IndexingUrls;

/**
 * Fill the manual Instant Indexing batch from a post type or a taxonomy.
 *
 * @since 10.5.0
 */
class InstantIndexingUrls implements ExecuteHooks {

	/**
	 * Most rows read from a source in one request. The batch holds 100, the
	 * extra ones make up for URLs it may already list.
	 *
	 * @var int
	 */
	const MAX_QUERY = 500;

	/**
	 * The hooks.
	 *
	 * @return void
	 */
	public function hooks() {
		add_action( 'rest_api_init', array( $this, 'register' ) );
	}

	/**
	 * Whether the current user manages Instant Indexing.
	 *
	 * @return bool
	 */
	public function can_manage() {
		return current_user_can( seopress_capability( 'manage_options', PagesAdmin::INSTANT_INDEXING ) );
	}

	/**
	 * Register the routes.
	 *
	 * @return void
	 */
	public function register() {
		register_rest_route(
			'seopress/v1',
			'/instant-indexing/sources',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_sources' ),
				'permission_callback' => array( $this, 'can_manage' ),
			)
		);

		// POST: the batch being edited is sent along and can be long. Nothing
		// is saved, the user still reviews the batch before saving.
		register_rest_route(
			'seopress/v1',
			'/instant-indexing/urls',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'add_urls' ),
				'permission_callback' => array( $this, 'can_manage' ),
				'args'                => array(
					'type'   => array(
						'type'              => 'string',
						'required'          => true,
						'enum'              => array( 'post_type', 'taxonomy' ),
						'sanitize_callback' => 'sanitize_key',
						'validate_callback' => 'rest_validate_request_arg',
					),
					'name'   => array(
						'type'              => 'string',
						'required'          => true,
						// Not sanitize_key(): it lowercases, and a taxonomy
						// name may not be. The value must match a source.
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => 'rest_validate_request_arg',
					),
					'batch'  => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'seopress_sanitize_urls_list',
						'validate_callback' => 'rest_validate_request_arg',
					),
					// Where the previous call for this source stopped, its
					// `next_offset`: the URLs before it were already offered.
					'offset' => array(
						'type'              => 'integer',
						'default'           => 0,
						'minimum'           => 0,
						'sanitize_callback' => 'absint',
						'validate_callback' => 'rest_validate_request_arg',
					),
				),
			)
		);
	}

	/**
	 * The post types and taxonomies URLs can be added from.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_sources() {
		return new \WP_REST_Response(
			array(
				'sources' => seopress_get_service( 'IndexingUrls' )->get_sources(),
				'max'     => IndexingUrls::MAX_URLS,
			)
		);
	}

	/**
	 * Append the URLs of a post type or a taxonomy to the batch being edited.
	 *
	 * Reads the source from `offset` on. `next_offset` is where the next call
	 * starts, so that once this batch is submitted and the field emptied, the
	 * following URLs of the source are added rather than the same ones again.
	 * It goes back to 0 once the whole source was offered.
	 *
	 * @param \WP_REST_Request $request The request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function add_urls( \WP_REST_Request $request ) {
		$service = seopress_get_service( 'IndexingUrls' );
		$type    = (string) $request->get_param( 'type' );
		$name    = (string) $request->get_param( 'name' );
		$batch   = (string) $request->get_param( 'batch' );
		$offset  = absint( $request->get_param( 'offset' ) );

		if ( ! $service->is_source( $type, $name ) ) {
			return new \WP_Error(
				'seopress_instant_indexing_unknown_source',
				__( 'This content type is not indexed, or does not exist.', 'wp-seopress' ),
				array( 'status' => 400 )
			);
		}

		$listed = '' === $batch ? 0 : count( explode( "\n", $batch ) );
		$found  = $service->get_urls( $type, $name, min( self::MAX_QUERY, IndexingUrls::MAX_URLS + $listed ), $offset );
		$result = $service->append( $batch, $found['urls'] );

		// Offsets count rows of the source, and rows left out (canonical
		// pointing elsewhere) have no URL: start the next call at the row of
		// the first URL that did not fit, or after every row read.
		$consumed = $result['consumed'] < count( $found['urls'] )
			? $found['positions'][ $result['consumed'] ]
			: $found['rows'];
		$next     = min( $found['rows_total'], $offset + $consumed );
		$unread   = max( 0, $found['rows_total'] - $offset - $found['rows'] );

		return new \WP_REST_Response(
			array(
				'batch'       => $result['batch'],
				'added'       => $result['added'],
				// The URLs of the source from the cursor on that are not in
				// the batch: those of this call that did not fit, and the rows
				// not read yet (their canonical is not checked).
				'left_out'    => $result['left_out'] + $unread,
				'total'       => $found['total'],
				'next_offset' => $next >= $found['rows_total'] ? 0 : $next,
				'max'         => IndexingUrls::MAX_URLS,
			)
		);
	}
}
