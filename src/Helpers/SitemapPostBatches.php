<?php
/**
 * Posts of one XML sitemap page, loaded in batches.
 *
 * @package SEOPress\Helpers
 */

namespace SEOPress\Helpers;

defined( 'ABSPATH' ) || exit;

/**
 * Walks the posts of a post type sitemap page a batch at a time. See #2405.
 *
 * `get_posts()` loads every post of the page with all its meta and terms in
 * one go. With 1,000 posts per page and a large `wp_postmeta` table (a
 * WooCommerce store keeps hundreds of meta rows per product), the meta alone
 * filled a 256 MB memory limit before the first URL was printed.
 *
 * The template queries the IDs only and hands them to this class. Each batch
 * is loaded with its meta and terms in one query per kind, and removed from
 * the object cache before the next one is loaded. Only the entries this class
 * added are removed: a post that was cached before the sitemap ran (the
 * queried object, a post a plugin loaded earlier) is left alone.
 *
 * @since 10.5.2
 */
class SitemapPostBatches {

	/**
	 * Number of posts loaded at once.
	 *
	 * @var int
	 */
	const BATCH_SIZE = 100;

	/**
	 * Post IDs of the sitemap page, in order.
	 *
	 * @var int[]
	 */
	private $ids = array();

	/**
	 * Object cache groups filled for each post: the post, its meta and its
	 * term relationships.
	 *
	 * @var string[]
	 */
	private $groups = array( 'posts', 'post_meta' );

	/**
	 * Whether to read the gallery block images of each batch.
	 *
	 * @var bool
	 */
	private $with_gallery_images = false;

	/**
	 * Gallery block images of the current batch, or null.
	 *
	 * @var SitemapGalleryImages|null
	 */
	private $gallery_images = null;

	/**
	 * Post IDs this class added to the object cache, by cache group.
	 *
	 * @var array<string, int[]>
	 */
	private $added = array();

	/**
	 * Set up the batches.
	 *
	 * @param int[]  $ids                 Post IDs of the sitemap page, in order.
	 * @param string $post_type           Post type of the sitemap.
	 * @param bool   $with_gallery_images Whether to read the gallery block images (image sitemap on).
	 */
	public function __construct( $ids, $post_type, $with_gallery_images = false ) {
		$this->ids                 = array_values( array_filter( array_map( 'absint', (array) $ids ) ) );
		$this->with_gallery_images = (bool) $with_gallery_images;

		foreach ( get_object_taxonomies( (string) $post_type ) as $taxonomy ) {
			$this->groups[] = $taxonomy . '_relationships';
		}
	}

	/**
	 * The posts of the page, in order, a batch loaded at a time.
	 *
	 * @return \Generator<\WP_Post>
	 */
	public function get_posts() {
		foreach ( array_chunk( $this->ids, self::BATCH_SIZE ) as $batch ) {
			$this->release();

			foreach ( $this->groups as $group ) {
				$this->added[ $group ] = _get_non_cached_ids( $batch, $group );
			}

			_prime_post_caches( $batch, true, true );

			$posts = array();
			foreach ( $batch as $id ) {
				$post = get_post( $id );

				if ( $post instanceof \WP_Post ) {
					$posts[] = $post;
				}
			}

			if ( $this->with_gallery_images ) {
				$this->gallery_images = new SitemapGalleryImages( $posts );
			}

			foreach ( $posts as $post ) {
				yield $post;
			}
		}

		$this->release();
	}

	/**
	 * Gallery block images of the batch being walked.
	 *
	 * @return SitemapGalleryImages|null Null when the image sitemap is off or no batch is loaded.
	 */
	public function get_gallery_images() {
		return $this->gallery_images;
	}

	/**
	 * Remove from the object cache the posts, meta and term relationships this
	 * class loaded, and the attachments of the batch's galleries.
	 *
	 * @return void
	 */
	public function release() {
		if ( null !== $this->gallery_images ) {
			$this->gallery_images->release();
			$this->gallery_images = null;
		}

		foreach ( $this->added as $group => $ids ) {
			foreach ( $ids as $id ) {
				wp_cache_delete( $id, $group );
			}
		}

		$this->added = array();
	}
}
