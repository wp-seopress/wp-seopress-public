<?php
/**
 * Translations of the JS bundles that load webpack chunks on demand.
 *
 * @package SEOPress\Helpers
 */

namespace SEOPress\Helpers;

defined( 'ABSPATH' ) || exit;

/**
 * Translations for a bundle that loads webpack chunks on demand.
 *
 * A language pack holds one JSON per JS file it found strings in, named after
 * that file's path. wp_set_script_translations() only loads the JSON of the
 * bundle it is given, never the ones of the chunks the bundle imports later,
 * so the strings of those chunks stayed in English.
 */
class ScriptTranslations {

	/**
	 * Text domain of the language pack.
	 */
	const DOMAIN = 'wp-seopress';

	/**
	 * How long a merged catalog is kept. The key already changes with the
	 * pack, this only lets the catalogs of replaced packs expire.
	 */
	const CACHE_TTL = DAY_IN_SECONDS;

	/**
	 * Handles whose chunks are translated along with them, with the source
	 * paths each one takes its JSON from. An empty list takes every JSON.
	 *
	 * @var array<string, array<string>>
	 */
	private static $handles = array();

	/**
	 * Set the translations of a bundle and of the chunks it may load.
	 *
	 * @param string        $handle  Script handle, already registered.
	 * @param array<string> $sources Paths, relative to the plugin root, of the files whose JSON
	 *                               the bundle needs: a file, or a directory ending with a slash.
	 *                               Empty: every JSON of the pack.
	 * @return void
	 */
	public static function set_with_chunks( $handle, $sources = array() ) {
		wp_set_script_translations( $handle, self::DOMAIN, WP_LANG_DIR . '/plugins' );

		self::$handles[ $handle ] = $sources;

		if ( false === has_filter( 'pre_load_script_translations', array( __CLASS__, 'merge_chunks' ) ) ) {
			add_filter( 'pre_load_script_translations', array( __CLASS__, 'merge_chunks' ), 10, 4 );
		}
	}

	/**
	 * Hand WordPress the JSON of the language pack a handle set through
	 * set_with_chunks() needs, merged into one catalog.
	 *
	 * @param string|false|null $translations JSON-encoded translations, or null to let WordPress read the file.
	 * @param string|false      $file         Path of the file WordPress was about to read.
	 * @param string            $handle       Script handle.
	 * @param string            $domain       Text domain.
	 * @return string|false|null
	 */
	public static function merge_chunks( $translations, $file, $handle, $domain ) {
		if ( self::DOMAIN !== $domain || ! isset( self::$handles[ $handle ] ) ) {
			return $translations;
		}

		$locale     = determine_locale();
		$sources    = self::$handles[ $handle ];
		$json_files = glob( WP_LANG_DIR . '/plugins/' . self::DOMAIN . '-' . $locale . '-*.json' );

		// No language pack: let WordPress look for the file as it would have.
		if ( empty( $json_files ) ) {
			return $translations;
		}

		// A language pack update rewrites the files, so their names and times
		// are part of the key: with a persistent object cache, a key holding
		// the locale alone kept serving the catalog of the previous pack.
		$fingerprint = array( $locale, $sources );
		foreach ( $json_files as $json_file ) {
			$fingerprint[] = basename( $json_file ) . ':' . (int) filemtime( $json_file );
		}
		$cache_key = 'seopress_i18n_merged_' . md5( wp_json_encode( $fingerprint ) );
		$cached    = wp_cache_get( $cache_key, 'seopress' );

		if ( false !== $cached ) {
			return $cached;
		}

		$merged = array( 'locale_data' => array( 'messages' => array( '' => array() ) ) );

		foreach ( $json_files as $json_file ) {
			$content = file_get_contents( $json_file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			if ( ! $content ) {
				continue;
			}
			$data = json_decode( $content, true );
			if ( ! isset( $data['locale_data']['messages'] ) ) {
				continue;
			}
			if ( ! self::is_needed( $data, $sources ) ) {
				continue;
			}
			foreach ( $data['locale_data']['messages'] as $key => $value ) {
				if ( '' === $key ) {
					if ( empty( $merged['locale_data']['messages'][''] ) ) {
						$merged['locale_data']['messages'][''] = $value;
					}
					continue;
				}
				$merged['locale_data']['messages'][ $key ] = $value;
			}
		}

		$result = wp_json_encode( $merged );

		wp_cache_set( $cache_key, $result, 'seopress', self::CACHE_TTL );

		return $result;
	}

	/**
	 * Whether a JSON of the pack comes from one of the source paths.
	 *
	 * The pack names each JSON after the file it was made from and keeps that
	 * path in `comment.reference`. The chunk names carry a content hash that
	 * changes with every build, which a directory prefix ignores.
	 *
	 * @param array         $data    Decoded JSON of the pack.
	 * @param array<string> $sources Source paths, see set_with_chunks().
	 * @return bool
	 */
	private static function is_needed( $data, $sources ) {
		if ( empty( $sources ) ) {
			return true;
		}

		if ( ! isset( $data['comment']['reference'] ) || ! is_string( $data['comment']['reference'] ) ) {
			return false;
		}

		$reference = $data['comment']['reference'];

		foreach ( $sources as $source ) {
			$is_directory = '/' === substr( $source, -1 );

			if ( ( $is_directory && 0 === strpos( $reference, $source ) ) || $reference === $source ) {
				return true;
			}
		}

		return false;
	}
}
