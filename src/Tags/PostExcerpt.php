<?php // phpcs:ignore

namespace SEOPress\Tags;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use SEOPress\Helpers\BlockVisibility;
use SEOPress\Helpers\BuilderContent;
use SEOPress\Helpers\Shortcodes;
use SEOPress\Models\GetTagValue;

/**
 * Post Excerpt
 */
class PostExcerpt implements GetTagValue {
	const NAME = 'post_excerpt';

	const ALIAS = array( 'wc_single_short_desc' );

	/**
	 * Get description
	 *
	 * @return string
	 */
	public static function getDescription() {
		return __( 'Post Excerpt', 'wp-seopress' );
	}

	/**
	 * Get value
	 *
	 * @param array $args context, tag.
	 * @return string
	 */
	public function getValue( $args = null ) {
		$context = isset( $args[0] ) ? $args[0] : null;
		$value   = '';

		if ( ! $context ) {
			return $value;
		}

		// As in seopress_get_dynamic_variables(): nothing from a post whose
		// password the visitor has not entered (admin list columns included).
		if ( isset( $context['post']->ID ) && post_password_required( $context['post'] ) ) {
			return apply_filters( 'seopress_get_tag_post_excerpt_value', $value, $context );
		}

		if ( isset( $context['is_404'] ) && ! $context['is_404'] && ! empty( $context['post'] ) ) {
			if ( has_excerpt( $context['post']->ID ) ) {
				$value = get_the_excerpt();
			}
		}

		if ( empty( $value ) && isset( $context['post']->ID ) ) {
			$content = BlockVisibility::removeHiddenBlocks( get_post_field( 'post_content', $context['post']->ID, true ), $context['post'] );
			if ( ! empty( $content ) ) {
				$value = $content;
			} else {
				$value = BuilderContent::getText( $context['post']->ID );
			}
		}

		$value = wp_trim_words(
			esc_attr(
				stripslashes_deep(
					wp_filter_nohtml_kses(
						wp_strip_all_tags(
							Shortcodes::stripTags( $value ),
							true
						)
					)
				)
			),
			seopress_get_service( 'TagsToString' )->getExcerptLengthForTags()
		);

		return apply_filters( 'seopress_get_tag_post_excerpt_value', $value, $context );
	}
}
