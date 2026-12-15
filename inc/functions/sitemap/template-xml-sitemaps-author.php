<?php
/**
 * XML Sitemap author template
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

/**
 * XML Sitemap author template
 *
 * Serves author.xml and author-sitemap{n}.xml; author.xml is the first page.
 *
 * @return string XML Sitemap author template
 */
function seopress_xml_sitemap_author() {
	$seopress_sitemaps  = '<?xml version="1.0" encoding="UTF-8"?>';
	$seopress_sitemaps .= seopress_sitemaps_stylesheet_pi( 'author' );
	$seopress_sitemaps .= "\n";
	$seopress_sitemaps .= apply_filters( 'seopress_sitemaps_urlset', '<urlset xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xsi:schemaLocation="http://www.sitemaps.org/schemas/sitemap/0.9 http://www.sitemaps.org/schemas/sitemap/0.9/sitemap.xsd" xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' );

	$page = max( 1, absint( get_query_var( 'seopress_paged' ) ) );

	foreach ( \SEOPress\Helpers\SitemapAuthors::get_urls( $page ) as $loc ) {
		$seopress_sitemaps_url = '';
		// Array with all the information needed for a sitemap url.
		$seopress_url           = array(
			'loc'    => esc_url( $loc ),
			'mod'    => '',
			'images' => array(),
		);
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
	$seopress_sitemaps .= '</urlset>';
	$seopress_sitemaps .= "\n";

	$seopress_sitemaps = apply_filters( 'seopress_sitemaps_xml_author', $seopress_sitemaps );

	return $seopress_sitemaps;
}
echo seopress_xml_sitemap_author(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- XML document assembled above.
