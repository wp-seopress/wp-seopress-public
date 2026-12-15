<?php // phpcs:ignore

namespace SEOPress\Services\InstantIndexing;

defined( 'ABSPATH' ) || exit;

use SEOPress\Helpers\SitemapNoindexTerms;

/**
 * URLs offered to the manual Instant Indexing batch.
 *
 * The batch is a list of URLs, one per line, that the user can still edit
 * before submitting it. This fills it from a post type or a taxonomy, or from
 * the posts and terms picked in a list table, without going over the number
 * of URLs one submission sends.
 *
 * @since 10.5.0
 */
class IndexingUrls {

	/**
	 * URLs sent by one submission. seopress_instant_indexing_fn() sends the
	 * first 100 lines and ignores the others.
	 *
	 * @var int
	 */
	const MAX_URLS = 100;

	/**
	 * Option that stores the batch.
	 *
	 * @var string
	 */
	const OPTION = 'seopress_instant_indexing_option_name';

	/**
	 * Key of the batch in the option.
	 *
	 * @var string
	 */
	const BATCH_KEY = 'seopress_instant_indexing_manual_batch';

	/**
	 * Post types whose URLs can be submitted.
	 *
	 * The public post types, without the templates of page builders and the
	 * private content of membership plugins: those are public for WordPress
	 * but have no page to index.
	 *
	 * @return \WP_Post_Type[] Keyed by post type name.
	 */
	public function get_post_types() {
		$post_types = seopress_get_service( 'WordPressData' )->getPostTypes();

		if ( ! is_array( $post_types ) ) {
			return array();
		}

		unset(
			$post_types['seopress_rankings'],
			$post_types['seopress_backlinks'],
			$post_types['seopress_404'],
			$post_types['elementor_library'],
			$post_types['fl-builder-template'],
			$post_types['editor-template'],
			$post_types['editor-form-entry'],
			$post_types['breakdance_form_res'],
			$post_types['customer_discount'],
			$post_types['cuar_private_file'],
			$post_types['cuar_private_page'],
			$post_types['vc_grid_item'],
			$post_types['zion_template'],
			$post_types['tbuilder_layout'],
			$post_types['tbuilder_layout_part'],
			$post_types['tb_cf'],
			$post_types['ct_template'],
			$post_types['oxy_user_library'],
			$post_types['bricks_template']
		);

		return $post_types;
	}

	/**
	 * Post types and taxonomies indexed by SEOPress.
	 *
	 * Those set to noindex in Titles & Metas are left out, and everything is
	 * when the whole site is noindex.
	 *
	 * @return array[] { type: 'post_type'|'taxonomy', name, label }
	 */
	public function get_sources() {
		$title_option = seopress_get_service( 'TitleOption' );

		if ( $title_option->getTitleNoIndex() ) {
			return array();
		}

		$single_titles = $title_option->searchOptionByKey( 'seopress_titles_single_titles' );
		$sources       = array();

		foreach ( $this->get_post_types() as $name => $post_type ) {
			if ( ! empty( $single_titles[ $name ]['noindex'] ) ) {
				continue;
			}

			$sources[] = array(
				'type'  => 'post_type',
				'name'  => (string) $name,
				'label' => isset( $post_type->labels->name ) ? (string) $post_type->labels->name : (string) $name,
			);
		}

		$taxonomies = seopress_get_service( 'WordPressData' )->getTaxonomies();

		foreach ( is_array( $taxonomies ) ? $taxonomies : array() as $name => $taxonomy ) {
			if ( $title_option->getTaxonomyNoIndex( $name ) ) {
				continue;
			}

			$sources[] = array(
				'type'  => 'taxonomy',
				'name'  => (string) $name,
				'label' => isset( $taxonomy->labels->name ) ? (string) $taxonomy->labels->name : (string) $name,
			);
		}

		return $sources;
	}

	/**
	 * Whether a post type or a taxonomy is one of the sources.
	 *
	 * @param string $type 'post_type' or 'taxonomy'.
	 * @param string $name Post type or taxonomy name.
	 *
	 * @return bool
	 */
	public function is_source( $type, $name ) {
		foreach ( $this->get_sources() as $source ) {
			if ( $source['type'] === $type && $source['name'] === $name ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * URLs of the indexed content of a post type or a taxonomy.
	 *
	 * Posts come most recently modified first: when there are more than one
	 * batch can hold, the content just updated goes first. Terms come by name.
	 * Password protected posts, noindex posts and terms, empty terms and
	 * content whose canonical URL points to another page are left out, as in
	 * the XML sitemaps.
	 *
	 * The query reads `$limit` rows from `$offset` on. The canonical can only
	 * be compared with the permalink in PHP, so it is checked for the rows read
	 * here only: checking every post of a large site on each call ran out of
	 * memory. Offsets therefore count rows, not URLs.
	 *
	 * @param string $type   'post_type' or 'taxonomy'.
	 * @param string $name   Post type or taxonomy name.
	 * @param int    $limit  Most rows read.
	 * @param int    $offset Rows of the source skipped first, to read the ones
	 *                       after a previous call.
	 *
	 * @return array {
	 *     @type string[] $urls       URLs of the rows read that are indexable.
	 *     @type int[]    $positions  For each URL, the index of its row among
	 *                                the rows read.
	 *     @type int      $rows       Rows read.
	 *     @type int      $rows_total Rows of the source, before the offset and
	 *                                beyond the limit too.
	 *     @type int      $total      URLs of the source: `rows_total` without
	 *                                the rows read here that were left out.
	 *                                Rows not read are counted as they are.
	 * }
	 */
	public function get_urls( $type, $name, $limit = self::MAX_URLS, $offset = 0 ) {
		if ( ! $this->is_source( $type, $name ) ) {
			return $this->urls_result( array(), 0 );
		}

		$limit  = max( 1, (int) $limit );
		$offset = max( 0, (int) $offset );

		if ( 'post_type' === $type ) {
			return $this->get_post_type_urls( $name, $limit, $offset );
		}

		return $this->get_taxonomy_urls( $name, $limit, $offset );
	}

	/**
	 * The result of get_urls() for the rows read.
	 *
	 * @param array $links      URL of each row read, in order, '' when the row
	 *                          is left out.
	 * @param int   $rows_total Rows of the source.
	 *
	 * @return array See get_urls().
	 */
	protected function urls_result( array $links, $rows_total ) {
		$urls      = array();
		$positions = array();

		foreach ( array_values( $links ) as $position => $url ) {
			if ( '' !== $url ) {
				$urls[]      = $url;
				$positions[] = $position;
			}
		}

		$rows_total = max( (int) $rows_total, count( $links ) );

		return array(
			'urls'       => $urls,
			'positions'  => $positions,
			'rows'       => count( $links ),
			'rows_total' => $rows_total,
			'total'      => $rows_total - ( count( $links ) - count( $urls ) ),
		);
	}

	/**
	 * URLs of the indexed posts of a post type.
	 *
	 * @param string $post_type Post type name.
	 * @param int    $limit     Most posts read.
	 * @param int    $offset    Posts skipped first.
	 *
	 * @return array See get_urls().
	 */
	protected function get_post_type_urls( $post_type, $limit, $offset ) {
		$query = new \WP_Query(
			array(
				'post_type'              => $post_type,
				'post_status'            => 'publish',
				'has_password'           => false,
				'posts_per_page'         => $limit,
				'offset'                 => $offset,
				// The ID breaks ties, so that a page read with an offset
				// follows the previous one.
				'orderby'                => array(
					'modified' => 'DESC',
					'ID'       => 'DESC',
				),
				'ignore_sticky_posts'    => true,
				'update_post_term_cache' => false,
				// The same exclusion as the HTML sitemap: no row, or a row
				// other than noindex.
				'meta_query'             => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- the noindex flag only exists as post meta.
					'relation' => 'OR',
					array(
						'key'     => '_seopress_robots_index',
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'     => '_seopress_robots_index',
						'value'   => 'yes',
						'compare' => '!=',
					),
				),
			)
		);

		$links = array();

		// The meta of these posts was loaded with the query, in one request.
		foreach ( $query->posts as $post ) {
			$url = get_permalink( $post );

			$links[] = is_string( $url ) && '' !== $url && ! $this->canonical_points_elsewhere( get_post_meta( $post->ID, '_seopress_robots_canonical', true ), $url )
				? $url
				: '';
		}

		return $this->urls_result( $links, (int) $query->found_posts );
	}

	/**
	 * URLs of the indexed terms of a taxonomy.
	 *
	 * @param string $taxonomy Taxonomy name.
	 * @param int    $limit    Most terms read.
	 * @param int    $offset   Terms skipped first.
	 *
	 * @return array See get_urls().
	 */
	protected function get_taxonomy_urls( $taxonomy, $limit, $offset ) {
		$args = array(
			'taxonomy'   => $taxonomy,
			'hide_empty' => true,
		);

		$total = SitemapNoindexTerms::run(
			$args + array( 'fields' => 'count' ),
			function ( $query_args ) {
				return get_terms( $query_args );
			}
		);

		$terms = SitemapNoindexTerms::run(
			$args + array(
				'number'  => $limit,
				'offset'  => $offset,
				'orderby' => 'name',
				'order'   => 'ASC',
			),
			function ( $query_args ) {
				return get_terms( $query_args );
			}
		);

		$links = array();

		// The meta of these terms was loaded with the query, in one request.
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			$url = get_term_link( $term );

			$links[] = is_string( $url ) && '' !== $url && ! $this->canonical_points_elsewhere( get_term_meta( $term->term_id, '_seopress_robots_canonical', true ), $url )
				? $url
				: '';
		}

		return $this->urls_result( $links, is_wp_error( $total ) ? count( $links ) : (int) $total );
	}

	/**
	 * Whether a custom canonical URL points to another page than `$url`.
	 *
	 * The XML sitemaps leave such content out, and so does the batch: the
	 * page asks search engines to index another URL.
	 *
	 * @param mixed  $canonical The `_seopress_robots_canonical` meta value.
	 * @param string $url       Permalink of the post or the term.
	 *
	 * @return bool
	 */
	public function canonical_points_elsewhere( $canonical, $url ) {
		$canonical = is_string( $canonical ) ? trim( $canonical ) : '';

		if ( '' === $canonical ) {
			return false;
		}

		$url = (string) $url;

		// The forms the sitemaps compare the meta with.
		$forms = array(
			$url,
			urldecode( $url ),
			htmlspecialchars( urldecode( $url ), ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401 ),
			esc_url( $url ),
		);

		return ! in_array( $canonical, $forms, true );
	}

	/**
	 * Whether a list of `_seopress_robots_index` meta values means noindex.
	 *
	 * The same reading as the sitemaps: noindex when there are rows and all of
	 * them are 'yes'.
	 *
	 * @param array $values Every value of the meta.
	 *
	 * @return bool
	 */
	protected function is_noindex_meta( array $values ) {
		if ( empty( $values ) ) {
			return false;
		}

		foreach ( $values as $value ) {
			if ( 'yes' !== $value ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * URLs of the posts or terms picked in a list table, with the filter
	 * of get_urls(): what the selector would not add is not queued either.
	 * Unlike get_urls(), an empty term is kept: its archive still answers,
	 * and here it was picked one by one rather than listed in bulk.
	 *
	 * @param string $object_type 'post' or 'term'.
	 * @param int[]  $ids         Post or term ids.
	 *
	 * @return array { urls: string[], skipped: int } `skipped` counts the
	 *               ids left out: unpublished, password protected, noindex,
	 *               canonicalized elsewhere, or of a type not indexed.
	 */
	public function get_urls_for( $object_type, array $ids ) {
		$sources = array();

		foreach ( $this->get_sources() as $source ) {
			$sources[ $source['type'] ][ $source['name'] ] = true;
		}

		$urls    = array();
		$skipped = 0;

		foreach ( $ids as $id ) {
			$url = 'term' === $object_type
				? $this->get_indexable_term_url( (int) $id, $sources )
				: $this->get_indexable_post_url( (int) $id, $sources );

			if ( '' === $url ) {
				++$skipped;
				continue;
			}

			$urls[] = $url;
		}

		return array(
			'urls'    => $urls,
			'skipped' => $skipped,
		);
	}

	/**
	 * The permalink of a post, when get_urls() would list it.
	 *
	 * @param int   $post_id Post id.
	 * @param array $sources Indexed sources, by type then name.
	 *
	 * @return string The URL, or '' when the post is not indexable.
	 */
	protected function get_indexable_post_url( $post_id, array $sources ) {
		$post = get_post( $post_id );

		if ( ! $post instanceof \WP_Post
			|| empty( $sources['post_type'][ $post->post_type ] )
			|| 'publish' !== $post->post_status
			|| '' !== (string) $post->post_password
			|| $this->is_noindex_meta( get_post_meta( $post->ID, '_seopress_robots_index', false ) ) ) {
			return '';
		}

		$url = get_permalink( $post );

		if ( ! is_string( $url ) || '' === $url || $this->canonical_points_elsewhere( get_post_meta( $post->ID, '_seopress_robots_canonical', true ), $url ) ) {
			return '';
		}

		return $url;
	}

	/**
	 * The link of a term, when get_urls() would list it.
	 *
	 * @param int   $term_id Term id.
	 * @param array $sources Indexed sources, by type then name.
	 *
	 * @return string The URL, or '' when the term is not indexable.
	 */
	protected function get_indexable_term_url( $term_id, array $sources ) {
		$term = get_term( $term_id );

		if ( ! $term instanceof \WP_Term
			|| empty( $sources['taxonomy'][ $term->taxonomy ] )
			|| $this->is_noindex_meta( get_term_meta( $term->term_id, '_seopress_robots_index', false ) ) ) {
			return '';
		}

		$url = get_term_link( $term );

		if ( ! is_string( $url ) || '' === $url || $this->canonical_points_elsewhere( get_term_meta( $term->term_id, '_seopress_robots_canonical', true ), $url ) ) {
			return '';
		}

		return $url;
	}

	/**
	 * Append URLs to a batch.
	 *
	 * The URLs already in the batch are kept as they are, even beyond the
	 * limit. A URL already listed is not added again, and nothing is added
	 * once the batch holds MAX_URLS URLs.
	 *
	 * @param string   $batch      The batch, one URL per line.
	 * @param string[] $urls       URLs to append.
	 * @param int      $not_listed URLs of the same selection that are not in
	 *                             `$urls`, e.g. beyond the limit of a query.
	 *                             They count as left out.
	 *
	 * @return array { batch: string, added: int, left_out: int, consumed: int }
	 *               `consumed` counts the entries of `$urls` handled before
	 *               the first one left out: the next call can start there.
	 */
	public function append( $batch, array $urls, $not_listed = 0 ) {
		$lines = array();

		foreach ( preg_split( '/\r\n|\r|\n/', (string) $batch ) as $line ) {
			$line = trim( $line );

			if ( '' !== $line ) {
				$lines[] = $line;
			}
		}

		$listed   = array_fill_keys( $lines, true );
		$added    = 0;
		$left_out = max( 0, (int) $not_listed );
		$consumed = null;

		foreach ( array_values( $urls ) as $index => $url ) {
			$url = is_string( $url ) ? esc_url_raw( trim( $url ) ) : '';

			if ( '' === $url || isset( $listed[ $url ] ) ) {
				continue;
			}

			$listed[ $url ] = true;

			if ( count( $lines ) >= self::MAX_URLS ) {
				++$left_out;

				if ( null === $consumed ) {
					$consumed = $index;
				}
				continue;
			}

			$lines[] = $url;
			++$added;
		}

		return array(
			'batch'    => implode( "\n", $lines ),
			'added'    => $added,
			'left_out' => $left_out,
			'consumed' => null === $consumed ? count( $urls ) : $consumed,
		);
	}

	/**
	 * Append URLs to the stored batch, the one the next submission sends.
	 *
	 * @param string[] $urls URLs to append.
	 *
	 * @return array { added: int, left_out: int }
	 */
	public function append_to_queue( array $urls ) {
		$options = get_option( self::OPTION );
		$options = is_array( $options ) ? $options : array();
		$batch   = isset( $options[ self::BATCH_KEY ] ) ? (string) $options[ self::BATCH_KEY ] : '';
		$result  = $this->append( $batch, $urls );

		if ( $result['added'] > 0 ) {
			$options[ self::BATCH_KEY ] = seopress_sanitize_urls_list( $result['batch'] );
			update_option( self::OPTION, $options );
		}

		return array(
			'added'    => $result['added'],
			'left_out' => $result['left_out'],
		);
	}
}
