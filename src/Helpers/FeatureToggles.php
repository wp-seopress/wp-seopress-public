<?php // phpcs:ignore

namespace SEOPress\Helpers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Who may switch a module on or off.
 *
 * The module toggles are written by a REST route and an AJAX action gated by
 * the "dashboard" context, which any delegated SEOPress area satisfies. A
 * role given the Titles page alone could therefore switch off analytics,
 * sitemaps or the Advanced module, which disables every delegation. Each
 * toggle now needs the capability of the area it belongs to.
 *
 * @since 10.5.0
 */
class FeatureToggles {

	/**
	 * Settings area of each module, as passed to seopress_capability().
	 * Modules missing from the map, Advanced included, need manage_options.
	 *
	 * @var array<string, string>
	 */
	const CONTEXTS = array(
		'titles'            => 'titles_metas',
		'xml-sitemap'       => 'xml_html_sitemap',
		'social'            => 'social_networks',
		'google-analytics'  => 'analytics',
		'instant-indexing'  => 'instant_indexing',
		'universal-metabox' => 'advanced',
		'bot'               => 'bot',
		// PRO modules.
		'404'               => 'pro',
		'agent-ready'       => 'pro',
		'ai'                => 'pro',
		'ai-assistant'      => 'pro',
		'alerts'            => 'pro',
		'breadcrumbs'       => 'pro',
		'dublin-core'       => 'pro',
		'edd'               => 'pro',
		'inspect-url'       => 'pro',
		'llms'              => 'pro',
		'local-business'    => 'pro',
		'news'              => 'pro',
		'rich-snippets'     => 'pro',
		'robots'            => 'pro',
		'white-label'       => 'pro',
		'woocommerce'       => 'pro',
	);

	/**
	 * Whether the current user may switch a module.
	 *
	 * @param string $feature Module slug, with or without the "toggle-" prefix.
	 *
	 * @return bool
	 */
	public static function can_toggle( $feature ) {
		$slug = preg_replace( '/^toggle-/', '', (string) $feature );

		/**
		 * Filter the settings area each module toggle belongs to.
		 *
		 * @since 10.5.0
		 *
		 * @param array<string, string> $contexts Module slug => seopress_capability() context.
		 */
		$contexts = (array) apply_filters( 'seopress_feature_toggle_contexts', self::CONTEXTS );

		if ( ! isset( $contexts[ $slug ] ) || ! is_string( $contexts[ $slug ] ) ) {
			return current_user_can( 'manage_options' );
		}

		return current_user_can( seopress_capability( 'manage_options', $contexts[ $slug ] ) );
	}
}
