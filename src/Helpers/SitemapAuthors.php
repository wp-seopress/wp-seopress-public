<?php
/**
 * Author sitemap queries.
 *
 * @package SEOPress\Helpers
 */

namespace SEOPress\Helpers;

defined( 'ABSPATH' ) || exit;

/**
 * Users listed in the author sitemap, split into pages.
 *
 * A site that fits in one file keeps author.xml. Above the limit, the index
 * lists author-sitemap1.xml, author-sitemap2.xml, and so on, which the
 * generic "{name}-sitemap{n}.xml" rewrite rule already routes.
 *
 * The number of pages comes from a count query, so the index never loads the
 * users. Each file loads only the users of its own page, and leaves out the
 * ones whose URL is empty or whose profile is noindexed.
 *
 * Ultimate Member redirects author archives to the member profile by default
 * (option "author_redirect"). In that case the sitemap lists the UM profile of
 * every approved member instead, without the noindexed ones.
 *
 * @since 10.5.0
 */
class SitemapAuthors {

	/**
	 * Number of users loaded at once while building a file.
	 *
	 * @var int
	 */
	const BATCH_SIZE = 500;

	/**
	 * Maximum number of users per author sitemap.
	 *
	 * The "Maximum URLs per sitemap" setting (1000 when empty), then the
	 * `seopress_sitemaps_max_authors_per_sitemap` filter. See #2405.
	 *
	 * @return int
	 */
	public static function get_max_per_sitemap() {
		$max = seopress_get_service( 'SitemapOption' )->getMaxUrlsPerSitemap();
		$max = (int) apply_filters( 'seopress_sitemaps_max_authors_per_sitemap', $max );

		return max( 1, $max );
	}

	/**
	 * Arguments of the get_users() query that selects the authors of the sitemap.
	 *
	 * As before the sitemap was paginated, a callback that sets `number` caps
	 * the number of authors listed, and `offset` or `paged` move that window.
	 * The size of each file comes from the "Maximum URLs per sitemap" setting
	 * and the `seopress_sitemaps_max_authors_per_sitemap` filter.
	 *
	 * @return array
	 */
	public static function get_query_args() {
		$args = array(
			'fields'              => 'ID',
			'orderby'             => 'nicename',
			'order'               => 'ASC',
			'has_published_posts' => array( 'post' ),
			'blog_id'             => absint( get_current_blog_id() ),
			'lang'                => '',
		);

		if ( self::uses_ultimate_member_profiles() ) {
			// A UM profile exists whether or not the member has written anything.
			unset( $args['has_published_posts'] );

			// UM sends visitors home from the profile of a member who is not
			// approved (pending, unconfirmed, rejected, inactive).
			$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				array(
					'key'   => 'account_status',
					'value' => 'approved',
				),
			);
		}

		return apply_filters( 'seopress_sitemaps_author_query', $args );
	}

	/**
	 * Number of author sitemap files.
	 *
	 * @return int
	 */
	public static function get_page_count() {
		$per_page = self::get_per_page();
		if ( 0 === $per_page ) {
			return 1;
		}

		$args   = self::get_query_args();
		$window = self::get_window( $args );
		unset( $args['number'], $args['offset'], $args['paged'] );

		$args['fields']      = 'ID';
		$args['number']      = 1;
		$args['count_total'] = true;

		$query = new \WP_User_Query( $args );
		$total = max( 0, (int) $query->get_total() - $window['offset'] );
		if ( $window['limit'] > 0 ) {
			$total = min( $total, $window['limit'] );
		}

		return max( 1, (int) ceil( $total / $per_page ) );
	}

	/**
	 * URLs of the author sitemaps, for the sitemap index.
	 *
	 * @param string $home_url Home URL, with a trailing slash.
	 * @return string[]
	 */
	public static function get_sitemap_urls( $home_url ) {
		$pages = self::get_page_count();

		if ( 1 === $pages ) {
			return array( $home_url . 'author.xml' );
		}

		$urls = array();
		for ( $page = 1; $page <= $pages; ++$page ) {
			$urls[] = $home_url . 'author-sitemap' . $page . '.xml';
		}

		return $urls;
	}

	/**
	 * URLs listed on one page of the author sitemap.
	 *
	 * @param int $page Page number, starting at 1.
	 * @return string[]
	 */
	public static function get_urls( $page = 1 ) {
		$page     = max( 1, absint( $page ) );
		$per_page = self::get_per_page();
		$args     = self::get_query_args();
		$window   = self::get_window( $args );
		unset( $args['number'], $args['offset'], $args['paged'] );

		if ( 0 === $per_page ) {
			// Every author of the window in one file.
			if ( 1 !== $page ) {
				return array();
			}
			$offset = $window['offset'];
			$number = $window['limit'];
		} else {
			$skipped = ( $page - 1 ) * $per_page;
			$offset  = $window['offset'] + $skipped;
			$number  = $per_page;
			if ( $window['limit'] > 0 ) {
				$number = min( $number, $window['limit'] - $skipped );
				if ( $number <= 0 ) {
					return array();
				}
			}
		}

		$args['fields']      = 'ID';
		$args['count_total'] = false;
		if ( $number > 0 ) {
			$args['number'] = $number;
			$args['offset'] = $offset;
		}

		$check_noindex = self::uses_ultimate_member_profiles();
		$urls          = array();

		foreach ( array_chunk( array_map( 'absint', (array) get_users( $args ) ), self::BATCH_SIZE ) as $user_ids ) {
			cache_users( $user_ids );

			foreach ( $user_ids as $user_id ) {
				if ( $check_noindex && self::is_profile_noindex( $user_id ) ) {
					continue;
				}

				$url = self::get_url( $user_id );
				if ( '' !== $url ) {
					$urls[] = $url;
				}
			}
		}

		return $urls;
	}

	/**
	 * URL listed in the author sitemap for a user.
	 *
	 * An empty string removes the user from the sitemap.
	 *
	 * @param int $user_id User ID.
	 * @return string
	 */
	public static function get_url( $user_id ) {
		if ( self::uses_ultimate_member_profiles() ) {
			$url = um_user_profile_url( $user_id );
		} else {
			$url = get_author_posts_url( $user_id );
		}

		return (string) apply_filters( 'seopress_sitemaps_author_url', (string) $url, $user_id );
	}

	/**
	 * Whether Ultimate Member redirects author archives to member profiles.
	 *
	 * @return bool
	 */
	public static function uses_ultimate_member_profiles() {
		if ( ! function_exists( 'UM' ) || ! function_exists( 'um_user_profile_url' ) ) {
			return false;
		}

		return (bool) apply_filters( 'seopress_sitemaps_author_ultimate_member', (bool) UM()->options()->get( 'author_redirect' ) );
	}

	/**
	 * Part of the query results the sitemap lists, as get_users() reads
	 * `number`, `offset` and `paged`.
	 *
	 * @param array $args Filtered query arguments.
	 * @return array {
	 *     @type int $offset Users skipped.
	 *     @type int $limit  Users listed at most, 0 for no limit.
	 * }
	 */
	private static function get_window( $args ) {
		$limit = isset( $args['number'] ) ? (int) $args['number'] : 0;

		// get_users() ignores `offset` and `paged` without a positive `number`.
		if ( $limit <= 0 ) {
			return array(
				'offset' => 0,
				'limit'  => 0,
			);
		}

		if ( ! empty( $args['offset'] ) ) {
			$offset = absint( $args['offset'] );
		} else {
			$paged  = isset( $args['paged'] ) ? max( 1, absint( $args['paged'] ) ) : 1;
			$offset = ( $paged - 1 ) * $limit;
		}

		return array(
			'offset' => $offset,
			'limit'  => $limit,
		);
	}

	/**
	 * Number of users per author sitemap, 0 for a single file.
	 *
	 * @return int
	 */
	private static function get_per_page() {
		// A post type or taxonomy named "author" already answers
		// author-sitemap{n}.xml, so every author stays in author.xml.
		if ( self::has_sitemap_named_author() ) {
			return 0;
		}

		return self::get_max_per_sitemap();
	}

	/**
	 * Whether a post type or taxonomy named "author" is in the sitemap.
	 *
	 * Same checks as Render::render_cpt_sitemap(), which serves it before the
	 * author pages.
	 *
	 * @return bool
	 */
	private static function has_sitemap_named_author() {
		$post_types = seopress_get_service( 'SitemapOption' )->getPostTypesList();
		if ( post_type_exists( 'author' ) && ! empty( $post_types['author']['include'] ) && '1' === $post_types['author']['include'] ) {
			return true;
		}

		$taxonomies = seopress_get_service( 'SitemapOption' )->getTaxonomiesList();

		return taxonomy_exists( 'author' ) && ! empty( $taxonomies['author']['include'] ) && '1' === $taxonomies['author']['include'];
	}

	/**
	 * Whether Ultimate Member asks search engines not to index a profile.
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	private static function is_profile_noindex( $user_id ) {
		$um_user = UM()->user();

		// is_profile_noindex() was added in Ultimate Member 2.1.16.
		return method_exists( $um_user, 'is_profile_noindex' ) && $um_user->is_profile_noindex( $user_id );
	}
}
