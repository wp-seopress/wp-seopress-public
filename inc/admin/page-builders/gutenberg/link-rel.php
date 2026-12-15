<?php
/**
 * Block editor link attributes
 *
 * @package Gutenberg
 */

defined( 'ABSPATH' ) || exit( 'Please don&rsquo;t call the plugin directly. Thanks :)' );

add_action( 'enqueue_block_editor_assets', 'seopress_block_editor_link_rel' );
/**
 * Add the sponsored / nofollow / UGC toggles to links in the block editor,
 * like the classic editor link dialog has (see classic-editor.php).
 *
 * @return void
 */
function seopress_block_editor_link_rel() {
	$asset_file = SEOPRESS_PLUGIN_DIR_PATH . 'public/editor/link-rel/index.asset.php';

	if ( ! file_exists( $asset_file ) ) {
		return;
	}

	$asset        = require $asset_file;
	$dependencies = isset( $asset['dependencies'] ) && is_array( $asset['dependencies'] ) ? $asset['dependencies'] : array();

	// The script registers core/link again with the toggles in its edit
	// component, so it has to run after the format library registered it.
	$dependencies[] = 'wp-format-library';

	wp_enqueue_script(
		'seopress-link-rel',
		SEOPRESS_URL_PUBLIC . '/editor/link-rel/index.js',
		array_unique( $dependencies ),
		SEOPRESS_VERSION,
		true
	);

	// The checkbox labels are the classic editor link dialog strings, already
	// translated. "Link attributes" is a new string.
	wp_localize_script(
		'seopress-link-rel',
		'seopressLinkRel',
		array(
			'button'    => __( 'Link attributes', 'wp-seopress' ),
			'sponsored' => __( 'Add <code>rel="sponsored"</code> attribute', 'wp-seopress' ),
			'nofollow'  => __( 'Add <code>rel="nofollow"</code> attribute', 'wp-seopress' ),
			'ugc'       => __( 'Add <code>rel="UGC"</code> attribute', 'wp-seopress' ),
			'keepRel'   => seopress_block_editor_keep_link_rel(),
		)
	);
}

/**
 * Whether the core/link wrapper puts back the sponsored and ugc values core's
 * link popover drops when it rebuilds a link.
 *
 * Some SEO plugins replace core's link popover with their own, most of them
 * with their own sponsored / UGC toggles. Putting values back there would add
 * back a value the user just removed, so it is skipped when one of them is
 * active. The toggles are still shown.
 *
 * The SEO plugins that leave core/link alone are not listed: core's popover
 * is still the one in use next to them.
 *
 * @return bool
 */
function seopress_block_editor_keep_link_rel() {
	if ( ! function_exists( 'is_plugin_active' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}

	// Plugins that register their own core/link (Squirrly empties the edit
	// component of core/link and adds its own link format instead).
	$link_format_plugins = array(
		'wordpress-seo/wp-seo.php',
		'all-in-one-seo-pack/all_in_one_seo_pack.php',
		'all-in-one-seo-pack-pro/all_in_one_seo_pack.php',
		'seo-by-rank-math/rank-math.php',
		'slim-seo/slim-seo.php',
		'smartcrawl-seo/wpmu-dev-seo.php',
		'squirrly-seo/squirrly.php',
	);

	$keep = true;
	foreach ( $link_format_plugins as $plugin ) {
		if ( is_plugin_active( $plugin ) ) {
			$keep = false;
			break;
		}
	}

	/**
	 * Filters whether SEOPress keeps the sponsored and ugc rel values when a
	 * link is edited in core's popover in the block editor.
	 *
	 * Return false when another plugin replaces core/link with its own.
	 *
	 * @param bool $keep False when an SEO plugin that replaces core/link is active.
	 */
	return (bool) apply_filters( 'seopress_block_editor_keep_link_rel', $keep );
}
