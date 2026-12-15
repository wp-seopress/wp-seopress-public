<?php // phpcs:ignore

namespace SEOPress\Helpers\Metas;

defined( 'ABSPATH' ) || exit;

use SEOPress\Helpers\CachedMemoizeFunctions;

/**
 * Dynamic variables shared by the tags of one wp_head run.
 *
 * The title, the meta description and the Open Graph and X tags each ask for
 * the dynamic variables, and computing them formats dates, trims the content
 * and strips tags. Within one wp_head run the query and the options do not
 * change, so the run computes them once. reset() runs first on each wp_head:
 * a second run, in a test or a loop rendering several pages, starts empty.
 *
 * @since 10.5.0
 */
abstract class HeadDynamicVariables {

	/**
	 * The memoized seopress_get_dynamic_variables() of the current run.
	 *
	 * @var callable|null
	 */
	private static $memoized = null;

	/**
	 * The memoized seopress_get_dynamic_variables() of the current run.
	 *
	 * @return callable
	 */
	public static function get() {
		if ( null === self::$memoized ) {
			self::$memoized = CachedMemoizeFunctions::memoize( 'seopress_get_dynamic_variables' );
		}

		return self::$memoized;
	}

	/**
	 * Forget the variables of the previous run.
	 *
	 * @return void
	 */
	public static function reset() {
		self::$memoized = null;
	}
}
