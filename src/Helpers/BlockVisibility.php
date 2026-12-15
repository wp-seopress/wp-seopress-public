<?php // phpcs:ignore

namespace SEOPress\Helpers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Block visibility
 *
 * Removes the blocks a visitor does not see from post content, before
 * %%post_excerpt%% and %%post_content%% turn it into a description.
 *
 * WordPress 6.9 lets an editor hide a block ("Hide block" in the toolbar),
 * saved as {"metadata":{"blockVisibility":false}}. Core skips these blocks
 * when it renders the post and when it builds an excerpt, but the raw
 * post_content still holds their text.
 *
 * The blocks are parsed, not rendered: render callbacks and render_block
 * filters are not run, as this code runs in wp_head and in every row of the
 * posts list. Visibility plugins that hide blocks at render time can report
 * them with the seopress_dynamic_content_skip_block filter.
 *
 * @since 10.5.0
 */
class BlockVisibility {

	/**
	 * Remove hidden blocks from post content.
	 *
	 * Content without blocks is returned unchanged. Block content is returned
	 * as the markup of the visible blocks, without the block comment
	 * delimiters, ready to be stripped of its tags.
	 *
	 * @since 10.5.0
	 *
	 * @param string            $content The post content.
	 * @param int|\WP_Post|null $post    The post the content belongs to.
	 *
	 * @return string
	 */
	public static function removeHiddenBlocks( $content, $post = null ) { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- camelCase, consistent with the other helpers in src/.
		if ( ! is_string( $content ) || '' === $content || ! has_blocks( $content ) ) {
			return $content;
		}

		// Parsing a long post costs time on every page view: skip it when no
		// block can be hidden.
		if ( false === strpos( $content, '"blockVisibility"' ) && ! has_filter( 'seopress_dynamic_content_skip_block' ) ) {
			return $content;
		}

		$post   = get_post( $post );
		$output = '';

		foreach ( parse_blocks( $content ) as $block ) {
			$output .= self::blockMarkup( $block, $post );
		}

		return $output;
	}

	/**
	 * The markup of a block and of its visible inner blocks.
	 *
	 * @param array         $block A parsed block.
	 * @param \WP_Post|null $post  The post.
	 *
	 * @return string '' when the block is hidden.
	 */
	private static function blockMarkup( $block, $post ) { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid
		if ( self::isHidden( $block, $post ) ) {
			return '';
		}

		$inner_blocks  = isset( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ? $block['innerBlocks'] : array();
		$inner_content = isset( $block['innerContent'] ) && is_array( $block['innerContent'] ) ? $block['innerContent'] : array( isset( $block['innerHTML'] ) ? (string) $block['innerHTML'] : '' );

		// innerContent holds the block's own markup, with null where each
		// inner block goes, in order.
		$markup = '';
		$index  = 0;
		foreach ( $inner_content as $chunk ) {
			if ( is_string( $chunk ) ) {
				$markup .= $chunk;
				continue;
			}

			if ( isset( $inner_blocks[ $index ] ) ) {
				$markup .= self::blockMarkup( $inner_blocks[ $index ], $post );
			}
			++$index;
		}

		return $markup;
	}

	/**
	 * Whether a block is hidden on the front end.
	 *
	 * Only a blockVisibility of false hides a block for everyone, as in core.
	 * An object (hidden on some viewports only) leaves the text in the page.
	 *
	 * @param array         $block A parsed block.
	 * @param \WP_Post|null $post  The post.
	 *
	 * @return bool
	 */
	private static function isHidden( $block, $post ) { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid
		$hidden = isset( $block['attrs']['metadata'] ) && is_array( $block['attrs']['metadata'] )
			&& array_key_exists( 'blockVisibility', $block['attrs']['metadata'] )
			&& false === $block['attrs']['metadata']['blockVisibility'];

		/**
		 * Filters whether a block is left out of %%post_excerpt%% and %%post_content%%.
		 *
		 * Lets a block visibility plugin leave out the blocks it hides on the
		 * front end. Hiding a block hides its inner blocks too.
		 *
		 * @since 10.5.0
		 *
		 * @param bool          $hidden True when core hides the block (blockVisibility is false).
		 * @param array         $block  The parsed block.
		 * @param \WP_Post|null $post   The post the content belongs to.
		 */
		return (bool) apply_filters( 'seopress_dynamic_content_skip_block', $hidden, $block, $post );
	}
}
