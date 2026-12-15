<?php
/**
 * Redirects created with Yoast SEO Premium.
 *
 * @package SEOPress\Helpers
 */

namespace SEOPress\Helpers;

defined( 'ABSPATH' ) || exit;

/**
 * Read the redirects of Yoast SEO Premium and store them as redirections.
 *
 * Yoast SEO Premium keeps them in one option, a list of arrays with the keys
 * `origin`, `url`, `type` and `format` (`plain` or `regex`).
 *
 * @since 10.5.0
 */
class YoastRedirects {

	/**
	 * Option of Yoast SEO Premium.
	 */
	const OPTION = 'wpseo-premium-redirects-base';

	/**
	 * Redirection types SEOPress PRO can serve.
	 */
	const TYPES = array( '301', '302', '307', '410', '451' );

	/**
	 * Prefix of an imported pattern. Yoast matches patterns case-sensitively;
	 * the matcher of SEOPress PRO adds the `i` modifier to every pattern.
	 */
	const CASE_SENSITIVE = '(?-i)';

	/**
	 * The redirects stored by Yoast SEO Premium.
	 *
	 * @return array[]
	 */
	public static function all() {
		$redirects = get_option( self::OPTION );

		return is_array( $redirects ) ? array_values( array_filter( $redirects, 'is_array' ) ) : array();
	}

	/**
	 * Number of redirects stored by Yoast SEO Premium, for the migration screens.
	 *
	 * Read from the header of the serialized list (`a:N:{`), so the settings
	 * pages do not load and unserialize every redirect of a large site.
	 *
	 * @return int
	 */
	public static function count() {
		global $wpdb;

		$header = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- reads 32 bytes instead of the whole option.
			$wpdb->prepare(
				"SELECT LEFT( option_value, 32 ) FROM {$wpdb->options} WHERE option_name = %s",
				self::OPTION
			)
		);

		return ( is_string( $header ) && preg_match( '/^a:(\d+):\{/', $header, $matches ) ) ? (int) $matches[1] : 0;
	}

	/**
	 * Whether the redirects can be stored: SEOPress PRO registers the post type
	 * when its Redirections feature is on, and the current user has to be allowed
	 * to create redirections there.
	 *
	 * @return bool
	 */
	public static function can_import() {
		return post_type_exists( 'seopress_404' ) && current_user_can( 'edit_redirections' );
	}

	/**
	 * What the migration screens show about the redirects.
	 *
	 * @return array{importable: bool, notice: string}
	 */
	public static function screen_data() {
		// Nothing to list and nothing to warn about on a site without redirects.
		$count      = self::count();
		$importable = $count > 0 && self::can_import();
		$notice     = '';

		if ( ! $count || $importable ) {
			return array(
				'importable' => $importable,
				'notice'     => $notice,
			);
		}

		if ( post_type_exists( 'seopress_404' ) ) {
			$notice = sprintf(
				/* translators: %d: number of redirects. */
				_n(
					'%d redirect from Yoast SEO Premium will not be imported: your user account is not allowed to create redirections. Ask an administrator of this site to run the migration.',
					'%d redirects from Yoast SEO Premium will not be imported: your user account is not allowed to create redirections. Ask an administrator of this site to run the migration.',
					$count,
					'wp-seopress'
				),
				$count
			);
		} else {
			$notice = sprintf(
				/* translators: 1: number of redirects, 2: name of the PRO plugin (SEOPress PRO, or the White Label name). */
				_n(
					'%1$d redirect from Yoast SEO Premium will not be imported: this requires %2$s with its Redirections feature turned on. Turn it on and reload this page, or export the redirect to CSV from Yoast and import the file from SEO > Tools > Redirections.',
					'%1$d redirects from Yoast SEO Premium will not be imported: this requires %2$s with its Redirections feature turned on. Turn it on and reload this page, or export the redirects to CSV from Yoast and import the file from SEO > Tools > Redirections.',
					$count,
					'wp-seopress'
				),
				$count,
				WhiteLabel::proPluginName()
			);
		}

		return array(
			'importable' => $importable,
			'notice'     => $notice,
		);
	}

	/**
	 * Import a slice of the redirects.
	 *
	 * An origin that already has a redirection is skipped, so the migration can
	 * be run again and never changes an existing redirection.
	 *
	 * Yoast matches a plain origin in its exact case, the matcher of SEOPress
	 * PRO in any case. These plain redirects are skipped and reported, with
	 * the reason:
	 * - `self`: the destination is the origin.
	 * - `case`: the destination differs from the origin only by case, so it
	 *   would redirect to itself.
	 * - `page`: the site serves the origin in lower case (`Cart` and the page
	 *   `/cart/`), which Yoast never redirected.
	 * - `duplicate`: an earlier Yoast redirect has the same origin in another
	 *   case or with the other trailing slash, and another destination.
	 *
	 * @param int     $offset  Redirects already read.
	 * @param int     $limit   Redirects to read.
	 * @param array[] $skipped Receives the redirects left out, as `origin` and `reason`.
	 *
	 * @return int Number of redirections created.
	 */
	public static function import( $offset, $limit, &$skipped = array() ) {
		$skipped = array();

		if ( ! self::can_import() ) {
			return 0;
		}

		$redirects = self::all();
		$rows      = array();

		// Positions of the redirects up to this slice, by identity: a redirect
		// of this slice can repeat one of an earlier batch.
		$identities = array();
		foreach ( array_slice( $redirects, 0, $offset + $limit ) as $index => $redirect ) {
			$origin = self::origin( $redirect );
			if ( $origin ) {
				$identities[ self::key( $origin[0], $origin[1] ) ][] = $index;
			}
		}

		foreach ( array_slice( $redirects, $offset, $limit, true ) as $index => $redirect ) {
			$row = self::prepare( $redirect );
			if ( ! $row ) {
				continue;
			}

			if ( '' === $row['skip'] ) {
				$first = self::first_importable( $redirects, $identities[ self::key( $row['origin'], $row['regex'] ) ], $index );

				// The same redirect twice is imported once, without a report.
				if ( $first && ( $first['target'] !== $row['target'] || $first['type'] !== $row['type'] ) ) {
					$row['skip'] = 'duplicate';
				}
			}

			if ( '' !== $row['skip'] ) {
				$skipped[] = array(
					'origin' => $row['origin'],
					'reason' => $row['skip'],
				);
				continue;
			}

			$rows[] = $row;
		}

		$existing = self::existing( $rows );
		$imported = 0;

		foreach ( $rows as $row ) {
			$keys = array();
			foreach ( $row['titles'] as $title ) {
				$keys[ self::key( $title, $row['regex'] ) ] = true;
			}

			if ( array_intersect_key( $keys, $existing['redirections'] ) ) {
				continue;
			}

			$log = $row['regex'] ? array() : array_intersect_key( $existing['logs'], array_flip( $row['titles'] ) );

			// A 404 logged for this origin becomes the redirection, the way
			// adding a destination to it in the 404 list would. The log stores
			// the path escaped; the redirection needs it as it is requested.
			if ( $log ) {
				$post_id = reset( $log );

				if ( key( $log ) !== $row['origin'] ) {
					wp_update_post(
						wp_slash(
							array(
								'ID'         => $post_id,
								'post_title' => $row['origin'],
							)
						)
					);
				}
			} else {
				$postarr = array(
					'post_title'  => $row['origin'],
					'post_type'   => 'seopress_404',
					'post_status' => 'publish',
				);

				// Read by seopress_keep_regex_origin() in SEOPress PRO: without it,
				// kses removes `(?<name>` and lookbehinds from the pattern for a
				// user without `unfiltered_html`.
				if ( $row['regex'] ) {
					$postarr['seopress_enabled_regex'] = true;
				}

				// Slashed: wp_insert_post() unslashes, and `\d` would become `d`.
				$post_id = wp_insert_post( wp_slash( $postarr ) );

				// As the PRO importers write it: the list sorted by hits leaves
				// out a redirection without it.
				if ( $post_id ) {
					add_post_meta( $post_id, 'seopress_404_count', '', true );
				}
			}

			if ( ! $post_id ) {
				continue;
			}

			update_post_meta( $post_id, '_seopress_redirections_value', wp_slash( $row['target'] ) );
			update_post_meta( $post_id, '_seopress_redirections_type', $row['type'] );
			update_post_meta( $post_id, '_seopress_redirections_enabled', 'yes' );
			// The defaults of the redirection editor and the PRO importers. The
			// matcher reads the logged status.
			update_post_meta( $post_id, '_seopress_redirections_logged_status', 'both' );
			update_post_meta( $post_id, '_seopress_redirections_param', 'exact_match' );

			if ( $row['regex'] ) {
				update_post_meta( $post_id, '_seopress_redirections_enabled_regex', 'yes' );
			}

			$existing['redirections'] += $keys;
			++$imported;
		}

		return $imported;
	}

	/**
	 * A Yoast redirect as SEOPress stores it.
	 *
	 * @param array $redirect Yoast redirect.
	 *
	 * @return array|null Null when there is nothing to store.
	 */
	private static function prepare( $redirect ) {
		$redirect = array_merge(
			array(
				'origin' => '',
				'url'    => '',
				'type'   => '301',
				'format' => 'plain',
			),
			array_filter( $redirect, 'is_scalar' )
		);

		$origin = self::origin( $redirect );

		if ( ! $origin ) {
			return null;
		}

		list( $origin, $regex ) = $origin;

		if ( $regex ) {
			$titles = self::stored_pattern_forms( $origin );
		} else {
			// Stored as it is requested. An existing row can hold it as kses
			// leaves it for a user without `unfiltered_html` (`&amp;`), or as
			// the 404 log escapes it (`&#039;`): both are looked up.
			$titles = array();

			foreach ( array( $origin, self::sanitized_title( $origin ), htmlspecialchars( $origin, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401 ) ) as $form ) {
				$titles[] = $form;
				$titles[] = self::other_slash_form( $form );
			}
		}

		$type   = in_array( (string) $redirect['type'], self::TYPES, true ) ? (string) $redirect['type'] : '301';
		$target = esc_url_raw( self::absolute_target( (string) $redirect['url'], $regex ) );

		// 410 and 451 have no destination.
		if ( in_array( $type, array( '410', '451' ), true ) ) {
			$target = '';
		} elseif ( '' === $target ) {
			return null;
		}

		$skip = '';

		if ( ! $regex ) {
			$skip = '' !== $target ? self::own_url( $origin, $target ) : '';

			if ( '' === $skip && self::serves_in_lower_case( $origin ) ) {
				$skip = 'page';
			}
		}

		return array(
			'origin' => $origin,
			'titles' => array_values( array_unique( $titles ) ),
			'target' => $target,
			'type'   => $type,
			'regex'  => $regex,
			// Why the redirect is left out, empty when it is imported.
			'skip'   => $skip,
		);
	}

	/**
	 * The origin of a Yoast redirect as SEOPress stores it.
	 *
	 * @param array $redirect Yoast redirect.
	 *
	 * @return array|null The origin and whether it is a pattern, null when empty.
	 */
	private static function origin( $redirect ) {
		$regex  = isset( $redirect['format'] ) && 'regex' === $redirect['format'];
		$origin = isset( $redirect['origin'] ) && is_scalar( $redirect['origin'] ) ? trim( (string) $redirect['origin'] ) : '';

		if ( '' === $origin ) {
			return null;
		}

		if ( $regex ) {
			// A pattern stays as Yoast runs it, `^old-page` included: against the
			// request with its leading slash, as the matcher does, and without
			// ignoring case. Without the prefix, `^/Blog/(.*)$` to `/blog/$1`
			// would also match `/blog/x` and redirect it to itself.
			if ( 0 !== strpos( $origin, self::CASE_SENSITIVE ) ) {
				$origin = self::CASE_SENSITIVE . $origin;
			}

			return array( $origin, true );
		}

		// The matcher compares with the decoded request path.
		$origin = wp_strip_all_tags( wp_check_invalid_utf8( rawurldecode( $origin ) ), true );

		if ( '' === $origin ) {
			return null;
		}

		return array( RedirectionOrigin::normalize( $origin ), false );
	}

	/**
	 * The first redirect before this one with the same identity that is
	 * imported.
	 *
	 * @param array[] $redirects Yoast redirects.
	 * @param int[]   $indexes   Positions of the redirects with this identity.
	 * @param int     $index     Position of this redirect.
	 *
	 * @return array|null Prepared redirect.
	 */
	private static function first_importable( $redirects, $indexes, $index ) {
		foreach ( $indexes as $earlier ) {
			if ( $earlier >= $index ) {
				return null;
			}

			$row = self::prepare( $redirects[ $earlier ] );

			if ( $row && '' === $row['skip'] ) {
				return $row;
			}
		}

		return null;
	}

	/**
	 * Whether a destination is the URL of a plain origin for the matcher of
	 * SEOPress PRO, which ignores case and the trailing slash.
	 *
	 * @param string $origin Plain origin, without the leading slash.
	 * @param string $target Absolute destination.
	 *
	 * @return string `self` when it is the same URL, `case` when only the case
	 *                differs, empty otherwise.
	 */
	private static function own_url( $origin, $target ) {
		$home = wp_parse_url( (string) get_option( 'home' ) );
		$url  = wp_parse_url( $target );

		if ( empty( $home['host'] ) || empty( $url['host'] ) || 0 !== strcasecmp( $home['host'], $url['host'] ) ) {
			return '';
		}

		$base = trim( isset( $home['path'] ) ? $home['path'] : '', '/' );
		$path = trim( rawurldecode( isset( $url['path'] ) ? $url['path'] : '' ), '/' );

		if ( '' !== $base ) {
			if ( 0 !== stripos( $path . '/', $base . '/' ) ) {
				return '';
			}
			$path = trim( substr( $path, strlen( $base ) ), '/' );
		}

		if ( isset( $url['query'] ) ) {
			$path .= '?' . rawurldecode( $url['query'] );
		}

		$parts = explode( '?', $origin, 2 );
		$from  = trim( $parts[0], '/' ) . ( isset( $parts[1] ) ? '?' . $parts[1] : '' );

		if ( $from === $path ) {
			return 'self';
		}

		return mb_strtolower( $from ) === mb_strtolower( $path ) ? 'case' : '';
	}

	/**
	 * Whether a plain origin with capitals is, in lower case, the URL of a post,
	 * a page or a product of the site. Yoast only redirected the origin in its
	 * own case; the matcher of SEOPress PRO would redirect that content too.
	 *
	 * @param string $origin Plain origin, without the leading slash.
	 *
	 * @return bool
	 */
	private static function serves_in_lower_case( $origin ) {
		$parts = explode( '?', $origin, 2 );
		$lower = mb_strtolower( $parts[0] );

		if ( $lower === $parts[0] || '' === trim( $lower, '/' ) ) {
			return false;
		}

		return url_to_postid( home_url( '/' . ltrim( $lower, '/' ) ) ) > 0;
	}

	/**
	 * A title as sanitize_post() stores it.
	 *
	 * @param string $title Unslashed title.
	 *
	 * @return string
	 */
	private static function sanitized_title( $title ) {
		return wp_unslash( sanitize_post_field( 'post_title', wp_slash( $title ), 0, 'db' ) );
	}

	/**
	 * Every title under which a pattern can already be stored, so a pattern is
	 * never imported twice.
	 *
	 * As typed, as kses leaves it for a user without `unfiltered_html`, as
	 * SEOPress PRO keeps it from kses, each with and without the prefix that
	 * makes it case-sensitive (a pattern imported from a Yoast CSV export has
	 * none).
	 *
	 * @param string $pattern Pattern with its prefix.
	 *
	 * @return string[]
	 */
	private static function stored_pattern_forms( $pattern ) {
		$forms = array( $pattern, self::sanitized_title( $pattern ) );

		if ( function_exists( 'seopress_pro_sanitize_regex_origin' ) ) {
			$forms[] = trim( seopress_pro_sanitize_regex_origin( $pattern ) );
		}

		foreach ( $forms as $form ) {
			$forms[] = self::without_case_prefix( $form );
		}

		return array_values( array_unique( $forms ) );
	}

	/**
	 * A pattern without the prefix that makes it case-sensitive.
	 *
	 * @param string $pattern Pattern.
	 *
	 * @return string
	 */
	private static function without_case_prefix( $pattern ) {
		return 0 === strpos( $pattern, self::CASE_SENSITIVE ) ? (string) substr( $pattern, strlen( self::CASE_SENSITIVE ) ) : $pattern;
	}

	/**
	 * Make a relative destination absolute. Yoast stores it relative to the site,
	 * and the home page as `/` or `//`.
	 *
	 * On a site installed in a subdirectory, Yoast keeps the subdirectory in the
	 * destination (`blog/new-page`) and removes it once before redirecting, only
	 * as a full path segment and in any case.
	 *
	 * Yoast also adds a trailing slash when the permalink structure ends with
	 * one, unless the destination is `/` or has a query, a fragment or a dot
	 * (WPSEO_Redirect_Util::requires_trailing_slash()). It checks the
	 * destination once the captures are replaced, so a destination with `$1`
	 * is left as written: the capture could be `file.pdf`.
	 *
	 * Not home_url(): a multilingual plugin can add the language of the admin
	 * screen to it.
	 *
	 * @param string $target Destination in Yoast.
	 * @param bool   $regex  Whether the origin is a pattern.
	 *
	 * @return string
	 */
	private static function absolute_target( $target, $regex = false ) {
		$target = trim( $target );

		if ( '' === $target || '#' === $target[0] ) {
			return $target;
		}

		if ( '//' !== $target && preg_match( '#^(?:(?:[a-z][a-z0-9+.\-]*:)?//|mailto:)#i', $target ) ) {
			return $target;
		}

		if (
			'/' !== $target
			&& '/' === substr( (string) get_option( 'permalink_structure' ), -1 )
			&& ! preg_match( '/[?#.]/', $target )
			&& ! ( $regex && preg_match( '/\$[0-9]/', $target ) )
		) {
			$target = trailingslashit( $target );
		}

		$home   = untrailingslashit( (string) get_option( 'home' ) );
		$base   = trim( (string) wp_parse_url( $home, PHP_URL_PATH ), '/' );
		$target = ltrim( $target, '/' );

		if ( '' !== $base && 0 === stripos( trailingslashit( $target ), $base . '/' ) ) {
			$target = ltrim( substr( $target, strlen( $base ) ), '/' );
		}

		return $home . '/' . $target;
	}

	/**
	 * The redirections and the 404 log entries already stored for these origins.
	 *
	 * Both are posts of the same type: a log entry has no redirection type.
	 *
	 * @param array[] $rows Prepared redirects.
	 *
	 * @return array{redirections: array<string, bool>, logs: array<string, int>}
	 */
	private static function existing( $rows ) {
		global $wpdb;

		$found  = array(
			'redirections' => array(),
			'logs'         => array(),
		);
		$titles = array();

		foreach ( $rows as $row ) {
			$titles = array_merge( $titles, $row['titles'] );
		}

		if ( ! $titles ) {
			return $found;
		}

		$titles       = array_values( array_unique( $titles ) );
		$placeholders = implode( ', ', array_fill( 0, count( $titles ), '%s' ) );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $placeholders holds one %s per title.
		$posts = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one query per batch instead of one per redirect.
			$wpdb->prepare(
				"SELECT p.ID, p.post_title, MAX( rtype.meta_value ) AS redirection_type, MAX( regex.meta_value ) AS regex
				FROM {$wpdb->posts} AS p
				LEFT JOIN {$wpdb->postmeta} AS rtype ON ( rtype.post_id = p.ID AND rtype.meta_key = '_seopress_redirections_type' )
				LEFT JOIN {$wpdb->postmeta} AS regex ON ( regex.post_id = p.ID AND regex.meta_key = '_seopress_redirections_enabled_regex' )
				WHERE p.post_type = 'seopress_404'
				AND p.post_status NOT IN ( 'trash', 'auto-draft' )
				AND p.post_title IN ( {$placeholders} )
				GROUP BY p.ID, p.post_title
				ORDER BY p.ID DESC",
				$titles
			)
		);
		// phpcs:enable

		foreach ( $posts as $post ) {
			if ( '' === (string) $post->redirection_type ) {
				$found['logs'][ $post->post_title ] = (int) $post->ID;
			} else {
				$found['redirections'][ self::key( $post->post_title, 'yes' === $post->regex ) ] = true;
			}
		}

		return $found;
	}

	/**
	 * Identity of a redirection.
	 *
	 * The matcher reads a plain origin with and without its trailing slash, and
	 * in any case. A pattern is compared as it is written, `\d` is not `\D`,
	 * with or without the prefix that makes it case-sensitive.
	 *
	 * @param string $origin Origin.
	 * @param bool   $regex  Whether the origin is a pattern.
	 *
	 * @return string
	 */
	private static function key( $origin, $regex ) {
		if ( $regex ) {
			return 'r:' . self::without_case_prefix( $origin );
		}

		$parts = explode( '?', $origin, 2 );
		$path  = rtrim( $parts[0], '/' );

		return 'p:' . mb_strtolower( $path . ( isset( $parts[1] ) ? '?' . $parts[1] : '' ) );
	}

	/**
	 * A plain origin with the trailing slash of its path added or removed.
	 *
	 * @param string $origin Origin.
	 *
	 * @return string
	 */
	private static function other_slash_form( $origin ) {
		$parts = explode( '?', $origin, 2 );
		$path  = $parts[0];

		if ( '' === $path || '/' === $path ) {
			return $origin;
		}

		$path = '/' === substr( $path, -1 ) ? rtrim( $path, '/' ) : $path . '/';

		return $path . ( isset( $parts[1] ) ? '?' . $parts[1] : '' );
	}
}
