<?php // phpcs:ignore

namespace SEOPress\Actions\Admin;

defined( 'ABSPATH' ) || exit;

use SEOPress\Core\Hooks\ExecuteHooks;
use SEOPress\Services\ContentAnalysis\GetContent\InternalLinks;

/**
 * Hand the text and the links of ACF fields to the content analysis.
 *
 * Runs in every context: the analysis is requested over the REST API.
 * Both callbacks return early when ACF (or Secure Custom Fields) is
 * not active.
 *
 * @since 10.5.0
 */
class ContentAnalysisAcf implements ExecuteHooks {

	/**
	 * The hooks function.
	 *
	 * @return void
	 */
	public function hooks() {
		// Early, so a filter added at the default priority receives the post
		// content with the ACF text already in it.
		add_filter( 'seopress_content_analysis_word_count_content', array( $this, 'addFieldsContent' ), 5, 2 );
		add_filter( 'seopress_content_analysis_internal_links_ids', array( $this, 'addLinkingPosts' ), 5, 3 );
	}

	/**
	 * Append the text of the post's ACF fields.
	 *
	 * @param string   $content The post content.
	 * @param \WP_Post $post    The analysed post.
	 *
	 * @return string
	 */
	public function addFieldsContent( $content, $post ) { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid
		$service = seopress_get_service( 'ContentAnalysisAcfFields' );

		if ( ! is_string( $content ) || ! $post instanceof \WP_Post || ! $service || ! $service->isEnabled() ) {
			return $content;
		}

		$fields = $service->addAcfContent( $post->ID );

		return '' === $fields ? $content : $content . "\n" . $fields;
	}

	/**
	 * Add the published posts linking to the analysed one from an ACF field.
	 *
	 * @param int[]  $ids       IDs of the posts linking to the analysed post.
	 * @param int    $post_id   The analysed post ID.
	 * @param string $permalink The analysed post permalink.
	 *
	 * @return int[]
	 */
	public function addLinkingPosts( $ids, $post_id, $permalink ) { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid
		$service = seopress_get_service( 'ContentAnalysisAcfFields' );

		if ( ! is_array( $ids ) || ! $service || ! $service->isEnabled() ) {
			return $ids;
		}

		$found      = $service->getLinkingPostIds( (int) $post_id, (string) $permalink );
		$post_types = InternalLinks::getLinkingPostTypes();

		if ( empty( $found ) || empty( $post_types ) ) {
			return $ids;
		}

		// Same scope as the post_content search: published posts of a
		// post type InternalLinks::getLinkingPostTypes() returns.
		$query = new \WP_Query(
			array(
				'post__in'       => $found,
				'post_type'      => $post_types,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'no_found_rows'  => true,
				'fields'         => 'ids',
			)
		);

		return array_merge( $ids, $query->posts );
	}
}
