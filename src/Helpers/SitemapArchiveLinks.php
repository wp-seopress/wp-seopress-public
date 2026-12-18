<?php
/**
 * Archive links listed in a post type sitemap.
 *
 * @package SEOPress\Helpers
 */

namespace SEOPress\Helpers;

defined( 'ABSPATH' ) || exit;

/**
 * Archive links of a post type sitemap: the post type archive, or the page
 * standing in for it, once per language on a multilingual site.
 *
 * The post type sitemap lists them before its posts, and the sitemap index
 * counts them, so the "Maximum URLs per sitemap" setting holds for every
 * file, the first one included. See #2405.
 *
 * @since 10.5.2
 */
class SitemapArchiveLinks {

	/**
	 * Archive links of a post type, escaped for the sitemap.
	 *
	 * @since 10.5.2
	 *
	 * @param string $path Post type.
	 *
	 * @return string[] Locations, without duplicates. Empty when the post type
	 *                  has no archive or its archive is set to noindex.
	 */
	public static function get( $path ) {
		$archive_links = array();

		if ( ! get_post_type_archive_link( $path ) || '1' === seopress_get_service( 'TitleOption' )->getTitlesCptNoIndexByPath( $path ) ) {
			return $archive_links;
		}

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

		return array_values( $archive_links );
	}
}
