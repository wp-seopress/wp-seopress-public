<?php // phpcs:ignore

namespace SEOPress\Helpers;

defined( 'ABSPATH' ) || exit;

/**
 * NoIndexPostTypes
 *
 * The post types set to noindex, whose posts are left out of the sitemaps
 * unless they are set to `index` themselves.
 */
abstract class NoIndexPostTypes {

	/**
	 * Whether the posts of a post type are left out of the sitemaps.
	 *
	 * The setting has no effect on the pages when the Titles & Metas module is
	 * turned off, so it has none here either.
	 *
	 * @since 10.5.0
	 *
	 * @param string $post_type The post type.
	 *
	 * @return bool
	 */
	public static function is_excluded( $post_type ) {
		$options  = get_option( 'seopress_titles_option_name' );
		$excluded = '1' === seopress_get_toggle_option( 'titles' )
			&& ! empty( $options['seopress_titles_single_titles'][ $post_type ]['noindex'] );

		/**
		 * Filter whether the posts of a post type set to noindex are left out of
		 * the sitemaps. For a site that indexes some of them with the
		 * `seopress_titles_noindex_bypass` filter, which needs a page to run on.
		 *
		 * @since 10.5.0
		 *
		 * @param bool   $excluded  Whether the posts are left out.
		 * @param string $post_type The post type.
		 */
		return (bool) apply_filters( 'seopress_sitemaps_exclude_noindex_post_type', $excluded, $post_type );
	}

	/**
	 * Whether a post is left out of the sitemaps by its post type.
	 *
	 * @since 10.5.0
	 *
	 * @param \WP_Post $post The post.
	 *
	 * @return bool
	 */
	public static function is_post_excluded( $post ) {
		return 'index' !== get_post_meta( $post->ID, '_seopress_robots_index', true ) && self::is_excluded( $post->post_type );
	}

	/**
	 * Keep only the posts set to `index` in a query on a single post type, when
	 * the other ones are left out.
	 *
	 * @since 10.5.0
	 *
	 * @param array  $args      The query arguments.
	 * @param string $post_type The post type.
	 *
	 * @return array
	 */
	public static function restrict_query( $args, $post_type ) {
		if ( ! self::is_excluded( $post_type ) ) {
			return $args;
		}

		$clause = array(
			array(
				'key'   => '_seopress_robots_index',
				'value' => 'index',
			),
		);

		if ( ! empty( $args['meta_query'] ) ) {
			$clause = array(
				'relation' => 'AND',
				$args['meta_query'],
				$clause,
			);
		}

		$args['meta_query'] = $clause; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- The choice of each post is a meta.

		return $args;
	}
}
