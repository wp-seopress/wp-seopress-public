<?php
/**
 * Options Titles Metas
 *
 * @package Functions
 */

defined( 'ABSPATH' ) || exit( 'Please don&rsquo;t call the plugin directly. Thanks :)' );

require_once ABSPATH . 'wp-admin/includes/plugin.php';

/**
 * Resolve dynamic-variable placeholders (%%_cf_*%%, %%_ct_*%%, %%_ucf_*%%)
 * inside a title or description template against the given post.
 *
 * Mirrors the resolution that already runs inside the per-post-type and
 * per-taxonomy branches of seopress_titles_the_title() and
 * seopress_titles_the_description_content(), extracted so the homepage,
 * static-homepage, blog-page and "your latest posts" branches can call
 * the same logic without duplicating it. Without this, a template like
 * %%_cf_metadata_title%% set on the **Home** Title field is left as a
 * literal placeholder on a static homepage instead of being resolved
 * against post meta.
 *
 * @since 9.8.x
 *
 * @param string $template       The template string to resolve (typically
 *                               already passed through the basic-variable
 *                               str_replace pipeline).
 * @param int    $post_id        Post ID used to source post meta and
 *                               post-attached terms. Pass 0 to skip CF/CT
 *                               resolution; UCF still resolves against
 *                               the current author.
 * @param int    $excerpt_length Word limit applied to custom field values,
 *                               matching the surrounding code.
 * @return string Template with placeholders resolved.
 */
function seopress_resolve_dynamic_field_placeholders( $template, $post_id = 0, $excerpt_length = 30 ) {
	if ( '' === $template || null === $template ) {
		return (string) $template;
	}

	// Custom fields: %%_cf_<key>%% → post meta value.
	if ( $post_id ) {
		preg_match_all( '/%%_cf_(.*?)%%/', $template, $cf_matches );
		if ( ! empty( $cf_matches[0] ) ) {
			$cf_search  = array();
			$cf_replace = array();
			foreach ( $cf_matches[0] as $idx => $placeholder ) {
				$key          = $cf_matches[1][ $idx ];
				$cf_search[]  = $placeholder;
				$value        = wp_trim_words(
					esc_attr(
						stripslashes_deep(
							wp_filter_nohtml_kses(
								wp_strip_all_tags(
									strip_shortcodes( seopress_get_meta_tag_value( 'post', $post_id, $key ), true )
								)
							)
						)
					),
					$excerpt_length
				);
				$cf_replace[] = apply_filters( 'seopress_titles_custom_field', $value, $key );
			}
			$template = str_replace( $cf_search, $cf_replace, $template );
		}

		// Custom term taxonomies: %%_ct_<slug>%% → primary term name, else the first
		// attached one, through the same resolver and filters as the tag system.
		preg_match_all( '/%%_ct_(.*?)%%/', $template, $ct_matches );
		if ( ! empty( $ct_matches[0] ) ) {
			$ct_replace = array();
			foreach ( $ct_matches[1] as $slug ) {
				$ct_replace[] = \SEOPress\Tags\Custom\CustomTerm::resolve( $post_id, $slug );
			}
			$template = str_replace( $ct_matches[0], $ct_replace, $template );
		}
	}

	// User meta: %%_ucf_<key>%% → user meta value of the current author.
	preg_match_all( '/%%_ucf_(.*?)%%/', $template, $ucf_matches );
	if ( ! empty( $ucf_matches[0] ) ) {
		$ucf_search  = array();
		$ucf_replace = array();
		foreach ( $ucf_matches[0] as $idx => $placeholder ) {
			$key           = $ucf_matches[1][ $idx ];
			$ucf_search[]  = $placeholder;
			$value         = esc_attr( seopress_get_meta_tag_value( 'user', get_the_author_meta( 'ID' ), $key ) );
			$ucf_replace[] = apply_filters( 'seopress_titles_user_meta', $value, $key );
		}
		$template = str_replace( $ucf_search, $ucf_replace, $template );
	}

	return $template;
}

/**
 * Collapse the spaces a resolved title or description template leaves behind.
 *
 * A variable that resolves to nothing keeps the spaces around it: the
 * `%%post_title%% %%page%% %%sep%% %%sitetitle%%` template written by the
 * Rank Math and Yoast importers gives "About Us  | Site" on every page
 * below page 2. Empty custom fields, missing terms and a separator stored
 * with its own spaces do the same. Runs of spaces become one space and the
 * ends are trimmed. Only ASCII whitespace is touched, so a non-breaking
 * space or a multibyte character is never altered.
 *
 * @since 10.4.0
 *
 * @param string $value Resolved title or description.
 * @return string
 */
function seopress_collapse_template_whitespace( $value ) {
	if ( ! is_string( $value ) || '' === $value ) {
		return $value;
	}

	return trim( preg_replace( '/[ \t\r\n]+/', ' ', $value ), " \t\r\n" );
}

/**
 * THE Title Tag
 *
 * @return string
 */
function seopress_titles_the_title() {

	$variables = null;
	$variables = apply_filters( 'seopress_dyn_variables_fn', $variables );

	if ( ! is_array( $variables ) ) {
		return '';
	}

	$post                                     = $variables['post'] ?? null;
	$term                                     = $variables['term'] ?? null;
	$seopress_titles_title_template           = $variables['seopress_titles_title_template'] ?? '';
	$seopress_titles_description_template     = $variables['seopress_titles_description_template'] ?? '';
	$seopress_paged                           = $variables['seopress_paged'] ?? '';
	$the_author_meta                          = $variables['the_author_meta'] ?? '';
	$sep                                      = $variables['sep'] ?? '';
	$seopress_excerpt                         = $variables['seopress_excerpt'] ?? '';
	$post_category                            = $variables['post_category'] ?? '';
	$post_tag                                 = $variables['post_tag'] ?? '';
	$get_search_query                         = $variables['get_search_query'] ?? '';
	$woo_single_cat_html                      = $variables['woo_single_cat_html'] ?? '';
	$woo_single_tag_html                      = $variables['woo_single_tag_html'] ?? '';
	$woo_single_price                         = $variables['woo_single_price'] ?? '';
	$woo_single_price_exc_tax                 = $variables['woo_single_price_exc_tax'] ?? '';
	$woo_single_sku                           = $variables['woo_single_sku'] ?? '';
	$author_bio                               = $variables['author_bio'] ?? '';
	$seopress_get_the_excerpt                 = $variables['seopress_get_the_excerpt'] ?? '';
	$seopress_titles_template_variables_array = $variables['seopress_titles_template_variables_array'] ?? array();
	$seopress_titles_template_replace_array   = $variables['seopress_titles_template_replace_array'] ?? array();
	$seopress_excerpt_length                  = $variables['seopress_excerpt_length'] ?? '';
	$page_id                                  = get_option( 'page_for_posts' );
	// The WooCommerce Shop page shown as the products archive: its own values
	// are read from the page, not from the first product of the loop.
	$shop_page_id  = \SEOPress\Helpers\Metas\ShopPage::archive_id();
	$front_page_id = $shop_page_id ? $shop_page_id : ( isset( $post ) ? (int) $post->ID : 0 );

	if ( is_front_page() && is_home() && isset( $post ) && '' === get_post_meta( $post->ID, '_seopress_titles_title', true ) ) { // HOMEPAGE.
		if ( '' !== seopress_get_service( 'TitleOption' )->getHomeSiteTitle() ) {
			$seopress_titles_the_title = esc_attr( seopress_get_service( 'TitleOption' )->getHomeSiteTitle() );

			$seopress_titles_title_template = str_replace( $seopress_titles_template_variables_array, $seopress_titles_template_replace_array, $seopress_titles_the_title );
			$seopress_titles_title_template = seopress_resolve_dynamic_field_placeholders( $seopress_titles_title_template, isset( $post ) && $post ? (int) $post->ID : 0, $seopress_excerpt_length );
		}
	} elseif ( is_front_page() && $front_page_id && '' === get_post_meta( $front_page_id, '_seopress_titles_title', true ) && '' !== trim( (string) seopress_get_service( 'TitleOption' )->getHomeSiteTitle() ) ) { // STATIC HOMEPAGE.
		// With no Home template (empty or only spaces), the front page is a page like
		// any other: IS SINGULAR below, or SHOP PAGE for the WooCommerce Shop page.
		$seopress_titles_the_title = esc_attr( seopress_get_service( 'TitleOption' )->getHomeSiteTitle() );

		$seopress_titles_title_template = str_replace( $seopress_titles_template_variables_array, $seopress_titles_template_replace_array, $seopress_titles_the_title );
		$seopress_titles_title_template = seopress_resolve_dynamic_field_placeholders( $seopress_titles_title_template, $front_page_id, $seopress_excerpt_length );
	} elseif ( $shop_page_id && get_post_meta( $shop_page_id, '_seopress_titles_title', true ) ) { // SHOP PAGE.
		// Its own meta title, before the Products archive template, as any
		// page's own value comes before the template of its post type.
		$seopress_titles_the_title = esc_attr( get_post_meta( $shop_page_id, '_seopress_titles_title', true ) );

		list( $seopress_shop_variables, $seopress_shop_values ) = \SEOPress\Helpers\Metas\ShopPage::template_variables( $shop_page_id, $variables );

		$seopress_titles_title_template = str_replace( $seopress_shop_variables, $seopress_shop_values, $seopress_titles_the_title );
		$seopress_titles_title_template = seopress_resolve_dynamic_field_placeholders( $seopress_titles_title_template, $shop_page_id, $seopress_excerpt_length );
	} elseif ( is_home() && ! empty( get_post_meta( $page_id, '_seopress_titles_title', true ) ) ) { // BLOG PAGE.
		if ( get_post_meta( $page_id, '_seopress_titles_title', true ) ) { // IS METABOXE.
			$seopress_titles_the_title = esc_attr( get_post_meta( $page_id, '_seopress_titles_title', true ) );

			$seopress_titles_title_template = str_replace( $seopress_titles_template_variables_array, $seopress_titles_template_replace_array, $seopress_titles_the_title );
			$seopress_titles_title_template = seopress_resolve_dynamic_field_placeholders( $seopress_titles_title_template, (int) $page_id, $seopress_excerpt_length );
		}
	} elseif ( is_home() && ( 'posts' === get_option( 'show_on_front' ) ) ) { // YOUR LATEST POSTS.
		include_once ABSPATH . 'wp-admin/includes/plugin.php';
		if ( is_plugin_active( 'polylang/polylang.php' ) || is_plugin_active( 'polylang-pro/polylang.php' ) ) {
		}
		if ( '' !== seopress_get_service( 'TitleOption' )->getHomeSiteTitle() ) {
			$seopress_titles_the_title = esc_attr( seopress_get_service( 'TitleOption' )->getHomeSiteTitle() );

			$seopress_titles_title_template = str_replace( $seopress_titles_template_variables_array, $seopress_titles_template_replace_array, $seopress_titles_the_title );
			$seopress_titles_title_template = seopress_resolve_dynamic_field_placeholders( $seopress_titles_title_template, isset( $post ) && $post ? (int) $post->ID : 0, $seopress_excerpt_length );
		}
	} elseif ( function_exists( 'bp_is_group' ) && bp_is_group() ) {
		if ( '' !== seopress_get_service( 'TitleOption' )->getTitleBpGroups() ) {
			$seopress_titles_the_title = esc_attr( seopress_get_service( 'TitleOption' )->getTitleBpGroups() );

			$seopress_titles_title_template = str_replace( $seopress_titles_template_variables_array, $seopress_titles_template_replace_array, $seopress_titles_the_title );
		}
	} elseif ( is_singular() && ! empty( $post ) ) { // IS SINGULAR.
		// IS BUDDYPRESS ACTIVITY PAGE.
		if ( function_exists( 'bp_is_current_component' ) && true === bp_is_current_component( 'activity' ) ) {
			$post->ID = buddypress()->pages->activity->id;
		}
		// IS BUDDYPRESS MEMBERS PAGE.
		if ( function_exists( 'bp_is_current_component' ) && true === bp_is_current_component( 'members' ) ) {
			$post->ID = buddypress()->pages->members->id;
		}

		// IS BUDDYPRESS GROUPS PAGE.
		if ( function_exists( 'bp_is_current_component' ) && true === bp_is_current_component( 'groups' ) ) {
			$post->ID = buddypress()->pages->groups->id;
		}

		if ( get_post_meta( $post->ID, '_seopress_titles_title', true ) ) { // IS METABOXE.
			$seopress_titles_the_title = esc_attr( get_post_meta( $post->ID, '_seopress_titles_title', true ) );

			preg_match_all( '/%%_cf_(.*?)%%/', $seopress_titles_the_title, $matches ); // custom fields.

			if ( ! empty( $matches ) ) {
				$seopress_titles_cf_template_variables_array = array();
				$seopress_titles_cf_template_replace_array   = array();

				foreach ( $matches['0'] as $key => $value ) {
					$seopress_titles_cf_template_variables_array[] = $value;
				}

				foreach ( $matches['1'] as $key => $value ) {
					$custom_field                                = wp_trim_words( esc_attr( stripslashes_deep( wp_filter_nohtml_kses( wp_strip_all_tags( strip_shortcodes( seopress_get_meta_tag_value( 'post', $post->ID, $value ), true ) ) ) ) ), $seopress_excerpt_length );
					$seopress_titles_cf_template_replace_array[] = apply_filters( 'seopress_titles_custom_field', $custom_field, $value );
				}
			}

			preg_match_all( '/%%_ct_(.*?)%%/', $seopress_titles_the_title, $matches2 ); // custom terms taxonomy.

			if ( ! empty( $matches2 ) ) {
				$seopress_titles_ct_template_variables_array = array();
				$seopress_titles_ct_template_replace_array   = array();

				foreach ( $matches2['0'] as $key => $value ) {
					$seopress_titles_ct_template_variables_array[] = $value;
				}

				foreach ( $matches2['1'] as $key => $value ) {
					// One entry per placeholder, always. str_replace() pairs the
					// two arrays positionally, so skipping a taxonomy with no
					// term here used to move every later value onto a
					// placeholder that was not its own: a page with no service
					// but a location and a county published "Top-Rated
					// Bracknell near Berkshire,". An empty slot is the correct
					// answer; a neighbour's value is not.
					// CustomTerm::resolve() always returns one, with every
					// filter of the variable applied.
					$seopress_titles_ct_template_replace_array[] = \SEOPress\Tags\Custom\CustomTerm::resolve( $post, $value );
				}
			}

			preg_match_all( '/%%_ucf_(.*?)%%/', $seopress_titles_the_title, $matches3 ); // user meta.

			if ( ! empty( $matches3 ) ) {
				$seopress_titles_ucf_template_variables_array = array();
				$seopress_titles_ucf_template_replace_array   = array();

				foreach ( $matches3['0'] as $key => $value ) {
					$seopress_titles_ucf_template_variables_array[] = $value;
				}

				foreach ( $matches3['1'] as $key => $value ) {
					$user_meta                                    = esc_attr( seopress_get_meta_tag_value( 'user', get_the_author_meta( 'ID' ), $value ) );
					$seopress_titles_ucf_template_replace_array[] = apply_filters( 'seopress_titles_user_meta', $user_meta, $value );
				}
			}

			// Default.
			$seopress_titles_title_template = str_replace( $seopress_titles_template_variables_array, $seopress_titles_template_replace_array, $seopress_titles_the_title );

			// Custom fields.
			if ( ! empty( $matches ) && ! empty( $seopress_titles_cf_template_variables_array ) && ! empty( $seopress_titles_cf_template_replace_array ) ) {
				$seopress_titles_title_template = str_replace( $seopress_titles_cf_template_variables_array, $seopress_titles_cf_template_replace_array, $seopress_titles_title_template );
			}

			// Custom terms taxonomy.
			if ( ! empty( $matches2 ) && ! empty( $seopress_titles_ct_template_variables_array ) && ! empty( $seopress_titles_ct_template_replace_array ) ) {
				$seopress_titles_title_template = str_replace( $seopress_titles_ct_template_variables_array, $seopress_titles_ct_template_replace_array, $seopress_titles_title_template );
			}

			// User meta.
			if ( ! empty( $matches3 ) && ! empty( $seopress_titles_ucf_template_variables_array ) && ! empty( $seopress_titles_ucf_template_replace_array ) ) {
				$seopress_titles_title_template = str_replace( $seopress_titles_ucf_template_variables_array, $seopress_titles_ucf_template_replace_array, $seopress_titles_title_template );
			}
		} else { // DEFAULT GLOBAL.
			$seopress_titles_single_titles_option = null !== $post ? esc_attr( seopress_get_service( 'TitleOption' )->getSingleCptTitle( $post->ID ) ) : '';

			preg_match_all( '/%%_cf_(.*?)%%/', $seopress_titles_single_titles_option, $matches ); // custom fields.

			if ( ! empty( $matches ) ) {
				$seopress_titles_cf_template_variables_array = array();
				$seopress_titles_cf_template_replace_array   = array();

				foreach ( $matches['0'] as $key => $value ) {
					$seopress_titles_cf_template_variables_array[] = $value;
				}

				foreach ( $matches['1'] as $key => $value ) {
					$seopress_titles_cf_template_replace_array[] = wp_trim_words( esc_attr( stripslashes_deep( wp_filter_nohtml_kses( wp_strip_all_tags( strip_shortcodes( seopress_get_meta_tag_value( 'post', $post->ID, $value ), true ) ) ) ) ), $seopress_excerpt_length );
				}
			}

			preg_match_all( '/%%_ct_(.*?)%%/', $seopress_titles_single_titles_option, $matches2 ); // custom terms taxonomy.

			if ( ! empty( $matches2 ) ) {
				$seopress_titles_ct_template_variables_array = array();
				$seopress_titles_ct_template_replace_array   = array();

				foreach ( $matches2['0'] as $key => $value ) {
					$seopress_titles_ct_template_variables_array[] = $value;
				}

				foreach ( $matches2['1'] as $key => $value ) {
					// One entry per placeholder, always. str_replace() pairs the
					// two arrays positionally, so skipping a taxonomy with no
					// term here used to move every later value onto a
					// placeholder that was not its own: a page with no service
					// but a location and a county published "Top-Rated
					// Bracknell near Berkshire,". An empty slot is the correct
					// answer; a neighbour's value is not.
					// CustomTerm::resolve() always returns one, with every
					// filter of the variable applied.
					$seopress_titles_ct_template_replace_array[] = \SEOPress\Tags\Custom\CustomTerm::resolve( $post, $value );
				}
			}

			preg_match_all( '/%%_ucf_(.*?)%%/', $seopress_titles_single_titles_option, $matches3 ); // user meta.

			if ( ! empty( $matches3 ) ) {
				$seopress_titles_ucf_template_variables_array = array();
				$seopress_titles_ucf_template_replace_array   = array();

				foreach ( $matches3['0'] as $key => $value ) {
					$seopress_titles_ucf_template_variables_array[] = $value;
				}

				foreach ( $matches3['1'] as $key => $value ) {
					$seopress_titles_ucf_template_replace_array[] = esc_attr( seopress_get_meta_tag_value( 'user', get_the_author_meta( 'ID' ), $value ) );
				}
			}

			// Default.
			$seopress_titles_title_template = str_replace( $seopress_titles_template_variables_array, $seopress_titles_template_replace_array, $seopress_titles_single_titles_option );

			// Custom fields.
			if ( ! empty( $matches ) && ! empty( $seopress_titles_cf_template_variables_array ) && ! empty( $seopress_titles_cf_template_replace_array ) ) {
				$seopress_titles_title_template = str_replace( $seopress_titles_cf_template_variables_array, $seopress_titles_cf_template_replace_array, $seopress_titles_title_template );
			}

			// Custom terms taxonomy.
			if ( ! empty( $matches2 ) && ! empty( $seopress_titles_ct_template_variables_array ) && ! empty( $seopress_titles_ct_template_replace_array ) ) {
				$seopress_titles_title_template = str_replace( $seopress_titles_ct_template_variables_array, $seopress_titles_ct_template_replace_array, $seopress_titles_title_template );
			}

			// User meta.
			if ( ! empty( $matches3 ) && ! empty( $seopress_titles_ucf_template_variables_array ) && ! empty( $seopress_titles_ucf_template_replace_array ) ) {
				$seopress_titles_title_template = str_replace( $seopress_titles_ucf_template_variables_array, $seopress_titles_ucf_template_replace_array, $seopress_titles_title_template );
			}
		}
	} elseif ( is_post_type_archive() && ! is_search() && ! is_tax() && seopress_get_service( 'TitleOption' )->getArchivesCPTTitle() ) { // IS POST TYPE ARCHIVE (!is_tax required for TEC, !is_search required for WC search box).
		$seopress_titles_archive_titles_option = esc_attr( seopress_get_service( 'TitleOption' )->getArchivesCPTTitle() );

		$seopress_titles_title_template = str_replace( $seopress_titles_template_variables_array, $seopress_titles_template_replace_array, $seopress_titles_archive_titles_option );
	} elseif ( is_tax() || is_category() || is_tag() ) { // IS TAX.
		$seopress_titles_tax_titles_option = seopress_get_service( 'TitleOption' )->getTaxTitle();
		if ( empty( $seopress_titles_tax_titles_option ) ) {
			$seopress_titles_tax_titles_option = \SEOPress\Constants\MetasDefaultValues::getTermTitleValue();
		}
		$seopress_titles_tax_titles_option = esc_attr( $seopress_titles_tax_titles_option );

		// The query flags can be set on a term archive without a queried term (custom queries, deleted terms...).
		$queried_object = get_queried_object();
		$term_id        = $queried_object instanceof WP_Term ? $queried_object->term_id : 0;

		if ( $term_id && get_term_meta( $term_id, '_seopress_titles_title', true ) ) {
			$seopress_titles_title_template = esc_attr( get_term_meta( $term_id, '_seopress_titles_title', true ) );
			$seopress_titles_title_template = str_replace( $seopress_titles_template_variables_array, $seopress_titles_template_replace_array, $seopress_titles_title_template );
		} else {
			$seopress_titles_title_template = str_replace( $seopress_titles_template_variables_array, $seopress_titles_template_replace_array, $seopress_titles_tax_titles_option );
		}

		preg_match_all( '/%%_cf_(.*?)%%/', $seopress_titles_title_template, $matches ); // custom fields.

		if ( ! empty( $matches ) ) {
			$seopress_titles_cf_template_variables_array = array();
			$seopress_titles_cf_template_replace_array   = array();

			foreach ( $matches['0'] as $key => $value ) {
				$seopress_titles_cf_template_variables_array[] = $value;
			}

			foreach ( $matches['1'] as $key => $value ) {
				$seopress_titles_cf_template_replace_array[] = wp_trim_words( esc_attr( stripslashes_deep( wp_filter_nohtml_kses( wp_strip_all_tags( strip_shortcodes( $term_id ? seopress_get_meta_tag_value( 'term', $term_id, $value ) : '', true ) ) ) ) ), $seopress_excerpt_length );
			}
		}

		// Custom fields.
		if ( ! empty( $matches ) && ! empty( $seopress_titles_cf_template_variables_array ) && ! empty( $seopress_titles_cf_template_replace_array ) ) {
			$seopress_titles_title_template = str_replace( $seopress_titles_cf_template_variables_array, $seopress_titles_cf_template_replace_array, $seopress_titles_title_template );
		}
	} elseif ( is_author() && seopress_get_service( 'TitleOption' )->getArchivesAuthorTitle() ) { // IS AUTHOR.
		$seopress_titles_archives_author_title_option = esc_attr( seopress_get_service( 'TitleOption' )->getArchivesAuthorTitle() );

		preg_match_all( '/%%_ucf_(.*?)%%/', $seopress_titles_archives_author_title_option, $matches ); // custom fields.

		if ( ! empty( $matches ) ) {
			$seopress_titles_cf_template_variables_array = array();
			$seopress_titles_cf_template_replace_array   = array();

			foreach ( $matches['0'] as $key => $value ) {
				$seopress_titles_cf_template_variables_array[] = $value;
			}

			foreach ( $matches['1'] as $key => $value ) {
				$seopress_titles_cf_template_replace_array[] = esc_attr( seopress_get_meta_tag_value( 'user', get_the_author_meta( 'ID' ), $value ) );
			}
		}

		// Default.
		$seopress_titles_title_template = esc_attr( seopress_get_service( 'TitleOption' )->getArchivesAuthorTitle() );

		// User meta.
		if ( ! empty( $matches ) && ! empty( $seopress_titles_cf_template_variables_array ) && ! empty( $seopress_titles_cf_template_replace_array ) ) {
			$seopress_titles_title_template = str_replace( $seopress_titles_cf_template_variables_array, $seopress_titles_cf_template_replace_array, $seopress_titles_title_template );
		}

		$seopress_titles_title_template = str_replace( $seopress_titles_template_variables_array, $seopress_titles_template_replace_array, $seopress_titles_title_template );
	} elseif ( is_date() && seopress_get_service( 'TitleOption' )->getTitleArchivesDate() ) { // IS DATE.
		$seopress_titles_archives_date_title_option = esc_attr( seopress_get_service( 'TitleOption' )->getTitleArchivesDate() );

		$seopress_titles_title_template = str_replace( $seopress_titles_template_variables_array, $seopress_titles_template_replace_array, $seopress_titles_archives_date_title_option );
	} elseif ( is_search() && seopress_get_service( 'TitleOption' )->getTitleArchivesSearch() ) { // IS SEARCH.
		$seopress_titles_archives_search_title_option = esc_attr( seopress_get_service( 'TitleOption' )->getTitleArchivesSearch() );

		$seopress_titles_title_template = str_replace( $seopress_titles_template_variables_array, $seopress_titles_template_replace_array, $seopress_titles_archives_search_title_option );
	} elseif ( is_404() && seopress_get_service( 'TitleOption' )->getTitleArchives404() ) { // IS 404.
		$seopress_titles_archives_404_title_option = esc_attr( seopress_get_service( 'TitleOption' )->getTitleArchives404() );

		$seopress_titles_title_template = str_replace( $seopress_titles_template_variables_array, $seopress_titles_template_replace_array, $seopress_titles_archives_404_title_option );
	}

	$seopress_titles_title_template = seopress_collapse_template_whitespace( $seopress_titles_title_template );

	// Hook on Title tag - 'seopress_titles_title'.
	if ( has_filter( 'seopress_titles_title' ) ) {
		$seopress_titles_title_template = apply_filters( 'seopress_titles_title', $seopress_titles_title_template );
	}

	// Return Title tag.
	return $seopress_titles_title_template;
}

if ( apply_filters( 'seopress_old_pre_get_document_title', true ) ) {
	$priority = apply_filters( 'seopress_titles_the_title_priority', 10 );
	add_filter( 'pre_get_document_title', 'seopress_titles_the_title', $priority );

	// Avoid TEC rewriting our title tag on Venue and Organizer pages.
	if ( is_plugin_active( 'the-events-calendar/the-events-calendar.php' ) ) {
		if (
			function_exists( 'tribe_is_event' ) && tribe_is_event() ||
			function_exists( 'tribe_is_venue' ) && tribe_is_venue() ||
			function_exists( 'tribe_is_organizer' ) && tribe_is_organizer()
			// function_exists('tribe_is_month') && tribe_is_month() && is_tax() ||
			// function_exists('tribe_is_upcoming') && tribe_is_upcoming() && is_tax() ||
			// function_exists('tribe_is_past') && tribe_is_past() && is_tax() ||
			// function_exists('tribe_is_week') && tribe_is_week() && is_tax() ||
			// function_exists('tribe_is_day') && tribe_is_day() && is_tax() ||
			// function_exists('tribe_is_map') && tribe_is_map() && is_tax() ||
			// function_exists('tribe_is_photo') && tribe_is_photo() && is_tax()
		) {
			add_filter( 'pre_get_document_title', 'seopress_titles_the_title', 20 );
		}
	}

	// Avoid Surecart rewriting our title tag.
	if ( is_plugin_active( 'surecart/surecart.php' ) ) {
		if ( is_singular( 'sc_product' ) ) {
			add_filter( 'pre_get_document_title', 'seopress_titles_the_title', 214748364 );
		}
	}
}

/**
 * The Meta Description.
 */
function seopress_titles_the_description_content() {
	$variables = null;
	$variables = apply_filters( 'seopress_dyn_variables_fn', $variables );

	if ( ! is_array( $variables ) ) {
		return '';
	}

	$post                                     = $variables['post'] ?? null;
	$term                                     = $variables['term'] ?? null;
	$seopress_titles_title_template           = $variables['seopress_titles_title_template'] ?? '';
	$seopress_titles_description_template     = $variables['seopress_titles_description_template'] ?? '';
	$seopress_paged                           = $variables['seopress_paged'] ?? '';
	$the_author_meta                          = $variables['the_author_meta'] ?? '';
	$sep                                      = $variables['sep'] ?? '';
	$seopress_excerpt                         = $variables['seopress_excerpt'] ?? '';
	$post_category                            = $variables['post_category'] ?? '';
	$post_tag                                 = $variables['post_tag'] ?? '';
	$post_thumbnail_url                       = $variables['post_thumbnail_url'] ?? '';
	$get_search_query                         = $variables['get_search_query'] ?? '';
	$woo_single_cat_html                      = $variables['woo_single_cat_html'] ?? '';
	$woo_single_tag_html                      = $variables['woo_single_tag_html'] ?? '';
	$woo_single_price                         = $variables['woo_single_price'] ?? '';
	$woo_single_price_exc_tax                 = $variables['woo_single_price_exc_tax'] ?? '';
	$woo_single_sku                           = $variables['woo_single_sku'] ?? '';
	$author_bio                               = $variables['author_bio'] ?? '';
	$seopress_get_the_excerpt                 = $variables['seopress_get_the_excerpt'] ?? '';
	$seopress_titles_template_variables_array = $variables['seopress_titles_template_variables_array'] ?? array();
	$seopress_titles_template_replace_array   = $variables['seopress_titles_template_replace_array'] ?? array();
	$seopress_excerpt_length                  = $variables['seopress_excerpt_length'] ?? '';
	$page_id                                  = get_option( 'page_for_posts' );
	// The WooCommerce Shop page shown as the products archive: its own values
	// are read from the page, not from the first product of the loop.
	$shop_page_id  = \SEOPress\Helpers\Metas\ShopPage::archive_id();
	$front_page_id = $shop_page_id ? $shop_page_id : ( isset( $post ) ? (int) $post->ID : 0 );

	if ( is_front_page() && is_home() && isset( $post ) && '' === get_post_meta( $post->ID, '_seopress_titles_desc', true ) ) { // HOMEPAGE.
		if ( '' !== seopress_get_service( 'TitleOption' )->getHomeDescriptionTitle() ) { // IS GLOBAL.
			$seopress_titles_the_description = esc_attr( seopress_get_service( 'TitleOption' )->getHomeDescriptionTitle() );

			$seopress_titles_description_template = str_replace( $seopress_titles_template_variables_array, $seopress_titles_template_replace_array, $seopress_titles_the_description );
			$seopress_titles_description_template = seopress_resolve_dynamic_field_placeholders( $seopress_titles_description_template, isset( $post ) && $post ? (int) $post->ID : 0, $seopress_excerpt_length );
		}
	} elseif ( is_front_page() && $front_page_id && '' === get_post_meta( $front_page_id, '_seopress_titles_desc', true ) && '' !== trim( (string) seopress_get_service( 'TitleOption' )->getHomeDescriptionTitle() ) ) { // STATIC HOMEPAGE.
		// With no Home template (empty or only spaces), the front page is a page like
		// any other: IS SINGLE below (Pages template, else the excerpt), or SHOP PAGE
		// for the WooCommerce Shop page.
		$seopress_titles_the_description = esc_attr( seopress_get_service( 'TitleOption' )->getHomeDescriptionTitle() );

		$seopress_titles_description_template = str_replace( $seopress_titles_template_variables_array, $seopress_titles_template_replace_array, $seopress_titles_the_description );
		$seopress_titles_description_template = seopress_resolve_dynamic_field_placeholders( $seopress_titles_description_template, $front_page_id, $seopress_excerpt_length );
		$seopress_titles_description_template = trim( $seopress_titles_description_template );

		// A Home template whose variables are all empty (%%tagline%% with no
		// tagline) falls back to the page excerpt, as any other page with no
		// description does. On the Shop page the excerpt at hand is the one of
		// the first product listed, not of the page: no fallback there.
		if ( '' === $seopress_titles_description_template && ! $shop_page_id && ! empty( $seopress_get_the_excerpt ) && apply_filters( 'seopress_titles_home_desc_fallback', true, $post ) ) {
			$seopress_titles_description_template = wp_trim_words( stripslashes_deep( wp_filter_nohtml_kses( $seopress_get_the_excerpt ) ), $seopress_excerpt_length );
		}
	} elseif ( $shop_page_id && get_post_meta( $shop_page_id, '_seopress_titles_desc', true ) ) { // SHOP PAGE.
		// Its own meta description, before the Products archive template, as
		// any page's own value comes before the template of its post type.
		$seopress_titles_the_description = esc_attr( get_post_meta( $shop_page_id, '_seopress_titles_desc', true ) );

		list( $seopress_shop_variables, $seopress_shop_values ) = \SEOPress\Helpers\Metas\ShopPage::template_variables( $shop_page_id, $variables );

		$seopress_titles_description_template = str_replace( $seopress_shop_variables, $seopress_shop_values, $seopress_titles_the_description );
		$seopress_titles_description_template = seopress_resolve_dynamic_field_placeholders( $seopress_titles_description_template, $shop_page_id, $seopress_excerpt_length );
	} elseif ( is_home() && ! empty( get_post_meta( $page_id, '_seopress_titles_desc', true ) ) ) { // BLOG PAGE.
		if ( get_post_meta( $page_id, '_seopress_titles_desc', true ) ) {
			$seopress_titles_the_description_meta = esc_html( get_post_meta( $page_id, '_seopress_titles_desc', true ) );
			$seopress_titles_the_description      = $seopress_titles_the_description_meta;

			$seopress_titles_description_template = str_replace( $seopress_titles_template_variables_array, $seopress_titles_template_replace_array, $seopress_titles_the_description );
			$seopress_titles_description_template = seopress_resolve_dynamic_field_placeholders( $seopress_titles_description_template, (int) $page_id, $seopress_excerpt_length );
		}
	} elseif ( is_home() && ( 'posts' === get_option( 'show_on_front' ) ) ) { // YOUR LATEST POSTS.
		if ( '' !== seopress_get_service( 'TitleOption' )->getHomeDescriptionTitle() ) { // IS GLOBAL.
			$seopress_titles_the_description = esc_attr( seopress_get_service( 'TitleOption' )->getHomeDescriptionTitle() );

			$seopress_titles_description_template = str_replace( $seopress_titles_template_variables_array, $seopress_titles_template_replace_array, $seopress_titles_the_description );
			$seopress_titles_description_template = seopress_resolve_dynamic_field_placeholders( $seopress_titles_description_template, isset( $post ) && $post ? (int) $post->ID : 0, $seopress_excerpt_length );
		}
	} elseif ( function_exists( 'bp_is_group' ) && bp_is_group() ) {
		if ( '' !== seopress_get_service( 'TitleOption' )->getBpGroupsDesc() ) {
			$seopress_titles_the_description = esc_attr( seopress_get_service( 'TitleOption' )->getBpGroupsDesc() );

			$seopress_titles_description_template = str_replace( $seopress_titles_template_variables_array, $seopress_titles_template_replace_array, $seopress_titles_the_description );
		}
	} elseif ( is_singular() && ! empty( $post ) ) { // IS SINGLE.
		if ( get_post_meta( $post->ID, '_seopress_titles_desc', true ) ) { // IS METABOXE.
			$seopress_titles_the_description = esc_attr( get_post_meta( $post->ID, '_seopress_titles_desc', true ) );

			preg_match_all( '/%%_cf_(.*?)%%/', $seopress_titles_the_description, $matches ); // custom fields.

			if ( ! empty( $matches ) ) {
				$seopress_titles_cf_template_variables_array = array();
				$seopress_titles_cf_template_replace_array   = array();

				foreach ( $matches['0'] as $key => $value ) {
					$seopress_titles_cf_template_variables_array[] = $value;
				}

				foreach ( $matches['1'] as $key => $value ) {
					$custom_field                                = wp_trim_words( esc_attr( stripslashes_deep( wp_filter_nohtml_kses( wp_strip_all_tags( strip_shortcodes( seopress_get_meta_tag_value( 'post', $post->ID, $value ), true ) ) ) ) ), $seopress_excerpt_length );
					$seopress_titles_cf_template_replace_array[] = apply_filters( 'seopress_titles_custom_field', $custom_field, $value );
				}
			}

			preg_match_all( '/%%_ct_(.*?)%%/', $seopress_titles_the_description, $matches2 ); // custom terms taxonomy.

			if ( ! empty( $matches2 ) ) {
				$seopress_titles_ct_template_variables_array = array();
				$seopress_titles_ct_template_replace_array   = array();

				foreach ( $matches2['0'] as $key => $value ) {
					$seopress_titles_ct_template_variables_array[] = $value;
				}

				foreach ( $matches2['1'] as $key => $value ) {
					// One entry per placeholder, always. str_replace() pairs the
					// two arrays positionally, so skipping a taxonomy with no
					// term here used to move every later value onto a
					// placeholder that was not its own: a page with no service
					// but a location and a county published "Top-Rated
					// Bracknell near Berkshire,". An empty slot is the correct
					// answer; a neighbour's value is not.
					// CustomTerm::resolve() always returns one, with every
					// filter of the variable applied.
					$seopress_titles_ct_template_replace_array[] = \SEOPress\Tags\Custom\CustomTerm::resolve( $post, $value );
				}
			}

			preg_match_all( '/%%_ucf_(.*?)%%/', $seopress_titles_the_description, $matches3 ); // user meta.

			if ( ! empty( $matches3 ) ) {
				$seopress_titles_ucf_template_variables_array = array();
				$seopress_titles_ucf_template_replace_array   = array();

				foreach ( $matches3['0'] as $key => $value ) {
					$seopress_titles_ucf_template_variables_array[] = $value;
				}

				foreach ( $matches3['1'] as $key => $value ) {
					$user_meta                                    = esc_attr( seopress_get_meta_tag_value( 'user', get_the_author_meta( 'ID' ), $value ) );
					$seopress_titles_ucf_template_replace_array[] = apply_filters( 'seopress_titles_user_meta', $user_meta, $value );
				}
			}

			// Default.
			$seopress_titles_description_template = str_replace( $seopress_titles_template_variables_array, $seopress_titles_template_replace_array, $seopress_titles_the_description );

			// Custom fields.
			if ( ! empty( $matches ) && ! empty( $seopress_titles_cf_template_variables_array ) && ! empty( $seopress_titles_cf_template_replace_array ) ) {
				$seopress_titles_description_template = str_replace( $seopress_titles_cf_template_variables_array, $seopress_titles_cf_template_replace_array, $seopress_titles_description_template );
			}

			// Custom terms taxonomy.
			if ( ! empty( $matches2 ) && ! empty( $seopress_titles_ct_template_variables_array ) && ! empty( $seopress_titles_ct_template_replace_array ) ) {
				$seopress_titles_description_template = str_replace( $seopress_titles_ct_template_variables_array, $seopress_titles_ct_template_replace_array, $seopress_titles_description_template );
			}

			// User meta.
			if ( ! empty( $matches3 ) && ! empty( $seopress_titles_ucf_template_variables_array ) && ! empty( $seopress_titles_ucf_template_replace_array ) ) {
				$seopress_titles_description_template = str_replace( $seopress_titles_ucf_template_variables_array, $seopress_titles_ucf_template_replace_array, $seopress_titles_description_template );
			}
		} elseif ( '' !== (string) seopress_get_service( 'TitleOption' )->getSingleCptDesc( $post->ID ) ) { // IS GLOBAL.
			// getSingleCptDesc() returns null for a post type with no Titles & Metas
			// entry (attachments, a CPT registered after the settings were saved).
			// Without the cast, null passed this test and the empty template
			// skipped the excerpt/content fallback below.
			$seopress_titles_the_description = esc_attr( seopress_get_service( 'TitleOption' )->getSingleCptDesc( $post->ID ) );

			preg_match_all( '/%%_cf_(.*?)%%/', $seopress_titles_the_description, $matches ); // custom fields.

			if ( ! empty( $matches ) ) {
				$seopress_titles_cf_template_variables_array = array();
				$seopress_titles_cf_template_replace_array   = array();

				foreach ( $matches['0'] as $key => $value ) {
					$seopress_titles_cf_template_variables_array[] = $value;
				}

				foreach ( $matches['1'] as $key => $value ) {
					$seopress_titles_cf_template_replace_array[] = wp_trim_words( esc_attr( stripslashes_deep( wp_filter_nohtml_kses( wp_strip_all_tags( strip_shortcodes( seopress_get_meta_tag_value( 'post', $post->ID, $value ), true ) ) ) ) ), $seopress_excerpt_length );
				}
			}

			preg_match_all( '/%%_ct_(.*?)%%/', $seopress_titles_the_description, $matches2 ); // custom terms taxonomy.

			if ( ! empty( $matches2 ) ) {
				$seopress_titles_ct_template_variables_array = array();
				$seopress_titles_ct_template_replace_array   = array();

				foreach ( $matches2['0'] as $key => $value ) {
					$seopress_titles_ct_template_variables_array[] = $value;
				}

				foreach ( $matches2['1'] as $key => $value ) {
					// One entry per placeholder, always. str_replace() pairs the
					// two arrays positionally, so skipping a taxonomy with no
					// term here used to move every later value onto a
					// placeholder that was not its own: a page with no service
					// but a location and a county published "Top-Rated
					// Bracknell near Berkshire,". An empty slot is the correct
					// answer; a neighbour's value is not.
					// CustomTerm::resolve() always returns one, with every
					// filter of the variable applied.
					$seopress_titles_ct_template_replace_array[] = \SEOPress\Tags\Custom\CustomTerm::resolve( $post, $value );
				}
			}

			preg_match_all( '/%%_ucf_(.*?)%%/', $seopress_titles_the_description, $matches3 ); // user meta.

			if ( ! empty( $matches3 ) ) {
				$seopress_titles_ucf_template_variables_array = array();
				$seopress_titles_ucf_template_replace_array   = array();

				foreach ( $matches3['0'] as $key => $value ) {
					$seopress_titles_ucf_template_variables_array[] = $value;
				}

				foreach ( $matches3['1'] as $key => $value ) {
					$seopress_titles_ucf_template_replace_array[] = esc_attr( seopress_get_meta_tag_value( 'user', get_the_author_meta( 'ID' ), $value ) );
				}
			}

			// Default.
			$seopress_titles_description_template = str_replace( $seopress_titles_template_variables_array, $seopress_titles_template_replace_array, $seopress_titles_the_description );

			// Custom fields.
			if ( ! empty( $matches ) && ! empty( $seopress_titles_cf_template_variables_array ) && ! empty( $seopress_titles_cf_template_replace_array ) ) {
				$seopress_titles_description_template = str_replace( $seopress_titles_cf_template_variables_array, $seopress_titles_cf_template_replace_array, $seopress_titles_description_template );
			}

			// Custom terms taxonomy.
			if ( ! empty( $matches2 ) && ! empty( $seopress_titles_ct_template_variables_array ) && ! empty( $seopress_titles_ct_template_replace_array ) ) {
				$seopress_titles_description_template = str_replace( $seopress_titles_ct_template_variables_array, $seopress_titles_ct_template_replace_array, $seopress_titles_description_template );
			}

			// User meta.
			if ( ! empty( $matches3 ) && ! empty( $seopress_titles_ucf_template_variables_array ) && ! empty( $seopress_titles_ucf_template_replace_array ) ) {
				$seopress_titles_description_template = str_replace( $seopress_titles_ucf_template_variables_array, $seopress_titles_ucf_template_replace_array, $seopress_titles_description_template );
			}
		} else {
			setup_postdata( $post );
			if ( '' !== $seopress_get_the_excerpt || '' !== get_the_content() ) { // DEFAULT EXCERPT OR THE CONTENT.
				$seopress_titles_the_description = wp_trim_words( stripslashes_deep( wp_filter_nohtml_kses( $seopress_get_the_excerpt ) ), $seopress_excerpt_length );

				$seopress_titles_description_template = str_replace( $seopress_titles_template_variables_array, $seopress_titles_template_replace_array, $seopress_titles_the_description );
			}
		}
	} elseif ( is_post_type_archive() && ! is_search() && ! is_tax() && seopress_get_service( 'TitleOption' )->getArchivesCPTDesc() ) { // IS POST TYPE ARCHIVE (!is_tax required for TEC, !is_search required for WC search box).
		$seopress_titles_the_description = esc_attr( seopress_get_service( 'TitleOption' )->getArchivesCPTDesc() );

		$seopress_titles_description_template = str_replace( $seopress_titles_template_variables_array, $seopress_titles_template_replace_array, $seopress_titles_the_description );
	} elseif ( is_tax() || is_category() || is_tag() ) { // IS TAX.
		$seopress_titles_the_description = seopress_get_service( 'TitleOption' )->getTaxDesc();
		if ( empty( $seopress_titles_the_description ) ) {
			$seopress_titles_the_description = \SEOPress\Constants\MetasDefaultValues::getTermDescriptionValue();
		}
		$seopress_titles_the_description = esc_attr( $seopress_titles_the_description );

		// The query flags can be set on a term archive without a queried term (custom queries, deleted terms...).
		$queried_object = get_queried_object();
		$term_id        = $queried_object instanceof WP_Term ? $queried_object->term_id : 0;

		if ( $term_id && get_term_meta( $term_id, '_seopress_titles_desc', true ) ) {
			$seopress_titles_description_template = esc_attr( get_term_meta( $term_id, '_seopress_titles_desc', true ) );
			$seopress_titles_description_template = str_replace( $seopress_titles_template_variables_array, $seopress_titles_template_replace_array, $seopress_titles_description_template );
		} else {
			$seopress_titles_description_template = str_replace( $seopress_titles_template_variables_array, $seopress_titles_template_replace_array, $seopress_titles_the_description );
		}

		preg_match_all( '/%%_cf_(.*?)%%/', $seopress_titles_description_template, $matches ); // custom fields.

		if ( ! empty( $matches ) ) {
			$seopress_titles_cf_template_variables_array = array();
			$seopress_titles_cf_template_replace_array   = array();

			foreach ( $matches['0'] as $key => $value ) {
				$seopress_titles_cf_template_variables_array[] = $value;
			}

			foreach ( $matches['1'] as $key => $value ) {
				$seopress_titles_cf_template_replace_array[] = wp_trim_words( esc_attr( stripslashes_deep( wp_filter_nohtml_kses( wp_strip_all_tags( strip_shortcodes( $term_id ? seopress_get_meta_tag_value( 'term', $term_id, $value ) : '', true ) ) ) ) ), $seopress_excerpt_length );
			}
		}

		// Custom fields.
		if ( ! empty( $matches ) && ! empty( $seopress_titles_cf_template_variables_array ) && ! empty( $seopress_titles_cf_template_replace_array ) ) {
			$seopress_titles_description_template = str_replace( $seopress_titles_cf_template_variables_array, $seopress_titles_cf_template_replace_array, $seopress_titles_description_template );
		}
	} elseif ( is_author() && seopress_get_service( 'TitleOption' )->getArchivesAuthorDescription() ) { // IS AUTHOR.
		$seopress_titles_archives_author_desc_option = esc_attr( seopress_get_service( 'TitleOption' )->getArchivesAuthorDescription() );

		preg_match_all( '/%%_ucf_(.*?)%%/', $seopress_titles_archives_author_desc_option, $matches ); // custom fields.

		if ( ! empty( $matches ) ) {
			$seopress_titles_cf_template_variables_array = array();
			$seopress_titles_cf_template_replace_array   = array();

			foreach ( $matches['0'] as $key => $value ) {
				$seopress_titles_cf_template_variables_array[] = $value;
			}

			foreach ( $matches['1'] as $key => $value ) {
				$seopress_titles_cf_template_replace_array[] = esc_attr( seopress_get_meta_tag_value( 'user', get_the_author_meta( 'ID' ), $value ) );
			}
		}

		// Default.
		$seopress_titles_description_template = esc_attr( seopress_get_service( 'TitleOption' )->getArchivesAuthorDescription() );

		// User meta.
		if ( ! empty( $matches ) && ! empty( $seopress_titles_cf_template_variables_array ) && ! empty( $seopress_titles_cf_template_replace_array ) ) {
			$seopress_titles_description_template = str_replace( $seopress_titles_cf_template_variables_array, $seopress_titles_cf_template_replace_array, $seopress_titles_description_template );
		}

		$seopress_titles_description_template = str_replace( $seopress_titles_template_variables_array, $seopress_titles_template_replace_array, $seopress_titles_description_template );
	} elseif ( is_date() && seopress_get_service( 'TitleOption' )->getArchivesDateDesc() ) { // IS DATE.
		$seopress_titles_the_description = esc_attr( seopress_get_service( 'TitleOption' )->getArchivesDateDesc() );

		$seopress_titles_description_template = str_replace( $seopress_titles_template_variables_array, $seopress_titles_template_replace_array, $seopress_titles_the_description );
	} elseif ( is_search() && seopress_get_service( 'TitleOption' )->getArchivesSearchDesc() ) { // IS SEARCH.
		$seopress_titles_the_description = esc_attr( seopress_get_service( 'TitleOption' )->getArchivesSearchDesc() );

		$seopress_titles_description_template = str_replace( $seopress_titles_template_variables_array, $seopress_titles_template_replace_array, $seopress_titles_the_description );
	} elseif ( is_404() && seopress_get_service( 'TitleOption' )->getArchives404Desc() ) { // IS 404.
		$seopress_titles_the_description = esc_attr( seopress_get_service( 'TitleOption' )->getArchives404Desc() );

		$seopress_titles_description_template = str_replace( $seopress_titles_template_variables_array, $seopress_titles_template_replace_array, $seopress_titles_the_description );
	}

	$seopress_titles_description_template = seopress_collapse_template_whitespace( $seopress_titles_description_template );

	// Hook on meta description - 'seopress_titles_desc'.
	if ( has_filter( 'seopress_titles_desc' ) ) {
		$seopress_titles_description_template = apply_filters( 'seopress_titles_desc', $seopress_titles_description_template );
	}
	// Return meta desc tag.
	return $seopress_titles_description_template;
}

/**
 * The description.
 */
function seopress_titles_the_description() {
	$description = seopress_titles_the_description_content();
	if ( '' !== $description ) {
		$html  = '<meta name="description" content="' . esc_attr( $description ) . '">';
		$html .= "\n";
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Meta tag assembled above, its values escaped at build time; third parties filter the whole tag.
	}
}

if ( apply_filters( 'seopress_old_wp_head_description', true ) ) {
	add_action( 'wp_head', 'seopress_titles_the_description', 1 );
}

/**
 * Noindex single CPT.
 */
function seopress_titles_noindex_post_option() {
	$_seopress_robots_index = get_post_meta( seopress_get_the_id(), '_seopress_robots_index', true );
	if ( 'yes' === $_seopress_robots_index ) {
		return $_seopress_robots_index;
	}
}

/**
 * Noindex bypass.
 */
function seopress_titles_noindex_bypass() {
	// init.
	$seopress_titles_noindex = '';
	$page_id                 = get_option( 'page_for_posts' );
	$post_id                 = seopress_get_the_id();
	// Runs first, whatever branch matches below: core's noindex is only applied when our tag does not say noindex.
	$core_noindex = \SEOPress\Helpers\Metas\RobotIndex::take_over_core_noindex();
	if ( is_singular() && true === post_password_required() ) { // if password required, set noindex.
		$seopress_titles_noindex = 'noindex';
	} elseif ( seopress_get_service( 'TitleOption' )->getTitleNoIndex() ) {
		// Global Advanced tab.
			$seopress_titles_noindex = seopress_get_service( 'TitleOption' )->getTitleNoIndex();
	} elseif ( is_singular() && \SEOPress\Helpers\Metas\RobotIndex::is_noindex_by_post_type( $post_id ) ) { // Single CPT Global, unless the post overrides it.
		$seopress_titles_noindex = seopress_get_service( 'TitleOption' )->getSingleCptNoIndex( $post_id );
	} elseif ( is_singular() && seopress_titles_noindex_post_option() ) { // Single CPT Metaboxe.
		$seopress_titles_noindex = seopress_titles_noindex_post_option();
	} elseif ( is_home() && ! empty( get_post_meta( $page_id, '_seopress_robots_index', true ) ) && \SEOPress\Helpers\Metas\RobotIndex::INDEX !== \SEOPress\Helpers\Metas\RobotIndex::get_choice( $page_id ) ) { // BLOG PAGE.
		$seopress_titles_noindex = get_post_meta( $page_id, '_seopress_robots_index', true );
	} elseif ( is_post_type_archive() && seopress_get_service( 'TitleOption' )->getArchivesCPTNoIndex() ) { // Is POST TYPE ARCHIVE.
		$seopress_titles_noindex = seopress_get_service( 'TitleOption' )->getArchivesCPTNoIndex();
	} elseif ( ( ( is_tax() || is_category() || is_tag() ) && ! is_search() ) && seopress_get_service( 'TitleOption' )->getTaxNoIndex() ) { // Is TAX.
		$seopress_titles_noindex = seopress_get_service( 'TitleOption' )->getTaxNoIndex();
	} elseif ( is_author() && seopress_get_service( 'TitleOption' )->getArchiveAuthorNoIndex() ) { // Is Author archive.
		$seopress_titles_noindex = seopress_get_service( 'TitleOption' )->getArchiveAuthorNoIndex();
	} elseif ( function_exists( 'bp_is_group' ) && bp_is_group() && seopress_get_service( 'TitleOption' )->getBpGroupsNoIndex() ) { // Is BuddyPress group single.
		$seopress_titles_noindex = seopress_get_service( 'TitleOption' )->getBpGroupsNoIndex();
	} elseif ( is_date() && seopress_get_service( 'TitleOption' )->getArchivesDateNoIndex() ) { // Is Date archive.
		$seopress_titles_noindex = seopress_get_service( 'TitleOption' )->getArchivesDateNoIndex();
	} elseif ( is_search() && seopress_get_service( 'TitleOption' )->getArchivesSearchNoIndex() ) {// Is Search.
		$seopress_titles_noindex = seopress_get_service( 'TitleOption' )->getArchivesSearchNoIndex();
	} elseif ( is_paged() && seopress_get_service( 'TitleOption' )->getPagedNoIndex() ) {// Is paged archive.
		$seopress_titles_noindex = seopress_get_service( 'TitleOption' )->getPagedNoIndex();
	} elseif ( is_singular() && (int) get_query_var( 'cpage' ) > 0 && seopress_get_service( 'TitleOption' )->getPagedNoIndex() ) { // Is comment pagination.
		$seopress_titles_noindex = 'noindex';
	} elseif ( is_404() ) { // Is 404 page.
		$seopress_titles_noindex = 'noindex';
	} elseif ( is_attachment() && seopress_get_service( 'TitleOption' )->getAttachmentsNoIndex() ) {
		$seopress_titles_noindex = 'noindex';
	} elseif ( isset( $_GET['replytocom'] ) ) {
		$seopress_titles_noindex = 'noindex';
		remove_filter( 'wp_robots', 'wp_robots_no_robots' );
	} elseif ( $core_noindex ) { // WordPress core keeps this page out of search engines (wp-signup.php, wp-activate.php...).
		$seopress_titles_noindex = 'noindex';
	}

	$seopress_titles_noindex = apply_filters( 'seopress_titles_noindex_bypass', $seopress_titles_noindex );

	// remove hreflang if noindex.
	if ( ! empty( $seopress_titles_noindex ) ) {
		// WPML.
		add_filter( 'wpml_hreflangs', '__return_false' );

		// MultilingualPress v2.
		add_filter( 'multilingualpress.render_hreflang', '__return_false' );

		// TranslatePress.
		add_filter( 'trp-exclude-hreflang', '__return_true' );

		// GTranslate (paid plans, "Add hreflang tags" option), printed on wp_head priority 1.
		remove_action( 'wp_head', 'gtranslate_add_hreflang_tags', 1 );
	}
	// Return noindex tag.
	return $seopress_titles_noindex;
}

/**
 * Nofollow bypass.
 */
function seopress_titles_nofollow_post_option() {
	$_seopress_robots_follow = get_post_meta( seopress_get_the_id(), '_seopress_robots_follow', true );
	if ( 'yes' === $_seopress_robots_follow ) {
		return $_seopress_robots_follow;
	}
}

/**
 * Nofollow bypass.
 */
function seopress_titles_nofollow_bypass() {
	// init.
	$seopress_titles_nofollow = '';
	$page_id                  = get_option( 'page_for_posts' );
	$post_id                  = seopress_get_the_id();
	if ( seopress_get_service( 'TitleOption' )->getTitleNoFollow() ) { // Single CPT Global Advanced tab.
		$seopress_titles_nofollow = seopress_get_service( 'TitleOption' )->getTitleNoFollow();
	} elseif ( is_singular() && seopress_get_service( 'TitleOption' )->getSingleCptNoFollow( $post_id ) ) { // Single CPT Global.
		$seopress_titles_nofollow = seopress_get_service( 'TitleOption' )->getSingleCptNoFollow( $post_id );
	} elseif ( is_singular() && seopress_titles_nofollow_post_option() ) { // Single CPT Metaboxe.
		$seopress_titles_nofollow = seopress_titles_nofollow_post_option();
	} elseif ( is_home() && ! empty( get_post_meta( $page_id, '_seopress_robots_follow', true ) ) ) { // BLOG PAGE.
		$seopress_titles_nofollow = get_post_meta( $page_id, '_seopress_robots_follow', true );
	} elseif ( is_post_type_archive() && seopress_get_service( 'TitleOption' )->getArchivesCPTNoFollow() ) { // IS POST TYPE ARCHIVE.
		$seopress_titles_nofollow = seopress_get_service( 'TitleOption' )->getArchivesCPTNoFollow();
	} elseif ( ( is_tax() || is_category() || is_tag() ) && seopress_get_service( 'TitleOption' )->getTaxNoFollow() ) { // IS TAX.
		$seopress_titles_nofollow = seopress_get_service( 'TitleOption' )->getTaxNoFollow();
	}

	return $seopress_titles_nofollow;
}

/**
 * Date in SERPs.
 */
function seopress_titles_single_cpt_date_hook() {
	if ( ! is_front_page() && ! is_home() ) {
		$post_id = seopress_get_the_id();

		if ( is_singular() && '1' === seopress_get_service( 'TitleOption' )->getSingleCptDate( $post_id ) ) {
			$seopress_get_current_pub_post_date = get_the_date( 'c', $post_id );
			$seopress_get_current_up_post_date  = get_the_modified_date( 'c', $post_id );
			$html                               = '<meta property="article:published_time" content="' . $seopress_get_current_pub_post_date . '">';
			$html                              .= "\n";

			$html = apply_filters( 'seopress_titles_article_published_time', $html );

			echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Meta tag assembled above, its values escaped at build time; third parties filter the whole tag.

			$html  = '<meta property="article:modified_time" content="' . $seopress_get_current_up_post_date . '">';
			$html .= "\n";

			$html = apply_filters( 'seopress_titles_article_modified_time', $html );

			echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Meta tag assembled above, its values escaped at build time; third parties filter the whole tag.

			$html  = '<meta property="og:updated_time" content="' . $seopress_get_current_up_post_date . '">';
			$html .= "\n";

			$html = apply_filters( 'seopress_titles_og_updated_time', $html );

			echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Meta tag assembled above, its values escaped at build time; third parties filter the whole tag.
		}
	}
}
add_action( 'wp_head', 'seopress_titles_single_cpt_date_hook', 1 );


/**
 * Nosnippet post option.
 */
function seopress_titles_nosnippet_post_option() {
	$_seopress_robots_snippet = get_post_meta( seopress_get_the_id(), '_seopress_robots_snippet', true );
	if ( 'yes' === $_seopress_robots_snippet ) {
		return $_seopress_robots_snippet;
	}
}

/**
 * Nosnippet bypass.
 */
function seopress_titles_nosnippet_bypass() {
	$page_id = get_option( 'page_for_posts' );
	if ( seopress_get_service( 'TitleOption' )->getTitleNoSnippet() ) {
		return seopress_get_service( 'TitleOption' )->getTitleNoSnippet();
	} elseif ( is_singular() && seopress_titles_nosnippet_post_option() ) {
		return seopress_titles_nosnippet_post_option();
	} elseif ( is_home() && ! empty( get_post_meta( $page_id, '_seopress_robots_snippet', true ) ) ) { // BLOG PAGE.
		return get_post_meta( $page_id, '_seopress_robots_snippet', true );
	} elseif ( ( is_tax() || is_category() || is_tag() ) && ! is_search() ) {
		$queried_object = get_queried_object();
		if ( $queried_object instanceof WP_Term && 'yes' === get_term_meta( $queried_object->term_id, '_seopress_robots_snippet', true ) ) {
			return get_term_meta( $queried_object->term_id, '_seopress_robots_snippet', true );
		}
	}
}

/**
 * Noimageindex post option.
 */
function seopress_titles_noimageindex_post_option() {
	$_seopress_robots_imageindex = get_post_meta( seopress_get_the_id(), '_seopress_robots_imageindex', true );
	if ( 'yes' === $_seopress_robots_imageindex ) {
		return $_seopress_robots_imageindex;
	}
}

/**
 * Noimageindex bypass.
 */
function seopress_titles_noimageindex_bypass() {
	if ( seopress_get_service( 'TitleOption' )->getTitleNoImageIndex() ) {
		return seopress_get_service( 'TitleOption' )->getTitleNoImageIndex();
	} elseif ( is_singular() && seopress_titles_noimageindex_post_option() ) {
		return seopress_titles_noimageindex_post_option();
	} elseif ( is_tax() || is_category() || is_tag() ) {
		$queried_object = get_queried_object();
		if ( $queried_object instanceof WP_Term ) {
			if ( 'yes' === get_term_meta( $queried_object->term_id, '_seopress_robots_imageindex', true ) ) {
				return get_term_meta( $queried_object->term_id, '_seopress_robots_imageindex', true );
			}
		}
	}
}

/**
 * Polylang.
 *
 * @param array $hreflangs The hreflangs array.
 * @return array The hreflangs array.
 */
function seopress_remove_hreflang_polylang( $hreflangs ) {
	$hreflangs = array();

	return $hreflangs;
}

if ( '0' !== (string) get_option( 'blog_public' ) ) {
	// Discourage search engines from indexing this site is OFF.
	/**
	 * The robots meta tag, with every filter applied.
	 *
	 * @return string
	 */
	function seopress_titles_advanced_robots_tag() {
		$seopress_comma_array = array();

		if ( ! empty( seopress_titles_noindex_bypass() ) ) {
			$seopress_titles_noindex = 'noindex';
			// Hook on meta robots noindex - 'seopress_titles_noindex'.
			if ( has_filter( 'seopress_titles_noindex' ) ) {
				$seopress_titles_noindex = apply_filters( 'seopress_titles_noindex', $seopress_titles_noindex );
			}
			array_push( $seopress_comma_array, $seopress_titles_noindex );
		}
		if ( ! empty( seopress_titles_nofollow_bypass() ) ) {
			$seopress_titles_nofollow = 'nofollow';
			// Hook on meta robots nofollow - 'seopress_titles_nofollow'.
			if ( has_filter( 'seopress_titles_nofollow' ) ) {
				$seopress_titles_nofollow = apply_filters( 'seopress_titles_nofollow', $seopress_titles_nofollow );
			}
			array_push( $seopress_comma_array, $seopress_titles_nofollow );
		}
		if ( ! empty( seopress_titles_noimageindex_bypass() ) ) {
			$seopress_titles_noimageindex = 'noimageindex';
			// Hook on meta robots noimageindex - 'seopress_titles_noimageindex'.
			if ( has_filter( 'seopress_titles_noimageindex' ) ) {
				$seopress_titles_noimageindex = apply_filters( 'seopress_titles_noimageindex', $seopress_titles_noimageindex );
			}
			array_push( $seopress_comma_array, $seopress_titles_noimageindex );
		}
		if ( ! empty( seopress_titles_nosnippet_bypass() ) ) {
			$seopress_titles_nosnippet = 'nosnippet';
			// Hook on meta robots nosnippet - 'seopress_titles_nosnippet'.
			if ( has_filter( 'seopress_titles_nosnippet' ) ) {
				$seopress_titles_nosnippet = apply_filters( 'seopress_titles_nosnippet', $seopress_titles_nosnippet );
			}
			array_push( $seopress_comma_array, $seopress_titles_nosnippet );
		}

		// wp-activate.php: core asks for noarchive as well, and its own tag is not printed next to ours.
		if ( in_array( 'noindex', $seopress_comma_array, true ) && \SEOPress\Helpers\Metas\RobotIndex::is_core_sensitive_page() ) {
			array_push( $seopress_comma_array, 'noarchive' );
		}

		// remove hreflang tag from Polylang if noindex.
		if ( in_array( 'noindex', $seopress_comma_array, true ) ) {
			add_filter( 'pll_rel_hreflang_attributes', 'seopress_remove_hreflang_polylang' );
		}

		if ( ! in_array( 'noindex', $seopress_comma_array, true ) && ! in_array( 'nofollow', $seopress_comma_array, true ) ) {
			$seopress_titles_max_snippet = 'index, follow';
			array_unshift( $seopress_comma_array, $seopress_titles_max_snippet );
		}

		if ( in_array( 'nofollow', $seopress_comma_array, true ) && ! in_array( 'noindex', $seopress_comma_array, true ) ) {
			$seopress_titles_max_snippet = 'index';
			array_unshift( $seopress_comma_array, $seopress_titles_max_snippet );
		}

		if ( in_array( 'noindex', $seopress_comma_array, true ) && ! in_array( 'nofollow', $seopress_comma_array, true ) ) {
			$seopress_titles_max_snippet = 'follow';
			array_unshift( $seopress_comma_array, $seopress_titles_max_snippet );
		}

		if ( ! in_array( 'noindex', $seopress_comma_array, true ) ) {
			$seopress_titles_max_snippet = 'max-snippet:-1, max-image-preview:large, max-video-preview:-1';
			array_push( $seopress_comma_array, $seopress_titles_max_snippet );
		}

		// Default meta robots.
		$seopress_titles_robots = '<meta name="robots" content="';

		$seopress_comma_array = apply_filters( 'seopress_titles_robots_attrs', $seopress_comma_array );

		$seopress_comma_count = count( $seopress_comma_array );
		for ( $i = 0; $i < $seopress_comma_count; ++$i ) {
			$seopress_titles_robots .= $seopress_comma_array[ $i ];
			if ( $i < ( $seopress_comma_count - 1 ) ) {
				$seopress_titles_robots .= ', ';
			}
		}

		$seopress_titles_robots .= '">';
		$seopress_titles_robots .= "\n";

		// Hook on meta robots all - 'seopress_titles_robots'.
		if ( has_filter( 'seopress_titles_robots' ) ) {
			$seopress_titles_robots = apply_filters( 'seopress_titles_robots', $seopress_titles_robots );
		}

		return $seopress_titles_robots;
	}

	/**
	 * Advanced robots hook.
	 */
	function seopress_titles_advanced_robots_hook() {
		echo seopress_titles_advanced_robots_tag(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Meta tag assembled above, its values escaped at build time; third parties filter the whole tag.
	}
	add_action( 'wp_head', 'seopress_titles_advanced_robots_hook', 1 );
}

/**
 * AI training and AI grounding preferences (Bing), printed only when one is set
 * on the post, the term, or their post type or taxonomy.
 */
function seopress_titles_ai_preferences_hook() {
	echo \SEOPress\Helpers\Metas\AiPreferences::get_tags( \SEOPress\Helpers\Metas\AiPreferences::get_current_directives() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Each attribute is escaped with esc_attr() in get_tags().
}
add_action( 'wp_head', 'seopress_titles_ai_preferences_hook', 1 );

if ( seopress_get_service( 'TitleOption' )->getPagedRel() ) {
	/**
	 * Link rel prev/next.
	 */
	function seopress_titles_paged_rel_hook() {
		global $paged;

		$html      = '';
		$paged_int = max( 1, (int) $paged );

		if ( get_previous_posts_link() ) {
			$html .= '<link rel="prev" href="' . esc_url( get_pagenum_link( max( 1, $paged_int - 1 ) ) ) . '">';
		}
		if ( get_next_posts_link() ) {
			$html .= '<link rel="next" href="' . esc_url( get_pagenum_link( $paged_int + 1 ) ) . '">';
		}

		$html = apply_filters( 'seopress_titles_paged_rel', $html, $paged_int );

		$allowed_tags = array(
			'link' => array(
				'rel'  => true,
				'href' => true,
			),
		);

		echo wp_kses( $html, $allowed_tags );
	}
	add_action( 'wp_head', 'seopress_titles_paged_rel_hook', 9 );
}

/**
 * Canonical post option.
 */
function seopress_titles_canonical_post_option() {
	$_seopress_robots_canonical = get_post_meta( seopress_get_the_id(), '_seopress_robots_canonical', true );
	if ( '' !== $_seopress_robots_canonical ) {
		return $_seopress_robots_canonical;
	}
}

/**
 * Canonical term option.
 */
function seopress_titles_canonical_term_option() {
	$queried_object = get_queried_object();
	$term_id        = $queried_object instanceof WP_Term ? $queried_object->term_id : '';
	if ( ! empty( $term_id ) ) {
		$_seopress_robots_canonical = get_term_meta( $term_id, '_seopress_robots_canonical', true );
		if ( '' !== $_seopress_robots_canonical ) {
			return $_seopress_robots_canonical;
		}
	}
}

/**
 * Noindexed pages omit canonicals by default. Keep that established policy
 * unless a site explicitly opts in; the override does not change robots.
 *
 * Register the filter before wp_head loads this file. The canonical URL still
 * follows the normal per-post, per-term and default URL rules below.
 *
 * @param bool $allow Whether to emit a canonical on a noindexed page. Default false.
 */
$seopress_canonical_noindex = function_exists( 'seopress_titles_noindex_bypass' ) ? seopress_titles_noindex_bypass() : null;
if ( function_exists( 'seopress_titles_noindex_bypass' ) && ( ! in_array( $seopress_canonical_noindex, array( '1', 'yes' ), true ) || apply_filters( 'seopress_titles_canonical_on_noindex', false ) ) ) {
	$page_id = get_option( 'page_for_posts' );
	if ( is_singular() && seopress_titles_canonical_post_option() ) { // CUSTOM SINGLE CANONICAL.
		/**
		 * Canonical post hook.
		 */
		function seopress_titles_canonical_post_hook() {
			$seopress_titles_canonical = '<link rel="canonical" href="' . htmlspecialchars( urldecode( (string) seopress_titles_canonical_post_option() ), ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401 ) . '">';
			// Hook on post canonical URL - 'seopress_titles_canonical'.
			if ( has_filter( 'seopress_titles_canonical' ) ) {
				$seopress_titles_canonical = apply_filters( 'seopress_titles_canonical', $seopress_titles_canonical );
			}
			echo $seopress_titles_canonical . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Meta tag assembled above, its values escaped at build time; third parties filter the whole tag.
		}
		add_action( 'wp_head', 'seopress_titles_canonical_post_hook', 1 );
	} elseif ( is_home() && ! empty( get_post_meta( $page_id, '_seopress_robots_canonical', true ) ) ) { // BLOG PAGE.
		/**
		 * Canonical post hook.
		 */
		function seopress_titles_canonical_post_hook() {
			$page_id                   = get_option( 'page_for_posts' );
			$seopress_titles_canonical = '<link rel="canonical" href="' . htmlspecialchars( urldecode( (string) get_post_meta( $page_id, '_seopress_robots_canonical', true ) ), ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401 ) . '">';
			// Hook on post canonical URL - 'seopress_titles_canonical'.
			if ( has_filter( 'seopress_titles_canonical' ) ) {
				$seopress_titles_canonical = apply_filters( 'seopress_titles_canonical', $seopress_titles_canonical );
			}
			echo $seopress_titles_canonical . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Meta tag assembled above, its values escaped at build time; third parties filter the whole tag.
		}
		add_action( 'wp_head', 'seopress_titles_canonical_post_hook', 1, 1 );
	} elseif ( ( is_tax() || is_category() || is_tag() ) && seopress_titles_canonical_term_option() ) { // CUSTOM TERM CANONICAL.
		/**
		 * Canonical term hook.
		 */
		function seopress_titles_canonical_term_hook() {
			$seopress_titles_canonical = '<link rel="canonical" href="' . htmlspecialchars( urldecode( seopress_titles_canonical_term_option() ), ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401 ) . '">';
			// Hook on post canonical URL - 'seopress_titles_canonical'.
			if ( has_filter( 'seopress_titles_canonical' ) ) {
				$seopress_titles_canonical = apply_filters( 'seopress_titles_canonical', $seopress_titles_canonical );
			}
			echo $seopress_titles_canonical . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Meta tag assembled above, its values escaped at build time; third parties filter the whole tag.
		}
		add_action( 'wp_head', 'seopress_titles_canonical_term_hook', 1 );
	} elseif ( ! is_404() ) { // DEFAULT CANONICAL.
		/**
		 * Canonical hook.
		 */
		function seopress_titles_canonical_hook() {
			global $wp, $wp_rewrite;

			$current_url = user_trailingslashit( home_url( add_query_arg( array(), $wp->request ) ) );
			$post_id     = seopress_get_the_id();
			$wpml_scope  = null;
			// WPML.
			if ( class_exists( 'SitePress' ) ) {
				$post_type     = get_post_type( $post_id );
				$transl_status = apply_filters( 'wpml_element_translation_type', null, $post_id, $post_type );

				// wpml_element_translation_type returns: 0 = no translation,
				// 1 = original, 2 = translation. Only switch to the default
				// language when the post has no translation at all. Switching
				// for translations (2) makes get_permalink() return the
				// default-language URL and breaks the canonical of translated
				// posts.
				if ( 0 === $transl_status ) {
					$wpml_scope = seopress_wpml_open_language_switch( apply_filters( 'wpml_default_language', null ) );
				}
			}

			try {
				if ( is_front_page() && ! is_paged() && 'posts' === get_option( 'show_on_front' ) ) { // Latest posts; static front pages use their filtered permalink below.
					$seopress_titles_canonical = '<link rel="canonical" href="' . htmlspecialchars( urldecode( home_url( '/' ) ), ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401 ) . '">';
				} elseif ( is_search() ) {
					$seopress_titles_canonical = '<link rel="canonical" href="' . htmlspecialchars( urldecode( get_home_url() . '/search/' . get_search_query() ), ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401 ) . '">';
				} elseif ( is_paged() || ( ! is_singular() && ! $wp_rewrite->using_permalinks() ) ) { // Paginated archives, paginated loops on singular content, and every archive with plain permalinks: each page is its own canonical.
					// get_pagenum_link() keeps the page number in both permalink styles, but also
					// the request's query string. Pretty permalinks drop it, as before; plain
					// permalinks keep only core query vars (?page_id=, ?cat=, ?paged=), not
					// tracking or third-party parameters. With plain permalinks the request
					// path is empty, so the first page of an archive needs this branch too,
					// or its canonical would be the home URL.
					$paged_url   = get_pagenum_link( max( 1, (int) get_query_var( 'paged' ) ), false );
					$paged_query = wp_parse_url( $paged_url, PHP_URL_QUERY );
					if ( $paged_query ) {
						$paged_url = strtok( $paged_url, '?' );
						if ( ! $wp_rewrite->using_permalinks() ) {
							wp_parse_str( $paged_query, $paged_args );
							$paged_url = add_query_arg( rawurlencode_deep( array_intersect_key( $paged_args, array_flip( $wp->public_query_vars ) ) ), $paged_url );
						}
					}
					$seopress_titles_canonical = '<link rel="canonical" href="' . htmlspecialchars( urldecode( $paged_url ), ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401 ) . '">';
				} elseif ( is_singular() ) {
					$seopress_titles_canonical = '<link rel="canonical" href="' . htmlspecialchars( urldecode( (string) get_permalink( $post_id ) ), ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401 ) . '">';
				} else {
					$seopress_titles_canonical = '<link rel="canonical" href="' . htmlspecialchars( urldecode( $current_url ), ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401 ) . '">';
				}
			} finally {
				// WPML: close the scope opened above rather than naming the
				// language we came from. On WPML 5.0 a language code only ever
				// opens a scope, so restoring by name would open a second one
				// and leave the site switched for the rest of the page.
				seopress_wpml_close_language_switch( $wpml_scope );
			}

			// Hook on post canonical URL - 'seopress_titles_canonical'.
			if ( has_filter( 'seopress_titles_canonical' ) ) {
				$seopress_titles_canonical = apply_filters( 'seopress_titles_canonical', $seopress_titles_canonical );
			}
			echo $seopress_titles_canonical . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Meta tag assembled above, its values escaped at build time; third parties filter the whole tag.
		}
		add_action( 'wp_head', 'seopress_titles_canonical_hook', 1 );
	}
}
