<?php
/**
 * Sitemap term queries without the noindex terms.
 *
 * @package SEOPress\Helpers
 */

namespace SEOPress\Helpers;

defined( 'ABSPATH' ) || exit;

/**
 * Runs the term queries of the XML sitemaps without the noindex terms.
 *
 * An OR `meta_query` (NOT EXISTS, or not 'yes') joins `termmeta` on the term
 * ID alone, so it reads every meta row of every term of the taxonomy: the
 * query time follows the size of `termmeta`, up to a timeout. The noindex
 * terms are looked up by meta key instead, then left out by ID.
 *
 * The IDs are added to the SQL of the sitemap query rather than passed as its
 * `exclude` argument, which WPML replaces with the IDs of the translations in
 * the current language, and which WordPress ignores when `include` is set.
 *
 * @since 10.5.0
 */
class SitemapNoindexTerms {

	/**
	 * Term query argument that carries the IDs to leave out.
	 *
	 * Only a query with this argument is changed: WordPress may run others
	 * meanwhile, such as the one that stores the hierarchy of the taxonomy.
	 */
	const QUERY_ARG = 'seopress_noindex_term_ids';

	/**
	 * Run a sitemap term query without the noindex terms.
	 *
	 * @since 10.5.0
	 *
	 * @param array    $args  Term query arguments, `taxonomy` included.
	 * @param callable $query Receives the arguments and runs the query.
	 *
	 * @return mixed What `$query` returned.
	 */
	public static function run( array $args, callable $query ) {
		$taxonomies = isset( $args['taxonomy'] ) ? array_filter( (array) $args['taxonomy'], 'is_string' ) : array();
		$term_ids   = self::get_ids( $taxonomies );

		if ( empty( $term_ids ) ) {
			return $query( $args );
		}

		$args[ self::QUERY_ARG ] = $term_ids;

		add_filter( 'terms_clauses', array( __CLASS__, 'exclude' ), 10, 3 );

		try {
			return $query( $args );
		} finally {
			remove_filter( 'terms_clauses', array( __CLASS__, 'exclude' ), 10 );
		}
	}

	/**
	 * Leave the noindex terms out of a sitemap term query.
	 *
	 * @since 10.5.0
	 *
	 * @param string[] $clauses    Clauses of the term query.
	 * @param string[] $taxonomies Taxonomies queried.
	 * @param array    $args       Term query arguments.
	 *
	 * @return string[]
	 */
	public static function exclude( $clauses, $taxonomies, $args ) {
		if ( empty( $args[ self::QUERY_ARG ] ) ) {
			return $clauses;
		}

		$exclusion = 't.term_id NOT IN (' . implode( ',', array_map( 'intval', $args[ self::QUERY_ARG ] ) ) . ')';

		$clauses['where'] = empty( $clauses['where'] ) ? $exclusion : $clauses['where'] . ' AND ' . $exclusion;

		return $clauses;
	}

	/**
	 * IDs of the noindex terms of some taxonomies.
	 *
	 * @since 10.5.0
	 *
	 * @param string[] $taxonomies Taxonomy names.
	 *
	 * @return int[]
	 */
	public static function get_ids( array $taxonomies ) {
		global $wpdb;

		if ( empty( $taxonomies ) ) {
			return array();
		}

		$placeholders = implode( ', ', array_fill( 0, count( $taxonomies ), '%s' ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- a term query would go through the language filters of the multilingual plugins; the placeholders are one %s per taxonomy.
		// The terms whose robots rows are all 'yes': the ones the former
		// meta_query (no row, or a row other than 'yes') left out. A term with
		// a second row, '' then 'yes', stays listed as it was.
		$term_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT tm.term_id FROM {$wpdb->termmeta} AS tm
				INNER JOIN {$wpdb->term_taxonomy} AS tt ON tt.term_id = tm.term_id
				WHERE tm.meta_key = '_seopress_robots_index'
				AND tt.taxonomy IN ({$placeholders})
				GROUP BY tm.term_id
				HAVING COUNT( CASE WHEN tm.meta_value <> 'yes' THEN 1 END ) = 0",
				array_values( $taxonomies )
			)
		);
		// phpcs:enable

		return array_map( 'intval', $term_ids );
	}
}
