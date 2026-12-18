<?php // phpcs:ignore

namespace SEOPress\Services\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use SEOPress\Constants\Options;

/**
 * SitemapOption
 */
class SitemapOption {

	const NAME_SERVICE = 'SitemapOption';

	/**
	 * SEOPress internal post types (free, PRO, Insights): non-public storage
	 * that must never be exposed in a sitemap, whatever the stored option says.
	 *
	 * @since 10.1
	 * @var array
	 */
	const INTERNAL_POST_TYPES = array(
		'seopress_404',
		'seopress_schemas',
		'seopress_bot',
		'seopress_rankings',
		'seopress_backlinks',
		'seopress_p1_rankings',
	);

	/**
	 * The getOption function.
	 *
	 * @since 4.3.0
	 *
	 * @return array
	 */
	public function getOption() { // phpcs:ignore -- TODO: check if method is outside this class before renaming.
		return get_option( Options::KEY_OPTION_SITEMAP );
	}

	/**
	 * The searchOptionByKey function.
	 *
	 * @since 4.3.0
	 *
	 * @return string|nul
	 *
	 * @param string $key The key.
	 */
	protected function searchOptionByKey( $key ) { // phpcs:ignore -- TODO: check if method is outside this class before renaming.
		$data = $this->getOption();

		if ( empty( $data ) ) {
			return null;
		}

		if ( ! isset( $data[ $key ] ) ) {
			return null;
		}

		return $data[ $key ];
	}

	/**
	 * The isEnabled function.
	 *
	 * @since 4.3.0
	 *
	 * @return string|null
	 */
	public function isEnabled() { // phpcs:ignore -- TODO: check if method is outside this class before renaming.
		return $this->searchOptionByKey( 'seopress_xml_sitemap_general_enable' );
	}

	/**
	 * The post type or taxonomy names the settings screen offers.
	 *
	 * The screen builds both lists from `WordPressData` (see
	 * `Actions\Admin\ModuleSettings::getSitemapPostTypes()`), so the sitemap
	 * asks the same service instead of re-deriving the rule. Repeating
	 * `is_post_type_viewable()` here would diverge in both directions: a
	 * `public => false, publicly_queryable => true` type is viewable yet absent
	 * from the screen, and a type added back through the `seopress_post_types`
	 * or `seopress_get_taxonomies_list` filters is on the screen yet would be
	 * dropped from the sitemap. Either way the user sees a ticked box that does
	 * not match what `/sitemaps.xml` serves.
	 *
	 * Not cached, although a single sitemap render asks six times between the
	 * index template, the per-type routes and PRO: both getters read registries
	 * that are already in memory and run no query, measured at 0.02 ms for the
	 * six calls on a site with 24 post types and 16 taxonomies. A cache would
	 * only add a way to serve a list built before a late registration or a late
	 * filter.
	 *
	 * @since 10.5.0
	 *
	 * @param string $kind `post_types` or `taxonomies`.
	 *
	 * @return array List of names, empty when the service is unavailable.
	 */
	protected function getOfferedNames( $kind ) { // phpcs:ignore -- matches the camelCase used across this service.
		$data = seopress_get_service( 'WordPressData' );

		if ( null === $data ) {
			return array();
		}

		$offered = 'taxonomies' === $kind ? $data->getTaxonomies() : $data->getSitemapPostTypes();

		return array_keys( (array) $offered );
	}

	/**
	 * Drop the entries the settings screen does not offer.
	 *
	 * An empty offered list means the service answered nothing, which on a real
	 * install cannot happen (`post` and `page` are always there). Treating it as
	 * "nothing is allowed" would empty the whole sitemap on a broken request, so
	 * the stored list is returned untouched instead.
	 *
	 * @since 10.5.0
	 *
	 * @param array  $list The stored include list.
	 * @param string $kind `post_types` or `taxonomies`.
	 *
	 * @return array
	 */
	protected function keepOfferedOnly( $list, $kind ) { // phpcs:ignore -- matches the camelCase used across this service.
		$offered = $this->getOfferedNames( $kind );

		if ( empty( $offered ) ) {
			return $list;
		}

		foreach ( array_keys( $list ) as $name ) {
			if ( ! in_array( $name, $offered, true ) ) {
				unset( $list[ $name ] );
			}
		}

		return $list;
	}

	/**
	 * The getPostTypesList function.
	 *
	 * @since 4.3.0
	 *
	 * @return string|null
	 */
	public function getPostTypesList() { // phpcs:ignore -- TODO: check if method is outside this class before renaming.
		$post_types = $this->searchOptionByKey( 'seopress_xml_sitemap_post_types_list' );

		// SEOPress internal post types (redirections, schemas, broken links,
		// Insights rankings/backlinks) are non-public storage: never expose them
		// in a sitemap, even if a hand-edited or imported option flags them as
		// included. The settings UI never offers them, so such an entry can only
		// come from outside the UI. Kept as its own pass because it also applies
		// before `init`, when the offered list is not available yet.
		if ( is_array( $post_types ) ) {
			foreach ( self::INTERNAL_POST_TYPES as $internal_post_type ) {
				unset( $post_types[ $internal_post_type ] );
			}

			// Unticking a post type only clears its `include` flag, so the key
			// survives forever, including after the plugin that registered the
			// post type is uninstalled or switched it to `public => false`. Its
			// posts stay in the database, and WP_Query happily returns them
			// because it filters on the `post_type` column without checking that
			// anything registered it. The sitemap then listed a post type the
			// settings screen no longer shows, so the user could not untick it,
			// with permalinks that 404 (issues #1948 and #2307). The stored entry
			// is left alone, so the post type is back as soon as it is offered
			// again.
			//
			// Only once `init` has run: post types are registered on that hook,
			// so filtering before it would drop every custom post type from a
			// caller that asked early, which is a far worse failure than the one
			// being fixed.
			if ( did_action( 'init' ) ) {
				$post_types = $this->keepOfferedOnly( $post_types, 'post_types' );
			}
		}

		return $this->normalizeIncludeList( $post_types );
	}

	/**
	 * The getTaxonomiesList function.
	 *
	 * @since 4.3.0
	 *
	 * @return string|null
	 */
	public function getTaxonomiesList() { // phpcs:ignore -- TODO: check if method is outside this class before renaming.
		$taxonomies = $this->searchOptionByKey( 'seopress_xml_sitemap_taxonomies_list' );

		// Same rule, and the same source of truth, as getPostTypesList(): a
		// taxonomy that is gone, or that the settings screen stopped offering
		// after it was ticked, must leave the sitemaps since the user can no
		// longer untick it (issue #2307).
		if ( is_array( $taxonomies ) && did_action( 'init' ) ) {
			$taxonomies = $this->keepOfferedOnly( $taxonomies, 'taxonomies' );
		}

		return $this->normalizeIncludeList( $taxonomies );
	}

	/**
	 * Normalize a post type / taxonomy include list to the shape the settings
	 * screen writes, `key => array( 'include' => '1' )`.
	 *
	 * An imported, migrated or hand-edited option can hold a bare scalar
	 * instead, `key => '1'`. Consumers then either loop over a string, which
	 * raises `foreach() argument must be of type array|object`, or read
	 * `$list[ $key ]['include']` off a string and silently get nothing, which
	 * is how a sitemap ends up advertised in the index while answering 404.
	 *
	 * Both plugins read these two lists from six different places. Normalizing
	 * once here fixes all of them, rather than guarding each loop and missing
	 * the next one.
	 *
	 * @since 10.2.0
	 *
	 * @param mixed $list Raw option value.
	 *
	 * @return mixed The list with scalar entries wrapped, untouched otherwise.
	 */
	public function normalizeIncludeList( $list ) { // phpcs:ignore -- matches the camelCase used across this service.
		if ( ! is_array( $list ) ) {
			return $list;
		}

		foreach ( $list as $key => $value ) {
			if ( ! is_array( $value ) ) {
				$list[ $key ] = array( 'include' => $value );
			}
		}

		return $list;
	}

	/**
	 * Normalize both include lists inside a whole sitemap option group.
	 *
	 * Callers that hand the option to the settings screen, rather than reading
	 * a single list through this service, need the same rule applied to the
	 * two keys at once. Keeping it here avoids a second copy drifting.
	 *
	 * @since 10.2.0
	 *
	 * @param mixed $options The sitemap option group.
	 *
	 * @return mixed The group with both lists normalized, untouched otherwise.
	 */
	public function normalizeIncludeLists( $options ) { // phpcs:ignore -- matches the camelCase used across this service.
		if ( ! is_array( $options ) ) {
			return $options;
		}

		foreach ( array( 'seopress_xml_sitemap_post_types_list', 'seopress_xml_sitemap_taxonomies_list' ) as $key ) {
			if ( isset( $options[ $key ] ) ) {
				$options[ $key ] = $this->normalizeIncludeList( $options[ $key ] );
			}
		}

		return $options;
	}

	/**
	 * The authorIsEnable function.
	 *
	 * @since 4.3.0
	 *
	 * @return string|null
	 */
	public function authorIsEnable() { // phpcs:ignore -- TODO: check if method is outside this class before renaming.
		return $this->searchOptionByKey( 'seopress_xml_sitemap_author_enable' );
	}

	/**
	 * Default number of URLs in one post type, taxonomy or author sitemap.
	 *
	 * @since 10.5.2
	 * @var int
	 */
	const DEFAULT_MAX_URLS = 1000;

	/**
	 * Highest number of URLs the sitemap protocol allows in one file.
	 *
	 * @since 10.5.2
	 * @var int
	 */
	const MAX_URLS_LIMIT = 50000;

	/**
	 * Number of URLs in one post type, taxonomy or author sitemap, from the
	 * "Maximum URLs per sitemap" setting.
	 *
	 * Empty, zero or not a number gives the default. A value above the
	 * protocol limit is lowered to it. The `seopress_sitemaps_max_posts_per_sitemap`,
	 * `seopress_sitemaps_max_terms_per_sitemap` and
	 * `seopress_sitemaps_max_authors_per_sitemap` filters still run on the
	 * value returned here.
	 *
	 * @since 10.5.2
	 *
	 * @return int
	 */
	public function getMaxUrlsPerSitemap() { // phpcs:ignore -- matches the camelCase used across this service.
		return self::sanitizeMaxUrls( $this->searchOptionByKey( 'seopress_xml_sitemap_max_urls' ) );
	}

	/**
	 * Clean a "Maximum URLs per sitemap" value.
	 *
	 * @since 10.5.2
	 *
	 * @param mixed $value Raw value.
	 *
	 * @return int Between 1 and MAX_URLS_LIMIT, DEFAULT_MAX_URLS when the value is not a positive number.
	 */
	public static function sanitizeMaxUrls( $value ) { // phpcs:ignore -- matches the camelCase used across this service.
		if ( ! is_scalar( $value ) || ! is_numeric( $value ) ) {
			return self::DEFAULT_MAX_URLS;
		}

		$value = (int) $value;

		if ( $value < 1 ) {
			return self::DEFAULT_MAX_URLS;
		}

		return min( $value, self::MAX_URLS_LIMIT );
	}

	/**
	 * The imageIsEnable function.
	 *
	 * @since 4.3.0
	 *
	 * @return string|null
	 */
	public function imageIsEnable() { // phpcs:ignore -- TODO: check if method is outside this class before renaming.
		return $this->searchOptionByKey( 'seopress_xml_sitemap_img_enable' );
	}

	/**
	 * The getHtmlEnable function.
	 *
	 * @since 5.9.0
	 *
	 * @return string|null
	 */
	public function getHtmlEnable() { // phpcs:ignore -- TODO: check if method is outside this class before renaming.
		return $this->searchOptionByKey( 'seopress_xml_sitemap_html_enable' );
	}

	/**
	 * The getHtmlMapping function.
	 *
	 * @since 5.9.0
	 *
	 * @return string|null
	 */
	public function getHtmlMapping() { // phpcs:ignore -- TODO: check if method is outside this class before renaming.
		return $this->searchOptionByKey( 'seopress_xml_sitemap_html_mapping' );
	}

	/**
	 * The getHtmlExclude function.
	 *
	 * @since 5.9.0
	 *
	 * @return string|null
	 */
	public function getHtmlExclude() { // phpcs:ignore -- TODO: check if method is outside this class before renaming.
		return $this->searchOptionByKey( 'seopress_xml_sitemap_html_exclude' );
	}

	/**
	 * The getHtmlOrder function.
	 *
	 * @since 5.9.0
	 *
	 * @return string|null
	 */
	public function getHtmlOrder() { // phpcs:ignore -- TODO: check if method is outside this class before renaming.
		return $this->searchOptionByKey( 'seopress_xml_sitemap_html_order' );
	}

	/**
	 * The getHtmlOrderBy function.
	 *
	 * @since 5.9.0
	 *
	 * @return string|null
	 */
	public function getHtmlOrderBy() { // phpcs:ignore -- TODO: check if method is outside this class before renaming.
		return $this->searchOptionByKey( 'seopress_xml_sitemap_html_orderby' );
	}

	/**
	 * The getHtmlDate function.
	 *
	 * @since 5.9.0
	 *
	 * @return string|null
	 */
	public function getHtmlDate() { // phpcs:ignore -- TODO: check if method is outside this class before renaming.
		return $this->searchOptionByKey( 'seopress_xml_sitemap_html_date' );
	}

	/**
	 * The getHtmlNoHierarchy function.
	 *
	 * @since 7.3.0
	 *
	 * @return string|null
	 */
	public function getHtmlNoHierarchy() { // phpcs:ignore -- TODO: check if method is outside this class before renaming.
		return $this->searchOptionByKey( 'seopress_xml_sitemap_html_no_hierarchy' );
	}

	/**
	 * The getHtmlPostTypeArchive function.
	 *
	 * @since 8.9.0
	 *
	 * @return string|null
	 */
	public function getHtmlPostTypeArchive() { // phpcs:ignore -- TODO: check if method is outside this class before renaming.
		return $this->searchOptionByKey( 'seopress_xml_sitemap_html_post_type_archive' );
	}
}
