<?php
/**
 * XML Sitemap single term template
 *
 * @package Sitemaps
 */

defined( 'ABSPATH' ) || exit( 'Please don&rsquo;t call the plugin directly. Thanks :)' );

// Headers.
seopress_get_service( 'SitemapHeaders' )->printHeaders();

// WPML - Home URL.
if ( 2 == apply_filters( 'wpml_setting', false, 'language_negotiation_type' ) ) {
	add_filter(
		'seopress_sitemaps_home_url',
		function ( $home_url ) {
			$home_url = apply_filters( 'wpml_home_url', get_option( 'home' ) );
			return trailingslashit( $home_url );
		}
	);
} else {
	add_filter( 'wpml_get_home_url', 'seopress_remove_wpml_home_url_filter', 20, 5 );
}

add_filter(
	'seopress_sitemaps_single_term_query',
	function ( $args ) {

		global $sitepress, $sitepress_settings;

		// If multidomain setup.
		if ( 2 == apply_filters( 'wpml_setting', false, 'language_negotiation_type' ) ) {
			add_filter( 'terms_clauses', array( $sitepress, 'terms_clauses' ), 100, 4 );
		}
		$sitepress_settings['auto_adjust_ids'] = 0;
		remove_filter( 'terms_clauses', array( $sitepress, 'terms_clauses' ) );
		remove_filter( 'category_link', array( $sitepress, 'category_link_adjust_id' ), 1 );

		return $args;
	}
);

add_filter(
	'seopress_sitemaps_term_single_url',
	function ( $url, $term ) {
		// Exclude custom canonical from sitemaps.
		if ( get_term_meta( $term->term_id, '_seopress_robots_canonical', true ) && esc_url( get_term_link( $term->term_id ) ) !== get_term_meta( $term->term_id, '_seopress_robots_canonical', true ) ) {
			return null;
		}

		// Exclude noindex.
		if ( get_term_meta( $term->term_id, '_seopress_robots_index', true ) ) {
			return null;
		}

		// Skip terms WPML no longer serves, whether their language was hidden
		// or removed from the site without its content being deleted. WPML
		// keys taxonomy translations on the term_taxonomy_id, not the term_id;
		// the two only happen to match on most sites. Both helpers are no-ops
		// without WPML.
		if ( isset( $term->term_taxonomy_id ) ) {
			$language_code = seopress_wpml_get_element_language( $term->term_taxonomy_id, $term->taxonomy );

			if ( seopress_wpml_is_language_excluded( $language_code ) ) {
				return null;
			}
		}

		return $url;
	},
	10,
	2
);

if ( ! function_exists( 'seopress_pll_exclude_hidden_lang' ) ) {
	/**
	 * Polylang: remove hidden languages.
	 *
	 * Defined in both sitemap templates, which normally serve different routes.
	 * The guard is what lets the two be loaded in a single process.
	 *
	 * @param array $args Arguments.
	 * @return array Arguments.
	 */
	function seopress_pll_exclude_hidden_lang( $args ) {
		if ( defined( 'POLYLANG_VERSION' ) && function_exists( 'PLL' ) && isset( PLL()->model ) ) {
			$languages = PLL()->model->get_languages_list();
			if ( wp_list_filter( $languages, array( 'active' => false ) ) ) {
				$args['lang'] = wp_list_pluck( wp_list_filter( $languages, array( 'active' => false ), 'NOT' ), 'slug' );
			}
		}
		return $args;
	}
}

/**
 * XML Sitemap single term template
 *
 * @return string XML Sitemap single term template
 */
function seopress_xml_sitemap_single_term() {
	if ( '' !== get_query_var( 'seopress_cpt' ) ) {
		$path = get_query_var( 'seopress_cpt' );
	}

	$request_uri = '';
	if ( isset( $_SERVER['REQUEST_URI'] ) ) {
		$request_uri = esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) );
	}

	remove_all_filters( 'pre_get_posts' );

	$offset = basename( (string) wp_parse_url( $request_uri, PHP_URL_PATH ), '.xml' );
	$offset = preg_match_all( '/\d+/', $offset, $matches );
	$offset = end( $matches[0] );

	// Max terms per paginated sitemap: the "Maximum URLs per sitemap" setting, then the filter.
	$max = seopress_get_service( 'SitemapOption' )->getMaxUrlsPerSitemap();
	$max = apply_filters( 'seopress_sitemaps_max_terms_per_sitemap', $max );

	if ( isset( $offset ) && absint( $offset ) && '' != $offset && 0 != $offset ) {
		$offset = ( ( $offset - 1 ) * $max );
	} else {
		$offset = 0;
	}

	$seopress_sitemaps  = '<?xml version="1.0" encoding="UTF-8"?>';
	$seopress_sitemaps .= seopress_sitemaps_stylesheet_pi( 'term' );
	$seopress_sitemaps .= "\n";
	$seopress_sitemaps .= apply_filters( 'seopress_sitemaps_urlset', '<urlset xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xsi:schemaLocation="http://www.sitemaps.org/schemas/sitemap/0.9 http://www.sitemaps.org/schemas/sitemap/0.9/sitemap.xsd" xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' );

	// Same terms as the index counts, so that its pages hold them all: a
	// noindex term dropped after the query would take the place of an
	// indexable one, pushed onto a page the index does not list.
	// An explicit orderby keeps WooCommerce's `order` meta sort off: combined
	// with a meta_query added through the filter below, it drops every term that
	// has term meta but no `order` row (product categories created outside
	// wp-admin).
	// The noindex terms are left out by SitemapNoindexTerms below. The empty
	// meta_query stays for the callbacks that extend it, and adds no join.
	$args = array(
		'taxonomy'   => $path,
		'offset'     => $offset,
		'hide_empty' => true,
		'number'     => $max,
		'orderby'    => 'name',
		'lang'       => '',
		'meta_query' => array(), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
	);

	$args = seopress_pll_exclude_hidden_lang( $args );

	$args = apply_filters( 'seopress_sitemaps_single_term_query', $args, $path );

	// Keeps the empty parents of every language whose children have posts.
	$termslist = \SEOPress\Helpers\SitemapTermLanguages::run(
		$args,
		function ( $args ) {
			return \SEOPress\Helpers\SitemapNoindexTerms::run(
				$args,
				function ( $args ) {
					return new WP_Term_Query( $args );
				}
			);
		}
	);

	if ( is_array( $termslist->terms ) && ! empty( $termslist->terms ) ) {
		foreach ( $termslist->terms as $term ) {
			$seopress_sitemaps_url = '';
			// Array with all the information needed for a sitemap url.
			$seopress_url = array(
				'loc'    => esc_url( get_term_link( $term ) ),
				'mod'    => '',
				'images' => array(),
			);

			$seopress_url = apply_filters( 'seopress_sitemaps_term_single_url', $seopress_url, $term );

			if ( ! empty( $seopress_url['loc'] ) ) {
				$seopress_sitemaps_url .= "\n";
				$seopress_sitemaps_url .= '<url>';
				$seopress_sitemaps_url .= "\n";
				$seopress_sitemaps_url .= '<loc>';
				$seopress_sitemaps_url .= $seopress_url['loc'];
				$seopress_sitemaps_url .= '</loc>';
				$seopress_sitemaps_url .= "\n";
				$seopress_sitemaps_url .= '</url>';

				$seopress_sitemaps .= apply_filters( 'seopress_sitemaps_url', $seopress_sitemaps_url, $seopress_url );
			}
		}
	}
	$seopress_sitemaps .= '</urlset>';
	$seopress_sitemaps .= "\n";

	$seopress_sitemaps = apply_filters( 'seopress_sitemaps_xml_single_term', $seopress_sitemaps );

	return $seopress_sitemaps;
}
echo seopress_xml_sitemap_single_term(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- XML document assembled above.
