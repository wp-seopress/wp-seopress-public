<?php
/**
 * XML Sitemap index template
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

add_action( 'the_post', 'seopress_sitemap_switch_wpml_language' );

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

if ( ! function_exists( 'seopress_xml_sitemap_index' ) ) {
	/**
	 * XML Sitemap index template
	 *
	 * @return string XML Sitemap index template
	 */
	function seopress_xml_sitemap_index() {
		remove_all_filters( 'pre_get_posts' );

		$home_url = home_url() . '/';

		$home_url = apply_filters( 'seopress_sitemaps_home_url', $home_url );

		$seopress_sitemaps  = '<?xml version="1.0" encoding="UTF-8"?>';
		$seopress_sitemaps .= seopress_sitemaps_stylesheet_pi( 'index' );
		$seopress_sitemaps .= "\n";
		$seopress_sitemaps .= '<sitemapindex xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xsi:schemaLocation="http://www.sitemaps.org/schemas/sitemap/0.9 http://www.sitemaps.org/schemas/sitemap/0.9/siteindex.xsd" xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';

		// CPT.
		if ( '' !== seopress_get_service( 'SitemapOption' )->getPostTypesList() ) {
			if ( ! empty( seopress_get_service( 'SitemapOption' )->getPostTypesList() ) ) {
				foreach ( seopress_get_service( 'SitemapOption' )->getPostTypesList() as $cpt_key => $cpt_value ) {
					// Skip post types that no longer exist on this site. Importing
					// settings from another site (or a removed CPT) leaves orphaned
					// entries in the option, which would otherwise list a sitemap for
					// a post type that isn't registered here.
					if ( ! post_type_exists( $cpt_key ) ) {
						continue;
					}
					foreach ( $cpt_value as $_cpt_key => $_cpt_value ) {
						if ( '1' === $_cpt_value ) {
							// Attachments have the "inherit" status. The attachment sitemaps
							// query them with it (get_posts() default), so count the same set.
							$post_status = 'attachment' === $cpt_key ? 'inherit' : 'publish';

							$args = array(
								'posts_per_page' => -1,
								'post_type'      => $cpt_key,
								'post_status'    => $post_status,
								'fields'         => 'ids',
								'lang'           => '',
								'has_password'   => false,
							);

							// Polylang: exclude hidden languages.
							$args = seopress_pll_exclude_hidden_lang( $args );

							// The product sitemap leaves out the products hidden from the
							// catalog: count the same set, or the index lists files the
							// product sitemap has nothing to put in.
							if ( function_exists( 'is_plugin_active' ) && is_plugin_active( 'woocommerce/woocommerce.php' ) && 'product' === $cpt_key ) {
								$args['tax_query'][] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- same query as the product sitemap.
									'taxonomy' => 'product_visibility',
									'field'    => 'slug',
									'terms'    => array( 'exclude-from-catalog' ),
									'operator' => 'NOT IN',
								);
							}

							// A noindex post type only lists the posts set to index.
							$only_index = \SEOPress\Helpers\NoIndexPostTypes::is_excluded( $cpt_key );
							$args       = \SEOPress\Helpers\NoIndexPostTypes::restrict_query( $args, $cpt_key );

							$args = apply_filters( 'seopress_sitemaps_index_post_types_query', $args, $cpt_key );

							$count_posts = \SEOPress\Helpers\SitemapPostCount::get_count( $args );

							// Nothing to list, not even an archive. Attachments are never counted, see their post status.
							if ( $only_index && 0 === $count_posts && 'attachment' !== $cpt_key
								&& ( ! get_post_type_archive_link( $cpt_key ) || '1' === seopress_get_service( 'TitleOption' )->getTitlesCptNoIndexByPath( $cpt_key ) ) ) {
								continue;
							}

							// Max URLs per paginated sitemap: the "Maximum URLs per sitemap" setting, then the filter.
							$max = seopress_get_service( 'SitemapOption' )->getMaxUrlsPerSitemap();
							$max = max( 1, (int) apply_filters( 'seopress_sitemaps_max_posts_per_sitemap', $max ) );

							// The archive links come first in the post type sitemap and
							// count toward the limit, as the posts do.
							$archive_count = count( \SEOPress\Helpers\SitemapArchiveLinks::get( $cpt_key ) );

							if ( $count_posts + $archive_count >= $max ) {
								$max_loop = ( $count_posts + $archive_count ) / $max;
							} else {
								$max_loop = 1;
							}

							// Performance optimization: Get all lastmod dates in a single query instead of one query per page.
							// This avoids expensive OFFSET queries that become slower with each page. Updated in 9.3.0.
							global $wpdb;
							$cache_key_all = 'seopress_sitemap_lastmod_all_' . $cpt_key . '_' . $max . '_' . $archive_count;
							if ( $only_index ) {
								$cache_key_all .= '_index';
							}
							$all_lastmod_dates = get_transient( $cache_key_all );

							if ( false === $all_lastmod_dates ) {
								// Get the first post_modified for each sitemap page in one query.
								// Then use a subquery with row numbering to get every Nth post efficiently.
								// The archive links fill the start of the first file, so the
								// first post of each later file comes $archive_count rows earlier.
								$sql = $wpdb->prepare(
									"SELECT post_modified
									FROM (
										SELECT p.post_modified,
											@row_num := @row_num + 1 AS row_num
										FROM $wpdb->posts p
										LEFT JOIN $wpdb->postmeta pm_canonical ON p.ID = pm_canonical.post_id
											AND pm_canonical.meta_key = '_seopress_robots_canonical'
										LEFT JOIN $wpdb->postmeta pm_noindex ON p.ID = pm_noindex.post_id
											AND pm_noindex.meta_key = '_seopress_robots_index'
										CROSS JOIN (SELECT @row_num := 0) AS init
										WHERE p.post_type = %s
										AND p.post_status = %s
										AND (pm_canonical.meta_value IS NULL OR pm_canonical.meta_value = %s)
										AND (pm_noindex.meta_value IS NULL OR pm_noindex.meta_value != 'yes')
										AND (%d = 0 OR pm_noindex.meta_value = 'index')
										ORDER BY p.post_modified DESC
									) AS numbered_posts
									WHERE row_num = 1 OR (row_num - 1 + %d) %% %d = 0",
									$cpt_key,
									$post_status,
									esc_url( get_permalink( get_the_ID() ) ),
									$only_index,
									$archive_count,
									$max
								);

								$all_lastmod_dates = $wpdb->get_col( $sql ); // phpcs:ignore

								$cache_duration = apply_filters( 'seopress_sitemaps_cache_duration', 12 * HOUR_IN_SECONDS );
								set_transient( $cache_key_all, $all_lastmod_dates, $cache_duration );
							}

							$paged = '';
							$i     = '';
							for ( $i = 0; $i < $max_loop; ++$i ) {
								if ( $i >= 1 && $i <= $max_loop ) {
									$paged = $i + 1;
								} else {
									$paged = 1;
								}

								// Get lastmod date from cached array (already fetched above).
								// A file filled with archive links only has no post date.
								$lastmod_row   = $i - intdiv( $archive_count, $max );
								$last_mod_date = $lastmod_row >= 0 && isset( $all_lastmod_dates[ $lastmod_row ] ) ? $all_lastmod_dates[ $lastmod_row ] : null;

								$seopress_sitemaps .= "\n";
								$seopress_sitemaps .= '<sitemap>';
								$seopress_sitemaps .= "\n";
								$seopress_sitemaps .= '<loc>';
								$seopress_sitemaps .= $home_url . $cpt_key . '-sitemap' . $paged . '.xml';
								$seopress_sitemaps .= '</loc>';
								$seopress_sitemaps .= "\n";

								if ( $last_mod_date ) {
									$seopress_sitemaps .= '<lastmod>';
									$seopress_sitemaps .= esc_html( mysql2date( 'c', $last_mod_date ) );
									$seopress_sitemaps .= '</lastmod>';
									$seopress_sitemaps .= "\n";
								}

								$seopress_sitemaps .= '</sitemap>';
							}
						}
					}
				}
			}
		}

		// Taxonomies.
		if ( '' !== seopress_get_service( 'SitemapOption' )->getTaxonomiesList() ) {
			// Init.
			$seopress_xml_terms_list = array();
			if ( ! empty( seopress_get_service( 'SitemapOption' )->getTaxonomiesList() ) ) {
				foreach ( seopress_get_service( 'SitemapOption' )->getTaxonomiesList() as $tax_key => $tax_value ) {
					// Skip taxonomies that no longer exist on this site (orphaned
					// entries left by importing settings or removing a taxonomy).
					if ( ! taxonomy_exists( $tax_key ) ) {
						continue;
					}

					foreach ( $tax_value as $_tax_key => $_tax_value ) {
						if ( '1' === $_tax_value ) {
							// Same orderby as the term sitemaps, which keeps
							// WooCommerce's `order` meta sort off: it would drop
							// the terms with term meta but no `order` row.
							// The noindex terms are left out by SitemapNoindexTerms
							// below. The empty meta_query stays for the callbacks
							// that extend it, and adds no join.
							$args = array(
								'taxonomy'   => $tax_key,
								'hide_empty' => true,
								'orderby'    => 'name',
								'lang'       => '',
								'fields'     => 'ids',
								'meta_query' => array(), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
							);

							// Polylang: exclude hidden languages.
							$args = seopress_pll_exclude_hidden_lang( $args );

							$args = apply_filters( 'seopress_sitemaps_index_tax_query', $args, $tax_key );

							// Term sitemaps list every language, so count every language.
							$terms_data = \SEOPress\Helpers\SitemapTermLanguages::run(
								$args,
								function ( $args ) {
									return \SEOPress\Helpers\SitemapNoindexTerms::run( $args, 'get_terms' );
								}
							);

							$count_terms = 0;
							if ( is_array( $terms_data ) && ! is_wp_error( $terms_data ) ) {
								$count_terms = count( $terms_data );
							}

							// Max terms per paginated sitemap: the "Maximum URLs per sitemap" setting, then the filter.
							$max = seopress_get_service( 'SitemapOption' )->getMaxUrlsPerSitemap();
							$max = apply_filters( 'seopress_sitemaps_max_terms_per_sitemap', $max );

							if ( $count_terms >= $max ) {
								$max_loop = $count_terms / $max;
							} else {
								$max_loop = 1;
							}

							$paged = '';
							$i     = '';
							for ( $i = 0; $i < $max_loop; ++$i ) {
								if ( $i >= 1 && $i <= $max_loop ) {
									$paged = $i + 1;
								} else {
									$paged = 1;
								}

								$seopress_sitemaps .= "\n";
								$seopress_sitemaps .= '<sitemap>';
								$seopress_sitemaps .= "\n";
								$seopress_sitemaps .= '<loc>';
								$seopress_sitemaps .= $home_url . $tax_key . '-sitemap' . $paged . '.xml';
								$seopress_sitemaps .= '</loc>';
								$seopress_sitemaps .= "\n";
								$seopress_sitemaps .= '</sitemap>';
							}
						}
					}
				}
			}
		}

		// Author sitemap.
		if ( '1' === seopress_get_service( 'SitemapOption' )->authorIsEnable() ) {
			foreach ( \SEOPress\Helpers\SitemapAuthors::get_sitemap_urls( $home_url ) as $author_sitemap_url ) {
				$seopress_sitemaps .= "\n";
				$seopress_sitemaps .= '<sitemap>';
				$seopress_sitemaps .= "\n";
				$seopress_sitemaps .= '<loc>';
				$seopress_sitemaps .= $author_sitemap_url;
				$seopress_sitemaps .= '</loc>';
				$seopress_sitemaps .= "\n";
				$seopress_sitemaps .= '</sitemap>';
			}
		}

		$seopress_sitemaps = apply_filters( 'seopress_sitemaps_xml_index_item', $seopress_sitemaps, $home_url );

		// Custom sitemap.
		$custom_sitemap = null;
		$custom_sitemap = apply_filters( 'seopress_sitemaps_external_link', $custom_sitemap );
		if ( isset( $custom_sitemap ) ) {
			foreach ( $custom_sitemap as $key => $sitemap ) {
				$seopress_sitemaps .= "\n";
				$seopress_sitemaps .= '<sitemap>';
				$seopress_sitemaps .= "\n";
				$seopress_sitemaps .= '<loc>';
				$seopress_sitemaps .= $sitemap['sitemap_url'];
				$seopress_sitemaps .= '</loc>';
				if ( isset( $sitemap['sitemap_last_mod'] ) ) {
					$seopress_sitemaps .= "\n";
					$seopress_sitemaps .= '<lastmod>';
					$seopress_sitemaps .= $sitemap['sitemap_last_mod'];
					$seopress_sitemaps .= '</lastmod>';
				}
				$seopress_sitemaps .= "\n";
				$seopress_sitemaps .= '</sitemap>';
			}
		}

		$seopress_sitemaps .= "\n";
		$seopress_sitemaps .= '</sitemapindex>';

		$seopress_sitemaps = apply_filters( 'seopress_sitemaps_xml_index', $seopress_sitemaps );

		return $seopress_sitemaps;
	}
}
echo seopress_xml_sitemap_index(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- XML output is properly escaped within function.
