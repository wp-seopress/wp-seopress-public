<?php // phpcs:ignore

namespace SEOPress\Services\ContentAnalysis\GetContent;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * InternalLinks
 */
class InternalLinks {

	/**
	 * The getDataByXPath function.
	 *
	 * @param object $xpath The xpath.
	 * @param array  $options The options.
	 *
	 * @return array
	 */
	public function getDataByXPath( $xpath, $options ) { // phpcs:ignore -- TODO: check if method is outside this class before renaming.
		$data       = array();
		$post_id    = (int) $options['id'];
		$permalink  = get_permalink( $post_id );
		$post_types = self::getLinkingPostTypes();
		if ( ! $permalink || empty( $post_types ) ) {
			return $data;
		}

		$args = array(
			's'                   => $permalink,
			'post_type'           => $post_types,
			'post_status'         => 'publish',
			'post__not_in'        => array( $post_id ),
			'posts_per_page'      => -1,
			'no_found_rows'       => true,
			'fields'              => 'ids',
		);
		/**
		 * Short-circuit the search of post_content for the posts linking to the
		 * analysed post.
		 *
		 * The search is a substring match on the permalink: it misses relative
		 * links and links written with another scheme or without the trailing
		 * slash, and counts links to child pages. A plugin that keeps an index of
		 * the links of each post returns the IDs of the posts linking to this one
		 * instead. Return null, or anything that is not an array, to search.
		 * As with the search, only the published posts of the post types
		 * returned by `InternalLinks::getLinkingPostTypes()` are kept from the
		 * answer. The search of page builder storage still runs, and the
		 * `seopress_content_analysis_internal_links_ids` filter applies last.
		 *
		 * @since 10.5.0
		 *
		 * @param int[]|null $ids       IDs of the posts linking to the analysed post, or null to search.
		 * @param int        $post_id   The analysed post ID.
		 * @param string     $permalink The analysed post permalink.
		 */
		$ids = apply_filters( 'seopress_content_analysis_pre_internal_links_ids', null, $post_id, $permalink );

		if ( ! is_array( $ids ) ) {
			$items = new \WP_Query( $args );
			$ids   = $items->posts;
		} else {
			$ids = array_values( array_diff( array_unique( array_map( 'absint', $ids ) ), array( 0, $post_id ) ) );
			if ( ! empty( $ids ) ) {
				// Same post types and status as the search, in the order of the answer.
				$items = new \WP_Query(
					array(
						'post__in'            => $ids,
						'orderby'             => 'post__in',
						'post_type'           => $post_types,
						'post_status'         => 'publish',
						'posts_per_page'      => -1,
						'ignore_sticky_posts' => true,
						'no_found_rows'       => true,
						'fields'              => 'ids',
					)
				);
				$ids   = array_map( 'intval', $items->posts );
			}
		}

		$keys = $this->get_builder_meta_keys();
		if ( ! empty( $keys ) ) {
			unset( $args['s'] );
			// JSON builders can store escaped slashes; serialized PHP stores the URL literally.
			$values = array_unique( array( $permalink, str_replace( '/', '\\/', $permalink ) ) );
			$args['meta_query'] = array( 'relation' => 'OR' );
			foreach ( $values as $value ) {
				$args['meta_query'][] = array(
					'key'         => $keys,
					'compare_key' => 'IN',
					'value'       => $value,
					'compare'     => 'LIKE',
				);
			}
			$items = new \WP_Query( $args );
			$ids   = array_merge( $ids, $items->posts );
		}

		/**
		 * Filter the IDs of the posts linking to the analysed post. Lets a page
		 * builder that stores its links in its own tables add them.
		 *
		 * @since 10.4.0
		 *
		 * @param int[]  $ids       IDs of the posts linking to the analysed post.
		 * @param int    $post_id   The analysed post ID.
		 * @param string $permalink The analysed post permalink.
		 */
		$ids = apply_filters( 'seopress_content_analysis_internal_links_ids', $ids, $post_id, $permalink );
		$ids = is_array( $ids ) ? array_diff( array_unique( array_map( 'absint', $ids ) ), array( 0, $post_id ) ) : array();

		foreach ( $ids as $id ) {
			$post_type_object = get_post_type_object( get_post_type( $id ) );
			if ( ! $post_type_object ) {
				continue;
			}
			$data[] = array(
				'id'             => $id,
				'edit_post_link' => admin_url( sprintf( $post_type_object->_edit_link . '&action=edit', $id ) ),
				'url'            => get_permalink( $id ),
				'value'          => get_the_title( $id ),
			);
		}

		return $data;
	}

	/**
	 * Post types whose published posts can link to the analysed post.
	 *
	 * The post types `post_type => any` searches (registered with
	 * `exclude_from_search => false`), plus the post types SEOPress handles.
	 * `any` alone skips every post type registered with
	 * `exclude_from_search => true`, and the SEOPress list alone skips the
	 * post types removed through the `seopress_post_types` filter.
	 *
	 * @since 10.5.0
	 *
	 * @return string[]
	 */
	public static function getLinkingPostTypes() { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid
		$post_types = array_values( get_post_types( array( 'exclude_from_search' => false ) ) );

		$service = seopress_get_service( 'WordPressData' );
		if ( $service ) {
			$handled = $service->getPostTypes();
			if ( is_array( $handled ) ) {
				$post_types = array_merge( $post_types, array_keys( $handled ) );
			}
		}

		$post_types = array_diff( array_unique( array_map( 'strval', $post_types ) ), array( 'attachment' ) );

		return array_values( $post_types );
	}

	/** Only search storage belonging to builders active on this site. */
	private function get_builder_meta_keys() {
		$keys = array();
		$builders = array(
			'elementor/elementor.php'             => array( '_elementor_data' ),
			'bb-plugin/fl-builder.php'            => array( '_fl_builder_data' ),
			'beaver-builder-lite-version/fl-builder.php' => array( '_fl_builder_data' ),
			'oxygen/functions.php'               => array( 'ct_builder_shortcodes', 'ct_builder_json' ),
			'zionbuilder/zionbuilder.php'         => array( '_zionbuilder_page_elements' ),
			'breakdance/plugin.php'               => array( '_breakdance_data' ),
			'cornerstone/cornerstone.php'         => array( '_cornerstone_data' ),
		);
		foreach ( $builders as $plugin => $meta_keys ) {
			if ( is_plugin_active( $plugin ) ) {
				$keys = array_merge( $keys, $meta_keys );
			}
		}
		if ( defined( 'BRICKS_VERSION' ) || 'bricks' === wp_get_theme()->get_template() ) {
			$keys[] = '_bricks_page_content_2';
		}
		if ( defined( 'CS_VERSION' ) ) {
			$keys[] = '_cornerstone_data';
		}
		return array_values( array_unique( $keys ) );
	}

}
