<?php // phpcs:ignore

namespace SEOPress\Helpers\Metas;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * RobotIndex
 *
 * The indexing choice of a post: an empty meta follows the setting of its post
 * type, `yes` is noindex and `index` is indexed even when its post type is set
 * to noindex. Any other stored value counts as no choice, as it always did.
 */
abstract class RobotIndex {

	/**
	 * The meta key.
	 */
	const META_KEY = '_seopress_robots_index';

	/**
	 * The value of a post that is never indexed.
	 */
	const NOINDEX = 'yes';

	/**
	 * The value of a post indexed whatever its post type is set to. Not `no`:
	 * a CSV import may have left that one on posts, without any effect.
	 */
	const INDEX = 'index';

	/**
	 * The `wp_robots` callbacks WordPress core adds on the pages it keeps out of
	 * search engines: `wp_robots_no_robots` on wp-signup.php, comment reply
	 * links, unapproved comment previews and the Customizer preview, and
	 * `wp_robots_sensitive_page` on wp-activate.php.
	 */
	const CORE_NOINDEX_CALLBACKS = array( 'wp_robots_no_robots', 'wp_robots_sensitive_page' );

	/**
	 * The core callbacks taken off `wp_robots` on the current page.
	 *
	 * @var string[]
	 */
	private static $core_noindex_callbacks = array();

	/**
	 * Whether WordPress core asks search engines not to index the current page.
	 *
	 * The core callbacks are replaced by `apply_core_noindex()`, which runs
	 * them only when the robots tag SEOPress prints does not say noindex. This
	 * runs before anything is printed, from the canonical check when the titles
	 * file loads, so the decision waits for `wp_robots`.
	 *
	 * @since 10.5.0
	 *
	 * @return bool
	 */
	public static function take_over_core_noindex() {
		$deferred = array( self::class, 'apply_core_noindex' );

		foreach ( self::CORE_NOINDEX_CALLBACKS as $callback ) {
			$priority = has_filter( 'wp_robots', $callback );
			if ( false === $priority ) {
				continue;
			}
			remove_filter( 'wp_robots', $callback, $priority );
			self::$core_noindex_callbacks[] = $callback;
			if ( false === has_filter( 'wp_robots', $deferred ) ) {
				add_filter( 'wp_robots', $deferred, $priority );
			}
		}

		return ! empty( self::$core_noindex_callbacks );
	}

	/**
	 * Whether WordPress core marked the current page as sensitive (wp-activate.php):
	 * noindex and noarchive.
	 *
	 * @since 10.5.0
	 *
	 * @return bool
	 */
	public static function is_core_sensitive_page() {
		return in_array( 'wp_robots_sensitive_page', self::$core_noindex_callbacks, true );
	}

	/**
	 * Runs the core callbacks taken over, unless the robots tag printed by
	 * SEOPress already says noindex: with two tags, the page would carry
	 * conflicting directives. When SEOPress prints no tag (robots hook
	 * removed, tag filtered out, "Discourage search engines" on) or one without
	 * noindex, core's noindex is kept.
	 *
	 * @since 10.5.0
	 *
	 * @param array $robots The robots directives.
	 *
	 * @return array
	 */
	public static function apply_core_noindex( $robots ) {
		if ( self::seopress_prints_noindex() ) {
			return $robots;
		}

		foreach ( self::$core_noindex_callbacks as $callback ) {
			$robots = $callback( $robots );
		}

		return $robots;
	}

	/**
	 * Whether the robots tag SEOPress prints in wp_head says noindex.
	 *
	 * @return bool
	 */
	private static function seopress_prints_noindex() {
		if ( ! function_exists( 'seopress_titles_advanced_robots_tag' ) || false === has_action( 'wp_head', 'seopress_titles_advanced_robots_hook' ) ) {
			return false;
		}

		return 1 === preg_match( '/<meta\s[^>]*name=["\']robots["\'][^>]*content=["\'][^"\']*\bnoindex\b/i', seopress_titles_advanced_robots_tag() );
	}

	/**
	 * The choice made for a post.
	 *
	 * @since 10.5.0
	 *
	 * @param int|null $id The post ID.
	 *
	 * @return string `yes`, `index`, or an empty string when the post follows its post type.
	 */
	public static function get_choice( $id ) {
		$value = $id ? get_post_meta( $id, self::META_KEY, true ) : '';

		if ( true === $value ) {
			return self::NOINDEX;
		}

		return in_array( $value, array( self::NOINDEX, self::INDEX ), true ) ? $value : '';
	}

	/**
	 * Whether a post is noindex whatever is chosen for it: the whole site is
	 * noindex, or the post is behind a password.
	 *
	 * @since 10.5.0
	 *
	 * @param int|null $id The post ID.
	 *
	 * @return bool
	 */
	public static function is_locked( $id ) {
		return seopress_get_service( 'TitleOption' )->getTitleNoIndex() || true === post_password_required( $id );
	}

	/**
	 * Whether the post type of a post is set to noindex and the post does not
	 * override it.
	 *
	 * @since 10.5.0
	 *
	 * @param int|null $id The post ID.
	 *
	 * @return bool
	 */
	public static function is_noindex_by_post_type( $id ) {
		return seopress_get_service( 'TitleOption' )->getSingleCptNoIndex( $id ) && self::INDEX !== self::get_choice( $id );
	}

	/**
	 * Whether a post is noindex, once its own choice, its post type and the
	 * site-wide setting are taken into account.
	 *
	 * @since 10.5.0
	 *
	 * @param int|null $id The post ID.
	 *
	 * @return bool
	 */
	public static function is_noindex( $id ) {
		return self::is_locked( $id ) || self::NOINDEX === self::get_choice( $id ) || self::is_noindex_by_post_type( $id );
	}

	/**
	 * The choices offered for a post.
	 *
	 * @since 10.5.0
	 *
	 * @param int|null $id The post ID.
	 *
	 * @return array[] { value, label }
	 */
	public static function get_options( $id ) {
		return array(
			array(
				'value' => '',
				'label' => seopress_get_service( 'TitleOption' )->getSingleCptNoIndex( $id )
					? __( 'Default of the post type (noindex)', 'wp-seopress' )
					: __( 'Default of the post type (index)', 'wp-seopress' ),
			),
			array(
				'value' => self::INDEX,
				'label' => __( 'Index', 'wp-seopress' ),
			),
			array(
				'value' => self::NOINDEX,
				'label' => __( 'Noindex', 'wp-seopress' ),
			),
		);
	}
}
