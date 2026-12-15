<?php
/**
 * Blocks
 *
 * @package Gutenberg
 */

defined( 'ABSPATH' ) || exit( 'Please don&rsquo;t call the plugin directly. Thanks :)' );

global $wp_version;
$hook_name = version_compare( $wp_version, '5.8' ) >= 0 ? 'block_categories_all' : 'block_categories';
add_filter( $hook_name, 'seopress_register_block_categories' );
/**
 * Declares a new category
 *
 * @param   array $categories  Existing categories.
 *
 * @return  array  $categories
 */
function seopress_register_block_categories( $categories ) {
	return array_merge(
		$categories,
		array(
			array(
				'slug'  => 'wpseopress',
				'title' => __( 'SEO', 'wp-seopress' ),
			),
		)
	);
}

add_action( 'init', 'seopress_register_blocks', 10 );
/**
 * Register blocks
 */
function seopress_register_blocks() {
	// A release ships the block.json files as a PHP manifest (bin/build-blocks-manifest.php),
	// so WordPress 6.7+ registers each block without reading and decoding its file.
	// Without the manifest (a git checkout) or before 6.7, the block.json files are read.
	$blocks_manifest = SEOPRESS_PATH_PUBLIC . '/editor/blocks/blocks-manifest.php';
	if ( function_exists( 'wp_register_block_metadata_collection' ) && file_exists( $blocks_manifest ) ) {
		wp_register_block_metadata_collection( SEOPRESS_PATH_PUBLIC . '/editor/blocks', $blocks_manifest );
	}

	require_once __DIR__ . '/blocks/faq/block.php';
	require_once __DIR__ . '/blocks/faq-v2/block.php';
	require_once __DIR__ . '/blocks/sitemap/block.php';
	require_once __DIR__ . '/blocks/preferred-source/block.php';

	// FAQ Block.
	register_block_type(
		SEOPRESS_PATH_PUBLIC . '/editor/blocks/faq',
		array(
			'render_callback' => 'seopress_block_faq_render_frontend',
			'attributes'      => array(
				'faqs'          => array(
					'type'    => 'array',
					'default' => array(),
					'items'   => array(
						'type' => 'object',
					),
				),
				'listStyle'     => array(
					'type'    => 'string',
					'default' => 'none',
				),
				'titleWrapper'  => array(
					'type'    => 'string',
					'default' => 'p',
				),
				'imageSize'     => array(
					'type'    => 'string',
					'default' => 'thumbnail',
				),
				'showFAQScheme' => array(
					'type'    => 'boolean',
					'default' => false,
				),
				'showAccordion' => array(
					'type'    => 'boolean',
					'default' => false,
				),
				'isProActive'   => array(
					'type'    => 'boolean',
					'default' => is_plugin_active( 'wp-seopress-pro/seopress-pro.php' ),
				),
			),
		)
	);
	wp_set_script_translations( 'wpseopress/faq', 'wp-seopress' );

	// Sitemap Block.
	register_block_type(
		SEOPRESS_PATH_PUBLIC . '/editor/blocks/sitemap',
		array(
			'render_callback' => 'seopress_sitemap_block',
			'attributes'      => array(
				'postTypes'        => array(
					'type'    => 'array',
					'default' => array(),
				),
				'isSiteMapEnabled' => array(
					'type'    => 'boolean',
					'default' => ( '1' == seopress_get_toggle_option( 'xml-sitemap' ) ) && ( '1' === seopress_get_service( 'SitemapOption' )->getHtmlEnable() ), // phpcs:ignore -- TODO: null comparison check.
				),
				'optionsPageUrl'   => array(
					'type'    => 'string',
					'default' => add_query_arg( 'page', 'seopress-xml-sitemap', admin_url( 'admin.php' ) ),
				),
				'fontSize'         => array(
					'type' => 'string',
				),
				'backgroundColor'  => array(
					'type' => 'string',
				),
				'style'            => array(
					'type' => 'object',
				),
				'textColor'        => array(
					'type' => 'string',
				),
				'gradient'         => array(
					'type' => 'string',
				),
				'className'        => array(
					'type' => 'string',
				),
			),
		)
	);
	wp_set_script_translations( 'wpseopress/sitemap', 'wp-seopress' );

	// FAQ v2. Its attributes come from block.json: an `attributes` argument here
	// would replace that list, and the editor, which reads it from the server,
	// would drop every attribute missing from it on save.
	register_block_type( SEOPRESS_PATH_PUBLIC . '/editor/blocks/faq-v2' );
	wp_set_script_translations( 'wpseopress/faq-block-v2', 'wp-seopress' );

	// FAQ v2 question: a static block, registered for its front-end style.
	register_block_type( SEOPRESS_PATH_PUBLIC . '/editor/blocks/faq-item' );

	// The FAQ v2 schema is printed at render time, not stored in the block markup.
	add_filter( 'render_block', 'seopress_block_faq_v2_render_schema', 10, 2 );

	// Google Preferred Sources Block.
	$preferred_source = register_block_type(
		SEOPRESS_PATH_PUBLIC . '/editor/blocks/preferred-source',
		array(
			'render_callback' => 'seopress_preferred_source_block',
			'attributes'      => array(
				'label'      => array(
					'type'    => 'string',
					'default' => '',
				),
				'domain'     => array(
					'type'    => 'string',
					'default' => '',
				),
				'showIcon'   => array(
					'type'    => 'boolean',
					'default' => true,
				),
				// custom: our button, Google flow opened in place. google: the official
				// Google button. link: a plain deeplink, without any third party script.
				// Empty on blocks saved before this option existed, which keep rendering
				// the plain link; new blocks get "custom" from the default inserter variation.
				'mode'       => array(
					'type'    => 'string',
					'default' => '',
				),
				'theme'      => array(
					'type'    => 'string',
					'default' => 'auto',
				),
				'lang'       => array(
					'type'    => 'string',
					'default' => '',
				),
				// Resolved server-side so the editor can render the button without a ServerSideRender round-trip.
				'siteDomain' => array(
					'type'    => 'string',
					'default' => seopress_preferred_source_get_domain(),
				),
			),
		)
	);
	// block.json is what registers the view script, but WordPress would then load
	// it on every page holding the block. The render callback enqueues it itself,
	// only for the modes that talk to Google, and for the shortcode.
	if ( $preferred_source instanceof WP_Block_Type ) {
		$preferred_source->view_script_handles = array();
	}

	// Google Preferred Sources shortcode (shares the block renderer).
	add_shortcode( 'seopress_preferred_source', 'seopress_preferred_source_shortcode' );
}


add_filter( 'block_type_metadata', 'seopress_block_type_metadata' );
/**
 * Filters block metadata
 *
 * @param   array $metadata  Block metadata, as in block.json.
 * @return  array  $metadata
 */
function seopress_block_type_metadata( $metadata ) {
	if ( isset( $metadata['name'] ) && 'core/details' === $metadata['name'] ) {
		$metadata['supports']['anchor'] = true;
	}
	return $metadata;
}
