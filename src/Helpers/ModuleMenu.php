<?php // phpcs:ignore

namespace SEOPress\Helpers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Menu entries of the modules that can be turned off in SEO > Dashboard.
 *
 * A turned off module keeps its page, so a direct URL or a link from the
 * Dashboard still opens it, but its entry is hidden in the SEO admin menu and
 * in the admin bar SEO menu. In wp-admin the entry is printed with core's
 * "hidden" class rather than removed, so the Dashboard toggle can show it
 * again without a page reload.
 *
 * @since 10.5.0
 */
class ModuleMenu {

	/**
	 * Admin page slug of each module, keyed by its toggle slug.
	 *
	 * @var array<string, string>
	 */
	const PAGES = array(
		'titles'           => 'seopress-titles',
		'xml-sitemap'      => 'seopress-xml-sitemap',
		'social'           => 'seopress-social',
		'google-analytics' => 'seopress-google-analytics',
		'instant-indexing' => 'seopress-instant-indexing',
		'advanced'         => 'seopress-advanced',
	);

	/**
	 * Whether the menu entries of a module follow its toggle.
	 *
	 * @param string $module Module toggle slug, e.g. "instant-indexing".
	 *
	 * @return bool
	 */
	public static function follows_toggle( $module ) {
		if ( ! isset( self::PAGES[ $module ] ) ) {
			return false;
		}

		/**
		 * Filter whether the menu entries of a turned off module are hidden.
		 *
		 * Return false to keep the entry in the SEO admin menu and in the
		 * admin bar SEO menu while the module is turned off.
		 *
		 * @since 10.5.0
		 *
		 * @param bool   $hide   Whether to hide the entries. Default true.
		 * @param string $module Module toggle slug, e.g. "instant-indexing".
		 */
		return (bool) apply_filters( 'seopress_hide_disabled_modules_menu', true, $module );
	}

	/**
	 * Whether the menu entries of a module are hidden.
	 *
	 * @param string $module Module toggle slug.
	 *
	 * @return bool
	 */
	public static function is_hidden( $module ) {
		return self::follows_toggle( $module ) && '1' !== (string) seopress_get_toggle_option( $module );
	}

	/**
	 * CSS classes of a module menu entry.
	 *
	 * The "seopress-module-menu-{slug}" class lets the module toggles find the
	 * entry to show or hide it.
	 *
	 * @param string $module Module toggle slug.
	 *
	 * @return string Empty when the entry does not follow the module toggle.
	 */
	public static function classes( $module ) {
		if ( ! self::follows_toggle( $module ) ) {
			return '';
		}

		$classes = 'seopress-module-menu-' . $module;

		if ( self::is_hidden( $module ) ) {
			$classes .= ' hidden';
		}

		return $classes;
	}

	/**
	 * Add the module classes to the entries of the SEO admin menu.
	 *
	 * Index 4 of a submenu item holds the classes core prints on its <li>.
	 *
	 * @param string $parent_slug Slug of the SEO top level menu.
	 *
	 * @return void
	 */
	public static function mark_submenu( $parent_slug = 'seopress-option' ) {
		global $submenu;

		if ( empty( $submenu[ $parent_slug ] ) || ! is_array( $submenu[ $parent_slug ] ) ) {
			return;
		}

		$modules = array_flip( self::PAGES );

		foreach ( $submenu[ $parent_slug ] as $i => $item ) {
			if ( ! isset( $item[2] ) || ! isset( $modules[ $item[2] ] ) ) {
				continue;
			}

			$classes = self::classes( $modules[ $item[2] ] );

			if ( '' === $classes ) {
				continue;
			}

			$existing = isset( $item[4] ) ? trim( (string) $item[4] ) : '';

			$submenu[ $parent_slug ][ $i ][4] = '' === $existing ? $classes : $existing . ' ' . $classes; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		}
	}
}
