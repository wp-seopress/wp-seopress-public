<?php
/**
 * Images of the gallery blocks that keep them in block attributes.
 *
 * @package SEOPress\Helpers
 */

namespace SEOPress\Helpers;

defined( 'ABSPATH' ) || exit;

/**
 * Gallery images (Kadence Advanced Gallery) of the posts of one XML sitemap
 * page. See #2353.
 *
 * The galleries of every post are read before the loop, so their attachments
 * are loaded a chunk at a time rather than one attachment at a time. A chunk
 * is released before the next one is loaded: a page of 1,000 posts with large
 * galleries would otherwise keep every attachment and its metadata in memory
 * until the end of the request.
 *
 * An image is listed when its attachment still exists and its URL is the one
 * stored in the block, which Kadence renders. After an import, or with a
 * gallery copied from another site, the stored IDs are not remapped and can
 * point to another attachment.
 *
 * @since 10.5.0
 */
class SitemapGalleryImages {

	/**
	 * Maximum number of attachments loaded at once. A post is never split, so
	 * a post with a larger gallery makes a chunk of its own.
	 *
	 * @var int
	 */
	const CHUNK_SIZE = 200;

	/**
	 * Gallery images by post ID, each as `array( 'id' => int, 'url' => string )`.
	 *
	 * @var array<int, array[]>
	 */
	private $images = array();

	/**
	 * Chunk index by post ID.
	 *
	 * @var array<int, int>
	 */
	private $chunk_of_post = array();

	/**
	 * Attachment IDs by chunk index.
	 *
	 * @var array<int, int[]>
	 */
	private $chunks = array();

	/**
	 * Index of the chunk in the object cache, or null.
	 *
	 * @var int|null
	 */
	private $loaded_chunk = null;

	/**
	 * Attachment IDs this class added to the object cache, by cache group.
	 *
	 * @var array<string, int[]>
	 */
	private $added = array(
		'posts'     => array(),
		'post_meta' => array(),
	);

	/**
	 * Read the galleries of the posts of the page.
	 *
	 * Posts set to noindex or noimageindex list no image: their galleries are
	 * not read, and their attachments are not loaded.
	 *
	 * @param \WP_Post[] $posts Posts of the sitemap page, in order.
	 */
	public function __construct( $posts ) {
		if ( ! is_array( $posts ) || ! function_exists( 'seopress_sitemap_dynamic_gallery_images' ) ) {
			return;
		}

		$chunk = array();

		foreach ( $posts as $post ) {
			if ( ! $post instanceof \WP_Post ) {
				continue;
			}

			if ( 'yes' === get_post_meta( $post->ID, '_seopress_robots_index', true ) || 'yes' === get_post_meta( $post->ID, '_seopress_robots_imageindex', true ) ) {
				continue;
			}

			$images = seopress_sitemap_dynamic_gallery_images( $post->post_content );

			if ( empty( $images ) ) {
				continue;
			}

			$ids = array_unique( wp_list_pluck( $images, 'id' ) );

			if ( ! empty( $chunk ) && count( array_unique( array_merge( $chunk, $ids ) ) ) > self::CHUNK_SIZE ) {
				$this->chunks[] = array_values( array_unique( $chunk ) );
				$chunk          = array();
			}

			$chunk                            = array_merge( $chunk, $ids );
			$this->images[ $post->ID ]        = $images;
			$this->chunk_of_post[ $post->ID ] = count( $this->chunks );
		}

		if ( ! empty( $chunk ) ) {
			$this->chunks[] = array_values( array_unique( $chunk ) );
		}
	}

	/**
	 * Full-size URLs of the gallery images of a post, in gallery order,
	 * without the images the post already lists.
	 *
	 * An image counts as listed when one of its sizes is, so a core Image
	 * block at "large" size and the same image in a gallery list it once.
	 *
	 * @param int      $post_id Post ID.
	 * @param string[] $listed  Image locations already listed for the post,
	 *                          raw or wrapped in CDATA.
	 *
	 * @return string[]
	 */
	public function get_image_urls( $post_id, $listed = array() ) {
		$urls = array();

		if ( empty( $this->images[ $post_id ] ) ) {
			return $urls;
		}

		$this->load_chunk( $this->chunk_of_post[ $post_id ] );

		$listed_keys = array_map( 'seopress_sitemap_image_url_key', (array) $listed );

		foreach ( $this->images[ $post_id ] as $image ) {
			$url = wp_get_attachment_url( $image['id'] );

			// Deleted from the Media Library.
			if ( ! is_string( $url ) || '' === trim( $url ) ) {
				continue;
			}

			// The ID points to another file than the one the page shows.
			if ( '' === $image['url'] || seopress_sitemap_image_url_key( $url ) !== seopress_sitemap_image_url_key( $image['url'] ) ) {
				continue;
			}

			$keys = $this->get_file_keys( $image['id'], $url );

			if ( array_intersect( $keys, $listed_keys ) ) {
				continue;
			}

			$urls[]      = $url;
			$listed_keys = array_merge( $listed_keys, $keys );
		}

		return $urls;
	}

	/**
	 * Remove from the object cache the attachments this class loaded.
	 *
	 * Called before the next chunk is loaded, and by the template once the
	 * page is built. Attachments that were already cached are left alone.
	 *
	 * @return void
	 */
	public function release() {
		foreach ( $this->added as $group => $ids ) {
			foreach ( $ids as $id ) {
				wp_cache_delete( $id, $group );
			}
		}

		$this->added        = array(
			'posts'     => array(),
			'post_meta' => array(),
		);
		$this->loaded_chunk = null;
	}

	/**
	 * Load the attachments of a chunk, and their meta, in one query pair.
	 *
	 * @param int $index Chunk index.
	 *
	 * @return void
	 */
	private function load_chunk( $index ) {
		if ( $index === $this->loaded_chunk || empty( $this->chunks[ $index ] ) ) {
			return;
		}

		$this->release();

		$ids = $this->chunks[ $index ];

		$this->added = array(
			'posts'     => _get_non_cached_ids( $ids, 'posts' ),
			'post_meta' => _get_non_cached_ids( $ids, 'post_meta' ),
		);

		_prime_post_caches( $ids, false, true );

		$this->loaded_chunk = $index;
	}

	/**
	 * Keys of every file of an attachment: the full-size file, the original
	 * of a scaled image, and each generated size.
	 *
	 * @param int    $attachment_id Attachment ID.
	 * @param string $url           Attachment URL.
	 *
	 * @return string[]
	 */
	private function get_file_keys( $attachment_id, $url ) {
		$keys     = array( seopress_sitemap_image_url_key( $url ) );
		$metadata = wp_get_attachment_metadata( $attachment_id );

		if ( ! is_array( $metadata ) ) {
			return $keys;
		}

		$files = array();

		if ( ! empty( $metadata['original_image'] ) && is_string( $metadata['original_image'] ) ) {
			$files[] = $metadata['original_image'];
		}

		if ( ! empty( $metadata['sizes'] ) && is_array( $metadata['sizes'] ) ) {
			foreach ( $metadata['sizes'] as $size ) {
				if ( is_array( $size ) && ! empty( $size['file'] ) && is_string( $size['file'] ) ) {
					$files[] = $size['file'];
				}
			}
		}

		// Sizes sit next to the full-size file.
		$base = substr( $url, 0, (int) strrpos( $url, '/' ) + 1 );

		foreach ( $files as $file ) {
			$keys[] = seopress_sitemap_image_url_key( $base . wp_basename( $file ) );
		}

		return array_unique( $keys );
	}
}
