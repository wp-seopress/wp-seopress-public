<?php // phpcs:ignore

namespace SEOPress\Helpers\Metas;

defined( 'ABSPATH' ) || exit;

/**
 * The WooCommerce Shop page, when WooCommerce shows it as the products archive.
 *
 * With a theme that supports WooCommerce (or a block theme), the Shop page is
 * not displayed as a page: WooCommerce turns its request into the products
 * archive, and the global post is the first product of the loop. The meta
 * title and meta description saved on the Shop page then have to be read from
 * the page itself, not from that post.
 *
 * Without such a theme the Shop page stays a plain singular page, which reads
 * its own values like any other page: this returns 0 there.
 *
 * @since 10.5.0
 */
abstract class ShopPage {

	/**
	 * The ID of the Shop page, when the current request is the Shop page shown
	 * as the products archive.
	 *
	 * @return int The page ID, 0 on any other request, product searches and term-filtered Shop pages included.
	 */
	public static function archive_id() {
		if ( ! function_exists( 'is_shop' ) || ! function_exists( 'wc_get_page_id' ) ) {
			return 0;
		}

		// A product search (?s=…&post_type=product) and the Shop page filtered by a term
		// (/shop/?product_cat=…) are products archives too: they keep the Search and
		// term templates, as the IS POST TYPE ARCHIVE branch does.
		if ( ! is_shop() || ! is_post_type_archive( 'product' ) || is_search() || is_tax() ) {
			return 0;
		}

		$page_id = (int) wc_get_page_id( 'shop' );

		return $page_id > 0 && 'page' === get_post_type( $page_id ) ? $page_id : 0;
	}

	/**
	 * The template variables resolved for the Shop page, as on the page
	 * itself: %%post_title%% is the title of the Shop page, not of the first
	 * product listed.
	 *
	 * @param int   $page_id  The Shop page ID.
	 * @param array $fallback The variables of the current request, used when
	 *                        the page variables are not available.
	 *
	 * @return array{0:array,1:array} The variables, then their values.
	 */
	public static function template_variables( $page_id, array $fallback ) {
		$variables = apply_filters( 'seopress_dyn_variables_fn', null, get_post( $page_id ), true );

		if ( ! is_array( $variables ) || ! isset( $variables['seopress_titles_template_variables_array'], $variables['seopress_titles_template_replace_array'] ) ) {
			$variables = $fallback;
		}

		return array(
			$variables['seopress_titles_template_variables_array'] ?? array(),
			$variables['seopress_titles_template_replace_array'] ?? array(),
		);
	}
}
