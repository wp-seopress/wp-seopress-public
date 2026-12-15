<?php // phpcs:ignore

namespace SEOPress\Services\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * ImportSettings
 */
class ImportSettings {

	/**
	 * Options that contain settings fields needing sanitization.
	 *
	 * @var array
	 */
	private $sanitizable_options = array(
		'seopress_titles_option_name',
		'seopress_social_option_name',
		'seopress_google_analytics_option_name',
		'seopress_advanced_option_name',
		'seopress_xml_sitemap_option_name',
		'seopress_instant_indexing_option_name',
	);

	/**
	 * Settings area that owns each imported option, as passed to
	 * seopress_capability(). Options missing from this map (license, feature
	 * toggles, activation flag, network settings) are administrator-only.
	 *
	 * @var array
	 */
	private $option_areas = array(
		'seopress_titles_option_name'                => 'titles_metas',
		'seopress_social_option_name'                => 'social_networks',
		'seopress_google_analytics_option_name'      => 'analytics',
		'seopress_google_analytics_lock_option_name' => 'analytics',
		'seopress_advanced_option_name'              => 'advanced',
		'seopress_xml_sitemap_option_name'           => 'xml_html_sitemap',
		'seopress_instant_indexing_option_name'      => 'instant_indexing',
		'seopress_pro_option_name'                   => 'pro',
		'seopress_bot_option_name'                   => 'bot',
		'seopress_tools_option_name'                 => 'tools',
	);

	/**
	 * Names of the options written by the last call to handle().
	 *
	 * @var array
	 */
	private $imported = array();

	/**
	 * The handle function.
	 *
	 * @param array $data The data.
	 *
	 * @return array Names of the options present in $data that the current user
	 *               may not write and that were left untouched.
	 */
	public function handle( $data = array() ) {
		$skipped        = array();
		$this->imported = array();

		// Simple scalar/non-settings options (no sanitization needed).
		$simple_options = array(
			'seopress_activated',
			'seopress_pro_option_name',
			'seopress_pro_mu_option_name',
			'seopress_pro_license_key',
			'seopress_pro_license_status',
			'seopress_bot_option_name',
			'seopress_toggle',
			'seopress_google_analytics_lock_option_name',
			'seopress_tools_option_name',
		);

		foreach ( $simple_options as $option_name ) {
			if ( isset( $data[ $option_name ] ) && false !== $data[ $option_name ] ) {
				if ( ! $this->can_import( $option_name ) ) {
					$skipped[] = $option_name;
					continue;
				}
				$value = $data[ $option_name ];
				if ( in_array( $option_name, array( 'seopress_pro_option_name', 'seopress_pro_mu_option_name' ), true ) && is_array( $value ) && ! $this->can_write_raw_html() ) {
					$value = $this->sanitize_pro_option( $value );
				}
				update_option( $option_name, $this->keep_stored_secrets( $option_name, $value ), false );
				$this->imported[] = $option_name;
			}
		}

		// Settings options that need field-level sanitization.
		foreach ( $this->sanitizable_options as $option_name ) {
			if ( isset( $data[ $option_name ] ) && false !== $data[ $option_name ] && is_array( $data[ $option_name ] ) ) {
				if ( ! $this->can_import( $option_name ) ) {
					$skipped[] = $option_name;
					continue;
				}
				$sanitized = seopress_sanitize_options_fields( $data[ $option_name ], $option_name );
				update_option( $option_name, $this->keep_stored_secrets( $option_name, $sanitized ), false );
				$this->imported[] = $option_name;
			}
		}

		return $skipped;
	}

	/**
	 * Names of the options written by the last call to handle().
	 *
	 * @return array
	 */
	public function get_imported() {
		return $this->imported;
	}

	/**
	 * Whether the import runs with full rights: an administrator, or WP-CLI.
	 *
	 * @return bool
	 */
	protected function is_administrator() {
		// WP-CLI (`wp seopress settings import` in PRO) runs as the server
		// operator, usually with no current user.
		return ( defined( 'WP_CLI' ) && WP_CLI ) || current_user_can( 'manage_options' );
	}

	/**
	 * Whether the importer may store raw HTML in the PRO options.
	 *
	 * Some PRO labels are printed as HTML in the admin bar and menu of every
	 * administrator. PRO's own settings save limits them for users without
	 * unfiltered_html (delegates, sub-site administrators on multisite,
	 * DISALLOW_UNFILTERED_HTML): an import must not be a way around that.
	 *
	 * @return bool
	 */
	protected function can_write_raw_html() {
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return true;
		}

		return $this->is_administrator() && current_user_can( 'unfiltered_html' );
	}

	/**
	 * Whether an option holds network settings, read by every site of a network.
	 *
	 * @param string $option_name Option name.
	 *
	 * @return bool
	 */
	protected function is_network_option( $option_name ) {
		return 'seopress_pro_mu_option_name' === $option_name && is_multisite();
	}

	/**
	 * Keep the stored credentials of an option a delegate imports.
	 *
	 * A delegate's export never contains the API keys and secrets (the
	 * `api_keys` category of ExportSettings). Writing their file back as is
	 * would erase those credentials, and a delegate must not set them either:
	 * whatever the file holds, the stored values are kept.
	 *
	 * @param string $option_name Option name.
	 * @param mixed  $value       Value about to be written.
	 *
	 * @return mixed
	 */
	protected function keep_stored_secrets( $option_name, $value ) {
		if ( ! is_array( $value ) || $this->is_administrator() ) {
			return $value;
		}

		$categories = seopress_get_service( 'ExportSettings' )->getSiteSpecificCategories();
		if ( empty( $categories['api_keys']['fields'][ $option_name ] ) ) {
			return $value;
		}

		$stored = get_option( $option_name );
		$stored = is_array( $stored ) ? $stored : array();

		// PRO copies the indexing service account into every read of its own
		// option (ProSettings::injectSharedIndexingKey()) but stores it in the
		// indexing option only, so it is not written back here.
		if ( 'seopress_pro_option_name' === $option_name ) {
			unset( $stored['seopress_instant_indexing_google_api_key'] );
		}

		$keys = array_unique( array_merge( array_keys( $value ), array_keys( $stored ) ) );

		foreach ( (array) $categories['api_keys']['fields'][ $option_name ] as $matcher ) {
			$is_prefix = '*' === substr( $matcher, -1 );
			$prefix    = $is_prefix ? substr( $matcher, 0, -1 ) : $matcher;

			foreach ( $keys as $key ) {
				$matches = $is_prefix ? 0 === strpos( (string) $key, $prefix ) : (string) $key === $matcher;
				if ( ! $matches ) {
					continue;
				}

				if ( array_key_exists( $key, $stored ) ) {
					$value[ $key ] = $stored[ $key ];
				} else {
					unset( $value[ $key ] );
				}
			}
		}

		return $value;
	}

	/**
	 * Sanitize a PRO option, as PRO's own settings routes do.
	 *
	 * @param array $value Imported value.
	 *
	 * @return array
	 */
	protected function sanitize_pro_option( $value ) {
		if ( ! function_exists( 'seopress_pro_sanitize_options_fields' ) && defined( 'SEOPRESS_PRO_PLUGIN_DIR_PATH' ) && file_exists( SEOPRESS_PRO_PLUGIN_DIR_PATH . 'inc/admin/sanitize/Sanitize.php' ) ) {
			require_once SEOPRESS_PRO_PLUGIN_DIR_PATH . 'inc/admin/sanitize/Sanitize.php';
		}

		if ( function_exists( 'seopress_pro_sanitize_options_fields' ) ) {
			return seopress_pro_sanitize_options_fields( $value );
		}

		return map_deep( $value, 'sanitize_text_field' );
	}

	/**
	 * Whether the current user may overwrite an option through an import.
	 *
	 * The tools area can be delegated to other roles. A delegate must not use
	 * an import to change the settings of an area they were not given, nor the
	 * role map, the license or the feature toggles: administrators keep those.
	 * On multisite, the network settings are kept for super admins.
	 *
	 * @param string $option_name Option name.
	 *
	 * @return bool
	 */
	protected function can_import( $option_name ) {
		// Every site of the network reads the main site's copy of the network
		// settings: changing them is a network decision, as in PRO's own
		// network settings route (manage_network_options).
		if ( $this->is_network_option( $option_name ) && ! ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return current_user_can( 'manage_network_options' );
		}

		if ( $this->is_administrator() ) {
			return true;
		}

		if ( ! isset( $this->option_areas[ $option_name ] ) ) {
			return false;
		}

		return current_user_can( seopress_capability( 'manage_options', $this->option_areas[ $option_name ] ) );
	}
}
