<?php // phpcs:ignore

namespace SEOPress\Services\Admin\Notifications;

defined( 'ABSPATH' ) || exit;

/**
 * Notifications
 */
class Notifications {
	/**
	 * The customOrder property.
	 *
	 * @var array
	 */
	private $custom_order = array( 'high', 'medium', 'low', 'info' );

	/**
	 * The do_migration property.
	 *
	 * @var bool
	 */
	public $do_migration = false;

	/**
	 * The __construct function.
	 *
	 * @return void
	 */
	public function __construct() {
		add_filter( 'seopress_dashboard_tasks', array( $this, 'filterTasks' ) );
	}

	/**
	 * The generateAllNotifications function.
	 *
	 * @return array
	 */
	public function generateAllNotifications() { // phpcs:ignore -- TODO: check if method is outside this class before renaming.
		$docs = seopress_get_docs_links();

		$alerts_info   = 0;
		$alerts_low    = 0;
		$alerts_medium = 0;
		$alerts_high   = 0;
		$theme         = wp_get_theme();

		$status = false;
		if ( '1' !== seopress_get_service( 'NoticeOption' )->getNoticeReview() ) {
			++$alerts_info;
			$status = true;
		}
		$args[] = array(
			'id'         => 'notice-review',
			'title'      => __( 'You like SEOPress? Please help us by rating us 5 stars!', 'wp-seopress' ),
			'desc'       => __( 'Support the development and improvement of the plugin by taking 15 seconds of your time to leave us a user review on the official WordPress plugins repository. Thank you!', 'wp-seopress' ),
			'impact'     => array(
				'info' => __( 'Information', 'wp-seopress' ),
			),
			'link'       => array(
				'en'       => 'https://wordpress.org/support/view/plugin-reviews/wp-seopress?rate=5#postform',
				'title'    => __( 'Rate us!', 'wp-seopress' ),
				'external' => true,
			),
			'deleteable' => true,
			'status'     => $status ? $status : false,
		);

		$status = false;
		if ( 'bricks' === $theme->template || 'Bricks' === $theme->parent_theme ) {
			$bricks_options = get_option( 'bricks_global_settings' );
			if ( ! empty( $bricks_options ) ) {
				if ( empty( $bricks_options['disableSeo'] ) ) {
					++$alerts_high;
					$status = true;

					$args[] = array(
						'id'         => 'notice-bricks-seo',
						'title'      => __( 'Bricks theme is not correctly setup for SEO!', 'wp-seopress' ),
						'desc'       => __( 'You must disable "Bricks SEO meta tags" option from Bricks settings (Bricks, Settings page) to avoid any SEO issues.', 'wp-seopress' ),
						'impact'     => array(
							'high' => __( 'High impact', 'wp-seopress' ),
						),
						'link'       => array(
							'en'       => admin_url( 'admin.php?page=bricks-settings' ),
							'title'    => __( 'Fix this!', 'wp-seopress' ),
							'external' => false,
						),
						'deleteable' => false,
						'status'     => $status ? $status : false,
					);
				}

				$status = false;

				if ( empty( $bricks_options['disableOpenGraph'] ) ) {
					++$alerts_high;
					$status = true;

					$args[] = array(
						'id'         => 'notice-bricks-og',
						'title'      => __( 'Bricks theme is not correctly setup for social sharing!', 'wp-seopress' ),
						'desc'       => __( 'You must disable "Bricks Open Graph meta tags" option from Bricks settings (Bricks, Settings page) to avoid any social sharing issues.', 'wp-seopress' ),
						'impact'     => array(
							'high' => __( 'High impact', 'wp-seopress' ),
						),
						'link'       => array(
							'en'       => admin_url( 'admin.php?page=bricks-settings' ),
							'title'    => __( 'Fix this!', 'wp-seopress' ),
							'external' => false,
						),
						'deleteable' => false,
						'status'     => $status ? $status : false,
					);
				}
			}
		}

		$status = false;
		if ( '1' !== seopress_get_service( 'NoticeOption' )->getNoticeWizard() ) {
			++$alerts_info;
			$status = true;
		}
		$args[] = array(
			'id'         => 'notice-wizard',
			'title'      => __( 'Configure SEOPress in a few minutes with our installation wizard', 'wp-seopress' ),
			'desc'       => __( 'The best way to quickly setup SEOPress on your site.', 'wp-seopress' ),
			'impact'     => array(
				'info' => __( 'Wizard', 'wp-seopress' ),
			),
			'link'       => array(
				'en'       => admin_url( 'admin.php?page=seopress-setup' ),
				'title'    => __( 'Start the wizard', 'wp-seopress' ),
				'external' => false,
			),
			'deleteable' => true,
			'status'     => $status ? $status : false,
		);

		// AMP.
		if ( is_plugin_active( 'amp/amp.php' ) ) {
			$status = false;
			if ( '1' !== seopress_get_service( 'NoticeOption' )->getNoticeAMPAnalytics() ) {
				++$alerts_medium;
				$status = true;
			}
			$args[] = array(
				'id'         => 'notice-amp-analytics',
				'title'      => __( 'Use Google Analytics with AMP plugin', 'wp-seopress' ),
				'desc'       => __( 'Your site is using the AMP official plugin. To track users with Google Analytics on AMP pages, please go to this settings page.', 'wp-seopress' ),
				'impact'     => array(
					'info' => __( 'Medium impact', 'wp-seopress' ),
				),
				'link'       => array(
					'en'       => admin_url( 'admin.php?page=amp-options#analytics-options' ),
					'title'    => __( 'Fix this!', 'wp-seopress' ),
					'external' => false,
				),
				'deleteable' => true,
				'status'     => $status ? $status : false,
			);
		}

		// LiteSpeed cache plugin.
		if ( is_plugin_active( 'litespeed-cache/litespeed-cache.php' ) ) {
			$status = false;
			if ( '1' !== seopress_get_service( 'NoticeOption' )->getNoticeLiteSpeedCache() ) {
				++$alerts_medium;
				$status = true;
			}
			$args[] = array(
				'id'         => 'notice-litespeed-cache',
				'title'      => __( 'Fix compatibility issues with LiteSpeed caching plugin', 'wp-seopress' ),
				'desc'       => __( 'Your site is using LiteSpeed caching plugin. If you encounter issues with some of the SEO features, like the universal SEO metabox, please read our guide to fix this.', 'wp-seopress' ),
				'impact'     => array(
					'medium' => __( 'Medium impact', 'wp-seopress' ),
				),
				'link'       => array(
					'en'       => $docs['integrations']['litespeed']['compatibility'],
					'title'    => __( 'Learn more', 'wp-seopress' ),
					'external' => true,
				),
				'deleteable' => true,
				'status'     => $status ? $status : false,
			);
		}

		// DIVI SEO options conflict.
		if ( 'Divi' === $theme->template || 'Divi' === $theme->parent_theme ) {
			$divi_options = get_option( 'et_divi' );
			if ( ! empty( $divi_options ) ) {
				if (
					( array_key_exists( 'divi_seo_home_title', $divi_options ) && 'on' === $divi_options['divi_seo_home_title'] ) ||
					( array_key_exists( 'divi_seo_home_description', $divi_options ) && 'on' === $divi_options['divi_seo_home_description'] ) ||
					( array_key_exists( 'divi_seo_home_keywords', $divi_options ) && 'on' === $divi_options['divi_seo_home_keywords'] ) ||
					( array_key_exists( 'divi_seo_home_canonical', $divi_options ) && 'on' === $divi_options['divi_seo_home_canonical'] ) ||
					( array_key_exists( 'divi_seo_single_title', $divi_options ) && 'on' === $divi_options['divi_seo_single_title'] ) ||
					( array_key_exists( 'divi_seo_single_description', $divi_options ) && 'on' === $divi_options['divi_seo_single_description'] ) ||
					( array_key_exists( 'divi_seo_single_keywords', $divi_options ) && 'on' === $divi_options['divi_seo_single_keywords'] ) ||
					( array_key_exists( 'divi_seo_single_canonical', $divi_options ) && 'on' === $divi_options['divi_seo_single_canonical'] ) ||
					( array_key_exists( 'divi_seo_index_canonical', $divi_options ) && 'on' === $divi_options['divi_seo_index_canonical'] ) ||
					( array_key_exists( 'divi_seo_index_description', $divi_options ) && 'on' === $divi_options['divi_seo_index_description'] )
				) {
					++$alerts_high;

					$args[] = array(
						'id'         => 'notice-divi-seo',
						'title'      => __( 'We noticed that some SEO DIVI options are enabled!', 'wp-seopress' ),
						'desc'       => __( 'To avoid any SEO conflicts, please disable every SEO option from <strong>DIVI theme options page, SEO tab</strong>.', 'wp-seopress' ),
						'impact'     => array(
							'high' => __( 'High impact', 'wp-seopress' ),
						),
						'link'       => array(
							'en'       => admin_url( 'admin.php?page=et_divi_options#seo-1' ),
							'title'    => __( 'Fix this!', 'wp-seopress' ),
							'external' => false,
						),
						'deleteable' => false,
						'status'     => true,
					);
				}
			}
		}

		if ( false === get_theme_support( 'title-tag' ) && ( function_exists( 'wp_is_block_theme' ) && true !== wp_is_block_theme() ) ) {
			if ( '1' !== seopress_get_service( 'NoticeOption' )->getNoticeTitleTag() ) {
				++$alerts_high;
				$args[] = array(
					'id'         => 'notice-title-tag',
					'title'      => __( 'Your theme doesn\'t use <strong>add_theme_support(\'title-tag\');</strong>', 'wp-seopress' ),
					'desc'       => __( 'This error indicates that your theme uses a deprecated function to generate the title tag of your pages. SEOPress will not be able to generate your custom title tags if this error is not fixed.', 'wp-seopress' ),
					'impact'     => array(
						'high' => __( 'High impact', 'wp-seopress' ),
					),
					'link'       => array(
						'en'       => $docs['titles']['add_theme_support'],
						'title'    => __( 'Learn more', 'wp-seopress' ),
						'external' => true,
					),
					'deleteable' => false,
					'status'     => true,
				);
			}
		}

		if ( is_plugin_active( 'sitepress-multilingual-cms/sitepress.php' ) ) {
			if ( seopress_get_service( 'NoticeOption' )->getNoticeWPMLActive() !== '1' ) {
				++$alerts_high;
				$args[] = array(
					'id'         => 'notice-wpml-active',
					'title'      => __( 'WPML plugin has been detected!', 'wp-seopress' ),
					'desc'       => __( 'SEOPress is fully compatible with WPML. If you are looking to translate SEOPress global settings, read our guide by clicking the link below.', 'wp-seopress' ),
					'impact'     => array(
						'info' => __( 'Information', 'wp-seopress' ),
					),
					'link'       => array(
						'en'       => $docs['integrations']['wpml']['translate'],
						'title'    => __( 'Learn more', 'wp-seopress' ),
						'external' => true,
					),
					'deleteable' => true,
					'status'     => true,
				);
			}
		}

		if ( is_plugin_active( 'swift-performance-lite/performance.php' ) ) {
			if ( seopress_get_service( 'NoticeOption' )->getNoticeCacheSitemap() === '1' ) {
				if ( '1' !== seopress_get_service( 'NoticeOption' )->getNoticeSwift() ) {
					++$alerts_high;
					$args[] = array(
						'id'         => 'notice-swift',
						'title'      => __( 'Your XML sitemap is cached!', 'wp-seopress' ),
						'desc'       => __( 'Swift Performance is caching your XML sitemap. You must disable this option to prevent any compatibility issue (Swift Performance > Settings > Caching, General tab).', 'wp-seopress' ),
						'impact'     => array(
							'high' => __( 'High impact', 'wp-seopress' ),
						),
						'link'       => array(
							'en'       => admin_url( 'tools.php?page=swift-performance' ),
							'title'    => __( 'Fix this!', 'wp-seopress' ),
							'external' => false,
						),
						'deleteable' => false,
						'status'     => true,
					);
				}
			}
		}
		$seo_plugins = array(
			'wordpress-seo/wp-seo.php'                    => 'Yoast SEO',
			'wordpress-seo-premium/wp-seo-premium.php'    => 'Yoast SEO Premium',
			'all-in-one-seo-pack/all_in_one_seo_pack.php' => 'All In One SEO',
			'autodescription/autodescription.php'         => 'The SEO Framework',
			'squirrly-seo/squirrly.php'                   => 'Squirrly SEO',
			'seo-by-rank-math/rank-math.php'              => 'Rank Math',
			'seo-ultimate/seo-ultimate.php'               => 'SEO Ultimate',
			'wp-meta-seo/wp-meta-seo.php'                 => 'WP Meta SEO',
			'premium-seo-pack/plugin.php'                 => 'Premium SEO Pack',
			'siteseo/siteseo.php'                         => 'SiteSEO',
			'smartcrawl-seo/wpmu-dev-seo.php'             => 'SmartCrawl',
			'slim-seo/slim-seo.php'                       => 'Slim SEO',
		);

		foreach ( $seo_plugins as $key => $value ) {
			if ( is_plugin_active( $key ) ) {
				++$alerts_high;
				$args[]             = array(
					'id'         => 'notice-seo-plugins',
					/* translators: %s name of a SEO plugin (e.g. Yoast SEO) */
					'title'      => sprintf( __( 'We noticed that you use <strong>%s</strong> plugin.', 'wp-seopress' ), $value ),
					'desc'       => __( 'Do you want to migrate all your metadata to SEOPress? Do not use multiple SEO plugins at once to avoid conflicts!', 'wp-seopress' ),
					'impact'     => array(
						'high' => __( 'High impact', 'wp-seopress' ),
					),
					'link'       => array(
						'en'       => admin_url( 'admin.php?page=seopress-import-export#tab=tab_seopress_tool_plugins' ),
						'title'    => __( 'Migrate!', 'wp-seopress' ),
						'external' => false,
					),
					'deleteable' => false,
					'status'     => true,
				);
				$this->do_migration = true;
			}
		}

		$indexing_plugins = array(
			'indexnow/indexnow-url-submission.php'         => 'IndexNow',
			'bing-webmaster-tools/bing-url-submission.php' => 'Bing Webmaster Url Submission',
			'fast-indexing-api/instant-indexing.php'       => 'Instant Indexing',
		);

		foreach ( $indexing_plugins as $key => $value ) {
			if ( is_plugin_active( $key ) ) {
				++$alerts_high;
				$args[] = array(
					'id'         => 'notice-indexing-plugins',
					/* translators: %s name of a WP plugin (e.g. IndexNow) */
					'title'      => sprintf( __( 'We noticed that you use <strong>%s</strong> plugin.', 'wp-seopress' ), $value ),
					'desc'       => __( 'To prevent any conflicts with our Indexing feature, please disable it.', 'wp-seopress' ),
					'impact'     => array(
						'high' => __( 'High impact', 'wp-seopress' ),
					),
					'link'       => array(
						'en'       => admin_url( 'plugins.php' ),
						'title'    => __( 'Fix this!', 'wp-seopress' ),
						'external' => false,
					),
					'deleteable' => false,
					'status'     => true,
				);
			}
		}

		// Enfold theme.
		$avia_options_enfold       = get_option( 'avia_options_enfold' );
		$avia_options_enfold_child = get_option( 'avia_options_enfold_child' );
		$status                    = false;
		if ( 'enfold' === $theme->template || 'enfold' === $theme->parent_theme ) {
			if (
				( isset( $avia_options_enfold['avia']['seo_robots'] ) && 'plugin' !== $avia_options_enfold['avia']['seo_robots'] ) ||
				( isset( $avia_options_enfold_child['avia']['seo_robots'] ) && 'plugin' !== $avia_options_enfold_child['avia']['seo_robots'] )
			) {
				if ( '1' !== seopress_get_service( 'NoticeOption' )->getNoticeEnfold() ) {
					++$alerts_high;
					$status = true;
				}
				$args[] = array(
					'id'         => 'notice-enfold',
					'title'      => __( 'Enfold theme is not correctly setup for SEO!', 'wp-seopress' ),
					'desc'       => __( 'You must disable "Meta tag robots" option from Enfold settings (SEO Support tab) to avoid any SEO issues.', 'wp-seopress' ),
					'impact'     => array(
						'low' => __( 'High impact', 'wp-seopress' ),
					),
					'link'       => array(
						'en'       => admin_url( 'admin.php?avia_welcome=true&page=avia' ),
						'title'    => __( 'Fix this!', 'wp-seopress' ),
						'external' => false,
					),
					'deleteable' => true,
					'status'     => $status ? $status : false,
				);
			}
		}

		if ( seopress_get_empty_templates( 'cpt', 'title' ) ) {
			++$alerts_high;
			$args[] = array(
				'id'         => 'notice-cpt-empty-title',
				'title'      => esc_html__( 'Global meta title missing for several custom post types!', 'wp-seopress' ),
				'desc'       => seopress_get_empty_templates( 'cpt', 'title', false ),
				'impact'     => array(
					'high' => __( 'High impact', 'wp-seopress' ),
				),
				'link'       => array(
					'en'       => admin_url( 'admin.php?page=seopress-titles#tab=tab_seopress_titles_single' ),
					'title'    => esc_html__( 'Fix this!', 'wp-seopress' ),
					'external' => false,
				),
				'deleteable' => false,
				'wrap'       => false,
				'status'     => true,
			);
		}

		if ( seopress_get_empty_templates( 'cpt', 'description' ) ) {
			++$alerts_high;
			$args[] = array(
				'id'         => 'notice-cpt-empty-desc',
				'title'      => __( 'Global meta description missing for several custom post types!', 'wp-seopress' ),
				'desc'       => seopress_get_empty_templates( 'cpt', 'description', false ),
				'impact'     => array(
					'high' => __( 'High impact', 'wp-seopress' ),
				),
				'link'       => array(
					'en'       => admin_url( 'admin.php?page=seopress-titles#tab=tab_seopress_titles_single' ),
					'title'    => __( 'Fix this!', 'wp-seopress' ),
					'external' => false,
				),
				'deleteable' => false,
				'wrap'       => false,
				'status'     => true,
			);
		}

		if ( seopress_get_empty_templates( 'tax', 'title' ) ) {
			++$alerts_high;
			$args[] = array(
				'id'         => 'notice-tax-empty-title',
				'title'      => __( 'Global meta title missing for several taxonomies!', 'wp-seopress' ),
				'desc'       => seopress_get_empty_templates( 'tax', 'title', false ),
				'impact'     => array(
					'high' => __( 'High impact', 'wp-seopress' ),
				),
				'link'       => array(
					'en'       => admin_url( 'admin.php?page=seopress-titles#tab=tab_seopress_titles_tax' ),
					'title'    => __( 'Fix this!', 'wp-seopress' ),
					'external' => false,
				),
				'deleteable' => false,
				'wrap'       => false,
				'status'     => true,
			);
		}

		$status = false;
		if ( seopress_get_empty_templates( 'tax', 'description' ) ) {
			++$alerts_high;
			$args[] = array(
				'id'         => 'notice-tax-empty-templates',
				'title'      => __( 'Global meta description missing for several taxonomies!', 'wp-seopress' ),
				'desc'       => seopress_get_empty_templates( 'tax', 'description', false ),
				'impact'     => array(
					'high' => __( 'High impact', 'wp-seopress' ),
				),
				'link'       => array(
					'en'       => admin_url( 'admin.php?page=seopress-titles#tab=tab_seopress_titles_tax' ),
					'title'    => __( 'Fix this!', 'wp-seopress' ),
					'external' => false,
				),
				'deleteable' => false,
				'wrap'       => false,
				'status'     => true,
			);
		}

		if ( ! is_ssl() ) {
			$status = false;
			if ( '1' !== seopress_get_service( 'NoticeOption' )->getNoticeSSL() ) {
				++$alerts_medium;
				$status = true;
			}
			$args[] = array(
				'id'         => 'notice-ssl',
				'title'      => __( 'Your site doesn\'t use an SSL certificate!', 'wp-seopress' ),
				'desc'       => __( 'Https is considered by Google as a positive signal for the ranking of your site. It also reassures your visitors for data security, and improves trust.', 'wp-seopress' ) . '</a>',
				'impact'     => array(
					'medium' => __( 'Medium impact', 'wp-seopress' ),
				),
				'link'       => array(
					'en'       => 'https://webmasters.googleblog.com/2014/08/https-as-ranking-signal.html',
					'title'    => __( 'Learn more', 'wp-seopress' ),
					'external' => true,
				),
				'deleteable' => true,
				'status'     => $status ? $status : false,
			);
		}

		if ( function_exists( 'extension_loaded' ) && ! extension_loaded( 'dom' ) ) {
			++$alerts_high;
			$args[] = array(
				'id'         => 'notice-dom',
				'title'      => __( 'PHP module "DOM" is missing on your server.', 'wp-seopress' ),
				'desc'       => __( 'This PHP module, installed by default with PHP, is required by many plugins including SEOPress. Please contact your host as soon as possible to solve this.', 'wp-seopress' ),
				'impact'     => array(
					'high' => __( 'High impact', 'wp-seopress' ),
				),
				'link'       => array(
					'en'       => $docs['get_started']['installation']['link'],
					'title'    => __( 'Learn more', 'wp-seopress' ),
					'external' => true,
				),
				'deleteable' => false,
				'status'     => true,
			);
		}

		if ( function_exists( 'extension_loaded' ) && ! extension_loaded( 'mbstring' ) ) {
			++$alerts_high;
			$args[] = array(
				'id'         => 'notice-mbstring',
				'title'      => __( 'PHP module "mbstring" is missing on your server.', 'wp-seopress' ),
				'desc'       => __( 'This PHP module, installed by default with PHP, is required by many plugins including SEOPress. Please contact your host as soon as possible to solve this.', 'wp-seopress' ),
				'impact'     => array(
					'high' => __( 'High impact', 'wp-seopress' ),
				),
				'link'       => array(
					'en'       => $docs['get_started']['installation']['link'],
					'title'    => __( 'Learn more', 'wp-seopress' ),
					'external' => true,
				),
				'deleteable' => false,
				'status'     => true,
			);
		}

		if ( function_exists( 'extension_loaded' ) && ! extension_loaded( 'intl' ) ) {
			++$alerts_high;
			$args[] = array(
				'id'         => 'notice-intl',
				'title'      => __( 'PHP module "intl" is missing on your server.', 'wp-seopress' ),
				'desc'       => __( 'This PHP module, installed by default with PHP, is required by many plugins including SEOPress. Please contact your host as soon as possible to solve this.', 'wp-seopress' ),
				'impact'     => array(
					'high' => __( 'High impact', 'wp-seopress' ),
				),
				'link'       => array(
					'en'       => $docs['get_started']['installation']['link'],
					'title'    => __( 'Learn more', 'wp-seopress' ),
					'external' => true,
				),
				'deleteable' => false,
				'status'     => true,
			);
		}

		$status = false;
		if ( '1' !== seopress_get_service( 'NoticeOption' )->getNoticeNoIndex() ) {
			if ( '1' === seopress_get_service( 'TitleOption' )->getTitleNoIndex() || '1' !== (string) get_option( 'blog_public' ) ) {
				++$alerts_high;
				$status = true;

				$link = admin_url( 'options-reading.php' );
				if ( seopress_get_service( 'TitleOption' )->getTitleNoIndex() === '1' ) {
					$link = admin_url( 'admin.php?page=seopress-titles#tab=tab_seopress_titles_advanced' );
				}

				$args[] = array(
					'id'         => 'notice-noindex',
					'title'      => __( 'Your site is not visible to Search Engines!', 'wp-seopress' ),
					'desc'       => __( 'You have activated the blocking of the indexing of your site. If your site is under development, this is probably normal. Otherwise, check your settings.', 'wp-seopress' ),
					'impact'     => array(
						'high' => __( 'High impact', 'wp-seopress' ),
					),
					'link'       => array(
						'en'       => $link,
						'title'    => __( 'Fix this!', 'wp-seopress' ),
						'external' => false,
					),
					'deleteable' => false,
					'status'     => $status ? $status : false,
				);
			}
		}

		// A whole content type set to noindex hides every entry of it at once,
		// and nothing else surfaces it: one toggle in Titles & metas or one
		// checkbox in the wizard is enough. Only types with published content
		// count, an empty custom post type set to noindex is harmless. Skipped
		// when the whole site is noindexed: "Your site is not visible" above
		// already reports that cause.
		$noindexed_types = array();
		$site_noindexed  = '1' === seopress_get_service( 'TitleOption' )->getTitleNoIndex() || '1' !== (string) get_option( 'blog_public' );
		$single_titles   = seopress_get_service( 'TitleOption' )->searchOptionByKey( 'seopress_titles_single_titles' );
		if ( ! $site_noindexed && is_array( $single_titles ) ) {
			foreach ( seopress_get_service( 'WordPressData' )->getPostTypes() as $post_type_key => $post_type_obj ) {
				if ( ! isset( $single_titles[ $post_type_key ]['noindex'] ) || '1' !== (string) $single_titles[ $post_type_key ]['noindex'] ) {
					continue;
				}
				$counts = wp_count_posts( $post_type_key );
				if ( empty( $counts->publish ) ) {
					continue;
				}
				$noindexed_types[] = isset( $post_type_obj->labels->name ) ? $post_type_obj->labels->name : $post_type_key;
			}
		}

		if ( ! empty( $noindexed_types ) ) {
			$status = false;
			if ( '1' !== seopress_get_service( 'NoticeOption' )->getNoticeNoIndexContentTypes() ) {
				++$alerts_high;
				$status = true;
			}

			$list = '<ul>';
			foreach ( $noindexed_types as $label ) {
				$list .= '<li>' . esc_html( $label ) . '</li>';
			}
			$list .= '</ul>';

			$args[] = array(
				'id'         => 'notice-noindex-content-types',
				'title'      => __( 'Some of your content is hidden from search engines!', 'wp-seopress' ),
				'desc'       => '<p>' . __( 'These content types are set to noindex: none of their entries can appear in search results. Dismiss this alert if this is intended.', 'wp-seopress' ) . '</p>' . $list,
				'impact'     => array(
					'high' => __( 'High impact', 'wp-seopress' ),
				),
				'link'       => array(
					'en'       => admin_url( 'admin.php?page=seopress-titles#tab=tab_seopress_titles_single' ),
					'title'    => __( 'Review these settings', 'wp-seopress' ),
					'external' => false,
				),
				'deleteable' => true,
				'wrap'       => false,
				'status'     => $status,
			);
		}

		if ( '' === get_option( 'blogname' ) ) {
			++$alerts_high;
			$args[] = array(
				'id'         => 'notice-title-empty',
				'title'      => __( 'Your site title is empty!', 'wp-seopress' ),
				'desc'       => __( 'Your Site Title is used by WordPress, your theme and your plugins including SEOPress. It is an essential component in the generation of title tags, but not only. Enter one!', 'wp-seopress' ),
				'impact'     => array(
					'high' => __( 'High impact', 'wp-seopress' ),
				),
				'link'       => array(
					'en'       => admin_url( 'options-general.php' ),
					'title'    => __( 'Fix this!', 'wp-seopress' ),
					'external' => false,
				),
				'deleteable' => false,
				'status'     => true,
			);
		}

		if ( '' === get_option( 'permalink_structure' ) ) {
			++$alerts_high;

			$args[] = array(
				'id'         => 'notice-permalinks',
				'title'      => __( 'Your permalinks are not SEO Friendly! Enable pretty permalinks to fix this.', 'wp-seopress' ),
				'desc'       => __( 'Why is this important? Showing only the summary of each article significantly reduces the theft of your content by third party sites. Not to mention, the increase in your traffic, your advertising revenue, conversions...', 'wp-seopress' ),
				'impact'     => array(
					'high' => __( 'High impact', 'wp-seopress' ),
				),
				'link'       => array(
					'en'       => admin_url( 'options-permalink.php' ),
					'title'    => __( 'Fix this!', 'wp-seopress' ),
					'external' => false,
				),
				'deleteable' => false,
				'status'     => true,
			);
		}

		$status = false;
		if ( '0' === get_option( 'rss_use_excerpt' ) ) {
			if ( '1' !== seopress_get_service( 'NoticeOption' )->getNoticeRSSUseExcerpt() ) {
				++$alerts_medium;
				$status = true;
			}
			$args[] = array(
				'id'         => 'notice-rss-use-excerpt',
				'title'      => __( 'Your RSS feed shows full text!', 'wp-seopress' ),
				'desc'       => __( 'Why is this important? Showing only the summary of each article significantly reduces the theft of your content by third party sites. Not to mention, the increase in your traffic, your advertising revenue, conversions...', 'wp-seopress' ),
				'impact'     => array(
					'medium' => __( 'Medium impact', 'wp-seopress' ),
				),
				'link'       => array(
					'en'       => admin_url( 'options-reading.php' ),
					'title'    => __( 'Fix this!', 'wp-seopress' ),
					'external' => false,
				),
				'deleteable' => true,
				'status'     => $status ? $status : false,
			);
		}

		$status = false;
		if ( '' === seopress_get_service( 'GoogleAnalyticsOption' )->getGA4() && '1' === seopress_get_service( 'GoogleAnalyticsOption' )->getEnableOption() ) {
			if ( '1' !== seopress_get_service( 'NoticeOption' )->getNoticeGAIds() ) {
				++$alerts_medium;
				$status = true;
			}
			$args[] = array(
				'id'         => 'notice-ga-ids',
				'title'      => __( 'You have activated Google Analytics tracking without adding identifiers!', 'wp-seopress' ),
				'desc'       => __( 'Google Analytics will not track your visitors until you finish the configuration.', 'wp-seopress' ),
				'impact'     => array(
					'medium' => __( 'Medium impact', 'wp-seopress' ),
				),
				'link'       => array(
					'en'       => admin_url( 'admin.php?page=seopress-google-analytics' ),
					'title'    => __( 'Fix this!', 'wp-seopress' ),
					'external' => false,
				),
				'deleteable' => true,
				'status'     => $status ? $status : false,
			);
		}

		$status = false;
		if ( '1' === get_option( 'page_comments' ) ) {
			if ( '1' !== seopress_get_service( 'NoticeOption' )->getNoticeDivideComments() ) {
				++$alerts_high;
				$status = true;
			}
			$args[] = array(
				'id'         => 'notice-divide-comments',
				'title'      => __( 'Break comments into pages is ON!', 'wp-seopress' ),
				'desc'       => __( 'Enabling this option will create duplicate content for each article beyond x comments. This can have a disastrous effect by creating a large number of poor quality pages, and slowing the Google bot unnecessarily, so your ranking in search results.', 'wp-seopress' ),
				'impact'     => array(
					'high' => __( 'High impact', 'wp-seopress' ),
				),
				'link'       => array(
					'en'       => admin_url( 'options-discussion.php' ),
					'title'    => __( 'Disable this!', 'wp-seopress' ),
					'external' => false,
				),
				'deleteable' => true,
				'status'     => $status ? $status : false,
			);
		}

		$status = false;
		if ( get_option( 'posts_per_page' ) < '16' ) {
			if ( '1' !== seopress_get_service( 'NoticeOption' )->getNoticePostsNumber() ) {
				++$alerts_medium;
				$status = true;
			}
			$args[] = array(
				'id'         => 'notice-posts-number',
				'title'      => __( 'Display more posts per page on homepage and archives', 'wp-seopress' ),
				'desc'       => __( 'To reduce the number pages search engines have to crawl to find all your articles, it is recommended displaying more posts per page. This should not be a problem for your users. Using mobile, we prefer to scroll down rather than clicking on next page links.', 'wp-seopress' ),
				'impact'     => array(
					'medium' => __( 'Medium impact', 'wp-seopress' ),
				),
				'link'       => array(
					'en'       => admin_url( 'options-reading.php' ),
					'title'    => __( 'Fix this!', 'wp-seopress' ),
					'external' => false,
				),
				'deleteable' => true,
				'status'     => $status ? $status : false,
			);
		}

		$status = false;
		if ( '1' !== seopress_get_service( 'SitemapOption' )->isEnabled() ) {
			if ( '1' !== seopress_get_service( 'NoticeOption' )->getNoticeXMLSitemaps() ) {
				++$alerts_medium;
				$status = true;
			}
			$args[] = array(
				'id'         => 'notice-xml-sitemaps',
				'title'      => __( 'You don\'t have an XML Sitemap!', 'wp-seopress' ),
				'desc'       => __( 'XML Sitemaps are useful to facilitate the crawling of your content by search engine robots. Indirectly, this can benefit your ranking by reducing the crawl bugdet.', 'wp-seopress' ),
				'impact'     => array(
					'medium' => __( 'Medium impact', 'wp-seopress' ),
				),
				'link'       => array(
					'en'       => admin_url( 'admin.php?page=seopress-xml-sitemap' ),
					'title'    => __( 'Fix this!', 'wp-seopress' ),
					'external' => false,
				),
				'deleteable' => true,
				'status'     => $status ? $status : false,
			);
		}

		$status = false;
		if ( '1' !== seopress_get_service( 'NoticeOption' )->getNoticeGoogleBusiness() ) {
			++$alerts_high;
			$status = true;
		}
		$args[] = array(
			'id'         => 'notice-google-business',
			'title'      => __( 'Do you have a Google My Business page? It\'s free!', 'wp-seopress' ),
			'desc'       => __( 'Local Business websites should have a My Business page to improve visibility in search results. Click on the cross on the right to delete this notification if you are not concerned.', 'wp-seopress' ),
			'impact'     => array(
				'high' => __( 'High impact', 'wp-seopress' ),
			),
			'link'       => array(
				'en'       => 'https://www.google.com/business/go/',
				'title'    => __( 'Create your page now!', 'wp-seopress' ),
				'external' => true,
			),
			'deleteable' => true,
			'status'     => $status ? $status : false,
		);

		$status = false;
		if ( null === seopress_get_service( 'AdvancedOption' )->getAdvancedGoogleVerification() || '' === seopress_get_service( 'AdvancedOption' )->getAdvancedGoogleVerification() ) {
			if ( '1' !== seopress_get_service( 'NoticeOption' )->getNoticeSearchConsole() ) {
				++$alerts_high;
				$status = true;
			}
			$args[] = array(
				'id'         => 'notice-search-console',
				'title'      => __( 'Add your site to Google. It\'s free!', 'wp-seopress' ),
				'desc'       => __( 'Is your brand new site online? So reference it as quickly as possible on Google to get your first visitors via Google Search Console. Already the case? Dismiss this alert.', 'wp-seopress' ),
				'impact'     => array(
					'high' => __( 'High impact', 'wp-seopress' ),
				),
				'link'       => array(
					'en'       => 'https://www.google.com/webmasters/tools/home',
					'title'    => __( 'Add your site to Search Console!', 'wp-seopress' ),
					'external' => true,
				),
				'deleteable' => true,
				'status'     => $status ? $status : false,
			);
		}

		$args['impact']['high']   = $alerts_high;
		$args['impact']['medium'] = $alerts_medium;
		$args['impact']['low']    = $alerts_low;
		$args['impact']['info']   = $alerts_info;

		$args = apply_filters( 'seopress_notifications_center_item', $args, $alerts_info, $alerts_low, $alerts_medium, $alerts_high );

		return $args;
	}

	/**
	 * Get severity notification.
	 *
	 * @param string $impact The impact.
	 *
	 * @return array
	 */
	public function getSeverityNotification( $impact = 'all' ) { // phpcs:ignore -- TODO: check if method is outside this class before renaming.
		$all = $this->generateAllNotifications();

		$sum             = 0;
		$severity_levels = array( 'high', 'medium', 'low', 'info' );

		foreach ( $severity_levels as $level ) {
			if ( 'all' === $impact || $impact === $level ) {
				if ( ! empty( $all['impact'][ $level ] ) ) {
					$sum += $all['impact'][ $level ];
				}
			}
		}

		if ( isset( $sum ) && isset( $all ) ) {
			return array(
				'total'    => $sum,
				'severity' => $all['impact'],
			);
		} else {
			return;
		}
	}

	/**
	 * Order notifications by Impact.
	 *
	 * @since 7.0.0
	 *
	 * @param array $notifications The notifications.
	 *
	 * @return array notifications
	 */
	public function orderByImpact( $notifications ) { // phpcs:ignore -- TODO: check if method is outside this class before renaming.
		usort(
			$notifications,
			function ( $a, $b ) {
				$a_impact = isset( $a['impact'] ) ? array_key_first( $a['impact'] ) : ''; // Get the impact value if 'impact' key exists.
				$b_impact = isset( $b['impact'] ) ? array_key_first( $b['impact'] ) : ''; // Get the impact value if 'impact' key exists.

				$a_index = array_search( $a_impact, $this->custom_order, true );
				$b_index = array_search( $b_impact, $this->custom_order, true );

				if ( $a_index === $b_index ) {
					return 0;
				}

				return ( $a_index < $b_index ) ? -1 : 1;
			}
		);

		return $notifications;
	}

	/**
	 * Generate notification (Notifications Center).
	 *
	 * @since 3.8.2
	 *
	 * @param array $args The args.
	 *
	 * @return string HTML notification
	 */
	public function renderNotification( $args ) { // phpcs:ignore -- TODO: check if method is outside this class before renaming.
		if ( empty( $args ) ) {
			return;
		}
		$id         = isset( $args['id'] ) ? $args['id'] : null;
		$title      = isset( $args['title'] ) ? $args['title'] : null;
		$desc       = isset( $args['desc'] ) ? $args['desc'] : null;
		$impact     = isset( $args['impact'] ) ? $args['impact'] : array();
		$link       = isset( $args['link'] ) ? $args['link'] : null;
		$deleteable = isset( $args['deleteable'] ) ? $args['deleteable'] : null;
		$wrap       = isset( $args['wrap'] ) ? $args['wrap'] : null;
		$status     = isset( $args['status'] ) ? $args['status'] : false;

		$class = '';
		if ( ! empty( $impact ) ) {
			$class .= ' impact';
			$class .= ' ' . key( $impact );
		}

		if ( true === $deleteable ) {
			$class .= ' deleteable';
		}

		$html = '<div id="' . esc_attr( $id ) . '-alert" class="seopress-alert seopress-card">';

		if ( ! empty( $impact ) ) {
			$html .= '<span class="seopress-impact seopress-impact-' . array_key_first( $impact ) . '"></span>';
			$html .= '<span class="screen-reader-text">' . esc_html( reset( $impact ) ) . '</span>';
		}

		$html .= '<h3 class="seopress-impact-title">' . wp_kses_post( $title ) . '</h3>';

		if ( false === $wrap ) {
			$html .= wp_kses_post( $desc );
		} else {
			$html .= '<p>' . wp_kses_post( $desc ) . '</p>';
		}

		$href = '';
		if ( isset( $link['en'] ) ) {
			$href = ' href="' . $link['en'] . '"';
		}

		$target = '';
		if ( isset( $link['external'] ) && true === $link['external'] ) {
			$target = ' target="_blank"';
		}

		if ( ! empty( $link ) || true === $deleteable ) {
			$html .= '<p class="seopress-alert-actions">';

			if ( ! empty( $link ) ) {
				$html .= '<a class="components-button is-secondary"' . $href . $target . ' title="' . esc_attr( $link['title'] ) . '">' . esc_html( $link['title'] ) . '</a>';
			}
			if ( true === $deleteable && true === $status ) {
				$dismiss_text = __( 'Dismiss', 'wp-seopress' );
				$html        .= '<button id="' . esc_attr( $id ) . '" name="notice-title-tag" type="button" class="components-button is-tertiary" data-notice="' . esc_attr( $id ) . '" title="' . esc_attr( $dismiss_text ) . '">' . esc_html( $dismiss_text ) . '</button>';
			}

			$html .= '</p>';
		}
		$html .= '</div>';

		return $html;
	}

	/**
	 * Filter tasks.
	 *
	 * @param array $tasks The tasks.
	 *
	 * @return array tasks
	 */
	public function filterTasks( $tasks ) { // phpcs:ignore -- TODO: check if method is outside this class before renaming.
		$run_migration = $this->do_migration ? false : 'done';

		if ( false === $run_migration ) {
			$new_task =
			array(
				'done'  => $run_migration,
				'link'  => admin_url( 'admin.php?page=seopress-import-export#tab=tab_seopress_tool_plugins' ),
				'label' => esc_html__( 'Migrate your SEO metadata and redirects from other plugins', 'wp-seopress' ),
			);

			array_unshift( $tasks, $new_task );
		}

		return $tasks;
	}
}
