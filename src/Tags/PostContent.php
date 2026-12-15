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
 * Post Content
 */
class PostContent implements GetTagValue {
	const NAME = 'post_content';

	/**
	 * Get description
	 *
	 * @return string
	 */
	public static function getDescription() {
		return __( 'Post Content', 'wp-seopress' );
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

		if ( ! isset( $context['post'] ) ) {
			return $value;
		}

		// As in seopress_get_dynamic_variables(): nothing from a post whose
		// password the visitor has not entered (admin list columns included).
		if ( isset( $context['post']->ID ) && post_password_required( $context['post'] ) ) {
			return apply_filters( 'seopress_get_tag_post_content_value', $value, $context );
		}

		if ( isset( $context['is_404'] ) && ! $context['is_404'] && ! empty( $context['post'] ) ) {
			if ( has_excerpt( $context['post']->ID ) ) {
				$value = get_post_field( 'post_content', $context['post']->ID );
			}
		}

		if ( ! empty( $context['post'] ) ) {
			$value = BlockVisibility::removeHiddenBlocks( get_post_field( 'post_content', $context['post']->ID ), $context['post'] );

			if ( '' === $value ) {
				$value = BuilderContent::getText( $context['post']->ID );
			}
		}

		$value = wp_trim_words(
			esc_attr(
				stripslashes_deep(
					wp_filter_nohtml_kses(
						wp_strip_all_tags(
							Shortcodes::stripTags( $value )
						)
					)
				)
			),
			seopress_get_service( 'TagsToString' )->getExcerptLengthForTags()
		);

		return apply_filters( 'seopress_get_tag_post_content_value', $value, $context );
	}
}
