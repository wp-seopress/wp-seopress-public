<?php // phpcs:ignore

namespace SEOPress\Services\HTMLSitemap;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use SEOPress\Services\Options\SitemapOption;

/**
 * HTMLSitemapService
 */
class HTMLSitemapService {
	/**
	 * The sitemap option.
	 *
	 * @var SitemapOption
	 */
	private $sitemap_option;

	/**
	 * The constructor.
	 *
	 * @param SitemapOption $sitemap_option The sitemap option.
	 */
	public function __construct( SitemapOption $sitemap_option ) {
		$this->sitemap_option = $sitemap_option;
	}

	/**
	 * The init function.
	 *
	 * @return void
	 */
	public function init() {
		if ( '1' === $this->sitemap_option->getHtmlEnable() ) {
			add_action( 'wp', array( $this, 'display' ) );
			add_shortcode( 'seopress_html_sitemap', array( $this, 'renderSitemap' ) );
		}
	}

	/**
	 * The display function.
	 *
	 * @return void
	 */
	public function display() {
		$html_mapping = $this->sitemap_option->getHtmlMapping();
		if ( ! empty( $html_mapping ) ) {
			if ( is_page( explode( ',', $html_mapping ) ) ) {
				add_filter( 'the_content', array( $this, 'renderSitemap' ) );
			}
		}
	}

	/**
	 * The renderSitemap function.
	 *
	 * @param string $html The html.
	 *
	 * @return string
	 */
	public function renderSitemap( $html = '' ) { // phpcs:ignore -- TODO: check if method is outside this class before renaming.
		$atts = shortcode_atts(
			array(
				'cpt'        => '',
				'terms_only' => false,
			),
			$html,
			'[seopress_html_sitemap]'
		);

		$product_cat_slug = apply_filters( 'seopress_sitemaps_html_product_cat_slug', 'product_cat' );

		$exclude_option = $this->sitemap_option->getHtmlExclude() ?: ''; // phpcs:ignore
		$order_option   = $this->sitemap_option->getHtmlOrder() ?: ''; // phpcs:ignore
		$orderby_option = $this->sitemap_option->getHtmlOrderBy() ?: ''; // phpcs:ignore

		$html = '';

		if ( ! empty( $this->sitemap_option->getPostTypesList() ) ) {
			$post_types_list = $this->sitemap_option->getPostTypesList();

			// Unchecking a post type on the settings screen stores it as
			// array( 'include' => '' ) rather than dropping the entry, so the
			// option keeps listing every post type it knows about. The loop
			// below only tested `! empty( $cpt_value )`, which such an entry
			// passes, so the HTML sitemap listed post types the user had
			// explicitly excluded. Keep only the ones actually included.
			$post_types_list = array_filter(
				(array) $post_types_list,
				static function ( $cpt_value ) {
					return is_array( $cpt_value ) && ! empty( $cpt_value['include'] );
				}
			);

			if ( isset( $post_types_list['page'] ) ) {
				$post_types_list = array( 'page' => $post_types_list['page'] ) + $post_types_list;
			}

			if ( ! empty( $atts['cpt'] ) ) {
				// The attribute comes from post content, so any author picks
				// the post types. Only those a visitor may browse are listed:
				// a non-public type such as WooCommerce coupons (whose titles
				// are the codes) must not be printed on a page.
				$post_types_list = array();
				foreach ( array_map( 'trim', explode( ',', (string) $atts['cpt'] ) ) as $value ) {
					if ( '' !== $value && post_type_exists( $value ) && is_post_type_viewable( $value ) ) {
						$post_types_list[ $value ] = array( 'include' => '1' );
					}
				}
			}

			$post_types_list = apply_filters( 'seopress_sitemaps_html_cpt', $post_types_list );

			// The cpt shortcode attribute and the filter above bypass
			// getPostTypesList(): strip SEOPress internal post types again so a
			// shortcode like [seopress_html_sitemap cpt="seopress_404"] can never
			// expose them.
			foreach ( SitemapOption::INTERNAL_POST_TYPES as $internal_post_type ) {
				unset( $post_types_list[ $internal_post_type ] );
			}

			// Same bypass, same fix for post types nothing registers any more:
			// getPostTypesList() drops them, but a block or shortcode naming one
			// explicitly (e.g. after the plugin that registered it was removed)
			// would still list its orphaned posts, whose permalinks 404.
			foreach ( array_keys( (array) $post_types_list ) as $post_type ) {
				if ( ! post_type_exists( $post_type ) ) {
					unset( $post_types_list[ $post_type ] );
				}
			}

			// Nothing left to list: emit nothing rather than an empty wrapper.
			if ( empty( $post_types_list ) ) {
				return $html;
			}

			$html .= '<div class="wrap-html-sitemap sp-html-sitemap">';

			foreach ( $post_types_list as $cpt_key => $cpt_value ) {
				if ( ! empty( $cpt_value ) ) {
					$html .= '<div class="sp-wrap-cpt">';
				}

				$obj     = get_post_type_object( $cpt_key );
				$heading = strlen( $html );
				$archive = '';
				if ( $obj ) {
					// Filtered before the hook: callbacks may return any markup, an inline SVG for instance.
					$cpt_name = apply_filters( 'seopress_sitemaps_html_cpt_name', wp_kses_post( $obj->labels->name ), $obj->name );
					$html    .= '<h2 class="sp-cpt-name">' . $cpt_name . '</h2>';

					// Add archive link if post type has archives enabled.
					if ( $this->hasPostTypeArchive( $cpt_key ) ) {
						$archive = $this->renderArchiveLink( $cpt_key, $obj );
						$html   .= $archive;
					}
				}
				$content = strlen( $html );

				foreach ( $cpt_value as $_cpt_key => $_cpt_value ) {
					if ( '1' === $_cpt_value ) {
						$args           = $this->getQueryArgs( $cpt_key, $exclude_option, $order_option, $orderby_option );
						$args_cat_query = $this->getCategoryQueryArgs( $exclude_option );

						$cats = $this->getCategories( $cpt_key, $args_cat_query, $product_cat_slug );

						// Check if we should only display terms.
						$display_terms_only = apply_filters( 'seopress_sitemaps_html_display_terms_only', $atts['terms_only'], $cpt_key );

						if ( is_array( $cats ) && ! empty( $cats ) ) {
							if ( $display_terms_only ) {
								$html .= $this->renderTermsOnly( $cats, $cpt_key );
							} elseif ( '1' !== $this->sitemap_option->getHtmlNoHierarchy() ) {
								$html .= $this->renderHierarchicalSitemap( $cats, $cpt_key, $args, $product_cat_slug );
							} else {
								$html .= $this->renderFlatSitemap( $cpt_key, $args );
							}
						} else {
							$html .= $this->renderFlatSitemap( $cpt_key, $args );
						}
					}
				}

				// A noindex post type may have nothing to list: no heading alone.
				if ( '' === $archive && strlen( $html ) === $content && \SEOPress\Helpers\NoIndexPostTypes::is_excluded( $cpt_key ) ) {
					$html = substr( $html, 0, $heading );
				}

				if ( ! empty( $cpt_value ) ) {
					$html .= '</div>';
				}
			}

			$html .= '</div>';
		}

		return $this->neutralizeShortcodes( $html );
	}

	/**
	 * Encode the square brackets so no listed title or name runs as a shortcode.
	 *
	 * The sitemap is printed inside the_content, from its own filter or from the
	 * block, before WordPress runs do_shortcode() on the result. Titles may come
	 * from users who cannot publish shortcodes, such as forum participants.
	 *
	 * The leading zero matters: unescape_invalid_shortcodes() turns &#91; back
	 * into a bracket at the end of do_shortcode(), but leaves &#091; alone. A
	 * title already holding &#91; gets the same treatment.
	 *
	 * @param string $html The sitemap markup.
	 *
	 * @return string
	 */
	private function neutralizeShortcodes( $html ) { // phpcs:ignore -- Same naming as the other methods of this class.
		return str_replace( array( '[', ']', '&#91;', '&#93;' ), array( '&#091;', '&#093;', '&#091;', '&#093;' ), $html );
	}

	/**
	 * The renderTermsOnly function.
	 *
	 * @param array  $terms The terms.
	 * @param string $cpt_key The cpt key.
	 *
	 * @return string
	 */
	private function renderTermsOnly( $terms, $cpt_key ) { // phpcs:ignore -- TODO: check if method is outside this class before renaming.
		$html  = '<div class="sp-wrap-terms">';
		$html .= '<ul class="sp-list-terms">';

		foreach ( $terms as $term ) {
			if ( ! is_wp_error( $term ) && is_object( $term ) ) {
				$term_name = apply_filters( 'seopress_sitemaps_html_term_name', $term->name, $term );
				$term_url  = get_term_link( $term );

				if ( ! is_wp_error( $term_url ) ) {
					$html .= sprintf(
						'<li class="sp-term-item"><a href="%s">%s</a></li>',
						esc_url( $term_url ),
						esc_html( $term_name )
					);
				}
			}
		}

		$html .= '</ul>';
		$html .= '</div>';

		return apply_filters( 'seopress_sitemaps_html_terms_output', $html, $terms, $cpt_key );
	}

	/**
	 * The hasPostTypeArchive function.
	 *
	 * @param string $post_type The post type.
	 *
	 * @return bool
	 */
	private function hasPostTypeArchive( $post_type ) { // phpcs:ignore -- TODO: check if method is outside this class before renaming.
		$post_type_obj = get_post_type_object( $post_type );
		return $post_type_obj && $post_type_obj->has_archive;
	}

	/**
	 * The renderArchiveLink function.
	 *
	 * @param string $post_type The post type.
	 * @param object $post_type_obj The post type object.
	 *
	 * @return string
	 */
	private function renderArchiveLink( $post_type, $post_type_obj ) { // phpcs:ignore -- TODO: check if method is outside this class before renaming.
		if ( '1' === $this->sitemap_option->getHtmlPostTypeArchive() ) {
			return '';
		}

		$archive_url = get_post_type_archive_link( $post_type );
		if ( ! $archive_url ) {
			return '';
		}

		$archive_label = sprintf(
			/* translators: %s: post type archive label */
			__( 'View all %s', 'wp-seopress' ),
			strtolower( $post_type_obj->labels->name )
		);

		return sprintf(
			'<div class="sp-archive-link"><a href="%s">%s</a></div>',
			esc_url( $archive_url ),
			esc_html( $archive_label )
		);
	}

	/**
	 * The getQueryArgs function.
	 *
	 * @param string $cpt_key The cpt key.
	 * @param string $exclude_option The exclude option.
	 * @param string $order_option The order option.
	 * @param string $orderby_option The orderby option.
	 *
	 * @return array
	 */
	private function getQueryArgs( $cpt_key, $exclude_option, $order_option, $orderby_option ) { // phpcs:ignore -- TODO: check if method is outside this class before renaming.
		$args = array(
			'posts_per_page'   => 1000,
			'order'            => $order_option,
			'orderby'          => $orderby_option,
			'post_type'        => $cpt_key,
			'post_status'      => 'publish',
			// Exclude password-protected posts: they are not meant to be
			// publicly listed, which is what the HTML sitemap does. Still
			// filterable through seopress_sitemaps_html_query.
			'has_password'     => false,
			'meta_query'       => array(
				'relation' => 'OR',
				array(
					'key'     => '_seopress_robots_index',
					'value'   => '',
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => '_seopress_robots_index',
					'value'   => 'yes',
					'compare' => '!=',
				),
			),
			'fields'           => 'ids',
			'exclude'          => $exclude_option,
			'suppress_filters' => false,
			'no_found_rows'    => true,
			'nopaging'         => true,
		);

		// A noindex post type only lists the posts set to index.
		return \SEOPress\Helpers\NoIndexPostTypes::restrict_query( $args, $cpt_key );
	}

	/**
	 * The getCategoryQueryArgs function.
	 *
	 * @param string $exclude_option The exclude option.
	 *
	 * @return array
	 */
	private function getCategoryQueryArgs( $exclude_option ) { // phpcs:ignore -- TODO: check if method is outside this class before renaming.
		return array(
			'orderby'          => 'name',
			'order'            => 'ASC',
			'meta_query'       => array(
				'relation' => 'OR',
				array(
					'key'     => '_seopress_robots_index',
					'value'   => '',
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => '_seopress_robots_index',
					'value'   => 'yes',
					'compare' => '!=',
				),
			),
			'exclude'          => $exclude_option,
			'suppress_filters' => false,
		);
	}

	/**
	 * The getCategories function.
	 *
	 * @param string $cpt_key The cpt key.
	 * @param array  $args_cat_query The args cat query.
	 * @param string $product_cat_slug The product cat slug.
	 *
	 * @return array
	 */
	private function getCategories( $cpt_key, $args_cat_query, $product_cat_slug ) { // phpcs:ignore -- TODO: check if method is outside this class before renaming.
		if ( 'post' === $cpt_key ) {
			$args_cat_query = apply_filters( 'seopress_sitemaps_html_cat_query', $args_cat_query );
			return get_categories( $args_cat_query );
		} elseif ( 'product' === $cpt_key ) {
			$args_cat_query             = apply_filters( 'seopress_sitemaps_html_product_cat_query', $args_cat_query );
			$args_cat_query['taxonomy'] = $product_cat_slug;
			return get_terms( $args_cat_query );
		}

		return apply_filters( 'seopress_sitemaps_html_hierarchical_terms_query', $cpt_key, $args_cat_query );
	}

	/**
	 * The renderHierarchicalSitemap function.
	 *
	 * @param array  $cats The cats.
	 * @param string $cpt_key The cpt key.
	 * @param array  $args The args.
	 * @param string $product_cat_slug The product cat slug.
	 *
	 * @return string
	 */
	private function renderHierarchicalSitemap( $cats, $cpt_key, $args, $product_cat_slug ) { // phpcs:ignore -- TODO: check if method is outside this class before renaming.
		$html = '<div class="sp-wrap-cats">';

		foreach ( $cats as $cat ) {
			if ( ! is_wp_error( $cat ) && is_object( $cat ) ) {
				$html .= '<div class="sp-wrap-cat">';
				$html .= '<h3 class="sp-cat-name"><a href="' . esc_url( get_term_link( $cat->term_id ) ) . '">' . esc_html( $cat->name ) . '</a></h3>';

				if ( 'post' === $cpt_key ) {
					unset( $args['cat'] );
					$args['cat'][] = $cat->term_id;
				} elseif ( 'product' === $cpt_key ) {
					unset( $args['tax_query'] );
					$args['tax_query'] = array(
						array(
							'taxonomy' => $product_cat_slug,
							'field'    => 'term_id',
							'terms'    => $cat->term_id,
						),
					);
				}

				if ( 'post' !== $cpt_key && 'product' !== $cpt_key ) {
					$args['tax_query'] = apply_filters( 'seopress_sitemaps_html_hierarchical_tax_query', $cpt_key, $cat, $args );
				}

				$html .= $this->renderFlatSitemap( $cpt_key, $args );
				$html .= '</div>';
			}
		}

		$html .= '</div>';
		return $html;
	}

	/**
	 * The renderFlatSitemap function.
	 *
	 * @param string $cpt_key The cpt key.
	 * @param array  $args The args.
	 *
	 * @return string
	 */
	private function renderFlatSitemap( $cpt_key, $args ) { // phpcs:ignore -- TODO: check if method is outside this class before renaming.
		$template = new HTMLSitemapTemplate( $this->sitemap_option );
		return $template->render( $cpt_key, $args );
	}
}
