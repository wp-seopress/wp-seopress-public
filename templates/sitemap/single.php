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
$offset = basename( (string) wp_parse_url( $request_uri, PHP_URL_PATH ), '.xml' );
$offset = preg_match_all( '/\d+/', $offset, $matches );
$offset = end( $matches[0] );

// Max posts per paginated sitemap.
$max = 1000;
$max = apply_filters( 'seopress_sitemaps_max_posts_per_sitemap', $max );

if ( isset( $offset ) && absint( $offset ) && '' !== $offset && 0 !== $offset ) {
	$offset = ( ( --$offset ) * $max );
} else {
	$offset = 0;
}

$home_url = home_url() . '/';

$home_url = apply_filters( 'seopress_sitemaps_home_url', $home_url );
echo '<?xml version="1.0" encoding="UTF-8"?>';
echo seopress_sitemaps_stylesheet_pi( 'post_type' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Processing instruction, its type and href escaped when built.

$urlset = '<urlset xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xsi:schemaLocation="http://www.sitemaps.org/schemas/sitemap/0.9 http://www.sitemaps.org/schemas/sitemap/0.9/sitemap.xsd" xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">';

echo apply_filters( 'seopress_sitemaps_urlset', $urlset ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Filtered markup, third parties are expected to return HTML.

// Archive link.
if ( get_post_type_archive_link( $path ) && 0 === $offset ) {
	if ( ! function_exists( 'seopress_get_service' ) ) {
		return;
	}
	if ( '1' !== seopress_get_service( 'TitleOption' )->getTitlesCptNoIndexByPath( $path ) ) {
		$sitemap_url   = '';
		$archive_links = array();

		/**
		 * Queue an archive link, unless the page standing in for that archive
		 * asks to stay out of the sitemaps.
		 *
		 * The archive of `post` is the static Posts page and the archive of
		 * `product` is the WooCommerce shop page. Both are ordinary pages whose
		 * per-page noindex checkbox promises an exclusion from the XML and HTML
		 * sitemaps, while the setting checked above is the global "noindex" of
		 * the post type and never looks at them. The Posts page is also left
		 * out while it is not published.
		 *
		 * @param string   $link    Archive URL.
		 * @param int|null $page_id Page behind that URL when the caller already
		 *                          resolved it, a translation for instance.
		 *                          Resolved from the current language otherwise.
		 */
		$seopress_queue_archive_link = function ( $link, $page_id = null ) use ( $path, &$archive_links ) {
			if ( empty( $link ) || is_wp_error( $link ) ) {
				return;
			}

			if ( null === $page_id ) {
				$page_id = seopress_sitemap_get_archive_page_id( $path );
			}

			if ( seopress_sitemap_is_page_noindex( $page_id ) ) {
				return;
			}

			// The posts index of a static front page only has the address of the
			// Posts page, a `?page_id=` URL while that page is not published.
			// WooCommerce serves the shop archive on its own rewrite rule whatever
			// the status of the shop page, so `product` keeps its link.
			if ( 'post' === $path && seopress_sitemap_is_page_unpublished( $page_id ) ) {
				return;
			}

			// The archive of a post type without rewrite is a query-string URL,
			// where a trailing slash would end up in the parameter value.
			if ( false === strpos( $link, '?' ) ) {
				$link = user_trailingslashit( $link );
			}

			$archive_links[] = htmlspecialchars( seopress_sitemap_xml_clean( urldecode( $link ) ), ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401 );
		};

		// WPML Workaround.
		if ( class_exists( 'SitePress' ) ) {
			if ( 2 != apply_filters( 'wpml_setting', false, 'language_negotiation_type' ) ) {
				$original_language = apply_filters( 'wpml_current_language', null );
				$language_list     = apply_filters( 'wpml_active_languages', null, 'orderby=id&order=desc' );

				if ( ! empty( $language_list ) ) {
					foreach ( $language_list as $key => $language_infos ) {
						if ( $original_language !== $language_infos['language_code'] ) {

							// Switch Language. Closed with the token below rather
							// than by naming the language we came from: on WPML
							// 5.0 a language code only opens a scope, so restoring
							// by name would stack a pair of them per language and
							// never come back.
							$wpml_scope = seopress_wpml_open_language_switch( $language_infos['language_code'] );

							try {
								if ( is_plugin_active( 'woocommerce/woocommerce.php' ) && 'product' === $path ) {
									if ( function_exists( 'wc_get_page_id' ) ) {
										$shop_id = wc_get_page_id( 'shop' );

										$seopress_queue_archive_link( get_permalink( $shop_id ), $shop_id );
									}
								} else {
									$seopress_queue_archive_link( get_post_type_archive_link( $path ) );
								}
							} finally {
								// Restore language to the original.
								seopress_wpml_close_language_switch( $wpml_scope );
							}
						}
					}
				}
			}
		}

		// Polylang support.
		$polylang_handled = false;
		if ( function_exists( 'PLL' )
			&& function_exists( 'pll_current_language' )
			&& function_exists( 'pll_is_translated_post_type' )
			&& pll_is_translated_post_type( $path )
			&& ( is_plugin_active( 'polylang/polylang.php' ) || is_plugin_active( 'polylang-pro/polylang.php' ) )
		) {
			$pll_options     = PLL()->options;
			$is_multi_domain = isset( $pll_options['force_lang'] ) && $pll_options['force_lang'] >= 2;

			if ( $is_multi_domain ) {
				// Multi-domain / subdomain: each host has its own sitemap,
				// only include the current language archive link.
				$pll_current_lang = pll_current_language();

				if ( ! empty( $pll_current_lang ) ) {
					$polylang_handled  = true;
					$localized_archive = '';
					$localized_page_id = null;

					if ( is_plugin_active( 'woocommerce/woocommerce.php' ) && 'product' === $path && function_exists( 'wc_get_page_id' ) ) {
						$shop_id = wc_get_page_id( 'shop' );

						if ( $shop_id && function_exists( 'pll_get_post' ) ) {
							$translated_shop_id = pll_get_post( $shop_id, $pll_current_lang );

							if ( $translated_shop_id ) {
								$localized_archive = get_permalink( $translated_shop_id );
								$localized_page_id = $translated_shop_id;
							}
						}
					} else {
						$localized_archive = get_post_type_archive_link( $path );
					}

					// Replace default home URL with the current language home URL
					// so the domain is correct in multi-domain setups.
					if ( ! empty( $localized_archive ) && function_exists( 'pll_home_url' ) ) {
						$default_home = untrailingslashit( get_option( 'home' ) );
						$lang_home    = untrailingslashit( pll_home_url( $pll_current_lang ) );

						if ( $default_home !== $lang_home ) {
							$localized_archive = str_replace( $default_home, $lang_home, $localized_archive );
						}
					}

					$seopress_queue_archive_link( $localized_archive, $localized_page_id );
				}
			} else {
				// Single-domain (directory mode): one sitemap contains all
				// languages, include archive links for every active language.
				$languages = PLL()->model->get_languages_list();

				if ( ! empty( $languages ) ) {
					$polylang_handled       = true;
					$previous_language_slug = pll_current_language();

					foreach ( $languages as $language ) {
						if ( ! $language->active ) {
							continue;
						}

						if ( function_exists( 'pll_switch_language' ) ) {
							pll_switch_language( $language->slug );
						} elseif ( isset( PLL()->curlang ) ) {
							PLL()->curlang = $language;
						}

						$localized_archive = '';
						$localized_page_id = null;

						if ( is_plugin_active( 'woocommerce/woocommerce.php' ) && 'product' === $path && function_exists( 'wc_get_page_id' ) ) {
							$shop_id = wc_get_page_id( 'shop' );

							if ( $shop_id && function_exists( 'pll_get_post' ) ) {
								$translated_shop_id = pll_get_post( $shop_id, $language->slug );

								if ( $translated_shop_id ) {
									$localized_archive = get_permalink( $translated_shop_id );
									$localized_page_id = $translated_shop_id;
								}
							}
						} else {
							$localized_archive = get_post_type_archive_link( $path );
						}

						$seopress_queue_archive_link( $localized_archive, $localized_page_id );
					}

					// Restore original language.
					if ( function_exists( 'pll_switch_language' ) && ! empty( $previous_language_slug ) ) {
						pll_switch_language( $previous_language_slug );
					}
				}
			}
		}

		// Fallback when Polylang is not handling this post type.
		if ( ! $polylang_handled ) {
			$seopress_queue_archive_link( get_post_type_archive_link( $path ) );
		}

		$archive_links = array_unique( $archive_links );

		foreach ( $archive_links as $loc ) {
			$seopress_url = array(
				'loc'    => $loc,
				'mod'    => '',
				'images' => array(),
			);
			$sitemap_url  = sprintf( "<url>\n<loc>%s</loc>\n</url>", $loc );

			$sitemap_url = apply_filters( 'seopress_sitemaps_no_archive_link', $sitemap_url, $path );

			echo apply_filters( 'seopress_sitemaps_url', $sitemap_url, $seopress_url ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Filtered markup, third parties are expected to return HTML.
		}
	}
}

remove_all_filters( 'pre_get_posts' );

$args = array(
	'posts_per_page' => $max,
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

$postslist = get_posts( $args );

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

// Galleries that keep their images in block attributes (Kadence Advanced
// Gallery), read once for the whole page so their attachments load a chunk at
// a time instead of one by one. See #2353.
$seopress_gallery_images = null;
if ( '1' === seopress_get_service( 'SitemapOption' )->imageIsEnable() ) {
	$seopress_gallery_images = new \SEOPress\Helpers\SitemapGalleryImages( $postslist );
}

foreach ( $postslist as $post ) {
	setup_postdata( $post );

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

if ( null !== $seopress_gallery_images ) {
	$seopress_gallery_images->release();
}

wp_reset_postdata();
?>
</urlset>
