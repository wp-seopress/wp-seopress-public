<?php // phpcs:ignore

namespace SEOPress\Core\Hooks;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * ExecuteHooksRestApi
 *
 * For a class whose hooks() only adds rest_api_init callbacks. Kernel calls
 * hooks() when rest_api_init fires instead of on every request, so a page
 * view, which never builds the REST server, does not load the class.
 *
 * hooks() must stay limited to add_action( 'rest_api_init', ... ) calls at a
 * priority above PHP_INT_MIN: it can run once per REST server.
 *
 * @since 10.5.0
 */
interface ExecuteHooksRestApi extends ExecuteHooks {
}
