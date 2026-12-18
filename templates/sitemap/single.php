<?php
/**
 * Sitemap single template.
 *
 * @package SEOPress
 * @subpackage Templates
 */

defined( 'ABSPATH' ) || exit( 'Cheatin&#8217; uh?' );

if ( '' !== get_query_var( 'seopress_cpt' ) ) {
	$path = get_query_var( 'seopress_cpt' );
}

$request_uri = '';
if ( isset( $_SERVER['REQUEST_URI'] ) ) {
	$request_uri = esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) );
}
$seopress_page = basename( (string) wp_parse_url( $request_uri, PHP_URL_PATH ), '.xml' );
preg_match_all( '/\d+/', $seopress_page, $matches );
$seopress_page = max( 1, absint( end( $matches[0] ) ) );

// Max URLs per paginated sitemap: the "Maximum URLs per sitemap" setting, then the filter.
$max = seopress_get_service( 'SitemapOption' )->getMaxUrlsPerSitemap();
$max = max( 1, (int) apply_filters( 'seopress_sitemaps_max_posts_per_sitemap', $max ) );

// Position of the first URL of this file among all the URLs of the post type.
$seopress_first_url = ( $seopress_page - 1 ) * $max;

$home_url = home_url() . '/';

$home_url = apply_filters( 'seopress_sitemaps_home_url', $home_url );
echo '<?xml version="1.0" encoding="UTF-8"?>';
echo seopress_sitemaps_stylesheet_pi( 'post_type' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Processing instruction, its type and href escaped when built.

$urlset = '<urlset xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xsi:schemaLocation="http://www.sitemaps.org/schemas/sitemap/0.9 http://www.sitemaps.org/schemas/sitemap/0.9/sitemap.xsd" xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">';

echo apply_filters( 'seopress_sitemaps_urlset', $urlset ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Filtered markup, third parties are expected to return HTML.

// Archive links: the post type archive, or the page standing in for it, once
// per language. They come before the posts and count toward the limit, so a
// file never holds more than $max URLs. See #2405.
$seopress_archive_links = \SEOPress\Helpers\SitemapArchiveLinks::get( $path );

foreach ( array_slice( $seopress_archive_links, $seopress_first_url, $max ) as $loc ) {
	$seopress_url = array(
		'loc'    => $loc,
		'mod'    => '',
		'images' => array(),
	);
	$sitemap_url  = sprintf( "<url>\n<loc>%s</loc>\n</url>", $loc );

	$sitemap_url = apply_filters( 'seopress_sitemaps_no_archive_link', $sitemap_url, $path );

	echo apply_filters( 'seopress_sitemaps_url', $sitemap_url, $seopress_url ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Filtered markup, third parties are expected to return HTML.
}

// Posts of this file: the URLs left once the archive links are counted.
$offset                 = max( 0, $seopress_first_url - count( $seopress_archive_links ) );
$seopress_posts_in_file = $seopress_first_url + $max - count( $seopress_archive_links ) - $offset;

remove_all_filters( 'pre_get_posts' );

$args = array(
	'posts_per_page' => max( 1, $seopress_posts_in_file ),
	'offset'         => $offset,
	'order'          => 'DESC',
	'orderby'        => 'modified',
	'post_type'      => $path,
	'post_status'    => 'publish',
	'lang'           => '',
	'has_password'   => false,
);

if ( 'attachment' === $path ) {
	unset( $args['post_status'] );
}

if ( is_plugin_active( 'woocommerce/woocommerce.php' ) && 'product' === $path ) {
	$args['tax_query'][] = array(
		'taxonomy' => 'product_visibility',
		'field'    => 'slug',
		'terms'    => array( 'exclude-from-catalog' ),
		'operator' => 'NOT IN',
	);
}

// Polylang: remove hidden languages.
if ( defined( 'POLYLANG_VERSION' ) && function_exists( 'PLL' ) && isset( PLL()->model ) ) {
	$languages = PLL()->model->get_languages_list();
	if ( wp_list_filter( $languages, array( 'active' => false ) ) ) {
		$args['lang'] = wp_list_pluck( wp_list_filter( $languages, array( 'active' => false ), 'NOT' ), 'slug' );
	}
}

// A noindex post type only lists the posts set to index.
$args = \SEOPress\Helpers\NoIndexPostTypes::restrict_query( $args, $path );

$args = apply_filters( 'seopress_sitemaps_single_query', $args, $path );

// Posts modified in the same second have no order of their own, and MySQL can
// sort them differently for each file: some were listed twice, others never.
// The ID settles the order, unless a callback chose another one.
if ( isset( $args['orderby'] ) && 'modified' === $args['orderby'] ) {
	$seopress_order  = isset( $args['order'] ) && 'ASC' === strtoupper( (string) $args['order'] ) ? 'ASC' : 'DESC';
	$args['orderby'] = array(
		'modified' => $seopress_order,
		'ID'       => $seopress_order,
	);
}

// IDs only: the posts are loaded a batch at a time below. Loading the whole
// page with its meta at once ran out of memory on large stores. See #2405.
$args['fields'] = 'ids';

// No room left once the archive links are listed: a file of archive links only.
$seopress_post_ids = $seopress_posts_in_file > 0 ? get_posts( $args ) : array();

if ( ! function_exists( 'seopress_sitemaps_primary_cat_hook' ) ) {
	/**
	 * Primary category.
	 *
	 * @param object $cats_0 The primary category.
	 * @param object $cats The categories.
	 * @param object $post The post.
	 *
	 * @return object The primary category.
	 */
	function seopress_sitemaps_primary_cat_hook( $cats_0, $cats, $post ) {
		$primary_cat = null;

		if ( $post ) {
			$_seopress_robots_primary_cat = get_post_meta( $post->ID, '_seopress_robots_primary_cat', true );
			if ( isset( $_seopress_robots_primary_cat ) && '' !== $_seopress_robots_primary_cat && 'none' !== $_seopress_robots_primary_cat ) {
				if ( null !== $post->post_type && 'product' === $post->post_type ) {
					$primary_cat = get_term( $_seopress_robots_primary_cat, 'product_cat' );
				} elseif ( null !== $post->post_type && 'post' === $post->post_type ) {
					$primary_cat = get_category( $_seopress_robots_primary_cat );
				}

				if ( ! is_wp_error( $primary_cat ) && null !== $primary_cat ) {
					return $primary_cat;
				} else {
					return $cats_0;
				}
			} else {
				// no primary cat.
				return $cats_0;
			}
		} else {
			return $cats_0;
		}
	}
}

// Posts loaded a batch at a time, each batch removed from the object cache
// before the next one is loaded. See #2405.
// Galleries that keep their images in block attributes (Kadence Advanced
// Gallery) are read once per batch, so their attachments load a chunk at a
// time instead of one by one. See #2353.
$seopress_image_sitemap = '1' === seopress_get_service( 'SitemapOption' )->imageIsEnable();
$seopress_post_batches  = new \SEOPress\Helpers\SitemapPostBatches( $seopress_post_ids, $path, $seopress_image_sitemap );

foreach ( $seopress_post_batches->get_posts() as $post ) {
	setup_postdata( $post );

	$seopress_gallery_images = $seopress_post_batches->get_gallery_images();

	$dom         = '';
	$images      = '';
	$product_img = array();

	$modified_date = '';
	if ( get_the_modified_date( 'c', $post ) ) {
		$modified_date = get_the_modified_date( 'c', $post );
	} else {
		$modified_date = get_post_modified_time( 'c', false, $post );
	}

	$post_date    = get_the_date( 'c', $post );
	$seopress_mod = $modified_date;

	if ( ! empty( $modified_date ) ) {
		if ( strtotime( $post_date ) > strtotime( $modified_date ) ) {
			$seopress_mod = $post_date;
		}

		if ( false === $seopress_mod ) {
			$seopress_mod = $modified_date;
		}
	}

	// primary category.
	if ( 'post' === $path ) {
		add_filter( 'post_link_category', 'seopress_sitemaps_primary_cat_hook', 10, 3 );
	}
	if ( 'product' === $path ) {
		add_filter( 'wc_product_post_type_link_product_cat', 'seopress_sitemaps_primary_cat_hook', 10, 3 );
	}

	// initialize the sitemap url output.
	$sitemap_data = '';

	// array with all the information needed for a sitemap url.
	$seopress_url = array(
		'loc'    => htmlspecialchars( seopress_sitemap_xml_clean( urldecode( get_permalink( $post ) ) ), ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401 ),
		'mod'    => $seopress_mod,
		'images' => array(),
	);

	$seopress_url = apply_filters( 'seopress_sitemaps_single_url', $seopress_url, $post );

	if ( ! empty( $seopress_url['loc'] ) ) {
		$sitemap_data .= sprintf( "\n<url>\n<loc>%s</loc>\n<lastmod>%s</lastmod>", $seopress_url['loc'], $seopress_url['mod'] );

		// XML Image Sitemaps.
		if ( '1' === seopress_get_service( 'SitemapOption' )->imageIsEnable() ) {
			// noimageindex? By ID: get_post_meta() returns false for a WP_Post object. See #2366.
			if ( 'yes' !== get_post_meta( $post->ID, '_seopress_robots_imageindex', true ) ) {
				// Standard images.
				$post_content    = '';
				$dom             = new domDocument();
				$internal_errors = libxml_use_internal_errors( true );

				$run_shortcodes = apply_filters( 'seopress_sitemaps_single_shortcodes', false );

				if ( true === $run_shortcodes ) {
					// WP.
					if ( '' !== get_post_field( 'post_content', $post ) ) {
						$post_content .= do_shortcode( get_post_field( 'post_content', $post ) );
					}

					// Oxygen Builder.
					if ( is_plugin_active( 'oxygen/functions.php' ) ) {
						$post_content .= do_shortcode( get_post_meta( $post, 'ct_builder_shortcodes', true ) );
					}
				} else {
					$post_content = get_post_field( 'post_content', $post );
				}

				if ( '' !== $post_content ) {
					$dom->loadHTML( '<?xml encoding="utf-8" ?>' . $post_content );

					// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
					$dom->preserveWhiteSpace = false;

					if ( $dom->getElementsByTagName( 'img' )->length > 0 ) {
						$images = $dom->getElementsByTagName( 'img' );
					}
				}
				libxml_use_internal_errors( $internal_errors );

				// WooCommerce.
				global $product;
				if ( ! empty( $product ) && is_object( $product ) && method_exists( $product, 'get_gallery_image_ids' ) ) {
					$product_img = $product->get_gallery_image_ids();
				}

				// Post Thumbnail.
				$post_thumbnail    = get_the_post_thumbnail_url( $post, 'full' );
				$post_thumbnail_id = get_post_thumbnail_id( $post );

				if ( ( isset( $images ) && ! empty( $images ) && $images->length >= 1 ) || ( isset( $product ) && ! empty( $product_img ) ) || ! empty( $post_thumbnail ) ) {
					// Standard img.
					if ( isset( $images ) && ! empty( $images ) ) {
						if ( $images->length >= 1 ) {
							foreach ( $images as $img ) {
								$url = $img->getAttribute( 'src' );
								$url = apply_filters( 'seopress_sitemaps_single_img_url', $url );
								if ( '' !== $url ) {
									// Exclude Base64 img.
									if ( false === strpos( $url, 'data:image/' ) ) {

										// Initiate $seopress_url['images] and needed data for the sitemap image template.
										// Resolves a root-relative or protocol-relative src, and rejects
										// anything that has no single correct absolute form, such as a page
										// builder's unresolved dynamic tag.
										$url = seopress_sitemap_resolve_image_url( $url, $home_url );

										if ( '' === $url ) {
											continue;
										}

										// cleaning url.
										$url = htmlspecialchars( seopress_sitemap_xml_clean( urldecode( esc_attr( wp_filter_nohtml_kses( $url ) ) ) ), ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401 );

										// remove query strings.
										$parse_url = wp_parse_url( $url );

										if ( ! empty( $parse_url['scheme'] ) && ! empty( $parse_url['host'] ) && ! empty( $parse_url['path'] ) ) {
											$seopress_image_loc = sprintf( '<![CDATA[%s://%s]]>', $parse_url['scheme'], $parse_url['host'] . $parse_url['path'] );
										} else {
											$seopress_image_loc = '<![CDATA[' . $url . ']]>';
											$seopress_image_loc = sprintf( '<![CDATA[%s]]>', $url );
										}

										$seopress_url['images'][] = array(
											'src' => $seopress_image_loc,
										);

										// Build up the template.
										$sitemap_data .= sprintf( "\n<image:image>\n<image:loc>%s</image:loc>", $seopress_image_loc );

										$sitemap_data .= "\n</image:image>";
									}
								}
							}
						}
					}

					// WooCommerce img.
					if ( ! empty( $product ) && is_object( $product ) && ! empty( $product_img ) ) {
						// Only the IDs that still resolve to an image: a gallery keeps
						// the IDs of attachments deleted from the Media Library, and
						// those used to be published as an empty <image:loc>. See #1951.
						foreach ( seopress_sitemap_attachment_image_urls( $product_img ) as $product_image_url ) {
							$seopress_image_loc = '<![CDATA[' . esc_attr( wp_filter_nohtml_kses( $product_image_url ) ) . ']]>';

							$seopress_url['images'][] = array(
								'src' => $seopress_image_loc,
							);

							// Build up the template.

							$sitemap_data .= sprintf( "\n<image:image>\n<image:loc>%s</image:loc>", $seopress_image_loc );

							$sitemap_data .= "\n</image:image>";
						}
					}
					// Post thumbnail.
					if ( ! empty( $post_thumbnail ) ) {
						$seopress_image_loc = '<![CDATA[' . $post_thumbnail . ']]>';

						$seopress_url['images'][] = array(
							'src' => $seopress_image_loc,
						);

						// Build up the template.
						$sitemap_data .= sprintf( "\n<image:image>\n<image:loc>%s</image:loc>", $seopress_image_loc );

						$sitemap_data .= "\n</image:image>";
					}
				}

				// Gallery blocks rendered on the server (Kadence Advanced Gallery):
				// their images are in the block attributes, not in the content.
				// Listed last, without the images this post already lists. See #2353.
				if ( null !== $seopress_gallery_images ) {
					foreach ( $seopress_gallery_images->get_image_urls( $post->ID, wp_list_pluck( $seopress_url['images'], 'src' ) ) as $gallery_image_url ) {
						$seopress_image_loc = '<![CDATA[' . esc_attr( wp_filter_nohtml_kses( $gallery_image_url ) ) . ']]>';

						$seopress_url['images'][] = array(
							'src' => $seopress_image_loc,
						);

						$sitemap_data .= sprintf( "\n<image:image>\n<image:loc>%s</image:loc>", $seopress_image_loc );

						$sitemap_data .= "\n</image:image>";
					}
				}

				$sitemap_data = apply_filters( 'seopress_sitemaps_single_img', $sitemap_data, $post );
			}
		}
		$sitemap_data .= '</url>';
	}

	echo apply_filters( 'seopress_sitemaps_url', $sitemap_data, $seopress_url ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Filtered markup, third parties are expected to return HTML.
}

$seopress_post_batches->release();

wp_reset_postdata();
?>
</urlset>
