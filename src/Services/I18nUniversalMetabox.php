<?php // phpcs:ignore

namespace SEOPress\Services;

use SEOPress\Helpers\Currencies;
use SEOPress\Helpers\Schemas\Course;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * I18nUniversalMetabox
 */
class I18nUniversalMetabox {

	/**
	 * Weekday names in the site language, Monday first, matching the day
	 * order used by the opening hours fields.
	 *
	 * @return array<int, string>
	 */
	protected function getWeekdays() {
		global $wp_locale;

		$days = array();

		// get_weekday() is Sunday-indexed; the opening hours start on Monday.
		foreach ( array( 1, 2, 3, 4, 5, 6, 0 ) as $index ) {
			$days[] = $wp_locale instanceof \WP_Locale ? $wp_locale->get_weekday( $index ) : '';
		}

		return $days;
	}

	/**
	 * The getTranslations function.
	 *
	 * @return array
	 */
	public function getTranslations() { // phpcs:ignore -- TODO: check if method is outside this class before renaming.

		return array(
			'generic'        => array(
				'pixels'                  => __( 'px', 'wp-seopress' ),
				'save'                    => __( 'Save', 'wp-seopress' ),
				'save_settings'           => __( 'Your settings have been saved.', 'wp-seopress' ),
				'save_error'              => __( 'We could not save your settings. The REST API may be disabled or unreachable.', 'wp-seopress' ),
				/* translators: %s: HTTP status code, e.g. 403. */
				'save_error_status'       => __( 'We could not save your settings. The server answered with HTTP %s.', 'wp-seopress' ),
				/* translators: 1: HTTP status code, e.g. 403. 2: error returned by WordPress, e.g. "Cookie check failed (rest_cookie_invalid_nonce)". */
				'save_error_rest'         => __( 'We could not save your settings. The server answered with HTTP %1$s: %2$s', 'wp-seopress' ),
				/* translators: %s: HTTP status code, e.g. 403. */
				'save_error_blocked'      => __( 'We could not save your settings. The request was blocked before it reached WordPress (HTTP %s), for example by a firewall or a security rule on the server.', 'wp-seopress' ),
				'yes'                     => __( 'Yes', 'wp-seopress' ),
				'cancel'                  => __( 'Cancel', 'wp-seopress' ),
				'confirm_remove_body'     => __( 'What was typed into it is lost. Nothing is removed until the post is saved.', 'wp-seopress' ),
				'good'                    => __( 'Good', 'wp-seopress' ),
				'expand'                  => __( 'Expand', 'wp-seopress' ),
				'close'                   => __( 'Close', 'wp-seopress' ),
				'title'                   => __( 'Title', 'wp-seopress' ),
				'twitter'                 => __( 'X', 'wp-seopress' ),
				'maximum_limit'           => __( 'maximum limit', 'wp-seopress' ),
				'choose_image'            => __( 'Choose an image', 'wp-seopress' ),
				'replace_image'           => __( 'Replace the image', 'wp-seopress' ),
				// The image field's URL is collapsed where the panel is
				// narrow: it is long, it wraps, and it is rarely read.
				'show_url'                => __( 'Show URL', 'wp-seopress' ),
				'hide_url'                => __( 'Hide URL', 'wp-seopress' ),
				'opening_hours_morning'   => __( 'Open in the morning?', 'wp-seopress' ),
				'opening_hours_afternoon' => __( 'Open in the afternoon?', 'wp-seopress' ),
				'opening_hours_closed'    => __( 'Closed all the day?', 'wp-seopress' ),
				'opening_hours_days'      => $this->getWeekdays(),
				// Accessible names for the time dropdowns, which carry no
				// visible label of their own.
				'opening_hours_morning_slot'   => __( 'Morning', 'wp-seopress' ),
				'opening_hours_afternoon_slot' => __( 'Afternoon', 'wp-seopress' ),
				'opening_hours_opens_hour'     => __( 'Opening hour', 'wp-seopress' ),
				'opening_hours_opens_minutes'  => __( 'Opening minutes', 'wp-seopress' ),
				'opening_hours_closes_hour'    => __( 'Closing hour', 'wp-seopress' ),
				'opening_hours_closes_minutes' => __( 'Closing minutes', 'wp-seopress' ),
				/* translators: 1: weekday, e.g. Monday. 2: time slot, e.g. Morning. 3: field, e.g. Opening hour. */
				'opening_hours_field_label'    => __( '%1$s, %2$s: %3$s', 'wp-seopress' ),
				'thumbnail'               => __( 'Thumbnail', 'wp-seopress' ),
				'x'                       => __( 'x', 'wp-seopress' ),
				'search_tag'              => __( 'Search a tag', 'wp-seopress' ),
				'no_result'               => __( 'No result found.', 'wp-seopress' ),
				'loading_data'            => __( 'Loading your data', 'wp-seopress' ),
				'tab_load_error'          => __( 'This section could not be loaded. Please reload the page and try again.', 'wp-seopress' ),
			),
			'services'       => array(
				'social_meta_tags_title' => __( 'Social meta tags', 'wp-seopress' ),
				'twitter'                => array(
					'title'                    => __( 'X Title', 'wp-seopress' ),
					'description'              => __( 'X Description', 'wp-seopress' ),
					'image'                    => __( 'X Image', 'wp-seopress' ),
					/* translators: %s X tag, eg: twitter:title */
					'missing'                  => __(
						'Your %s is missing!',
						'wp-seopress'
					),
					'we_founded'               => __( 'We found', 'wp-seopress' ),
					'we_founded_2'             => __( 'in your content.', 'wp-seopress' ),
					'help_twitter_title'       => __(
						'You should not use more than one twitter:title in your post content to avoid conflicts when sharing on social networks. X will take the last twitter:title tag from your source code. Below, the list:',
						'wp-seopress'
					),
					'help_twitter_description' => __(
						'You should not use more than one twitter:description in your post content to avoid conflicts when sharing on social networks. X will take the last twitter:description tag from your source code. Below, the list:',
						'wp-seopress'
					),
					'we_founded_tag'           => __( 'We found a', 'wp-seopress' ),
					'we_founded_tag_2'         => __( 'tag in your source code.', 'wp-seopress' ),
					/* translators: %s X tag, eg: twitter:title */
					'tag_empty'                => __(
						'Your %s tag is empty!',
						'wp-seopress'
					),

				),
				'open_graph'             => array(
					'title'               => __( 'Open Graph', 'wp-seopress' ),
					'description'         => __( 'Description', 'wp-seopress' ),
					'image'               => __( 'Image', 'wp-seopress' ),
					'url'                 => __( 'URL', 'wp-seopress' ),
					'site_name'           => __( 'Site Name', 'wp-seopress' ),
					/* translators: %s Facebook tag, eg: og:title */
					'missing'             => __(
						'Your Open Graph %s is missing!',
						'wp-seopress'
					),
					'we_founded'          => __( 'We found', 'wp-seopress' ),
					'we_founded_2'        => __( 'in your content.', 'wp-seopress' ),
					'help_og_title'       => __(
						'You should not use more than one og:title in your post content to avoid conflicts when sharing on social networks. Facebook will take the last og:title tag from your source code. Below, the list:',
						'wp-seopress'
					),
					'help_og_description' => __(
						'You should not use more than one og:description in your post content to avoid conflicts when sharing on social networks. Facebook will take the last og:description tag from your source code. Below, the list:',
						'wp-seopress'
					),
					'help_og_url'         => __(
						'You should not use more than one og:url in your post content to avoid conflicts when sharing on social networks. Facebook will take the last og:url tag from your source code. Below, the list:',
						'wp-seopress'
					),
					'help_og_site_name'   => __(
						'You should not use more than one og:site_name in your post content to avoid conflicts when sharing on social networks. Facebook will take the last og:site_name tag from your source code. Below, the list:',
						'wp-seopress'
					),
					'we_founded_tag'      => __( 'We found an Open Graph', 'wp-seopress' ),
					'we_founded_tag_2'    => __( 'tag in your source code.', 'wp-seopress' ),
					/* translators: %s Facebook tag, eg: og:title */
					'tag_empty'           => __(
						'Your Open Graph %s tag is empty!',
						'wp-seopress'
					),
				),
				'content_analysis'       => array(
					'meta_title'       => array(
						'title'               => __( 'Meta title', 'wp-seopress' ),
						'no_meta_title'       => __(
							'No custom title is set for this post. If the global meta title suits you, you can ignore this recommendation.',
							'wp-seopress'
						),
						/* translators: %s the resolved meta title */
						'from_global'         => __(
							'No custom title is set on this post, but one is generated from your global title settings (e.g. a custom field): %s',
							'wp-seopress'
						),
						'meta_title_found'    => __(
							'Target keywords were found in the Meta Title.',
							'wp-seopress'
						),
						/* translators: %1$s target keyword %2$s number of times */
						'meta_title_found_in' => __(
							'%1$s was found %2$s times.',
							'wp-seopress'
						),
						'empty_matches'       => __(
							'None of your target keywords were found in the Meta Title.',
							'wp-seopress'
						),
						'too_long'            => __( 'Your custom title is too long.', 'wp-seopress' ),
						'length'              => __( 'The length of your title is correct.', 'wp-seopress' ),

					),
					'meta_description' => array(
						'title'                     => __( 'Meta description', 'wp-seopress' ),
						'no_meta_description'       => __(
							'No custom meta description is set for this post. If the global meta description suits you, you can ignore this recommendation.',
							'wp-seopress'
						),
						/* translators: %s the resolved meta description */
						'from_global'               => __(
							'No custom meta description is set on this post, but one is generated from your global settings (e.g. a custom field): %s',
							'wp-seopress'
						),
						'meta_description_found'    => __(
							'Target keywords were found in the Meta description.',
							'wp-seopress'
						),
						/* translators: %1$s target keyword %2$s number of times */
						'meta_description_found_in' => __(
							'%1$s was found %2$s times.',
							'wp-seopress'
						),
						'no_meta_description_found' => __(
							'None of your target keywords were found in the Meta description.',
							'wp-seopress'
						),
						'too_long'                  => __(
							'You custom meta description is too long.',
							'wp-seopress'
						),
						'length'                    => __(
							'The length of your meta description is correct',
							'wp-seopress'
						),
					),
					'meta_robots'      => array(
						'title'                  => __( 'Meta robots', 'wp-seopress' ),
						'empty_metas'            => __(
							'We found no meta robots on this page. It means, your page is index,follow. Search engines will index it, and follow links. ',
							'wp-seopress'
						),
						/* translators: %s number of meta robots */
						'founded_multiple_metas' => __(
							'We found %s meta robots in your page. There is probably something wrong with your theme!',
							'wp-seopress'
						),
						'noindex_on'             => __(
							"is on! Search engines can't index this page.",
							'wp-seopress'
						),
						'noindex_off'            => __(
							'is off. Search engines will index this page.',
							'wp-seopress'
						),
						'nofollow_on'            => __(
							"is on! Search engines can't follow your links on this page.",
							'wp-seopress'
						),
						'nofollow_off'           => __(
							'is off. Search engines will follow links on this page.',
							'wp-seopress'
						),
						'noimageindex_on'        => __(
							'is on! Google will not index your images on this page (but if someone makes a direct link to one of your image in this page, it will be indexed).',
							'wp-seopress'
						),
						'noimageindex_off'       => __(
							'is off. Google will index the images on this page.',
							'wp-seopress'
						),
						'nosnippet_on'           => __(
							'is on! Search engines will not display a snippet of this page in search results.',
							'wp-seopress'
						),
						'nosnippet_off'          => __(
							'is off. Search engines will display a snippet of this page in search results.',
							'wp-seopress'
						),
					),
					'outbound_links'   => array(
						'title'                => __( 'Outbound Links', 'wp-seopress' ),
						'description'          => __(
							'Internet is built on the principle of hyperlink. It is therefore perfectly normal to make links between different websites. However, avoid making links to low quality sites, SPAM... If you are not sure about the quality of a site, add the attribute "nofollow" to your link.',
							'wp-seopress'
						),
						'no_outbound_links'    => __(
							"This page doesn't have any outbound links.",
							'wp-seopress'
						),
						/* translators: %s number of outbound links */
						'outbound_links_count' => __(
							'We found %s outbound links in your page. Below, the list:',
							'wp-seopress'
						),
					),
					'old_post'         => array(
						'bad'         => __( 'This post is a little old!', 'wp-seopress' ),
						'good'        => __(
							'The last modified date of this article is less than 1 year. Cool!',
							'wp-seopress'
						),
						'description' => __(
							'Search engines love fresh content. Update regularly your articles without entirely rewriting your content and give them a boost in search rankings. SEOPress takes care of the technical part.',
							'wp-seopress'
						),
						'title'       => __( 'Last modified date', 'wp-seopress' ),
					),
					'headings'         => array(
						/* translators: %1$s heading name, eg: h2, %2$s heading number, eg: 2 */
						'head'                      => __(
							'Target keywords were found in Heading %1$s (H%2$s).',
							'wp-seopress'
						),
						/* translators: %s heading number, eg: 2 */
						'heading_hn'                => __( 'Heading H%s', 'wp-seopress' ),
						'heading'                   => __( 'Heading', 'wp-seopress' ),
						'no_heading'                => __(
							'No custom title is set for this post. If the global meta title suits you, you can ignore this recommendation.',
							'wp-seopress'
						),
						/* translators: %1$s heading name, eg: h2, %2$s heading number, eg: 2 */
						'no_heading_detail'         => __(
							'No Heading %1$s (H%2$s) found in your content. This is required for both SEO and Accessibility!',
							'wp-seopress'
						),
						/* translators: %1$s heading name, eg: h2, %2$s heading number, eg: 2 */
						'no_target_keywords_detail' => __(
							'None of your target keywords were found in Heading %1$s (H%2$s).',
							'wp-seopress'
						),
						/* translators: %1$s heading name found %2$s times, eg: H2 was found 2 times */
						'match'                     => __(
							'%1$s was found %2$s times.',
							'wp-seopress'
						),
						/* translators: %s number of times a heading is found, eg: 1 */
						'count_h1'                  => __(
							'We found %s Heading 1 (H1) in your content.',
							'wp-seopress'
						),
						'count_h1_detail'           => __(
							'You should not use more than one H1 heading in your post content. The rule is simple: only one H1 for each web page. It is better for both SEO and accessibility. Below, the list:',
							'wp-seopress'
						),
						'below_h1'                  => __( 'Below the list:', 'wp-seopress' ),
						'title'                     => __( 'Headings', 'wp-seopress' ),
					),
					'images'           => array(
						'bad'                             => __(
							'We could not find any image in your content. Content with media is a plus for your SEO.',
							'wp-seopress'
						),
						'good'                            => __(
							'All alternative tags are filled in. Good work!',
							'wp-seopress'
						),
						'no_alternative_text'             => __(
							'No alternative text found for these images. Alt tags are important for both SEO and accessibility. Edit your images using the media library or your favorite page builder and fill in alternative text fields.',
							'wp-seopress'
						),
						'description_no_alternative_text' => __(
							'Note that we scan all your source code, it means, some missing alternative texts of images might be located in your header, sidebar or footer.',
							'wp-seopress'
						),
						'title'                           => __( 'Alternative texts of images', 'wp-seopress' ),
					),
					'internal_links'   => array(
						'description'          => __(
							'Internal links are important for SEO and user experience. Always try to link your content together, with quality link anchors.',
							'wp-seopress'
						),
						'no_internal_links'    => __(
							"This page doesn't have any internal links from other content. Links from archive pages are not considered internal links due to lack of context.",
							'wp-seopress'
						),
						/* translators: %s number of internal links */
						'internal_links_count' => __(
							'We found %s internal links in your page. Below, the list:',
							'wp-seopress'
						),
						'title'                => __( 'Internal Links', 'wp-seopress' ),
					),
					'kws_permalink'    => array(
						'no_apply' => __(
							"This is your homepage. This check doesn't apply here because there is no slug.",
							'wp-seopress'
						),
						'bad'      => __(
							'You should add one of your target keyword in your permalink.',
							'wp-seopress'
						),
						'good'     => __(
							'Cool, one of your target keyword is used in your permalink.',
							'wp-seopress'
						),
						'title'    => __( 'Keywords in permalink', 'wp-seopress' ),
					),
					'no_follow_links'  => array(
						/* translators: %s number of times a nofollow link is found, eg: 1 */
						'founded'    => __(
							'We found %s links with nofollow attribute in your page. Do not overuse nofollow attribute in links. Below, the list:',
							'wp-seopress'
						),
						'no_founded' => __(
							"This page doesn't have any nofollow links.",
							'wp-seopress'
						),
						'title'      => __( 'NoFollow Links', 'wp-seopress' ),
					),
					'content_depth'     => array(
						'title' => __( 'Content depth', 'wp-seopress' ),
					),
					'heading_hierarchy' => array(
						'title' => __( 'Heading structure', 'wp-seopress' ),
					),
					'content_media'     => array(
						'title' => __( 'Media in content', 'wp-seopress' ),
					),
					'content_structure' => array(
						'title' => __( 'Content readability', 'wp-seopress' ),
					),

				),
				'canonical_url'          => array(
					'title'                   => __( 'Canonical URL', 'wp-seopress' ),
					'head'                    => __(
						'A canonical URL is required by search engines to handle duplicate content.',
						'wp-seopress'
					),
					'no_canonical'            => __(
						"This page doesn't have any canonical URL because your post is set to <strong>noindex</strong>. This is normal.",
						'wp-seopress'
					),
					'no_canonical_no_index'   => __(
						"This page doesn't have any canonical URL.",
						'wp-seopress'
					),
					/* translators: %d number of times a canonical tag is found, singular form only */
					'canonicals_found'        => __( 'We found %d canonical URL in your source code. Below, the list:', 'wp-seopress' ),
					/* translators: %d number of times a canonical tag is found, plural form only */
					'canonicals_found_plural' => __( 'We found %d canonical URLs in your source code. Below, the list:', 'wp-seopress' ),
					'multiple_canonicals'     => __( 'You must fix this. Canonical URL duplication is bad for SEO.', 'wp-seopress' ),
					'duplicated'              => __( 'duplicated schema - x', 'wp-seopress' ),
				),
				'schemas'                => array(
					'title'      => __( 'Structured Data Types (schemas)', 'wp-seopress' ),
					'no_schema'  => __( 'No schemas found in the source code of this page. Get rich snippets in Google Search results and improve your visibility by adding structured data types (schemas) to your page.', 'wp-seopress' ),
					'head'       => __( 'We found these schemas in the source code of this page:', 'wp-seopress' ),
					'duplicated' => __( 'duplicated schema - x', 'wp-seopress' ),

				),
			),
			'constants'      => array(
				'tabs'     => array(
					'title_description_meta' => __( 'Titles & Metas', 'wp-seopress' ),
					'content_analysis'       => __( 'Content Analysis', 'wp-seopress' ),
					'schemas'                => __( 'Schemas', 'wp-seopress' ),
				),
				'sub_tabs' => array(
					'title_settings'   => __( 'Title settings', 'wp-seopress' ),
					'social'           => __( 'Social', 'wp-seopress' ),
					'advanced'         => __( 'Advanced', 'wp-seopress' ),
					'redirection'      => __( 'Redirection', 'wp-seopress' ),
					'google_news'      => __( 'Google News', 'wp-seopress' ),
					'video_sitemap'    => __( 'Video Sitemap', 'wp-seopress' ),
					'overview'         => __( 'Overview', 'wp-seopress' ),
					'inspect_url'      => __( 'Inspect URL', 'wp-seopress' ),
					'internal_linking' => __( 'Internal Link', 'wp-seopress' ),
					'indexing_history' => __( 'Indexing history', 'wp-seopress' ),
					'schema_manual'    => __( 'Manual', 'wp-seopress' ),
					'schema_automatic' => __( 'Automatic', 'wp-seopress' ),
				),
				// The Gutenberg sidebar lists one section per feature area,
				// so two of them name the area where the overlay's rail
				// named the view inside it.
				'sections' => array(
					'titles_description'    => __( 'Titles & Description', 'wp-seopress' ),
					'structured_data_types' => __( 'Structured Data Types', 'wp-seopress' ),
				),
			),
			'seo_bar'        => array(
				'title' => __( 'SEO', 'wp-seopress' ),
			),
			'sidebar'        => array(
				'ai_assistant'             => __( 'AI Assistant', 'wp-seopress' ),
				// Shown in the AI Assistant tab while PRO does not fill it,
				// one per reason (ModuleMetabox::getAiAssistantState()).
				'ai_assistant_pro'         => __( 'The AI Assistant comes with PRO: chat with your content, rewrite a block, generate your metas.', 'wp-seopress' ),
				'ai_assistant_off'         => __( 'The AI Assistant is turned off, or not available to your role.', 'wp-seopress' ),
				'ai_assistant_elsewhere'   => __( 'The AI Assistant opens in its own panel with this version. Update your plugins to have it here.', 'wp-seopress' ),
				'resize'                   => __( 'Resize the SEO sidebar', 'wp-seopress' ),
			),
			'forms'          => array(
				'maximum_limit'                  => __( 'maximum limit', 'wp-seopress' ),
				'maximum_recommended_limit'      => __( 'max recommended limit', 'wp-seopress' ),
				'meta_title_description'         => array(
					'section_description'                => __( 'Customize how your page appears in search results. The title and meta description are used by search engines to display your page in search results.', 'wp-seopress' ),
					'title'                              => __( 'Title', 'wp-seopress' ),
					'tooltip_title'                      => __( 'Meta Title', 'wp-seopress' ),
					'tooltip_description'                => __( "Titles are critical to give users a quick insight into the content of a result and why it's relevant to their query. It's often the primary piece of information used to decide which result to click on, so it's important to use high-quality titles on your web pages.", 'wp-seopress' ),
					'placeholder_title'                  => __( 'Enter your title', 'wp-seopress' ),
					'meta_description'                   => __( 'Meta description', 'wp-seopress' ),
					'tooltip_description_1'              => __( 'A meta description tag should generally inform and interest users with a short, relevant summary of what a particular page is about.', 'wp-seopress' ),
					'tooltip_description_2'              => __( "They are like a pitch that convince the user that the page is exactly what they're looking for.", 'wp-seopress' ),
					'tooltip_description_3'              => __( "There's no limit on how long a meta description can be, but the search result snippets are truncated as needed, typically to fit the device width.", 'wp-seopress' ),
					'placeholder_description'            => __( 'Enter your description', 'wp-seopress' ),
					'generate_ai'                        => __( 'Generate meta with AI', 'wp-seopress' ),
					'generate_ai_title'                  => __( 'Generate meta title with AI', 'wp-seopress' ),
					'generate_ai_description'            => __( 'Generate meta description with AI', 'wp-seopress' ),
					'generate_ai_facebook_title'         => __( 'Generate Facebook title with AI', 'wp-seopress' ),
					'generate_ai_facebook_description'   => __( 'Generate Facebook description with AI', 'wp-seopress' ),
					'generate_ai_twitter_title'          => __( 'Generate X title with AI', 'wp-seopress' ),
					'generate_ai_twitter_description'    => __( 'Generate X description with AI', 'wp-seopress' ),
					/* translators: %s Products archive meta settings page */
					'woocommerce_shop_page_notice'       => __( 'This is your <strong>Shop page</strong>. Go to <a href="%s"><strong>SEO > Titles & Metas > Archives > Products</strong></a> to edit your title and meta description.', 'wp-seopress' ),
				),
				'repeater_how_to'                => array(
					'title_step'       => __(
						'The title of the step (required)',
						'wp-seopress'
					),
					'description_step' => __(
						'The text of your step (required)',
						'wp-seopress'
					),
					'remove_step'      => __( 'Remove step', 'wp-seopress' ),
					'add_step'         => __( 'Add step', 'wp-seopress' ),
				),
				'repeater_negative_notes_review' => array(
					'title'  => __(
						'Your negative statement (required)',
						'wp-seopress'
					),
					'remove' => __( 'Remove note', 'wp-seopress' ),
					'add'    => __( 'Add a statement', 'wp-seopress' ),
				),
				'repeater_positive_notes_review' => array(
					'title'  => __(
						'Your positive statement (required)',
						'wp-seopress'
					),
					'remove' => __( 'Remove note', 'wp-seopress' ),
					'add'    => __( 'Add a statement', 'wp-seopress' ),
				),
				'repeater_course_offers'         => array(
					'title'         => __( 'Offer', 'wp-seopress' ),
					'remove'        => __( 'Remove offer', 'wp-seopress' ),
					'add'           => __( 'Add an offer', 'wp-seopress' ),
					'category'      => __( 'Category', 'wp-seopress' ),
					'priceCurrency' => __( 'Currency', 'wp-seopress' ),
					'price'         => __( 'Price', 'wp-seopress' ),
					'currencies'    => Currencies::getOptions(),
					'categories'    => Course::getCategories(),
				),
				'repeater_course_instances'      => array(
					'title'             => __( 'Instance', 'wp-seopress' ),
					'remove'            => __( 'Remove instance', 'wp-seopress' ),
					'add'               => __( 'Add an instance', 'wp-seopress' ),
					'courseMode'        => __( 'Course Mode', 'wp-seopress' ),
					'location'          => __( 'Location', 'wp-seopress' ),
					'duration'          => __( 'Duration', 'wp-seopress' ),
					'repeatCount'       => __( 'Repeat count', 'wp-seopress' ),
					'repeatFrequency'   => __( 'Repeat frequency', 'wp-seopress' ),
					'startDate'         => __( 'Start Date', 'wp-seopress' ),
					'endDate'           => __( 'End Date', 'wp-seopress' ),
					'courseModes'       => Course::getCourseModes(),
					'repeatFrequencies' => Course::getRepeatFrequencies(),
				),
			),
			'google_preview' => array(
				'title'        => __( 'Google Snippet Preview', 'wp-seopress' ),
				'description'  => __(
					'How your page will look in Google search results once published.',
					'wp-seopress'
				),
				'desktop_title' => __( 'Desktop', 'wp-seopress' ),
				'mobile_title' => __( 'Mobile', 'wp-seopress' ),
			),
			'components'     => array(
				'repeated_faq' => array(
					'empty_question' => __(
						'Empty Question',
						'wp-seopress'
					),
					'empty_answer'   => __(
						'Empty Answer',
						'wp-seopress'
					),
					'question'       => __(
						'Question (required)',
						'wp-seopress'
					),
					'answer'         => __(
						'Answer (required)',
						'wp-seopress'
					),
					'remove'         => __( 'Remove question', 'wp-seopress' ),
					'add'            => __( 'Add question', 'wp-seopress' ),
				),
			),
			'layouts'        => array(
				// Empty state of a metabox emptied by the Advanced, Security
				// role restrictions. The title and description are shown to
				// everyone: they only say the screen was emptied on purpose,
				// which is what the three bug reports were missing. The
				// "_where" strings name the menu and the settings, so they go
				// only to users who can open that screen (ADMIN_URL_SECURITY
				// is empty for the others): pointing an author at a menu they
				// cannot reach helps nobody, and a white-labelled install may
				// have renamed or removed it.
				'main'              => array(
					'no_access_title'           => __( 'This metabox is restricted', 'wp-seopress' ),
					'no_access_description'     => __(
						'Your user role has been prevented from editing SEO data, so there is nothing to show here. This is a setting, not an error.',
						'wp-seopress'
					),
					'no_access_where'           => __(
						'It comes from the role restrictions in SEO, Advanced, Security: "SEO metaboxes" and "Content Analysis". Unticking your role there brings this panel back.',
						'wp-seopress'
					),
					'no_access_section_title'   => __( 'This section is restricted', 'wp-seopress' ),
					'no_access_section_where'   => __(
						'Your role has been prevented from editing this section in SEO, Advanced, Security. The other sections in the menu are still available.',
						'wp-seopress'
					),
					'no_access_cta'             => __( 'Open security settings', 'wp-seopress' ),
					'no_access_ask_admin'     => __(
						'This comes from a role restriction set on this site. Contact your site administrator if you need access.',
						'wp-seopress'
					),
				),
				'meta_robot'        => array(
					/* translators: %s documentation URL */
					'title'                                => __(
						"You cannot uncheck a parameter? This is normal, and it's most likely defined in the <a href='%s'>global settings of the plugin.</a>",
						'wp-seopress'
					),
					'robots_index_description'             => __(
						'Do not display this page in search engine results / XML - HTML sitemaps <strong>(noindex)</strong>',
						'wp-seopress'
					),
					'robots_index_tooltip_title'           => __( '"noindex" robots meta tag', 'wp-seopress' ),
					'robots_index_tooltip_description_1'   => __(
						'By checking this option, you will add a meta robots tag with the value "noindex".',
						'wp-seopress'
					),
					'robots_index_tooltip_description_2'   => __(
						'Search engines will not index this URL in the search results.',
						'wp-seopress'
					),
					'robots_follow_description'            => __( 'Do not follow links for this page <strong>(nofollow)</strong>', 'wp-seopress' ),
					'robots_follow_tooltip_title'          => __( '"nofollow" robots meta tag', 'wp-seopress' ),
					'robots_follow_tooltip_description_1'  => __(
						'By checking this option, you will add a meta robots tag with the value "nofollow".',
						'wp-seopress'
					),
					'robots_follow_tooltip_description_2'  => __(
						'Search engines will not follow links from this URL.',
						'wp-seopress'
					),
					'robots_snippet_description'           => __(
						'Do not display a description in search results for this page <strong>(nosnippet)</strong>',
						'wp-seopress'
					),
					'robots_snippet_tooltip_title'         => __( '"nosnippet" robots meta tag', 'wp-seopress' ),
					'robots_snippet_tooltip_description_1' => __(
						'By checking this option, you will add a meta robots tag with the value "nosnippet".',
						'wp-seopress'
					),
					'robots_imageindex_description'        => __( 'Do not index images for this page <strong>(noimageindex)</strong>', 'wp-seopress' ),
					'robots_imageindex_tooltip_title'      => __( '"noimageindex" robots meta tag', 'wp-seopress' ),
					'robots_imageindex_tooltip_description_1' => __(
						'By checking this option, you will add a meta robots tag with the value "noimageindex".',
						'wp-seopress'
					),
					'robots_imageindex_tooltip_description_2' => __(
						'Note that your images can always be indexed if they are linked from other pages.',
						'wp-seopress'
					),
				),
				'inspect_url'       => array(
					'description'                       => __(
						'Inspect the current post URL with Google Search Console and get informations about your indexing, crawling, rich snippets and more.',
						'wp-seopress'
					),
					'verdict_unspecified'               => array(
						'title'       => __( 'Unknown verdict', 'wp-seopress' ),
						'description' => __(
							'The URL has been indexed, can appear in Google Search results, and no problems were found with any enhancements found in the page (structured data, linked AMP pages, and so on).',
							'wp-seopress'
						),
					),
					'pass'                              => array(
						'title'       => __( 'URL is on Google', 'wp-seopress' ),
						'description' => __(
							'The URL has been indexed, can appear in Google Search results, and no problems were found with any enhancements found in the page (structured data, linked AMP pages, and so on).',
							'wp-seopress'
						),
					),
					'partial'                           => array(
						'title'       => __( 'URL is on Google, but has issues', 'wp-seopress' ),
						'description' => __(
							'The URL has been indexed and can appear in Google Search results, but there are some problems that might prevent it from appearing with the enhancements that you applied to the page. This might mean a problem with an associated AMP page, or malformed structured data for a rich result (such as a recipe or job posting) on the page.',
							'wp-seopress'
						),
					),
					'fail'                              => array(
						'title'       => __(
							'URL is not on Google: Indexing errors',
							'wp-seopress'
						),
						'description' => __(
							'There was at least one critical error that prevented the URL from being indexed, and it cannot appear in Google Search until those issues are fixed.',
							'wp-seopress'
						),
					),
					'neutral'                           => array(
						'title'       => __( 'URL is not on Google', 'wp-seopress' ),
						'description' => __(
							'This URL won‘t appear in Google Search results, but we think that was your intention. Common reasons include that the page is password-protected or robots.txt protected, or blocked by a noindex directive.',
							'wp-seopress'
						),
					),
					'indexing_state_unspecified'        => __( 'Unknown indexing status.', 'wp-seopress' ),
					'indexing_allowed'                  => __( 'Indexing allowed.', 'wp-seopress' ),
					'blocked_by_meta_tag'               => __(
						"Indexing not allowed, 'noindex' detected in 'robots' meta tag.",
						'wp-seopress'
					),
					'blocked_by_http_header'            => __(
						"Indexing not allowed, 'noindex' detected in 'X-Robots-Tag' http header.",
						'wp-seopress'
					),
					'blocked_by_robots_txt'             => __(
						'Indexing not allowed, blocked to Googlebot with a robots.txt file.',
						'wp-seopress'
					),
					'page_fetch_state_unspecified'      => __( 'Unknown fetch state.', 'wp-seopress' ),
					'successful'                        => __( 'Successful fetch.', 'wp-seopress' ),
					'soft_404'                          => __( 'Soft 404.', 'wp-seopress' ),
					'blocked_robots_txt'                => __( 'Blocked by robots.txt.', 'wp-seopress' ),
					'not_found'                         => __( 'Not found (404).', 'wp-seopress' ),
					'access_denied'                     => __(
						'Blocked due to unauthorized request (401).',
						'wp-seopress'
					),
					'server_error'                      => __( 'Server error (5xx).', 'wp-seopress' ),
					'redirect_error'                    => __( 'Redirection error.', 'wp-seopress' ),
					'access_forbidden'                  => __( 'Blocked due to access forbidden (403).', 'wp-seopress' ),
					'blocked_4xx'                       => __(
						'Blocked due to other 4xx issue (not 403, 404).',
						'wp-seopress'
					),
					'internal_crawl_error'              => __( 'Internal error.', 'wp-seopress' ),
					'invalid_url'                       => __( 'Invalid URL.', 'wp-seopress' ),
					'crawling_user_agent_unspecified'   => __( 'Unknown user agent.', 'wp-seopress' ),
					'desktop'                           => __( 'Googlebot desktop', 'wp-seopress' ),
					'mobile'                            => __( 'Googlebot smartphone', 'wp-seopress' ),
					'robots_txt_state_unspecified'      => __(
						'Unknown robots.txt state, typically because the page wasn‘t fetched or found, or because robots.txt itself couldn‘t be reached.',
						'wp-seopress'
					),
					'disallowed'                        => __( 'Crawl blocked by robots.txt.', 'wp-seopress' ),
					'mobile_verdict_unspecified_title'  => __( 'No data available', 'wp-seopress' ),
					'mobile_verdict_unspecified_description' => __(
						"For some reason we couldn't retrieve the page or test its mobile-friendliness. Please wait a bit and try again.",
						'wp-seopress'
					),
					'mobile_pass_title'                 => __( 'Page is mobile friendly', 'wp-seopress' ),
					'mobile_pass_description'           => __(
						'The page should probably work well on a mobile device.',
						'wp-seopress'
					),
					'mobile_fail_title'                 => __( 'Page is not mobile friendly', 'wp-seopress' ),
					'mobile_fail_description'           => __(
						'The page won‘t work well on a mobile device because of a few issues.',
						'wp-seopress'
					),
					'rich_snippets_verdict_unspecified' => __( 'No data available', 'wp-seopress' ),
					'rich_snippets_pass'                => __( 'Your Rich Snippets are valid', 'wp-seopress' ),
					'rich_snippets_fail'                => __( 'Your Rich Snippets are not valid', 'wp-seopress' ),
					'discovery'                         => __( 'Discovery', 'wp-seopress' ),
					'discovery_sitemap'                 => __( 'Sitemaps', 'wp-seopress' ),
					'discovery_referring_urls'          => __( 'Referring page', 'wp-seopress' ),
					'crawl'                             => __( 'Crawl', 'wp-seopress' ),
					'crawl_last_crawl_time'             => __( 'Last crawl', 'wp-seopress' ),
					'crawl_crawled_as'                  => __( 'Crawled as', 'wp-seopress' ),
					'crawl_allowed'                     => __( 'Crawl allowed?', 'wp-seopress' ),
					'crawl_page_fetch'                  => __( 'Page fetch', 'wp-seopress' ),
					'crawl_indexing'                    => __( 'Indexing allowed?', 'wp-seopress' ),
					'indexing_title'                    => __( 'Indexing', 'wp-seopress' ),
					'indexing_user_canonical'           => __( 'User-declared canonical', 'wp-seopress' ),
					'indexing_google_canonical'         => __( 'Google-selected canonical', 'wp-seopress' ),
					'enhancements_title'                => __( 'Enhancements', 'wp-seopress' ),
					'enhancements_mobile'               => __( 'Mobile Usability', 'wp-seopress' ),
					'enhancements_rich_snippets'        => __( 'Rich Snippets detected', 'wp-seopress' ),
					'btn_inspect_url'                   => __( 'Inspect URL with Google', 'wp-seopress' ),
					'notice_empty_api_key'              => __(
						'No data found, click Inspect URL button above.',
						'wp-seopress'
					),
					'notice_no_api_key'                 => __( 'No Google API key found.', 'wp-seopress' ),
					'fix_this'                          => __( 'Fix this', 'wp-seopress' ),
					'btn_full_report'                   => __( 'View Full Report', 'wp-seopress' ),
				),
				'video_sitemap'     => array(
					'btn_remove_video' => __(
						'Remove video',
						'wp-seopress'
					),
					'btn_add_video'    => __( 'Add video', 'wp-seopress' ),
				),
				'internal_linking'  => array(
					'matching'       => __( 'Matching word:', 'wp-seopress' ),
					'copy'           => __( 'Copy link', 'wp-seopress' ),
					'open'           => __( 'Open', 'wp-seopress' ),
					'edit'           => __( 'Edit', 'wp-seopress' ),
					'description_1'  => __(
						'Internal links are important for SEO and user experience. Always try to link your content together, with quality link anchors.',
						'wp-seopress'
					),
					'description_2'  => __(
						'Here is a list of articles related to your content, sorted by relevance, that you should link to.',
						'wp-seopress'
					),
					'no_suggestions' => __( 'No suggestion of internal links.', 'wp-seopress' ),
					'copied'         => __(
						'Link copied in the clipboard',
						'wp-seopress'
					),
					'copy_failed'    => __(
						'Unable to copy the link. Please copy it manually.',
						'wp-seopress'
					),
					/* translators: %s post title */
					'copy_link'      => __( 'Copy %s link', 'wp-seopress' ),
					'open_link'      => __(
						'Open this link in a new window',
						'wp-seopress'
					),
					/* translators: %s post title */
					'open_link_aria' => __( 'Open %s in a new window', 'wp-seopress' ),
					'edit_link'      => __(
						'Edit this link in a new window',
						'wp-seopress'
					),
					/* translators: %s post title */
					'edit_link_aria' => __( 'Edit %s link', 'wp-seopress' ),
				),
				'content_analysis'  => array(
					'description'                    => __(
						'Enter a few keywords for analysis to help you write optimized content.',
						'wp-seopress'
					),
					'title_severity'                 => /* translators: %s degree of severity, eg: low */ __( 'Degree of severity: %s', 'wp-seopress' ),
					'severity_high'                  => _x( 'high', 'content analysis severity', 'wp-seopress' ),
					'severity_medium'                => _x( 'medium', 'content analysis severity', 'wp-seopress' ),
					'severity_low'                   => _x( 'low', 'content analysis severity', 'wp-seopress' ),
					'severity_good'                  => _x( 'good', 'content analysis severity', 'wp-seopress' ),
					'target_keywords'                => __( 'Target keywords', 'wp-seopress' ),
					'target_keywords_description'    => __(
						'Separate target keywords by pressing Enter.',
						'wp-seopress'
					),
					'target_keywords_edit_hint'      => __(
						'Double-click a keyword to edit it.',
						'wp-seopress'
					),
					'target_keywords_multiple_usage' => __(
						'You should avoid using multiple times the same keyword for different pages. Try to consolidate your content into one single page.',
						'wp-seopress'
					),
					'target_keywords_details'        => __( '(URL using this keyword)', 'wp-seopress' ),
					'target_keywords_placeholder'    => __(
						'Enter your target keywords',
						'wp-seopress'
					),
					'btn_refresh_analysis'           => __( 'Refresh analysis', 'wp-seopress' ),
					'target_keywords_save_now'       => __( 'Save now', 'wp-seopress' ),
					'target_keywords_saving'         => __( 'Saving…', 'wp-seopress' ),
					'help_target_keywords'           => __(
						'To get the most accurate analysis, save your post first. We analyze all of your source code as a search engine would.',
						'wp-seopress'
					),
					'google_suggestions'             => __( 'Get suggestions from Google', 'wp-seopress' ),
					'google_suggestions_description' => __(
						'Start typing a keyword: Google\'s autocomplete suggestions appear in the dropdown. Pick one to add it to your target keywords.',
						'wp-seopress'
					),
					'should_be_improved'             => __( 'Should be improved', 'wp-seopress' ),
					'keyword_singular'               => __( 'The keyword:', 'wp-seopress' ),
					'keyword_plural'                 => __( 'These keywords:', 'wp-seopress' ),
					'already_used_singular'          => /* translators: %d number of times a target keyword is used, singular form only */ __( 'is already used %d time', 'wp-seopress' ),
					'already_used_plural'            => /* translators: %d number of times a target keyword is used, plural form only */ __( 'is already used %d times', 'wp-seopress' ),
					'btn_ignore_issue'               => __( 'Ignore for this page', 'wp-seopress' ),
					'btn_restore_issue'              => __( 'Restore this check', 'wp-seopress' ),
					'ignore_hint'                    => __( 'This check is skipped on this page only, including after you edit it again. Other pages are not affected.', 'wp-seopress' ),
					'ignored_badge'                  => __( 'Ignored', 'wp-seopress' ),
					'show_ignored'                   => __( 'Show ignored', 'wp-seopress' ),
					'ignored_count_singular'         => /* translators: %d number of ignored checks, singular */ __( '%d check ignored on this page', 'wp-seopress' ),
					'ignored_count_plural'           => /* translators: %d number of ignored checks, plural */ __( '%d checks ignored on this page', 'wp-seopress' ),
				),
				'schemas_manual'    => array(
					'description'      => __( 'It is recommended to enter as many properties as possible to maximize the chances of getting a rich snippet in Google search results.', 'wp-seopress' ),
					'schema'           => __( 'Schema', 'wp-seopress' ),
					'select_data_type' => __( 'Select your schema type', 'wp-seopress' ),
					'remove'           => __( 'Delete', 'wp-seopress' ),
					'remove_confirm_title' => __( 'Delete this schema?', 'wp-seopress' ),
					/* translators: %s schema name, e.g. "Article (WebPage)" */
					'remove_confirm_body'  => __( 'The %s schema will be removed from this post. Nothing is deleted until the post is saved.', 'wp-seopress' ),
					'remove_cancel'        => __( 'Cancel', 'wp-seopress' ),
					'add'              => __( 'Add a schema', 'wp-seopress' ),
					'validate_schema'  => __( 'Validate my schema', 'wp-seopress' ),
					'validate_schema_many' => __( 'Validate my schemas', 'wp-seopress' ),
					'validate_schema_unpublished' => __( 'Publish this post first to validate its schema. Google can only test a live, public URL.', 'wp-seopress' ),
					'validate_schema_org'         => __( 'Schema Markup Validator', 'wp-seopress' ),
					'validate_schema_hint'        => __( 'The Schema Markup Validator checks schema.org markup. Google’s test only reports supported rich result types; a missing type there does not mean your markup is absent.', 'wp-seopress' ),
				),
				'schemas_automatic' => array(
					'description'     => __( 'These schemas are automatically applied to this post based on rules defined in your Schemas library. You can override values per post here, or disable individual schemas.', 'wp-seopress' ),
					'count_singular'  => /* translators: %s number of automatic schemas */ __( 'You have %s automatic schema:', 'wp-seopress' ),
					'count_plural'    => /* translators: %s number of automatic schemas */ __( 'You have %s automatic schemas:', 'wp-seopress' ),
					'disable_all'     => __( 'Disable all automatic schemas for this post', 'wp-seopress' ),
					'disable_one'     => __( 'Disable this automatic schema for this post', 'wp-seopress' ),
					'edit_schema'     => __( 'Edit', 'wp-seopress' ),
					'no_overrides'    => __( 'This schema has no overridable fields. Mark fields as "Manual single" in the schema editor to expose them per post.', 'wp-seopress' ),
					'empty_state'     => __( 'No automatic schemas match this post.', 'wp-seopress' ),
					'type_label'      => __( 'Type:', 'wp-seopress' ),
					'validate_schema' => __( 'Validate my schema', 'wp-seopress' ),
					'validate_schema_many' => __( 'Validate my schemas', 'wp-seopress' ),
					'validate_schema_unpublished' => __( 'Publish this post first to validate its schema. Google can only test a live, public URL.', 'wp-seopress' ),
					'validate_schema_org'         => __( 'Schema Markup Validator', 'wp-seopress' ),
					'validate_schema_hint'        => __( 'The Schema Markup Validator checks schema.org markup. Google’s test only reports supported rich result types; a missing type there does not mean your markup is absent.', 'wp-seopress' ),
				),
				'social'            => array(
					'title'          => /* translators: %s post title */ __(
						'LinkedIn, Instagram, WhatsApp and Pinterest use the same social metadata as Facebook. X does the same if no X Cards tags are defined below. <a href="https://developers.facebook.com/tools/debug/sharing/?q=%s" target="_blank">Ask Facebook to update its cache <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false" style="vertical-align:middle;margin-right:4px;"><path d="M19.5 4.5h-7V6h4.44l-5.97 5.97 1.06 1.06L18 7.06v4.44h1.5v-7Zm-13 1a2 2 0 0 0-2 2v10a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-3H17v3a.5.5 0 0 1-.5.5h-10a.5.5 0 0 1-.5-.5v-10a.5.5 0 0 1 .5-.5h3V5.5h-3Z"></path></svg></a>',
						'wp-seopress'
					),
					// Headings of the two groups of fields, each naming the
					// platform whose metadata the fields below it describe.
					'facebook'       => __( 'Facebook', 'wp-seopress' ),
					'x'              => _x( 'X', 'the social network formerly known as Twitter', 'wp-seopress' ),
					'facebook_title' => __(
						'Ask Facebook to update its cache',
						'wp-seopress'
					),
					'twitter_title'  => __(
						'Preview your X Cards using the official validator',
						'wp-seopress'
					),
				),
				'social_preview'    => array(
					'facebook' => array(
						'title'                 => __( 'Facebook Preview', 'wp-seopress' ),
						'description'           => __(
							'This is what your post will look like in Facebook. You have to publish your post to get the Facebook Preview.',
							'wp-seopress'
						),
						'ratio'                 => __( 'Your image ratio is:', 'wp-seopress' ),
						'ratio_info'            => __( 'The closer to 1.91 the better.', 'wp-seopress' ),
						'img_filesize'          => __( 'Your filesize is: ', 'wp-seopress' ),
						'filesize_is_too_large' => __( 'This is superior to 300KB. WhatsApp will not use your image.', 'wp-seopress' ),
						'min_size'              => __(
							'Minimun size for Facebook is <strong>200x200px</strong>. Please choose another image.',
							'wp-seopress'
						),
						'file_support'          => __(
							'File type not supported by Facebook. Please choose another image.',
							'wp-seopress'
						),
						'error_image'           => __(
							'File error. Please choose another image.',
							'wp-seopress'
						),
						'choose_image'          => __( 'Please choose an image', 'wp-seopress' ),
					),
					'twitter'  => array(
						'title'        => __( 'X Preview', 'wp-seopress' ),
						'description'  => __(
							'This is what your post will look like in X. You have to publish your post to get the X Preview.',
							'wp-seopress'
						),
						'ratio'        => __( 'Your image ratio is:', 'wp-seopress' ),
						'ratio_info'   => __(
							'The closer to 1 the better (with large card, 2 is better).',
							'wp-seopress'
						),
						'min_size'     => __(
							'Minimun size for X is <strong>144x144px</strong>. Please choose another image.',
							'wp-seopress'
						),
						'file_support' => __(
							'File type not supported by X. Please choose another image.',
							'wp-seopress'
						),
						'error_image'  => __(
							'File error. Please choose another image.',
							'wp-seopress'
						),
						'choose_image' => __( 'Please choose an image', 'wp-seopress' ),

					),
				),
				'advanced'         => array(
					'title'                                          => __( 'Meta robots settings', 'wp-seopress' ),
					'tooltip_canonical'                              => __(
						'Canonical URL',
						'wp-seopress'
					),
					'tooltip_canonical_description'                  => __(
						'A canonical URL is the URL of the page that Google thinks is most representative from a set of duplicate pages on your site.',
						'wp-seopress'
					),
					'tooltip_canonical_description_2'                => __(
						'For example, if you have URLs for the same page (for example: example.com?dress=1234 and example.com/dresses/1234), Google chooses one as canonical.',
						'wp-seopress'
					),
					'tooltip_canonical_description_3'                => __(
						'Note that the pages do not need to be absolutely identical; minor changes in sorting or filtering of list pages do not make the page unique (for example, sorting by price or filtering by item color). The canonical can be in a different domain than a duplicate.',
						'wp-seopress'
					),
					'freeze_modified_date_section'                   => __( 'Last modified date', 'wp-seopress' ),
					'current_modified_date'                          => __( 'Current modified date:', 'wp-seopress' ),
					'freeze_modified_date_tooltip_title'             => __( 'Freeze last modified date', 'wp-seopress' ),
					'freeze_modified_date_tooltip_description'       => __(
						'Enable this option to prevent the last modified date from being updated when you save this post. This is recommended for minor updates like fixing typos, formatting changes, or copyright updates that don\'t constitute significant content changes. Google recommends only updating the lastmod date for significant content updates.',
						'wp-seopress'
					),
				),
			),
		);
	}
}
