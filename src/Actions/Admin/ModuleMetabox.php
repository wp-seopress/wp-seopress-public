<?php // phpcs:ignore

namespace SEOPress\Actions\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use SEOPress\Actions\Api\Metas\AdvancedSettings;
use SEOPress\Core\Hooks\ExecuteHooks;

/**
 * Module metabox
 */
class ModuleMetabox implements ExecuteHooks {

	/**
	 * Whether we are currently handling the Mosaic builder's editor
	 * enqueue hook. Gates reading Mosaic's `context` query arg, which is
	 * only meaningful on that screen.
	 *
	 * @since 10.5.1
	 *
	 * @var bool
	 */
	protected $is_mosaic_editor = false;

	/**
	 * The ModuleMetabox hooks.
	 *
	 * @since 5.0.0
	 *
	 * @return void
	 */
	public function hooks() {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'init', array( $this, 'enqueue' ) );
		add_action( 'add_meta_boxes', array( $this, 'registerClassicOpenerMetabox' ) );
		add_action( 'save_post', array( $this, 'saveClassicEditorMetaFallback' ), 10, 2 );

		// Priority 110 so the beacon survives builders that wipe the
		// script queue mid-flight (Avada Live Builder clears it at 100).
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueueFrontend' ), 110 );

		// Mosaic builder. Its editor prints its own complete document and
		// exits before admin-header.php, so none of the admin_* asset hooks
		// ever fire there and the beacon was simply never enqueued. Mosaic
		// publishes `mosaic_editor_enqueue_scripts` as the equivalent, and
		// fires it after it has emptied the script and style queues, so an
		// asset enqueued here survives.
		add_action( 'mosaic_editor_enqueue_scripts', array( $this, 'enqueueMosaic' ) );
	}

	/**
	 * Register the Classic Editor "SEO" metabox. The body provides the
	 * mount node for the React universal metabox so it renders inline
	 * where Classic users expect it, instead of hunting for the floating
	 * beacon or opening a separate overlay. Skipped on Gutenberg (which
	 * has its own sidebar panel) and when the universal metabox can't be
	 * enqueued (legacy classic metabox still handles that case).
	 *
	 * @since 9.9.0
	 *
	 * @return void
	 */
	public function registerClassicOpenerMetabox() {
		if ( ! seopress_get_service( 'EnqueueModuleMetabox' )->canEnqueue() ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && method_exists( $screen, 'is_block_editor' ) && true === $screen->is_block_editor() ) {
			return;
		}

		$post_types = seopress_get_service( 'WordPressData' )->getPostTypes();
		$post_types = apply_filters( 'seopress_metaboxe_seo', $post_types );

		if ( empty( $post_types ) ) {
			return;
		}

		/**
		 * Filter the Classic Editor "SEO" metabox context.
		 *
		 * @since 9.8.0
		 *
		 * @param string $context Metabox context. Default 'normal'. Accepts 'normal', 'side', 'advanced'.
		 */
		$context = apply_filters( 'seopress_metabox_opener_context', 'normal' );

		/**
		 * Filter the Classic Editor "SEO" metabox priority.
		 *
		 * @since 9.8.0
		 *
		 * @param string $priority Metabox priority. Default 'default'. Accepts 'high', 'core', 'default', 'low'.
		 */
		$priority = apply_filters( 'seopress_metabox_opener_priority', 'default' );

		foreach ( array_keys( $post_types ) as $post_type ) {
			add_meta_box(
				'seopress_metabox_opener',
				__( 'SEO', 'wp-seopress' ),
				array( $this, 'renderClassicOpenerMetabox' ),
				$post_type,
				$context,
				$priority
			);
		}
	}

	/**
	 * Render the Classic Editor metabox body — just the mount node
	 * picked up by the React universal metabox to render inline.
	 *
	 * @since 9.9.0
	 *
	 * @return void
	 */
	public function renderClassicOpenerMetabox() {
		?>
		<div id="seopress-js-module-seo-metabox-embed" class="wp-exclude-emoji"></div>
		<?php
	}

	/**
	 * Persist SEO meta from the Classic Editor post form when the React
	 * metabox cannot reach the REST API. The React tabs render hidden
	 * inputs (associated with `<form id="post">` via the HTML `form`
	 * attribute) that mirror their form state, so a normal post save
	 * still carries the values even if the REST PUTs to `/seopress/v1/...`
	 * are blocked. Skipped during autosave/revision/REST and gated by a
	 * dedicated nonce. The list of meta keys is filterable so the Pro
	 * plugin can register its own.
	 *
	 * @since 9.8.0
	 *
	 * @param int      $post_id The post ID.
	 * @param \WP_Post $post    The post object.
	 *
	 * @return void
	 */
	public function saveClassicEditorMetaFallback( $post_id, $post ) {
		if ( ! isset( $_POST['seopress_metabox_classic_fallback_nonce'] ) ) {
			return;
		}

		$nonce = sanitize_text_field( wp_unslash( $_POST['seopress_metabox_classic_fallback_nonce'] ) );
		if ( ! wp_verify_nonce( $nonce, 'seopress_metabox_classic_fallback' ) ) {
			return;
		}

		if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}

		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$meta_keys_map = $this->getClassicEditorFallbackMetaKeys();

		// Enforce the Advanced > Security role restrictions server-side: the
		// tab bar hides blocked areas, but the Classic Editor post form could
		// still carry their fields in a crafted request. Content Analysis keys
		// are gated by the CA restriction, every other key by the SEO metabox
		// (GLOBAL) restriction. Filterable so Pro can flag its own CA keys.
		$global_blocked = seopress_metabox_role_is_blocked( 'GLOBAL' );
		$ca_blocked     = seopress_metabox_role_is_blocked( 'CONTENT_ANALYSIS' );

		/**
		 * Filter the Classic Editor fallback meta keys that belong to the
		 * Content Analysis area (gated by its own role restriction). Any key
		 * not listed here is treated as part of the SEO metabox (GLOBAL).
		 *
		 * @since 10.1.1
		 *
		 * @param array<int, string> $ca_meta_keys Content Analysis meta keys.
		 */
		$ca_meta_keys = apply_filters(
			'seopress_metabox_classic_fallback_ca_meta_keys',
			array( '_seopress_analysis_target_kw' )
		);

		foreach ( $meta_keys_map as $meta_key => $sanitizer ) {
			if ( ! array_key_exists( $meta_key, $_POST ) ) {
				continue;
			}

			$is_ca_key = in_array( $meta_key, $ca_meta_keys, true );
			if ( $is_ca_key ? $ca_blocked : $global_blocked ) {
				continue;
			}

			$raw   = wp_unslash( $_POST[ $meta_key ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			$value = $this->sanitizeFallbackValue( $raw, $sanitizer );

			$primary_taxonomy = class_exists( '\SEOPress\Helpers\Metas\PrimaryTerm' )
				? \SEOPress\Helpers\Metas\PrimaryTerm::get_taxonomy_from_meta_key( $meta_key )
				: null;

			if ( null !== $primary_taxonomy && '' === $value ) {
				// "None" on a taxonomy with its own key also drops the legacy
				// value it would otherwise inherit.
				\SEOPress\Helpers\Metas\PrimaryTerm::clear( $post_id, $primary_taxonomy );
			} elseif ( null === $value || '' === $value || ( is_array( $value ) && empty( $value ) ) ) {
				delete_post_meta( $post_id, $meta_key );
			} else {
				// The form was unslashed above; preserve literal slashes through metadata storage.
				update_post_meta( $post_id, $meta_key, wp_slash( $value ) );
			}
		}
	}

	/**
	 * Return the meta keys map for the Classic Editor fallback. Each entry
	 * maps a post_meta key to a sanitization spec accepted by
	 * `sanitizeFallbackValue()` — either a callable or one of:
	 * `'text'`, `'textarea'`, `'url'`, `'int'`, or
	 * `array( 'json', $deep_callable )` for JSON-encoded structured fields.
	 * Filterable via `seopress_metabox_classic_fallback_meta_keys` so the
	 * Pro plugin (and integrators) can extend the list.
	 *
	 * @since 9.8.0
	 *
	 * @return array<string, mixed>
	 */
	protected function getClassicEditorFallbackMetaKeys() {
		$keys = array(
			// Title & description tab.
			'_seopress_titles_title'               => 'text',
			'_seopress_titles_desc'                => 'textarea',
			// Advanced tab — robots/canonical/primary category.
			'_seopress_robots_canonical'           => 'url',
			'_seopress_robots_index'               => 'text',
			'_seopress_robots_follow'              => 'text',
			'_seopress_robots_imageindex'          => 'text',
			'_seopress_robots_snippet'             => 'text',
			'_seopress_robots_primary_cat'         => 'text',
			'_seopress_robots_breadcrumbs'         => 'text',
			'_seopress_robots_freeze_modified_date' => 'text',
			'_seopress_robots_custom_modified_date' => 'text',
			'_seopress_robots_ai_training'         => function ( $raw ) {
				return \SEOPress\Helpers\Metas\AiPreferences::sanitize( \SEOPress\Helpers\Metas\AiPreferences::TRAINING, $raw );
			},
			'_seopress_robots_ai_grounding'        => function ( $raw ) {
				return \SEOPress\Helpers\Metas\AiPreferences::sanitize( \SEOPress\Helpers\Metas\AiPreferences::GROUNDING, $raw );
			},
			// Redirections (per-post) tab.
			'_seopress_redirections_value'         => 'url',
			'_seopress_redirections_enabled'       => 'text',
			'_seopress_redirections_enabled_regex' => 'text',
			'_seopress_redirections_logged_status' => 'text',
			'_seopress_redirections_param'         => 'text',
			'_seopress_redirections_type'          => 'int',
			// Content analysis tab — comma-separated string mirroring the
			// REST PUT normalization in
			// SEOPress\Actions\Api\TargetKeywords::processPut().
			'_seopress_analysis_target_kw'         => function ( $raw ) {
				if ( ! is_string( $raw ) ) {
					return '';
				}
				$parts = array_filter(
					array_map( 'trim', explode( ',', $raw ) ),
					static function ( $value ) {
						return '' !== $value;
					}
				);
				return sanitize_text_field( implode( ',', $parts ) );
			},
		);

		// Advanced tab, one primary term per taxonomy. Only the legacy key was
		// listed, so on a taxonomy with no Classic box of its own
		// (`meta_box_cb => false`) a choice made in this tab was lost on
		// update. A term id or nothing, like the REST route: `0` included,
		// which was stored where the route deletes it.
		if ( class_exists( '\SEOPress\Helpers\Metas\PrimaryTerm' ) ) {
			$primary_term = array( '\SEOPress\Helpers\Metas\PrimaryTerm', 'sanitize_term_id' );

			$keys['_seopress_robots_primary_cat'] = $primary_term;
			foreach ( \SEOPress\Helpers\Metas\PrimaryTerm::get_meta_keys() as $primary_key ) {
				$keys[ $primary_key ] = $primary_term;
			}
		}

		// Social tab — per-platform keys, sanitizer derived from the field type.
		if ( class_exists( '\SEOPress\Helpers\Metas\SocialSettings' ) ) {
			$social_fields = array_merge(
				\SEOPress\Helpers\Metas\SocialSettings::getMetaKeysFacebook(),
				\SEOPress\Helpers\Metas\SocialSettings::getMetaKeysTwitter()
			);
			foreach ( $social_fields as $field ) {
				if ( empty( $field['key'] ) ) {
					continue;
				}
				$type = isset( $field['type'] ) ? $field['type'] : 'input';
				switch ( $type ) {
					case 'textarea':
						$keys[ $field['key'] ] = 'textarea';
						break;
					case 'upload':
						$keys[ $field['key'] ] = 'url';
						break;
					default:
						$keys[ $field['key'] ] = 'text';
				}
			}
		}

		/**
		 * Filter the meta keys persisted by the Classic Editor save_post
		 * fallback. Pro / integrators add their own keys here. Each value
		 * is either a string ('text', 'textarea', 'url', 'int'), a callable
		 * applied to the raw $_POST value, or `array( 'json', $deep_cb )`
		 * for JSON-encoded structured fields.
		 *
		 * @since 9.8.0
		 *
		 * @param array<string, mixed> $keys Meta key => sanitizer spec.
		 */
		return apply_filters( 'seopress_metabox_classic_fallback_meta_keys', $keys );
	}

	/**
	 * Apply a sanitizer spec to a raw $_POST value. Returns null when the
	 * value should be skipped (invalid JSON for json-typed entries).
	 *
	 * @since 9.8.0
	 *
	 * @param mixed $raw  Raw value from $_POST (already wp_unslash'd).
	 * @param mixed $spec Sanitizer spec — see getClassicEditorFallbackMetaKeys().
	 *
	 * @return mixed
	 */
	protected function sanitizeFallbackValue( $raw, $spec ) {
		if ( is_string( $spec ) ) {
			switch ( $spec ) {
				case 'textarea':
					return is_scalar( $raw ) ? sanitize_textarea_field( (string) $raw ) : '';
				case 'url':
					return is_scalar( $raw ) ? sanitize_url( (string) $raw ) : '';
				case 'int':
					return is_scalar( $raw ) ? (int) $raw : 0;
				case 'text':
				default:
					return is_scalar( $raw ) ? sanitize_text_field( (string) $raw ) : '';
			}
		}

		// JSON-encoded structured fields: ['json', $deep_callable].
		if ( is_array( $spec ) && isset( $spec[0] ) && 'json' === $spec[0] ) {
			if ( ! is_string( $raw ) || '' === $raw ) {
				return null;
			}
			$decoded = json_decode( $raw, true );
			if ( null === $decoded && JSON_ERROR_NONE !== json_last_error() ) {
				return null;
			}
			$callback = isset( $spec[1] ) && is_callable( $spec[1] ) ? $spec[1] : 'sanitize_text_field';
			return is_array( $decoded ) ? map_deep( $decoded, $callback ) : $decoded;
		}

		if ( is_callable( $spec ) ) {
			return call_user_func( $spec, $raw );
		}

		return is_scalar( $raw ) ? sanitize_text_field( (string) $raw ) : '';
	}

	/**
	 * Tags offered by the picker next to the title and meta description fields.
	 *
	 * The picker must only advertise tags this screen can actually resolve.
	 * Titles, meta descriptions and social tags are rendered by the legacy
	 * str_replace() pass whose arrays are built in
	 * inc/functions/variables/dynamic-variables.php, while this list comes from
	 * the modern src/Tags registry that powers the schemas. Tags living only in
	 * the modern registry were offered here with a friendly label and then
	 * shipped to the page as raw `%%...%%` text; they stay available to the
	 * schemas, which resolve them properly.
	 *
	 * Public so the integration suite can assert on the real list rather than
	 * on a copy of it.
	 *
	 * @since 10.2.0
	 *
	 * @return array
	 */
	public function getPickerTags() { // phpcs:ignore -- mirrors the naming of the surrounding class.
		return seopress_get_service( 'TagsToString' )->getTagsAvailable(
			array(
				'without_classes'     => array(
					'\SEOPress\Tags\PostThumbnailUrlHeight',
					'\SEOPress\Tags\PostThumbnailUrlWidth',
					// Resolved by the schemas only, never by the render path
					// behind these fields. See #1941.
					'\SEOPress\Tags\AuthorUrl',
					'\SEOPress\Tags\WooCommerce\GetRegularPrice',
					'\SEOPress\Tags\WooCommerce\PriceValidDate',
					// %%wc_get_price%% now resolves, as an alias of
					// %%wc_single_price%%, so the templates already saved with
					// it keep working. Aliases are not advertised on their own
					// row here, the same way %%sitename%%, %%excerpt%% and
					// %%date%% are not: two rows yielding the same price would
					// only be a different kind of lie.
					'\SEOPress\Tags\WooCommerce\GetPrice',
				),
				'without_classes_pos' => array( '\SEOPress\Tags\Schema', '\SEOPressPro\Tags\Schema' ),
			)
		);
	}

	/**
	 * The dependencies webpack computed for a built script.
	 *
	 * `@wordpress/dependency-extraction-webpack-plugin` writes the exact list
	 * of `wp-*` handles each bundle imports into an `.asset.php` next to it.
	 * Hand-written lists next to it go stale in one direction only: a new
	 * import is added to the JavaScript and nobody remembers the PHP. WordPress
	 * then has no reason to load the package first, and whether it does is left
	 * to whatever else the page enqueues. On a site with a page builder that
	 * pulls the editor packages in late, our script runs before `wp-plugins`
	 * exists and throws.
	 *
	 * ModuleAdminHeader, CommandPalette and ModuleSettings already read these
	 * files; this screen was the one that did not.
	 *
	 * @since 10.3.0
	 *
	 * @param string $relative_path Path of the .asset.php, relative to the plugin root.
	 * @param array  $fallback      Dependencies to use when the file is missing.
	 *
	 * @return array
	 */
	private function getScriptDependencies( $relative_path, $fallback = array() ) {
		$asset_file = SEOPRESS_PLUGIN_DIR_PATH . $relative_path;

		if ( ! file_exists( $asset_file ) ) {
			return $fallback;
		}

		$asset = require $asset_file;

		return isset( $asset['dependencies'] ) && is_array( $asset['dependencies'] )
			? $asset['dependencies']
			: $fallback;
	}

	/**
	 * Enqueue module.
	 *
	 * @param array $args_localize The arguments localize.
	 *
	 * @since 5.0.0
	 *
	 * @return void
	 */
	protected function enqueueModule( $args_localize = array() ) {
		if ( ! seopress_get_service( 'EnqueueModuleMetabox' )->canEnqueue() ) {
			return;
		}

		// AMP compatibility.
		if ( function_exists( 'amp_is_request' ) && amp_is_request() ) {
			return;
		}

		// Bricks builder compatibility: never inject the metabox into the
		// builder canvas. Only applied outside wp-admin, because
		// bricks_is_builder_call() trusts the HTTP referer: any request
		// arriving from a `?bricks=run` URL is reported as a builder call,
		// including the edit screen reached through the builder's own
		// "back to WordPress" link. That referer survives normal reloads,
		// so the metabox stayed blank until a hard refresh dropped it. An
		// admin screen is never a builder render.
		if ( ! is_admin() && function_exists( 'bricks_is_builder_call' ) && bricks_is_builder_call() === true ) {
			return;
		}

		// Bricks builder compatibility: duplicated tag on homepage.
		if ( isset( $_GET['brickspreview'] ) ) { // phpcs:ignore
			return;
		}

		$is_gutenberg = false;
		if ( function_exists( 'get_current_screen' ) ) {
			$current_screen = get_current_screen();
			if ( $current_screen && method_exists( $current_screen, 'is_block_editor' ) ) {
				$is_gutenberg = true === get_current_screen()->is_block_editor();
			}
		}

		// The build knows what this bundle imports; the hand-written list did
		// not, and left `wp-api-fetch` and `wp-element` undeclared.
		$dependencies = $this->getScriptDependencies(
			'public/metaboxe.asset.php',
			array( 'react', 'react-dom', 'wp-components' )
		);

		// Only on the block editor, and not bundle imports: the metabox
		// registers its own sidebar through them, reading `wp.plugins` and
		// `wp.editor` off the global rather than importing the packages, so
		// that the same bundle keeps loading on the front end and in the
		// Classic Editor where neither script exists. `wp-edit-post` is
		// where PluginSidebar lived before WP 6.6, our minimum being 6.5.
		if ( $is_gutenberg ) {
			foreach ( array( 'wp-edit-post', 'wp-editor', 'wp-plugins' ) as $editor_handle ) {
				if ( ! in_array( $editor_handle, $dependencies, true ) ) {
					$dependencies[] = $editor_handle;
				}
			}
		}

		wp_enqueue_media();
		wp_enqueue_style( 'wp-components' );
		// The content analysis marks its findings with dashicons, which
		// wp-admin always has loaded and the front end does not: the beacon
		// showed its checks and crosses as empty boxes.
		wp_enqueue_style( 'seopress-metabox', SEOPRESS_URL_PUBLIC . '/metaboxe.css', array( 'wp-components', 'dashicons' ), SEOPRESS_VERSION );
		wp_enqueue_script( 'seopress-metabox', SEOPRESS_URL_PUBLIC . '/metaboxe.js', $dependencies, SEOPRESS_VERSION, true );
		// The metabox loads the settings tabs as chunks, each with its own JSON
		// in the language pack: "8 of 17 checks passed" stayed in English.
		// Only those JSON: the whole pack weighs about 150 KB inline in fr_FR.
		\SEOPress\Helpers\ScriptTranslations::set_with_chunks(
			'seopress-metabox',
			array( 'public/metaboxe.js', 'public/admin/settings/' )
		);

		global $post;

		// On the frontend Posts page, the global post is the first one of the
		// blog loop, not the page being edited.
		$posts_page_id    = \SEOPress\Helpers\StaticPages::current_posts_page_id();
		$edited_post_type = get_post_type( $posts_page_id ? $posts_page_id : $post );

		// The checklist reads the SEO metas from the post's REST record, which
		// leaves them out for a role kept out of the SEO metabox: it would
		// report a meta title or description as missing when it is set.
		if ( post_type_supports( $edited_post_type, 'custom-fields' ) && ! AdvancedSettings::role_is_blocked_on( $edited_post_type, 'GLOBAL' ) ) {
			wp_enqueue_script(
				'seopress-pre-publish-checklist',
				SEOPRESS_URL_PUBLIC . '/editor/pre-publish-checklist/index.js',
				$this->getScriptDependencies( 'public/editor/pre-publish-checklist/index.asset.php', array( 'wp-i18n' ) ),
				SEOPRESS_VERSION,
				true
			);
			wp_set_script_translations( 'seopress-pre-publish-checklist', 'wp-seopress', WP_LANG_DIR . '/plugins' );
		}
		// The score dot on the sidebar icon describes the post being edited,
		// so it needs a real post. is_block_editor() is also true on screens
		// that have none (the site editor, for one), where the global $post
		// stays null and dereferencing it only raised notices.
		$score_color = '';

		// The score dot and the cached analysis carry the verdict of the
		// content analysis, which GET /posts/{id}/content-analysis refuses to
		// a role blocked from it under Advanced > Security.
		$content_analysis_blocked = seopress_metabox_role_is_blocked( 'CONTENT_ANALYSIS' );

		if ( $is_gutenberg && $post instanceof \WP_Post ) {
			// Check if metabox is disabled for this post type.
			if ( '1' === seopress_get_service( 'TitleOption' )->getSingleCptEnable( $post->post_type ) ) {
				return;
			}

			if ( ! $content_analysis_blocked ) {
				$score       = seopress_get_service( 'ContentAnalysisDatabase' )->getData( $post->ID, array( 'score' ) );
				$score_color = self::getToolbarScoreColor( $score, $post->ID );
			}

			// The toolbar button this sidebar replaced could show the score as
			// text next to its icon. The sidebar's button is core's, icon only,
			// so there is no text left to show or hide.
			apply_filters_deprecated(
				'seopress_toolbar_button_show_text',
				array( false ),
				'10.5.0',
				'',
				__( 'The SEO editor is a sidebar of the block editor now, whose toolbar button shows no text.', 'wp-seopress' )
			);
		}
		$value = wp_create_nonce( 'seopress_rest' );

		$tags = $this->getPickerTags();

		$get_locale = get_locale();
		if ( ! empty( $get_locale ) ) {
			$locale       = function_exists( 'locale_get_primary_language' ) ? locale_get_primary_language( get_locale() ) : get_locale();
			$country_code = function_exists( 'locale_get_region' ) ? locale_get_region( get_locale() ) : get_locale();
		} else {
			$locale       = 'en';
			$country_code = 'US';
		}

		$settings_advanced = seopress_get_service( 'AdvancedOption' );
		$user              = wp_get_current_user();
		$roles             = (array) $user->roles;

		// Get post ID - check multiple sources.
		$post_id   = null;
		$post_type = null;

		// In frontend singular context.
		if ( is_singular() ) {
			$post_id = get_the_ID();
		} elseif ( $posts_page_id ) {
			// Frontend Posts page: the global post is the first one of the
			// blog loop, the page being edited is the queried object.
			$post_id = $posts_page_id;
		} else {
			// In admin, resolve the edited post from the request first.
			// Page builders such as Elementor Pro Theme Builder can replace
			// the global $post with one of their own templates
			// (elementor_library) while a WooCommerce product / post edit
			// screen is rendered. Relying on the global $post here would
			// leak that template into the SEO preview (wrong title, meta
			// description and ?elementor_library=... URL).
			$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

			if ( $screen && 'post' === $screen->base ) {
				if ( isset( $_GET['post'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
					$post_id = absint( wp_unslash( $_GET['post'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				} elseif ( isset( $_POST['post_ID'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
					$post_id = absint( wp_unslash( $_POST['post_ID'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
				}

				// Only trust the request value if it points to a real post.
				if ( $post_id && ! get_post( $post_id ) ) {
					$post_id = null;
				}
			}

			// Mosaic builder. Its editor screen is not a post screen, so the
			// branch above never matches; the post being edited is named by
			// the `context` query arg instead.
			if ( ! $post_id ) {
				$post_id = $this->getMosaicContextPostId();
			}

			// Fall back to the global $post when the request did not give us
			// a usable ID (new posts, other admin screens, etc.).
			if ( ! $post_id && isset( $post ) && $post instanceof \WP_Post ) {
				$post_id = $post->ID;
			}
		}

		if ( $post_id ) {
			$post_type = get_post_type( $post_id );
		}

		// Compatibility with WooCommerce beta product page.
		if ( isset( $_GET['path'] ) && strpos( $_GET['path'], 'product' ) && isset( $_GET['page'] ) && 'wc-admin' === $_GET['page'] ) { // phpcs:ignore
			$data_path = explode( '/', $_GET['path'] ); // phpcs:ignore
			$post_id   = $data_path[ count( $data_path ) - 1 ];
		}

		$args = array_merge(
			array(
				'SEOPRESS_URL_PUBLIC'       => SEOPRESS_URL_PUBLIC,
				'SEOPRESS_URL_ASSETS'       => SEOPRESS_URL_ASSETS,
				'SEOPRESS_VERSION'          => SEOPRESS_VERSION,
				'SEOPRESS_PRO_VERSION'      => defined( 'SEOPRESS_PRO_VERSION' ) ? SEOPRESS_PRO_VERSION : '0',
				'SEOPRESS_PRO_IS_ACTIVATED' => is_plugin_active( 'wp-seopress-pro/seopress-pro.php' ) ? true : false,
				'SITENAME'                  => get_bloginfo( 'name' ),
				'SITEURL'                   => site_url(),
				'ADMIN_URL_TITLES'          => admin_url( 'admin.php?page=seopress-titles#tab=tab_seopress_titles_single' ),
				'ADMIN_URL_ARCHIVES_TITLES' => admin_url( 'admin.php?page=seopress-titles#tab=tab_seopress_titles_archives' ),
				// Where the role restrictions that can empty this metabox live.
				// Only sent to users who can actually act on it, which is also
				// what the empty state branches on: they get the setting named
				// plus the button, everyone else gets the explanation without
				// a menu path they could not follow anyway, and which a
				// white-labelled install may have renamed or removed.
				'ADMIN_URL_SECURITY'        => current_user_can( seopress_capability( 'manage_options', 'security' ) )
					? admin_url( 'admin.php?page=seopress-advanced#tab=tab_seopress_advanced_security' )
					: '',
				// Where the Google API key the URL inspection needs is set.
				// Sent only to a user who can open that screen, so the empty
				// state offers the link to whoever can act on it and states
				// the reason to everyone else.
				'ADMIN_URL_INSTANT_INDEXING' => current_user_can( seopress_capability( 'manage_options', 'instant-indexing' ) )
					? admin_url( 'admin.php?page=seopress-instant-indexing#tab=tab_seopress_instant_indexing_settings' )
					: '',
				'TAGS'                      => array_values( $tags ),
				'REST_URL'                  => rest_url(),
				'NONCE'                     => wp_create_nonce( 'wp_rest' ),
				// admin-ajax transport for the metabox's own REST calls. Some
				// hosts run a WAF that challenges the /wp-json path by rule
				// (o2switch Tiger Protect, Sucuri...) while leaving
				// admin-ajax.php alone, because blocking it would break core
				// WordPress admin. The classic metabox fetched over admin-ajax
				// before 9.8 and worked everywhere; the React fetcher routes
				// SEOPress REST calls through MetaboxRestProxy to keep that
				// reliability without any per-host configuration.
				'ADMIN_AJAX_URL'            => admin_url( 'admin-ajax.php' ),
				'AJAX_PROXY_NONCE'          => wp_create_nonce( 'seopress_metabox_proxy' ),
				// Nonce verified by saveClassicEditorMetaFallback() — lets the
				// Classic Editor post form rescue title/description writes when
				// the REST API is blocked (security plugin, hardening filter,
				// etc.) so the user does not silently lose their input.
				'CLASSIC_FALLBACK_NONCE'    => wp_create_nonce( 'seopress_metabox_classic_fallback' ),
				'POST_ID'                   => $post_id,
				'POST_TYPE'                 => $post_type,
				'POST_URL'                  => $post_id ? get_permalink( $post_id ) : null,
				// Source the metabox fetches client-side to analyze. A published
				// post is read logged-out from its permalink (POST_URL) for the
				// true crawler view; a draft is read from the preview URL with
				// the editor's session. POST_STATUS lets the client pick.
				'POST_PREVIEW_URL'          => $post_id ? seopress_get_service( 'RequestPreview' )->getLinkRequest( $post_id ) : null,
				'POST_STATUS'               => $post_id ? get_post_status( $post_id ) : null,
				'IS_GUTENBERG'              => apply_filters( 'seopress_module_metabox_is_gutenberg', $is_gutenberg ),
				// Distinguishes the admin screens (where the Classic Editor
				// "Open SEO editor" metabox button takes over the beacon's
				// role) from frontend contexts where the beacon is still the
				// only entry point into the overlay.
				'IS_ADMIN'                  => is_admin(),
				// Whether the floating beacon is this screen's way into the
				// SEO editor. Gutenberg has its toolbar button and Classic
				// Editor its metabox button, so a beacon there would be a
				// second, redundant entry point. A builder that prints its
				// own admin screen (Mosaic) has neither, and the beacon is
				// the only way in.
				'SHOW_BEACON'               => ! is_admin() || $this->is_mosaic_editor,
				// POST_ID is the post named in the URL when the page loaded.
				// Mosaic can refuse that content and draw sample content
				// instead, and its "Load content" menu swaps the content
				// without a reload. The client compares what Mosaic draws
				// with POST_ID and keeps the editor closed when they differ.
				'MOSAIC_EDITOR'             => $this->is_mosaic_editor,
				'SELECTOR_GUTENBERG'        => apply_filters( 'seopress_module_metabox_selector_gutenberg', '.edit-post-header .edit-post-header-toolbar__left' ),
				'TOGGLE_MOBILE_PREVIEW'     => apply_filters( 'seopress_toggle_mobile_preview', 1 ),
				'GOOGLE_SUGGEST'            => array(
					'ACTIVE'       => apply_filters( 'seopress_ui_metabox_google_suggest', false ),
					'LOCALE'       => $locale,
					'COUNTRY_CODE' => $country_code,
				),
				'USER_ROLES'                => array_values( $roles ),
				'ROLES_BLOCKED'             => array(
					'GLOBAL'           => $settings_advanced->getSecurityMetaboxRole(),
					'CONTENT_ANALYSIS' => $settings_advanced->getSecurityMetaboxRoleContentAnalysis(),
				),
				// The server's own decision, which the tabs follow. Recomputed
				// client-side from USER_ROLES, it hid the tabs from an
				// administrator who also held a blocked role (added by a
				// forum or ads plugin), although the REST endpoints let them
				// through. Nested so the booleans are not cast to strings.
				'ROLES_BLOCKED_FOR_USER'    => array(
					'GLOBAL'           => seopress_metabox_role_is_blocked( 'GLOBAL' ),
					'CONTENT_ANALYSIS' => seopress_metabox_role_is_blocked( 'CONTENT_ANALYSIS' ),
				),
				// The Advanced > Security restrictions alone, without the
				// site-wide "Disable the content analysis" setting. With the
				// analysis off, the Content Analysis tab keeps its other views
				// (Inspect URL, Internal Linking, Indexing history) for a user
				// these restrictions do not block.
				'ROLES_RESTRICTED_FOR_USER' => array(
					'GLOBAL'           => seopress_metabox_role_restriction_applies( 'GLOBAL' ),
					'CONTENT_ANALYSIS' => seopress_metabox_role_restriction_applies( 'CONTENT_ANALYSIS' ),
				),
				'OPTIONS'                   => array(
					/**
					 * Filter whether the AI generation buttons are exposed in the
					 * metabox for the current user on this post.
					 *
					 * PRO uses this to gate the buttons by user role (Advanced >
					 * Security). Third parties can hook it for finer-grained
					 * control (per post type, per field, per capability).
					 *
					 * @since 10.1.0
					 *
					 * @param bool     $enabled Whether AI buttons are enabled.
					 * @param int|null $post_id The current post ID, if any.
					 */
					'AI'               => apply_filters(
						'seopress_metabox_options_ai',
						seopress_get_service( 'ToggleOption' )->getToggleAi() === '1' ? true : false,
						$post_id
					),
					// False when the content analysis is turned off for the
					// whole site: the metabox then skips the rendered-page
					// download the analysis and the snippet preview share.
					// The Content Analysis tab itself follows
					// ROLES_BLOCKED_FOR_USER, which is true in that case.
					'CONTENT_ANALYSIS' => seopress_content_analysis_is_enabled(),
				),
				// Per-user capability flags. Nested so wp_localize_script
				// does not cast their booleans to strings (it only stringifies
				// top-level scalars), which would defeat strict equality in
				// the React side.
				'CAPABILITIES'              => array(
					'IGNORE_ISSUES' => function_exists( 'seopress_capability' )
						? current_user_can( seopress_capability( 'manage_options', 'bot' ) )
						: current_user_can( 'manage_options' ),
				),
				// Colour of the dot drawn on the editor sidebar's icon: green
				// when the analysis has no issue left, amber when it has, grey
				// when the post has never been analysed. Empty off the block
				// editor, where no icon carries it, and for a role blocked
				// from the content analysis.
				'SCORE_COLOR'               => $score_color,
				// What the sidebar's AI Assistant tab says while nothing fills
				// it: PRO draws the assistant there when it is on for this user.
				'AI_ASSISTANT'              => self::getAiAssistantState(),
				'TABS'                      => array(
					'SCHEMAS' => apply_filters( 'seopress_active_schemas_manual_universal_metabox', false ),
				),
				'SUB_TABS'                  => array(
					'GOOGLE_NEWS'      => apply_filters( 'seopress_active_google_news', false ),
					'VIDEO_SITEMAP'    => apply_filters( 'seopress_active_video_sitemap', false ),
					'INSPECT_URL'      => apply_filters( 'seopress_active_inspect_url', false ),
					'INTERNAL_LINKING' => apply_filters( 'seopress_active_internal_linking', false ),
					// Read-only list of the Instant Indexing submissions of this post.
					'INDEXING_HISTORY' => '1' === seopress_get_toggle_option( 'instant-indexing' ),
					'SCHEMA_MANUAL'    => apply_filters( 'seopress_active_schemas', false ),
					'SCHEMA_AUTOMATIC' => apply_filters( 'seopress_active_schemas_automatic_universal_metabox', false ),
				),
				'FAVICON'                   => get_site_icon_url( 32 ),
				'BEACON_SVG'                => apply_filters( 'seopress_beacon_svg', SEOPRESS_URL_ASSETS . '/img/beacon.svg' ),
				// The AI Assistant button of the old toolbar drew this icon.
				// Nothing in the metabox reads it any more; it is still sent
				// for whatever read it off SEOPRESS_DATA.
				'AI_SVG'                    => apply_filters_deprecated( 'seopress_ai_svg', array( SEOPRESS_URL_ASSETS . '/img/ai.svg' ), '10.5.0' ),
				'CACHED_CONTENT_ANALYSIS'   => $post_id && ! $content_analysis_blocked ? $this->getCachedContentAnalysis( $post_id ) : null,
				// Server-side snapshot of the Titles & Metas form so the
				// React overlay can render without a round trip to the
				// /title-description-metas REST endpoint. SWRConfig wires
				// this into the SWR cache as fallback data.
				'INITIAL_DATA'              => $post_id ? array(
					'titleDescription'          => array(
						'title'       => html_entity_decode( (string) get_post_meta( $post_id, '_seopress_titles_title', true ), ENT_QUOTES | ENT_XML1, 'UTF-8' ),
						'description' => html_entity_decode( (string) get_post_meta( $post_id, '_seopress_titles_desc', true ), ENT_QUOTES | ENT_XML1, 'UTF-8' ),
					),
					// Lets the tab navigation flag the Redirection tab when a
					// redirect is already enabled, so the user knows without
					// opening it (a hidden redirect skews the content analysis).
					'redirectionEnabled'        => 'yes' === get_post_meta( $post_id, '_seopress_redirections_enabled', true ), // phpcs:ignore
					// The Titles & Metas templates the front end applies to
					// this post. With the content analysis turned off, the
					// rendered page is not downloaded, so the snippet preview
					// resolves these when the post has no title or description
					// of its own.
					'titleDescriptionTemplates' => $this->getPreviewTemplates( $post_id ),
				) : null,
			),
			$args_localize
		);

		wp_localize_script( 'seopress-metabox', 'SEOPRESS_DATA', $args );
		wp_localize_script( 'seopress-metabox', 'SEOPRESS_I18N', seopress_get_service( 'I18nUniversalMetabox' )->getTranslations() );
	}

	/**
	 * Enqueue frontend.
	 *
	 * @since 5.0.0
	 *
	 * @return void
	 */
	public function enqueueFrontend() {
		// Checked here rather than in hooks(): on plugins_loaded the check
		// resolved the current user on every request, visitors included.
		if ( ! current_user_can( seopress_capability( 'edit_posts' ) ) ) { // phpcs:ignore
			return;
		}

		$posts_page_id = \SEOPress\Helpers\StaticPages::current_posts_page_id();
		$this->enqueueModule( array( 'POST_ID' => $posts_page_id ? $posts_page_id : get_the_ID() ) );
	}

	/**
	 * Enqueue.
	 *
	 * @since 5.0.0
	 *
	 * @param string $page The page.
	 *
	 * @return void
	 */
	public function enqueue( $page ) {
		if ( ! in_array( $page, array( 'post.php', 'post-new.php', 'woocommerce_page_wc-admin' ), true ) ) {
			return;
		}
		$this->enqueueModule();
	}

	/**
	 * Enqueue elementor.
	 *
	 * @since 5.0.0
	 *
	 * @return void
	 */
	public function enqueueElementor() {
		$this->enqueueModule();
	}

	/**
	 * Enqueue the universal metabox on the Mosaic builder editor screen.
	 *
	 * Mosaic renders its editor as a standalone document (its own <head>,
	 * its own footer, then exit) instead of going through
	 * admin-header.php, so `admin_enqueue_scripts` and the admin_*
	 * printing hooks never fire and `enqueue()` is never called there. It
	 * publishes `mosaic_editor_enqueue_scripts` for exactly this, and
	 * wires `print_head_scripts` / `_wp_footer_scripts` onto its own
	 * printing hooks, so a normally enqueued script is printed as usual.
	 *
	 * Only enqueued when the screen is editing one specific post. Mosaic
	 * edits a template, and the post is the content loaded into it: for a
	 * template with no post behind it (an archive, the 404 template, or
	 * the template list) there is nothing to write SEO metadata to, and
	 * the beacon would offer an editor pointing at the wrong thing.
	 *
	 * Nor for a post type whose SEO metabox is turned off under Titles &
	 * Metas: the block editor and Classic Editor give that post type no
	 * SEO editor either.
	 *
	 * @since 10.5.1
	 *
	 * @return void
	 */
	public function enqueueMosaic() {
		$this->is_mosaic_editor = true;

		$post_id = $this->getMosaicContextPostId();

		if ( ! $post_id || '1' === seopress_get_service( 'TitleOption' )->getSingleCptEnable( get_post_type( $post_id ) ) ) {
			$this->is_mosaic_editor = false;

			return;
		}

		$this->enqueueModule();
	}

	/**
	 * Resolve the post the Mosaic builder editor is loaded with.
	 *
	 * Mosaic names it in a `context` query arg holding one of its resource
	 * queries: `post/123`, `term/5` or `author/7`. Only a post carries the
	 * per-post SEO metadata the universal metabox edits, so the other two
	 * resolve to nothing.
	 *
	 * Read only while handling Mosaic's own editor hook, never from the
	 * query arg alone: `context` is a common enough parameter name that
	 * trusting it anywhere would let an unrelated screen mount the beacon
	 * on a post it is not editing.
	 *
	 * @since 10.5.1
	 *
	 * @return int Post ID, or 0 when the screen is not editing one post.
	 */
	protected function getMosaicContextPostId() { // phpcs:ignore -- camelCase is the convention for this class.
		if ( empty( $this->is_mosaic_editor ) ) {
			return 0;
		}

		// Mosaic fires the same hook for its component editor, which takes
		// the same `context` arg. A component is a reusable fragment and,
		// in Mosaic's own words, claims no content of its own: the post is
		// only there to draw it with. Only the template editor is reached
		// by the "Edit in Mosaic" row action on a page.
		if ( ! isset( $_GET['page'] ) || 'mosaic_templates' !== $_GET['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return 0;
		}

		if ( ! isset( $_GET['context'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return 0;
		}

		$context = sanitize_text_field( wp_unslash( $_GET['context'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		// Same split as Mosaic's own ResourceQuery::create(): the type,
		// then everything after the first slash as the identifier.
		$parts = explode( '/', $context, 2 );

		if ( 2 !== count( $parts ) || 'post' !== $parts[0] ) {
			return 0;
		}

		// A post's identifier is its ID and nothing else. absint() would
		// read `-5` as 5 and `12/x` as 12, both of which name a post this
		// screen is not editing.
		if ( ! ctype_digit( $parts[1] ) ) {
			return 0;
		}

		$post_id = (int) $parts[1];

		// Mosaic lets a template be opened with any resource it renders,
		// and that is a read. Writing SEO metadata is not, so the beacon
		// only appears for someone who may edit this particular post. This
		// also covers an ID that no longer names a post: `edit_post` on one
		// maps to `do_not_allow`.
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
			return 0;
		}

		return $post_id;
	}

	/**
	 * Get cached content analysis data formatted for frontend.
	 *
	 * @since 9.5.0
	 *
	 * @param int $post_id The post ID.
	 *
	 * @return array|null Cached content analysis data or null if not available.
	 */
	protected function getCachedContentAnalysis( $post_id ) {
		if ( ! $post_id ) {
			return null;
		}

		$cached = seopress_get_service( 'ContentAnalysisDatabase' )->getData( $post_id );

		if ( empty( $cached ) ) {
			return null;
		}

		// Format the data in the structure expected by the frontend.
		// The database stores flat values, but the frontend expects { value: ... } format.
		$data = array();

		// Map database columns to API response format.
		$mappings = array(
			'title'               => 'title',
			'description'         => 'description',
			'og_title'            => 'og:title',
			'og_description'      => 'og:description',
			'og_image'            => 'og:image',
			'og_url'              => 'og:url',
			'og_site_name'        => 'og:site_name',
			'twitter_title'       => 'twitter:title',
			'twitter_description' => 'twitter:description',
			'twitter_image'       => 'twitter:image',
			'twitter_image_src'   => 'twitter:image:src',
			'canonical'           => 'canonical',
			'meta_robots'         => 'meta_robots',
			'meta_google'         => 'meta_google',
		);

		foreach ( $mappings as $db_key => $api_key ) {
			if ( isset( $cached[ $db_key ] ) ) {
				$data[ $api_key ] = array( 'value' => $cached[ $db_key ] );
			}
		}

		// Handle array fields (h1, h2, h3, images, links).
		$array_mappings = array(
			'h1'              => 'h1',
			'h2'              => 'h2',
			'h3'              => 'h3',
			'images'          => 'images',
			'links_no_follow' => 'links_no_follow',
			'outbound_links'  => 'outbound_links',
			'internal_links'  => 'internal_links',
			'json_schemas'    => 'schemas',
		);

		foreach ( $array_mappings as $db_key => $api_key ) {
			if ( isset( $cached[ $db_key ] ) ) {
				$value = $cached[ $db_key ];
				// If stored as JSON string, decode it.
				if ( is_string( $value ) && ! empty( $value ) ) {
					$decoded = json_decode( $value, true );
					if ( json_last_error() === JSON_ERROR_NONE ) {
						$value = $decoded;
					}
				}
				$data[ $api_key ] = array( 'value' => is_array( $value ) ? $value : array() );
			}
		}

		// Add score if available.
		if ( isset( $cached['score'] ) ) {
			$score = $cached['score'];
			if ( is_string( $score ) && ! empty( $score ) ) {
				$decoded = json_decode( $score, true );
				if ( json_last_error() === JSON_ERROR_NONE ) {
					$score = $decoded;
				}
			}
			$data['score'] = $score;
		}

		// Add permalink/link_preview if available.
		if ( isset( $cached['permalink'] ) ) {
			$data['link_preview'] = $cached['permalink'];
		}

		// Run the same filter the REST endpoint applies so Pro can attach
		// the seopress_seo_issues map (used by the editor ignore controls).
		// Keeps the cached snapshot and a live refresh in lockstep.
		$data = apply_filters( 'seopress_content_analysis_response', $data, $post_id );

		return ! empty( $data ) ? $data : null;
	}

	/**
	 * What the AI Assistant tab of the block editor sidebar is waiting for.
	 *
	 * PRO fills that tab with its assistant. While nothing does, the tab says
	 * why, and that depends on what is missing.
	 *
	 * @since 10.5.0
	 *
	 * @return string `pro` when PRO is not active; `off` when the assistant is
	 *                turned off, has no API key or is not open to this user's
	 *                role; `elsewhere` when it is on, which a PRO older than the
	 *                sidebar draws in a panel of its own.
	 */
	public static function getAiAssistantState() { // phpcs:ignore -- camelCase is the convention for this class.
		if ( ! function_exists( 'is_plugin_active' ) || ! is_plugin_active( 'wp-seopress-pro/seopress-pro.php' ) ) {
			return 'pro';
		}

		if ( ! function_exists( 'seopress_ai_assistant_is_enabled' ) || ! seopress_ai_assistant_is_enabled() ) {
			return 'off';
		}

		if ( function_exists( 'seopress_ai_generation_check' ) && ! seopress_ai_generation_check( null, 'edit_posts', 'chat' ) ) {
			return 'off';
		}

		return 'elsewhere';
	}

	/**
	 * The Titles & Metas templates the front end applies to a post with no
	 * title or description of its own.
	 *
	 * The templates of its post type, except on the static front page, which
	 * the front end titles with the Home templates when they are not blank
	 * (options-titles-metas.php, "STATIC HOMEPAGE"). Title and description
	 * are decided separately, as they are there.
	 *
	 * @since 10.5.2
	 *
	 * @param int $post_id Post edited.
	 *
	 * @return array{title:string,description:string}
	 */
	protected function getPreviewTemplates( $post_id ) { // phpcs:ignore -- camelCase is the convention for this class.
		$titles    = seopress_get_service( 'TitleOption' );
		$templates = array(
			'title'       => (string) $titles->getSingleCptTitle( $post_id ),
			'description' => (string) $titles->getSingleCptDesc( $post_id ),
		);

		if ( ! \SEOPress\Helpers\StaticPages::matches( $post_id ) ) {
			return $templates;
		}

		$home = array(
			'title'       => (string) $titles->getHomeSiteTitle(),
			'description' => (string) $titles->getHomeDescriptionTitle(),
		);

		foreach ( $home as $key => $template ) {
			if ( '' !== trim( $template ) ) {
				$templates[ $key ] = $template;
			}
		}

		return $templates;
	}

	/**
	 * The colour of the SEOPress button in the block editor toolbar.
	 *
	 * Read from the same counts as the posts list column, ignored checks left
	 * out, so a post showing 16/16 in green in the column is not "Has SEO
	 * issues" in the toolbar. A score stored by 10.3.x or earlier has no
	 * per-check detail and falls back to its impacts.
	 *
	 * @since 10.4.0
	 *
	 * @param mixed $score   The stored data, as ContentAnalysisDatabase::getData( $id, array( 'score' ) ) returns it.
	 * @param int   $post_id The post.
	 *
	 * @return string Hex colour: gray when never analysed, green when good, orange otherwise.
	 */
	public static function getToolbarScoreColor( $score, $post_id ) { // phpcs:ignore -- camelCase is the convention for this class.
		if ( empty( $score ) || ! is_array( $score ) ) {
			return '#94a3b8';
		}

		$score_flat = array();
		foreach ( $score as $item ) {
			if ( is_array( $item ) ) {
				$score_flat = array_merge( $score_flat, $item );
			}
		}

		$summary = \SEOPress\Helpers\ContentAnalysis::getScoreSummary( $score_flat, \SEOPress\Helpers\ContentAnalysis::getIgnoredChecks( $post_id ) );

		return \SEOPress\Helpers\ContentAnalysis::isGoodVerdict( $score_flat, $summary ) ? '#16a34a' : '#f59e0b';
	}
}
