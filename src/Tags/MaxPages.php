<?php // phpcs:ignore

namespace SEOPress\Tags;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use SEOPress\Models\GetTagValue;

/**
 * Max Pages
 */
class MaxPages implements GetTagValue {
	const NAME = 'max_pages';

	/**
	 * Get description
	 *
	 * @return string
	 */
	public static function getDescription() {
		return __( 'Total number of pages', 'wp-seopress' );
	}

	/**
	 * Total number of pages of the main query, from page 2 on.
	 *
	 * Shared with the front-end pipeline (dynamic-variables.php). Empty on page
	 * 1, like %%current_pagination%% and %%page%%, and on a query that has no
	 * pages to count.
	 *
	 * @since 10.5.0
	 *
	 * @param int $paged Current page number.
	 *
	 * @return string
	 */
	public static function resolve( $paged ) {
		global $wp_query;

		$max_pages = isset( $wp_query->max_num_pages ) ? (int) $wp_query->max_num_pages : 0;

		return (int) $paged > 1 && $max_pages > 1 ? (string) $max_pages : '';
	}

	/**
	 * Get value
	 *
	 * @param array $args context, tag.
	 * @return string
	 */
	public function getValue( $args = null ) {
		$context = isset( $args[0] ) ? $args[0] : null;
		$value   = '';

		if ( ! $context ) {
			return $value;
		}

		$value = self::resolve( isset( $context['paged'] ) ? $context['paged'] : 0 );

		return apply_filters( 'seopress_get_tag_max_pages_value', $value, $context );
	}
}
