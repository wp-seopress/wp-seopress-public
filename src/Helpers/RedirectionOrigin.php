<?php
/**
 * Redirection origins as the redirection matcher reads them.
 *
 * @package SEOPress\Helpers
 */

namespace SEOPress\Helpers;

defined( 'ABSPATH' ) || exit;

/**
 * Normalize a redirection origin, and repair the ones stored with a leading slash.
 *
 * @since 10.5.0
 */
class RedirectionOrigin {

	/**
	 * Turn a source URL or path into a redirection origin.
	 *
	 * The redirection matcher of SEOPress PRO compares `post_title` with the
	 * request path, which has no leading slash. The redirection editor, the PRO
	 * importers and the REST API store the origin that way
	 * (`seopress_pro_redirection_origin_path()`): scheme, host and fragment
	 * dropped, then the leading slash. The same is done here, since this runs
	 * without PRO. The homepage stays `/`, the way the redirection editor
	 * stores it.
	 *
	 * Only for plain origins, never for a regex pattern.
	 *
	 * @param string $source Source URL or path.
	 *
	 * @return string
	 */
	public static function normalize( $source ) {
		$source = trim( (string) $source );

		// Drop the scheme and host of an absolute or protocol-relative URL.
		$origin = preg_replace( '#^(?:[a-z][a-z0-9+.\-]*:)?//[^/?\#]*#i', '', $source, 1 );
		if ( null === $origin ) {
			$origin = $source;
		}

		$hash = strpos( $origin, '#' );
		if ( false !== $hash ) {
			$origin = substr( $origin, 0, $hash );
		}

		$origin = ltrim( $origin, '/' );

		return '' === $origin ? '/' : $origin;
	}

	/**
	 * Remove the leading slash of the redirections stored with one.
	 *
	 * The SmartCrawl import stored each source as written until 10.5.0, with
	 * its leading slash (`/old-page/`) and without a logged status. The PRO
	 * matcher never looks up a key with a leading slash, so these redirections
	 * never fired. Re-running the import repairs them, but it needs the
	 * SmartCrawl table and overwrites the SEO settings and metas edited since
	 * the first import.
	 *
	 * Left alone:
	 * - a redirection with a logged status: the import never set one, so this
	 *   row did not come from it, and renaming it would revive a rule its owner
	 *   may have replaced since;
	 * - a regex: the matcher applies it to the path, which starts with a slash;
	 * - the homepage origin `/`, and a title that would become it;
	 * - a title whose normalized origin, or a twin of it (see matcher_titles()),
	 *   is already used by another redirection (fixed by hand, or imported
	 *   again): renaming would add a duplicate or divert its requests;
	 * - with WPML or Weglot, a title whose language twin (see language_twins())
	 *   is used by a redirection this run did not repair, for the same reason;
	 * - an origin where the site serves published content: the matcher does not
	 *   wait for a 404, so that content would start redirecting on update.
	 *
	 * The title is written with $wpdb rather than wp_update_post(): this runs on
	 * the first admin request after an update, and the `save_post` callbacks of
	 * PRO read that request (`seopress_need_add_term_auto_redirect()` can file
	 * the redirection under "Auto Redirect").
	 *
	 * @param int $batch_size Rows read per query.
	 *
	 * @return int Number of redirections repaired.
	 */
	public static function repair_leading_slash( $batch_size = 200 ) {
		global $wpdb;

		$batch_size = max( 1, (int) $batch_size );
		$last_id    = 0;
		$repaired   = array();

		do {
			$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off upgrade, no API selects on a title prefix.
				$wpdb->prepare(
					"SELECT DISTINCT p.ID, p.post_title
					FROM {$wpdb->posts} AS p
					INNER JOIN {$wpdb->postmeta} AS rtype ON ( rtype.post_id = p.ID AND rtype.meta_key = '_seopress_redirections_type' AND rtype.meta_value <> '' )
					LEFT JOIN {$wpdb->postmeta} AS regex ON ( regex.post_id = p.ID AND regex.meta_key = '_seopress_redirections_enabled_regex' AND regex.meta_value = 'yes' )
					LEFT JOIN {$wpdb->postmeta} AS logged ON ( logged.post_id = p.ID AND logged.meta_key = '_seopress_redirections_logged_status' AND logged.meta_value <> '' )
					WHERE p.post_type = 'seopress_404'
					AND p.ID > %d
					AND p.post_title LIKE %s
					AND p.post_title <> '/'
					AND regex.meta_id IS NULL
					AND logged.meta_id IS NULL
					ORDER BY p.ID ASC
					LIMIT %d",
					$last_id,
					$wpdb->esc_like( '/' ) . '%',
					$batch_size
				)
			);

			foreach ( $rows as $row ) {
				$last_id = (int) $row->ID;
				$origin  = self::normalize( $row->post_title );

				if ( '/' === $origin || self::redirection_exists( $origin, $last_id, $repaired ) || self::serves_published_content( $origin ) ) {
					continue;
				}

				$wpdb->update( $wpdb->posts, array( 'post_title' => $origin ), array( 'ID' => $last_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- see the method comment.
				clean_post_cache( $last_id );

				// Without a logged status getPageByTitle() only finds the row through
				// its fallback query, which can return a 404 log with the same title:
				// the request is then not redirected.
				update_post_meta( $last_id, '_seopress_redirections_logged_status', 'both' );

				$repaired[] = $last_id;
			}

			$read = count( $rows );
		} while ( $read === $batch_size );

		return count( $repaired );
	}

	/**
	 * Whether another redirection answers the requests of this origin.
	 *
	 * A language twin repaired earlier in this run does not count: it was
	 * imported next to this row, both answered their own URL before the import
	 * broke them, and they do again once both are repaired.
	 *
	 * @param string $origin   Normalized origin.
	 * @param int    $exclude  Post ID of the redirection being repaired.
	 * @param int[]  $repaired Post IDs repaired earlier in this run.
	 *
	 * @return bool
	 */
	private static function redirection_exists( $origin, $exclude, $repaired ) {
		if ( self::find_redirection( self::matcher_titles( $origin ), array( $exclude ) ) ) {
			return true;
		}

		$titles = array();
		foreach ( self::language_twins( $origin ) as $twin ) {
			$titles = array_merge( $titles, self::matcher_titles( $twin ) );
		}

		return array() !== $titles && self::find_redirection( $titles, array_merge( array( $exclude ), $repaired ) );
	}

	/**
	 * Whether a redirection is stored under one of these titles.
	 *
	 * Compared in SQL, with the collation the matcher uses for its own lookup.
	 * A 404 log entry (no redirection type) does not count.
	 *
	 * @param string[] $titles  Titles to look up.
	 * @param int[]    $exclude Post IDs that do not count.
	 *
	 * @return bool
	 */
	private static function find_redirection( $titles, $exclude ) {
		global $wpdb;

		$titles       = array_values( array_unique( $titles ) );
		$placeholders = implode( ', ', array_fill( 0, count( $titles ), '%s' ) );
		$excluded     = implode( ', ', array_fill( 0, count( $exclude ), '%d' ) );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $placeholders holds one %s per title, $excluded one %d per ID.
		$found = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off upgrade.
			$wpdb->prepare(
				"SELECT p.ID
				FROM {$wpdb->posts} AS p
				INNER JOIN {$wpdb->postmeta} AS rtype ON ( rtype.post_id = p.ID AND rtype.meta_key = '_seopress_redirections_type' AND rtype.meta_value <> '' )
				WHERE p.post_type = 'seopress_404'
				AND p.post_title IN ( {$placeholders} )
				AND p.ID NOT IN ( {$excluded} )
				LIMIT 1",
				array_merge( $titles, array_map( 'intval', $exclude ) )
			)
		);
		// phpcs:enable

		return null !== $found;
	}

	/**
	 * The titles the PRO matcher reads for the requests of an origin.
	 *
	 * The matcher tries each request with and without the trailing slash of its
	 * path, then with the install path of a subdirectory site. Renaming a row
	 * can divert the requests of a rule stored under one of these titles: `twin/`
	 * is tried before `twin`, and `twin/` before `sub/twin/`.
	 *
	 * @param string $origin Normalized origin.
	 *
	 * @return string[]
	 */
	private static function matcher_titles( $origin ) {
		$separator = strpos( $origin, '?' );
		$path      = false === $separator ? $origin : substr( $origin, 0, $separator );
		$query     = false === $separator ? '' : substr( $origin, $separator );

		$titles = array( $origin );

		if ( '' !== $path ) {
			$titles[] = ( '/' === substr( $path, -1 ) ? rtrim( $path, '/' ) : $path . '/' ) . $query;
		}

		$home_path = self::home_path();

		if ( '' !== $home_path ) {
			foreach ( $titles as $title ) {
				$titles[] = $home_path . '/' . $title;
			}
		}

		return $titles;
	}

	/**
	 * The origins in other languages the PRO matcher can confuse with this one.
	 *
	 * With WPML the matcher tries the request with its language directory, then
	 * without it: a rule `page` answers `/fr/page/` until a rule `fr/page/`
	 * exists. With Weglot the language is removed from the request before
	 * WordPress reads it, so the unprefixed rule is tried first: a rule
	 * `page/` would answer `/fr/page/` before a rule `fr/page`.
	 *
	 * @param string $origin Normalized origin.
	 *
	 * @return string[]
	 */
	private static function language_twins( $origin ) {
		$twins      = array();
		$unprefixed = self::without_language_prefix( $origin, self::wpml_language_codes() );

		if ( '' !== $unprefixed ) {
			$twins[] = $unprefixed;
		}

		$weglot = self::weglot_language_codes();

		if ( '' === self::without_language_prefix( $origin, $weglot ) ) {
			foreach ( $weglot as $code ) {
				$twins[] = $code . '/' . $origin;
			}
		}

		return $twins;
	}

	/**
	 * The origin without its language directory.
	 *
	 * @param string   $origin Normalized origin.
	 * @param string[] $codes  Language codes.
	 *
	 * @return string Empty when the origin does not start with one of them.
	 */
	private static function without_language_prefix( $origin, $codes ) {
		foreach ( $codes as $code ) {
			if ( 0 === stripos( $origin, $code . '/' ) ) {
				return (string) substr( $origin, strlen( $code ) + 1 );
			}
		}

		return '';
	}

	/**
	 * The language codes of WPML, also used as its language directories.
	 *
	 * @return string[] Empty without WPML.
	 */
	private static function wpml_language_codes() {
		$languages = apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) );

		return is_array( $languages ) ? array_filter( array_map( 'strval', array_keys( $languages ) ) ) : array();
	}

	/**
	 * The codes of the Weglot languages, as written in their URLs.
	 *
	 * @return string[] Empty without Weglot.
	 */
	private static function weglot_language_codes() {
		if ( ! function_exists( 'weglot_get_destination_languages' ) ) {
			return array();
		}

		try {
			$languages = weglot_get_destination_languages();
		} catch ( \Throwable $e ) {
			return array();
		}

		$codes = array();

		foreach ( (array) $languages as $language ) {
			if ( is_string( $language ) ) {
				$codes[] = $language;
				continue;
			}

			// The URL holds the custom code when there is one; both are kept to stay on the safe side.
			foreach ( array( 'custom_code', 'language_to' ) as $key ) {
				if ( is_array( $language ) && isset( $language[ $key ] ) && is_string( $language[ $key ] ) ) {
					$codes[] = $language[ $key ];
				}
			}
		}

		return array_values( array_unique( array_filter( $codes ) ) );
	}

	/**
	 * Whether the site serves published content at this origin.
	 *
	 * An origin stored with the install path answers the same request as the
	 * origin without it, so both are checked on a subdirectory site. An origin
	 * with a WPML or Weglot language directory is also checked without it:
	 * Weglot serves the translation of the page found there, and core cannot
	 * resolve its translated URLs.
	 *
	 * @param string $origin Normalized origin.
	 *
	 * @return bool
	 */
	private static function serves_published_content( $origin ) {
		$paths     = array( $origin );
		$home_path = self::home_path();

		if ( '' !== $home_path && 0 === strpos( $origin, $home_path . '/' ) ) {
			$paths[] = substr( $origin, strlen( $home_path ) + 1 );
		}

		$unprefixed = self::without_language_prefix( $origin, array_merge( self::wpml_language_codes(), self::weglot_language_codes() ) );

		if ( '' !== $unprefixed ) {
			$paths[] = $unprefixed;
		}

		foreach ( $paths as $path ) {
			// url_to_postid() also returns a draft in wp-admin, and any ID in `?p=N`.
			$post_id = url_to_postid( home_url( '/' . $path ) );

			if ( ( $post_id && is_post_publicly_viewable( $post_id ) ) || self::is_published_listing( $path ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether this path is the posts page, or an archive with published posts.
	 *
	 * For these url_to_postid() answers 0, since the query is not singular. It
	 * gives no access to the query it builds, so this reads the rewrite rules the
	 * same way.
	 *
	 * @param string $path Path relative to the site, with or without a query.
	 *
	 * @return bool
	 */
	private static function is_published_listing( $path ) {
		global $wp, $wp_rewrite;

		$parts = explode( '?', $path, 2 );
		$path  = trim( $parts[0], '/' );

		if ( '' === $path ) {
			return false;
		}

		foreach ( (array) $wp_rewrite->wp_rewrite_rules() as $match => $query ) {
			if ( ! preg_match( "#^$match#", $path, $matches ) ) {
				continue;
			}

			// With verbose page rules this rule matches every path, so check there is a page.
			if ( $wp_rewrite->use_verbose_page_rules && preg_match( '/pagename=\$matches\[([0-9]+)\]/', $query, $page_match ) && ! get_page_by_path( $matches[ $page_match[1] ] ) ) {
				continue;
			}

			parse_str( addslashes( \WP_MatchesMapRegex::apply( preg_replace( '!^.+\?!', '', $query ), $matches ) ), $query_vars );

			$listing = new \WP_Query(
				array_intersect_key( $query_vars, array_flip( $wp->public_query_vars ) ) + array(
					'post_status'            => 'publish',
					'posts_per_page'         => 1,
					'fields'                 => 'ids',
					'no_found_rows'          => true,
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
				)
			);

			return $listing->is_posts_page || ( $listing->is_archive() && ! empty( $listing->posts ) );
		}

		return false;
	}

	/**
	 * The path a subdirectory site is served from, without slashes.
	 *
	 * @return string Empty on a site served from the root.
	 */
	private static function home_path() {
		return trim( (string) wp_parse_url( (string) get_option( 'home' ), PHP_URL_PATH ), '/' );
	}
}
